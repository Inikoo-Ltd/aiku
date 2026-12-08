<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Enums\Dispatching\CrossDispatch\CrossDispatchChargeStateEnum;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\CrossDispatchCredit;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\GoodsIn\ReturnDeliveryNoteItem;
use Lorisleiva\Actions\Concerns\AsObject;

class StoreCrossDispatchCredit
{
    use AsObject;

    /**
     * INI-487. Goods of a cross dispatched note that came back on the shelves of the dispatching company are credited to
     * the ordering company at the unit cost frozen on the note's charge. Damaged and not returned goods, the dispatch
     * fee and the shipping stay charged, and a line never credits more than was charged less what earlier returns of
     * the note credited. One credit per finished return note: written when the return is finished, or when the charge
     * is costed if that comes later. A return received in another company's warehouse, or of a note with no open costed
     * charge, credits nothing.
     */
    public function handle(ReturnDeliveryNote $returnDeliveryNote): ?CrossDispatchCredit
    {
        $charge = CrossDispatchCharge::where('delivery_note_id', $returnDeliveryNote->delivery_note_id)
            ->where('organisation_id', $returnDeliveryNote->organisation_id)
            ->where('state', CrossDispatchChargeStateEnum::OPEN)
            ->whereNotNull('costed_at')
            ->lockForUpdate()
            ->first();
        if (!$charge || $returnDeliveryNote->state !== ReturnDeliveryNoteStateEnum::DONE) {
            return null;
        }

        $existing = CrossDispatchCredit::where('return_delivery_note_id', $returnDeliveryNote->id)->first();
        if ($existing) {
            return $existing;
        }

        $alreadyCredited = CrossDispatchCredit::where('cross_dispatch_charge_id', $charge->id)->get()
            ->flatMap(fn (CrossDispatchCredit $credit) => $credit->lines)
            ->groupBy('delivery_note_item_id')
            ->map(fn ($lines) => $lines->sum('quantity'));

        $unitCosts = collect($charge->lines)->keyBy('delivery_note_item_id');
        $lines     = $returnDeliveryNote->returnDeliveryNoteItem()->get()
            ->groupBy('delivery_note_items_id')
            ->map(fn ($items) => $items->sum(fn (ReturnDeliveryNoteItem $item) => (float) $item->total_item_returned))
            ->filter(fn (float $returned, int $deliveryNoteItemId) => $returned > 0 && $unitCosts->has($deliveryNoteItemId))
            ->map(function (float $returned, int $deliveryNoteItemId) use ($unitCosts, $alreadyCredited) {
                $line     = $unitCosts->get($deliveryNoteItemId);
                $quantity = min($returned, (float) $line['quantity'] - (float) $alreadyCredited->get($deliveryNoteItemId, 0));

                return [
                    'delivery_note_item_id' => $deliveryNoteItemId,
                    'org_stock_id'          => $line['org_stock_id'],
                    'quantity'              => $quantity,
                    'unit_cost'             => (float) $line['unit_cost'],
                    'amount'                => round((float) $line['unit_cost'] * $quantity, 2),
                ];
            })
            ->filter(fn (array $line) => $line['quantity'] > 0)
            ->values();

        if ($lines->isEmpty()) {
            return null;
        }

        return CrossDispatchCredit::create([
            'return_delivery_note_id'  => $returnDeliveryNote->id,
            'group_id'                 => $charge->group_id,
            'organisation_id'          => $charge->organisation_id,
            'ordering_organisation_id' => $charge->ordering_organisation_id,
            'org_partner_id'           => $charge->org_partner_id,
            'cross_dispatch_charge_id' => $charge->id,
            'delivery_note_id'         => $charge->delivery_note_id,
            'order_id'                 => $charge->order_id,
            'shop_id'                  => $charge->shop_id,
            'credited_at'              => now(),
            'currency_id'              => $charge->currency_id,
            'goods_amount'             => round($lines->sum('amount'), 2),
            'lines'                    => $lines->all(),
        ]);
    }

    /**
     * The finished returns of a note whose charge was costed only after they were done.
     */
    public function forCharge(CrossDispatchCharge $charge): void
    {
        ReturnDeliveryNote::where('delivery_note_id', $charge->delivery_note_id)
            ->where('state', ReturnDeliveryNoteStateEnum::DONE)
            ->whereNotIn('id', CrossDispatchCredit::select('return_delivery_note_id'))
            ->orderBy('id')
            ->each(fn (ReturnDeliveryNote $returnDeliveryNote) => $this->handle($returnDeliveryNote));
    }
}
