<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 30 Jun 2026 21:08:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Chat\WithChatSessionReadAuthorisation;
use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Models\Chat\ChatAgent;
use App\Models\Chat\ChatSession;
use App\Models\CRM\WebUser;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class GetChatActivity
{
    use WithChatSessionReadAuthorisation;
    use AsAction;

    public function handle(ChatSession $chatSession): array
    {
        try {
            $events = $chatSession->chatEvents()
                ->whereIn('event_type', [
                    ChatEventTypeEnum::OPEN,
                    ChatEventTypeEnum::TRANSFER_TO_AGENT,
                    ChatEventTypeEnum::PRIORITY,
                    ChatEventTypeEnum::CLOSE,
                    ChatEventTypeEnum::GUEST_PROFILE,
                    ChatEventTypeEnum::REOPEN,
                    ChatEventTypeEnum::TICKET,
                    ChatEventTypeEnum::SPAM,
                    ChatEventTypeEnum::NOT_SPAM,
                    ChatEventTypeEnum::PHONE_CALL,
                ])
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($event) use ($chatSession) {
                    return $this->formatEvent($event, $chatSession);
                });

            return [
                'success' => true,
                'events' => $events,
                'chat_session' => $chatSession
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Failed to get chat activity',
                'error' => $e->getMessage(),
            ];
        }
    }

    public function asController(ChatSession $chatSession)
    {
        return $this->handle($chatSession);
    }


    private function formatEvent($event, $chatSession): array
    {
        $formatted = [
            'id' => $event->id,
            'event_type' => $event->event_type->value,
            'event_label' => ChatEventTypeEnum::labels()[$event->event_type->value] ?? $event->event_type->value,
            'event_icon' => ChatEventTypeEnum::stateIcon()[$event->event_type->value] ?? [],
            'created_at' => $event->created_at,
            'created_at_formatted' => $event->created_at->format('Y-m-d H:i:s'),
            'created_at_relative' => $event->created_at->diffForHumans(),
            'actor' => null,
            'details' => [],
        ];

        if ($event->actor_type) {
            $actor = [
                'id' => null,
                'name' => 'System',
                'type' => $event->actor_type->value,
            ];

            switch ($event->actor_type->value) {
                case ChatActorTypeEnum::GUEST->value:
                    $actor['id'] = null;
                    $actor['name'] = ($this->isEmail($chatSession) ? data_get($chatSession->metadata, 'email_from') : null) ?? $chatSession->guest_identifier ?? 'Guest';
                    break;

                case ChatActorTypeEnum::AGENT->value:
                    $chatAgent = ChatAgent::with(['user'])->find($event->actor_id);

                    if ($chatAgent) {
                        $actor['id'] = $chatAgent->id;
                        $actor['name'] = $chatAgent->user->contact_name ??
                            'Agent';
                        $actor['user_id'] = $chatAgent->user_id;
                    } else {
                        $actor['id'] = null;
                        $actor['name'] = null;
                    }
                    break;

                case ChatActorTypeEnum::USER->value:
                    $webUser = WebUser::find($event->actor_id);
                    if ($webUser) {
                        $actor['id'] = $webUser->id;
                        $actor['name'] = $webUser->contact_name ??
                            $webUser->username ??
                            'User';
                    } else {
                        $actor['id'] = null;
                        $actor['name'] = null;
                    }
                    break;

                case ChatActorTypeEnum::SYSTEM->value:
                    $actor['id'] = null;
                    $actor['name'] = 'System';
                    break;
            }

            $formatted['actor'] = $actor;
        }

        switch ($event->event_type) {
            case ChatEventTypeEnum::OPEN:
                $formatted['details'] = $this->formatOpenEvent($event, $chatSession);
                break;

            case ChatEventTypeEnum::TRANSFER_TO_AGENT:
                $formatted['details'] = $this->formatTransferEvent($event);
                break;

            case ChatEventTypeEnum::PRIORITY:
                $formatted['details'] = $this->formatPriorityEvent($event);
                break;

            case ChatEventTypeEnum::CLOSE:
                $formatted['details'] = $this->formatCloseEvent();
                break;

            case ChatEventTypeEnum::GUEST_PROFILE:
                $formatted['details'] = $this->formatGuestProfileEvent($event, $chatSession);
                break;

            case ChatEventTypeEnum::REOPEN:
                $formatted['details'] = $this->formatReopenEvent($event);
                break;

            case ChatEventTypeEnum::TICKET:
                $formatted['details'] = $this->formatTicketEvent($event);
                break;

            case ChatEventTypeEnum::SPAM:
                $formatted['details'] = ['description' => __('Chat session was marked as spam')];
                break;

            case ChatEventTypeEnum::NOT_SPAM:
                $formatted['details'] = ['description' => __('Chat session was removed from spam')];
                break;

            case ChatEventTypeEnum::PHONE_CALL:
                $formatted['details'] = $this->formatPhoneCallEvent($event);
                break;
        }

        if ($this->isEmail($chatSession) && isset($formatted['details']['description'])) {
            $formatted['details']['description'] = match ($event->event_type) {
                ChatEventTypeEnum::OPEN              => __('Email conversation was created'),
                ChatEventTypeEnum::CLOSE             => __('Email conversation was closed'),
                ChatEventTypeEnum::REOPEN            => __('Email conversation was reopened'),
                ChatEventTypeEnum::SPAM              => __('Email conversation was marked as spam'),
                ChatEventTypeEnum::NOT_SPAM          => __('Email conversation was removed from spam'),
                ChatEventTypeEnum::TRANSFER_TO_AGENT => __('Email conversation was transferred'),
                ChatEventTypeEnum::PRIORITY          => __('Email conversation priority was updated to :priority', ['priority' => $formatted['details']['priority']]),
                default                              => $formatted['details']['description'],
            };
        }

        return $formatted;
    }

    private function isEmail(ChatSession $chatSession): bool
    {
        return $chatSession->channel === ChatChannelEnum::EMAIL;
    }

    private function formatPhoneCallEvent($event): array
    {
        $payload = $event->payload ?? [];

        return [
            'description'      => __('Phone call with :name', ['name' => Arr::get($payload, 'contact_name') ?: __('this contact')]),
            'notes'            => Arr::get($payload, 'notes'),
            'duration_seconds' => Arr::get($payload, 'duration_seconds'),
            'agent_name'       => Arr::get($payload, 'agent_name'),
        ];
    }

    private function formatReopenEvent($event): array
    {
        return [
            'description' => __('Chat session was reopened'),
        ];
    }

    private function formatTicketEvent($event): array
    {
        $payload = $event->payload ?? [];

        return [
            'description'   => __('Ticket :reference created', ['reference' => Arr::get($payload, 'key', '')]),
            'ticket_key'    => Arr::get($payload, 'key'),
            'ticket_url'    => Arr::get($payload, 'url'),
            'summary'       => Arr::get($payload, 'summary'),
            'priority_name' => Arr::get($payload, 'priority_name'),
        ];
    }


    private function formatGuestProfileEvent($event, ChatSession $chatSession): array
    {
        $payload = $event->payload ?? [];

        return [
            'description' => __('Guest profile was submitted'),
            'name' => $payload['name'] ?? 'Unknown Name',
            'email' => $payload['email'] ?? 'Unknown Email',
            'phone' => $payload['phone'] ?? 'Unknown Phone',
            'guest_identifier' => $chatSession->guest_identifier ?? 'Guest',
        ];
    }

    private function formatOpenEvent($event, ChatSession $chatSession): array
    {
        $payload = $event->payload ?? [];

        return [
            'description' => __('Chat session was created'),
            'is_guest' => $payload['is_guest'] ?? false,
            'ip_address' => $payload['ip_address'] ?? 'Unknown IP',
            'guest_identifier' => $chatSession->guest_identifier ?? 'Guest',
        ];
    }

    private function formatPriorityEvent($event): array
    {
        $payload = $event->payload ?? [];
        $values = $payload['values'] ?? [];
        $priority = $values['priority'] ?? 'unknown';

        return [
            'description' => __('Chat session priority was updated to :priority', ['priority' => $priority]),
            'priority' => $priority,
            'priority_previous' => $payload['priority_previous'] ?? '',
            'priority_current' => $payload['priority_current'] ?? '',

        ];
    }


    private function formatCloseEvent(): array
    {
        return [
            'description' => __('Chat session was closed'),
        ];
    }

    private function formatTransferEvent($event): array
    {
        $payload = $event->payload ?? [];
        $agentIds = array_filter([
            $payload['from_agent_id'] ?? null,
            $payload['to_agent_id'] ?? null,
        ]);

        $agents = ChatAgent::with(['user'])
            ->whereIn('id', $agentIds)
            ->get()
            ->keyBy('id');

        $getName = fn ($id) => $agents[$id]?->user?->contact_name
            ?? $agents[$id]?->user?->name
            ?? 'Agent';

        return [
            'description' => __('Chat session was transferred'),
            'from_agent_name' => $getName($payload['from_agent_id'] ?? null),
            'to_agent_name' => $getName($payload['to_agent_id'] ?? null),
        ];
    }




    public function jsonResponse($result): JsonResponse
    {

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'An error occurred',
                'error' =>  $result['error'] ?? 'Exception'
            ], 400);
        }

        $events = $result['events'];
        $chatSession = $result['chat_session'];

        return response()->json([
            'success' => true,
            'data' => [
                'chat_session' => [
                    'id' => $chatSession->id,
                    'ulid' => $chatSession->ulid,
                ],
                'activities' => $events->values()->toArray(),
            ]
        ]);
    }
}
