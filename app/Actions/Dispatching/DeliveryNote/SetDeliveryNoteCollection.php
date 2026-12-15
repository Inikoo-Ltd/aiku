<?php

/*
 * Author: Andi Ferdiawan
 * Created: Tue, 15 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNote;

use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\Ordering\Order\UpdateOrder;
use App\Actions\OrgAction;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Ordering\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class SetDeliveryNoteCollection extends OrgAction
{
    use WithDeliveryNoteShipmentAuthorisation;

    /**
     * HELP-5271. The warehouse marks a note as collected by the customer instead of adding a shipment.
     * An order not invoiced yet follows the note, so its shipping, collection charge and tax are recalculated;
     * an invoiced order keeps its amounts and only the note changes.
     *
     * @throws \Throwable
     */
    public function handle(DeliveryNote $deliveryNote, bool $forCollection): DeliveryNote
    {
        $this->guard($deliveryNote, $forCollection);

        $collectionAddressId = $forCollection ? $deliveryNote->shop->collection_address_id : null;

        DB::transaction(function () use ($deliveryNote, $collectionAddressId) {
            if ($deliveryNote->type === DeliveryNoteTypeEnum::ORDER) {
                foreach ($deliveryNote->orders()->get() as $order) {
                    if (self::orderFollowsTheNote($order)) {
                        UpdateOrder::make()->action($order, ['collection_address_id' => $collectionAddressId]);
                    }
                }
            }

            UpdateDeliveryNote::make()->action($deliveryNote->refresh(), ['collection_address_id' => $collectionAddressId]);
            DeliveryNoteHydrateShipments::run($deliveryNote->id);
        });

        return $deliveryNote->refresh();
    }

    public static function orderFollowsTheNote(Order $order): bool
    {
        return !in_array($order->state, [OrderStateEnum::FINALISED, OrderStateEnum::DISPATCHED, OrderStateEnum::CANCELLED], true)
            && !$order->invoices()->exists();
    }

    public static function refusal(DeliveryNote $deliveryNote, bool $forCollection): ?string
    {
        if (in_array($deliveryNote->state, [DeliveryNoteStateEnum::DISPATCHED, DeliveryNoteStateEnum::CANCELLED], true)) {
            return __('A dispatched or cancelled delivery note can no longer change between collection and shipping.');
        }

        if (!$forCollection) {
            return null;
        }

        if ($deliveryNote->shop->type === ShopTypeEnum::EXTERNAL) {
            return __('Orders from an external channel cannot be set for collection.');
        }

        if (!$deliveryNote->shop->collection_address_id) {
            return __('This shop has no collection address. Add one in the shop settings first.');
        }

        if ($deliveryNote->shipments()->exists()) {
            return __('This delivery note already has a shipment. Delete it before setting the note for collection.');
        }

        return null;
    }

    private function guard(DeliveryNote $deliveryNote, bool $forCollection): void
    {
        $refusal = self::refusal($deliveryNote, $forCollection);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['collection' => $refusal]);
        }
    }

    public function rules(): array
    {
        return [
            'for_collection' => ['required', 'boolean'],
        ];
    }

    /**
     * @throws \Throwable
     */
    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): DeliveryNote
    {
        $this->initialisationFromShop($deliveryNote->shop, $request);

        return $this->handle($deliveryNote, (bool) $this->validatedData['for_collection']);
    }

    /**
     * @throws \Throwable
     */
    public function action(DeliveryNote $deliveryNote, bool $forCollection): DeliveryNote
    {
        $this->asAction = true;
        $this->initialisationFromShop($deliveryNote->shop, ['for_collection' => $forCollection]);

        return $this->handle($deliveryNote, $forCollection);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, is_collection: bool}
     */
    public function jsonResponse(DeliveryNote $deliveryNote): array
    {
        return [
            'id'            => $deliveryNote->id,
            'is_collection' => (bool) $deliveryNote->collection_address_id,
        ];
    }
}
