<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Fulfilment;

use App\Actions\Dropshipping\Shopify\Order\StoreFulfilmentOrderFromShopify;
use App\Actions\Dropshipping\Shopify\WithShopifyApi;
use App\Actions\Dropshipping\Tiktok\Fulfilment\SyncTiktokFulfilmentOrderStatus;
use App\Actions\Fulfilment\PalletReturn\ChargePlatformFulfilmentOrder;
use App\Actions\Fulfilment\PalletReturn\DispatchPalletReturn;
use App\Actions\Fulfilment\PalletReturn\SetPalletReturnAsPicked;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;
use Throwable;

/**
 * A fulfilment customer's Shopify orders packed in our warehouse and sent on the customer's own label
 * (Tough Glove, HELP-5057) never reach aiku: Shopify only sends us orders stocked at our location. Once
 * Shopify shows such an order fulfilled, it is brought into aiku, charged and dispatched without moving
 * stock, the same way as TikTok (packed from stock already taken out of storage). Only for channels with
 * settings.sync_fulfilment_orders_from_platform on and a platform_order_charges.from date.
 *
 * settings.platform_order_rules narrows which orders are taken, when a customer packs only some of their store's orders
 * with us: tags (the order carries at least one, case ignored) and location_ids (Shopify assigned at least one of its
 * fulfilment orders to one of those locations, gid or numeric id). An empty or missing rule takes every order.
 */
class SyncShopifyFulfilmentOrders
{
    use AsAction;
    use WithShopifyApi;

    private const int MAX_PAGES = 40;

    public const string RULES = 'platform_order_rules';

    public string $commandSignature = 'shopify:sync-fulfilment-orders {--days=2 : how many days back to read fulfilled orders}';

    public function handle(ShopifyUser $shopifyUser, array $order): void
    {
        $orderId = Arr::get($order, 'id');

        if (blank($orderId) || Arr::get($order, 'displayFulfillmentStatus') !== 'FULFILLED' || Arr::get($order, 'cancelledAt')) {
            return;
        }

        if (!$this->passesRules($this->rules($shopifyUser), $order)) {
            return;
        }

        $lock = Cache::lock('shopify_fulfilment_order_'.$shopifyUser->id.'_'.$orderId, 120);

        try {
            $lock->block(15, function () use ($shopifyUser, $orderId, $order) {
                DB::transaction(function () use ($shopifyUser, $orderId, $order) {
                    $palletReturn = $this->findPalletReturn($shopifyUser, $orderId);

                    if (!$palletReturn) {
                        StoreFulfilmentOrderFromShopify::run($shopifyUser, $this->payload($order));
                        $palletReturn = $this->findPalletReturn($shopifyUser, $orderId);
                    }

                    if ($palletReturn && in_array($palletReturn->state, [PalletReturnStateEnum::IN_PROCESS, ...SyncTiktokFulfilmentOrderStatus::OPEN_STATES], true)) {
                        $this->dispatchSent($palletReturn, $order);
                    }
                });
            });
        } catch (LockTimeoutException) {
            return;
        } catch (Throwable $exception) {
            Sentry::captureException($exception);
        }
    }

    /**
     * @return array{tags: array<int, string>, location_ids: array<int, string>}
     */
    public function rules(ShopifyUser $shopifyUser): array
    {
        $rules = Arr::get($shopifyUser->customerSalesChannel?->settings ?? [], self::RULES, []);

        return [
            'tags'         => collect(Arr::wrap(Arr::get($rules, 'tags')))->filter()->map(fn ($tag) => mb_strtolower(trim($tag)))->values()->all(),
            'location_ids' => collect(Arr::wrap(Arr::get($rules, 'location_ids')))->filter()->map(fn ($id) => $this->numericId($id))->values()->all(),
        ];
    }

    /**
     * @param array{tags: array<int, string>, location_ids: array<int, string>} $rules
     */
    public function passesRules(array $rules, array $order): bool
    {
        if ($rules['tags'] && collect(Arr::get($order, 'tags', []))->map(fn ($tag) => mb_strtolower(trim($tag)))->intersect($rules['tags'])->isEmpty()) {
            return false;
        }

        if ($rules['location_ids']) {
            $locations = collect(data_get($order, 'fulfillmentOrders.edges', []))
                ->map(fn ($edge) => $this->numericId(data_get($edge, 'node.assignedLocation.location.id')));

            return $locations->intersect($rules['location_ids'])->isNotEmpty();
        }

        return true;
    }

    private function numericId(mixed $id): string
    {
        return Str::afterLast((string) $id, '/');
    }

    /**
     * Orders that came through our fulfilment location are kept under their fulfilment order id, with the order id in their data.
     */
    private function findPalletReturn(ShopifyUser $shopifyUser, string $orderId): ?PalletReturn
    {
        return PalletReturn::withTrashed()
            ->where('customer_sales_channel_id', $shopifyUser->customer_sales_channel_id)
            ->where(fn ($query) => $query->where('platform_order_id', $orderId)->orWhere('data->shopify_data->order->id', $orderId))
            ->first();
    }

    /**
     * Nothing is picked here, so a line Shopify sold that is not linked to one SKO (a free gift, a new variant) does not
     * hold the order: one left in process by the import is closed too, and its note about unlinked lines is replaced.
     */
    private function dispatchSent(PalletReturn $palletReturn, array $order): void
    {
        $wasInProcess = $palletReturn->state === PalletReturnStateEnum::IN_PROCESS;
        $palletReturn->update(['is_shipping_by_external' => true]);

        $lines = collect($this->lines($order));
        ChargePlatformFulfilmentOrder::run($palletReturn, [
            'consignment' => 1,
            'pick'        => (int) $lines->where('is_gift', false)->sum('quantity'),
            'gift'        => (int) $lines->where('is_gift', true)->sum('quantity'),
        ]);

        if ($palletReturn->state !== PalletReturnStateEnum::PICKED) {
            SetPalletReturnAsPicked::run($palletReturn);
        }

        UpdatePalletReturn::run($palletReturn, [
            'internal_notes' => trim(($wasInProcess ? '' : $palletReturn->internal_notes)."\n".__('Fulfilled on Shopify, dispatched by itself. Packed from stock already taken out of storage, so aiku stock is left as it is')),
        ]);

        DispatchPalletReturn::make()->action($palletReturn->refresh());
    }

    /**
     * Only what goes in the parcel: lines that need no shipping (shipping protection, gift cards) are left out.
     * A line the customer paid nothing for is a free gift.
     *
     * @return array<int, array{sku: ?string, quantity: int, is_gift: bool, product_id: ?string, product_variant_id: ?string}>
     */
    private function lines(array $order): array
    {
        return collect(data_get($order, 'lineItems.edges', []))
            ->pluck('node')
            ->filter(fn ($line) => (int) Arr::get($line, 'currentQuantity') > 0 && Arr::get($line, 'requiresShipping', true))
            ->map(fn ($line) => [
                'sku'                => Arr::get($line, 'sku'),
                'quantity'           => (int) Arr::get($line, 'currentQuantity'),
                'is_gift'            => (float) data_get($line, 'discountedTotalSet.shopMoney.amount', 1) <= 0,
                'product_id'         => data_get($line, 'product.id'),
                'product_variant_id' => data_get($line, 'variant.id'),
            ])
            ->values()
            ->all();
    }

    private function payload(array $order): array
    {
        $address = Arr::get($order, 'shippingAddress') ?? [];

        return [
            'id'               => Arr::get($order, 'id'),
            'created_at'       => Arr::get($order, 'createdAt'),
            'placed_at'        => Arr::get($order, 'processedAt'),
            'customer'         => Arr::get($order, 'customer'),
            'shipping_address' => [...Arr::except($address, 'countryCodeV2'), 'countryCode' => Arr::get($address, 'countryCodeV2')],
            'line_items'       => $this->lines($order),
            'order'            => Arr::only($order, ['id', 'name', 'createdAt', 'processedAt', 'note', 'customer']),
        ];
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $channels = CustomerSalesChannel::whereHas('platform', fn ($query) => $query->where('type', PlatformTypeEnum::SHOPIFY))
            ->where('settings->'.SyncTiktokFulfilmentOrderStatus::SETTING, true)
            ->get();

        foreach ($channels as $customerSalesChannel) {
            /** @var ShopifyUser|null $shopifyUser */
            $shopifyUser = $customerSalesChannel->user;
            $from        = Arr::get($customerSalesChannel->settings, ChargePlatformFulfilmentOrder::CHARGES.'.from');

            if (!$shopifyUser || !$from) {
                continue;
            }

            try {
                $this->syncChannel($shopifyUser, Carbon::parse($from), (int) $command->option('days'));
            } catch (Throwable $exception) {
                Sentry::captureException($exception);
                $command->error("Channel $customerSalesChannel->id: ".$exception->getMessage());
            }
        }

        return 0;
    }

    /**
     * @throws \Exception
     */
    private function syncChannel(ShopifyUser $shopifyUser, Carbon $from, int $days): void
    {
        $rules      = $this->rules($shopifyUser);
        $ruleFields = ($rules['tags'] ? 'tags ' : '').($rules['location_ids'] ? 'fulfillmentOrders(first: 10) { edges { node { assignedLocation { location { id } } } } }' : '');

        $query = <<<QUERY
            query getFulfilledFulfilmentOrders(\$query: String!, \$after: String) {
                orders(first: 25, after: \$after, query: \$query, sortKey: UPDATED_AT) {
                    edges {
                        node {
                            id
                            name
                            createdAt
                            processedAt
                            cancelledAt
                            note
                            displayFulfillmentStatus
                            $ruleFields
                            customer { id email firstName lastName phone }
                            shippingAddress { firstName lastName address1 address2 city province countryCodeV2 zip phone company }
                            lineItems(first: 50) {
                                edges { node { sku name currentQuantity requiresShipping discountedTotalSet { shopMoney { amount } } product { id } variant { id } } }
                            }
                        }
                    }
                    pageInfo { hasNextPage endCursor }
                }
            }
        QUERY;

        $variables = [
            'query' => 'fulfillment_status:shipped AND created_at:>='.$from->toDateString().' AND updated_at:>='.now()->subDays($days)->toDateString(),
            'after' => null,
        ];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            [$success, $response] = $this->doPost($shopifyUser, $query, $variables);

            if (!$success) {
                throw new \Exception(is_string($response) ? $response : 'Shopify refused the request.');
            }

            $body = $response['body']->toArray();

            if ($errors = data_get($body, 'errors')) {
                throw new \Exception(json_encode($errors));
            }

            foreach (data_get($body, 'data.orders.edges', []) as $edge) {
                $this->handle($shopifyUser, data_get($edge, 'node', []));
            }

            if (!data_get($body, 'data.orders.pageInfo.hasNextPage')) {
                break;
            }

            $variables['after'] = data_get($body, 'data.orders.pageInfo.endCursor');
        }
    }
}
