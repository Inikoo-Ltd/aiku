<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Web;

use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The family page scores of a shop in a month (HELP-5389). The running month is rewritten every
 * night; once the month has passed it is sealed (closed_at) and never written again, as a bonus is
 * paid from it.
 *
 * @property int $id
 * @property int $shop_id
 * @property \Illuminate\Support\Carbon $month
 * @property int $pages
 * @property int $pages_at_100
 * @property int $pages_reached_100
 * @property array<int, array{id: int, code: string, name: ?string, reached_at: string, webmaster_score: int}> $reached_pages
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Shop $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FamilyPageScoreMonth query()
 * @mixin \Eloquent
 */
class FamilyPageScoreMonth extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month'         => 'date',
            'reached_pages' => 'array',
            'closed_at'     => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
