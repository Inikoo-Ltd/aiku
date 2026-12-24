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
 * The organisations whose sensitive information a person may read: payments out one by one with who was paid (wages
 * included), what the banks hold, and the invoices received that are not stock. Given person by person, only by access
 * administrators who are group admins themselves, and never to themselves: no role or job position carries it.
 */
class UpdateUserSensitiveInformation extends OrgAction
{
    /**
     * One organisation at a time, so a page left open never gives back what another group admin took away.
     *
     * @param array{organisation_id: int, can_see: bool} $modelData
     */
    public function handle(User $user, array $modelData): User
    {
        StaffHelpGrant::refuseLastingChange([$user]);

        $organisation = $user->group->organisations()->findOrFail($modelData['organisation_id']);
        $before       = $user->sensitiveInformationOrganisationIds();
        $canSee       = (bool) $modelData['can_see'];
        $auditKey     = 'sensitive_information';

        if ($canSee === in_array($organisation->id, $before, true)) {
            return $user;
        }

        DB::transaction(function () use ($user, $organisation, $before, $canSee, $auditKey) {
            $permission = $this->permission($organisation);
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

    private function permission(Organisation $organisation): Permission
    {
        $name = OrganisationPermissionsEnum::getPermissionName(OrganisationPermissionsEnum::SENSITIVE_INFORMATION->value, $organisation);

        return Permission::where('name', $name)->first() ?? Permission::create([
            'name'       => $name,
            'scope_type' => 'Organisation',
            'scope_id'   => $organisation->id,
            'guard_name' => 'web',
        ]);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->isGroupAdminThemselves() && $request->user()->canGiveAccess();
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
        abort_if($user->id === $request->user()->id && $this->validatedData['can_see'], 403, __('Another group administrator has to give you this'));

        return $this->handle($user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
