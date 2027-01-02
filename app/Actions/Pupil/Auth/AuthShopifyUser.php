<?php

/*
 * Author: Vika Aqordi <aqordivika@yahoo.co.id>
 * Created on: 15-08-2024, Bali, Indonesia
 * Github: https://github.com/aqordeon
 * Copyright: 2024
 *
*/

namespace App\Actions\Pupil\Auth;

use App\Actions\Dropshipping\ShopifyUser\ClaimShopifyUser;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\View;
use Lorisleiva\Actions\Concerns\AsAction;
use Osiset\ShopifyApp\Actions\AuthenticateShop;
use Osiset\ShopifyApp\Exceptions\MissingAuthUrlException;
use Osiset\ShopifyApp\Exceptions\SignatureVerificationException;
use Osiset\ShopifyApp\Http\Controllers\AuthController;
use Osiset\ShopifyApp\Messaging\Events\ShopAuthenticatedEvent;
use Osiset\ShopifyApp\Objects\Values\ShopDomain;
use Osiset\ShopifyApp\Util;

class AuthShopifyUser extends AuthController
{
    use AsAction;

    private const int REPEAT_SECONDS = 60;

    public function authenticate(Request $request, AuthenticateShop $authShop)
    {
        if ($request->missing('shop') && !$request->user()) {
            return null;
        }

        // Get the shop domain
        $shopDomain = $request->has('shop')
            ? ShopDomain::fromNative($request->input('shop'))
            : $request->user()->getDomain();

        // If the domain is obtained from $request->user()
        if ($request->missing('shop')) {
            $request['shop'] = $shopDomain->toNative();
        }

        ClaimShopifyUser::make()->rememberClaim($request, $shopDomain->toNative());

        if (!$request->query('code') || !$request->query('hmac')) {
            return $this->install($request, $authShop, $shopDomain);
        }

        return $this->installOncePerCallback($request, $authShop, $shopDomain);
    }

    /**
     * Browsers, iPhones above all, send the same callback several times within a second, and Shopify takes its
     * code only once. The repeats wait for the one that holds the lock and get its redirect, proof included, so
     * the store is linked whichever answer the browser shows. Only a completed install is remembered.
     */
    private function installOncePerCallback(Request $request, AuthenticateShop $authShop, ShopDomain $shopDomain): RedirectResponse|ViewContract
    {
        $query = $request->query();
        ksort($query);
        $key = 'shopify-install:'.hash('sha256', http_build_query($query));

        try {
            return Cache::lock($key.':lock', self::REPEAT_SECONDS)->block(20, function () use ($request, $authShop, $shopDomain, $key) {
                $redirectUrl = Cache::get($key);
                if ($redirectUrl) {
                    return Redirect::away($redirectUrl);
                }

                $response = $this->install($request, $authShop, $shopDomain);
                if ($response instanceof RedirectResponse) {
                    Cache::put($key, $response->getTargetUrl(), self::REPEAT_SECONDS);
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            $this->logAuthFailure('The same callback is still being handled', $request, $shopDomain, []);

            throw new MissingAuthUrlException('Missing auth url');
        }
    }

    private function install(Request $request, AuthenticateShop $authShop, ShopDomain $shopDomain): RedirectResponse|ViewContract
    {
        ClaimShopifyUser::make()->retireUnprovenOwner($request, $shopDomain->toNative());

        try {
            [$result, $status] = $authShop($request);
        } catch (UniqueConstraintViolationException) {
            [$result, $status] = $authShop($request);
        }

        if ($status === null) {
            $this->logAuthFailure('Invalid HMAC verification', $request, $shopDomain, $result);

            throw new SignatureVerificationException('Invalid HMAC verification');
        } elseif ($status === false) {
            if (!$result['url']) {
                $this->logAuthFailure('Missing auth url', $request, $shopDomain, $result);

                throw new MissingAuthUrlException('Missing auth url');
            }

            $shopDomain = $shopDomain->toNative();
            $shopOrigin = $shopDomain ?? $request->user()->name;

            event(new ShopAuthenticatedEvent($result['shop_id']));

            return View::make(
                'shopify-app::auth.fullpage_redirect',
                [
                    'apiKey' => Util::getShopifyConfig('api_key', $shopOrigin),
                    'url' => $result['url'],
                    'host' => $request->input('host'),
                    'shopDomain' => $shopDomain,
                    'locale' => $request->input('locale'),
                ]
            );
        } else {
            $this->queueDeliveryProfileCheck($shopDomain->toNative());

            $proofUrl = ClaimShopifyUser::make()->proofUrl($request, $shopDomain->toNative());
            if ($proofUrl) {
                return Redirect::away($proofUrl);
            }

            return $this->redirectToApp($request, $shopDomain->toNative());
        }
    }

    private function redirectToApp(Request $request, string $shopDomain): RedirectResponse
    {
        return Redirect::route(
            Util::getShopifyConfig('route_names.home'),
            [
                'shop' => $shopDomain,
                'host' => $request->input('host'),
                'locale' => $request->input('locale'),
            ]
        );
    }

    /**
     * InstallShop swallows every exception from the token exchange and returns
     * ['completed' => false, 'url' => null], so a network blip, a 401, an HMAC mismatch and a
     * database constraint all surface here as the same opaque failure. Record what we do know
     * about the request so the intermittent cases can be told apart.
     *
     * @param array{url?: string|null, completed?: bool, shop_id?: mixed} $result
     */
    private function logAuthFailure(string $reason, Request $request, ShopDomain $shopDomain, array $result): void
    {
        Log::warning('Shopify authenticate failed: '.$reason, [
            'shop'          => $shopDomain->toNative(),
            'shop_source'   => $request->has('shop') ? 'request' : 'user',
            'has_host'      => $request->filled('host'),
            'has_hmac'      => $request->filled('hmac'),
            'has_code'      => $request->filled('code'),
            'has_timestamp' => $request->filled('timestamp'),
            'result_url'    => $result['url'] ?? null,
            'shop_id'       => $result['shop_id'] ?? null,
        ]);
    }

    /**
     * The new token carries every scope in the config, so a store that was missing the shipping scope loses the
     * Retina notice as soon as it comes back from approving, and gets its delivery profile checked again by the
     * next ten-minute shopify:sync-delivery-profile --changed run, which marks it again if Shopify still refuses (INI-190).
     */
    private function queueDeliveryProfileCheck(string $shopDomain): void
    {
        ShopifyUser::where('name', $shopDomain)
            ->where(fn ($query) => $query->whereNotNull('data->delivery_profile->checked_at')
                ->orWhere('data->delivery_profile->missing_shipping_scope', true))
            ->get()
            ->each(function (ShopifyUser $shopifyUser) {
                $data = $shopifyUser->data;
                unset($data['delivery_profile']['checked_at']);
                if (isset($data['delivery_profile']['missing_shipping_scope'])) {
                    $data['delivery_profile']['missing_shipping_scope'] = false;
                }
                $shopifyUser->update(['data' => $data]);
            });
    }

    public function token(Request $request)
    {
        $request->session()->reflash();
        $shopDomain = ShopDomain::fromRequest($request);
        $target = Util::sanitizeTokenRedirectTarget($request->query('target'), $request->getSchemeAndHttpHost());
        $query = parse_url($target, PHP_URL_QUERY);


        if ($query) {
            // remove "token" from the target's query string
            $params = Util::parseQueryString($query);
            $params['shop'] = $params['shop'] ?? $shopDomain->toNative() ?? '';
            $params['host'] = $request->input('host');
            $params['locale'] = $request->input('locale');
            unset($params['token']);

        } else {
            $params = [
                'shop' => $shopDomain->toNative() ?? '',
                'host' => $request->input('host'),
                'locale' => $request->input('locale'),
            ];
        }

        $cleanTarget = trim(explode('?', $target)[0].'?'.http_build_query($params), '?');

        return View::make(
            'shopify.token',
            [
                'shopDomain' => $shopDomain->toNative(),
                'target' => $cleanTarget,
            ]
        );
    }
}
