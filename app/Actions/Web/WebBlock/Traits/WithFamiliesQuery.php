<?php

/*
 * author Louis Perez
 * created on 11-06-2026-09h-42m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\Web\WebBlock\Traits;

use App\Helpers\WebsiteLanguage;
use App\Actions\Catalogue\ProductCategory\WithFamiliesFromParentCollections;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use Illuminate\Support\Facades\DB;

trait WithFamiliesQuery
{
    use WithFamiliesFromParentCollections;

    public function getFamilyList(Webpage $webpage, ?array $customSelect = null, bool $useCuratedOrder = false)
    {
        $families = null;

        $select = $customSelect ?? [
                'product_categories.code',
                'product_categories.web_images',
                'product_categories.offers_data',
                WebsiteLanguage::column('product_categories.name'),
                'image_id',
                'webpages.url',
                'webpages.canonical_url',
                'title'
            ];

        $yearlySalesSubquery = DB::table('product_category_time_series_records as ptsr')
            ->join('product_category_time_series as pts', 'ptsr.product_category_time_series_id', '=', 'pts.id')
            ->where('pts.frequency', 'yearly')
            ->where('ptsr.frequency', 'Y')
            ->selectRaw('pts.product_category_id, SUM(ptsr.sales_org_currency_external) as total_sales')
            ->groupBy('pts.product_category_id');

        if ($webpage->model instanceof ProductCategory) {
            $families = DB::table('product_categories')
                ->leftJoin('webpages', function ($join) {
                    $join->on('product_categories.id', '=', 'webpages.model_id')
                        ->where('webpages.model_type', 'ProductCategory');
                })
                ->when(
                    !$useCuratedOrder,
                    fn ($query) => $query->leftJoinSub($yearlySalesSubquery, 'yearly_sales', 'yearly_sales.product_category_id', '=', 'product_categories.id')
                )
                ->select($select)
                ->selectRaw('\''.request()->path().'\' as parent_url')
                ->where(function ($query) use ($webpage) {
                    if ($webpage->sub_type == WebpageSubTypeEnum::DEPARTMENT) {
                        $query->where('product_categories.department_id', $webpage->model_id)
                            ->orWhereIn('product_categories.id', $this->familyIdsFromParentCollections($webpage->model_id));
                    } else {
                        $query->where('product_categories.sub_department_id', $webpage->model_id);
                    }
                });
        } elseif ($webpage->model instanceof Collection) {
            $families = DB::table('product_categories')
                ->leftJoin('collection_has_models', function ($join) {
                    $join->on('collection_has_models.model_id', '=', 'product_categories.id')
                        ->where('collection_has_models.model_type', '=', 'ProductCategory');
                })
                ->leftJoin('webpages', function ($join) {
                    $join->on('product_categories.id', '=', 'webpages.model_id')
                        ->where('webpages.model_type', '=', 'ProductCategory');
                })
                ->when(
                    !$useCuratedOrder,
                    fn ($query) => $query->leftJoinSub($yearlySalesSubquery, 'yearly_sales', 'yearly_sales.product_category_id', '=', 'product_categories.id')
                )
                ->select(['product_categories.code', WebsiteLanguage::column('product_categories.name'), 'product_categories.image_id', 'product_categories.web_images', 'product_categories.offers_data', 'webpages.url', 'webpages.canonical_url', 'title'])
                ->selectRaw('\''.request()->path().'\' as parent_url')
                ->where('collection_has_models.collection_id', $webpage->model_id);
        }

        if (empty($families)) {
            return $families;
        }

        return $families
            ->where('product_categories.shop_id', $webpage->shop_id)
            ->where('product_categories.type', ProductCategoryTypeEnum::FAMILY)
            ->whereIn('product_categories.state', [ProductCategoryStateEnum::ACTIVE, ProductCategoryStateEnum::DISCONTINUING])
            ->where('show_in_website', true)
            ->whereNotNull('webpages.id')
            ->where('webpages.state', WebpageStateEnum::LIVE->value)
            ->whereNull('product_categories.deleted_at')
            ->whereNull('webpages.deleted_at')
            ->when(
                $useCuratedOrder,
                function ($query) use ($webpage) {
                    $query->when(
                        $webpage->model instanceof ProductCategory && $webpage->sub_type == WebpageSubTypeEnum::DEPARTMENT,
                        fn ($query) => $query->orderByRaw('CASE WHEN product_categories.department_id = ? THEN 0 ELSE 1 END', [$webpage->model_id])
                    )
                        ->when(
                            $webpage->model instanceof Collection,
                            fn ($query) => $query->orderByRaw('collection_has_models.position ASC NULLS LAST')
                        )
                        ->orderByRaw('product_categories.website_position ASC NULLS LAST')
                        ->orderByRaw('product_categories.created_at DESC');
                },
                function ($query) {
                    $query->orderByRaw('yearly_sales.total_sales DESC NULLS LAST')
                        ->orderByRaw('product_categories.created_at DESC');
                }
            );
    }
}
