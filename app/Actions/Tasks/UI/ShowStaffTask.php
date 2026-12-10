<?php

/*
 * Author: aqordeon <dev@aw-advantage.com>
 * Created: Fri, 02 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Tasks\UI;

use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use App\Actions\Chat\Staff\Records\GetStaffMessageLinks;
use App\Actions\OrgAction;
use App\Actions\Tasks\SendStaffTaskBadgeUpdateToUsers;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Http\Resources\Chat\StaffConversationResource;
use App\Http\Resources\Tasks\StaffTaskResource;
use App\Actions\Helpers\TicketProject\AssignWorkToProject;
use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\TicketProject;
use App\Models\SysAdmin\User;
use Illuminate\Support\Carbon;
use App\Models\SysAdmin\Organisation;
use App\Models\Tasks\StaffTask;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowStaffTask extends OrgAction
{
    use WithStaffTasksScope;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffTask')->isVisibleTo($request->user());
    }

    public function handle(StaffTask $staffTask): StaffTask
    {
        return $staffTask->load(['requester.image', 'assignee.image', 'collaborators.image', 'conversation.participants.image', 'conversation.context', 'model', 'media', 'project', 'milestone']);
    }

    public function asController(StaffTask $staffTask, ActionRequest $request): StaffTask
    {
        $this->initialisationFromTasksScope($request);

        return $this->handle($staffTask);
    }

    public function inOrganisation(Organisation $organisation, StaffTask $staffTask, ActionRequest $request): StaffTask
    {
        $this->initialisationFromTasksScope($request, $organisation);

        return $this->handle($staffTask);
    }

    public function inShop(Organisation $organisation, Shop $shop, StaffTask $staffTask, ActionRequest $request): StaffTask
    {
        $this->initialisationFromTasksScope($request, $organisation, $shop);

        return $this->handle($staffTask);
    }

    /**
     * @return array{project_options: array<int, array{label: string, value: int}>, milestone_options: array<int, array{label: string, value: int}>, can_change_project: bool, project_route: array{name: string, parameters: array<string, string>}}
     */
    public function projectControls(StaffTask $staffTask, User $viewer): array
    {
        return [
            'project_options'   => TicketProject::where('group_id', $staffTask->group_id)
                ->where(fn ($query) => $query->whereIn('status', [TicketProjectStatusEnum::ACTIVE, TicketProjectStatusEnum::ON_HOLD])->orWhere('id', $staffTask->ticket_project_id))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (TicketProject $project) => ['label' => $project->name, 'value' => $project->id])
                ->values()
                ->all(),
            'milestone_options' => $staffTask->project?->milestones()->get(['id', 'name'])->map(fn ($milestone) => ['label' => $milestone->name, 'value' => $milestone->id])->values()->all() ?? [],
            'can_change_project' => AssignWorkToProject::canAssign($staffTask, $viewer, $staffTask->ticket_project_id),
            'project_route'     => ['name' => 'grp.tasks.project.update', 'parameters' => ['staffTask' => $staffTask->reference]],
        ];
    }

    public function linkedRecordUrl(StaffTask $staffTask): ?string
    {
        $record = $staffTask->model;

        return match (true) {
            !$record                                  => null,
            $staffTask->model_type === 'Customer'     => $record->shop ? route('grp.org.shops.show.crm.customers.show', [$record->organisation->slug, $record->shop->slug, $record->slug]) : null,
            $staffTask->model_type === 'Product'      => $record->shop ? route('grp.org.shops.show.catalogue.products.all_products.show', [$record->organisation->slug, $record->shop->slug, $record->slug]) : null,
            $staffTask->model_type === 'Order'        => route('grp.org.shops.show.ordering.orders.show', [$record->organisation->slug, $record->shop->slug, $record->slug]),
            $staffTask->model_type === 'DeliveryNote' => route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$record->organisation->slug, $record->warehouse->slug, $record->slug]),
            default                                   => null,
        };
    }

    /**
     * @return array{can_add_department: bool, can_remove_department: bool, department_options: array<int, array{value: string, label: string}>}
     */
    public function departmentControls(StaffTask $staffTask, User $viewer): array
    {
        $canAdd = $staffTask->canAddDepartmentBy($viewer);

        return [
            'can_add_department'    => $canAdd,
            'can_remove_department' => $staffTask->canRemoveDepartmentBy($viewer),
            'department_options'    => $canAdd ? StaffTask::departments($staffTask->group_id) : [],
        ];
    }

    public function departmentHistoryText(?string $old, ?string $new, ?string $reason): ?string
    {
        if ($new) {
            return __('Sent to :department', ['department' => StaffTask::departmentLabel($new)]);
        }

        if (!$old) {
            return null;
        }

        $removed = __('Removed from :department', ['department' => StaffTask::departmentLabel($old)]);

        return $reason ? $removed.': '.$reason : $removed;
    }

    /**
     * @return array<int, array{at: mixed, icon: string, text: string, by: string|null}>
     */
    public function timeline(StaffTask $staffTask): array
    {
        $audits      = $staffTask->audits()->with('user')->orderBy('id')->get();
        $assigneeIds = $audits->flatMap(fn ($audit) => [$audit->old_values['assignee_id'] ?? null, $audit->new_values['assignee_id'] ?? null])->filter()->unique();
        $names       = User::whereIn('id', $assigneeIds)->get()->mapWithKeys(fn (User $user) => [$user->id => $user->chatName()]);
        $statuses    = StaffTaskStatusEnum::labels();
        $statusIcons = StaffTaskStatusEnum::stateIcon();
        $priorities  = ChatPriorityEnum::labels();

        $events = [[
            'at'   => $staffTask->created_at,
            'icon' => 'fal fa-plus-circle',
            'text' => __('Task raised'),
            'by'   => $staffTask->requester?->chatName(),
        ]];

        foreach ($audits->where('event', 'updated') as $audit) {
            foreach ($audit->new_values as $field => $value) {
                $old  = $audit->old_values[$field] ?? null;
                $text = match ($field) {
                    'status'      => __('Status: :from → :to', ['from' => $statuses[$old] ?? '—', 'to' => $statuses[$value] ?? $value]),
                    'assignee_id' => $value ? __('Assigned to :name', ['name' => $names[$value] ?? '?']) : __('Unassigned'),
                    'department'  => $this->departmentHistoryText($old, $value, $audit->new_values['department_note'] ?? null),
                    'priority'    => __('Priority: :from → :to', ['from' => $priorities[$old] ?? '—', 'to' => $priorities[$value] ?? $value]),
                    'due_at'      => $value ? __('Due date set to :date', ['date' => Carbon::parse($value)->toFormattedDateString()]) : __('Due date removed'),
                    'subject'     => __('Subject edited'),
                    'description' => __('Description edited'),
                    'attachments' => StaffTask::ticketFilesHistoryText((string) $old, (string) $value),
                    default       => null,
                };

                if ($text) {
                    $events[] = [
                        'at'   => $audit->created_at,
                        'icon' => match ($field) {
                            'status'      => $statusIcons[$value]['icon'] ?? 'fal fa-exchange',
                            'assignee_id' => 'fal fa-user-check',
                            'due_at'      => 'fal fa-calendar',
                            'priority'    => 'fal fa-flag',
                            'attachments' => 'fal fa-paperclip',
                            'department'  => 'fal fa-building',
                            default       => 'fal fa-pencil',
                        },
                        'text'   => $text,
                        'by'     => $audit->user instanceof User ? $audit->user->chatName() : null,
                        'change' => StaffTask::historyTextChange($field, $old, $value),
                    ];
                }
            }
        }

        return array_reverse($events);
    }

    public function htmlResponse(StaffTask $staffTask, ActionRequest $request): Response
    {
        $viewer       = $request->user();
        $conversation = $staffTask->conversation;

        $this->markNotificationsRead($staffTask, $viewer);

        return Inertia::render('Tasks/StaffTask', $this->withoutControlsWhenOpsClosed($viewer, [
            'breadcrumbs'  => $this->getBreadcrumbs($staffTask),
            'title'        => $staffTask->reference.' · '.$staffTask->subject,
            'pageHead'     => [
                'title' => $staffTask->reference,
                'model' => __('Task'),
                'icon'  => ['icon' => ['fal', 'fa-tasks'], 'title' => __('Task')],
            ],
            'task'         => StaffTaskResource::make($staffTask)->resolve(),
            'linked_url'   => $this->linkedRecordUrl($staffTask),
            'tickets'      => $staffTask->ticketsVisibleTo($viewer),
            'came_from'    => GetStaffMessageLinks::make()->cameFrom($viewer, $staffTask),
            'conversation' => $conversation?->canBeAccessedBy($viewer) ? StaffConversationResource::make($conversation)->resolve() : null,
            'can_edit'     => $staffTask->isWorkedOnBy($viewer),
            'can_claim'    => $staffTask->canBeClaimedBy($viewer),
            'due_access'   => $staffTask->dueAccessFor($viewer),
            'can_remove_collaborators' => $staffTask->canRemoveCollaboratorsBy($viewer),
            'can_reassign' => $staffTask->canReassignBy($viewer),
            'can_ask_for_help' => $staffTask->canAskForHelpBy($viewer),
            'can_edit_content' => $staffTask->canEditContentBy($viewer),
            ...$this->departmentControls($staffTask, $viewer),
            'timeline'     => $this->timeline($staffTask),
            'options'      => $this->staffTaskEditOptions(),
            'listRoute'    => $this->tasksRoute('list_all'),
            ...$this->projectControls($staffTask, $viewer),
        ]));
    }

    /**
     * @param  array<string, mixed>  $props
     *
     * @return array<string, mixed>
     */
    public function withoutControlsWhenOpsClosed(User $viewer, array $props): array
    {
        if (!SlackWriteAccess::opsClosedFor($viewer)) {
            return $props;
        }

        return [
            ...collect($props)->map(fn ($value, string $key) => str_starts_with($key, 'can_') ? false : $value)->all(),
            'due_access' => ['can_set' => false, 'can_suggest' => false],
            'ops_closed' => true,
        ];
    }

    public function markNotificationsRead(StaffTask $staffTask, User $viewer): void
    {
        $marked = $viewer->unreadNotifications()
            ->whereRaw("(data::jsonb)->>'type' = 'staff_task'")
            ->whereRaw("(data::jsonb)->>'route' = ?", [route('grp.tasks.show', $staffTask->reference)])
            ->update(['read_at' => now()]);

        if ($marked) {
            SendStaffTaskBadgeUpdateToUsers::run([$viewer->id]);
        }
    }

    public function getBreadcrumbs(StaffTask $staffTask): array
    {
        return array_merge(
            $this->tasksBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $this->tasksRoute('list_all'),
                        'label' => __('All'),
                    ],
                ],
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $this->tasksRoute('show', [$staffTask->reference]),
                        'label' => $staffTask->reference,
                    ],
                ],
            ]
        );
    }
}
