<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Traits;

use App\Actions\Chat\ChatSession\DraftChatReply;
use App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\CRM\Livechat\ChatAiDraftStatusEnum;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ChatSessionStatusEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\Chat\ChatSession;
use App\Models\Chat\MetaChatSession;
use Illuminate\Support\Carbon;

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

    /**
     * When Aura's draft for the customer's latest message is expected, or null when she will not draft it:
     * answered, too old, settled by a note or an outcome, not a chat for her, or no run left that day.
     * A run already working the chat counts from its claim, and a fast chat one still on a dropshipping chat
     * after its usual time is researching a hard question. Otherwise a run starts halfway through the gap
     * on average: a fast chat one on website chat and WhatsApp, unless it looked at the chat and left it
     * or the customer has waited too long for it, and then Aura CS, as on every email.
     */
    public function auraDraftExpectedAt(): ?Carbon
    {
        $isWhatsapp = $this instanceof MetaChatSession;

        if (($isWhatsapp && $this->whatsapp_window_seconds_left < MetaChatSession::AI_WHATSAPP_MIN_WINDOW_MINUTES * 60)
            || !$this->newQuery()->whereKey($this->id)
                ->waitingForAiku($this->shop?->send_chat_ai_suggestions ? [$this->shop_id] : [])
                ->where('last_visitor_message_at', '>=', now()->subHours(ChatSession::AI_OPENED_UNANSWERED_MAX_HOURS))
                ->when(!$isWhatsapp, fn ($chat) => $chat->where('is_rubbish', false)->where('is_carrier', false)->where('is_colleague', false))
                ->notSettledByAikuSinceCustomerWrote()
                ->exists()) {
            return null;
        }

        $wroteAt = Carbon::parse($this->last_visitor_message_at);
        $isEmail = !$isWhatsapp && $this->channel === ChatChannelEnum::EMAIL;
        $from    = $wroteAt->copy()->addMinutes($isEmail ? ChatSession::AI_OPENED_UNANSWERED_MINUTES : ChatSession::AI_LIVE_CHAT_UNANSWERED_MINUTES)->max(now());
        $isFast  = !$isEmail
            && $from->lte($wroteAt->copy()->addMinutes(HasClaudeRoutineWork::CHAT_FAST_MAX_WAIT_MINUTES))
            && ClaudeRoutineJobEnum::CHAT_FAST->gapMinutes($from) !== null
            && $this->newQuery()->whereKey($this->id)->notSeenByFastChat()->exists();

        $draftingMinutes = $isFast ? ChatSession::FAST_CHAT_DRAFTING_MINUTES : ChatSession::AURA_DRAFTING_MINUTES;

        if ($this->ai_claimed_at && $this->newQuery()->whereKey($this->id)->notClaimedByAnotherAiRun(null)->doesntExist()) {
            $due = $this->ai_claimed_at->copy()->addMinutes($draftingMinutes);

            return $isFast && $due->isPast() && $this->shop->type === ShopTypeEnum::DROPSHIPPING
                ? $this->ai_claimed_at->copy()->addMinutes(ChatSession::FAST_CHAT_RESEARCH_MINUTES)
                : $due;
        }

        $gap = ($isFast ? ClaudeRoutineJobEnum::CHAT_FAST : ClaudeRoutineJobEnum::NORMAL)->gapMinutes($from);

        return $gap === null ? null : $from->addSeconds($gap * 30)->addMinutes($draftingMinutes);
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
