<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Traits;

use App\Models\Web\SeoSite;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SEO data keyed on an SEO site (INI-678). Callers pass seo_site_id (INI-720).
 */
trait InSeoSite
{
    public function seoSite(): BelongsTo
    {
        return $this->belongsTo(SeoSite::class);
    }
}
