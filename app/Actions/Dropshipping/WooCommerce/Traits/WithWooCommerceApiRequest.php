<?php

namespace App\Actions\Dropshipping\WooCommerce\Traits;

use App\Actions\Dropshipping\PlatformOutboundGuard;
use App\Enums\Dropshipping\WooCommerceConnectionFailureEnum;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\ConnectionException;
use Carbon\Carbon;

trait WithWooCommerceApiRequest
{
    /**
     * WooCommerce API URL
     *
     * @var string
     */
    protected string $woocommerceApiUrl = '';

    /**
     * WooCommerce API Consumer Key
     *
     * @var string
     */
    protected string $woocommerceConsumerKey = '';

    /**
     * WooCommerce API Consumer Secret
     *
     * @var string
     */
    protected string $woocommerceConsumerSecret = '';

    /**
     * WooCommerce API Version
     *
     * @var string
     */
    protected string $woocommerceApiVersion = 'wc/v3';

    /**
     * Cache duration in minutes
     *
     * @var int
     */
    protected int $cacheDuration = 60;


    public int $timeOut = 30;


    public function setTimeout(int $timeOut): void
    {
        $this->timeOut = $timeOut;
    }

    public function normalizeErrorMessage(array $errorData): ?array
    {
        // If empty array, no error
        if (empty($errorData)) {
            return null;
        }

        // Check if it's an indexed array (has numeric keys starting from 0)
        $firstError = $errorData[0] ?? $errorData;

        // Case 1: Already has 'message' key (array format)
        if (is_array($firstError) && isset($firstError['message'])) {
            return ['message' => $firstError['message']];
        }

        // Case 2: Has 'code' and 'message' keys
        if (is_array($firstError) && isset($firstError['code'], $firstError['message'])) {
            return ['message' => $firstError['message']];
        }

        // Case 3: Has only 'code' key (like woocommerce_rest_cannot_view)
        if (is_array($firstError) && isset($firstError['code'])) {
            return ['message' => 'Error: ' . $firstError['code']];
        }

        // Case 4: String error (might be JSON string or plain text)
        if (is_string($firstError)) {
            // Try to decode if it's JSON
            $decoded = json_decode($firstError, true);

            // If it decoded successfully and has a message key
            if (is_array($decoded) && isset($decoded['message'])) {
                return ['message' => $decoded['message']];
            }

            // If it has code and message
            if (is_array($decoded) && isset($decoded['code'], $decoded['message'])) {
                return ['message' => $decoded['message']];
            }

            // Check if it's HTML
            if (str_starts_with(trim($firstError), '<!DOCTYPE') || str_starts_with(trim($firstError), '<')) {
                return ['message' => 'Server returned HTML error page'];
            }

            // Plain text error
            return ['message' => trim($firstError)];
        }

        // Default fallback
        return ['message' => 'Unknown error occurred'];
    }

    /**
     * Initialize the WooCommerce API credentials
     *
     * @return void
     */
    protected function initWooCommerceApi(): void
    {
        $this->woocommerceApiUrl         = $this->store_url;
        $this->woocommerceConsumerKey    = $this->consumer_key ?? ''; // Add fallback
        $this->woocommerceConsumerSecret = $this->consumer_secret ?? ''; // Add fallback
    }

    /**
     * Get WooCommerce API base URL
     *
     * @return string
     */
    protected function getWooCommerceApiUrl(): string
    {
        if (!$this->woocommerceApiUrl) {
            $this->initWooCommerceApi();
        }

        return rtrim($this->woocommerceApiUrl, '/').'/wp-json/'.$this->woocommerceApiVersion;
    }

    /**
     * Make API request to WooCommerce
     *
     * @param  string  $method  HTTP method (GET, POST, PUT, DELETE)
     * @param  string  $endpoint  API endpoint
     * @param  array  $params  Request parameters
     * @param  bool  $useCache  Whether to use cache for GET requests
     *
     * @return array|null Response data
     */
    protected function makeWooCommerceRequest(string $method, string $endpoint, array $params = [], bool $useCache = false): ?array
    {
        if (PlatformOutboundGuard::blocks('WooCommerce', "$method $endpoint")) {
            return null;
        }

        if (!$this->woocommerceConsumerKey) {
            $this->initWooCommerceApi();
        }

        $url      = $this->getWooCommerceApiUrl().'/'.$endpoint;
        $cacheKey = 'woocommerce_'.md5($method.$url.serialize($params));

        try {
            $response = $this->wooCommerceHttp();

            // Handle different HTTP methods
            $response = match ($method) {
                'GET' => $response->get($url, $params),
                'POST' => $response->post($url, $params),
                'PUT' => $response->put($url, $params),
                'DELETE' => $response->delete($url, $params),
                default => throw new \InvalidArgumentException("Unsupported HTTP method: $method"),
            };

            if ($response->successful()) {
                $data = $response->json();

                if (!$data) {
                    $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $response->body()), true);
                }

                // Cache GET requests if enabled
                if ($method === 'GET' && $useCache) {
                    Cache::put($cacheKey, $data, Carbon::now()->addMinutes($this->cacheDuration));
                }

                if (preg_match('/<html>.*?<title>(.*?)<\/title>.*?<\/html>/s', $response->body(), $matches)) {
                    return ['message' => 'Error in service: ' . Arr::get($matches, '1', 'Unknown error')];
                }

                return $data;
            } else {
                return [$response->body()];
            }
        } catch (ConnectionException $e) {
            Log::error('WooCommerce API Connection Error', [
                'url'    => $url,
                'method' => $method,
                'error'  => $e->getMessage()
            ]);

            return [
                ['message' => 'WooCommerce API Connection Error: '.$e->getMessage()],
            ];
        }
    }

    protected function wooCommerceHttp(): PendingRequest
    {
        if (!$this->woocommerceConsumerKey) {
            $this->initWooCommerceApi();
        }

        return Http::timeout($this->timeOut)
            ->withHeaders([
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
                'User-Agent'   => 'WooCommerce AW Connect API Client-PHP/1.0',
            ])
            ->connectTimeout(min($this->timeOut, 30))
            ->withBasicAuth(
                $this->woocommerceConsumerKey,
                $this->woocommerceConsumerSecret
            );
    }

    /**
     * Get products from WooCommerce
     *
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Products data
     */
    public function getWooCommerceProducts(array $params = [], bool $useCache = false): ?array
    {
        return $this->makeWooCommerceRequest('GET', 'products', [...$params, ...[]], $useCache);
    }

    /**
     * Get a single product from WooCommerce
     *
     * @param  int  $productId  Product ID
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Product data
     */
    public function getWooCommerceProduct(int $productId, bool $useCache = false): ?array
    {
        return $this->makeWooCommerceRequest('GET', "products/$productId", [], $useCache);
    }

    /**
     * Create a product in WooCommerce
     *
     * @param  array  $productData  Product data
     *
     * @return array|null Created product data
     */
    public function createWooCommerceProduct(array $productData): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'products', $productData);
    }

    /**
     * Update a product in WooCommerce
     *
     * @param  int  $productId  Product ID
     * @param  array  $productData  Product data to update
     *
     * @return array|null Updated product data
     */
    public function updateWooCommerceProduct(int $productId, array $productData): ?array
    {
        return $this->makeWooCommerceRequest('PUT', "products/$productId", $productData);
    }

    /**
     * Delete a product from WooCommerce
     *
     * @param  int  $productId  Product ID
     * @param  bool  $force  Whether to permanently delete the product
     *
     * @return array|null Response data
     */
    public function deleteWooCommerceProduct(int $productId, bool $force = false): ?array
    {
        return $this->makeWooCommerceRequest('DELETE', "products/$productId", [
            'force' => $force,
        ]);
    }

    /**
     * Get customers from WooCommerce
     *
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Customers data
     */
    public function getWooCommerceCustomers(array $params = [], bool $useCache = false): ?array
    {
        return $this->makeWooCommerceRequest('GET', 'customers', $params, $useCache);
    }

    /**
     * Get a single customer from WooCommerce
     *
     * @param  int  $customerId  Customer ID
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Customer data
     */
    public function getWooCommerceCustomer(int $customerId, bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', "customers/$customerId", [], $useCache);
    }

    /**
     * Create a customer in WooCommerce
     *
     * @param  array  $customerData  Customer data
     *
     * @return array|null Created customer data
     */
    public function createWooCommerceCustomer(array $customerData): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'customers', $customerData);
    }

    /**
     * Update a customer in WooCommerce
     *
     * @param  int  $customerId  Customer ID
     * @param  array  $customerData  Customer data to update
     *
     * @return array|null Updated customer data
     */
    public function updateWooCommerceCustomer(int $customerId, array $customerData): ?array
    {
        return $this->makeWooCommerceRequest('PUT', "customers/$customerId", $customerData);
    }

    /**
     * Delete a customer from WooCommerce
     *
     * @param  int  $customerId  Customer ID
     * @param  bool  $force  Whether to permanently delete the customer
     *
     * @return array|null Response data
     */
    public function deleteWooCommerceCustomer(int $customerId, bool $force = false): ?array
    {
        return $this->makeWooCommerceRequest('DELETE', "customers/$customerId", [
            'force' => $force,
        ]);
    }

    /**
     * Get orders from WooCommerce
     *
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Orders data
     */
    public function getWooCommerceOrders(array $params = [], bool $useCache = false): ?array
    {
        return $this->makeWooCommerceRequest('GET', 'orders', $params, $useCache);
    }

    /**
     * Get a single order from WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Order data
     */
    public function getWooCommerceOrder(int $orderId, bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', "orders/$orderId", [], $useCache);
    }

    /**
     * Create an order in WooCommerce
     *
     * @param  array  $orderData  Order data
     *
     * @return array|null Created order data
     */
    public function createWooCommerceOrder(array $orderData): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'orders', $orderData);
    }

    /**
     * Update an order in WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  array  $orderData  Order data to update
     *
     * @return array|null Updated order data
     */
    public function updateWooCommerceOrder(int $orderId, array $orderData): ?array
    {
        return $this->makeWooCommerceRequest('PUT', "orders/$orderId", $orderData);
    }

    /**
     * Delete an order from WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  bool  $force  Whether to permanently delete the order
     *
     * @return array|null Response data
     */
    public function deleteWooCommerceOrder(int $orderId, bool $force = false): ?array
    {
        return $this->makeWooCommerceRequest('DELETE', "orders/$orderId", [
            'force' => $force,
        ]);
    }

    /**
     * Update the status of an order in WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  string  $status  New order status
     *
     * @return array|null Updated order data
     */
    public function updateWooCommerceOrderStatus(int $orderId, string $status): ?array
    {
        return $this->updateWooCommerceOrder($orderId, [
            'status' => $status
        ]);
    }

    /**
     * Get product categories from WooCommerce
     *
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Categories data
     */
    public function getWooCommerceProductCategories(array $params = [], bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', 'products/categories', $params, $useCache);
    }

    /**
     * Batch updates multiple products in WooCommerce
     *
     * @param  array  $batch  Batch operations data
     *
     * @return array|null Response data
     */
    public function batchUpdateWooCommerceProducts(array $batch): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'products/batch', $batch);
    }

    public function getWooCommerceProductVariations(int $productId, array $params = []): ?array
    {
        return $this->makeWooCommerceRequest('GET', "products/$productId/variations", $params);
    }

    /**
     * WooCommerce refuses a variation on products/{id} and products/batch, it is only written
     * under its parent.
     */
    public function batchUpdateWooCommerceProductVariations(int $productId, array $batch): ?array
    {
        return $this->makeWooCommerceRequest('POST', "products/$productId/variations/batch", $batch);
    }

    public function updateWooCommerceProductOrVariation(int $productId, ?int $variationParentId, array $productData): ?array
    {
        if ($variationParentId) {
            return $this->makeWooCommerceRequest('PUT', "products/$variationParentId/variations/$productId", $productData);
        }

        return $this->updateWooCommerceProduct($productId, $productData);
    }

    /**
     * Batch updates multiple orders in WooCommerce
     *
     * @param  array  $batch  Batch operations data
     *
     * @return array|null Response data
     */
    public function batchUpdateWooCommerceOrders(array $batch): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'orders/batch', $batch);
    }

    /**
     * Get order notes from WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Order notes data
     */
    public function getWooCommerceOrderNotes(int $orderId, array $params = [], bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', "orders/$orderId/notes", $params, $useCache);
    }

    /**
     * Add a note to an order in WooCommerce
     *
     * @param  int  $orderId  Order ID
     * @param  string  $note  Note content
     * @param  bool  $customerNote  Whether the note is visible to the customer
     *
     * @return array|null Created note data
     */
    public function addWooCommerceOrderNote(int $orderId, string $note, bool $customerNote = false): ?array
    {
        return $this->makeWooCommerceRequest('POST', "orders/$orderId/notes", [
            'note'          => $note,
            'customer_note' => $customerNote
        ]);
    }

    /**
     * Get coupons from WooCommerce
     *
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Coupons data
     */
    public function getWooCommerceCoupons(array $params = [], bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', 'coupons', $params, $useCache);
    }

    /**
     * Get report data from WooCommerce
     *
     * @param  string  $reportType  Type of report
     * @param  array  $params  Query parameters
     * @param  bool  $useCache  Whether to use cache
     *
     * @return array|null Report data
     */
    public function getWooCommerceReport(string $reportType, array $params = [], bool $useCache = true): ?array
    {
        return $this->makeWooCommerceRequest('GET', "reports/$reportType", $params, $useCache);
    }

    /**
     * @return array<string, array{name: string, topic: string, delivery_url: string}>
     */
    public function ownWooCommerceWebhooks(): array
    {
        return [
            'order_created'   => [
                'name'         => 'Order created',
                'topic'        => 'order.created',
                'delivery_url' => route('webhooks.woo.orders.catch', [
                    'wooCommerceUser' => $this->id
                ]),
            ],
            'product_deleted' => [
                'name'         => 'Product deleted',
                'topic'        => 'product.deleted',
                'delivery_url' => route('webhooks.woo.products.delete', [
                    'wooCommerceUser' => $this->id
                ]),
            ],
        ];
    }

    /**
     * Register one webhook, named by its key in ownWooCommerceWebhooks()
     *
     * @return int|null The webhook ID, or null when the store did not confirm it: it may exist all the same
     */
    public function registerWooCommerceWebhook(string $key): ?int
    {
        return Arr::get($this->createWooCommerceWebhook($this->ownWooCommerceWebhooks()[$key]) ?? [], 'id');
    }

    /**
     * Create a single WooCommerce webhook
     *
     * @param  array  $webhookData  The webhook configuration
     *
     * @return array|null The created webhook data or null on failure
     */
    protected function createWooCommerceWebhook(array $webhookData): ?array
    {
        return $this->makeWooCommerceRequest('POST', 'webhooks', $webhookData);
    }

    /**
     * @param  array<int, int>  $webhookIds  At most 100, the limit WooCommerce sets on a batch
     *
     * @return int How many the store confirmed: it answers a refused one with an error in its place
     */
    public function deleteWooCommerceWebhooks(array $webhookIds): int
    {
        $replies = Arr::get($this->makeWooCommerceRequest('POST', 'webhooks/batch', ['delete' => $webhookIds]) ?? [], 'delete') ?? [];

        return count(Arr::reject($replies, fn ($reply) => Arr::has($reply, 'error')));
    }

    /**
     * The store's webhooks that deliver to this channel, newest first. Some stores serve a cached copy
     * of the list that still shows deleted webhooks, so every read asks with a new query string.
     *
     * @return array<string, array<int, array{id: int, status: string}>>|null By key of ownWooCommerceWebhooks(), null when the store could not be read
     */
    public function listOwnWooCommerceWebhooks(string $status = 'all', bool $stopOnceAllFound = false): ?array
    {
        $ownWebhooks = $this->ownWooCommerceWebhooks();
        $found       = array_fill_keys(array_keys($ownWebhooks), []);
        $page        = 1;
        $nocache     = uniqid();

        do {
            $webhooks = $this->makeWooCommerceRequest('GET', 'webhooks', [
                'status'   => $status,
                'per_page' => 100,
                'page'     => $page++,
                'nocache'  => $nocache,
            ]);

            if (!$this->isOrderList($webhooks)) {
                return null;
            }

            foreach ($webhooks as $webhook) {
                foreach ($ownWebhooks as $key => $ownWebhook) {
                    if (Arr::get($webhook, 'topic') === $ownWebhook['topic'] && Arr::get($webhook, 'delivery_url') === $ownWebhook['delivery_url']) {
                        $found[$key][] = ['id' => (int) $webhook['id'], 'status' => Arr::get($webhook, 'status')];
                    }
                }
            }
        } while (count($webhooks) === 100 && $page <= 100 && !($stopOnceAllFound && !in_array([], $found, true)));

        return $found;
    }

    /**
     * List all registered WooCommerce webhooks
     *
     * @return array List of webhooks
     */
    public function getProductSettings(): array
    {
        return $this->makeWooCommerceRequest('GET', 'settings/products');
    }

    public function getProductWeightSettings(): ?string
    {
        $unit = Arr::get($this->makeWooCommerceRequest('GET', 'settings/products/woocommerce_weight_unit') ?? [], 'value');

        return in_array($unit, ['kg', 'g', 'lbs', 'oz'], true) ? $unit : null;
    }

    /**
     * The currency the store sells in, the one regular_price is read in. Null when the key cannot read the settings.
     */
    public function getStoreCurrencySetting(): ?string
    {
        $code = Arr::get($this->makeWooCommerceRequest('GET', 'settings/general/woocommerce_currency') ?? [], 'value');

        return is_string($code) && preg_match('/^[A-Z]{3}$/', $code) ? $code : null;
    }

    public function getProductDimensionSettings(): ?string
    {
        $unit = Arr::get($this->makeWooCommerceRequest('GET', 'settings/products/woocommerce_dimension_unit') ?? [], 'value');

        return in_array($unit, ['m', 'cm', 'mm', 'in', 'yd'], true) ? $unit : null;
    }

    /**
     * Connected means the store answers with data. Settings is the cheap probe, and when a key
     * cannot read settings the orders list is asked instead, because being able to read orders
     * is what the channel exists for.
     */
    public function checkConnection(): bool
    {
        return $this->checkConnectionWithError()['success'];
    }

    /**
     * Same probe as checkConnection(), but also surfaces the reason for a failed connection
     * instead of collapsing it to a bare bool.
     *
     * @return array{success: bool, message: string|null}
     */
    public function checkConnectionWithError(): array
    {
        $probe = $this->probeConnection();

        return ['success' => $probe['success'], 'message' => $probe['failure']?->customerMessage()];
    }

    /**
     * Same probe, keeping why a store failed. The raw reply is read here because the general
     * request helper reduces a failure to its body and loses the status and the curl error.
     *
     * @return array{success: bool, failure: WooCommerceConnectionFailureEnum|null}
     */
    public function probeConnection(): array
    {
        if (PlatformOutboundGuard::blocks('WooCommerce', 'GET settings')) {
            return ['success' => false, 'failure' => null];
        }

        $failure = null;

        foreach (['settings' => [], 'orders' => ['per_page' => 1]] as $endpoint => $query) {
            $url = $this->getWooCommerceApiUrl().'/'.$endpoint;

            try {
                $response = $this->wooCommerceHttp()
                    ->withOptions(['allow_redirects' => ['track_redirects' => true]])
                    ->get($url, $query);
            } catch (\Exception $e) {
                if (!$e instanceof ConnectionException) {
                    \Sentry::captureException($e);
                }

                $failure = WooCommerceConnectionFailureEnum::fromThrowable($e);

                continue;
            }

            $reply = $response->json() ?? json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $response->body()), true);
            $reply = is_array($reply) ? $reply : null;

            if ($response->successful() && ($endpoint === 'settings' ? $this->isSettingsGroupList($reply) : $this->isOrderList($reply))) {
                return ['success' => true, 'failure' => null];
            }

            $failure = WooCommerceConnectionFailureEnum::fromResponse($response, $url);
        }

        return ['success' => false, 'failure' => $failure];
    }

    protected function isOrderList(?array $result): bool
    {
        return is_array($result) && array_is_list($result) && ($result === [] || Arr::has($result, '0.id'));
    }

    /**
     * A store that answers GET settings sends a list of setting groups, each with an id. Anything
     * else (an error body, an HTML page, a message) means the credentials or the store are not usable.
     */
    protected function isSettingsGroupList(?array $result): bool
    {
        if (!$result || !array_is_list($result)) {
            return false;
        }

        foreach ($result as $group) {
            if (!is_array($group) || !Arr::has($group, 'id')) {
                return false;
            }
        }

        return true;
    }

    public function checkSettings(): array
    {
        try {
            if (!$this->woocommerceApiUrl || !$this->woocommerceConsumerKey || !$this->woocommerceConsumerSecret) {
                $this->initWooCommerceApi();
            }
            return $this->makeWooCommerceRequest('GET', 'settings');
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Check if a product exists and is available in WooCommerce
     *
     * @param  int  $productId  Product ID to check
     *
     * @return bool Whether the product exists and is available
     */
    public function checkPortfolioAvailability(int $productId): bool
    {
        try {
            $product = $this->getWooCommerceProduct($productId, false);

            return !empty($product) && isset($product['status']) && $product['status'] === 'publish';
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Check if a product exists and is available in WooCommerce
     *
     * @param  int  $productId  Product ID to check
     *
     * @return bool Whether the product exists and is available
     */
    public function sendOrderDetailNotification(int $orderId, string $email): array
    {
        return $this->makeWooCommerceRequest('POST', "orders/$orderId/actions/send_email", [
            'template_id' => 'customer_completed_order',
            'email' => $email,
            'force_email_update' => true
        ]);
    }

    public function sendOrderInvoiceNotification(int $orderId, string $email): array
    {
        return $this->makeWooCommerceRequest('POST', "orders/$orderId/actions/send_email", [
            'template_id' => 'customer_invoice',
            'email' => $email,
            'force_email_update' => true
        ]);
    }

    public function createCustomerOrderNote(int $orderId, string $note, bool $isCustomerNote = true): array
    {
        return $this->makeWooCommerceRequest('POST', "orders/$orderId/notes", [
            'note' => $note,
            'customer_note' => $isCustomerNote
        ]);
    }
}
