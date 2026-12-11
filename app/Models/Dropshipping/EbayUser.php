<?php

/*
 * author Arya Permana - Kirin
 * created on 09-06-2025-11h-45m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Models\Dropshipping;

use App\Actions\Dropshipping\Ebay\Traits\WithEbayApiRequest;
use App\Enums\CRM\WebUser\WebUserAuthTypeEnum;
use App\Enums\CRM\WebUser\WebUserTypeEnum;
use App\Enums\Dropshipping\EbayUserStepEnum;
use App\Models\CRM\Customer;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $customer_id
 * @property string $slug
 * @property bool $status
 * @property string $name
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property int|null $platform_id
 * @property int|null $customer_sales_channel_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $fulfillment_policy_id
 * @property string|null $payment_policy_id
 * @property string|null $return_policy_id
 * @property string|null $location_key
 * @property string|null $marketplace
 * @property EbayUserStepEnum $step
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property WebUserTypeEnum $state
 * @property WebUserAuthTypeEnum $auth_type
 * @property-read Customer|null $customer
 * @property-read \App\Models\Dropshipping\CustomerSalesChannel|null $customerSalesChannel
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dropshipping\DebugWebhooks> $debugWebhooks
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|EbayUser withoutTrashed()
 * @mixin \Eloquent
 */
class EbayUser extends Model implements Auditable
{
    use InCustomer;
    use HasSlug;
    use WithEbayApiRequest;
    use SoftDeletes;
    use HasHistory;

    protected $guarded = [];

    protected $hidden = ['settings'];

    protected $casts = [
        'data'      => 'array',
        'settings'  => 'array',
        'state'     => WebUserTypeEnum::class,
        'step'      => EbayUserStepEnum::class,
        'auth_type' => WebUserAuthTypeEnum::class,
    ];

    protected $attributes = [
        'data'     => '{}',
        'settings' => '{}',
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return $this->name;
            })
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128)
            ->doNotGenerateSlugsOnUpdate();
    }

    public function customerSalesChannel(): BelongsTo
    {
        return $this->belongsTo(CustomerSalesChannel::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function debugWebhooks(): MorphMany
    {
        return $this->morphMany(DebugWebhooks::class, 'model');
    }

    public function generateTags(): array
    {
        return ['crm', 'websites'];
    }

    /**
     * Location keys that were once written locally without ever creating the matching inventory
     * location on eBay. eBay answers "Location information not found" for every offer built with
     * one, so they count as no key at all and the real location gets provisioned instead.
     */
    public const UNPROVISIONED_LOCATION_KEYS = [
        'mainWarehouse',
        'esWarehouse',
        'deWarehouse',
    ];

    public function hasUsableLocationKey(): bool
    {
        return filled($this->location_key)
            && !in_array($this->location_key, self::UNPROVISIONED_LOCATION_KEYS, true);
    }

    protected array $auditInclude = [
        'name',
        'status',
        'state',
        'step'
    ];
}
