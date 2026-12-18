<?php

namespace App\Models\Web;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $webpage_ab_test_id
 * @property string $code
 * @property string $label
 * @property bool $is_control
 * @property int $traffic_percent
 * @property int|null $source_webpage_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WebpageAbTest $test
 * @property-read Webpage|null $sourceWebpage
 * @property-read \Illuminate\Database\Eloquent\Collection<int, WebpageAbTestExposure> $exposures
 * @mixin \Eloquent
 */
class WebpageAbTestVariant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_control' => 'boolean',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(WebpageAbTest::class, 'webpage_ab_test_id');
    }

    public function sourceWebpage(): BelongsTo
    {
        return $this->belongsTo(Webpage::class, 'source_webpage_id');
    }

    public function exposures(): HasMany
    {
        return $this->hasMany(WebpageAbTestExposure::class);
    }
}
