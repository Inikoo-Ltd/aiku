<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Web;

use App\Models\Catalogue\ProductCategory;
use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The page score of a shop family as last worked out (HELP-5389), kept so it can be counted per
 * shop and month. failed_checks holds the keys of the checks that do not pass, the ones not crawled
 * yet included. is_active is the live page of an active family, the only ones counted.
 * webmaster_first_100_at is the first time that page was saved at webmaster score 100, and
 * webmaster_reached_100_at the same moment when one of the webmaster's checks had failed before
 * (was_below_100): the page a bonus is paid for. Neither date is ever changed or cleared.
 *
 * @property int $id
 * @property int $product_category_id
 * @property int $shop_id
 * @property int $score
 * @property int $webmaster_score
 * @property array<int, string> $failed_checks
 * @property bool $is_active
 * @property bool $was_below_100
 * @property \Illuminate\Support\Carbon|null $webmaster_first_100_at
 * @property \Illuminate\Support\Carbon|null $webmaster_reached_100_at
 * @property string $sales_1y
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read ProductCategory $family
 * @property-read Shop $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FamilyPageScore query()
 * @mixin \Eloquent
 */
class FamilyPageScore extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'failed_checks'            => 'array',
            'is_active'                => 'boolean',
            'was_below_100'            => 'boolean',
            'webmaster_first_100_at'   => 'datetime',
            'webmaster_reached_100_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
