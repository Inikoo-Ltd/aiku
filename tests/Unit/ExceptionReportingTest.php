<?php

use App\Exceptions\Handler;
use App\Exceptions\IrisWebsiteNotFound;
use App\Models\CRM\WebUser;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;

test('an unknown storefront domain is answered with a 404 and not reported', function () {
    expect(app(ExceptionHandler::class)->shouldReport(IrisWebsiteNotFound::make()))->toBeFalse()
        ->and(app(ExceptionHandler::class)->shouldReport(new RuntimeException('real')))->toBeTrue();
});

test('the error page only takes a staff user or a web user as its user', function (?string $userClass, bool $isPassedOn) {
    $user    = $userClass ? new $userClass() : null;
    $request = Request::create('/');
    $request->setUserResolver(fn () => $user);

    $errorPageUser = (new ReflectionMethod(Handler::class, 'errorPageUser'))->invoke(app(Handler::class), $request);

    expect($errorPageUser)->toBe($isPassedOn ? $user : null);
})->with([
    'staff user'   => [User::class, true],
    'web user'     => [WebUser::class, true],
    'shopify user' => [ShopifyUser::class, false],
    'guest'        => [null, false],
]);
