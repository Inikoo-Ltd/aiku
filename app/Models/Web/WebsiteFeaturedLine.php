<?php

namespace App\Models\Web;

use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use App\Models\Catalogue\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A product line on a website's automatic homepage banner: chosen by aiku (trending, seasonal, best
 * seller, new) or pinned by the webmaster; a removed line stays off until its end date.
 *
 * @property int $id
 * @property int $website_id
 * @property int $product_category_id
 * @property WebsiteFeaturedLineAudienceEnum $audience
 * @property WebsiteFeaturedLineReasonEnum $reason
 * @property int $position
 * @property bool $is_pinned
 * @property bool $is_removed
 * @property Carbon|null $until
 * @property int|null $changed_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Website $website
 * @property-read ProductCategory $family
 * @mixin \Eloquent
 */
class WebsiteFeaturedLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'audience'   => WebsiteFeaturedLineAudienceEnum::class,
            'reason'     => WebsiteFeaturedLineReasonEnum::class,
            'is_pinned'  => 'boolean',
            'is_removed' => 'boolean',
            'until'      => 'date',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function scopeOverrideInForce(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('until')->orWhere('until', '>=', today()));
    }
}
