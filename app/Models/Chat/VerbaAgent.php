<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 17:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A named agent people mention in Verba (INI-460), answered by the Verba agents routine. It is a name and its
 * instructions, never a user: it has no permissions, and every look-up for a question runs as the person who asked.
 *
 * @property int $id
 * @property int $group_id
 * @property string $handle
 * @property string $name
 * @property string|null $instructions
 * @property bool $is_on
 * @property array<int, string>|null $lookups null: every look-up of RunVerbaLookup::TOOLS; a list: only those
 * @property array<int, int>|null $staff_conversation_ids null: answers in every chat; a list: only in those V·Desks
 */
class VerbaAgent extends Model
{
    /** The account the Verba agents routine signs in with: no permissions, and only /mcp/verba-agents lets it in */
    public const string ROUTINE_USERNAME = 'verba-agents';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (VerbaAgent $agent) {
            $agent->handle = Str::lower(trim($agent->handle));
            if (!preg_match('/^[a-z][a-z0-9]{2,30}$/', $agent->handle) || Str::startsWith($agent->handle, 'aiku')
                || User::where('group_id', $agent->group_id)->whereRaw('lower(username) = ?', [$agent->handle])->exists()) {
                throw new InvalidArgumentException('A handle is 3 to 31 letters and digits, never Aiku and never the username of a person.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_on'                  => 'boolean',
            'lookups'                => 'array',
            'staff_conversation_ids' => 'array',
        ];
    }

    public function answersIn(int $staffConversationId): bool
    {
        return $this->staff_conversation_ids === null || in_array($staffConversationId, $this->staff_conversation_ids, true);
    }

    /**
     * The agent a message mentions, only while a routine can answer: without one, or while Claude refuses every one of
     * them, the question would wait for nothing.
     */
    public static function mentionedIn(string $body, int $groupId, int $staffConversationId): ?self
    {
        if (!str_contains($body, '@')) {
            return null;
        }

        $agent = self::where('group_id', $groupId)->where('is_on', true)->orderBy('id')->get()
            ->first(fn (self $agent) => $agent->answersIn($staffConversationId) && preg_match('/(?<![\pL\pN._@-])@'.preg_quote($agent->handle, '/').'(?![\pL\pN_-]|\.[\pL\pN])/iu', $body) === 1);

        return $agent && ClaudeRoutine::where('group_id', $groupId)->where('job', ClaudeRoutineJobEnum::VERBA_AGENTS)->where('is_on', true)->whereNull('stopped_at')
            ->where(fn ($routine) => $routine->whereNull('retry_after_at')->orWhere('retry_after_at', '<=', now()))->exists()
            ? $agent
            : null;
    }
}
