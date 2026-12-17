<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 00:05:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\CRM\Livechat;

use App\Enums\EnumHelperTrait;
use Carbon\CarbonInterface;

enum ClaudeRoutineJobEnum: string
{
    use EnumHelperTrait;

    case NORMAL = 'normal';
    case CHAT_FAST = 'chat_fast';
    case WHATSAPP_AFTER_HOURS = 'whatsapp_after_hours';
    case COMPETITOR_MATCHES = 'competitor_matches';
    case AIKU_CHAT = 'aiku_chat';
    case FULFILMENT_ORDER_EMAILS = 'fulfilment_order_emails';
    case VERBA_AGENTS = 'verba_agents';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::NORMAL->value               => __('Aura CS'),
            self::CHAT_FAST->value            => __('Fast chat'),
            self::WHATSAPP_AFTER_HOURS->value => __('WhatsApp after hours'),
            self::COMPETITOR_MATCHES->value   => __('Competitor check'),
            self::AIKU_CHAT->value            => __('Aiku chat replies'),
            self::FULFILMENT_ORDER_EMAILS->value => __('Fulfilment order emails'),
            self::VERBA_AGENTS->value         => __('Verba agents'),
        ];
    }

    /**
     * The fewest minutes between two starts of this job, all accounts together, or null outside its
     * hours. In UTC, as the briefs are. Claude takes at most 30 starts an hour of one routine.
     *
     * Normal CS writes drafts for staff, and nobody reads them while the offices are closed, so what
     * comes in then waits until 05:00 UTC: 2 hours before the first team opens in winter, 1 in summer.
     * On Mondays it also starts during the 02:00 UTC hour, for the weekend's backlog. From 07:00 UTC, when
     * staff are reading, every 5 minutes, so an email they opened gets its draft while they wait (INI-646).
     *
     * Fast chat has a customer still on the page, and staff answer half of them within minutes: every 2
     * minutes (HELP-5336; it was 5, and the wait to start was most of the time a draft took).
     *
     * The competitor check has thousands of matches waiting and nobody waits for it: at most 2 starts a
     * day, when normal CS does not start. 61, as a gap is due 30 seconds early: 60 would fit a third in
     * its 2 hours.
     *
     * Replies in the chat with Aiku are few and nobody is waiting on the minute: any hour, every 10 minutes at most.
     *
     * Fulfilment order emails are a few a day and an order waits for them: any hour, every 5 minutes at
     * most, well inside the hour after which an unread one goes to customer service.
     *
     * A person who mentioned a Verba agent is waiting for the answer: any hour, every 2 minutes, the
     * shortest gap Claude's 30 starts an hour allow.
     */
    public function gapMinutes(CarbonInterface $at): ?int
    {
        $at      = $at->copy()->utc();
        $weekend = $at->isWeekend();
        $hour    = $at->hour;

        return match ($this) {
            self::NORMAL               => match (true) {
                !$weekend && $hour >= 7 && $hour <= 15 => 5,
                !$weekend && $hour >= 5 && $hour < 7  => 15,
                $at->isMonday() && $hour === 2         => 15,
                default                                => null,
            },
            self::CHAT_FAST            => !$weekend && $hour >= 7 && $hour <= 15 ? 2 : null,
            self::WHATSAPP_AFTER_HOURS => $weekend || $hour <= 8 || $hour >= 15 ? 15 : null,
            self::COMPETITOR_MATCHES   => $hour === 3 || $hour === 4 ? 61 : null,
            self::AIKU_CHAT            => 10,
            self::FULFILMENT_ORDER_EMAILS => 5,
            self::VERBA_AGENTS         => 2,
        };
    }

    /**
     * Monday until 08:00 UTC, when the weekend's backlog (about 300 drafts) is shared between
     * accounts: the ones that help on Mondays join in, and no run may claim more than
     * ChatAiRun::MONDAY_MAX_CHATS, or the first one takes nearly everything.
     */
    public static function isMondayBacklog(CarbonInterface $at): bool
    {
        $at = $at->copy()->utc();

        return $at->isMonday() && $at->hour < 8;
    }
}
