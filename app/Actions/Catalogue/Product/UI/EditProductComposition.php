<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\Product\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueAuthorisation;
use App\Actions\Traits\WithMasterAssetTradeUnits;
use App\Actions\Traits\WithUnitsChangeConfirmation;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The composition triangle for a shop product: its trade units, how the warehouse packs
 * them, and the price they imply. Only reachable when the product does not follow its
 * master's trade units, because otherwise the master composition page is the truth.
 */
class EditProductComposition extends OrgAction
{
    use WithCatalogueAuthorisation;
    use WithMasterAssetTradeUnits;
    use WithUnitsChangeConfirmation;

    public function handle(Product $product): Product
    {
        return $product;
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inShop(Organisation $organisation, Shop $shop, Product $product, ActionRequest $request): Product
    {
        $this->initialisationFromShop($shop, $request);

        return $this->handle($product);
    }

    public function htmlResponse(Product $product, ActionRequest $request): Response
    {
        return Inertia::render(
            'Goods/ProductComposition',
            [
                'title'       => __('Composition').': '.$product->code,
                'breadcrumbs' => $this->getBreadcrumbs($product, $request),
                'pageHead'    => [
                    'model'   => __('Composition & packing'),
                    'title'   => $product->code,
                    'icon'    => [
                        'icon'  => ['fal', 'fa-atom'],
                        'title' => __('Composition'),
                    ],
                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exitEdit',
                            'route' => [
                                'name'       => 'grp.org.shops.show.catalogue.products.all_products.show',
                                'parameters' => [
                                    'organisation' => $product->organisation->slug,
                                    'shop'         => $product->shop->slug,
                                    'product'      => $product->slug,
                                ]
                            ]
                        ]
                    ]
                ],
                'formData' => [
                    'blueprint' => $this->getBlueprint($product),
                    'args'      => [
                        'updateRoute' => [
                            'name'       => 'grp.models.product.update',
                            'parameters' => [
                                'product' => $product->id
                            ]
                        ],
                    ]
                ]
            ]
        );
    }

    public function getBlueprint(Product $product): array
    {
        $canEditTradeUnits = !$product->masterProduct || $product->not_follow_master_trade_units;

        /** Units set by hand, and those of a bundle, do not move with the composition, so there is no units or price change to preview. */
        $priceContext = $product->has_independent_units || $product->is_bundle ? null : [
            'price'    => (float) $product->price,
            'rrp'      => (float) $product->rrp,
            'currency' => $product->currency->code,
            'units'    => (float) $product->units,
        ];

        return [
            [
                'label'  => __('Trade units'),
                'icon'   => 'fa-light fa-atom',
                'fields' => array_filter([
                    'trade_units' => $canEditTradeUnits ? [
                        'label'            => __('Trade units'),
                        'saveConfirmation' => $this->getUnitsChangeConfirmation($product),
                        'priceContext'     => $priceContext,
                        'type'             => 'list-selector-trade-unit',
                        'key_quantity'     => 'quantity',
                        'withQuantity'     => true,
                        'full'             => true,
                        'noSaveButton'     => false,
                        'use_confirm'      => false,
                        'is_dropship'      => $product->shop->type == ShopTypeEnum::DROPSHIPPING,
                        'tabs' => array_values(array_filter([
                            $product->family?->masterProductCategory ? [
                                'label'      => __('To do'),
                                'routeFetch' => [
                                    'name'       => 'grp.json.master-product-category.recommended-trade-units',
                                    'parameters' => [
                                        'masterProductCategory' => $product->family->masterProductCategory->id,
                                    ],
                                ],
                            ] : null,
                            [
                                'label'      => __('All'),
                                'search'     => true,
                                'routeFetch' => [
                                    'name' => 'grp.json.master_product_category.all_trade_units',
                                ],
                            ],
                        ])),
                        'value' => $this->getTradeUnitsWithPackingData($product),
                    ] : null,
                    'units' => $this->getUnitsField($product, $this->getUnitsChangeConfirmation($product)),
                    'is_indivisible' => $canEditTradeUnits && $product->tradeUnits->unique('id')->count() > 1 ? [
                        'type'            => 'toggle',
                        'label'           => __('Sold only as a complete set'),
                        'value'           => $product->is_indivisible,
                        'information'     => __('Turn on when a part is useless without the others, like a lamp with its bulb and cable. If one part can not be picked, the warehouse puts the other parts back and the customer is refunded the whole product. When off, the parts found are sent and the customer is refunded only the value of the missing ones.'),
                        'noSaveButton'    => true,
                        'submitOnConfirm' => true,
                        ...$this->getIndivisibleToggleConfirmations($product),
                    ] : null,
                ]),
            ],
        ];
    }

    private function getTradeUnitsWithPackingData(Product $product)
    {
        $packedIn = $product->getEffectiveStockPackedInByTradeUnit();

        return $product->tradeUnits->map(function ($tradeUnit) use ($packedIn) {
            $packedQuantity = max(1, (int)($packedIn[$tradeUnit->id] ?? 0));

            return array_merge(
                ['quantity' => round((float) $tradeUnit->pivot->quantity, 3)],
                ['fraction' => $tradeUnit->pivot->quantity / $packedQuantity],
                ['packed_in' => $packedQuantity],
                ['pick_fractional' => riseDivisor(divideWithRemainder(findSmallestFactors($tradeUnit->pivot->quantity / $packedQuantity)), $packedQuantity)],
                $tradeUnit->toArray()
            );
        });
    }

    public function getBreadcrumbs(Product $product, ActionRequest $request): array
    {
        return ShowProduct::make()->getBreadcrumbs(
            parent: $product->shop,
            product: $product,
            routeName: 'grp.org.shops.show.catalogue.products.all_products.show',
            routeParameters: [
                'organisation' => $product->organisation->slug,
                'shop'         => $product->shop->slug,
                'product'      => $product->slug,
            ],
            suffix: '('.__('Composition').')'
        );
    }
}
