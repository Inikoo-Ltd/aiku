<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-20h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $staff_call_id
 * @property int $user_id
 * @property int $invited_by_user_id
 * @property Carbon $rung_at
 * @property Carbon|null $declined_at
 * @property Carbon|null $missed_at
 * @property-read StaffCall $call
 * @property-read User $user
 * @property-read User $invitedBy
 */
class StaffCallInvite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rung_at'     => 'datetime',
            'declined_at' => 'datetime',
            'missed_at'   => 'datetime',
        ];
    }

    public function isRinging(): bool
    {
        return $this->declined_at === null && $this->missed_at === null && $this->rung_at->gt(now()->subSeconds(StaffCall::RING_SECONDS));
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(StaffCall::class, 'staff_call_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
