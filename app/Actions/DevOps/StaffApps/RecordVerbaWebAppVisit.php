<?php

/*
 * Author: Raul Perusquia
 * Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\DevOps\StaffApps;

use Illuminate\Http\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A window of the Verba web app installed from Chrome before Verba Desktop says it is open, so Devops > Apps counts who
 * still uses it beside the desktop app.
 */
class RecordVerbaWebAppVisit
{
    use AsAction;

    public function asController(ActionRequest $request): Response
    {
        RecordStaffAppDevice::fromRequest($request, platform: 'web_app');

        return response()->noContent();
    }
}
