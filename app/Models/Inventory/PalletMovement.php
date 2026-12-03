<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Inventory;

use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property int $org_stock_id
 * @property PalletMovementTypeEnum $type
 * @property \Illuminate\Support\Carbon $date
 * @property int $quantity
 * @property int $floating_delta
 * @property int $in_use_delta
 * @property int $broken_delta
 * @property int $off_property
 * @property numeric|null $amount
 * @property string|null $parent_type
 * @property int|null $parent_id
 * @property int|null $org_stock_movement_id
 * @property int|null $reversed_by_id
 * @property int|null $user_id
 * @property string|null $note
 * @property-read OrgStock $orgStock
 * @property-read Organisation $organisation
 * @property-read User|null $user
 * @mixin \Eloquent
 */
class PalletMovement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => PalletMovementTypeEnum::class,
            'date' => 'datetime',
        ];
    }

    public function orgStock(): BelongsTo
    {
        return $this->belongsTo(OrgStock::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): MorphTo
    {
        return $this->morphTo();
    }
}
