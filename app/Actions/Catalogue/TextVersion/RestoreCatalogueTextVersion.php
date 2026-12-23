<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 18 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\TextVersion;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategory;
use App\Actions\OrgAction;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * Putting an older text back counts as checked by hand: master edits leave a restored field alone
 * (CatalogueTextVersion::restoredFields), although they do overwrite text somebody only typed.
 * The master change then waits in the Master changed list instead.
 */
class RestoreCatalogueTextVersion extends OrgAction
{
    public function handle(Product|ProductCategory $model, CatalogueTextVersion $version): Product|ProductCategory
    {
        abort_unless($version->model_type === $model->getMorphClass() && $version->model_id === $model->id, 404);

        $data = [$version->field => $version->text, 'is_'.$version->field.'_reviewed' => true];

        $restored = RecordCatalogueTextVersion::as(
            CatalogueTextVersion::SOURCE_RESTORE,
            fn () => $model instanceof Product
                ? UpdateProduct::make()->action($model, $data)
                : UpdateProductCategory::make()->action($model, $data)
        );

        CheckCatalogueTextVersions::clearNeedsLocalCheck($restored, [$version->field]);

        return $restored;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "products.{$this->shop->id}.edit",
            "web.{$this->shop->id}.edit",
            'group-webmaster.edit',
            'masters.edit',
        ]);
    }

    public function inProduct(Product $product, CatalogueTextVersion $version, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromShop($product->shop, $request);
        $this->handle($product, $version);

        return response()->json(['text' => $version->text]);
    }

    public function inProductCategory(ProductCategory $productCategory, CatalogueTextVersion $version, ActionRequest $request): JsonResponse
    {
        $this->initialisationFromShop($productCategory->shop, $request);
        $this->handle($productCategory, $version);

        return response()->json(['text' => $version->text]);
    }
}
