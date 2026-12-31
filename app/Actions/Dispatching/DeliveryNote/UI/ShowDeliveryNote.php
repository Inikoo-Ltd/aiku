<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 09 Jun 2024 13:48:15 Central European Summer Time, Plane Abu Dhabi - Kuala Lumpur
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote\UI;

use App\Actions\Dispatching\Box\GetParcelPresets;
use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Actions\Catalogue\Shop\UI\ShowShop;
use App\Actions\CRM\Customer\UI\ShowCustomer;
use App\Actions\Dispatching\DeliveryNote\CustomsExport\GetDeliveryNoteCustomsItems;
use App\Actions\Dispatching\DeliveryNote\DeliveryNoteBoxPackingList;
use App\Actions\Dispatching\DeliveryNote\GetDeliveryNoteConsumables;
use App\Actions\Dispatching\DeliveryNote\SetDeliveryNoteCollection;
use App\Actions\Catalogue\PreferredShipping\WithPreferredShipperResolver;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItems;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateHandling;
use App\Actions\Dispatching\DeliveryNoteItem\UI\IndexDeliveryNoteItemsStateUnassigned;
use App\Actions\Dispatching\DeliveryNoteItem\WithDeliveryNoteItemPickingCounts;
use App\Actions\Dispatching\Picking\Picker\Json\GetPickerUsers;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Inventory\Warehouse\UI\ShowWarehouse;
use App\Actions\Ordering\Order\UI\IndexDispatchedEmailsInOrder;
use App\Actions\Ordering\Order\UI\ShowOrder;
use App\Actions\Ordering\Order\UpdateState\MoveOrderLinesToOtherWarehouse;
use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteLeaflets;
use App\Actions\Dispatching\DeliveryNote\WithDeliveryNotePackaging;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\Dispatching\DeliveryNote\SetScanToPickDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteHandler;
use App\Actions\OrgAction;
use App\Actions\Traits\WithMarginData;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Actions\Traits\UI\WithBucketNavigation;
use App\Actions\UI\WithInertia;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\UI\Dispatch\DeliveryNoteTabsEnum;
use App\Enums\UI\NotesEnum;
use App\Http\Resources\Dispatching\DeliveryNoteItemsResource;
use App\Http\Resources\Dispatching\DeliveryNoteItemsStateHandlingResource;
use App\Http\Resources\Dispatching\DeliveryNoteItemsStateUnassignedResource;
use App\Http\Resources\Dispatching\DeliveryNoteResource;
use App\Http\Resources\Dispatching\DeliveryNoteTariffCodeResource;
use App\Exports\Dispatching\DeliveryNoteTariffCodesExport;
use App\Models\Dispatching\TintaComputer;
use App\Models\Helpers\TariffCode;
use App\Http\Resources\Dispatching\ShipmentsResource;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Ordering\DispatchedEmailsInOrderResource;
use App\Http\Resources\Ordering\PickersResource;
use App\Http\Resources\Procurement\ReturnDeliveryNoteResource;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Actions\Dispatching\DeliveryNote\PutBackIncompleteSetParts;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Models\Dropshipping\CustomerClient;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Helpers\Address;
use App\Models\Inventory\PickingSession;
use App\Models\Inventory\Warehouse;
use App\Models\Ordering\Order;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowDeliveryNote extends OrgAction
{
    use WithInertia;
    use WithMarginData;
    use GetPlatformLogo;
    use WithBucketNavigation;
    use WithDeliveryNotesChannel;
    use WithOrderForbiddenCountryCheck;
    use WithDeliveryNotePackaging;
    use WithDeliveryNoteLeaflets;
    use WithDeliveryNoteHandler;
    use WithPreferredShipperResolver;
    use WithDeliveryNoteItemPickingCounts;

    private Order|Shop|Warehouse|Customer $parent;
    private ReturnDeliveryNote|null $return = null;

    private bool $allowAction = true;

    private bool $hasPickingScanTabs = false;

    public function authorize(ActionRequest $request): bool
    {
        $deliveryNote = $request->route('deliveryNote');
        $warehouse    = $request->route('warehouse');
        $shop         = $request->route('shop');

        abort_unless($deliveryNote instanceof DeliveryNote, 404);
        abort_if($warehouse instanceof Warehouse && $deliveryNote->warehouse_id !== $warehouse->id, 404);
        abort_if($shop instanceof Shop && $deliveryNote->shop_id !== $shop->id, 404);

        return $deliveryNote->canBeViewedBy($request->user());
    }

    public function handle(DeliveryNote $deliveryNote): DeliveryNote
    {
        return $deliveryNote;
    }


    public function inOrganisation(DeliveryNote $deliveryNote): DeliveryNote
    {
        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inShop(Shop $shop, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inWarehouse(Organisation $organisation, Warehouse $warehouse, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $warehouse;
        $this->initialisationFromWarehouse($warehouse, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrderInShop(Organisation $organisation, Shop $shop, Order $order, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $order;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrderingInShop(Organisation $organisation, Shop $shop, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $shop;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomerInShop(Organisation $organisation, Shop $shop, Customer $customer, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inCustomerReplacements(Organisation $organisation, Shop $shop, Customer $customer, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrderInCustomerInShop(Organisation $organisation, Shop $shop, Customer $customer, Order $order, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrderInCustomerClientInCustomerInShop(
        Organisation $organisation,
        Shop $shop,
        Customer $customer,
        CustomerSalesChannel $customerSalesChannel,
        CustomerClient $customerClient,
        Order $order,
        DeliveryNote $deliveryNote,
        ActionRequest $request
    ): DeliveryNote {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inOrderInPlatformInCustomerInShop(Organisation $organisation, Shop $shop, Customer $customer, CustomerSalesChannel $customerSalesChannel, Order $order, DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->parent = $customer;
        $this->initialisationFromShop($shop, $request)->withTab(DeliveryNoteTabsEnum::values());

        return $this->handle($deliveryNote);
    }

    /**
     * Offered in the same spot the picking and packing buttons occupy, because that is where
     * whoever is standing at the bench looks when they cannot act on the note. The padlock
     * beside the picker's name is easy to miss and reads as a refusal rather than a way in.
     */
    public function getTakeOverActions(DeliveryNote $deliveryNote): array
    {
        if (!$deliveryNote->canBeWorkedOnBy(request()->user())) {
            return [];
        }

        return [[
            'type'    => 'button',
            'style'   => 'tertiary',
            'icon'    => 'fal fa-lock',
            'label'   => __('Unlock to pick'),
            'tooltip' => __('Assigned to somebody else. Click to take it over so you can pick and pack it'),
            'key'     => 'take-over',
            'route'   => [
                'method'     => 'patch',
                'name'       => 'grp.org.shops.show.ordering.orders.show.delivery-note.temp-picker',
                'parameters' => [
                    'organisation' => $deliveryNote->organisation->slug,
                    'shop'         => $deliveryNote->shop->slug,
                    'deliveryNote' => $deliveryNote->slug,
                ]
            ]
        ]];
    }

    /**
     * A blocked note waits on items somebody has to decide about, and the state is cleared by
     * whoever resolves them. If they are resolved another way, by the item being removed from
     * the order rather than picked, nothing re-evaluates the block and the note is left with
     * no way forward: the state had no actions at all, so the warehouse could only report it.
     * Offered only once nothing is genuinely waiting, so a real block still holds.
     */
    public function getHandlingBlockedActions(DeliveryNote $deliveryNote): array
    {
        if ($deliveryNote->hasIncompleteSets()) {
            return [$this->getPutBackIncompleteSetsAction($deliveryNote)];
        }

        if ($deliveryNote->hasBlockingItems()) {
            if ($this->allowAction
                && $deliveryNote->shop->type != ShopTypeEnum::DROPSHIPPING
                && !$deliveryNote->pickedBays()->exists()
            ) {
                return [
                    [
                        'type' => 'button',
                        'key'  => 'trigger-set-as-picked-or-packed',
                    ]
                ];
            }

            return [];
        }

        return [
            [
                'type'    => 'button',
                'style'   => 'save',
                'tooltip' => __('Nothing is waiting on this delivery note any more, carry on picking it'),
                'label'   => __('Resume picking'),
                'key'     => 'resume-picking',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.handling',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ]
            ]
        ];
    }

    public function getPutBackIncompleteSetsAction(DeliveryNote $deliveryNote): array
    {
        $putBackIncompleteSetParts = PutBackIncompleteSetParts::make();

        $parts = $deliveryNote->incompleteSetItems()->with(['orgStock', 'pickings.location'])->get()
            ->map(fn (DeliveryNoteItem $deliveryNoteItem) => [
                'code'      => $deliveryNoteItem->orgStock?->code,
                'name'      => $deliveryNoteItem->orgStock?->name,
                'quantity'  => $putBackIncompleteSetParts->getQuantityToPutBack($deliveryNoteItem),
                'locations' => $deliveryNoteItem->pickings
                    ->whereIn('type', [PickingTypeEnum::PICK, PickingTypeEnum::MAGIC_PICK])
                    ->where('quantity', '>', 0)
                    ->pluck('location.code')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $part) => $part['quantity'] > 0.000001)
            ->values();

        return [
            'type'    => 'button',
            'style'   => 'save',
            'label'   => $parts->isEmpty() ? __('Mark set parts not picked') : __('Parts put back'),
            'tooltip' => $parts->isEmpty()
                ? __('A part of a set sold only complete was not found. Press this to mark its other parts as not picked')
                : __('A part of a set sold only complete was not found. Put back :parts on the shelf, then press this', ['parts' => $parts->pluck('code')->filter()->implode(', ')]),
            'parts'   => $parts->all(),
            'key'     => 'put-back-incomplete-sets',
            'route'   => [
                'method'     => 'patch',
                'name'       => 'grp.models.delivery_note.state.put_back_incomplete_sets',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ]
        ];
    }

    public function getHandlingActions(DeliveryNote $deliveryNote): array
    {
        if (!$this->allowAction) {
            return $this->getTakeOverActions($deliveryNote);
        }

        $hasUnHandledItems = static::hasUnhandledItems($deliveryNote);

        if ($deliveryNote->hasIncompleteSets()) {
            return [$this->getPutBackIncompleteSetsAction($deliveryNote)];
        }

        $actions = [];
        if (!$hasUnHandledItems) {
            if ($deliveryNote->shop->type == ShopTypeEnum::DROPSHIPPING) {
                $actions[] = [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Set as packed'),
                    'label'   => __('Set as packed'),
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.packed',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ];
            } else {
                $actions[] = [
                    'type' => 'button',
                    'key'  => 'trigger-set-as-picked-or-packed',
                ];
            }
        }


        return $actions;
    }

    public static function hasUnhandledItems(DeliveryNote $deliveryNote): bool
    {
        return DeliveryNoteItem::where('delivery_note_id', $deliveryNote->id)
            ->where('is_handled', false)
            ->exists();
    }

    /**
     * Dropshipping skips the packing station, so it packs straight from picked the same way it does
     * from handling. Other shop types go through the packing state first.
     */
    public function getPickedActions(DeliveryNote $deliveryNote): array
    {
        if ($deliveryNote->shop->type == ShopTypeEnum::DROPSHIPPING) {
            return [
                [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Set as packed'),
                    'label'   => __('Set as packed'),
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.packed',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ]
            ];
        }

        return [
            [
                'type'            => 'button',
                'style'           => 'save',
                'label'           => __('Start packing'),
                'key'             => 'start-packing',
                'packing_benches' => $deliveryNote->warehouse->packingBenches()
                    ->where('status', true)
                    ->orderBy('code')
                    ->get(['id', 'code'])
                    ->toArray(),
                'bench_printers_route' => TintaComputer::areAvailable() && $deliveryNote->warehouse->packingBenches()->where('status', true)->whereNotNull('label_printer_id')->exists()
                    ? ['name' => 'grp.json.warehouse.packing_bench_printers', 'parameters' => ['warehouse' => $deliveryNote->warehouse_id]]
                    : null,
                'route'           => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.packing',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ]
            ]
        ];
    }

    /**
     * Where the labels of this delivery note come out: null while no bench of the warehouse has a printer of its own.
     *
     * @return array{current: int|null, options: list<array{id: int, code: string, printer: string}>}|null
     */
    private function getPrintBenches(DeliveryNote $deliveryNote): ?array
    {
        if (!TintaComputer::areAvailable()) {
            return null;
        }

        $benches = $deliveryNote->warehouse->packingBenches()
            ->where('status', true)
            ->whereNotNull('label_printer_id')
            ->orderBy('code')
            ->get(['id', 'code', 'label_printer_name']);

        return $benches->isEmpty() ? null : [
            'current' => $benches->firstWhere('id', $deliveryNote->packing_bench_id)?->id,
            'options' => $benches->map(fn ($bench) => ['id' => $bench->id, 'code' => $bench->code, 'printer' => Str::beforeLast((string) $bench->label_printer_name, ', ')])->all(),
        ];
    }

    public function canOverrideShipperLock(DeliveryNote $deliveryNote): bool
    {
        return (bool)request()->user()?->authTo([
            "supervisor-dispatching.$deliveryNote->warehouse_id",
            "org-admin.$deliveryNote->organisation_id",
        ]);
    }

    public static function canBeCancelledInWarehouse(DeliveryNote $deliveryNote, User $user): bool
    {
        if (!$deliveryNote->canBeCancelledBy($user)) {
            return false;
        }

        if (in_array($deliveryNote->state, [
            DeliveryNoteStateEnum::CANCELLED,
            DeliveryNoteStateEnum::DISPATCHED,
            DeliveryNoteStateEnum::FINALISED
        ])) {
            return false;
        }

        // Disable Faire Cancel if Order. Allow if Replacement (INI:1503)
        return !($deliveryNote->shop->engine == ShopEngineEnum::FAIRE && $deliveryNote->type === DeliveryNoteTypeEnum::ORDER);
    }

    public function wrappedActions(DeliveryNote $deliveryNote): array
    {
        $isEditable = false;
        if ($this->parent instanceof Warehouse) {
            $isEditable = true;
        }


        $showCancel = static::canBeCancelledInWarehouse($deliveryNote, request()->user());

        $actions = [];
        if ($showCancel && $isEditable) {
            $actions[] = [
                'type'  => 'button',
                'style' => 'cancel',
                'key'   => 'cancel',
                'label' => __('Cancel Delivery Note'),
                'route' => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.cancel',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ]
            ];
        }

        if ($deliveryNote->canBeReturnedBy(request()->user())) {
            $actions[] = [
                'type' => 'button',
                'key'  => 'return',
            ];
        }

        $isEditable = $isEditable && $deliveryNote->canBeWorkedOnBy(request()->user());

        if ($isEditable && $deliveryNote->state == DeliveryNoteStateEnum::PACKING) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'tertiary',
                'icon'    => 'fal fa-tired',
                'tooltip' => __('Go back to picked'),
                'label'   => __('Undo packing'),
                'key'     => 'unpacking',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.undo_packing',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
            ];
        }

        if ($isEditable && $deliveryNote->state == DeliveryNoteStateEnum::PICKED) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'negative',
                'icon'    => 'fal fa-tired',
                'tooltip' => __('Go back to picking'),
                'label'   => __('Undo set as picked'),
                'key'     => 'unpicked',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.undo_set_as_picked',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
            ];
        }

        if ($isEditable && in_array($deliveryNote->state, [DeliveryNoteStateEnum::PACKED, DeliveryNoteStateEnum::FINALISED])) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'negative',
                'icon'    => 'fal fa-tired',
                'tooltip' => __('Unpack the parcels').'. '.__('This will set the state to Packing'),
                'label'   => __('Unpack'),
                'key'     => 'unpack',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.unpacked',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
            ];
        }

        if ($isEditable && $deliveryNote->state == DeliveryNoteStateEnum::HANDLING_BLOCKED) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'save',
                'icon'    => 'fal fa-check-circle',
                'tooltip' => __('Check if all items are picked and finish waiting'),
                'label'   => __('Auto Finish Waiting'),
                'key'     => 'auto-finish-waiting',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.auto_finish_waiting',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
            ];

            if ($backToPickingAction = $this->getBackToPickingAction($deliveryNote)) {
                $actions[] = $backToPickingAction;
            }
        }

        return $actions;
    }

    public static function canGoBackToPicking(DeliveryNote $deliveryNote, ?User $user): bool
    {
        return (bool)$user?->authTo([
            "supervisor-dispatching.$deliveryNote->warehouse_id",
            "org-admin.$deliveryNote->organisation_id",
        ]);
    }

    public function getBackToPickingAction(DeliveryNote $deliveryNote): ?array
    {
        if (!static::canGoBackToPicking($deliveryNote, request()->user())) {
            return null;
        }

        return [
            'type'    => 'button',
            'style'   => 'tertiary',
            'icon'    => 'fal fa-undo-alt',
            'tooltip' => $deliveryNote->hasIncompleteSets()
                ? __('Give the parts of the set that were not found back to the picker to look for them again')
                : __('Give the items waiting for the warehouse back to the picker'),
            'label'   => __('Back to picking'),
            'key'     => 'undo-waiting',
            'route'   => [
                'method'     => 'patch',
                'name'       => 'grp.models.delivery_note.state.undo_waiting',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ],
        ];
    }

    public function getActions(DeliveryNote $deliveryNote, ActionRequest $request): array
    {
        $isEditable = false;
        if ($this->parent instanceof Warehouse) {
            $isEditable = true;
        }
        if (!$isEditable || !$deliveryNote->canBeWorkedOnBy($request->user())) {
            return [];
        }

        $startPickingLabel    = __('Start picking');
        $generateInvoiceLabel = __('Generate Invoice');

        return $this->disableBlockedActions($deliveryNote, match ($deliveryNote->state) {
            DeliveryNoteStateEnum::UNASSIGNED => [

                [
                    'type'    => 'button',
                    'style'   => 'save',
                    'icon'    => 'fal fa-smile-wink',
                    'tooltip' => __('Change picker to myself, and start picking'),
                    'label'   => $startPickingLabel,
                    'key'     => 'start-picking',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.handling',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ],
                ],
            ],
            DeliveryNoteStateEnum::QUEUED => [
                [
                    'type'   => 'buttonGroup',
                    'key'    => 'picker',
                    'button' => [
                        [
                            'type'    => 'button',
                            'style'   => 'delete',
                            'tooltip' => __('Remove picker'),
                            'label'   => __('Remove Picker'),
                            'icon'    => 'fal fa-user-slash',
                            'key'     => 'remove-picker',
                            'route'   => [
                                'method'     => 'patch',
                                'name'       => 'grp.models.delivery_note.state.remove-picker',
                                'parameters' => [
                                    'deliveryNote' => $deliveryNote->id
                                ]
                            ]
                        ],
                        [
                            'type'    => 'button',
                            'style'   => 'save',
                            'tooltip' => __('Change picker'),
                            'icon'    => 'fal fa-exchange-alt',
                            'label'   => __('Change Picker'),
                            'key'     => 'change-picker',
                        ]

                    ],

                ],
                $deliveryNote->pickerUser?->id == $request->user()->id
                    ? [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => $startPickingLabel,
                    'label'   => $startPickingLabel,
                    'key'     => 'start-picking',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.handling',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ]
                    : [
                    'type'    => 'button',
                    'style'   => 'save',
                    'icon'    => 'fal fa-tired',
                    'tooltip' => __('Change picker to myself, and start picking'),
                    'label'   => __('I will pick this'),
                    'key'     => 'start-picking',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.handling',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ],
                ],
            ],
            DeliveryNoteStateEnum::HANDLING => $this->getHandlingActions($deliveryNote),
            DeliveryNoteStateEnum::HANDLING_BLOCKED => $this->getHandlingBlockedActions($deliveryNote),
            DeliveryNoteStateEnum::PACKING => $this->allowAction ? [
                [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Set as packed'),
                    'label'   => __('Set as packed'),
                    'key'     => 'follow-back-end',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.packed',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ]
            ] : $this->getTakeOverActions($deliveryNote),
            DeliveryNoteStateEnum::PICKED => $this->getPickedActions($deliveryNote),
            DeliveryNoteStateEnum::PACKED => [$this->getPackedActions($deliveryNote)],
            DeliveryNoteStateEnum::FINALISED => [
                [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => $deliveryNote->collection_address_id ? __('Set as collected') : __('Dispatch'),
                    'label'   => $deliveryNote->collection_address_id ? __('Set as collected') : __('Dispatch'),
                    'key'     => 'action',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.dispatched',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ],
                $deliveryNote->orders->first()->invoices->count() == 0 ?
                    [
                        'type'    => 'button',
                        'style'   => '',
                        'tooltip' => $generateInvoiceLabel,
                        'label'   => $generateInvoiceLabel,
                        'key'     => 'action',
                        'route'   => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.order.generate_invoice',
                            'parameters' => [
                                'order' => $deliveryNote->orders->first()->id
                            ]
                        ]
                    ] : [],
            ],
            DeliveryNoteStateEnum::DISPATCHED => [
                $deliveryNote->orders->first()->invoices->count() == 0 ?
                    [
                        'type'    => 'button',
                        'style'   => '',
                        'tooltip' => $generateInvoiceLabel,
                        'label'   => $generateInvoiceLabel,
                        'key'     => 'action',
                        'route'   => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.delivery_note.state.dispatched',
                            'parameters' => [
                                'order' => $deliveryNote->orders->first()->id
                            ]
                        ]
                    ] : [],
                $deliveryNote->canBeUndispatchedBy($request->user()) ? [
                    'type'    => 'button',
                    'style'   => 'cancel',
                    'tooltip' => __('Set Delivery Note as undispatched (back to finalised)'),
                    'label'   => __('Undispatch'),
                    'key'     => 'undispatch',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.rollback',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ] : [],
            ],
            default => []
        });
    }

    /**
     * @param  array<int, mixed>  $actions
     *
     * @return array<int, mixed>
     */
    private function disableBlockedActions(DeliveryNote $deliveryNote, array $actions): array
    {
        $blockedActions = static::getBlockedActions($deliveryNote);

        if ($blockedActions === null) {
            return $actions;
        }

        $blocked = $blockedActions['routes'];
        $reason  = $blockedActions['reason'];

        return array_map(function ($action) use ($blocked, $reason) {
            if (!is_array($action) || !in_array(Arr::get($action, 'route.name'), $blocked, true)) {
                return $action;
            }

            return array_merge($action, ['disabled' => true, 'tooltip' => $reason]);
        }, $actions);
    }

    /**
     * @return array{routes: array<int, string>, reason: string}|null
     */
    public static function getBlockedActions(DeliveryNote $deliveryNote): ?array
    {
        if ($deliveryNote->hasUnprintedLeaflets()) {
            return [
                'routes' => [
                    'grp.models.delivery_note.state.packing',
                    'grp.models.delivery_note.state.packed',
                    'grp.models.delivery_note.state.dispatched',
                    'grp.models.delivery_note.state.finalise_and_dispatch',
                ],
                'reason' => __('Print every insert before continuing'),
            ];
        }

        if ($deliveryNote->hasNothingPicked()) {
            return [
                'routes' => [
                    'grp.models.delivery_note.state.packing',
                    'grp.models.delivery_note.state.finalised',
                    'grp.models.delivery_note.state.finalise_and_dispatch',
                    'grp.models.order.generate_invoice',
                ],
                'reason' => DeliveryNote::nothingPickedMessage(),
            ];
        }

        return null;
    }

    public function getPackedActions(DeliveryNote $deliveryNote): array
    {
        if ($deliveryNote->is_shipping_by_external) {
            if ($deliveryNote->orders->first()->invoices->count() > 0) {
                return [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Dispatch'),
                    'label'   => __('Dispatch'),
                    'key'     => 'action',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.dispatched',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ];
            }

            if ($deliveryNote->shipments->isNotEmpty()) {
                return [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Finalise'),
                    'label'   => __('Finalise and Dispatch'),
                    'key'     => 'finalise-and-dispatch',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.finalise_and_dispatch',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ];
            }
        } elseif (count($deliveryNote->parcels ?? [])) {
            if ($deliveryNote->collection_address_id && $deliveryNote->type !== DeliveryNoteTypeEnum::REPLACEMENT) {
                return [
                    'type'    => 'button',
                    'style'   => 'save',
                    'tooltip' => __('Finalise and leave ready for the customer to collect'),
                    'label'   => __('Finalise for collection'),
                    'key'     => 'action',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.delivery_note.state.finalised',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id
                        ]
                    ]
                ];
            }

            return [
                'type'    => 'button',
                'style'   => 'save',
                'tooltip' => __('Finalise'),
                'label'   => match (true) {
                    $deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT && !$deliveryNote->collection_address_id => __('Dispatch'),
                    $deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT && $deliveryNote->collection_address_id => __('set as collected'),
                    default => __('Finalise and Dispatch')
                },
                'key'     => match (true) {
                    $deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT && !$deliveryNote->collection_address_id => 'action',
                    $deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT && $deliveryNote->collection_address_id => 'action',
                    default => 'finalise-and-dispatch'
                },
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.finalise_and_dispatch',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ]
            ];
        }


        return [];
    }


    /**
     * SKOs and units the pickers have to walk, taken from what the order requires so the
     * totals are already there while picking, unlike the dispatch totals on the delivery
     * note and invoice PDFs which only land once the delivery note is dispatched.
     *
     * @return array{number_skos: int, number_units: int}
     */
    public function getPickingTotals(DeliveryNote $deliveryNote): array
    {
        $totals = DB::table('delivery_note_items')
            ->leftJoin('org_stocks', 'org_stocks.id', '=', 'delivery_note_items.org_stock_id')
            ->where('delivery_note_items.delivery_note_id', $deliveryNote->id)
            ->selectRaw('coalesce(sum(delivery_note_items.quantity_required), 0) as number_skos')
            ->selectRaw('coalesce(sum(delivery_note_items.quantity_required * coalesce(org_stocks.packed_in, 1)), 0) as number_units')
            ->first();

        return [
            'number_skos'  => (int)$totals->number_skos,
            'number_units' => (int)$totals->number_units,
        ];
    }

    /**
     * How long the warehouse usually takes on an order this size, from its own median
     * seconds per SKO. Null until the warehouse has enough finished orders to measure.
     *
     * @return array{estimated_picking_minutes: int|null, estimated_packing_minutes: int|null}
     */
    public function getEstimatedHandlingMinutes(DeliveryNote $deliveryNote, int $numberSkos): array
    {
        $warehouseStats = $deliveryNote->warehouse?->stats;

        $estimate = fn (?string $secondsPerSko) => $secondsPerSko === null || $numberSkos <= 0
            ? null
            : max(1, (int)round($numberSkos * (float)$secondsPerSko / 60));

        return [
            'estimated_picking_minutes' => $estimate($warehouseStats?->picking_seconds_per_sko),
            'estimated_packing_minutes' => $estimate($warehouseStats?->packing_seconds_per_sko),
        ];
    }

    /**
     * @return array{number_boxes: int, missing_message: string|null, pdf_route: array, skip_route: array|null}|null
     */
    private function getBoxPackingList(DeliveryNote $deliveryNote): ?array
    {
        $boxPackingList = DeliveryNoteBoxPackingList::make();

        if (!$boxPackingList->isRequired($deliveryNote)) {
            return null;
        }

        $canSkip = (bool)request()->user()?->authTo([
            "supervisor-dispatching.$deliveryNote->warehouse_id",
            "org-admin.$deliveryNote->organisation_id",
        ]);

        return [
            'number_boxes'    => $boxPackingList->numberBoxes($deliveryNote),
            'missing_message' => $boxPackingList->missingBoxesMessage($deliveryNote),
            'pdf_route'       => [
                'name'       => 'grp.pdfs.packing-lists',
                'parameters' => ['deliveryNote' => $deliveryNote->slug],
            ],
            'skip_route'      => $canSkip ? [
                'name'       => 'grp.models.delivery_note.box_packing_list.skip',
                'parameters' => ['deliveryNote' => $deliveryNote->id],
            ] : null,
        ];
    }

    /**
     * @return array{label: string, name: string, parameters: array{deliveryNote: int}}|null
     */
    public function getExternalShipmentRoute(DeliveryNote $deliveryNote): ?array
    {
        if (!$deliveryNote->is_shipping_by_external) {
            return null;
        }

        $order = $deliveryNote->orders->first();

        if ($order->shop->engine == ShopEngineEnum::FAIRE) {
            return [
                'label'      => __('Get shipment from Faire'),
                'name'       => 'grp.models.delivery_note.shipment.store_faire',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ];
        }

        if ($order->platform?->type == PlatformTypeEnum::TIKTOK) {
            return [
                'label'      => __('Get shipment from Tiktok'),
                'name'       => 'grp.models.delivery_note.shipment.store_tiktok',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ];
        }

        return null;
    }

    /**
     * @return array{boxes: int, max_weight: float|null, box_size: string, heavy_items: array<int, string>, bulky_items: array<int, string>, unknown_items: array<int, string>, first_boxes: int|null}|null
     */
    public function getPackingTarget(DeliveryNote $deliveryNote): ?array
    {
        if (!$deliveryNote->estimated_boxes) {
            return null;
        }

        $estimate = $deliveryNote->boxes_estimate ?? [];

        return [
            'boxes'        => $deliveryNote->estimated_boxes,
            'max_weight'   => Arr::get($estimate, 'box.max_weight'),
            'box_size'     => collect(['length', 'width', 'height'])->map(fn (string $side) => (float) Arr::get($estimate, "box.$side"))->implode('×'),
            'heavy_items'  => Arr::get($estimate, 'heavy_items', []),
            'bulky_items'   => Arr::get($estimate, 'bulky_items', []),
            'unknown_items' => Arr::get($estimate, 'unknown_items', []),
            'first_boxes'   => Arr::get($estimate, 'first.boxes'),
        ];
    }

    /**
     * INI-484. The dispatching company's warehouse staff work notes of shops in other companies they cannot open, so the
     * customer and order are shown to them without a link.
     */
    private function opensShopPages(int $shopOrganisationId): bool
    {
        $user = request()->user();

        return $shopOrganisationId === $this->organisation->id
            || !$user instanceof \App\Models\SysAdmin\User
            || $user->isAuthorisedInOrganisation($shopOrganisationId);
    }

    /**
     * @return array{can_set: bool, can_unset: bool, order_keeps_amounts: bool, route: array{name: string, parameters: array<string, int>}}
     */
    private function getCollectionOption(DeliveryNote $deliveryNote): array
    {
        $user    = request()->user();
        $canWork = $user instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeShippedBy($user);

        return [
            'can_set'             => $canWork && !$deliveryNote->collection_address_id && SetDeliveryNoteCollection::refusal($deliveryNote, true) === null,
            'can_unset'           => $canWork && (bool) $deliveryNote->collection_address_id && SetDeliveryNoteCollection::refusal($deliveryNote, false) === null,
            'order_keeps_amounts' => $deliveryNote->type !== DeliveryNoteTypeEnum::ORDER
                || $deliveryNote->orders->contains(fn ($order) => !SetDeliveryNoteCollection::orderFollowsTheNote($order)),
            'route'               => [
                'name'       => 'grp.models.delivery_note.collection.set',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id,
                ],
            ],
        ];
    }

    public function getBoxStats(DeliveryNote $deliveryNote): array
    {
        $estWeight     = ($deliveryNote->estimated_weight ?? 0) / 1000;
        $order         = $deliveryNote->orders->first();
        $pickingTotals = $this->getPickingTotals($deliveryNote);

        $additionalShipmentRoutes = [];
        if ($externalShipmentRoute = $this->getExternalShipmentRoute($deliveryNote)) {
            $additionalShipmentRoutes = [
                'get_external_shipment_route' => $externalShipmentRoute,
            ];
        }

        if (!$additionalShipmentRoutes) {
            $additionalShipmentRoutes = [
                'submit_route' => [
                    'name'       => 'grp.models.delivery_note.shipment.store',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ]
            ];
        }

        $trolleys = $deliveryNote->trolleysInUseForDisplay();
        $pickedBays = [];
        foreach ($deliveryNote->pickedBays as $pickedBay) {
            $pickedBays[] = [
                'id'   => $pickedBay->id,
                'slug' => $pickedBay->slug,
                'name' => $pickedBay->code,
            ];
        }


        $opensShop = $this->opensShopPages($deliveryNote->shop->organisation_id);

        $deliveryAddress = AddressResource::make($deliveryNote->deliveryAddress ?? new Address())->resolve();

        $shipments = $deliveryNote->shipments()->with('shipper')->withSum(['carrierInvoiceLines as carrier_cost' => fn ($query) => $query->where('kind', 'shipment')], 'amount')->get();
        $deliveryNote->setRelation('shipments', $shipments);

        return [
            'state'                        => $deliveryNote->state,
            'state_icon'                   => DeliveryNoteStateEnum::stateIcon()[$deliveryNote->state->value],
            'state_label'                  => $deliveryNote->state->labels()[$deliveryNote->state->value],
            'is_collection'                => (bool)$deliveryNote->collection_address_id,
            'is_shipping_by_external'      => $deliveryNote->is_shipping_by_external,
            'is_replacement'               => $deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT,
            'customer'                     => [
                'id'           => $deliveryNote->customer->id,
                'slug'         => $deliveryNote->customer->slug,
                'reference'    => $deliveryNote->customer->reference,
                'name'         => $deliveryNote->customer->name,
                'contact_name' => $deliveryNote->customer->contact_name,
                'company_name' => $deliveryNote->customer->company_name,
                'email'        => $deliveryNote->customer->email,
                'phone'        => $deliveryNote->customer->phone,
                'address'      => ['id' => $deliveryNote->customer->address_id],
                'route'        => $opensShop ? [
                    'name'       => 'grp.org.shops.show.crm.customers.show',
                    'parameters' => [
                        'organisation' => $deliveryNote->shop->organisation->slug,
                        'shop'         => $deliveryNote->shop->slug,
                        'customer'     => $deliveryNote->customer->slug
                    ]
                ] : null,
            ],
            'customer_client'              => $deliveryNote->customerClient,
            'currency_code'                => $deliveryNote->shop->currency->code,
            'external_shop'                => $deliveryNote->shop->type == ShopTypeEnum::EXTERNAL ? [  // TODO: Artha
                                                                                                       'engine_value'            => $deliveryNote->shop->engine->value,
                                                                                                       'engine_label'            => ShopEngineEnum::from($deliveryNote->shop->engine->value)->label(),
                                                                                                       'external_shipping_label' => $deliveryNote->shop->engine == ShopEngineEnum::FAIRE ? __('Ship with Faire') : __('External shipping')
            ] : null,
            'platform'                     => [
                'name' => $deliveryNote->platform?->name,
                'logo' => $deliveryNote->customerSalesChannel?->platform?->code ? $this->getPlatformLogo($deliveryNote->customerSalesChannel->platform->code) : null,
            ],
            'products'                     => [
                'estimated_weight' => $estWeight,
                'packing_target'   => $this->getPackingTarget($deliveryNote),
                'number_items'     => $deliveryNote->number_items,
                'number_skos'      => $pickingTotals['number_skos'],
                'number_units'     => $pickingTotals['number_units'],
                ...$this->getEstimatedHandlingMinutes($deliveryNote, $pickingTotals['number_skos']),
            ],
            'order'                        => [
                'reference' => $order->reference,
                'route'     => $opensShop ? [
                    'name'       => 'grp.org.shops.show.ordering.orders.show',
                    'parameters' => [
                        'organisation' => $order->organisation->slug,
                        'shop'         => $order->shop->slug,
                        'order'        => $order->slug
                    ]
                ] : null,
            ],
            'address'                      => [
                'delivery' => $deliveryAddress,
                'options'  => [
                ]
            ],
            'delivery_address'             => $deliveryNote->deliveryAddress ? $deliveryAddress : null,
            'delivery_address_update_route' => request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeShippedBy(request()->user()) && $deliveryNote->isDeliveryAddressEditable() ? [
                'method'     => 'patch',
                'name'       => 'grp.models.delivery_note.update_address',
                'parameters' => ['deliveryNote' => $deliveryNote->id],
            ] : null,
            'is_forbidden_delivery'        => $this->isDeliveryForbiddenForShop($deliveryNote->shop, $deliveryNote->deliveryAddress),
            'picker'                       => $deliveryNote->pickerUser,
            'packer'                       => $deliveryNote->packerUser,
            'picked_bays'                  => $pickedBays,
            'packing_bench'                => $deliveryNote->packingBench?->code,
            'print_benches'                => $this->getPrintBenches($deliveryNote),
            'trolleys'                     => $trolleys,
            'parcels'                      => $deliveryNote->parcels,
            'parcel_presets'               => GetParcelPresets::options($deliveryNote->organisation),
            'pallet_types'                 => GetPalletTypes::options($deliveryNote->organisation),
            'box_packing_list'             => $this->getBoxPackingList($deliveryNote),
            'customs_export'               => GetDeliveryNoteCustomsItems::make()->exportProp($deliveryNote, request()->user()),
            'shipments'                    => ShipmentsResource::collection($shipments)->toArray(request()),
            'shipments_routes'             => [
                'can_work' => request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeShippedBy(request()->user()),
                ...$additionalShipmentRoutes,
                'fetch_route' => [
                    'name'       => 'grp.json.delivery_note.shippers.index',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id,
                    ]
                ],

            ],
            'shipper_directive'            => $this->getShipperDirective($deliveryNote),
            'collection_option'            => $this->getCollectionOption($deliveryNote),
            'shop_type'                    => $deliveryNote->shop->type,
            'shipping_fields'              => [
                'company_name' => $deliveryNote->company_name,
                'contact_name' => $deliveryNote->contact_name,
                'phone'        => $deliveryNote->phone,
                'email'        => $deliveryNote->email,
                'address'      => [
                    'delivery' => $deliveryAddress,
                ]
            ],
            'shipping_fields_update_route' => [
                'name'       => 'grp.models.delivery_note.update_shipping_fields_retry_store_shipping',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id,
                    'shipper_id'   => null
                ]
            ],
            'return_dn'                    => ReturnDeliveryNoteResource::collection($deliveryNote->returnedDeliveryNote)
        ];
    }

    /** @return array{current: array|null, options: array, update_route: array} */
    public function getDeliveryNotePackagingProp(DeliveryNote $deliveryNote): array
    {
        $packaging = $this->effectivePackaging($deliveryNote);

        return [
            'current'      => $this->getPackaging($packaging),
            'options'      => $this->getPackagingOptions($deliveryNote, $packaging?->family_code),
            'update_route' => [
                'name'       => 'grp.models.delivery_note.update_packaging',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ],
        ];
    }

    /** @return array{leaflets: array, print_status: array, print_all_route: array} */
    public function getDeliveryNoteInsertsProp(DeliveryNote $deliveryNote): array
    {
        return [
            'leaflets'        => $this->getLeaflets($deliveryNote),
            'print_status'    => $this->getPrintStatus($deliveryNote),
            'print_all_route' => [
                'name'       => 'grp.models.delivery_note.leaflets.print',
                'parameters' => [
                    'deliveryNote' => $deliveryNote->id
                ]
            ],
        ];
    }

    public function getTimeline(DeliveryNote $deliveryNote): array
    {
        $timeline = [];

        foreach (DeliveryNoteStateEnum::cases() as $case) {
            $timestamp = $deliveryNote->{$case->snake().'_at'}
                ? $deliveryNote->{$case->snake().'_at'}
                : null;

            $timestamp = $timestamp ?: null;


            if ($case == DeliveryNoteStateEnum::HANDLING_BLOCKED && !$timestamp) {
                continue;
            }

            if ($case == DeliveryNoteStateEnum::CANCELLED && $deliveryNote->state != DeliveryNoteStateEnum::CANCELLED) {
                continue;
            }

            if ($deliveryNote->type === DeliveryNoteTypeEnum::REPLACEMENT && $case == DeliveryNoteStateEnum::FINALISED) {
                continue;
            }

            $timestamp = match ($case) {
                DeliveryNoteStateEnum::UNASSIGNED => $deliveryNote->created_at,
                default => $timestamp ?: null
            };

            $formatTime = 'PPp';


            $label = match ($case) {
                DeliveryNoteStateEnum::UNASSIGNED => __('Created'),
                default => $case->labels()[$case->value]
            };


            if (
                $deliveryNote->state === DeliveryNoteStateEnum::QUEUED && $case == DeliveryNoteStateEnum::QUEUED || $deliveryNote->state === DeliveryNoteStateEnum::HANDLING && $case == DeliveryNoteStateEnum::HANDLING
            ) {
                $label .= ' ('.$deliveryNote->pickerUser?->contact_name.')';
            }


            $timeline[$case->value] = [
                'label'       => $label,
                'tooltip'     => $case->labels()[$case->value],
                'key'         => $case->value,
                'format_time' => $formatTime,
                'timestamp'   => $timestamp
            ];
        }

        return $timeline;
    }

    public function quickGetPickers(?Organisation $organisation = null): array
    {
        return PickersResource::collection(GetPickerUsers::run($organisation ?? $this->organisation, true))->resolve();
    }

    public function getTariffCodesExportFields(): array
    {
        $definitions = DeliveryNoteTariffCodesExport::fieldDefinitions();

        return array_map(fn ($key) => [
            'key'   => $key,
            'label' => __($definitions[$key]['heading']),
        ], array_keys($definitions));
    }

    public function isEditableInWarehouse(DeliveryNote $deliveryNote, User $user): bool
    {
        return !$deliveryNote->isLockedInAurora() && $deliveryNote->canBeWorkedOnBy($user);
    }

    public function getAuroraNotice(DeliveryNote $deliveryNote): ?string
    {
        return $deliveryNote->isLockedInAurora() ? __('This delivery note belongs to an order submitted in Aurora. Pick, pack and dispatch it in Aurora, not here.') : null;
    }

    public function getReadOnlyNotice(DeliveryNote $deliveryNote, bool $isEditable): ?string
    {
        return !$deliveryNote->isLockedInAurora()
            && !$isEditable
            && !in_array($deliveryNote->state, [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED], true)
            ? __('You can see this delivery note but not pick, pack or dispatch it: that needs a dispatching, fulfilment or returns position in this warehouse.')
            : null;
    }

    /**
     * @return array{text: string, picking_sessions?: array}|null
     */
    public function getWarning(DeliveryNote $deliveryNote): ?array
    {
        $warning = null;

        $deliveryNote->loadMissing('pickingSessions.user');

        if ($deliveryNote->pickingSessions->isNotEmpty()) {
            $pickingSessions = $deliveryNote->pickingSessions->map(function ($pickingSession) use ($deliveryNote) {
                /** @var PickingSession $pickingSession */
                $picker = $pickingSession->user?->contact_name;

                return [
                    'reference' => $picker
                        ? $pickingSession->reference.' ('.$picker.')'
                        : $pickingSession->reference,
                    'route'     => [
                        'name'       => 'grp.org.warehouses.show.dispatching.picking_sessions.show',
                        'parameters' => [
                            'organisation'   => $deliveryNote->organisation->slug,
                            'warehouse'      => $deliveryNote->warehouse->slug,
                            'pickingSession' => $pickingSession->slug,
                        ],
                    ],
                ];
            })->toArray();

            /*
             * Says where the picker is decided rather than only that a session exists: without
             * it, somebody looking for the missing padlock has no way of knowing why it is gone
             * or what to do instead.
             */
            $warning = [
                'text'             => __('Someone is already picking this, so the picker is set on the picking session, not here. To give it to somebody else, open the picking session and change the picker there.'),
                'picking_sessions' => $pickingSessions,
            ];
        }

        if ($deliveryNote->state == DeliveryNoteStateEnum::PACKED && $deliveryNote->is_shipping_by_external && $deliveryNote->shipments->isEmpty()) {
            $warning = [
                'text' => __('Shipped by the sales channel: waiting for customer service to add the carrier label before this can be dispatched.'),
            ];
        }

        return $warning;
    }

    public function htmlResponse(DeliveryNote $deliveryNote, ActionRequest $request): Response
    {
        $isEditable = $this->parent instanceof Warehouse && $this->isEditableInWarehouse($deliveryNote, $request->user());

        $allowAction = $isEditable && $this->canHandleDeliveryNote($deliveryNote);

        $this->allowAction = $allowAction;

        $lockedInAurora = $deliveryNote->isLockedInAurora();

        $model = __('Delivery Note');
        if ($deliveryNote->type == DeliveryNoteTypeEnum::REPLACEMENT) {
            $model = __('Replacement Delivery Note');
        }

        /**
         * A note being picked as part of a session must not be handed to a second person:
         * both would pick it and the stock would move twice. Dropshipping was excluded
         * wholesale in March for this reason, which also blocked the one note in ten that is
         * picked on its own. Keyed on the session itself, those are free again while the
         * dangerous case stays shut. To move a note in a session, change the session's picker.
         */
        $showChangePickerPacker = fn () => $deliveryNote->pickingSessions->isEmpty();

        /** INI-484. The actions take these rules from the company that works the note, so the page reads them there too */
        $warehouseOrganisation = $deliveryNote->isCrossDispatch() ? $deliveryNote->organisation : $this->organisation;

        $allowWaiting = (bool)data_get($warehouseOrganisation->settings, 'orders.allow_waiting', false);

        if ($deliveryNote->state == DeliveryNoteStateEnum::PACKING) {
            $this->tab = DeliveryNoteTabsEnum::PENDING_ITEMS->value;
        }

        /*
         * Dropshipping notes are picked off a picking session rather than one by one, so scanning is
         * kept to the wholesale notes, which is the same line scan to pack already draws.
         */
        $scanToPick = null;
        if (
            (bool)data_get($warehouseOrganisation->settings, 'orders.allow_scan_to_pick', false)
            && $deliveryNote->state == DeliveryNoteStateEnum::HANDLING
            && $isEditable
            && $allowAction
            && $deliveryNote->shop->type !== ShopTypeEnum::DROPSHIPPING
        ) {
            $scanToPick = [
                'scan_route'   => [
                    'name'       => 'grp.json.delivery_note.pick_by_scan',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id,
                    ],
                    'method'     => 'post',
                ],
                'toggle_route' => [
                    'name'       => 'grp.json.delivery_note.set_scan_to_pick',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id,
                    ],
                    'method'     => 'patch',
                ],
                'is_on'        => SetScanToPickDeliveryNote::isScanToPickOn($deliveryNote),
            ];
        }

        /*
         * Both the picking and the packing screens split their items into what is left and what is
         * done, so one pair of counts serves whichever of the two the note is currently on.
         */
        $tabCounts = fn () => match (true) {
            $deliveryNote->state == DeliveryNoteStateEnum::HANDLING => static::pickingCounts($deliveryNote),
            in_array($deliveryNote->state, [DeliveryNoteStateEnum::PACKING, DeliveryNoteStateEnum::PACKED]) => static::packingCounts($deliveryNote),
            default => null,
        };

        $this->hasPickingScanTabs = $scanToPick !== null;

        /*
         * A picker who left this note in scan mode comes back to the list they were working off, not
         * to the full one. Only when the url says nothing, so following a link to another tab, or
         * switching tabs by hand, still lands where it was asked to.
         */
        if ($scanToPick && $scanToPick['is_on'] && !$request->has('tab')) {
            $this->tab = DeliveryNoteTabsEnum::PICKING_TODO_ITEMS->value;
        }

        $hiddenTabs = [];
        if (!in_array($deliveryNote->state, [DeliveryNoteStateEnum::PACKING, DeliveryNoteStateEnum::PACKED])) {
            $hiddenTabs = [DeliveryNoteTabsEnum::DONE_ITEMS, DeliveryNoteTabsEnum::PENDING_ITEMS];
        }

        if (!$this->hasPickingScanTabs) {
            $hiddenTabs[] = DeliveryNoteTabsEnum::PICKING_TODO_ITEMS;
            $hiddenTabs[] = DeliveryNoteTabsEnum::PICKING_DONE_ITEMS;
        }

        $navigation = DeliveryNoteTabsEnum::navigationExcept($deliveryNote, $hiddenTabs);

        /*
         * A tab the note no longer offers still arrives in the url, kept by the link somebody followed
         * or by the tab they were reading before the note moved on, and it would leave them on a table
         * this state never sends any rows for.
         */
        if (!array_key_exists($this->tab, $navigation)) {
            $this->tab = DeliveryNoteTabsEnum::ITEMS->value;
        }

        $allowScanToPack = (bool)data_get($warehouseOrganisation->settings, 'orders.allow_scan_to_pack', false);

        $scanToPack = null;
        if (
            $allowScanToPack
            && $deliveryNote->state == DeliveryNoteStateEnum::PACKING
            && $isEditable
            && $allowAction
            && $deliveryNote->shop->type !== ShopTypeEnum::DROPSHIPPING
        ) {
            $scanToPack = [
                'scan_route' => [
                    'name'       => 'grp.json.delivery_note.pack_by_scan',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id,
                    ],
                    'method'     => 'post',
                ],
            ];
        }

        $props = [
            'title'         => __('Delivery note').' '.$deliveryNote->reference,
            'breadcrumbs'   => fn () => $this->getBreadcrumbs(
                $deliveryNote,
                $request->route()->getName(),
                $request->route()->originalParameters(),
            ),
            'navigation'    => fn () => [
                'previous' => $this->getPrevious($deliveryNote, $request),
                'next'     => $this->getNext($deliveryNote, $request),
            ],
            'staff_task'    => ['model_type' => 'DeliveryNote', 'model_id' => $deliveryNote->id],
            'staff_chat'    => fn () => [
                'context_type' => 'DeliveryNote',
                'context_id'   => $deliveryNote->id,
                'audiences'    => \App\Actions\Chat\Staff\GetStaffAudience::offeredTo(request()->user(), [['key' => 'crm', 'label' => __('Ask CRM')]], $deliveryNote),
                'chats'        => \App\Actions\Chat\Staff\GetStaffAudience::existingChats($deliveryNote),
            ],
            'pageHead'      => fn () => [
                'title'           => $deliveryNote->reference,
                'model'           => $model,
                'icon'            => [
                    'icon'  => 'fal fa-truck',
                    'title' => __('Delivery note')
                ],
                'afterTitle'      => [
                    'label' => $deliveryNote->state->labels()[$deliveryNote->state->value],
                ],
                'actions'         => $lockedInAurora ? [] : $this->getActions($deliveryNote, $request),
                'wrapped_actions' => $lockedInAurora ? [] : $this->wrappedActions($deliveryNote),
            ],
            'warning'       => fn () => $this->getWarning($deliveryNote),
            'aurora_notice' => fn () => $this->getAuroraNotice($deliveryNote),
            'read_only_notice' => fn () => $this->parent instanceof Warehouse ? $this->getReadOnlyNotice($deliveryNote, $isEditable) : null,
            'cross_dispatch_for' => fn () => MoveOrderLinesToOtherWarehouse::crossDispatchFor($deliveryNote),
            'is_editable'   => $isEditable,
            'packaging'     => fn () => $this->getDeliveryNotePackagingProp($deliveryNote),
            'inserts'       => fn () => $this->getDeliveryNoteInsertsProp($deliveryNote),
            'tabs'          => [
                'current'    => $this->tab,
                'navigation' => $navigation
            ],
            'delivery_note' => fn () => DeliveryNoteResource::make($deliveryNote)->toArray(request()),

            'address'             => fn () => [
                'delivery' => AddressResource::make($deliveryNote->deliveryAddress ?? new Address()),
            ],
            'allowActions'        => $allowAction,
            'timelines'           => fn () => $this->getTimeline($deliveryNote),
            'box_stats'           => fn () => $this->getBoxStats($deliveryNote),
            'margin_summary'      => fn () => $this->getMarginSummary($deliveryNote),
            'shop_type'           => $deliveryNote->shop->type,
            'notes'               => fn () => $this->getDeliveryNoteNotes($deliveryNote),
            'quick_pickers'       => fn () => $this->quickGetPickers($warehouseOrganisation),
            'routes'              => fn () => [
                'update'                => [
                    'name'       => 'grp.models.delivery_note.update',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
                'set_queue'             => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.delivery_note.state.in_queue',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->id
                    ]
                ],
                'pickers_list'          => [
                    'name'       => 'grp.json.employees.picker_users',
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug
                    ]
                ],
                'packers_list'          => [
                    'name'       => 'grp.json.employees.packers',
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug
                    ]
                ],
                'exportPdfRoute'        => [
                    'name'       => 'grp.org.accounting.invoices.download',
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug,
                        'invoice'      => $deliveryNote->slug
                    ]
                ],
                'assignSelfTemporarily' => [
                    'name'       => 'grp.org.shops.show.ordering.orders.show.delivery-note.temp-picker',
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug,
                        'shop'         => $deliveryNote->shop->slug,
                        'deliveryNote' => $deliveryNote->slug,
                    ]
                ]
            ],
            'delivery_note_state' => [
                'value' => $deliveryNote->state,
                'label' => $deliveryNote->state->labels()[$deliveryNote->state->value],
            ],
            'shipments_routes'    => fn () => [
                'can_work' => request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeShippedBy(request()->user()),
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
            'warehouse'           => [
                'slug' => $deliveryNote->warehouse->slug,
            ],
            'organisation'        => [
                'slug' => $deliveryNote->organisation->slug,
            ],

            'is_faire_order' => ($deliveryNote->shop->engine == ShopEngineEnum::FAIRE),

            'allow_waiting'               => $allowWaiting,
            'allow_picker_set_not_picked' => static::allowsPickerToSetNotPicked($warehouseOrganisation),
            'can_cancel_items'            => fn () => request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->itemsCanBeCancelledBy(request()->user())
                && $deliveryNote->deliveryNoteItems()->whereRaw('COALESCE(quantity_not_picked, 0) < quantity_required')->count() > 1,
            'showChangePickerPacker'      => $showChangePickerPacker,
            'order_slug'                  => fn () => $deliveryNote->orders->first()?->slug,

            DeliveryNoteTabsEnum::HISTORY->value => $this->tab == DeliveryNoteTabsEnum::HISTORY->value ?
                fn () => HistoryResource::collection(IndexHistory::run($deliveryNote, DeliveryNoteTabsEnum::HISTORY->value))
                : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($deliveryNote, DeliveryNoteTabsEnum::HISTORY->value))),

            DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value => $this->tab == DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value ?
                fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $deliveryNote, prefix: DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value))
                : Inertia::optional(fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $deliveryNote, prefix: DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value))),

            DeliveryNoteTabsEnum::TARIFF_CODES->value => $this->tab == DeliveryNoteTabsEnum::TARIFF_CODES->value ?
                fn () => DeliveryNoteTariffCodeResource::collection(IndexDeliveryNoteTariffCodes::run($deliveryNote, DeliveryNoteTabsEnum::TARIFF_CODES->value))
                : Inertia::optional(fn () => DeliveryNoteTariffCodeResource::collection(IndexDeliveryNoteTariffCodes::run($deliveryNote, DeliveryNoteTabsEnum::TARIFF_CODES->value))),

            'tariff_codes_export' => fn () => [
                'currency_code'    => $deliveryNote->shop->currency->code,
                'locale'           => TariffCode::nameLocaleFor($deliveryNote->organisation->language->code),
                'org_stock_route'  => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show',
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug,
                        'warehouse'    => $deliveryNote->warehouse->slug,
                    ],
                ],
                'fields'         => $this->getTariffCodesExportFields(),
                'download_route' => [
                    'xlsx' => [
                        'name'       => 'grp.models.delivery_note.tariff_codes.export',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id,
                            'type'         => 'xlsx',
                        ],
                    ],
                    'csv'  => [
                        'name'       => 'grp.models.delivery_note.tariff_codes.export',
                        'parameters' => [
                            'deliveryNote' => $deliveryNote->id,
                            'type'         => 'csv',
                        ],
                    ],
                ],
            ],
            'shop'                               => [
                'type' => $deliveryNote->shop?->type?->value,
            ],
            'consumables'                        => fn () => GetDeliveryNoteConsumables::run($deliveryNote),
            'scan_to_pack'                       => $scanToPack,
            'scan_to_pick'                       => $scanToPick,
            'tab_counts'                         => $tabCounts,
            'total_unit_counts'                  => fn () => (float)DB::table('delivery_note_items')
                                                        ->where('delivery_note_items.delivery_note_id', $deliveryNote->id)
                                                        ->sum('delivery_note_items.quantity_required'),
        ];

        $props = array_merge($props, $this->getItems($deliveryNote));

        $inertiaResponse = Inertia::render(
            'Org/Dispatching/DeliveryNote',
            $props
        );

        if ($deliveryNote->state == DeliveryNoteStateEnum::UNASSIGNED || $deliveryNote->state == DeliveryNoteStateEnum::QUEUED) {
            $inertiaResponse->table(IndexDeliveryNoteItemsStateUnassigned::make()->tableStructure(deliveryNote: $deliveryNote, prefix: DeliveryNoteTabsEnum::ITEMS->value));
        } elseif ($deliveryNote->state == DeliveryNoteStateEnum::HANDLING) {
            $inertiaResponse->table(IndexDeliveryNoteItemsStateHandling::make()->tableStructure(prefix: DeliveryNoteTabsEnum::ITEMS->value, deliveryNote: $deliveryNote, isEditable: $isEditable));

            if ($this->hasPickingScanTabs) {
                $inertiaResponse->table(IndexDeliveryNoteItemsStateHandling::make()->tableStructure(prefix: DeliveryNoteTabsEnum::PICKING_TODO_ITEMS->value, deliveryNote: $deliveryNote, isEditable: $isEditable));
                $inertiaResponse->table(IndexDeliveryNoteItemsStateHandling::make()->tableStructure(prefix: DeliveryNoteTabsEnum::PICKING_DONE_ITEMS->value, deliveryNote: $deliveryNote, isEditable: $isEditable));
            }
        } elseif ($deliveryNote->state == DeliveryNoteStateEnum::PACKING || $deliveryNote->state == DeliveryNoteStateEnum::PACKED) {
            $inertiaResponse->table(IndexDeliveryNoteItems::make()->tableStructure($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value, $isEditable));
            $inertiaResponse->table(IndexDeliveryNoteItems::make()->tableStructure($deliveryNote, DeliveryNoteTabsEnum::PENDING_ITEMS->value, $isEditable));
            $inertiaResponse->table(IndexDeliveryNoteItems::make()->tableStructure($deliveryNote, DeliveryNoteTabsEnum::DONE_ITEMS->value, $isEditable));
        } else {
            $inertiaResponse->table(IndexDeliveryNoteItems::make()->tableStructure(parent: $deliveryNote, prefix: DeliveryNoteTabsEnum::ITEMS->value, isEditable: $isEditable));
        }

        $inertiaResponse->table(IndexHistory::make()->tableStructure(DeliveryNoteTabsEnum::HISTORY->value));
        $inertiaResponse->table(IndexDeliveryNoteTariffCodes::make()->tableStructure($deliveryNote, DeliveryNoteTabsEnum::TARIFF_CODES->value));
        $inertiaResponse->table(IndexDispatchedEmailsInOrder::make()->tableStructure(DeliveryNoteTabsEnum::DISPATCHED_EMAILS->value));

        return $inertiaResponse;
    }

    public static function allowsPickerToSetNotPicked(Organisation $organisation): bool
    {
        return !data_get($organisation->settings, 'orders.allow_waiting', false) || data_get($organisation->settings, 'orders.allow_picker_set_not_picked', false);
    }

    public function getItems(DeliveryNote $deliveryNote): array
    {
        if ($deliveryNote->state == DeliveryNoteStateEnum::UNASSIGNED || $deliveryNote->state == DeliveryNoteStateEnum::QUEUED) {
            return [
                DeliveryNoteTabsEnum::ITEMS->value => $this->tab == DeliveryNoteTabsEnum::ITEMS->value ?
                    fn () => DeliveryNoteItemsStateUnassignedResource::collection(IndexDeliveryNoteItemsStateUnassigned::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))
                    : Inertia::optional(fn () => DeliveryNoteItemsStateUnassignedResource::collection(IndexDeliveryNoteItemsStateUnassigned::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))),

            ];
        } elseif ($deliveryNote->state == DeliveryNoteStateEnum::HANDLING) {
            $items = fn () => DeliveryNoteItemsStateHandlingResource::collection(
                IndexDeliveryNoteItemsStateHandling::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value)
            );

            $tabs = [
                DeliveryNoteTabsEnum::ITEMS->value => $this->tab == DeliveryNoteTabsEnum::ITEMS->value ? $items : Inertia::optional($items),
            ];

            if ($this->hasPickingScanTabs) {
                $todo = fn () => DeliveryNoteItemsStateHandlingResource::collection(
                    IndexDeliveryNoteItemsStateHandling::run($deliveryNote, DeliveryNoteTabsEnum::PICKING_TODO_ITEMS->value, isHandled: false)
                );

                $done = fn () => DeliveryNoteItemsStateHandlingResource::collection(
                    IndexDeliveryNoteItemsStateHandling::run($deliveryNote, DeliveryNoteTabsEnum::PICKING_DONE_ITEMS->value, isHandled: true)
                );

                $tabs[DeliveryNoteTabsEnum::PICKING_TODO_ITEMS->value] = $this->tab == DeliveryNoteTabsEnum::PICKING_TODO_ITEMS->value ? $todo : Inertia::optional($todo);
                $tabs[DeliveryNoteTabsEnum::PICKING_DONE_ITEMS->value] = $this->tab == DeliveryNoteTabsEnum::PICKING_DONE_ITEMS->value ? $done : Inertia::optional($done);
            }

            return $tabs;
        } elseif ($deliveryNote->state == DeliveryNoteStateEnum::PACKING || $deliveryNote->state == DeliveryNoteStateEnum::PACKED) {
            return [
                DeliveryNoteTabsEnum::ITEMS->value => $this->tab == DeliveryNoteTabsEnum::ITEMS->value ?
                    fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))
                    : Inertia::optional(fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))),

                DeliveryNoteTabsEnum::PENDING_ITEMS->value => $this->tab == DeliveryNoteTabsEnum::PENDING_ITEMS->value ?
                    fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::PENDING_ITEMS->value, stateFilter: DeliveryNoteItemStateEnum::PACKING))
                    : Inertia::optional(fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::PENDING_ITEMS->value, stateFilter: DeliveryNoteItemStateEnum::PACKING))),

                DeliveryNoteTabsEnum::DONE_ITEMS->value => $this->tab == DeliveryNoteTabsEnum::DONE_ITEMS->value ?
                    fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::DONE_ITEMS->value, stateFilter: DeliveryNoteItemStateEnum::PACKED))
                    : Inertia::optional(fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::DONE_ITEMS->value, stateFilter: DeliveryNoteItemStateEnum::PACKED))),
            ];
        }

        return [
            DeliveryNoteTabsEnum::ITEMS->value => $this->tab == DeliveryNoteTabsEnum::ITEMS->value ?
                fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))
                : Inertia::optional(fn () => DeliveryNoteItemsResource::collection(IndexDeliveryNoteItems::run($deliveryNote, DeliveryNoteTabsEnum::ITEMS->value))),

        ];
    }

    public function getDeliveryNoteNotes(DeliveryNote $deliveryNote): array
    {
        $canWork = request()->user() instanceof \App\Models\SysAdmin\User && $deliveryNote->canBeNotedBy(request()->user());

        return [
            "note_list" => [
                [
                    "label"       => NotesEnum::SHIPPING_LABEL->label(),
                    "note"        => $deliveryNote->shipping_notes ?? '',
                    "information" => __("Note from crm. First 34 char. Will be printed on the shipping label."),
                    "editable"    => $canWork,
                    "field"       => "shipping_notes",
                    ...NotesEnum::SHIPPING_LABEL->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::CUSTOMER->label(),
                    "note"        => $deliveryNote->customer_notes ?? '',
                    "information" => __("This note is from customer in the platform. Not editable."),
                    "editable"    => false,
                    "field"       => "customer_notes",
                    ...NotesEnum::CUSTOMER->boilerPlate()
                ],
                [
                    "label"       => NotesEnum::WAREHOUSE->label(),
                    "note"        => $deliveryNote->private_warehouse_note ?? '',
                    "information" => __("This note is only visible to staff members. You can communicate each other about the order."),
                    "editable"    => $canWork,
                    "field"       => "private_warehouse_note",
                    ...NotesEnum::WAREHOUSE->boilerPlate()
                ]
            ]
        ];
    }

    public function getBreadcrumbs(DeliveryNote $deliveryNote, string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (DeliveryNote $deliveryNote, array $routeParameters, string $suffix, ?string $customRouteIndexLabel = null) {
            return [
                [

                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => $customRouteIndexLabel ?? __('Delivery Note')
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $deliveryNote->reference,
                        ],

                    ],
                    'suffix'         => $suffix

                ],
            ];
        };

        return match ($routeName) {
            'grp.org.warehouses.show.dispatching.delivery_notes.show',
            => array_merge(
                ShowWarehouse::make()->getBreadcrumbs(
                    Arr::only($routeParameters, ['organisation', 'warehouse'])
                ),
                $headCrumb(
                    $deliveryNote,
                    [
                        'index' => [
                            'name'       => 'grp.org.warehouses.show.dispatching.delivery-notes',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'warehouse'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.warehouses.show.dispatching.delivery_notes.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'warehouse', 'deliveryNote'])
                        ]
                    ],
                    $suffix
                ),
            ),
            'grp.org.shops.show.ordering.orders.show.delivery-note',
            => array_merge(
                ShowOrder::make()->getBreadcrumbs(
                    $this->parent,
                    $routeName,
                    $routeParameters
                ),
                $headCrumb(
                    $deliveryNote,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.ordering.orders.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'order'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.ordering.orders.show.delivery-note',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'order', 'deliveryNote'])
                        ]
                    ],
                    $suffix
                ),
            ),
            'grp.org.shops.show.ordering.delivery-notes.show',
            => array_merge(
                ShowShop::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $deliveryNote,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.ordering.delivery-notes.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.ordering.delivery-notes.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'deliveryNote'])
                        ]
                    ],
                    $suffix
                ),
            ),
            'grp.org.shops.show.crm.customers.show.delivery_notes.show',
            => array_merge(
                ShowCustomer::make()->getBreadcrumbs(
                    'grp.org.shops.show.crm.customers.show',
                    $routeParameters
                ),
                $headCrumb(
                    $deliveryNote,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.delivery_notes.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.delivery_notes.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer', 'deliveryNote'])
                        ]
                    ],
                    $suffix
                ),
            ),
            'grp.org.shops.show.crm.customers.show.replacements.show',
            => array_merge(
                ShowCustomer::make()->getBreadcrumbs(
                    'grp.org.shops.show.crm.customers.show',
                    $routeParameters
                ),
                $headCrumb(
                    $deliveryNote,
                    [
                        'index' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.replacements.index',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer'])
                        ],
                        'model' => [
                            'name'       => 'grp.org.shops.show.crm.customers.show.replacements.show',
                            'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer', 'deliveryNote'])
                        ]
                    ],
                    $suffix,
                    __("Replacements")
                ),
            ),
            default => []
        };
    }


    public function getPrevious(DeliveryNote $deliveryNote, ActionRequest $request): ?array
    {
        if ($bucket = $this->dispatchingBucket($request)) {
            $previous = $this->getDeliveryNoteBucketNeighbour($deliveryNote, $request, $bucket, forward: false);
        } else {
            $query    = DeliveryNote::where('reference', '<', $deliveryNote->reference);
            $query    = $this->getNextPrevCommon($query, $deliveryNote, $request);
            $previous = $query->orderBy('reference', 'desc')->first();
        }

        return $this->getNavigation($previous, $request->route()->getName(), $request->route()->originalParameters());
    }

    public function getNext(DeliveryNote $deliveryNote, ActionRequest $request): ?array
    {
        if ($bucket = $this->dispatchingBucket($request)) {
            $next = $this->getDeliveryNoteBucketNeighbour($deliveryNote, $request, $bucket, forward: true);
        } else {
            $query = DeliveryNote::where('reference', '>', $deliveryNote->reference);
            $query = $this->getNextPrevCommon($query, $deliveryNote, $request);
            $next  = $query->orderBy('reference')->first();
        }

        return $this->getNavigation($next, $request->route()->getName(), $request->route()->originalParameters());
    }

    private function dispatchingBucket(ActionRequest $request): ?string
    {
        $bucket = $request->input('bucket');

        return isset($this->deliveryNoteBucketStates()[$bucket]) ? $bucket : null;
    }

    /**
     * Mirrors the bucket filters of IsDeliveryNotesIndex.
     *
     * @return array<string, array<DeliveryNoteStateEnum>>
     */
    private function deliveryNoteBucketStates(): array
    {
        return [
            'inWarehouse'      => array_values(array_filter(
                DeliveryNoteStateEnum::cases(),
                fn ($state) => !in_array($state, [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED])
            )),
            'unassigned'       => [DeliveryNoteStateEnum::UNASSIGNED],
            'queued'           => [DeliveryNoteStateEnum::QUEUED],
            'handling'         => [DeliveryNoteStateEnum::HANDLING],
            'handling_blocked' => [DeliveryNoteStateEnum::HANDLING_BLOCKED],
            'picked'           => [DeliveryNoteStateEnum::PICKED],
            'packed'           => [DeliveryNoteStateEnum::PACKED],
            'packing'          => [DeliveryNoteStateEnum::PACKING],
            'finalised'        => [DeliveryNoteStateEnum::FINALISED],
            'dispatched'       => [DeliveryNoteStateEnum::DISPATCHED],
            'cancelled'        => [DeliveryNoteStateEnum::CANCELLED],
        ];
    }

    private function getDeliveryNoteBucketNeighbour(DeliveryNote $deliveryNote, ActionRequest $request, string $bucket, bool $forward): ?DeliveryNote
    {
        $query = DeliveryNote::query()
            ->where('delivery_notes.warehouse_id', $deliveryNote->warehouse_id)
            ->whereIn('delivery_notes.state', $this->deliveryNoteBucketStates()[$bucket])
            ->whereRelation('shop', 'is_aiku', $deliveryNote->shop->is_aiku);

        if ($shopType = $request->input('bucket_shop_type')) {
            $query->whereRelation('shop', 'type', $this->channelShopType($shopType));
            $this->whereDeliveryNotesPartnership($query, $shopType);
        }

        $sort = $request->input('bucket_sort');

        if (ltrim((string)$sort, '-') == 'customer_name') {
            $query->leftJoin('customers', 'delivery_notes.customer_id', '=', 'customers.id');
        }

        return $this->getBucketNeighbour(
            query: $query,
            model: $deliveryNote,
            sort: $sort,
            sortColumns: [
                'reference'        => 'delivery_notes.reference',
                'date'             => 'delivery_notes.date',
                'number_items'     => 'delivery_notes.number_items',
                'type'             => 'delivery_notes.type',
                'effective_weight' => 'delivery_notes.effective_weight',
                'parcels'          => 'delivery_notes.parcels',
                'customer_name'    => 'customers.name',
            ],
            defaultSort: $this->deliveryNoteDefaultSort($bucket),
            forward: $forward,
            sortValues: [
                'customers.name' => $deliveryNote->customer?->name,
                "NOT (delivery_notes.is_premium_dispatch OR delivery_notes.type = 'replacement')" => !($deliveryNote->is_premium_dispatch || $deliveryNote->type == DeliveryNoteTypeEnum::REPLACEMENT),
            ]
        );
    }

    /**
     * Outside the dispatched bucket the index puts premium dispatch and replacements first, then oldest first,
     * which is the ascending order of (not priority, date).
     *
     * @return array{0: string|array<string>, 1: bool}
     */
    private function deliveryNoteDefaultSort(string $bucket): array
    {
        if ($bucket == 'dispatched') {
            return ['delivery_notes.date', true];
        }

        return [["NOT (delivery_notes.is_premium_dispatch OR delivery_notes.type = 'replacement')", 'delivery_notes.date'], false];
    }

    private function getNextPrevCommon($query, DeliveryNote $deliveryNote, ActionRequest $request)
    {
        if ($request->route()->getName() == 'shops.show.delivery-notes.show') {
            $query->where('delivery_notes.shop_id', $deliveryNote->shop_id);
        } elseif ($request->route()->getName() == 'grp.org.shops.show.ordering.orders.show.delivery-note') {
            $query->leftjoin('delivery_note_order', 'delivery_note_order.delivery_note_id', '=', 'delivery_notes.id');
            $query->where('delivery_note_order.order_id', $this->parent->id);
        } elseif (in_array($request->route()->getName(), [
            'grp.org.shops.show.crm.customers.show.delivery_notes.show',
            'grp.org.shops.show.crm.customers.show.replacements.show'
        ])) {
            $query->where('delivery_notes.customer_id', $this->parent->id);
        } elseif ($this->parent instanceof Customer) {
            $query->where('delivery_notes.customer_id', $this->parent->id);
        } elseif ($this->parent instanceof Order) {
            $query->whereHas('orders', fn ($orders) => $orders->where('orders.id', $this->parent->id));
        } elseif ($this->parent instanceof Warehouse) {
            $query->where('delivery_notes.warehouse_id', $deliveryNote->warehouse_id);
        } elseif ($this->parent instanceof Shop) {
            $query->where('delivery_notes.shop_id', $deliveryNote->shop_id);
        } else {
            $query->where('delivery_notes.organisation_id', $deliveryNote->organisation_id);
        }

        return $query;
    }


    private function getNavigation(?DeliveryNote $deliveryNote, string $routeName, $routeParameters): ?array
    {
        if (!$deliveryNote) {
            return null;
        }

        return match ($routeName) {
            'delivery-notes.show',
            'shops.delivery-notes.show' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->slug
                    ]

                ]
            ],
            'shops.show.delivery-notes.show' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'shop'         => $deliveryNote->shop->slug,
                        'deliveryNote' => $deliveryNote->slug
                    ]

                ]
            ],
            'grp.org.warehouses.show.dispatching.delivery_notes.show' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation' => $deliveryNote->organisation->slug,
                        'warehouse'    => $deliveryNote->warehouse->slug,
                        'deliveryNote' => $deliveryNote->slug
                    ]

                ]
            ],
            'grp.org.shops.show.ordering.delivery-notes.show' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'deliveryNote'])

                ]
            ],
            'grp.org.shops.show.ordering.orders.show.delivery-note' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'order', 'deliveryNote'])

                ]
            ],
            'grp.org.shops.show.crm.customers.show.replacements.show',
            'grp.org.shops.show.crm.customers.show.delivery_notes.show' => [
                'label' => $deliveryNote->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => Arr::only($routeParameters, ['organisation', 'shop', 'customer', 'deliveryNote'])

                ]
            ],
            default => null
        };
    }
}
