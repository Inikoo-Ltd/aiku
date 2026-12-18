<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * GA4 sessions and conversions of a landing page of an SEO site without a website of ours, per day (INI-760).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property \Illuminate\Support\Carbon $date
 * @property string $landing_page
 * @property string $landing_page_hash
 * @property int $sessions
 * @property string $conversions
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4LandingPage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4LandingPage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4LandingPage query()
 * @mixin \Eloquent
 */
class SeoGa4LandingPage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
