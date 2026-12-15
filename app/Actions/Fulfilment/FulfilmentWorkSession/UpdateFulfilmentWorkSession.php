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
use App\Models\Fulfilment\FulfilmentWorkSession;
use App\Models\HumanResources\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Stops a running fulfilment work session (stop: the end is now, by the server's clock) or corrects one: what was
 * done, for whom, and its times. A finished session stays finished, and setting its times says a supervisor has
 * checked a session aiku had to close by itself.
 */
class UpdateFulfilmentWorkSession extends OrgAction
{
    use WithFulfilmentLabourAuthorisation;

    /**
     * @param  array{stop?: bool, activity?: string, fulfilment_customer_id?: int|null, started_at?: string, ended_at?: string|null, note?: string|null}  $modelData
     *
     * @throws ValidationException
     */
    public function handle(FulfilmentWorkSession $session, array $modelData): FulfilmentWorkSession
    {
        return DB::transaction(function () use ($session, $modelData) {
            Employee::whereKey($session->employee_id)->lockForUpdate()->first();
            $session = FulfilmentWorkSession::lockForUpdate()->find($session->id);

            if (Arr::get($modelData, 'stop')) {
                if (!$session->ended_at) {
                    $session->update(['ended_at' => now()]);
                }

                return $session;
            }

            if ($session->recurring_bill_transaction_id) {
                throw ValidationException::withMessages(['started_at' => __('This work is charged to the customer: take the charge off before changing it')]);
            }

            $wasRunning = $session->ended_at === null;
            $session->fill(Arr::only($modelData, ['activity', 'fulfilment_customer_id', 'note']));

            foreach (['started_at', 'ended_at'] as $field) {
                if (filled(Arr::get($modelData, $field))) {
                    $moment = StoreFulfilmentWorkSessions::moment($modelData[$field]);
                    if (!$session->$field?->copy()->startOfMinute()->equalTo($moment)) {
                        $session->$field = $moment;
                    }
                }
            }
            if (filled(Arr::get($modelData, 'ended_at'))) {
                $session->left_running_at = null;
            } elseif (!$wasRunning && Arr::exists($modelData, 'ended_at')) {
                throw ValidationException::withMessages(['ended_at' => __('This job is finished: give the time it ended')]);
            }

            if ($session->started_at->greaterThan(now())) {
                throw ValidationException::withMessages(['started_at' => __('The start cannot be in the future')]);
            }
            if ($session->ended_at && $session->ended_at->lessThanOrEqualTo($session->started_at)) {
                throw ValidationException::withMessages(['ended_at' => __('The end must be after the start')]);
            }
            if ($session->ended_at?->greaterThan(now())) {
                throw ValidationException::withMessages(['ended_at' => __('The end cannot be in the future')]);
            }

            if ($session->isDirty(['started_at', 'ended_at'])) {
                $overlapping = FulfilmentWorkSession::overlapping($session->employee_id, $session->started_at, $session->ended_at ?? now()->addSecond(), $session->id);
                if ($overlapping) {
                    throw ValidationException::withMessages(['started_at' => StoreFulfilmentWorkSessions::overlapMessage($session->employee, $overlapping, Arr::get($modelData, 'started_at') ?? Arr::get($modelData, 'ended_at'))]);
                }
            }

            $session->save();

            return $session;
        });
    }

    public function rules(): array
    {
        return [
            'stop'                   => ['sometimes', 'boolean'],
            'activity'               => ['sometimes', 'required', Rule::enum(FulfilmentWorkSessionActivityEnum::class)],
            'fulfilment_customer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('fulfilment_customers', 'id')->where('fulfilment_id', $this->fulfilment->id)],
            'started_at'             => ['sometimes', 'required', 'date'],
            'ended_at'               => ['sometimes', 'nullable', 'date'],
            'note'                   => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(FulfilmentWorkSession $fulfilmentWorkSession, ActionRequest $request): FulfilmentWorkSession
    {
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $request);

        return $this->handle($fulfilmentWorkSession, $this->validatedData);
    }

    /**
     * @throws ValidationException
     */
    public function action(FulfilmentWorkSession $fulfilmentWorkSession, array $modelData): FulfilmentWorkSession
    {
        $this->asAction = true;
        $this->initialisationFromFulfilment($fulfilmentWorkSession->fulfilment, $modelData);

        return $this->handle($fulfilmentWorkSession, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int, running: bool}
     */
    public function jsonResponse(FulfilmentWorkSession $session): array
    {
        return ['id' => $session->id, 'running' => $session->ended_at === null];
    }
}
