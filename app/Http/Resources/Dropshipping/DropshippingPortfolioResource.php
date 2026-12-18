<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 May 2026 15:14:40 Nepal Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dropshipping;

use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Helpers\NaturalLanguage;
use App\Helpers\PlatformResponseFormatter;
use App\Models\Catalogue\Product;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @property string $slug
 * @property string $code
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property string $name
 * @property mixed $state
 * @property string $shop_slug
 * @property mixed $shop_code
 * @property mixed $shop_name
 * @property mixed $department_slug
 * @property mixed $department_code
 * @property mixed $department_name
 * @property mixed $family_slug
 * @property mixed $family_code
 * @property mixed $family_name
 * @property StoredItem|Product $item
 * @property mixed $margin
 * @property mixed $platform_product_id
 * @property mixed $item_description
 * @property mixed $id
 * @property mixed $is_bundle
 * @property mixed $selling_price
 * @property mixed $platform_handle
 * @property mixed $item_id
 * @property mixed $bundle_id
 * @property mixed $is_for_sale
 * @property mixed $rrp
 *
 */
class DropshippingPortfolioResource extends JsonResource
{
    public function toArray($request): array
    {
        if ($department = $this->item?->department) {
            $department = $department->name.', ';
        }
        $quantity         = $this->item->available_quantity;
        $itemId           = $this->item->current_historic_asset_id;
        $weight           = $this->item->gross_weight;
        $marketing_weight = $this->item->marketing_weight;
        $dimension        = NaturalLanguage::make()->dimensions(json_encode($this->item->marketing_dimensions));
        $price            = $this->item->price;
        $image            = $this->item->imageSources(64, 64);
        $fullSizeImage    = $this->item->imageSources();
        $category         = $department.$this->item->family?->name;


        $shopifyUploadRoute = [];
        $wooUploadRoute     = [];
        $ebayUploadRoute    = [];
        $amazonUploadRoute  = [];
        $magentoUploadRoute = [];


        if ($this->platform->type != PlatformTypeEnum::MANUAL && $this->customerSalesChannel->user) {
            if ($this->platform->type == PlatformTypeEnum::SHOPIFY) {
                $shopifyUploadRoute = [
                    'platform_upload_portfolio' => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.shopify.single_upload',
                        'parameters' => [
                            'shopifyUser' => $this->customerSalesChannel->user->id,
                            'portfolio'   => $this->id
                        ]
                    ],
                ];
            }

            if ($this->platform->type == PlatformTypeEnum::WOOCOMMERCE) {
                $wooUploadRoute = [
                    'platform_upload_portfolio' => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.woo.single_upload',
                        'parameters' => [
                            'wooCommerceUser' => $this->customerSalesChannel->user->id,
                            'portfolio'       => $this->id
                        ]
                    ],
                ];
            }

            if ($this->platform->type == PlatformTypeEnum::EBAY) {
                $ebayUploadRoute = [
                    'platform_upload_portfolio' => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.ebay.single_upload',
                        'parameters' => [
                            'ebayUser'  => $this->customerSalesChannel->user->id,
                            'portfolio' => $this->id
                        ]
                    ],
                ];
            }

            if ($this->platform->type == PlatformTypeEnum::AMAZON) {
                $amazonUploadRoute = [
                    'platform_upload_portfolio' => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.amazon.single_upload',
                        'parameters' => [
                            'amazonUser' => $this->customerSalesChannel->user->id,
                            'portfolio'  => $this->id
                        ]
                    ],
                ];
            }

            if ($this->platform->type == PlatformTypeEnum::MAGENTO) {
                $magentoUploadRoute = [
                    'platform_upload_portfolio' => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.magento.single_upload',
                        'parameters' => [
                            'magentoUser' => $this->customerSalesChannel->user->id,
                            'portfolio'   => $this->id
                        ]
                    ],
                ];
            }
        }

        $platformError = $this->platform_status
            ? []
            : PlatformResponseFormatter::make()->format($this->errors_response);

        return [
            'id'                    => $this->id,
            'item_id'               => $itemId,
            'product_id'            => $this->item_id,
            'code'                  => $this->item?->code ?? $this->item_code,
            'currency_code'         => $this->item?->currency?->code,
            'handle'                => $this->platform_handle,
            'name'                  => $this->customer_product_name ?? $this->item?->name ?? $this->item_name ?? $this->item?->code,
            'description'           => $this->customer_description ?? $this->item?->description ?? $this->item_description,
            'quantity_left'         => $quantity,
            'weight'                => $weight,
            'marketing_weight'      => $marketing_weight,
            'dimension'             => $dimension,
            'price'                 => $price,
            'price_include_vat'     => $price,
            'selling_price'         => $this->selling_price,
            'customer_price'        => $this->customer_price,
            'status'                => $this->status,
            'margin'                => percentage($this->margin, 1),
            'image'                 => $image,
            'full_size_image'       => $fullSizeImage,
            'type'                  => $this->item_type,
            'created_at'            => $this->created_at,
            'updated_at'            => $this->updated_at,
            'platform_product_id'   => $this->platform_product_id,
            'upload_warning'        => $this->upload_warning,
            'message'               => $this->platform_status ? (Arr::get($this->data, 'price_refusal') ?? 'OK') : Arr::get($platformError, 'message'),
            'message_hint'          => Arr::get($platformError, 'hint'),
            'shopify_product_data'  => Arr::get($this->data, 'shopify_product', []),
            'platform_product_data' => match ($this->platform->type) {
                PlatformTypeEnum::WOOCOMMERCE => Arr::get($this->data, 'woo_product', []),
                PlatformTypeEnum::EBAY => Arr::get($this->data, 'ebay_product', []),
                default => [],
            },

            'portfolio_data' => $this->data,
            'bundle_id' => $this->bundle_id,
            'is_bundle' => $this->is_bundle,

            'is_platform_draft'                      => (bool) Arr::get($this->data, 'is_platform_draft'),
            'has_valid_platform_product_id'          => $this->has_valid_platform_product_id,
            'exist_in_platform'                      => $this->exist_in_platform,
            'platform_status'                        => $this->platform_status,
            'platform_possible_matches'              => $this->platform_possible_matches,
            'customer_sales_channel_platform_status' => $this->customerSalesChannel->platform_status,

            'category'         => $category,
            'platform'         => $this->platform->type,
            'delete_portfolio' => [
                'method'     => 'delete',
                'name'       => 'retina.models.portfolio.delete',
                'parameters' => [
                    'portfolio' => $this->id
                ]
            ],
            'unlink_portfolio' => [
                'method'     => 'delete',
                'name'       => 'retina.models.portfolio.unlink',
                'parameters' => [
                    'portfolio' => $this->id
                ]
            ],
            'update_portfolio' => [
                'method'     => 'patch',
                'name'       => 'retina.models.portfolio.update',
                'parameters' => [
                    'portfolio' => $this->id
                ]
            ],
            'product_state'             => $this->product_state ?? null,
            'is_for_sale'               => ($this->is_bundle ? true : $this->is_for_sale) ?? null,
            'product_rrp'               => $this->rrp,
            ...$shopifyUploadRoute,
            ...$wooUploadRoute,
            ...$ebayUploadRoute,
            ...$amazonUploadRoute,
            ...$magentoUploadRoute
        ];
    }
}
