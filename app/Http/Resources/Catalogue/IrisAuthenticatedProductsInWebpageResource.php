<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 19 Jul 2024 15:08:19 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Catalogue;

use App\Actions\Ordering\PreOrder\GetProductPreOrder;
use App\Actions\Catalogue\Product\GetProductIncomingStock;
use App\Http\Resources\HasSelfCall;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\AbstractPaginator;
use App\Http\Resources\Traits\HasCardWebImages;
use App\Http\Resources\Traits\HasPriceMetrics;
use App\Http\Resources\Traits\HasProductBadge;
use App\Http\Resources\Traits\HasProductOfferPrices;

/**
 * @property string $slug
 * @property mixed $image_id
 * @property string $code
 * @property mixed $family_code
 * @property string $name
 * @property mixed $available_quantity
 * @property mixed $price
 * @property mixed $state
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property mixed $units
 * @property mixed $unit
 * @property mixed $status
 * @property mixed $rrp
 * @property mixed $id
 * @property string $url
 * @property mixed $currency
 * @property mixed $currency_code
 * @property mixed $web_images
 * @property mixed $top_seller
 * @property mixed $parent_url
 * @property mixed $group_id
 * @property mixed $organisation_id
 * @property mixed $webpage_id
 * @property mixed $website_id
 * @property mixed $shop_id
 * @property mixed $quantity_ordered
 * @property mixed $canonical_url
 * @property mixed $offers_data
 * @property mixed $product_offers_data
 * @property mixed $net_amount
 * @property mixed $is_on_demand
 * @property mixed $is_golden_product
 * @property mixed $variant_id
 * @property mixed $step_discount_data
 * @property string|null $expected_back_in_stock_at
 * @property bool $expected_back_in_stock_is_estimate
 * @property array|null $pre_order
 */
class IrisAuthenticatedProductsInWebpageResource extends JsonResource
{
    use HasSelfCall;
    use HasPriceMetrics;
    use HasProductBadge;
    use HasCardWebImages;
    use HasProductOfferPrices;

    public static function collection($resource): AnonymousResourceCollection
    {
        $products = collect($resource instanceof AbstractPaginator ? $resource->items() : $resource)
            ->filter(fn ($product) => is_object($product));

        $outOfStockProductIds = $products
            ->filter(fn ($product) => $product->available_quantity <= 0)
            ->pluck('id')
            ->all();

        $expectedBackInStock = GetProductIncomingStock::make()->earliestIncomingByProduct($outOfStockProductIds);

        $productIds = $products->pluck('id')->all();

        $preOrders = GetProductPreOrder::make()->byProductId($productIds);

        $favourites             = null;
        $backInStockReminderIds = null;

        $customer = request()->user()?->customer;
        if ($customer) {
            $favourites = $customer->favourites()
                ->whereIn('product_id', $productIds)
                ->orderBy('id')
                ->get(['id', 'product_id', 'unfavourited_at'])
                ->unique('product_id')
                ->keyBy('product_id');

            $backInStockReminderIds = $customer->backInStockReminder()
                ->whereIn('product_id', $productIds)
                ->orderBy('id')
                ->get(['id', 'product_id'])
                ->unique('product_id')
                ->pluck('id', 'product_id');
        }

        $products->each(function ($product) use ($expectedBackInStock, $preOrders, $customer, $favourites, $backInStockReminderIds) {
            $product->expected_back_in_stock_at          = $expectedBackInStock[$product->id]['eta'] ?? null;
            $product->expected_back_in_stock_is_estimate = $expectedBackInStock[$product->id]['is_estimate'] ?? false;
            $product->pre_order                 = $preOrders[$product->id] ?? null;

            if ($customer) {
                $product->customer_flags_preloaded  = true;
                $product->customer_favourite        = $favourites->get($product->id);
                $product->back_in_stock_reminder_id = $backInStockReminderIds->get($product->id);
            }
        });

        return parent::collection($resource);
    }

    public function toArray($request): array
    {
        $favourite        = false;
        $back_in_stock_id = null;
        $back_in_stock    = false;

        if ($this->resource->customer_flags_preloaded ?? false) {
            $favourite        = $this->resource->customer_favourite;
            $back_in_stock_id = $this->resource->back_in_stock_reminder_id;
            $back_in_stock    = $back_in_stock_id !== null;
        } elseif ($customer = $request->user()?->customer) {
            $favourite = $customer->favourites()->where('product_id', $this->id)->first();

            $set_data_back_in_stock = $customer->backInStockReminder()
                ->where('product_id', $this->id)
                ->first();

            if ($set_data_back_in_stock) {
                $back_in_stock    = true;
                $back_in_stock_id = $set_data_back_in_stock->id;
            }
        }

        [$margin, $rrpPerUnit, $profit, $profitPerUnit, $units, $pricePerUnit] = $this->getPriceMetrics($this->rrp, $this->price, $this->units);

        $offerNetAmountPerQuantity = (int)$this->quantity_ordered ? ($this->net_amount / ((int)$this->quantity_ordered)) : null;

        return [
            'id'                         => $this->id,
            'code'                       => $this->code,
            'slug'                       => $this->slug,
            'family_code'                => $this->family_code,
            'name'                       => $this->name,
            'stock'                      => $this->available_quantity,
            'price'                      => $this->price,
            'rrp'                        => $this->rrp,
            'rrp_per_unit'               => $rrpPerUnit,
            'margin'                     => $margin,
            'profit'                     => $profit,
            'state'                      => $this->state,
            'status'                     => $this->status,
            'created_at'                 => $this->created_at,
            'updated_at'                 => $this->updated_at,
            'units'                      => $units,
            'unit'                       => $this->unit,
            'url'                        => $this->canonical_url,
            'top_seller'                 => $this->top_seller,
            ...$this->getProductBadgeData(),
            'web_images'                 => $this->getCardWebImages($this->web_images),
            'audio'                      => $this->audio_ulid ? '/audio/'.$this->audio_ulid : null,
            'transaction_id'             => $this->transaction_id ?? null,
            'quantity_ordered'           => (int)$this->quantity_ordered ?? 0,
            'quantity_ordered_new'       => (int)$this->quantity_ordered ?? 0,  // To editable in Frontend
            'is_favourite'               => $favourite && !$favourite->unfavourited_at ?? false,
            'is_back_in_stock'           => $back_in_stock,
            'back_in_stock_id'           => $back_in_stock_id,
            'profit_per_unit'            => $profitPerUnit,
            'price_per_unit'             => $pricePerUnit,
            'available_quantity'         => $this->available_quantity,
            'expected_back_in_stock_at'  => $this->expected_back_in_stock_at ?? null,
            'expected_back_in_stock_is_estimate' => $this->expected_back_in_stock_is_estimate ?? false,
            'is_on_demand'               => $this->is_on_demand,
            'pre_order'                  => GetProductPreOrder::make()->withPalletEstimateFor($this->pre_order ?? null, $request->user()?->customer),
            'offers_data'                => $this->offers_data, // this comes from transaction.offers_data


            ...$this->getProductOfferPrices(),

            'offer_net_amount_per_quantity' => $offerNetAmountPerQuantity,
            'offer_price_per_unit'          => $offerNetAmountPerQuantity ? $offerNetAmountPerQuantity / ($units > 0 ? $units : 1) : null,

        ];
    }


}
