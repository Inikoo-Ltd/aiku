<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Sep 2026 12:40:00 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Ebay;

use App\Actions\Dropshipping\CustomerSalesChannel\ReopenCustomerSalesChannelPostActions;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ReconnectEbayChannel
{
    use AsAction;

    /**
     * Runs right after eBay hands back a token. Records which eBay account the token belongs to and, when this
     * customer already has a channel for that account, hands that channel to the freshly authorised row instead
     * of leaving a second channel behind.
     */
    public function handle(EbayUser $ebayUser): CustomerSalesChannel
    {
        $identity = self::storeIdentity($ebayUser);
        $userId   = Arr::get($identity, 'userId');

        if (!$userId) {
            return $ebayUser->customerSalesChannel;
        }

        $existing = self::otherRowForSameAccount($ebayUser, $userId);

        if (!$existing || self::mustKeepOwnChannel($ebayUser)) {
            return $ebayUser->customerSalesChannel;
        }

        return $this->takeOverChannel($ebayUser, $existing);
    }

    /**
     * @return array{userId: string|null, username: string|null}
     */
    public static function storeIdentity(EbayUser $ebayUser): array
    {
        $identity = $ebayUser->getUser();
        $userId   = Arr::get($identity, 'userId');

        if (!$userId) {
            return ['userId' => null, 'username' => null];
        }

        $stored = ['userId' => (string) $userId, 'username' => Arr::get($identity, 'username')];

        UpdateEbayUser::run($ebayUser, ['data' => ['ebay_user' => $stored]]);

        return $stored;
    }

    /**
     * Closing a channel soft-deletes its eBay user, so trashed rows are searched too: that is how a channel closed
     * by mistake comes back with its products. Portfolios are counted directly because closing sets them inactive
     * and number_portfolios counts active ones only.
     */
    public static function otherRowForSameAccount(EbayUser $ebayUser, string $userId): ?EbayUser
    {
        return EbayUser::withTrashed()
            ->where('customer_id', $ebayUser->customer_id)
            ->whereKeyNot($ebayUser->id)
            ->where('data->ebay_user->userId', $userId)
            ->whereHas('customerSalesChannel')
            ->with(['customerSalesChannel' => fn ($query) => $query->withCount('portfolios')])
            ->get()
            ->sortBy([
                fn (EbayUser $a, EbayUser $b) => ($b->customerSalesChannel->status == CustomerSalesChannelStatusEnum::OPEN) <=> ($a->customerSalesChannel->status == CustomerSalesChannelStatusEnum::OPEN),
                fn (EbayUser $a, EbayUser $b) => $b->customerSalesChannel->portfolios_count <=> $a->customerSalesChannel->portfolios_count,
                fn (EbayUser $a, EbayUser $b) => $b->id <=> $a->id,
            ])
            ->first();
    }

    /**
     * Re-authorising a live channel must never close it: a takeover closes the fresh row's channel and leaves its
     * orders there, so their tracking never reaches eBay (PRE-55). Its listings are never folded away either: the
     * open sibling can be a channel whose row was handed this account's token by mistake, and the fold moved a
     * whole store's listings onto it and closed the store (PRE-194). Only an empty, just-minted channel gives way,
     * to an open sibling or to a closed one that comes back with its products (PRE-32).
     */
    public static function mustKeepOwnChannel(EbayUser $fresh): bool
    {
        $own = $fresh->customerSalesChannel;

        if (!$own || $own->status != CustomerSalesChannelStatusEnum::OPEN) {
            return false;
        }

        return $own->orders()->exists() || $own->portfolios()->exists();
    }

    /**
     * The customer picks a marketplace before authorising, so the fresh row carries that pick or the shop's default.
     * A kept channel with products stays on the marketplace it sold on: its offers and policies are there, and
     * another marketplace hides its own offers from it (PRE-221). A channel with no products takes the new pick.
     */
    private function takeOverChannel(EbayUser $fresh, EbayUser $stale): CustomerSalesChannel
    {
        $keep   = $stale->customerSalesChannel;
        $minted = $fresh->customerSalesChannel;

        $marketplaceSoldOn = $keep->portfolios()->exists() ? $stale->marketplace : null;

        $wasClosed = $keep->status == CustomerSalesChannelStatusEnum::CLOSED;
        $closedAt  = $keep->closed_at;

        DB::transaction(function () use ($fresh, $stale, $keep, $minted, $marketplaceSoldOn) {
            $fresh->update([
                'customer_sales_channel_id' => $keep->id,
                'marketplace'               => $marketplaceSoldOn ?? $fresh->marketplace ?? $stale->marketplace,
                'fulfillment_policy_id'     => $fresh->fulfillment_policy_id ?? $stale->fulfillment_policy_id,
                'payment_policy_id'         => $fresh->payment_policy_id ?? $stale->payment_policy_id,
                'return_policy_id'          => $fresh->return_policy_id ?? $stale->return_policy_id,
                'location_key'              => $fresh->location_key ?? $stale->location_key,
            ]);

            $stale->update(['customer_sales_channel_id' => $minted->id]);

            UpdateCustomerSalesChannel::run($keep, [
                'platform_user_type' => class_basename($fresh),
                'platform_user_id'   => $fresh->id,
                'status'             => CustomerSalesChannelStatusEnum::OPEN,
                'name'               => preg_replace('/ - deleted - \d+$/', '', (string) $keep->name) ?: $fresh->name,
                'closed_at'          => null,
            ]);

            UpdateCustomerSalesChannel::run($minted, [
                'platform_user_type' => class_basename($stale),
                'platform_user_id'   => $stale->id,
            ]);
        });

        MergeEbayChannelInto::run($minted->refresh(), $keep->refresh());

        if ($wasClosed) {
            ReopenCustomerSalesChannelPostActions::dispatch($keep, $closedAt);
        }

        return $keep->refresh();
    }
}
