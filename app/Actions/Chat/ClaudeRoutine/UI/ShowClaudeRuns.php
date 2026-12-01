<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 06:45:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine\UI;

use App\Actions\Chat\ClaudeRoutine\EstimateClaudeSubscriptionPoint;
use App\Actions\Chat\ClaudeRoutine\GetClaudeRoutines;
use App\Actions\Chat\ClaudeRoutine\GetClaudeRunStats;
use App\Actions\Chat\Reports\GetChatAiAccountUsage;
use App\Actions\OrgAction;
use App\Actions\UI\WithInertia;
use App\Enums\CRM\Livechat\ChatAiRunKindEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Enums\UI\DevOps\ClaudeRunsTabsEnum;
use App\InertiaTable\InertiaTable;
use App\Models\Chat\ChatAiRun;
use App\Models\Chat\ClaudeRoutine;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedSort;

/**
 * The runs of one Claude job on every account, or of one account for every job, and what they used.
 */
class ShowClaudeRuns extends OrgAction
{
    use WithInertia;

    private ?ClaudeRoutineJobEnum $job = null;

    private ?string $account = null;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->hasGroupAccess();
    }

    public function inJob(ClaudeRoutineJobEnum $job, ActionRequest $request): Response
    {
        $this->initialisationFromGroup(app('group'), $request)->withTab(ClaudeRunsTabsEnum::values());
        $this->job = $job;

        return $this->handle('grp.ai.claude.jobs.show', 'job', $job->value, ClaudeRoutineJobEnum::labels());
    }

    public function inAccount(string $account, ActionRequest $request): Response
    {
        $this->initialisationFromGroup(app('group'), $request)->withTab(ClaudeRunsTabsEnum::values());
        $this->account = $account;

        abort_unless(
            collect([ChatAiRun::class, ClaudeRoutine::class])->contains(fn (string $model) => $model::where('group_id', $this->group->id)->where('account', $account)->exists())
            || DB::table('chat_ai_account_usage_samples')->where('group_id', $this->group->id)->where('account', $account)->exists(),
            404
        );

        $accounts = GetClaudeRoutines::run($this->group, $request->user(), GetChatAiAccountUsage::run($this->group)->keys())['accounts'];

        return $this->handle('grp.ai.claude.accounts.show', 'account', $account, array_combine($accounts, $accounts));
    }

    /**
     * @param  array<string, string>  $labels  what the arrows go through, in the order of the jobs card
     */
    private function handle(string $routeName, string $parameter, string $key, array $labels): Response
    {
        $title    = $labels[$key] ?? $key;
        $keys     = array_map(strval(...), array_keys($labels));
        $position = array_search($key, $keys, true);
        $linkTo   = fn (?string $other) => $other === null ? null : [
            'label' => $labels[$other],
            'route' => ['name' => $routeName, 'parameters' => [$parameter => $other]],
        ];

        $props = [
            ClaudeRunsTabsEnum::OVERVIEW->value => fn () => $this->overview(),
            ClaudeRunsTabsEnum::RUNS->value     => fn () => $this->runs(),
        ];

        return Inertia::render(
            'Ai/ClaudeRuns',
            [
                'breadcrumbs' => array_merge(ShowClaudeDashboard::make()->getBreadcrumbs(), [[
                    'type'   => 'simple',
                    'simple' => ['route' => ['name' => $routeName, 'parameters' => [$parameter => $key]], 'label' => $title],
                ]]),
                'navigation'  => [
                    'previous' => $position === false ? null : $linkTo($keys[$position - 1] ?? null),
                    'next'     => $position === false ? null : $linkTo($keys[$position + 1] ?? null),
                ],
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'model' => $this->job ? __('Claude job') : __('Claude account'),
                    'icon'  => ['icon' => ['fab', 'fa-anthropic'], 'title' => $title],
                ],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => ClaudeRunsTabsEnum::navigation(),
                ],
                ...collect($props)->map(fn (Closure $prop, string $tab) => $this->tab === $tab ? $prop : Inertia::optional($prop))->all(),
            ]
        )->table($this->tableStructure());
    }

    /**
     * @return array{stats: array<string, mixed>, group_by: string, usage: ?array<string, mixed>, readings: list<array{at: string, percent: ?float}>}
     */
    private function overview(): array
    {
        return [
            'stats'    => GetClaudeRunStats::run($this->group, $this->job, $this->account),
            'group_by' => $this->job ? 'account' : 'job',
            'usage'    => $this->account === null ? null : GetChatAiAccountUsage::run($this->group)->get($this->account),
            'readings' => $this->account === null ? [] : $this->readings(),
        ];
    }

    /**
     * A row is one percentage, from when it was first seen to when it was last seen: two points, so
     * quiet hours are flat. A null percent breaks the line where the week was reset.
     *
     * @return list<array{at: string, percent: ?float}>
     */
    private function readings(): array
    {
        $points   = [];
        $previous = null;

        $rows = DB::table('chat_ai_account_usage_samples')
            ->where('group_id', $this->group->id)
            ->where('account', $this->account)
            ->where('sampled_at', '>=', now()->subDays(GetClaudeRunStats::DAYS))
            ->orderBy('sampled_at')
            ->get(['created_at', 'sampled_at', 'resets_at', 'percent_used']);

        foreach ($rows as $row) {
            $lastSeen  = Carbon::parse($row->sampled_at);
            $firstSeen = Carbon::parse($row->created_at ?? $row->sampled_at)->min($lastSeen);

            if ($previous) {
                $firstSeen = $firstSeen->max(Carbon::parse($previous->sampled_at));
                if (EstimateClaudeSubscriptionPoint::isReset($previous, $row)) {
                    $points[] = ['at' => $firstSeen->toIso8601String(), 'percent' => null];
                }
            }

            foreach ($firstSeen->lt($lastSeen) ? [$firstSeen, $lastSeen] : [$lastSeen] as $seen) {
                $points[] = ['at' => $seen->toIso8601String(), 'percent' => (float) $row->percent_used];
            }

            $previous = $row;
        }

        return $points;
    }

    private function runs(): AnonymousResourceCollection
    {
        $prefix = ClaudeRunsTabsEnum::RUNS->value;
        InertiaTable::updateQueryBuilderParameters($prefix);

        $kinds = collect(ChatAiRunKindEnum::cases())->filter(fn (ChatAiRunKindEnum $kind) => $this->job ? $kind->job() === $this->job : $kind->job() !== null);

        $runs = QueryBuilder::for(ChatAiRun::class)
            ->where('group_id', $this->group->id)
            ->whereIn('kind', $kinds->pluck('value'))
            ->when($this->account !== null, fn ($query) => $query->where('account', $this->account))
            ->select('chat_ai_runs.*')
            ->selectRaw('nullif(extract(epoch from finished_at - started_at), 0)::int as seconds')
            ->defaultSort('-started_at')
            ->allowedSorts(['started_at', 'account', AllowedSort::callback('seconds', fn ($query, bool $descending) => $query->orderByRaw('seconds '.($descending ? 'desc' : 'asc').' nulls last'))])
            ->withPaginator($prefix, tableName: request()->route()?->getName())
            ->withQueryString();

        $points = EstimateClaudeSubscriptionPoint::run($this->group);
        $jobs   = ClaudeRoutineJobEnum::labels();

        $runs->getCollection()->transform(function (ChatAiRun $run) use ($points, $jobs) {
            $used  = GetClaudeRunStats::used($run->tokens);
            $point = $points[(string) $run->account] ?? null;

            return [
                'id'            => $run->id,
                'started_at'    => $run->started_at->toIso8601String(),
                'job'           => $jobs[$run->kind->job()->value],
                'account'       => $run->account,
                'state'         => match (true) {
                    $run->finished_at !== null                                                                          => 'finished',
                    ($run->last_activity_at ?? $run->started_at)->gte(now()->subMinutes(ChatAiRun::IDLE_MINUTES)) => 'working',
                    default                                                                                             => 'stopped',
                },
                'seconds'       => $run->getAttribute('seconds'),
                'results'       => GetClaudeRunStats::results($run->counts),
                'tokens'        => $used['tokens'] ?? null,
                'cost'          => $used['cost'] ?? null,
                'share_percent' => $used && $point ? $used['cost'] / $point : null,
            ];
        });

        return JsonResource::collection($runs);
    }

    private function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $prefix = ClaudeRunsTabsEnum::RUNS->value;

            $table->name($prefix)->pageName($prefix.'Page')
                ->withLabelRecord([__('run'), __('runs')])
                ->withEmptyState(['title' => __('No runs yet')]);

            $table->column(key: 'started_at', label: __('Started'), canBeHidden: false, sortable: true);
            $this->job
                ? $table->column(key: 'account', label: __('Account'), canBeHidden: false, sortable: true)
                : $table->column(key: 'job', label: __('Job'), canBeHidden: false);
            $table->column(key: 'seconds', label: __('Took'), canBeHidden: false, sortable: true, type: 'number');
            $table->column(key: 'results', label: __('Results'), canBeHidden: false, type: 'number');
            $table->column(key: 'tokens', label: __('Tokens'), canBeHidden: false, type: 'number');
            $table->column(key: 'cost', label: __('API value'), tooltip: __('What the tokens would cost through the API. We do not pay it'), canBeHidden: false, type: 'number');
            $table->column(key: 'share_percent', label: __('Subscription'), tooltip: __('Estimate: at most this much of the weekly limit of the account'), canBeHidden: false, type: 'number');
        };
    }
}
