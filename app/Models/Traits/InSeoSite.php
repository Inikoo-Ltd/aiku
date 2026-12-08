<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Traits;

use App\Models\Web\SeoSite;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SEO data keyed on an SEO site (INI-678). While code still writes shop_id / website_id,
 * new rows get their seo_site_id from them.
 */
trait InSeoSite
{
    public static function bootInSeoSite(): void
    {
        static::creating(function (self $model) {
            $model->seo_site_id ??= SeoSite::idFor($model->getAttribute('shop_id'), $model->getAttribute('website_id'));
        });
    }

    public function seoSite(): BelongsTo
    {
        return $this->belongsTo(SeoSite::class);
    }
}
