<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Chat;

use App\Actions\Tasks\GetAikuAssistant;
use App\Models\Chat\StaffMessage;
use App\Models\Chat\VerbaApproval;
use App\Models\Chat\VerbaQuestion;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StaffMessage
 */
class StaffMessageResource extends JsonResource
{
    public const array RELATIONS = ['user', 'slackAuthor', 'translations', 'reactions', 'conversation', 'call.users', 'question.user', 'question.agent', 'verbaQuestion.user', 'verbaQuestion.agent', 'approval', 'parent.user', 'parent.slackAuthor', 'alert.acknowledgedBy', 'alert.resolvedBy', 'alert.resolutionMessage', 'resolvedAlert'];

    /**
     * A page of messages is parsed once (StaffMessageText), only while serving a web request: a queue worker keeps one
     * request object across jobs, where a prepared page could later answer for an edited message.
     */
    public static function collection($resource)
    {
        if (is_iterable($resource) && (!app()->runningInConsole() || app()->runningUnitTests())) {
            \App\Actions\Chat\Staff\Text\StaffMessageText::prepare(request(), $resource);
        }

        return parent::collection($resource);
    }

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

        $text     = \App\Actions\Chat\Staff\Text\StaffMessageText::of($this->resource, $request);
        $viewerId = \App\Actions\Chat\Staff\Text\StaffMessageText::viewerOf($request)?->id;

        $gifUrl = null;
        if (preg_match('#^https://\S+\.(gif|webp)$#i', (string) $this->body)) {
            $gifUrl = $this->body;
        }

        return [
            'id'                => $this->id,
            'conversation_ulid' => $this->conversation->ulid,
            'user_id'           => $this->user_id,
            'user_name'         => $this->resource->authorName(),
            'author_key'        => $this->resource->authorKey(),
            'user_avatar'       => $this->resource->authorAvatar(),
            'parent_id'         => $this->parent_id,
            'reply_to'          => \App\Actions\Chat\Staff\Text\StaffMessageText::quotedParent($this->resource) ? [
                'id'        => $this->parent->id,
                'user_id'   => $this->parent->user_id,
                'user_name' => $this->parent->authorName(),
                'text'      => \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish((string) $text['parent_plain']), 140) ?: match (true) {
                    $this->parent->isVoice()             => __('Voice message'),
                    $this->parent->isFile() || !empty($this->parent->attachments) => __('Attachment'),
                    $this->parent->hasImage()            => __('Image'),
                    default                              => '',
                },
            ] : null,
            'is_important'      => (bool) $this->is_important,
            'is_pinned'         => $this->pinned_at !== null,
            'is_forwarded'      => (bool) $this->is_forwarded,
            'is_edited'         => $this->edited_at !== null,
            'body'              => $text['body_for_old_apps'],
            'source'            => $this->staff_call_id ? null : $this->body,
            'format'            => $this->format,
            'nodes'             => $text['nodes'],
            'plain'             => $text['plain'],
            'mentions'          => $this->mentions ?? [],
            'mentioned_me'      => in_array($viewerId, $this->mentions ?? []),
            'language_id'       => $this->language_id,
            'translations'      => (object) $translations,
            'translation_nodes' => (object) $text['translations'],
            'reactions'         => $reactions,
            'image'             => $this->hasImage() ? $this->imageSources(0, 0, 'attachment') : null,
            'file'              => self::fileOf($this->resource),
            'attachments'       => self::attachmentsOf($this->resource),
            'voice'             => $this->isVoice() ? [
                'url'         => route('grp.chat.staff.messages.voice.show', $this->id),
                'duration'    => $this->voice['duration'] ?? null,
                'status'      => $this->voice['status'] ?? null,
                'listened_by' => $this->voiceListenerIds(),
            ] : null,
            'gif_url'           => $gifUrl,
            'call'              => $this->staff_call_id ? $this->call?->entrySummary() : null,
            'question'          => $this->question ? [
                'route'      => $this->question->route,
                'status'     => $this->question->status,
                'is_private' => $this->question->is_private_answer,
                'is_shared'  => $this->question->shared_message_id !== null,
                'asker'      => $this->question->user->chatName(),
                'agent'      => $this->question->agent?->name,
            ] : null,
            'assistant'         => $this->assistant(),
            'approval'          => $this->approval($viewerId),
            'alert'             => $this->resource->alert?->summary(),
            'is_alert_note'     => $this->resource->resolvedAlert !== null,
            'created_at'        => $this->created_at,
        ];
    }

    /**
     * Only its own person ever gets one, and the call itself only while it waits for them. Without a viewer this is a
     * broadcast built in a queue worker, which goes only to the personal channels of the direct chat with Aiku; left
     * out there, a translation or the expiry would take the card off the screen.
     *
     * @return array{ulid: string, status: string, tool: string, details: string|null}|null
     */
    private function approval(?int $viewerId): ?array
    {
        $approval = $this->resource->approval;
        if (!$approval || ($viewerId !== null && $approval->user_id !== $viewerId)) {
            return null;
        }
        $isPending = $approval->isPending();

        return [
            'ulid'    => $approval->ulid,
            'status'  => $approval->status === VerbaApproval::STATUS_PENDING && !$isPending ? VerbaApproval::STATUS_EXPIRED : $approval->status,
            'tool'    => $approval->tool,
            'details' => $isPending ? VerbaApproval::shown($approval->arguments['call'] ?? [], $approval->arguments['preview'] ?? null) : null,
        ];
    }

    /**
     * Marks every message of the Aiku account. An answer by a person's own assistant names that person, and only its
     * private copy can be shared.
     *
     * @return array{of: string|null, agent: string|null, share: string|null}|null
     */
    private function assistant(): ?array
    {
        if ($this->user?->username !== GetAikuAssistant::USERNAME) {
            return null;
        }
        $question = $this->verbaQuestion;

        return [
            'of'    => $question?->route === VerbaQuestion::ROUTE_OWN_ASSISTANT ? $question->user->chatName() : null,
            'agent' => $question?->agent?->name,
            'share' => $question && in_array($question->route, [VerbaQuestion::ROUTE_OWN_ASSISTANT, VerbaQuestion::ROUTE_AGENT], true) && $question->is_private_answer && $question->status === VerbaQuestion::STATUS_ANSWERED
                && $question->answer_message_id === $this->id && !$question->shared_message_id ? $question->ulid : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function attachmentsOf(StaffMessage $message): array
    {
        return collect($message->attachments ?? [])->values()->map(function (array $attachment, int $index) use ($message) {
            $url = route('grp.chat.staff.messages.attachments.show', ['staffMessage' => $message->id, 'index' => $index]);

            return [
                'id'            => $message->id.'-'.$index,
                'name'          => $attachment['name'] ?? __('File'),
                'type'          => strtoupper(pathinfo($attachment['name'] ?? '', PATHINFO_EXTENSION)) ?: null,
                'size'          => $attachment['size'] ?? null,
                'state'         => 'ready',
                'note'          => null,
                'is_image'      => (bool) ($attachment['is_image'] ?? false),
                'is_video'      => StaffMessage::isVideo(pathinfo($attachment['name'] ?? '', PATHINFO_EXTENSION), $attachment['mime'] ?? null),
                'mime'          => $attachment['mime'] ?? null,
                'opens_in_tab'  => ($attachment['mime'] ?? null) === 'application/pdf',
                'url'           => $url,
                'thumbnail_url' => ($attachment['is_image'] ?? false) ? $url : null,
                'external_url'  => null,
            ];
        })->all();
    }

    public static function fileOf(StaffMessage $message): ?array
    {
        if (!$message->isFile()) {
            return null;
        }

        return [
            'id'            => (string) $message->id,
            'name'          => $message->file['name'] ?? __('File'),
            'type'          => strtoupper(pathinfo($message->file['name'] ?? '', PATHINFO_EXTENSION)) ?: null,
            'size'          => $message->file['size'] ?? null,
            'state'         => 'ready',
            'note'          => null,
            'is_image'      => false,
            'is_video'      => StaffMessage::isVideo(pathinfo($message->file['name'] ?? '', PATHINFO_EXTENSION), $message->file['mime'] ?? null),
            'mime'          => $message->file['mime'] ?? null,
            'opens_in_tab'  => ($message->file['mime'] ?? null) === 'application/pdf',
            'url'           => route('grp.chat.staff.messages.file.show', $message->id),
            'thumbnail_url' => null,
            'external_url'  => null,
        ];
    }
}
