<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * Google Search clicks, impressions and position of an SEO site without a website of ours, per day, country and device (INI-759).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property \Illuminate\Support\Carbon $date
 * @property string $country
 * @property string $device
 * @property int $clicks
 * @property int $impressions
 * @property string $position
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleDay newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleDay newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoSearchConsoleDay query()
 * @mixin \Eloquent
 */
class SeoSearchConsoleDay extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
