<?php

namespace App\Actions\HumanResources\Overtime;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Enums\HumanResources\Overtime\OvertimeRequestStatusEnum;
use App\Models\HumanResources\OvertimeRequest;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateOvertimeRequest extends OrgAction
{
    use WithHumanResourcesEditAuthorisation;

    protected bool $asAction = false;

    public function handle(Organisation $organisation, OvertimeRequest $overtimeRequest, array $modelData): OvertimeRequest
    {
        if ($overtimeRequest->status !== OvertimeRequestStatusEnum::PENDING) {
            throw ValidationException::withMessages([
                'status' => __('Only pending overtime requests can be edited.'),
            ]);
        }

        if (isset($modelData['requested_start_at'])) {
            $modelData['requested_start_at'] = Carbon::parse($modelData['requested_start_at'])->setTimezone('UTC');
        }
        if (isset($modelData['requested_end_at'])) {
            $modelData['requested_end_at'] = Carbon::parse($modelData['requested_end_at'])->setTimezone('UTC');
        }

        if (isset($modelData['recorded_start_at'])) {
            $modelData['recorded_start_at'] = Carbon::parse($modelData['recorded_start_at'])->setTimezone('UTC');
        }
        if (isset($modelData['recorded_end_at'])) {
            $modelData['recorded_end_at'] = Carbon::parse($modelData['recorded_end_at'])->setTimezone('UTC');
        }

        $overtimeRequest->update($modelData);

        return $overtimeRequest;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if (!$this->has('recorded_start_at') || is_null($this->get('recorded_start_at'))) {
            $this->set('recorded_start_at', $this->get('requested_start_at'));
            $this->set('recorded_end_at', $this->get('requested_end_at'));
            $this->set('recorded_duration_minutes', $this->get('requested_duration_minutes'));
        }
    }

    public function rules(): array
    {
        return [
            'employee_id'                => ['required', 'integer'],
            'overtime_type_id'           => ['required', 'integer'],
            'requested_date'             => ['required', 'date'],
            'requested_start_at'         => ['nullable', 'date'],
            'requested_end_at'           => ['nullable', 'date'],
            'requested_duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'reason'                     => ['sometimes', 'nullable', 'string'],
            'status'                     => ['required', Rule::enum(OvertimeRequestStatusEnum::class)],
            'lieu_requested_minutes'     => ['sometimes', 'integer', 'min:0'],
            'recorded_start_at'          => ['nullable', 'date'],
            'recorded_end_at'            => ['nullable', 'date'],
            'recorded_duration_minutes'  => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'requested_duration_minutes.max' => __('Overtime can be 24 hours at most.'),
        ];
    }

    public function asController(Organisation $organisation, OvertimeRequest $overtimeRequest, ActionRequest $request): OvertimeRequest
    {
        abort_unless($overtimeRequest->organisation_id === $organisation->id, 404);

        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $overtimeRequest, $this->validatedData);
    }

    public function htmlResponse(OvertimeRequest $overtimeRequest): RedirectResponse
    {
        request()->session()->flash('notification', [
            'status'      => 'success',
            'title'       => __('Success!'),
            'description' => __('Overtime request successfully updated.'),
        ]);

        return Redirect::back();
    }

    public function action(Organisation $organisation, OvertimeRequest $overtimeRequest, array $modelData): OvertimeRequest
    {
        $this->asAction = true;
        $this->initialisation($organisation, $modelData);

        return $this->handle($organisation, $overtimeRequest, $this->validatedData);
    }
}
