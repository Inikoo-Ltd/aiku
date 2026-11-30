<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderPriceRequests;
use App\Actions\SysAdmin\User\NotifyUserOnChosenChannels;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use App\Notifications\PurchaseOrderPricesAskedByAgentNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * An agent asks for new prices line by line. The buyer gets one notice per order with all of them, once the agent has
 * asked nothing more on the order for QUIET_MINUTES (HELP-5030).
 *
 * Every request queues its own delayed job with a new token, and only the job holding the order's last token sends.
 * Each job also carries the time its burst started, so losing the cache can repeat a price but never lose one.
 */
class NotifyBuyerOfAgentPriceRequests
{
    use AsAction;

    public const int QUIET_MINUTES = 15;

    public static function schedule(PurchaseOrderTransaction $purchaseOrderTransaction, User $user): void
    {
        $purchaseOrder = $purchaseOrderTransaction->purchaseOrder;
        if (!NotifyBuyerOfAgentStageChange::tellsBuyer($purchaseOrder, $user)) {
            return;
        }

        $key     = self::cacheKey($purchaseOrder);
        $token   = (string) Str::ulid();
        $askedAt = $purchaseOrderTransaction->price_queried_at->getTimestamp();

        $startedAt = Cache::lock("$key:lock", 10)->block(5, function () use ($key, $token, $askedAt) {
            $startedAt = Cache::get($key)['started_at'] ?? $askedAt;
            Cache::put($key, ['token' => $token, 'started_at' => $startedAt], now()->addDay());

            return $startedAt;
        });

        self::dispatch($purchaseOrder, $token, $startedAt)->delay(now()->addMinutes(self::QUIET_MINUTES));
    }

    public function handle(PurchaseOrder $purchaseOrder, string $token, int $startedAt): bool
    {
        $key    = self::cacheKey($purchaseOrder);
        $isLast = Cache::lock("$key:lock", 10)->block(5, function () use ($key, $token) {
            if ((Cache::get($key)['token'] ?? $token) !== $token) {
                return false;
            }
            Cache::put($key, ['token' => $token, 'started_at' => null], now()->addDay());

            return true;
        });

        if (!$isLast) {
            return false;
        }

        $buyer = $purchaseOrder->buyer;
        if (!$buyer?->authTo("procurement.$purchaseOrder->organisation_id.view")) {
            return false;
        }

        $transactions = GetPurchaseOrderPriceRequests::waiting($purchaseOrder)
            ->filter(fn (PurchaseOrderTransaction $transaction) => $transaction->price_queried_at?->greaterThanOrEqualTo(Carbon::createFromTimestamp($startedAt))
                && NotifyBuyerOfAgentStageChange::tellsBuyer($purchaseOrder, $transaction->priceQueriedBy))
            ->values();

        if ($transactions->isEmpty()) {
            return false;
        }

        NotifyBuyerOfAgentStageChange::inLanguageOf($buyer, function () use ($purchaseOrder, $transactions, $buyer) {
            $notification = new PurchaseOrderPricesAskedByAgentNotification($purchaseOrder, $transactions);
            NotifyUserOnChosenChannels::run(
                $buyer,
                UserNotificationEnum::PURCHASE_ORDER_STAGE_BY_AGENT,
                $notification,
                $notification->title(),
                $notification->body(),
                $notification->url()
            );
        });

        return true;
    }

    private static function cacheKey(PurchaseOrder $purchaseOrder): string
    {
        return "purchase-order-price-requests:$purchaseOrder->id";
    }
}
