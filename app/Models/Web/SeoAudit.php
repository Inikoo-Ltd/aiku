<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One audit run of an SEO site (INI-685).
 *
 * @property int $id
 * @property int $seo_site_id
 * @property int|null $user_id
 * @property SeoAuditStateEnum $state
 * @property SeoSitePlanEnum|null $plan
 * @property string|null $cost
 * @property string|null $error
 * @property array|null $figures snapshot of the site and competitor figures (INI-686)
 * @property string|null $formula_version
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read SeoSite $seoSite
 * @property-read User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SeoAuditScore> $scores
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoAudit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoAudit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoAudit query()
 * @mixin \Eloquent
 */
class SeoAudit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'state'       => SeoAuditStateEnum::class,
            'plan'        => SeoSitePlanEnum::class,
            'started_at'  => 'datetime',
            'finished_at' => 'datetime',
            'figures'     => 'array',
        ];
    }

    public function seoSite(): BelongsTo
    {
        return $this->belongsTo(SeoSite::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(SeoAuditScore::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
