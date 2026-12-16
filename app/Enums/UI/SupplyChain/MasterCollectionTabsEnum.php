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

    // case PRODUCTS = 'products';
    // case FAMILIES = 'families';
    // case COLLECTIONS = 'collections';

    case HISTORY = 'history';
    // case SHOP_COLLECTIONS = 'shop_collections';


    // public static function navigationWithStats(MasterCollection $masterCollection): array
    // {
    //     return collect(self::cases())->mapWithKeys(function ($case) use ($masterCollection) {
    //         $blueprint = $case->blueprint();

    //         if ($case == self::PRODUCTS) {
    //             $blueprint['number'] = $masterCollection->stats->number_current_master_products;
    //         } elseif ($case == self::FAMILIES) {
    //             $blueprint['number'] = $masterCollection->stats->number_current_master_families;
    //         } elseif ($case == self::COLLECTIONS) {
    //             $blueprint['number'] = $masterCollection->stats->number_current_master_collections;
    //         } elseif ($case == self::SHOP_COLLECTIONS) {
    //             $blueprint['number'] = $masterCollection->stats->number_collections;
    //         }

    //         return [$case->value => $blueprint];
    //     })->all();
    // }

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
            // MasterCollectionTabsEnum::FAMILIES => [
            //     'title' => __('Master Families'),
            //     'icon'  => 'fal fa-folder',
            // ],
            // MasterCollectionTabsEnum::PRODUCTS => [
            //     'title' => __('Master Products'),
            //     'icon'  => 'fal fa-cube',
            // ],
            // MasterCollectionTabsEnum::COLLECTIONS => [
            //     'title' => __('Master Collections'),
            //     'icon'  => 'fal fa-album-collection',
            // ],
            // MasterCollectionTabsEnum::SHOP_COLLECTIONS => [
            //     'align' => 'right',
            //     'title' => __('Shop Collections'),
            //     'icon'  => 'fal fa-store',
            // ],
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
