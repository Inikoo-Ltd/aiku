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
            self::MANUAL                    => null,
        };
    }
}
