<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 11:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What happened to a V·Desk's members and access, and who did it (INI-703): created, invited, joined, left, opened,
 * made_private, and from INI-761 kicked (removed by its creator), members_invite, creator_invites, photo_changed and
 * photo_removed. This is what answers "why is this open" and "who added them".
 *
 * @property int $id
 * @property int $staff_conversation_id
 * @property int|null $actor_user_id
 * @property int|null $subject_user_id
 * @property string $kind
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read User|null $actor
 * @property-read User|null $subject
 */
class StaffConversationEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function record(StaffConversation $conversation, string $kind, ?User $actor, ?User $subject = null): void
    {
        self::create([
            'staff_conversation_id' => $conversation->id,
            'actor_user_id'         => $actor?->id,
            'subject_user_id'       => $subject?->id,
            'kind'                  => $kind,
            'created_at'            => now()->format(StaffConversation::PRECISE_DATE_FORMAT),
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
