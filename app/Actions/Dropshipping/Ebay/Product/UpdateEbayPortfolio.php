<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2025 08:26:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Ebay\Product;

use App\Actions\Dropshipping\CustomerSalesChannel\Hydrators\CustomerSalesChannelsHydratePortfolios;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class UpdateEbayPortfolio implements ShouldBeUnique
{
    use AsAction;


    public string $jobQueue = 'ebay';

    /** eBay refuses a price change while the listing has no stock: the quantity then goes alone */
    private const int INVALID_QUANTITY_ERROR_ID = 25004;

    public string $commandSignature = 'inventory-ebay:update {portfolioID} {--force : Send the quantity even when the eBay offer already reports it}';

    public function asCommand(Command $command): void
    {
        $this->handle(
            $command->argument('portfolioID'),
            (bool) $command->option('force')
        );
    }

    public function getJobUniqueId(int $portfolioID): string
    {
        return $portfolioID;
    }


    /**
     * The quantity eBay reports on an offer is not always the listing's: an offer sent 4 that sold all 4 reported 50
     * with the listing out of stock (PRE-179). $force sends the quantity without comparing with that number first.
     */
    public function handle(int $portfolioID, bool $force = false): void
    {
        $portfolio = Portfolio::find($portfolioID);

        if (!$portfolio || $portfolio->platform_product_id == null || !$portfolio->customerSalesChannel || !$portfolio->platform_status) {
            return;
        }

        $customerSalesChannel = $portfolio->customerSalesChannel;

        if ($customerSalesChannel->status != CustomerSalesChannelStatusEnum::OPEN) {
            return;
        }

        if ($customerSalesChannel->ban_stock_update_util && $customerSalesChannel->ban_stock_update_util->gt(now())) {
            return;
        }

        $ebayUser = $customerSalesChannel->user;
        if (!$ebayUser instanceof EbayUser) {
            return;
        }

        $product = $portfolio->item;

        if (!$product instanceof Product) {
            return;
        }

        $platformPortfolioLog = StorePlatformPortfolioLog::run($portfolio, []);

        $availableQuantity = self::quantityToSend($product, $customerSalesChannel);

        $ebayUser->setTimeout(45);
        try {
            $offer = $ebayUser->getOffer($portfolio->platform_product_id);

            if (!Arr::get($offer, 'offerId')) {
                $errors = Arr::get($offer, 'errors', $offer);

                UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => 'E1: '.json_encode($errors)
                ]);

                $portfolio->update([
                    'stock_last_fail_updated_at' => now()
                ]);

                $this->markBrokenIfListingEnded($portfolio, $errors);

                if (!Arr::has($offer, 'errors')) {
                    $customerSalesChannel->update([
                        'ban_stock_update_util' => now()->addSeconds(10)
                    ]);
                }

                return;
            }

            if (!$force && !self::mustWriteWithoutComparing($portfolio, $availableQuantity) && (int) Arr::get($offer, 'availableQuantity') === $availableQuantity) {
                $this->markUpdated($portfolio, $customerSalesChannel, $platformPortfolioLog, $availableQuantity);

                return;
            }

            $offerUpdate = [
                'offerId'           => $portfolio->platform_product_id,
                'availableQuantity' => $availableQuantity
            ];

            if (!StoreEbayProduct::sendsOurPrice($portfolio) && $sellerPrice = $ebayUser->sellerPriceToKeep($offer)) {
                $offerUpdate['price'] = $sellerPrice;
            }

            $push = fn (array $offerUpdate) => $ebayUser->updateProductPriceAndQuantity([
                'requests' => [
                    [
                        'sku'    => Arr::get($offer, 'sku'),
                        'shipToLocationAvailability' => [
                            'quantity' => $availableQuantity
                        ],
                        'offers' => [$offerUpdate]
                    ]
                ]
            ]);

            $response = $push($offerUpdate);

            if (Arr::has($offerUpdate, 'price') && (int) Arr::get(self::bulkUpdateErrors($response), '0.errorId') === self::INVALID_QUANTITY_ERROR_ID) {
                $response = $push(Arr::except($offerUpdate, 'price'));
            }

            $statusCode = (int) Arr::get($response, 'responses.0.statusCode');

            if (in_array($statusCode, [200, 204])) {
                $this->markUpdated($portfolio, $customerSalesChannel, $platformPortfolioLog, $availableQuantity);
            } else {
                $errors = self::bulkUpdateErrors($response);

                UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => 'E1: '.json_encode($errors)
                ]);

                $portfolio->update([
                    'stock_last_fail_updated_at' => now()
                ]);

                $this->markBrokenIfListingEnded($portfolio, $errors);
            }
        } catch (Throwable $e) {
            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => 'E2: '.$e->getMessage()
            ]);
            $portfolio->update([
                'stock_last_fail_updated_at' => now()
            ]);
            $customerSalesChannel->update([
                'ban_stock_update_util' => now()->addSeconds(10)
            ]);
        }
    }

    /**
     * getOffer's quantity is wrong on sold-out and ended listings, so a zero and the first push after a refused one
     * are always written (PRE-184): the sweep never re-sends a listing once it is marked synced at that quantity.
     */
    public static function mustWriteWithoutComparing(Portfolio $portfolio, int $availableQuantity): bool
    {
        if ($availableQuantity === 0) {
            return true;
        }

        $lastFailAt = $portfolio->stock_last_fail_updated_at;

        return $lastFailAt && (!$portfolio->stock_last_updated_at || $lastFailAt->gt($portfolio->stock_last_updated_at));
    }

    public function markBrokenIfListingEnded(Portfolio $portfolio, mixed $errors): bool
    {
        if (!self::isListingEndedError($errors)) {
            return false;
        }

        $portfolio->update([
            'platform_status'  => false,
            'errors_response'  => is_array($errors) ? $errors : [$errors],
        ]);

        CustomerSalesChannelsHydratePortfolios::dispatch($portfolio->customerSalesChannel);

        return true;
    }

    /**
     * The bulk endpoint returns one entry per request part, and only the failing part carries the errors.
     *
     * @param  array<string, mixed>  $response
     * @return array<int, mixed>
     */
    public static function bulkUpdateErrors(array $response): array
    {
        $errors = collect(Arr::get($response, 'responses', []))
            ->flatMap(fn ($part) => Arr::get($part, 'errors', []))
            ->values()
            ->all();

        if ($errors) {
            return $errors;
        }

        return Arr::get($response, 'errors', $response);
    }

    public static function isListingEndedError(mixed $errors): bool
    {
        if (!is_array($errors)) {
            return false;
        }

        foreach ($errors as $error) {
            if (!is_array($error)) {
                continue;
            }

            if ((int) Arr::get($error, 'errorId') !== 25002) {
                continue;
            }

            if (str_contains(strtolower((string) Arr::get($error, 'message')), 'ended item')) {
                return true;
            }
        }

        return false;
    }

    public static function quantityToSend(Product $product, CustomerSalesChannel $customerSalesChannel): int
    {
        $availableQuantity = $product->available_quantity ?? 0;

        if (!$product->isSellableThroughSalesChannels()) {
            $availableQuantity = 0;
        }

        if ($customerSalesChannel->stock_threshold > 0 && $availableQuantity <= $customerSalesChannel->stock_threshold) {
            return 0;
        }

        if ($customerSalesChannel->max_quantity_advertise > 0) {
            $availableQuantity = min($availableQuantity, $customerSalesChannel->max_quantity_advertise);
        }

        return (int) $availableQuantity;
    }

    public function markUpdated(Portfolio $portfolio, CustomerSalesChannel $customerSalesChannel, $platformPortfolioLog, int $availableQuantity): void
    {
        UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
            'status'           => PlatformPortfolioLogsStatusEnum::OK,
            'last_stock_value' => $availableQuantity
        ]);

        if ($customerSalesChannel->ban_stock_update_util !== null) {
            $customerSalesChannel->update([
                'ban_stock_update_util' => null
            ]);
        }

        $portfolio->update([
            'last_stock_value'      => $availableQuantity,
            'stock_last_updated_at' => now()
        ]);
    }
}
