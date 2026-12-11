<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use App\Models\Traits\InSeoSite;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $seo_site_id
 * @property string $keyword
 * @property string $country_code
 * @property string $language_code
 * @property int|null $avg_monthly_searches
 * @property array<array-key, mixed>|null $monthly_searches
 * @property string|null $competition
 * @property int|null $competition_index
 * @property string|null $cpc
 * @property string|null $low_top_of_page_bid
 * @property string|null $high_top_of_page_bid
 * @property int|null $keyword_difficulty
 * @property string|null $intent
 * @property array<array-key, mixed>|null $secondary_intents
 * @property string|null $intent_source
 * @property string $source
 * @property \Illuminate\Support\Carbon $fetched_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoKeyword newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoKeyword newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoKeyword query()
 * @mixin \Eloquent
 */
class SeoKeyword extends Model
{
    use InSeoSite;

    public const string SOURCE_DATAFORSEO_LABS = 'dataforseo_labs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'monthly_searches'  => 'array',
            'secondary_intents' => 'array',
            'fetched_at'        => 'datetime',
        ];
    }
}
