<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 22 Jun 2026 14:02:45 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Lorisleiva\Actions\Concerns\AsAction;

class CloseDiscontinuedWebpage
{
    use AsAction;

    public function handle(Webpage $webpage): array
    {
        if (!($webpage->model instanceof Product || $webpage->model instanceof ProductCategory)) {
            return [
                'error' => 'model_not_product_or_product_category '.get_class($webpage->model)
            ];
        }

        if ($webpage->model instanceof ProductCategory && $webpage->model->type !== ProductCategoryTypeEnum::FAMILY) {
            return [
                'error' => 'product_category_not_family'
            ];
        }


        if ($webpage->state !== WebpageStateEnum::LIVE) {
            return [
                'error' => 'webpage_not_live'
            ];
        }


        /** @var Product|ProductCategory $model */
        $model                = $webpage->model;
        $nearestParentWebpage = $this->resolveNearestLiveParent($model);

        if (!$nearestParentWebpage) {
            return [
                'error' => 'no_live_redirect_target'
            ];
        }

        CloseWebpage::make()->action($webpage, [
            'redirect_type' => RedirectTypeEnum::PERMANENT,
            'to_webpage_id' => $nearestParentWebpage->id
        ]);

        return [
            'redirect_to' => $nearestParentWebpage->canonical_url
        ];
    }

    /**
     * The page a closed product or category page should send visitors to: its family (when that has something for
     * sale), sub-department or department, the first whose page is live, else the home page. Also offered as the
     * suggested redirect when staff close or delete a page by hand (HELP-5257).
     */
    public function resolveNearestLiveParent(ProductCategory|Product $target): ?Webpage
    {
        $parents = [];

        if ($target instanceof Product) {
            $parents[] = $target->family;
        }

        $parents[] = $target->subDepartment;
        $parents[] = $target->department;

        foreach ($parents as $parent) {
            if (
                !$parent
                || $parent->state === ProductCategoryStateEnum::DISCONTINUED
                || !$parent->webpage
                || $parent->webpage->state !== WebpageStateEnum::LIVE
                || ($parent->type === ProductCategoryTypeEnum::FAMILY && !$this->hasProductsForSale($parent, $target instanceof Product ? $target->id : null))
            ) {
                continue;
            }

            return $parent->webpage;
        }

        // Fallsback to storefront; a shop without a live website has nowhere to redirect to
        $storefront = $target->shop->website?->storefront;

        return $storefront?->state === WebpageStateEnum::LIVE ? $storefront : null;
    }

    /**
     * Whether the family page lists anything, by the rules of the storefront's family product list (WithIrisProductsInWebpage)
     */
    private function hasProductsForSale(ProductCategory $family, ?int $closingProductId): bool
    {
        return Product::where('products.family_id', $family->id)
            ->when($closingProductId, fn ($query) => $query->where('products.id', '!=', $closingProductId))
            ->join('webpages', 'webpages.id', '=', 'products.webpage_id')
            ->where('webpages.state', WebpageStateEnum::LIVE)
            ->where('products.price', '>', 0)
            ->where(fn ($query) => $query->where(fn ($query) => $query->where('products.is_minion_variant', false)->where('products.is_for_sale', true))
                ->orWhere('products.is_variant_leader', true))
            ->where(fn ($query) => $query->whereNull('products.variant_id')->orWhere('products.is_variant_leader', true))
            ->exists();
    }

}
