<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Wix\Traits;

use App\Actions\Dropshipping\Wix\Catalog\WixCatalog;
use App\Actions\Dropshipping\Wix\Catalog\WixCatalogV1;
use App\Actions\Dropshipping\Wix\Catalog\WixCatalogV3;
use App\Enums\Dropshipping\WixCatalogVersionEnum;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

trait WithWixApiServices
{
    use WithWixOAuth;

    public function restApi(array $params = []): PendingRequest
    {
        if (!$this->hasFreshAccessToken()) {
            $this->renewAccessToken();
        }

        $http = Http::withHeaders([
            'Authorization' => $this->access_token,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ])->baseUrl(config('services.wix.api_url'));

        if (!empty($params)) {
            $http = $http->withQueryParameters($params);
        }

        return $http;
    }

    public function makeApiRequest(string $method, string $path, array $body = [], array $params = []): array
    {
        try {
            $api = $this->restApi($params);

            $response = match (strtoupper($method)) {
                'GET'    => $api->get($path),
                'POST'   => $api->post($path, $body),
                'PATCH'  => $api->patch($path, $body),
                'PUT'    => $api->put($path, $body),
                'DELETE' => $api->delete($path),
                default  => throw new \Exception("Unsupported HTTP method: $method"),
            };

            if ($response->failed()) {
                $json = $response->json();

                $message = collect([
                    Arr::get($json, 'message'),
                    Arr::get($json, 'details.applicationError.description'),
                    Arr::get($json, 'error'),
                ])->first(fn ($candidate) => is_string($candidate) && trim($candidate) !== '')
                    ?? __('Unknown Wix API error (HTTP :status)', ['status' => $response->status()]);

                return [
                    'message'          => $this->translateWixError($message).$this->violationSuffix($json),
                    'field_violations' => $this->fieldViolations($json),
                    'status'           => $response->status(),
                ];
            }

            return $response->json() ?? [];
        } catch (\Exception $e) {
            return ['message' => $e->getMessage()];
        }
    }

    public function fieldViolations(mixed $json): array
    {
        if (!is_array($json)) {
            return [];
        }

        $violations = Arr::get($json, 'details.validationError.fieldViolations')
            ?? Arr::get($json, 'details.applicationError.data.fieldViolations')
            ?? [];

        return collect($violations)
            ->map(fn ($violation) => [
                'field'       => Arr::get($violation, 'field'),
                'description' => Arr::get($violation, 'description'),
            ])
            ->all();
    }

    private function violationSuffix(mixed $json): string
    {
        $violations = collect($this->fieldViolations($json))
            ->map(fn ($violation) => trim($violation['field'].' '.$violation['description']))
            ->filter()
            ->join('; ');

        return $violations ? ' ('.$violations.')' : '';
    }

    // -------------------------------------------------------------------------
    // Catalogue version
    // -------------------------------------------------------------------------

    /**
     * Which Wix Stores catalogue the site answers. V3 is final, so it is remembered for good. Wix
     * migrates V1 sites to V3, and a V1 site answers V1 calls with errors from then on, which read
     * as an empty catalogue (HELP-5111), so a remembered V1 is asked again once a day.
     *
     * @see https://dev.wix.com/docs/rest/business-solutions/stores/catalog-versioning/introduction
     */
    public function getCatalogVersion(bool $fresh = false): WixCatalogVersionEnum
    {
        $cached    = Arr::get($this->data, 'catalog_version');
        $checkedAt = Arr::get($this->data, 'catalog_version_checked_at');

        if (!$fresh && $cached === WixCatalogVersionEnum::V3->value) {
            return WixCatalogVersionEnum::V3;
        }

        if (!$fresh && $cached === WixCatalogVersionEnum::V1->value && $checkedAt && Carbon::parse($checkedAt)->gt(now()->subDay())) {
            return WixCatalogVersionEnum::V1;
        }

        $response = $this->makeApiRequest('GET', '/stores/v3/provision/version');

        $version = WixCatalogVersionEnum::tryFrom((string) Arr::get($response, 'catalogVersion'))
            ?? WixCatalogVersionEnum::STORES_NOT_INSTALLED;

        if (!$fresh && $cached === WixCatalogVersionEnum::V1->value && Arr::has($response, 'message')) {
            $version = WixCatalogVersionEnum::V1;
        }

        $data = $this->data ?? [];
        data_set($data, 'catalog_version', $version->value);
        data_set($data, 'catalog_version_checked_at', now()->toIso8601String());
        $this->forceFill(['data' => $data])->saveQuietly();

        return $version;
    }

    public function catalog(): WixCatalog
    {
        return match ($this->getCatalogVersion()) {
            WixCatalogVersionEnum::V3 => new WixCatalogV3($this),
            default => new WixCatalogV1($this),
        };
    }

    /**
     * Whether the site can serve the catalogue this integration depends on.
     */
    public function hasWixStores(): bool
    {
        return $this->getCatalogVersion(true) !== WixCatalogVersionEnum::STORES_NOT_INSTALLED;
    }

    /**
     * Wix answers a call to a business solution the site does not have with an internal
     * "TPA <app id> is not installed" string, which says nothing to the seller reading it.
     */
    public function translateWixError(string $message): string
    {
        if (preg_match('/TPA .* is not installed/i', $message)) {
            return __('Wix Stores is not installed on this site. Add the Wix Stores app to the site, then reconnect the channel.');
        }

        return $message;
    }

    // -------------------------------------------------------------------------
    // Instance & site
    // -------------------------------------------------------------------------

    public function getAppInstance(): array
    {
        return $this->makeApiRequest('GET', '/apps/v1/instance');
    }

    public function getSiteProperties(): array
    {
        return $this->makeApiRequest('GET', '/site-properties/v4/properties');
    }

    /**
     * The connectivity probe used by the channel health checks.
     */
    public function getUserInfo(): array
    {
        $instance = $this->getAppInstance();

        if (Arr::has($instance, 'message') || !Arr::get($instance, 'instance')) {
            throw new \Exception(Arr::get($instance, 'message') ?: __('Could not reach the Wix site.'));
        }

        return $instance;
    }

    // -------------------------------------------------------------------------
    // Catalogue
    //
    // Products and inventory are reached through catalog(), never from here: the endpoints and
    // payloads differ between catalogue V1 and V3, and only the drivers know which is which.
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Orders
    // -------------------------------------------------------------------------

    public function searchOrders(array $search = []): array
    {
        return $this->makeApiRequest('POST', '/ecom/v1/orders/search', [
            'search' => $search,
        ]);
    }

    public function getOrder(string $orderId): array
    {
        return $this->makeApiRequest('GET', "/ecom/v1/orders/$orderId");
    }

    public function createOrderFulfillment(string $orderId, array $fulfillment): array
    {
        return $this->makeApiRequest('POST', "/ecom/v1/fulfillments/orders/$orderId/create-fulfillment", [
            'fulfillment' => $fulfillment,
        ]);
    }

    public function cancelOrder(string $orderId, bool $restockItems = false): array
    {
        return $this->makeApiRequest('POST', "/ecom/v1/orders/$orderId/cancel", [
            'restockAllItems' => $restockItems,
        ]);
    }
}
