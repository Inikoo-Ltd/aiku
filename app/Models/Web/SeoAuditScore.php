<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One score of one audit (INI-684): Site Health, Visibility or Authority Rating, with its components.
 *
 * @property int $id
 * @property int $seo_audit_id
 * @property string $score_key
 * @property string $formula_version
 * @property string|null $score
 * @property string|null $band
 * @property string|null $gate
 * @property string|null $margin
 * @property array $components
 * @property array $missing
 * @property array|null $benchmark
 * @property array|null $details
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read SeoAudit $seoAudit
 * @method static \Illuminate\Database\Eloquent\Builder<static>|SeoAuditScore query()
 * @mixin \Eloquent
 */
class SeoAuditScore extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'missing'    => 'array',
            'benchmark'  => 'array',
            'details'    => 'array',
        ];
    }

    public function seoAudit(): BelongsTo
    {
        return $this->belongsTo(SeoAudit::class);
    }
}
