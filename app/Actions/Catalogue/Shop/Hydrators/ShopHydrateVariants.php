<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 06-03-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Catalogue\Shop\Hydrators;

use App\Actions\Traits\WithEnumStats;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Enums\Catalogue\Product\ProductTradeConfigEnum;
use App\Models\Catalogue\Shop;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class ShopHydrateVariants implements ShouldBeUnique
{
    use AsAction;
    use WithEnumStats;

    public function getJobUniqueId(Shop $shop): string
    {
        return $shop->id;
    }
    public function handle(Shop $shop): void
    {

        $stats         = [
            'number_current_product_variants' => DB::table('products')
                ->where('products.is_main', true)
                ->where('products.shop_id', $shop->id)
                ->whereNull('products.deleted_at')
                ->join('products as product_variants', 'products.id', '=', 'product_variants.main_product_id')
                ->whereIn('product_variants.state', [ProductStateEnum::ACTIVE->value, ProductStateEnum::DISCONTINUING->value])
                ->count(),

            'number_products_with_variants' => DB::table('products')
                ->where('products.is_main', true)
                ->where('products.shop_id', $shop->id)
                ->whereNull('products.deleted_at')
                ->join('products as product_variants', 'products.id', '=', 'product_variants.main_product_id')
                ->distinct('products.id')
                ->count(),

            'number_current_products_with_variants' => DB::table('products')
                ->where('products.is_main', true)
                ->where('products.shop_id', $shop->id)
                ->whereNull('products.deleted_at')
                ->join('products as product_variants', 'products.id', '=', 'product_variants.main_product_id')
                ->whereIn('product_variants.state', [ProductStateEnum::ACTIVE->value, ProductStateEnum::DISCONTINUING->value])
                ->distinct('products.id')
                ->count(),
        ];

        $shop->stats()->update($stats);

    }

}
