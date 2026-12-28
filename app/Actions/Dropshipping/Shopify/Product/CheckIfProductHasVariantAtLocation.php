<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2025 08:10:53 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Product;

use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class CheckIfProductHasVariantAtLocation
{
    use AsAction;

    public function handle(ShopifyUser $shopifyUser, ?string $productId, ?string $variantId = null, bool $onlyThisVariant = false): array
    {
        $result = [
            'exist' => false,
            'error' => false
        ];

        if (!$productId) {
            return $result;
        }

        if (!CheckIfShopifyProductIDIsValid::run($productId)) {
            return $result;
        }


        if (!$shopifyUser->shopify_location_id) {
            Log::error("No location ID found for Shopify user");

            return $result;
        }

        $client = $shopifyUser->getShopifyClient(true); // Get GraphQL client

        if (!$client) {
            Log::error("Failed to initialize Shopify GraphQL client");

            data_set($result, 'error', true);

            return $result;
        }

        try {
            // GraphQL query to get product variants with inventory at the specified location
            $query = <<<'QUERY'
            query getProductInventoryAtLocation($productId: ID!, $locationId: ID!) {
              product(id: $productId) {
                variants(first: 50) {
                  edges {
                    node {
                      id
                      inventoryItem {
                        inventoryLevel(locationId: $locationId) {
                          id
                        }
                      }
                    }
                  }
                }
              }
            }
            QUERY;

            // Prepare variables for the query
            $variables = [
                'productId'  => $productId,
                'locationId' => $shopifyUser->shopify_location_id
            ];

            // Make the GraphQL request
            $response = $client->request($query, $variables);

            if (!empty($response['errors']) || !isset($response['body'])) {
                data_set($result, 'error', true);
                data_set($result, 'throttled', StoreShopifyProduct::isThrottle([$response['errors'] ?? null, $response['body'] ?? null]));

                return $result;
            }

            $body = $response['body']->toArray();


            if (Arr::has($body, 'data.product')) {
                data_set($result, 'error', false);
            } else {
                data_set($result, 'error', true);
            }


            // Check if product data exists in the response
            if (!isset($body['data']['product']) || !isset($body['data']['product']['variants']['edges'])) {
                return $result;
            }

            $variantEdges    = $body['data']['product']['variants']['edges'];
            $ownVariantEdges = array_filter($variantEdges, fn (array $edge) => $variantId && Arr::get($edge, 'node.id') === $variantId);

            foreach ($onlyThisVariant ? $ownVariantEdges : ($ownVariantEdges ?: $variantEdges) as $edge) {
                $variant = $edge['node'];
                if (isset($variant['inventoryItem']['inventoryLevel']['id']) && $variant['inventoryItem']['inventoryLevel']['id']) {
                    data_set($result, 'exist', true);

                    return $result;
                }
            }

            return $result;
        } catch (\Exception) {
            data_set($result, 'error', true);

            return $result;
        }
    }
}
