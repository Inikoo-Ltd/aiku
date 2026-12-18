<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Mon, 13 Mar 2023 15:09:31 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Actions\Catalogue\WithWebsiteTranslationFields;
use App\Actions\Catalogue\Product\Traits\WithPreOrderEditFields;
use App\Actions\Catalogue\Product\Traits\WithCustomsTradeUnitField;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueAuthorisation;
use App\Actions\Traits\WithBarcodeChoice;
use App\Actions\Traits\WithDuplicatedBarcodeProducts;
use App\Actions\Traits\WithUnitsChangeConfirmation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Catalogue\ProductTabsEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Http\Resources\Helpers\LanguageResource;

class EditProduct extends OrgAction
{
    use WithCatalogueAuthorisation;
    use WithProductNavigation;
    use WithUnitsChangeConfirmation;
    use WithBarcodeChoice;
    use WithDuplicatedBarcodeProducts;
    use WithPreOrderEditFields;
    use WithCustomsTradeUnitField;
    use WithWebsiteTranslationFields;

    private Organisation|Shop|Fulfilment|ProductCategory $parent;

    public function handle(Product $product): Product
    {
        return $product;
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inShop(Organisation $organisation, Shop $shop, Product $product, ActionRequest $request): Product
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request);

        return $this->handle($product);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inDepartment(Organisation $organisation, Shop $shop, ProductCategory $department, Product $product, ActionRequest $request): Product
    {
        $this->parent = $department;
        $this->initialisationFromShop($shop, $request)->withTab(ProductTabsEnum::values());

        return $this->handle($product);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inSubDepartmentInShop(Organisation $organisation, Shop $shop, ProductCategory $subDepartment, Product $product, ActionRequest $request): Product
    {
        $this->parent = $subDepartment;
        $this->initialisationFromShop($shop, $request)->withTab(ProductTabsEnum::values());

        return $this->handle($product);
    }


    /** @noinspection PhpUnusedParameterInspection */
    public function inFamily(Organisation $organisation, Shop $shop, ProductCategory $family, Product $product, ActionRequest $request): Product
    {
        $this->parent = $family;
        $this->initialisationFromShop($shop, $request)->withTab(ProductTabsEnum::values());

        return $this->handle($product);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFamilyInDepartment(Organisation $organisation, Shop $shop, ProductCategory $department, ProductCategory $family, Product $product, ActionRequest $request): Product
    {
        $this->parent = $family;
        $this->initialisationFromShop($shop, $request)->withTab(ProductTabsEnum::values());

        return $this->handle($product);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFamilyInSubDepartmentInShop(Organisation $organisation, Shop $shop, ProductCategory $subDepartment, ProductCategory $family, Product $product, ActionRequest $request): Product
    {
        $this->parent = $family;
        $this->initialisationFromShop($shop, $request)->withTab(ProductTabsEnum::values());

        return $this->handle($product);
    }

    /**
     * @throws \Exception
     */
    public function htmlResponse(Product $product, ActionRequest $request): Response
    {
        $warning        = null;
        $warningText    = [];
        $hasMaster      = (bool)$product->masterProduct;
        $isExternalShop = $product->shop->type == ShopTypeEnum::EXTERNAL;

        $forceFollowMasterProduct = data_get($product->shop->settings, 'catalog.product_follow_master');

        if ($hasMaster && $forceFollowMasterProduct) {
            $warningText[] = __('This shop has enabled the Product force follow master setting. Updates made on master will overwrite local changes');
        }

        if (!empty($warningText)) {
            $warning = [
                'type'  => 'warning',
                'title' => __('Important'),
                'text'  => implode('<br>', $warningText),
                'icon'  => ['fas', 'fa-exclamation-triangle']
            ];
        }

        $iconLinks = [];

        if ($hasMaster) {
            $iconLinks[] = [
                'icon'    => 'fab fa-octopus-deploy',
                'tooltip' => __('Go to Edit Master Product'),
                'route'   => [
                    'name'       => 'grp.masters.master_shops.show.master_products.edit',
                    'parameters' => [
                        'masterShop'    => $product->shop->masterShop->slug,
                        'masterProduct' => $product->masterProduct->slug,
                    ]
                ],
                'color'   => 'rgb(75, 0, 130)'
            ];
        }

        if ($product->is_single_trade_unit && $product->tradeUnits->first()) {
            $iconLinks[] = [
                'icon'    => 'fal fa-atom',
                'tooltip' => __('Go to Edit Trade Unit'),
                'route'   => [
                    'name'       => 'grp.trade_units.units.show',
                    'parameters' => [
                        'tradeUnit' => $product->tradeUnits->first()->slug,
                    ]
                ],
            ];
        }

        return Inertia::render(
            'EditModel',
            [
                'title'       => __('Editing product') . ' ' . $product->code,
                'warning'     => $warning,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $product,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => [
                    'previous' => $this->getPreviousModel($product, $request),
                    'next'     => $this->getNextModel($product, $request),
                ],
                'pageHead'    => [
                    'title'     => __('Edit product'),
                    'model'     => $product->code,
                    'icon'      =>
                    [
                        'icon'  => ['fal', 'fa-cube'],
                        'title' => __('Goods')
                    ],
                    'actions'   => array_values(array_filter([
                        $product->shop->language->code !== 'en' && $product->masterProduct ? [
                            'type'    => 'button',
                            'style'   => 'secondary',
                            'icon'    => ['fal', 'fa-language'],
                            'label'   => __('Translate all from master'),
                            'tooltip' => __('Translate again every text here that nobody has reviewed yet'),
                            'key'     => 'translate_from_master',
                            'route'   => [
                                'method'     => 'post',
                                'name'       => 'grp.models.product.translate_from_master',
                                'parameters' => ['product' => $product->id],
                            ],
                        ] : null,
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => preg_replace('/edit$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters())
                            ]
                        ]
                    ])),
                    'iconLinks' => $iconLinks
                ],

                'formData' => [
                    'blueprint' => !$isExternalShop ? $this->getBlueprint($product) : $this->getBlueprintExternal($product),
                    'args'      => [
                        'updateRoute' => [
                            'name'       => !$isExternalShop ? 'grp.models.product.update' : 'grp.models.product.external.update',
                            'parameters' => [
                                'product' => $product->id
                            ]
                        ],
                    ]
                ]

            ]
        );
    }

    public function getBlueprintExternal(Product $product): array
    {
        $tradeUnits = $this->getTradeUnitsWithPackingData($product);

        return array_filter([
            [
                'label'  => __('Trade units'),
                'icon'   => 'fa-light fa-atom',
                'fields' => [
                    'trade_units' => [
                        'label'        => __('Trade units'),
                        'type'         => 'list-selector-trade-unit',
                        'key_quantity' => 'quantity',
                        'withQuantity' => true,
                        'full'         => true,
                        'tabs'         => [
                            [
                                'label'      => __('Recommended'),
                                'routeFetch' => [
                                    'name'       => 'grp.json.trade-units.recommended.under-product',
                                    'parameters' => [
                                        'product' => $product->id,
                                    ],
                                ],
                            ],
                            [
                                'label'      => __('All'),
                                'search'     => true,
                                'routeFetch' => [
                                    'name'       => 'grp.json.trade-units.all.under-product',
                                    'parameters' => [
                                        'product' => $product->id,
                                    ],
                                ],
                            ],
                        ],
                        'value'        => $tradeUnits,
                    ],
                ],
            ],
            // ($product->shop->engine == ShopEngineEnum::FAIRE && $product->state == ProductStateEnum::IN_PROCESS) ? [
            //     'label'  => __('Product State'),
            //     'icon'   => 'fa-light fa-fingerprint',
            //     'fields' => [
            //         'state'        => [
            //             'type'      => 'select',
            //             'label'     => __('Set Product State'),
            //             'value'     => $product->state->value,
            //             'options'   => Arr::except(ProductStateEnum::asOption(), [ProductStateEnum::DISCONTINUED->value, ProductStateEnum::DISCONTINUING->value]),
            //             'mode'      => 'single',
            //             'required'  => true,
            //         ],
            //     ]
            // ] : null,
        ]);
    }

    /**
     * @throws \Exception
     */
    public function getBlueprint(Product $product): array
    {
        $barcodeChoice = $this->getBarcodeChoice($product);
        $followsMasterBarcode = $product->masterProduct && !$product->independent_barcode;

        /*
         * The same item listed in several pack sizes shares one trade unit, so all of them mirror
         * its barcode. Correct as data, refused by the shop: one of them keeps the GTIN and the
         * others publish without, which only a person can decide, so the field opens here.
         */
        $barcodeSharedWith = $product->barcode
            ? $this->duplicatedBarcodeProducts($product->shop)
                ->where('products.barcode', $product->barcode)
                ->where('products.id', '!=', $product->id)
                ->pluck('products.code')
                ->all()
            : [];
        $languages = [$product->shop->language_id => LanguageResource::make($product->shop->language)->resolve()];

        $exclusiveCustomers = $product->exclusiveCustomers()
            ->orderBy('customers.name')
            ->get(['customers.id', 'customers.name', 'customers.reference']);

        $canEditNotForSale = $product->state != ProductStateEnum::DISCONTINUED && $exclusiveCustomers->isEmpty();
        if ($product->masterProduct && !$product->masterProduct->is_for_sale) {
            $canEditNotForSale = false;
        }
        if ($canEditNotForSale) {
            foreach ($product->tradeUnits as $tradeUnit) {
                if (!$tradeUnit->is_for_sale) {
                    $canEditNotForSale = false;
                }
            }
        }

        $pricingFields = [
            'not_follow_master_prices'  => [
                'type'      => 'toggle',
                'label'     => __('Do not follow master prices'),
                'value'     => $product->not_follow_master_prices,
                'information' => __('Enabling this would allow product price to be editable and it will stop following master'),
                'warningText' => __('Modifying this setting would cause the product to either diverge/follow master') . '. ' . __('Are you sure you want to do this?'),
                /* Confirming the warning is the decision: leaving it to a separate save reads as already saved. */
                'noSaveButton'    => true,
                'submitOnConfirm' => true,
            ]
        ];

        if (!data_get($product->shop->settings, 'catalog.follow_master_pricing', true) || $product->family?->not_follow_master_prices) {
            $pricingFields = [];
        }

        if (
            !data_get($product->shop->settings, 'catalog.follow_master_pricing', true) ||
            $product->family?->not_follow_master_prices ||
            $product->not_follow_master_prices
        ) {
            $pricingFields = array_merge(
                $pricingFields,
                [
                    'price'        => [
                        'type'     => 'input_number',
                        'label'    => __('Price') . '/' . __('outer'),
                        'required' => true,
                        'bind'     => [
                            'minFractionDigits' => 0,
                            'maxFractionDigits' => 2,
                        ],
                        'value'    => $product->price,

                        /*
                         * Free is a real price for the gifts and samples, but it is also what an
                         * accidental zero looks like, so it is the one price worth stopping for.
                         * Only on zero: prices change thousands of times a month here and a dialog
                         * on all of them would be clicked away without being read.
                         */
                        'saveConfirmation' => [
                            'whenValueIs' => 0,
                            'title'       => __('Give this product away for free?'),
                            'description' => __('A price of zero means customers can order it at no charge. Only gifts and samples should be free.'),
                        ],
                    ],
                    ...($product->shop->type == ShopTypeEnum::DROPSHIPPING
                        ? [
                            'rrp' => [
                                'type'     => 'input_number',
                                'label'    => __('RRP') . '/' . __('Outer'),
                                'required' => true,
                                'bind'     => [
                                    'minFractionDigits' => 0,
                                    'maxFractionDigits' => 2,
                                ],
                                'value'    => $product->rrp,
                                'min'      => 0.01
                            ],
                        ]
                        : [
                            'rrp_per_unit' => [
                                'type'     => 'input_number',
                                'label'    => __('RRP') . '/' . __('unit'),
                                'required' => true,
                                'bind'     => [
                                    'minFractionDigits' => 0,
                                    'maxFractionDigits' => 2,
                                ],
                                'value'    => $product->units > 0 ? ($product->rrp / trimDecimalZeros($product->units)) : $product->rrp,
                                'min'      => 0.01
                            ],
                        ]),
                ]
            );
        }

        if ($product->units_review) {
            $pricingFields['units'] = [
                'type'         => 'input_with_warning',
                'label'        => __('Units'),
                'value'        => $product->units,
                'saveConfirmation' => $this->getUnitsChangeConfirmation($product),
                'showWarning'  => true,
                'warningTitle' => __('Units mismatch with master product') . ' (' . $product->units_review . ')',
                'warningBody'  => __('Per-unit prices may be wrong, review units before editing prices'),
            ];
        }


        $tradeUnits = $this->getTradeUnitsWithPackingData($product);

        $nameFields = [
            'unit'              => $product->is_single_trade_unit
                ? [
                    'type'  => 'input',
                    'label' => __('Unit'),
                    'value' => $product->unit,
                ]
                : [],
            'name'              => $product->masterProduct
                ? [
                    'type'          => 'input_translation',
                    'label'         => __('Name'),
                    'language_from' => 'en',
                    'full'          => true,
                    'main'          => $product->masterProduct->name,
                    'languages'     => $languages,
                    'mode'          => 'single',
                    'value'         => $product->name,
                    'reviewed'      => $product->is_name_reviewed,
                    'review_route'     => ['name' => 'grp.models.product.translation_review.store', 'parameters' => ['product' => $product->id]],
                    'information'   => __('This will displayed as H1 in the product page on website and in orders and invoices.'),
                ]
                : [
                    'type'        => 'input',
                    'label'       => __('Name'),
                    'information' => __('This will displayed as H1 in the product page on website and in orders and invoices.'),
                    'options'     => [
                        'counter' => true,
                    ],
                    'value'       => $product->name
                ],
            'description'       => $product->masterProduct
                ? [
                    'type'          => 'textEditor_translation',
                    'label'         => __('Description'),
                    'language_from' => 'en',
                    'full'          => true,
                    'main'          => $product->masterProduct->description,
                    'languages'     => $languages,
                    'mode'          => 'single',
                    'value'         => $product->description,
                    'reviewed'      => $product->is_description_reviewed,
                    'review_route'     => ['name' => 'grp.models.product.translation_review.store', 'parameters' => ['product' => $product->id]],
                    'information'   => __('This show in product webpage'),
                    'routeGetInternalLink' => [
                        'name' => 'grp.org.shops.show.web.webpages.index',
                        'parameters' => [
                            'shop' => $product->shop->slug,
                            'organisation' => $product->organisation->slug,
                            'website' => $product->shop->website?->slug
                        ]
                    ],
                    'toggle'        => [
                        'heading2',
                        'heading3',
                        'fontSize',
                        'bold',
                        'italic',
                        'underline',
                        'bulletList',
                        "fontFamily",
                        'orderedList',
                        'blockquote',
                        'divider',
                        'alignLeft',
                        'alignRight',
                        "customLink",
                        'alignCenter',
                        'undo',
                        'redo',
                        'highlight',
                        'color',
                        'clear'
                    ],
                ]
                : [
                    'type'        => 'textEditor',
                    'label'       => __('Description'),
                    'information' => __('This show in product webpage'),
                    'options'     => [
                        'counter' => true,
                    ],
                    'routeGetInternalLink' => [
                        'name' => 'grp.org.shops.show.web.webpages.index',
                        'parameters' => [
                            'shop' => $product->shop->slug,
                            'organisation' => $product->organisation->slug,
                            'website' => $product->shop->website?->slug
                        ]
                    ],
                    'toggle'      => [
                        'heading2',
                        'heading3',
                        'fontSize',
                        'bold',
                        'italic',
                        'underline',
                        'bulletList',
                        "fontFamily",
                        'orderedList',
                        'blockquote',
                        'divider',
                        'alignLeft',
                        'alignRight',
                        "customLink",
                        'alignCenter',
                        'undo',
                        'redo',
                        'highlight',
                        'color',
                        'clear'
                    ],
                    'value'       => $product->description
                ],
            'description_extra' => $product->masterProduct
                ? [
                    'type'          => 'textEditor_translation',
                    'label'         => __('Extra description'),
                    'language_from' => 'en',
                    'full'          => true,
                    'main'          => $product->masterProduct->description_extra,
                    'languages'     => $languages,
                    'mode'          => 'single',
                    'value'         => $product->description_extra,
                    'reviewed'      => $product->is_description_extra_reviewed,
                    'review_route'     => ['name' => 'grp.models.product.translation_review.store', 'parameters' => ['product' => $product->id]],
                    'information'   => __('This above product specification in product webpage'),
                    'routeGetInternalLink' => [
                        'name' => 'grp.org.shops.show.web.webpages.index',
                        'parameters' => [
                            'shop' => $product->shop->slug,
                            'organisation' => $product->organisation->slug,
                            'website' => $product->shop->website?->slug
                        ]
                    ],
                    'toggle'        => [
                        'heading2',
                        'heading3',
                        'fontSize',
                        'bold',
                        'italic',
                        'underline',
                        'bulletList',
                        "fontFamily",
                        'orderedList',
                        'blockquote',
                        'divider',
                        'alignLeft',
                        'alignRight',
                        "customLink",
                        'alignCenter',
                        'undo',
                        'redo',
                        'highlight',
                        'color',
                        'clear'
                    ],

                ]
                : [
                    'type'        => 'textEditor',
                    'label'       => __('Extra description'),
                    'information' => __('This above product specification in product webpage'),
                    'options'     => [
                        'counter' => true,
                    ],
                    'value'       => $product->description_extra,
                    'routeGetInternalLink' => [
                        'name' => 'grp.org.shops.show.web.webpages.index',
                        'parameters' => [
                            'shop' => $product->shop->slug,
                            'organisation' => $product->organisation->slug,
                            'website' => $product->shop->website?->slug
                        ]
                    ],
                    'toggle'      => [
                        'heading2',
                        'heading3',
                        'fontSize',
                        'bold',
                        'italic',
                        'underline',
                        'bulletList',
                        "fontFamily",
                        'orderedList',
                        'blockquote',
                        'divider',
                        'alignLeft',
                        'alignRight',
                        "customLink",
                        'alignCenter',
                        'undo',
                        'redo',
                        'highlight',
                        'color',
                        'clear'
                    ],
                ]
        ];

        if ($product->webpage) {
            $webpage           = $product->webpage;
            $webpageNameFields = [
                // for now, we're forcing the breadcrumbs to show product code so no need for this
                //                'webpage_breadcrumb_label' => [
                //                    'type'        => 'input',
                //                    'label'       => __('Breadcrumb label').' ('.__('Optional').')',
                //                    'information' => __('To be used for the breadcrumbs, will use Meta Title if missing'),
                //                    'options'     => [
                //                        'counter' => true,
                //                    ],
                //                    'value'       => $webpage->breadcrumb_label,
                //                ],
                'webpage_title'       => [
                    'type'        => 'input',
                    'label'       => __('Meta Title') . ' (& ' . __('Browser title') . ')',
                    'information' => __('This will be used as the title displayed in the browser, meta title for SEO, and the search feature'),
                    'options'     => [
                        'counter' => true,
                    ],
                    'value'       => $webpage->title,
                ],
                'webpage_description' => [
                    'type'        => 'textarea',
                    'label'       => __('Meta Description'),
                    'information' => __('This will be used for the meta description'),
                    'options'     => [
                        'counter' => true,
                    ],
                    'value'       => $webpage->description,
                    "maxLength"   => 150,
                    "counter"     => true,
                ],
            ];

            $nameFields = array_merge($nameFields, $webpageNameFields);
        }

        return array_filter(
            [
                [
                    'label'  => __('Id'),
                    'icon'   => 'fa-light fa-fingerprint',
                    'fields' => [
                        //     'code'        => [
                        //         'type'  => 'input',
                        //         'label' => __('Code'),
                        //         'value' => $product->code
                        //     ],
                        'cpnp_number' => [
                            'hidden' => $product->is_single_trade_unit,
                            'type'   => 'input',
                            'label'  => __('CPNP Number'),
                            'value'  => $product->cpnp_number
                        ],
                        'scpn_number' => [
                            'hidden' => $product->is_single_trade_unit,
                            'type'   => 'input',
                            'label'  => __('SCPN number'),
                            'value'  => $product->scpn_number
                        ],
                        'ufi_number'  => [
                            'hidden' => $product->is_single_trade_unit,
                            'type'   => 'input',
                            'label'  => __('UFI Number'),
                            'value'  => $product->ufi_number
                        ],
                    ]
                ],
                [
                    'label'  => $product->is_single_trade_unit ? __('Unit/Name/Description') : __('Name/Description'),
                    'icon'   => 'fa-light fa-tag',
                    'fields' => array_filter($nameFields)
                ],
                $this->websiteTranslationSection($product, $product->shop),
                [
                    'label'  => __('GPSR'),
                    'icon'   => 'fa-light fa-biohazard',
                    'fields' => [
                        'gpsr_warnings' => $this->getGpsrTextField($product, 'gpsr_warnings', __('Warnings'), $languages),
                        'gpsr_manual'   => $this->getGpsrTextField($product, 'gpsr_manual', __('How To Use'), $languages),
                    ]
                ],
                [
                    'label'  => __('Pricing'),
                    'icon'   => 'fa-light fa-money-bill',
                    'fields' => $pricingFields
                ],
                [
                    'label'  => __('Media'),
                    'icon'   => 'fal fa-camera-retro',
                    'fields' => [
                        'not_follow_master_media'  => [
                            'type'      => 'toggle',
                            'label'     => __('Do not follow master media'),
                            'value'     => $product->not_follow_master_media,
                            'information' => __('Enabling this would allow product media to be editable and it will stop following master'),
                            'warningText' => __('Modifying this setting would cause the product to either diverge/follow master') . '. ' . __('Are you sure you want to do this?'),
                            /* Confirming the warning is the decision: leaving it to a separate save reads as already saved. */
                            'noSaveButton'    => true,
                            'submitOnConfirm' => true,
                        ]
                    ]
                ],
                $product->is_single_trade_unit
                    ? []
                    :
                    [
                        'label'  => __('Properties'),
                        'title'  => __('id'),
                        'icon'   => 'fa-light fa-fingerprint',
                        'fields' => array_filter([
                            'unit'                 => [
                                'type'  => 'input',
                                'label' => __('Unit'),
                                'value' => $product->unit,
                            ],
                            'units'                => [
                                'type'  => 'input_number',
                                'label' => __('Units'),
                                'value' => $product->units,
                                'saveConfirmation' => $this->getUnitsChangeConfirmation($product),
                            ],
                            'marketing_weight'     => [
                                'type'        => 'input_number',
                                'label'       => __('Marketing weight'),
                                'information' => __('In product page, this will be displayed in specifications as Net Weight'),
                                'value'       => $product->marketing_weight,
                                'bind'        => [
                                    'suffix'            => 'g',
                                    'maxFractionDigits' => 0
                                ]
                            ],
                            'gross_weight'         => [
                                'type'        => 'input_number',
                                'label'       => __('Gross weight'),
                                'information' => __('In product page, this will be displayed in specifications as Shipping Weight'),
                                'value'       => $product->gross_weight,
                                'bind'        => [
                                    'suffix'            => 'g',
                                    'maxFractionDigits' => 0
                                ]
                            ],
                            'marketing_dimensions' => [
                                'type'        => 'input-dimension',
                                'information' => __('In product page, this will be displayed in specifications as Dimensions'),
                                'label'       => __('Marketing dimension'),
                                'value'       => $product->marketing_dimensions,
                            ],
                            'independent_barcode'  => $product->masterProduct && $barcodeChoice['hasChoice'] ? [
                                'type'        => 'toggle',
                                'label'       => __('Do not follow master barcode'),
                                'value'       => $product->independent_barcode,
                                'information' => __('The GTIN is chosen once on the master composition. Enabling this lets this shop publish a different one.'),
                            ] : null,
                            'barcode'              => [
                                'type'        => 'barcode_choice',
                                'label'       => __('Barcode'),
                                'value'       => $product->barcode,
                                /* One trade unit mirrors it, and a child following its master is decided there. */
                                'readonly'    => (!$barcodeChoice['hasChoice'] || $followsMasterBarcode) && !$barcodeSharedWith,
                                'options'     => $barcodeChoice,
                                'information' => $barcodeSharedWith
                                    ? __('This barcode is also on :listings in this shop. A shop accepts it on one listing only.', ['listings' => implode(', ', $barcodeSharedWith)])
                                    : null,
                            ],


                        ])
                    ],
                $canEditNotForSale
                    ? [
                        'label'  => __('Sale Status'),
                        'icon'   => 'fal fa-cart-arrow-down',
                        'fields' => [
                            'is_for_sale' => [
                                'type'          => 'toggle',
                                'information'   => __("If an item is not for sale, it will not appear in the website's search results and will be excluded from other related features"),
                                'label'         => __('For Sale'),
                                'value'         => $product->is_for_sale,
                            ],
                        ],
                    ] : [],
                $this->preOrderEditFieldsSection(
                    $product,
                    $product->master_product_id
                        ? __('Set on the master product for every shop; a change there replaces what is set here.')
                        : ''
                ),
                [
                    'label'  => __('Sold only to'),
                    'icon'   => 'fal fa-gem',
                    'fields' => [
                        'customer_ids' => [
                            'type'                => 'select_infinite',
                            'label'               => __('Sold only to'),
                            'information'         => __('Only these customers can see and buy this product. Adding a customer takes it off the website. Leave empty to make it a normal product.'),
                            'information_warning' => $this->recentBuyersLeftOut($product, $exclusiveCustomers->pluck('id')->all()),
                            'mode'                => 'tags',
                            'placeholder'         => __('Search customers'),
                            'fetchRoute'          => [
                                'name'       => 'grp.json.shop.customers',
                                'parameters' => ['shop' => $product->shop_id],
                            ],
                            'valueProp'           => 'id',
                            'labelProp'           => 'name',
                            'labelAdditionalProp' => 'reference',
                            'required'            => false,
                            'options'             => $exclusiveCustomers->map(fn ($customer) => [
                                'id'        => $customer->id,
                                'name'      => $customer->name,
                                'reference' => $customer->reference,
                            ])->all(),
                            'value'               => $exclusiveCustomers->pluck('id')->all(),
                            'updateRoute'         => [
                                'name'       => 'grp.models.product.exclusive_customers.update',
                                'parameters' => ['product' => $product->id],
                            ],
                        ],
                    ],
                ],
                [
                    'label'  => __('Trade Unit'),
                    'icon'   => 'fal fa-atom',
                    'fields' => array_filter([
                        'not_follow_master_trade_units' => $product->masterProduct ? [
                            'type'  => 'toggle',
                            'label' => __('Do not follow master trade units'),
                            'value' => $product->not_follow_master_trade_units,
                            'information' => __('Would set product to have standalone trade units (Differs from master)'),
                            'warningText'     => __('Modifying this setting would cause the product to either diverge/follow master') . '. ' . __('Are you sure you want to do this?'),
                            'noSaveButton'    => true,
                            'submitOnConfirm' => true,
                        ] : [],
                        /*
                         * Composition, packing and the price they imply are one decision
                         * with too many controls for this form, so they live on their own
                         * page. This is only the summary and the door.
                         */
                        'composition' => (!$product->masterProduct || $product->not_follow_master_trade_units) ? [
                            'type'         => 'button',
                            'noSaveButton' => true,
                            'label'        => $tradeUnits->map(fn ($tradeUnit) => trimDecimalZeros($tradeUnit['quantity']) . ' × ' . $tradeUnit['code'])->implode(', '),
                            'label_button' => __('Edit composition & packing'),
                            'icon'         => 'fal fa-atom',
                            'type_button'  => 'secondary',
                            'route'        => [
                                'name'       => 'grp.org.shops.show.catalogue.products.all_products.composition',
                                'parameters' => [
                                    'organisation' => $product->organisation->slug,
                                    'shop'         => $product->shop->slug,
                                    'product'      => $product->slug,
                                ]
                            ],
                        ] : [],
                        'customs_trade_unit_id' => (!$product->masterProduct || $product->not_follow_master_trade_units) && $product->tradeUnits->count() > 1
                            ? $this->customsTradeUnitField($product->tradeUnits, $product->customs_trade_unit_id)
                            : [],
                    ]),
                ],
                $product->shop->type == ShopTypeEnum::DROPSHIPPING ? [] : [
                    'label'  => __('Offer Details'),
                    'icon'   => 'fa-light fa-badge-percent',
                    'fields'        => [
                        'is_golden_product' => [
                            'type'          => 'toggle',
                            'label'         => __('Golden Product'),
                            'value'         => $product->is_golden_product,
                            'information'   => __("Would mark the product as Golden Product, which would apply Gold Reward offer to all siblings in basket when a customer added it"),
                            'warningText'   => __('Modifying this setting would mark the product as Golden Product, which would apply Gold Reward offer to all siblings in basket when a customer added it').'. '.__('Are you sure you want to do this?'),
                            'noSaveButton'    => true,
                            'submitOnConfirm' => true,
                        ],
                    ]
                ],
            ]
        );
    }

    /**
     * @param  array<int, int>  $exclusiveCustomerIds
     * @return array<int, array{description: string}>
     */
    private function recentBuyersLeftOut(Product $product, array $exclusiveCustomerIds): array
    {
        if (!$exclusiveCustomerIds || !$product->asset_id) {
            return [];
        }

        $buyers = DB::table('transactions')
            ->join('orders', 'orders.id', 'transactions.order_id')
            ->join('customers', 'customers.id', 'orders.customer_id')
            ->where('transactions.asset_id', $product->asset_id)
            ->whereNull('transactions.deleted_at')
            ->whereNull('orders.deleted_at')
            ->where('orders.created_at', '>', now()->subYear())
            ->whereNotIn('orders.customer_id', $exclusiveCustomerIds)
            ->select('customers.name', 'customers.reference')
            ->distinct()
            ->limit(5)
            ->get();

        if ($buyers->isEmpty()) {
            return [];
        }

        return [
            [
                'description' => __('Ordered in the last year by :customers, who are not on this list and can no longer order it.', [
                    'customers' => $buyers->map(fn ($buyer) => $buyer->name.' ('.$buyer->reference.')')->implode(', '),
                ]),
            ],
        ];
    }

    private function getGpsrTextField(Product $product, string $field, string $label, array $languages): array
    {
        $englishText = $product->getTranslation($field.'_i8n', 'en', false) ?: $product->masterProduct?->$field;

        if (!$englishText) {
            return [
                'type'  => 'textarea',
                'label' => $label,
                'value' => $product->$field,
            ];
        }

        return [
            'type'          => 'input_translation',
            'label'         => $label,
            'language_from' => 'en',
            'full'          => true,
            'main'          => $englishText,
            'languages'     => $languages,
            'mode'          => 'single',
            'textarea'      => true,
            'value'         => $product->$field,
            'reviewed'      => $product->{'is_'.$field.'_reviewed'},
            'history_route' => ['name' => 'grp.models.product.text_versions', 'parameters' => ['product' => $product->id]],
        ];
    }

    private function getTradeUnitsWithPackingData(Product $product)
    {
        $packedIn = $product->getEffectiveStockPackedInByTradeUnit();

        return $product->tradeUnits->map(function ($tradeUnit) use ($packedIn) {
            $packedQuantity = max(1, (int)($packedIn[$tradeUnit->id] ?? 0));

            return array_merge(
                ['quantity' => (int)$tradeUnit->pivot->quantity],
                ['fraction' => $tradeUnit->pivot->quantity / $packedQuantity],
                ['packed_in' => $packedQuantity],
                ['pick_fractional' => riseDivisor(divideWithRemainder(findSmallestFactors($tradeUnit->pivot->quantity / $packedQuantity)), $packedQuantity)],
                $tradeUnit->toArray()
            );
        });
    }

    public function getBreadcrumbs(Product $product, string $routeName, array $routeParameters): array
    {
        return ShowProduct::make()->getBreadcrumbs(
            parent: $this->parent,
            product: $product,
            routeName: preg_replace('/edit$/', 'show', $routeName),
            routeParameters: $routeParameters,
            suffix: '(' . __('Editing') . ')'
        );
    }
}
