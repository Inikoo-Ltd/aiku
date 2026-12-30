<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\DeliveryNoteLeaflet;

use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteLeaflet;
use App\Models\Ordering\Order;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;

class SyncDeliveryNoteLeafletsFromOrder
{
    use AsObject;

    public const array OPEN_STATES = [
        DeliveryNoteStateEnum::UNASSIGNED,
        DeliveryNoteStateEnum::QUEUED,
        DeliveryNoteStateEnum::HANDLING,
        DeliveryNoteStateEnum::HANDLING_BLOCKED,
        DeliveryNoteStateEnum::PICKED,
        DeliveryNoteStateEnum::PACKING,
    ];

    /**
     * A delivery note copies the inserts when it is made, so a flyer the customer sends later only
     * reaches the parcel through this. Inserts still waiting to be printed are rebuilt from the
     * order; one already printed stays, and changing it is refused.
     */
    public function handle(Order $order): void
    {
        $leafletsForOrder = StoreDeliveryNoteLeafletsFromOrder::make()->leafletsForOrder($order);

        /** @var DeliveryNote $deliveryNote */
        foreach ($order->deliveryNotes()->where('type', DeliveryNoteTypeEnum::ORDER)->whereIn('state', self::OPEN_STATES)->get() as $deliveryNote) {
            $this->syncDeliveryNote($deliveryNote, $leafletsForOrder);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $leafletsForOrder
     */
    private function syncDeliveryNote(DeliveryNote $deliveryNote, array $leafletsForOrder): void
    {
        $leaflets = DeliveryNoteLeaflet::where('delivery_note_id', $deliveryNote->id)->get();
        $printed  = $leaflets->where('state', '!=', DeliveryNoteLeafletStateEnum::PENDING_PRINT);

        $wanted = collect($leafletsForOrder)->keyBy(fn (array $modelData) => $this->key($modelData));

        foreach ($printed as $printedLeaflet) {
            $key = $this->key($printedLeaflet->toArray());
            if (!$wanted->has($key)) {
                throw ValidationException::withMessages([
                    'leaflet_ids' => __(':name is already printed for delivery note :reference, it can no longer be changed.', [
                        'name'      => $printedLeaflet->name,
                        'reference' => $deliveryNote->reference,
                    ]),
                ]);
            }
            $wanted->forget($key);
        }

        DeliveryNoteLeaflet::whereIn('id', $leaflets->where('state', DeliveryNoteLeafletStateEnum::PENDING_PRINT)->pluck('id'))->delete();

        foreach ($wanted as $modelData) {
            StoreDeliveryNoteLeafletsFromOrder::make()->createLeaflet($deliveryNote, $modelData);
        }
    }

    /**
     * The box of the parcel changed to another type, and a customer can have a file for each. An
     * insert whose file is another one now gets it, and goes back to waiting to be printed when
     * the file of the old box was already printed. Never refused: the parcel needs its new box.
     */
    public function switchFilesToBoxOfOrder(DeliveryNote $deliveryNote, Order $order): void
    {
        foreach (StoreDeliveryNoteLeafletsFromOrder::make()->leafletsForOrder($order) as $modelData) {
            if (!Arr::get($modelData, 'media_id')) {
                continue;
            }

            DeliveryNoteLeaflet::where('delivery_note_id', $deliveryNote->id)
                ->where('type', $modelData['type'])
                ->where('name', $modelData['name'])
                ->where('state', '!=', DeliveryNoteLeafletStateEnum::INCLUDED)
                ->where(fn ($query) => $query->whereNull('media_id')->orWhere('media_id', '!=', $modelData['media_id']))
                ->update([
                    'media_id'             => $modelData['media_id'],
                    'model_has_leaflet_id' => $modelData['model_has_leaflet_id'],
                    'state'                => DeliveryNoteLeafletStateEnum::PENDING_PRINT,
                    'printed_at'           => null,
                    'printed_by_user_id'   => null,
                ]);
        }
    }

    /**
     * @param array<string, mixed> $modelData
     */
    private function key(array $modelData): string
    {
        $type = Arr::get($modelData, 'type');
        $type = $type instanceof \BackedEnum ? $type->value : $type;

        return implode('|', [
            $type,
            $type === LeafletTypeEnum::PERSONALISED_MESSAGE->value ? null : Arr::get($modelData, 'name'),
            Arr::get($modelData, 'media_id'),
            Arr::get($modelData, 'message'),
        ]);
    }
}
