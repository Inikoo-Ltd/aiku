<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 18 May 2025 16:27:46 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Models\Dropshipping;

use App\Actions\Dropshipping\WooCommerce\Traits\WithWooCommerceApiRequest;
use App\Enums\CRM\WebUser\WebUserAuthTypeEnum;
use App\Enums\CRM\WebUser\WebUserTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Ordering\Order;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $platform_id
 * @property int|null $customer_sales_channel_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $consumer_key
 * @property string|null $consumer_secret
 * @property string|null $store_url
 * @property string|null $error_response
 * @property WebUserTypeEnum $state
 * @property WebUserAuthTypeEnum $auth_type
 * @property-read \App\Models\CRM\Customer|null $customer
 * @property-read \App\Models\Dropshipping\CustomerSalesChannel|null $customerSalesChannel
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dropshipping\DebugWebhooks> $debugWebhooks
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Order> $orders
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Product> $products
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WooCommerceUser withoutTrashed()
 * @mixin \Eloquent
 */
class WooCommerceUser extends Model implements Auditable
{
    use InCustomer;
    use HasSlug;
    use WithWooCommerceApiRequest;
    use SoftDeletes;
    use HasHistory;

    protected $guarded = [];

    protected $hidden = ['consumer_key', 'consumer_secret', 'settings'];

    protected $casts = [
        'data'      => 'array',
        'settings'  => 'array',
        'state'     => WebUserTypeEnum::class,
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

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'wc_user_has_products')
            ->withTimestamps();
    } //UNUSED

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'wc_user_has_orders')
            ->withTimestamps();
    } //UNUSED

    public function customerSalesChannel(): BelongsTo
    {
        return $this->belongsTo(CustomerSalesChannel::class);
    }

    public function debugWebhooks(): MorphMany
    {
        return $this->morphMany(DebugWebhooks::class, 'model');
    }

    public function generateTags(): array
    {
        return ['crm', 'websites'];
    }

    protected array $auditInclude = [
        'name',
        'status',
        'state',
        'store_url'
    ];
}
