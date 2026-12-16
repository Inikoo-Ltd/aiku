<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 11 May 2024 20:50:14 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Catalogue;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabsWithQuantity;
use App\Models\Catalogue\Collection;

enum CollectionTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabsWithQuantity;


    case SHOWCASE = 'showcase';
    case SALES = 'sales';
    case FAMILIES = 'families';
    case FAMILIES_ORDER = 'families_order';
    case PRODUCTS = 'products';
    case PRODUCTS_ORDER = 'products_order';
    case PRODUCT_SALES = 'product_sales';
    case COLLECTIONS = 'collections';
    case HISTORY = 'history';


    public function blueprint(Collection $parent): array
    {
        return match ($this) {
            CollectionTabsEnum::HISTORY => [
                'title' => __('History'),
                'icon'  => 'fal fa-clock',
                'type'  => 'icon',
                'align' => 'right',
            ],
            CollectionTabsEnum::SHOWCASE => [
                'title' => __('Details'),
                'icon'  => 'fas fa-info-circle',
            ],
            CollectionTabsEnum::SALES => [
                'title' => __('Sales'),
                'icon'  => 'fal fa-money-bill-wave',
            ],
            CollectionTabsEnum::FAMILIES => [
                'title' => __('Families')." ({$parent->stats->number_families})",
                'icon'  => 'fal fa-folder',
            ],
            CollectionTabsEnum::FAMILIES_ORDER => [
                'title' => __('Families order in website'),
                'icon'  => 'fal fa-sort-amount-down',
            ],
            CollectionTabsEnum::PRODUCTS => [
                'title' => __('Products')." ({$parent->stats->number_products})",
                'icon'  => 'fal fa-cube',
            ],
            CollectionTabsEnum::PRODUCTS_ORDER => [
                'title' => __('Products order in website'),
                'icon'  => 'fal fa-sort-amount-down',
            ],
            CollectionTabsEnum::PRODUCT_SALES => [
                'title' => __('Product sales'),
                'icon'  => 'fal fa-chart-line',
            ],
            CollectionTabsEnum::COLLECTIONS => [
                'title' => __('Collections')." ({$parent->stats->number_collections})",
                'icon'  => 'fal fa-album-collection',
            ],
        };
    }
}
