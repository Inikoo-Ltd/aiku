<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 07 Jan 2025 16:31:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User;

use App\Actions\HumanResources\JobPosition\SyncEmployeeJobPositions;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\CleanUserCaches;
use App\Actions\Traits\Authorisations\WithUserPermissionsEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithPreparePositionsForValidation;
use App\Actions\Traits\WithReorganisePositions;
use App\Actions\Traits\WithWithheldJobPositions;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Http\Resources\SysAdmin\User\UserResource;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateUserOrganisationPseudoJobPositions extends OrgAction
{
    use WithActionUpdate;
    use WithPreparePositionsForValidation;
    use WithReorganisePositions;
    use WithUserPermissionsEditAuthorisation;
    use WithWithheldJobPositions;

    public function handle(User $user, Organisation $organisation, array $modelData): User
    {
        setPermissionsTeamId($user->group->id);
        $jobPositions = Arr::pull($modelData, 'job_positions', []);
        $jobPositions = $this->reorganisePositionsSlugsToIds($jobPositions, $organisation);

        $employee = $user->employeeInOrganisation($organisation->id);
        if ($employee?->state === EmployeeStateEnum::LEFT) {
            throw ValidationException::withMessages([
                'job_positions' => __(':name left :organisation, so job positions there give no access and cannot be changed', ['name' => $employee->contact_name, 'organisation' => $organisation->name]),
            ]);
        }
        if (!$this->asAction) {
            $this->refuseChangingOwnAccess(request()->user(), $user);
            $jobPositions = $this->keepWithheldJobPositionsAsTheyWere($jobPositions, $organisation, request()->user(), $employee ?? $user);
        }
        if ($employee) {
            SyncEmployeeJobPositions::run($employee, $jobPositions);
        } else {
            SyncUserPseudoOrganisationJobPositions::run($user, $organisation, $jobPositions);
        }
        CleanUserCaches::run($user);
        BreakUserUiProps::run($user);

        return $user;
    }


    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canEditUser($request->user(), $request->route('user'));
    }

    public function rules(): array
    {
        return [
            'job_positions'                             => ['sometimes', 'array'],
            'job_positions.*.slug'                      => ['sometimes', 'string'],
            'job_positions.*.scopes'                    => ['sometimes', 'array'],
            'job_positions.*.scopes.warehouses.slug.*'  => ['sometimes', Rule::exists('warehouses', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.fulfilments.slug.*' => ['sometimes', Rule::exists('fulfilments', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.shops.slug.*'       => ['sometimes', Rule::exists('shops', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.productions.slug.*' => ['sometimes', Rule::exists('productions', 'slug')->where('organisation_id', $this->organisation->id)],

        ];
    }

    public function action(User $user, Organisation $organisation, $modelData): User
    {
        $this->asAction     = true;
        $this->organisation = $organisation;
        $this->initialisation($organisation, $modelData);

        return $this->handle($user, $organisation, $this->validatedData);
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->prepareJobPositionsForValidation();
    }

    public function asController(User $user, Organisation $organisation, ActionRequest $request): User
    {
        $this->initialisation($organisation, $request);

        return $this->handle($user, $organisation, $this->validatedData);
    }

    public function jsonResponse(User $user): UserResource
    {
        return new UserResource($user);
    }
}
