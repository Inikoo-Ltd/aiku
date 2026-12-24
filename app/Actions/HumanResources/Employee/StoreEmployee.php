<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 21 Sep 2023 11:34:12 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\HumanResources\Employee;

use App\Actions\Traits\WithWithheldJobPositions;
use App\Actions\HumanResources\Employee\Hydrators\EmployeeHydrateWeekWorkingHours;
use App\Actions\HumanResources\JobPosition\SyncEmployeeJobPositions;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateEmployees;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateEmployees;
use App\Actions\HumanResources\EmployeeContract\StoreEmployeeContract;
use App\Actions\SysAdmin\User\StoreUser;
use App\Actions\Traits\Authorisations\WithHumanResourcesEditAuthorisation;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithModelAddressActions;
use App\Actions\Traits\WithPreparePositionsForValidation;
use App\Actions\Traits\WithReorganisePositions;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\HumanResources\Employee\EmployeeTypeEnum;
use App\Enums\HumanResources\Employee\EmploymentTypeEnum;
use App\Models\HumanResources\Employee;
use App\Models\HumanResources\JobPosition;
use App\Models\HumanResources\Workplace;
use App\Models\SysAdmin\Organisation;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use App\Rules\ValidAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class StoreEmployee extends OrgAction
{
    use WithWithheldJobPositions;
    use WithHumanResourcesEditAuthorisation;
    use WithPreparePositionsForValidation;
    use WithReorganisePositions;
    use WithNoStrictRules;
    use WithModelAddressActions;

    /**
     * Set by imports: a spreadsheet never gives a privileged position, whoever uploads it. An access administrator
     * gives those by hand afterwards.
     */
    public bool $ordinaryPositionsOnly = false;

    /**
     * @throws \Throwable
     */
    public function handle(Organisation|Workplace $parent, array $modelData): Employee
    {
        $contactAddressData = null;
        if (class_basename($parent) === 'Workplace') {
            $organisation = $parent->organisation;
            data_set($modelData, 'organisation_id', $organisation->id);
        } else {
            $organisation = $parent;
        }

        if (Arr::get($modelData, 'contact_address')) {
            $contactAddressData = Arr::get($modelData, 'contact_address', []);
            Arr::forget($modelData, 'contact_address');
        }

        data_set($modelData, 'group_id', $organisation->group_id);

        $credentials = Arr::only($modelData, ['username', 'password', 'reset_password', 'user_model_status']);

        Arr::forget($modelData, ['username', 'password', 'reset_password', 'user_model_status']);

        $contractData = Arr::only($modelData, ['contract_start_date', 'contract_end_date', 'annual_leave_days']);
        Arr::forget($modelData, ['contract_start_date', 'contract_end_date', 'annual_leave_days']);

        $positions = Arr::get($modelData, 'positions', []);
        data_forget($modelData, 'positions');
        $positions = $this->reorganisePositionsSlugsToIds($positions, $organisation);
        $positions = $this->keepWithheldJobPositionsAsTheyWere($positions, $parent instanceof Workplace ? $parent->organisation : $parent, $this->asAction ? null : request()->user());
        if ($this->ordinaryPositionsOnly) {
            $positions = array_diff_key($positions, array_flip(JobPosition::privileged()->whereIn('job_positions.id', array_keys($positions))->pluck('job_positions.id')->all()));
        }

        $employee = DB::transaction(function () use ($parent, $modelData, $positions, $credentials, $contactAddressData, $contractData) {
            /** @var Employee $employee */
            $employee = $parent->employees()->create($modelData);
            $employee->stats()->create();

            if ($contactAddressData) {
                $employee = $this->addAddressToModelFromArray(
                    model: $employee,
                    addressData: $contactAddressData,
                );
                $employee->refresh();
            }

            if (in_array($employee->state, [EmployeeStateEnum::LEAVING, EmployeeStateEnum::WORKING])) {
                SetEmployeePin::make()->action($employee, updateQuietly: true);
            }


            if (Arr::get($credentials, 'username')) {
                $status = Arr::get($credentials, 'user_model_status', true);

                try {
                    StoreUser::make()->action(
                        $employee,
                        [
                            'username'          => Arr::get($credentials, 'username'),
                            'password'          => Arr::get(
                                $credentials,
                                'password',
                                (app()->isLocal() ? 'hello' : wordwrap(Str::random(), 4, '-', true))
                            ),
                            'contact_name'      => $employee->contact_name,
                            'email'             => $employee->work_email,
                            'reset_password'    => Arr::get($credentials, 'reset_password', true),
                            'status'            => $status,
                            'user_model_status' => $status
                        ],
                    );
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages($this->userErrorsOnEmployeeFields($exception->errors()));
                }
            }

            SyncEmployeeJobPositions::run($employee, $positions);

            if (!empty($contractData['contract_start_date'])) {
                StoreEmployeeContract::run($employee, [
                    'start_date'        => $contractData['contract_start_date'],
                    'end_date'          => $contractData['contract_end_date'] ?? null,
                    'annual_leave_days' => $contractData['annual_leave_days'] ?? null,
                ]);
            }

            return $employee;
        });


        EmployeeHydrateWeekWorkingHours::dispatch($employee)->delay($this->hydratorsDelay);
        GroupHydrateEmployees::dispatch($employee->group)->delay($this->hydratorsDelay);
        OrganisationHydrateEmployees::dispatch($organisation)->delay($this->hydratorsDelay);

        return $employee;
    }

    /**
     * @param  array<string, array<int, string>>  $userErrors
     *
     * @return array<string, array<int, string>>
     */
    private function userErrorsOnEmployeeFields(array $userErrors): array
    {
        $employeeFields = [
            'user'     => 'username',
            'username' => 'username',
            'email'    => 'work_email',
            'password' => 'password',
        ];

        $errors = [];
        foreach ($userErrors as $userField => $messages) {
            $field          = $employeeFields[$userField] ?? 'username';
            $errors[$field] = array_merge($errors[$field] ?? [], $messages);
        }

        return $errors;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $positions = $this->get('positions');
        if (is_array($positions) && $positions && !array_is_list($positions)) {
            $this->prepareJobPositionsForValidation('positions', 'positions');
        }
        if (!$this->get('username')) {
            $this->set('username', null);
        }
    }

    public function rules(): array
    {
        $rules = [
            'worker_number'                           => [
                'required',
                'max:64',
                'alpha_dash',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        ['column' => 'organisation_id', 'value' => $this->organisation->id],
                    ]
                ),

            ],
            'employment_start_at'                     => ['sometimes', 'nullable', 'date'],
            'work_email'                              => [
                'sometimes',
                'nullable',
                'email',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        ['column' => 'organisation_id', 'value' => $this->organisation->id],
                    ]
                )
            ],
            'alias'                                   => [
                'required',
                'string',
                $this->strict ? 'max:24' : 'max:255',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        ['column' => 'organisation_id', 'value' => $this->organisation->id],
                    ]
                ),
            ],
            'contact_name'                            => ['required', 'string', 'max:256'],
            'date_of_birth'                           => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'job_title'                               => ['sometimes', 'nullable', 'string', 'max:256'],
            'state'                                   => ['required', Rule::enum(EmployeeStateEnum::class)],
            'positions'                               => ['sometimes', 'array'],
            'positions.*.slug'                        => ['sometimes', 'string'],
            'positions.*.scopes'                      => ['sometimes', 'array'],
            'positions.*.scopes.organisations.slug.*' => ['sometimes', Rule::exists('organisations', 'slug')->where('group_id', $this->organisation->group_id)],
            'positions.*.scopes.warehouses.slug.*'    => ['sometimes', Rule::exists('warehouses', 'slug')->where('organisation_id', $this->organisation->id)],
            'positions.*.scopes.fulfilments.slug.*'   => ['sometimes', Rule::exists('fulfilments', 'slug')->where('organisation_id', $this->organisation->id)],
            'positions.*.scopes.shops.slug.*'         => ['sometimes', Rule::exists('shops', 'slug')->where('organisation_id', $this->organisation->id)],
            'positions.*.scopes.productions.slug.*'   => ['sometimes', Rule::exists('productions', 'slug')->where('organisation_id', $this->organisation->id)],
            'email'                                   => ['sometimes', 'nullable', 'email'],
            'username'                                => [
                $this->asAction ? 'nullable' : 'required',
                'lowercase',
                new AlphaDashDot(),
                new IUnique(
                    table: 'users',
                    extraConditions: [
                        ['column' => 'group_id', 'value' => $this->organisation->group_id],
                    ]
                )
            ],
            'password'                                => ['exclude_if:username,null', 'required', 'max:255', app()->isLocal() || app()->environment('testing') ? null : Password::min(8)],
            'reset_password'                          => ['exclude_if:username,null', 'sometimes', 'boolean'],
            'user_model_status'                       => ['exclude_if:username,null', 'sometimes', 'boolean'],
            'emergency_contact'                       => ['sometimes', 'nullable', 'array'],
            'emergency_contact.contact'               => ['sometimes', 'nullable', 'string', 'max:255'],
            'emergency_contact.phone_number'          => ['sometimes', 'nullable', 'string', 'max:50'],
            'emergency_contact.address'               => ['sometimes', 'nullable', 'string', 'max:512'],
            'emergency_contact.status'                => ['sometimes', 'nullable', 'string', 'max:512'],
            'type'                                    => ['required', Rule::enum(EmployeeTypeEnum::class)],
            'employment_type'                         => ['required', Rule::enum(EmploymentTypeEnum::class)],
            'contact_address'                         => ['sometimes', 'nullable', new ValidAddress()],
            'notes'                                   => ['sometimes', 'nullable', 'string', 'max:4000'],
            'identity_document_type'                  => ['sometimes', 'nullable', 'string', 'max:256'],
            'identity_document_number'                => ['sometimes', 'nullable', 'string', 'max:256'],
            'contract_start_date'                     => ['sometimes', 'nullable', 'date'],
            'contract_end_date'                       => ['sometimes', 'nullable', 'date', 'after:contract_start_date'],
            'annual_leave_days'                       => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:365'],
        ];

        if (!$this->strict) {
            $rules = $this->noStrictStoreRules($rules);
        }

        return $rules;
    }

    /**
     * @throws \Throwable
     */
    public function action(Organisation|Workplace $parent, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): Employee
    {
        if (!$audit) {
            Employee::disableAuditing();
        }
        $this->asAction       = true;
        $this->strict         = $strict;
        $this->hydratorsDelay = $hydratorsDelay;
        if (class_basename($parent) === 'Workplace') {
            $organisation = $parent->organisation;
        } else {
            $organisation = $parent;
        }


        $this->initialisation($organisation, $modelData);

        return $this->handle($parent, $this->validatedData);
    }

    /**
     * @throws \Throwable
     */
    public function asController(Organisation $organisation, ActionRequest $request): Employee
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->validatedData);
    }

    public function htmlResponse(Employee $employee): RedirectResponse
    {
        return Redirect::route('grp.org.hr.employees.show', [
            'organisation' => $employee->organisation->slug,
            'employee'     => $employee->slug,
        ]);
    }
}
