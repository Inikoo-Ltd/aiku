<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Dashboard;

use App\Enums\UI\Dashboard\PartnerSalesTypeEnum;
use App\Actions\Accounting\InvoiceCategory\GetInvoiceCategoryTimeSeriesStats;
use App\Actions\Ordering\Order\GetOrderBacklog;
use App\Actions\Catalogue\Shop\GetShopTimeSeriesStats;
use App\Actions\Comms\Mailshot\GetShopMailshotsSentStats;
use App\Actions\Dropshipping\Platform\GetPlatformTimeSeriesStats;
use App\Actions\Helpers\Brand\GetBrandTimeSeriesStats;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsObject;

class GetOrganisationDashboardTimeSeriesData
{
    use AsObject;

    public function handle(Organisation $organisation, $fromDate = null, $toDate = null, ?bool $useCache = null, PartnerSalesTypeEnum $partnerSales = PartnerSalesTypeEnum::EXTERNAL): array
    {
        $useCache = $useCache ?? true;

        if (!$useCache) {
            return $this->fetchData($organisation, $fromDate, $toDate, $partnerSales);
        }

        $cacheKey = $this->getCacheKey($organisation, $fromDate, $toDate, $partnerSales);

        return Cache::tags(["dashboard-org-{$organisation->id}"])
            ->remember($cacheKey, now()->addSeconds(300), function () use ($organisation, $fromDate, $toDate, $partnerSales) {
                return $this->fetchData($organisation, $fromDate, $toDate, $partnerSales);
            });
    }

    /**
     * Whether the figures most people open (no custom range, external sales) are cached.
     */
    public function hasDefaultCached(Organisation $organisation): bool
    {
        return Cache::tags(["dashboard-org-{$organisation->id}"])->has($this->getCacheKey($organisation, null, null, PartnerSalesTypeEnum::EXTERNAL));
    }

    protected function getCacheKey(Organisation $organisation, $fromDate, $toDate, PartnerSalesTypeEnum $partnerSales): string
    {
        [$normalizedFromDate, $normalizedToDate] = $this->normalizeDateBounds($fromDate, $toDate);

        return sprintf(
            'dashboard:org_timeseries:%s:%s:%s%s',
            $organisation->id,
            $normalizedFromDate,
            $normalizedToDate,
            ':'.$partnerSales->value
        );
    }

    protected function normalizeDateBounds($fromDate, $toDate): array
    {
        if (empty($fromDate) && empty($toDate)) {
            return ['all', 'all'];
        }

        return [
            $this->normalizeDateToken($fromDate),
            $this->normalizeDateToken($toDate),
        ];
    }

    protected function normalizeDateToken($date): string
    {
        if (empty($date)) {
            return 'open';
        }

        if ($date instanceof Carbon) {
            return $date->toDateString();
        }

        return Carbon::parse((string) $date)->toDateString();
    }

    protected function fetchData(Organisation $organisation, $fromDate, $toDate, PartnerSalesTypeEnum $partnerSales): array
    {
        $backlog = GetOrderBacklog::run($organisation, $partnerSales);

        return [
            'shops'             => GetOrderBacklog::addTo(GetShopTimeSeriesStats::run($organisation, $fromDate, $toDate, null, $partnerSales), $backlog['shops']),
            'invoiceCategories' => GetInvoiceCategoryTimeSeriesStats::run($organisation, $fromDate, $toDate, $partnerSales, $backlog['invoiceCategories']),
            'platforms'         => GetOrderBacklog::addTo(GetPlatformTimeSeriesStats::run($organisation, $fromDate, $toDate, $partnerSales), $backlog['platforms']),
            'brands'            => GetOrderBacklog::addTo(GetBrandTimeSeriesStats::run($organisation, $fromDate, $toDate, $partnerSales), $backlog['brands']),
            'mailshots'         => GetShopMailshotsSentStats::run($organisation, $fromDate, $toDate),
        ];
    }

    public static function clearCache(Organisation $organisation): void
    {
        Cache::tags(["dashboard-org-{$organisation->id}"])->flush();
    }
}
