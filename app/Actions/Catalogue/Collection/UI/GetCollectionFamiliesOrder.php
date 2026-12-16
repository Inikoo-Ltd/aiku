<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Collection\UI;

use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Http\Resources\Catalogue\CollectionFamilyWebsiteOrderResource;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\ProductCategory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCollectionFamiliesOrder
{
    use AsObject;

    public function handle(Collection $collection, bool $canEdit): array
    {
        $families      = $this->getFamilies($collection);
        $followsMaster = $collection->followsMasterWebsiteOrder();

        return [
            'id'                  => $collection->id,
            'data'                => CollectionFamilyWebsiteOrderResource::collection($families),
            'editable'            => $canEdit && !$followsMaster,
            'follows_master'      => $followsMaster,
            'number_uncurated'    => $families->whereNull('position')->count(),
            'payload_key'         => 'families',
            'shop_settings_route' => [
                'name'       => 'grp.org.shops.show.settings.edit',
                'parameters' => [
                    'organisation' => $collection->organisation->slug,
                    'shop'         => $collection->shop->slug,
                ],
            ],
            'route_save_order' => [
                'name'       => 'grp.models.collection.families_order.update',
                'parameters' => [
                    'collection' => $collection->id,
                ],
            ],
        ];
    }

    /**
     * The families the collection webpage family blocks can list, in the order they list them.
     *
     * @return EloquentCollection<int, ProductCategory>
     */
    public function getFamilies(Collection $collection): EloquentCollection
    {
        return ProductCategory::query()
            ->join('collection_has_models', function ($join) use ($collection) {
                $join->on('product_categories.id', '=', 'collection_has_models.model_id')
                    ->where('collection_has_models.model_type', 'ProductCategory')
                    ->where('collection_has_models.collection_id', $collection->id);
            })
            ->where('product_categories.type', ProductCategoryTypeEnum::FAMILY)
            ->whereIn('product_categories.state', [ProductCategoryStateEnum::ACTIVE, ProductCategoryStateEnum::DISCONTINUING])
            ->select([
                'product_categories.id',
                'product_categories.slug',
                'product_categories.code',
                'product_categories.name',
                'product_categories.web_images',
                'product_categories.created_at',
                'collection_has_models.position',
            ])
            ->selectRaw('(select departments.name from product_categories as departments where departments.id = product_categories.department_id) as department_name')
            ->selectRaw('(select product_category_stats.number_current_products from product_category_stats where product_category_stats.product_category_id = product_categories.id) as number_products')
            ->orderByRaw('collection_has_models.position ASC NULLS LAST')
            ->orderByRaw('product_categories.website_position ASC NULLS LAST')
            ->orderBy('product_categories.created_at', 'desc')
            ->orderBy('product_categories.id', 'desc')
            ->get();
    }
}
