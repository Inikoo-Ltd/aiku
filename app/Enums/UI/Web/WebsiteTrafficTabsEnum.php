<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Enums\UI\Web;

use App\Actions\Web\Website\PruneWebsitePageViews;
use App\Actions\Web\Website\PruneWebsiteVisitors;
use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

/**
 * The tabs of Website analytics > Traffic (INI-717). Overview holds the performance cards and the
 * table tabs of `WebsitePerformanceTablesEnum`, which use the `table` query parameter instead of `tab`.
 */
enum WebsiteTrafficTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case OVERVIEW      = 'overview';
    case VISITORS      = 'visitors';
    case PAGE_VIEWS    = 'page_views';
    case JOURNEY       = 'journey';

    public function blueprint(): array
    {
        return match ($this) {
            WebsiteTrafficTabsEnum::OVERVIEW => [
                'title'   => __('Overview'),
                'icon'    => 'fal fa-tachometer-alt-fast',
                'tooltip' => __('Traffic and conversions of the website for the selected interval, with the webpages behind them.'),
            ],
            WebsiteTrafficTabsEnum::VISITORS => [
                'title'   => __('Visitors'),
                'icon'    => 'fal fa-users',
                'tooltip' => __('Every visitor of the last :days days with where they came from, from Aiku tracking.', ['days' => PruneWebsiteVisitors::RETENTION_DAYS]),
            ],
            WebsiteTrafficTabsEnum::PAGE_VIEWS => [
                'title'   => __('Page views'),
                'icon'    => 'fal fa-eye',
                'tooltip' => __('Every page view of the last :days days, from Aiku tracking.', ['days' => PruneWebsitePageViews::RETENTION_DAYS]),
            ],
            WebsiteTrafficTabsEnum::JOURNEY => [
                'title'   => __('Customer journey'),
                'icon'    => 'fal fa-route',
                'tooltip' => __('The last pages a customer opened before each order placed on the website, step by step, from Aiku tracking.'),
            ],
        };
    }
}
