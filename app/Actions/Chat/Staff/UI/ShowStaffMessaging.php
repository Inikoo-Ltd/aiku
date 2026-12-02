<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 22 Aug 2026 15:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\UI;

use App\Actions\OrgAction;
use App\Actions\UI\Dashboards\ShowGroupDashboard;
use App\Actions\UI\WithInertia;
use App\Models\Chat\StaffCall;
use App\Models\Chat\StaffConversation;
use App\Models\SysAdmin\Group;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowStaffMessaging extends OrgAction
{
    use AsAction;
    use WithInertia;

    protected ?StaffConversation $conversation = null;

    public function handle(Group $group): Group
    {
        return $group;
    }

    public function asController(ActionRequest $request): Group
    {
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function inCalls(ActionRequest $request): Group
    {
        abort_unless(StaffCall::isEnabled(), 404);

        return $this->asController($request);
    }

    public function inConversation(StaffConversation $staffConversation, ActionRequest $request): Group
    {
        abort_unless($staffConversation->canBeAccessedBy($request->user()), 403);

        $this->conversation = $staffConversation;
        $this->initialisationFromGroup(app('group'), $request);

        return $this->handle($this->group);
    }

    public function htmlResponse(Group $group, ActionRequest $request): Response|RedirectResponse
    {
        $title        = __('Verba');
        $conversation = $this->conversation;

        if ($conversation?->context instanceof StaffTask && !$request->routeIs('grp.chat.staff.ops.show')) {
            return redirect()->route('grp.tasks.show', $conversation->context->reference);
        }

        $routeName = match (true) {
            $conversation?->context_type !== null => 'grp.chat.staff.ops.show',
            (bool) $conversation?->isVerbration() => 'grp.chat.staff.groups.show',
            default                              => 'grp.chat.staff.show',
        };

        if ($conversation && !$request->routeIs($routeName)) {
            return redirect()->route($routeName, $conversation->ulid);
        }

        return Inertia::render(
            'Chat/StaffMessaging',
            [
                'breadcrumbs'    => $this->getBreadcrumbs($conversation),
                'title'          => $title,
                'pageHead'       => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-comments'],
                        'title' => $title,
                    ],
                ],
                'selected_ulid'  => $conversation?->ulid,
                'selected_conversation' => fn () => $conversation ? tap(new \App\Http\Resources\Chat\StaffConversationResource($conversation->load('participants')), fn ($resource) => $resource->withoutSlackLink = true)->resolve($request) : null,
                'calls_enabled'  => StaffCall::isEnabled(),
                'slack_channel'         => null,
                ...ShowStaffSlackChannels::make()->listProps($group, $request->user(), deferred: true),
            ]
        );
    }

    public function getBreadcrumbs(?StaffConversation $conversation): array
    {
        $breadcrumbs = array_merge(
            ShowGroupDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'icon'  => 'fal fa-comments',
                        'route' => [
                            'name' => 'grp.chat.staff.index',
                        ],
                        'label' => __('Verba'),
                    ],
                ],
            ]
        );

        if ($conversation) {
            $breadcrumbs[] = [
                'type'   => 'simple',
                'simple' => [
                    'route' => [
                        'name'       => 'grp.chat.staff.show',
                        'parameters' => ['staffConversation' => $conversation->ulid],
                    ],
                    'label' => $conversation->name ?? __('Conversation'),
                ],
            ];
        }

        return $breadcrumbs;
    }
}
