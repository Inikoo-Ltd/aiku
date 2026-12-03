<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 13 Jul 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services;

use Exception;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;

/**
 * Inertia's HttpGateway swallows every SSR dispatch exception and silently falls
 * back to client-side rendering, which made production SSR failures invisible
 * (e.g. awartisan.de/summer served CSR for weeks with CLS 0.43). This gateway
 * reports the failure with enough context to find the page before returning null.
 *
 * A deploy restarts the SSR server, and nothing listens on its port for a few
 * seconds. A refused connection is retried once, immediately, on the standby SSR
 * server (inertia.ssr.standby_url), which the deploy restarts first. A primary
 * that keeps refusing past the restart grace is still reported.
 */
class ReportingSsrGateway extends HttpGateway
{
    public const string FALLBACK_ATTRIBUTE = 'inertia_ssr_fallback';

    public const int PRIMARY_RESTART_GRACE_SECONDS = 30;

    /**
     * Never posts to the Vite hot server (v3's /__inertia_ssr): our SSR is the
     * separate bun process at inertia.ssr.url, in dev as in production.
     */
    public function dispatch(array $page, ?Request $request = null): ?Response
    {
        if (!$this->shouldDispatch($request ?? request())) {
            return null;
        }

        try {
            $response = $this->renderOnPrimaryOrStandby($page);
        } catch (RequestException $e) {
            return $this->fallBackAfterRejection($page, $e);
        } catch (StrayRequestException $e) {
            throw $e;
        } catch (Exception $e) {
            Log::warning('Inertia SSR dispatch failed, falling back to CSR', [
                'url'       => Arr::get($page, 'url'),
                'component' => Arr::get($page, 'component'),
                'error'     => $e->getMessage(),
            ]);
            report($e);

            return $this->fallBackToClientRendering();
        }

        if (is_null($response)) {
            Log::warning('Inertia SSR returned empty response, falling back to CSR', [
                'url'       => Arr::get($page, 'url'),
                'component' => Arr::get($page, 'component'),
            ]);

            return $this->fallBackToClientRendering();
        }

        return new Response(
            implode("\n", $response['head']),
            $response['body']
        );
    }

    private function renderOnPrimaryOrStandby(array $page): ?array
    {
        try {
            return $this->render($this->getProductionUrl('/render'), $page);
        } catch (ConnectionException $e) {
            $standbyUrl = config('inertia.ssr.standby_url');
            if (!$standbyUrl || !$this->wasRefused($e)) {
                throw $e;
            }

            $response = $this->render(rtrim($standbyUrl, '/').'/render', $page);
            $this->reportIfPrimaryStaysDown($e);

            return $response;
        }
    }

    private function render(string $url, array $page): ?array
    {
        return $this->pendingRequest()
            ->connectTimeout(2)
            ->timeout(5)
            ->withOptions(['expect' => false])
            ->post($url, $page)
            ->throw()
            ->json();
    }

    private function wasRefused(ConnectionException $e): bool
    {
        $transportException = $e->getPrevious();

        return $transportException instanceof ConnectException
            && ($transportException->getHandlerContext()['errno'] ?? null) === CURLE_COULDNT_CONNECT;
    }

    /**
     * ponytail: the first refusal opens a 120 s window per host; refusals after the
     * grace inside it are reported, so a dead primary alternates 90 s reported, 30 s
     * quiet. Track it continuously only if that ever hides an outage.
     */
    private function reportIfPrimaryStaysDown(ConnectionException $e): void
    {
        $refusedSince = Cache::remember('inertia-ssr-primary-refused-since:'.gethostname(), 120, fn () => now()->timestamp);

        if (now()->timestamp - $refusedSince > self::PRIMARY_RESTART_GRACE_SECONDS) {
            report($e);
        }
    }

    private function shouldDispatch(Request $request): bool
    {
        return $this->ssrIsEnabled($request) && (!$this->shouldEnsureBundleExists() || $this->bundleExists());
    }

    private function fallBackAfterRejection(array $page, RequestException $e): null
    {
        Log::warning('Inertia SSR request rejected, falling back to CSR', [
            'url'       => Arr::get($page, 'url'),
            'component' => Arr::get($page, 'component'),
            'status'    => $e->response->status(),
        ]);

        if ($e->response->serverError()) {
            report($e);
        }

        return $this->fallBackToClientRendering();
    }

    private function fallBackToClientRendering(): null
    {
        request()->attributes->set(self::FALLBACK_ATTRIBUTE, true);

        return null;
    }
}
