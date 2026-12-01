<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\Production\ManufactureArtisanDay\HydrateManufactureArtisanDays;
use App\Enums\Production\JobOrderItemTask\JobOrderItemTaskStateEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionStateEnum;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlan;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\ManufactureTaskSessionShare;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * An approved plan beside the sessions closed on its day, worked out each time because sessions are corrected later
 * and mixes shared out to other lines. A session shared between lines counts only through its shares, with what is
 * left of it on its own step, so an artisan's lines add up to their session hours. Time left running past the shift
 * that nobody has checked has no hours. The speeds already learn from these sessions: nothing here goes back to them.
 */
class GetDayPlanResults
{
    use AsObject;

    private const float EPSILON = 0.001;
    private const float SHARE_ROUNDING = 0.0001;

    private const array SESSION_RELATIONS = [
        'employee',
        'user',
        'manufactureTask',
        'shares.jobOrderItemTask.manufactureTask',
        'shares.jobOrderItemTask.jobOrder',
        'shares.jobOrderItemTask.jobOrderItem.artefact',
        'jobOrderItemTask.manufactureTask',
        'jobOrderItemTask.jobOrder',
        'jobOrderItemTask.jobOrderItem.artefact',
    ];

    /**
     * @return array{artisans: array<int, array<string, mixed>>, sources: array<int, array{source: string, pieces: int, expected_minutes: int, actual_minutes: int}>, totals: array<string, int>}
     */
    public function handle(ManufactureDayPlan $plan): array
    {
        $timezone = ManufacturePayrollAdjustment::timezone($plan->production);
        $dayStart = Carbon::parse($plan->date->toDateString(), $timezone)->utc();
        $dayEnd   = Carbon::parse($plan->date->toDateString(), $timezone)->addDay()->utc();
        $pieces   = collect($plan->approved_steps)->values();
        $pieceOf  = $pieces->flatMap(fn (array $piece, int $index) => array_map(fn (int $id) => ['task' => $id, 'piece' => $index], $piece['task_ids']))->pluck('piece', 'task')->all();

        $sessions = HydrateManufactureArtisanDays::artisanSessions($plan->production)
            ->whereIn('state', [ManufactureTaskSessionStateEnum::CLOSED, ManufactureTaskSessionStateEnum::OPEN])
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('ended_at', '>=', $dayStart)->where('ended_at', '<', $dayEnd))
                ->orWhere(fn ($query) => $query->whereNull('ended_at')->where('started_at', '>=', $dayStart)->where('started_at', '<', $dayEnd)))
            ->with(self::SESSION_RELATIONS)
            ->orderBy('id')
            ->get()
            ->toBase();
        [$open, $closed] = $sessions->partition(fn (ManufactureTaskSession $session) => $session->state === ManufactureTaskSessionStateEnum::OPEN);

        $current = $plan->steps()->with('employee')->get()->keyBy('job_order_item_task_id');
        $early   = $this->earlyQuantities($plan, $pieceOf, $dayStart);
        $entries = $closed->flatMap(fn (ManufactureTaskSession $session) => $this->entries($session))
            ->map(function (array $entry) use ($plan, $pieceOf, $current) {
                $piece        = $entry['task_id'] ? ($pieceOf[$entry['task_id']] ?? null) : null;
                $isBefore     = $plan->approved_at && $entry['ended_at']->lessThan($plan->approved_at);
                $row          = $entry['task_id'] ? $current->get($entry['task_id']) : null;
                $entry['kind'] = match (true) {
                    !$entry['task_id']               => 'other',
                    $isBefore                        => 'before',
                    $piece !== null                  => 'planned',
                    $row && !$row->unplaced_reason   => 'added',
                    default                          => 'unplanned',
                };
                $entry['piece'] = $entry['kind'] === 'planned' ? $piece : null;

                return $entry;
            });

        $byPiece  = $entries->whereNotNull('piece')->groupBy('piece');
        $running  = $open->pluck('job_order_item_task_id')->filter()->all();
        $finished = JobOrderItemTask::whereIn('id', array_keys($pieceOf))->where('state', JobOrderItemTaskStateEnum::DONE)->pluck('id')->all();
        $results  = $pieces->map(fn (array $piece, int $index) => $this->result($piece, $byPiece->get($index, collect()), $early[$index] ?? 0.0, $current, $running, $finished));
        $artisans = $this->artisans($pieces, $results, $entries);

        return [
            'artisans' => $artisans,
            'sources'  => $this->sources($results),
            'totals'   => [
                'pieces'          => $results->count(),
                'done'            => $results->whereIn('status', ['done', 'done_by_others', 'early'])->count(),
                'part'            => $results->where('status', 'part')->count(),
                'not_started'     => $results->whereIn('status', ['not_started', 'not_applied'])->count(),
                'by_others'       => $results->where('status', 'done_by_others')->count(),
                'changed'         => $results->whereNotNull('change')->count(),
                'planned_minutes' => (int) $pieces->sum('minutes'),
                'actual_minutes'  => array_sum(array_column($artisans, 'actual_minutes')),
                'on_plan_minutes' => (int) round($entries->whereIn('kind', ['planned', 'added'])->sum('hours') * 60),
                'unplanned_minutes' => (int) round($entries->whereIn('kind', ['unplanned', 'before'])->sum('hours') * 60),
                'other_minutes'   => (int) round($entries->where('kind', 'other')->sum('hours') * 60),
                'unchecked'       => $closed->filter(fn (ManufactureTaskSession $session) => self::isUnchecked($session))->count(),
                'running'         => $open->count(),
            ],
        ];
    }

    private static function isUnchecked(ManufactureTaskSession $session): bool
    {
        return $session->job_order_item_task_id !== null && $session->left_open_after_shift_at !== null && $session->shift_end_resolved_at === null;
    }

    /**
     * @return array<int, array<string, mixed>> what the session made on each line, with its part of the hours
     */
    private function entries(ManufactureTaskSession $session): array
    {
        $isUnchecked = self::isUnchecked($session);
        $hours       = $isUnchecked ? 0.0 : (float) ($session->hours ?? $session->paidHours());
        $base        = [
            'employee_id'  => $session->employee_id ?? 0,
            'employee'     => $session->employee?->contact_name ?? $session->user?->contact_name ?? $session->user?->username,
            'ended_at'     => $session->ended_at,
            'is_unchecked' => $isUnchecked,
        ];
        $own = $base + [
            'task_id'       => $session->job_order_item_task_id,
            'step'          => $session->isNonProductive() ? $session->activityLabel() : $session->stepName(),
            'artefact_code' => $session->jobOrderItemTask?->jobOrderItem?->artefact?->code,
            'reference'     => $session->jobOrderItemTask?->jobOrder?->reference,
        ];
        if ($session->shares->isEmpty()) {
            return [$own + ['hours' => $hours, 'quantity' => (float) $session->quantity_made]];
        }

        $entries = $session->shares->map(fn (ManufactureTaskSessionShare $share) => $base + [
            'task_id'       => $share->job_order_item_task_id,
            'step'          => $share->jobOrderItemTask?->stepName() ?? $own['step'],
            'artefact_code' => $share->jobOrderItemTask?->jobOrderItem?->artefact?->code,
            'reference'     => $share->jobOrderItemTask?->jobOrder?->reference,
            'hours'         => $hours * (float) $share->share,
            'quantity'      => (float) $share->quantity_made,
        ])->all();

        $rest = 1 - $session->shares->sum(fn (ManufactureTaskSessionShare $share) => (float) $share->share);

        return $rest > self::SHARE_ROUNDING ? [...$entries, $own + ['hours' => $hours * $rest, 'quantity' => 0.0]] : $entries;
    }

    /**
     * What was made of each piece between approving the plan and its day.
     *
     * @param  array<int, int>  $pieceOf  piece by job step id
     *
     * @return array<int, float>
     */
    private function earlyQuantities(ManufactureDayPlan $plan, array $pieceOf, Carbon $dayStart): array
    {
        if (!$pieceOf || !$plan->approved_at || $plan->approved_at->greaterThanOrEqualTo($dayStart)) {
            return [];
        }

        $taskIds = array_keys($pieceOf);

        return HydrateManufactureArtisanDays::artisanSessions($plan->production)
            ->where('state', ManufactureTaskSessionStateEnum::CLOSED)
            ->where('ended_at', '>=', $plan->approved_at)
            ->where('ended_at', '<', $dayStart)
            ->where(fn ($query) => $query->whereIn('job_order_item_task_id', $taskIds)->orWhereHas('shares', fn ($query) => $query->whereIn('job_order_item_task_id', $taskIds)))
            ->with(self::SESSION_RELATIONS)
            ->get()
            ->toBase()
            ->flatMap(fn (ManufactureTaskSession $session) => $this->entries($session))
            ->filter(fn (array $entry) => isset($pieceOf[$entry['task_id']]))
            ->groupBy(fn (array $entry) => $pieceOf[$entry['task_id']])
            ->map(fn (Collection $entries) => $entries->sum('quantity'))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $piece
     * @param  Collection<int, array<string, mixed>>  $entries
     * @param  Collection<int, ManufactureDayPlanStep>  $current
     * @param  array<int, int>  $running
     * @param  array<int, int>  $finished  steps finished by now, whether they were made in full, closed short or done on a later day
     *
     * @return array<string, mixed>
     */
    private function result(array $piece, Collection $entries, float $early, Collection $current, array $running, array $finished): array
    {
        $made      = round($entries->sum('quantity'), 3);
        $planned   = (float) $piece['quantity'];
        $isOthers  = $piece['employee_id'] && $entries->contains(fn (array $entry) => $entry['employee_id'] !== $piece['employee_id']);
        $minutes   = $entries->sum('hours') * 60;
        $isTimed   = $piece['minutes'] && $piece['source'] !== 'untimed' && $planned > 0 && $made > 0 && $minutes > 0 && !$entries->contains('is_unchecked', true);

        return [
            'made'             => $made,
            'early'            => round($early, 3),
            'source'           => $piece['source'],
            'actual_minutes'   => $minutes,
            'expected_minutes' => $isTimed ? $piece['minutes'] * $made / $planned : null,
            'others'           => $isOthers ? $entries->where('employee_id', '!=', $piece['employee_id'])->pluck('employee')->unique()->values()->all() : [],
            'is_running'       => (bool) array_intersect($piece['task_ids'], $running),
            'is_finished'      => !array_diff($piece['task_ids'], $finished),
            'change'           => $this->change($piece, $current),
            'status'           => match (true) {
                $entries->isEmpty() && $early > self::EPSILON && $early >= $planned - self::EPSILON => 'early',
                $made > self::EPSILON && $made + $early >= $planned - self::EPSILON                 => $isOthers ? 'done_by_others' : 'done',
                $entries->isNotEmpty() || $early > self::EPSILON                                    => 'part',
                $piece['not_applied'] !== null                                                      => 'not_applied',
                default                                                                             => 'not_started',
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $piece
     * @param  Collection<int, ManufactureDayPlanStep>  $current
     */
    private function change(array $piece, Collection $current): ?string
    {
        $row = $current->get($piece['task_ids'][0]);

        return match (true) {
            !$row                                        => __('Its step was deleted'),
            $row->unplaced_reason !== null               => __('Taken off the plan'),
            $row->employee_id === $piece['employee_id']  => null,
            default                                      => __('Moved to :name', ['name' => $row->employee?->contact_name ?? __('nobody')]),
        };
    }

    /**
     * One row per artisan whose lines add up to their hours, and one for the work open to several artisans.
     *
     * @param  Collection<int, array<string, mixed>>  $pieces
     * @param  Collection<int, array<string, mixed>>  $results
     * @param  Collection<int, array<string, mixed>>  $entries
     *
     * @return array<int, array<string, mixed>>
     */
    private function artisans(Collection $pieces, Collection $results, Collection $entries): array
    {
        $names = $entries->pluck('employee', 'employee_id')->union($pieces->whereNotNull('employee_id')->pluck('employee', 'employee_id'));
        $rows  = $names->map(function (?string $name, int $employeeId) use ($pieces, $results, $entries) {
            $own   = $entries->where('employee_id', $employeeId);
            $mine  = $pieces->filter(fn (array $piece) => $piece['employee_id'] === $employeeId);
            $lines = $mine->map(fn (array $piece, int $index) => $this->pieceLine($piece, $results[$index], $own->where('piece', $index)->whereNotNull('piece')));
            $extra = $own
                ->reject(fn (array $entry) => $entry['piece'] !== null && $mine->has($entry['piece']))
                ->groupBy(fn (array $entry) => $entry['kind'].'|'.($entry['task_id'] ?? $entry['step']))
                ->map(fn (Collection $group) => [
                    'kind'           => $group->first()['kind'] === 'planned' ? ($pieces[$group->first()['piece']]['employee_id'] ? 'planned_for_others' : 'open') : $group->first()['kind'],
                    'planned_for'    => $group->first()['piece'] === null ? null : $pieces[$group->first()['piece']]['employee'],
                    'actual_minutes' => (int) round($group->sum('hours') * 60),
                    'made'           => round($group->sum('quantity'), 3),
                    'is_unchecked'   => $group->contains('is_unchecked', true),
                ] + collect($group->first())->only(['step', 'artefact_code', 'reference'])->all())
                ->reject(fn (array $line) => !$line['actual_minutes'] && !$line['made'] && !$line['is_unchecked']);

            return [
                'id'              => $employeeId,
                'name'            => $name ?? __('Unknown'),
                'planned_minutes' => (int) $mine->sum('minutes'),
                'actual_minutes'  => (int) round($own->sum('hours') * 60),
                'pieces'          => $mine->count(),
                'done'            => $mine->keys()->filter(fn (int $index) => in_array($results[$index]['status'], ['done', 'done_by_others', 'early']))->count(),
                'lines'           => $lines->concat($extra)->values()->all(),
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $open = $pieces->whereNull('employee_id');
        if ($open->isNotEmpty()) {
            $rows->push([
                'id'              => null,
                'name'            => __('Open to its named artisans'),
                'planned_minutes' => 0,
                'actual_minutes'  => 0,
                'pieces'          => $open->count(),
                'done'            => $open->keys()->filter(fn (int $index) => in_array($results[$index]['status'], ['done', 'early']))->count(),
                'lines'           => $open->map(fn (array $piece, int $index) => $this->pieceLine($piece, $results[$index], collect()))->values()->all(),
            ]);
        }

        return $rows->all();
    }

    /**
     * @param  array<string, mixed>  $piece
     * @param  array<string, mixed>  $result
     * @param  Collection<int, array<string, mixed>>  $own  the artisan's own work on it
     *
     * @return array<string, mixed>
     */
    private function pieceLine(array $piece, array $result, Collection $own): array
    {
        return [
            'kind'             => 'piece',
            'planned_minutes'  => $piece['minutes'],
            'planned_quantity' => (float) $piece['quantity'],
            'actual_minutes'   => (int) round($own->sum('hours') * 60),
            'expected_minutes' => $result['expected_minutes'] === null || $result['others'] ? null : (int) round($result['expected_minutes']),
            'is_unchecked'     => $own->contains('is_unchecked', true),
            'not_applied'      => $piece['not_applied'],
        ] + collect($result)->only(['made', 'early', 'others', 'is_running', 'is_finished', 'change', 'status'])->all()
          + collect($piece)->only(['step', 'artefact_code', 'reference', 'unit', 'pack_size', 'unit_name', 'piece_name'])->all();
    }

    /**
     * Where the planned time came from, against the time it took to make the same quantity.
     *
     * @param  Collection<int, array<string, mixed>>  $results
     *
     * @return array<int, array{source: string, pieces: int, expected_minutes: int, actual_minutes: int}>
     */
    private function sources(Collection $results): array
    {
        return $results->whereNotNull('expected_minutes')
            ->groupBy('source')
            ->map(fn (Collection $group, string $source) => [
                'source'           => ManufactureDayPlanMinutesSourceEnum::labels()[$source] ?? $source,
                'pieces'           => $group->count(),
                'expected_minutes' => (int) round($group->sum('expected_minutes')),
                'actual_minutes'   => (int) round($group->sum('actual_minutes')),
            ])
            ->values()
            ->all();
    }
}
