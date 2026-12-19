<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 06 Apr 2024 09:40:37 Central Indonesia Time, Bali Office, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Ordering;

use App\Actions\Catalogue\Variant\GetVariantProductSizeLabel;
use App\Actions\Helpers\Images\GetPictureSources;
use App\Models\Catalogue\Product;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use App\Models\Web\Webpage;
use App\Actions\Traits\WithMarginData;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property string $slug
 * @property string $code
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property string $name
 * @property string $state
 * @property string $shop_slug
 * @property string $date
 * @property string $reference
 * @property mixed $id
 * @property mixed $quantity_ordered
 * @property mixed $status
 * @property mixed $quantity_bonus
 * @property mixed $quantity_dispatched
 * @property mixed $quantity_fail
 * @property mixed $quantity_cancelled
 * @property mixed $gross_amount
 * @property mixed $net_amount
 * @property string $asset_code
 * @property string $asset_name
 * @property string $asset_type
 * @property string $product_slug
 * @property string $currency_code
 * @property mixed $order_id
 * @property mixed $price
 * @property mixed $offers_data
 * @property mixed $product_image_id
 * @property mixed $model_type
 * @property mixed $product_id
 * @property mixed $discretionary_offer
 * @property mixed $discretionary_offer_label
 * @property mixed $transaction_label
 * @property mixed $product_units
 * @property mixed $units_changed_to
 * @property mixed $quantity_picked
 * @property bool $is_cut_view
 * @property string|null $batch_codes
 * @property string|null $un_numbers
 * @property mixed $is_on_demand
 * @property mixed $shelf_quantity
 * @property mixed $is_gift
 * @property mixed $is_follow_on
 */
class TransactionsResource extends JsonResource
{
    use WithMarginData;

    public function toArray($request): array
    {
        $quantityOrdered = $this->quantity_ordered;
        if ($this->is_follow_on) {
            $quantityOrdered = $this->quantity_ordered + $this->quantity_bonus;
        }

        $quantityOrderedFractional = riseDivisor(
            divideWithRemainder(
                findSmallestFactors(
                    $quantityOrdered ?? 0
                )
            ),
            $this->product_units
        );
        $quantityPickedFractional     = riseDivisor(
            divideWithRemainder(
                findSmallestFactors(
                    $this->quantity_picked ?? 0
                )
            ),
            $this->product_units
        );
        $quantityDispatchedFractional = riseDivisor(
            divideWithRemainder(
                findSmallestFactors(
                    $this->quantity_dispatched ?? 0
                )
            ),
            $this->product_units
        );
        $quantityBonusFractional      = riseDivisor(
            divideWithRemainder(
                findSmallestFactors(
                    $this->quantity_bonus ?? 0
                )
            ),
            $this->product_units
        );

        $media = null;
        if ($this->product_image_id) {
            $media = $this->resource->relationLoaded('productImage') ? $this->resource->getRelation('productImage') : Media::find($this->product_image_id);
        }

        $webpageUrl = null;
        $webpage = null;
        if ($this->model_type === class_basename(Product::class)) {
            $webpage = $this->resource->relationLoaded('productWebpage')
                ? $this->resource->getRelation('productWebpage')
                : Webpage::where('model_id', $this->product_id)->where('model_type', class_basename(Product::class))->first();
            $webpageUrl = $webpage?->getUrl();
        }


        return [
            'id'                             => $this->id,
            'product_id'                     => $this->product_id,
            'state'                          => $this->state,
            'status'                         => $this->status,
            'model_type'                     => $this->model_type,
            'quantity_ordered'               => trimDecimalZeros($quantityOrdered),
            'quantity_ordered_fractional'    => $quantityOrderedFractional,
            'quantity_bonus'                 => trimDecimalZeros($this->quantity_bonus),
            'quantity_bonus_fractional'      => $quantityBonusFractional,
            'quantity_picked'                => trimDecimalZeros($this->quantity_picked),
            'quantity_picked_fractional'     => $quantityPickedFractional,
            'quantity_dispatched'            => trimDecimalZeros($this->quantity_dispatched),
            'quantity_dispatched_fractional' => $quantityDispatchedFractional,
            'quantity_fail'                  => $this->quantity_fail,
            'quantity_cancelled'             => trimDecimalZeros($this->quantity_cancelled),
            'gross_amount'                   => $this->gross_amount,
            'net_amount'                     => $this->net_amount,
            'price'                          => $this->price,
            'asset_code'                     => $this->asset_code,
            'asset_name'                     => $this->asset_name,
            'size_label'                     => GetVariantProductSizeLabel::make()->forBasketLine($this->variant_option_label, $this->asset_code, $this->product_unit, $this->product_units),
            'asset_type'                     => $this->asset_type,
            'units'                          => trimDecimalZeros($this->product_units),
            'image'                          => $media ? ['thumbnail' => GetPictureSources::run($media->getImage()->resize(0, 48))] : null,
            'product_slug'                   => $this->product_slug,
            'created_at'                     => $this->created_at,
            'currency_code'                  => $this->currency_code,
            'available_quantity'             => $this->available_quantity ?? 0,
            'is_on_demand'                   => (bool) $this->is_on_demand,
            'shelf_quantity'                 => $this->shelf_quantity === null ? null : (int) $this->shelf_quantity,
            'webpage_url'                    => $webpageUrl,
            'webpage_canonical_url'          => $webpage?->getCanonicalUrl(),
            'offers_data'                    => $this->offers_data,
            'discretionary_offer'            => $this->discretionary_offer !== null ? 100 * $this->discretionary_offer : null,
            'discretionary_offer_label'      => $this->discretionary_offer_label,
            'transaction_label'              => $this->transaction_label,
            'product_units'                  => $this->product_units,
            'units_changed_to'               => $this->units_changed_to,
            'is_cut_view'                    => $this->is_cut_view,
            'is_gift'                        => $this->is_gift,
            'is_follow_on'                   => $this->is_follow_on,
            'batch_codes'                    => $this->batch_codes,
            'un_numbers'                     => $this->un_numbers ? json_decode($this->un_numbers) : null,
            'margin'                         => $this->when(
                array_key_exists('margin_actual_cost', $this->resource->getAttributes()),
                fn () => $this->marginFields($this->model_type, $this->net_amount, $this->org_net_amount, $this->margin_actual_cost, $this->margin_estimated_cost, $this->margin_quantity_picked, $this->margin_quantity_ordered)
            ),
            'upcoming_transaction_type'          => $this->upcoming_transaction_type,
            'upcoming_transaction_private_notes' => $this->upcoming_transaction_private_notes,
            'upcoming_transaction_public_notes'  => $this->upcoming_transaction_public_notes,

            'deleteRoute' => $request->user() instanceof User
                ? [
                    'name'       => 'grp.models.transaction.delete',
                    'parameters' => [
                        'transaction' => $this->id
                    ],
                    'method'     => 'delete'
                ]
                : [
                    'name'       => 'retina.models.transaction.delete',
                    'parameters' => [
                        'transaction' => $this->id
                    ],
                    'method'     => 'delete'
                ],
            'updateRoute' => $request->user() instanceof User
                ? [
                    'name'       => 'grp.models.transaction.update',
                    'parameters' => [
                        'transaction' => $this->id
                    ],
                    'method'     => 'patch'
                ]
                : [
                    'name'       => 'retina.models.transaction.update',
                    'parameters' => [
                        'transaction' => $this->id
                    ],
                    'method'     => 'patch'
                ],
        ];
    }
}
