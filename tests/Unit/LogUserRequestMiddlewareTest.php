<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 28 Aug 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Http\Middleware\LogUserRequestMiddleware;
use App\Models\SysAdmin\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Routing\Route;

function logUserRequestMiddlewareRequest(string $routeName = 'grp.org.accounting.refunds.show'): Request
{
    $request = Request::create('/org/sk/accounting/refunds/eu1r', 'GET');
    $request->setRouteResolver(fn () => tap(
        new Route(['GET'], '/org/{organisation}/accounting/refunds/{refund}', []),
        fn (Route $route) => $route->name($routeName)->bind($request)
    ));
    $request->setUserResolver(fn () => new User(['id' => 1]));

    return $request;
}

test('request survives when queueing the user request log throws', function () {
    config()->set('app.log_user_requests', true);

    $middleware = new class () extends LogUserRequestMiddleware {
        protected function recordUserRequest(Request $request, User $user, string $ip, array $geoLocation): void
        {
            throw new RuntimeException('BUSY Redis is busy running a script.');
        }
    };

    $response = $middleware->handle(logUserRequestMiddlewareRequest(), fn () => response('ok'));

    expect($response->getContent())->toBe('ok');
});

test('only requests a person makes count as staff activity, not the polls of an open tab', function (string $routeName, bool $countsAsActivity) {
    config()->set('app.log_user_requests', true);
    Cache::forget('staff-last-active:1');

    $middleware = new class () extends LogUserRequestMiddleware {
        protected function recordUserRequest(Request $request, User $user, string $ip, array $geoLocation): void
        {
        }
    };

    $middleware->handle(logUserRequestMiddlewareRequest($routeName), fn () => response('ok'));

    expect(Cache::has('staff-last-active:1'))->toBe($countsAsActivity);
})->with([
    ['grp.org.accounting.refunds.show', true],
    ['grp.chat.staff.coworkers.index', false],
    ['grp.chat.staff.conversations.index', false],
    ['grp.chat.presence.track', false],
    ['grp.chat.inbox_timings.store', false],
    ['grp.org.agent.incoming_purchase_orders.count', false],
    ['grp.org.productions.show.queue_counts', false],
]);

test('a request from a tab with no recent mouse or keyboard input is not staff activity', function () {
    config()->set('app.log_user_requests', true);
    Cache::forget('staff-last-active:1');

    $middleware = new class () extends LogUserRequestMiddleware {
        protected function recordUserRequest(Request $request, User $user, string $ip, array $geoLocation): void
        {
        }
    };

    $request = logUserRequestMiddlewareRequest('grp.tickets.index');
    $request->headers->set('X-Background-Request', '1');

    $middleware->handle($request, fn () => response('ok'));

    expect(Cache::has('staff-last-active:1'))->toBeFalse();
});

test('what the browser asks for by itself counts as staff activity only when a person started it', function (array $headers, bool $countsAsActivity) {
    config()->set('app.log_user_requests', true);
    Cache::forget('staff-last-active:1');

    $middleware = new class () extends LogUserRequestMiddleware {
        protected function recordUserRequest(Request $request, User $user, string $ip, array $geoLocation): void
        {
        }
    };

    $request = logUserRequestMiddlewareRequest('grp.org.dashboard.show');
    $request->headers->add($headers);

    $middleware->handle($request, fn () => response('ok'));

    expect(Cache::has('staff-last-active:1'))->toBe($countsAsActivity);
})->with([
    'a tab reloading itself, and any page load in Safari' => [['Sec-Fetch-Mode' => 'navigate'], false],
    'a person opening the page'                           => [['Sec-Fetch-Mode' => 'navigate', 'Sec-Fetch-User' => '?1'], true],
    'a picture the page shows'                            => [['Sec-Fetch-Mode' => 'no-cors', 'Sec-Fetch-Dest' => 'image'], false],
    'a request made by the page'                          => [['Sec-Fetch-Mode' => 'cors'], true],
    'a browser that says nothing'                         => [[], true],
]);

test('a browser gets one device id cookie and keeps it, so two devices on one login show apart', function () {
    $middleware = new class () extends LogUserRequestMiddleware {
        public function deviceIdOf(Request $request): string
        {
            return $this->deviceId($request);
        }
    };

    $firstRequest = logUserRequestMiddlewareRequest();
    $deviceId     = $middleware->deviceIdOf($firstRequest);

    expect(Str::isUuid($deviceId))->toBeTrue()
        ->and(Cookie::queued(LogUserRequestMiddleware::DEVICE_COOKIE)?->getValue())->toBe($deviceId);

    Cookie::unqueue(LogUserRequestMiddleware::DEVICE_COOKIE);

    $laterRequest = logUserRequestMiddlewareRequest();
    $laterRequest->cookies->set(LogUserRequestMiddleware::DEVICE_COOKIE, $deviceId);

    expect($middleware->deviceIdOf($laterRequest))->toBe($deviceId)
        ->and(Cookie::queued(LogUserRequestMiddleware::DEVICE_COOKIE))->toBeNull()
        ->and($middleware->deviceIdOf(logUserRequestMiddlewareRequest()))->not->toBe($deviceId);
});

test('an old Verba Desktop left open is not staff activity, but what it writes is', function (string $method, string $version, bool $countsAsActivity) {
    Cache::forget('staff-last-active:1');

    $request = Request::create('/api/mobile/staff-chat/coworkers', $method);
    $request->setUserResolver(fn () => new User(['id' => 1]));
    $request->headers->set('X-Aiku-Platform', 'windows');
    $request->headers->set('X-Aiku-App-Version', $version);

    (new \App\Http\Middleware\MarkStaffActive())->handle($request, fn () => response('ok'));

    expect(Cache::has('staff-last-active:1'))->toBe($countsAsActivity);
})->with([
    ['GET', '0.2.27', false],
    ['POST', '0.2.27', true],
    ['GET', '0.2.32', true],
]);

test('what a Verba app does by itself is not staff activity, and opening a chat is', function (string $method, string $routeName, bool $countsAsActivity) {
    Cache::forget('staff-last-active:1');

    expect(app('router')->getRoutes()->getByName($routeName))->not->toBeNull();

    $request = Request::create('/app/api/mobile', $method);
    $request->setUserResolver(fn () => new User(['id' => 1]));
    $request->setRouteResolver(fn () => (new Route([$method], '/app/api/mobile', []))->name($routeName));

    (new \App\Http\Middleware\MarkStaffActive())->handle($request, fn () => response('ok'));

    expect(Cache::has('staff-last-active:1'))->toBe($countsAsActivity);
})->with([
    ['POST', 'grp.api.mobile.broadcasting.auth', false],
    ['POST', 'grp.api.mobile.verba.staff.conversations.delivered', false],
    ['GET', 'grp.api.mobile.verba.staff.desktop.update', false],
    ['GET', 'grp.api.mobile.verba.staff.desktop.update_file', false],
    ['GET', 'grp.api.mobile.verba.staff.messages.attachments.show', false],
    ['GET', 'grp.api.mobile.verba.staff.messages.file.show', false],
    ['GET', 'grp.api.mobile.verba.staff.slack.files.show', false],
    ['GET', 'grp.api.mobile.verba.staff.conversations.messages.index', true],
]);
