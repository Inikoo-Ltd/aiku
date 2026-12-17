<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 25 May 2025 18:35:50 Central Indonesia Time, Plane KL-Shanghai
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Catalogue\Shop\UI\ShowCatalogue;
use App\Actions\Catalogue\WithCollectionSubNavigation;
use App\Actions\Catalogue\WithDepartmentSubNavigation;
use App\Actions\Catalogue\WithFamilySubNavigation;
use App\Actions\Catalogue\Product\GetProductsNeedReviewBadgeData;
use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Actions\Masters\MasterAsset\GetMasterUpdatedBadgeData;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueAuthorisation;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Catalogue\ProductsTabsEnum;
use App\Http\Resources\Catalogue\ProductsResource;
use App\Http\Resources\Catalogue\ExternalShop\ProductInExternalShopResource;
use App\Exports\Catalogue\ProductsExport;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\Masters\MasterAsset;
use App\Models\SysAdmin\Organisation;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexProductsInCatalogue extends OrgAction
{
    use WithDepartmentSubNavigation;
    use WithFamilySubNavigation;
    use WithCollectionSubNavigation;
    use WithCatalogueAuthorisation;

    private string $bucket;


    /**
     * A shop text still word for word the master's English, in a shop that writes in another
     * language: the master change reached it untranslated (HELP-5345).
     */
    public function applyInEnglishConstraints($query): void
    {
        $query->whereExists(function ($subQuery) {
            $subQuery->selectRaw('1')
                ->from('master_assets')
                ->join('shops as in_english_shops', 'in_english_shops.id', 'products.shop_id')
                ->whereColumn('master_assets.id', 'products.master_product_id')
                ->whereRaw("in_english_shops.language_id <> (SELECT id FROM languages WHERE code = 'en')")
                ->where(function ($subQuery) {
                    foreach (SyncTextFromMaster::TEXT_FIELDS as $field) {
                        $subQuery->orWhereRaw("products.$field <> '' AND products.$field IN (master_assets.$field, master_assets.{$field}_i8n->>'en')");
                    }
                });
        });
    }

    public function getElementGroups(Shop|MasterAsset $shop, $bucket = null): array
    {
        return [

            'state' => [
                'label'    => __('State'),
                'elements' => array_merge(
                    array_merge_recursive(
                        ProductStateEnum::labels($bucket),
                        ProductStateEnum::count($shop, $bucket)
                    ),
                    [
                        'price_not_match_master' => [__('Price/RRP ≠ Master'), null],
                        'needs_content_review'   => [__('Master text changed'), null],
                        'in_english'             => [__('Still in English'), null],
                        'units_review'           => [__('Case size to review'), null],
                    ]
                ),

                'engine' => function ($query, $elements) {
                    if (in_array('price_not_match_master', $elements)) {
                        GetMasterUpdatedBadgeData::make()->applyDriftConstraints($query);
                    }

                    if (in_array('needs_content_review', $elements)) {
                        GetProductsNeedReviewBadgeData::make()->applyReviewConstraints($query);
                    }

                    if (in_array('units_review', $elements)) {
                        $query->whereNotNull('products.units_review');
                    }

                    if (in_array('in_english', $elements)) {
                        $this->applyInEnglishConstraints($query);
                    }

                    $states = array_diff($elements, ['price_not_match_master', 'needs_content_review', 'units_review', 'in_english']);
                    if ($states) {
                        $query->whereIn('products.state', $states);
                    }
                }

            ],

            /**
             * A product takes its tax treatment from its master, so the override lives there
             * rather than on the shop product. No counts: they would cost a scan of the
             * catalogue on every page load.
             */
            'tax' => [
                'label'    => __('Tax'),
                'elements' => [
                    'overridden' => [__('Reduced or zero rated'), null],
                    'standard'   => [__('Standard rate'), null],
                ],

                'engine' => function ($query, $elements) {
                    $overridden = function ($query) {
                        $query->select('id')
                            ->from('master_assets')
                            ->whereRaw("master_assets.tax_category::text not in ('{}', '[]', 'null')");
                    };

                    if (in_array('overridden', $elements) && !in_array('standard', $elements)) {
                        $query->whereIn('products.master_product_id', $overridden);
                    } elseif (in_array('standard', $elements) && !in_array('overridden', $elements)) {
                        /** A product with no master is standard rated, and NOT IN would drop it. */
                        $query->where(function ($query) use ($overridden) {
                            $query->whereNotIn('products.master_product_id', $overridden)
                                ->orWhereNull('products.master_product_id');
                        });
                    }
                }

            ],
        ];
    }

    public function handle(Shop $shop, $prefix = null, $bucket = null): LengthAwarePaginator
    {
        if ($bucket) {
            $this->bucket = $bucket;
        }

        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->whereAnyWordStartWith('products.name', $value)
                    ->orWhereStartWith('products.code', $value);
            });
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $queryBuilder = QueryBuilder::for(Product::class);
        $queryBuilder->orderBy('products.state');
        $queryBuilder->where('products.is_main', true);
        $queryBuilder->where('products.shop_id', $shop->id);

        if (request()->has('is_bundle')) {
            $queryBuilder->where('products.is_bundle', true);
        } else {
            $queryBuilder->whereNull('products.exclusive_for_customer_id');
        }

        if ($bucket == 'current') {
            $queryBuilder->whereIn('products.state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING]);
            foreach ($this->getElementGroups($shop, $bucket) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        } elseif ($bucket == 'discontinued') {
            $queryBuilder->where('products.state', ProductStateEnum::DISCONTINUED);
        } elseif ($bucket == 'in_process') {
            $queryBuilder->where('products.state', ProductStateEnum::IN_PROCESS);
        } else {
            foreach ($this->getElementGroups($shop) as $key => $elementGroup) {
                $queryBuilder->whereElementGroup(
                    key: $key,
                    allowedElements: array_keys($elementGroup['elements']),
                    engine: $elementGroup['engine'],
                    prefix: $prefix
                );
            }
        }
        $queryBuilder
            ->defaultSort('products.code')
            ->select([
                'products.id',
                'products.code',
                'products.name',
                'products.state',
                'products.price',
                'products.rrp',
                'products.created_at',
                'products.updated_at',
                'products.discontinued_at',
                'products.slug',
                'products.web_images',
                'available_quantity',
                'products.is_on_demand',
                'products.is_for_sale',
                'products.is_bundle',
                'products.units',
                'products.unit',
                'products.created_at',
                'master_product_id',
            ])
            ->selectRaw("'{$shop->currency->code}'  as currency_code")
            ->selectSub(ProductHydrateAvailableQuantity::shelfQuantityQuery(), 'shelf_quantity')
            ->leftJoin('product_stats', 'products.id', 'product_stats.product_id');

        if ($shop->type == ShopTypeEnum::EXTERNAL) {
            //  Add select, we need this to display SKU on Index Product. Add shop type check so it won't bother internal shop.
            $queryBuilder
                ->leftJoin('product_has_org_stocks as phor', function ($join) {
                    $join->on('products.id', '=', 'phor.product_id');
                })
                ->leftJoin('org_stocks', 'org_stocks.id', '=', 'phor.org_stock_id')
                ->addSelect(
                    DB::raw("
                        COALESCE(
                            jsonb_agg(
                                jsonb_build_object(
                                    'id', org_stocks.id,
                                    'code', org_stocks.code,
                                    'name', org_stocks.name,
                                    'note', phor.notes,
                                    'is_on_demand', org_stocks.is_on_demand,
                                    'quantity', phor.quantity,
                                    'packed_in', phor.trade_units_per_org_stock
                                )
                            ) FILTER (WHERE org_stocks.id IS NOT NULL),
                            '[]'::jsonb
                        ) as product_org_stocks
                    ")
                )
                ->groupBy('products.id');
        } else {
            $queryBuilder
                ->leftJoin('variants', 'variants.id', 'products.variant_id')
                ->leftJoin('product_categories', 'product_categories.id', 'products.family_id')
                ->addSelect([
                    'variants.slug as variant_slug',
                    'variants.code as variant_code',
                    'products.is_variant_leader',
                    'product_categories.slug as family_slug',
                ]);
        }

        return $queryBuilder->allowedSorts([
            'code',
            'name',
            'shop_slug',
            'department_slug',
            'family_slug',
            'price',
            'rrp',
            'units',
            'available_quantity',
            'variant_slug',
            'created_at',
            'discontinued_at',
        ])
            ->allowedFilters([$globalSearch])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function tableStructure(Shop $shop, ?array $modelOperations = null, $prefix = null, ?string $bucket = null): Closure
    {
        return function (InertiaTable $table) use ($shop, $modelOperations, $prefix, $bucket) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }

            if ($bucket == 'current' || $bucket == 'all') {
                foreach ($this->getElementGroups($shop, $bucket) as $key => $elementGroup) {
                    $table->elementGroup(
                        key: $key,
                        label: $elementGroup['label'],
                        elements: $elementGroup['elements']
                    );
                }
            }

            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withEmptyState(
                    [
                        'title' => match ($bucket) {
                            'in_process' => __("There is no products in process"),
                            'discontinued' => __('There is no discontinued products'),
                            default => __("No products found"),
                        },


                        'count' => match ($bucket) {
                            'current' => $shop->stats->number_current_products,
                            'in_process' => $shop->stats->number_products_state_in_process,
                            'discontinued' => $shop->stats->number_products_state_discontinued,
                            default => $shop->stats->number_products,
                        }

                    ]
                );

            $table
                ->column(key: 'state', label: ['fal', 'fa-yin-yang'], type: 'icon')
                ->column(key: 'image_thumbnail', label: '', type: 'avatar')
                ->column(key: 'code', label: __('Code'), canBeHidden: false, sortable: true, searchable: true);

            if ($shop->type == ShopTypeEnum::EXTERNAL) {
                $table
                    ->column(key: 'product_org_stocks', label: __('SKO'), canBeHidden: false, sortable: true, searchable: false, type: 'icon');
            } else {
                $table
                    ->column(key: 'variant_slug', label: __('Variant'), canBeHidden: false, sortable: true, searchable: false, type: 'icon');
            }

            $table
                ->column(key: 'name', label: __('Name'), canBeHidden: false, sortable: true, searchable: true)
                ->column(key: 'price', label: __('Price/outer'), canBeHidden: false, sortable: true, searchable: true, align: 'right');

            if (!$shop->type == ShopTypeEnum::EXTERNAL) {
                $table->column(key: 'rrp_per_unit', label: __('RRP/unit'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
            }

            if ($shop->type == ShopTypeEnum::EXTERNAL && $bucket !== 'discontinued') {
                $table->column(key: 'stock', label: __('Stock'), canBeHidden: false, sortable: true, searchable: true);
            } elseif ($bucket !== 'discontinued') {
                $table->column(key: 'available_quantity', label: __('Stock'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
                $table->column(key: 'created_at', label: __('Date'), canBeHidden: false, sortable: true, searchable: true, align: 'right');
            }

            if ($bucket == 'discontinued') {
                $table->column(key: 'discontinued_at', label: __('Discontinued At'), canBeHidden: false, sortable: true, searchable: true, type: 'date');
            }

        };
    }

    public function jsonResponse(LengthAwarePaginator $products): AnonymousResourceCollection
    {
        return ProductsResource::collection($products);
    }

    public function getShopProductsSubNavigation(Shop $shop): array
    {
        $stats = $shop->stats;

        return [

            [
                'label'  => __('Current'),
                'root'   => 'grp.org.shops.show.catalogue.products.current_products.',
                'route'  => [
                    'name'       => 'grp.org.shops.show.catalogue.products.current_products.index',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'number' => $stats->number_current_products
            ],

            [
                'label'  => __('In Process'),
                'root'   => 'grp.org.shops.show.catalogue.products.in_process_products.',
                'route'  => [
                    'name'       => 'grp.org.shops.show.catalogue.products.in_process_products.index',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'number' => $stats->number_products_state_in_process
            ],
            [
                'label'  => __('Discontinued'),
                'root'   => 'grp.org.shops.show.catalogue.products.discontinued_products.',
                'route'  => [
                    'name'       => 'grp.org.shops.show.catalogue.products.discontinued_products.index',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'number' => $stats->number_products_state_discontinued,
                'align'  => 'right'
            ],
            [
                'label'  => __('All'),
                'icon'   => 'fal fa-bars',
                'root'   => 'grp.org.shops.show.catalogue.products.all_products.',
                'route'  => [
                    'name'       => 'grp.org.shops.show.catalogue.products.all_products.index',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'number' => $stats->number_products,
                'align'  => 'right'
            ],

            [
                'label'    => __('Sales'),
                'root'     => 'grp.org.shops.show.catalogue.products.sales',
                'route'    => [
                    'name'       => 'grp.org.shops.show.catalogue.products.sales',
                    'parameters' => [
                        $shop->organisation->slug,
                        $shop->slug
                    ]
                ],
                'leftIcon' => [
                    'icon'    => ['fal', 'fa-money-bill-wave'],
                    'tooltip' => __('Sales')
                ],
                'align'    => 'right'
            ],

        ];
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function getExportFields(): array
    {
        $definitions = ProductsExport::fieldDefinitions();

        return array_map(fn ($key) => [
            'key'   => $key,
            'label' => __($definitions[$key]['heading']),
        ], array_keys($definitions));
    }

    public function getProductsExport(Shop $shop): array
    {
        $parameters = [
            'organisation' => $shop->organisation->slug,
            'shop'         => $shop->slug,
            'bucket'       => $this->bucket,
            'prefix'       => ProductsTabsEnum::INDEX->value,
        ];

        return [
            'fields'         => $this->getExportFields(),
            'download_route' => [
                'xlsx' => [
                    'name'       => 'grp.org.shops.show.catalogue.products.export',
                    'parameters' => array_merge($parameters, ['type' => 'xlsx']),
                ],
                'csv'  => [
                    'name'       => 'grp.org.shops.show.catalogue.products.export',
                    'parameters' => array_merge($parameters, ['type' => 'csv']),
                ],
            ],
        ];
    }

    public function htmlResponse(LengthAwarePaginator $products, ActionRequest $request): Response
    {
        /** @var Shop $shop */
        $shop = $request->route('shop');

        $navigation    = ProductsTabsEnum::navigationExcept([ProductsTabsEnum::INDEX_ORDERING, ProductsTabsEnum::SALES, ProductsTabsEnum::EDIT, ProductsTabsEnum::BULK_UNIT]);
        $subNavigation = $this->getShopProductsSubNavigation($shop);

        $title = __('Products');
        if ($this->bucket == 'discontinued') {
            $title = __('Discontinued products');
        } elseif ($this->bucket == 'in_process') {
            $title = __('Products in process');
        } elseif ($this->bucket == 'current') {
            $title = __('Current products');
        }


        $icon       = [
            'icon'  => ['fal', 'fa-cube'],
            'title' => $title
        ];
        $afterTitle = null;
        $iconRight  = null;
        $model      = null;

        return Inertia::render(
            'Org/Catalogue/Products',
            [
                'breadcrumbs'                  => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'title'                        => $title,
                'pageHead'                     => [
                    'title'         => $title,
                    'color'         => '#38bdf8',
                    'model'         => $model,
                    'icon'          => $icon,
                    'afterTitle'    => $afterTitle,
                    'iconRight'     => $iconRight,
                    'subNavigation' => $subNavigation,
                    'actions'       => [
                        !$this->canEdit ? [] : ($shop->engine === ShopEngineEnum::FAIRE ? [
                            'type'  => 'button',
                            'style' => 'primary',
                            'label' => __('Fetch Faire Products'),
                            'route' => [
                                'name'       => 'grp.org.shops.show.catalogue.products.all_products.faire_products.index',
                                'parameters' => array_values($request->route()->originalParameters())
                            ],
                        ] : ($shop->engine === ShopEngineEnum::WIX ? [
                            'type'  => 'button',
                            'style' => 'primary',
                            'label' => __('Fetch Wix Products'),
                            'route' => [
                                'name'       => 'grp.org.shops.show.catalogue.products.all_products.wix_products.index',
                                'parameters' => array_values($request->route()->originalParameters())
                            ],
                        ] : ($shop->type === ShopTypeEnum::EXTERNAL && $shop->engine === ShopEngineEnum::SHOPIFY ? [
                            'type'  => 'button',
                            'style' => 'primary',
                            'label' => __('Fetch Shopify Products'),
                            'route' => [
                                'name'       => 'grp.org.shops.show.catalogue.products.all_products.shopify_products.index',
                                'parameters' => array_values($request->route()->originalParameters())
                            ],
                        ] : [])))
                    ]
                ],
                'data'                         => ProductsResource::collection($products),
                'products_export'              => $this->getProductsExport($shop),
                'editable_table'               => $shop->type != ShopTypeEnum::EXTERNAL,
                'shop_id'                      => $shop->id,
                'bulk_set_active_route'        => $this->bucket == 'in_process' && $this->canEdit ? [
                    'method'     => 'patch',
                    'name'       => 'grp.models.product.bulk_set_active',
                    'parameters' => ['shop' => $shop->id],
                ] : null,
                'tabs'                         => [
                    'current'    => $this->tab,
                    'navigation' => $navigation,
                ],
                'variantSlugs'                 => $shop->type != ShopTypeEnum::EXTERNAL ? ProductsResource::collection($products)->pluck('variant_slug')->filter()->unique()->mapWithKeys(fn ($slug) => [$slug => productCodeToHexCode($slug)]) : [],
                ProductsTabsEnum::INDEX->value => $this->tab == ProductsTabsEnum::INDEX->value ?
                    fn () => $this->displayProductsShopTypeDependant($products, $shop)
                    : Inertia::optional(fn () => $this->displayProductsShopTypeDependant($products, $shop)),



            ]
        )->table($this->tableStructure(shop: $shop, prefix: ProductsTabsEnum::INDEX->value, bucket: $this->bucket));
    }

    public function displayProductsShopTypeDependant(LengthAwarePaginator $products, Shop $shop): AnonymousResourceCollection
    {
        if ($shop->type == ShopTypeEnum::EXTERNAL) {
            return ProductInExternalShopResource::collection($products);
        }

        return ProductsResource::collection($products);
    }


    public function asController(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'all';
        $this->initialisationFromShop($shop, $request)->withTab(ProductsTabsEnum::valuesExcept([ProductsTabsEnum::EDIT, ProductsTabsEnum::BULK_UNIT]));

        return $this->handle(shop: $shop, prefix: ProductsTabsEnum::INDEX->value, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function current(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'current';
        $this->initialisationFromShop($shop, $request)->withTab(ProductsTabsEnum::valuesExcept([ProductsTabsEnum::EDIT, ProductsTabsEnum::BULK_UNIT]));

        return $this->handle(shop: $shop, prefix: ProductsTabsEnum::INDEX->value, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inProcess(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'in_process';
        $this->initialisationFromShop($shop, $request)->withTab(ProductsTabsEnum::valuesExcept([ProductsTabsEnum::EDIT, ProductsTabsEnum::BULK_UNIT]));

        return $this->handle(shop: $shop, prefix: ProductsTabsEnum::INDEX->value, bucket: $this->bucket);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function discontinued(Organisation $organisation, Shop $shop, ActionRequest $request): LengthAwarePaginator
    {
        $this->bucket = 'discontinued';
        $this->initialisationFromShop($shop, $request)->withTab(ProductsTabsEnum::valuesExcept([ProductsTabsEnum::EDIT, ProductsTabsEnum::BULK_UNIT]));

        return $this->handle(shop: $shop, prefix: ProductsTabsEnum::INDEX->value, bucket: $this->bucket);
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters, ?string $suffix = null): array
    {
        $headCrumb = function (array $routeParameters, ?string $suffix) {
            return [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $routeParameters,
                        'label' => __('Products'),
                        'icon'  => 'fal fa-bars'
                    ],
                    'suffix' => $suffix
                ]
            ];
        };


        return match ($routeName) {
            'grp.org.shops.show.catalogue.products.current_products.index', =>
            array_merge(
                ShowCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters
                    ],
                    trim('('.__('Current').') '.$suffix)
                )
            ),
            'grp.org.shops.show.catalogue.products.in_process_products.index' =>
            array_merge(
                ShowCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters
                    ],
                    trim('('.__('In process').') '.$suffix)
                )
            ),
            'grp.org.shops.show.catalogue.products.discontinued_products.index' =>
            array_merge(
                ShowCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters
                    ],
                    trim('('.__('Discontinued').') '.$suffix)
                )
            ),
            'grp.org.shops.show.catalogue.products.all_products.index',
            'grp.org.shops.show.catalogue.products.sales' =>
            array_merge(
                ShowCatalogue::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    [
                        'name'       => $routeName,
                        'parameters' => $routeParameters
                    ],
                    $suffix
                )
            ),


            default => []
        };
    }
}
