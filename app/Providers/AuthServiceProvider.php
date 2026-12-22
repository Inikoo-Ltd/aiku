<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 02 Jul 2023 09:38:42 Malaysia Time, Sanur, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Providers;

use App\Extensions\CaseInsensitiveEloquentUserProvider;
use App\Models\CRM\WebUser;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\SysAdmin\User;
use App\Actions\SysAdmin\UI\Auth\ConfirmSecondStepWithPasskey;
use App\Actions\SysAdmin\UI\Auth\ProcessSuccessfulLogin;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Session;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Passkeys;
use Laravel\Passport\Passport;
use Laravel\Sanctum\Sanctum;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];


    public function register(): void
    {
        Passkeys::useUserModel(User::class);
        Passkeys::ignoreRoutes();
        Passkeys::authorizeLoginUsing(fn ($request, User $user) => $user->status);
        $this->app->bind(PasskeyLoginResponse::class, ProcessSuccessfulLogin::class);
        $this->app->bind(PasskeyConfirmationResponse::class, ConfirmSecondStepWithPasskey::class);
    }

    public function boot(): void
    {
        $this->registerPolicies();

        Event::listen(PasskeyRegistered::class, fn () => request()->hasSession() && ConfirmSecondStepWithPasskey::markPassed(request()));
        Event::listen(PasskeyDeleted::class, fn () => request()->hasSession() && request()->session()->forget(ConfirmSecondStepWithPasskey::STATE));

        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && ($token->abilities !== ['seo-read'] || request()->routeIs('grp.api.seo.*'))
        );

        Passport::authorizationView(function ($parameters) {
            return view('mcp.authorize', $parameters);
        });

        Auth::provider('case-insensitive-eloquent', function ($app, array $config) {
            return (new CaseInsensitiveEloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(fn ($query) => $query->where('status', true));
        });

        Auth::viaRequest('websockets-auth', function () {
            $id = Session::get('login_web_'.sha1('Illuminate\Auth\SessionGuard'));
            if ($id !== null) {
                return User::find($id);
            }

            $id = Session::get('login_retina_'.sha1('Illuminate\Auth\SessionGuard'));

            if ($id !== null) {
                return WebUser::where('status', true)->find($id);
            }

            $id = Session::get('login_pupil_'.sha1('Illuminate\Auth\SessionGuard'));
            if ($id !== null) {
                return ShopifyUser::find($id);
            }

            return null;
        });
    }
}
