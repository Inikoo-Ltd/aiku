<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Dashboard;

use App\Actions\Dashboard\GetOrganisationDashboardTimeSeriesData;
use App\Actions\UI\Dashboards\GetGroupDashboardTimeSeriesData;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Clears one dashboard cache scope. When the sales figures most people open (no custom range, external
 * sales) were cached, someone is looking at that dashboard, so they are rebuilt now and the next
 * visitor reads them instead of waiting; a dashboard nobody opened is left to expire.
 */
class FlushDashboardCache
{
    use AsAction;

    public string $jobQueue = 'sales';

    public static function pendingKey(string $tag): string
    {
        return "dashboard-flush-pending:$tag";
    }

    public function handle(string $tag): void
    {
        $id    = (int) Str::afterLast($tag, '-');
        $group = str_starts_with($tag, 'dashboard-group-') ? Group::find($id) : null;
        $org   = str_starts_with($tag, 'dashboard-org-') ? Organisation::find($id) : null;

        $groupWasViewed = $group && GetGroupDashboardTimeSeriesData::make()->hasDefaultCached($group);
        $orgWasViewed   = $org && GetOrganisationDashboardTimeSeriesData::make()->hasDefaultCached($org);

        Cache::forget(self::pendingKey($tag));
        Cache::tags([$tag])->flush();

        if ($groupWasViewed) {
            GetGroupDashboardTimeSeriesData::run($group);
        }
        if ($orgWasViewed) {
            GetOrganisationDashboardTimeSeriesData::run($org);
        }
    }
}
