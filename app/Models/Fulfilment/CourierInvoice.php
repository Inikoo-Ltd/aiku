<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Fulfilment;

use App\Models\Traits\InFulfilment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A courier's invoice to us, read line by line so its postage can be recharged to the fulfilment customers.
 *
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $fulfilment_id
 * @property string $courier
 * @property string $number
 * @property \Illuminate\Support\Carbon $date
 * @property string|null $fuel_rate
 * @property string $fuel_amount
 * @property string $goods_amount
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, CourierInvoiceLine> $lines
 */
class CourierInvoice extends Model
{
    use InFulfilment;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CourierInvoiceLine::class)->orderBy('position');
    }
}
