<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 02 Mar 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Traits;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

trait WithAllegroApiServices
{
    use WithAllegroOAuth;

    public const string RECONNECT_MESSAGE = 'The connection to Allegro has expired. Reconnect the channel to Allegro.';

    public string $allegroApiVersion = 'application/vnd.allegro.public.v1+json';

    public function restApi(string $method = 'GET', array $params = []): PendingRequest
    {
        if ($this->access_token_expire_in < now()->timestamp) {
            $this->refreshAccessToken($this->refresh_token);
        }

        $http = Http::withHeaders([
            'Authorization'  => 'Bearer ' . $this->access_token,
            'Accept'         => $this->allegroApiVersion,
            'Content-Type'   => $this->allegroApiVersion,
            'Accept-Language' => 'en-US',
        ])->baseUrl(config('services.allegro.base_url'));

        if (! empty($params)) {
            $http = $http->withQueryParameters($params);
        }

        return $http;
    }

    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function makeApiRequest(
        string $method,
        string $path,
        array $body = [],
        array $params = []
    ): array {
        try {
            $api = $this->restApi($method, $params);

            $response = match (strtoupper($method)) {
                'GET'    => $api->get($path),
                'POST'   => $api->post($path, $body),
                'PATCH'  => $api->patch($path, $body),
                'PUT'    => $api->put($path, $body),
                'DELETE' => $api->delete($path),
                default  => throw new \Exception("Unsupported HTTP method: $method"),
            };

            $json = $response->json();

            if ($response->failed()) {
                $firstError = Arr::get($json, 'errors.0');
                $errorCode  = Arr::get($firstError, 'code');

                if ($errorCode === 'ProductDuplicate') {
                    $existingId = Arr::get($firstError, 'metadata.existingProductId');
                    if ($existingId) {
                        return ['id' => $existingId, 'existing_product' => true];
                    }
                }

                $errorMessage = Arr::get($firstError, 'userMessage')
                    ?? Arr::get($json, 'error_description')
                    ?? Arr::get($firstError, 'message')
                    ?? 'Unknown Allegro API error';

                return ['message' => $this->withoutAccessToken($errorMessage)];
            }

            return $response->json() ?? [];
        } catch (\Exception $e) {
            return ['message' => $e->getMessage()];
        }
    }

    /**
     * Allegro answers an expired connection with the access token itself in the text. What this
     * returns is stored and shown to the customer, so the token never leaves this trait.
     */
    private function withoutAccessToken(string $message): string
    {
        return preg_match('/access token expired|\beyJ[\w-]{10,}/i', $message) ? self::RECONNECT_MESSAGE : $message;
    }

    /**
     * Allegro takes only h1, h2, p, ul and ol at the top level, li inside lists and b inside p, all without attributes.
     */
    public function sanitizeAllegroDescription(?string $content, ?string $locale = null): string
    {
        $description = $content ? $this->allegroDescriptionBlocks($content) : '';

        return $description ?: '<p>'.__('No description available', [], $locale).'</p>';
    }

    private function allegroDescriptionBlocks(string $html): string
    {
        $document = HTMLDocument::createFromString('<body>'.str_replace('<\/', '</', $html).'</body>', LIBXML_NOERROR, 'UTF-8');

        $blocks    = [];
        $paragraph = '';

        $this->collectAllegroDescriptionBlocks($document->body, false, $blocks, $paragraph);
        $this->closeAllegroParagraph($blocks, $paragraph);

        return implode('', $blocks);
    }

    /**
     * @param array<int, string> $blocks
     */
    private function collectAllegroDescriptionBlocks(Node $parent, bool $bold, array &$blocks, string &$paragraph): void
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof Text) {
                $text = htmlspecialchars(preg_replace('/[ \t\r\n]+/', ' ', $node->data), ENT_NOQUOTES);
                $paragraph .= $bold && mb_trim($text) !== '' ? "<b>$text</b>" : $text;

                continue;
            }

            if (!$node instanceof Element || in_array($node->localName, ['script', 'style'], true)) {
                continue;
            }

            switch ($node->localName) {
                case 'br':
                    $paragraph .= ' ';
                    break;
                case 'h1':
                case 'h2':
                case 'h3':
                case 'h4':
                case 'h5':
                case 'h6':
                    $this->closeAllegroParagraph($blocks, $paragraph);
                    $tag = $node->localName === 'h1' ? 'h1' : 'h2';
                    if ($text = $this->allegroPlainText($node)) {
                        $blocks[] = "<$tag>$text</$tag>";
                    }
                    break;
                case 'ul':
                case 'ol':
                    $this->closeAllegroParagraph($blocks, $paragraph);
                    $items = collect($node->childNodes)
                        ->map(fn (Node $item) => $this->allegroPlainText($item))
                        ->filter(fn (string $text) => $text !== '')
                        ->map(fn (string $text) => "<li>$text</li>")
                        ->implode('');
                    if ($items) {
                        $blocks[] = "<$node->localName>$items</$node->localName>";
                    }
                    break;
                case 'p':
                case 'div':
                case 'li':
                case 'blockquote':
                case 'section':
                case 'article':
                case 'table':
                case 'tr':
                    $this->closeAllegroParagraph($blocks, $paragraph);
                    $this->collectAllegroDescriptionBlocks($node, $bold, $blocks, $paragraph);
                    $this->closeAllegroParagraph($blocks, $paragraph);
                    break;
                default:
                    $this->collectAllegroDescriptionBlocks($node, $bold || in_array($node->localName, ['b', 'strong'], true), $blocks, $paragraph);
                    $paragraph .= in_array($node->localName, ['td', 'th'], true) ? ' ' : '';
            }
        }
    }

    /**
     * @param array<int, string> $blocks
     */
    private function closeAllegroParagraph(array &$blocks, string &$paragraph): void
    {
        $text = mb_trim(preg_replace('/ {2,}/', ' ', str_replace('</b><b>', '', $paragraph)));

        if ($text !== '') {
            $blocks[] = "<p>$text</p>";
        }

        $paragraph = '';
    }

    private function allegroPlainText(Node $node): string
    {
        $blocks    = [];
        $paragraph = '';

        if ($node instanceof Text) {
            $paragraph = htmlspecialchars($node->data, ENT_NOQUOTES);
        } else {
            $this->collectAllegroDescriptionBlocks($node, false, $blocks, $paragraph);
        }

        $this->closeAllegroParagraph($blocks, $paragraph);

        return mb_trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(['</p>', '</li>', '</h1>', '</h2>'], ' ', implode('', $blocks)))));
    }

    // -------------------------------------------------------------------------
    // Offers
    // -------------------------------------------------------------------------

    public function getOffers(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/sale/offers', [], $params);
    }

    public function getOffer(string $offerId): array
    {
        return $this->makeApiRequest('GET', "/sale/product-offers/$offerId");
    }

    public function getOfferResponse(string $offerId): Response
    {
        return $this->restApi()->get("/sale/product-offers/$offerId");
    }

    public function getOfferPublicationTasks(string $commandId): array
    {
        return $this->makeApiRequest('GET', "/sale/offer-publication-commands/$commandId/tasks");
    }

    public function createOffer(array $offerData): array
    {
        return $this->makeApiRequest('POST', '/sale/product-offers', $offerData);
    }

    public function updateOffer(string $offerId, array $offerData): array
    {
        return $this->makeApiRequest('PATCH', "/sale/product-offers/$offerId", $offerData);
    }

    public function deleteOffer(string $offerId): array
    {
        return $this->makeApiRequest('DELETE', "/sale/offers/$offerId");
    }

    public function changeOfferPrice(string $offerId, string $commandId, string $amount, string $currency = 'PLN'): array
    {
        return $this->makeApiRequest('PUT', "/offers/$offerId/change-price-commands/$commandId", [
            'id'    => $commandId,
            'input' => [
                'buyNowPrice' => [
                    'amount'   => $amount,
                    'currency' => $currency,
                ],
            ],
        ]);
    }

    public function publishOffers(string $commandId, array $offerIds, string $action = 'ACTIVATE'): array
    {
        return $this->makeApiRequest('PUT', "/sale/offer-publication-commands/$commandId", [
            'offerCriteria' => [
                [
                    'offers' => array_map(fn ($id) => ['id' => $id], $offerIds),
                    'type'   => 'CONTAINS_OFFERS',
                ],
            ],
            'publication' => ['action' => $action],
        ]);
    }

    public function getOfferEvents(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/sale/offer-events', [], $params);
    }

    // -------------------------------------------------------------------------
    // Products
    // -------------------------------------------------------------------------

    public function searchProducts(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/sale/products', [], $params);
    }

    public function proposeProduct(array $attributes = []): array
    {
        return $this->makeApiRequest('POST', '/sale/product-proposals', $attributes);
    }

    public function getProduct(string $productId): array
    {
        return $this->makeApiRequest('GET', "/sale/products/$productId");
    }

    public function uploadOfferImage(string $imageUrl): array
    {
        return $this->makeApiRequest('POST', '/sale/images', [
            'url' => $imageUrl,
        ]);
    }

    public function uploadOfferAttachment(string $fileName, string $type): array
    {
        return $this->makeApiRequest('POST', '/sale/offer-attachments', [
            'name' => $fileName,
            'type' => $type,
        ]);
    }

    // -------------------------------------------------------------------------
    // Orders
    // -------------------------------------------------------------------------

    public function getOrders(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/order/checkout-forms', [], $params);
    }

    public function getOrder(string $orderId): array
    {
        return $this->makeApiRequest('GET', "/order/checkout-forms/$orderId");
    }

    public function getOrderEvents(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/order/events', [], $params);
    }

    public function getOrderEventsStats(): array
    {
        return $this->makeApiRequest('GET', '/order/event-stats');
    }

    public function setOrderFulfilled(string $orderId): array
    {
        return $this->makeApiRequest('PUT', "/order/checkout-forms/$orderId/fulfillment", [
            'status' => 'SENT',
        ]);
    }

    public function setOrderCancelled(string $orderId): array
    {
        return $this->makeApiRequest('PUT', "/order/checkout-forms/$orderId/fulfillment", [
            'status' => 'CANCELLED',
        ]);
    }

    public function addOrderTracking(string $orderId, array $shipmentData): array
    {
        return $this->makeApiRequest('POST', "/order/checkout-forms/$orderId/shipments", [
            'carrierId'      => Arr::get($shipmentData, 'carrier_id'),
            'waybill'        => Arr::get($shipmentData, 'waybill'),
            'carrierName'    => Arr::get($shipmentData, 'carrier_name'),
            'lineItems'      => Arr::get($shipmentData, 'line_items')
        ]);
    }

    public function getCarriers(): array
    {
        return $this->makeApiRequest('GET', "/order/carriers");
    }

    public function getParcelTrackingNumbers(string $orderId): array
    {
        return $this->makeApiRequest('GET', "/order/checkout-forms/$orderId/parcel-tracking-numbers");
    }

    public function getOrderInvoices(string $orderId): array
    {
        return $this->makeApiRequest('GET', "/order/checkout-forms/$orderId/invoices");
    }

    public function uploadOrderInvoice(string $orderId, array $invoiceData): array
    {
        return $this->makeApiRequest('POST', "/order/checkout-forms/$orderId/invoices", $invoiceData);
    }

    // -------------------------------------------------------------------------
    // Payments & Refunds
    // -------------------------------------------------------------------------

    public function getPaymentOperations(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/payments/payment-operations', [], $params);
    }

    public function initiateRefund(string $paymentId, array $refundData): array
    {
        return $this->makeApiRequest('POST', "/payments/refunds", array_merge(
            ['payment' => ['id' => $paymentId]],
            $refundData
        ));
    }

    // -------------------------------------------------------------------------
    // Shipments (Wysyłam z Allegro)
    // -------------------------------------------------------------------------

    public function getDeliveryServices(): array
    {
        return $this->makeApiRequest('GET', '/shipment-management/delivery-services');
    }

    public function createShipment(array $shipmentData): array
    {
        return $this->makeApiRequest('POST', '/shipment-management/shipments', $shipmentData);
    }

    public function getShipment(string $commandId): array
    {
        return $this->makeApiRequest('GET', "/shipment-management/shipments/creation-commands/$commandId");
    }

    public function getShipmentLabels(array $shipmentIds): array
    {
        return $this->makeApiRequest('POST', '/shipment-management/labels', [
            'shipmentIds' => $shipmentIds,
        ]);
    }

    public function cancelShipment(string $shipmentId): array
    {
        return $this->makeApiRequest('POST', "/shipment-management/shipments/$shipmentId/cancel");
    }

    // -------------------------------------------------------------------------
    // Post-Purchase Issues (Disputes & Claims)
    // -------------------------------------------------------------------------

    public function getPostPurchaseIssues(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/order/post-buy-issues', [], $params);
    }

    public function getPostPurchaseIssue(string $issueId): array
    {
        return $this->makeApiRequest('GET', "/order/post-buy-issues/$issueId");
    }

    public function getIssueMessages(string $issueId): array
    {
        return $this->makeApiRequest('GET', "/order/post-buy-issues/$issueId/messages");
    }

    public function addIssueMessage(string $issueId, string $text, array $attachments = []): array
    {
        return $this->makeApiRequest('POST', "/order/post-buy-issues/$issueId/messages", [
            'text'        => $text,
            'attachments' => $attachments,
        ]);
    }

    // -------------------------------------------------------------------------
    // Delivery / Shipping Rates
    // -------------------------------------------------------------------------

    public function getShippingRates(): array
    {
        return $this->makeApiRequest('GET', '/sale/shipping-rates');
    }

    public function getDeliveryMethods(): array
    {
        return $this->makeApiRequest('GET', '/sale/delivery-methods');
    }

    public function getDeliverySettings(): array
    {
        return $this->makeApiRequest('GET', '/sale/delivery-settings');
    }

    // -------------------------------------------------------------------------
    // After-Sales Services
    // -------------------------------------------------------------------------

    public function getReturnPolicies(): array
    {
        return $this->makeApiRequest('GET', '/after-sales-service-conditions/return-policies');
    }

    public function getWarranties(): array
    {
        return $this->makeApiRequest('GET', '/after-sales-service-conditions/warranties');
    }

    // -------------------------------------------------------------------------
    // User / Account
    // -------------------------------------------------------------------------

    public function getUserInfo(): array
    {
        return $this->makeApiRequest('GET', '/me');
    }

    public function getMarketplaces(): array
    {
        return $this->makeApiRequest('GET', '/marketplaces');
    }

    // -------------------------------------------------------------------------
    // Message Centre
    // -------------------------------------------------------------------------

    public function getMessageThreads(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/messaging/threads', [], $params);
    }

    public function getMessageThread(string $threadId): array
    {
        return $this->makeApiRequest('GET', "/messaging/threads/$threadId");
    }

    public function getThreadMessages(string $threadId, array $params = []): array
    {
        return $this->makeApiRequest('GET', "/messaging/threads/$threadId/messages", [], $params);
    }

    public function sendMessage(string $threadId, string $text, array $attachments = []): array
    {
        return $this->makeApiRequest('POST', "/messaging/threads/$threadId/messages", [
            'text'        => $text,
            'attachments' => $attachments,
        ]);
    }

    public function markThreadAsRead(string $threadId): array
    {
        return $this->makeApiRequest('PUT', "/messaging/threads/$threadId/read", [
            'read' => true,
        ]);
    }

    // -------------------------------------------------------------------------
    // Categories
    // -------------------------------------------------------------------------

    public function getProductByEan(string $ean): array
    {
        return $this->makeApiRequest('GET', '/sale/products', [], [
            'mode' => "GTIN",
            'phrase' => $ean
        ]);
    }

    public function getCategories(array $params = []): array
    {
        return $this->makeApiRequest('GET', '/sale/categories', [], $params);
    }

    public function getCategory(string $categoryId): array
    {
        return $this->makeApiRequest('GET', "/sale/categories/$categoryId");
    }

    public function getCategoryParameters(string $categoryId): array
    {
        return $this->makeApiRequest('GET', "/sale/categories/$categoryId/parameters");
    }

    public function getRecommendedCategory(string $name): array
    {
        return $this->makeApiRequest('GET', "/sale/matching-categories", [], [
            'name' => $name
        ]);
    }

    public function createShippingRates(array $data): array
    {
        return $this->makeApiRequest('POST', '/sale/shipping-rates', [
            'id' => Str::uuid(),
            'name'  => Arr::get($data, 'name', 'Default shipping rates'),
            'type'  => Arr::get($data, 'type', 'PHYSICAL'),
            'dispatchCountry' => Arr::get($data, 'dispatchCountry'),
            'rates' => Arr::get($data, 'rates', []),
        ]);
    }

    public function createResponsibleProducer(array $data): array
    {
        return $this->makeApiRequest('POST', '/sale/responsible-producers', $data);
    }

    public function createResponsiblePerson(array $data): array
    {
        return $this->makeApiRequest('POST', '/sale/responsible-persons', $data);
    }

    public function createReturnPolicy(array $data): array
    {
        $data = [
            'name'             => Arr::get($data, 'name', 'Default return policy'),
            'isFulfillment' => false,
            'availability'     => [
                'range' => 'FULL'
            ],
            'returnCost'       => [
                'coveredBy' => Arr::get($data, 'return_cost_covered_by', 'SELLER'),
            ],
            'address'          => [
                'name'        => Arr::get($data, 'address.name'),
                'street'      => Arr::get($data, 'address.street'),
                'city'        => Arr::get($data, 'address.city'),
                'postCode'    => Arr::get($data, 'address.post_code'),
                'countryCode' => Arr::get($data, 'address.country_code', 'PL'),
            ],
            'withdrawalPeriod' => "P14D",
            'options' => [
                'cashOnDeliveryNotAllowed' => true,
                'freeAccessoriesReturnRequired' => false,
                'refundLoweredByReceivedDiscount' => false,
                'businessReturnAllowed' => false,
                'collectBySellerOnly' => false
            ]
        ];

        return $this->makeApiRequest('POST', '/after-sales-service-conditions/return-policies', $data);
    }
}
