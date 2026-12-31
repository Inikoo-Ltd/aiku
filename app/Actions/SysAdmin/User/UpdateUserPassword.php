<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 16 Oct 2023 15:27:31 Malaysia Time, Office, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\User;

use App\Actions\Api\Group\Auth\RevokeMobileTokens;
use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Models\SysAdmin\User;
use App\Rules\StaffPassword;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Lorisleiva\Actions\ActionRequest;

class UpdateUserPassword extends OrgAction
{
    use WithActionUpdate;

    private ?User $user = null;

    public function handle(User $user, array $modelData): User
    {
        data_set($modelData, 'reset_password', false);

        $user = $this->update($user, $modelData, 'settings');
        RevokeMobileTokens::afterPasswordChange($user);

        return $user;
    }


    public function rules(): array
    {
        return [
            'password' => [
                'required',
                new StaffPassword($this->user, app()->isLocal() || app()->environment('testing'))
            ],
        ];
    }


    public function asController(ActionRequest $request): User
    {
        $this->user = $request->user();
        $this->initialisationFromGroup($request->user()->group, $request);

        return $this->handle($request->user(), $this->validatedData);
    }

    public function action(User $user, $objectData): User
    {
        $this->asAction = true;
        $this->user     = $user;
        $this->initialisationFromGroup($user->group, $objectData);

        return $this->handle($user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        Session::put('reloadLayout', '1');

        return Redirect::route('grp.dashboard.show');
    }

    public string $commandSignature = 'user:password {slug : User slug} {password : New password}';

    public function asCommand(Command $command): int
    {
        try {
            /** @var User $user */
            $user = User::where('slug', $command->argument('slug'))->firstOrFail();
        } catch (Exception) {
            $command->error('User not found');

            return 1;
        }

        $this->action(
            $user,
            ['password' => $command->argument('password')]
        );

        $command->info('Password updated');


        return 0;
    }

}
