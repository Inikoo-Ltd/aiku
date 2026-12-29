<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 24 Jun 2025 13:03:07 Malaysia Time, Sheffield, United Kingdom
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpage;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class BreakWebpageCache extends OrgAction implements ShouldBeUnique
{
    use AsAction;
    use WithWebEditAuthorisation;

    public string $jobQueue = 'urgent';

    public int $jobTries = 5;

    public array $jobBackoff = [5, 15, 30, 60];

    public function getJobUniqueId(?Webpage $webpage, bool $includeChildren = false, bool $purgeEdge = true): string
    {
        $slug = 'empty';
        if ($webpage) {
            $slug = $webpage->slug;
        }

        return $slug.'-'.$includeChildren.'-'.$purgeEdge;
    }

    /**
     * $purgeEdge false is for changes logged-out visitors never see (offers), see BanVarnishWebpage.
     */
    public function handle(?Webpage $webpage, bool $includeChildren = false, bool $purgeEdge = true): void
    {
        if (!$webpage) {
            return;
        }

        ShowIrisWebpage::forgetWebpageCache($webpage);

        BanVarnishWebpage::run($webpage, null, $purgeEdge);
        PurgeVarnishWebpageUrl::run($webpage, null, $purgeEdge);

        if ($webpage->model instanceof ProductCategory) {
            /** @var ProductCategory $productCategory */
            $productCategory = $webpage->model;

            if ($productCategory->type == ProductCategoryTypeEnum::FAMILY) {
                $this->breakFamilyListingsCache($productCategory, $purgeEdge);
            }

            if ($includeChildren) {
                foreach ($this->getProductWebpages($productCategory) as $productWebpage) {
                    BreakWebpageCache::dispatch($productWebpage, false, $purgeEdge);
                }
            }
        }
    }

    /**
     * A department can hold thousands of products, so their webpages are read in one query with only
     * the columns the queued job needs.
     *
     * @return EloquentCollection<int, Webpage>
     */
    public function getProductWebpages(ProductCategory $productCategory): EloquentCollection
    {
        $productCategoryColumn = match ($productCategory->type) {
            ProductCategoryTypeEnum::DEPARTMENT => 'department_id',
            ProductCategoryTypeEnum::SUB_DEPARTMENT => 'sub_department_id',
            ProductCategoryTypeEnum::FAMILY => 'family_id',
        };

        return Webpage::where('model_type', 'Product')
            ->whereIn('model_id', Product::where($productCategoryColumn, $productCategory->id)->select('id'))
            ->get(['id', 'slug']);
    }

    /**
     * The family lists on department, sub-department and collection pages are built while those
     * pages render and then cached whole for hours, so a family that has just gone live - or been
     * renamed, closed, moved or deleted - only reaches them once their own cache is dropped too.
     */
    public function breakFamilyListingsCache(ProductCategory $family, bool $purgeEdge = true): void
    {
        foreach ($this->getFamilyListingWebpages($family) as $listingWebpage) {
            BreakWebpageCache::dispatch($listingWebpage, false, $purgeEdge);
        }
    }

    /**
     * Every webpage of a product category, not just the one it points at: a department also has a
     * families-overview page, and both list its families.
     */
    public function breakProductCategoryWebpagesCache(?ProductCategory $productCategory): void
    {
        if (!$productCategory) {
            return;
        }

        foreach ($productCategory->webpages as $webpage) {
            BreakWebpageCache::dispatch($webpage, false);
        }
    }

    /**
     * @return EloquentCollection<int, Webpage>
     */
    public function getFamilyListingWebpages(ProductCategory $family): EloquentCollection
    {
        $collectionIds = DB::table('collection_has_models')
            ->where('model_type', 'ProductCategory')
            ->where('model_id', $family->id)
            ->pluck('collection_id');

        $productCategoryIds = DB::table('model_has_collections')
            ->where('model_type', 'ProductCategory')
            ->whereIn('collection_id', $collectionIds)
            ->pluck('model_id')
            ->merge([$family->sub_department_id, $family->department_id])
            ->filter()
            ->unique()
            ->values();

        if ($productCategoryIds->isEmpty() && $collectionIds->isEmpty()) {
            return new EloquentCollection();
        }

        return Webpage::where('shop_id', $family->shop_id)
            ->where(function ($query) use ($productCategoryIds, $collectionIds) {
                $query
                    ->where(
                        fn ($listedBy) => $listedBy
                            ->where('model_type', 'ProductCategory')
                            ->whereIn('model_id', $productCategoryIds)
                    )
                    ->orWhere(
                        fn ($listedBy) => $listedBy
                            ->where('model_type', 'Collection')
                            ->whereIn('model_id', $collectionIds)
                    );
            })
            ->get();
    }

    public function asController(Webpage $webpage, ActionRequest $request): void
    {
        $this->initialisationFromShop($webpage->shop, $request);

        $this->handle($webpage);
        PurgeCloudflareWebsitePages::purgeNow($webpage->website);
    }
}
