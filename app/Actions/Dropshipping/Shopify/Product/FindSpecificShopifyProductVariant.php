<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Jul 2025 17:40:53 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Product;

use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\ShopifyUser;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

class FindSpecificShopifyProductVariant
{
    use AsAction;


    public function handle(CustomerSalesChannel $customerSalesChannel, string $productId): ?array
    {
        /** @var ShopifyUser $shopifyUser */
        $shopifyUser = $customerSalesChannel->user;

        if (!$shopifyUser) {
            return null;
        }

        $client = $shopifyUser->getShopifyClient(true); // Get GraphQL client

        if (!$client) {
            return null;
        }

        try {
            $query = <<<'QUERY'
            query ProductVariantsList($productId: ID!) {
              product(id: $productId) {
                variants(first: 10) {
                  edges {
                    node {
                      id
                      title
                      price
                      compareAtPrice
                      taxable
                      showUnitPrice
                      unitPriceMeasurement {
                        quantityUnit
                        quantityValue
                        referenceUnit
                        referenceValue
                      }
                      selectedOptions {
                        name
                        value
                      }
                      product {
                        id
                        title
                        hasOnlyDefaultVariant
                      }
                    }
                  }
                }
              }
            }
            QUERY;

            $variables = [
                'productId' => $productId
            ];

            // Make the GraphQL request
            $response = $client->request($query, $variables);

            if (!empty($response['errors']) || !isset($response['body'])) {
                $errorMessage = 'Error in API response: '.json_encode($response['errors'] ?? []);
                Log::info("Variant search failed: channel: $customerSalesChannel->id  product ID: $productId  ".$errorMessage);
                return null;
            }

            $body = $response['body']->toArray();

            $variants = Arr::get($body, 'data.product.variants.edges', []);
            $variant  = Arr::get($variants, '0.node');

            if (!$variant) {
                return null;
            }

            $isOnlyVariantWithOptions = count($variants) === 1 && Arr::get($variant, 'product.hasOnlyDefaultVariant') === false;

            return [
                'id' => $variant['id'],
                'title' => $variant['title'],
                'price' => $variant['price'],
                'compare_at_price' => Arr::get($variant, 'compareAtPrice'),
                'options_to_keep' => $isOnlyVariantWithOptions ? Arr::get($variant, 'selectedOptions', []) : [],
                'settings_to_keep' => $this->settingsToKeep($variant)
            ];
        } catch (\Exception $e) {
            Log::error("Exception in variant search: ".$e->getMessage());
            return null;
        }
    }

    public function getCommandSignature(): string
    {
        return 'shopify:find-variant {customerSalesChannel} {productId}';
    }

    /**
     * What the merchant set on the variant and our own variant has to carry when it replaces it: a variant created
     * without these fields is taxed and has no unit price.
     *
     * @return array<string, mixed>
     */
    private function settingsToKeep(array $variant): array
    {
        $settings = [];

        if (Arr::get($variant, 'taxable') !== null) {
            $settings['taxable'] = $variant['taxable'];
        }

        $measurement = Arr::only(Arr::get($variant, 'unitPriceMeasurement') ?? [], ['quantityUnit', 'quantityValue', 'referenceUnit', 'referenceValue']);

        if (count(array_filter($measurement)) === 4 && !in_array('UNKNOWN', $measurement, true)) {
            $settings['unitPriceMeasurement'] = $measurement;
            $settings['showUnitPrice']        = (bool) Arr::get($variant, 'showUnitPrice', true);
        }

        return $settings;
    }

    public function asCommand(Command $command): void
    {
        $customerSalesChannel = CustomerSalesChannel::where('slug', $command->argument('customerSalesChannel'))->first();

        if (!$customerSalesChannel) {
            $command->error("Customer sales channel not found");
            return;
        }

        $shopifyUser = $customerSalesChannel->user;
        $productId = $command->argument('productId');

        if (!$shopifyUser) {
            $command->error("Shopify user not found");
            return;
        }

        $variant = $this->handle($customerSalesChannel, $productId);
        dd($variant);
    }
}
