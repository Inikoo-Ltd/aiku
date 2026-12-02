<?php

/*
 * author Arya Permana - Kirin
 * created on 15-10-2024-13h-36m
 * github: https://github.com/KirinZero0
 * copyright 2024
*/

namespace App\Http\Resources\Masters;

use App\Actions\Masters\MasterAsset\UI\IndexMasterProductsAwaitingBarcode;
use App\Actions\Masters\MasterAsset\UI\IndexMasterProductsWithUnitsNotMatchingTradeUnit;
use App\Http\Resources\HasSelfCall;
use App\Models\Helpers\Currency;
use App\Models\Masters\MasterShop;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property string $code
 * @property string $slug
 * @property string $name
 */
class MasterShopResource extends JsonResource
{
    use HasSelfCall;

    public function toArray($request): array
    {
        /** @var MasterShop $masterShop */
        $masterShop = $this;

        $additionalStats = [
            [
                'label' => __('Pending Master Families'),
                'route' => [
                    'name'       => 'grp.masters.master_shops.show.master_collections.index',
                    'parameters' => [$masterShop->slug]
                ],
                'icon'  => 'fal fa-exclamation-triangle',
                "color" => "#df1c1cff",
                'value' => $masterShop->stats->number_master_families_with_pending_master_assets,
            ],
        ];

        if ($masterShop->stats->number_mismatched_master_families) {
            $additionalStats[] = [
                'label'           => __('Master Families with Mismatch'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_family.mismatch_detected.index',
                    'parameters' => [
                        'masterShop' => $masterShop->slug,
                        '_query'     => [
                            'index_elements[status]' => 'active'
                        ]
                    ]
                ],
                'icon'            => 'fal fa-folder',
                'backgroundColor' => "#e879f91d",
                "color"           => "#df1c1cff",
                'value'           => $masterShop->stats->number_mismatched_master_families_active,
            ];
        }

        if ($masterShop->stats->number_missing_images_master_families || true) {
            $additionalStats[] = [
                'label'           => __('Master Families with No Image'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_family.missing_image.index',
                    'parameters' => [
                        'masterShop' => $masterShop->slug,
                        '_query'     => [
                            'index_elements[status]' => 'active'
                        ]
                    ]
                ],
                'icon'            => 'fal fa-folder',
                'backgroundColor' => "#e879f91d",
                "color"           => "#df1c1cff",
                'value'           => $masterShop->stats->number_missing_images_master_families,
            ];
        }

        array_push(
            $additionalStats,
            [
                'label'           => __('Orphan Master Products'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_products_orphan',
                    'parameters' => [$masterShop->slug]
                ],
                'icon'            => 'fal fa-cube',
                'backgroundColor' => '#ff000011',
                'color'           => '#df1c1cff',
                'value'           => $masterShop->stats->number_master_products_no_master_family,
            ]
        );

        if ($masterShop->stats->number_mismatched_master_products) {
            $additionalStats[] = [
                'label'           => __('Master Products with Mismatch'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_products.mismatch_detected.index',
                    'parameters' => [
                        'masterShop' => $masterShop->slug,
                        '_query'     => [
                            'index_elements[status]' => 'active'
                        ]
                    ]
                ],
                'icon'            => 'fal fa-cube',
                'backgroundColor' => "#38bff81d",
                "color"           => "#df1c1cff",
                'value'           => $masterShop->stats->number_mismatched_master_products_active,
            ];
        }

        $additionalStats[] = [
            'label'           => __('Master Products Missing Child Description'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.masters.master_shops.show.master_products_missing_child_description',
                'parameters' => ['masterShop' => $masterShop->slug],
            ],
            'icon'            => 'fal fa-align-left',
            'backgroundColor' => '#ff000011',
            'color'           => '#df1c1cff',
            'value'           => $masterShop->masterAssets()
                ->where('has_missing_child_description', true)
                ->where('type', \App\Enums\Masters\MasterAsset\MasterAssetTypeEnum::PRODUCT)
                ->count(),
        ];

        if ($masterShop->stats->number_missing_price_master_asset || $masterShop->stats->number_missing_rrp_master_asset || true) {
            $additionalStats[] = [
                'label' => __('Master Products Missing Price/RRP'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_products_no_price_rrp',
                    'parameters' => [
                        'masterShop' => $masterShop->slug,
                        '_query'     => [
                            'index_elements[status]' => 'active'
                        ]
                    ]
                ],
                'icon'            => 'fal fa-cube',
                'backgroundColor' => "#fa582761",
                "color"           => "#df1c1cff",
                'value'           => $masterShop->stats->number_current_master_assets_missing_price_or_rrp,
            ];
        }


        if ($masterShop->stats->number_missing_images_master_asset || true) {
            $additionalStats[] = [
                'label' => __('Master Products with No Image'),
                'is_negative'     => true,
                'route'           => [
                    'name'       => 'grp.masters.master_shops.show.master_products_no_image',
                    'parameters' => [
                        'masterShop' => $masterShop->slug,
                        '_query'     => [
                            'index_elements[status]' => 'active'
                        ]
                    ]
                ],
                'icon'            => 'fal fa-cube',
                'backgroundColor' => "#fa582761",
                "color"           => "#df1c1cff",
                'value'           => $masterShop->stats->number_missing_images_master_asset,
            ];
        }

        $additionalStats[] = [
            'label'           => __('Bundle Master Products Awaiting Barcode'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.masters.master_shops.show.master_products_awaiting_barcode',
                'parameters' => ['masterShop' => $masterShop->slug],
            ],
            'icon'            => 'fal fa-barcode',
            'backgroundColor' => '#fa582761',
            'color'           => '#df1c1cff',
            'value'           => $this->numberKitsAwaitingBarcode($this->resource),
        ];

        $additionalStats[] = [
            'label' => __('Products with Mismatch Family'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.masters.master_shops.show.products.mismatched_families',
                'parameters' => [
                    'masterShop' => $masterShop->slug,
                ]
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => "#fa582761",
            "color"           => "#df1c1cff",
            'value'           => $masterShop->stats->products_mismatch_family,
        ];

        $additionalStats[] = [
            'label'           => __('Master Products with Units not matching Trade Unit'),
            'is_negative'     => true,
            'route'           => [
                'name'       => 'grp.masters.master_shops.show.master_products_units_not_matching_trade_unit',
                'parameters' => ['masterShop' => $masterShop->slug],
            ],
            'icon'            => 'fal fa-cube',
            'backgroundColor' => '#fa582761',
            'color'           => '#df1c1cff',
            'value'           => IndexMasterProductsWithUnitsNotMatchingTradeUnit::make()->count($this->resource),
        ];

        $currencies = Currency::whereIn('code', array_keys($masterShop->price_exchanges ?? []))
            ->get()->keyBy('code');

        $priceExchanges = collect($masterShop->price_exchanges ?? [])
            ->map(function (array $exchangeData, string $currencyCode) use ($currencies) {
                $currency = $currencies->get($currencyCode);

                return [
                    'code'     => $currencyCode,
                    'name'     => $currency?->name,
                    'symbol'   => $currency?->symbol,
                    'is_major' => (bool)($exchangeData['is_major'] ?? false),
                    'major'    => $exchangeData['major'] ?? null,
                    'exchange' => $exchangeData['exchange'] ?? null,
                ];
            })
            ->sortBy([['is_major', 'desc'], ['code', 'asc']])
            ->values()
            ->all();

        return [
            'slug'            => $this->slug,
            'code'            => $this->code,
            'name'            => $this->name,
            'price_exchanges' => $priceExchanges,
            'statsBox' => array_filter([
                [
                    'label' => __('Master Departments'),
                    'route' => [
                        'name'       => 'grp.masters.master_shops.show.master_departments.index',
                        'parameters' => [$masterShop->slug]
                    ],
                    'icon'  => 'fal fa-folder-tree',
                    "color" => "#65a30d",
                    'value' => $masterShop->stats->number_current_master_product_categories_type_department,
                ],
                [
                    'label' => __('Master Sub Departments'),
                    'route' => [
                        'name'       => 'grp.masters.master_shops.show.master_sub_departments.index',
                        'parameters' => [$masterShop->slug]
                    ],
                    'icon'  => 'fal fa-folder-download',
                    "color" => "#ca8a04",
                    'value' => $masterShop->stats->number_current_master_product_categories_type_sub_department,
                ],
                [
                    'label' => __('Master Families'),
                    'route' => [
                        'name'       => 'grp.masters.master_shops.show.master_families.index',
                        'parameters' => [
                            'masterShop' => $masterShop->slug,
                            '_query'     => [
                                'index_elements[status]' => 'active'
                            ]
                        ]
                    ],
                    'icon'  => 'fal fa-folder',
                    "color" => "#c026d3",
                    'value' => $masterShop->stats->number_current_master_product_categories_type_family,
                    'metaRight' => $masterShop->gold_reward_eligible ? [
                        'tooltip' => __('Master Families Has GR/VOL Reward'),
                        'icon'  => ['icon' => 'fal fa-medal', 'class' => ''],
                        'count' => (int) ($masterShop->stats->number_master_families_with_vol_gr_discount ?? 0),
                        'route' => [
                            'name'       => 'grp.masters.master_shops.show.master_gr.index',
                            'parameters' => [
                                'masterShop' => $masterShop->slug,
                            ]
                        ],
                    ] : null,
                ],
                [
                    'label' => __('Master Products'),
                    'route' => [
                        'name'       => 'grp.masters.master_shops.show.master_products.index',
                        'parameters' => [
                            'masterShop' => $masterShop->slug,
                            '_query'     => [
                                'index_elements[status]' => 'active'
                            ]
                        ]
                    ],
                    'icon'  => 'fal fa-cube',
                    "color" => "#0284c7",
                    'value' => $masterShop->stats->number_current_master_assets_type_product,
                ],
                [
                    'label' => __('Master Collections'),
                    'route' => [
                        'name'       => 'grp.masters.master_shops.show.master_collections.index',
                        'parameters' => [$masterShop->slug]
                    ],
                    'icon'  => 'fal fa-album-collection',
                    "color" => "#3730a3",
                    'value' => $masterShop->stats->number_current_master_collections,
                ],
                'additionalStatBox'   => $additionalStats
            ])
        ];
    }

    private function numberKitsAwaitingBarcode(MasterShop $masterShop): int
    {
        $query = $masterShop->masterAssets()->getQuery();
        IndexMasterProductsAwaitingBarcode::whereAwaitingBarcode($query);
        IndexMasterProductsAwaitingBarcode::whereComposition($query, ['kit']);

        return $query->count();
    }
}
