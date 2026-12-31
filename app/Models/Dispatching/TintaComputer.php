<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A computer that prints for Aiku: one of a warehouse, or somebody's own in an office. It signs in as the computer,
 * never as a person, because warehouse computers are shared.
 *
 * @property int $id
 * @property int $group_id
 * @property int|null $organisation_id
 * @property int|null $warehouse_id
 * @property int|null $user_id
 * @property bool $is_shared
 * @property string|null $platform
 * @property string $name
 * @property string|null $computer_name
 * @property string|null $pairing_code_hash
 * @property \Illuminate\Support\Carbon|null $pairing_code_expires_at
 * @property string|null $token_hash
 * @property \Illuminate\Support\Carbon|null $paired_at
 * @property \Illuminate\Support\Carbon|null $last_seen_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Group $group
 * @property-read Organisation|null $organisation
 * @property-read Warehouse|null $warehouse
 * @property-read User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TintaPrinter> $printers
 */
class TintaComputer extends Model
{
    public const int POLL_SECONDS = 2;

    public const int ONLINE_WITHIN_SECONDS = 20;

    public const int FALL_BACK_AFTER_SECONDS = 8;

    public const int PAIRING_CODE_MINUTES = 15;

    public const int FORGET_CLAIMED_AFTER_MINUTES = 10;

    protected $table = 'print_stations';

    protected $guarded = [];

    protected $hidden = ['pairing_code_hash', 'token_hash'];

    protected function casts(): array
    {
        return [
            'is_shared'               => 'boolean',
            'pairing_code_expires_at' => 'datetime',
            'paired_at'               => 'datetime',
            'last_seen_at'            => 'datetime',
        ];
    }

    /**
     * Tinta is work in progress: it exists on a developer's own aiku only, never on staging or
     * production, where every print keeps going through PrintNode. Whoever lifts this also updates
     * .ai/rules/tinta.md.
     */
    public static function areAvailable(): bool
    {
        return app()->environment('local', 'testing');
    }

    public static function hashSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gte(now()->subSeconds(self::ONLINE_WITHIN_SECONDS));
    }

    public function isPaired(): bool
    {
        return $this->token_hash !== null;
    }

    public function computerLabel(): string
    {
        return $this->computer_name ?: $this->name;
    }

    public function isManagedBy(User $user): bool
    {
        if ($this->user_id !== null) {
            return $this->user_id === $user->id;
        }

        return $this->warehouse_id !== null && $user->authTo([
            "supervisor-locations.$this->warehouse_id",
            "locations.$this->warehouse_id.edit",
        ]);
    }

    public function isOpenTo(User $user): bool
    {
        if ($this->user_id !== null) {
            return $this->user_id === $user->id
                || ($this->is_shared && $this->organisation_id !== null && $user->isAuthorisedInOrganisation($this->organisation_id));
        }

        return $this->warehouse_id === null || $user->authorisedWarehouses()->whereKey($this->warehouse_id)->exists();
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(TintaPrinter::class, 'print_station_id');
    }
}
