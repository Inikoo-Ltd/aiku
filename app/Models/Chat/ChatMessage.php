<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:07:06 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSpamRescueKindEnum;
use App\Models\Helpers\Language;
use App\Models\Helpers\Media;
use App\Models\Traits\HasImage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use App\Models\Traits\HasSearch;

/**
 * @property int $id
 * @property int|null $chat_session_id
 * @property ChatMessageTypeEnum $message_type
 * @property ChatSenderTypeEnum $sender_type
 * @property int|null $sender_id
 * @property string|null $message_text
 * @property int|null $media_id
 * @property bool $is_read
 * @property \Illuminate\Support\Carbon|null $delivered_at
 * @property \Illuminate\Support\Carbon|null $read_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $original_language_id
 * @property string|null $original_text
 * @property array<array-key, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $edited_at
 * @property bool|null $is_ai_generated
 * @property bool|null $is_validated
 * @property bool $is_rescued_from_spam
 * @property ChatSpamRescueKindEnum|null $spam_rescue_kind
 * @property bool $is_possible_scam
 * @property-read Media|null $attachment
 * @property-read \App\Models\Chat\ChatSession|null $chatSession
 * @property-read Media|null $image
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $images
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, Media> $media
 * @property-read Language|null $originalLanguage
 * @property-read Model|\Eloquent|null $sender
 * @property-read Media|null $seoImage
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Chat\ChatMessageTranslation> $translations
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage fromSenderType(\App\Enums\CRM\Livechat\ChatSenderTypeEnum $senderType)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage textMessages()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage unread()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ChatMessage withoutTrashed()
 * @mixin \Eloquent
 */
class ChatMessage extends Model implements HasMedia
{
    use HasSearch;
    use HasFactory;
    use SoftDeletes;
    use HasImage;
    use InteractsWithMedia;

    public const string AURA = 'aura';

    public const string AURA_NAME = 'Aura';

    protected $table = 'chat_messages';

    protected $casts = [
        'message_type' => ChatMessageTypeEnum::class,
        'sender_type' => ChatSenderTypeEnum::class,
        'is_ai_generated' => 'boolean',
        'is_validated' => 'boolean',
        'is_read' => 'boolean',
        'is_rescued_from_spam' => 'boolean',
        'spam_rescue_kind' => ChatSpamRescueKindEnum::class,
        'is_possible_scam' => 'boolean',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'edited_at' => 'datetime',
        'deleted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $guarded = [];


    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class);
    }


    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'media_id');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Media>
     */
    public function attachedFiles(): \Illuminate\Support\Collection
    {
        return $this->media
            ->whereIn('collection_name', ['chat_images', 'chat_attachments'])
            ->sortBy('order_column')
            ->values();
    }


    public function sender(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'sender_type', 'sender_id');
    }
    public function getSenderNameAttribute(): ?string
    {
        if (array_key_exists('sender_name', $this->attributes)) {
            return $this->attributes['sender_name'];
        }

        if ($this->isSignedByAura()) {
            return self::AURA_NAME;
        }

        if ($this->sender_type === ChatSenderTypeEnum::AGENT && $this->sender_id) {
            $chatAgent = ChatAgent::with('user')->find($this->sender_id);

            return $chatAgent?->user?->contact_name ?? $chatAgent?->user?->username;
        }

        return null;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(ChatMessageTranslation::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class);
    }
    public function originalLanguage(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'original_language_id');
    }


    public function markAsDelivered(): void
    {
        if (!$this->delivered_at) {
            $this->update(['delivered_at' => now()]);
        }
    }


    public function markAsRead(): void
    {
        if (!$this->is_read) {
            $this->update([
                'is_read' => true,
                'read_at' => now()
            ]);
        }
    }


    public function isFromUser(): bool
    {
        return $this->sender_type === ChatSenderTypeEnum::USER;
    }

    /**
     *
     */
    public function isFromGuest(): bool
    {
        return $this->sender_type === ChatSenderTypeEnum::GUEST;
    }


    public function isFromAgent(): bool
    {
        return $this->sender_type === ChatSenderTypeEnum::AGENT;
    }


    public function isSignedByAura(): bool
    {
        return $this->sender_type === ChatSenderTypeEnum::AGENT && ($this->metadata['signed_by'] ?? null) === self::AURA;
    }


    public function isFromAI(): bool
    {
        return $this->sender_type === ChatSenderTypeEnum::AI;
    }


    public function isText(): bool
    {
        return $this->message_type === ChatMessageTypeEnum::TEXT;
    }


    public function isImage(): bool
    {
        return $this->message_type === ChatMessageTypeEnum::IMAGE;
    }


    public function isFile(): bool
    {
        return $this->message_type === ChatMessageTypeEnum::FILE;
    }


    public function isVerifiableCustomerImage(): bool
    {
        return $this->isImage()
            && $this->media_id !== null
            && ($this->isFromGuest() || $this->isFromUser());
    }


    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }


    public function scopeFromSenderType($query, ChatSenderTypeEnum $senderType)
    {
        return $query->where('sender_type', $senderType);
    }


    public function scopeTextMessages($query)
    {
        return $query->where('message_type', ChatMessageTypeEnum::TEXT);
    }

    public function toSearchableArray(): array
    {
        $shop = $this->chatSession?->shop;

        return [
            'id'              => (string)$this->id,
            'group_id'        => $shop?->group_id,
            'organisation_id' => $shop?->organisation_id,
            'shop_id'         => $shop?->id,
            'message'         => (string)$this->message_text,
            'subject'         => (string)($this->metadata['email_subject'] ?? ''),
            'sender_type'     => $this->sender_type->value,
            'created_at'      => $this->created_at?->timestamp ?? 0,
        ];
    }

    public function typesenseSearchParameters(): array
    {
        return ['infix' => 'fallback,fallback'];
    }

}
