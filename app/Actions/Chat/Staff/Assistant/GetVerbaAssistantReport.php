<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Assistant;

use App\Models\SysAdmin\Group;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * How @Aiku is used (INI-460): people's own assistants next to our paid API. Only counts, times and cost, never text.
 * Two figures are estimates and the page says so. The tools of an own assistant are the MCP calls its person made
 * between opening and answering the question. What own assistants saved is their answers times the average cost of a
 * paid answer in the period, or MERLIN_COST_PER_QUESTION when there was none.
 */
class GetVerbaAssistantReport
{
    use AsObject;

    public const float MERLIN_COST_PER_QUESTION = 0.086;

    public const int ROWS = 15;

    /**
     * @return array<string, mixed>
     */
    public function handle(Group $group, Carbon $from, Carbon $to, string $by): array
    {
        $bindings = ['group' => $group->id, 'from' => $from, 'to' => $to];
        $where    = 'q.group_id = :group and q.created_at >= :from and q.created_at < :to';

        $routes = collect(DB::select(
            "select q.route, count(*) as asked, count(distinct q.user_id) as people,
                count(*) filter (where q.status = 'answered') as answered,
                count(*) filter (where q.status in ('waiting', 'working')) as waiting,
                count(*) filter (where q.status = 'failed') as failed,
                count(*) filter (where q.status = 'limited') as limited,
                count(*) filter (where q.shared_at is not null) as shared,
                percentile_cont(0.5) within group (order by extract(epoch from q.answered_at - q.created_at)) filter (where q.answered_at is not null) as median_seconds,
                coalesce(sum(q.cost), 0) as cost
            from verba_questions q where {$where} group by q.route",
            $bindings
        ))->keyBy('route');

        $own         = $this->route($routes->get('own_assistant'));
        $api         = $this->route($routes->get('api'));
        $hasApiPrice = $api['answered'] > 0 && $api['cost'] > 0;
        $perAnswer   = $hasApiPrice ? $api['cost'] / $api['answered'] : self::MERLIN_COST_PER_QUESTION;

        return [
            'own_assistant'    => $own,
            'api'              => $api,
            'saved'            => round($own['answered'] * $perAnswer, 2),
            'saved_from_merlin' => !$hasApiPrice,
            'series'           => $this->series($bindings, $where, $by),
            'people'           => $this->groups($bindings, $where, 'coalesce(u.contact_name, u.username)', 'join users u on u.id = q.user_id', 'u.id, u.contact_name, u.username'),
            'teams'            => $this->groups(
                $bindings,
                $where,
                't.name',
                'join staff_conversation_participants p on p.user_id = q.user_id and p.left_at is null
                join staff_conversations t on t.id = p.staff_conversation_id and t.team_job_position_codes is not null and t.team_archived_at is null',
                't.id, t.name'
            ),
            'tools'            => $this->tools($bindings, $where),
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    private function route(?object $row): array
    {
        return [
            'asked'          => (int) ($row->asked ?? 0),
            'people'         => (int) ($row->people ?? 0),
            'answered'       => (int) ($row->answered ?? 0),
            'waiting'        => (int) ($row->waiting ?? 0),
            'failed'         => (int) ($row->failed ?? 0),
            'limited'        => (int) ($row->limited ?? 0),
            'shared'         => (int) ($row->shared ?? 0),
            'median_seconds' => isset($row->median_seconds) ? (int) round((float) $row->median_seconds) : null,
            'cost'           => round((float) ($row->cost ?? 0), 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @return array{own_assistant: array<string, int>, api: array<string, int>}
     */
    private function series(array $bindings, string $where, string $by): array
    {
        $rows = collect(DB::select(
            "select date_trunc(:by, q.created_at)::date as bucket, q.route, count(*) as asked from verba_questions q where {$where} group by 1, 2",
            [...$bindings, 'by' => $by]
        ));

        return [
            'own_assistant' => $rows->where('route', 'own_assistant')->mapWithKeys(fn ($row) => [(string) $row->bucket => (int) $row->asked])->all(),
            'api'           => $rows->where('route', 'api')->mapWithKeys(fn ($row) => [(string) $row->bucket => (int) $row->asked])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @return array<int, array{name: string, own_assistant: int, api: int, cost: float}>
     */
    private function groups(array $bindings, string $where, string $name, string $joins, string $groupBy): array
    {
        return array_map(fn ($row) => [
            'name'          => (string) $row->name,
            'own_assistant' => (int) $row->own_assistant,
            'api'           => (int) $row->api,
            'cost'          => round((float) $row->cost, 2),
        ], DB::select(
            "select {$name} as name,
                count(*) filter (where q.route = 'own_assistant') as own_assistant,
                count(*) filter (where q.route = 'api') as api,
                coalesce(sum(q.cost), 0) as cost
            from verba_questions q {$joins} where {$where} group by {$groupBy} order by count(*) desc, 1 limit ".self::ROWS,
            $bindings
        ));
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @return array<int, array{name: string, own_assistant: int, api: int}>
     */
    private function tools(array $bindings, string $where): array
    {
        $api = collect(DB::select(
            "select tool.key as name, sum(tool.value::int) as calls
            from verba_questions q cross join lateral jsonb_each_text(case when jsonb_typeof(q.tools) = 'object' then q.tools else '{}'::jsonb end) tool
            where q.route = 'api' and {$where} group by 1",
            $bindings
        ))->pluck('calls', 'name');

        $own = collect(DB::select(
            "select r.tool as name, count(distinct r.id) as calls
            from verba_questions q join mcp_requests r on r.user_id = q.user_id and r.created_at >= q.opened_at and r.created_at <= q.answered_at
            where q.route = 'own_assistant' and q.answered_at is not null and r.tool <> 'verba-questions-tool' and {$where} group by 1",
            $bindings
        ))->pluck('calls', 'name');

        return $api->keys()->merge($own->keys())->unique()
            ->map(fn (string $name) => ['name' => $name, 'own_assistant' => (int) ($own[$name] ?? 0), 'api' => (int) ($api[$name] ?? 0)])
            ->sortByDesc(fn (array $row) => $row['own_assistant'] + $row['api'])
            ->take(self::ROWS)
            ->values()
            ->all();
    }
}
