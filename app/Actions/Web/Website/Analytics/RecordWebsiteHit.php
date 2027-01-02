<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 10 May 2026 20:46:17 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Website\Analytics;

use App\Actions\Retina\SysAdmin\ProcessRetinaWebUserRequest;
use App\Actions\Web\WebsiteVisitor\ProcessWebsiteVisitorTracking;
use App\Models\CRM\WebUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class RecordWebsiteHit
{
    use AsAction;

    public const string VISITOR_COOKIE = 'aiku_vid';

    public const int VISITOR_COOKIE_MINUTES = 60 * 24 * 120;

    public function asController(ActionRequest $request): void
    {
        $website = request()->website;

        if (!$request->input('analytics_app')) {
            return;
        }

        $webUser = $request->user('retina');

        if (config('iris.analytics.live_visitors')) {
            TrackWebsiteVisitorActivity::dispatch(
                $website,
                $request->session()->getId(),
                [
                    'user_agent'  => $this->textHeader($request, 'User-Agent'),
                    'referer'     => $this->textHeader($request, 'referer'),
                    'page'        => $request->input('analytics_webpage'),
                    'page_title'  => $request->input('analytics_page_title'),
                    'country'     => $request->header('CF-IPCountry') ?? 'XX',
                    'city'        => $this->textHeader($request, 'CF-IPCity'),
                    'region'      => $this->textHeader($request, 'CF-Region'),
                    'webpage_id'  => $request->input('webpage_id'),
                    'web_user_id' => $webUser instanceof WebUser ? $webUser->id : null,
                ]
            );
        }

        $geoLocation = [
            $request->header('CF-IPCountry') ?? 'XX',
            $this->textHeader($request, 'CF-Region'),
            $this->textHeader($request, 'CF-IPCity'),
            $request->header('CF-IPLongitude'),
            $request->header('CF-IPLatitude'),
        ];

        if ($this->shouldTrackVisitor($request)) {
            $visitorUuid = $this->rememberVisitor($request);

            ProcessWebsiteVisitorTracking::dispatch(
                sessionId: $request->session()->getId(),
                website: $request->input('website'),
                webUser: $request->user('retina'),
                userAgent: $this->textHeader($request, 'User-Agent'),
                ip: request()->ip(),
                currentUrl: $this->textHeader($request, 'referer'),
                referrer: $request->input('original_referer'),
                geoLocation: $geoLocation,
                visitorUuid: $visitorUuid,
                abTest: is_array($request->input('ab_test')) ? $request->input('ab_test') : null
            )->delay(now()->addSeconds(5));
        }

        if ($this->shouldLogWebUserRequest($request)) {
            ProcessRetinaWebUserRequest::dispatch(
                $request->user(),
                now(),
                $request->input('webpage_id'),
                [
                    'name'      => $request->input('original_route'),
                    'arguments' => $request->input('original_params'),
                    'url'       => $this->textHeader($request, 'referer'),
                ],
                $request->ip(),
                $this->textHeader($request, 'User-Agent'),
                $geoLocation
            )->delay(now()->addSeconds(5));
        }
    }

    /**
     * Bytes that are not UTF-8 are replaced: a queue payload cannot carry them, so the hit would fail instead of being queued.
     */
    private function textHeader(Request $request, string $name): ?string
    {
        $value = $request->header($name);

        return $value === null ? null : mb_scrub($value, 'UTF-8');
    }

    /**
     * Gives the browser an id that outlives its IP address, and keeps it for as long as the traffic
     * source cookie is kept. Queued on every tracked hit so the cookie is renewed while the visitor
     * is active.
     */
    protected function rememberVisitor(Request $request): string
    {
        $visitorUuid = (string) $request->cookie(self::VISITOR_COOKIE);

        if (! Str::isUuid($visitorUuid)) {
            $visitorUuid = (string) Str::uuid();
        }

        Cookie::queue(self::VISITOR_COOKIE, $visitorUuid, self::VISITOR_COOKIE_MINUTES, null, null, null, true, false, 'lax');

        return $visitorUuid;
    }

    protected function shouldTrackVisitor(Request $request): bool
    {
        if (!config('iris.analytics.web_visits')) {
            return false;
        }

        if (!$request->input('website')) {
            return false;
        }

        $country = $request->header('CF-IPCountry');
        if (!$country || $country === 'XX' || $country === 'T1') {
            return false;
        }

        if ($request->header('referer') == null) {
            return false;
        }


        return true;
    }

    protected function shouldLogWebUserRequest(Request $request): bool
    {
        if (!$request->user()) {
            return false;
        }

        if (!config('iris.analytics.web_users')) {
            return false;
        }

        $webUser = $request->user();

        if (!($webUser instanceof WebUser)) {
            return false;
        }

        if (app()->runningUnitTests()) {
            return false;
        }

        return true;
    }
}
