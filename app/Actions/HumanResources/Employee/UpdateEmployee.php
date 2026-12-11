<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Fri, 26 Aug 2022 00:49:45 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia F
 */

namespace App\Actions\HumanResources\Employee;

use App\Actions\Traits\WithWithheldJobPositions;
use App\Actions\Helpers\Address\UpdateAddress;
use App\Actions\HumanResources\JobPosition\SyncEmployeeJobPositions;
use App\Actions\HumanResources\WorkSchedule\StoreWorkSchedule;
use App\Actions\HumanResources\WorkSchedule\UpdateWorkSchedule;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateEmployees;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateEmployees;
use App\Actions\SysAdmin\User\SetUserEmployedInOrganisation;
use App\Actions\SysAdmin\User\UpdateUser;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\User;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\UI\WithProfile;
use App\Actions\Traits\WithPreparePositionsForValidation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Traits\WithReorganisePositions;
use App\Enums\HumanResources\Employee\EmployeeDepartmentEnum;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\HumanResources\Employee\EmployeeTypeEnum;
use App\Enums\HumanResources\Employee\EmploymentTypeEnum;
use App\Enums\SysAdmin\User\UserAuthTypeEnum;
use App\Http\Resources\HumanResources\EmployeeResource;
use App\Models\HumanResources\Employee;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use App\Rules\PinRule;
use App\Rules\ValidAddress;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;
use Lorisleiva\Actions\ActionRequest;

class UpdateEmployee extends OrgAction
{
    use WithWithheldJobPositions;
    use WithHumanResourcesEditAuthorisation;
    use WithActionUpdate;
    use WithPreparePositionsForValidation;
    use WithReorganisePositions;
    use WithNoStrictRules;
    use WithModelAddressActions;
    use WithProfile;

    protected bool $asAction = false;

    private Employee $employee;

    public function handle(Employee $employee, array $modelData): Employee
    {
        User::refuseSignInTakeover($employee->users, Arr::only($modelData, ['username', 'password', 'auth_type']));

        if (Arr::hasAny($modelData, ['job_positions', 'username', 'password', 'auth_type', 'user_model_status', 'state', 'user_id'])) {
            StaffHelpGrant::refuseLastingChange($employee->users);
        }

        if (Arr::has($modelData, 'contact_address')) {
            $contactAddressData = Arr::get($modelData, 'contact_address');
            Arr::forget($modelData, 'contact_address');

            // Extract religion if it's nested inside contact_address
            if (Arr::has($contactAddressData, 'religion')) {
                $religion = Arr::pull($contactAddressData, 'religion');
                if ($religion) {
                    Arr::set($modelData, 'religion', $religion);
                }
            }

            if (!blank($contactAddressData)) {
                if ($employee->address) {
                    UpdateAddress::run($employee->address, $contactAddressData);
                } else {
                    $this->addAddressToModelFromArray(
                        model: $employee,
                        addressData: $contactAddressData,
                        updateLocation: false,
                    );
                }
            }

            $employee->updateQuietly(
                [
                    'location' => $employee->address->getLocation()
                ]
            );
        }

        // Handle religion if it's nested in personal section
        if (Arr::has($modelData, 'personal.religion')) {
            $religion = Arr::pull($modelData, 'personal.religion');
            if ($religion) {
                Arr::set($modelData, 'religion', $religion);
            }
        }

        if (Arr::has($modelData, 'job_positions')) {
            $jobPositions = Arr::pull($modelData, 'job_positions', []);
            $jobPositions = $this->reorganisePositionsSlugsToIds($jobPositions, $employee->organisation);
            $jobPositions = $this->keepWithheldJobPositionsAsTheyWere($jobPositions, $employee->organisation, $this->asAction ? null : request()->user(), $employee);
            SyncEmployeeJobPositions::run($employee, $jobPositions);
        }

        if (Arr::has($modelData, 'working_hours')) {
            $workingHours = Arr::pull($modelData, 'working_hours');
            $workSchedule = $employee->getDefaultWorkSchedule();

            if ($workSchedule) {
                UpdateWorkSchedule::make()->handle($workSchedule, ['working_hours' => $workingHours]);
            } else {
                StoreWorkSchedule::make()->action($employee, [
                    'name' => __('Working hours'),
                    'type' => 'default',
                    'working_hours' => $workingHours,
                ]);
            }
        }

        $identityDocuments     = null;
        $hasIdentityDocuments  = Arr::has($modelData, 'identity_documents');
        if ($hasIdentityDocuments) {
            $identityDocuments = Arr::pull($modelData, 'identity_documents');
        }

        $credentials = Arr::only($modelData, ['username', 'password', 'auth_type', 'user_model_status']);

        data_forget($modelData, 'username');
        data_forget($modelData, 'password');
        data_forget($modelData, 'auth_type');
        data_forget($modelData, 'user_model_status');

        $employee = $this->processProfileAvatar($modelData, $employee);
        data_forget($modelData, 'image');

        $oldUserId = $employee->user_id;
        $oldState  = $employee->state;

        if ($oldState !== EmployeeStateEnum::LEFT && $this->getNewState($modelData) === EmployeeStateEnum::LEFT) {
            // ponytail: strict only, an Aurora fetch brings its own date and must not be stamped with today
            if ($this->strict && blank(Arr::get($modelData, 'employment_end_at')) && !$employee->employment_end_at) {
                Arr::set($modelData, 'employment_end_at', now()->format('Y-m-d'));
            }

            if ($employee->getUser()) {
                $credentials['status']            = false;
                $credentials['user_model_status'] = false;
            }
        }

        $employee  = $this->update($employee, $modelData, ['data', 'salary']);

        $userIdChanged = $employee->user_id != $oldUserId;
        $stateChanged  = $employee->state !== $oldState;

        if ($userIdChanged || $stateChanged) {
            if ($oldUserId) {
                if ($oldUser = User::find($oldUserId)) {
                    SetUserEmployedInOrganisation::run($oldUser);
                }
            }
            if ($employee->user_id && $employee->user_id != $oldUserId) {
                if ($newUser = User::find($employee->user_id)) {
                    SetUserEmployedInOrganisation::run($newUser);
                }
            }
        }

        if ($hasIdentityDocuments) {
            $data                         = $employee->fresh()->data ?? [];
            $data['identity_documents']   = $identityDocuments ?: null;
            $employee->updateQuietly(['data' => $data]);
        }

        if ($stateChanged) {
            GroupHydrateEmployees::dispatch($employee->group)->delay($this->hydratorsDelay);
            OrganisationHydrateEmployees::dispatch($employee->organisation)->delay($this->hydratorsDelay);
        }

        if ($user = $employee->getUser()) {
            if (Arr::exists($credentials, 'user_model_status')) {
                $employee->users()->updateExistingPivot($user->id, ['status' => $credentials['user_model_status']]);
                data_forget($credentials, 'user_model_status');
            }

            $credentials['contact_name'] = $employee->contact_name;

            UpdateUser::run($user, $credentials);
        }

        return $employee;
    }

    public function rules(): array
    {
        $rules = [
            'image'                                     => ['sometimes', 'nullable', File::image()->max(12 * 1024)],
            'worker_number'                             => [
                'sometimes',
                'max:64',
                'alpha_dash',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        [
                            'column' => 'organisation_id',
                            'value'  => $this->organisation->id
                        ],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->employee->id
                        ],
                    ]
                ),

            ],
            'state'                                     => ['sometimes', 'required', new Enum(EmployeeStateEnum::class)],
            'user_id'                                   => ['sometimes', 'nullable', 'exists:users,id'],
            'employment_start_at'                       => ['sometimes', 'nullable', 'date'],
            'employment_end_at'                         => ['sometimes', 'nullable', 'date'],
            'work_email'                                => [
                'sometimes',
                'nullable',
                'email',
                new IUnique(
                    table: 'employees',
                    extraConditions: [

                        [
                            'column'   => 'group_id',
                            'operator' => '=',
                            'value'    => $this->employee->group_id
                        ],
                    ]
                ),
            ],
            'alias'                                     => [
                'sometimes',
                'string',
                $this->strict ? 'max:24' : 'max:255',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        ['column' => 'organisation_id', 'value' => $this->organisation->id],
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->employee->id
                        ],
                    ]
                ),
            ],
            'pin'                                       => ['sometimes', new PinRule($this->employee->organisation_id)],
            'contact_name'                              => ['sometimes', 'string', 'max:256'],
            'date_of_birth'                             => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'cares_for_child'                           => ['sometimes', 'boolean'],
            'job_title'                                 => ['sometimes', 'nullable', 'string', 'max:256'],
            'department'                                => ['sometimes', 'nullable', Rule::enum(EmployeeDepartmentEnum::class)],
            'job_positions'                             => ['sometimes', 'array'],
            'job_positions.*.slug'                      => ['sometimes', 'string'],
            'job_positions.*.scopes'                    => ['sometimes', 'array'],
            'job_positions.*.scopes.warehouses.slug.*'  => ['sometimes', Rule::exists('warehouses', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.fulfilments.slug.*' => ['sometimes', Rule::exists('fulfilments', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.shops.slug.*'       => ['sometimes', Rule::exists('shops', 'slug')->where('organisation_id', $this->organisation->id)],
            'job_positions.*.scopes.productions.slug.*' => ['sometimes', Rule::exists('productions', 'slug')->where('organisation_id', $this->organisation->id)],
            'email'                                     => ['sometimes', 'nullable', 'email'],
            'emergency_contact'                         => ['sometimes', 'nullable', 'array'],
            'emergency_contact.contact'                 => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_contact.phone_number'            => ['sometimes', 'nullable', 'string', 'max:50'],
            'emergency_contact.address'                 => ['sometimes', 'nullable', 'string', 'max:512'],
            'emergency_contact.status'                  => ['sometimes', 'nullable', 'string', 'max:512'],
            'type'                                      => ['sometimes', Rule::enum(EmployeeTypeEnum::class)],
            'employment_type'                           => ['sometimes', Rule::enum(EmploymentTypeEnum::class)],
            'contact_address'                           => ['sometimes', 'nullable', new ValidAddress()],
            'notes'                                     => ['sometimes', 'nullable', 'string', 'max:4000'],
            'identity_document_type'                    => ['sometimes', 'nullable', 'string', 'max:256'],
            'identity_document_number'                  => ['sometimes', 'nullable', 'string', 'max:256'],
            'contract_start_date'                       => ['sometimes', 'nullable', 'date'],
            'contract_end_date'                         => ['sometimes', 'nullable', 'date', 'after_or_equal:contract_start_date'],
            'religion'                                  => ['sometimes', 'nullable', 'string', 'max:50'],
            'bank_account_number'                       => ['sometimes', 'nullable', 'string', 'max:50'],
            'bank_account_name'                         => ['sometimes', 'nullable', 'string', 'max:100'],
            'insurance_number'                          => ['sometimes', 'nullable', 'string', 'max:50'],
            'gender'                                    => ['sometimes', 'nullable', 'string', 'max:20'],
            'probation_period_days'                     => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'phone'                                     => ['sometimes', 'nullable', 'string', 'max:50'],
            'identity_documents'                        => ['sometimes', 'nullable', 'array'],
            'identity_documents.*.type'                 => ['required', 'string', 'max:100'],
            'identity_documents.*.number'               => ['required', 'string', 'max:100'],
            'working_hours'                              => ['sometimes', 'array'],

        ];

        if (!$this->strict) {
            $rules = $this->noStrictUpdateRules($rules);
        }

        if ($user = $this->employee->getUser()) {
            $rules['username']          = [
                'sometimes',
                'required',
                'lowercase',
                new AlphaDashDot(),

                Rule::notIn(['export', 'create']),
                new IUnique(
                    table: 'users',
                    extraConditions: [

                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $user->id
                        ],
                    ]
                ),


            ];
            $rules['password']          = ['sometimes', 'required', app()->isLocal() || app()->environment('testing') ? null : Password::min(8)];
            $rules['user_model_status'] = ['sometimes', 'boolean'];
        }

        if (!$this->asAction && $this->employee->getUser()?->is(request()->user()) && !request()->user()->authTo('sysadmin.edit')) {
            $rules['job_positions'] = ['prohibited'];
        }


        return $rules;
    }

    public function action(Employee $employee, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Employee
    {
        $this->strict = $strict;
        if (!$audit) {
            Employee::disableAuditing();
        }
        $this->asAction       = true;
        $this->employee       = $employee;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisation($employee->organisation, $modelData);

        return $this->handle($employee, $this->validatedData);
    }


    public function prepareForValidation(ActionRequest $request): void
    {
        $this->prepareJobPositionsForValidation();
        if ($this->has('password')) {
            {
                $this->set('auth_type', UserAuthTypeEnum::DEFAULT);
            }
        }

        $this->normaliseEmploymentDate('employment_start_at');

        if ($this->has('contract_start_date')) {
            $this->set('contract_start_date', $this->get('contract_start_date'));
        }

        $this->normaliseEmploymentDate('employment_end_at');

        if ($this->has('cluster.state')) {
            $this->set('state', $this->normaliseEmployeeState($this->get('cluster.state')));
        }

        if ($this->has('state')) {
            $this->set('state', $this->normaliseEmployeeState($this->get('state')));
        }
    }

    private function getNewState(array $modelData): ?EmployeeStateEnum
    {
        $state = Arr::get($modelData, 'state');

        if ($state instanceof EmployeeStateEnum) {
            return $state;
        }

        return is_string($state) ? EmployeeStateEnum::tryFrom($state) : null;
    }

    private function normaliseEmployeeState(mixed $state): mixed
    {
        if (is_object($state) && method_exists($state, 'toArray')) {
            $state = $state->toArray();
        }

        if (is_object($state) && !($state instanceof EmployeeStateEnum)) {
            $state = (array) $state;
        }

        if (is_array($state)) {
            return Arr::get($state, 'value', Arr::get($state, 'state'));
        }

        if ($state instanceof EmployeeStateEnum) {
            return $state->value;
        }

        if (is_string($state)) {
            $normalisedState = Str::of($state)->trim()->toString();
            if (str_contains($normalisedState, '::')) {
                $normalisedState = Str::afterLast($normalisedState, '::');
            }

            foreach (EmployeeStateEnum::cases() as $case) {
                if (Str::lower($normalisedState) === Str::lower($case->value) || Str::lower($normalisedState) === Str::lower($case->name)) {
                    return $case->value;
                }
            }
        }

        return $state;
    }

    private function normaliseEmploymentDate(string $field): void
    {

        foreach (["cluster.$field", "state.$field", $field] as $source) {
            if (!$this->has($source)) {
                continue;
            }

            $this->set($field, $this->normaliseDateValue($this->get($source)));

            return;
        }
    }

    private function normaliseDateValue(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            $value = $value->toArray();
        }

        if (is_object($value)) {
            $value = (array) $value;
        }

        if (is_array($value)) {
            $value = Arr::get($value, 'value', Arr::get($value, 'date', Arr::get($value, 'formatted')));
        }

        return blank($value) ? null : $value;
    }

    public function asController(Employee $employee, ActionRequest $request): Employee
    {
        $this->employee = $employee;
        $this->initialisation($employee->organisation, $request);

        return $this->handle($employee, $this->validatedData);
    }

    public function jsonResponse(Employee $employee): EmployeeResource
    {
        return new EmployeeResource($employee);
    }
}
