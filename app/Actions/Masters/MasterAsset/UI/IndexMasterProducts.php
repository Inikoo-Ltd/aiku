<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Dec 2024 03:11:12 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset\UI;

use App\Actions\Goods\UI\WithMasterCatalogueSubNavigation;
use App\Actions\OrgAction;
use App\Actions\Masters\MasterProductCategory\UI\GetMasterDepartmentNavigation;
use App\Actions\Masters\MasterProductCategory\UI\GetMasterFamilyNavigation;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterFamily;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterDepartment;
use App\Actions\Masters\MasterProductCategory\WithMasterDepartmentSubNavigation;
use App\Actions\Masters\MasterProductCategory\WithMasterFamilySubNavigation;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Masters\MasterShop\GetMasterShopCurrenciesRate;
use App\Actions\Masters\MasterShop\UI\ShowMasterShop;
use App\Actions\Traits\Authorisations\WithMastersAuthorisation;
use App\Actions\Traits\WithLineTaxCategories;
use App\Enums\Catalogue\MasterProductCategory\MasterProductCategoryTypeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\UI\Catalogue\MasterProductsTabsEnum;
use App\Http\Resources\Masters\MasterProductsPricingResource;
use App\Http\Resources\Masters\MasterProductsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Helpers\Currency;
use App\Enums\Masters\MasterAsset\MasterAssetPriceTipStatusEnum;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterAssetPriceTip;
use App\Models\Masters\MasterProductCategory;
use App\Models\Masters\MasterShop;
use App\Models\SysAdmin\Group;
use App\Services\QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use App\Http\Resources\Api\Dropshipping\OpenShopsInMasterShopResource;
use App\Actions\Catalogue\Shop\UI\IndexOpenShopsInMasterShop;
use Illuminate\Support\Collection;

class IndexMasterProducts extends OrgAction
{
    use WithMasterCatalogueSubNavigation;
    use WithMasterDepartmentSubNavigation;
    use WithMasterFamilySubNavigation;
    use WithMastersAuthorisation;
    use WithLineTaxCategories;

    private Group|MasterShop|MasterProductCategory $parent;


    public function getElementGroups(Group|MasterShop|MasterProductCategory $parent): array
    {
        $activeMasterProducts       = 0;
        $discontinuedMasterProducts = 0;

        if ($parent instanceof MasterShop || $parent instanceof MasterProductCategory) {
            $activeMasterProducts       = $parent->stats->number_current_master_assets;
            $discontinuedMasterProducts = $parent->stats->number_master_assets - $parent->stats->number_current_master_assets;
        }


        return [
            'status' => [
                'label'    => __('Status'),
                'elements' => [
                    'active'       => [
                        __('Active'),
                        $activeMasterProducts
                    ],
                    'discontinued' => [
                        __('Discontinued/Not for sale'),
                        $discontinuedMasterProducts
                    ],
                ],
                'default' => 'active',

                'engine' => function ($query, $elements) {
                    if (in_array('discontinued', $elements)) {
                        $query->where('master_assets.status', false);
                    } else {
                        $query->where('master_assets.status', true);
                    }
                }

            ],

            /**
             * A master product is standard rated unless `tax_category` overrides it, which is
             * how tea is zero rated. No counts: they would cost a scan of every master.
             */
            'tax' => [
                'label'    => __('Tax'),
                'elements' => [
                    'overridden' => [__('Reduced or zero rated'), null],
                    'standard'   => [__('Standard rate'), null],
                ],

                'engine' => function ($query, $elements) {
                    if (in_array('overridden', $elements) && !in_array('standard', $elements)) {
                        $query->whereRaw("master_assets.tax_category::text not in ('{}', '[]', 'null')");
                    } elseif (in_array('standard', $elements) && !in_array('overridden', $elements)) {
                        $query->whereRaw("master_assets.tax_category::text in ('{}', '[]', 'null')");
                    }
                }

            ],

        ];
    }

    /**
     * @return array{total: int, active: int, discontinued: int, incomplete: int}|null
     */
    public function getProductStats(Group|MasterShop|MasterProductCategory $parent): ?array
    {
        if ($parent instanceof Group) {
            return null;
        }

        $query = MasterAsset::query();

        if ($parent instanceof MasterShop) {
            $query->where('master_assets.master_shop_id', $parent->id);
        } else {
            $query->where(match ($parent->type) {
                MasterProductCategoryTypeEnum::FAMILY     => 'master_assets.master_family_id',
                MasterProductCategoryTypeEnum::DEPARTMENT => 'master_assets.master_department_id',
                default                                   => 'master_assets.master_sub_department_id',
            }, $parent->id);

            if ($parent->type != MasterProductCategoryTypeEnum::FAMILY) {
                $query->where('master_assets.is_main', true);
            }
        }

        GetMasterProductChecklist::make()->whereIncomplete($query);

        return [
            'total'        => $parent->stats->number_master_assets,
            'active'       => $parent->stats->number_current_master_assets,
            'discontinued' => $parent->stats->number_master_assets - $parent->stats->number_current_master_assets,
            'incomplete'   => $query->count(),
        ];
    }

    public function handle(Group|MasterShop|MasterProductCategory $parent, $prefix = null, $filterInVariant = null, $sortByIndex = false): Collection|LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereStartWith('master_assets.code', $value)
                    ->orWhereStartWith('master_assets.name', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $isSalesTab = $prefix === IndexMasterProductsSales::PREFIX;

        $isBulkEditTab = $prefix === MasterProductsTabsEnum::BULK_EDIT->value;

        $queryBuilder = QueryBuilder::for(MasterAsset::class)
            ->with(['products.shop'])
            ->leftJoin(
                'master_asset_stats',
                'master_assets.id',
                '=',
                'master_asset_stats.master_asset_id'
            )
            ->leftJoin('groups', 'master_assets.group_id', '=', 'groups.id')
            ->leftJoin('currencies', 'groups.currency_id', '=', 'currencies.id');

        if (!$isSalesTab) {
            $queryBuilder
                ->leftJoin(
                    'master_product_categories as departments',
                    'departments.id',
                    '=',
                    'master_assets.master_department_id'
                )
                ->leftJoin(
                    'master_product_categories as sub_departments',
                    'sub_departments.id',
                    '=',
                    'master_assets.master_sub_department_id'
                )
                ->leftJoin(
                    'master_product_categories as families',
                    'families.id',
                    '=',
                    'master_assets.master_family_id'
                )
                ->leftJoin(
                    'master_variants as master_variant',
                    'master_variant.id',
                    '=',
                    'master_assets.master_variant_id'
                );
        }

        foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
            $queryBuilder->whereElementGroup(
                key: $key,
                allowedElements: array_keys($elementGroup['elements']),
                engine: $elementGroup['engine'],
                prefix: $prefix,
                default: $elementGroup['default'] ?? null,
            );
        }

        $selects = [
            'master_assets.id',
            'master_assets.code',
            'master_assets.name',
            'master_assets.slug',
            'master_assets.status',
            'master_assets.price',
            'master_assets.unit',
            'master_assets.units',
            'master_assets.rrp',
            'master_assets.tax_preset',
            'master_assets.web_images',
            'master_asset_stats.number_current_assets as used_in',
            'currencies.code as currency_code',
            'master_assets.health_rank',
        ];

        if (!$isSalesTab) {
            array_push(
                $selects,
                'departments.slug as master_department_slug',
                'departments.code as master_department_code',
                'departments.name as master_department_name',
                'sub_departments.slug as master_sub_department_slug',
                'sub_departments.code as master_sub_department_code',
                'sub_departments.name as master_sub_department_name',
                'families.slug as master_family_slug',
                'families.code as master_family_code',
                'families.name as master_family_name',
                'master_variant.slug as variant_slug',
                'master_variant.slug as variant_code',
                'master_assets.is_variant_leader as is_variant_leader',
            );
        }

        if ($prefix === IndexMasterProductsSales::PREFIX) {
            // Use reusable time series aggregation method
            $timeSeriesData = $queryBuilder->withTimeSeriesAggregation(
                timeSeriesTable: 'master_asset_time_series',
                timeSeriesRecordsTable: 'master_asset_time_series_records',
                foreignKey: 'master_asset_id',
                aggregateColumns: [
                    'sales_grp_currency_external' => 'sales_grp_currency_external',
                    'invoices'                    => 'invoices',
                    'sold'                        => 'sold',
                ],
                frequency: TimeSeriesFrequencyEnum::DAILY->value,
                prefix: $prefix,
            );

            $selects[] = $timeSeriesData['selectRaw']['sales_grp_currency_external'];
            $selects[] = $timeSeriesData['selectRaw']['sales_grp_currency_external_ly'];
            $selects[] = $timeSeriesData['selectRaw']['invoices'];
            $selects[] = $timeSeriesData['selectRaw']['invoices_ly'];
            $selects[] = $timeSeriesData['selectRaw']['sold'];
        }

        /** The bulk edit tab edits the texts in place, so it needs them in the row. */
        if ($isBulkEditTab) {
            array_push(
                $selects,
                'master_assets.description',
                'master_assets.description_extra',
            );
        }

        $queryBuilder->select($selects);

        if ($prefix === MasterProductsTabsEnum::INDEX->value) {
            GetMasterProductChecklist::make()->addSelects($queryBuilder);
        }

        /** The Info cell shows the trade unit composition, same as the pricing tab. */
        if ($isBulkEditTab) {
            $queryBuilder->selectSub(
                "select string_agg(trade_units.code || ' ×' || trim_scale(model_has_trade_units.quantity), ', ' order by trade_units.code)
                 from model_has_trade_units
                 join trade_units on trade_units.id = model_has_trade_units.trade_unit_id
                 where model_has_trade_units.model_type = 'MasterAsset'
                   and model_has_trade_units.model_id = master_assets.id",
                'trade_units_label'
            );
            $queryBuilder->selectSub(
                "select max(model_has_trade_units.trade_unit_id)
                 from model_has_trade_units
                 where model_has_trade_units.model_type = 'MasterAsset'
                   and model_has_trade_units.model_id = master_assets.id
                 having count(*) = 1",
                'single_trade_unit_id'
            );
        }

        // PARENT FILTER ONLY
        if ($parent instanceof Group) {
            $queryBuilder
                ->where('master_assets.group_id', $parent->id)
                ->leftJoin(
                    'master_shops',
                    'master_shops.id',
                    '=',
                    'master_assets.master_shop_id'
                )
                ->addSelect([
                    'master_shops.slug as master_shop_slug',
                    'master_shops.code as master_shop_code',
                    'master_shops.name as master_shop_name',
                ]);
        } elseif ($parent instanceof MasterShop) {
            $queryBuilder->where(
                'master_assets.master_shop_id',
                $parent->id
            );
        } elseif ($parent instanceof MasterProductCategory) {
            match ($parent->type) {
                MasterProductCategoryTypeEnum::FAMILY =>
                $queryBuilder->where(
                    'master_assets.master_family_id',
                    $parent->id
                ),

                MasterProductCategoryTypeEnum::DEPARTMENT =>
                $queryBuilder->where(
                    'master_assets.master_department_id',
                    $parent->id
                ),

                default =>
                $queryBuilder->where(
                    'master_assets.master_sub_department_id',
                    $parent->id
                ),
            };
        } else {
            abort(419);
        }

        if ($filterInVariant) {
            if ($filterInVariant == 'none') {
                $queryBuilder->whereNull('master_assets.master_variant_id');
            } else {
                $queryBuilder->whereNull('master_assets.master_variant_id')->orWhere('master_assets.master_variant_id', $filterInVariant);
            }
            $queryBuilder->where('master_assets.status', true); // Only fetch MasterAssets that are used as a material for Variant
        } elseif ($parent instanceof MasterProductCategory && $parent->type != MasterProductCategoryTypeEnum::FAMILY) {
            $queryBuilder->where('master_assets.is_main', true);
        }

        $queryBuilder->addSelect('master_assets.mismatch_detected');

        $queryBuilder = $queryBuilder
            ->when(
                $sortByIndex && $parent instanceof MasterProductCategory,
                function ($query) {
                    $query
                        ->orderBy('master_assets.index_under_master_family')
                        ->orderBy('master_assets.code');
                },
                function ($query) {
                    $query
                        ->orderBy('master_assets.code');
                }
            )
            ->allowedSorts([
                'code',
                'name',
                'price',
                'used_in',
                'sales_grp_currency_external',
                'invoices',
                'sold',
                'variant_slug',
                'master_department_code',
                'master_sub_department_code',
                'master_family_code',
                'used_in',
                'health_rank',
            ])
            ->allowedFilters([$globalSearch]);

        if ($sortByIndex && $parent instanceof MasterProductCategory) {
            return $queryBuilder
                ->addSelect('master_assets.index_under_master_family')
                ->get();
        }

        return $queryBuilder
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    /**
     * The pricing tab's support props cost ~16 queries, so they are only computed when
     * the pricing tab is actually shown: eager on a full pricing-tab load, optional
     * otherwise (fetched by the page via partial reload when switching to the tab).
     */
    protected function wrapPricingSupportProp(\Closure $value): mixed
    {
        return $this->tab === MasterProductsTabsEnum::PRICING->value ? $value() : Inertia::optional($value);
    }

    private ?Collection $pricingCurrenciesRate = null;

    protected function getPricingCurrenciesRate(): Collection
    {
        return $this->pricingCurrenciesRate ??= GetMasterShopCurrenciesRate::run($this->parent instanceof MasterShop ? $this->parent : $this->parent->masterShop);
    }

    public function tableStructure(Group|MasterShop|MasterProductCategory $parent, ?array $modelOperations = null, $prefix = null, $sales = false, $sortByIndex = false): \Closure
    {
        return function (InertiaTable $table) use ($modelOperations, $prefix, $parent, $sales, $sortByIndex) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            /** The bulk edit tab: one row per product, only the fields it makes sense to edit in bulk. */
            if ($prefix == MasterProductsTabsEnum::BULK_EDIT->value) {
                $table
                    ->withGlobalSearch()
                    ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true)
                    ->column(key: 'name', label: __('Info'), canBeHidden: false, sortable: true, searchable: true)
                    ->column(key: 'description', label: __('Description'), canBeHidden: false)
                    ->column(key: 'description_extra', label: __('Extra description'), canBeHidden: false)
                    ->column(key: 'units', label: __('Units'), canBeHidden: false)
                    ->column(key: 'tax_preset', label: __('Tax'), canBeHidden: false, align: 'right')
                    ->defaultSort('code');

                return;
            }

            if ($sales) {
                $table->betweenDates(['date']);
            }

            foreach ($this->getElementGroups($parent) as $key => $elementGroup) {
                $table->elementGroup(
                    key: $key,
                    label: $elementGroup['label'],
                    elements: $elementGroup['elements'],
                    default: $elementGroup['default'] ?? null,
                );
            }

            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withEmptyState(
                    [
                        'title' => __("No master shops found"),
                        'count' => $parent->stats->number_master_assets,
                    ],
                );

            if ($parent instanceof Group) {
                $table->column('master_shop_code', __('Shop'), sortable: !$sortByIndex);
                $table->column('master_department_code', __('Department'), sortable: !$sortByIndex);
                $table->column('master_family_code', __('Family'), sortable: !$sortByIndex);
            }



            if ($sales) {
                $table
                    ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: !$sortByIndex, searchable: true)
                    ->column(key: 'invoices', label: __('Invoices'), canBeHidden: false, sortable: !$sortByIndex, searchable: true, align: 'right')
                    ->column(key: 'sold', label: __('Sold'), canBeHidden: false, sortable: !$sortByIndex, align: 'right')
                    ->column(key: 'sales_grp_currency_external', label: __('Sales'), canBeHidden: false, sortable: !$sortByIndex, searchable: true, align: 'right')
                    ->column(key: 'sales_grp_currency_external_delta', label: __('Δ 1Y'), canBeHidden: false, align: 'right')
                    ->column(key: 'health_rank', label: __('Health'), canBeHidden: false, sortable: !$sortByIndex, type: 'icon');
            } else {
                $isIndexTab = $prefix === MasterProductsTabsEnum::INDEX->value;

                if (!$isIndexTab) {
                    $table->column(key: 'status_icon', label: '', type: 'icon');
                }

                $table
                    ->column(key: 'image_thumbnail', label: '', type: 'avatar')
                    ->column(key: 'code', label: __('Code'), sortable: !$sortByIndex);
                $table->column(key: 'variant_slug', label: __('Variant'), sortable: !$sortByIndex);


                $table
                    ->column(key: 'name', label: __('Name'), sortable: !$sortByIndex)
                    ->column(key: 'unit', label: __('Unit'), sortable: !$sortByIndex);

                if (! $parent instanceof MasterProductCategory) {
                    $table
                        ->column(key: 'master_department_code', label: __('M. Department'), sortable: !$sortByIndex)
                        ->column(key: 'master_sub_department_code', label: __('M. Sub-department'), sortable: !$sortByIndex)
                        ->column(key: 'master_family_code', label: __('M. Family'), sortable: !$sortByIndex);
                }

                if ($isIndexTab) {
                    $table
                        ->column(key: 'price', label: __('Price'), sortable: !$sortByIndex, align: 'right')
                        ->column(key: 'stock', label: __('Stock'), tooltip: __('Stock available in the open shops, each organisation counted once'), align: 'right')
                        ->column(key: 'status', label: __('Status'))
                        ->column(key: 'checklist', label: __('Information'), tooltip: __('Product information written on the master for all the shops'));
                }

                $table
                    ->column(key: 'used_in', label: __('Used in'), tooltip: __('Current products with this master'), sortable: !$sortByIndex)
                    ->column(key: 'actions', label: __('Actions'), sortable: false)
                    ->defaultSort('code');
            }
        };
    }

    public function jsonResponse(LengthAwarePaginator $masterAssets): AnonymousResourceCollection
    {
        return MasterProductsResource::collection($masterAssets);
    }

    public function htmlResponse(LengthAwarePaginator $masterAssets, ActionRequest $request): Response
    {
        $title = __('Master products');

        $icon            = '';
        $model           = null;
        $afterTitle      = null;
        $iconRight       = null;
        $subNavigation   = null;
        $familyId        = null;
        $shopsData       = null;
        $modelNavigation = [];

        $exception       = [MasterProductsTabsEnum::PRICING];

        if ($this->parent instanceof Group) {
            $model      = '';
            $icon       = [
                'icon'  => ['fal', 'fa-cube'],
                'title' => $title
            ];
            $afterTitle = [
                'label' => __('In group')
            ];
            $iconRight  = [
                'icon' => 'fal fa-city',
            ];
        } elseif ($this->parent instanceof MasterShop) {
            $masterShop    = $this->parent;
            $exception     = [];
            $subNavigation = $this->getMasterShopNavigation($this->parent);
            $title         = $this->parent->name;
            $model         = '';
            $icon          = [
                'icon'  => ['fal', 'fa-store-alt'],
                'title' => __('Master shop')
            ];
            $afterTitle    = [
                'label' => __('Master Products')
            ];
            $iconRight     = [
                'icon' => 'fal fa-cube',
            ];
            $shopsData     = OpenShopsInMasterShopResource::collection(IndexOpenShopsInMasterShop::run($masterShop, 'shops'));
        } elseif ($this->parent instanceof MasterProductCategory) {
            $masterShop = $this->parent->masterShop;
            if ($this->parent->type == MasterProductCategoryTypeEnum::DEPARTMENT) {
                $subNavigation   = $this->getMasterDepartmentSubNavigation($this->parent);
                $modelNavigation = GetMasterDepartmentNavigation::run($this->parent, $request);
                $exception       = [];

                $title           = $this->parent->name;
                $icon            = [
                    'icon'  => ['fal', 'fa-folder-tree'],
                    'title' => __('Master Department')
                ];
                $afterTitle      = [
                    'label' => __('Master Products')
                ];
                $iconRight       = [
                    'icon' => 'fal fa-cube',
                ];
            } elseif ($this->parent->type == MasterProductCategoryTypeEnum::FAMILY) {
                // TODO FOLLOW THIS AND PLACE IT UNDER ALL X IN SHOPS
                $familyId        = $this->parent->id;
                $subNavigation   = $this->getMasterFamilySubNavigation($this->parent);
                $title           = $this->parent->name;
                $model           = '';
                $icon            = [
                    'icon'  => ['fal', 'fa-folder'],
                    'title' => __('Master family')
                ];
                $afterTitle      = [
                    'label' => __('Master Products')
                ];
                $iconRight       = [
                    'icon' => 'fal fa-cube',
                ];
                $modelNavigation = GetMasterFamilyNavigation::run($this->parent, $request);
                $exception       = [MasterProductsTabsEnum::SALES];
            }
            $shopsData = OpenShopsInMasterShopResource::collection(IndexOpenShopsInMasterShop::run($masterShop, 'shops'));
        }

        $isFamily = $this->parent instanceof MasterProductCategory && $this->parent->type == MasterProductCategoryTypeEnum::FAMILY;

        $hasPricing        = $this->parent instanceof MasterProductCategory || $this->parent instanceof MasterShop;
        $tabsNavigation    = MasterProductsTabsEnum::navigationExcept($exception);
        if ($this->parent instanceof MasterShop) {
            $tabsNavigation[MasterProductsTabsEnum::PRICING->value] = [
                'title'  => __('Price tips'),
                'icon'   => 'fal fa-money-bill',
                'number' => MasterAssetPriceTip::where('status', MasterAssetPriceTipStatusEnum::OPEN)
                    ->whereHas('masterAsset', fn ($query) => $query->where('master_shop_id', $this->parent->id)->where('status', true)->where('is_main', true))
                    ->count(),
            ];
        }

        $actions = [];

        if ($isFamily) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'create',
                'key'     => 'add-family',
                'tooltip' => __('Add a master product to this family'),
                'label'   => __('Master product'),
            ];
        }


        $response = Inertia::render(
            'Masters/MasterProducts',
            [
                'breadcrumbs'             => $this->getBreadcrumbs(
                    $this->parent,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'              => $modelNavigation,
                'title'                   => $title,
                'familyId'                => $familyId,
                'currency'                => $this->parent instanceof Group ? $this->parent->currency->code : $this->parent->group->currency->code,
                'storeProductRoute'       => $isFamily ? [
                    'name'       => 'grp.models.master_family.store-assets',
                    'parameters' => [
                        'masterFamily' => $this->parent->id,
                    ]
                ] : [],
                'pageHead'                => [
                    'title'         => $title,
                    'color'         => '#0284c7',
                    'icon'          => $icon,
                    'model'         => $model,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'subNavigation' => $subNavigation,
                    'actions'       =>  $actions,
                ],
                'variantSlugs'            => $masterAssets->pluck('variant_slug')->filter()->unique()->mapWithKeys(fn ($slug) => [$slug => productCodeToHexCode($slug)]),
                'masterProductCategoryId' => $this->parent instanceof MasterProductCategory ? $this->parent->id : null,
                'pricingMajorCurrencies'  => $hasPricing
                    ? collect(($this->parent instanceof MasterShop ? $this->parent : $this->parent->masterShop)->price_exchanges ?? [])
                        ->filter(fn (array $exchangeData) => $exchangeData['is_major'] ?? false)
                        ->keys()
                        ->values()
                    : null,
                'pricingCurrencies'       => $hasPricing
                    ? $this->wrapPricingSupportProp(fn () => $this->getPricingCurrenciesRate())
                    : null,
                'pricingCostRates'        => $hasPricing
                    ? $this->wrapPricingSupportProp(
                        fn () => $this->getPricingCurrenciesRate()
                            ->keys()
                            ->mapWithKeys(function (string $currencyCode) {
                                $currency = Currency::where('code', $currencyCode)->first();

                                return [
                                    $currencyCode => $currency
                                        ? GetCurrencyExchange::run($this->parent->group->currency, $currency)
                                        : null
                                ];
                            })
                    )
                    : null,
                'partnerPricingMeta'      => $hasPricing && GetMasterAssetsPartnerPricing::appliesTo($this->parent instanceof MasterShop ? $this->parent : $this->parent->masterShop)
                    ? $this->wrapPricingSupportProp(fn () => GetMasterAssetsPartnerPricing::run($this->parent instanceof MasterShop ? $this->parent : $this->parent->masterShop, collect())['meta'] ?? null)
                    : null,
                'editable_table'          => false,
                'shopsData'               => $shopsData,
                'hide_bulk_edit'          => false,
                'productStats'            => fn () => $this->getProductStats($this->parent),
                'taxPresetOptions'        => $this->getTaxPresetOptions([]),
                'tabs' => [
                    'current'    => $this->tab,
                    'navigation' => $tabsNavigation,
                ],
                MasterProductsTabsEnum::INDEX->value => $this->tab == MasterProductsTabsEnum::INDEX->value ?
                    fn () => MasterProductsResource::collection($masterAssets)
                    : Inertia::optional(fn () => MasterProductsResource::collection($masterAssets)),

                MasterProductsTabsEnum::SALES->value => $this->tab == MasterProductsTabsEnum::SALES->value ?
                    fn () => MasterProductsResource::collection(IndexMasterProducts::run($this->parent, prefix: MasterProductsTabsEnum::SALES->value))
                    : Inertia::optional(fn () => MasterProductsResource::collection(IndexMasterProducts::run($this->parent, prefix: MasterProductsTabsEnum::SALES->value))),

                MasterProductsTabsEnum::BULK_EDIT->value => $this->tab == MasterProductsTabsEnum::BULK_EDIT->value ?
                    fn () => MasterProductsResource::collection(IndexMasterProducts::run($this->parent, prefix: MasterProductsTabsEnum::BULK_EDIT->value))
                    : Inertia::optional(fn () => MasterProductsResource::collection(IndexMasterProducts::run($this->parent, prefix: MasterProductsTabsEnum::BULK_EDIT->value))),

                MasterProductsTabsEnum::PRICING->value => $hasPricing
                    ? ($this->tab == MasterProductsTabsEnum::PRICING->value ?
                        fn () => MasterProductsPricingResource::collection(IndexMasterProductsPricing::run($this->parent, MasterProductsTabsEnum::PRICING->value))
                        : Inertia::optional(fn () => MasterProductsPricingResource::collection(IndexMasterProductsPricing::run($this->parent, MasterProductsTabsEnum::PRICING->value))))
                    : null,

            ]
        )
        ->table($this->tableStructure($this->parent, prefix: MasterProductsTabsEnum::INDEX->value))
        ->table($this->tableStructure($this->parent, prefix: MasterProductsTabsEnum::SALES->value, sales: true))
        ->table($this->tableStructure($this->parent, prefix: MasterProductsTabsEnum::BULK_EDIT->value));

        if ($hasPricing) {
            $response->table(
                IndexMasterProductsPricing::make()->tableStructure($this->parent, prefix: MasterProductsTabsEnum::PRICING->value)
            );
        }

        return $response;
    }

    public function getBreadcrumbs(Group|MasterShop|MasterProductCategory $parent, string $routeName, array $routeParameters, ?string $suffix = null): array
    {
        $headCrumb = function (array $routeParameters, ?string $suffix) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Master products'),
                        'icon'  => 'fal fa-bars'
                    ],
                    'suffix' => $suffix
                ],
            ];
        };

        return match ($routeName) {
            'grp.masters.master_shops.show.master_products.index',
            'grp.masters.master_shops.show.master_products.sales' => array_merge(
                ShowMasterShop::make()->getBreadcrumbs($parent),
                $headCrumb([
                    'name'       => $routeName,
                    'parameters' => Arr::only($routeParameters, ['masterShop']),
                ], $suffix),
            ),

            // Master family routes (index and sales variants)
            'grp.masters.master_shops.show.master_family.missing_image.families',
            'grp.masters.master_shops.show.master_family.mismatch_detected.master_products.index',
            'grp.masters.master_shops.show.master_departments.show.master_sub_departments.master_families.master_products.index',
            'grp.masters.master_shops.show.master_families.master_products.index',
            'grp.masters.master_shops.show.master_departments.show.master_families.show.master_products.index',
            'grp.masters.master_shops.show.master_sub_departments.master_families.master_products.index',
            'grp.masters.master_shops.show.master_family.mismatch_detected.master_products.sales',
            'grp.masters.master_shops.show.master_departments.show.master_sub_departments.master_families.master_products.sales',
            'grp.masters.master_shops.show.master_families.master_products.sales',
            'grp.masters.master_shops.show.master_departments.show.master_families.show.master_products.sales',
            'grp.masters.master_shops.show.master_sub_departments.master_families.master_products.sales' => array_merge(
                ShowMasterFamily::make()->getBreadcrumbs($parent, $routeName, $routeParameters),
                $headCrumb([
                    'name'       => $routeName,
                    'parameters' => $routeParameters,
                ], $suffix),
            ),

            'grp.masters.master_shops.show.master_departments.show.master_products.index',
            'grp.masters.master_shops.show.master_departments.show.master_products.sales' => array_merge(
                ShowMasterDepartment::make()->getBreadcrumbs(
                    $parent->masterShop,
                    $parent,
                    $routeName,
                    $routeParameters
                ),
                $headCrumb([
                    'name'       => $routeName,
                    'parameters' => $routeParameters,
                ], $suffix)
            ),

            default => [],
        };
    }

    public function inMasterShop(MasterShop $masterShop, ActionRequest $request): LengthAwarePaginator
    {
        $group        = group();
        $this->parent = $masterShop;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterShop, prefix: MasterProductsTabsEnum::INDEX->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterFamilyInMasterDepartmentInMasterShop(MasterShop $masterShop, MasterProductCategory $masterDepartment, MasterProductCategory $masterFamily, ActionRequest $request): LengthAwarePaginator
    {
        $group = group();

        $this->parent = $masterFamily;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterFamily, prefix: MasterProductsTabsEnum::INDEX->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterFamilyInMasterSubDepartmentInMasterDepartment(MasterShop $masterShop, MasterProductCategory $masterDepartment, MasterProductCategory $masterSubDepartment, MasterProductCategory $masterFamily, ActionRequest $request): LengthAwarePaginator
    {
        $group = group();

        $this->parent = $masterFamily;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterFamily, prefix: MasterProductsTabsEnum::INDEX->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterFamilyInMasterSubDepartment(MasterShop $masterShop, MasterProductCategory $masterSubDepartment, MasterProductCategory $masterFamily, ActionRequest $request): LengthAwarePaginator
    {
        $group = group();

        $this->parent = $masterFamily;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterFamily, prefix: MasterProductsTabsEnum::INDEX->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterFamilyInMasterShop(MasterShop $masterShop, MasterProductCategory $masterFamily, ActionRequest $request): LengthAwarePaginator
    {
        $group = group();

        $this->parent = $masterFamily;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterFamily, prefix: MasterProductsTabsEnum::INDEX->value);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterFamilyInMasterShopFilterInVariant(MasterShop $masterShop, MasterProductCategory $masterFamily, string $filterInVariant, ActionRequest $request): LengthAwarePaginator
    {
        $group = group();

        $this->parent = $masterFamily;
        $this->initialisationFromGroup($group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle(parent: $masterFamily, prefix: MasterProductsTabsEnum::INDEX->value, filterInVariant: $filterInVariant);
    }
    /** @noinspection PhpUnusedParameterInspection */
    public function inMasterDepartmentInMasterShop(MasterShop $masterShop, MasterProductCategory $masterDepartment, ActionRequest $request): LengthAwarePaginator
    {
        $this->parent = $masterDepartment;
        $this->initialisationFromGroup($masterDepartment->group, $request)->withTab(MasterProductsTabsEnum::values());

        return $this->handle($masterDepartment, prefix: MasterProductsTabsEnum::INDEX->value);
    }

}
