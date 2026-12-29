<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2025 08:26:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\WooCommerce\Product;

use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\WooCommerceUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class UpdateBatchWooCustomerSalesChannelPortfolio
{
    use AsAction;


    public string $jobQueue = 'woo';

    /**
     * A portfolio WooCommerce answers with "use the variations endpoint" was matched to a variation
     * before its parent was known: checking it again saves the variation and its parent, so the next
     * sync writes it under that parent.
     */
    private const array RECHECK_ERROR_CODES = [
        'woocommerce_rest_product_invalid_id',
        'woocommerce_rest_product_variation_invalid_id',
        'woocommerce_rest_invalid_product_id',
    ];

    /**
     * Read by PlatformResponseFormatter, which tells the customer what to do in their store.
     */
    public const string IN_BIN_CODE = 'product_in_bin';

    public const string STOCK_MANAGEMENT_OFF_CODE = 'stock_management_off';

    private const int MAX_STORED_PAGE_LENGTH = 2000;

    /**
     * @param  list<int>  $portfolioIds  the portfolios this batch was built from: two portfolios of a channel can hold the same store product
     */
    public function handle(WooCommerceUser $wooCommerceUser, array $productData, ?int $variationParentId = null, array $portfolioIds = []): void
    {
        $customerSalesChannel = $wooCommerceUser->customerSalesChannel;

        if (!$customerSalesChannel) {
            return;
        }

        $requestedQuantities = [];
        foreach (Arr::get($productData, 'update', []) as $product) {
            if (Arr::has($product, ['id', 'stock_quantity'])) {
                $requestedQuantities[(int) Arr::get($product, 'id')] = (int) Arr::get($product, 'stock_quantity');
            }
        }

        if (blank($requestedQuantities)) {
            return;
        }

        $response = $variationParentId
            ? $wooCommerceUser->batchUpdateWooCommerceProductVariations($variationParentId, $productData)
            : $wooCommerceUser->batchUpdateWooCommerceProducts($productData);
        $responseItems = Arr::get($response, 'update');

        if (!is_array($responseItems)) {
            $storeAnswer = $this->handleFailedBatch($customerSalesChannel, $response);
            $this->logPushes($customerSalesChannel, array_fill_keys(array_keys($requestedQuantities), self::failedPush(filled($storeAnswer) ? $storeAnswer : 'Your store did not give a usable answer')), $portfolioIds);

            return;
        }

        $pushLogs = array_fill_keys(array_keys($requestedQuantities), self::failedPush('Your store did not answer for this product'));

        $processedQuantities = [];
        $erroredPlatformProductIds = [];
        $missingPlatformProductIds = [];
        $storeIgnoresStock = false;

        foreach ($responseItems as $responseItem) {
            $platformProductId = Arr::get($responseItem, 'id');

            if (!$platformProductId || !array_key_exists((int) $platformProductId, $requestedQuantities)) {
                continue;
            }

            if (Arr::has($responseItem, 'error')) {
                $pushLogs[(int) $platformProductId] = self::failedPush(json_encode(Arr::get($responseItem, 'error')));
                $erroredPlatformProductIds[] = (int) $platformProductId;
                if (in_array(Arr::get($responseItem, 'error.code'), self::RECHECK_ERROR_CODES)) {
                    $missingPlatformProductIds[] = (string) $platformProductId;
                }
            } elseif (Arr::get($responseItem, 'status') === 'trash') {
                $pushLogs[(int) $platformProductId] = self::failedPush(json_encode(['message' => 'This product is in the bin of your store', 'code' => self::IN_BIN_CODE]));
                $erroredPlatformProductIds[] = (int) $platformProductId;
                $missingPlatformProductIds[] = (string) $platformProductId;
            } elseif (Arr::get($responseItem, 'manage_stock') === false) {
                $pushLogs[(int) $platformProductId] = self::failedPush(json_encode(['message' => 'Stock management is switched off for this product in your store', 'code' => self::STOCK_MANAGEMENT_OFF_CODE]));
                $storeIgnoresStock = true;
            } else {
                $processedQuantities[(int) $platformProductId] = (int) (Arr::get($responseItem, 'stock_quantity') ?? $requestedQuantities[(int) $platformProductId]);
                $pushLogs[(int) $platformProductId] = [
                    'status'           => PlatformPortfolioLogsStatusEnum::OK,
                    'response'         => null,
                    'last_stock_value' => $processedQuantities[(int) $platformProductId],
                ];
            }
        }

        $updatedAt = now();

        $succeededByStockValue = [];
        foreach ($processedQuantities as $platformProductId => $stockQuantity) {
            $succeededByStockValue[$stockQuantity][] = $platformProductId;
        }

        foreach ($succeededByStockValue as $stockQuantity => $platformProductIds) {
            Portfolio::query()
                ->where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereIn('platform_product_id', array_map('strval', $platformProductIds))
                ->update([
                    'last_stock_value'      => $stockQuantity,
                    'stock_last_updated_at' => $updatedAt
                ]);
        }

        $failedPlatformProductIds = array_merge(
            $erroredPlatformProductIds,
            array_values(array_diff(array_keys($requestedQuantities), array_keys($processedQuantities), $erroredPlatformProductIds))
        );

        if (filled($failedPlatformProductIds)) {
            Portfolio::query()
                ->where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereIn('platform_product_id', array_map('strval', $failedPlatformProductIds))
                ->update([
                    'stock_last_fail_updated_at' => $updatedAt
                ]);
        }

        if (filled($missingPlatformProductIds)) {
            Portfolio::query()
                ->where('customer_sales_channel_id', $customerSalesChannel->id)
                ->whereIn('platform_product_id', $missingPlatformProductIds)
                ->get()
                ->each(fn (Portfolio $portfolio) => CheckWooPortfolio::dispatch($portfolio));
        }

        if ($storeIgnoresStock || filled($processedQuantities)) {
            self::recordStockManagement($customerSalesChannel, $storeIgnoresStock);
        }

        if (filled($processedQuantities) && $customerSalesChannel->ban_stock_update_util !== null) {
            $customerSalesChannel->update([
                'ban_stock_update_util' => null
            ]);
        }

        $this->logPushes($customerSalesChannel, $pushLogs, $portfolioIds);
    }

    public static function recordStockManagement(CustomerSalesChannel $customerSalesChannel, bool $isOff): void
    {
        if ((bool) Arr::get($customerSalesChannel->settings, 'woocommerce.stock_management_off') === $isOff) {
            return;
        }

        $customerSalesChannel->refresh();

        UpdateCustomerSalesChannel::run($customerSalesChannel, [
            'settings' => ['woocommerce' => ['stock_management_off' => $isOff]],
        ]);
    }

    /**
     * @return array{status: PlatformPortfolioLogsStatusEnum, response: string, last_stock_value: null}
     */
    private static function failedPush(string $storeAnswer): array
    {
        return [
            'status'           => PlatformPortfolioLogsStatusEnum::FAIL,
            'response'         => str_replace("\0", '', mb_scrub($storeAnswer, 'UTF-8')),
            'last_stock_value' => null,
        ];
    }

    /**
     * The stock is already sent and stamped by now, so a log that cannot be written must not fail the job.
     *
     * @param  array<int, array{status: PlatformPortfolioLogsStatusEnum, response: string|null, last_stock_value: int|null}>  $pushLogs  platform product id => what its log stores
     * @param  list<int>  $portfolioIds
     */
    private function logPushes(CustomerSalesChannel $customerSalesChannel, array $pushLogs, array $portfolioIds): void
    {
        try {
            StorePlatformPortfolioLog::make()->handleMany(
                Portfolio::query()
                    ->where('customer_sales_channel_id', $customerSalesChannel->id)
                    ->whereIn('platform_product_id', array_map('strval', array_keys($pushLogs)))
                    ->when($portfolioIds, fn ($query) => $query->whereIn('id', $portfolioIds))
                    ->get(['id', 'group_id', 'organisation_id', 'shop_id', 'customer_id', 'customer_sales_channel_id', 'platform_id', 'platform_product_id'])
                    ->map(fn (Portfolio $portfolio) => [$portfolio->setRelation('customerSalesChannel', $customerSalesChannel), $pushLogs[(int) $portfolio->platform_product_id]])
                    ->all()
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @return string|null what the store answered, when it answered anything
     */
    public function handleFailedBatch(CustomerSalesChannel $customerSalesChannel, ?array $response): ?string
    {
        $rawMessage = Arr::get($response, '0', Arr::get($response, 'message'));

        if (is_array($rawMessage)) {
            $rawMessage = json_encode($rawMessage);
        }

        $ban = true;

        if (is_string($rawMessage)) {
            $messageData = json_decode($rawMessage, true);

            if ($messageData) {
                if (in_array(Arr::get($messageData, 'code'), ['rest_invalid_param', ...self::RECHECK_ERROR_CODES])
                    || in_array(Arr::get($messageData, 'data.status'), [400, 404])) {
                    $ban = false;
                }
            }
        }

        if ($ban) {
            $customerSalesChannel->update([
                'ban_stock_update_util' => now()->addSeconds(10)
            ]);
        }

        if (!is_string($rawMessage)) {
            return null;
        }

        return json_validate($rawMessage) ? $rawMessage : Str::limit($rawMessage, self::MAX_STORED_PAGE_LENGTH, '');
    }
}
