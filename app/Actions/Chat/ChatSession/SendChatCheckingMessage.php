<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 22:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Chat\MetaChatSession\SendMetaChatGreeting;
use App\Actions\Chat\MetaChatSession\SendMetaChatMessage;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ChatMessageTypeEnum;
use App\Enums\CRM\Livechat\ChatSenderTypeEnum;
use App\Models\Chat\ChatSession;
use App\Models\Chat\MetaChatSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * One click while Aura's draft is on its way: tells the customer on website chat or WhatsApp that
 * somebody is checking, and takes the chat for the agent who said so. Sent as the system, so it counts
 * neither as an agent's reply nor as the customer being answered: a staff message would stop Aura's
 * draft (HELP-5336). Fixed words in the customer's language, once until an agent has replied.
 */
class SendChatCheckingMessage
{
    use AsAction;
    use WithChatAgentAuthorisation;

    public const string SENT_KEY = 'checking_message_sent_at';

    public static function canSend(ChatSession|MetaChatSession $chatSession): bool
    {
        if ($chatSession instanceof ChatSession && $chatSession->channel !== ChatChannelEnum::WEBSITE) {
            return false;
        }

        $sentAt = data_get($chatSession->metadata, self::SENT_KEY);

        return (!$sentAt || ($chatSession->last_agent_message_at && Carbon::parse($chatSession->last_agent_message_at)->gt(Carbon::parse($sentAt))))
            && $chatSession->auraDraftExpectedAt() !== null;
    }

    public function handle(ChatSession|MetaChatSession $chatSession): bool
    {
        $text = __('One moment please, we are checking this for you.', [], $this->customerLanguageCode($chatSession));

        if ($chatSession instanceof MetaChatSession) {
            return SendMetaChatGreeting::run($chatSession, $text, self::SENT_KEY, false);
        }

        SetChatSessionMetadata::run($chatSession, [self::SENT_KEY => now()->toISOString()]);
        SendChatMessage::run($chatSession, [
            'message_text' => $text,
            'message_type' => ChatMessageTypeEnum::TEXT->value,
            'sender_type'  => ChatSenderTypeEnum::SYSTEM->value,
        ]);

        return true;
    }

    public function asController(ChatSession $chatSession): JsonResponse
    {
        return $this->respond($chatSession);
    }

    public function inMetaChatSession(MetaChatSession $metaChatSession): JsonResponse
    {
        return $this->respond($metaChatSession);
    }

    private function respond(ChatSession|MetaChatSession $chatSession): JsonResponse
    {
        $agent = $this->getAuthorisedChatAgent($chatSession);

        if (!$agent) {
            return response()->json(['success' => false, 'message' => __('You do not work chat on this shop.')], 403);
        }

        return Cache::lock('chat-checking-message:'.class_basename($chatSession).':'.$chatSession->id, 30)->get(function () use ($chatSession, $agent) {
            $chatSession->refresh();

            if (!self::canSend($chatSession)) {
                return response()->json(['success' => true]);
            }

            $refusal = ($chatSession instanceof MetaChatSession ? SendMetaChatMessage::make() : SendChatMessage::make())
                ->claimUnheldChat($chatSession, Auth::user(), $agent);

            if ($refusal) {
                return response()->json(['success' => false, 'message' => $refusal['message']], $refusal['code']);
            }

            return $this->handle($chatSession)
                ? response()->json(['success' => true])
                : response()->json(['success' => false, 'message' => __('The message could not be sent to the customer.')], 422);
        }) ?: response()->json(['success' => true]);
    }

    private function customerLanguageCode(ChatSession|MetaChatSession $chatSession): ?string
    {
        $latest = $chatSession->messages()
            ->whereIn('sender_type', [ChatSenderTypeEnum::GUEST->value, ChatSenderTypeEnum::USER->value])
            ->latest('id')
            ->first();

        return ($latest?->originalLanguage ?? $chatSession->userLanguage ?? $chatSession->language ?? $chatSession->shop?->language)?->code;
    }
}
