<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;

class MarkStaffActive
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $user     = $request->user();

        if ($user instanceof User && !$this->isBackgroundRequest($request)) {
            StaffPresence::markActive($user->id);
        }

        return $response;
    }

    /**
     * An open chat in the app asks for newer messages every few seconds: that is the screen, not the person.
     */
    private function isBackgroundRequest(Request $request): bool
    {
        return $request->hasHeader('X-Background-Request') || $request->has('after_id');
    }
}
