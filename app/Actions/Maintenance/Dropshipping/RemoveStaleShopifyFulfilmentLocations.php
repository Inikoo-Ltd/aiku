<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Fri, 02 Oct 2026 Bali Office, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Maintenance\Dropshipping;

use App\Actions\Dropshipping\Shopify\CheckShopifyChannel;
use App\Actions\Dropshipping\Shopify\FulfilmentService\AdoptShopifyFulfilmentService;
use App\Actions\Dropshipping\Shopify\FulfilmentService\DeleteFulfilmentService;
use App\Actions\Dropshipping\Shopify\WithShopifyApi;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * A reconnect (ClaimShopifyUser/AdoptShopifyFulfilmentService) only cleans up the store it
 * reconnects to. A shop that never reconnects again keeps every earlier aiku location forever,
 * and Shopify can still route an order to one: its callback points at a shopify_user we long
 * since soft-deleted, so the request never reaches us. This reads every open
 * shop, lists every aiku fulfilment service still on the store and removes the ones that
 * are not the live login, skipping any that still has an order open there so nothing in flight
 * is lost or double shipped. A store can also be connected through two live logins at once, so a
 * service that another live login still uses is not stale either.
 *
 * Shopify only lets an app delete the services of its current installation. For one left by an earlier
 * installation the products also stocked at the live location are taken off the old one instead, so no
 * order of theirs is routed there. Products stocked only there are left for a person to link.
 */
class RemoveStaleShopifyFulfilmentLocations
{
    use AsAction;
    use WithShopifyApi;

    public string $jobQueue = 'shopify';

    private const int MAX_STOCK_PAGES = 100;

    private const int PRODUCTS_PER_CALL = 25;

    private const int QUERY_POINTS_TO_KEEP = 500;

    private const string SERVICE_OF_AN_EARLIER_INSTALLATION = 'could not be found';

    private const array FINISHED_STATUSES = ['CLOSED', 'CANCELLED', 'INCOMPLETE'];

    /**
     * @return array{0: bool, 1: string, 2: array<int, array{id: string, name: string, action: string, reason: string|null}>}
     */
    public function handle(CustomerSalesChannel $customerSalesChannel, bool $dryRun = true): array
    {
        /** @var ShopifyUser|null $shopifyUser */
        $shopifyUser = $customerSalesChannel->user;
        if (!$shopifyUser) {
            return [false, 'No live Shopify user on this channel', []];
        }

        /** With no current service to compare against, every aiku service would look stale, the live one among them. */
        if (!$shopifyUser->shopify_fulfilment_service_id) {
            return [false, 'The live login has no fulfilment service of its own yet, nothing can be told apart as stale', []];
        }

        [$status, $shop] = CheckShopifyChannel::make()->getShopifyShopData($customerSalesChannel);
        if ($status !== 'ok') {
            return [false, 'Cannot read the store: '.json_encode($shop), []];
        }

        $ours = collect(Arr::get($shop, 'fulfillmentServices', []))
            ->filter(fn (array $service) => str_starts_with(Arr::get($service, 'serviceName', ''), 'aiku-'))
            ->values();

        $report = [];

        /**
         * The live service itself can be broken the same way: a reconnect that reused the channel
         * kept the service's name, but every reconnect gets a fresh login, so the callback can
         * still carry a retired login's id. That service must not be deleted, only re-pointed.
         */
        $current = $ours->firstWhere('id', $shopifyUser->shopify_fulfilment_service_id);
        if (!$current) {
            return [false, 'The service of the live login is not on this store, nothing can be told apart as stale', []];
        }

        $expectedCallback = 'https://'.config('app.domain').'/webhooks/shopify/'.$shopifyUser->id;
        if (Arr::get($current, 'callbackUrl') !== $expectedCallback) {
            if ($dryRun) {
                $report[] = ['id' => $current['id'], 'name' => Arr::get($current, 'serviceName', 'Unknown'), 'action' => 'would re-point', 'reason' => 'Its callback holds a retired login'];
            } else {
                [$retargeted, $error] = AdoptShopifyFulfilmentService::make()->retarget($customerSalesChannel, $current['id']);
                $report[]             = ['id' => $current['id'], 'name' => Arr::get($current, 'serviceName', 'Unknown'), 'action' => $retargeted ? 're-pointed' : 'failed', 'reason' => $retargeted ? null : $error];
            }
        }

        $stale = $ours->filter(fn (array $service) => $service['id'] !== $shopifyUser->shopify_fulfilment_service_id)->values();

        if ($stale->isEmpty() && $report === []) {
            return [true, 'No stale aiku fulfilment service on this store', []];
        }

        foreach ($stale as $service) {
            $report[] = $this->process($customerSalesChannel, $shopifyUser, $service, $dryRun);
        }

        return [true, count($report).' stale aiku fulfilment service(s) found', $report];
    }

    /**
     * @param  array<string, mixed>  $service
     * @return array{id: string, name: string, action: string, reason: string|null}
     */
    private function process(CustomerSalesChannel $customerSalesChannel, ShopifyUser $shopifyUser, array $service, bool $dryRun): array
    {
        $id          = $service['id'];
        $name        = Arr::get($service, 'serviceName', 'Unknown');
        $locationId  = Arr::get($service, 'location.id');

        if (ShopifyUser::where('shopify_fulfilment_service_id', $id)->whereKeyNot($shopifyUser->id)->exists()) {
            return ['id' => $id, 'name' => $name, 'action' => 'skipped', 'reason' => 'Another live login still uses this service, left for manual review'];
        }

        $openOrders = $locationId ? $this->openOrderCount($shopifyUser, $locationId) : null;

        if ($openOrders === null) {
            return ['id' => $id, 'name' => $name, 'action' => 'skipped', 'reason' => 'Could not check for open fulfilment orders, left for manual review'];
        }

        if ($openOrders > 0) {
            return ['id' => $id, 'name' => $name, 'action' => 'skipped', 'reason' => "$openOrders order(s) still open at this location, left for manual review"];
        }

        if ($dryRun) {
            return ['id' => $id, 'name' => $name, 'action' => 'would delete', 'reason' => $this->describeStock($shopifyUser, $locationId)];
        }

        [$deleted, $error] = DeleteFulfilmentService::run($customerSalesChannel, $id, 'DELETE');

        if (!$deleted && is_string($error) && str_contains($error, self::SERVICE_OF_AN_EARLIER_INSTALLATION)) {
            return ['id' => $id, 'name' => $name, ...$this->takeProductsOff($shopifyUser, $locationId)];
        }

        return ['id' => $id, 'name' => $name, 'action' => $deleted ? 'deleted' : 'failed', 'reason' => $deleted ? null : (is_string($error) ? $error : json_encode($error))];
    }

    /**
     * Counts fulfilment orders not finished yet at a location (open, in progress, on hold, scheduled),
     * regardless of our own requestStatus: the whole point is to catch ones whose request
     * never reached us (an UNSUBMITTED one, since its callback points at a dead shopify_user)
     * as well as ones already accepted, so only Shopify's own status can be trusted here.
     *
     * The location is asked for its fulfilment orders, not the store for its orders: without
     * read_all_orders the orders query leaves out any order older than 60 days.
     *
     * Returns null when it could not read the store, or not all of its orders, so the caller skips rather than deletes.
     */
    private function openOrderCount(ShopifyUser $shopifyUser, string $locationId): ?int
    {
        $query = <<<'QUERY'
        query staleLocationOrders($query: String!) {
          fulfillmentOrders(first: 100, includeClosed: false, query: $query) {
            nodes {
              status
              assignedLocation { location { id } }
            }
            pageInfo { hasNextPage }
          }
        }
        QUERY;

        [$ok, $response] = $this->doPost($shopifyUser, $query, ['query' => 'assigned_location_id:'.Str::afterLast($locationId, '/')]);
        if (!$ok) {
            return null;
        }

        $body             = $response['body']->toArray();
        $fulfilmentOrders = Arr::get($body, 'data.fulfillmentOrders.nodes');
        if (!empty($body['errors']) || !is_array($fulfilmentOrders)) {
            return null;
        }

        $count = collect($fulfilmentOrders)
            ->filter(fn (array $node) => Arr::get($node, 'assignedLocation.location.id') === $locationId
                && !in_array(Arr::get($node, 'status'), self::FINISHED_STATUSES, true))
            ->count();

        return $count === 0 && Arr::get($body, 'data.fulfillmentOrders.pageInfo.hasNextPage') ? null : $count;
    }

    /**
     * A product stocked at the old location and not at the live one shows as sold out in the store
     * once the old location is gone, so the dry run says how many there are.
     */
    private function describeStock(ShopifyUser $shopifyUser, string $locationId): ?string
    {
        $stock = $this->readStock($shopifyUser, $locationId);
        if ($stock === null) {
            return 'Could not read the products stocked at this location';
        }

        if ($stock['shared'] === [] && $stock['left'] === 0) {
            return null;
        }

        return "{$stock['left']} product(s) stocked only here would show as sold out. If Shopify refuses the delete, ".count($stock['shared']).' product(s) also at the live location would be taken off this one instead';
    }

    /**
     * @return array{action: string, reason: string}
     */
    private function takeProductsOff(ShopifyUser $shopifyUser, string $locationId): array
    {
        $refused = 'Shopify refused to delete it, it belongs to an earlier installation of our app. ';
        $stock   = $this->readStock($shopifyUser, $locationId);
        if ($stock === null) {
            return ['action' => 'failed', 'reason' => $refused.'Could not read the products stocked at this location'];
        }

        $takenOff = 0;
        foreach (array_chunk($stock['shared'], self::PRODUCTS_PER_CALL) as $levelIds) {
            $parameters = collect($levelIds)->map(fn (string $levelId, int $index) => "\$level$index: ID!")->implode(', ');
            $mutations  = collect($levelIds)->map(fn (string $levelId, int $index) => "product$index: inventoryDeactivate(inventoryLevelId: \$level$index) { userErrors { message } }")->implode(' ');
            $variables  = collect($levelIds)->mapWithKeys(fn (string $levelId, int $index) => ["level$index" => $levelId])->all();

            [$ok, $response] = $this->doPost($shopifyUser, "mutation staleLocationTakeOff($parameters) { $mutations }", $variables);
            if (!$ok) {
                return ['action' => 'failed', 'reason' => $refused."Stopped after $takenOff product(s) taken off: $response"];
            }

            $body      = $response['body']->toArray();
            $takenOff += collect($levelIds)->keys()->filter(fn (int $index) => Arr::get($body, "data.product$index.userErrors") === [])->count();
            $this->waitForQueryPoints($body);
        }

        $left = $stock['left'] + count($stock['shared']) - $takenOff;

        return [
            'action' => $left > 0 ? 'partly emptied' : 'emptied',
            'reason' => $refused."$takenOff product(s) taken off it".($left > 0 ? ", $left left there for manual review" : '')
        ];
    }

    /**
     * Splits the products stocked at the old location: shared ones are at the live location too and have
     * nothing promised to an order here, so they can be taken off. Null when they could not all be read.
     *
     * @return array{shared: list<string>, left: int}|null
     */
    private function readStock(ShopifyUser $shopifyUser, string $locationId): ?array
    {
        if (!$shopifyUser->shopify_location_id) {
            return null;
        }

        $query = <<<'QUERY'
        query staleLocationStock($id: ID!, $liveLocationId: ID!, $after: String) {
          location(id: $id) {
            inventoryLevels(first: 100, after: $after) {
              nodes {
                id
                quantities(names: ["committed"]) { quantity }
                item { inventoryLevel(locationId: $liveLocationId) { id } }
              }
              pageInfo { hasNextPage endCursor }
            }
          }
        }
        QUERY;

        $variables = ['id' => $locationId, 'liveLocationId' => $shopifyUser->shopify_location_id, 'after' => null];
        $stock     = ['shared' => [], 'left' => 0];

        for ($page = 0; $page < self::MAX_STOCK_PAGES; $page++) {
            [$ok, $response] = $this->doPost($shopifyUser, $query, $variables);
            $body            = $ok ? $response['body']->toArray() : [];
            $levels          = Arr::get($body, 'data.location.inventoryLevels');
            if (!$levels || !empty($body['errors'])) {
                return null;
            }

            foreach ($levels['nodes'] as $level) {
                if (Arr::get($level, 'item.inventoryLevel') && Arr::get($level, 'quantities.0.quantity') === 0) {
                    $stock['shared'][] = $level['id'];
                } else {
                    $stock['left']++;
                }
            }

            if (!Arr::get($levels, 'pageInfo.hasNextPage')) {
                return $stock;
            }

            $variables['after'] = Arr::get($levels, 'pageInfo.endCursor');
            $this->waitForQueryPoints($body);
        }

        return null;
    }

    private function waitForQueryPoints(array $body): void
    {
        $missing = self::QUERY_POINTS_TO_KEEP - Arr::get($body, 'extensions.cost.throttleStatus.currentlyAvailable', self::QUERY_POINTS_TO_KEEP);

        if ($missing > 0) {
            Sleep::for((int) ceil($missing / Arr::get($body, 'extensions.cost.throttleStatus.restoreRate', 50)))->seconds();
        }
    }

    public function getCommandSignature(): string
    {
        return 'shopify:remove-stale-fulfilment-locations {customerSalesChannel? : slug of a single channel; omitted = every open Shopify channel} {--live : actually remove instead of a dry run}';
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();
        $dryRun = !$command->option('live');

        if ($slug = $command->argument('customerSalesChannel')) {
            $channels = CustomerSalesChannel::where('slug', $slug)->get();
        } else {
            $channels = CheckShopifyChannel::make()->openChannelsHoldingAToken()->get();
        }

        $command->info(($dryRun ? 'DRY RUN — ' : 'LIVE — ').'checking '.$channels->count().' channel(s).');

        $toReview = [];
        $acted    = 0;

        foreach ($channels as $channel) {
            try {
                [$ok, $message, $report] = $this->handle($channel, $dryRun);
            } catch (Throwable $e) {
                [$ok, $message, $report] = [false, $e->getMessage(), []];
            }

            if (!$ok || $report === []) {
                $command->line(($ok ? 'ok   ' : 'FAIL ').$channel->slug.': '.$message);

                continue;
            }

            $command->line($channel->slug.': '.$message);
            foreach ($report as $row) {
                $acted++;
                $command->line('    '.$row['action'].' '.$row['name'].' ('.$row['id'].')'.($row['reason'] ? ' - '.$row['reason'] : ''));

                if (in_array($row['action'], ['skipped', 'failed', 'partly emptied'], true)) {
                    $toReview[] = $channel->slug.': '.$row['name'].' - '.$row['reason'];
                }
            }
        }

        $command->info("\n$acted stale service(s) across ".$channels->count().' channel(s) checked.');

        if ($toReview !== []) {
            $command->warn(count($toReview).' need manual review:');
            foreach ($toReview as $line) {
                $command->warn('  '.$line);
            }
        }

        return 0;
    }
}
