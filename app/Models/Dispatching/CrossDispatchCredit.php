<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\Accounting\Invoice;
use App\Models\GoodsIn\ReturnDeliveryNote;
use App\Models\Helpers\Currency;
use App\Models\Ordering\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * INI-487. Goods of a cross dispatched note that came back to the dispatching company's warehouse, credited to the
 * ordering company at the unit cost frozen on the charge. One row per return note, never edited once invoiced.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id the dispatching company, which credits
 * @property int $ordering_organisation_id
 * @property int|null $org_partner_id
 * @property int $cross_dispatch_charge_id
 * @property int $delivery_note_id
 * @property int $return_delivery_note_id
 * @property int|null $order_id
 * @property int $shop_id
 * @property Carbon $credited_at
 * @property int $currency_id
 * @property string $goods_amount positive, what is taken off
 * @property list<array{delivery_note_item_id: int, org_stock_id: int, quantity: float, unit_cost: float, amount: float}> $lines
 * @property int|null $invoice_id
 * @property Carbon|null $invoiced_at
 */
class CrossDispatchCredit extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'lines' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'credited_at' => 'datetime',
            'lines'       => 'array',
            'invoiced_at' => 'datetime',
        ];
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(CrossDispatchCharge::class, 'cross_dispatch_charge_id');
    }

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function returnDeliveryNote(): BelongsTo
    {
        return $this->belongsTo(ReturnDeliveryNote::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
