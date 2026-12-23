<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 27 Apr 2023 16:37:19 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory\UI;

use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueAuthorisation;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Http\Resources\Catalogue\FamiliesResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Collection;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Masters\MasterProductCategory;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\Sorts\Sort;
use Illuminate\Database\Eloquent\Builder;

class IndexFamiliesNeedReviews extends OrgAction
{
    use WithCatalogueAuthorisation;

    public function handle(Group|Shop|ProductCategory|Organisation|Collection|MasterProductCategory $parent, $prefix = null): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('product_categories.name', $value)
                    ->orWhereStartWith('product_categories.code', $value);
            });
        });
        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(ProductCategory::class);

        $queryBuilder->leftJoin('shops', 'product_categories.shop_id', 'shops.id');
        $queryBuilder->leftJoin('organisations', 'product_categories.organisation_id', '=', 'organisations.id');
        $queryBuilder->leftJoin('master_product_categories as mpc', 'mpc.id', 'product_categories.master_product_category_id');
        $queryBuilder->leftJoin('webpages', function ($join) {
            $join->on('webpages.model_id', 'product_categories.id')
                ->where('webpages.model_type', class_basename(ProductCategory::class));
        });

        if ($parent instanceof Group) {
            $queryBuilder->where('product_categories.group_id', $parent->id);
        } elseif (class_basename($parent) == 'Shop') {
            $queryBuilder->where('product_categories.shop_id', $parent->id);
        } elseif (class_basename($parent) == 'Organisation') {
            $queryBuilder->where('product_categories.organisation_id', $parent->id);
        } elseif (class_basename($parent) == 'ProductCategory') {
            if ($parent->type == ProductCategoryTypeEnum::DEPARTMENT) {
                $queryBuilder->where('product_categories.department_id', $parent->id);
            } elseif ($parent->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
                $queryBuilder->where('product_categories.sub_department_id', $parent->id);
            } else {
                abort(419);
            }
        } elseif (class_basename($parent) == 'MasterProductCategory') {
            $queryBuilder->where('product_categories.master_product_category_id', $parent->id);
        }


        $inEnglish = fn (string $field) => "(shops.language_id <> (SELECT id FROM languages WHERE code = 'en') AND product_categories.$field <> '' AND product_categories.$field IN (mpc.$field, mpc.{$field}_i8n->>'en'))";

        $queryBuilder->where(function ($query) use ($inEnglish) {
            foreach (SyncTextFromMaster::TEXT_FIELDS as $field) {
                $query->orWhereRaw($inEnglish($field));
            }
            $query->orWhere(function ($subQuery) {
                $subQuery->where('product_categories.is_name_reviewed', false)
                    ->orWhereNull('product_categories.is_name_reviewed');
            })
            ->orWhere(function ($subQuery) {
                $subQuery->where('product_categories.is_description_title_reviewed', false)
                    ->orWhereNull('product_categories.is_description_title_reviewed');
            })
            ->orWhere(function ($subQuery) {
                $subQuery->where('product_categories.is_description_reviewed', false)
                    ->orWhereNull('product_categories.is_description_reviewed');
            })
            ->orWhere(function ($subQuery) {
                $subQuery->where('product_categories.is_description_extra_reviewed', false)
                    ->orWhereNull('product_categories.is_description_extra_reviewed');
            });
        });

        return $queryBuilder
            ->defaultSort('product_categories.code')
            ->select([
                'product_categories.id',
                'product_categories.slug',
                'product_categories.code',
                'product_categories.name',
                'product_categories.state',
                'product_categories.description',
                'product_categories.created_at',
                'product_categories.image_id',
                'product_categories.web_images',
                'product_categories.updated_at',
                'product_categories.is_name_reviewed',
                'product_categories.is_description_title_reviewed',
                'product_categories.is_description_reviewed',
                'product_categories.is_description_extra_reviewed',
                'product_category_stats.number_current_products',
                'shops.slug as shop_slug',
                'shops.code as shop_code',
                'shops.name as shop_name',
                'organisations.name as organisation_name',
                'organisations.slug as organisation_slug',
                'product_categories.master_product_category_id',
                'webpages.state as webpage_state',
                DB::raw(
                    "(
                    SELECT json_agg(json_build_object(
                        'id', c.id,
                        'slug', c.slug,
                        'code', c.code,
                        'name', c.name
                    ))
                    FROM collection_has_models chm
                    JOIN collections c ON chm.collection_id = c.id
                    WHERE chm.model_id = product_categories.id
                        AND chm.model_type = 'ProductCategory'
                        AND c.deleted_at IS NULL
                )::text as collections"
                ),
                'shops.settings as shop_settings',
                'mpc.name_updated_at',
                'mpc.description_updated_at',
                'mpc.description_title_updated_at',
                'mpc.extra_description_updated_at',
                DB::raw('concat_ws(\',\', '.implode(', ', array_map(fn (string $field) => "CASE WHEN {$inEnglish($field)} THEN '$field' END", SyncTextFromMaster::TEXT_FIELDS)).') as in_english_fields'),
            ])
            ->leftJoin('product_category_stats', 'product_categories.id', 'product_category_stats.product_category_id')
            ->where('product_categories.type', ProductCategoryTypeEnum::FAMILY)
            ->where('shops.state', '!=', ShopStateEnum::CLOSED->value)
            ->allowedSorts([
                'code',
                'name',
                'shop_code',
                'number_current_products',
                'is_name_reviewed',
                'is_description_title_reviewed',
                'is_description_extra_reviewed',
                'is_description_reviewed',
                'webpage_state',
                AllowedSort::custom(
                    'collections',
                    new class () implements Sort {
                        public function __invoke(Builder $query, bool $descending, string $property): void
                        {
                            $direction = $descending ? 'desc' : 'asc';
                            $query->orderBy(
                                DB::raw(
                                    "(
                                SELECT json_agg(c.name)
                                FROM collection_has_models chm
                                JOIN collections c ON chm.collection_id = c.id
                                WHERE chm.model_id = product_categories.id
                                AND chm.model_type = 'ProductCategory'
                                AND c.deleted_at IS NULL
                            )::text"
                                ),
                                $direction
                            );
                        }
                    }
                )
            ])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Group|Shop|ProductCategory|Organisation|Collection|MasterProductCategory $parent, ?array $modelOperations = null, $prefix = null, $canEdit = false): Closure
    {
        return function (InertiaTable $table) use ($parent, $modelOperations, $prefix, $canEdit) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix . 'Page');
            }

            $table
                ->defaultSort('code')
                ->withEmptyState(
                    [
                            'title' => __("No families need review"),
                            'count' => 0,
                    ]
                )


                ->withGlobalSearch()
                ->column(key: 'state', label: ['fal', 'fa-yin-yang'], type: 'icon')
                ->withModelOperations($modelOperations);

            if ($parent instanceof MasterProductCategory) {
                $table
                    ->column(key: 'shop_code', label: __('Shop'), canBeHidden: false, sortable: true, searchable: true);
            }

            $table
                ->column(key: 'image_thumbnail', label: '', type: 'avatar')
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'webpage_state', label:['fal', 'fa-browser'], tooltip: 'Webpage State', type: 'icon', canBeHidden: false, sortable: true, searchable: false)
                ->column(key: 'is_following_master', label: ['fab', 'fa-octopus-deploy'], type: 'icon')
                ->column(key: 'is_name_reviewed', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'is_description_title_reviewed', label: __('Description Title'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'is_description_reviewed', label: __('Description'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'is_description_extra_reviewed', label: __('Description Extra'), canBeHidden: false, sortable: true, searchable: true);
        };
    }

    public function jsonResponse(LengthAwarePaginator $families): AnonymousResourceCollection
    {
        return FamiliesResource::collection($families);
    }
    protected function getElementGroups($parent): array
    {
        return
            [
                'state' => [
                    'label'    => __('State'),
                    'elements' => array_merge_recursive(
                        ProductCategoryStateEnum::labels(),
                        ProductCategoryStateEnum::countFamily($parent)
                    ),
                    'engine'   => function ($query, $elements) {
                        $query->whereIn('product_categories.state', $elements);
                    }
                ]
            ];
    }
}
