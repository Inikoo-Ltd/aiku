<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 19 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\UI;

use App\Models\SysAdmin\Group;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Rebuilds the Product Command & Control catalogue off the request: a visit that finds its copy older
 * than ShowGoodsDashboard::CACHE_MINUTES queues this once and is served the copy it has.
 */
class WarmGoodsDashboard implements ShouldBeUnique
{
    use AsAction;

    public string $jobQueue = 'low-priority';

    public int $jobUniqueFor = 600;

    public string $commandSignature = 'goods:warm-dashboard {group_id}';

    public function getJobUniqueId(int $groupId): string
    {
        return (string) $groupId;
    }

    public function handle(int $groupId): void
    {
        Nightwatch::dontSample();

        $group = Group::find($groupId);
        if ($group) {
            ShowGoodsDashboard::make()->forGroup($group)->rebuild();
        }
    }

    public function asCommand($command): void
    {
        $this->handle((int) $command->argument('group_id'));
    }
}
