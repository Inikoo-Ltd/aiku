<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 03 Mar 2023 22:07:24 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Http;

use App\Http\Middleware\AcceptClientHintsMiddleware;
use App\Http\Middleware\AddSentryBrowserProfilingHeader;
use App\Http\Middleware\AddFrameOptionsHeader;
use App\Http\Middleware\ApiBindGroupInstance;
use App\Http\Middleware\DevOpsAuthenticationMiddleware;
use App\Http\Middleware\DisableSSR;
use App\Http\Middleware\PreventCachingSsrFallback;
use App\Http\Middleware\CountOctaneStorefrontPage;
use App\Http\Middleware\CountSentryRequestSession;
use App\Http\Middleware\DetectIrisWebsite;
use App\Http\Middleware\TagSentryWithSiteAudit;
use App\Http\Middleware\HandlePupilInertiaRequests;
use App\Http\Middleware\RestoreRefererFromCurrentUrl;
use App\Http\Middleware\RestrictCountryRegions;
use App\Http\Middleware\RetinaPreparingAccount;
use App\Http\Middleware\SameSiteSession;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\ApplyBorrowedPermissions;
use App\Http\Middleware\EnsureOrganisationIsAuthorised;
use App\Http\Middleware\KeepAgentStaffInTheirOrganisation;
use App\Http\Middleware\KeepBotsOutOfFinancialsAndSysadmin;
use App\Http\Middleware\BindGroupInstance;
use App\Http\Middleware\CaptureTrafficSourceMiddleWare;
use App\Http\Middleware\CheckWebsiteState;
use App\Http\Middleware\DetectWebsite;
use App\Http\Middleware\HandleAikuPublicInertiaRequests;
use App\Http\Middleware\HandleRetinaInertiaRequests;
use App\Http\Middleware\LogAikuPublicPageVisit;
use App\Http\Middleware\LogRetinaApiRequest;
use App\Http\Middleware\LogUserRequestMiddleware;
use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\EnsureSessionPassedSecondStep;
use App\Http\Middleware\HandleMcpOauthAuthorization;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleIrisInertiaRequests;
use App\Http\Middleware\ResetUserPasswordMiddleware;
use App\Http\Middleware\ResolveShopifyShopDomain;
use App\Http\Middleware\ResetWebUserPasswordMiddleware;
use App\Http\Middleware\RetinaAuthenticate;
use App\Http\Middleware\ServeStaticWebsite;
use App\Http\Middleware\SetWebsiteLocale;
use App\Http\Middleware\SendNoBareRecords;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\HandleInertiaGrpRequests;
use App\Http\Middleware\IrisRelaxAuthenticate;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\SetWebUserLocale;
use App\Http\Middleware\TrimStrings;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Middleware\VerifyShopifyWebhook;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use App\Http\Middleware\ThrottleRequestsPerRoute;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Osiset\ShopifyApp\Http\Middleware\VerifyShopify;
use App\Http\Middleware\ElevateWebsiteChatStateful;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;

class Kernel extends HttpKernel
{
    protected $middleware = [
        InvokeDeferredCallbacks::class,
        // \App\Http\Middleware\TrustHosts::class,
        TrustProxies::class,
        HandleCors::class,
        PreventRequestsDuringMaintenance::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
        //AddFrameOptionsHeader::class, // add individually to retina, iris. etc. except pupil
        AddSentryBrowserProfilingHeader::class,
        AcceptClientHintsMiddleware::class,
        ServeStaticWebsite::class,
        CountSentryRequestSession::class,
    ];

    /**
     * The framework's own order, with AnswerRepeatedMobileWrite before the route bindings.
     *
     * @var array<int, class-string>
     */
    protected $middlewarePriority = [
        \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
        \App\Http\Middleware\AnswerRepeatedMobileWrite::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];

    protected $middlewareGroups = [

        /** Standard Laravel session stack. Vendor packages hardcode this group name:
         *  Passport's OAuth authorize routes (MCP/AI connections) require it. Do not rename. */
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class,
            HandleMcpOauthAuthorization::class
        ],

        'webhooks' => [
            ForceJsonResponse::class,
            EnsureFrontendRequestsAreStateful::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class
        ],

        'devops' => [
            ForceJsonResponse::class,
            EnsureFrontendRequestsAreStateful::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class,
            DevOpsAuthenticationMiddleware::class
        ],

        'retina-api' => [
            LogRetinaApiRequest::class,
            ForceJsonResponse::class,
            EnsureFrontendRequestsAreStateful::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class
        ],

        'grp-api' => [
            ElevateWebsiteChatStateful::class,
            ForceJsonResponse::class,
            EnsureFrontendRequestsAreStateful::class,
            SubstituteBindings::class,
            ApiBindGroupInstance::class,
            EnsureSessionPassedSecondStep::class,
            AddFrameOptionsHeader::class
        ],

        'api'         => [
            ForceJsonResponse::class,
            EnsureFrontendRequestsAreStateful::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class
        ],
        'grp'         => [
            DisableSSR::class,
            RestoreRefererFromCurrentUrl::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            BindGroupInstance::class,
            ApplyBorrowedPermissions::class,
            KeepBotsOutOfFinancialsAndSysadmin::class,
            SubstituteBindings::class,
            EnsureOrganisationIsAuthorised::class,
            KeepAgentStaffInTheirOrganisation::class,
            SetLocale::class,
            LogUserRequestMiddleware::class,
            HandleInertiaGrpRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddFrameOptionsHeader::class,
            SendNoBareRecords::class.':'.SendNoBareRecords::STAFF,
        ],
        'two_fa'      => [
            \App\Http\Middleware\EnforcesTwoFAMiddleware::class,
            \App\Http\Middleware\TwoFAMiddleware::class,
            AddFrameOptionsHeader::class
        ],
        'web_errors'  => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            BindGroupInstance::class,
            SetLocale::class,
            AddFrameOptionsHeader::class
        ],
        'aiku-public' => [
            DisableSSR::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            HandleAikuPublicInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddFrameOptionsHeader::class,
            LogAikuPublicPageVisit::class,
            SendNoBareRecords::class,
        ],
        'analytics'   => [
            DetectIrisWebsite::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
        ],
        'iris'        => [
            TagSentryWithSiteAudit::class,
            DetectIrisWebsite::class,
            CountOctaneStorefrontPage::class,
            RestoreRefererFromCurrentUrl::class,
            CheckWebsiteState::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            //SetWebUserLocale::class,
            SetWebsiteLocale::class,
            HandleIrisInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            //CaptureTrafficSourceMiddleWare::class,
            AddFrameOptionsHeader::class,
            PreventCachingSsrFallback::class,
            SendNoBareRecords::class,
        ],
        'retina'      => [
            DisableSSR::class,
            DetectWebsite::class,
            CountOctaneStorefrontPage::class,
            RestoreRefererFromCurrentUrl::class,
            CheckWebsiteState::class,
            RestrictCountryRegions::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            SetWebUserLocale::class,
            HandleRetinaInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            CaptureTrafficSourceMiddleWare::class,
            AddFrameOptionsHeader::class,
            SendNoBareRecords::class,
        ],
        'pupil'       => [
            DisableSSR::class,
            ResolveShopifyShopDomain::class,
            VerifyShopify::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            HandlePupilInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SameSiteSession::class,
            SendNoBareRecords::class,
        ],


        //==== Other Middleware Groups
        'horizon' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            BindGroupInstance::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class
        ],

        'broadcast' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            AddFrameOptionsHeader::class,
            'auth:broadcasting'
        ],


    ];

    protected $routeMiddleware = [
        'auth'                   => Authenticate::class,
        'retina-auth'            => RetinaAuthenticate::class,
        'iris-relax-auth'        => IrisRelaxAuthenticate::class, // Everybody can access, but we have user data if logged in
        'auth.basic'             => AuthenticateWithBasicAuth::class,
        'auth.session'           => AuthenticateSession::class,
        'cache.headers'          => SetCacheHeaders::class,
        'can'                    => Authorize::class,
        'guest'                  => RedirectIfAuthenticated::class,
        'password.confirm'       => RequirePassword::class,
        'signed'                 => ValidateSignature::class,
        'supplier-portal-locale' => \App\Http\Middleware\SetSupplierPortalLocale::class,
        'throttle'               => ThrottleRequestsPerRoute::class,
        'verified'               => EnsureEmailIsVerified::class,
        'inertia'                => HandleInertiaGrpRequests::class,
        'bind_group'             => ApiBindGroupInstance::class,
        'grp-reset-pass'         => ResetUserPasswordMiddleware::class,
        'retina-reset-pass'      => ResetWebUserPasswordMiddleware::class,
        'retina-prepare-account' => RetinaPreparingAccount::class,
        'abilities'              => CheckAbilities::class,
        'ability'                => CheckForAnyAbility::class,
        'verify.shopify.webhook' => VerifyShopifyWebhook::class,
    ];
}
