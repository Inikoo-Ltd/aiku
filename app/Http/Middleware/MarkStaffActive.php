<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 19:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Api\Group\Offline\MobileOfflineDeviceHeaders;
use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;

class MarkStaffActive
{
    private const string DESKTOP_MARKS_BACKGROUND_FROM = '0.2.32';

    /**
     * What an app does by itself, whatever headers it sends: looking for a new version (Verba Desktop, every 30
     * minutes), signing in again to its live channels, saying a message arrived, and loading the pictures and files a
     * chat shows.
     */
    public const array BACKGROUND_ROUTES = [
        'grp.api.mobile.broadcasting.auth',
        'grp.api.mobile.verba.staff.conversations.delivered',
        'grp.api.mobile.verba.staff.desktop.update',
        'grp.api.mobile.verba.staff.desktop.update_file',
        'grp.api.mobile.verba.staff.messages.attachments.show',
        'grp.api.mobile.verba.staff.messages.file.show',
        'grp.api.mobile.verba.staff.slack.files.show',
    ];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $user     = $request->user();

        if ($user instanceof User && !$this->isBackgroundRequest($request) && !$request->routeIs('grp.api.mobile.logout')) {
            StaffPresence::markActive($user->id, StaffPresence::signInOf($request));
        }

        return $response;
    }

    /**
     * An open chat in the app asks for newer messages every few seconds: that is the screen, not the person.
     */
    private function isBackgroundRequest(Request $request): bool
    {
        return $request->hasHeader('X-Background-Request')
            || $request->query->has('after_id')
            || $request->routeIs(self::BACKGROUND_ROUTES)
            || $this->isOldDesktopRead($request);
    }

    /**
     * Verba Desktop before 0.2.32 refreshes its coworkers and unread counts every minute without saying it is a
     * background request, so a window left open showed its owner online all day. Only what such an app writes
     * (sending, reading, reacting) counts as the person there.
     */
    private function isOldDesktopRead(Request $request): bool
    {
        $version = (string) $request->header(MobileOfflineDeviceHeaders::APP_VERSION_HEADER);

        return $request->isMethod('GET')
            && in_array($request->header(MobileOfflineDeviceHeaders::PLATFORM_HEADER), ['windows', 'macos', 'linux'], true)
            && $version !== ''
            && version_compare($version, self::DESKTOP_MARKS_BACKGROUND_FROM, '<');
    }
}
