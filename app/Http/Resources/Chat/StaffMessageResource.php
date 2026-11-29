<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Chat;

use App\Models\Chat\StaffMessage;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffMessage
 */
class StaffMessageResource extends JsonResource
{
    public function toArray($request): array
    {
        $translations = [];
        foreach ($this->translations as $translation) {
            $translations[$translation->language_id] = $translation->body;
        }

        $reactions = [];
        foreach ($this->reactions as $reaction) {
            $reactions[$reaction->emoji][] = $reaction->user_id;
        }

        $gifUrl = null;
        if (preg_match('#^https://\S+\.(gif|webp)$#i', (string) $this->body)) {
            $gifUrl = $this->body;
        }

        return [
            'id'                => $this->id,
            'conversation_ulid' => $this->conversation->ulid,
            'user_id'           => $this->user_id,
            'user_name'         => $this->user->chatName(),
            'parent_id'         => $this->parent_id,
            'body'              => $this->staff_call_id ? \App\Models\Chat\StaffCall::entryText($this->body) : $this->body,
            'mentions'          => $this->mentions ?? [],
            'mentioned_me'      => in_array($request?->user()?->id ?? auth()->id(), $this->mentions ?? []),
            'language_id'       => $this->language_id,
            'translations'      => $translations,
            'reactions'         => $reactions,
            'image'             => $this->media_id && !$this->isVoice() ? $this->imageSources(0, 0, 'attachment') : null,
            'voice'             => $this->isVoice() ? [
                'url'         => route('grp.chat.staff.messages.voice.show', $this->id),
                'duration'    => $this->voice['duration'] ?? null,
                'status'      => $this->voice['status'] ?? null,
                'listened_by' => $this->voiceListenerIds(),
            ] : null,
            'gif_url'           => $gifUrl,
            'call'              => $this->staff_call_id ? $this->call?->entrySummary() : null,
            'created_at'        => $this->created_at,
        ];
    }
}
