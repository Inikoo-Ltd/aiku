<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\CleanUserCaches;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Enums\SysAdmin\Authorisation\OrganisationPermissionsEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\Permission;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * The organisations whose payments out a person may read one by one, wages included, and the organisations whose bank
 * balances their AI assistant may read. Given person by person, only by group admins using their own access: no role
 * or job position carries either.
 */
class UpdateUserItemisedBankOutgoing extends OrgAction
{
    /**
     * One organisation at a time, so a page left open never gives back what another group admin took away.
     *
     * @param array{organisation_id: int, can_see: bool} $modelData
     */
    public function handle(User $user, array $modelData, OrganisationPermissionsEnum $personalPermission = OrganisationPermissionsEnum::BANK_OUTGOING_ITEMISED): User
    {
        StaffHelpGrant::refuseLastingChange([$user]);

        $organisation = $user->group->organisations()->findOrFail($modelData['organisation_id']);
        $before       = $user->personalOrganisationPermissionIds($personalPermission);
        $canSee       = (bool) $modelData['can_see'];
        $auditKey     = $personalPermission === OrganisationPermissionsEnum::BANK_OUTGOING_ITEMISED ? 'itemised_bank_outgoing' : 'bank_balances_assistant';

        if ($canSee === in_array($organisation->id, $before, true)) {
            return $user;
        }

        DB::transaction(function () use ($user, $organisation, $before, $canSee, $personalPermission, $auditKey) {
            $permission = $this->permission($organisation, $personalPermission);
            $canSee ? $user->givePermissionTo($permission) : $user->revokePermissionTo($permission);

            $after                = $canSee ? [...$before, $organisation->id] : array_diff($before, [$organisation->id]);
            $codes                = fn (array $organisationIds) => $user->group->organisations()->whereIn('id', $organisationIds)->orderBy('code')->pluck('code')->implode(', ');
            $user->auditEvent     = $auditKey;
            $user->isCustomEvent  = true;
            $user->auditCustomOld = [$auditKey => $codes($before)];
            $user->auditCustomNew = [$auditKey => $codes($after)];
            Event::dispatch(new AuditCustom($user));
        });

        CleanUserCaches::run($user);
        BreakUserUiProps::run($user);

        return $user;
    }

    private function permission(Organisation $organisation, OrganisationPermissionsEnum $personalPermission): Permission
    {
        $name = OrganisationPermissionsEnum::getPermissionName($personalPermission->value, $organisation);

        return Permission::where('name', $name)->first() ?? Permission::create([
            'name'       => $name,
            'scope_type' => 'Organisation',
            'scope_id'   => $organisation->id,
            'guard_name' => 'web',
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->isGroupAdminThemselves();
    }

    public function rules(): array
    {
        return [
            'organisation_id' => ['required', 'integer', Rule::exists('organisations', 'id')->where('group_id', $this->group->id)->whereNot('type', OrganisationTypeEnum::AGENT->value)],
            'can_see'         => ['required', 'boolean'],
        ];
    }

    public function asController(User $user, ActionRequest $request): User
    {
        abort_unless($user->group_id === $request->user()->group_id, 404);
        $this->initialisationFromGroup($user->group, $request);

        return $this->handle($user, $this->validatedData);
    }

    public function bankBalancesAssistant(User $user, ActionRequest $request): User
    {
        abort_unless($user->group_id === $request->user()->group_id, 404);
        $this->initialisationFromGroup($user->group, $request);

        return $this->handle($user, $this->validatedData, OrganisationPermissionsEnum::BANK_BALANCES_ASSISTANT);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
