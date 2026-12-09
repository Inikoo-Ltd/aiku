<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 06 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One alert in a group's Alerts feed (INI-665): the message Aiku posted, and who is on it. The words stay in the message;
 * this row holds only its state. A key keeps one open alert per problem, so a repeat or a recovery finds it.
 *
 * @property int $id
 * @property int $group_id
 * @property int $staff_message_id
 * @property string|null $key
 * @property string $status
 * @property int $occurrences
 * @property \Illuminate\Support\Carbon $last_seen_at
 * @property int|null $acknowledged_by_user_id
 * @property \Illuminate\Support\Carbon|null $acknowledged_at
 * @property int|null $resolved_by_user_id
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property int|null $resolution_message_id
 * @property-read StaffMessage $message
 * @property-read User|null $acknowledgedBy
 * @property-read User|null $resolvedBy
 * @property-read StaffMessage|null $resolutionMessage
 */
class StaffAlert extends Model
{
    public const string STATUS_OPEN = 'open';
    public const string STATUS_ACKNOWLEDGED = 'acknowledged';
    public const string STATUS_RESOLVED = 'resolved';

    protected $guarded = [];

    protected $dateFormat = StaffConversation::PRECISE_DATE_FORMAT;

    protected function casts(): array
    {
        return [
            'last_seen_at'    => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at'     => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'staff_message_id');
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function resolutionMessage(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'resolution_message_id');
    }

    public function isResolved(): bool
    {
        return $this->status === self::STATUS_RESOLVED;
    }

    /**
     * @return array{id: int, status: string, occurrences: int, last_seen_at: string, acknowledged_by: string|null, acknowledged_at: string|null, resolved_by: string|null, resolved_at: string|null, resolution_message_id: int|null, resolution_note: string|null}
     */
    public function summary(): array
    {
        return [
            'id'              => $this->id,
            'status'          => $this->status,
            'occurrences'     => $this->occurrences,
            'last_seen_at'    => $this->last_seen_at->toIso8601ZuluString(),
            'acknowledged_by' => $this->acknowledgedBy?->chatName(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601ZuluString(),
            'resolved_by'     => $this->resolved_at && !$this->resolved_by_user_id ? 'Aiku' : $this->resolvedBy?->chatName(),
            'resolved_at'     => $this->resolved_at?->toIso8601ZuluString(),
            'resolution_message_id' => $this->resolution_message_id,
            'resolution_note' => $this->resolutionMessage?->body,
        ];
    }
}
