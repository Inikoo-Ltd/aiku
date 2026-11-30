<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A V·Team vote on its name, its crest or the independence of one organisation: options are added for a day, then
 * voted on for a day. Most votes wins, however few voted; a tie or "keep as it is" changes nothing.
 */
class StaffTeamReferendum extends Model
{
    public const string NAME = 'name';

    public const string CREST = 'crest';

    public const string INDEPENDENCE = 'independence';

    public const array KINDS = [self::NAME, self::CREST, self::INDEPENDENCE];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'proposals_close_at' => 'datetime',
            'votes_close_at'     => 'datetime',
            'decided_at'         => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(StaffConversation::class, 'staff_conversation_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposer_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(StaffTeamReferendumOption::class)->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(StaffTeamReferendumVote::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('decided_at');
    }

    public function isTakingOptions(): bool
    {
        return $this->decided_at === null && now()->lt($this->proposals_close_at);
    }

    public function isVoting(): bool
    {
        return $this->decided_at === null && now()->gte($this->proposals_close_at) && now()->lt($this->votes_close_at);
    }
}
