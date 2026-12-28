<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\CRM;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $won_back_customer_month_id
 * @property bool $is_new
 * @property int $customer_id
 * @property int $order_id
 * @property string $order_reference
 * @property Carbon $ordered_at
 * @property string $net_amount
 * @property int|null $previous_order_id
 * @property string|null $previous_order_reference
 * @property int|null $previous_shop_id
 * @property Carbon|null $previous_ordered_at
 * @property int|null $days_since_previous
 * @mixin \Eloquent
 */
class WonBackCustomer extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_new'              => 'boolean',
            'ordered_at'          => 'datetime',
            'previous_ordered_at' => 'datetime',
        ];
    }
}
