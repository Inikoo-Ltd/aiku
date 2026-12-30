<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Dispatching;

use App\Models\SysAdmin\Group;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A warehouse computer that prints for Aiku. It signs in as the computer, never as a person,
 * because these computers are shared.
 *
 * @property int $id
 * @property int $group_id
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
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PrintStationPrinter> $printers
 */
class PrintStation extends Model
{
    public const int POLL_SECONDS = 2;

    public const int ONLINE_WITHIN_SECONDS = 20;

    public const int FALL_BACK_AFTER_SECONDS = 8;

    public const int PAIRING_CODE_MINUTES = 15;

    public const int FORGET_CLAIMED_AFTER_MINUTES = 10;

    protected $guarded = [];

    protected $hidden = ['pairing_code_hash', 'token_hash'];

    protected function casts(): array
    {
        return [
            'pairing_code_expires_at' => 'datetime',
            'paired_at'               => 'datetime',
            'last_seen_at'            => 'datetime',
        ];
    }

    public static function hashSecret(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gte(now()->subSeconds(self::ONLINE_WITHIN_SECONDS));
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function printers(): HasMany
    {
        return $this->hasMany(PrintStationPrinter::class);
    }
}
