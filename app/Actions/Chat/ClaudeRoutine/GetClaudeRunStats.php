<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 05:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine;

use App\Enums\CRM\Livechat\ChatAiRunKindEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Models\SysAdmin\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What the runs of each Claude job used, per UTC day, job and account. Costs are what the tokens
 * would cost through the API, to compare runs: the accounts are subscriptions, so nothing is paid
 * per token. A run without counted tokens, or on a model without a price here, is left out of
 * every cost, never taken as zero.
 */
class GetClaudeRunStats
{
    use AsAction;

    public const int DAYS = 30;

    /**
     * US dollars per million tokens, by the start of the model name (3 Nov 2026).
     */
    private const array PRICES = [
        'claude-opus-5-5'   => ['input' => 4, 'cache_write_5m' => 5, 'cache_write_1h' => 8, 'cache_read' => 0.2, 'output' => 20],
        'claude-sonnet-5-5' => ['input' => 2, 'cache_write_5m' => 2.5, 'cache_write_1h' => 4, 'cache_read' => 0.1, 'output' => 10],
    ];

    /**
     * What a run was for, in its counts: drafts, WhatsApp answers sent after hours and matches checked.
     */
    private const array RESULTS = ['draft', 'answered_after_hours', 'checked', 'answered', 'read'];

    /**
     * @return array{days: int, jobs: array<string, string>, rows: list<array{day: string, job: string, account: string, runs: int, no_result: int, results: int, counted_runs: int, counted_results: int, tokens: int, cost: float, workers_cost: float, seconds: int, timed_runs: int, subscription_percent: float, estimated_runs: int}>}
     */
    public function handle(Group $group, ?ClaudeRoutineJobEnum $job = null, ?string $account = null): array
    {
        $rows   = [];
        $points = EstimateClaudeSubscriptionPoint::run($group);

        $runs = DB::table('chat_ai_runs')
            ->where('group_id', $group->id)
            ->where('started_at', '>=', now()->utc()->startOfDay()->subDays(self::DAYS - 1))
            ->when($account !== null, fn ($query) => $query->where('account', $account))
            ->orderBy('started_at')
            ->select(['kind', 'account', 'started_at', 'finished_at', 'counts', 'tokens'])
            ->get();

        foreach ($runs as $run) {
            $runJob = ChatAiRunKindEnum::from($run->kind)->job();
            if (!$runJob || ($job && $runJob !== $job)) {
                continue;
            }

            $day        = substr($run->started_at, 0, 10);
            $runAccount = (string) $run->account;
            $key        = "$day|$runJob->value|$runAccount";

            $rows[$key] ??= [
                'day'             => $day,
                'job'             => $runJob->value,
                'account'         => $runAccount,
                'runs'            => 0,
                'no_result'       => 0,
                'results'         => 0,
                'counted_runs'    => 0,
                'counted_results' => 0,
                'tokens'          => 0,
                'cost'            => 0.0,
                'workers_cost'    => 0.0,
                'seconds'         => 0,
                'timed_runs'      => 0,
                'subscription_percent' => 0.0,
                'estimated_runs'  => 0,
            ];

            $results = self::results(json_decode($run->counts, true) ?: []);
            $seconds = $run->finished_at ? strtotime($run->finished_at) - strtotime($run->started_at) : 0;

            $rows[$key]['runs']++;
            $rows[$key]['no_result'] += $run->finished_at && !$results ? 1 : 0;
            $rows[$key]['results'] += $results;
            $rows[$key]['seconds'] += $seconds;
            $rows[$key]['timed_runs'] += $seconds ? 1 : 0;

            $used = self::used(json_decode($run->tokens ?? 'null', true));
            if ($used) {
                $rows[$key]['counted_runs']++;
                $rows[$key]['counted_results'] += $results;
                foreach ($used as $what => $amount) {
                    $rows[$key][$what] += $amount;
                }
                if (isset($points[$runAccount])) {
                    $rows[$key]['estimated_runs']++;
                    $rows[$key]['subscription_percent'] += $used['cost'] / $points[$runAccount];
                }
            }
        }

        return ['days' => self::DAYS, 'jobs' => ClaudeRoutineJobEnum::labels(), 'rows' => array_values($rows)];
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     */
    public static function results(array $counts): int
    {
        return (int) collect(self::RESULTS)->sum(fn (string $result) => array_sum($counts[$result] ?? []));
    }

    /**
     * @param  list<array<string, int|string>>|null  $tokens
     * @return array{tokens: int, cost: float, workers_cost: float}|null
     */
    public static function used(?array $tokens): ?array
    {
        if (!$tokens) {
            return null;
        }

        $used = ['tokens' => 0, 'cost' => 0.0, 'workers_cost' => 0.0];

        foreach ($tokens as $row) {
            $prices = collect(self::PRICES)->first(fn (array $prices, string $model) => Str::startsWith($row['model'], $model));
            if (!$prices) {
                return null;
            }

            $cost = collect($prices)->sum(fn (int|float $price, string $type) => $row[$type] * $price) / 1_000_000;

            $used['tokens'] += array_sum(array_intersect_key($row, $prices));
            $used['cost'] += $cost;
            $used['workers_cost'] += $row['by'] === 'workers' ? $cost : 0;
        }

        return $used;
    }
}
