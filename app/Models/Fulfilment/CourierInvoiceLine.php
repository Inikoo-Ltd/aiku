<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Fulfilment;

use App\Enums\Fulfilment\CourierInvoiceLine\CourierInvoiceLineStateEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One consignment, extra charge or fee of a courier invoice. cost and fuel are what the courier charged us and stay
 * here: the customer only ever sees recharge_amount.
 *
 * @property int $id
 * @property int $courier_invoice_id
 * @property int $fulfilment_id
 * @property int $position
 * @property string $kind
 * @property string|null $consignment
 * @property string|null $description
 * @property \Illuminate\Support\Carbon|null $sent_on
 * @property string|null $your_ref
 * @property string|null $references_consignment
 * @property string $cost
 * @property string $fuel
 * @property string|null $recharge_amount
 * @property int|null $fulfilment_customer_id
 * @property int|null $pallet_return_id
 * @property CourierInvoiceLineStateEnum $state
 * @property string|null $review_reason
 * @property int|null $fulfilment_transaction_id
 * @property-read CourierInvoice $courierInvoice
 * @property-read FulfilmentCustomer|null $fulfilmentCustomer
 * @property-read PalletReturn|null $palletReturn
 */
class CourierInvoiceLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sent_on' => 'date',
            'state'   => CourierInvoiceLineStateEnum::class,
        ];
    }

    public function courierInvoice(): BelongsTo
    {
        return $this->belongsTo(CourierInvoice::class);
    }

    public function fulfilmentCustomer(): BelongsTo
    {
        return $this->belongsTo(FulfilmentCustomer::class);
    }

    public function palletReturn(): BelongsTo
    {
        return $this->belongsTo(PalletReturn::class);
    }
}
