<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;

/**
 * PageSpeed Insights of an SEO site's home page on one device and day (INI-683).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property string $strategy
 * @property \Illuminate\Support\Carbon $date
 * @property string $url
 * @property int|null $performance_score
 * @property string|null $field_scope
 * @property int|null $lcp_ms
 * @property int|null $inp_ms
 * @property string|null $cls
 * @property int|null $lab_lcp_ms
 * @property string|null $lab_cls
 * @property int|null $lab_tbt_ms
 */
class SeoPageSpeed extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
