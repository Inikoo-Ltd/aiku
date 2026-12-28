<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Presence;

use Illuminate\Http\Response;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * What a tab sends at the first mouse, touch or keyboard input after it loads, and again every 5 minutes while there is
 * input, so somebody reading one long page stays online. A page load is not always counted as
 * the person being there (a tab reloads itself after a deploy, and Safari never says who started a load), so this is
 * how somebody at a freshly opened page is seen. The request is the mark: LogUserRequestMiddleware writes it, and
 * this route must never join its BACKGROUND_ROUTES.
 */
class MarkStaffHere
{
    use AsAction;

    public function asController(): Response
    {
        return response()->noContent();
    }
}
