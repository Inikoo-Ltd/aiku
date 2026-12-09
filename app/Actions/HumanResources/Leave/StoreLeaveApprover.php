<?php

namespace App\Actions\HumanResources\Leave;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Enums\HumanResources\Employee\EmployeeDepartmentEnum;
use App\Models\HumanResources\LeaveApprover;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreLeaveApprover extends OrgAction
{
    use WithHumanResourcesEditAuthorisation;

    public function handle(Organisation $organisation, array $modelData): LeaveApprover
    {
        $user = User::findOrFail($modelData['user_id']);

        $modelData['organisation_id'] = $organisation->id;
        $modelData['name'] = $user->contact_name ?: $user->username;

        $leaveApprover = LeaveApprover::query()->create($modelData);
        BreakUserUiProps::dispatch($user);

        return $leaveApprover;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'exists:users,id'],
            'sequence_number' => ['required', 'integer', 'min:1', 'max:5'],
            'department' => ['sometimes', 'nullable', Rule::enum(EmployeeDepartmentEnum::class)],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function asController(Organisation $organisation, ActionRequest $request): LeaveApprover
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->validatedData);
    }

    public function action(Organisation $organisation, array $modelData): LeaveApprover
    {
        $this->asAction = true;
        $this->initialisation($organisation, $modelData);

        return $this->handle($organisation, $this->validatedData);
    }

    public function htmlResponse(LeaveApprover $leaveApprover): RedirectResponse
    {
        return Redirect::back();
    }
}
