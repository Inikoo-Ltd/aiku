<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Traits;

use App\Actions\Chat\ChatSession\DraftChatReply;
use App\Enums\CRM\Livechat\ChatAiDraftStatusEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;

/**
 * Which chats the Claude routines work, shared by the inbox tool that lists them to a routine and by
 * the command that starts a routine, so a chat the tool would list always starts one.
 */
trait WaitsForAiku
{
    /**
     * @param  iterable<int>  $shopIds
     */
    public function scopeWaitingForAiku($query, iterable $shopIds)
    {
        return $query->whereIn('shop_id', $shopIds)
            ->whereIn('status', [ChatSessionStatusEnum::ACTIVE->value, ChatSessionStatusEnum::WAITING->value])
            ->where('is_spam', false)
            ->whereNotNull('last_visitor_message_at')
            ->where(fn ($unanswered) => $unanswered->whereNull('last_agent_message_at')->orWhereColumn('last_visitor_message_at', '>', 'last_agent_message_at'));
    }

    /**
     * Fast chat leaves no mark on a chat it does not draft, so normal CS still works it. When its run
     * finishes, ai_fast_chat_seen_at says when it looked at a chat it left, and only a staff reply since
     * brings the chat back to fast chat: a customer writing again into a chat it left (INI-552, 1-3 Dec
     * 2026: 3 drafts in 22 such looks) started a run every 5 minutes for nothing.
     */
    public function scopeNotSeenByFastChat($query)
    {
        return $query->where(fn ($new) => $new->whereNull('ai_fast_chat_seen_at')->orWhereColumn('last_agent_message_at', '>', 'ai_fast_chat_seen_at'));
    }

    public function scopeWithPremonitionFixed($query)
    {
        return $query->whereHas('aiDrafts', self::premonitionFixedDraft(...));
    }

    public static function premonitionFixedDraft($draft)
    {
        return $draft->where('status', ChatAiDraftStatusEnum::PENDING->value)
            ->whereExists(fn ($ticket) => $ticket->from('tickets')
                ->where('tickets.type', TicketTypeEnum::PREMONITION->value)
                ->where('tickets.status', TicketStatusEnum::RESOLVED->value)
                ->whereColumn('tickets.resolved_at', '>', 'chat_ai_drafts.created_at')
                ->whereRaw("jsonb_exists(chat_ai_drafts.facts->'premonitions', tickets.reference)"));
    }

    public static function assistantDraftWaiting($draft)
    {
        return $draft->where('status', ChatAiDraftStatusEnum::PENDING->value)
            ->whereRaw("facts->>'mode' = ?", [DraftChatReply::ASSISTANT])
            ->whereColumn('chat_ai_drafts.created_at', '>=', (new self())->getTable().'.last_visitor_message_at');
    }
}
