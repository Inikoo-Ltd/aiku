<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Helpers\Dashboard;

use App\Models\Accounting\Invoice;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Invoices arrive every couple of minutes while a dashboard is opened a few times an hour, so clearing
 * the caches on every invoice left almost every load recalculating. The first invoice after a clear
 * schedules one for a minute after its own time series jobs are due; the invoices in between ride on it.
 */
class InvalidateDashboardCaches
{
    use AsObject;

    public const int DELAY_SECONDS = 60;

    public function handle(Invoice $invoice, int $hydratorsDelay = 0): void
    {
        $delay = self::DELAY_SECONDS + $hydratorsDelay;

        foreach (["dashboard-group-{$invoice->group_id}", "dashboard-org-{$invoice->organisation_id}", "dashboard-shop-{$invoice->shop_id}"] as $tag) {
            if (Cache::add(FlushDashboardCache::pendingKey($tag), true, $delay * 5)) {
                FlushDashboardCache::dispatch($tag)->delay($delay);
            }
        }
    }
}
