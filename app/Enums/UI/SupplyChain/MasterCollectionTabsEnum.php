<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 23-06-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Enums\UI\SupplyChain;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;
use App\Models\Masters\MasterCollection;

enum MasterCollectionTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;


    case SHOWCASE = 'showcase';
    case IMAGES = 'images';
    case SALES = 'sales';
    case FAMILIES_ORDER = 'families_order';
    case PRODUCTS_ORDER = 'products_order';

    case HISTORY = 'history';

    public function blueprint(): array
    {
        return match ($this) {
            MasterCollectionTabsEnum::SALES => [
                'title' => __('Sales'),
                'icon'  => 'fal fa-money-bill-wave',
            ],
            MasterCollectionTabsEnum::FAMILIES_ORDER => [
                'title' => __('Families order in website'),
                'icon'  => 'fal fa-sort-amount-down',
            ],
            MasterCollectionTabsEnum::PRODUCTS_ORDER => [
                'title' => __('Products order in website'),
                'icon'  => 'fal fa-sort-amount-down',
            ],
            MasterCollectionTabsEnum::HISTORY => [
                'align' => 'right',
                'type'  => 'icon',
                'title' => __('Changelog'),
                'icon'  => 'fal fa-clock',

            ],
            MasterCollectionTabsEnum::SHOWCASE => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt-fast',
            ],

            MasterCollectionTabsEnum::IMAGES => [
               'title' => __('Media'),
               'icon'  => 'fal fa-camera-retro',
            ],
        };
    }
}
