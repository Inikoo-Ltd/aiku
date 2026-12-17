<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * GA4 sessions, users and conversions of an SEO site without a website of ours, per day and default channel group (INI-760).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property \Illuminate\Support\Carbon $date
 * @property string $channel
 * @property int $sessions
 * @property int $users
 * @property int $new_users
 * @property int $engaged_sessions
 * @property string $conversions
 * @property string $revenue
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4Day newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4Day newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoGa4Day query()
 * @mixin \Eloquent
 */
class SeoGa4Day extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
