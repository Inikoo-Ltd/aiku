<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Apr 2025 13:23:25 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Actions\Ordering\Order\UpdateState\CancelOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use App\Actions\CRM\CustomerClaim\GetCustomerClaimSettings;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderCancellationReasonEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Actions\Ordering\Order\SaveOrderModification;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsObject;

class GetEcomOrderActions
{
    use AsObject;

    /** HELP-4961: the office keeps a submitted order out of the warehouse until it presses Send to warehouse */
    public static function doNotPickAction(Order $order): array
    {
        $doNotPick = (bool)Arr::get($order->data, 'do_not_pick');
        if ($doNotPick && SendOrderToWarehouse::heldReason($order->private_warehouse_note)) {
            return [];
        }

        return [
            'type'    => 'button',
            'style'   => 'tertiary',
            'icon'    => $doNotPick ? 'fal fa-hand-paper' : 'fal fa-ban',
            'key'     => 'do-not-pick',
            'label'   => $doNotPick ? __('Allow picking') : __('Do not pick'),
            'tooltip' => $doNotPick
                ? __('The order goes to the warehouse as usual once it is paid')
                : __('The order waits for the office even when it is paid, until someone presses Send to warehouse'),
            'route'   => [
                'method'     => 'patch',
                'name'       => 'grp.models.order.update',
                'parameters' => [
                    'order' => $order->id,
                ],
                'body'       => [
                    'do_not_pick' => !$doNotPick,
                ],
            ],
        ];
    }

    public function handle(Order $order, $canEdit = false): array
    {
        $actions = [];

        $generateInvoiceLabel = __('Generate Invoice');
        $generateInvoiceKey   = (in_array($order->state, [OrderStateEnum::PACKED, OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED])
            && UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order)) ? 'invoice-shipping-tbc' : 'action';

        /**
         * Ready to invoice once the warehouse has finished with it: a carrier label when the
         * sales channel ships it, otherwise the parcels the packer recorded. Without the second
         * case an office user had no way to invoice a packed order shipped by us (HELP-3220).
         */
        $isReadyToInvoice = false;
        if ($order->state == OrderStateEnum::PACKED) {
            /** @var DeliveryNote $deliveryNote */
            $deliveryNote = $order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->where('state', '!=', DeliveryNoteStateEnum::CANCELLED)->first();
            if ($deliveryNote && !$deliveryNote->hasNothingPicked()) {
                $isReadyToInvoice = $order->is_shipping_by_external
                    ? $deliveryNote->shipments()->count() > 0
                    : count($deliveryNote->parcels ?? []) > 0;
            }
        }

        /** Only on an order actually held for a missing address, otherwise it reads as "this customer has no address" (HELP-3126) */
        $sendWithoutAnAddress = $order->state == OrderStateEnum::SUBMITTED && $order->isMissingARequiredAddress() ? [
        [
            'type'    => 'button',
            'style'   => 'negative',
            'icon'    => 'fal fa-exclamation-triangle',
            'key'     => 'send-to-warehouse-without-an-address',
            'label'   => __('Send anyway, no address'),
            'tooltip' => __('The order is missing an address. Send it to the warehouse regardless, only when the customer cannot be reached'),
            'route'   => [
                'method'     => 'patch',
                'name'       => 'grp.models.order.state.in-warehouse',
                'parameters' => [
                    'order' => $order->id,
                ],
                'body'       => [
                    'without_an_address' => true,
                ],
            ]
        ],
        ] : [];

        if ($canEdit) {
            $actions    = match ($order->state) {
                OrderStateEnum::CREATING => [
                   [
                        'type'   => 'buttonGroup',
                        'key'    => 'upload-add',
                        'button' => [
                            [
                                'type'    => 'button',
                                'style'   => 'secondary',
                                'icon'    => ['fal', 'fa-upload'],
                                'label'   => '',
                                'key'     => 'upload',
                                'tooltip' => __('Upload products via spreadsheet'),
                            ],
                        ],
                    ],
                   [
                        'type'    => 'button',
                        'style'   => 'secondary',
                        'icon'    => 'fal fa-plus',
                        'key'     => 'add-product',
                        'label'   => __('Add products'),
                        'tooltip' => __('Add products'),
                        'route'   => [
                            'name'       => 'grp.models.order.transaction.store',
                            'parameters' => [
                                'order' => $order->id,
                            ]
                        ]
                    ],
                    [
                        'type'    => 'button',
                        'style'   => 'secondary',
                        'icon'    => 'fal fa-plus',
                        'key'     => 'add-service',
                        'label'   => __('Add a service'),
                        'tooltip' => __('Add a service'),
                        'route'   => [
                            'name'       => 'grp.models.order.transaction.store',
                            'parameters' => [
                                'order' => $order->id,
                            ]
                        ]
                    ],
                    ($order->transactions()->count() > 0) ?
                        [
                            'type'    => 'button',
                            'style'   => 'save',
                            'tooltip' => __('Submit'),
                            'label'   => __('Submit'),
                            'key'     => 'action',
                            'route'   => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.order.state.submitted',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ]
                        ] : [],
                ],
                OrderStateEnum::SUBMITTED => [
                    ...$sendWithoutAnAddress,
                    self::doNotPickAction($order),
                    [
                        'type'   => 'buttonGroup',
                        'key'    => 'upload-add',
                        'button' => [
                            [
                                'type'    => 'button',
                                'style'   => 'secondary',
                                'icon'    => ['fal', 'fa-upload'],
                                'label'   => '',
                                'key'     => 'upload',
                                'tooltip' => __('Upload products via spreadsheet'),
                            ],
                        ],
                    ],
                    [
                        'type'    => 'button',
                        'style'   => 'secondary',
                        'icon'    => 'fas fa-plus',
                        'tooltip' => __('Add a product'),
                        'label'   => __('Add a product'),
                        'key'     => 'add-product',
                         'route'   => [
                            'name'       => 'grp.models.order.transaction.store',
                            'parameters' => [
                                'order' => $order->id,
                            ]
                        ]
                    ],
                    [
                        'type'    => 'button',
                        'style'   => 'secondary',
                        'icon'    => 'fas fa-plus',
                        'tooltip' => __('Add a service'),
                        'label'   => __('Add a service'),
                        'key'     => 'add-service',
                        'route'   => [
                            'name'       => 'grp.models.order.transaction.store',
                            'parameters' => [
                                'order' => $order->id,
                            ]
                        ]
                    ],
                    $order->itemTransactions()->count() > 0 ? [
                        'type'    => 'button',
                        'style'   => 'save',
                        'tooltip' => __('Send order to Warehouse'),
                        'label'   => __('Send to warehouse'),
                        'key'     => 'action',
                        'route'   => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.order.state.in-warehouse',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]
                    ] : ($order->itemTransactions()->doesntExist() && $order->transactions()->count() > 0 ? [
                        'type'    => 'button',
                        'style'   => 'save',
                        'tooltip' => __('Generate invoice and dispatch (no warehouse needed)'),
                        'label'   => __('Invoice'),
                        'key'     => 'invoice-only',
                        'route'   => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.order.state.in-warehouse',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]
                    ] : [])
                ],


                OrderStateEnum::PACKED => [

                    ($isReadyToInvoice && $order->invoices()->count() == 0 && !$order->sharedBillingInvoice()) ?
                        [
                            'type'    => 'button',
                            'style'   => '',
                            'tooltip' => $generateInvoiceLabel,
                            'label'   => $generateInvoiceLabel,
                            'key'     => $generateInvoiceKey,
                            'route'   => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.order.state.finalise',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ]
                        ] : [],
                ],
                OrderStateEnum::FINALISED => [

                    $order->invoices->count() == 0 && !$order->sharedBillingInvoice() ?
                        [
                            'type'    => 'button',
                            'style'   => '',
                            'tooltip' => $generateInvoiceLabel,
                            'label'   => $generateInvoiceLabel,
                            'key'     => $generateInvoiceKey,
                            'route'   => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.order.generate_invoice',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ]
                        ] : [],
                ],

                OrderStateEnum::DISPATCHED => [

                    $order->invoices->count() == 0 && !$order->sharedBillingInvoice() ?
                        [
                            'type'    => 'button',
                            'style'   => '',
                            'tooltip' => $generateInvoiceLabel,
                            'label'   => $generateInvoiceLabel,
                            'key'     => $generateInvoiceKey,
                            'route'   => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.order.generate_invoice',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ]
                        ] : [],
                    GetCustomerClaimSettings::usesFramework($order->shop) ? [
                        'type'    => 'button',
                        'style'   => 'save',
                        'icon'    => 'fal fa-plus',
                        'tooltip' => __('Create a claim: replacement, credit, next order or refund'),
                        'label'   => __('Claim'),
                        'key'     => 'claim',
                        'route'   => [
                            'method'     => 'get',
                            'name'       => 'grp.org.shops.show.claims.create',
                            'parameters' => [
                                'organisation' => $order->organisation->slug,
                                'shop'         => $order->shop->slug,
                                'order'        => $order->slug
                            ]
                        ]
                    ] : [
                        'type'    => 'button',
                        'style'   => 'save',
                        'icon'    => 'fal fa-plus',
                        'tooltip' => __('Create a replacement'),
                        'label'   => __('Replacement'),
                        'key'     => 'replacement',
                        'route'   => [
                            'method'     => 'get',
                            'name'       => 'grp.org.shops.show.ordering.orders.show.replacement.create',
                            'parameters' => [
                                'organisation' => $order->organisation->slug,
                                'shop'         => $order->shop->slug,
                                'order'        => $order->slug
                            ]
                        ]
                    ],
                ],

                default => []
            };

            if ($order->state != OrderStateEnum::SUBMITTED && SaveOrderModification::acceptsNewProducts($order)) {
                $actions[] = [
                    'type'    => 'button',
                    'style'   => 'secondary',
                    'icon'    => 'fas fa-plus',
                    'tooltip' => __('Add products to the order, they go on the delivery note for the picker'),
                    'label'   => __('Add a product'),
                    'key'     => 'add-product-to-warehouse-order',
                ];
            }

            $showCancel = true;

            if (in_array($order->state, [
                    OrderStateEnum::CANCELLED,
                    OrderStateEnum::DISPATCHED,
                    OrderStateEnum::FINALISED
                ])
                || $order->invoices()->count() > 0
                || $order->sharedBillingInvoice()
                || $order->deliveryNotes()->where('state', DeliveryNoteStateEnum::DISPATCHED)->count() > 0
                || in_array($order->preOrder?->state, PreOrderStateEnum::open(), true)) {
                $showCancel = false;
            }

            if ($showCancel) {
                array_unshift(
                    $actions,
                    [
                        'type'                 => 'button',
                        'style'                => 'cancel',
                        'key'                  => 'cancel',
                        'tooltip'              => __("Cancel the order. Money already paid goes back as the shop's refund setting says: to the card, or to the customer's balance"),
                        'icon'                 => 'fas fa-skull',
                        'label'                => __('Cancel'),
                        'cancellation_reasons' => OrderCancellationReasonEnum::staffOptions(),
                        'is_paid'              => $order->hasMoneyToGiveBackOnCancel(),
                        'refund_to_card'       => $order->payment_amount > 0 && CancelOrder::isRefundToCard($order),
                        'can_refund_to_card'   => $order->payment_amount > 0 && CancelOrder::hasCardRefundableByApi($order),
                        'route'                => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.order.state.cancelled',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]
                    ]
                );
            }
        }

        if (StoreOrder::isPartnerBuyingFromHub($order->customer, $order->shop)) {
            $actions = array_values(array_filter($actions, fn ($action) => !in_array($action['key'] ?? null, ['upload-add', 'add-product', 'add-product-to-warehouse-order'], true)));
        }

        return $actions;
    }
}
