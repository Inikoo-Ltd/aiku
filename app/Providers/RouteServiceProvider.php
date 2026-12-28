<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Tue, 20 Sept 2022 12:26:11 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

namespace App\Providers;

use App\Actions\CRM\ShoppingAssistant\StoreShoppingAssistantRefusal;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use App\Actions\Helpers\Images\RedirectImageShortUrl;
use App\Actions\Helpers\Images\ServeWebsiteShortImage;
use App\Actions\UI\Grp\ShowGrpRoutesScript;
use App\Actions\Web\StaticWebsite\UI\ShowStaticWebsitePreviewAsset;
use App\Models\HumanResources\Leave;

class RouteServiceProvider extends ServiceProvider
{
    public const string HOME = '/dashboard';

    public function boot(): void
    {
        Route::bind('leave', function ($value) {
            return Leave::findOrFail($value);
        });

        $this->configureRateLimiting();

        /*
         * With a route cache the framework loads the routes from it, so registering them here first is work thrown
         * away. That is a deployed server (route:cache), and the tests, which register the routes once per process and
         * reuse them (WithCachedRoutes). route:cache itself starts a fresh application without the cache.
         */
        if ($this->app->routesAreCached()) {
            return;
        }

        $webHooksDomain = app()->environment('local') && config('app.sandbox.local_webhooks_url') ?
            config('app.sandbox.local_webhooks_url') : config('app.domain');

        Route::middleware('pupil')
            ->domain('pupil.'.config('app.domain'))
            ->name('pupil.')
            ->group(base_path('routes/pupil/pupil_app.php'));

        Route::domain('app.'.config('app.domain'))
            ->get('grp-routes.js', ShowGrpRoutesScript::class)
            ->name('grp.routes_script');

        Route::domain('app.'.config('app.domain'))
            ->get('static-website-preview/{staticWebsite}/_assets/{asset}', ShowStaticWebsitePreviewAsset::class)
            ->where('asset', '[A-Za-z0-9._-]+')
            ->name('static_website_preview_asset');

        Route::middleware('grp')
            ->domain('app.'.config('app.domain'))
            ->name('grp.')
            ->group(base_path('routes/grp/web/two_factor.php'));

        Route::middleware(['grp'])
            ->domain('app.'.config('app.domain'))
            ->name('grp.kiosk.')
            ->group(base_path('routes/grp/web/kiosk.php'));

        Route::middleware(['grp'])
            ->domain('app.'.config('app.domain'))
            ->name('grp.')
            ->group(base_path('routes/grp/web/app.php'));

        Route::middleware('webhooks')
            ->domain(config('app.domain'))
            ->domain($webHooksDomain)
            ->prefix('webhooks')
            ->group(base_path('routes/grp/webhooks/webhooks.php'));

        Route::middleware('devops')
            ->domain(config('app.domain'))
            ->domain($webHooksDomain)
            ->prefix('devops')
            ->group(base_path('routes/grp/devops.php'));

        Route::middleware('aiku-public')
            ->domain(config('app.domain'))
            ->prefix('wix')
            ->name('wix.')
            ->group(base_path('routes/grp/wix.php'));

        Route::middleware('aiku-public')
            ->domain(config('app.domain'))
            ->name('aiku-public.')
            ->group(base_path('routes/aiku-public/web/root.php'));

        Route::middleware('retina')
            ->prefix('app')
            ->name('retina.')
            ->group(base_path('routes/retina/web/app.php'));

        Route::middleware('retina-api')
            ->prefix('app/re-api')
            ->name('retina.api.')
            ->group(base_path('routes/api/retina/retina_api.php'));

        Route::middleware('grp-api')
        ->prefix('app/api')
        ->name('grp.api.')
        ->group(base_path('routes/api/grp/grp_api.php'));

        Route::domain(config('app.domain'))
            ->get('i/{code}', RedirectImageShortUrl::class)
            ->where('code', '[0-9A-Za-z]+(\.[a-z0-9]{2,4})?')
            ->name('image_short_url');

        Route::get('i/{id}/{signature}/{optionsAndExtension?}', ServeWebsiteShortImage::class)
            ->where(['id' => '[0-9a-z]+', 'signature' => '[A-Za-z0-9_-]{8}(\.[a-z0-9]{2,4})?', 'optionsAndExtension' => '(rs:[0-9a-z:]*|[0-9]*x[0-9]*)(\.[a-z0-9]{2,4})?'])
            ->name('website_short_image');

        Route::get('i/{id}/{signature}/{optionsAndExtension}/{fileName}', ServeWebsiteShortImage::class)
            ->where(['id' => '[0-9a-z]+', 'signature' => '[A-Za-z0-9_-]{8}', 'optionsAndExtension' => 'o|rs:[0-9a-z:]*|[0-9]*x[0-9]*', 'fileName' => '[a-z0-9]+(-[a-z0-9]+)*\.[a-z0-9]{2,4}'])
            ->name('website_named_image');

        Route::middleware('analytics')
            ->name('analytics.')
            ->group(base_path('routes/analytics/analytics.php'));

        foreach ([config('app.domain'), 'app.'.config('app.domain'), 'pupil.'.config('app.domain')] as $aikuDomain) {
            Route::domain($aikuDomain)->get('favicon.ico', function () {
                return response()->file(public_path('favicon.png'));
            });
        }

        Route::middleware('iris')
            ->name('iris.')
            ->group(base_path('routes/iris/root.php'));
    }

    private static function meetingCode(Request $request): string
    {
        $meeting = $request->route('staffMeeting');

        return is_object($meeting) ? (string) $meeting->code : (string) $meeting;
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('retina-api', function (Request $request) {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(120)->by($token instanceof PersonalAccessToken ? 'token:'.$token->id : 'ip:'.$request->ip());
        });

        RateLimiter::for('chat-ai-account-usage', function (Request $request) {
            return Limit::perMinute(30)->by('chat-ai-account-usage:'.$request->user()?->id);
        });

        RateLimiter::for('staff-meeting', function (Request $request) {
            return [
                Limit::perMinute(60)->by('staff-meeting-ip:'.$request->ip()),
                Limit::perMinute(240)->by('staff-meeting-code:'.self::meetingCode($request)),
            ];
        });

        RateLimiter::for('staff-meeting-knock', function (Request $request) {
            return [
                Limit::perMinutes(10, 5)->by('staff-meeting-knock-ip:'.$request->ip()),
                Limit::perMinutes(10, 30)->by('staff-meeting-knock-code:'.self::meetingCode($request)),
            ];
        });

        RateLimiter::for('staff-meeting-guest', function (Request $request) {
            return [
                Limit::perMinute(60)->by('staff-meeting-guest:'.$request->route('guest')),
                Limit::perMinute(600)->by('staff-meeting-guest-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('staff-meeting-token', function (Request $request) {
            return Limit::perMinute(10)->by('staff-meeting-token:'.$request->ip().':'.$request->route('guest'));
        });

        RateLimiter::for('supplier-share', function (Request $request) {
            return Limit::perMinute(60)->by('supplier-share:'.$request->ip());
        });

        RateLimiter::for('supplier-share-code', function (Request $request) {
            return [
                Limit::perMinutes(10, 3)->by('supplier-share-code:'.$request->route('token')),
                Limit::perMinutes(10, 10)->by('supplier-share-code-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-portal-link', function (Request $request) {
            return [
                Limit::perMinutes(60, 3)->by('supplier-portal-link:'.$request->ip().':'.mb_strtolower((string) $request->input('email'))),
                Limit::perMinutes(10, 10)->by('supplier-portal-link-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-portal-submit', function (Request $request) {
            return [
                Limit::perHour(30)->by('supplier-portal-submit:'.$request->route('token')),
                Limit::perHour(60)->by('supplier-portal-submit-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-portal-preview', function (Request $request) {
            return [
                Limit::perHour(60)->by('supplier-portal-preview:'.$request->route('token')),
                Limit::perHour(120)->by('supplier-portal-preview-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-portal-batch', function (Request $request) {
            return [
                Limit::perHour(60)->by('supplier-portal-batch:'.$request->route('token')),
                Limit::perHour(120)->by('supplier-portal-batch-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-portal-labels', function (Request $request) {
            return [
                Limit::perMinute(5)->by('supplier-portal-labels:'.$request->route('token')),
                Limit::perMinute(10)->by('supplier-portal-labels-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('supplier-share-verify', function (Request $request) {
            return Limit::perMinutes(10, 10)->by('supplier-share-verify:'.$request->ip());
        });

        RateLimiter::for('mobile-login', function (Request $request) {
            $username = $request->input('username');

            return Limit::perMinute(6)->by('mobile-login:'.$request->ip().':'.(is_string($username) ? mb_strtolower(trim($username)) : ''));
        });

        RateLimiter::for('mobile-password-change', function (Request $request) {
            return Limit::perMinute(6)->by('mobile-password-change:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('mobile-password-reset', function (Request $request) {
            $login = $request->input('login');

            return Limit::perMinute(6)->by('mobile-password-reset:'.$request->route()?->getName().':'.$request->ip().':'.(is_string($login) ? mb_strtolower(trim($login)) : ''));
        });

        RateLimiter::for('kiosk', function (Request $request) {
            return Limit::perMinute(600)->by($request->ip());
        });

        /*
         * The kiosk submit endpoints are unauthenticated and match a 6 character employee pin,
         * so they are brute forceable by anyone holding a kiosk link. Limited per kiosk token as
         * well as per ip, since a whole workplace shares one tablet behind a single ip.
         */
        RateLimiter::for('kiosk-submit', function (Request $request) {
            return [
                Limit::perMinute(20)->by('kiosk-token:'.$request->route('kioskToken')),
                Limit::perMinute(20)->by('kiosk-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('iris-search', function (Request $request) {
            return Limit::perMinute(6000)->by($request->ip());
        });

        /*
         * Opening a chat or leaving an out of hours message needs no login, and each one lands in
         * an agent's queue. A vulnerability scanner posted about six thousand offline messages from
         * one address in an hour, filling the Slovak inbox with 318 conversations saying "e" (HELP-3467).
         */
        RateLimiter::for('chat-guest', function (Request $request) {
            return [
                Limit::perMinute(10)->by('chat-guest-minute:'.$request->ip()),
                Limit::perHour(40)->by('chat-guest-hour:'.$request->ip()),
            ];
        });

        /*
         * Every accepted reset request mails the customer, and the reply tells whether the email has
         * an account, so unlimited calls flood a customer's inbox and let anyone sweep a list of
         * emails against a shop (PRE-24). Login keeps its own per-email throttle in RetinaLogin.
         */
        RateLimiter::for('retina-reset-password', function (Request $request) {
            return [
                Limit::perHour(5)->by('retina-reset-password:'.$request->getHost().':'.mb_strtolower(trim((string) $request->input('email')))),
                Limit::perHour(20)->by('retina-reset-password-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('retina-register', function (Request $request) {
            return Limit::perHour(20)->by('retina-register:'.$request->ip());
        });

        RateLimiter::for('web-vitals', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('cookie-consent', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        /*
         * A catalogue feed reads every image of a category and zips it, so one request is worth
         * thousands of ordinary ones. An unauthenticated scraper walked 84 categories on a loop and
         * took boro's disk to 100%; the limit stands even behind the login, since the volume that
         * hurt was never about who was asking.
         */
        RateLimiter::for('iris-appointment-booking', function (Request $request) {
            return [
                Limit::perMinute(5)->by($request->ip()),
                Limit::perDay(30)->by($request->ip()),
            ];
        });

        /*
         * Every call spends AI credit. Set well above the 60 day peak per user (translate 25 a
         * minute and 226 an hour, image reading 4 and 13), so only a runaway loop or script hits it.
         */
        RateLimiter::for('grp-ai-translate', function (Request $request) {
            return [
                Limit::perMinute(60)->by('grp-ai-translate-minute:'.$request->user()?->id),
                Limit::perHour(600)->by('grp-ai-translate-hour:'.$request->user()?->id),
            ];
        });

        RateLimiter::for('grp-ai-vision', function (Request $request) {
            return [
                Limit::perMinute(20)->by('grp-ai-vision-minute:'.$request->user()?->id),
                Limit::perHour(100)->by('grp-ai-vision-hour:'.$request->user()?->id),
            ];
        });

        /*
         * Every storefront assistant question spends AI credit. Keyed on the customer, so web users
         * of one customer share a bucket; without a user the key is the IP, never one shared guest bucket.
         * A refused question is logged after the response and the usual 429 is thrown unchanged.
         */
        RateLimiter::for('shopping-assistant', function (Request $request) {
            $customerId = $request->user('retina')?->customer_id;
            $key        = $customerId ?? 'ip:'.$request->ip();
            $refused    = function (Request $request, array $headers) use ($customerId) {
                StoreShoppingAssistantRefusal::afterResponse($request->input('website'), $customerId, StoreShoppingAssistantRefusal::RATE_LIMIT, $request->input('message'));

                throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
            };

            return [
                Limit::perMinute(6)->by('shopping-assistant-minute:'.$key)->response($refused),
                Limit::perHour(40)->by('shopping-assistant-hour:'.$key)->response($refused),
                Limit::perDay(120)->by('shopping-assistant-day:'.$key)->response($refused),
            ];
        });

        RateLimiter::for('iris-feeds', function (Request $request) {
            return [
                Limit::perMinute(3)->by($request->user()?->id ?: $request->ip()),
                Limit::perDay(200)->by($request->user()?->id ?: $request->ip()),
            ];
        });
    }
}
