<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Helpers\Media;
use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Models\Traits\HasImage;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int $staff_conversation_id
 * @property int|null $user_id
 * @property string|null $slack_ts
 * @property string|null $slack_user_id
 * @property \Illuminate\Support\Carbon|null $pinned_at
 * @property int|null $pinned_by_user_id
 * @property int|null $parent_id
 * @property string $body
 * @property int|null $format
 * @property array{name: string, size: int, mime: string}|null $file
 * @property array<int, array{media_id: int, name: string, size: int, mime: string, is_image: bool}>|null $attachments
 */
class StaffMessage extends Model implements HasMedia
{
    use SoftDeletes;
    use HasImage;
    use InteractsWithMedia;

    protected $guarded = [];

    protected $dateFormat = StaffConversation::PRECISE_DATE_FORMAT;

    protected function casts(): array
    {
        return [
            'mentions' => 'array',
            'voice'    => 'array',
            'file'     => 'array',
            'attachments' => 'array',
            'is_important' => 'boolean',
            'is_forwarded' => 'boolean',
            'pinned_at'    => 'datetime',
            'edited_at'    => 'datetime',
            'previous_bodies' => 'array',
            'format'          => 'integer',
        ];
    }

    public const string VOICE_COLLECTION = 'staff_chat_voice';

    public const string FILE_COLLECTION = 'staff_chat_files';

    public const array FILE_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'zip'];

    public const int FILE_MAX_KILOBYTES = 25600;

    public const array VIDEO_EXTENSIONS = ['mp4', 'm4v', 'mov', 'qt', 'webm', 'mkv', 'avi', '3gp', '3g2', 'mpeg', 'mpg', 'ogv', 'wmv', 'flv', 'ts', 'mts', 'm2ts'];

    public const int VIDEO_MAX_KILOBYTES = 102400;

    /**
     * A video is told by both its extension and the type the server reads in its first bytes, so a renamed file is not one.
     */
    public static function isVideo(?string $extension, ?string $mimeType): bool
    {
        return in_array(strtolower((string) $extension), self::VIDEO_EXTENSIONS, true)
            && (str_starts_with((string) $mimeType, 'video/') || $mimeType === 'application/mp4');
    }

    public const string ATTACHMENTS_COLLECTION = 'staff_chat_attachments';

    public const int MAX_ATTACHMENTS = 5;

    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'heic'];

    public const string VOICE_TRANSCRIBING = 'transcribing';

    public const string VOICE_TRANSCRIBED = 'transcribed';

    public const string VOICE_NOT_TRANSCRIBED = 'not_transcribed';

    public function isVoice(): bool
    {
        return $this->voice !== null;
    }

    public function isFile(): bool
    {
        return $this->file !== null;
    }

    public function hasImage(): bool
    {
        return $this->media_id !== null && !$this->isVoice() && !$this->isFile();
    }

    /**
     * Only its author edits or deletes a message, while they may still write in the conversation (HELP-5179). Calls,
     * voice messages (their text is a transcript), questions to Aiku, alert resolution notes and every message of a
     * task or other context conversation, where status lines are written in the person's name, stay as they are.
     */
    public function isChangeableBy(User $user): bool
    {
        return $this->user_id === $user->id
            && !$this->trashed()
            && $this->staff_call_id === null
            && !$this->isVoice()
            && !$this->question()->exists()
            && !$this->resolvedAlert()->exists()
            && $this->conversation->context_type === null
            && $this->conversation->canBeWrittenToBy($user)
            && !$this->conversation->isWriteClosedTo($user);
    }

    /**
     * Someone who left the conversation, or was taken out of a V·Team, keeps the messages up to then and nothing after.
     */
    public function isReadableBy(User $user): bool
    {
        $conversation = $this->conversation;
        if (!$conversation || !$conversation->canBeAccessedBy($user)) {
            return false;
        }
        $leftAt = $conversation->leftAtFor($user);

        return $leftAt === null || $this->created_at->lte($leftAt);
    }

    /**
     * One atomic update, so two people listening at once, or the transcript landing meanwhile, never lose each other's
     * write. The first listen time is kept.
     */
    public function markListenedBy(User $user): bool
    {
        $updated = DB::update(
            "update staff_messages set voice = voice || jsonb_build_object('listened', jsonb_build_object(?::text, ?::text) || coalesce(voice->'listened', '{}'::jsonb))
             where id = ? and voice is not null and not jsonb_exists(coalesce(voice->'listened', '{}'::jsonb), ?::text)",
            [(string) $user->id, now()->toIso8601String(), $this->id, (string) $user->id]
        );

        return $updated > 0;
    }

    /**
     * @return array<int, int>
     */
    public function voiceListenerIds(): array
    {
        return array_map('intval', array_keys($this->voice['listened'] ?? []));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(StaffConversation::class, 'staff_conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The Slack person who wrote a message brought from a detached channel, for authors who are not aiku users (INI-479).
     */
    public function slackAuthor(): BelongsTo
    {
        return $this->belongsTo(SlackUser::class, 'slack_user_id', 'slack_id');
    }

    public function authorName(): string
    {
        return $this->agentName()
            ?? $this->user?->chatName()
            ?? ($this->slackAuthor?->display_name ?: $this->slackAuthor?->real_name ?: $this->slackAuthor?->name)
            ?? __('Slack');
    }

    public function authorAvatar(): ?string
    {
        return $this->user_id ? null : $this->slackAuthor?->avatar_url;
    }

    /**
     * Tells authors apart when user_id is null: two Slack people who are not aiku users are never one run of messages.
     */
    public function authorKey(): string
    {
        if ($this->agentName() !== null) {
            return 'agent:'.$this->verbaQuestion->verba_agent_id;
        }

        return $this->user_id ? 'user:'.$this->user_id : 'slack:'.$this->slack_user_id;
    }

    /**
     * A Verba agent answers through the Aiku account; its answer, and the copy the asker shares, carry the agent's
     * name, so they read as the agent's own and never run into the messages Aiku itself wrote just before (INI-460).
     */
    public function agentName(): ?string
    {
        if (!$this->verba_question_id || !$this->user_id) {
            return null;
        }
        $question = $this->verbaQuestion;
        if ($question?->route !== VerbaQuestion::ROUTE_AGENT || $this->user?->username !== GetAikuAssistant::USERNAME) {
            return null;
        }

        return $question->agent?->name;
    }

    /**
     * Messages someone else wrote, Slack authors without an aiku user included (a bare != drops their null user_id).
     */
    public function scopeNotWrittenBy(Builder $query, int $userId): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull($query->qualifyColumn('user_id'))->orWhere($query->qualifyColumn('user_id'), '<>', $userId));
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(StaffMessage::class, 'parent_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(StaffMessageReaction::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(StaffMessageTranslation::class);
    }

    public function call(): BelongsTo
    {
        return $this->belongsTo(StaffCall::class, 'staff_call_id');
    }

    /**
     * The question this message asked @Aiku, if it did.
     */
    public function question(): HasOne
    {
        return $this->hasOne(VerbaQuestion::class);
    }

    /**
     * The question this message answers, if it is an answer of @Aiku or a person's assistant.
     */
    public function verbaQuestion(): BelongsTo
    {
        return $this->belongsTo(VerbaQuestion::class);
    }

    public function approval(): HasOne
    {
        return $this->hasOne(VerbaApproval::class);
    }

    public function alert(): HasOne
    {
        return $this->hasOne(StaffAlert::class);
    }

    public function resolvedAlert(): HasOne
    {
        return $this->hasOne(StaffAlert::class, 'resolution_message_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }
}
