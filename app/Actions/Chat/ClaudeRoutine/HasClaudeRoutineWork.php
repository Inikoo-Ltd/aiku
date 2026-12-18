<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine;

use App\Actions\Chat\Whatsapp\AnswerWhatsappAfterHours;
use App\Actions\Masters\Competitor\GetCompetitorMatchesToCheck;
use App\Enums\CRM\Livechat\ChatChannelEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatSession;
use App\Models\Chat\MetaChatSession;
use App\Models\Chat\VerbaQuestion;
use App\Models\Fulfilment\AiOrderEmail;
use App\Models\SysAdmin\Group;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Whether a Claude routine has a chat (or a competitor match) to work, asked of the database alone. It may say yes when the
 * routine then finds nothing (its user may not work that shop), never no when there is something.
 */
class HasClaudeRoutineWork
{
    use AsAction;

    /**
     * The fast chat brief works only chats whose customer has waited less than this.
     */
    public const int CHAT_FAST_MAX_WAIT_MINUTES = 10;

    public function handle(Group $group, ClaudeRoutineJobEnum $job): bool
    {
        if ($job === ClaudeRoutineJobEnum::COMPETITOR_MATCHES) {
            return GetCompetitorMatchesToCheck::hasAny($group);
        }

        if ($job === ClaudeRoutineJobEnum::AIKU_CHAT) {
            return VerbaQuestion::waitingForAikuRoutine($group->id)->exists();
        }

        if ($job === ClaudeRoutineJobEnum::VERBA_AGENTS) {
            return VerbaQuestion::waitingForAgents($group->id)->notClaimedByAgentRun()->whereHas('agent')->exists();
        }

        if ($job === ClaudeRoutineJobEnum::FULFILMENT_ORDER_EMAILS) {
            return AiOrderEmail::where('group_id', $group->id)->where('state', AiOrderEmail::STATE_WAITING)->exists();
        }

        $shops = Shop::where('group_id', $group->id)->get();

        if ($job === ClaudeRoutineJobEnum::WHATSAPP_AFTER_HOURS) {
            return AnswerWhatsappAfterHours::answerable(
                $shops->filter(fn (Shop $shop) => (bool) data_get($shop->settings, AnswerWhatsappAfterHours::SETTING))->pluck('id')
            )->isNotEmpty();
        }

        $shopIds  = $shops->where('send_chat_ai_suggestions', true)->pluck('id');
        $chats    = ChatSession::where('is_rubbish', false)->where('is_carrier', false)->where('is_colleague', false);
        $whatsapp = MetaChatSession::query();

        if ($job === ClaudeRoutineJobEnum::CHAT_FAST) {
            $recent = now()->subMinutes(self::CHAT_FAST_MAX_WAIT_MINUTES);

            return $this->toDraft($chats->where('channel', ChatChannelEnum::WEBSITE->value)->where('last_visitor_message_at', '>=', $recent)->notSeenByFastChat()->waitingForAiku($shopIds))->exists()
                || $this->toDraft($whatsapp->where('last_visitor_message_at', '>=', $recent)->notSeenByFastChat()->waitingForAiku($shopIds))->exists();
        }

        return $this->toDraft($chats->clone()->waitingForAiku($shopIds))->exists()
            || $this->toDraft($whatsapp->clone()->waitingForAiku($shopIds))->exists()
            || $chats->waitingForAiku($shopIds)->notClaimedByAnotherAiRun(null)->withPremonitionFixed()->exists()
            || $whatsapp->waitingForAiku($shopIds)->notClaimedByAnotherAiRun(null)->withPremonitionFixed()->exists();
    }

    private function toDraft(Builder $chats): Builder
    {
        return $chats->notClaimedByAnotherAiRun(null)
            ->whereDoesntHave('aiDrafts', $chats->getModel()::assistantDraftWaiting(...))
            ->where(fn (Builder $listed) => $listed
                ->where(fn (Builder $chat) => $chat->unopenedForAiku())
                ->orWhere(fn (Builder $chat) => $chat->heldUnansweredForAiku())
                ->orWhere(fn (Builder $chat) => $chat->openedUnansweredForAiku()));
    }
}
