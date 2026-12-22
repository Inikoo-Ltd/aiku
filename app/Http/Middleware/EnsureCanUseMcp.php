<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 25 Jul 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Mcp\Tools\RaiseAlertTool;
use App\Models\Chat\VerbaAgent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanUseMcp
{
    /**
     * Bot accounts kept on one MCP address each: the account is refused everywhere else, and everyone else is refused
     * there.
     *
     * @var array<string, string>
     */
    public const array CONFINED = [
        VerbaAgent::ROUTINE_USERNAME     => 'mcp/verba-agents',
        RaiseAlertTool::ROUTINE_USERNAME => 'mcp/alerts',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user?->can_use_mcp) {
            abort(403, 'MCP access is not enabled for this user.');
        }
        $ownAddress = $user->is_bot ? (self::CONFINED[$user->username] ?? null) : null;
        if ($ownAddress === null ? $request->is(...array_values(self::CONFINED)) : !$request->is($ownAddress)) {
            abort(403, 'This account cannot use this address.');
        }

        return $next($request);
    }
}
