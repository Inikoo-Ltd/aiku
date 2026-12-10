<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Chat\Staff\Slack\Write\SlackWriteAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After SlackWriteAccess::OPS_DEADLINE someone who has not connected Slack to Verba cannot use V·Ops at all
 * (Raul, 10 Dec 2026, INI-635): no task changes, no row buttons, no new tasks. It checks the person acting, never the
 * assignee, so others keep working on their tasks.
 */
class RefuseOpsClosedStaffTaskWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->isMethodSafe() && $request->user() && SlackWriteAccess::opsClosedFor($request->user())) {
            abort(403, __('Connect your Slack to Verba to use V·Ops'));
        }

        return $next($request);
    }
}
