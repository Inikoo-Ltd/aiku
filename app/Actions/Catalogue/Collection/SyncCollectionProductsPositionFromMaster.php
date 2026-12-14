<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Collection;

use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Models\Catalogue\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncCollectionProductsPositionFromMaster
{
    use AsAction;

    public function getJobUniqueId(Collection $collection): string
    {
        return (string) $collection->id;
    }

    /**
     * HELP-5247. Copies the hand picked product order of the master collection onto a shop
     * collection, matching each product to its master product. Products the master has not
     * ordered lose their position. Skipped when the shop orders its collection products itself.
     */
    public function handle(Collection $collection, bool $breakCache = true): void
    {
        if (!$collection->followsMasterProductOrder()) {
            return;
        }

        DB::table('collection_has_models')
            ->where('collection_id', $collection->id)
            ->where('model_type', 'Product')
            ->update([
                'position' => DB::raw(
                    '(select master_collection_product_positions.position from master_collection_product_positions'
                    .' join products on products.master_product_id = master_collection_product_positions.master_asset_id'
                    .' where products.id = collection_has_models.model_id'
                    .' and master_collection_product_positions.master_collection_id = '.(int) $collection->master_collection_id.')'
                ),
            ]);

        if ($breakCache && $collection->webpage) {
            BreakWebpageCache::dispatch($collection->webpage);
        }
    }
}
