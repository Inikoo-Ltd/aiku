<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 14 Dec 2026 17:30:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Maintenance\Dropshipping;

use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\Ebay\UpdateEbayUser;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

class RepairEbayReturnFoldedPortfolios
{
    use AsAction;

    /**
     * Undoes a wrong fold (PRE-194): moves the portfolios a takeover put on another channel, with their bundles, to
     * a channel of the eBay account their listings are on. Nothing is sent to eBay.
     *
     * An open target already holds that account's token (the customer reconnected the account on it): the
     * portfolios keep their status and the next stock sweep writes them with the right token.
     *
     * A closed target is the channel they came from: they go back inactive, as closing leaves them, and the account
     * is recorded on its eBay row, so the customer's next authorisation of that account reopens it through
     * ReconnectEbayChannel with its portfolios, its own settings and the new token.
     *
     * The selling settings (pricing, quantity cap, threshold) belong to the channel, not to the portfolios: an open
     * target that was not the channel they sold on can take them from it with $settingsFrom.
     *
     * @param  array<int>  $portfolioIds
     *
     * @return array{moved: array<int>, not_on_channel: array<int>, bundles: int, ebay_user_id: int, account: array{userId: string, username: string|null}, target_open: bool, settings: array<string, array{0: mixed, 1: mixed}>}
     */
    public function handle(CustomerSalesChannel $from, CustomerSalesChannel $to, string $ebayAccountId, array $portfolioIds, ?CustomerSalesChannel $settingsFrom = null, bool $dryRun = false): array
    {
        $this->checkChannels($from, $to, $settingsFrom);

        $targetOpen = $to->status === CustomerSalesChannelStatusEnum::OPEN;
        $targetRow  = $targetOpen ? $this->openChannelRow($to, $ebayAccountId) : $this->closedChannelRow($to);
        $account    = $this->knownAccount($to, $ebayAccountId);

        $portfolios = Portfolio::whereIn('id', $portfolioIds)
            ->where('customer_sales_channel_id', $from->id)
            ->whereNotIn('item_id', $to->portfolios()->whereNotNull('item_id')->select('item_id'))
            ->get();

        $bundleIds = $portfolios->pluck('bundle_id')->filter()->unique()->values();
        $settings  = $settingsFrom ? $this->sellingSettingsChange($settingsFrom, $to) : [];

        $result = [
            'moved'          => $portfolios->pluck('id')->sort()->values()->all(),
            'not_on_channel' => array_values(array_diff($portfolioIds, $portfolios->pluck('id')->all())),
            'bundles'        => $bundleIds->count(),
            'ebay_user_id'   => $targetRow->id,
            'account'        => $account,
            'target_open'    => $targetOpen,
            'settings'       => $settings,
        ];

        if ($dryRun) {
            return $result;
        }

        DB::transaction(function () use ($from, $to, $portfolios, $bundleIds, $targetOpen, $targetRow, $account, $settings) {
            foreach ($portfolios as $portfolio) {
                $portfolio->update($targetOpen
                    ? ['customer_sales_channel_id' => $to->id]
                    : ['customer_sales_channel_id' => $to->id, 'status' => false]);
            }

            DB::table('bundles')
                ->whereIn('id', $bundleIds)
                ->where('customer_sales_channel_id', $from->id)
                ->update(['customer_sales_channel_id' => $to->id]);

            if (!$targetOpen) {
                UpdateEbayUser::run($targetRow, ['data' => ['ebay_user' => $account]]);
            }

            if ($settings) {
                $modelData = [];
                foreach ($settings as $field => [, $new]) {
                    data_set($modelData, $field, $new);
                }

                UpdateCustomerSalesChannel::run($to, $modelData);
            }
        });

        CustomerSalesChannelsHydratePortfolios::run($from);
        CustomerSalesChannelsHydratePortfolios::run($to);

        return $result;
    }

    private function checkChannels(CustomerSalesChannel $from, CustomerSalesChannel $to, ?CustomerSalesChannel $settingsFrom): void
    {
        foreach (array_filter([$from, $to, $settingsFrom]) as $channel) {
            if ($channel->platform->type !== PlatformTypeEnum::EBAY) {
                throw new RuntimeException("Channel $channel->id is not an eBay channel");
            }

            if ($channel->customer_id !== $from->customer_id) {
                throw new RuntimeException("Channel $channel->id belongs to another customer");
            }
        }

        if ($from->id === $to->id) {
            throw new RuntimeException('The portfolios are already on that channel');
        }
    }

    private function openChannelRow(CustomerSalesChannel $to, string $ebayAccountId): EbayUser
    {
        $row = $to->user;

        if (!$row instanceof EbayUser || $row->customer_sales_channel_id !== $to->id) {
            throw new RuntimeException("Channel $to->id has no eBay row of its own");
        }

        $connectedUserId = Arr::get($row->data, 'ebay_user.userId');

        if ((string) $connectedUserId !== $ebayAccountId) {
            throw new RuntimeException("Channel $to->id sells on the eBay account ".($connectedUserId ?: 'unknown').", not $ebayAccountId");
        }

        return $row;
    }

    private function closedChannelRow(CustomerSalesChannel $to): EbayUser
    {
        if ($to->status !== CustomerSalesChannelStatusEnum::CLOSED) {
            throw new RuntimeException("Channel $to->id is neither open nor closed");
        }

        $row = EbayUser::withTrashed()->find($to->platform_user_id);

        if (!$row || $row->customer_sales_channel_id !== $to->id) {
            throw new RuntimeException("Channel $to->id has no eBay row of its own");
        }

        return $row;
    }

    /**
     * Only an account the customer has already authorised, so a typo cannot send a store to a stranger. Another
     * open channel on it would hold the same listings twice, or win the next authorisation over a closed target.
     *
     * @return array{userId: string, username: string|null}
     */
    private function knownAccount(CustomerSalesChannel $to, string $ebayAccountId): array
    {
        $rows = EbayUser::withTrashed()
            ->where('customer_id', $to->customer_id)
            ->where('data->ebay_user->userId', $ebayAccountId)
            ->with('customerSalesChannel')
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            throw new RuntimeException("The customer never authorised the eBay account $ebayAccountId");
        }

        $otherOpenRow = $rows->first(fn (EbayUser $row) => !$row->trashed()
            && $row->customer_sales_channel_id !== $to->id
            && $row->customerSalesChannel?->status === CustomerSalesChannelStatusEnum::OPEN);

        if ($otherOpenRow) {
            throw new RuntimeException("Channel {$otherOpenRow->customer_sales_channel_id} is open on the eBay account $ebayAccountId too: move the portfolios there, or close it first");
        }

        return ['userId' => $ebayAccountId, 'username' => Arr::get($rows->first()->data, 'ebay_user.username')];
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}> field => [target now, value taken], only the fields that differ
     */
    private function sellingSettingsChange(CustomerSalesChannel $settingsFrom, CustomerSalesChannel $to): array
    {
        $fields = ['settings.pricing', 'settings.do_not_update_prices', 'stock_update', 'stock_threshold', 'max_quantity_advertise'];

        $change = [];
        foreach ($fields as $field) {
            $now   = data_get($to, $field);
            $taken = data_get($settingsFrom, $field);

            if ($now !== $taken) {
                $change[$field] = [$now, $taken];
            }
        }

        return $change;
    }

    public function getCommandSignature(): string
    {
        return 'repair:ebay_return_folded_portfolios {from : channel id holding the portfolios now} {to : channel id of the eBay account their listings are on, open or closed} {account : eBay userId of that account} {portfolios : comma separated portfolio ids} {--settings-from= : channel id whose pricing, quantity cap and threshold the target takes} {--dry-run}';
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $from         = CustomerSalesChannel::findOrFail((int) $command->argument('from'));
        $to           = CustomerSalesChannel::findOrFail((int) $command->argument('to'));
        $settingsFrom = $command->option('settings-from') ? CustomerSalesChannel::findOrFail((int) $command->option('settings-from')) : null;
        $portfolioIds = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $command->argument('portfolios'))))));
        $dryRun       = (bool) $command->option('dry-run');

        try {
            $result = $this->handle($from, $to, (string) $command->argument('account'), $portfolioIds, $settingsFrom, $dryRun);
        } catch (RuntimeException $e) {
            $command->error($e->getMessage());

            return 1;
        }

        $rows = [
            ['from', "$from->id $from->name"],
            ['to', "$to->id $to->name (".($result['target_open'] ? 'open' : 'closed').')'],
            ['eBay row of the target', $result['ebay_user_id']],
            ['account', $result['account']['userId'].' '.$result['account']['username']],
            [$dryRun ? 'portfolios to move' : 'portfolios moved', count($result['moved'])],
            ['bundles with them', $result['bundles']],
            ['not on the from channel (left alone)', implode(',', $result['not_on_channel']) ?: '-'],
        ];

        foreach ($result['settings'] as $field => [$now, $taken]) {
            $rows[] = ["$field", json_encode($now).' -> '.json_encode($taken)];
        }

        $command->table(['', ''], $rows);

        if (!$dryRun && !$result['target_open']) {
            $command->info("Done. Ask the customer to add an eBay channel signed in to {$result['account']['username']}: channel $to->id reopens with these portfolios.");
        }

        return 0;
    }
}
