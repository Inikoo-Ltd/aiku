<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 13 Nov 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ChatSession;

use App\Actions\Chat\Reports\IsWithinWorkingHours;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatAgent;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Whether a person can answer the shop's chat now: within its chat hours, or outside them while an
 * agent of the shop is online and available (an early start or a late finish). Outside them that
 * agent's browser must have pinged in the last RECENT_PING_MINUTES: any page of the app pings, and
 * an agent otherwise stays online two hours after a quick look, which stopped every out-of-hours
 * answer for that long. Outside both the website chat is in Merlin mode. Reports keep using IsWithinWorkingHours, as they measure hours.
 * While the shop's holiday reply runs (HELP-5365) chat hours do not count: only an agent online does.
 */
class IsChatStaffed
{
    use AsAction;

    public const int RECENT_PING_MINUTES = 10;

    public function handle(Shop $shop): bool
    {
        return (SendOutOfHoursReply::holidayEndsAt($shop) === null && IsWithinWorkingHours::make()->chatHours()->handle($shop, now()))
            || ChatAgent::online()->where('is_available', true)->whereBetween('last_heartbeat_at', [now()->subMinutes(self::RECENT_PING_MINUTES), now()])->forShop($shop->id)->exists();
    }
}
