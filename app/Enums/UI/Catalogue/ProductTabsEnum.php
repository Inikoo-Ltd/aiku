<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 11 May 2024 20:49:54 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Catalogue;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum ProductTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case SHOWCASE = 'showcase';
    case EDIT_PAGE = 'edit_page';
    case SALES_ANALYSIS = 'sales_analysis';
    case CONTENT = 'content';
    case IMAGES = 'images';
    case SALES = 'sales';
    case CUSTOMERS = 'customers';
    case OFFERS = 'offers';
    case REVIEWS = 'reviews';


    case HISTORY = 'history';
    case STOCKS = 'stocks';
    case TRADE_UNITS = 'trade_units';
    case ORDERS = 'orders';
    case FAVOURITES = 'favourites';
    case REMINDERS = 'reminders';
    case ATTACHMENTS = 'attachments';


    public function blueprint(): array
    {
        return match ($this) {
            ProductTabsEnum::SHOWCASE => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt-fast',
            ],
            ProductTabsEnum::EDIT_PAGE => [
                'title' => __('Edit Page'),
                'icon'  => 'fal fa-browser',
            ],
            ProductTabsEnum::SALES => [
                'title' => __('Sales'),
                'icon'  => 'fal fa-money-bill-wave',
            ],
            ProductTabsEnum::SALES_ANALYSIS => [
                'title' => __('Sales'),
                'icon'  => 'fal fa-chart-line',
            ],
            ProductTabsEnum::ORDERS => [
                'title' => __('Orders'),
                'icon'  => 'fal fa-shopping-cart',
                'type'  => 'icon',
                'align' => 'right',
            ],
            ProductTabsEnum::HISTORY => [
                'title' => __('History'),
                'icon'  => 'fal fa-clock',
                'type'  => 'icon',
                'align' => 'right',
            ],

            ProductTabsEnum::STOCKS => [
                'title' => __('SKOs'),
                'icon'  => 'fal fa-box',
                'type'  => 'icon',
                'align' => 'right',
            ],
            ProductTabsEnum::TRADE_UNITS => [
                'title' => __('Trade units'),
                'icon'  => 'fal fa-atom',
                'type'  => 'icon',
                'align' => 'right',
            ],
            ProductTabsEnum::IMAGES => [
                'title' => __('Media'),
                'icon'  => 'fal fa-camera-retro',
            ],
            ProductTabsEnum::CONTENT => [
                'title' => __('Content'),
                'icon'  => 'fal fa-quote-left',
            ],
            ProductTabsEnum::REMINDERS => [
                'title' => __('Reminders'),
                'icon'  => 'fal fa-bell',
                'align' => 'right',
                'type'  => 'icon',
            ],
            ProductTabsEnum::FAVOURITES => [
                'title' => __('Favourites'),
                'icon'  => 'fal fa-heart',
                'align' => 'right',
                'type'  => 'icon',
            ],
            ProductTabsEnum::ATTACHMENTS => [
                'type'  => 'icon',
                'align' => 'right',
                'title' => __('Attachments'),
                'icon'  => 'fal fa-paperclip',
            ],
            ProductTabsEnum::CUSTOMERS => [
                'title' => __('Customers'),
                'icon'  => 'fal fa-user',
            ],
            ProductTabsEnum::OFFERS => [
                'title' => __('Offers'),
                'icon'  => 'fal fa-badge-percent',
            ],
            ProductTabsEnum::REVIEWS => [
                'title' => __('Reviews'),
                'icon'  => 'fal fa-star',
            ],
        };
    }
}
