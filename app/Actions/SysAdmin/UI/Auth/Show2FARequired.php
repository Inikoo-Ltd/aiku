<?php

/*
 * author Louis Perez
 * created on 20-01-2026-14h-10m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\SysAdmin\UI\Auth;

use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\Concerns\AsController;

class Show2FARequired
{
    use AsController;

    public function handle(): Response|RedirectResponse
    {

        $user = request()->user();
        request()->session()->forget(ConfirmSecondStepWithPasskey::STATE);

        if (!$user?->mustHaveSecondStep() || $user->hasSecondStep()) {
            return redirect()->route('grp.dashboard.show');
        }
        return Inertia::render('SysAdmin/Requires2FA', []);
    }

}
