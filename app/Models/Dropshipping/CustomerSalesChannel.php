<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Apr 2025 17:15:16 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Models\Dropshipping;

use App\Actions\Utils\Abbreviate;
use App\Enums\Dropshipping\CustomerSalesChannelConnectionStatusEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStateEnum;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Dropshipping\WooCommerceConnectionFailureEnum;
use App\Models\Catalogue\Product;
use App\Models\CRM\Customer;
use App\Models\Helpers\Language;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Ordering\Order;
use App\Models\Traits\HasHistory;
use App\Models\Traits\InShop;
use Illuminate\Auth\Authenticatable as AuthenticatableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property int $id
 * @property int $group_id
 * @property int|null $organisation_id
 * @property int $shop_id
 * @property int $platform_id
 * @property string|null $reference
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $customer_id
 * @property int $number_customer_clients
 * @property int $number_portfolios
 * @property string|null $last_order_created_at
 * @property string|null $last_order_submitted_at
 * @property string|null $last_order_dispatched_at
 * @property int $number_orders
 * @property int $number_orders_state_creating
 * @property int $number_orders_state_submitted
 * @property int $number_orders_state_in_warehouse
 * @property int $number_orders_state_handling
 * @property int $number_orders_state_handling_blocked
 * @property int $number_orders_state_packed
 * @property int $number_orders_state_finalised
 * @property int $number_orders_state_dispatched
 * @property int $number_orders_state_cancelled
 * @property int $number_orders_status_creating
 * @property int $number_orders_status_processing
 * @property int $number_orders_status_settled
 * @property int $number_orders_handing_type_collection
 * @property int $number_orders_handing_type_shipping
 * @property CustomerSalesChannelStatusEnum $status
 * @property string|null $platform_user_type
 * @property int|null $platform_user_id
 * @property string|null $slug
 * @property string|null $name
 * @property CustomerSalesChannelStateEnum|null $state
 * @property CustomerSalesChannelConnectionStatusEnum|null $connection_status
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property bool $can_connect_to_platform
 * @property bool $is_blocked
 * @property WooCommerceConnectionFailureEnum|null $connection_failure
 * @property bool $exist_in_platform
 * @property bool $platform_status
 * @property int $number_portfolio_broken
 * @property int $ping_error_count
 * @property \Illuminate\Support\Carbon|null $ban_stock_update_util
 * @property array<array-key, mixed>|null $settings
 * @property bool $stock_update This to filter whether the user want update stock automatic or not
 * @property int $stock_threshold
 * @property int $max_quantity_advertise
 * @property bool|null $is_down
 * @property string|null $checked_as_down_at
 * @property int|null $checked_as_down_days
 * @property int|null $number_downside
 * @property int $number_orders_state_picked
 * @property int $number_orders_state_packing
 * @property int $number_fulfilment_orders
 * @property int $number_fulfilment_orders_state_in_process
 * @property int $number_fulfilment_orders_state_submitted
 * @property int $number_fulfilment_orders_state_confirmed
 * @property int $number_fulfilment_orders_state_picking
 * @property int $number_fulfilment_orders_state_picked
 * @property int $number_fulfilment_orders_state_dispatched
 * @property int $number_fulfilment_orders_state_cancel
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Helpers\Audit> $audits
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dropshipping\Bundle> $bundles
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dropshipping\CustomerClient> $clients
 * @property-read Customer|null $customer
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PalletReturn> $fulfilmentOrders
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Order> $orders
 * @property-read \App\Models\SysAdmin\Organisation|null $organisation
 * @property-read \App\Models\Dropshipping\Platform $platform
 * @property int|null $language_id
 * @property-read \App\Models\Helpers\Language|null $language
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Dropshipping\Portfolio> $portfolios
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read Model|\Eloquent|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CustomerSalesChannel withoutTrashed()
 * @mixin \Eloquent
 */
class CustomerSalesChannel extends Model implements Authenticatable, Auditable
{
    use InShop;
    use HasSlug;
    use HasApiTokens;
    use SoftDeletes;
    use HasHistory;
    use AuthenticatableTrait;

    protected $table = 'customer_sales_channels';

    protected $guarded = [];

    protected $casts = [
        'data'                  => 'array',
        'settings'              => 'array',
        'audited_at'            => 'datetime',
        'status'                => CustomerSalesChannelStatusEnum::class,
        'state'                 => CustomerSalesChannelStateEnum::class,
        'connection_status'     => CustomerSalesChannelConnectionStatusEnum::class,
        'connection_failure'    => WooCommerceConnectionFailureEnum::class,
        'closed_at'             => 'datetime',
        'ban_stock_update_util' => 'datetime',
    ];

    protected $attributes = [
        // 'data'      => '{}',
        'settings'  => '{}'
    ];

    protected array $auditInclude = [
        'reference',
        'name',
        'status',
        'state',
        'connection_status',
        'language_id',
    ];

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return Abbreviate::run($this->platform->type->value).'-'.$this->reference;
            })
            ->saveSlugsTo('slug')
            ->slugsShouldBeNoLongerThan(128)
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }


    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'platform_user_type', 'platform_user_id');
    }

    /**
     * A channel whose Shopify store now belongs to an external shop takes no new orders, but the ones it
     * already has are still finished through it.
     */
    public function isHandedOverToExternalShop(): bool
    {
        return $this->status === CustomerSalesChannelStatusEnum::INACTIVE
            && $this->user instanceof ShopifyUser
            && $this->user->external_shop_id !== null;
    }

    public function scopeOpenOrHandedOverToExternalShop(Builder $query): Builder
    {
        return $query->where(function (Builder $query) {
            $query->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN)
                ->orWhere(function (Builder $query) {
                    $query->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::INACTIVE)
                        ->whereExists(function ($query) {
                            $query->selectRaw('1')
                                ->from('shopify_users')
                                ->whereColumn('shopify_users.customer_sales_channel_id', 'customer_sales_channels.id')
                                ->whereNotNull('shopify_users.external_shop_id')
                                ->whereNull('shopify_users.deleted_at');
                        });
                });
        });
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    /**
     * Languages the customer can pick for this channel's product texts: none while the shop's switch is off,
     * and the preview languages too for staff customers, so staff can try a language before customers get it.
     *
     * @return array<int, int>
     */
    public function offeredLanguageIds(): array
    {
        return $this->shop->customersChooseChannelLanguage() ? $this->shop->languageIdsFor($this->customer) : [];
    }

    /**
     * The language products are written in for this channel, or null for the shop's own texts as before.
     */
    public function productTextsLocale(): ?string
    {
        $shop = $this->shop;

        if (!$this->language_id || $this->language_id == $shop->language_id || !in_array($this->language_id, $this->offeredLanguageIds())) {
            return null;
        }

        return $this->language->code;
    }

    /**
     * What the customer sees as this channel's product language: the shop's language when the channel has none that counts.
     *
     * @return array{name: string, can_change: bool}
     */
    public function productTextsLanguageForCustomer(): array
    {
        $language = $this->productTextsLocale() ? $this->language : $this->shop->language;

        return [
            'name'       => $language->native_name ?: $language->name,
            'can_change' => count($this->offeredLanguageIds()) > 1,
        ];
    }

    public function productText(Product $product, string $field): ?string
    {
        $locale = $this->productTextsLocale();

        $translation = $locale ? $product->getTranslation($field.'_i8n', $locale, false) : null;

        return filled($translation) ? $translation : $product->{$field};
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function fulfilmentOrders(): HasMany
    {
        return $this->hasMany(PalletReturn::class);
    }

    public function clients(): HasMany
    {
        return $this->hasMany(CustomerClient::class);
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }
}
