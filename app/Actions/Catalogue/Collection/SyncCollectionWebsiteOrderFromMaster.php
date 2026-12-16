<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Collection;

use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Models\Catalogue\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncCollectionWebsiteOrderFromMaster
{
    use AsAction;

    public function getJobUniqueId(Collection $collection): string
    {
        return (string) $collection->id;
    }

    /**
     * HELP-5247. Copies the hand picked product and family order of the master collection onto a
     * shop collection, matching each product and family to its master. Whatever the master has not
     * ordered loses its position. Skipped when the shop orders its collections itself.
     */
    public function handle(Collection $collection, bool $breakCache = true): void
    {
        if (!$collection->followsMasterWebsiteOrder()) {
            return;
        }

        $masterCollectionId = (int) $collection->master_collection_id;

        DB::table('collection_has_models')
            ->where('collection_id', $collection->id)
            ->where('model_type', 'Product')
            ->update([
                'position' => DB::raw(
                    '(select master_collection_product_positions.position from master_collection_product_positions'
                    .' join products on products.master_product_id = master_collection_product_positions.master_asset_id'
                    .' where products.id = collection_has_models.model_id'
                    .' and master_collection_product_positions.master_collection_id = '.$masterCollectionId.')'
                ),
            ]);

        DB::table('collection_has_models')
            ->where('collection_id', $collection->id)
            ->where('model_type', 'ProductCategory')
            ->update([
                'position' => DB::raw(
                    '(select master_collection_has_models.position from master_collection_has_models'
                    .' join product_categories on product_categories.master_product_category_id = master_collection_has_models.model_id'
                    .' where product_categories.id = collection_has_models.model_id'
                    ." and master_collection_has_models.model_type = 'MasterProductCategory'"
                    .' and master_collection_has_models.master_collection_id = '.$masterCollectionId.')'
                ),
            ]);

        if ($breakCache && $collection->webpage) {
            BreakWebpageCache::dispatch($collection->webpage);
        }
    }
}
