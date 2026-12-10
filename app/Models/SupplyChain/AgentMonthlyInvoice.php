<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\SupplyChain;

use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\InGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invoice an agent billed monthly raises once a month to the organisation set on the agent: its commission on
 * the purchase orders shipped that month, or its fixed retainer. It is never part of a container, so it never
 * reaches stock delivery costing. data keeps what the invoice was issued with, so its PDF does not change afterwards.
 *
 * @property int $id
 * @property int $group_id
 * @property int $agent_id
 * @property int $organisation_id
 * @property AgentMonthlyInvoiceTypeEnum $type
 * @property \Illuminate\Support\Carbon $month
 * @property string $reference
 * @property int $currency_id
 * @property string $amount
 * @property array<string, mixed> $data
 * @property int|null $issued_by
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property int|null $paid_by
 * @property int|null $payment_media_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Agent $agent
 * @property-read Currency $currency
 * @property-read Organisation $organisation
 * @property-read Media|null $paymentMedia
 */
class AgentMonthlyInvoice extends Model
{
    use InGroup;

    protected $guarded = [];

    protected $attributes = [
        'data' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'type'    => AgentMonthlyInvoiceTypeEnum::class,
            'month'   => 'date',
            'paid_at' => 'date',
            'data'    => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function paymentMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'payment_media_id');
    }
}
