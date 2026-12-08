<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Fulfilment;

use App\Models\Catalogue\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * HELP-5051. An order email from a fulfilment customer switched on for Aura, held out of the
 * customer service inbox while the Fulfilment order emails routine reads it. It ends created (a
 * return), changed (a reply that changed a return) or released (into the inbox, with Aura's reason).
 *
 * @property int $id
 * @property int $group_id
 * @property int $shop_id
 * @property int $fulfilment_customer_id
 * @property string $gmail_message_id
 * @property string $gmail_thread_id
 * @property bool $is_first_in_thread
 * @property string|null $from
 * @property string|null $subject
 * @property string $body
 * @property array<int, array{name: string, type: string, size: int}> $files
 * @property \Illuminate\Support\Carbon|null $received_at
 * @property string $state
 * @property int|null $pallet_return_id
 * @property string|null $reason
 * @property \Illuminate\Support\Carbon|null $read_at
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read Shop $shop
 * @property-read FulfilmentCustomer $fulfilmentCustomer
 * @property-read PalletReturn|null $palletReturn
 */
class AiOrderEmail extends Model
{
    public const string STATE_WAITING = 'waiting';

    public const string STATE_CREATED = 'created';

    public const string STATE_CHANGED = 'changed';

    public const string STATE_RELEASED = 'released';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_first_in_thread' => 'boolean',
            'files'              => 'array',
            'received_at'        => 'datetime',
            'read_at'            => 'datetime',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function fulfilmentCustomer(): BelongsTo
    {
        return $this->belongsTo(FulfilmentCustomer::class);
    }

    public function palletReturn(): BelongsTo
    {
        return $this->belongsTo(PalletReturn::class);
    }
}
