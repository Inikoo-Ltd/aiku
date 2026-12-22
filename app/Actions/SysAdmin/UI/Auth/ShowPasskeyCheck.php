<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\SysAdmin\UI\Auth;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class ShowPasskeyCheck
{
    use AsController;

    public function handle(ActionRequest $request): Response|RedirectResponse
    {
        $request->session()->forget(ConfirmSecondStepWithPasskey::STATE);
        if (!ConfirmSecondStepWithPasskey::mustConfirm($request, $request->user())) {
            return redirect()->route('grp.dashboard.show');
        }

        return Inertia::render('SysAdmin/LoginPasskey');
    }
}
