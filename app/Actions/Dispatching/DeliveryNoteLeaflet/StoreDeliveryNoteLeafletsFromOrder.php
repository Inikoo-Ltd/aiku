<?php

/*
 * Author: Andi Ferdiawan
 * Created: Mon, 14 Jul 2026 10:00:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Dispatching\DeliveryNoteLeaflet;

use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum;
use App\Models\Billables\Leaflet;
use App\Models\Billables\ModelHasLeaflet;
use App\Actions\Ordering\Order\GetOrderInsertFile;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteLeaflet;
use App\Models\Ordering\Order;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreDeliveryNoteLeafletsFromOrder
{
    use AsAction;

    public function handle(DeliveryNote $deliveryNote, Order $order): void
    {
        foreach ($this->leafletsForOrder($order) as $modelData) {
            $this->createLeaflet($deliveryNote, $modelData);
        }
    }

    /**
     * What the parcel of this order carries: one row per ticked insert with the file to print,
     * plus the personalised message, which is printed from the order's text, not from a file.
     *
     * @return array<int, array{type: LeafletTypeEnum, name: string, model_has_leaflet_id?: int|null, media_id?: int|null, message?: string}>
     */
    public function leafletsForOrder(Order $order): array
    {
        if (!$order->shop?->hasPackagingAndInserts()) {
            return [];
        }

        $familyCode = $order->packaging?->family_code;
        $leaflets   = [];

        foreach ($order->insert_types ?? [] as $leafletId) {
            $leaflet = Leaflet::find($leafletId);
            if (!$leaflet || $leaflet->type === LeafletTypeEnum::PERSONALISED_MESSAGE) {
                continue;
            }

            $modelHasLeaflet = GetOrderInsertFile::run($order, (int) $leafletId)
                ?? $this->findCustomerLeaflet($order, (int) $leafletId, $familyCode);

            $leaflets[] = [
                'model_has_leaflet_id' => $modelHasLeaflet?->id,
                'type'                 => $leaflet->type,
                'name'                 => $leaflet->name,
                'media_id'             => $modelHasLeaflet?->media_id,
            ];
        }

        if (filled($order->personalised_message) && $order->shop->offersPersonalisedMessage()) {
            $leaflets[] = [
                'type'    => LeafletTypeEnum::PERSONALISED_MESSAGE,
                'name'    => __('Personalised Message'),
                'message' => $order->personalised_message,
            ];
        }

        return $leaflets;
    }

    private function findCustomerLeaflet(Order $order, int $leafletId, ?string $familyCode): ?ModelHasLeaflet
    {
        $query = ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $order->customer_id)
            ->where('shop_id', $order->shop_id)
            ->where('leaflet_id', $leafletId)
            ->whereNotNull('packaging_id')
            ->when($familyCode, fn ($q) => $q->whereHas('packaging', fn ($p) => $p->where('family_code', $familyCode)));

        return $query->orderBy('id')->first();
    }

    public function createLeaflet(DeliveryNote $deliveryNote, array $modelData): DeliveryNoteLeaflet
    {
        return DeliveryNoteLeaflet::create(array_merge(
            [
                'group_id'         => $deliveryNote->group_id,
                'organisation_id'  => $deliveryNote->organisation_id,
                'shop_id'          => $deliveryNote->shop_id,
                'delivery_note_id' => $deliveryNote->id,
                'copies'           => 1,
                'state'            => DeliveryNoteLeafletStateEnum::PENDING_PRINT,
            ],
            $modelData
        ));
    }
}
