<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\CRM;

use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One shop's customers won back and new customers in one month. Counted again every hour until locked_at is set, then
 * never written again: bonuses are paid from it.
 *
 * @property int $id
 * @property int $shop_id
 * @property Carbon $month
 * @property int $number_won_back
 * @property int $number_new
 * @property Carbon|null $locked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Shop $shop
 * @mixin \Eloquent
 */
class WonBackCustomerMonth extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month'     => 'date:Y-m-d',
            'locked_at' => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(WonBackCustomer::class);
    }
}
