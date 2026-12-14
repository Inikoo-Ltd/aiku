<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 14 Dec 2026 17:30:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Maintenance\Dropshipping;

use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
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
     * Undoes a wrong fold (PRE-194): puts the portfolios a takeover moved onto another channel back on the closed
     * channel they came from, inactive as closing leaves them, with their bundles, and records on that channel's eBay
     * row the account it sells on. Nothing is sent to eBay and the channel stays closed: the customer then adds an
     * eBay channel signed in to that account, and ReconnectEbayChannel reopens this channel with its portfolios,
     * its own settings and the new token, as it does for any channel closed by mistake.
     *
     * @param  array<int>  $portfolioIds
     *
     * @return array{returned: array<int>, not_on_channel: array<int>, bundles: int, ebay_user_id: int, account: array{userId: string, username: string|null}}
     */
    public function handle(CustomerSalesChannel $from, CustomerSalesChannel $to, string $ebayAccountId, array $portfolioIds, bool $dryRun = false): array
    {
        $closedRow = $this->closedChannelRow($from, $to);
        $account   = $this->knownAccount($to, $ebayAccountId);

        $portfolios = Portfolio::whereIn('id', $portfolioIds)
            ->where('customer_sales_channel_id', $from->id)
            ->whereNotIn('item_id', $to->portfolios()->whereNotNull('item_id')->select('item_id'))
            ->get();

        $bundleIds = $portfolios->pluck('bundle_id')->filter()->unique()->values();

        $result = [
            'returned'       => $portfolios->pluck('id')->sort()->values()->all(),
            'not_on_channel' => array_values(array_diff($portfolioIds, $portfolios->pluck('id')->all())),
            'bundles'        => $bundleIds->count(),
            'ebay_user_id'   => $closedRow->id,
            'account'        => $account,
        ];

        if ($dryRun) {
            return $result;
        }

        DB::transaction(function () use ($from, $to, $portfolios, $bundleIds, $closedRow, $account) {
            foreach ($portfolios as $portfolio) {
                $portfolio->update(['customer_sales_channel_id' => $to->id, 'status' => false]);
            }

            DB::table('bundles')
                ->whereIn('id', $bundleIds)
                ->where('customer_sales_channel_id', $from->id)
                ->update(['customer_sales_channel_id' => $to->id]);

            UpdateEbayUser::run($closedRow, ['data' => ['ebay_user' => $account]]);
        });

        CustomerSalesChannelsHydratePortfolios::run($from);
        CustomerSalesChannelsHydratePortfolios::run($to);

        return $result;
    }

    private function closedChannelRow(CustomerSalesChannel $from, CustomerSalesChannel $to): EbayUser
    {
        if ($from->platform->type !== PlatformTypeEnum::EBAY || $to->platform->type !== PlatformTypeEnum::EBAY) {
            throw new RuntimeException('Both channels must be eBay channels');
        }

        if ($from->customer_id !== $to->customer_id) {
            throw new RuntimeException('Both channels must belong to the same customer');
        }

        if ($to->status !== CustomerSalesChannelStatusEnum::CLOSED) {
            throw new RuntimeException("Channel $to->id is not closed: only a closed channel is reopened by the next authorisation");
        }

        $closedRow = EbayUser::withTrashed()->find($to->platform_user_id);

        if (!$closedRow || $closedRow->customer_sales_channel_id !== $to->id) {
            throw new RuntimeException("Channel $to->id has no eBay row of its own");
        }

        return $closedRow;
    }

    /**
     * Only an account the customer has already authorised, so a typo cannot send a store to a stranger. An open
     * channel already on it would win the next authorisation over the closed one, so that is refused too.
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

        $openChannel = $rows->first(fn (EbayUser $row) => !$row->trashed() && $row->customerSalesChannel?->status === CustomerSalesChannelStatusEnum::OPEN);

        if ($openChannel) {
            throw new RuntimeException("Channel {$openChannel->customer_sales_channel_id} is open on the eBay account $ebayAccountId and would take its next authorisation");
        }

        return ['userId' => $ebayAccountId, 'username' => Arr::get($rows->first()->data, 'ebay_user.username')];
    }

    public function getCommandSignature(): string
    {
        return 'repair:ebay_return_folded_portfolios {from : channel id holding the portfolios now} {to : closed channel id they came from} {account : eBay userId the closed channel sells on} {portfolios : comma separated portfolio ids} {--dry-run}';
    }

    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $from         = CustomerSalesChannel::findOrFail((int) $command->argument('from'));
        $to           = CustomerSalesChannel::findOrFail((int) $command->argument('to'));
        $portfolioIds = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $command->argument('portfolios'))))));
        $dryRun       = (bool) $command->option('dry-run');

        try {
            $result = $this->handle($from, $to, (string) $command->argument('account'), $portfolioIds, $dryRun);
        } catch (RuntimeException $e) {
            $command->error($e->getMessage());

            return 1;
        }

        $command->table(['', ''], [
            ['from', "$from->id $from->name"],
            ['to', "$to->id $to->name"],
            ['eBay row of the closed channel', $result['ebay_user_id']],
            ['account recorded on it', $result['account']['userId'].' '.$result['account']['username']],
            [$dryRun ? 'portfolios to return' : 'portfolios returned', count($result['returned'])],
            ['bundles with them', $result['bundles']],
            ['not on the from channel (left alone)', implode(',', $result['not_on_channel']) ?: '-'],
        ]);

        if (!$dryRun) {
            $command->info("Done. Ask the customer to add an eBay channel signed in to {$result['account']['username']}: channel $to->id reopens with these portfolios.");
        }

        return 0;
    }
}
