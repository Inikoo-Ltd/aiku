<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterCollection\UI;

use App\Http\Resources\Catalogue\CollectionFamilyWebsiteOrderResource;
use App\Models\Masters\MasterCollection;
use App\Models\Masters\MasterProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetMasterCollectionFamiliesOrder
{
    use AsObject;

    public function handle(MasterCollection $masterCollection, bool $canEdit): array
    {
        $masterFamilies = $this->getMasterFamilies($masterCollection);

        return [
            'id'               => $masterCollection->id,
            'data'             => CollectionFamilyWebsiteOrderResource::collection($masterFamilies),
            'editable'         => $canEdit,
            'is_master'        => true,
            'number_uncurated' => $masterFamilies->whereNull('position')->count(),
            'payload_key'      => 'master_families',
            'route_save_order' => [
                'name'       => 'grp.models.master_collection.families_order.update',
                'parameters' => [
                    'masterCollection' => $masterCollection->id,
                ],
            ],
        ];
    }

    /**
     * @return EloquentCollection<int, MasterProductCategory>
     */
    public function getMasterFamilies(MasterCollection $masterCollection): EloquentCollection
    {
        return $this->masterFamiliesQuery($masterCollection)
            ->select([
                'master_product_categories.id',
                'master_product_categories.slug',
                'master_product_categories.code',
                'master_product_categories.name',
                'master_product_categories.web_images',
                'master_product_categories.created_at',
                'master_collection_has_models.position',
            ])
            ->selectRaw('(select departments.name from master_product_categories as departments where departments.id = master_product_categories.master_department_id) as department_name')
            ->selectRaw('(select master_product_category_stats.number_current_master_assets_type_product from master_product_category_stats where master_product_category_stats.master_product_category_id = master_product_categories.id) as number_products')
            ->orderByRaw('master_collection_has_models.position ASC NULLS LAST')
            ->orderByRaw('master_product_categories.website_position ASC NULLS LAST')
            ->orderBy('master_product_categories.created_at', 'desc')
            ->orderBy('master_product_categories.id', 'desc')
            ->get();
    }

    /**
     * @return Builder<MasterProductCategory>
     */
    public function masterFamiliesQuery(MasterCollection $masterCollection): Builder
    {
        return MasterProductCategory::query()
            ->join('master_collection_has_models', function ($join) use ($masterCollection) {
                $join->on('master_product_categories.id', '=', 'master_collection_has_models.model_id')
                    ->where('master_collection_has_models.model_type', 'MasterProductCategory')
                    ->where('master_collection_has_models.master_collection_id', $masterCollection->id);
            })
            ->where('master_product_categories.status', true);
    }
}
