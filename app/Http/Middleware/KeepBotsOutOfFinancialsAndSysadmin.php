<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The developer bots (users.is_bot) keep their access in MCP, the API and commands, where they fix things. Signed in
 * to the screens they get no financials and no sysadmin, and change nobody's access: only this request is
 * restricted, so it never reaches what they do elsewhere.
 */
class KeepBotsOutOfFinancialsAndSysadmin
{
    public const array CLOSED_SECTIONS = [
        'grp.financials.',
        'grp.org.accounting.',
        'grp.overview.accounting.',
        'grp.org.overview.invoices.',
        'grp.org.overview.refunds.',
        'grp.sysadmin.',
        'grp.models.user.',
        'grp.models.guest.',
        'grp.models.job_position.',
        'grp.models.agent.system_user.',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_bot) {
            abort_if(Str::startsWith((string) $request->route()?->getName(), self::CLOSED_SECTIONS), 403);
            $user->keepOutOfFinancialsAndSysadmin();
        }

        return $next($request);
    }
}
