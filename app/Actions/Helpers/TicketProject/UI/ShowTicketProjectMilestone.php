<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\TicketProject\UI;

use App\Actions\Helpers\Ticket\UI\WithTicketsScope;
use App\Actions\OrgAction;
use App\Models\Helpers\TicketProject;
use App\Models\Helpers\TicketProjectMilestone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowTicketProjectMilestone extends OrgAction
{
    use WithTicketsScope;

    public function authorize(ActionRequest $request): bool
    {
        return ShowTicketProject::make()->authorize($request);
    }

    public function asController(TicketProject $ticketProject, TicketProjectMilestone $milestone, ActionRequest $request): TicketProjectMilestone
    {
        $this->initialisationFromTicketsScope($request);

        return $milestone->setRelation('project', $ticketProject->load('milestones'));
    }

    /**
     * Work of the milestone and its time: done, in progress and to do (cancelled left out),
     * how far the dates have run and how many days are left to the due date.
     *
     * @return array<string, mixed>
     */
    public static function stats(TicketProjectMilestone $milestone, Collection $work): array
    {
        $counted  = $work->where('state', '!=', 'cancelled');
        $total    = $counted->count();
        $done     = $counted->where('state', 'done')->count();
        $today    = Carbon::today();
        $start    = self::startDate($milestone, $work);
        $due      = $milestone->due_date;
        $span     = $due ? max(1, (int) $start->diffInDays($due)) : null;
        $elapsed  = max(0, (int) $start->diffInDays($today, false));
        $ofType   = fn (string $type) => ['done' => $counted->where('type', $type)->where('state', 'done')->count(), 'total' => $counted->where('type', $type)->count()];

        return [
            'total'        => $total,
            'done'         => $done,
            'in_progress'  => $counted->where('state', 'in_progress')->count(),
            'todo'         => $counted->where('state', 'todo')->count(),
            'cancelled'    => $work->count() - $total,
            'percent'      => $total ? (int) round(100 * $done / $total) : ($milestone->done_at ? 100 : null),
            'tickets'      => $ofType('ticket'),
            'tasks'        => $ofType('task'),
            'start_date'   => $start->toDateString(),
            'days_left'    => $due && !$milestone->done_at ? (int) $today->diffInDays($due, false) : null,
            'time_percent' => $span && !$milestone->done_at ? (int) min(100, round(100 * $elapsed / $span)) : null,
            'took_days'    => $milestone->done_at ? max(0, (int) $start->diffInDays($milestone->done_at->copy()->startOfDay())) : null,
            'people'       => $counted->pluck('assignee.id')->filter()->unique()->count(),
        ];
    }

    public static function startDate(TicketProjectMilestone $milestone, Collection $work): Carbon
    {
        return $milestone->start_date
            ?? $work->pluck('created_at')->filter()->min()?->copy()->startOfDay()
            ?? $milestone->project->start_date;
    }

    public function htmlResponse(TicketProjectMilestone $milestone, ActionRequest $request): Response
    {
        $project  = $milestone->project;
        $siblings = $project->milestones->values();
        $index    = $siblings->search(fn (TicketProjectMilestone $sibling) => $sibling->id === $milestone->id);
        $work     = ShowTicketProject::workItems($project, $request->user())->where('milestone_id', $milestone->id)->values();
        $commits  = ShowTicketProject::commits($work);
        $link     = fn (?TicketProjectMilestone $sibling) => $sibling ? ['id' => $sibling->id, 'name' => $sibling->name] : null;

        $milestoneOnly = (clone $project)->setRelation('milestones', collect([$milestone]));

        return Inertia::render(
            'Tickets/TicketProjectMilestone',
            [
                'breadcrumbs' => array_merge(
                    $this->moduleScopeParentBreadcrumbs(),
                    [
                        ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.index'], 'label' => __('Projects')]],
                        ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.show', 'parameters' => [$project->slug]], 'label' => $project->name]],
                        ['type' => 'simple', 'simple' => ['route' => ['name' => 'grp.projects.milestones.show', 'parameters' => [$project->slug, $milestone->id]], 'label' => $milestone->name]],
                    ]
                ),
                'title'    => $milestone->name,
                'pageHead' => [
                    'model' => __('Milestone :position of :count', ['position' => $index + 1, 'count' => $siblings->count()]),
                    'title' => $milestone->name,
                    'icon'  => ['fal', 'fa-flag-checkered'],
                ],
                'project' => [
                    'id'          => $project->id,
                    'slug'        => $project->slug,
                    'name'        => $project->name,
                    'target_date' => $project->target_date?->toDateString(),
                ],
                'milestone' => [
                    'id'          => $milestone->id,
                    'name'        => $milestone->name,
                    'description' => $milestone->description,
                    'start_date'  => $milestone->start_date?->toDateString(),
                    'due_date'    => $milestone->due_date?->toDateString(),
                    'done_at'     => $milestone->done_at?->toDateString(),
                ],
                'previous'  => $link($index > 0 ? $siblings[$index - 1] : null),
                'next'      => $link($siblings[$index + 1] ?? null),
                'stats'     => self::stats($milestone, $work),
                'work'      => $work->map(fn (array $item) => collect($item)->except('commits')->all())->all(),
                'burn_up'   => ShowTicketProject::burnUp(self::startDate($milestone, $work), $work),
                'commits'   => $commits,
                'activity'  => ShowTicketProject::activity($milestoneOnly, $work, collect(), $commits),
                'workload'  => ShowTicketProject::workload($work),
                'can_edit'  => !$project->isClosed() && $project->canBeEditedBy($request->user()),
                'routes'    => [
                    'update' => ['name' => 'grp.models.ticket_project.update', 'parameters' => ['ticketProject' => $project->id]],
                ],
            ]
        );
    }
}
