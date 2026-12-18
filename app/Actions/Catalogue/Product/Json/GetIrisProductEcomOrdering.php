<?php

/*
 * author Arya Permana - Kirin
 * created on 04-06-2025-16h-03m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Catalogue\Product\Json;

use App\Actions\Catalogue\Product\GetProductIncomingStock;
use App\Actions\Ordering\PreOrder\GetProductPreOrder;
use App\Actions\IrisAction;
use App\Models\Catalogue\Product;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class GetIrisProductEcomOrdering extends IrisAction
{
    public function handle(Product $product): array
    {
        $response = [];
        $customer = request()->user()?->customer;
        if ($customer) {
            $favourite           = $customer->favourites()->where('product_id', $product->id)->whereNull('unfavourited_at')->first();
            $backInStockReminder = $customer->BackInStockReminder()->where('product_id', $product->id)->first();
            $back_in_stock       = (bool)$backInStockReminder;
            $back_in_stock_id    = $backInStockReminder?->id;
            $basket              = $customer->orderInBasket;
            $quantityOrdered     = null;
            $transactionId       = null;
            $offerNetAmountPerQuantity = null;
            $offersData           = [];
            if ($basket) {
                $transaction = DB::table('transactions')->where('order_id', $basket->id)
                    ->where('model_id', $product->id)->where('model_type', 'Product')
                    ->whereNull('deleted_at')
                    ->select([
                        'id',
                        'quantity_ordered',
                        'offers_data',
                        'net_amount',
                    ])
                    ->first();
                if ($transaction) {
                    $quantityOrdered = $transaction->quantity_ordered;
                    $transactionId   = $transaction->id;
                    $offersData                 = json_decode($transaction->offers_data, 1);
                    $offerNetAmountPerQuantity  = (int)$transaction->quantity_ordered ? ($transaction->net_amount / ((int)$transaction->quantity_ordered ?? null)) : null;
                }
            }


            $expectedBackInStock = $product->available_quantity > 0 ? null : GetProductIncomingStock::make()->earliestIncoming($product);

            $response = [
                'expected_back_in_stock_at'          => $expectedBackInStock['eta'] ?? null,
                'expected_back_in_stock_is_estimate' => $expectedBackInStock['is_estimate'] ?? false,
                'is_favourite'                      => (bool)$favourite,
                'back_in_stock'                     => $back_in_stock,
                'back_in_stock_id'                  => $back_in_stock_id,
                'quantity_ordered'                  => $quantityOrdered,
                'transaction_id'                    => $transactionId,
                'stock'                             => $product->available_quantity,
                'quantity_ordered_new'              => $quantityOrdered ? (float) $quantityOrdered : null,
                'offers_data'                       => $offersData,
                'offer_net_amount_per_quantity'     => $offerNetAmountPerQuantity,
                'offer_price_per_unit'              => $offerNetAmountPerQuantity ? $offerNetAmountPerQuantity / $product->units : null,
                'pre_order'                         => GetProductPreOrder::make()->withPalletEstimateFor(GetProductPreOrder::make()->handle($product), $customer),
            ];
        }

        return $response;
    }


    public function asController(Product $product, ActionRequest $request): array
    {
        $this->initialisation($request);

        return $this->handle($product);
    }

    public function jsonResponse(array $products): array|\Illuminate\Http\Resources\Json\JsonResource
    {
        return $products;
    }

}
