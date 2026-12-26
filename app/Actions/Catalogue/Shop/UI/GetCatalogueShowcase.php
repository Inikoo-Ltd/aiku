<?php

namespace App\Actions\Catalogue\Shop\UI;

use App\Actions\Catalogue\Product\UI\IndexProductsWithUnitsNotMatchingTradeUnit;
use Illuminate\Support\Facades\DB;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Shop;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCatalogueShowcase
{
    use AsObject;

    public function handle(Shop $shop): array
    {
        $topFamily     = $shop->stats->top1mFamily;
        $topDepartment = $shop->stats->top1mDepartment;
        $topProduct    = $shop->stats->top1mProduct;

        $orgSlug  = $shop->organisation->slug;
        $shopSlug = $shop->slug;

        $stats = [
            $this->buildProductsStat($shop, $orgSlug, $shopSlug),
            $this->buildBundlesStat($shop, $orgSlug, $shopSlug)
        ];

        if ($shop->engine == ShopEngineEnum::AIKU) {
            $stats = array_merge(
                [
                    $this->buildDepartmentsStat($shop, $orgSlug, $shopSlug),
                    $this->buildSubDepartmentsStat($shop, $orgSlug, $shopSlug),
                    $this->buildFamiliesStat($shop, $orgSlug, $shopSlug),
                    $this->buildCollectionsStat($shop, $orgSlug, $shopSlug),
                    $this->buildExclusiveProductsStat($shop, $orgSlug, $shopSlug),
                ],
                $stats,
            );

            $stats['additionalStatBox'] = [
                $this->buildStrayFamiliesStat($shop, $orgSlug, $shopSlug),
                $this->buildFamiliesWithMissingImageStat($shop, $orgSlug, $shopSlug),
                $this->buildOrphanProductsStat($shop, $orgSlug, $shopSlug),
                $this->buildRRPViolationStat($shop, $orgSlug, $shopSlug),
                $this->buildProductsWithMissingImageStat($shop, $orgSlug, $shopSlug),
                $this->buildProductsWithMismatchFamilyStat($shop, $orgSlug, $shopSlug),
                $this->buildOutOfStockStat($shop, $orgSlug, $shopSlug),
                $this->buildMissingDescriptionProductsStat($shop, $orgSlug, $shopSlug),
                $this->buildProductsNotOnlineStat($shop, $orgSlug, $shopSlug),
                $this->buildDuplicatedBarcodeStat($shop, $orgSlug, $shopSlug),
            ];
        }

        if ($shop->type != ShopTypeEnum::DROPSHIPPING) {
            $stats['additionalStatBox'][] = [
                'label'           => __('Products with Units not matching Trade Unit'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.org.shops.show.catalogue.products.units_not_matching_trade_unit.index',
                    'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                ],
                'icon'            => 'fal fa-cube',
                'backgroundColor' => '#ff000011',
                'value'           => IndexProductsWithUnitsNotMatchingTradeUnit::make()->count($shop),
            ];
        }

        return [
            'currency_code' => $shop->currency->code,
            'top_selling' => [
                'family'     => [
                    'label'  => __('Top Family'),
                    'icon'   => 'fal fa-folder',
                    'value'  => $topFamily,
                    'route'  => $topFamily ? [
                        'name'       => 'grp.org.shops.show.catalogue.families.show',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'family' => $topFamily->slug],
                    ] : null,
                    'counts' => $topFamily ? [
                        'products' => $topFamily->stats?->number_current_products ?? 0,
                    ] : null,
                ],
                'department' => [
                    'label'  => __('Top Department'),
                    'icon'   => 'fal fa-folder-tree',
                    'value'  => $topDepartment,
                    'route'  => $topDepartment ? [
                        'name'       => 'grp.org.shops.show.catalogue.departments.show',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'department' => $topDepartment->slug],
                    ] : null,
                    'counts' => $topDepartment ? [
                        'families' => $topDepartment->stats?->number_current_families ?? 0,
                        'products' => $topDepartment->stats?->number_current_products ?? 0,
                    ] : null,
                ],
                'product'    => [
                    'label' => __('Top Product'),
                    'icon'  => 'fal fa-folder-tree',
                    'value' => $topProduct,
                    'route' => $topProduct ? [
                        'name'       => 'grp.org.shops.show.catalogue.products.all_products.show',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'product' => $topProduct->slug],
                    ] : null,
                ],
            ],
            'stats' => $stats,
        ];
    }

    /**
     * Products sold to named customers only. They are kept out of the catalogue product index and
     * off the public site, so this is the way in to them.
     */
    private function buildExclusiveProductsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        $numberExclusiveProducts = DB::table('products')
            ->where('products.shop_id', $shop->id)
            ->whereNull('products.deleted_at')
            ->where('products.is_main', true)
            ->whereExists(fn ($query) => $query->from('product_has_exclusive_customers')
                ->whereColumn('product_has_exclusive_customers.product_id', 'products.id'))
            ->count();

        $numberCustomers = DB::table('customers')
            ->where('shop_id', $shop->id)
            ->where('number_exclusive_products', '>', 0)
            ->count();

        return [
            'label' => __('Exclusive Products'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.exclusive_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'  => 'fal fa-gem',
            'color' => '#a78bfa',
            'value' => $numberExclusiveProducts,
            'metas' => [
                [
                    'icon'    => ['icon' => 'fal fa-users', 'class' => ''],
                    'count'   => $numberCustomers,
                    'tooltip' => __('customers'),
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.exclusive_products.customers.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                    ],
                ],
            ],
        ];
    }

    private function buildProductsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label' => __('Current Products'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.products.current_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'      => 'fal fa-cube',
            'color'     => '#38bdf8',
            'value'     => $shop->stats->number_current_products,
            'metaRight' => $shop->engine == ShopEngineEnum::AIKU ? [
                'tooltip' => __('Variants'),
                'icon'    => ['icon' => 'fal fa-cubes', 'class' => ''],
                'count'   => $shop->stats->number_current_product_variants,
            ] : null,
            'metas' => [
                [
                    'icon'    => ['icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                    'count'   => $shop->stats->number_products_state_active,
                    'tooltip' => __('Active'),
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.products.current_products.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                    ],
                ],
                [
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500'],
                    'count'   => $shop->stats->number_products_state_discontinuing,
                    'tooltip' => __('Discontinuing'),
                ],
                [
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_products_state_discontinued,
                    'tooltip' => __('Discontinued'),
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.products.discontinued_products.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                    ],
                ],
                [
                    'icon'    => ['icon' => 'fal fa-seedling', 'class' => 'text-green-500 animate-pulse'],
                    'count'   => $shop->stats->number_products_state_in_process,
                    'tooltip' => __('Products In Process'),
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.products.in_process_products.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                    ],
                ],
                [
                    'icon'    => ['icon' => 'fas fa-hat-cowboy', 'class' => 'text-red-500 animate-pulse'],
                    'count'   => 0,
                    'tooltip' => __('Products with Independent Trade Units'),
                    'route'   => [
                        'name'      => 'grp.org.shops.show.catalogue.products.independent_products.all.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                    ]
                ]
            ],
        ];
    }

    private function buildBundlesStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label' => __('Current Bundles'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.products.current_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'is_bundle' => true],
            ],
            'icon'  => 'fal fa-layer-group',
            "color" => "#4f46e5",
            'value'     => $shop->stats->number_bundles,
            'metas' => [
                [
                    "icon"    => ["icon"    => "fas fa-check-circle", "class"   => "text-green-500"],
                    "count"   => $shop->stats->number_bundles_state_active,
                    "tooltip" => __("Active")
                ],
                [
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_bundles_state_inactive,
                    'tooltip' => __("Inactive")
                ],
                [
                    "icon"    => ["icon"    => "fas fa-times-circle", "class"   => "text-amber-500"],
                    "count"   => $shop->stats->number_bundles_state_discontinuing,
                    "tooltip" => __("Discontinuing")
                ],
            ],
        ];
    }

    private function buildDepartmentsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label' => __('Departments'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.departments.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'      => 'fal fa-folder-tree',
            'color'     => '#a3e635',
            'value'     => $shop->stats->number_current_departments,
            'metas' => [
                [
                    'tooltip' => __('Active departments'),
                    'icon'    => ['tooltip' => 'active', 'icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                    'count'   => $shop->stats->number_departments_state_active,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'active'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinuing'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500'],
                    'count'   => $shop->stats->number_departments_state_discontinuing,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinuing'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinued Departments'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_departments_state_discontinued,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinued'],
                    ],
                ],
                [
                    'tooltip' => __('In process'),
                    'icon'    => ['icon' => 'fal fa-seedling', 'class' => 'text-green-500 animate-pulse'],
                    'count'   => $shop->stats->number_departments_state_in_process,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'in_process'],
                    ],
                ],
            ],
        ];
    }

    private function buildSubDepartmentsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label' => __('Sub Departments'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.sub_departments.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'      => 'fal fa-folder-download',
            'color'     => '#facc15',
            'value'     => $shop->stats->number_current_sub_departments,
            'metas' => [
                [
                    'tooltip' => __('Active sub-departments'),
                    'icon'    => ['tooltip' => 'active', 'icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                    'count'   => $shop->stats->number_sub_departments_state_active,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.sub_departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'active'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinuing sub-departments'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500'],
                    'count'   => $shop->stats->number_sub_departments_state_discontinuing,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.sub_departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinuing'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinued sub-departments'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_sub_departments_state_discontinued,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.sub_departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinued'],
                    ],
                ],
                [
                    'tooltip' => __('In process'),
                    'icon'    => ['icon' => 'fal fa-seedling', 'class' => 'text-green-500 animate-pulse'],
                    'count'   => $shop->stats->number_sub_departments_state_in_process,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.sub_departments.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'in_process'],
                    ],
                ],
            ],
        ];
    }

    private function buildFamiliesStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        $familiesWithGr = $shop->productCategories()
            ->where('type', \App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum::FAMILY)
            ->where('has_gr_vol_discount', true)
            ->count();

        return [
            'label'     => __('Families'),
            'route'     => [
                'name'       => 'grp.org.shops.show.catalogue.families.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'      => 'fal fa-folder',
            'color'     => '#e879f9',
            'value'     => $shop->stats->number_current_families,
            'metaRight' => $shop->masterShop?->gold_reward_eligible ? [
                'tooltip' => __('With Gold Reward'),
                'icon'    => ['icon' => 'fal fa-medal', 'class' => 'text-amber-500'],
                'count'   => $familiesWithGr,
                'route'   => [
                    'name'       => 'grp.org.shops.show.catalogue.families.gr.index',
                    'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                ],
            ] : null,
            'metas' => [
                [
                    'tooltip' => __('Active families'),
                    'icon'    => ['tooltip' => 'active', 'icon' => 'fas fa-check-circle', 'class' => 'text-green-500'],
                    'count'   => $shop->stats->number_families_state_active,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.families.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'active'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinuing families'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-amber-500'],
                    'count'   => $shop->stats->number_families_state_discontinuing,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.families.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinuing'],
                    ],
                ],
                [
                    'tooltip' => __('Discontinued families'),
                    'icon'    => ['icon' => 'fas fa-times-circle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_families_state_discontinued,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.families.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinued'],
                    ],
                ],
                [
                    'tooltip' => __('Families in process'),
                    'icon'    => ['icon' => 'fal fa-seedling', 'class' => 'text-green-500 animate-pulse'],
                    'count'   => $shop->stats->number_families_state_in_process,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.families.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'in_process'],
                    ],
                ],
            ],
        ];
    }

    private function buildCollectionsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label' => __('Collections'),
            'route' => [
                'name'       => 'grp.org.shops.show.catalogue.collections.active.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'  => 'fal fa-album-collection',
            'color' => '#4f46e5',
            'value' => $shop->stats->number_collections_state_active,
            'metas' => [
                [
                    'hide'    => $shop->stats->number_collections_products_status_discontinuing == 0,
                    'tooltip' => __('Discontinuing collections'),
                    'icon'    => ['icon' => 'fas fa-exclamation-triangle', 'class' => 'text-amber-500'],
                    'count'   => $shop->stats->number_collections_products_status_discontinuing,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.collections.active.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinuing'],
                    ],
                ],
                [
                    'hide'    => $shop->stats->number_collections_products_status_discontinued == 0,
                    'tooltip' => __('Discontinued collections'),
                    'icon'    => ['icon' => 'fas fa-exclamation-triangle', 'class' => 'text-red-500'],
                    'count'   => $shop->stats->number_collections_products_status_discontinued,
                    'route'   => [
                        'name'       => 'grp.org.shops.show.catalogue.collections.active.index',
                        'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug, 'index_elements[state]' => 'discontinued'],
                    ],
                ],
            ],
        ];
    }

    private function buildStrayFamiliesStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Stray Families'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.families.no_department.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-folder',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_families_no_department,
        ];
    }

    private function buildFamiliesWithMissingImageStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Families with Missing Image'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.families.no_image.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-folder',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_families_no_images,
        ];
    }

    private function buildProductsWithMissingImageStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Products with Missing Image'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.no_image_product.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_no_images,
        ];
    }

    private function buildProductsWithMismatchFamilyStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Products with Mismatched Family'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.mismatched_families.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_mismatch_family,
        ];
    }

    private function buildOrphanProductsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Orphan Products'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.orphan_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_no_family,
        ];
    }

    private function buildOutOfStockStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Out Of Stock Products'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.out_of_stock_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_status_out_of_stock,
            'metaRight'       => $shop->type == ShopTypeEnum::EXTERNAL ? null : [
                'tooltip'     => __('Back In Stock Reminders'),
                'customClass' => 'border border-red-500',
                'icon'        => ['icon' => 'fal fa-mail-bulk', 'class' => 'mr-1'],
                'route'       => [
                    'name'       => 'grp.org.shops.show.catalogue.products.pending_back_in_stock_reminders.index',
                    'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
                ],
                'count' => $shop->stats->pending_back_in_stock_products_count,
            ],
        ];
    }

    private function buildMissingDescriptionProductsStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Products without description'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.missing_description_products.index',
                'parameters' => [
                    'organisation'     => $orgSlug,
                    'shop'             => $shopSlug,
                    'elements[state]'  => implode(',', [
                        ProductStateEnum::IN_PROCESS->value,
                        ProductStateEnum::ACTIVE->value,
                        ProductStateEnum::DISCONTINUING->value,
                    ]),
                ],
            ],
            'icon'            => 'fal fa-align-left',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_no_description,
        ];
    }

    private function buildRRPViolationStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Products with RRP Violation'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.rrp_violation_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_with_rrp_violation,
        ];
    }

    private function buildDuplicatedBarcodeStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Listings sharing a barcode'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.duplicated_barcodes.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-barcode',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_with_duplicated_barcode,
        ];
    }

    private function buildProductsNotOnlineStat(Shop $shop, string $orgSlug, string $shopSlug): array
    {
        return [
            'label'           => __('Products not online'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.org.shops.show.catalogue.products.not_online_products.index',
                'parameters' => ['organisation' => $orgSlug, 'shop' => $shopSlug],
            ],
            'icon'            => 'fal fa-globe',
            'backgroundColor' => '#ff000011',
            'value'           => $shop->stats->number_products_not_online,
        ];
    }
}
