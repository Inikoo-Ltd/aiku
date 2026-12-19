<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Ticket\UI;

use App\Actions\Chat\Staff\Records\GetStaffMessageLinks;
use App\Actions\Helpers\Ticket\MarkTicketNotificationsAsRead;
use App\Actions\Helpers\Ticket\GetTicketBadgeData;
use App\Actions\Helpers\Ticket\RateTicket;
use App\Actions\Helpers\TicketProject\AssignWorkToProject;
use App\Actions\OrgAction;
use App\Enums\CRM\Livechat\ChatPriorityEnum;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketQaStatusEnum;
use App\Enums\Helpers\Ticket\TicketLinkTypeEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Http\Resources\Helpers\TicketCommentResource;
use App\Http\Resources\Helpers\TicketResource;
use App\Models\Helpers\Media;
use App\Models\Helpers\Ticket;
use App\Models\Helpers\TicketLink;
use App\Models\Tasks\StaffTask;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Models\Helpers\TicketProject;
use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use App\Models\SysAdmin\User;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowTicket extends OrgAction
{
    use WithTicketsScope;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function handle(Ticket $ticket): Ticket
    {
        return $ticket;
    }

    public function asController(Ticket $ticket, ActionRequest $request): Ticket
    {
        abort_unless($ticket->isVisibleTo($request->user()), 403);
        $this->initialisationFromGroup($ticket->group, $request);

        return $this->openTicket($ticket, $request);
    }

    public function inOrganisation(Organisation $organisation, Ticket $ticket, ActionRequest $request): Ticket
    {
        abort_unless($ticket->isVisibleTo($request->user()), 403);
        $this->initialisationFromTicketsScope($request, $organisation);

        return $this->openTicket($ticket, $request);
    }

    public function inShop(Organisation $organisation, Shop $shop, Ticket $ticket, ActionRequest $request): Ticket
    {
        abort_unless($ticket->isVisibleTo($request->user()), 403);
        $this->initialisationFromTicketsScope($request, $organisation, $shop);

        return $this->openTicket($ticket, $request);
    }

    private function openTicket(Ticket $ticket, ActionRequest $request): Ticket
    {
        MarkTicketNotificationsAsRead::run($ticket, $request->user());

        return $this->handle($ticket);
    }

    /**
     * @return array<int, array{at: mixed, icon: string, text: string, by: string|null}>
     */
    private function timeline(Ticket $ticket): array
    {
        $audits      = $ticket->audits()->with('user')->orderBy('id')->get();
        $assigneeIds = $audits->flatMap(fn ($audit) => [$audit->old_values['assignee_id'] ?? null, $audit->new_values['assignee_id'] ?? null])->filter()->unique();
        $names       = User::whereIn('id', $assigneeIds)->get()->mapWithKeys(fn (User $user) => [$user->id => $user->contact_name ?: $user->username]);
        $statuses    = TicketStatusEnum::labels();
        $statusIcons = TicketStatusEnum::stateIcon();
        $modules     = TicketModuleEnum::labels();
        $projectIds  = $audits->flatMap(fn ($audit) => [$audit->new_values['ticket_project_id'] ?? null])->filter()->unique();
        $projects    = TicketProject::withTrashed()->whereIn('id', $projectIds)->pluck('name', 'id');

        $events = [[
            'at'   => $ticket->created_at,
            'icon' => 'fal fa-plus-circle',
            'text' => __('Ticket opened'),
            'by'   => $ticket->reporter?->contact_name ?: $ticket->reporter?->username,
        ]];

        foreach ($audits->where('event', 'updated') as $audit) {
            $by = $audit->user?->contact_name ?: $audit->user?->username;
            foreach ($audit->new_values as $field => $value) {
                $old  = $audit->old_values[$field] ?? null;
                $text = match ($field) {
                    'status'          => __('Status: :from → :to', ['from' => $statuses[$old] ?? '—', 'to' => $statuses[$value] ?? $value]),
                    'assignee_id'     => $value ? __('Assigned to :name', ['name' => $names[$value] ?? '?']) : __('Unassigned'),
                    'module'          => __('Module set to :module', ['module' => $modules[$value] ?? '—']),
                    'tags'            => __('Tags changed'),
                    'subject'         => __('Subject edited'),
                    'description'     => __('Description edited'),
                    'attachments'     => Ticket::ticketFilesHistoryText((string) $old, (string) $value),
                    'is_confidential' => $value ? __('Marked confidential') : __('No longer confidential'),
                    'qa_status'       => $value ? TicketQaStatusEnum::labels()[$value] : __('QA check withdrawn'),
                    'collaborators' => $value ? __('Collaborators: :names', ['names' => $value]) : __('Collaborators removed'),
                    'pull_request_url' => $value ? __('Pull request linked') : __('Pull request unlinked'),
                    'ticket_project_id' => $value ? __('Added to project :name', ['name' => $projects[$value] ?? '?']) : __('Removed from its project'),
                    'comment'         => __('Removed a comment by :name', ['name' => $old]),
                    default           => str_starts_with($field, 'link_') ? ($value ? __('Linked: :link', ['link' => $value]) : __('Link removed: :link', ['link' => $old])) : null,
                };
                if ($text) {
                    $events[] = [
                        'at'   => $audit->created_at,
                        'icon' => match ($field) {
                            'status'    => $statusIcons[$value]['icon'] ?? 'fal fa-exchange',
                            'qa_status' => TicketQaStatusEnum::stateIcon()[$value]['icon'] ?? 'fal fa-vial',
                            'collaborators' => 'fal fa-users',
                            'pull_request_url' => 'fal fa-code-branch',
                            'ticket_project_id' => 'fal fa-project-diagram',
                            'attachments' => 'fal fa-paperclip',
                            'comment'   => 'fal fa-trash-alt',
                            default     => str_starts_with($field, 'link_') ? 'fal fa-link' : 'fal fa-pencil',
                        },
                        'text'   => $text,
                        'by'     => $by,
                        'change' => Ticket::historyTextChange($field, $old, $value),
                    ];
                }
            }
        }

        return array_reverse($events);
    }

    /**
     * @return array<int, array{username: string, name: string|null, suggested: bool, is_customer: bool}>
     */
    public function mentionableFor(Ticket $ticket, ?Collection $leadEngineers = null): array
    {
        $involvedStaffIds = collect([$ticket->reporter_type === 'User' ? $ticket->reporter : null, $ticket->assignee])
            ->merge($ticket->collaborators)
            ->merge($leadEngineers ?? GetTicketBadgeData::leadEngineers($ticket->group_id))
            ->filter(fn ($person) => $person instanceof User)
            ->pluck('id')
            ->unique()
            ->all();

        $directlyVisibleIds = collect([$ticket->assignee_id, $ticket->reporter_type === 'User' ? $ticket->reporter_id : null])
            ->merge($ticket->collaborators->pluck('id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $customer = $ticket->reporter_type === 'WebUser' && $ticket->customer?->slug
            ? [['username' => $ticket->customer->slug, 'name' => $ticket->customer->name, 'suggested' => true, 'is_customer' => true]]
            : [];

        $staff = User::where('group_id', $ticket->group_id)
            ->where('status', true)
            ->orderBy('username')
            ->get(['id', 'username', 'contact_name', 'group_id'])
            ->when($ticket->is_confidential, fn ($users) => $users->filter(fn (User $mentionableUser) => in_array($mentionableUser->id, $directlyVisibleIds, true) || Ticket::canBeAssignedBy($mentionableUser)))
            ->map(fn (User $mentionableUser) => [
                'username'    => $mentionableUser->username,
                'name'        => $mentionableUser->contact_name,
                'suggested'   => in_array($mentionableUser->id, $involvedStaffIds, true),
                'is_customer' => false,
            ])
            ->sortByDesc('suggested');

        return collect($customer)->merge($staff)->values()->all();
    }

    public function htmlResponse(Ticket $ticket): Response
    {
        return Inertia::render(
            'Tickets/Ticket',
            [
                'breadcrumbs' => fn () => $this->getBreadcrumbs($ticket),
                'title'       => $ticket->reference,
                'navigation'  => fn () => [
                    'previous' => $this->getPrevious($ticket),
                    'next'     => $this->getNext($ticket),
                ],
                'pageHead'    => [
                    'model' => __('Ticket'),
                    'title' => $ticket->reference,
                    'icon'  => ['fal', 'fa-life-ring'],
                    'wrapped_actions' => Ticket::canBeAssignedBy(request()->user()) ? [['type' => 'button', 'key' => 'delete']] : [],
                ],
                'comments'    => fn () => $this->commentsFor($ticket, request()->user()),
                'timeline'    => fn () => $this->timeline($ticket),
                'can_rate'    => fn () => RateTicket::canRate($ticket, request()->user()),
                'comments_newest_first' => (bool) data_get(request()->user()->settings, 'ticket_comments_newest_first', true),
                'history_newest_first'  => (bool) data_get(request()->user()->settings, 'ticket_history_newest_first', true),
                ...$this->controlProps($ticket),
            ]
        );
    }

    /**
     * Newest first, each with its files and the ticket already set, so a long thread is one query for comments, one for their files.
     *
     * @return array<int, array<string, mixed>>
     */
    public function commentsFor(Ticket $ticket, mixed $viewer): array
    {
        $comments = $ticket->commentsVisibleTo($viewer)->with('author', 'media')->orderByDesc('id')->get()
            ->each(fn ($comment) => $comment->setRelation('ticket', $ticket));

        return TicketCommentResource::collection($comments)->toArray(request());
    }

    /**
     * The comment waiting for the next deployment, for the side panel to show and edit.
     *
     * @return array{body: string, files: array<int, array{ulid: string, name: string, url: string, is_image: bool}>}|null
     */
    private function deployCommentFor(Ticket $ticket): ?array
    {
        $comment = $ticket->status === TicketStatusEnum::PENDING_DEPLOY ? $ticket->deployComment()->first() : null;

        return $comment ? [
            'body'  => $comment->body,
            'files' => $comment->media()->whereIn('collection_name', ['ticket_images', 'ticket_attachments'])->orderBy('id')->get()
                ->map(fn (Media $media) => [
                    'ulid'     => $media->ulid,
                    'name'     => $media->name,
                    'url'      => route('grp.tickets.attachments.show', ['ticket' => $ticket->reference, 'media' => $media->ulid]),
                    'is_image' => $media->collection_name === 'ticket_images',
                ])->all(),
        ] : null;
    }

    public function controlProps(Ticket $ticket): array
    {
        $user = request()->user();

        return [
            'ticket'  => fn () => array_merge(TicketResource::make($ticket)->toArray(request()), [
                'deploy_comment'    => $this->deployCommentFor($ticket),
                'ticket_project_id' => $ticket->ticket_project_id,
                'ticket_project_milestone_id' => $ticket->ticket_project_milestone_id,
                'project'           => $ticket->project ? ['name' => $ticket->project->name, 'slug' => $ticket->project->slug] : null,
            ]),
            'options' => function () use ($ticket, $user) {
                $staff     = GetTicketBadgeData::ticketStaff($ticket->group_id);
                $engineers = $staff['engineers'];
                $qaUsers   = $staff['qa_users'];

                return [
                    'statuses'   => collect(TicketStatusEnum::labels())->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values(),
                    'priorities' => collect(ChatPriorityEnum::labels())->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values(),
                    'tags'       => Ticket::knownTags($ticket->group_id),
                    'kinds'      => collect(TicketKindEnum::labels())->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values(),
                    'modules'    => collect(TicketModuleEnum::labels())->map(fn ($label, $value) => ['label' => $label, 'value' => $value])->values(),
                    'projects'   => TicketProject::where('group_id', $ticket->group_id)
                        ->where(fn ($query) => $query->whereIn('status', [TicketProjectStatusEnum::ACTIVE, TicketProjectStatusEnum::ON_HOLD])->orWhere('id', $ticket->ticket_project_id))
                        ->orderBy('name')
                        ->get(['id', 'name'])
                        ->map(fn (TicketProject $project) => ['label' => $project->name, 'value' => $project->id]),
                    'milestones' => $ticket->project?->milestones()->get(['id', 'name'])->map(fn ($milestone) => ['label' => $milestone->name, 'value' => $milestone->id])->values() ?? [],
                    'qa_users'      => $qaUsers
                        ->map(fn (User $person) => [
                            'label'  => strtok((string) ($person->contact_name ?: $person->username), ' '),
                            'value'  => $person->id,
                            'avatar' => $person->imageSources(48, 48),
                        ])->sortBy('label')->values(),
                    'collaborators' => $engineers
                        ->merge($qaUsers)
                        ->unique('id')
                        ->map(fn (User $person) => [
                            'label'  => $person->contact_name ?: $person->username,
                            'value'  => $person->id,
                            'avatar' => $person->imageSources(48, 48),
                        ])->sortBy('label')->values(),
                    'assignees'  => $engineers
                        ->map(fn (User $engineer) => [
                            'label'  => strtok((string) ($engineer->contact_name ?: $engineer->username), ' '),
                            'value'  => $engineer->id,
                            'avatar' => $engineer->imageSources(48, 48),
                            'is_me'  => $engineer->id === $user->id,
                        ])->sortBy('label')->values(),
                    'developers' => $engineers
                        ->map(fn (User $engineer) => [
                            'username' => $engineer->username,
                            'name'     => $engineer->contact_name ?: $engineer->username,
                        ])->sortBy('name')->values(),
                    'mentionable' => $this->mentionableFor($ticket, $staff['lead_engineers']),
                ];
            },
            'can_manage'             => Ticket::canBeManagedBy($user),
            'can_assign'             => $ticket->canChangeAssigneeBy($user),
            'can_take_over'          => $ticket->canBeTakenOverBy($user),
            'can_flag_confidential'  => Ticket::canBeAssignedBy($user),
            'can_qa'                 => Ticket::canGiveQaVerdict($user) && $ticket->isReadyForQa(),
            'can_claim_qa'           => $ticket->canBeClaimedForQaBy($user),
            'qa_held_by_another'     => $ticket->isQaHeldByAnotherThan($user),
            'can_request_qa'         => $ticket->canRequestQaBy($user) && $ticket->isReadyForQa(),
            'is_reporter'            => $ticket->isReportedBy($user),
            'can_cancel_as_reporter' => $ticket->canBeCancelledByReporter($user),
            'can_reopen_as_reporter' => $ticket->canBeReopenedByReporter($user),
            'can_change_kind_module' => $ticket->canChangeKindAndModuleBy($user),
            'can_change_project'     => AssignWorkToProject::canAssign($ticket, $user, $ticket->ticket_project_id),
            'can_update'               => $ticket->canBeUpdatedBy($user),
            'can_contribute'           => $ticket->canContributeBy($user),
            'can_manage_collaborators' => $ticket->canManageCollaboratorsBy($user),
            'can_preview_attachments' => $ticket->canPreviewAttachmentsBy($user),
            'can_comment_internally' => $ticket->canWriteEngineeringNotesBy($user),
            'closed_to_replies'      => $ticket->isClosedToRepliesFrom($user) ? $ticket->closedToRepliesMessage($user) : null,
            'can_edit_content'       => $ticket->canEditContentBy($user),
            'attachment_gallery'     => fn () => $ticket->attachmentGalleryFor($user),
            'came_from'              => fn () => GetStaffMessageLinks::make()->cameFrom($user, $ticket),
            'can_link'               => $ticket->canLinkBy($user),
            'links'                  => fn () => $this->linksFor($ticket, $user),
            'staff_tasks'            => fn () => $this->staffTasksFor($ticket, $user),
            'link_types'             => TicketLinkTypeEnum::choices(),
            'linked_ticket_types'    => collect([TicketTypeEnum::ENGINEER, TicketTypeEnum::HELP])
                ->map(fn (TicketTypeEnum $type) => ['label' => TicketTypeEnum::labels()[$type->value], 'value' => $type->value])
                ->values(),
            'routes'                 => [
                'link_store'  => ['name' => 'grp.models.ticket.link.store', 'parameters' => ['ticket' => $ticket->id]],
                'link_search' => ['name' => 'grp.json.ticket.link_search', 'parameters' => ['ticket' => $ticket->id]],
                'staff_task_store' => ['name' => 'grp.models.ticket.staff_task.store', 'parameters' => ['ticket' => $ticket->id]],
                'update'   => ['name' => 'grp.models.ticket.update', 'parameters' => ['ticket' => $ticket->id]],
                'content'  => ['name' => 'grp.models.ticket.content.update', 'parameters' => ['ticket' => $ticket->id]],
                'project'  => ['name' => 'grp.models.ticket.project.update', 'parameters' => ['ticket' => $ticket->id]],
                'collaborators' => ['name' => 'grp.models.ticket.collaborators.update', 'parameters' => ['ticket' => $ticket->id]],
                'deploy_comment' => ['name' => 'grp.models.ticket.deploy_comment.update', 'parameters' => ['ticket' => $ticket->id]],
                'pull_request' => ['name' => 'grp.json.ticket.pull_request', 'parameters' => ['ticket' => $ticket->id]],
                'pull_request_update' => ['name' => 'grp.models.ticket.pull_request.update', 'parameters' => ['ticket' => $ticket->id]],
                'comment'  => ['name' => 'grp.models.ticket.comment.store', 'parameters' => ['ticket' => $ticket->id]],
                'rate'     => ['name' => 'grp.models.ticket.rate', 'parameters' => ['ticket' => $ticket->id]],
                'delete'   => ['name' => 'grp.models.ticket.delete', 'parameters' => ['ticket' => $ticket->id]],
            ],
        ];
    }

    /**
     * Links read from this ticket's side, grouped by how they read, hiding tickets the viewer can not see.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linksFor(Ticket $ticket, User $viewer): array
    {
        $outgoing = $ticket->outgoingLinks()->with('linkedTicket')->get()
            ->map(fn (TicketLink $link) => [$link, $link->linkedTicket, $link->type->outwardLabel()]);
        $incoming = $ticket->incomingLinks()->with('ticket')->get()
            ->map(fn (TicketLink $link) => [$link, $link->ticket, $link->type->inwardLabel()]);

        return $outgoing->concat($incoming)
            ->filter(fn (array $row) => $row[1] && $row[1]->isVisibleTo($viewer))
            ->map(fn (array $row) => [
                'id'           => $row[0]->id,
                'label'        => $row[2],
                'ticket_id'    => $row[1]->id,
                'reference'    => $row[1]->reference,
                'subject'      => $row[1]->subject,
                'status_label' => TicketStatusEnum::labels()[$row[1]->status->value],
                'status_icon'  => TicketStatusEnum::stateIcon()[$row[1]->status->value],
                'type_icon'    => $row[1]->type?->icon(),
                'delete_route' => ['name' => 'grp.models.ticket.link.delete', 'parameters' => ['ticketLink' => $row[0]->id]],
            ])
            ->sortBy([['label', 'asc'], ['reference', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Staff tasks linked to the ticket that the viewer can see, open ones first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function staffTasksFor(Ticket $ticket, User $viewer): array
    {
        return $ticket->staffTasks()->visibleTo($viewer)->with('assignee')
            ->orderByRaw("staff_tasks.status in ('done', 'cancelled')")
            ->orderBy('staff_tasks.id')
            ->get()
            ->map(fn (StaffTask $task) => [
                'id'               => $task->id,
                'reference'        => $task->reference,
                'subject'          => $task->subject,
                'status'           => $task->status->value,
                'status_label'     => StaffTaskStatusEnum::labels()[$task->status->value],
                'status_icon'      => StaffTaskStatusEnum::stateIcon()[$task->status->value],
                'assignee'         => $task->assignee?->chatName(),
                'department_label' => $task->department ? StaffTask::departmentLabel($task->department) : null,
                'delete_route'     => ['name' => 'grp.models.ticket.staff_task.delete', 'parameters' => ['ticket' => $ticket->id, 'staffTask' => $task->id]],
            ])
            ->all();
    }

    public function getBreadcrumbs(Ticket $ticket): array
    {
        return array_merge(
            $this->ticketsListBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => $this->ticketsRoute('show', [$ticket->reference]),
                        'label' => $ticket->reference,
                    ],
                ],
            ]
        );
    }

    public function getPrevious(Ticket $ticket): ?array
    {
        $previous = $this->siblingTicketsQuery($ticket)->where('tickets.id', '<', $ticket->id)->orderByDesc('tickets.id')->first();

        return $this->getNavigation($previous);
    }

    public function getNext(Ticket $ticket): ?array
    {
        $next = $this->siblingTicketsQuery($ticket)->where('tickets.id', '>', $ticket->id)->orderBy('tickets.id')->first();

        return $this->getNavigation($next);
    }

    private function siblingTicketsQuery(Ticket $ticket): Builder
    {
        return Ticket::query()
            ->where('tickets.group_id', $ticket->group_id)
            ->visibleTo(request()->user());
    }

    /**
     * @return array{label: string, route: array{name: string, parameters: array<int, string>}}|null
     */
    private function getNavigation(?Ticket $ticket): ?array
    {
        if (!$ticket) {
            return null;
        }

        return [
            'label' => $ticket->reference,
            'route' => $this->ticketsRoute('show', [$ticket->reference]),
        ];
    }
}
