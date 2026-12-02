<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\AI;

use App\Models\SysAdmin\Group;
use Illuminate\Support\Facades\Cache;
use Laravel\Nightwatch\Facades\Nightwatch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Lorisleiva\Actions\Concerns\AsAction;

class WarmAiDashboardHighlights implements ShouldBeUnique
{
    use AsAction;

    public int $jobUniqueFor = 300;

    public string $commandSignature = 'ai:warm_dashboard';

    public string $commandDescription = 'Pre-build the AI dashboard figures so the page opens at once';

    public function handle(): void
    {
        Nightwatch::dontSample();

        foreach (Group::all() as $group) {
            Cache::put(
                GetAiDashboardHighlights::cacheKey($group),
                GetAiDashboardHighlights::make()->build($group),
                GetAiDashboardHighlights::CACHE_SECONDS
            );
        }
    }
}
