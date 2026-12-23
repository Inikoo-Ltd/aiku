<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 06 Apr 2026 16:00:15 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Iris\Basket;

use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Helpers\WebsiteLanguage;
use App\Actions\Catalogue\Product\Json\WithVariantColumns;
use App\Actions\Catalogue\Variant\GetVariantProductSizeLabel;
use App\Actions\Traits\HasBasketDetails;
use App\Actions\IrisAction;
use App\Actions\Ordering\Order\GetVoucherData;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;
use Illuminate\Support\Number;

class FetchIrisEcomBasket extends IrisAction
{
    use \App\Actions\Traits\WithLineTaxCategories;
    use HasBasketDetails;
    use WithVariantColumns;

    public function handle(ActionRequest $request): Order|null
    {
        $customer = $request->user()?->customer;
        if (!$customer?->current_order_in_basket_id) {
            return null;
        }

        return Order::where('id', $customer->current_order_in_basket_id)->where('customer_id', $customer->id)->where('state', OrderStateEnum::CREATING)->first();
    }

    public function asController(ActionRequest $request): Order|null
    {
        $this->initialisation($request);

        return $this->handle($request);
    }

    public function htmlResponse(): array
    {
        return [];
    }

    public function jsonResponse(?Order $order): array|null
    {
        if (!$order) {
            return null;
        }

        $orderArr['order_data'] = [
            'id'                  => $order->id,
            'reference'           => $order->reference,
            'is_premium_dispatch' => $order->is_premium_dispatch,
            'has_extra_packing'   => $order->has_extra_packing,
            'has_insurance'       => $order->has_insurance,
            'has_gift_message'    => $order->has_gift_message,
            'gift_message'        => $order->gift_message,
            'has_gift_message_pdf' => $order->attachments()->wherePivot('scope', 'GiftMessage')->exists(),
            'gift_message_pdf_name' => $order->giftMessagePdfName(),
            'voucher_code'        => data_get($order->data, 'voucher_code'),
            'customer_notes'      => $order->customer_notes,
            'shipping_notes'      => $order->shipping_notes,
        ];

        $charges         = $this->getBasketCharges($order);
        $premiumDispatch = $charges['premium_dispatch'];
        $extraPacking    = $charges['extra_packing'];
        $insurance       = $charges['insurance'];
        $giftMessage     = $charges['gift_message'];

        $hasDiscounts = $order->goods_amount != $order->gross_amount;


        $grGifts = $this->getGrGifts($order);


        if ($hasDiscounts) {
            $itemsData = [
                [
                    [
                        'label'       => __('Gross'),
                        'price_base'  => 'Multiple',
                        'price_total' => $order->gross_amount
                    ],
                    [
                        'label'             => __('Discounts'),
                        'label_class'       => 'text-green-600',
                        'information'       => '',
                        'price_total'       => -($order->gross_amount - $order->goods_amount),
                        'price_total_class' => 'text-green-600 font-medium'
                    ],
                    [
                        'label'       => __('Items net'),
                        'information' => '',
                        'price_total' => $order->goods_amount
                    ],
                ],
            ];
        } else {
            $itemsData = [
                [
                    [
                        'label'       => __('Products'),
                        'quantity'    => $order->stats->number_item_transactions,
                        'price_base'  => 'Multiple',
                        'price_total' => $order->goods_amount
                    ],
                ]
            ];
        }

        $taxCategory  = $order->taxCategory;
        $orderSummary = $itemsData;

        $orderSummary[] = [
            [
                'label'       => __('Charges'),
                'information' => '',
                'price_total' => $order->charges_amount
            ],
            [
                'label'         => __('Shipping'),
                'label_class'   => '',  // TODO INI-1762: make it 'text-green-600' if have discount shipping
                'is_discounted' => false,
                'discount_data' => null,
                'information'   => '',
                'price_total'   => $order->shipping_amount,
                'is_tbc'        => UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order),
            ]
        ];

        $orderSummary[] =
            [
                [
                    'label'       => __('Net'),
                    'information' => '',
                    'price_total' => $order->net_amount
                ],
                ...$this->getOrderTaxRows($order),
            ];

        $orderSummary[] = [
            [
                'label'       => __('Total'),
                'price_total' => $order->total_amount
            ],
        ];

        $orderArr['order_summary'] = $orderSummary;
        $orderArr['balance']       = $order->customer->balance;

        $productsData = DB::table('transactions')
            ->select(
                'transactions.id',
                'transactions.offers_data',
                'net_amount',
                'quantity_ordered',
                'gross_amount',
                'products.url',
                'products.id as product_id',
                WebsiteLanguage::column('products.name'),
                'products.units',
                'products.unit',
                'products.code',
                'products.available_quantity',
                'products.web_images',
                'products.offers_data as product_offers_data',
                'products.department_id',
                'products.sub_department_id',
                'products.family_id',
                'webpages.url as canonical_url',
                $this->getVariantOptionLabelColumn()
            )
            ->where('transactions.model_type', 'Product')
            ->leftjoin('assets', 'transactions.asset_id', '=', 'assets.id')
            ->leftjoin('products', 'assets.model_id', '=', 'products.id')
            ->leftJoin('webpages', 'webpages.id', '=', 'products.webpage_id')
            ->whereNull('transactions.deleted_at')
            ->where('transactions.order_id', $order->id)
            ->orderBy('transactions.created_at', 'desc')
            ->get();


        $transactions = [];
        foreach ($productsData as $productData) {
            $imageData         = is_string($productData->web_images) ? json_decode($productData->web_images, true) : $productData->web_images;
            $webImageThumbnail = Arr::get($imageData, 'main.original');

            $transactions[] = [
                'transaction_id'       => $productData->id,
                'id'                   => $productData->product_id,
                'net_amount'           => $productData->net_amount,
                'gross_amount'         => $productData->gross_amount,
                'quantity_ordered'     => (float) $productData->quantity_ordered,
                'quantity_ordered_new' => (float) $productData->quantity_ordered,
                'available_quantity'   => $productData->available_quantity,
                'canonical_url'        => $productData->canonical_url,
                'offers_data'          => json_decode($productData->offers_data, 1),
                'product_offers_data'  => json_decode($productData->product_offers_data, true),
                'name'                 => $productData->name,
                'code'                 => $productData->code,
                'size_label'           => GetVariantProductSizeLabel::make()->forBasketLine($productData->variant_option_label, $productData->code, $productData->unit, $productData->units),
                'units'                => (int)$productData->units,
                'web_image_thumbnail'  => $webImageThumbnail,
                'department_id'        => $productData->department_id,
                'sub_department_id'    => $productData->sub_department_id,
                'family_id'            => $productData->family_id,
            ];
        }


        $orderArr['products'] = $transactions;
        $orderArr['bonus_stock'] = GetBasketBonusStockPreview::run($order);

        // Section: Missed Offers - Maybe can take from HasBasketDetails->getMissedOffers()
        $shopOffersData            = $this->shop->offers_data;
        $orderArr['missed_offers'] = [];
        if (Arr::get($shopOffersData, 'fob.active')) {
            $numberOrders = DB::table('orders')->where('customer_id', $order->customer_id)
                ->whereNotIn('state', [
                    OrderStateEnum::CANCELLED->value,
                    OrderStateEnum::CREATING->value,
                ])->count();

            $amountNeededToGetFob = (float)Arr::get($shopOffersData, 'fob.min_amount') - $order->gross_amount;

            if ($numberOrders == 0 && $order->gross_amount < Arr::get($shopOffersData, 'fob.min_amount')) {
                $label = __(Arr::get($shopOffersData, 'fob.missined_offer_label'), [
                    'amount'         => Number::currency($amountNeededToGetFob, $order->currency->code),
                    'percentage_off' => Arr::get($shopOffersData, 'fob.percentage_off').''
                ]);

                $orderArr['missed_offers']['fob'] = [
                    'label' => $label
                ];
            }
        }

        $orderArr['charges'] = [
            'premium_dispatch' => $premiumDispatch ? [
                'id'           => $premiumDispatch->id,
                'key_db'       => 'is_premium_dispatch',
                'route_update' => [
                    'name'       => 'iris.models.order.update_premium_dispatch',
                    'parameters' => [
                        'order' => $order->id
                    ]
                ],
                'description'  => $premiumDispatch->description,
                'amount'       => Arr::get($premiumDispatch->settings, 'amount', 0),
                'label'        => $premiumDispatch->label ?? $premiumDispatch->name,
                'name'         => $premiumDispatch->name,
            ] : null,
            'extra_packing'    => $extraPacking ? [
                'id'           => $extraPacking->id,
                'key_db'       => 'has_extra_packing',
                'route_update' => [
                    'name'       => 'iris.models.order.update_extra_packing',
                    'parameters' => [
                        'order' => $order->id
                    ]
                ],
                'description'  => $extraPacking->description,
                'amount'       => Arr::get($extraPacking->settings, 'amount', 0),
                'label'        => $extraPacking->label ?? $extraPacking->name,
                'name'         => $extraPacking->name,
            ] : null,
            'insurance'        => $insurance ? [
                'id'           => $insurance->id,
                'key_db'       => 'has_insurance',
                'route_update' => [
                    'name'       => 'iris.models.order.update_insurance',
                    'parameters' => [
                        'order' => $order->id
                    ]
                ],
                'description'  => $insurance->description,
                'amount'       => Arr::get($insurance->settings, 'amount', 0),
                'label'        => $insurance->label ?? $insurance->name,
                'name'         => $insurance->name,
            ] : null,
            'gift_message'     => $giftMessage ? [
                'id'           => $giftMessage->id,
                'key_db'       => 'has_gift_message',
                'route_update' => [
                    'name'       => 'iris.models.order.update_gift_message',
                    'parameters' => [
                        'order' => $order->id
                    ]
                ],
                'description'  => $giftMessage->description,
                'amount'       => Arr::get($giftMessage->settings, 'amount', 0),
                'label'        => $giftMessage->label ?? $giftMessage->name,
                'name'         => $giftMessage->name,
            ] : null,
        ];

        $orderArr['gr_gifts'] = $grGifts;

        if ($grGifts['status']) {
            $orderArr['gr_gifts']['route_gift_opt_out'] = [
                'name'       => 'iris.models.customer.update',
                'parameters' => [],
            ];
        }

        $orderArr['voucher'] = GetVoucherData::run($order->offer_voucher_id, $order->customer_id);

        return $orderArr;
    }
}
