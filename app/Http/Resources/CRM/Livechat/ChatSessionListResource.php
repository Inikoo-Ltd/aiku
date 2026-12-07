<?php

namespace App\Http\Resources\CRM\Livechat;

use App\Actions\Chat\ChatSession\GetChatAssistantTranscript;
use App\Enums\CRM\Livechat\ChatTopicEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Models\Chat\ChatMessage;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class ChatSessionListResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request): array
    {
        $lastMessage = null;
        if ($this->relationLoaded('messages') && $this->messages->isNotEmpty()) {
            $lastMessage = $this->messages->first();
        }

        $sessionIsClosed = $this->status === ChatSessionStatusEnum::CLOSED;
        $assignmentStatus = $sessionIsClosed
            ? ChatAssignmentStatusEnum::RESOLVED->value
            : ChatAssignmentStatusEnum::ACTIVE->value;

        $activeAssignment = null;
        if ($this->relationLoaded('assignments')) {
            $filtered = $this->assignments->where('status', $assignmentStatus);
            $activeAssignment = $sessionIsClosed
                ? $filtered->sortByDesc('updated_at')->first()
                : $filtered->first();
        }

        $guestProfile = null;
        if ($this->relationLoaded('chatEvents') && $this->chatEvents->isNotEmpty()) {
            $result = $this->chatEvents->first();
            if ($result && !empty($result->payload)) {
                $payload = $result->payload;
                $guestProfile = [
                    'name' => $payload['name'] ?? null,
                    'email' => $payload['email'] ?? null,
                    'phone' => $payload['phone'] ?? null,
                ];
            }
        }

        $webUser = $this->web_user_id ? $this->webUser : null;

        $shop = $this->shop_id ? $this->shop : null;

        $aiSummary = null;
        if (isset($this->metadata['ai_summary'])) {
            $summaryData = $this->metadata['ai_summary'];
            $aiSummary = [
                'summary'     => Arr::get($summaryData, 'summary'),
                'key_points'  => Arr::get($summaryData, 'key_points', []),
                'sentiment'   => Arr::get($summaryData, 'sentiment', 'neutral'),
                'status'      => Arr::get($summaryData, 'status'),
                'topic'       => $this->topic,
                'topic_label' => ChatTopicEnum::tryFrom((string) $this->topic)?->label(),
            ];
        }

        return [
            'ulid' => $this->ulid,
            'channel' => $this->channel?->value ?? 'website',
            'customer_language' => ($this->activeUserLanguage ?? $this->userLanguage)?->only(['code', 'name']),
            'status' => $this->status,
            'is_spam' => (bool) $this->is_spam,
            'is_rubbish' => (bool) $this->is_rubbish,
            'rubbish_reason' => $this->rubbish_reason
                ? \App\Enums\CRM\Livechat\ChatIgnoreReasonEnum::from($this->rubbish_reason)->label()
                : null,
            'customer_suggestion' => \App\Actions\Chat\ChatSession\SuggestChatSessionCustomer::forList($this->resource),
            'noise' => \App\Actions\Chat\ChatSession\ClassifyChatSessionNoise::forList($this->resource),
            'claim' => \App\Actions\Chat\ChatSession\GetChatClaimDetails::forList($this->resource),
            'promise' => \App\Actions\Chat\ChatSession\GetChatReplyPromise::forList($this->resource),
            'urgent'  => \App\Actions\Chat\ChatSession\FlagUrgentChatRequest::current($this->resource),
            'assistant_hand_over' => GetChatAssistantTranscript::forList($this->resource),
            'labels'  => $this->relationLoaded('labels') ? $this->labels->map(fn ($label) => ['id' => $label->id, 'name' => $label->name, 'colour' => $label->colour])->values() : [],
            'waiting_until' => \App\Actions\Chat\ChatSession\WaitForCustomerReply::until($this->resource),
            'is_unanswered' => $this->last_visitor_message_at && (!$this->last_agent_message_at || $this->last_visitor_message_at > $this->last_agent_message_at),
            'customer_presence' => \App\Actions\Chat\ChatSession\TrackChatCustomerPresence::current($this->resource),
            'is_highlighted' => (bool) $this->is_highlighted,
            'reply_draft' => $this->relationLoaded('replyDrafts') && ($draft = $this->replyDrafts->sortByDesc('updated_at')->first())
                ? ['name' => $draft->writerName(), 'user_id' => $draft->chatAgent?->user_id]
                : null,
            'has_attachments' => (bool) ($this->has_attachments ?? false),
            'has_aura_draft' => (bool) ($this->has_aura_draft ?? false),
            'aura_will_draft' => \App\Actions\Chat\ChatSession\LeaveChatForAura::auraWillDraft($this->resource),
            'guest_identifier' => $this->guest_identifier,
            'created_at' => $this->created_at,
            'priority' => $this->priority,
            'contact_name' => $webUser?->customer?->contact_name
                ?? $webUser?->contact_name
                ?? $webUser?->username
                ?? Arr::get($this->metadata ?? [], 'name')
                ?? Arr::get($guestProfile ?? [], 'name')
                ?? $this->guest_identifier
                ?? 'Guest',
            'last_message' => $lastMessage ? [
                'message' => $this->truncateMessage($lastMessage->original_text ?? $lastMessage->message_text),
                'sender_type' => $lastMessage->sender_type,
                'created_at' => $lastMessage->created_at,
                'is_read' => $lastMessage->is_read,
            ] : [
                'message' => 'No messages yet',
                'sender_type' => null,
                'created_at' => null,
                'is_read' => true,
            ],
            'metadata' => $this->metadata ?? [],

            'web_user' => $webUser ? [
                'id' => $webUser->id,
                'name' => $webUser->contact_name,
                // The customer's own id, so the name can be followed through the majordomo
                // redirect, which knows whether they belong to a shop or to a fulfilment.
                'customer_id' => $webUser->customer?->id,
                'slug' => $webUser->customer?->slug,
                'email' => $webUser->customer?->email,
                'phone' => $webUser->customer?->phone,
                'organisation' => $webUser->customer?->organisation?->name,
                'organisation_slug' => $webUser->customer?->organisation?->slug,
                'shop' => $webUser->customer?->shop?->name,
                'shop_slug' => $webUser->customer?->shop?->slug,
                'image' => !blank($webUser->image_id)
                    ? $webUser->imageSources(320, 320)
                    : [
                        'original' => '/retina-default-user.svg'
                    ],
            ] : null,

            'shop' => $shop ? [
                'id' => $shop->id,
                'code' => $shop->code,
                'name' => $shop->name,
                'slug' => $shop->slug,
                'domain' => $shop->website?->domain,
                'language' => $shop->language?->code,
            ] : null,

            'organisation' => $shop ? [
                'id' => $shop->organisation->id,
                'name' => $shop->organisation->name,
                'slug' => $shop->organisation->slug,

            ] : null,

            'guest_profile' => $guestProfile ? [
                'name' => $guestProfile['name'],
                'email' => $guestProfile['email'],
                'phone' => $guestProfile['phone'],
                'image' => [
                    'original' => '/retina-default-user.svg'
                ]
            ] : null,

            'open_tickets_count'     => (int) ($this->open_tickets_count ?? 0),
            'blocking_tickets_count' => (int) ($this->blocking_tickets_count ?? 0),
            'open_tasks'             => $this->relationLoaded('staffTasks') ? $this->staffTasks->map(fn (StaffTask $task) => [
                'reference' => $task->reference,
                'subject'   => $task->subject,
                'who'       => $task->assignee?->chatName() ?? StaffTask::departmentLabel((string) $task->department),
                'url'       => route('grp.tasks.index', ['task' => $task->reference]),
            ])->values()->all() : [],

            'can_dispose'    => \App\Actions\Chat\CanDisposeOfChat::run($request->user(), $this->resource),
            'can_move_to_couriers' => \App\Actions\Chat\ChatSession\MoveChatSessionToCouriers::make()->userMayMove($request->user(), $this->resource),
            'can_move_to_shop'     => \App\Actions\Chat\ChatSession\MoveChatSessionToShop::make()->userMayMove($request->user(), $this->resource),
            'can_forward_by_email' => \App\Actions\Chat\ChatSession\ForwardChatSessionByEmail::make()->userMayForward($request->user(), $this->resource),

            'assigned_agent' => $activeAssignment ? [
                'id'      => $activeAssignment->chatAgent?->id,
                'user_id' => $activeAssignment->chatAgent?->user_id,
                'name'    => $activeAssignment->chatAgent?->user?->contact_name,
            ] : null,

            'unread_count' => $this->unread_count ?? ChatMessage::where('chat_session_id', $this->id)
                ->where('is_read', false)
                ->whereIn('sender_type', [
                    ChatSenderTypeEnum::GUEST->value,
                    ChatSenderTypeEnum::USER->value,
                ])
                ->count(),

            'message_count' => $this->relationLoaded('messages')
                ? $this->messages->count()
                : 0,
            'duration' => $this->closed_at
                ? $this->created_at->diffForHumans($this->closed_at, true)
                : null,

            'ai_summary' => $aiSummary,
        ];
    }

    protected function truncateMessage($message, $length = 50)
    {
        return Str::limit($message, $length, '...');
    }
}
