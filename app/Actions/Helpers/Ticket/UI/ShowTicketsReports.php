<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 03 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Ticket\UI;

use App\Actions\Helpers\Ticket\GetTicketBadgeData;
use App\Actions\OrgAction;
use App\Enums\Helpers\Ticket\TicketKindEnum;
use App\Enums\Helpers\Ticket\TicketModuleEnum;
use App\Enums\Helpers\Ticket\TicketStatusEnum;
use App\Enums\Helpers\Ticket\TicketTypeEnum;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\User;
use Illuminate\Support\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Organisation;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowTicketsReports extends OrgAction
{
    use WithTicketsScope;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function handle(Group $group, string $interval, ?User $viewer = null, ?User $assignee = null, string $timezone = 'UTC', array $types = []): array
    {
        $base = Ticket::where('tickets.group_id', $group->id)
            ->when($viewer, fn ($query) => $query->visibleTo($viewer))
            ->when($types, fn ($query) => $query->whereIn('tickets.type', $types))
            ->when($assignee, fn ($query) => $query->where(
                fn ($involved) => $involved->where('tickets.assignee_id', $assignee->id)
                    ->orWhereExists(fn ($collaborators) => $collaborators->selectRaw('1')->from('ticket_collaborators')->whereColumn('ticket_collaborators.ticket_id', 'tickets.id')->where('ticket_collaborators.user_id', $assignee->id))
            ));

        $zone        = DB::getPdo()->quote($timezone);
        [$from, $to] = $this->range($interval, (clone $base)->min('created_at'), $timezone);
        $days        = (int) $from->copy()->setTimezone($timezone)->startOfDay()->diffInDays($to->copy()->setTimezone($timezone)->startOfDay()) + 1;

        $bucket    = $from->diffInHours($to) <= 48 ? 'hour' : ($days <= 62 ? 'day' : ($days <= 400 ? 'week' : 'month'));
        $sqlFormat = $bucket === 'hour' ? 'YYYY-MM-DD HH24:00' : 'YYYY-MM-DD';

        $createdByDay  = (clone $base)->whereBetween('created_at', [$from, $to])
            ->selectRaw("to_char(date_trunc('$bucket', created_at at time zone $zone), '$sqlFormat') as day, count(*) as total")->groupBy('day')->pluck('total', 'day');
        $resolvedByDay = (clone $base)->whereBetween('resolved_at', [$from, $to])
            ->selectRaw("to_char(date_trunc('$bucket', resolved_at at time zone $zone), '$sqlFormat') as day, count(*) as total")->groupBy('day')->pluck('total', 'day');

        $closedByDay = (clone $base)->whereBetween('closed_at', [$from, $to])
            ->selectRaw("to_char(date_trunc('$bucket', closed_at at time zone $zone), '$sqlFormat') as day, count(*) as total")->groupBy('day')->pluck('total', 'day');
        $openTickets = (clone $base)->where('created_at', '<', $from)->count() - (clone $base)->where('closed_at', '<', $from)->count();

        $breakdown = (clone $base)->whereBetween('tickets.created_at', [$from, $to])
            ->selectRaw("
                to_char(date_trunc('$bucket', tickets.created_at at time zone $zone), '$sqlFormat') as day,
                coalesce(tickets.module, 'none') as module,
                coalesce(tickets.kind, 'none') as kind,
                tickets.status as status,
                case when tickets.reporter_id is null then null else tickets.reporter_type || '-' || tickets.reporter_id end as reporter,
                count(*) as total")
            ->groupBy('day', 'module', 'kind', 'status', 'reporter')
            ->toBase()
            ->get()
            ->map(fn ($row) => [$row->day, $row->module, $row->kind, $row->status, $row->reporter, (int) $row->total]);
        $labelled = fn (array $labels, int $column) => $breakdown->groupBy($column)
            ->map(fn ($rows, $value) => ['value' => $value, 'label' => $labels[$value] ?? $value, 'total' => $rows->sum(5)])
            ->sortByDesc('total')->values()->all();

        $daily  = collect();
        $cursor = $from->copy()->setTimezone($timezone)->startOf($bucket);
        $until  = $bucket === 'hour' ? $to->copy()->min(now()) : $to;
        while ($cursor->lte($until)) {
            $day         = $bucket === 'hour' ? $cursor->format('Y-m-d H:00') : $cursor->toDateString();
            $openTickets += (int) ($createdByDay[$day] ?? 0) - (int) ($closedByDay[$day] ?? 0);
            $daily->push([
                'date'    => $day,
                'created' => (int) ($createdByDay[$day] ?? 0),
                'done'    => (int) ($resolvedByDay[$day] ?? 0),
                'closed'  => (int) ($closedByDay[$day] ?? 0),
                'open'    => $openTickets,
            ]);
            $cursor->add(1, $bucket);
        }

        $medianHours = (clone $base)->whereBetween('resolved_at', [$from, $to])
            ->selectRaw('percentile_cont(0.5) within group (order by extract(epoch from resolved_at - created_at) / 3600) as median')
            ->value('median');

        $byStatus        = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $byStatusInRange = (clone $base)->whereBetween('created_at', [$from, $to])->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $createdInRange  = (clone $base)->whereBetween('tickets.created_at', [$from, $to]);
        $resolvedInRange = (clone $base)->whereBetween('tickets.resolved_at', [$from, $to])->where('tickets.created_at', '<', $from);

        $reporters = (clone $createdInRange)
            ->whereNotNull('tickets.reporter_id')
            ->leftJoin('users as reporter_users', fn ($join) => $join->where('tickets.reporter_type', 'User')->whereColumn('reporter_users.id', 'tickets.reporter_id'))
            ->leftJoin('web_users as reporter_web_users', fn ($join) => $join->where('tickets.reporter_type', 'WebUser')->whereColumn('reporter_web_users.id', 'tickets.reporter_id'))
            ->selectRaw('
                tickets.reporter_type as reporter_kind,
                tickets.reporter_id as id,
                coalesce(reporter_users.contact_name, reporter_users.username, reporter_web_users.contact_name, reporter_web_users.username) as name,
                '.self::METRICS_SQL)
            ->groupBy('tickets.reporter_type', 'tickets.reporter_id', 'reporter_users.contact_name', 'reporter_users.username', 'reporter_web_users.contact_name', 'reporter_web_users.username')
            ->orderByDesc('created')
            ->get();

        $reporterUsers = User::whereIn('id', $reporters->where('reporter_kind', 'User')->pluck('id'))->with('image')->get()->keyBy('id');

        $reporters = $reporters->map(fn ($row) => [
            'key'      => $row->reporter_kind.'-'.$row->id,
            'name'     => $row->name,
            'is_staff' => $row->reporter_kind === 'User',
            'avatar'   => $row->reporter_kind === 'User' ? $reporterUsers->get($row->id)?->imageSources(48, 48) : null,
            ...$this->metrics($row),
        ]);


        $csat = (clone $base)->whereBetween('rated_at', [$from, $to])->avg('rating');

        $monthlyCsat = (clone $base)->where('rated_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw("to_char(rated_at, 'YYYY-MM') as month, round(avg(rating)::numeric, 1) as average, count(*) as total")
            ->groupBy('month')->get()->keyBy('month');
        $csatByMonth = collect(range(11, 0))->map(function (int $back) use ($monthlyCsat) {
            $month = now()->subMonths($back)->format('Y-m');

            return ['month' => $month, 'average' => isset($monthlyCsat[$month]) ? (float) $monthlyCsat[$month]->average : null, 'total' => (int) ($monthlyCsat[$month]->total ?? 0)];
        });

        $countByQuarterHour = function ($tickets, string $column) use ($from, $to, $zone) {
            $localTime = "tickets.$column at time zone $zone";

            return (clone $tickets)->whereBetween("tickets.$column", [$from, $to])
                ->whereRaw("extract(isodow from $localTime) < 6")
                ->selectRaw("(extract(hour from $localTime) * 4 + floor(extract(minute from $localTime) / 15))::int as slot, count(*) as total")
                ->groupBy('slot')
                ->toBase()
                ->pluck('total', 'slot');
        };
        $ticketsOfEveryone     = Ticket::where('tickets.group_id', $group->id)->when($viewer, fn ($query) => $query->visibleTo($viewer));
        $createdByQuarterHour  = $countByQuarterHour($ticketsOfEveryone, 'created_at');
        $startedByQuarterHour  = $countByQuarterHour($base, 'started_at');
        $resolvedByQuarterHour = $countByQuarterHour($base, 'resolved_at');
        $closedByQuarterHour   = $countByQuarterHour($base, 'closed_at');
        $byQuarterHour         = collect(range(0, 95))->map(fn (int $slot) => [
            'slot'    => $slot,
            'created' => (int) ($createdByQuarterHour[$slot] ?? 0),
            'started' => (int) ($startedByQuarterHour[$slot] ?? 0),
            'done'    => (int) ($resolvedByQuarterHour[$slot] ?? 0),
            'closed'  => (int) ($closedByQuarterHour[$slot] ?? 0),
        ]);

        $oldestOpen = (clone $base)->whereNotIn('status', [TicketStatusEnum::RESOLVED, TicketStatusEnum::CANCELLED])->orderBy('created_at')->first();

        return [
            'interval'      => $interval,
            'assignee'      => $assignee?->username,
            'types'         => $types,
            'days'          => $days,
            'bucket'        => $bucket,
            'from'          => $from->copy()->setTimezone($timezone)->toDateString(),
            'created'       => $daily->sum('created'),
            'done'          => $daily->sum('done'),
            'closed'        => $daily->sum('closed'),
            'open'          => (int) $byStatus->except(['resolved', 'cancelled'])->sum(),
            'median_hours'  => $medianHours === null ? null : round((float) $medianHours, 1),
            'oldest_open'   => $oldestOpen ? ['reference' => $oldestOpen->reference, 'age_days' => (int) Carbon::parse($oldestOpen->created_at)->diffInDays()] : null,
            'csat'          => $csat === null ? null : round((float) $csat, 1),
            'csat_by_month' => $csatByMonth->values()->all(),
            'daily'         => $daily->values()->all(),
            'timezone'      => $timezone,
            'by_quarter_hour' => $byQuarterHour->all(),
            'weekdays'        => collect(CarbonPeriod::create($from->copy()->setTimezone($timezone)->startOfDay(), $to->copy()->setTimezone($timezone)->startOfDay()))->reject(fn ($day) => $day->isWeekend())->count(),
            'breakdown'     => $breakdown->values()->all(),
            'modules'       => $labelled(TicketModuleEnum::labels() + ['none' => __('No module')], 1),
            'kinds'         => $labelled(TicketKindEnum::labels() + ['none' => __('No kind')], 2),
            'by_status'     => collect(TicketStatusEnum::cases())->map(fn (TicketStatusEnum $status) => [
                'status' => $status->value,
                'label'  => TicketStatusEnum::labels()[$status->value],
                'color'  => TicketStatusEnum::stateIcon()[$status->value]['color'],
                'total'  => (int) ($byStatusInRange[$status->value] ?? 0),
            ])->values()->all(),
            'assignees'       => $this->assigneeRows($createdInRange),
            'assignees_total' => $this->metrics((clone $createdInRange)->selectRaw(self::METRICS_SQL)->first()),
            'reporters'       => $reporters->all(),
            'resolvers'       => $this->assigneeRows($resolvedInRange),
            'resolvers_total' => $this->metrics((clone $resolvedInRange)->selectRaw(self::METRICS_SQL)->first()),
        ];
    }

    private const string METRICS_SQL = "
        count(*) as created,
        count(*) filter (where tickets.status not in ('resolved', 'cancelled')) as open,
        count(*) filter (where tickets.status = 'assigned') as assigned,
        count(*) filter (where tickets.status = 'in_progress') as in_progress,
        count(*) filter (where tickets.status = 'resolved') as resolved,
        count(*) filter (where tickets.status = 'cancelled') as cancelled,
        count(*) filter (where tickets.resolved_at is not null) as done,
        percentile_cont(0.5) within group (order by extract(epoch from tickets.resolved_at - tickets.created_at) / 3600)
            filter (where tickets.resolved_at is not null) as median_hours,
        max(extract(epoch from now() - tickets.created_at) / 86400) filter (where tickets.status not in ('resolved', 'cancelled')) as longest_wait_days,
        round(avg(tickets.rating), 1) as rating,
        count(tickets.rating) as ratings
    ";

    private const array EMPTY_METRICS = [
        'created'           => 0,
        'open'              => 0,
        'assigned'          => 0,
        'in_progress'       => 0,
        'resolved'          => 0,
        'cancelled'         => 0,
        'done'              => 0,
        'median_hours'      => null,
        'longest_wait_days' => null,
        'rating'            => null,
        'ratings'           => 0,
    ];

    private function assigneeRows($query): array
    {
        $assignedRows = (clone $query)
            ->join('users', 'users.id', '=', 'tickets.assignee_id')
            ->selectRaw('users.id as id, users.username as username, coalesce(users.contact_name, users.username) as name, '.self::METRICS_SQL)
            ->groupBy('users.id', 'users.contact_name', 'users.username')
            ->get()
            ->keyBy('id');

        $collaboratingRows = (clone $query)
            ->join('ticket_collaborators', 'ticket_collaborators.ticket_id', '=', 'tickets.id')
            ->join('users', 'users.id', '=', 'ticket_collaborators.user_id')
            ->where(fn ($notAssignee) => $notAssignee->whereNull('tickets.assignee_id')->orWhereColumn('tickets.assignee_id', '!=', 'ticket_collaborators.user_id'))
            ->selectRaw("
                users.id as id,
                users.username as username,
                coalesce(users.contact_name, users.username) as name,
                count(*) filter (where tickets.status = 'assigned') as assigned,
                count(*) filter (where tickets.status = 'in_progress') as in_progress,
                count(*) filter (where tickets.status not in ('resolved', 'cancelled')) as open,
                count(*) filter (where tickets.resolved_at is not null) as done
            ")
            ->groupBy('users.id', 'users.contact_name', 'users.username')
            ->get()
            ->keyBy('id');

        $userIds = $assignedRows->keys()->merge($collaboratingRows->keys())->unique()->values();
        $users   = User::whereIn('id', $userIds)->with('image')->get()->keyBy('id');

        return $userIds
            ->map(function ($userId) use ($assignedRows, $collaboratingRows, $users) {
                $assignedRow      = $assignedRows->get($userId);
                $collaboratingRow = $collaboratingRows->get($userId);
                $name             = $assignedRow->name ?? $collaboratingRow->name;

                return [
                    'name'          => $name,
                    'username'      => $assignedRow->username ?? $collaboratingRow->username,
                    'short_name'    => strtok((string) $name, ' '),
                    'avatar'        => $users->get($userId)?->imageSources(48, 48),
                    ...($assignedRow ? $this->metrics($assignedRow) : self::EMPTY_METRICS),
                    'collaborating' => [
                        'assigned'    => (int) ($collaboratingRow->assigned ?? 0),
                        'in_progress' => (int) ($collaboratingRow->in_progress ?? 0),
                        'open'        => (int) ($collaboratingRow->open ?? 0),
                        'done'        => (int) ($collaboratingRow->done ?? 0),
                    ],
                ];
            })
            ->sortBy(fn (array $row) => [-($row['open'] + $row['collaborating']['open']), -($row['done'] + $row['collaborating']['done'])])
            ->values()
            ->all();
    }

    private function metrics(object $row): array
    {
        return [
            'created'           => (int) $row->created,
            'open'              => (int) $row->open,
            'assigned'          => (int) $row->assigned,
            'in_progress'       => (int) $row->in_progress,
            'resolved'          => (int) $row->resolved,
            'cancelled'         => (int) $row->cancelled,
            'done'              => (int) $row->done,
            'median_hours'      => $row->median_hours === null ? null : round((float) $row->median_hours, 1),
            'longest_wait_days' => $row->longest_wait_days === null ? null : (int) $row->longest_wait_days,
            'rating'            => $row->rating === null ? null : (float) $row->rating,
            'ratings'           => (int) $row->ratings,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function range(string $interval, ?string $oldestCreatedAt, string $timezone): array
    {
        $now = fn () => now($timezone);

        return array_map(fn (Carbon $boundary) => $boundary->utc(), match ($interval) {
            '1h'    => [$now()->subHour(), $now()],
            '3h'    => [$now()->subHours(3), $now()],
            '24h'   => [$now()->subDay(), $now()],
            'tdy'   => [$now()->startOfDay(), $now()->endOfDay()],
            'ld'    => [$now()->subDay()->startOfDay(), $now()->subDay()->endOfDay()],
            '3d'    => [$now()->subDays(3)->startOfDay(), $now()->endOfDay()],
            '1w'    => [$now()->subWeek()->startOfDay(), $now()->endOfDay()],
            'lw'    => [$now()->subWeek()->startOfWeek(), $now()->subWeek()->endOfWeek()],
            '1m'    => [$now()->subMonth()->startOfDay(), $now()->endOfDay()],
            'lm'    => [$now()->subMonth()->startOfMonth(), $now()->subMonth()->endOfMonth()],
            '1q'    => [$now()->subQuarter()->startOfDay(), $now()->endOfDay()],
            '1y'    => [$now()->subYear()->startOfDay(), $now()->endOfDay()],
            default => [Carbon::parse($oldestCreatedAt ?? 'now')->setTimezone($timezone)->startOfDay(), $now()->endOfDay()],
        });
    }

    public function asController(ActionRequest $request): array
    {
        $this->initialisationFromTicketsScope($request);

        return $this->statsFromRequest($request);
    }

    public function inOrganisation(Organisation $organisation, ActionRequest $request): array
    {
        $this->initialisationFromTicketsScope($request, $organisation);

        return $this->statsFromRequest($request);
    }

    public function inShop(Organisation $organisation, Shop $shop, ActionRequest $request): array
    {
        $this->initialisationFromTicketsScope($request, $organisation, $shop);

        return $this->statsFromRequest($request);
    }

    private function statsFromRequest(ActionRequest $request): array
    {
        $assignee = $request->filled('assignee')
            ? GetTicketBadgeData::engineers($this->group->id)->firstWhere('username', $request->query('assignee'))
            : null;

        $types = collect(explode(',', (string) $request->query('types')))
            ->map(fn (string $type) => TicketTypeEnum::tryFrom($type)?->value)
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $this->handle($this->group, IndexTickets::make()->createdInterval(), $request->user(), $assignee, $request->user()->timezone_name, $types);
    }

    public function htmlResponse(array $stats): Response
    {
        return Inertia::render(
            'Tickets/TicketsReports',
            [
                'breadcrumbs' => array_merge(
                    $this->ticketsBreadcrumbs(),
                    [['type' => 'simple', 'simple' => ['route' => $this->ticketsRoute('reports'), 'label' => __('Reports')]]]
                ),
                'title'       => __('Tickets reports'),
                'pageHead'    => [
                    'title' => __('Tickets reports'),
                    'icon'  => ['fal', 'fa-chart-line'],
                ],
                'stats'            => $stats,
                'createdIntervals' => IndexTickets::make()->createdIntervalOptions(),
                'assigneeOptions'  => GetTicketBadgeData::engineers($this->group->id)
                    ->map(fn (User $engineer) => ['label' => $engineer->contact_name ?: $engineer->username, 'value' => $engineer->username])
                    ->sortBy('label')
                    ->values(),
                'labels'           => $this->labels(),
                'typeOptions'      => collect(TicketTypeEnum::cases())
                    ->map(fn (TicketTypeEnum $type) => ['label' => $type->prefix(), 'value' => $type->value])
                    ->values(),
            ]
        );
    }

    /**
     * @return array<string, array<int|string, string|array<string, string>>>
     */
    private function labels(): array
    {
        return [
            'report_tabs' => [
                ['key' => 'overview', 'label' => __('Overview')],
                ['key' => 'modules', 'label' => __('By module')],
                ['key' => 'kinds', 'label' => __('By kind')],
                ['key' => 'reporters', 'label' => __('By reporter')],
                ['key' => 'time_of_day', 'label' => __('By time of day')],
            ],
            'people_tabs' => [
                ['key' => 'assignees', 'label' => __('Engineers')],
                ['key' => 'reporters', 'label' => __('Reporters')],
            ],
            'involvement_tabs' => [
                ['key' => 'assignee', 'label' => __('Assigned')],
                ['key' => 'collaborator', 'label' => __('Collaborating')],
                ['key' => 'involved', 'label' => __('Both')],
            ],
            'module_mode_tabs' => [
                ['key' => 'count', 'label' => __('Count')],
                ['key' => 'share', 'label' => __('Share %')],
            ],
            'slot_options' => [
                ['value' => '15', 'label' => __('15 minutes')],
                ['value' => '30', 'label' => __('30 minutes')],
                ['value' => '60', 'label' => __('1 hour')],
            ],
            'reporter_columns' => [
                ['key' => 'name', 'label' => __('Reporter')],
                ['key' => 'created', 'label' => __('Created')],
                ['key' => 'open', 'label' => __('Still open')],
                ['key' => 'resolved', 'label' => __('Resolved')],
                ['key' => 'cancelled', 'label' => __('Cancelled')],
                ['key' => 'median_hours', 'label' => __('Median time to resolve (days)')],
                ['key' => 'longest_wait_days', 'label' => __('Longest wait (days)')],
                ['key' => 'rating', 'label' => __('Average rating')],
            ],
            'engineer_columns' => [
                ['key' => 'short_name', 'label' => __('Engineer')],
                ['key' => 'assigned', 'label' => __('To do')],
                ['key' => 'in_progress', 'label' => __('Working on')],
                ['key' => 'open', 'label' => __('Still open')],
                ['key' => 'done', 'label' => __('Resolved')],
                ['key' => 'median_hours', 'label' => __('Median time to resolve (days)')],
                ['key' => 'longest_wait_days', 'label' => __('Longest wait (days)')],
                ['key' => 'rating', 'label' => __('Average rating')],
            ],
            'time_of_day_series' => [
                'created' => __('Created'),
                'started' => __('Work started'),
                'done' => __('Resolved'),
                'closed' => __('Closed'),
            ],
        ];
    }
}
