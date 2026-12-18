<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 23 Oct 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\CRM\Livechat;

use App\Enums\EnumHelperTrait;

enum ChatAiRunKindEnum: string
{
    use EnumHelperTrait;

    case HOURLY = 'hourly';
    case EARLY_SWEEP = 'early_sweep';
    case MANUAL = 'manual';
    case CHAT = 'chat';
    case WHATSAPP_AFTER_HOURS = 'whatsapp_after_hours';
    case COMPETITOR_MATCHES = 'competitor_matches';
    case AIKU_CHAT = 'aiku_chat';
    case FULFILMENT_ORDER_EMAILS = 'fulfilment_order_emails';
    case VERBA_AGENTS = 'verba_agents';

    /**
     * The job whose Claude routines make runs of this kind, or null for one started by hand.
     */
    public function job(): ?ClaudeRoutineJobEnum
    {
        return match ($this) {
            self::HOURLY, self::EARLY_SWEEP => ClaudeRoutineJobEnum::NORMAL,
            self::CHAT                      => ClaudeRoutineJobEnum::CHAT_FAST,
            self::WHATSAPP_AFTER_HOURS      => ClaudeRoutineJobEnum::WHATSAPP_AFTER_HOURS,
            self::COMPETITOR_MATCHES        => ClaudeRoutineJobEnum::COMPETITOR_MATCHES,
            self::AIKU_CHAT                 => ClaudeRoutineJobEnum::AIKU_CHAT,
            self::FULFILMENT_ORDER_EMAILS   => ClaudeRoutineJobEnum::FULFILMENT_ORDER_EMAILS,
            self::VERBA_AGENTS              => ClaudeRoutineJobEnum::VERBA_AGENTS,
            self::MANUAL                    => null,
        };
    }

    /**
     * The run aiku saves itself when it starts a routine of this job, as these routines have no
     * start_run: the run then only reports what it did and its tokens at the end.
     */
    public static function startedByAiku(ClaudeRoutineJobEnum $job): ?self
    {
        return match ($job) {
            ClaudeRoutineJobEnum::AIKU_CHAT               => self::AIKU_CHAT,
            ClaudeRoutineJobEnum::FULFILMENT_ORDER_EMAILS => self::FULFILMENT_ORDER_EMAILS,
            ClaudeRoutineJobEnum::VERBA_AGENTS            => self::VERBA_AGENTS,
            default                                       => null,
        };
    }

    /**
     * @return array<int, self> the kinds that are not customer service runs
     */
    public static function notCustomerService(): array
    {
        return [self::COMPETITOR_MATCHES, self::AIKU_CHAT, self::FULFILMENT_ORDER_EMAILS, self::VERBA_AGENTS];
    }
}
