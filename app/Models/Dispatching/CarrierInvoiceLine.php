<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\Accounting\ReceivedEInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * INI-737. One line of a carrier's invoice detail: what the carrier billed (or paid back) for one expedition, and the
 * shipment it was matched to. Kept apart from shipments.cost, which is typed by the warehouse and charged on.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int|null $received_e_invoice_id
 * @property string $carrier
 * @property string $invoice_number
 * @property string $kind
 * @property int $position
 * @property string|null $agency
 * @property string $expedition
 * @property string|null $albaran
 * @property string|null $department
 * @property \Illuminate\Support\Carbon|null $sent_on
 * @property int|null $parcels
 * @property string|null $kg
 * @property string $amount
 * @property int|null $shipment_id
 * @property string|null $matched_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read ReceivedEInvoice|null $receivedEInvoice
 * @property-read Shipment|null $shipment
 */
class CarrierInvoiceLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sent_on' => 'date',
            'amount'  => 'decimal:2',
            'kg'      => 'decimal:1',
        ];
    }

    public function receivedEInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedEInvoice::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
