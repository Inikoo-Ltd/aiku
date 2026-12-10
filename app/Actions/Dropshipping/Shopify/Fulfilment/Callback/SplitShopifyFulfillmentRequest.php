<?php

namespace App\Actions\Dropshipping\Shopify\Fulfilment\Callback;

use App\Actions\Dropshipping\Shopify\Fulfilment\Webhooks\CreateFulfilmentOrderFromShopify;
use App\Actions\Dropshipping\Shopify\WithShopifyApi;
use App\Actions\Dropshipping\Shopify\WithShopifyPortfolioMatching;
use App\Actions\Ordering\Order\WithOrderForbiddenCountryCheck;
use App\Actions\OrgAction;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Helpers\Address;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Sentry;

class SplitShopifyFulfillmentRequest extends OrgAction
{
    use WithShopifyApi;
    use WithShopifyPortfolioMatching;
    use WithOrderForbiddenCountryCheck;

    /**
     * @throws \Throwable
     */
    public function handle(
        ShopifyUser $shopifyUser,
        array $fulfillmentOrder
    ): array {
        try {
            $lineItems = $fulfillmentOrder['lineItems']['edges'];

            $fulfillmentOrderItemsDefined = [];
            $unmatchedLineItems           = [];
            foreach ($lineItems as $fulfillmentOrderItems) {
                $lineItem = $fulfillmentOrderItems['node'];

                $portfolio = $this->matchShopifyLineItemToPortfolio(
                    $shopifyUser->customerSalesChannel,
                    Arr::get($lineItem, 'lineItem.product.id'),
                    Arr::get($lineItem, 'lineItem.variant.id'),
                    Arr::get($lineItem, 'sku'),
                    healPlatformIds: $shopifyUser->customer->is_dropshipping || !$shopifyUser->customer->is_fulfilment
                );

                if (!$portfolio) {
                    $unmatchedLineItems[] = [
                        'sku'                => Arr::get($lineItem, 'sku'),
                        'product_id'         => Arr::get($lineItem, 'lineItem.product.id'),
                        'product_variant_id' => Arr::get($lineItem, 'lineItem.variant.id'),
                    ];

                    continue;
                }

                $fulfillmentOrderItemsDefined[] = [
                    'id' => $lineItem['id'],
                    'quantity' => $lineItem['remainingQuantity']
                ];
            }

            if ($unmatchedLineItems) {
                Log::info(
                    'Shopify fulfillment request has line items outside the portfolio of customer sales channel '
                    .$shopifyUser->customer_sales_channel_id.': '.json_encode($unmatchedLineItems)
                );
            }

            $destination = isset($fulfillmentOrder['destination']);

            if ($destination && $bannedDelivery = $this->getBannedDestination($shopifyUser, $fulfillmentOrder['destination'])) {
                $bannedDelivery['platform_rejected'] = RejectShopifyFulfillmentRequest::run($shopifyUser, $fulfillmentOrder['id'], $bannedDelivery['reason']);

                $this->storeDeclinedOrder($shopifyUser, $fulfillmentOrder, $bannedDelivery['reason'], $bannedDelivery);

                return ['error' => $bannedDelivery['reason']];
            }

            if (count($fulfillmentOrderItemsDefined) === count($lineItems) && $destination) {
                return $fulfillmentOrder;
            }

            $rejectMsg = __("The items can't be fulfilled because you don't have the items in your portfolio.");

            if (! $destination) {
                $rejectMsg = __("Order don't have shipping information");
            }

            RejectShopifyFulfillmentRequest::run($shopifyUser, $fulfillmentOrder['id'], $rejectMsg);

            if (! $destination || count($fulfillmentOrderItemsDefined) === 0) {
                $this->storeDeclinedOrder($shopifyUser, $fulfillmentOrder, $rejectMsg);

                return ['error' => $rejectMsg];
            }

            $fulfillmentOrderSplits = [
                [
                    'fulfillmentOrderId' => $fulfillmentOrder['id'],
                    'fulfillmentOrderLineItems' => $fulfillmentOrderItemsDefined
                ]
            ];

            $mutation = <<<'MUTATION'
            mutation fulfillmentOrderSplit(
                $fulfillmentOrderSplits: [FulfillmentOrderSplitInput!]!
            ) {
                fulfillmentOrderSplit(
                    fulfillmentOrderSplits: $fulfillmentOrderSplits
                ) {
                    fulfillmentOrderSplits {
                        fulfillmentOrder {
                            id
                            lineItems(first: 50) { edges { node { id } } }
                        }
                        remainingFulfillmentOrder {
                            id
                            lineItems(first: 50) { edges { node { id } } }
                        }
                        replacementFulfillmentOrder {
                            id
                            lineItems(first: 50) { edges { node { id } } }
                        }
                    }
                    userErrors {
                        field
                        message
                    }
                }
            }
            MUTATION;

            $variables = [
                'fulfillmentOrderSplits' => $fulfillmentOrderSplits
            ];

            list($status, $response) = $this->doPost($shopifyUser, $mutation, $variables);

            if (!$status) {
                return ['error' => $response];
            }

            $body = $response['body']->toArray();

            $splitResult = Arr::get($body, 'data.fulfillmentOrderSplit.fulfillmentOrderSplits.0', []);
            $matchedFulfillmentOrderId = $this->getMatchedFulfillmentOrderId($splitResult, array_column($fulfillmentOrderItemsDefined, 'id'));

            if (!$matchedFulfillmentOrderId) {
                Sentry::captureMessage('Shopify split of '.$fulfillmentOrder['id'].' left no fulfilment order holding the matched lines: '.json_encode(Arr::get($body, 'data.fulfillmentOrderSplit')));

                return [];
            }

            ReSubmitShopifyFulfillmentRequest::run($shopifyUser, $matchedFulfillmentOrderId);

            return [];
        } catch (\Exception $e) {
            Sentry::captureException($e);

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Shopify does not document which split result keeps the lines sent to the split, and resubmitting
     * remainingFulfillmentOrder blindly once left the matched lines unrequested (PRE-187). Fulfilment
     * order line ids survive the split, so the order holding only matched lines is the one to resubmit.
     */
    protected function getMatchedFulfillmentOrderId(array $splitResult, array $matchedLineIds): ?string
    {
        foreach (['remainingFulfillmentOrder', 'fulfillmentOrder', 'replacementFulfillmentOrder'] as $field) {
            $lineIds = Arr::pluck(Arr::get($splitResult, $field.'.lineItems.edges', []), 'node.id');

            if ($lineIds && !array_diff($lineIds, $matchedLineIds)) {
                return Arr::get($splitResult, $field.'.id');
            }
        }

        return null;
    }

    /**
     * A request declined in Shopify used to leave nothing in AW, so the customer saw no order and had
     * to dig through Shopify to learn why (HELP-3151). The declined order is now imported as a
     * cancelled order carrying the same reason Shopify was given; a new request for the same
     * fulfilment order, once the customer has fixed it, replaces the placeholder.
     */
    protected function storeDeclinedOrder(ShopifyUser $shopifyUser, array $fulfillmentOrder, string $rejectMsg, ?array $bannedDelivery = null): void
    {
        if (!$shopifyUser->customer->is_dropshipping) {
            return;
        }

        CreateFulfilmentOrderFromShopify::run($shopifyUser, array_merge($fulfillmentOrder, array_filter([
            'declined_reason' => $rejectMsg,
            'banned_delivery' => $bannedDelivery,
        ])));
    }

    /**
     * A request to a country the shop does not deliver to is declined whole, never split: the
     * merchant keeps the order in their store and decides what to tell their customer, while
     * cancelling it there ourselves could refund it behind their back (HELP-4392).
     */
    protected function getBannedDestination(ShopifyUser $shopifyUser, array $destination): ?array
    {
        if (!$shopifyUser->customer->is_dropshipping) {
            return null;
        }

        return $this->getBannedDelivery($shopifyUser->customer->shop, new Address([
            'country_code' => Arr::get($destination, 'countryCode'),
            'postal_code'  => Arr::get($destination, 'zip'),
        ]));
    }
}
