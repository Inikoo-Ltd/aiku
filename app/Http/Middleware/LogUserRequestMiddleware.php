<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 23 Jan 2024 15:52:49 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Chat\Staff\Presence\StaffPresence;
use App\Actions\SysAdmin\UserRequest\ProcessUserRequest;
use App\Models\SysAdmin\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class LogUserRequestMiddleware
{
    /**
     * Requests an open tab makes on its own timer or live event. They prove a tab is open, not that a person is
     * there, so they must not refresh staff-last-active.
     */
    public const BACKGROUND_ROUTES = [
        'grp.chat.staff.coworkers.index',
        'grp.chat.staff.conversations.index',
        'grp.chat.staff.people.show',
        'grp.chat.presence.track',
        'grp.chat.inbox_timings.store',
        'grp.profile.push-subscriptions.check',
        'grp.org.agent.incoming_purchase_orders.count',
        'grp.org.productions.show.queue_counts',
    ];

    /**
     * One id per browser, kept for years, so two devices sharing a login show as two ids even when
     * they are the same model on the same network. Tabs of one browser share it.
     */
    public const DEVICE_COOKIE = 'aiku_device';

    public function handle(Request $request, Closure $next)
    {
        if (!config('app.log_user_requests')) {
            return $next($request);
        }

        if (!str_starts_with($request->route()->getName(), 'grp.') || in_array($request->route()->getName(), ['grp.logout', 'grp.models.profile.ui-usage'], true)) {
            return $next($request);
        }


        $ip          = $request->ip();
        $geoLocation = [
            $request->header('CF-IPCountry') ?? 'XX',
            $request->header('CF-Region'),
            $request->header('CF-IPCity'),
            $request->header('CF-IPLongitude'),
            $request->header('CF-IPLatitude'),
        ];

        /* @var User $user */
        $user = $request->user();

        if ($user && !$this->isBackgroundRequest($request)) {
            StaffPresence::markActive($user->id, StaffPresence::signInOf($request));
        }

        if ($user) {
            rescue(fn () => $this->recordUserRequest($request, $user, $ip, $geoLocation));
        }

        return $next($request);
    }

    /**
     * A tab with no recent mouse or keyboard input sends X-Background-Request, which catches the
     * live-event reloads (tickets, clocking, AI usage) whose routes are ordinary pages. What the browser
     * asks for by itself cannot carry that header, so its own word is taken (Sec-Fetch-Mode): a picture or
     * file a page shows (no-cors) is never a person, and a page load (navigate) is one only with
     * Sec-Fetch-User, which a tab reloading itself after a deploy does not send. Safari never sends it, so
     * the tab says the person is there at their first input (MarkStaffHere).
     */
    protected function isBackgroundRequest(Request $request): bool
    {
        $fetchMode = $request->headers->get('Sec-Fetch-Mode');

        return $request->hasHeader('X-Background-Request')
            || $fetchMode === 'no-cors'
            || ($fetchMode === 'navigate' && !$request->hasHeader('Sec-Fetch-User'))
            || in_array($request->route()->getName(), self::BACKGROUND_ROUTES, true);
    }

    protected function recordUserRequest(Request $request, User $user, string $ip, array $geoLocation): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        \Sentry\traceMetrics()->count(
            'aiku.visit',
            1,
            [
                    'form_factors' => request()->header('sec-ch-ua-form-factors'),
                    'country'      => request()->header('CF-IPCountry') ?? 'XX'

                ]
        );

        ProcessUserRequest::dispatch(
            $user,
            now(),
            [
                'name'      => $request->route()->getName(),
                'arguments' => $request->route()->originalParameters(),
                'url'       => $request->path(),
            ],
            $ip,
            $request->header('User-Agent'),
            $geoLocation,
            $this->deviceId($request)
        )->delay(now()->addSeconds(5));
    }

    protected function deviceId(Request $request): string
    {
        $deviceId = $request->cookie(self::DEVICE_COOKIE);

        if (!is_string($deviceId) || !Str::isUuid($deviceId)) {
            $deviceId = (string) Str::uuid();
            Cookie::queue(self::DEVICE_COOKIE, $deviceId, 60 * 24 * 365 * 5);
        }

        return $deviceId;
    }
}
