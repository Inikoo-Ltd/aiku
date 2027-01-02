<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 15 Aug 2024 11:53:46 Central Indonesia Time, Bali Office, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Models\Dropshipping;

use App\Actions\Catalogue\Shop\Traits\WithShopifyShopApiCollection;
use App\Actions\Dropshipping\ShopifyUser\Traits\WithInitShopifyClient;
use App\Enums\CRM\WebUser\WebUserAuthTypeEnum;
use App\Enums\CRM\WebUser\WebUserTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\Traits\HasEmail;
use App\Models\Traits\HasImage;
use App\Models\Traits\InCustomer;
use App\Models\Traits\IsUserable;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Osiset\ShopifyApp\Contracts\ShopModel as IShopModel;
use Osiset\ShopifyApp\Traits\ShopModel;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Sluggable\SlugOptions;

/**
 * App\Models\CRM\WebUser
 *
 * @property int $id
 * @property int|null $group_id
 * @property int|null $organisation_id
 * @property int|null $customer_id
 * @property string $slug
 * @property bool $status
 * @property string $name
 * @property bool $shopify_grandfathered
 * @property string|null $shopify_namespace
 * @property bool $shopify_freemium
 * @property int|null $plan_id
 * @property string|null $username
 * @property string|null $email
 * @property string|null $email_verified_at
 * @property string|null $password
 * @property WebUserAuthTypeEnum $auth_type
 * @property string|null $remember_token
 * @property int $number_api_tokens
 * @property string|null $about
 * @property string|null $password_updated_at
 * @property int|null $theme_support_level
 * @property array<array-key, mixed> $data
 * @property array<array-key, mixed> $settings
 * @property bool $reset_password
 * @property int $language_id
 * @property int|null $image_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $platform_id
 * @property int|null $customer_sales_channel_id
 * @property string|null $shopify_shop_id
 * @property string|null $shopify_fulfilment_service_id
 * @property string|null $shopify_location_id
 * @property int|null $external_shop_id
 * @property string|null $shopify_offline_refresh_token
 * @property string|null $shopify_offline_access_token_expires_at
 * @property string|null $shopify_offline_refresh_token_expires_at
 * @property WebUserTypeEnum $state
 * @property-read Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read Collection<int, \Osiset\ShopifyApp\Storage\Models\Charge> $charges
 * @property-read Customer|null $customer
 * @property-read \App\Models\Dropshipping\CustomerSalesChannel|null $customerSalesChannel
 * @property-read Collection<int, \App\Models\Dropshipping\DebugWebhooks> $debugWebhooks
 * @property-read Shop|null $externalShop
 * @property-read Group|null $group
 * @property-read \App\Models\Helpers\Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $images
 * @property-read \App\Models\Helpers\Language $language
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \App\Models\Helpers\Media> $media
 * @property-read \Illuminate\Notifications\DatabaseNotificationCollection<int, \Illuminate\Notifications\DatabaseNotification> $notifications
 * @property-read Collection<int, PalletReturn> $orders
 * @property-read Organisation|null $organisation
 * @property-read Collection<int, \Spatie\Permission\Models\Permission> $permissions
 * @property-read \Osiset\ShopifyApp\Storage\Models\Plan|null $plan
 * @property-read \App\Models\Helpers\Media|null $seoImage
 * @property-read Shop|null $shop
 * @property-read Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @method static Builder<static>|ShopifyUser newModelQuery()
 * @method static Builder<static>|ShopifyUser newQuery()
 * @method static Builder<static>|ShopifyUser onlyTrashed()
 * @method static Builder<static>|ShopifyUser permission($permissions, $without = false)
 * @method static Builder<static>|ShopifyUser query()
 * @method static Builder<static>|ShopifyUser withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|ShopifyUser withoutPermission($permissions)
 * @method static Builder<static>|ShopifyUser withoutTrashed()
 * @mixin Eloquent
 */
class ShopifyUser extends Authenticatable implements HasMedia, Auditable, IShopModel
{
    use IsUserable;
    use HasPermissions;
    use HasEmail;
    use HasImage;
    use InCustomer;
    use ShopModel;
    use SoftDeletes;
    use WithInitShopifyClient;
    use WithShopifyShopApiCollection;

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

    protected $guarded = [
    ];

    /**
     * Shopify does not let us change a fulfilment service made by an earlier installation of our app: its callback
     * keeps the id of that login, so the store's requests never reach this one until the app is uninstalled (INI-826).
     * A service that answers to another live channel of the same store works, and uninstalling the app would break it.
     */
    public function hasFulfilmentServiceOfAnotherLogin(): bool
    {
        $service = collect(Arr::get($this->data, 'shop.fulfillmentServices'))->firstWhere('id', $this->shopify_fulfilment_service_id);

        $loginId = Str::match('#/webhooks/shopify/(\d+)$#', Arr::get($service, 'callbackUrl') ?? '');

        return $loginId !== ''
            && $loginId !== (string) $this->id
            && !self::whereKey($loginId)
                ->where('name', $this->name)
                ->where('customer_sales_channel_id', '!=', $this->customer_sales_channel_id)
                ->exists();
    }

    public function generateTags(): array
    {
        return ['crm','websites'];
    }

    protected array $auditInclude = [
        'username',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'shopify_offline_refresh_token',
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->doNotGenerateSlugsOnUpdate()
            ->saveSlugsTo('slug');
    }


    public function orders(): MorphToMany
    {
        return $this->morphToMany(PalletReturn::class, 'model', 'shopify_user_has_fulfilments', 'model_id', 'model_id')
            ->withTimestamps();
    }

    public function debugWebhooks(): MorphMany
    {
        return $this->morphMany(DebugWebhooks::class, 'model');
    }

    public function customerSalesChannel(): BelongsTo
    {
        return $this->belongsTo(CustomerSalesChannel::class);
    }

    public function externalShop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'external_shop_id');
    }
}
