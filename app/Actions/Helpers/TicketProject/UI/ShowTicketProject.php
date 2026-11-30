<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 03 Oct 2026 12:59:07 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\TicketProject\UI;

use App\Actions\Helpers\Ticket\UI\WithTicketsScope;
use App\Actions\OrgAction;
use App\InertiaTable\InertiaTable;
use Closure;
use App\Enums\Helpers\Ticket\TicketProjectHealthEnum;
use App\Enums\Helpers\Ticket\TicketProjectStatusEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketStatusGroupEnum;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Http\Resources\Helpers\TicketProjectsResource;
use App\Models\Helpers\Ticket;
use App\Models\Helpers\TicketProject;
use App\Models\Helpers\TicketProjectMilestone;
use App\Models\Helpers\TicketProjectUpdate;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowTicketProject extends OrgAction
{
    use WithTicketsScope;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null && !$request->user()->worksOnlyForAgents() && $request->route('ticketProject')->group_id === $request->user()->group_id;
    }

    public function handle(TicketProject $ticketProject): TicketProject
    {
        return $ticketProject->load(['owner.image', 'members.image', 'milestones', 'parent', 'children' => fn ($query) => IndexTicketProjects::withProgress($query)]);
    }

    public function asController(TicketProject $ticketProject, ActionRequest $request): TicketProject
    {
        $this->initialisationFromTicketsScope($request);

        return $this->handle($ticketProject);
    }

    /**
     * Tickets and staff tasks as one list, each with a state shared by both kinds of work:
     * todo, in_progress, done or cancelled.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function workItems(TicketProject $project, User $viewer): Collection
    {
        $ticketIcons = TicketStatusEnum::stateIcon();
        $taskIcons   = StaffTaskStatusEnum::stateIcon();

        $tickets = $project->tickets()->visibleTo($viewer)->with('assignee.image')->get()->map(fn (Ticket $ticket) => [
            'key'          => 'ticket-'.$ticket->id,
            'type'         => 'ticket',
            'id'           => $ticket->id,
            'reference'    => $ticket->reference,
            'subject'      => $ticket->subject,
            'url'          => route('grp.tickets.show', $ticket->reference),
            'status'       => $ticket->status->value,
            'status_label' => TicketStatusEnum::labels()[$ticket->status->value],
            'status_icon'  => $ticketIcons[$ticket->status->value],
            'state'        => match ($ticket->status->group()) {
                TicketStatusGroupEnum::TODO        => 'todo',
                TicketStatusGroupEnum::IN_PROGRESS => 'in_progress',
                default                            => $ticket->status === TicketStatusEnum::CANCELLED ? 'cancelled' : 'done',
            },
            'priority'     => $ticket->priority->value,
            'assignee'     => IndexTicketProjects::person($ticket->assignee),
            'milestone_id' => $ticket->ticket_project_milestone_id,
            'created_at'   => $ticket->created_at,
            'updated_at'   => $ticket->updated_at,
            'done_at'      => $ticket->status === TicketStatusEnum::RESOLVED ? ($ticket->resolved_at ?? $ticket->updated_at) : null,
            'commits'      => data_get($ticket->data, 'commits', []),
            'project_route' => ['name' => 'grp.models.ticket.project.update', 'parameters' => ['ticket' => $ticket->id]],
        ]);

        $tasks = $project->staffTasks()->visibleTo($viewer)->with('assignee.image')->get()->map(fn (StaffTask $task) => [
            'key'          => 'task-'.$task->id,
            'type'         => 'task',
            'id'           => $task->id,
            'reference'    => $task->reference,
            'subject'      => $task->subject,
            'url'          => route('grp.tasks.show', $task->reference),
            'status'       => $task->status->value,
            'status_label' => StaffTaskStatusEnum::labels()[$task->status->value],
            'status_icon'  => $taskIcons[$task->status->value],
            'state'        => $task->status->value,
            'priority'     => $task->priority->value,
            'assignee'     => IndexTicketProjects::person($task->assignee),
            'milestone_id' => $task->ticket_project_milestone_id,
            'created_at'   => $task->created_at,
            'updated_at'   => $task->updated_at,
            'done_at'      => $task->status === StaffTaskStatusEnum::DONE ? ($task->closed_at ?? $task->updated_at) : null,
            'commits'      => [],
            'project_route' => ['name' => 'grp.tasks.project.update', 'parameters' => ['staffTask' => $task->reference]],
        ]);

        return $tickets->concat($tasks)->sortBy('reference', SORT_NATURAL)->values();
    }

    /**
     * Weekly burn-up from the start date: scope is the work that existed by the end of each week,
     * done is the work finished by then. Cancelled work is left out of both.
     *
     * @return array<int, array{date: string, scope: int, done: int}>
     */
    public static function burnUp(TicketProject $project, Collection $work): array
    {
        $counted = $work->where('state', '!=', 'cancelled');
        $end     = Carbon::today();
        $weeks   = [];

        for ($week = $project->start_date->copy()->startOfWeek(); $week->lte($end); $week->addWeek()) {
            $weekEnd = $week->copy()->endOfWeek();
            $weeks[] = [
                'date'  => $week->toDateString(),
                'scope' => $counted->filter(fn (array $item) => $item['created_at']->lte($weekEnd))->count(),
                'done'  => $counted->filter(fn (array $item) => $item['done_at']?->lte($weekEnd))->count(),
            ];
        }

        return $weeks;
    }

    /**
     * @return array<int, array{hash: string, subject: string|null, version: string|null, deployed_at: string|null, reference: string, url: string}>
     */
    public static function commits(Collection $work): array
    {
        return $work->where('type', 'ticket')
            ->flatMap(fn (array $item) => collect($item['commits'])->map(fn (array $commit) => [
                'hash'        => $commit['hash'] ?? '',
                'subject'     => $commit['subject'] ?? null,
                'version'     => $commit['version'] ?? null,
                'deployed_at' => $commit['deployed_at'] ?? null,
                'reference'   => $item['reference'],
                'url'         => $item['url'],
            ]))
            ->unique(fn (array $commit) => $commit['hash'].$commit['reference'])
            ->sortByDesc('deployed_at')
            ->values()
            ->all();
    }

    /**
     * What happened on the project, newest first: work added and finished, deployments,
     * milestones reached and progress updates.
     *
     * @return array<int, array{at: mixed, icon: string, text: string, url: string|null, by: string|null}>
     */
    public static function activity(TicketProject $project, Collection $work, Collection $updates, array $commits): array
    {
        $events = collect();

        foreach ($work as $item) {
            $events->push(['at' => $item['created_at'], 'icon' => 'fal fa-plus-circle', 'text' => __(':reference opened: :subject', ['reference' => $item['reference'], 'subject' => $item['subject']]), 'url' => $item['url'], 'by' => null]);
            if ($item['done_at']) {
                $events->push(['at' => $item['done_at'], 'icon' => 'fal fa-check-circle', 'text' => __(':reference done: :subject', ['reference' => $item['reference'], 'subject' => $item['subject']]), 'url' => $item['url'], 'by' => $item['assignee']['name'] ?? null]);
            }
        }

        foreach ($commits as $commit) {
            if ($commit['deployed_at']) {
                $events->push(['at' => $commit['deployed_at'], 'icon' => 'fal fa-rocket', 'text' => __('Deployed :version for :reference: :subject', ['version' => $commit['version'] ?? '', 'reference' => $commit['reference'], 'subject' => $commit['subject'] ?? '']), 'url' => $commit['url'], 'by' => null]);
            }
        }

        foreach ($project->milestones->whereNotNull('done_at') as $milestone) {
            $events->push(['at' => $milestone->done_at, 'icon' => 'fal fa-flag-checkered', 'text' => __('Milestone reached: :name', ['name' => $milestone->name]), 'url' => null, 'by' => null]);
        }

        foreach ($updates as $update) {
            $events->push(['at' => $update['created_at'], 'icon' => 'fal fa-comment-alt-lines', 'text' => __('Progress update'), 'url' => null, 'by' => $update['author']['name'] ?? null]);
        }

        return $events->sortByDesc(fn (array $event) => Carbon::parse($event['at'])->getTimestamp())->take(150)->values()->all();
    }

    /**
     * @return array<int, array{person: array|null, todo: int, in_progress: int, done: int}>
     */
    public static function workload(Collection $work): array
    {
        return $work->where('state', '!=', 'cancelled')
            ->groupBy(fn (array $item) => $item['assignee']['id'] ?? 0)
            ->map(fn (Collection $items) => [
                'person'      => $items->first()['assignee'],
                'todo'        => $items->where('state', 'todo')->count(),
                'in_progress' => $items->where('state', 'in_progress')->count(),
                'done'        => $items->where('state', 'done')->count(),
            ])
            ->sortByDesc(fn (array $row) => $row['todo'] + $row['in_progress'])
            ->values()
            ->all();
    }

    /**
     * Warnings worth seeing before anything else on the page: a project nobody has reported on,
     * milestones past their date, work running behind time, or every ticket finished while
     * milestones are still open (the remaining work is not tracked).
     *
     * @param  array<int, array<string, mixed>>  $milestones
     * @param  array<string, mixed>  $progress
     * @return array<int, array{key: string, level: string, text: string}>
     */
    public static function indicators(TicketProject $project, array $milestones, array $progress, mixed $lastUpdateAt): array
    {
        if ($project->status !== TicketProjectStatusEnum::ACTIVE) {
            return [];
        }

        $today      = Carbon::today();
        $indicators = [];

        $daysSinceUpdate = $lastUpdateAt ? (int) Carbon::parse($lastUpdateAt)->startOfDay()->diffInDays($today) : null;
        if ($daysSinceUpdate === null && $project->start_date->diffInDays($today, false) > 7) {
            $indicators[] = ['key' => 'stale_update', 'level' => 'warning', 'text' => __('No progress update has been posted yet')];
        } elseif ($daysSinceUpdate !== null && $daysSinceUpdate > 14) {
            $indicators[] = ['key' => 'stale_update', 'level' => 'warning', 'text' => __('The last progress update was :days days ago', ['days' => $daysSinceUpdate])];
        }

        if ($progress['days_left'] !== null && $progress['days_left'] < 0) {
            $indicators[] = ['key' => 'past_target', 'level' => 'danger', 'text' => __('The target date passed :days days ago', ['days' => -$progress['days_left']])];
        } elseif ($progress['percent'] !== null && $progress['time_percent'] !== null && $progress['percent'] + 10 < $progress['time_percent']) {
            $indicators[] = ['key' => 'behind', 'level' => 'danger', 'text' => __('Work done (:work%) is behind time used (:time%)', ['work' => $progress['percent'], 'time' => $progress['time_percent']])];
        }

        $openMilestones = collect($milestones)->whereNull('done_at');
        foreach ($openMilestones as $milestone) {
            if (!$milestone['due_date'] || $milestone['due_date'] >= $today->toDateString()) {
                continue;
            }
            $indicators[] = $milestone['total'] > 0 && $milestone['done'] === $milestone['total']
                ? ['key' => 'milestone_ready', 'level' => 'info', 'text' => __('“:name” has all its work done but is not marked done', ['name' => $milestone['name']])]
                : ['key' => 'milestone_overdue', 'level' => 'danger', 'text' => __('“:name” was due on :date and is not done', ['name' => $milestone['name'], 'date' => Carbon::parse($milestone['due_date'])->isoFormat('D MMM')])];
        }

        if ($progress['open'] === 0 && $openMilestones->isNotEmpty()) {
            $indicators[] = ['key' => 'untracked_work', 'level' => 'warning', 'text' => trans_choice('All tracked work is done but :count milestone is still open: add the remaining work as tickets or tasks|All tracked work is done but :count milestones are still open: add the remaining work as tickets or tasks', $openMilestones->count(), ['count' => $openMilestones->count()])];
        }

        return $indicators;
    }

    public function workTableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->name('work')
                ->withEmptyState(['title' => __('No work matches')])
                ->column(key: 'status', label: '', canBeHidden: false)
                ->column(key: 'reference', label: __('Reference'), canBeHidden: false)
                ->column(key: 'subject', label: __('Subject'), canBeHidden: false)
                ->column(key: 'milestone', label: __('Milestone'), canBeHidden: false)
                ->column(key: 'status_label', label: __('Status'), canBeHidden: false)
                ->column(key: 'assignee', label: __('Assignee'), canBeHidden: false)
                ->column(key: 'updated_at', label: __('Updated'), canBeHidden: false)
                ->column(key: 'actions', label: '', canBeHidden: false);
        };
    }

    public function commitsTableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->name('commits')
                ->withEmptyState(['title' => __('No commits recorded on this project\'s tickets yet')])
                ->column(key: 'version', label: __('Version'), canBeHidden: false)
                ->column(key: 'deployed_at', label: __('Deployed'), canBeHidden: false)
                ->column(key: 'hash', label: __('Commit'), canBeHidden: false)
                ->column(key: 'subject', label: __('Subject'), canBeHidden: false)
                ->column(key: 'reference', label: __('Ticket'), canBeHidden: false);
        };
    }

    public function htmlResponse(TicketProject $project, ActionRequest $request): Response
    {
        $user = $request->user();
        $work = self::workItems($project, $user);

        $totals = IndexTicketProjects::workTotals($project);

        $updates = $project->updates()->with('author.image')->latest('id')->limit(200)->get()
            ->each(fn (TicketProjectUpdate $update) => $update->setRelation('project', $project))
            ->map(fn (TicketProjectUpdate $update) => [
                'id'           => $update->id,
                'body'         => $update->body,
                'health'       => $update->health?->value,
                'health_label' => $update->health ? TicketProjectHealthEnum::labels()[$update->health->value] : null,
                'author'       => IndexTicketProjects::person($update->author),
                'created_at'   => $update->created_at,
                'is_edited'    => $update->updated_at !== null && $update->created_at !== null && $update->updated_at->gt($update->created_at->copy()->addMinute()),
                'can_edit'     => $update->canBeEditedBy($user),
                'can_delete'   => $update->canBeDeletedBy($user),
            ]);

        $commits    = self::commits($work);
        $progress     = IndexTicketProjects::progress($project, ...$totals);
        $postedHealth = $updates->firstWhere('health', '!==', null);
        $health       = IndexTicketProjects::health($project, TicketProjectHealthEnum::tryFrom($postedHealth['health'] ?? ''), $progress);
        $health['created_at'] = match ($health['health']) {
            'overdue'                  => $project->target_date->toDateString(),
            'not_started', 'work_done' => null,
            default                    => $postedHealth['created_at'] ?? null,
        };
        $milestones = $project->milestones->map(function (TicketProjectMilestone $milestone) use ($work) {
            $items = $work->where('milestone_id', $milestone->id)->where('state', '!=', 'cancelled');

            return [
                'id'          => $milestone->id,
                'name'        => $milestone->name,
                'description' => $milestone->description,
                'start_date'  => $milestone->start_date?->toDateString(),
                'due_date'    => $milestone->due_date?->toDateString(),
                'done_at'     => $milestone->done_at?->toDateString(),
                'total'       => $items->count(),
                'done'        => $items->where('state', 'done')->count(),
            ];
        })->values()->all();

        return Inertia::render(
            'Tickets/TicketProject',
            [
                'breadcrumbs' => array_merge(
                    $this->moduleScopeParentBreadcrumbs(),
                    [
                        ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.index'], 'label' => __('Projects')]],
                    ],
                    $project->parent ? [['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.show', 'parameters' => [$project->parent->slug]], 'label' => $project->parent->name]]] : [],
                    [
                        ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.show', 'parameters' => [$project->slug]], 'label' => $project->name]],
                    ]
                ),
                'title'    => $project->name,
                'pageHead' => [
                    'model' => __('Project'),
                    'title' => $project->name,
                    'icon'  => ['fal', 'fa-project-diagram'],
                ],
                'project' => [
                    'id'           => $project->id,
                    'slug'         => $project->slug,
                    'name'         => $project->name,
                    'description'  => $project->description,
                    'status'       => $project->status->value,
                    'status_label' => TicketProjectStatusEnum::labels()[$project->status->value],
                    'is_pinned'    => $project->is_pinned,
                    'start_date'   => $project->start_date->toDateString(),
                    'target_date'  => $project->target_date?->toDateString(),
                    'owner'        => IndexTicketProjects::person($project->owner),
                    'members'      => $project->members->map(fn (User $member) => IndexTicketProjects::person($member))->values()->all(),
                    'health'       => $health['health'] ?? null,
                    'health_label' => $health['health_label'] ?? null,
                    'health_at'    => $health['created_at'] ?? null,
                    'last_update_at' => $updates->first()['created_at'] ?? null,
                    'quiet_days'   => IndexTicketProjects::quietDays($project),
                    'parent'       => $project->parent ? ['id' => $project->parent->id, 'slug' => $project->parent->slug, 'name' => $project->parent->name] : null,
                ],
                'sub_projects' => TicketProjectsResource::collection($project->children)->resolve(),
                'milestones'  => $milestones,
                'indicators'  => self::indicators($project, $milestones, $progress, $updates->first()['created_at'] ?? null),
                'progress'    => $progress,
                'hidden_work' => $totals['total'] - $work->count(),
                'work'        => $work->map(fn (array $item) => collect($item)->except('commits')->all())->all(),
                'burn_up'     => self::burnUp($project, $work),
                'commits'     => $commits,
                'activity'    => self::activity($project, $work, $updates, $commits),
                'workload'    => self::workload($work),
                'updates'     => $updates->all(),
                'files'       => $project->projectFiles(),
                'can_edit'    => !$project->isClosed() && $project->canBeEditedBy($user),
                'can_reopen'  => $project->isClosed() && $project->canBeEditedBy($user),
                'options'     => [
                    'statuses' => TicketProjectStatusEnum::options(),
                    'healths'  => TicketProjectHealthEnum::options(),
                    'staff'    => IndexTicketProjects::staffOptions($this->group),
                    'parents'  => $project->children->isEmpty()
                        ? collect(IndexTicketProjects::parentOptions($this->group))->where('value', '!=', $project->id)->values()->all()
                        : [],
                ],
                'routes' => [
                    'update'      => ['name' => 'grp.models.ticket_project.update', 'parameters' => ['ticketProject' => $project->id]],
                    'post_update' => ['name' => 'grp.models.ticket_project.update.store', 'parameters' => ['ticketProject' => $project->id]],
                    'attach_work' => ['name' => 'grp.models.ticket_project.work.attach', 'parameters' => ['ticketProject' => $project->id]],
                    'store_file'  => ['name' => 'grp.models.ticket_project.files.store', 'parameters' => ['ticketProject' => $project->id]],
                    'create_ticket' => ['name' => 'grp.tickets.create', 'parameters' => ['project' => $project->slug]],
                ],
            ]
        )->table($this->workTableStructure())->table($this->commitsTableStructure());
    }
}
