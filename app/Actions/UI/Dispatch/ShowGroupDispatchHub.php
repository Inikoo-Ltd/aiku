<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Dispatch;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithGroupOverviewAuthorisation;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Models\SysAdmin\Group;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowGroupDispatchHub extends OrgAction
{
    use WithGroupOverviewAuthorisation;

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->group;
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response
    {
        return Inertia::render(
            'Dispatching/GroupDispatchHub',
            [
                'breadcrumbs'     => $this->getBreadcrumbs(),
                'title'           => __('Dispatching'),
                'pageHead'        => [
                    'title' => __('Dispatching'),
                    'icon'  => [
                        'icon' => ['fal', 'fa-conveyor-belt-alt'],
                    ],
                ],
                'tables'          => fn () => GetGroupDispatchBacklog::make()->stages($group),
                'backlog_history' => Inertia::defer(fn () => GetGroupDispatchBacklog::run($group, (string) $request->query('backlog', GetDispatchBacklogHistory::DEFAULT_INTERVAL)), 'backlog_history'),
            ]
        );
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.dispatching.show'],
                        'label' => __('Dispatching'),
                    ],
                ],
            ]
        );
    }
}
