<?php

/*
 * author Arya Permana - Kirin
 * created on 25-06-2025-10h-48m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/


/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 13-05-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Http\Resources\Api;

use App\Actions\Catalogue\Product\GetProductsSafetyData;
use App\Models\Catalogue\Product;
use App\Models\Fulfilment\StoredItem;
use Illuminate\Http\Resources\Json\JsonResource;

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
 *
 */
class PortfolioResource extends JsonResource
{
    public function toArray($request): array
    {
        $quantity = 0;
        $itemId   = null;
        if ($this->item instanceof StoredItem) {
            $quantity = $this->item->total_quantity;
            $itemId = $this->item->id;
            $weight = 0;
            $price = 0;
            $image = null;
        } elseif ($this->item instanceof Product) {
            $quantity = $this->item->available_quantity;
            $itemId = $this->item->id;
            $weight = $this->item->gross_weight;
            $price = $this->item->price;
            $image = $this->item->imageSources(64, 64);
        }

        $product = $this->item instanceof Product ? $this->item : null;

        return [
            'id'                        => $this->id,
            'item_id'                   => $itemId,
            'slug'                      => $this->item?->slug,
            'code'                      => $this->item?->code ?? $this->item_code,
            'currency_code'             => $this->item?->currency?->code,
            'name'                      => $this->item?->name ?? $this->item_name ?? $this->item?->code,
            'ingredients'               => $this->item instanceof Product ? $this->item->marketing_ingredients : null,
            'description'               => $product?->description,
            'description_extra'         => $product?->description_extra,
            'customer_product_name'     => $this->customer_product_name,
            'customer_description'      => $this->customer_description,
            'selling_price'             => $this->selling_price,
            'quantity_left'             => $quantity,
            'weight'                    => $weight,
            'price'                     => $price,
            'image'                     => $image,
            'type'                      => $this->item_type,
            'ean_barcode'               => $this->item?->barcode,
            'created_at'                => $this->created_at,
            'updated_at'                => $this->updated_at,
            'department_slug'           => $product?->department?->slug,
            'department_name'           => $product?->department?->name,
            'sub_department_slug'       => $product?->subDepartment?->slug,
            'sub_department_name'       => $product?->subDepartment?->name,
            'family_slug'               => $product?->family?->slug,
            'family_name'               => $product?->family?->name,
            ...($product ? GetProductsSafetyData::run([$product->id])[$product->id] : []),
        ];
    }
}
