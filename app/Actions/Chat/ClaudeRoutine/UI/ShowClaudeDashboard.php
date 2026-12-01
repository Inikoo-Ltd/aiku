<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 07:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine\UI;

use App\Actions\Chat\ClaudeRoutine\GetClaudeRoutines;
use App\Actions\Chat\ClaudeRoutine\GetClaudeRunStats;
use App\Actions\Chat\Reports\GetChatAiAccountUsage;
use App\Actions\Helpers\AI\UI\ShowAiDashboard;
use App\Actions\OrgAction;
use App\Models\SysAdmin\Group;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The claude.ai subscriptions: how much of the week each used, which jobs they run and what the
 * runs used.
 */
class ShowClaudeDashboard extends OrgAction
{
    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    public function asController(ActionRequest $request): Response
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group, $request);
    }

    private function handle(Group $group, ActionRequest $request): Response
    {
        $title = __('Claude accounts');

        return Inertia::render(
            'Ai/Claude',
            [
                'breadcrumbs'    => $this->getBreadcrumbs(),
                'title'          => $title,
                'pageHead'       => [
                    'title' => $title,
                    'icon'  => ['icon' => ['fab', 'fa-anthropic'], 'title' => $title],
                ],
                'claudeUsage'    => fn () => GetChatAiAccountUsage::run($group),
                'claudeRoutines' => fn () => GetClaudeRoutines::run($group, $request->user(), GetChatAiAccountUsage::run($group)->keys()),
                'claudeRunStats' => fn () => GetClaudeRunStats::run($group),
            ]
        );
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(ShowAiDashboard::make()->getBreadcrumbs(), [[
            'type'   => 'simple',
            'simple' => ['route' => ['name' => 'grp.ai.claude.dashboard'], 'label' => __('Claude accounts')],
        ]]);
    }
}
