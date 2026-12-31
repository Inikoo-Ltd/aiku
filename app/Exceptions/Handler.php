<?php

namespace App\Exceptions;

use App\Actions\Api\Group\Auth\EndedMobileSignIn;
use App\Actions\Helpers\MessageForPeople;
use App\Actions\Retina\UI\GetRetinaFirstLoadProps;
use App\Actions\SysAdmin\User\UI\GetLoggedUser;
use App\Actions\UI\Grp\GetFirstLoadProps;
use App\Http\Middleware\SetMobileApiLocale;
use App\Models\CRM\WebUser;
use App\Models\SysAdmin\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tighten\Ziggy\Ziggy;
use Inertia\Inertia;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        IrisWebsiteNotFound::class,
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'api_key',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            if (app()->bound('sentry')) {
                $eventId = app('sentry')->captureException($e);
                if ($eventId !== null && app()->bound('request')) {
                    request()->attributes->set('sentry_event_id', (string) $eventId);
                }
            }
        });
    }

    protected function unauthenticated($request, AuthenticationException $exception): \Symfony\Component\HttpFoundation\Response
    {
        if ($request->routeIs('grp.api.mobile.*') && $reason = EndedMobileSignIn::reasonFor($request->bearerToken())) {
            return response()->json(['message' => $exception->getMessage(), 'code' => $reason], 401);
        }

        if ($request->routeIs('retina.api.*')) {
            return response()->json([
                'message' => 'Unauthenticated. Send your API token in the Authorization header: "Authorization: Bearer <token>". The base URL is https://api.'.config('app.domain').'. Tokens are generated in your sales channel\'s API section; make sure you copy the whole token including the digits and "|" at the start.',
            ], 401);
        }

        if ($exception instanceof \Laravel\Passport\Exceptions\AuthenticationException) {
            return redirect()->guest(route('grp.login.show'));
        }

        return parent::unauthenticated($request, $exception);
    }

    protected function loadErrorMiddleware($request, $callback)
    {
        $middleware = (\Route::getMiddlewareGroups()['web_errors']);

        return new Pipeline($this->container)
            ->send($request)
            ->through($middleware)
            ->then($callback);
    }

    public function render($request, Throwable $e): Response|JsonResponse|\Symfony\Component\HttpFoundation\Response|RedirectResponse
    {
        $response = parent::render($request, $e);

        if ($response instanceof JsonResponse
            && $response->getStatusCode() >= 500
            && $request->routeIs('grp.api.mobile.*')
            && $request->attributes->has('sentry_event_id')
        ) {
            $response->setData([...$response->getData(true), 'reference' => $request->attributes->get('sentry_event_id')]);
        }

        if ($response instanceof JsonResponse
            && $response->getStatusCode() === 404
            && $request->routeIs('grp.api.mobile.*')
            && ($this->isMissingRecord($e) || !Arr::get($response->getData(true), 'message'))
        ) {
            $locale = SetMobileApiLocale::requestedLocale($request->header('Accept-Language'));
            $response->setData([...(array) $response->getData(true), 'message' => __('This record no longer exists.', [], $locale)]);
        }

        if (!app()->environment(['local', 'testing'])
            && in_array($response->getStatusCode(), [500, 503, 404, 403, 422])
            && !(!$request->inertia() && $request->expectsJson())
        ) {
            $app = $this->getApp();

            if ($app != 'iris') {
                config(['inertia.ssr.enabled' => false]);
            }

            if ($app == 'aiku-public' || $app == 'iris') {
                return $this->renderErrorForLogOutWebpages($app, $request, $e, $response);
            }


            return $this->loadErrorMiddleware($request, function ($request) use ($e, $response, $app) {
                if (Auth::check()) {
                    $route = $request->route();
                    if ($route && (str_starts_with($route->getName(), 'grp.models') || str_starts_with($route->getName(), 'retina.models'))) {
                        return back()->withErrors([
                            'error_in_models' => $response->getStatusCode().': '.MessageForPeople::of($e)
                        ]);
                    }


                    /**
                     * The fallback routes live on the grp domain, so sending a retina customer
                     * to one signs them out of their own shop and drops them on the admin login.
                     */
                    if ($e instanceof ModelNotFoundException && $app == 'grp') {
                        if (Str::startsWith($request->route()->getName(), 'grp.org')) {
                            $fallbackPlaceholder = explode('/', Request::path());
                            $fallbackPlaceholder = array_slice($fallbackPlaceholder, 2);
                            $fallbackPlaceholder = implode('/', $fallbackPlaceholder).'/404';

                            return redirect()->route(
                                'grp.org.fallback',
                                [
                                    'organisation'        => $request->route()->originalParameters()['organisation'],
                                    'fallbackPlaceholder' => $fallbackPlaceholder
                                ]
                            );
                        }


                        return redirect()->route(
                            'grp.fallback',
                            [
                                'fallbackPlaceholder' => Request::path()
                            ]
                        );
                    }

                    Inertia::setRootView('app-'.$app);


                    return Inertia::render(
                        $this->getInertiaPage($e, $app),
                        $this->getInertiaProps($this->errorPageUser($request), $app, $request, $response, $e)
                    )
                        ->toResponse($request)
                        ->setStatusCode($response->getStatusCode());
                }

                // User isn't logged in
                if ($app == 'grp') {
                    return redirect('login');
                } elseif ($app == 'retina') {
                    return redirect('app/login');
                } else {
                    return $this->renderErrorForLogOutWebpages($app, $request, $e, $response);
                }
            });
        } elseif ($response->getStatusCode() === 419) {
            return back()->with([
                'message' => 'The page expired, please try again.',
            ]);
        }

        return $response;
    }

    /** The message of a missing model names its class, which is no text for people. */
    private function isMissingRecord(Throwable $e): bool
    {
        return $e instanceof ModelNotFoundException || $e->getPrevious() instanceof ModelNotFoundException;
    }

    private function getApp(): string
    {
        $host = Request::getHost();

        if ($host == 'app.'.config('app.domain')) {
            $app = 'grp';
        } elseif ($host == config('app.domain')) {
            $app = 'aiku-public';
        } else {
            $path = Request::path();
            if (preg_match('/^app\//', $path)) {
                $app = 'retina';
            } else {
                $app = 'iris';
            }
        }

        return $app;
    }

    /** The error pages know staff and customers only; any other logged-in account, such as a Shopify merchant, gets the guest page. */
    private function errorPageUser($request): User|WebUser|null
    {
        $user = $request->user();

        return $user instanceof User || $user instanceof WebUser ? $user : null;
    }

    private function getInertiaProps(User|WebUser|null $user, string $app, $request, $response, $e): array
    {
        $firstLoadOnlyProps = [];


        if (!$request->inertia()) {
            $firstLoadOnlyProps = match ($app) {
                'grp' => GetFirstLoadProps::run($user),
                'retina' => GetRetinaFirstLoadProps::run($request, $user),
                default => [],
            };

            if (!Arr::has($firstLoadOnlyProps, 'ziggy.routes') && config()->has("ziggy.groups.$app")) {
                $firstLoadOnlyProps['ziggy'] = rescue(fn () => (new Ziggy($app))->toArray(), [], false);
            }
            data_set($firstLoadOnlyProps, 'ziggy.location', $request->url());
        }

        $routeName = '';
        if ($request->route()) {
            $routeName = $request->route()->getName();
        }


        return array_merge(
            $firstLoadOnlyProps,
            [
                'error'     => $this->explainMainUserOnlyPage($this->getBaseErrorData($response, $e), $user),
                'datetime'  => now()->tz('UTC')->toDateTimeString(),
                'routeName' => $routeName,
                'auth'      => [
                    'user' => ($request->user() && $request->user() instanceof User) ? GetLoggedUser::run($request->user()) : null,
                ],
                'ziggy'     => Arr::get($firstLoadOnlyProps, 'ziggy', [
                    'location' => $request->url(),
                ]),
            ]
        );
    }

    private function getBaseErrorData($response, $e): array
    {
        return match ($response->getStatusCode()) {
            403 => [
                'status'      => $response->getStatusCode(),
                'title'       => __('Forbidden'),
                'description' => __('Sorry, you are forbidden from accessing this page.')
            ],
            404 => [
                'status'      => $response->getStatusCode(),
                'title'       => __('Page Not Found'),
                'description' => __('Sorry, the page you are looking for could not be found.')
            ],
            422 => [
                'status'      => $response->getStatusCode(),
                'title'       => __('Unprocessable request'),
                'description' => __('Sorry, is impossible to process this page.')
            ],
            503 => [
                'status'      => $response->getStatusCode(),
                'title'       => __('Service Unavailable'),
                'description' => __('Sorry, we are doing some maintenance. Please check back soon.')
            ],
            default => $this->getExceptionInfo($e)
        };
    }

    /**
     * Retina pages a sub-user is refused are the ones kept for the account's main user,
     * so the page names the login that opens them instead of a bare Forbidden.
     */
    private function explainMainUserOnlyPage(array $error, User|WebUser|null $user): array
    {
        if ($error['status'] !== 403 || !$user instanceof WebUser || $user->is_root) {
            return $error;
        }

        $mainUsername = $user->customer?->webUsers()->where('is_root', true)->where('status', true)->orderBy('id')->pluck('username')->implode(' / ');
        if (!$mainUsername) {
            return $error;
        }

        return [
            ...$error,
            'title'       => __('Only for the main user'),
            'description' => __('This page can only be opened by the main user of this account, :main. You are logged in as :username: log out and log in as :main to open it.', [
                'main'     => $mainUsername,
                'username' => $user->username,
            ]),
        ];
    }

    public function getExceptionInfo(Throwable $e): array
    {
        if (get_class($e) == 'App\Exceptions\IrisWebsiteNotFound') {
            return [
                'status'      => 404,
                'title'       => __('Domain Not Found'),
                'description' => __('This domain was not been configured yet.')
            ];
        }

        return [
            'status'      => 500,
            'title'       => __('Server Error'),
            'description' => __('Whoops, is us not you.')
        ];
    }

    public function getInertiaPage(Throwable $e, string $app): string
    {
        if (get_class($e) == 'App\Exceptions\IrisWebsiteNotFound' && $app == 'iris') {
            return 'Errors/IrisWebsiteNotFound';
        }

        return 'Errors/Error';
    }

    public function renderErrorForLogOutWebpages($app, $request, Throwable $e, $response): Response|JsonResponse|\Symfony\Component\HttpFoundation\Response|RedirectResponse
    {
        Inertia::setRootView('app-'.$app);

        if ($response->getStatusCode() == 404) {
            config(['inertia.ssr.enabled' => false]);
        }

        $user = $this->errorPageUser($request);

        $props     = $this->getInertiaProps($user, $app, $request, $response, $e);
        $errorData = $this->getBaseErrorData($response, $e);


        return Inertia::render(
            $this->getInertiaPage($e, $app),
            array_merge($props, $errorData),
        )
            ->toResponse($request)
            ->setStatusCode($response->getStatusCode());
    }


}
