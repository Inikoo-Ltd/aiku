<?php

/*
 * author Arya Permana - Kirin
 * created on 10-06-2025-10h-19m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Dropshipping\Ebay\Product;

use App\Actions\Dropshipping\Ebay\UpdateEbayUser;
use App\Actions\Dropshipping\Ebay\UpdateEbayUserData;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\RetinaAction;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\EbayUser;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreEbayProduct extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithPortfolioErrorResponse;

    private const string FALLBACK_CATEGORY_ID = '29511';

    private const array BOOK_CATEGORY_IDS = ['261186', '116113'];

    private const string BODY_SOAP_CATEGORY_ID = '180924';

    private const int MAX_MISSING_ASPECT_ATTEMPTS = 6;

    private const float FALLBACK_DIMENSION_IN_CM = 0.5;

    public const string LIVE_ON_ANOTHER_MARKETPLACE_MESSAGE = 'This eBay account already sells this product on another eBay site, and uploading it here would overwrite that listing. Use a different eBay account for this channel, or end that listing first.';

    /**
     * @throws \Exception
     */
    public function handle(EbayUser $ebayUser, Portfolio $portfolio, bool $isRetryOnFreshOffer = false): Portfolio
    {
        $logs = StorePlatformPortfolioLog::run($portfolio, [
            'type' => PlatformPortfolioLogsTypeEnum::UPLOAD
        ]);

        try {
            /** @var Product $product */
            $product = $portfolio->item;
            $customerPrice = $portfolio->customer_price;

            $customerSalesChannel = $ebayUser->customerSalesChannel;

            $handleError = function ($result) use ($portfolio, $ebayUser, $logs) {
                if (isset($result['error']) || isset($result['errors'])) {
                    $params = '';
                    $platformErrors = Arr::get($result, 'errors');
                    if (isset($result['errors'])) {
                        $errorMessage = $result;

                        $params = Arr::get($result['errors'], '0.parameters.0.name');

                        if (isset($errorMessage['errors'][0]['message'])) {
                            $errorMessage = $ebayUser::errorMessage($errorMessage);
                        }
                    } else {
                        $errorMessage = $result['error'];
                    }

                    if (is_string($errorMessage) && str_contains($errorMessage, 'eBay API request failed:')) {
                        $jsonPart = str_replace('eBay API request failed: ', '', $errorMessage);
                        $decoded = json_decode($jsonPart, true);

                        if (isset($decoded['errors'][0]['message'])) {
                            $errorMessage = $ebayUser::errorMessage($decoded);
                        }

                        $platformErrors = Arr::get($decoded, 'errors', $platformErrors);
                    }

                    $displayError  = $ebayUser->getDisplayErrors($errorMessage) ?? $errorMessage;
                    $errorResponse = $this->portfolioErrorResponse($displayError) ?? [];

                    UpdatePlatformPortfolioLog::run($logs, [
                        'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                        'response' => $displayError,
                        'platform_errors' => is_array($platformErrors) ? $platformErrors : null
                    ]);

                    if (!$this->isTemporaryErrorOverRealRefusal($portfolio, Arr::get($errorResponse, 'message'))) {
                        UpdatePortfolio::make()->action($portfolio, [
                            'upload_warning' => Arr::get($errorResponse, 'message'),
                            'errors_response' => ['params' => $params] + $errorResponse
                        ]);
                    }

                    return $displayError ?: true;
                }

                return false;
            };

            $images = [];
            if (app()->isProduction()) {
                foreach ($product->orderedImages() as $image) {
                    $images[] = GetImgProxyUrl::run($image->getImage()->extension('jpg')->resize(1600, 1600));
                }
            } else {
                $images[] = Arr::get($product->web_images, 'all.0.gallery.original');
            }

            $imageUrls = [
                'imageUrls' => $images
            ];

            $descriptions = mb_substr($portfolio->customer_description, 0, 4000);

            if (!$descriptions) {
                $descriptions = $portfolio->item->name;
            }

            $family = self::describingFamilyName($product) ?: $product->name;

            $categoryId = null;
            $categoryName = null;

            $categoryKeywords = self::categoryKeywords($product);

            foreach ($categoryKeywords as $categoryKeyword) {
                $categories = $ebayUser->getCategorySuggestions($categoryKeyword);

                $suggestedId = Arr::get($categories, 'categorySuggestions.0.category.categoryId');
                $suggestedName = Arr::get($categories, 'categorySuggestions.0.category.categoryName');

                if ($suggestedName === 'Other' || !$this->isUsableCategory($ebayUser, $product, $suggestedId)) {
                    continue;
                }

                $categoryId = $suggestedId;
                $categoryName = $suggestedName;

                break;
            }

            if (!$categoryId) {
                $categories = $ebayUser->searchAvailableProducts($family);

                if ($handleError($categories)) {
                    return $portfolio;
                }

                $categoryId = Arr::get($categories, 'itemSummaries.0.categories.0.categoryId');
                $categoryName = Arr::get($categories, 'itemSummaries.0.categories.0.categoryName');
            }

            if (!$this->isUsableCategory($ebayUser, $product, $categoryId)) {
                $categoryId = self::FALLBACK_CATEGORY_ID;
                $categoryName = null;
            }

            $categoryAspects = $ebayUser->getItemAspectsForCategory($categoryId);
            $productAttributes = $ebayUser->extractProductAttributes($product, $categoryAspects);

            $aspects = [];
            if (!blank($productAttributes)) {
                $aspects['aspects'] = $productAttributes;
            }

            $ean = [];
            if (!blank($product->barcode)) {
                $ean = [
                    'ean' => [$product->barcode]
                ];
            }

            $availableQuantity = $product->available_quantity;

            if ($availableQuantity < 1) {
                $availableQuantity = 1;
            }

            if ($customerSalesChannel->max_quantity_advertise > 0) {
                $availableQuantity = min($availableQuantity, $customerSalesChannel->max_quantity_advertise);
            }

            $sku = $portfolio->sku;
            if ($product->is_bundle) {
                $sku = $product->code;
            }

            $inventoryItem = [
                'sku' => $sku,
                'availability' => [
                    'shipToLocationAvailability' => [
                        'availabilityDistributions' => [
                            [
                                'merchantLocationKey' => $ebayUser->location_key,
                                'quantity' => $availableQuantity
                            ]
                        ],
                        'quantity' => $availableQuantity
                    ]
                ],
                'condition' => 'NEW',
                'packageWeightAndSize' => [
                    'dimensions' => self::packageDimensions($product),
                    'weight' => [
                        'unit' => 'KILOGRAM',
                        'value' => ($product->gross_weight ?: $product->marketing_weight ?: 100) / 1000
                    ]
                ],
                'product' => [
                    'title' => mb_substr($portfolio->customer_product_name, 0, 80),
                    'description' => $descriptions,
                    ...$ean,
                    ...$aspects,
                    'brand' => 'Ancient Wisdom',
                    'mpn' => $product->code,
                    ...$imageUrls,
                ]
            ];

            UpdatePortfolio::run($portfolio, [
                'data' => [
                    'product' => [
                        ...Arr::get($inventoryItem, 'product'),
                        'category' => [
                            'id' => $categoryId,
                            'name' => $categoryName
                        ]
                    ]
                ]
            ]);

            $offerExist = $ebayUser->getOffers([
                'sku' => Arr::get($inventoryItem, 'sku')
            ]);

            if ($this->isLiveOnAnotherMarketplace($offerExist) && $handleError(['error' => self::LIVE_ON_ANOTHER_MARKETPLACE_MESSAGE])) {
                return $portfolio;
            }

            $sellerPrice = self::sendsOurPrice($portfolio) ? null : $ebayUser->sellerPriceToKeep((array) Arr::get($offerExist, 'offers.0'));

            if ($handleError($ebayUser->storeProduct($inventoryItem))) {
                return $portfolio;
            }

            $reusedUnpublishedOfferId = Arr::get($offerExist, 'offers.0.status') !== 'PUBLISHED'
                && (self::sendsOurPrice($portfolio) || blank(Arr::get($offerExist, 'offers.0.pricingSummary.price.value')))
                ? Arr::get($offerExist, 'offers.0.offerId')
                : null;

            if (Arr::get($offerExist, 'offers.0')) {
                $offer = Arr::get($offerExist, 'offers.0');

                $offerData = [
                    'sku' => Arr::get($inventoryItem, 'sku'),
                    'description' => Arr::get($inventoryItem, 'product.description'),
                    'quantity' => Arr::get($inventoryItem, 'availability.shipToLocationAvailability.quantity', 1),
                    'currency' => $portfolio->shop->currency->code,
                    'use_channel_policies' => true
                ];

                if (self::sendsOurPrice($portfolio) || blank(Arr::get($offer, 'pricingSummary.price.value'))) {
                    $offerData['price'] = $customerPrice;
                } elseif ($sellerPrice) {
                    $offerData['price'] = $sellerPrice['value'];
                }

                $isLive = Arr::get($offer, 'status') === 'PUBLISHED' && filled(Arr::get($offer, 'categoryId'));

                if ($isLive) {
                    $categoryId = Arr::get($offer, 'categoryId');
                } else {
                    $offerData['category_id'] = $categoryId;
                }

                $updatedOffer = $this->withLocationRestored($ebayUser, fn () => $ebayUser->updateOffer(Arr::get($offer, 'offerId'), $offerData));

                if ($handleError($updatedOffer)) {
                    return $this->retryOnFreshOffer($ebayUser, $portfolio, $updatedOffer, $reusedUnpublishedOfferId, $isRetryOnFreshOffer);
                }
            } else {
                $offer = $this->withLocationRestored($ebayUser, fn () => $ebayUser->storeOffer([
                    'sku' => Arr::get($inventoryItem, 'sku'),
                    'description' => Arr::get($inventoryItem, 'product.description'),
                    'quantity' => Arr::get($inventoryItem, 'availability.shipToLocationAvailability.quantity', 1),
                    'price' => $customerPrice,
                    'currency' => $portfolio->shop->currency->code,
                    'category_id' => $categoryId
                ]));
            }

            if ($handleError($offer)) {
                return $portfolio;
            }

            if (blank(Arr::get($offer, 'offerId')) && $handleError(['error' => 'eBay did not return an offer for this product, try uploading it again.'])) {
                return $portfolio;
            }

            if (Arr::get($customerSalesChannel->settings, 'upload_as_draft')) {
                $portfolio = UpdatePortfolio::run($portfolio, [
                    'platform_product_id' => Arr::get($offer, 'offerId'),
                    'upload_warning'      => null,
                    'errors_response'     => null,
                    'data'                => ['is_platform_draft' => true]
                ]);

                $portfolio->update([
                    'has_valid_platform_product_id' => true,
                    'exist_in_platform'             => true,
                    'platform_status'               => false
                ]);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::OK
                ]);

                return $portfolio;
            }

            [$publishedOffer, $inventoryItem] = $this->publishFillingMissingAspects(
                $ebayUser,
                $product,
                $inventoryItem,
                $categoryAspects,
                $categoryId,
                Arr::get($offer, 'offerId')
            );

            if ($ebayUser->isFulfilmentPolicyError($publishedOffer) && $this->swapInUsableFulfilmentPolicy($ebayUser, Arr::get($offer, 'offerId'))) {
                $publishedOffer = $ebayUser->publishListing(Arr::get($offer, 'offerId'));
            }

            if ($this->swapInListedPaymentAndReturnPolicies($ebayUser, $publishedOffer, Arr::get($offer, 'offerId'))) {
                $publishedOffer = $ebayUser->publishListing(Arr::get($offer, 'offerId'));
            }

            if ($ebayUser->isLocationNotFoundError($publishedOffer) && UpdateEbayUserData::make()->restoreLocation($ebayUser)) {
                $publishedOffer = $ebayUser->publishListing(Arr::get($offer, 'offerId'));
            }

            if ($handleError($publishedOffer)) {
                return $this->retryOnFreshOffer($ebayUser, $portfolio, $publishedOffer, $reusedUnpublishedOfferId, $isRetryOnFreshOffer);
            }

            $portfolio = UpdatePortfolio::run($portfolio, [
                'platform_product_id' => Arr::get($offer, 'offerId'),
                'platform_product_variant_id' => Arr::get($publishedOffer, 'listingId'),
                'upload_warning' => null,
                'errors_response' => null,
                'data' => [
                    'is_platform_draft' => false,
                    'product' => ['aspects' => Arr::get($inventoryItem, 'product.aspects', [])]
                ]
            ]);

            CheckEbayPortfolio::run($portfolio);

            $portfolio->refresh();

            if ($portfolio->platform_status) {
                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::OK
                ]);
            }

            return $portfolio;
        } catch (\Exception $e) {
            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($e->getMessage())
            ]);

            UpdatePlatformPortfolioLog::run($logs, [
                'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $e->getMessage()
            ]);

            return $portfolio;

        }
    }

    /**
     * eBay suggests Books for some keywords ("Felted Bags Bags & Accessories", PRE-234), and Body Soap needs an EAN.
     * Such a suggestion is passed over so the next keyword is tried, instead of ending the search in the fallback category.
     */
    private function isUsableCategory(EbayUser $ebayUser, Product $product, mixed $categoryId): bool
    {
        if (blank($categoryId) || in_array((string) $categoryId, self::BOOK_CATEGORY_IDS)) {
            return false;
        }

        if ((string) $categoryId === self::BODY_SOAP_CATEGORY_ID && !$product->barcode) {
            return false;
        }

        return $ebayUser->categoryAcceptsNewCondition((string) $categoryId);
    }

    /**
     * One eBay account connected to two channels on different marketplaces shares one inventory item per SKU
     * (PRE-221). While the SKU is live on the other marketplace, the upload stops before the inventory item is
     * written, whether or not this channel holds an offer of its own (an ended one stays on eBay): that write would
     * put this channel's title, description, stock and location on the other channel's live listing. A sold-out listing eBay keeps reads UNPUBLISHED with listingStatus OUT_OF_STOCK (PRE-179)
     * and counts as live: the write would put it back on sale. An offer with no listing has nothing to harm.
     *
     * @param  array<string, mixed>  $offersForSku
     */
    private function isLiveOnAnotherMarketplace(mixed $offersForSku): bool
    {
        return collect(Arr::get($offersForSku, 'offersOnOtherMarketplaces', []))->contains(
            fn ($offer) => Arr::get($offer, 'status') === 'PUBLISHED' || in_array(Arr::get($offer, 'listing.listingStatus'), ['ACTIVE', 'OUT_OF_STOCK'])
        );
    }

    /**
     * An unpublished offer eBay broke on its side (CUS-1839: a "Database Server exception" mid upload) answers
     * every later update and publish with a 25001 system error, and re-uploading reuses it forever. Such an
     * offer is not live, so it is deleted and the upload runs once more on a fresh offer, unless it holds a price
     * the seller set that our price must not replace.
     */
    private function retryOnFreshOffer(EbayUser $ebayUser, Portfolio $portfolio, mixed $ebayResponse, ?string $reusedUnpublishedOfferId, bool $isRetryOnFreshOffer): Portfolio
    {
        if ($isRetryOnFreshOffer || blank($reusedUnpublishedOfferId) || !$ebayUser->isSystemError($ebayResponse)) {
            return $portfolio;
        }

        $ebayUser->deleteOffer($reusedUnpublishedOfferId);

        return $this->handle($ebayUser, $portfolio->refresh(), true);
    }

    /**
     * Sellers delete or edit the postage policy the channel was set up with, and eBay then refuses every
     * listing that points at it. The channel's policy is kept while eBay still lists it as usable, otherwise
     * another usable one is taken, or a new one is created from the channel's postage settings.
     */
    /**
     * eBay checks the channel's location when the offer is created or updated, not only at publish (PRE-137: a
     * channel re-authorised with another eBay account kept a key that only existed on the first account). The
     * location is restored under the same key and the call is made once more, so draft uploads recover too.
     *
     * @param  callable(): mixed  $offerCall
     */
    private function withLocationRestored(EbayUser $ebayUser, callable $offerCall): mixed
    {
        $response = $offerCall();

        if ($ebayUser->isLocationNotFoundError($response) && UpdateEbayUserData::make()->restoreLocation($ebayUser)) {
            return $offerCall();
        }

        return $response;
    }

    private function swapInUsableFulfilmentPolicy(EbayUser $ebayUser, string $offerId): bool
    {
        $currentPolicyId = $ebayUser->fulfillment_policy_id;

        $usablePolicyId = $ebayUser->getUsableFulfilmentPolicyId($currentPolicyId)
            ?? Arr::get($ebayUser->createFulfilmentPolicy(Arr::get($ebayUser->settings, 'shipping', [])), 'fulfillmentPolicyId');

        if (blank($usablePolicyId) || $usablePolicyId === $currentPolicyId) {
            return false;
        }

        UpdateEbayUser::run($ebayUser, ['fulfillment_policy_id' => $usablePolicyId]);

        $updatedOffer = $ebayUser->refresh()->updateOffer($offerId, ['use_channel_policies' => true]);

        return !Arr::hasAny((array) $updatedOffer, ['error', 'errors']);
    }

    /**
     * Sellers delete the payment or return policy the channel was set up with and create new ones (PRE-47). The
     * refused policy is replaced by one eBay still lists, or a new one is created when the seller has none left.
     */
    private function swapInListedPaymentAndReturnPolicies(EbayUser $ebayUser, mixed $publishedOffer, string $offerId): bool
    {
        $replacements = [];

        foreach ($ebayUser->getRefusedPaymentOrReturnPolicyColumns($publishedOffer) as $column) {
            $policyId = $ebayUser->getListedPolicyId($column, $ebayUser->{$column})
                ?? ($column === 'payment_policy_id'
                    ? Arr::get($ebayUser->createPaymentPolicy(), 'paymentPolicyId')
                    : Arr::get($ebayUser->createReturnPolicy(), 'returnPolicyId'));

            if (filled($policyId) && $policyId !== $ebayUser->{$column}) {
                $replacements[$column] = $policyId;
            }
        }

        if (!$replacements) {
            return false;
        }

        UpdateEbayUser::run($ebayUser, $replacements);

        $updatedOffer = $ebayUser->refresh()->updateOffer($offerId, ['use_channel_policies' => true]);

        return !Arr::hasAny((array) $updatedOffer, ['error', 'errors']);
    }

    /**
     * A bundle family ("Product Bundles", "Bundle Sets") names how products are packed, not what they are:
     * eBay suggests car cleaning kits or trading cards for it, and Parts & Accessories categories refuse the seller's return policy
     */
    public static function describingFamilyName(Product $product): ?string
    {
        $family = $product->family;

        if (!$family || self::isInBundleFamily($product)) {
            return null;
        }

        return $family->name ?: null;
    }

    public static function isInBundleFamily(Product $product): bool
    {
        return $product->family && preg_match('/bndl|bundle/i', $product->family->code);
    }

    /**
     * @return array<int, string>
     */
    public static function categoryKeywords(Product $product): array
    {
        $familyName = self::describingFamilyName($product);
        $departmentName = $product->department?->name;

        return array_values(array_unique(array_filter([
            $familyName && $departmentName ? "$familyName $departmentName" : null,
            self::isInBundleFamily($product) ? null : ($familyName ?: $product->name),
            $product->subDepartment?->name,
            $departmentName
        ])));
    }

    public static function sendsOurPrice(Portfolio $portfolio): bool
    {
        return !Arr::get($portfolio->customerSalesChannel->settings, 'do_not_update_prices')
            && Arr::get($portfolio->settings, 'pricing.type') !== 'not_follow';
    }

    /**
     * eBay names one item specific per refused publish, and the taxonomy does not always flag every one of
     * them as required, so the listing is retried with what eBay asked for until it publishes or asks for
     * something the product cannot answer.
     *
     * @param  array<string, mixed>  $inventoryItem
     * @param  array<string, mixed>  $categoryAspects
     * @return array{0: mixed, 1: array<string, mixed>}
     */
    private function publishFillingMissingAspects(EbayUser $ebayUser, Product $product, array $inventoryItem, $categoryAspects, $categoryId, $offerId): array
    {
        $publishedOffer = $ebayUser->publishListing($offerId);

        for ($attempt = 0; $attempt < self::MAX_MISSING_ASPECT_ATTEMPTS; $attempt++) {
            $missingAspects = $ebayUser->parseMissingAspects($publishedOffer);

            if (blank($missingAspects)) {
                break;
            }

            if ($ebayUser->unknownAspects($categoryAspects, $missingAspects)) {
                $categoryAspects = $ebayUser->getItemAspectsForCategory($categoryId);
            }

            $aspects = Arr::get($inventoryItem, 'product.aspects', []);
            $filledAspects = $ebayUser->fillMissingAspects($product, $categoryAspects, $missingAspects, $aspects, $ebayUser->parseStandardValueAspects($publishedOffer));

            if ($filledAspects === $aspects) {
                break;
            }

            data_set($inventoryItem, 'product.aspects', $filledAspects);

            $ebayUser->storeProduct($inventoryItem);

            $publishedOffer = $ebayUser->publishListing($offerId);
        }

        return [$publishedOffer, $inventoryItem];
    }

    /**
     * Marketing dimensions are held in metres, eBay reads the package in centimetres.
     *
     * @return array{height: float, length: float, unit: string, width: float}
     */
    public static function packageDimensions(Product $product): array
    {
        $centimetres = function (string $dimension) use ($product): float {
            $value = Arr::get($product->marketing_dimensions, $dimension);

            return is_numeric($value) && (float) $value > 0
                ? round((float) $value * 100, 2)
                : self::FALLBACK_DIMENSION_IN_CM;
        };

        return [
            'height' => $centimetres('h'),
            'length' => $centimetres('l'),
            'unit'   => 'CENTIMETER',
            'width'  => $centimetres('w'),
        ];
    }
}
