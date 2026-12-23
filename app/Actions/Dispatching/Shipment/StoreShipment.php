<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 23 Feb 2023 16:47:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\Shipment;

use Illuminate\Contracts\Cache\Lock;
use App\Enums\Catalogue\Shop\ShopEngineEnum;
use App\Actions\Catalogue\Shop\External\Shopify\UpdateShippingShopifyOrder;
use App\Actions\Catalogue\Shop\External\Wix\UpdateShippingWixOrder;
use App\Actions\Catalogue\PreferredShipping\WithPreferredShipperResolver;
use App\Actions\Catalogue\Shop\External\Faire\UpdateShippingFaireOrder;
use App\Actions\Dispatching\CrossDispatch\ResolveCrossDispatch;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseAndDispatchDeliveryNote;
use App\Actions\Dispatching\DeliveryNote\UpdateState\FinaliseDeliveryNote;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiApcGbShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDpdGbShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDpdSkShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiGlsEsShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiGlsSkShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiItdShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiRoyalMailGbShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiCttEsShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiVigoShipping;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDxShipping;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateShipments;
use App\Actions\OrgAction;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchRefusalEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\SysAdmin\User;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Illuminate\Validation\ValidationException;

class StoreShipment extends OrgAction
{
    use AsAction;
    use WithAttributes;
    use WithPreferredShipperResolver;

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function handle(DeliveryNote|PalletReturn $parent, Shipper $shipper, array $modelData): Shipment
    {
        $lock = self::lockFor($parent);

        if (!$lock->get()) {
            throw ValidationException::withMessages([
                'shipper' => __('A label is already being created for this delivery. Wait a moment and refresh the page.')
            ]);
        }

        try {
            if ($parent instanceof DeliveryNote && DeliveryNote::whereKey($parent->id)->value('state') === DeliveryNoteStateEnum::CANCELLED) {
                throw ValidationException::withMessages(['message' => __('This delivery note has just been cancelled.')]);
            }

            return $this->storeShipment($parent, $shipper, $modelData);
        } finally {
            $lock->release();
        }
    }

    /**
     * Held while a label is being created, and while the order is moved to another warehouse (INI-484): a label asked
     * from the carrier just before the move would otherwise be saved on the cancelled note.
     */
    public static function lockFor(DeliveryNote|PalletReturn $parent): Lock
    {
        return Cache::lock('store_shipment_'.class_basename($parent).'_'.$parent->id, 120);
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    private function storeShipment(DeliveryNote|PalletReturn $parent, Shipper $shipper, array $modelData): Shipment
    {
        $isCrossDispatch = $parent instanceof DeliveryNote && $parent->isCrossDispatch();

        $this->guardShipperServesParent($parent, $shipper);

        if ($parent instanceof DeliveryNote) {
            $this->guardShipmentChangeByStaff($parent, $shipper, $modelData);
            if (!Arr::get($modelData, 'combined_label_url')) {
                $this->guardShipperLock($parent, $shipper);
            }
            $this->guardUnconfirmedShipping($parent, $modelData);
            if (request()->user() && !$shipper->api_shipper && !Arr::get($modelData, 'combined_label_url')) {
                $this->guardFillerTracking($parent, Arr::get($modelData, 'tracking'));
            }
        }

        data_set($modelData, 'group_id', $parent->group_id);
        data_set($modelData, 'organisation_id', $parent->organisation_id);
        data_set($modelData, 'shop_id', $parent->shop_id);
        data_set($modelData, 'trade_as', $shipper->trade_as);

        $modelData = array_merge(
            $modelData,
            [
                'group_id'        => $parent->group_id,
                'organisation_id' => $parent->organisation_id,
                'shop_id'         => $parent->shop_id,
                'customer_id'     => $parent->customer_id,
            ]
        );


        $packetaSenderName = Arr::pull($modelData, 'sender_name');

        if ($shipper->api_shipper) {
            $parcelsAsPacked = $parent->parcels;
            $parent->parcels = DeliveryNote::parcelsWithCarrierWeights($parcelsAsPacked, $parent instanceof DeliveryNote ? $parent->estimated_weight : null);

            try {
                $shipmentData = match ($shipper->api_shipper) {
                    'apc-gb' => CallApiApcGbShipping::run($parent, $shipper),
                    'gls-sk' => CallApiGlsSkShipping::run($parent, $shipper),
                    'gls-es' => CallApiGlsEsShipping::run($parent, $shipper),
                    'packeta-sk' => CallApiPacketaShipping::run($parent, $shipper, $packetaSenderName),
                    'dpd-gb' => CallApiDpdGbShipping::run($parent, $shipper),
                    'dpd-sk' => CallApiDpdSkShipping::run($parent, $shipper),
                    'itd' => CallApiItdShipping::run($parent, $shipper),
                    'ctt-es' => CallApiCttEsShipping::run($parent, $shipper),
                    'royal-mail-gb' => CallApiRoyalMailGbShipping::run($parent, $shipper),
                    'vigo' => CallApiVigoShipping::run($parent, $shipper),
                    'dx' => CallApiDxShipping::run($parent, $shipper),
                    default => [
                        'status'    => 'error',
                        'errorData' => [
                            'message' => 'Unsupported API Shipper '.$shipper->name,
                        ],
                    ]
                };
            } finally {
                $parent->parcels = $parcelsAsPacked;
            }


            if ($shipmentData['status'] == 'success') {
                $modelData = array_merge($modelData, $shipmentData['modelData']);
            } else {
                throw ValidationException::withMessages(
                    $shipmentData['errorData']
                );
            }
        } else {
            data_set($modelData, 'trackings', [
                Arr::get($modelData, 'tracking')
            ]);
            data_set($modelData, 'tracking_urls', []);
        }

        if ($isCrossDispatch) {
            $modelData = $this->withCrossDispatchChargeData($parent, $modelData);
        }

        if ($parent instanceof DeliveryNote && !Arr::has($modelData, 'delivery_type')) {
            $modelData = array_merge($modelData, GetShipmentDeliveryType::run($parent));
        }

        /** @var Shipment $shipment */
        $shipment = $shipper->shipments()->create($modelData);
        $shipment->refresh();
        $parent->shipments()->attach($shipment->id);

        if ($parent instanceof DeliveryNote) {
            DeliveryNoteHydrateShipments::dispatch($parent->id);
            foreach (DB::table('delivery_note_order')->select('order_id')->where('delivery_note_id', $parent->id)->get() as $orderData) {
                OrderHydrateShipments::dispatch($orderData->order_id);
            }
        }
        $faireFeedback = null;
        if ($parent instanceof DeliveryNote) {
            $order = $parent->orders()->first();
            if ($order && $order->shop->type == ShopTypeEnum::EXTERNAL && $order->external_id && !$order->is_shipping_by_external) {
                $faireFeedback = match ($order->shop->engine) {
                    ShopEngineEnum::FAIRE   => UpdateShippingFaireOrder::run($parent),
                    ShopEngineEnum::WIX     => UpdateShippingWixOrder::run($parent),
                    ShopEngineEnum::SHOPIFY => UpdateShippingShopifyOrder::run($parent),
                    default                 => null,
                };
            }
        }

        $shipmentData                   = $shipment->data;
        $shipmentData['faire_feedback'] = $faireFeedback;
        $shipment->update([
            'data' => $shipmentData
        ]);

        if ($parent instanceof DeliveryNote) {
            $parent->refresh();
            $this->dispatchLabelledReplacement($parent);
            $this->finaliseLabelledNoteOfFinalisedOrder($parent);
        }

        return $shipment;
    }

    /**
     * HELP-5203. An order invoiced before its label existed is finalised while FinaliseOrder leaves
     * its note packed, waiting for the label. When the label arrives the note follows the order,
     * as FinaliseOrder does when the label is already there.
     *
     * @throws \Throwable
     */
    private function finaliseLabelledNoteOfFinalisedOrder(DeliveryNote $deliveryNote): void
    {
        if ($deliveryNote->type != DeliveryNoteTypeEnum::ORDER
            || $deliveryNote->state != DeliveryNoteStateEnum::PACKED
            || $deliveryNote->hasUnprintedLeaflets()
            || $deliveryNote->orders()->where('state', '!=', OrderStateEnum::FINALISED)->exists()) {
            return;
        }

        try {
            FinaliseDeliveryNote::make()->action($deliveryNote, true);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @throws \Throwable
     */
    private function dispatchLabelledReplacement(DeliveryNote $deliveryNote): void
    {
        if ($deliveryNote->type != DeliveryNoteTypeEnum::REPLACEMENT
            || $deliveryNote->state != DeliveryNoteStateEnum::PACKED
            || $deliveryNote->hasUnprintedLeaflets()) {
            return;
        }

        FinaliseAndDispatchDeliveryNote::make()->action($deliveryNote);
    }

    /**
     * INI-484. Checked for every flow, staff or system: nothing may put another company's label on these goods.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardCrossDispatch(DeliveryNote $deliveryNote, Shipper $shipper): void
    {
        $reasons = ResolveCrossDispatch::make()->shipmentRefusals($deliveryNote, $shipper);

        if (!$reasons) {
            return;
        }

        $home = __('Cancel the delivery note so the order ships from its own warehouse.');

        throw ValidationException::withMessages([
            'shipper' => implode(' ', array_map(fn (CrossDispatchRefusalEnum $reason) => match ($reason) {
                CrossDispatchRefusalEnum::SHIPPER_OF_ANOTHER_COMPANY => __('This delivery note is dispatched from the warehouse of :organisation. Choose one of its shippers.', ['organisation' => $deliveryNote->organisation->name]),
                CrossDispatchRefusalEnum::LOCKED_SHIPPER             => __('The customer chose a shipper for this order, and it cannot be used from another company\'s warehouse.').' '.$home,
                CrossDispatchRefusalEnum::WAREHOUSE_WITHOUT_ADDRESS  => __('The warehouse :warehouse has no address, so the label has no sender. Add the address in the warehouse settings.', ['warehouse' => $deliveryNote->warehouse?->name]),
                CrossDispatchRefusalEnum::CUSTOMS_CROSSING           => __('This parcel would cross the customs border from the warehouse of :organisation, which is not allowed between the two companies.', ['organisation' => $deliveryNote->organisation->name]).' '.$home,
                CrossDispatchRefusalEnum::CASH_ON_DELIVERY           => __('A cash on delivery order cannot be shipped from another company\'s warehouse.').' '.$home,
                CrossDispatchRefusalEnum::COLLECTION                 => __('An order for collection cannot be shipped from another company\'s warehouse.').' '.$home,
                default                                              => __('A TikTok order cannot be shipped from another company\'s warehouse.').' '.$home,
            }, $reasons)),
        ]);
    }

    /**
     * INI-484. What the charge between the two companies reads later: the parcels shipped, and the currency of a cost
     * typed by the dispatching warehouse. A manual shipper counts no parcels, so the packed parcels of the note stand in.
     */
    private function withCrossDispatchChargeData(DeliveryNote $deliveryNote, array $modelData): array
    {
        if (!Arr::get($modelData, 'number_parcels')) {
            data_set($modelData, 'number_parcels', max(1, count($deliveryNote->parcels ?? [])));
        }

        data_set($modelData, 'data.cross_dispatch', [
            'cost_currency' => $deliveryNote->organisation->currency->code,
            'cost_source'   => filled(Arr::get($modelData, 'cost')) ? 'typed' : 'missing',
        ]);

        return $modelData;
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardShipperServesParent(DeliveryNote|PalletReturn $parent, Shipper $shipper): void
    {
        $shopType = $parent instanceof PalletReturn ? ShopTypeEnum::FULFILMENT : $parent->shop?->type;
        if (!$shipper->servesShopType($shopType)) {
            throw ValidationException::withMessages([
                'shipper' => __(':shipper is not used for :shop_type shops.', ['shipper' => $shipper->name, 'shop_type' => ShopTypeEnum::labels()[$shopType?->value] ?? ''])
            ]);
        }

        if ($parent instanceof PalletReturn) {
            return;
        }

        if ($parent->isCrossDispatch()) {
            $this->guardCrossDispatch($parent, $shipper);
        }

        $order = $parent->orders->first();
        if ($order?->is_shipper_locked && $order->shipper_id && $order->shipper_id != $shipper->id) {
            throw ValidationException::withMessages([
                'shipper' => __('The customer chose a shipper for this order. Contact customer services to change it.')
            ]);
        }
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardSupervisorOnlyShipper(DeliveryNote $deliveryNote, Shipper $shipper, User $user): void
    {
        if ($shipper->isSupervisorOnly() && !$user->authTo([
            "supervisor-dispatching.$deliveryNote->warehouse_id",
            "org-admin.$deliveryNote->organisation_id",
        ])) {
            throw ValidationException::withMessages([
                'shipper' => __('Only a dispatch supervisor can use :shipper.', ['shipper' => $shipper->name])
            ]);
        }
    }

    /**
     * HELP-5383. The carrier of a dispatched note is corrected under the same rules as when it is chosen.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function guardCorrectedShipper(DeliveryNote $deliveryNote, Shipper $shipper, User $user): void
    {
        $this->guardShipperServesParent($deliveryNote, $shipper);
        $this->guardSupervisorOnlyShipper($deliveryNote, $shipper, $user);
        $this->guardShipperLock($deliveryNote, $shipper);
    }

    /**
     * HELP-5383. The customer reads what is typed here in the dispatch email and in their account. Words are allowed
     * ("SK Trailer", "Number to follow"), as our own transport and pallet carriers may have no number.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function guardFillerTracking(DeliveryNote $deliveryNote, ?string $tracking): void
    {
        $characters = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $tracking));

        if (mb_strlen($characters) < 4 || $characters === 'none' || str_starts_with('1234567890', $characters) || preg_match('/^(.)\1*$/u', $characters)) {
            throw ValidationException::withMessages([
                'tracking_number' => $deliveryNote->canTrackingFollow()
                    ? __('The customer sees this, so enter the real tracking number. If the carrier has not given it yet, write "Number to follow" and correct it after dispatch.')
                    : __('The customer sees this, so enter the real tracking number.')
            ]);
        }
    }

    /**
     * The lock only ever lived in the UI, so both the block and the trail belong
     * here: this is the one place an override cannot be faked by the client.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardShipperLock(DeliveryNote $deliveryNote, Shipper $shipper): void
    {
        $directive = $this->getShipperChoiceDirective($deliveryNote);

        if (!$directive['locked_shipper_id'] || $directive['locked_shipper_id'] == $shipper->id) {
            return;
        }

        $user = request()->user();

        // No user means a system flow (console, queue, external sync), which the lock does not police
        if ($user && !$deliveryNote->canOverrideShipperRuleBy($user)) {
            throw ValidationException::withMessages([
                'shipper' => __('This shipper is locked by the shipping rules. Ask a dispatch supervisor to change it.')
            ]);
        }

        $lockedShipper = Shipper::find($directive['locked_shipper_id']);

        $deliveryNote->auditEvent     = 'shipper_lock_override';
        $deliveryNote->isCustomEvent  = true;
        $deliveryNote->auditCustomOld = [
            'shipper'      => $lockedShipper?->name,
            'shipper_id'   => $directive['locked_shipper_id'],
            'locked_by'    => $directive['locked_by'],
            'locked_scope' => $directive['locked_scope'],
        ];
        $deliveryNote->auditCustomNew = [
            'shipper'    => $shipper->name,
            'shipper_id' => $shipper->id,
        ];

        Event::dispatch(new AuditCustom($deliveryNote));
    }

    /**
     * PRE-73. Staff only; system flows (Aurora fetch, Faire, TikTok) record labels as they come.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardShipmentChangeByStaff(DeliveryNote $deliveryNote, Shipper $shipper, array $modelData): void
    {
        $user = request()->user();
        if (!$user) {
            return;
        }

        if ($deliveryNote->areShipmentsLocked()) {
            throw ValidationException::withMessages([
                'shipper' => __('This delivery note is already dispatched, so its shipment cannot change. Ask a dispatch supervisor to undispatch it first.')
            ]);
        }

        $this->guardSupervisorOnlyShipper($deliveryNote, $shipper, $user);

        $channel = $this->trackingChannel($deliveryNote);
        if ($channel && !$shipper->api_shipper && blank(Arr::get($modelData, 'tracking'))) {
            throw ValidationException::withMessages([
                'tracking_number' => __('This order is from the customer\'s :channel store, which receives the tracking at dispatch. Enter the tracking number.', ['channel' => $channel])
            ]);
        }
    }

    /**
     * A label the platform already bought (Faire, TikTok) arrives with its url and costs us
     * nothing, and system flows (Aurora fetch) record labels made elsewhere.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function guardUnconfirmedShipping(DeliveryNote $deliveryNote, array $modelData): void
    {
        if (!request()->user() || Arr::get($modelData, 'combined_label_url')) {
            return;
        }

        $order = $this->findOrderWithUnconfirmedShipping($deliveryNote);

        if ($order) {
            throw ValidationException::withMessages([
                'shipper' => __('The shipping cost of order :order is to be confirmed. Ask customer services to agree it with the customer and enter it on the order before creating the label.', ['order' => $order->reference])
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'reference'          => ['sometimes', 'max:1000', 'string'],
            'tracking'           => ['sometimes', 'max:1000', 'string'],
            'combined_label_url' => ['sometimes', 'nullable', 'max:1000', 'string'],
            'cost'               => ['sometimes', 'nullable', 'numeric'],
        ];
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function action(DeliveryNote|PalletReturn $parent, Shipper $shipper, array $modelData): Shipment
    {
        $this->initialisation($parent->organisation, $modelData);

        return $this->handle($parent, $shipper, $this->validatedData);
    }
}
