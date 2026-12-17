<?php

namespace App\Models\Web;

use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceScopeEnum;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Traits\InShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $shop_id
 * @property int $website_id
 * @property int $webpage_id
 * @property string $name
 * @property WebpageAbTestStateEnum $state
 * @property WebpageAbTestDeviceScopeEnum $device_scope
 * @property int $minimum_days
 * @property int $minimum_new_visitors_per_variant
 * @property int|null $winner_variant_id
 * @property Carbon|null $started_at
 * @property Carbon|null $stopped_at
 * @property array<array-key, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Shop $shop
 * @property-read Website $website
 * @property-read Webpage $webpage
 * @property-read \Illuminate\Database\Eloquent\Collection<int, WebpageAbTestVariant> $variants
 * @property-read \Illuminate\Database\Eloquent\Collection<int, WebpageAbTestExposure> $exposures
 * @property-read WebpageAbTestVariant|null $winnerVariant
 * @mixin \Eloquent
 */
class WebpageAbTest extends Model
{
    use InShop;

    protected $guarded = [];

    protected $attributes = [
        'data' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'state'        => WebpageAbTestStateEnum::class,
            'device_scope' => WebpageAbTestDeviceScopeEnum::class,
            'started_at'   => 'datetime',
            'stopped_at'   => 'datetime',
            'data'         => 'array',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function webpage(): BelongsTo
    {
        return $this->belongsTo(Webpage::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(WebpageAbTestVariant::class)->orderBy('code');
    }

    public function exposures(): HasMany
    {
        return $this->hasMany(WebpageAbTestExposure::class);
    }

    public function winnerVariant(): BelongsTo
    {
        return $this->belongsTo(WebpageAbTestVariant::class, 'winner_variant_id');
    }
}
