<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One exact tool call a person's unattended routine asked for, waiting for that person's own yes in Verba (INI-460).
 * The arguments can hold message text: they are encrypted, and cleared as soon as it is decided or runs out.
 *
 * @property int $id
 * @property string $ulid
 * @property int $group_id
 * @property int $user_id
 * @property int|null $staff_message_id
 * @property string $tool
 * @property array{call: array<string, mixed>, preview: array<string, mixed>|null}|null $arguments
 * @property string $status
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property-read User $user
 * @property-read StaffMessage|null $message
 */
class VerbaApproval extends Model
{
    public const string STATUS_PENDING = 'pending';
    public const string STATUS_APPROVED = 'approved';
    public const string STATUS_DECLINED = 'declined';
    public const string STATUS_EXPIRED = 'expired';

    public const int MINUTES = 30;

    public const int MAX_PENDING = 10;

    protected $guarded = [];

    protected $hidden = ['arguments'];

    protected function casts(): array
    {
        return [
            'arguments'  => 'encrypted:array',
            'expires_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (VerbaApproval $approval) {
            $approval->ulid ??= (string) Str::ulid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'staff_message_id');
    }

    /**
     * Exactly what will run, as the person sees it before saying yes, after aiku's own preview of it when there is one.
     *
     * @param  array<string, mixed>  $call
     * @param  array<string, mixed>|null  $preview
     */
    public static function shown(array $call, ?array $preview = null): ?string
    {
        $json = fn (array $values) => json_encode($values ?: (object) [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $call = $json($call);

        return $call === false ? null : ($preview === null ? $call : $json($preview)."\n\n".__('The exact call:')."\n".$call);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING && $this->expires_at->isFuture();
    }
}
