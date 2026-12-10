<?php

namespace App\Models\Accounting;

use App\Models\Traits\HasHistory;
use App\Models\Traits\InCustomer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $shop_id
 * @property int $customer_id
 * @property int $payment_account_shop_id
 * @property string|null $token
 * @property string|null $last_four_digits
 * @property string|null $card_type Visa, Mastercard, etc
 * @property \Illuminate\Support\Carbon|null $expires_at Card expiration date
 * @property string|null $label User defined label
 * @property string|null $state
 * @property int $priority
 * @property array<array-key, mixed> $data
 * @property string $ulid
 * @property \Illuminate\Support\Carbon|null $processed_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $deleted_at
 * @property string|null $failure_status
 * @property-read \App\Models\CRM\Customer|null $customer
 * @property-read \App\Models\SysAdmin\Group|null $group
 * @property-read \App\Models\SysAdmin\Organisation $organisation
 * @property-read \App\Models\Accounting\PaymentAccountShop $paymentAccountShop
 * @property-read \App\Models\Catalogue\Shop|null $shop
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MitSavedCard newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MitSavedCard newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MitSavedCard query()
 * @mixin \Eloquent
 */
class MitSavedCard extends Model implements Auditable
{
    use InCustomer;
    use HasHistory;

    protected $casts = [
        'data' => 'json',
        'expires_at' => 'date',
        'processed_at' => 'datetime',
    ];

    protected $attributes = [
        'data'         => '{}',
    ];

    protected $guarded = [];

    protected $hidden = ['token'];

    public function paymentAccountShop(): BelongsTo
    {
        return $this->belongsTo(PaymentAccountShop::class);
    }

    public function generateTags(): array
    {
        return ['accounting'];
    }

    protected array $auditInclude = [
        'card_type',
        'last_four_digits',
        'expires_at',
        'label',
        'state',
        'priority'
    ];

}
