<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Jul 2025 21:01:58 British Summer Time, Sheffield, UK
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product\Hydrators;

use App\Models\Catalogue\Product;
use App\Models\Masters\MasterAsset;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class ProductHydrateMarketingDimensionFromTradeUnits implements ShouldBeUnique
{
    use AsAction;

    public function getJobUniqueId(MasterAsset|Product $product): string
    {
        return class_basename($product).$product->id;
    }

    /**
     * A master asset counts as a bundle when it holds more than one of its trade unit, since the
     * pack is bigger than the unit whose dimensions the trade unit carries.
     */
    public function handle(MasterAsset|Product $product): void
    {
        $tradeUnits = $product->tradeUnits;

        if ($tradeUnits->count() != 1) {
            return;
        }

        $tradeUnit = $tradeUnits->first();

        $isBundle = $product instanceof MasterAsset || $product->is_bundle;

        if ($isBundle && (float) $tradeUnit->pivot->quantity > 1) {
            return;
        }

        if ($tradeUnit->marketing_dimensions) {
            $product->updateQuietly([
                'marketing_dimensions' => $tradeUnit->marketing_dimensions,
            ]);
        }
    }

    /**
     * The dimensions of one component are not the dimensions of the bundle that contains it,
     * so a product built from several trade units keeps whatever was set by hand and is
     * never given a component's measurements.
     */
    public function cameFromOneOfSeveralTradeUnits(Product $product): bool
    {
        if ($product->tradeUnits->count() < 2 || blank($product->marketing_dimensions)) {
            return false;
        }

        foreach ($product->tradeUnits as $tradeUnit) {
            if ($tradeUnit->marketing_dimensions == $product->marketing_dimensions) {
                return true;
            }
        }

        return false;
    }
}
