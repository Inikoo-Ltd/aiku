<?php

/*
 * author Arya Permana - Kirin
 * created on 07-07-2025-18h-09m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Models\Inventory;

use App\Models\Traits\BroadcastsMobileRecordChanges;
use App\Actions\Utils\Abbreviate;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Enums\Dispatching\PickingSession\PickingSessionTypeEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\PalletReturnItem;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Traits\SendsWorkNotifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Support\GenerateMediaSlug;
use Spatie\Sluggable\Actions\GenerateSlugAction;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use App\Models\Dispatching\Trolley;

/**
 * @property int $id
 * @property int $group_id
 * @property int $organisation_id
 * @property string $slug
 * @property string $reference
 * @property int $warehouse_id
 * @property int $user_id
 * @property PickingSessionStateEnum $state
 * @property int $number_trolleys
 * @property int $number_delivery_notes
 * @property int $number_delivery_notes_picked
 * @property int $number_locations
 * @property int $number_locations_picked
 * @property int $number_items
 * @property int $number_items_picked
 * @property string|null $start_at
 * @property string|null $end_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property numeric|null $quantity_picked
 * @property numeric|null $quantity_packed
 * @property numeric $picking_percentage
 * @property numeric $packing_percentage
 * @property PickingSessionTypeEnum $type
 * @property int $number_pallet_returns
 * @property bool $is_waiting_ready
 * @property-read \Illuminate\Database\Eloquent\Collection<int, DeliveryNote> $deliveryNotes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, DeliveryNoteItem> $deliveryNotesItems
 * @property-read Group|null $group
 * @property-read Organisation $organisation
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PalletReturnItem> $palletReturnItems
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PalletReturn> $palletReturns
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Trolley> $trolleys
 * @property-read User|null $user
 * @property-read \App\Models\Inventory\Warehouse|null $warehouse
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PickingSession newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PickingSession newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PickingSession query()
 * @mixin \Eloquent
 */
class PickingSession extends Model
{
    use BroadcastsMobileRecordChanges;
    use HasFactory;
    use HasSlug;
    use SendsWorkNotifications;

    protected $guarded = [];

    protected $casts = [
        'state'                  => PickingSessionStateEnum::class,
        'type'                   => PickingSessionTypeEnum::class,
        'is_waiting_ready'       => 'boolean',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }


    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(function () {
                return Abbreviate::run($this->reference, digits: true, maximumLength: 4);
            })
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate()
            ->slugsShouldBeNoLongerThan(128);
    }

    protected function generateSlugAction(): GenerateSlugAction
    {
        return app(GenerateMediaSlug::class);
    }

    public function deliveryNotes(): BelongsToMany
    {
        return $this->belongsToMany(
            DeliveryNote::class,
            'picking_session_has_delivery_notes',
            'picking_session_id',
            'delivery_note_id'
        );
    }

    public function deliveryNotesItems(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class);
    }

    public function palletReturns(): BelongsToMany
    {
        return $this->belongsToMany(
            PalletReturn::class,
            'picking_session_has_pallet_returns',
            'picking_session_id',
            'pallet_return_id'
        );
    }

    public function palletReturnItems(): HasMany
    {
        return $this->hasMany(PalletReturnItem::class);
    }

    public function trolleys(): HasMany
    {
        return $this->hasMany(Trolley::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
