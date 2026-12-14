<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Collection\UI;

use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Http\Resources\Catalogue\CollectionProductWebsiteOrderResource;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\Product;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCollectionProductsOrder
{
    use AsObject;

    public function handle(Collection $collection, bool $canEdit): array
    {
        $products      = $this->getProducts($collection);
        $followsMaster = $collection->followsMasterProductOrder();

        return [
            'id'                  => $collection->id,
            'data'                => CollectionProductWebsiteOrderResource::collection($products),
            'editable'            => $canEdit && !$followsMaster,
            'follows_master'      => $followsMaster,
            'number_uncurated'    => $products->whereNull('position')->count(),
            'payload_key'         => 'products',
            'shop_settings_route' => [
                'name'       => 'grp.org.shops.show.settings.edit',
                'parameters' => [
                    'organisation' => $collection->organisation->slug,
                    'shop'         => $collection->shop->slug,
                ],
            ],
            'route_save_order' => [
                'name'       => 'grp.models.collection.products_order.update',
                'parameters' => [
                    'collection' => $collection->id,
                ],
            ],
        ];
    }

    /**
     * The products the collection webpage can list, in the order it lists them by default.
     *
     * @return EloquentCollection<int, Product>
     */
    public function getProducts(Collection $collection): EloquentCollection
    {
        return Product::query()
            ->join('collection_has_models', function ($join) use ($collection) {
                $join->on('products.id', '=', 'collection_has_models.model_id')
                    ->where('collection_has_models.model_type', 'Product')
                    ->where('collection_has_models.collection_id', $collection->id);
            })
            ->where(function ($query) {
                $query->where('products.is_minion_variant', false)
                    ->orWhere('products.is_variant_leader', true);
            })
            ->whereIn('products.state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING])
            ->select([
                'products.id',
                'products.slug',
                'products.code',
                'products.name',
                'products.web_images',
                'products.available_quantity',
                'products.is_for_sale',
                'products.created_at',
                'collection_has_models.position',
                'collection_has_models.type as link_type',
            ])
            ->selectRaw('(select product_categories.code from product_categories where product_categories.id = products.family_id) as family_code')
            ->orderByRaw('collection_has_models.position ASC NULLS LAST')
            ->orderBy('products.created_at', 'desc')
            ->orderBy('products.id', 'desc')
            ->get();
    }
}
