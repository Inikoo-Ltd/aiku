<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 02 May 2025 14:36:09 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Ecom\Basket\UI;

use App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Actions\Catalogue\PreferredShipping\WithPreferredShipperResolver;
use App\Actions\Ordering\Order\GetOrderShippingOptions;
use App\Actions\Helpers\Country\UI\GetAddressData;
use App\Actions\Ordering\Order\CalculateOrderShipping;
use App\Actions\Ordering\Order\GetVoucherData;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Actions\Traits\WithLineTaxCategories;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Http\Resources\CRM\CustomerClientResource;
use App\Http\Resources\CRM\CustomerResource;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\Helpers\CurrencyResource;
use App\Models\Accounting\Invoice;
use App\Actions\Ordering\Order\GenerateInvoiceFromOrder;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Ordering\Transaction;
use App\Models\Billables\Charge;
use App\Models\Catalogue\Shop;
use App\Enums\Catalogue\Charge\ChargeStateEnum;
use App\Enums\Catalogue\Charge\ChargeTypeEnum;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Support\Collection;
use App\Models\Helpers\Address;
use App\Models\Ordering\Order;
use App\Helpers\NaturalLanguage;
use App\Http\Resources\Dispatching\ShipmentsResource;
use Illuminate\Support\Facades\DB;
use App\Actions\Dispatching\DeliveryNote\CustomsExport\GetDeliveryNoteCustomsItems;

trait IsOrder
{
    use WithLineTaxCategories;
    use WithPreferredShipperResolver;

    use GetPlatformLogo;

    /**
     * Value of the lines the warehouse has already marked as not picked while the order is still
     * being picked. Order amounts stay at the submitted figure until Picked, so this is the only
     * early sign customer service gets of what will come back to the customer's balance.
     *
     * @return array{amount: float, expected_return: float}|null
     */
    private function notPickedSoFar(Order $order, float $totalToPay): ?array
    {
        if (!in_array($order->state, [OrderStateEnum::IN_WAREHOUSE, OrderStateEnum::HANDLING, OrderStateEnum::HANDLING_BLOCKED])) {
            return null;
        }

        $deliveryNoteIds = $order->deliveryNotes()->where('delivery_notes.state', '!=', DeliveryNoteStateEnum::CANCELLED)->pluck('delivery_notes.id');

        $partsOfTransactionsWithNotPicked = DB::table('delivery_note_items')
            ->leftJoin('org_stocks', 'org_stocks.id', 'delivery_note_items.org_stock_id')
            ->whereIn('delivery_note_items.delivery_note_id', $deliveryNoteIds)
            ->whereIn(
                'delivery_note_items.transaction_id',
                DeliveryNoteItem::whereIn('delivery_note_id', $deliveryNoteIds)->where('quantity_not_picked', '>', 0)->select('transaction_id')
            )
            ->get([
                'delivery_note_items.delivery_note_id',
                'delivery_note_items.transaction_id',
                'delivery_note_items.quantity_required',
                'delivery_note_items.quantity_not_picked',
                'org_stocks.sku_commercial_value',
            ]);

        $transactions             = Transaction::whereIn('id', $partsOfTransactionsWithNotPicked->pluck('transaction_id')->unique())->get()->keyBy('id');
        $generateInvoiceFromOrder = GenerateInvoiceFromOrder::make();

        $notPickedNet = $partsOfTransactionsWithNotPicked
            ->groupBy(fn ($part) => $part->delivery_note_id.'-'.$part->transaction_id)
            ->sum(function (Collection $parts) use ($transactions, $generateInvoiceFromOrder) {
                $transaction = $transactions->get($parts->first()->transaction_id);
                if (!$transaction) {
                    return 0;
                }

                $partsIfEverythingElseIsPicked = $parts->map(fn ($part) => (object)[
                    'quantity_required'    => $part->quantity_required,
                    'quantity_picked'      => max(0, $part->quantity_required - $part->quantity_not_picked),
                    'sku_commercial_value' => $part->sku_commercial_value,
                ]);

                $pickedFraction = $generateInvoiceFromOrder->getPickedFraction($partsIfEverythingElseIsPicked, $generateInvoiceFromOrder->isIndivisible($transaction));

                return (float)$transaction->net_amount * (1 - $pickedFraction);
            });

        if ($notPickedNet <= 0.000001) {
            return null;
        }

        $taxFactor = $order->net_amount > 0 ? 1 + $order->tax_amount / $order->net_amount : 1;
        $amount    = round($notPickedNet * $taxFactor, 2);

        return [
            'amount'          => $amount,
            'expected_return' => round(min($amount, max(0, $order->payment_amount - ($totalToPay - $amount))), 2),
        ];
    }

    /**
     * Tooltip of the Charges row: each charge on the order with its amount, or, while the order has
     * none, the small order charge the shop would add. Built from the charge settings, never from
     * the charge description, so amount, limit and currency are what CalculateOrderHangingCharges uses.
     */
    private function chargesInformation(Order $order): ?string
    {
        $chargeAmounts = Transaction::where('order_id', $order->id)
            ->where('model_type', 'Charge')
            ->where('net_amount', '!=', 0)
            ->get(['model_id', 'net_amount'])
            ->groupBy('model_id')
            ->map(fn (Collection $transactions) => (float) $transactions->sum('net_amount'));

        if ($chargeAmounts->isEmpty()) {
            return $order->charges_engine == OrderChargesEngineEnum::MANUAL ? null : $this->smallOrderChargeInformation($order->shop);
        }

        $currencyCode = $order->currency->code;

        return Charge::withTrashed()->whereIn('id', $chargeAmounts->keys())->get()
            ->map(function (Charge $charge) use ($chargeAmounts, $currencyCode) {
                $amount = $chargeAmounts->get($charge->id);
                $limit  = $charge->type == ChargeTypeEnum::HANGING->value ? $this->smallOrderChargeLimit($charge) : null;

                if ($limit !== null) {
                    return $this->smallOrderChargeText($amount, $limit, $currencyCode);
                }

                return ($charge->name ?: $charge->code).': '.$this->formatChargeMoney($amount, $currencyCode);
            })
            ->implode(' · ');
    }

    private function smallOrderChargeInformation(?Shop $shop): ?string
    {
        if (!$shop) {
            return null;
        }

        /** @var Charge|null $charge */
        $charge = $shop->charges()->where('type', ChargeTypeEnum::HANGING)->where('state', ChargeStateEnum::ACTIVE)->first();
        $amount = (float) Arr::get($charge?->settings, 'amount', 0);
        $limit  = $charge ? $this->smallOrderChargeLimit($charge) : null;

        if ($amount <= 0 || $limit === null) {
            return null;
        }

        return $this->smallOrderChargeText($amount, $limit, $shop->currency->code);
    }

    private function smallOrderChargeLimit(Charge $charge): ?float
    {
        $rules = explode(';', (string) Arr::get($charge->settings, 'rules', ''));

        if (count($rules) != 2 || $rules[0] != '<' || !is_numeric($rules[1])) {
            return null;
        }

        return (float) $rules[1];
    }

    private function smallOrderChargeText(float $amount, float $limit, string $currencyCode): string
    {
        return __('A small administration, picking and packing charge of :amount +VAT applies to orders under :limit +VAT', [
            'amount' => $this->formatChargeMoney($amount, $currencyCode),
            'limit'  => $this->formatChargeMoney($limit, $currencyCode),
        ]);
    }

    private function formatChargeMoney(float $amount, string $currencyCode): string
    {
        return (string) Number::currency($amount, $currencyCode, app()->getLocale());
    }

    /**
     * Once invoiced, the order shows the tax number it was billed with, not whatever the customer profile says today.
     *
     * @return array{tax_number?: array{number: string|null, valid: bool|null}}
     */
    protected function getInvoicedTaxNumber(Order $order): array
    {
        $invoice = $order->invoices
            ->where('type', InvoiceTypeEnum::INVOICE)
            ->where('in_process', false)
            ->sortByDesc('id')
            ->first();

        if (!$invoice) {
            return [];
        }

        $hasNumber = (bool) preg_match('/\d/', (string) $invoice->tax_number);

        return ['tax_number' => ['number' => $hasNumber ? $invoice->tax_number : null, 'valid' => $invoice->tax_number_valid]];
    }

    public function getOrderBoxStats(Order $order): array
    {
        $taxCategory = $order->taxCategory;

        $totalToPay = $order->total_amount;
        /** @var Invoice $refund */
        foreach (Invoice::where('order_id', $order->id)->where('type', InvoiceTypeEnum::REFUND)->where('in_process', false)->get() as $refund) {
            $totalToPay += $refund->total_amount;
        };

        $payAmount   = $totalToPay - $order->payment_amount;
        $roundedDiff = round($payAmount, 2);

        $estWeight = ($order->estimated_weight ?? 0) / 1000;

        $customerChannel = null;
        if ($order->customer_sales_channel_id) {
            $customerChannel = [
                'slug'     => $order->customerSalesChannel->slug,
                'status'   => $order->customer_sales_channel_id,
                'platform' => [
                    'name'  => $order->platform?->name,
                    'image' => $this->getPlatformLogo($order->customerSalesChannel->platform->code)
                ]
            ];
        }

        $invoicesData = [];
        foreach ($order->invoices->concat(array_filter([$order->sharedBillingInvoice()])) as $invoice) {
            if (request()->routeIs('retina.*')) {
                $routeShow     = [
                    'name'       => 'retina.dropshipping.invoices.show',
                    'parameters' => [
                        'invoice' => $invoice->slug,
                    ]
                ];
                $routeDownload = null;
            } else {
                $routeShow = [
                    'name'       => request()->route()->getName().'.invoices.show',
                    'parameters' => array_merge(request()->route()->originalParameters(), ['invoice' => $invoice->slug])
                ];

                $routeDownload = [
                    'name'       => 'grp.org.accounting.invoices.download',
                    'parameters' => [
                        'organisation' => $order->organisation->slug,
                        'invoice'      => $invoice->slug,
                    ]
                ];
            }

            if ($invoice->in_process) {
                $routeDownload = null;
            }

            $invoicesData[] = [
                'type_label' => $invoice->type->capitalizedLabels()[$invoice->type->value],
                'reference'  => $invoice->reference,
                'in_process' => $invoice->in_process,
                'routes'     => [
                    'show'     => $routeShow,
                    'download' => $routeDownload,
                ]
            ];
        }

        $invoice = $order->invoices->first();

        if ($invoice && request()->routeIs('retina.*')) {
            $routeDownload = null;
        }

        $customerClientData = null;

        if ($order->customerClient) {
            if ($order->customer_sales_channel_id) {
                $clientRoute = [
                    'route' => [
                        'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show',
                        'parameters' => [
                            'organisation'         => $order->organisation->slug,
                            'shop'                 => $order->shop->slug,
                            'customer'             => $order->customer->slug,
                            'customerSalesChannel' => $order->customerSalesChannel->slug,
                            'customerClient'       => $order->customerClient->ulid
                        ]
                    ]
                ];
            } else {
                $clientRoute = [];
            }


            $customerClientData = array_merge(
                CustomerClientResource::make($order->customerClient)->getArray(),
                $clientRoute
            );
        }
        $deliveryNotes     = $order->deliveryNotes->loadMissing('shipments.shipper');
        $deliveryNotesData = [];

        if ($deliveryNotes) {
            foreach ($deliveryNotes->sortBy('created_at') as $deliveryNote) {
                $deliveryNotesData[] = [
                    'id'                           => $deliveryNote->id,
                    'slug'                         => $deliveryNote->slug,
                    'reference'                    => $deliveryNote->reference,
                    'type'                         => $deliveryNote->type,
                    'is_shipping_by_external'      => (bool) $deliveryNote->is_shipping_by_external,
                    'parcels'                      => $deliveryNote->parcels,
                    'state'                        => $deliveryNote->state,
                    'state_icon'                   => $deliveryNote->state->stateIcon()[$deliveryNote->state->value],
                    'shipping_fields'              => [
                        'company_name' => $deliveryNote->company_name,
                        'contact_name' => $deliveryNote->contact_name,
                        'phone'        => $deliveryNote->phone,
                        'email'        => $deliveryNote->email,
                        'address'      => [
                            'delivery' => AddressResource::make($deliveryNote->deliveryAddress ?? new Address()),
                            'options'  => [
                                'countriesAddressData' => GetAddressData::run()
                            ]
                        ]
                    ],
                    'shipping_fields_update_route' => [
                        'name'       => 'grp.models.delivery_note.update_shipping_fields_retry_store_shipping',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id,
                            'shipper_id'   => null
                        ]
                    ],
                    'shipper_directive'            => $this->getShipperDirective($deliveryNote),
                    'shipments'                    => ShipmentsResource::collection($deliveryNote->shipments)->resolve(),
                    'customs_export'               => GetDeliveryNoteCustomsItems::make()->exportProp($deliveryNote, request()->user()),
                    'shipments_routes'             => [
                        'can_work'     => request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeShippedBy(request()->user()),
                        'submit_route' => [
                            'name'       => 'grp.models.delivery_note.shipment.store',
                            'parameters' => [
                                'deliveryNote' => $deliveryNote->id
                            ]
                        ],

                        'fetch_route' => [
                            'name'       => 'grp.json.delivery_note.shippers.index',
                            'parameters' => [
                                'deliveryNote' => $deliveryNote->id,
                            ]
                        ],

                    ],

                ];
            }
        }


        $hasDiscounts = $order->goods_amount != $order->gross_amount;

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


        $orderSummary = $itemsData;

        if ($order->services_amount != 0) {
            $orderSummary[] = [
                [
                    'label'       => __('Services'),
                    'information' => '',
                    'price_total' => $order->services_amount,
                ],
            ];
        }

        $chargesGroup = [
            [
                'label'       => __('Charges'),
                'information_icon' => $this->chargesInformation($order),
                'information_icon_button' => 'fal fa-info-circle',
                'price_total' => $order->charges_amount,
                'slot_name'   => 'charges',
            ],
        ];

        if ((float) $order->packaging_amount > 0) {
            $chargesGroup[] = [
                'label'       => __('Packaging'),
                'information' => '',
                'price_total' => $order->packaging_amount,
            ];
        }

        if ((float) $order->leaflet_amount > 0) {
            $chargesGroup[] = [
                'label'       => __('Add-ons'),
                'information' => '',
                'price_total' => $order->leaflet_amount,
            ];
        }

        $chargesGroup[] = [
            'label'       => __('Shipping'),
                'information' => '',
                'price_total_old'   => $order->discounted_shipping_offer_id
                    ? null  //  TODO: check CalculateOrderShipping::make()->getUndiscountedShippingAmount($order)
                    : null,
                'price_total' => $order->shipping_amount,
                'is_tbc'      => UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order),
                'slot_name'   => 'shipping',
                'data'        => [
                    'discounted_shipping_offer_id'          => $order->discounted_shipping_offer_id,
                    'shipping_amount'     => $order->shipping_amount,
                    'new_shipping_amount' => $order->shipping_amount,  // FE Helper
                    'engine'              => $order->shipping_engine,
                    'is_shipping_tbc'     => $order->is_shipping_tbc,
                    'shipping_tbc_amount' => $order->shipping_tbc_amount,
                    'shipping_zone_id'    => $order->shipping_zone_id,
                    'shipping_zone'       => $order->shipping_zone_id ? [
                        'slug' => $order->shippingZone->slug,
                        'code' => $order->shippingZone->code,
                        'name' => $order->shippingZone->name,
                    ] : null,
                    'shipper'             => $order->shipper_id ? [
                        'id'   => $order->shipper_id,
                        'name' => $order->shipper->name,
                    ] : null,
                    'is_shipper_locked'   => (bool) $order->is_shipper_locked,
                    'shipping_options'    => GetOrderShippingOptions::run($order),
                ]
        ];

        $orderSummary[] = $chargesGroup;

        if ($order->amount_off != 0) {
            $orderSummary[] = [
                [
                    'label'       => __('Amount off'),
                    'information' => '',
                    'price_total' => -$order->amount_off,
                    'slot_name'   => 'discounts',
                ],
            ];
        }

        $orderSummary[] = [
            [
                'label'       => __('Net'),
                'information' => '',
                'price_total' => $order->net_amount,
            ],
            ...$this->getOrderTaxRows($order),
        ];

        $orderSummary[] = [
            [
                'label'       => __('Total'),
                'price_total' => $order->total_amount,
            ],
        ];

        if ($order->commission_amount != 0) {
            $orderSummary[] = [
                [
                    'label'       => __('Commission'),
                    'price_total' => $order->commission_amount,
                ],
            ];
        }

        $adjustmentsNet = $order->transactions()->where('model_type', 'Adjustment')->sum('net_amount');

        if ($adjustmentsNet != 0) {
            $orderSummary[] = [
                [
                    'label'       => __('Adjustments (net)'),
                    'information' => __('Small differences settled by the shop, not charged to the customer'),
                    'price_total' => $adjustmentsNet,
                ],
            ];
        }

        $numberOrders = DB::table('orders')->where('customer_id', $order->customer_id)
            ->whereNotIn('state', [
                OrderStateEnum::CANCELLED->value,
                OrderStateEnum::CREATING->value,
            ])->count();
        $numberOrders = $numberOrders + 1;

        return [
            'customer_client'  => $customerClientData,
            'recipient'        => [
                'contact_name' => $order->contact_name,
                'company_name' => $order->company_name,
            ],
            'customer'         => $order->customer ? array_merge(
                CustomerResource::make($order->customer)->getArray(),
                $this->getInvoicedTaxNumber($order),
                [
                    'addresses' => [
                        'delivery' => AddressResource::make($order->deliveryAddress ?? new Address()),
                        'billing'  => AddressResource::make($order->billingAddress ?? new Address())
                    ],
                    'route'     => [
                        'name'       => 'grp.org.shops.show.crm.customers.show',
                        'parameters' => [
                            'organisation' => $order->organisation->slug,
                            'shop'         => $order->shop->slug,
                            'customer'     => $order->customer->slug,
                        ]
                    ]
                ]
            ) : [],
            'customer_channel' => $customerChannel,
            'invoices'         => $invoicesData,


            'order_properties' => [
                'weight'                         => NaturalLanguage::make()->weight($order->estimated_weight),
                'customer_order_number'          => $numberOrders,
                'customer_order_ordinal'         => ordinal($numberOrders)." ".__('order'),
                'customer_order_ordinal_tooltip' => __('This is the nth order this customer has placed with this shop.')
            ],
            'delivery_notes'   => $deliveryNotesData,
            'shipping_notes'   => $order->shipping_notes,
            'products'         => [
                'payment'          => [
                    'routes'              => [
                        'fetch_payment_accounts' => [
                            'name'       => 'grp.json.shop.payment-accounts',
                            'parameters' => [
                                'shop' => $order->shop->slug
                            ]
                        ],
                        'submit_payment'         => [
                            'name'       => 'grp.models.order.payment.store',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]

                    ],
                    'total_amount'        => (float)$totalToPay,
                    'paid_amount'         => (float)$order->payment_amount,
                    'pay_amount'          => $roundedDiff,
                    'pay_status'          => $order->pay_status,
                    'pay_detailed_status' => $order->pay_detailed_status,
                    'write_off'           => $roundedDiff != 0 && abs($roundedDiff) <= paymentSettlementTolerance($order->shop) && !$order->invoices()->where('in_process', false)->exists() ? [
                        'amount' => $roundedDiff,
                        'route'  => [
                            'name'       => 'grp.models.order.write_off_shortfall',
                            'parameters' => [
                                'order' => $order->id
                            ],
                            'method'     => 'post'
                        ]
                    ] : null,
                ],
                'not_picked'       => $this->notPickedSoFar($order, $totalToPay),
                'excesses_payment' => [
                    'amount'               => round($order->payment_amount - $totalToPay, 2),
                    'route_to_add_balance' => [
                        'name'       => 'grp.models.order.return_excess_payment',
                        'parameters' => [
                            'order' => $order->id
                        ],
                        'method'     => 'post'
                    ]
                ],
                'estimated_weight' => $estWeight,
            ],
            'cart_gross_amount'  => $order?->gross_amount ?? 0,
            'voucher' => GetVoucherData::run($order->offer_voucher_id, $order->customer_id),
            'order_summary' => ClearCancelledOrderSummary::run($order, $orderSummary),
            'currency'      => CurrencyResource::make($order->currency),
            'external_shop' => $order->shop->type == ShopTypeEnum::EXTERNAL ? [
                'engine_value'            => $order->shop->engine->value,
                'engine_label'            => ShopEngineEnum::from($order->shop->engine->value)->label(),
                'external_shipping_label' => $order->shop->engine == ShopEngineEnum::FAIRE ? __('Ship with Faire') : __('External shipping')
            ] : null,
        ];
    }


}
