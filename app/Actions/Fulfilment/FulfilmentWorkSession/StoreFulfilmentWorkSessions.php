<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\FulfilmentWorkSession;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentLabourAuthorisation;
use App\Enums\Fulfilment\FulfilmentWorkSession\FulfilmentWorkSessionActivityEnum;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentWorkSession;
use App\Models\HumanResources\Employee;
use App\Models\SysAdmin\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * A supervisor puts one or several people on fulfilment work (HELP-5242). With no end the sessions run from now (or
 * from a start earlier today) until somebody stops them, and a person moved from another fulfilment job has that job
 * stopped at the moment the new one starts. With an end it records a period already worked, which must not overlap
 * anything recorded for that person.
 */
class StoreFulfilmentWorkSessions extends OrgAction
{
    use WithFulfilmentLabourAuthorisation;

    /**
     * @param  array{employee_ids: array<int>, activity: string, fulfilment_customer_id?: int|null, started_at?: string|null, ended_at?: string|null, note?: string|null}  $modelData
     * @return Collection<int, FulfilmentWorkSession>
     *
     * @throws ValidationException
     */
    public function handle(Fulfilment $fulfilment, array $modelData, ?User $recordedBy = null): Collection
    {
        $startedAt = filled($modelData['started_at'] ?? null) ? self::moment($modelData['started_at']) : now();
        $endedAt   = filled($modelData['ended_at'] ?? null) ? self::moment($modelData['ended_at']) : null;

        if ($startedAt->greaterThan(now())) {
            throw ValidationException::withMessages(['started_at' => __('The start cannot be in the future')]);
        }
        if ($endedAt && $endedAt->lessThanOrEqualTo($startedAt)) {
            throw ValidationException::withMessages(['ended_at' => __('The end must be after the start')]);
        }
        if ($endedAt?->greaterThan(now())) {
            throw ValidationException::withMessages(['ended_at' => __('The end cannot be in the future')]);
        }

        try {
            return DB::transaction(function () use ($fulfilment, $modelData, $recordedBy, $startedAt, $endedAt) {
                return Employee::whereIn('id', $modelData['employee_ids'])->orderBy('id')->lockForUpdate()->get()
                    ->map(function (Employee $employee) use ($fulfilment, $modelData, $recordedBy, $startedAt, $endedAt) {
                        if (!$endedAt) {
                            FulfilmentWorkSession::where('employee_id', $employee->id)
                                ->running()
                                ->where('started_at', '<', $startedAt)
                                ->update(['ended_at' => $startedAt]);
                        }

                        $overlapping = FulfilmentWorkSession::overlapping($employee->id, $startedAt, $endedAt ?? now()->addSecond());
                        if ($overlapping) {
                            throw ValidationException::withMessages(['employee_ids' => self::overlapMessage($employee, $overlapping, $modelData['started_at'] ?? null)]);
                        }

                        return FulfilmentWorkSession::create([
                            'group_id'               => $fulfilment->group_id,
                            'organisation_id'        => $fulfilment->organisation_id,
                            'fulfilment_id'          => $fulfilment->id,
                            'employee_id'            => $employee->id,
                            'activity'               => $modelData['activity'],
                            'fulfilment_customer_id' => $modelData['fulfilment_customer_id'] ?? null,
                            'started_at'             => $startedAt,
                            'ended_at'               => $endedAt,
                            'note'                   => $modelData['note'] ?? null,
                            'recorded_by_user_id'    => $recordedBy?->id,
                        ]);
                    });
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['employee_ids' => __('Somebody else has just put one of these people on a job, try again')]);
        }
    }

    public static function moment(string $moment): Carbon
    {
        return Carbon::parse($moment)->setTimezone(config('app.timezone'))->startOfMinute();
    }

    /**
     * Times are given in the offset of the time the form sent, the one its pickers show, and in the organisation's
     * time zone when no time was sent.
     */
    public static function overlapMessage(Employee $employee, FulfilmentWorkSession $overlapping, ?string $submittedMoment = null): string
    {
        $timezone = filled($submittedMoment) ? Carbon::parse($submittedMoment)->getTimezone() : ($employee->organisation->timezone?->name ?? config('app.timezone'));
        $local    = fn (Carbon $moment) => $moment->copy()->setTimezone($timezone)->format('D j M H:i');

        return __(':name already has :activity from :from to :to', [
            'name'     => $employee->contact_name,
            'activity' => FulfilmentWorkSessionActivityEnum::labels()[$overlapping->activity->value],
            'from'     => $local($overlapping->started_at),
            'to'       => $overlapping->ended_at ? $local($overlapping->ended_at) : __('now'),
        ]);
    }

    public function rules(): array
    {
        return [
            'employee_ids'           => ['required', 'array', 'min:1'],
            'employee_ids.*'         => [
                'integer',
                'distinct',
                Rule::exists('employees', 'id')
                    ->where('organisation_id', $this->organisation->id)
                    ->whereIn('state', [EmployeeStateEnum::WORKING->value, EmployeeStateEnum::LEAVING->value]),
            ],
            'activity'               => ['required', Rule::enum(FulfilmentWorkSessionActivityEnum::class)],
            'fulfilment_customer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('fulfilment_customers', 'id')->where('fulfilment_id', $this->fulfilment->id)],
            'started_at'             => ['nullable', 'date', 'required_with:ended_at'],
            'ended_at'               => ['sometimes', 'nullable', 'date'],
            'note'                   => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'employee_ids.required' => __('Choose who is doing the work'),
            'activity.required'     => __('Choose what they are doing'),
        ];
    }

    /**
     * @return Collection<int, FulfilmentWorkSession>
     *
     * @throws ValidationException
     */
    public function asController(Fulfilment $fulfilment, ActionRequest $request): Collection
    {
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($fulfilment, $this->validatedData, $request->user());
    }

    /**
     * @return Collection<int, FulfilmentWorkSession>
     *
     * @throws ValidationException
     */
    public function action(Fulfilment $fulfilment, array $modelData, ?User $recordedBy = null): Collection
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilment, $modelData);

        return $this->handle($fulfilment, $this->validatedData, $recordedBy);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @param  Collection<int, FulfilmentWorkSession>  $sessions
     * @return array{started: int}
     */
    public function jsonResponse(Collection $sessions): array
    {
        return ['started' => $sessions->count()];
    }
}
