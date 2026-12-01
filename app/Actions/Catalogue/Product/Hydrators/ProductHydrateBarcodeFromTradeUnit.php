<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 02-07-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Catalogue\Product\Hydrators;

use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateProductsWithDuplicatedBarcode;
use App\Actions\Traits\Hydrators\WithWeightFromTradeUnits;
use App\Models\Catalogue\Product;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ProductHydrateBarcodeFromTradeUnit implements ShouldBeUnique
{
    use AsAction;
    use WithWeightFromTradeUnits;

    public function getJobUniqueId(Product $product): string
    {
        return $product->id;
    }

    public function handle(Product $product): void
    {
        if ($product->is_bundle) {
            return;
        }

        /** A barcode chosen by hand on the master, or on this product, is never overwritten here. */
        if ($product->independent_barcode || !$product->is_single_trade_unit || $product->masterProduct?->independent_barcode) {
            return;
        }

        $barcode = $product->tradeUnits()->first()?->barcode;

        if ($product->barcode === $barcode) {
            return;
        }

        $product->update(['barcode' => $barcode]);
        $product->portfolios()->update(['barcode' => $barcode]);

        ShopHydrateProductsWithDuplicatedBarcode::dispatch($product->shop)->delay(2);
    }

}
