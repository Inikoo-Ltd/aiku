<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Models\Chat\VerbaAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanUseMcp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user?->can_use_mcp) {
            abort(403, 'MCP access is not enabled for this user.');
        }
        if (($user->is_bot && $user->username === VerbaAgent::ROUTINE_USERNAME) !== $request->is('mcp/verba-agents')) {
            abort(403, 'This account cannot use this address.');
        }

        return $next($request);
    }
}
