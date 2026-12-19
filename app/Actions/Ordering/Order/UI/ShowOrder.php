<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 20 Jun 2023 20:33:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order\UI;

use App\Actions\Retina\SysAdmin\UpdateRetinaCustomer;
use App\Actions\Ordering\PreOrder\GetPreOrderShowcase;
use App\Enums\Ordering\PreOrder\PreOrderCancellationReasonEnum;
use App\Actions\Accounting\Invoice\UI\IndexInvoicesInOrder;
use App\Actions\Accounting\Payment\UI\IndexPayments;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\CRM\Customer\UI\ShowCustomer;
use App\Actions\Ordering\Order\ChangeOrderToCashOnDelivery;
use App\Actions\CRM\Customer\UI\ShowCustomerClient;
use App\Actions\Dispatching\DeliveryNote\UI\IndexDeliveryNotes;
use App\Actions\Dropshipping\CustomerSalesChannel\UI\ShowCustomerSalesChannel;
use App\Actions\GoodsIn\ReturnDeliveryNote\UI\IndexReturnDeliveryNotes;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Helpers\Media\UI\IndexAttachments;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\Ordering\Purge\UI\ShowPurge;
use App\Actions\Ordering\Transaction\UI\IndexNonProductItems;
use App\Actions\Ordering\Transaction\UI\IndexTransactions;
use App\Actions\Ordering\Order\UpdateOrderIsShippingTBC;
use App\Actions\Ordering\Order\UpdateOrderProductionReview;
use App\Actions\Traits\WithMarginData;
use App\Actions\OrgAction;
use App\Actions\Retina\Ecom\Basket\UI\IsOrder;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingAuthorisation;
use App\Actions\Traits\HasBasketDetails;
use App\Actions\Traits\UI\WithBucketNavigation;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\PreOrder\PreOrderStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum;
use App\Enums\UI\NotesEnum;
use App\Enums\UI\Ordering\OrdersBacklogTabsEnum;
use App\Enums\UI\Ordering\OrderTabsEnum;
use App\Http\Resources\Accounting\InvoicesResource;
use App\Http\Resources\Accounting\PaymentsResource;
use App\Http\Resources\Catalogue\ChargeResource;
use App\Http\Resources\Dispatching\DeliveryNotesResource;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\Helpers\Attachment\AttachmentsResource;
use App\Http\Resources\Helpers\CurrencyResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Ordering\DispatchedEmailsInOrderResource;
use App\Http\Resources\Ordering\NonProductItemsResource;
use App\Http\Resources\Ordering\TransactionsResource;
use App\Http\Resources\Procurement\ReturnDeliveryNotesResource;
use App\Http\Resources\Sales\OrderResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Platform;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Accounting\Payment;
use App\Models\Ordering\Order;
use App\Models\Ordering\Purge;
use App\Models\SysAdmin\Organisation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use App\Actions\Dispatching\CrossDispatch\RouteOrderToOtherWarehouse;
use App\Actions\Dispatching\CrossDispatch\ChooseWarehouseForOrder;
use App\Actions\Ordering\Order\UpdateState\MoveOrderLinesToOtherWarehouse;
use App\Actions\Ordering\Order\UpdateState\MoveOrderToWarehouse;
use App\Actions\Ordering\Order\UpdateState\SendOrderToWarehouse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use App\Actions\Chat\ChatSession\StartCustomerEmailChat;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowOrder extends OrgAction
{
    use IsOrder;
    use WithMarginData;
    use HasBasketDetails;
    use WithOrderingAuthorisation;
    use WithOrderForbiddenCountryCheck;
    use WithBucketNavigation;

    private Shop|Customer|CustomerClient|Purge|CustomerSalesChannel $parent;
    private CustomerSalesChannel $customerSalesChannel;

    public function handle(Order $order): Order
    {
        return $order;
    }

    public function inOrganisation(Organisation $organisation, Order $order, ActionRequest $request): Order
    {
        $this->initialisation($organisation, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    public function asController(Organisation $organisation, Shop $shop, Order $order, ActionRequest $request): Order
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomerInShop(Organisation $organisation, Shop $shop, Customer $customer, Order $order, ActionRequest $request): Order
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inPlatformInCustomer(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, Order $order, ActionRequest $request): Order
    {
        $this->parent = $customerSalesChannel;
        $this->initialisationFromShop($shop, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomerClient(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, CustomerClient $customerClient, Order $order, ActionRequest $request): Order
    {
        $this->parent               = $customerClient;
        $this->customerSalesChannel = $customerSalesChannel;
        $this->initialisationFromShop($shop, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilmentCustomerClient(Organisation $organisation, Fulfilment $fulfilment, FulfilmentCustomer $fulfilmentCustomer, CustomerClient $customerClient, CustomerSalesChannel $customerSalesChannel, Order $order, ActionRequest $request): Order
    {
        $this->parent               = $customerClient;
        $this->customerSalesChannel = $customerSalesChannel;
        $this->initialisationFromFulfilment($fulfilment, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inPurge(Organisation $organisation, Shop $shop, Purge $purge, Order $order, ActionRequest $request): Order
    {
        $this->parent = $purge;
        $this->initialisationFromShop($shop, $request)->withTab(OrderTabsEnum::values());

        return $this->handle($order);
    }


    public function getOrderTimeline(Order $order): array
    {
        $timeline = [];
        foreach (OrderStateEnum::cases() as $state) {
            if ($state === OrderStateEnum::CREATING) {
                $timestamp = $order->date;
            } else {
                $timestamp = $order->{$state->snake().'_at'} ? $order->{$state->snake().'_at'} : null;
            }

            // If all possible values are null, set the timestamp to null explicitly
            $timestamp = $timestamp ?: null;

            $timeline[$state->value] = [
                'label'     => $state->labels()[$state->value],
                'tooltip'   => $state->labels()[$state->value],
                'key'       => $state->value,
                /* 'icon'    => $palletDelivery->state->stateIcon()[$state->value]['icon'], */
                'timestamp' => $timestamp
            ];
        }

        return Arr::except(
            $timeline,
            [
                $order->state->value == OrderStateEnum::CANCELLED->value
                    ? OrderStateEnum::DISPATCHED->value
                    : OrderStateEnum::CANCELLED->value
            ]
        );
    }

    public function getOrderNotes(Order $order, bool $editable): array
    {
        $noteList = [];

        if ($order->has_gift_message) {
            $giftMessagePdf = $order->gift_message
                ? null
                : $order->attachments()->wherePivot('scope', 'GiftMessage')->first();

            $noteList[] = [
                "label"       => __("Gift message"),
                "note"        => $order->gift_message ?: __("PDF uploaded"),
                "information" => __("The gift message the customer asked to be printed with the order."),
                "editable"    => false,
                "field"       => "gift_message",
                "bgColor"       => "#ececec",
                "pdf_preview" => $giftMessagePdf ? [
                    "label" => $order->giftMessagePdfName() ?? __("Gift message"),
                    "route" => [
                        "name"       => "grp.media.download",
                        "parameters" => [
                            "media"  => $giftMessagePdf->ulid,
                            "inline" => 1,
                        ],
                    ],
                ] : null,
                // "textColor"     => "#ececec",
            ];
        }

        return [
            "note_list" => [
                ...$noteList,
                [
                    "label"       => NotesEnum::SHIPPING_LABEL->label(),
                    "note"        => $order->shipping_notes ?? '',
                    "information" => __("Note from crm. First 34 char. Will be printed on the shipping label."),
                    "editable"    => $editable,
                    "field"       => "shipping_notes",
                    ...NotesEnum::SHIPPING_LABEL->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::CUSTOMER->label(),
                    "note"        => $order->customer_notes ?? '',
                    "information" => __("This note is from customer in the platform. Not editable."),
                    "editable"    => false,
                    "field"       => "customer_notes",
                    ...NotesEnum::CUSTOMER->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::PUBLIC->label(),
                    "note"        => $order->public_notes ?? '',
                    "information" => __("This note will be visible to public, both staff and the customer can see."),
                    "editable"    => $editable,
                    "warning"     => __('Customer can see this note'),
                    "field"       => "public_notes",
                    ...NotesEnum::PUBLIC->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::INTERNAL->label(),
                    "note"        => $order->internal_notes ?? '',
                    "information" => __("This note is only visible to staff members in the order. It is not shown in the delivery note."),
                    "editable"    => $editable,
                    "field"       => "internal_notes",
                    ...NotesEnum::INTERNAL->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::WAREHOUSE->label(),
                    "note"        => $order->private_warehouse_note ?? '',
                    "information" => __("This note is only visible to staff members and is shown in the delivery note."),
                    "editable"    => $editable,
                    "field"       => "private_warehouse_note",
                    ...NotesEnum::WAREHOUSE->boilerPlate()
                ]
            ]
        ];
    }


    public function htmlResponse(Order $order, ActionRequest $request): Response
    {
        $withMargins = $this->canSeeMargins($order->shop);

        $wrapped_actions = [];
        $finalTimeline   = $this->getOrderTimeline($order);

        $nonProductItems = NonProductItemsResource::collection(IndexNonProductItems::run($order));

        $orderBanStatus = $this->isForbiddenDetailed($order);

        $lockedInAurora = $order->isLockedInAurora();
        $preOrderLocked = $order->preOrder && !$order->preOrder->canBeEditedBy($request->user());
        $canEdit        = $this->canEdit && !$lockedInAurora && !$preOrderLocked;

        $actions = match (true) {
            $lockedInAurora => [],
            $order->shop->type == ShopTypeEnum::DROPSHIPPING => GetDropshippingOrderActions::run($order, $canEdit),
            default => GetEcomOrderActions::run($order, $canEdit),
        };

        /** The button used to reload and do nothing on a held order (HELP-4969): it is disabled and the held bar says why */
        $sendToWarehouseBlockedReason = $canEdit ? SendOrderToWarehouse::make()->blockedReason($order) : null;
        if ($sendToWarehouseBlockedReason) {
            $actions = array_map(
                fn ($action) => Arr::get($action, 'key') === 'action' && Arr::get($action, 'route.name') === 'grp.models.order.state.in-warehouse'
                    ? [...$action, 'disabled' => true]
                    : $action,
                $actions
            );
        }

        if (!$canEdit
            && !$lockedInAurora
            && !$preOrderLocked
            && $order->state == OrderStateEnum::SUBMITTED
            && $order->pay_status != OrderPayStatusEnum::PAID
            && $order->transactions()->exists()
            && $request->user()->authTo("org-supervisor.{$order->organisation_id}.accounting")) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'save',
                'key'     => 'send-unpaid-to-warehouse',
                'label'   => __('Send to warehouse (unpaid)'),
                'tooltip' => __('Release this order to the warehouse before it is fully paid, e.g. for a customer on payment terms'),
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.order.state.in-warehouse-unpaid',
                    'parameters' => [
                        'order' => $order->id,
                    ],
                ],
            ];
        }

        /** Accounts may invoice an order (GenerateInvoiceFromOrder), so they need the button to re-issue one they deleted (HELP-4557). Not while shipping is to be confirmed: only order editors can enter it */
        if (!$canEdit
            && !$lockedInAurora
            && !$preOrderLocked
            && in_array($order->state, [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED])
            && !$order->invoices()->exists()
            && !$order->sharedBillingInvoice()
            && !UpdateOrderIsShippingTBC::make()->isAwaitingShippingAmount($order)
            && $request->user()->authTo("accounting.{$order->organisation_id}.edit")) {
            $actions[] = [
                'type'    => 'button',
                'style'   => '',
                'tooltip' => __('Generate Invoice'),
                'label'   => __('Generate Invoice'),
                'key'     => 'action',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.order.generate_invoice',
                    'parameters' => [
                        'order' => $order->id,
                    ],
                ],
            ];
        }

        $allowOrderModification = $canEdit
            && $order->shop->type != ShopTypeEnum::EXTERNAL
            && (!$order->platform || $order->platform->type == PlatformTypeEnum::MANUAL)
            && !in_array($order->state, [OrderStateEnum::CANCELLED, OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED]);

        if ($canEdit && $order->state != OrderStateEnum::CANCELLED) {
            $wrapped_actions = [
                [
                    'type'  => 'button',
                    'route' => [
                        'name'       => 'grp.org.shops.show.ordering.orders.edit',
                        'parameters' => [
                            'organisation' => $order->organisation->slug,
                            'shop'         => $order->shop->slug,
                            'order'        => $order->slug
                        ]
                    ]
                ]
            ];
        }

        $wrapped_actions[] = [
            'type'  => 'button',
            'style' => 'save',
            'label' => __('Add note'),
            'key'   => 'add-note'
        ];

        $returnableDeliveryNote = $lockedInAurora ? null : $order->deliveryNotes()
            ->where('state', DeliveryNoteStateEnum::DISPATCHED)
            ->get()
            ->first(fn (DeliveryNote $deliveryNote) => $deliveryNote->canBeReturnedBy($request->user()));

        if ($returnableDeliveryNote) {
            $wrapped_actions[] = [
                'type'  => 'button',
                'key'   => 'return',
                'route' => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.return.process',
                    'parameters' => [
                        'deliveryNote' => $returnableDeliveryNote->id,
                    ],
                ],
            ];
        }

        $deliveryNoteRoute    = null;
        $deliveryNoteResource = null;

        /** @var DeliveryNote $firstDeliveryNote */
        $firstDeliveryNote = $order->deliveryNotes()->first();

        if ($firstDeliveryNote) {
            $deliveryNoteRoute = [
                'deliveryNoteRoute'    => [
                    'name'       => 'grp.org.shops.show.ordering.orders.show.delivery-note',
                    'parameters' => array_merge($request->route()->originalParameters(), [
                        'deliveryNote' => $firstDeliveryNote->slug
                    ])
                ],
                'deliveryNotePdfRoute' => [
                    'name'       => 'grp.pdfs.delivery-notes',
                    'parameters' => [
                        'deliveryNote' => $firstDeliveryNote->slug,
                    ],
                ]
            ];

            $deliveryNoteResource = DeliveryNotesResource::make($firstDeliveryNote);
        }

        $redispatchRoute = null;
        if ($firstDeliveryNote && $firstDeliveryNote->state == DeliveryNoteStateEnum::FINALISED && $firstDeliveryNote->canBeShippedBy($request->user())) {
            $redispatchRoute = [
                'method'     => 'patch',
                'name'       => 'grp.models.delivery_note.state.dispatched',
                'parameters' => [
                    'deliveryNote' => $firstDeliveryNote->id
                ]
            ];
        }

        $platform = $order->platform;
        if (!$platform && $this->shop->type === ShopTypeEnum::DROPSHIPPING) {
            $platform = Platform::where('type', PlatformTypeEnum::MANUAL)->first();
        }


        $paymentAccountData = [];
        foreach ($this->shop->paymentAccountShops()->with('paymentAccount:id,name')->get() as $paymentAccountShop) {
            $paymentAccountData[] = [
                'id'   => $paymentAccountShop->payment_account_id,
                'name' => $paymentAccountShop->paymentAccount->name,
            ];
        }

        $paymentsData = [];
        foreach ($order->payments()->with('paymentAccount:id,type,code,name')->get() as $payment) {
            if ($payment->state === PaymentStateEnum::CANCELLED) {
                continue;
            }
            $paymentsData[] = [
                'id'              => $payment->id,
                'amount'          => $payment->amount,
                'created_at'      => $payment->created_at,
                'method'          => $payment->method,
                'method_label'    => Payment::methodLabel($payment->method, $payment->sub_method),
                'payment_account' => [
                    'type' => $payment->paymentAccount->type,
                    'code' => $payment->paymentAccount->code,
                    'name' => $payment->paymentAccount->name,
                ]
            ];
        }

        $orderCharges = $this->getBasketCharges($order);

        return Inertia::render(
            'Org/Ordering/Order',
            [
                'title'       => __('Order').' '.$order->reference,
                'breadcrumbs' => $this->getBreadcrumbs(
                    $order,
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'navigation'  => fn () => [
                    'previous' => $this->getPrevious($order, $request),
                    'next'     => $this->getNext($order, $request),
                ],
                'basket_customer_balance' => $order->state == OrderStateEnum::CREATING ? $order->customer->balance : null,
                'production_review' => UpdateOrderProductionReview::isUsedBy($order->organisation) ? [
                    'reviewed_at' => $order->production_reviewed_at,
                    'reviewed_by' => $order->productionReviewer?->contact_name ?? $order->productionReviewer?->username,
                    'can_review'  => UpdateOrderProductionReview::canReview($request->user(), $order->shop),
                    'route'       => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.production_review',
                        'parameters' => ['order' => $order->id],
                    ],
                ] : null,
                'aurora_notice' => $lockedInAurora ? __('This order was submitted in Aurora. Process it in Aurora, not here: it will update here once Aurora dispatches or cancels it.') : null,
                'staff_task'  => ['model_type' => 'Order', 'model_id' => $order->id],
                'office_hold' => $order->state == OrderStateEnum::SUBMITTED ? SendOrderToWarehouse::make()->officeHoldReason($order) : null,
                'send_to_warehouse_hold' => $sendToWarehouseBlockedReason ? [
                    'reason' => $sendToWarehouseBlockedReason,
                    'route'  => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.state.in-warehouse',
                        'parameters' => ['order' => $order->id],
                        'body'       => ['despite_hold' => true],
                    ],
                    'other_warehouses' => Arr::has($order->data ?? [], SendOrderToWarehouse::OTHER_WAREHOUSE_HOLD)
                        ? array_map(fn (array $option) => [
                            'name'      => $option['organisation']->name,
                            'can_ship'  => $option['can_ship'],
                            'shortfall' => $option['shortfall'],
                            'route'     => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.order.state.in-other-warehouse',
                                'parameters' => ['order' => $order->id, 'organisation' => $option['organisation']->id],
                            ],
                        ], RouteOrderToOtherWarehouse::make()->warehouseOptions($order))
                        : [],
                ] : null,
                'warehouse_router' => fn () => ChooseWarehouseForOrder::make()->explain($order),
                'move_warehouse' => fn () => $canEdit ? MoveOrderToWarehouse::make()->options($order) : null,
                'email_customer' => $order->customer && StartCustomerEmailChat::canBeStartedBy($request->user(), $order->customer) ? [
                    'email'   => $order->customer->email,
                    'subject' => __('Your order :reference', ['reference' => $order->reference]),
                    'route'   => [
                        'name'       => 'grp.models.order.email_chat.store',
                        'parameters' => ['order' => $order->id],
                    ],
                ] : null,
                'email_customer_out_of_stock_lines' => Inertia::optional(fn () => $this->getOutOfStockLines($order)),
                'staff_chat'  => fn () => [
                    'context_type' => 'Order',
                    'context_id'   => $order->id,
                    'audiences'    => \App\Actions\Chat\Staff\GetStaffAudience::offeredTo(request()->user(), [['key' => 'warehouse', 'label' => __('Ask warehouse')], ['key' => 'crm', 'label' => __('Ask CRM')]], $order),
                    'chats'        => \App\Actions\Chat\Staff\GetStaffAudience::existingChats($order),
                ],
                'pageHead'    => [
                    'title'           => $order->reference,
                    'model'           => __('Order'),
                    'icon'            => [
                        'icon'  => 'fal fa-shopping-cart',
                        'title' => __('Customer client')
                    ],
                    'afterTitle'      => [
                        'label' => $order->state->labels()[$order->state->value],
                    ],
                    'actions'         => $actions,
                    'wrapped_actions' => $wrapped_actions,
                    'platform'        => $platform ? [
                        'icon'  => $platform->imageSources(24, 24),
                        'type'  => $platform->type,
                        'title' => __('Platform :platform', ['platform' => $platform->name]),
                        'order_id' => $order->platform_order_id
                    ] : null,
                    'api_order'       => $order->salesChannel?->type == SalesChannelTypeEnum::API ? [
                        'label'        => __('API order'),
                        'tooltip'      => __('Placed automatically through the customer API, not by a person'),
                        'held_unpaid'  => $order->state == OrderStateEnum::SUBMITTED && $order->pay_status == OrderPayStatusEnum::UNPAID,
                        'held_message' => __('Auto-held: the saved-card charge failed. It will move to the warehouse automatically once payment succeeds — do not send it manually unless payment is resolved.'),
                    ] : null,
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => OrderTabsEnum::navigation()
                ],
                'routes'      => [
                    'modify'                     => [
                        'name'       => 'grp.models.order.modification.save',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'updateOrderRoute'           => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.update',
                        'parameters' => [
                            'order' => $order->id,
                        ]
                    ],
                    'rollback_dispatch'          => $order->canBeUndispatchedBy($request->user()) ? [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.rollback_dispatch',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ] : null,
                    'redispatch'                 => $redispatchRoute,
                    'products_list'              => [
                        'name'       => 'grp.json.order.products',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'products_list_modification' => [
                        'name'       => 'grp.json.order.products_for_modify',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'services_list'              => [
                        'name'       => 'grp.json.order.services',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'update_discount'            => [
                        'name'       => 'grp.models.order.discount.update',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'remove_discount'            => [
                        'name'       => 'grp.models.order.discount.removal',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ],
                    'delivery_note'              => $deliveryNoteRoute,
                    'change_to_cash_on_delivery' => $canEdit && !ChangeOrderToCashOnDelivery::make()->blockingReason($order) ? [
                        'method'     => 'patch',
                        'name'       => 'grp.models.order.change_to_cash_on_delivery',
                        'parameters' => [
                            'order' => $order->id
                        ]
                    ] : null,
                ],

                'notes'                       => fn () => $this->getOrderNotes($order, $canEdit),
                'timelines'                   => $finalTimeline,
                'readonly'                    => !$canEdit,
                'can_edit'                    => $canEdit,
                'can_pay'                     => !$lockedInAurora && $request->user()->authTo([
                    "orders.$order->shop_id.edit",
                    "accounting.$order->organisation_id.edit",
                ]),
                'shop_type'                   => $order->shop->type,
                'is_shop_external'            => $this->shop->type == ShopTypeEnum::EXTERNAL,
                'external_shop'               => $this->shop->type == ShopTypeEnum::EXTERNAL ? [
                    'engine_value'            => $this->shop->engine->value,
                    'engine_label'            => ShopEngineEnum::from($this->shop->engine->value)->label(),
                    'external_shipping_label' => $this->shop->engine == ShopEngineEnum::FAIRE ? __('Ship with Faire') : __('External shipping')
                ] : null,
                'delivery_address_management' => fn () => GetOrderDeliveryAddressManagement::run(order: $order, withCountries: false),
                'delivery_address_countries'  => Inertia::optional(fn () => GetOrderDeliveryAddressManagement::make()->countriesAddressData($order)),
                'packaging_inserts'           => fn () => GetOrderPackagingInserts::run($order, $canEdit),
                'billing_address_update_route' => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.order.billing_address_update',
                    'parameters' => ['order' => $order->id]
                ],
                'contact_address'             => fn () => $order->customer ? AddressResource::make($order->customer->address)->getArray() : null,
                'box_stats'                   => fn () => $this->getOrderBoxStatsWithMargins($order),
                'currency'                    => CurrencyResource::make($order->currency)->toArray(request()),
                'charges'                     => [
                    'premium_dispatch' => $orderCharges['premium_dispatch'] ? ChargeResource::make($orderCharges['premium_dispatch'])->toArray(request()) : null,
                    'extra_packing'    => $orderCharges['extra_packing'] ? ChargeResource::make($orderCharges['extra_packing'])->toArray(request()) : null,
                    'insurance'        => $orderCharges['insurance'] ? ChargeResource::make($orderCharges['insurance'])->toArray(request()) : null,
                ],
                'data'                        => fn () => OrderResource::make($order),
                'pre_order'                   => fn () => $order->preOrder ? array_merge(GetPreOrderShowcase::run($order->preOrder), [
                    'update_route'         => [
                        'name'       => 'grp.models.order.pre_order.update',
                        'parameters' => ['order' => $order->id],
                        'method'     => 'patch',
                    ],
                    'cancellation_reasons' => PreOrderCancellationReasonEnum::valuesWithLabels(),
                    'can_manage'           => $this->canEdit && !$lockedInAurora,
                    'lock'                 => [
                        'is_locked'        => $order->preOrder->isLocked(),
                        'is_locked_for_me' => $preOrderLocked,
                        'unlocked_until'   => $order->preOrder->isUnlockedFor($request->user()) ? $order->preOrder->unlockedUntil()?->toIso8601String() : null,
                    ],
                ]) : null,
                'e_invoice_dic_missing'       => !in_array($order->state, [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED], true)
                    && $order->customer && UpdateRetinaCustomer::lacksDicForEInvoices($order->customer) ? [
                        'name'       => 'grp.org.shops.show.crm.customers.edit',
                        'parameters' => [$order->organisation->slug, $order->shop->slug, $order->customer->slug],
                    ] : null,
                'split_parts'                 => fn () => MoveOrderLinesToOtherWarehouse::splitParts($order),
                'split_pre_order'             => $order->splitPreOrder ? [
                    'reference' => $order->splitPreOrder->order->reference,
                    'slug'      => $order->splitPreOrder->order->slug,
                ] : null,
                'delivery_note'               => $deliveryNoteResource,

                'is_forbidden_delivery'    => data_get($orderBanStatus, 'delivery', false),
                'is_forbidden_billing'  => data_get($orderBanStatus, 'billing', false),

                'payments_data'         => $paymentsData,
                'payments_accounts'     => $paymentAccountData,
                'state'                 => $order->state->value,
                'route_recalculate_vat' => [
                    'showButton' => $order->awaitsReissuedInvoice() || !in_array($order->state, [
                        OrderStateEnum::DISPATCHED,
                        OrderStateEnum::FINALISED,
                        OrderStateEnum::CANCELLED
                        ])
                        || $order->deliveryNotes()
                            ->where('is_cash_on_delivery', true)
                            ->whereNotIn('state', [
                                DeliveryNoteStateEnum::DISPATCHED,
                                DeliveryNoteStateEnum::FINALISED,
                                DeliveryNoteStateEnum::CANCELLED,
                            ])
                            ->exists(),
                    'name'       => 'grp.models.order.recalculate-vat',
                    'parameters' => [
                        'order' => $order->id
                    ]
                ],
                'proforma_invoice'      => [
                    'check_list'         => [
                        [
                            'label' => __('Pro mode'),
                            'value' => 'pro_mode',
                        ],
                        [
                            'label' => __('Recommended retail prices'),
                            'value' => 'rrp',
                        ],
                        [
                            'label' => __('Parts'),
                            'value' => 'parts',
                        ],
                        [
                            'label' => __('Commodity Codes'),
                            'value' => 'commodity_codes',
                        ],
                        [
                            'label' => __('Barcode'),
                            'value' => 'barcode',
                        ],
                        [
                            'label' => __('Weight'),
                            'value' => 'weight',
                        ],
                        [
                            'label' => __('Country of Origin'),
                            'value' => 'country_of_origin',
                        ],
                        [
                            'label' => __('Hide Payment Status'),
                            'value' => 'hide_payment_status',
                        ],
                        [
                            'label' => __('CPNP'),
                            'value' => 'cpnp',
                        ],
                        [
                            'label' => __('Group by Tariff Code'),
                            'value' => 'group_by_tariff_code',
                        ],
                        [
                            'label'   => __('Price breakdown (gross, discount, net)'),
                            'value'   => 'price_breakdown',
                            'tooltip' => __('Shows each line with its price before discount, the discount amount and the final amount. Useful for customs clearance.'),
                        ],
                    ],
                    'route_download_pdf' => [
                        'name'       => 'grp.org.shops.show.ordering.proforma_invoice.download',
                        'parameters' => [
                            'organisation' => $order->organisation->slug,
                            'shop'         => $order->shop->slug,
                            'order'        => $order->slug
                        ]
                    ]
                ],
                'export_proof'          => $order->canBeZeroRatedWithExportProof() && $order->canChangeTaxCategory() ? [
                    'is_attached' => $order->hasExportProof(),
                    'documents'   => $order->organisation->country->code === 'GB'
                        ? [
                            'intro' => __('Within 3 months of the sale we need proof the goods left the UK:'),
                            'items' => [
                                __('The customs export declaration with its exit confirmation (MRN), or a CMR, bill of lading or air waybill'),
                                __("Backed by the customer's order and proof of payment"),
                            ],
                        ]
                        : [
                            'intro' => __('We need both:'),
                            'items' => [
                                __("The customer's signed statement that they took the goods to their country, with the date and place of arrival, by the 10th of the following month"),
                                __("Two transport documents from two independent parties (signed CMR, bill of lading, air waybill or the carrier's invoice), or one of them plus the transport insurance or proof of payment for the transport"),
                            ],
                        ],
                    'legal_basis' => match ($order->organisation->country->code) {
                        'GB'    => 'HMRC VAT Notice 703, Export of goods from the UK',
                        'ES'    => 'Art. 45a Regulation (EU) 282/2011; Art. 25 Ley 37/1992 del IVA',
                        'SK'    => 'Art. 45a Regulation (EU) 282/2011; § 43 zákona č. 222/2004 Z. z. o DPH',
                        default => 'Art. 45a Regulation (EU) 282/2011',
                    },
                ] : null,
                'attachmentRoutes'      => [
                    'attachRoute' => [
                        'name'       => 'grp.models.order.attachment.attach',
                        'parameters' => [
                            'order' => $order->id,
                        ]
                    ],
                    'detachRoute' => [
                        'name'       => 'grp.models.order.attachment.detach',
                        'parameters' => [
                            'order' => $order->id,
                        ],
                        'method'     => 'delete'
                    ]
                ],

                'upload_excel' => [
                    'title'               => [
                        'label'       => __('Upload Product'),
                        'information' => __('The list of column file: code, quantity')
                    ],
                    'progressDescription' => __('Adding Products'),
                    'preview_template'    => [
                        'header' => ['code', 'quantity'],
                        'rows'   => [
                            [
                                'code'     => 'Product-001',
                                'quantity' => '1'
                            ]
                        ]
                    ],
                    'upload_spreadsheet'  => [
                        'event'           => 'action-progress',
                        'channel'         => 'grp.personal.'.request()->user()->id,
                        'required_fields' => ['code', 'quantity'],
                        'template'        => [
                            'label' => 'Download template (.xlsx)'
                        ],
                        'route'           => [
                            'upload'   => [
                                'name'       => 'grp.models.order.transaction.upload',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ],
                            'history'  => [
                                'name'       => 'grp.json.order.transaction.recent_uploads',
                                'parameters' => [
                                    'order' => $order->id
                                ]
                            ],
                            'download' => [
                                'name'       => 'grp.org.shops.show.ordering.order.uploads.templates',
                                'parameters' => [
                                    'organisation' => $order->organisation->slug,
                                    'shop'         => $order->shop->slug,
                                    'order'        => $order->slug
                                ]
                            ],
                        ],
                    ]
                ],
                'salesChannel' => $order->salesChannel ? [
                    'name' => $order->salesChannel->name,
                    'icon' => $order->salesChannel->type->icon()
                ] : null,
                'is_faire_order'    => $order->shop->engine == ShopEngineEnum::FAIRE,
                'allow_order_modification'          => $allowOrderModification,

                OrderTabsEnum::TRANSACTIONS->value => $this->tab == OrderTabsEnum::TRANSACTIONS->value ?
                    fn () => TransactionsResource::collection(IndexTransactions::run(parent: $order, prefix: OrderTabsEnum::TRANSACTIONS->value, withMargins: $withMargins, withShelfQuantity: true))
                    : Inertia::optional(fn () => TransactionsResource::collection(IndexTransactions::run(parent: $order, prefix: OrderTabsEnum::TRANSACTIONS->value, withMargins: $withMargins, withShelfQuantity: true))),

                OrderTabsEnum::MARKETING->value => $this->tab == OrderTabsEnum::MARKETING->value ?
                    fn () => GetOrderMarketingJourney::run($order)
                    : Inertia::optional(fn () => GetOrderMarketingJourney::run($order)),

                OrderTabsEnum::DISPATCHED_EMAILS->value => $this->tab == OrderTabsEnum::DISPATCHED_EMAILS->value ?
                    fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $order, prefix: OrderTabsEnum::DISPATCHED_EMAILS->value))
                    : Inertia::optional(fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $order, prefix: OrderTabsEnum::DISPATCHED_EMAILS->value))),

                OrderTabsEnum::INVOICES->value => $this->tab == OrderTabsEnum::INVOICES->value ?
                    fn () => InvoicesResource::collection(IndexInvoicesInOrder::run(order: $order, prefix: OrderTabsEnum::INVOICES->value))
                    : Inertia::optional(fn () => InvoicesResource::collection(IndexInvoicesInOrder::run(order: $order, prefix: OrderTabsEnum::INVOICES->value))),

                OrderTabsEnum::DELIVERY_NOTES->value => $this->tab == OrderTabsEnum::DELIVERY_NOTES->value ?
                    fn () => DeliveryNotesResource::collection(IndexDeliveryNotes::run(parent: $order, prefix: OrderTabsEnum::DELIVERY_NOTES->value))
                    : Inertia::optional(fn () => DeliveryNotesResource::collection(IndexDeliveryNotes::run(parent: $order, prefix: OrderTabsEnum::DELIVERY_NOTES->value))),

                OrderTabsEnum::RETURNS->value => $this->tab == OrderTabsEnum::RETURNS->value ?
                    fn () => ReturnDeliveryNotesResource::collection(IndexReturnDeliveryNotes::run(parent: $order, prefix: OrderTabsEnum::RETURNS->value))
                    : Inertia::optional(fn () => ReturnDeliveryNotesResource::collection(IndexReturnDeliveryNotes::run(parent: $order, prefix: OrderTabsEnum::RETURNS->value))),

                OrderTabsEnum::ATTACHMENTS->value => $this->tab == OrderTabsEnum::ATTACHMENTS->value ?
                    fn () => AttachmentsResource::collection(IndexAttachments::run(parent: $order, prefix: OrderTabsEnum::ATTACHMENTS->value))
                    : Inertia::optional(fn () => AttachmentsResource::collection(IndexAttachments::run(parent: $order, prefix: OrderTabsEnum::ATTACHMENTS->value))),

                OrderTabsEnum::PAYMENTS->value => $this->tab == OrderTabsEnum::PAYMENTS->value ?
                    fn () => PaymentsResource::collection(IndexPayments::run(parent: $order, prefix: OrderTabsEnum::PAYMENTS->value))
                    : Inertia::optional(fn () => PaymentsResource::collection(IndexPayments::run(parent: $order, prefix: OrderTabsEnum::PAYMENTS->value))),

                OrderTabsEnum::HISTORY->value => $this->tab == OrderTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($order, OrderTabsEnum::HISTORY->value))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($order, OrderTabsEnum::HISTORY->value))),

            ]
        )
            ->table(
                IndexTransactions::make()->tableStructure(
                    parent: $order,
                    tableRows: $nonProductItems,
                    prefix: OrderTabsEnum::TRANSACTIONS->value,
                    withMargins: $withMargins,
                    canEdit: $canEdit
                )
            )
            ->table(
                IndexDispatchedEmailsInOrder::make()->tableStructure(
                    prefix: OrderTabsEnum::DISPATCHED_EMAILS->value
                )
            )
            ->table(
                IndexInvoicesInOrder::make()->tableStructure(
                    order: $order,
                    prefix: OrderTabsEnum::INVOICES->value
                )
            )
            ->table(
                IndexAttachments::make()->tableStructure(
                    prefix: OrderTabsEnum::ATTACHMENTS->value
                )
            )
            ->table(
                IndexPayments::make()->tableStructure(
                    parent: $order,
                    prefix: OrderTabsEnum::PAYMENTS->value
                )
            )
            ->table(
                IndexReturnDeliveryNotes::make()->tableStructure(
                    parent: $order,
                    prefix: OrderTabsEnum::RETURNS->value
                )
            )
            ->table(
                IndexDeliveryNotes::make()->tableStructure(
                    parent: $order,
                    prefix: OrderTabsEnum::DELIVERY_NOTES->value
                )
            )
            ->table(
                IndexHistory::make()->tableStructure(
                    OrderTabsEnum::HISTORY->value
                )
            );
    }

    /**
     * Lines the customer will not get in full: short on the shelf before the warehouse reserves it, or
     * failed by the warehouse once picked.
     *
     * @return array<int, array{code: string, name: string, quantity_ordered: float, quantity_short: float}>
     */
    public function getOutOfStockLines(Order $order): array
    {
        $isAwaitingPicking = in_array($order->state, [OrderStateEnum::CREATING, OrderStateEnum::SUBMITTED]);

        return $order->transactions()
            ->where('transactions.model_type', 'Product')
            ->join('assets', 'transactions.asset_id', '=', 'assets.id')
            ->join('products', 'assets.model_id', '=', 'products.id')
            ->select(['assets.code', 'assets.name', 'transactions.quantity_ordered', 'transactions.quantity_fail', 'products.available_quantity'])
            ->orderBy('transactions.id')
            ->get()
            ->map(fn ($line) => [
                'code'             => $line->code,
                'name'             => $line->name,
                'quantity_ordered' => (float) $line->quantity_ordered,
                'quantity_short'   => (float) ($line->quantity_fail > 0 || !$isAwaitingPicking
                    ? $line->quantity_fail
                    : max(0, $line->quantity_ordered - max(0, $line->available_quantity))),
            ])
            ->filter(fn (array $line) => $line['quantity_short'] > 0)
            ->values()
            ->all();
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->fillFromRequest($request);

        $this->set('canEdit', $request->user()->authTo('hr.edit'));
        $this->set('canViewUsers', $request->user()->authTo('users.view'));
    }

    /**
     * Attaches margin info to the order summary rows: the after-discount margin on the
     * Items net row, and what the discount cost in margin on the Discounts row. Grp only,
     * the shared retina getOrderBoxStats stays margin-free.
     *
     * @return array<string, mixed>
     */
    private function getOrderBoxStatsWithMargins(Order $order): array
    {
        $boxStats = $this->getOrderBoxStats($order);
        $boxStats['products']['excess_refund'] = \Illuminate\Support\Arr::get($order->data, 'excess_refund');
        $summary  = $this->getMarginSummary($order);

        if (!$summary) {
            return $boxStats;
        }

        $symbol      = $order->currency->symbol ?? $order->currency->code;
        $profitLabel = ($summary['profit_amount'] < 0 ? '-' : '').$symbol.number_format(abs($summary['profit_amount']), 2);

        $marginRow = [
            'margin_label'  => __('Profit margin').": {$summary['margin_pct']}%",
            'status'        => $summary['margin_status'],
            'thin'          => $summary['margin_status'] === 'warning' ? __('thin margin, careful with further discounts') : null,
            'profit_label'  => $profitLabel,
            'tooltip'       => __(':amount is the item profit only: what the items sold for minus what the stock cost. HR, rent, shipping, marketing, payment fees and all other expenses still need to be subtracted, the real profit is much lower.', ['amount' => $profitLabel]),
            'below'         => $summary['is_below_break_even'] ? __('below :pct% break-even', ['pct' => $summary['break_even_pct']]) : null,
            'without_cost'  => $summary['lines_without_cost'] > 0 ? __(':count lines without cost excluded', ['count' => $summary['lines_without_cost']]) : null,
        ];

        $discountInfo = null;
        if ($summary['before_discounts']) {
            $points       = round($summary['before_discounts']['margin_pct'] - $summary['margin_pct'], 1);
            $discountInfo = __('Margin cost').": {$points}pts";
        }

        foreach ($boxStats['order_summary'] ?? [] as $groupIndex => $group) {
            foreach ($group as $rowIndex => $row) {
                $label = $row['label'] ?? null;
                if (in_array($label, [__('Items net'), __('Items')])) {
                    $boxStats['order_summary'][$groupIndex][$rowIndex]['slot_name'] = 'items_margin';
                    $boxStats['order_summary'][$groupIndex][$rowIndex]['margin']    = $marginRow;
                    if ($summary['is_below_break_even']) {
                        $boxStats['order_summary'][$groupIndex][$rowIndex]['label_class'] = 'text-red-600';
                    }
                } elseif ($label === __('Discounts') && $discountInfo) {
                    $boxStats['order_summary'][$groupIndex][$rowIndex]['information'] = $discountInfo;
                }
            }
        }

        return $boxStats;
    }

    public function jsonResponse(Order $order): OrderResource
    {
        return new OrderResource($order);
    }

    public function getBreadcrumbs(Order $order, string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (Order $order, array $routeParameters, string $suffix) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Orders')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $order->reference,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };

        return match ($routeName) {
            'grp.org.shops.show.ordering.orders.show',
            'grp.org.shops.show.ordering.orders.edit',
            'grp.org.shops.show.ordering.orders.show.delivery-note'
            => array_merge(
                (new ShowShop())->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.ordering.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.ordering.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.crm.customers.show.orders.show',
            => array_merge(
                (new ShowCustomer())->getBreadcrumbs('grp.org.shops.show.crm.customers.show', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.crm.customers.show.customer_clients.orders.show'
            => array_merge(
                ShowCustomerClient::make()->getBreadcrumbs($order->customer, 'grp.org.shops.show.crm.customers.show.customer_clients.show', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_clients.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_clients.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.ordering.purges.order'
            => array_merge(
                (new ShowPurge())->getBreadcrumbs($this->parent, 'grp.org.shops.show.ordering.purges.order', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.ordering.purges.show',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.ordering.purges.order',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.show'
            => array_merge(
                (new ShowCustomerSalesChannel())->getBreadcrumbs($order->customerSalesChannel, 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.index', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.show'
            => array_merge(
                (new ShowCustomerClient())->getBreadcrumbs($this->customerSalesChannel, 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.show'
            => array_merge(
                (new ShowCustomerClient())->getBreadcrumbs($this->customerSalesChannel, 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show', $routeParameters),
                $headCrumb(
                    $order,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index',
                            'parameters' => Arr::except($routeParameters, ['order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.show',
                            'parameters' => $routeParameters
                        ]
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    public function getPrevious(Order $order, ActionRequest $request): ?array
    {
        if ($bucket = $this->backlogBucket($request)) {
            $previous = $this->getOrderBucketNeighbour($order, $request, $bucket, forward: false);
        } else {
            $previous = $this->getSiblingOrder($order, forward: false);
        }

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(Order $order, ActionRequest $request): ?array
    {
        if ($bucket = $this->backlogBucket($request)) {
            $next = $this->getOrderBucketNeighbour($order, $request, $bucket, forward: true);
        } else {
            $next = $this->getSiblingOrder($order, forward: true);
        }

        return $this->getNavigation($next, $request->route()->getName());
    }

    /**
     * Previous / next without a backlog bucket walk the list the order was opened from: the customer's, the channel's or the client's orders, otherwise the shop's.
     * The shop's list reads orders_shop_id_reference_index: without it Postgres walks the reference index through every other shop at a shop's newest order (1.5 s in production).
     */
    private function getSiblingOrder(Order $order, bool $forward): ?Order
    {
        $parent = $this->parent ?? null;

        $siblings = match (true) {
            $parent instanceof Customer             => Order::where('orders.customer_id', $order->customer_id),
            $parent instanceof CustomerSalesChannel => Order::where('orders.customer_sales_channel_id', $order->customer_sales_channel_id),
            $parent instanceof CustomerClient       => Order::where('orders.customer_client_id', $order->customer_client_id),
            default                                 => Order::where('orders.shop_id', $order->shop_id),
        };

        return $siblings->where('reference', $forward ? '>' : '<', $order->reference)
            ->orderBy('reference', $forward ? 'asc' : 'desc')
            ->first();
    }

    private function getOrderBucketNeighbour(Order $order, ActionRequest $request, string $bucket, bool $forward): ?Order
    {
        $query = $this->bucketNavigationQuery($order, $bucket, $request->input('bucket_scope'));

        if (ltrim((string)$request->input('bucket_sort'), '-') == 'customer_name') {
            $query->leftJoin('customers', 'orders.customer_id', '=', 'customers.id');
        }

        return $this->getBucketNeighbour(
            query: $query,
            model: $order,
            sort: $request->input('bucket_sort'),
            sortColumns: [
                'reference'              => 'orders.reference',
                'date'                   => 'orders.date',
                'submitted_at'           => 'orders.submitted_at',
                'dispatched_at'          => 'orders.dispatched_at',
                'updated_by_customer_at' => 'orders.updated_by_customer_at',
                'net_amount'             => 'orders.net_amount',
                'pay_detailed_status'    => 'orders.pay_detailed_status',
                'customer_name'          => 'customers.name',
                'id'                     => 'orders.id',
            ],
            defaultSort: ['orders.date', true],
            forward: $forward,
            sortValues: ['customers.name' => $order->customer?->name]
        );
    }

    private function backlogBucket(ActionRequest $request): ?string
    {
        $bucket = $request->input('bucket');

        return in_array($bucket, OrdersBacklogTabsEnum::values()) ? $bucket : null;
    }

    /**
     * Mirrors the bucket filters and default sort of IndexOrders so the arrows walk the list the order was opened from.
     */
    private function bucketNavigationQuery(Order $order, string $bucket, ?string $scope): Builder
    {
        $query = Order::query();

        match ($scope) {
            'group'        => $query->where('orders.group_id', $order->group_id)
                ->whereRelation('shop', 'state', ShopStateEnum::OPEN),
            'organisation' => $query->where('orders.organisation_id', $order->organisation_id)
                ->whereRelation('shop', 'state', ShopStateEnum::OPEN),
            default        => $query->where('orders.shop_id', $order->shop_id),
        };

        if ($bucket == OrdersBacklogTabsEnum::SUBMITTED_PAID->value) {
            $query->where('orders.state', OrderStateEnum::SUBMITTED)->paySettled();
        } elseif ($bucket == OrdersBacklogTabsEnum::SUBMITTED_UNPAID->value) {
            $query->where('orders.state', OrderStateEnum::SUBMITTED)->payNotSettled();
        } elseif ($bucket == OrdersBacklogTabsEnum::DISPATCHED_TODAY->value) {
            $query->whereDate('orders.dispatched_at', Carbon::today());
        } elseif ($bucket == OrdersBacklogTabsEnum::PRE_ORDERS->value) {
            $query->whereHas('preOrder', fn ($query) => $query->where('state', '!=', PreOrderStateEnum::CANCELLED))
                ->whereNotIn('orders.state', [OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED]);
        } else {
            $query->where('orders.state', $order->state);
        }

        return $query;
    }

    private function getNavigation(?Order $order, string $routeName): ?array
    {
        if (!$order) {
            return null;
        }

        return match ($routeName) {
            'grp.org.shops.show.ordering.orders.show' => [
                'label' => $order->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $this->organisation->slug,
                        'shop'         => $order->shop->slug,
                        'order'        => $order->slug
                    ]

                ]
            ],
            'grp.org.shops.show.crm.customers.show.orders.show' => [
                'label' => $order->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $this->organisation->slug,
                        'shop'         => $order->shop->slug,
                        'customer'     => $this->parent->slug,
                        'order'        => $order->slug
                    ]

                ]
            ],
            'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.show' => [
                'label' => $order->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'         => $this->organisation->slug,
                        'shop'                 => $order->shop->slug,
                        'customer'             => $this->parent->customer->slug,
                        'customerSalesChannel' => $this->parent->platform->slug,
                        'order'                => $order->slug
                    ]

                ]
            ],
            'grp.org.shops.show.ordering.purges.order' => [
                'label' => $order->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $this->organisation->slug,
                        'shop'         => $order->shop->slug,
                        'purge'        => $this->parent->slug,
                        'order'        => $order->slug
                    ]

                ]
            ],
            'grp.org.shops.show.crm.customers.show.customer_clients.orders.show' => [
                'label' => $order->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'   => $this->organisation->slug,
                        'shop'           => $order->shop->slug,
                        'customer'       => $this->parent->customer->slug,
                        'customerClient' => $this->parent->ulid,
                        'order'          => $order->slug
                    ]

                ]
            ],
            default => null
        };
    }
}
