<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User;

use App\Actions\OrgAction;
use App\Actions\SysAdmin\CleanUserCaches;
use App\Actions\UI\Grp\BreakUserUiProps;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\Chat\StaffHelpGrant;
use App\Models\SysAdmin\Permission;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Who gives access: privileged job positions, the AI assistant switches, sensitive information, and the sign-in of
 * privileged people. Given person by person, only by somebody who already is an access administrator and never to
 * themselves: no role or job position carries it. The first ones, and a new one when none is left, are named on the
 * server with user:access-administrator.
 */
class UpdateUserAccessAdministrator extends OrgAction
{
    public string $commandSignature = 'user:access-administrator {username} {--remove : take it away instead of giving it}';

    public string $commandDescription = 'Give a person the right to give access (or take it away with --remove)';

    /**
     * @param  array{gives_access: bool}  $modelData
     */
    public function handle(User $user, array $modelData): User
    {
        StaffHelpGrant::refuseLastingChange([$user]);

        $givesAccess = (bool) $modelData['gives_access'];
        setPermissionsTeamId($user->group_id);
        $permission = Permission::where('name', GroupPermissionsEnum::ACCESS_ADMINISTRATOR->value)->first() ?? Permission::create([
            'name'       => GroupPermissionsEnum::ACCESS_ADMINISTRATOR->value,
            'scope_type' => 'Group',
            'scope_id'   => $user->group_id,
            'guard_name' => 'web',
        ]);

        if ($givesAccess === $user->permissions()->where('permissions.id', $permission->id)->exists()) {
            return $user;
        }

        DB::transaction(function () use ($user, $permission, $givesAccess) {
            $givesAccess ? $user->givePermissionTo($permission) : $user->revokePermissionTo($permission);

            $user->auditEvent     = 'access_administrator';
            $user->isCustomEvent  = true;
            $user->auditCustomOld = ['access_administrator' => !$givesAccess];
            $user->auditCustomNew = ['access_administrator' => $givesAccess];
            Event::dispatch(new AuditCustom($user));
        });

        CleanUserCaches::run($user);
        BreakUserUiProps::run($user);

        return $user;
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->canGiveAccess();
    }

    public function rules(): array
    {
        return [
            'gives_access' => ['required', 'boolean'],
        ];
    }

    public function asController(User $user, ActionRequest $request): User
    {
        abort_unless($user->group_id === $request->user()->group_id, 404);
        $this->initialisationFromGroup($user->group, $request);
        abort_if($user->id === $request->user()->id, 403, __('Nobody changes their own access: ask an access administrator'));
        abort_if($user->is_bot && $this->validatedData['gives_access'], 403);

        return $this->handle($user, $this->validatedData);
    }

    public function asCommand(Command $command): int
    {
        $user = User::where('username', $command->argument('username'))->firstOrFail();
        $this->handle($user, ['gives_access' => !$command->option('remove')]);
        $command->info($user->username.($user->refresh()->canGiveAccess() ? ' gives access' : ' does not give access'));

        return 0;
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
