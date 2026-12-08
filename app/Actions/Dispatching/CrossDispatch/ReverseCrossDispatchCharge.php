<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Enums\Dispatching\CrossDispatch\CrossDispatchChargeStateEnum;
use App\Models\Accounting\Invoice;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\CrossDispatchCredit;
use App\Models\Dispatching\DeliveryNote;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;

class ReverseCrossDispatchCharge
{
    use AsObject;

    /**
     * INI-484 C1. Undoing the dispatch of a note, from the note or from the order page, reverses its open charge, so a
     * second dispatch brings it back instead of charging twice. Goods returned later are not a reversal: the charge
     * keeps each line's unit cost, so a return is credited from it.
     */
    public function handle(DeliveryNote $deliveryNote): void
    {
        self::refuseIfInvoiced($deliveryNote);

        $charges = CrossDispatchCharge::where('delivery_note_id', $deliveryNote->id)
            ->where('state', CrossDispatchChargeStateEnum::OPEN)
            ->lockForUpdate()
            ->get();

        foreach ($charges as $charge) {
            CrossDispatchCredit::where('cross_dispatch_charge_id', $charge->id)->whereNull('invoice_id')->delete();
            $charge->update(['state' => CrossDispatchChargeStateEnum::REVERSED, 'reversed_at' => now()]);
        }
    }

    /**
     * INI-487. Once the other company has been invoiced for a note, its dispatch stays: undoing it would leave an
     * invoice line for goods that never left. Called before anything is changed, from both ways of undoing a dispatch.
     *
     * @throws ValidationException
     */
    public static function refuseIfInvoiced(DeliveryNote ...$deliveryNotes): void
    {
        $deliveryNoteIds = array_values(array_map(fn (DeliveryNote $deliveryNote) => $deliveryNote->id, $deliveryNotes));
        if (!$deliveryNoteIds) {
            return;
        }

        $chargeInvoiceIds = CrossDispatchCharge::whereIn('delivery_note_id', $deliveryNoteIds)->lockForUpdate()->pluck('invoice_id')->filter();
        $creditInvoiceIds = CrossDispatchCredit::whereIn('delivery_note_id', $deliveryNoteIds)->lockForUpdate()->pluck('invoice_id')->filter();
        $invoiceId        = $chargeInvoiceIds->merge($creditInvoiceIds)->first();

        if ($invoiceId) {
            throw ValidationException::withMessages([
                'message' => __('This delivery note was shipped for another company, which has been invoiced for it on :reference, so its dispatch cannot be undone.', ['reference' => Invoice::withTrashed()->whereKey($invoiceId)->value('reference')]),
            ]);
        }
    }
}
