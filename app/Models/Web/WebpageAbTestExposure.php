<?php

namespace App\Models\Web;

use App\Enums\Web\WebpageAbTest\WebpageAbTestDeviceClassEnum;
use App\Models\CRM\WebUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $webpage_ab_test_id
 * @property int $webpage_ab_test_variant_id
 * @property string $visitor_uuid
 * @property int|null $website_visitor_id
 * @property int|null $web_user_id
 * @property WebpageAbTestDeviceClassEnum $device_class
 * @property bool $is_new_visitor
 * @property int $number_clicks
 * @property array<array-key, mixed> $clicks
 * @property Carbon $first_exposed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WebpageAbTest $test
 * @property-read WebpageAbTestVariant $variant
 * @property-read WebsiteVisitor|null $websiteVisitor
 * @property-read WebUser|null $webUser
 * @mixin \Eloquent
 */
class WebpageAbTestExposure extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'clicks' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'device_class'     => WebpageAbTestDeviceClassEnum::class,
            'is_new_visitor'   => 'boolean',
            'clicks'           => 'array',
            'first_exposed_at' => 'datetime',
        ];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(WebpageAbTest::class, 'webpage_ab_test_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(WebpageAbTestVariant::class, 'webpage_ab_test_variant_id');
    }

    public function websiteVisitor(): BelongsTo
    {
        return $this->belongsTo(WebsiteVisitor::class);
    }

    public function webUser(): BelongsTo
    {
        return $this->belongsTo(WebUser::class);
    }
}
