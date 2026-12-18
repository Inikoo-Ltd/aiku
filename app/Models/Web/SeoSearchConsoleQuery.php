<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * Google Search figures of a query on a page of an SEO site without a website of ours, per day (INI-759).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property \Illuminate\Support\Carbon $date
 * @property string $page_url
 * @property string $query
 * @property string $page_query_hash
 * @property int $clicks
 * @property int $impressions
 * @property string $position
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleQuery newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleQuery newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleQuery query()
 * @mixin \Eloquent
 */
class SeoSearchConsoleQuery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
