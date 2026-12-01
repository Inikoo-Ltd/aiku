<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\ManufactureDayPlan;

use App\Actions\Production\JobOrderItemTask\ShareMixPool;
use App\Actions\Production\ManufactureTaskSession\CalculateManufactureTaskSessionPay;
use App\Enums\Production\Artisan\ArtisanPayTypeEnum;
use App\Enums\Production\ManufactureDayPlan\ManufactureDayPlanMinutesSourceEnum;
use App\Enums\Production\ManufactureTaskSession\ManufactureTaskSessionActivityTypeEnum;
use App\Models\HumanResources\Employee;
use App\Models\Production\JobOrderItemTask;
use App\Models\Production\ManufactureDayPlanStep;
use App\Models\Production\ManufacturePayBand;
use App\Models\Production\ManufacturePayrollAdjustment;
use App\Models\Production\ManufactureTaskSession;
use App\Models\Production\Production;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * What each artisan could earn on a planned day: the shift's paid hours at band 0, the Guru bonus on them, and what
 * the bands their own speeds reach add on the planned hours, as payroll pays it. A guide only: it is worked out when
 * the plan is opened and never saved, and goes only to who can see artisan earnings. Work with no own speed, timer or
 * target, with typed hours, in development or shared is counted as not estimated, never as no bonus. Overtime, leave
 * pay and payroll changes are left out.
 */
class GetDayPlanEarnings
{
    use AsObject;

    /**
     * @param  Collection<int, array<string, mixed>>  $artisans  from GetDayPlanArtisans
     * @param  Collection<int, array{row: ManufactureDayPlanStep, unit: array<string, mixed>|null}>  $planned  the leads on an artisan's day, in order
     *
     * @return array<int, array{is_hourly: bool, is_agency: bool, bonus: float|null, bonus_low: float|null, bonus_high: float|null, guru: float, day: float, day_low: float, day_high: float, estimated: int, few_sessions: int, not_estimated: int, estimated_minutes: int, planned_minutes: int}> by employee id
     */
    public function handle(Production $production, string $date, Collection $artisans, Collection $planned): array
    {
        $timezone = ManufacturePayrollAdjustment::timezone($production);
        $dayEnd   = Carbon::parse($date)->endOfDay();
        $midnight = Carbon::parse($date, $timezone);
        $bands    = ManufacturePayBand::effectiveAt($production->id, $dayEnd)->get();
        $band0    = $bands->firstWhere('code', '0');
        if (!$band0) {
            return [];
        }

        $employees = Employee::whereIn('id', $artisans->pluck('id'))->get()->keyBy('id');
        $byArtisan = $planned->groupBy(fn (array $step) => $step['row']->employee_id);

        return $artisans
            ->filter(fn (array $artisan) => $artisan['paid_minutes'] && $employees->has($artisan['id']))
            ->mapWithKeys(function (array $artisan) use ($employees, $byArtisan, $bands, $band0, $dayEnd, $midnight) {
                $employee  = $employees->get($artisan['id']);
                $isHourly  = $employee->artisan_pay_type === ArtisanPayTypeEnum::HOURLY;
                $startedAt = $midnight->copy()->addMinutes($artisan['start'])->utc();
                $paidHours = $artisan['paid_minutes'] / 60;
                $left      = $artisan['paid_minutes'];
                $bonus     = ['rate' => 0.0, 'low' => 0.0, 'high' => 0.0];
                $counts    = ['estimated' => 0, 'few_sessions' => 0, 'not_estimated' => 0, 'estimated_minutes' => 0, 'planned_minutes' => 0];

                foreach ($byArtisan->get($artisan['id'], collect()) as ['row' => $row, 'unit' => $unit]) {
                    $minutes = min((int) $row->planned_minutes, $left);
                    $left   -= $minutes;
                    $counts['planned_minutes'] += $minutes;
                    if ($isHourly) {
                        $counts['not_estimated'] += (int) ($unit['is_development'] ?? false);

                        continue;
                    }

                    $rates = $this->bandRates($row, $unit, $bands, $startedAt);
                    if (!$rates || $minutes <= 0) {
                        $counts['not_estimated']++;

                        continue;
                    }
                    $counts['estimated']++;
                    $counts['estimated_minutes'] += $minutes;
                    $counts['few_sessions'] += (int) $rates['is_few_sessions'];
                    foreach (array_keys($bonus) as $key) {
                        $bonus[$key] += $minutes / 60 * max(0, $rates[$key] - (float) $band0->hourly_rate);
                    }
                }

                $guruRate = $employee->isGuruOn($dayEnd) ? (float) $bands->firstWhere('code', 'GURU')?->hourly_rate : 0.0;
                $basic    = $paidHours * ((float) $band0->hourly_rate + $guruRate);
                $hasBonus = $counts['estimated'] > 0;

                return [$artisan['id'] => [
                    'is_hourly'  => $isHourly,
                    'is_agency'  => (bool) $employee->is_agency_worker,
                    'bonus'      => $hasBonus ? self::pence($bonus['rate']) : null,
                    'bonus_low'  => $hasBonus ? self::pence($bonus['low']) : null,
                    'bonus_high' => $hasBonus ? self::pence($bonus['high']) : null,
                    'guru'       => self::pence($paidHours * $guruRate),
                    'day'        => self::pence($basic + $bonus['rate']),
                    'day_low'    => self::pence($basic + $bonus['low']),
                    'day_high'   => self::pence($basic + $bonus['high']),
                    ...$counts,
                ]];
            })
            ->all();
    }

    /**
     * Half a penny goes up: 7.5 h x 2.29 is 17.175, which floats keep just below. Payroll rounds its own lines, so it can differ by a penny.
     */
    private static function pence(float $amount): float
    {
        return round($amount + 1e-9, 2);
    }

    /**
     * The hourly rates the artisan's usual, low and high speeds reach, with payroll's own target, edited thresholds and bands.
     *
     * @param  array<string, mixed>|null  $unit
     * @param  Collection<int, ManufacturePayBand>  $bands
     *
     * @return array{rate: float, low: float, high: float, is_few_sessions: bool}|null
     */
    private function bandRates(ManufactureDayPlanStep $row, ?array $unit, Collection $bands, Carbon $startedAt): ?array
    {
        $profile = $unit['profiles'][$row->employee_id] ?? null;
        if (!$profile
            || $row->planned_minutes === null
            || $row->minutes_source !== ManufactureDayPlanMinutesSourceEnum::ARTISAN
            || $unit['is_untimed'] || $unit['is_development']
            || $unit['lead']->combined_task_id
            || ShareMixPool::poolKey($unit['lead'])) {
            return null;
        }

        $session      = $this->asSession($unit['lead'], $startedAt);
        $standardRate = $session->recipeStandardRate();
        if (!$standardRate) {
            return null;
        }
        $thresholds = CalculateManufactureTaskSessionPay::make()->editedTiers($session, $standardRate)['thresholds'] ?? [];
        $rateOf     = fn (float $speed) => (float) CalculateManufactureTaskSessionPay::speedBand($bands, $speed, $standardRate, $thresholds)?->hourly_rate;

        return [
            'rate'            => $rateOf($profile['rate']),
            'low'             => $rateOf($profile['low'] ?? $profile['rate']),
            'high'            => $rateOf($profile['high'] ?? $profile['rate']),
            'is_few_sessions' => $profile['low'] === null,
        ];
    }

    /**
     * The step as a session that is never saved, so its target and thresholds are read exactly as payroll reads them.
     */
    private function asSession(JobOrderItemTask $task, Carbon $startedAt): ManufactureTaskSession
    {
        return (new ManufactureTaskSession())
            ->forceFill([
                'manufacture_task_id'    => $task->manufacture_task_id,
                'job_order_item_task_id' => $task->id,
                'activity_type'          => ManufactureTaskSessionActivityTypeEnum::PRODUCTION,
                'artisan_pay_type'       => ArtisanPayTypeEnum::PIECE_RATE,
                'is_combined'            => false,
                'started_at'             => $startedAt,
            ])
            ->setRelation('manufactureTask', $task->manufactureTask)
            ->setRelation('jobOrderItemTask', $task);
    }
}
