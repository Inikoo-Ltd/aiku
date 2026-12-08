<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use App\Models\Catalogue\Shop;
use App\Models\Traits\InSeoSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $seo_site_id
 * @property int $shop_id
 * @property string $domain
 * @property string|null $label
 * @property array $brand_terms
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Shop $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoCompetitor newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoCompetitor newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoCompetitor query()
 * @mixin \Eloquent
 */
class SeoCompetitor extends Model
{
    use InSeoSite;

    protected $guarded = [];

    protected $attributes = [
        'brand_terms' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'brand_terms' => 'array',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
