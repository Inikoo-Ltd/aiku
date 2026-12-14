<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dispatching;

use App\Models\Dispatching\CarrierInvoiceLine;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CarrierInvoiceLine
 */
class CarrierInvoiceLinesResource extends JsonResource
{
    public function toArray($request): array
    {
        $deliveryNoteId = $this->getAttribute('delivery_note_id');

        return [
            'id'                      => $this->id,
            'kind'                    => $this->kind,
            'expedition'              => $this->expedition,
            'albaran'                 => $this->albaran,
            'department'              => $this->department,
            'sent_on'                 => $this->sent_on?->toDateString(),
            'parcels'                 => $this->parcels,
            'kg'                      => $this->kg,
            'amount'                  => $this->amount,
            'matched_by'              => $this->matched_by,
            'delivery_note_reference' => $this->getAttribute('delivery_note_reference'),
            'delivery_note_url'       => $deliveryNoteId ? route('grp.majordomo.redirect_delivery_notes', $deliveryNoteId) : null,
        ];
    }
}
