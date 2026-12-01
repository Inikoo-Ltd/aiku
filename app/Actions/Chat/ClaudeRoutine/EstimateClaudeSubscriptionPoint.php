<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 06:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\ClaudeRoutine;

use App\Models\SysAdmin\Group;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The least API value that one percentage point of each account's weekly limit holds, so a run's
 * value divided by it is the most the run can have used of the week, as far as we know.
 *
 * Claude gives no usage per run, only the account's whole week in whole percents, with the
 * programmers' work in it. Between two readings, the points used hold at least the counted runs
 * that started and finished in between; work that is not counted only makes the real value higher.
 * So the best interval is the one with the most value per point.
 */
class EstimateClaudeSubscriptionPoint
{
    use AsAction;

    public const int DAYS = 28;

    /**
     * Shorter intervals say too little when the readings are whole percents.
     */
    public const int MIN_POINTS = 5;

    /**
     * Added to the points used, as both readings are rounded and one from another run can be old.
     */
    public const int MARGIN = 2;

    /**
     * A reading can be this old, so a run that finished later may not be in it yet.
     */
    public const int READING_DELAY_MINUTES = 10;

    /**
     * @return array<string, float> account to US dollars per point
     */
    public function handle(Group $group): array
    {
        $from = now()->subDays(self::DAYS);

        $runs = DB::table('chat_ai_runs')
            ->where('group_id', $group->id)
            ->where('started_at', '>=', $from)
            ->whereNotNull('finished_at')
            ->whereNotNull('tokens')
            ->get(['account', 'started_at', 'finished_at', 'tokens'])
            ->map(fn (object $run) => [
                'account'     => (string) $run->account,
                'started_at'  => Carbon::parse($run->started_at)->timestamp,
                'finished_at' => Carbon::parse($run->finished_at)->timestamp,
                'cost'        => GetClaudeRunStats::used(json_decode($run->tokens, true))['cost'] ?? 0,
            ])
            ->groupBy('account');

        if ($runs->isEmpty()) {
            return [];
        }

        return DB::table('chat_ai_account_usage_samples')
            ->where('group_id', $group->id)
            ->where('sampled_at', '>=', $from)
            ->whereIn('account', $runs->keys())
            ->orderBy('sampled_at')
            ->get(['account', 'percent_used', 'resets_at', 'sampled_at'])
            ->groupBy('account')
            ->map(fn (Collection $samples, string $account) => $samples
                ->values()
                ->chunkWhile(fn (object $sample, int $index, Collection $chunk) => !self::isReset($chunk->last(), $sample))
                ->map(fn (Collection $week) => $this->bestOfWeek($week->values(), $runs[$account]))
                ->max())
            ->filter()
            ->all();
    }

    /**
     * Claude also resets a week early at times (dev@, 22 Nov 2026: 100% to 0% with the same
     * resets_at), so a drop counts too, unless it is small enough to be an older reading.
     */
    public static function isReset(object $before, object $after): bool
    {
        return !Carbon::parse($before->resets_at)->startOfHour()->eq(Carbon::parse($after->resets_at)->startOfHour())
            || $before->percent_used - $after->percent_used > self::MARGIN;
    }

    /**
     * @param  Collection<int, object>  $samples
     * @param  Collection<int, array{account: string, started_at: int, finished_at: int, cost: float|int}>  $runs
     */
    private function bestOfWeek(Collection $samples, Collection $runs): float
    {
        $best = 0.0;

        foreach ($samples as $index => $start) {
            $end = $samples->slice($index + 1)->first(fn (object $sample) => $sample->percent_used - $start->percent_used >= self::MIN_POINTS);
            if (!$end) {
                continue;
            }

            $startsAt = Carbon::parse($start->sampled_at)->timestamp;
            $endsAt   = Carbon::parse($end->sampled_at)->subMinutes(self::READING_DELAY_MINUTES)->timestamp;
            $cost     = $runs->filter(fn (array $run) => $run['started_at'] >= $startsAt && $run['finished_at'] <= $endsAt)->sum('cost');

            $best = max($best, $cost / ($end->percent_used - $start->percent_used + self::MARGIN));
        }

        return $best;
    }
}
