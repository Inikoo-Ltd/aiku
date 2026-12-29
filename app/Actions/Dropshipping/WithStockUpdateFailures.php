<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping;

use Closure;
use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * What a stock push does when the platform refuses it. A listing or a channel leaves the stock
 * sweeps for good once it is marked, and nothing scheduled brings it back, so both are marked only
 * on an answer that cannot be a passing fault: everything else waits and is tried again.
 */
trait WithStockUpdateFailures
{
    public const int CONNECTION_GRACE_DAYS = 3;

    public const int CONNECTION_GAP_HOURS = 12;

    public const int SHORT_BAN_SECONDS = 10;

    public const int LASTING_REFUSAL_HOURS = 12;

    private int $connectionsThatWorked = 0;

    /**
     * @var list<array{0: CustomerSalesChannel, 1: PlatformTypeEnum, 2: string|null}>
     */
    private array $channelsPastTheGrace = [];

    /**
     * A push that failed is tried again a day later, or as soon as the stock changes. It never
     * waits when the push would lower what the listing advertises, or when nobody knows what the
     * listing advertises and we would send nothing: leaving that for a day is how a passing fault
     * turns into an oversold order. That exception ends once the listing has been refused for
     * LASTING_REFUSAL_HOURS, because what it advertises only changes on a push that succeeds: a
     * listing that is always refused would otherwise be sent in every sweep for ever.
     */
    protected function isWaitingAfterFailedPush(Portfolio $portfolio, ?Product $product, Closure $quantityToSend): bool
    {
        $lastFailAt    = $portfolio->stock_last_fail_updated_at;
        $lastSuccessAt = $portfolio->stock_last_updated_at;

        if (!$lastFailAt || ($lastSuccessAt && $lastFailAt->lte($lastSuccessAt))) {
            return false;
        }

        if ($product?->available_quantity_updated_at?->gt($lastFailAt)) {
            return false;
        }

        if ($lastFailAt->lt(now()->subDay())) {
            return false;
        }

        $quantity = (int) $quantityToSend();

        $wouldLowerTheListing = $portfolio->last_stock_value === null ? $quantity <= 0 : $quantity < (int) $portfolio->last_stock_value;

        return !$wouldLowerTheListing || $this->isRefusedForLong($portfolio);
    }

    /**
     * Refused for LASTING_REFUSAL_HOURS or more between two failed pushes, with no success since the
     * first. The stock logs are kept for two days, enough to still hold the previous daily try.
     */
    private function isRefusedForLong(Portfolio $portfolio): bool
    {
        return PlatformPortfolioLogs::where('portfolio_id', $portfolio->id)
            ->where('type', PlatformPortfolioLogsTypeEnum::UPDATE_STOCK)
            ->where('status', PlatformPortfolioLogsStatusEnum::FAIL)
            ->where('created_at', '<=', $portfolio->stock_last_fail_updated_at->copy()->subHours(self::LASTING_REFUSAL_HOURS))
            ->when($portfolio->stock_last_updated_at, fn ($query, $lastSuccessAt) => $query->where('created_at', '>', $lastSuccessAt))
            ->exists();
    }

    protected function markListingGone(Portfolio $portfolio, string $reason, bool $existsInPlatform = false): void
    {
        $portfolio->update([
            'platform_status'   => false,
            'exist_in_platform' => $existsInPlatform,
            'errors_response'   => ['message' => $reason],
        ]);

        CustomerSalesChannelsHydratePortfolios::dispatch($portfolio->customerSalesChannel);
    }

    protected function connectionWorks(CustomerSalesChannel $customerSalesChannel, PlatformTypeEnum $platform): void
    {
        $this->connectionsThatWorked++;

        $changes         = [];
        $notReadyReason  = $platform->value.'.not_ready_reason';
        $leftoverInState = fn (array $settings) => Arr::has($settings, 'stock_update.connection_failing') || Arr::get($settings, $notReadyReason);

        if ($customerSalesChannel->ban_stock_update_util) {
            $changes['ban_stock_update_util'] = null;
        }

        if ($leftoverInState($customerSalesChannel->settings ?? [])) {
            $settings = $customerSalesChannel->refresh()->settings ?? [];
            Arr::forget($settings, ['stock_update.connection_failing', $notReadyReason]);
            $changes['settings'] = $settings;
        }

        if ($changes) {
            $customerSalesChannel->update($changes);
        }
    }

    /**
     * One failed connection check can be a fault on the platform's side, so the channel is only
     * skipped for this run and the failure is kept in its settings. A run of failures that stopped
     * being checked for more than CONNECTION_GAP_HOURS (stock updates off, channel closed) proves
     * nothing and starts again. A channel failing for CONNECTION_GRACE_DAYS is put forward to be
     * marked, which markChannelsThatLostTheirConnection decides at the end of the sweep.
     */
    protected function connectionFailed(CustomerSalesChannel $customerSalesChannel, PlatformTypeEnum $platform, ?string $reason): void
    {
        $settings     = $customerSalesChannel->refresh()->settings ?? [];
        $lastFailedAt = Arr::get($settings, 'stock_update.connection_failing.last');
        $failingSince = $lastFailedAt && Carbon::parse($lastFailedAt)->gt(now()->subHours(self::CONNECTION_GAP_HOURS))
            ? Carbon::parse(Arr::get($settings, 'stock_update.connection_failing.since') ?? now())
            : now();

        data_set($settings, 'stock_update.connection_failing', [
            'since'  => $failingSince->toIso8601String(),
            'last'   => now()->toIso8601String(),
            'reason' => $reason,
        ]);

        $customerSalesChannel->update([
            'settings'              => $settings,
            'ban_stock_update_util' => now()->addSeconds(self::SHORT_BAN_SECONDS),
        ]);

        if ($failingSince->lte(now()->subDays(self::CONNECTION_GRACE_DAYS))) {
            $this->channelsPastTheGrace[] = [$customerSalesChannel, $platform, $reason];
        }
    }

    /**
     * A mark also stops the channel's orders from being fetched and its dispatches from being sent
     * back, and only a reconnection by the customer lifts it. So channels are marked only by the
     * scheduled sweep of every channel, and only when another channel of the platform answered in
     * that same run: if none did, the fault is the platform's or ours, not the customers'.
     * A TikTok channel keeps its state, since a channel that is not READY is offered the shop picker.
     */
    protected function markChannelsThatLostTheirConnection(bool $sweepOfEveryChannel): void
    {
        $channels = $this->channelsPastTheGrace;

        $this->channelsPastTheGrace = [];

        if (!$sweepOfEveryChannel || $this->connectionsThatWorked === 0) {
            return;
        }

        foreach ($channels as [$customerSalesChannel, $platform, $reason]) {
            $settings = $customerSalesChannel->refresh()->settings ?? [];
            Arr::forget($settings, 'stock_update.connection_failing');
            data_set($settings, $platform->value.'.not_ready_reason', $reason);

            $customerSalesChannel->update([
                'settings'              => $settings,
                'platform_status'       => false,
                'ban_stock_update_util' => null,
                ...($platform === PlatformTypeEnum::TIKTOK ? [] : [
                    'can_connect_to_platform' => false,
                    'state'                   => CustomerSalesChannelStateEnum::NOT_READY,
                ]),
            ]);
        }
    }
}
