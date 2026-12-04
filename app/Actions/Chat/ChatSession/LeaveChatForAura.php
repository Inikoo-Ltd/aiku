<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Enums\CRM\Livechat\ChatActorTypeEnum;
use App\Enums\CRM\Livechat\ChatAssignmentStatusEnum;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\Chat\ChatAgent;
use App\Models\Chat\ChatSession;
use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * INI-646: an email opened before Aura drafted it waited 30 minutes for her, so staff typed it by hand.
 * Leaving it for Aura puts it back as unopened and released, and the next normal CS run claims it.
 * A held email is released; an untaken one is left as it is. Either way a released event with reason
 * left_for_aura is stored, which is what the button's use is measured by.
 */
class LeaveChatForAura
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public const string CAUSE = 'left_for_aura';

    public static function auraWillDraft(ChatSession $chatSession): bool
    {
        return $chatSession->channel === ChatChannelEnum::EMAIL
            && in_array($chatSession->status, [ChatSessionStatusEnum::ACTIVE, ChatSessionStatusEnum::WAITING], true)
            && !$chatSession->is_spam && !$chatSession->is_rubbish && !$chatSession->is_carrier && !$chatSession->is_colleague
            && (bool) $chatSession->shop?->send_chat_ai_suggestions
            && ClaudeRoutineJobEnum::NORMAL->gapMinutes(now()->addMinutes(15)) !== null;
    }

    public function handle(ChatSession $chatSession, ChatAgent $agent): void
    {
        if ($chatSession->assignments()->where('status', ChatAssignmentStatusEnum::ACTIVE->value)->exists()) {
            ReleaseChatSession::make()->handle($chatSession, $agent, __('Left for Aura'), self::CAUSE);
        } else {
            StoreChatEvent::make()->handle(
                chatSession: $chatSession,
                eventType: ChatEventTypeEnum::RELEASED,
                actorType: ChatActorTypeEnum::AGENT,
                actorId: $agent->id,
                payload: [
                    'from_agent_id'   => $agent->id,
                    'from_agent_name' => $agent->user?->contact_name,
                    'reason'          => self::CAUSE,
                    'note'            => __('Left for Aura'),
                    'timestamp'       => now()->toISOString(),
                ]
            );
        }

        MarkChatSessionAsUnread::make()->handle($chatSession);
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function asController(?string $organisation, ChatSession $chatSession): JsonResponse
    {
        $agent = $this->getAuthorisedChatAgent($chatSession);

        if (!$agent || !$this->userCanDisposeOfChat($agent->user, $chatSession)) {
            return response()->json(['success' => false, 'message' => $agent ? $this->chatHeldByAnotherAgentMessage($chatSession) : __('Only agents of this shop can leave a conversation for Aura')], 403);
        }

        $refused = match (true) {
            !self::auraWillDraft($chatSession) => __('Aura is not drafting emails for this shop right now'),
            $chatSession->last_agent_message_at && $chatSession->last_agent_message_at >= $chatSession->last_visitor_message_at => __('This email is already answered'),
            DraftChatReply::freshAssistantDraftWaiting($chatSession) => __('Aura has already suggested a reply'),
            !$chatSession->newQuery()->whereKey($chatSession->id)->notSettledByAikuSinceCustomerWrote()->exists() => __('Aura has already looked at this email, or someone left a note on it'),
            default => null,
        };

        if ($refused) {
            return response()->json(['success' => false, 'message' => $refused], 422);
        }

        $this->handle($chatSession, $agent);

        return response()->json(['success' => true]);
    }
}
