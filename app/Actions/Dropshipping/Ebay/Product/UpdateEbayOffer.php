<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2025 08:26:56 British Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Ebay\Product;

use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

class UpdateEbayOffer implements ShouldBeUnique
{
    use AsAction;

    private const int INVALID_QUANTITY_ERROR_ID = 25004;

    /**
     * A live listing or an eBay draft. Anything else was never created on eBay (or no longer is): only Create new product lists it.
     */
    public static function isOnEbay(Portfolio $portfolio): bool
    {
        return filled($portfolio->platform_product_id) && ($portfolio->platform_status || Arr::get($portfolio->data, 'is_platform_draft'));
    }

    public function getJobUniqueId(Portfolio $portfolio, bool $withTitle = false, bool $withPrice = false, bool $titleOnly = false): string
    {
        return $portfolio->id.($withTitle ? '-title' : '').($withPrice ? '-price' : '').($titleOnly ? '-only' : '');
    }

    /**
     * Never sends a description: nobody authorised us to change the descriptions on a customer's eBay listings.
     * The title is only sent when the customer saved the product: a price run must not overwrite a title changed on eBay.
     * A draft (unpublished on eBay, not in Seller Hub) is updated too, so it publishes at the price aiku shows.
     * withPrice sends a price the customer typed in themselves, even when the policy leaves prices to them.
     * titleOnly sends no price at all, whatever the policy (Re-translate changes texts only).
     *
     * @return string|null the reason eBay refused the update, null when it took it or nothing was sent
     */
    public function handle(Portfolio $portfolio, bool $withTitle = false, bool $withPrice = false, bool $titleOnly = false): ?string
    {
        if (!self::isOnEbay($portfolio) || !$portfolio->customerSalesChannel) {
            return null;
        }

        $customerSalesChannel = $portfolio->customerSalesChannel;

        if ($customerSalesChannel->status != CustomerSalesChannelStatusEnum::OPEN) {
            return null;
        }

        $ebayUser = $customerSalesChannel->user;
        if (!$ebayUser instanceof EbayUser) {
            return null;
        }

        $sendsPrice = !$titleOnly && ($withPrice || StoreEbayProduct::sendsOurPrice($portfolio));

        if (!$withTitle && !$sendsPrice) {
            return null;
        }

        $platformPortfolioLog = StorePlatformPortfolioLog::run($portfolio, ['type' => PlatformPortfolioLogsTypeEnum::UPDATE_PRODUCT]);

        try {
            [$response, $error] = $this->pushPriceAndTitle($ebayUser, $portfolio, $sendsPrice, $withTitle);

            if ($error) {
                UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => 'E1: '.json_encode($response)
                ]);

                return $error;
            }

            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status' => PlatformPortfolioLogsStatusEnum::OK
            ]);
        } catch (Throwable $e) {
            UpdatePlatformPortfolioLog::run($platformPortfolioLog, [
                'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => 'E2: ' . $e->getMessage()
            ]);

            return $e->getMessage();
        }

        return null;
    }

    /**
     * The offer itself is never PUT: that full replace needs a description and eBay refuses offers held without one.
     * The price goes through the bulk endpoint, which changes the price alone, and the title lives on the inventory item.
     *
     * @return array{0: mixed, 1: string|null} eBay's response and the reason it refused, if it did
     */
    public function pushPriceAndTitle(EbayUser $ebayUser, Portfolio $portfolio, bool $sendsPrice, bool $withTitle): array
    {
        $offer = $ebayUser->getOffer($portfolio->platform_product_id);

        if (!Arr::get($offer, 'offerId')) {
            return [$offer, EbayUser::ebayResponseError($offer) ?? 'Offer not found on eBay'];
        }

        $price = [
            'value'    => (string) $portfolio->customer_price,
            'currency' => Arr::get($offer, 'pricingSummary.price.currency') ?? $portfolio->shop->currency->code,
        ];

        if (!$sendsPrice && $withTitle) {
            $refusal = $ebayUser->keepSellerPriceOnOffer($offer);

            if ($refusal && (int) Arr::get(UpdateEbayPortfolio::bulkUpdateErrors($refusal), '0.errorId') !== self::INVALID_QUANTITY_ERROR_ID) {
                return [$refusal, EbayUser::ebayResponseError(['errors' => UpdateEbayPortfolio::bulkUpdateErrors($refusal)]) ?? 'Price update refused by eBay'];
            }
        }

        if ($sendsPrice) {
            $response = $ebayUser->updateProductPriceAndQuantity([
                'requests' => [
                    [
                        'sku'    => Arr::get($offer, 'sku'),
                        'offers' => [
                            [
                                'offerId' => $portfolio->platform_product_id,
                                'price'   => $price,
                            ],
                        ],
                    ],
                ],
            ]);

            if (!in_array((int) Arr::get($response, 'responses.0.statusCode'), [200, 204])) {
                $errors = UpdateEbayPortfolio::bulkUpdateErrors($response);

                if ((int) Arr::get($errors, '0.errorId') === self::INVALID_QUANTITY_ERROR_ID) {
                    return [$response, __('eBay does not accept a price change while the listing has no stock. Try again when the product is back in stock.')];
                }

                return [$response, EbayUser::ebayResponseError(['errors' => $errors]) ?? 'Price update refused by eBay'];
            }
        }

        if ($withTitle && filled($portfolio->customer_product_name) && filled(Arr::get($offer, 'sku'))) {
            $titleResponse = $ebayUser->updateInventoryItemTitle(Arr::get($offer, 'sku'), $portfolio->customer_product_name);

            if ($error = EbayUser::ebayResponseError($titleResponse)) {
                return [$titleResponse, $error];
            }
        }

        return [null, null];
    }
}
