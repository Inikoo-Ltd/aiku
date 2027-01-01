<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 04 Dec 2023 16:24:47 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User;

use App\Actions\Api\Group\Auth\RevokeMobileTokens;
use App\Rules\StaffPassword;
use App\Actions\Chat\Agent\RevokeChatAgentAccess;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateUsers;
use App\Actions\Traits\Authorisations\WithUserPermissionsEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Enums\HumanResources\Employee\EmployeeStateEnum;
use App\Enums\SysAdmin\User\UserAuthTypeEnum;
use App\Models\Chat\StaffHelpGrant;
use App\Models\HumanResources\Employee;
use App\Http\Resources\SysAdmin\User\UsersResource;
use App\Models\SysAdmin\User;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateUser extends OrgAction
{
    use WithActionUpdate;
    use WithUserPermissionsEditAuthorisation;


    private User $user;

    /** What lets somebody sign in or gives them access */
    public const array ACCESS_FIELDS = ['username', 'password', 'legacy_password', 'email', 'auth_type', 'status', 'reset_password', 'disable_2fa', 'clear_passkeys', 'is_two_factor_required'];

    public function handle(User $user, array $modelData): User
    {
        User::refuseSignInTakeover([$user], $modelData);

        if (Arr::hasAny($modelData, self::ACCESS_FIELDS) || $this->changesAiAssistantAccess($modelData)) {
            StaffHelpGrant::refuseLastingChange([$user]);
        }

        if (Arr::exists($modelData, 'password')) {
            data_set($modelData, 'auth_type', UserAuthTypeEnum::DEFAULT);
        }

        if (Arr::exists($modelData, 'disable_2fa')) {
            data_set($modelData, 'google2fa_secret', null);
            data_forget($modelData, 'disable_2fa');
        }

        if (Arr::pull($modelData, 'clear_passkeys')) {
            $user->passkeys()->delete();
        }

        if (Arr::exists($modelData, 'is_two_factor_required')) {
            data_set($modelData, 'is_two_factor_required', (bool) Arr::pull($modelData, 'is_two_factor_required'));
        }

        if (Arr::exists($modelData, 'reason')) {
            $user->auditReason = Arr::pull($modelData, 'reason');
        }

        $canUseMcp = Arr::exists($modelData, 'can_use_mcp') ? (bool) $modelData['can_use_mcp'] : $user->can_use_mcp;
        if (!$canUseMcp) {
            data_set($modelData, 'can_use_mcp_sql', false);
            data_set($modelData, 'can_use_mcp_discontinue', false);
            data_set($modelData, 'can_use_mcp_web', false);
            data_set($modelData, 'can_use_mcp_redirects', false);
            data_set($modelData, 'can_use_mcp_webpages', false);
            data_set($modelData, 'can_use_mcp_mailshots', false);
            data_set($modelData, 'can_use_mcp_mailshot_schedule', false);
            data_set($modelData, 'can_use_mcp_procurement', false);
            data_set($modelData, 'can_use_mcp_production', false);
            data_set($modelData, 'can_use_mcp_place_orders', false);
            data_set($modelData, 'can_use_mcp_prices', false);
            data_set($modelData, 'can_use_mcp_offers', false);
            data_set($modelData, 'can_use_mcp_costing', false);
            data_set($modelData, 'can_use_mcp_customer_service', false);
            data_set($modelData, 'can_use_mcp_goods', false);
            data_set($modelData, 'can_use_mcp_locations', false);
            data_set($modelData, 'can_use_mcp_settings', false);
            data_set($modelData, 'can_use_mcp_verba_as_me', false);
        }

        $user = $this->update($user, $modelData, ['profile', 'settings']);
        RevokeMobileTokens::afterPasswordChange($user);

        if ($user->wasChanged('status')) {
            GroupHydrateUsers::dispatch($user->group)->delay($this->hydratorsDelay);
            if (!$user->status) {
                $user->tokens()->each(function ($token) {
                    DeleteUserAccessToken::run($token);
                });
                rescue(fn () => \App\Actions\Chat\Staff\Slack\Write\DisconnectSlackAccount::run($user, app()->environment(\App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess::WRITE_ENVIRONMENTS)));
            }

            // Losing the login hands the conversations back and suspends the profile;
            // getting it back brings the profile with it. Both directions, one call.
            if ($chatAgent = $user->chatAgent()->withTrashed()->first()) {
                RevokeChatAgentAccess::run($chatAgent);
            }
        }

        if ($user->wasChanged('language_id')) {
            BreakUserUiProps::run($user);
        }

        return $user;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($this->changesAiAssistantAccess($request->all()) && (!$this->canChangeAiAssistantAccess($request->user()) || $request->user()->id === $this->user->id)) {
            return false;
        }

        return $this->canEditUser($request->user(), $this->user);
    }

    private function changesAiAssistantAccess(array $modelData): bool
    {
        return collect(array_keys($modelData))->contains(fn (string $key) => str_starts_with($key, 'can_use_mcp') || $key === 'can_use_verba_ai');
    }

    public function rules(): array
    {
        $rules = [
            'can_use_verba_ai' => ['sometimes', 'boolean'],
            'can_use_mcp'     => ['sometimes', 'boolean'],
            'can_use_mcp_sql' => ['sometimes', 'boolean'],
            'can_use_mcp_discontinue' => ['sometimes', 'boolean'],
            'can_use_mcp_web'         => ['sometimes', 'boolean'],
            'can_use_mcp_redirects'   => ['sometimes', 'boolean'],
            'can_use_mcp_webpages'    => ['sometimes', 'boolean'],
            'can_use_mcp_mailshots'   => ['sometimes', 'boolean'],
            'can_use_mcp_mailshot_schedule' => ['sometimes', 'boolean'],
            'can_use_mcp_procurement' => ['sometimes', 'boolean'],
            'can_use_mcp_production'  => ['sometimes', 'boolean'],
            'can_use_mcp_place_orders' => ['sometimes', 'boolean'],
            'can_use_mcp_prices'       => ['sometimes', 'boolean'],
            'can_use_mcp_offers'       => ['sometimes', 'boolean'],
            'can_use_mcp_goods'        => ['sometimes', 'boolean'],
            'can_use_mcp_locations'    => ['sometimes', 'boolean'],
            'can_use_mcp_settings'     => ['sometimes', 'boolean'],
            'can_use_mcp_verba_as_me'  => ['sometimes', 'boolean'],
            'can_use_mcp_costing'      => ['sometimes', 'boolean'],
            'can_use_mcp_customer_service' => ['sometimes', 'boolean'],
            'username'       => [
                'sometimes',
                'required',
                'lowercase',

                $this->strict ? new AlphaDashDot() : 'string',

                Rule::notIn(['export', 'create']),
                new IUnique(
                    table: 'users',
                    extraConditions: [
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->user->id
                        ],
                    ]
                ),
            ],
            'password'       => ['sometimes', 'required', new StaffPassword($this->user, app()->isLocal() || app()->environment('testing') || !$this->strict)],
            'email'          => [
                'sometimes',
                'nullable',
                'email',
                new IUnique(
                    table: 'employees',
                    extraConditions: [
                        [
                            'column'   => 'id',
                            'operator' => '!=',
                            'value'    => $this->user->id
                        ],
                    ]
                ),
            ],
            'contact_name'   => ['sometimes', 'string', 'max:255'],
            'settings'       => ['sometimes'],
            'reset_password' => ['sometimes', 'boolean'],
            'auth_type'      => ['sometimes', Rule::enum(UserAuthTypeEnum::class)],
            'status'         => ['sometimes', 'boolean'],
            'reason'         => [$this->needsReinstatementReason() ? 'required' : 'sometimes', 'nullable', 'string', 'max:1024'],
            'language_id'    => ['sometimes', 'required', 'exists:languages,id'],
            'disable_2fa'    => ['sometimes', 'boolean'],
            'clear_passkeys' => ['sometimes', 'boolean'],
            'is_two_factor_required'   => ['sometimes', 'boolean']
        ];

        if (!$this->strict) {
            $rules['deleted_at']      = ['sometimes', 'date'];
            $rules['created_at']      = ['sometimes', 'date'];
            $rules['last_fetched_at'] = ['sometimes', 'date'];
            $rules['source_id']       = ['sometimes', 'string', 'max:255'];
            $rules['legacy_password'] = ['sometimes', 'string'];
        }

        return $rules;
    }

    /**
     * Somebody who is no longer working does not get their login back silently: the reason
     * goes on the audit, where the next person to ask why they can log in will look.
     */
    public function needsReinstatementReason(): bool
    {
        if (!$this->strict || $this->user->status || !filter_var($this->get('status'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return Employee::where('user_id', $this->user->id)
            ->whereIn('state', [EmployeeStateEnum::LEFT->value, EmployeeStateEnum::LEAVING->value])
            ->exists();
    }

    public function asController(User $user, ActionRequest $request): User
    {
        $this->user = $user;
        $this->initialisationFromGroup($user->group, $request);

        return $this->handle($user, $this->validatedData);
    }

    public function action(User $user, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): User
    {
        $this->strict = $strict;
        if (!$audit) {
            User::disableAuditing();
        }

        $this->user           = $user;
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromGroup($user->group, $modelData);

        return $this->handle($user, $this->validatedData);
    }

    public function jsonResponse(User $user): UsersResource
    {
        return new UsersResource($user);
    }


}
