<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterCollection\UI;

use App\Http\Resources\Catalogue\CollectionProductWebsiteOrderResource;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetMasterCollectionProductsOrder
{
    use AsObject;

    public function handle(MasterCollection $masterCollection, bool $canEdit): array
    {
        $masterProducts = $this->getMasterProducts($masterCollection);

        return [
            'id'               => $masterCollection->id,
            'data'             => CollectionProductWebsiteOrderResource::collection($masterProducts),
            'editable'         => $canEdit,
            'is_master'        => true,
            'number_uncurated' => $masterProducts->whereNull('position')->count(),
            'payload_key'      => 'master_products',
            'route_save_order' => [
                'name'       => 'grp.models.master_collection.products_order.update',
                'parameters' => [
                    'masterCollection' => $masterCollection->id,
                ],
            ],
        ];
    }

    /**
     * The master products a shop collection following this master can list: the ones attached
     * directly and the ones of its master families, in the order set here.
     *
     * @return EloquentCollection<int, MasterAsset>
     */
    public function getMasterProducts(MasterCollection $masterCollection): EloquentCollection
    {
        return $this->masterProductsQuery($masterCollection)
            ->leftJoin('master_collection_product_positions', function ($join) use ($masterCollection) {
                $join->on('master_collection_product_positions.master_asset_id', '=', 'master_assets.id')
                    ->where('master_collection_product_positions.master_collection_id', $masterCollection->id);
            })
            ->select([
                'master_assets.id',
                'master_assets.slug',
                'master_assets.code',
                'master_assets.name',
                'master_assets.web_images',
                'master_assets.is_for_sale',
                'master_assets.created_at',
                'master_collection_product_positions.position',
            ])
            ->selectRaw("(case when exists (select 1 from master_collection_has_models where master_collection_has_models.master_collection_id = ? and master_collection_has_models.model_type = 'MasterAsset' and master_collection_has_models.model_id = master_assets.id) then 'direct' else 'indirect' end) as link_type", [$masterCollection->id])
            ->selectRaw('(select master_product_categories.code from master_product_categories where master_product_categories.id = master_assets.master_family_id) as family_code')
            ->orderByRaw('master_collection_product_positions.position ASC NULLS LAST')
            ->orderBy('master_assets.created_at', 'desc')
            ->orderBy('master_assets.id', 'desc')
            ->get();
    }

    /**
     * @return Builder<MasterAsset>
     */
    public function masterProductsQuery(MasterCollection $masterCollection): Builder
    {
        return MasterAsset::query()
            ->where('master_assets.status', true)
            ->where(function ($query) {
                $query->where('master_assets.is_minion_variant', false)
                    ->orWhere('master_assets.is_variant_leader', true);
            })
            ->where(function ($query) use ($masterCollection) {
                $query->whereIn('master_assets.id', function ($direct) use ($masterCollection) {
                    $direct->select('model_id')
                        ->from('master_collection_has_models')
                        ->where('master_collection_id', $masterCollection->id)
                        ->where('model_type', 'MasterAsset');
                })->orWhereIn('master_assets.master_family_id', function ($families) use ($masterCollection) {
                    $families->select('model_id')
                        ->from('master_collection_has_models')
                        ->where('master_collection_id', $masterCollection->id)
                        ->where('model_type', 'MasterProductCategory');
                });
            });
    }
}
