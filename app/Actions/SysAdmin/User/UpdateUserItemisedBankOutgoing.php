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
 * The organisations whose payments out a person may read one by one, wages included. Given person by person, only by
 * group admins using their own access: no role or job position carries it.
 */
class UpdateUserItemisedBankOutgoing extends OrgAction
{
    /**
     * @param array{itemised_bank_outgoing: array<int, int>} $modelData
     */
    public function handle(User $user, array $modelData): User
    {
        StaffHelpGrant::refuseLastingChange([$user]);

        $before = $user->itemisedBankOutgoingOrganisationIds();
        $after  = array_map('intval', $modelData['itemised_bank_outgoing']);
        $given  = array_diff($after, $before);
        $taken  = array_diff($before, $after);

        if ($given === [] && $taken === []) {
            return $user;
        }

        DB::transaction(function () use ($user, $before, $after, $given, $taken) {
            foreach ($user->group->organisations()->whereIn('id', [...$given, ...$taken])->get() as $organisation) {
                $permission = $this->permission($organisation);
                in_array($organisation->id, $given, true) ? $user->givePermissionTo($permission) : $user->revokePermissionTo($permission);
            }

            $codes                = fn (array $organisationIds) => $user->group->organisations()->whereIn('id', $organisationIds)->orderBy('code')->pluck('code')->implode(', ');
            $user->auditEvent     = 'itemised_bank_outgoing';
            $user->isCustomEvent  = true;
            $user->auditCustomOld = ['itemised_bank_outgoing' => $codes($before)];
            $user->auditCustomNew = ['itemised_bank_outgoing' => $codes($after)];
            Event::dispatch(new AuditCustom($user));
        });

        CleanUserCaches::run($user);
        BreakUserUiProps::run($user);

        return $user;
    }

    private function permission(Organisation $organisation): Permission
    {
        $name = OrganisationPermissionsEnum::getPermissionName(OrganisationPermissionsEnum::BANK_OUTGOING_ITEMISED->value, $organisation);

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
            'itemised_bank_outgoing'   => ['present', 'array'],
            'itemised_bank_outgoing.*' => ['integer', Rule::exists('organisations', 'id')->where('group_id', $this->group->id)],
        ];
    }

    public function asController(User $user, ActionRequest $request): User
    {
        abort_unless($user->group_id === $request->user()->group_id, 404);
        $this->initialisationFromGroup($user->group, $request);

        return $this->handle($user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
