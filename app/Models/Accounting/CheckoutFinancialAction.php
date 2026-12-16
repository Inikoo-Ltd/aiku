<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Accounting;

use App\Models\Helpers\Currency;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing Checkout.com did with our money, as its daily Financial Actions report lists it: a capture, a refund, a
 * chargeback, an authorisation or authentication that only cost a fee, or a payout to our bank. The report has one row
 * per breakdown (the sale itself, then each fee); here they are one row per action, in the currency Checkout holds the
 * money in: amount is the money itself (plus for a capture, minus for a refund or a payout), fee_amount what Checkout
 * kept (minus), and breakdown every part by its Checkout name. Added up they are the balance Checkout holds.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id the organisation whose Checkout keys read the report; one Checkout entity can take payments of several
 * @property string $entity_id Checkout's ent_ id
 * @property string $report_id
 * @property \Illuminate\Support\Carbon $report_date
 * @property string $action_id
 * @property string $action_type
 * @property string|null $payment_reference Checkout's pay_ id; a payout and its fee share one too
 * @property int|null $payment_id the payment in aiku with that reference
 * @property string|null $payout_id the 12 character id a payout carries as its bank reference
 * @property string|null $reference what we sent Checkout as the payment's reference
 * @property \Illuminate\Support\Carbon|null $processed_at
 * @property int $currency_id
 * @property numeric $amount
 * @property numeric $fee_amount
 * @property string|null $processing_currency
 * @property numeric $processing_amount the money itself in the currency the customer paid in
 * @property array<string, float> $breakdown
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Organisation $organisation
 * @property-read Currency $currency
 * @property-read Payment|null $payment
 * @mixin \Eloquent
 */
class CheckoutFinancialAction extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'report_date'  => 'date',
            'processed_at' => 'datetime',
            'breakdown'    => 'array',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
