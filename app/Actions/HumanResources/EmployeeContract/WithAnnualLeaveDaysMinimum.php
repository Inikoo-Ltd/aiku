<?php

namespace App\Actions\HumanResources\EmployeeContract;

use App\Models\HumanResources\Employee;
use Carbon\Carbon;
use Closure;

trait WithAnnualLeaveDaysMinimum
{
    /**
     * @return array<int, Closure>
     */
    protected function annualLeaveDaysMinimum(?Employee $employee, mixed $startDate): array
    {
        $organisation = $employee?->organisation;

        if (!$organisation?->hasAnnualLeaveRules()) {
            return [];
        }

        return [
            function (string $attribute, mixed $value, Closure $fail) use ($employee, $organisation, $startDate): void {
                $start   = $startDate ? Carbon::parse($startDate) : now();
                $minimum = $organisation->annualLeaveDaysFor($employee, $start->max(now()));

                if (is_numeric($value) && (float) $value < $minimum['days']) {
                    $fail(__('At least :days days for this employee (:reason), from the annual leave rules in organisation settings.', [
                        'days'   => $minimum['days'],
                        'reason' => $minimum['reason'],
                    ]));
                }
            },
        ];
    }
}
