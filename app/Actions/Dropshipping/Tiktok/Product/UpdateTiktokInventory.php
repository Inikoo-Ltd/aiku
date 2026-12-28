<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 26 Aug 2024 14:04:18 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Product;

use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\WithStockUpdateFailures;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class UpdateTiktokInventory implements ShouldBeUnique
{
    use AsAction;
    use WithAttributes;
    use WithStockUpdateFailures;

    public const string DELETED_MESSAGE = 'This listing was deleted on TikTok Shop. Upload the product again or match it to another TikTok product.';

    public const int SELLER_INACTIVE_PAUSE_HOURS = 6;

    public string $jobQueue = 'tiktok';

    public bool $jobDeleteWhenMissingModels = true;

    public function getJobUniqueId(Portfolio $portfolio, CustomerSalesChannel $customerSalesChannel): string
    {
        return $portfolio->id;
    }

    public static function quantityToSend(Product $product, CustomerSalesChannel $customerSalesChannel): int
    {
        $availableQuantity = $product->homeAvailableQuantity() ?? 0;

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

    public function handle(Portfolio $portfolio, CustomerSalesChannel $customerSalesChannel): void
    {
        $product = $portfolio->item;

        /** @var TiktokUser $tiktokUser */
        $tiktokUser = $customerSalesChannel->user;

        if (!$product instanceof Product || !$tiktokUser instanceof TiktokUser) {
            return;
        }

        if (self::sellerAccountIsPaused($customerSalesChannel)) {
            return;
        }

        $platformPortfolioLog = StorePlatformPortfolioLog::run($portfolio, []);

        $availableQuantity = self::quantityToSend($product, $customerSalesChannel);

        $tiktokInventory = $tiktokUser->updateProductInventory($portfolio->platform_product_id, [
            'skus' => [
                [
                    'id' => Arr::get($portfolio, 'data.tiktok_product.skus.0.id', ''),
                    'inventory' => [
                        [
                            'warehouse_id' => (string) $tiktokUser->tiktok_warehouse_id,
                            'quantity' => $availableQuantity
                        ]
                    ]
                ]
            ]
        ]);

        $failed = Arr::get($tiktokInventory, 'error') === true;
        $errors = Arr::get($tiktokInventory, 'data.errors', []);

        if (!$failed && (!is_array($errors) || count($errors) === 0)) {
            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status' => PlatformPortfolioLogsStatusEnum::OK,
                'last_stock_value' => $availableQuantity
            ]);
            $customerSalesChannel->update([
                'ban_stock_update_util' => null
            ]);

            $portfolio->update([
                'last_stock_value' => $availableQuantity,
                'stock_last_updated_at' => now()
            ]);
        } else {
            $message               = (string) ($failed ? Arr::get($tiktokInventory, 'data') : Arr::get($tiktokInventory, 'data.errors.0.message', ''));
            $sellerAccountInactive = self::isSellerAccountInactive($message);

            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => 'E1: ' . $message
            ]);

            $customerSalesChannel->update([
                'ban_stock_update_util' => $sellerAccountInactive ? now()->addHours(self::SELLER_INACTIVE_PAUSE_HOURS) : now()->addSeconds(self::SHORT_BAN_SECONDS)
            ]);

            $portfolio->update([
                'stock_last_fail_updated_at' => now()
            ]);

            if (!$sellerAccountInactive && $this->isDeletedOnTiktok($tiktokUser, $portfolio)) {
                $this->markListingGone($portfolio, self::DELETED_MESSAGE, true);
            }
        }
    }

    /**
     * TikTok refuses every push of a seller whose account is inactive, so one refusal answers for
     * the whole channel: it is left alone for SELLER_INACTIVE_PAUSE_HOURS, forced pushes included,
     * and the first refusal after that pauses it again before most of its other listings are tried.
     * The pause is short because nothing but time lifts it once the seller is active again.
     */
    public static function isSellerAccountInactive(string $message): bool
    {
        return str_contains(strtolower($message), 'seller account is inactive');
    }

    public static function sellerAccountIsPaused(CustomerSalesChannel $customerSalesChannel): bool
    {
        return (bool) $customerSalesChannel->ban_stock_update_util?->gt(now()->addHour());
    }

    private function isDeletedOnTiktok(TiktokUser $tiktokUser, Portfolio $portfolio): bool
    {
        $tiktokProduct = $tiktokUser->getProduct($portfolio->platform_product_id);

        return Arr::get($tiktokProduct, 'error') !== true && Arr::get($tiktokProduct, 'data.status') === 'DELETED';
    }
}
