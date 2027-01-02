<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Jul 2025 08:28:03 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Shopify\Product;

use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\RetinaAction;
use App\Actions\Traits\HasBucketAttachment;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\ShopifyUser;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Sentry;

class StoreShopifyProduct extends RetinaAction
{
    use WithActionUpdate;
    use WithPortfolioErrorResponse;
    use HasBucketAttachment;

    private const int SKU_LOOKUP_PAGES = 5;

    public const string ALREADY_IN_STORE_MESSAGE_START = 'Your Shopify store already has a product with the sku ';

    public const string UNVERIFIED_MESSAGE = 'Could not check whether this product is already in Shopify, nothing was created to avoid a duplicate';

    private bool $lookUpWasThrottled = false;

    /**
     * Shopify's rate limit says nothing about the product: the same upload goes through a little later, so a
     * queued upload is put back instead of recorded as the result. Any other refusal is final.
     */
    public static function isThrottle(mixed $refusal): bool
    {
        return Str::contains(Str::lower(is_string($refusal) ? $refusal : (string) json_encode($refusal)), ['throttled', 'calls per second']);
    }

    public function handle(Portfolio $portfolio, array $productData = []): array
    {
        if ($portfolio->isShopifyVariantAdopted()) {
            return [false, 'This portfolio is linked to a variant the merchant already had, a product is never created for it'];
        }

        $lock = Cache::lock('shopify-product-upload:'.$portfolio->id, 300);

        if (!$lock->get()) {
            return [false, 'This product is already being uploaded to Shopify'];
        }

        try {
            return $this->upload($portfolio->refresh(), $productData);
        } finally {
            $lock->release();
        }
    }

    private function upload(Portfolio $portfolio, array $productData): array
    {

        /** @var ?ShopifyUser $shopifyUser */
        $shopifyUser = $portfolio->customerSalesChannel?->user;
        $website     = $portfolio->customerSalesChannel?->shop?->website;

        if (!$shopifyUser) {
            $errorMessage = 'The channel of this product is no longer connected to a Shopify store';

            if ($portfolio->customerSalesChannel) {
                StorePlatformPortfolioLog::run($portfolio, [
                    'type'     => PlatformPortfolioLogsTypeEnum::UPLOAD,
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => $errorMessage
                ]);
            }

            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($errorMessage)
            ]);

            return [false, $errorMessage];
        }

        $client = $shopifyUser->getShopifyClient(true); // Get GraphQL client

        $logs = StorePlatformPortfolioLog::run($portfolio, [
            'type' => PlatformPortfolioLogsTypeEnum::UPLOAD
        ]);

        if (!$client) {
            $errorMessage = 'Failed to initialize Shopify GraphQL client';
            Log::error($errorMessage);

            UpdatePlatformPortfolioLog::run($logs, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $errorMessage
            ]);

            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($errorMessage)
            ]);

            return [false, $errorMessage];
        }

        UpdatePortfolio::run($portfolio, [
            'errors_response' => null
        ]);

        $productExistsInShopify = CheckIfProductExistsInShopify::run($shopifyUser, $portfolio->platform_product_id);

        if ($productExistsInShopify['error']) {
            $this->lookUpWasThrottled = $productExistsInShopify['throttled'] ?? false;

            return $this->refuseUnverifiedUpload($portfolio, $logs);
        }

        if ($productExistsInShopify['exist']) {
            $variantAtLocation = CheckIfProductHasVariantAtLocation::run($shopifyUser, $portfolio->platform_product_id, $portfolio->platform_product_variant_id, true);

            if ($variantAtLocation['error']) {
                $this->lookUpWasThrottled = $variantAtLocation['throttled'] ?? false;

                return $this->refuseUnverifiedUpload($portfolio, $logs);
            }

            if ($variantAtLocation['exist']) {
                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::OK
                ]);

                return [true, $this->formatProductResponse(['id' => $portfolio->platform_product_id])];
            }

            return $this->storeVariant($portfolio, $logs, ['id' => $portfolio->platform_product_id]);
        }

        if (!$this->portfolioHasSkuOrRecordWhyNot($portfolio)) {
            UpdatePlatformPortfolioLog::run($logs, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => self::NO_SKU_MESSAGE
            ]);

            return [false, self::NO_SKU_MESSAGE];
        }

        $listedWithSku = $this->unlinkedListingCarryingSku($client, $portfolio);

        if ($listedWithSku === false) {
            return $this->refuseUnverifiedUpload($portfolio, $logs);
        }

        if ($listedWithSku) {
            $errorMessage = self::ALREADY_IN_STORE_MESSAGE_START.$portfolio->sku.' ('.Str::lower($listedWithSku['status']).', '.$listedWithSku['handle'].'). Match this product to it instead of uploading a new one';
            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($errorMessage)
            ]);
            UpdatePlatformPortfolioLog::run($logs, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $errorMessage
            ]);

            return [false, $errorMessage];
        }

        /** @var Product $product */
        $product = $portfolio->item;


        $media = [];

        foreach ($product->orderedImages() as $image) {
            $media[] = [
                'originalSource'   => GetImgProxyUrl::run($image->getImage()->extension('jpg')->resize(2048, 2048)),
                'mediaContentType' => 'IMAGE'
            ];
        }


        try {
            // GraphQL mutation to create a product
            $mutation = <<<'MUTATION'
            mutation productCreate($product: ProductInput!, $media: [CreateMediaInput!]) {
              productCreate(input: $product, media: $media) {
                product {
                  id
                  title
                  handle
                  descriptionHtml
                  productType
                  vendor
                  tags
                  options {
                        id
                        name
                        position
                        optionValues {
                            id
                            name
                            hasVariants
                        }
                    }
                  variants(first: 10) {
                    edges {
                      node {
                        id
                        price
                        sku
                        barcode
                        inventoryQuantity
                      }
                    }
                  }
                }
                userErrors {
                  field
                  message
                }
              }
            }
            MUTATION;


            $customAttributes     = [];
            $tradeUnitAttachments = Arr::get($this->getAttachmentData($product), 'public', []);
            foreach ($tradeUnitAttachments as $key => $tradeUnitAttachment) {
                /** @var array{id: int, ulid: string}|null $attachment */
                $attachment = Arr::get($tradeUnitAttachment, 'attachment');

                if ($attachment) {
                    $customAttributes[] = [
                        'id'     => (string) $attachment['id'],
                        'name'   => '<strong>'.Arr::get($tradeUnitAttachment, 'label').'</strong>',
                        'option' => '<a href="https://'.$website?->domain.'/attachment/'.$attachment['ulid'].'/download'.'">'.
                            Arr::get($tradeUnitAttachment, 'label').'</a>'
                    ];
                }
            }

            $attachmentLinks = '';
            foreach ($customAttributes as $attr) {
                $attachmentLinks .= $attr['name'].': '.$attr['option'].'<br>';
            }

            $description = '<br><br>'.$attachmentLinks;

            // Prepare variables for the mutation
            $channel = $portfolio->customerSalesChannel;
            [$title, $mainDescription] = $channel->productTextsLocale()
                ? [$portfolio->customer_product_name ?: $channel->productText($product, 'name'), $portfolio->customer_description ?: $channel->productText($product, 'description')]
                : [$product->name, $product->description];

            $variables = [
                'product' => [
                    'title'           => $title,
                    'handle'          => Str::slug($title).substr(now()->timestamp, -3),
                    'descriptionHtml' => $mainDescription.' '.$channel->productText($product, 'description_extra').' '.$description,
                    'productType'     => $product->family?->name,
                    'vendor'          => $product->shop->name,
                    'tags'            => $product->tags()->pluck('name')->toArray()
                ],
                'media'   => $media,
            ];

            Arr::forget($productData, ['customer_price', 'customer_product_name', 'customer_description']);

            // Merge any additional product data
            if (!empty($productData)) {
                $variables['product'] = array_merge($variables['product'], $productData);
            }


            // Make the GraphQL request
            $response = $client->request($mutation, $variables);

            if (!empty($response['errors']) || !isset($response['body'])) {
                $errorMessage = 'Error in API response: '.json_encode($response['errors']);
                UpdatePortfolio::run($portfolio, [
                    'errors_response' => $this->portfolioErrorResponse($errorMessage)
                ]);
                Log::error("Product creation failed: ".$errorMessage);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => $errorMessage
                ]);

                return [false, $errorMessage];
            }

            $body = $response['body']->toArray();

            // Check for user errors in the response
            if (!empty($body['data']['productCreate']['userErrors'])) {
                $errors       = $body['data']['productCreate']['userErrors'];
                $errorMessage = 'User errors: '.json_encode($errors);
                UpdatePortfolio::run($portfolio, [
                    'errors_response' => $this->portfolioErrorResponse($errorMessage)
                ]);
                Log::error("Product creation failed: ".$errorMessage);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => $errors
                ]);

                return [false, $errorMessage];
            }

            // Get the created product
            $createdProduct = $body['data']['productCreate']['product'] ?? null;

            if (!$createdProduct) {
                UpdatePortfolio::run($portfolio, [
                    'errors_response' => $this->portfolioErrorResponse('No product data in response')
                ]);
                Log::error("Product creation failed: No product data in response");

                UpdatePlatformPortfolioLog::run($logs, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => 'No product data in response'
                ]);

                return [false, 'No product data in response'];
            }


            [$linked, $refusal] = LinkShopifyPortfolio::run($portfolio, Arr::get($createdProduct, 'id'));

            if (!$linked) {
                UpdatePortfolio::run($portfolio, [
                    'errors_response' => $this->portfolioErrorResponse($refusal)
                ]);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => $refusal
                ]);

                return [false, $refusal];
            }

            return $this->storeVariant($portfolio, $logs, $createdProduct);
        } catch (Exception $e) {
            Sentry::captureException($e);
            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($e->getMessage())
            ]);

            UpdatePlatformPortfolioLog::run($logs, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $e->getMessage()
            ]);

            return [false, $e->getMessage()];
        }
    }


    /**
     * A listing of the shop carrying the sku of the portfolio that no portfolio of the channel is linked to:
     * uploading would create a second listing with that sku. Listings of other portfolios of the channel
     * sharing the sku (a bundle carrying the code of its only stock) do not count.
     *
     * @return array{handle: string, status: string}|false|null  false when the shop could not be asked
     */
    private function unlinkedListingCarryingSku($client, Portfolio $portfolio): array|false|null
    {
        $sku = Str::lower(trim((string)$portfolio->sku));

        $query = <<<'QUERY'
        query productVariantsWithSku($query: String!, $cursor: String) {
          productVariants(first: 50, after: $cursor, query: $query) {
            pageInfo {
              hasNextPage
              endCursor
            }
            edges {
              node {
                id
                sku
                product {
                  id
                  handle
                  status
                }
              }
            }
          }
        }
        QUERY;

        $variables = ['query' => 'sku:'.json_encode(trim((string)$portfolio->sku), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'cursor' => null];
        $listings  = [];

        for ($page = 0; ; $page++) {
            if ($page === self::SKU_LOOKUP_PAGES) {
                return false;
            }

            try {
                $response = $client->request($query, $variables);
            } catch (Exception) {
                return false;
            }

            if (!empty($response['errors']) || !isset($response['body'])) {
                $this->lookUpWasThrottled = self::isThrottle([$response['errors'] ?? null, $response['body'] ?? null]);

                return false;
            }

            $body = $response['body']->toArray();

            if (Arr::has($body, 'errors')) {
                $this->lookUpWasThrottled = self::isThrottle($body['errors']);

                return false;
            }

            foreach (Arr::get($body, 'data.productVariants.edges', []) as $edge) {
                if (Str::lower(trim((string)Arr::get($edge, 'node.sku'))) === $sku) {
                    $listings[] = [
                        'variant_id' => (string)Arr::get($edge, 'node.id'),
                        'product_id' => (string)Arr::get($edge, 'node.product.id'),
                        'handle'     => (string)Arr::get($edge, 'node.product.handle'),
                        'status'     => (string)Arr::get($edge, 'node.product.status'),
                    ];
                }
            }

            if (!Arr::get($body, 'data.productVariants.pageInfo.hasNextPage')) {
                break;
            }

            $variables['cursor'] = Arr::get($body, 'data.productVariants.pageInfo.endCursor');
        }

        $otherPortfolios = Portfolio::where('customer_sales_channel_id', $portfolio->customer_sales_channel_id)
            ->where('id', '!=', $portfolio->id)
            ->where('status', true)
            ->where(fn ($query) => $query->whereIn('platform_product_variant_id', array_column($listings, 'variant_id'))->orWhereIn('platform_product_id', array_column($listings, 'product_id')))
            ->get(['platform_product_id', 'platform_product_variant_id', 'sku']);

        foreach ($listings as $listing) {
            $heldByAnotherPortfolio = $otherPortfolios->contains(
                fn (Portfolio $other) => $other->platform_product_variant_id === $listing['variant_id']
                    || ($other->platform_product_id === $listing['product_id'] && Str::lower(trim((string)$other->sku)) === $sku)
            );

            if (!$heldByAnotherPortfolio) {
                return ['handle' => $listing['handle'], 'status' => $listing['status']];
            }
        }

        return null;
    }

    private function refuseUnverifiedUpload(Portfolio $portfolio, PlatformPortfolioLogs $logs): array
    {
        $errorMessage = self::UNVERIFIED_MESSAGE;
        UpdatePortfolio::run($portfolio, [
            'errors_response' => $this->portfolioErrorResponse($errorMessage)
        ]);

        UpdatePlatformPortfolioLog::run($logs, [
            'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
            'response' => $errorMessage
        ]);

        return [false, $errorMessage, $this->lookUpWasThrottled];
    }

    private function storeVariant(Portfolio $portfolio, PlatformPortfolioLogs $logs, array $shopifyProduct): array
    {
        [$variantStored, $variantResult] = StoreShopifyProductVariant::run($portfolio);

        if (!$variantStored) {
            UpdatePlatformPortfolioLog::run($logs, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $variantResult
            ]);

            return [false, $variantResult];
        }

        UpdatePlatformPortfolioLog::run($logs, [
            'status' => PlatformPortfolioLogsStatusEnum::OK
        ]);

        $uploadedPortfolio = $portfolio->fresh();
        if (!$uploadedPortfolio) {
            Log::warning('Shopify product left in the store, its portfolio was deleted while it was being uploaded', [
                'customer_sales_channel_id' => $portfolio->customer_sales_channel_id,
                'shopify_product_id'        => Arr::get($shopifyProduct, 'id'),
            ]);

            return [false, 'This product was taken off the channel while it was being uploaded'];
        }

        [$specificationsSent, $specificationsError] = UpdateShopifyProductDimensions::run($portfolio->customerSalesChannel, $uploadedPortfolio);
        if (!$specificationsSent) {
            Log::warning('Shopify product uploaded without its specifications, "Update all dimensions" sends them again', ['portfolio_id' => $portfolio->id, 'error' => $specificationsError]);
        }

        return [true, $this->formatProductResponse($shopifyProduct)];
    }

    private function formatProductResponse(array $product): array
    {
        $variants = [];
        if (isset($product['variants']['edges'])) {
            foreach ($product['variants']['edges'] as $edge) {
                $variants[] = $edge['node'];
            }
        }

        $images = [];
        if (isset($product['images']['edges'])) {
            foreach ($product['images']['edges'] as $edge) {
                $images[] = $edge['node'];
            }
        }

        return [
            'id'           => Arr::get($product, 'id'),
            'title'        => Arr::get($product, 'title'),
            'handle'       => Arr::get($product, 'handle'),
            'body_html'    => Arr::get($product, 'descriptionHtml'),
            'vendor'       => Arr::get($product, 'vendor'),
            'product_type' => Arr::get($product, 'productType'),
            'variants'     => $variants,
            'images'       => $images
        ];
    }

    public function getCommandSignature(): string
    {
        return 'shopify:product:create {portfolio_id}';
    }

    public function asCommand(Command $command): void
    {
        /** @var Portfolio $portfolio */
        $portfolio = Portfolio::find($command->argument('portfolio_id'));

        if (!$portfolio) {
            $command->error("Portfolio not found");

            return;
        }

        $customerSalesChannel = $portfolio->customerSalesChannel;

        if (!$customerSalesChannel) {
            $command->error("Customer sales channel not found for this portfolio");

            return;
        }

        $shopifyUser = $customerSalesChannel->user;

        if (!$shopifyUser) {
            $command->error("Shopify user not found for this customer sales channel");

            return;
        }

        $command->info("Creating product in Shopify for portfolio #$portfolio->id...");

        [$status, $result] = $this->handle($portfolio);

        if (!$status) {
            $command->error("Failed to create product in Shopify");
            $command->error("Errors:");
            $command->error(implode("\n", $portfolio->errors_response ?? []));

            return;
        }

        // Display the product data in a table format
        $command->info("Product created successfully!");
        $command->table(['Field', 'Value'], [
            ['ID', $result['id']],
            ['Title', $result['title']],
            ['Handle', $result['handle']],
            ['Vendor', $result['vendor'] ?? 'N/A'],
            ['Product Type', $result['product_type'] ?? 'N/A'],
            ['Variants Count', count($result['variants'] ?? [])],
            ['Images Count', count($result['images'] ?? [])]
        ]);

        // Display variant information if available
        if (!empty($result['variants'])) {
            $command->info("\nVariants Information:");
            $variantData = [];
            foreach ($result['variants'] as $index => $variant) {
                $variantData[] = [
                    'Index'     => $index + 1,
                    'ID'        => $variant['id'] ?? 'N/A',
                    'Price'     => $variant['price'] ?? 'N/A',
                    'SKO'       => $variant['sku'] ?? 'N/A',
                    'Barcode'   => $variant['barcode'] ?? 'N/A',
                    'Inventory' => $variant['inventoryQuantity'] ?? 'N/A'
                ];
            }
            $command->table(['Index', 'ID', 'Price', 'SKO', 'Barcode', 'Inventory'], $variantData);
        }
    }
}
