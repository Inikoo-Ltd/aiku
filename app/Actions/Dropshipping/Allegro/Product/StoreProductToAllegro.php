<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Product;

use App\Actions\Dropshipping\Allegro\Traits\WithAllegroDispatchLocation;
use App\Actions\Dropshipping\Allegro\Traits\WithAllegroMarketplace;
use App\Actions\Dropshipping\Allegro\Traits\WithAllegroShippingRates;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\Translations\DetectLanguageWithJev;
use App\Actions\Helpers\Translations\Translate;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Currency;
use App\Models\Helpers\Language;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreProductToAllegro extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithAllegroDispatchLocation;
    use WithAllegroMarketplace;
    use WithAllegroShippingRates;
    use WithPortfolioErrorResponse;

    public const string NO_COMPLAINTS_TERMS_MESSAGE = 'Your Allegro account has no complaints terms, so Allegro refuses every product. Add complaints terms in your Allegro sales settings, then upload again.';

    private const int MIN_WARNINGS_LENGTH = 5;

    private const int MAX_SAFETY_TEXT_LENGTH = 5000;

    public function handle(Portfolio $portfolio): Portfolio
    {
        /** @var CustomerSalesChannel $customerSalesChannel */
        $customerSalesChannel = $portfolio->customerSalesChannel;

        /** @var AllegroUser $allegroUser */
        $allegroUser = $customerSalesChannel->user;

        if (!$allegroUser || ($portfolio->platform_product_id && $portfolio->platform_status)) {
            return $portfolio;
        }

        if ($portfolio->platform_product_id && $portfolio->exist_in_platform) {
            return $this->activateOffer($allegroUser, $portfolio);
        }

        /** @var Customer $customer */
        $customer = $customerSalesChannel->customer;

        /** @var Shop $shop */
        $shop = $customer->shop;

        $logs = StorePlatformPortfolioLog::run($portfolio, [
            'type' => PlatformPortfolioLogsTypeEnum::UPLOAD
        ]);

        try {
            /** @var Product $product */
            $product = $portfolio->item;

            $marketplaceId = Arr::get($allegroUser->data, 'marketplace_id');

            $offerLanguage   = $this->getAllegroOfferLanguage($marketplaceId, $customerSalesChannel->productTextsLocale());
            $offerTextLocale = $this->allegroOfferTextLocale($offerLanguage);
            $safetyText      = $this->safetyText($product, $offerLanguage);

            $catalogueProduct = null;
            if ($product->barcode) {
                $catalogueProduct = $this->catalogueProductWithBarcode(
                    Arr::get($allegroUser->getProductByEan(ProposeAllegroProduct::make()->allegroGtin($product->barcode)), 'products', []),
                    $product->barcode
                );
            }

            if ($catalogueCategoryId = Arr::get($catalogueProduct, 'category.id')) {
                $categoryId = $catalogueCategoryId;
            } else {
                $categoryId = $this->recommendedCategoryId($allegroUser, [
                    $product->subDepartment?->name,
                    $product->name,
                    $portfolio->customer_product_name,
                    $product->family?->name,
                ]);
            }

            $getParameters = $allegroUser->getCategoryParameters($categoryId);

            $proposedProduct = ProposeAllegroProduct::run($allegroUser, $portfolio, [
                'category_id' => $categoryId,
                'parameters' => $getParameters,
                'language' => $offerLanguage
            ]);

            $allegroProductId = Arr::get($proposedProduct, 'id');
            $linkedToExistingProduct = false;

            if (!$allegroProductId && Str::contains((string)Arr::get($proposedProduct, 'message'), 'Product already exists')) {
                if (!$catalogueProduct) {
                    throw new \Exception($product->barcode
                        ? "Allegro reports this product already exists, but no product in its catalogue has barcode $product->barcode, so it was not listed under another product."
                        : 'Allegro reports this product already exists, but there is no barcode to find it with.');
                }

                $proposedProduct = $catalogueProduct;
                $allegroProductId = Arr::get($catalogueProduct, 'id');
                $linkedToExistingProduct = true;

                $this->ensureCatalogueProductIsOurs($catalogueProduct, $portfolio);
            } elseif (Arr::get($proposedProduct, 'existing_product')) {
                $proposedProduct = $allegroUser->getProduct($allegroProductId);
                $linkedToExistingProduct = true;

                if ($getProductError = Arr::get($proposedProduct, 'message')) {
                    throw new \Exception($getProductError);
                }

                if ($product->barcode && !$this->catalogueProductHasBarcode($proposedProduct, $product->barcode)) {
                    throw new \Exception("Allegro matched this product to its catalogue product $allegroProductId (".Arr::get($proposedProduct, 'name')."), which does not have barcode $product->barcode, so it was not listed under it.");
                }

                $this->ensureCatalogueProductIsOurs($proposedProduct, $portfolio);
            }

            if (!$allegroProductId) {
                throw new \Exception(Arr::get($proposedProduct, 'message', 'Failed to propose product to Allegro: no product ID returned.'));
            }

            $offerCategoryId = $this->resolveOfferCategoryId(
                $allegroUser,
                is_array($proposedProduct) ? $proposedProduct : [],
                $allegroProductId,
                $categoryId
            );

            $availableQuantity = $product->available_quantity;

            if ($customerSalesChannel->max_quantity_advertise > 0) {
                $availableQuantity = min($availableQuantity, $customerSalesChannel->max_quantity_advertise);
            }

            $marketplaceCurrencyCode = $this->getAllegroCurrencyCode($marketplaceId);

            $targetCurrency = $marketplaceCurrencyCode
                ? Currency::where('code', $marketplaceCurrencyCode)->first() ?? $shop->currency
                : $shop->currency;

            $customerPrice = $portfolio->customer_price;

            if ($targetCurrency->code !== $shop->currency->code) {
                $priceExchange = GetCurrencyExchange::run($shop->currency, $targetCurrency);

                if (!$priceExchange) {
                    throw new \Exception("Unable to get the {$shop->currency->code} to {$targetCurrency->code} exchange rate.");
                }

                $customerPrice = $customerPrice * $priceExchange;
            }

            $shippingRatesId = $this->ensureAllegroShippingRatesId($allegroUser);

            if (!$shippingRatesId) {
                throw new \Exception(__('No shipping price list is set on this Allegro channel, and Allegro refused to create one. Please contact us.'));
            }

            $responsibleProducerId = Arr::get($allegroUser->data, 'responsible_producer_id');
            $responsiblePersonId = Arr::get($allegroUser->data, 'responsible_person_id');

            $offerData = [
                'productSet' => [
                    [
                        'product' => [
                            'id' => $allegroProductId
                        ],
                        'quantity' => [
                            'value' => (int) $product->units
                        ],
                        'responsibleProducer' => [
                            'id' => $responsibleProducerId
                        ],
                        'responsiblePerson' => [
                            'id' => $responsiblePersonId
                        ],
                        'safetyInformation' => [
                            'type' => 'TEXT',
                            'description' => $safetyText
                        ]
                    ]
                ],
                'name' => ProposeAllegroProduct::make()->allegroProductName($portfolio),
                'category' => [
                    'id' => $offerCategoryId
                ],
                'sellingMode' => [
                    'format' => 'BUY_NOW',
                    'price' => [
                        'amount' => $this->formatAllegroPrice($customerPrice, $marketplaceId),
                        'currency' => $targetCurrency->code
                    ]
                ],
                'stock' => [
                    'available' => $availableQuantity,
                    'unit' => 'UNIT'
                ],
                'location' => $this->allegroOfferLocation(),
                'delivery' => [
                    'handlingTime' => 'PT24H',
                    'shippingRates' => [
                        'id' => $shippingRatesId
                    ]
                ],
                'afterSalesServices' => [
                    'returnPolicy' => [
                        'id' => Arr::get($allegroUser->settings, 'policy.return_id')
                    ]
                ],
                'publication' => [
                    'status' => 'ACTIVE',
                    'republish' => true
                ],
                'external' => [
                    'id' => (string)$portfolio->id
                ],
                'language' => $offerLanguage,
                'description' => [
                    'sections' => [
                        [
                            'items' => [
                                [
                                    'type' => 'TEXT',
                                    'content' => $allegroUser->sanitizeAllegroDescription($portfolio->customer_description, $offerTextLocale)
                                ]
                            ]
                        ]
                    ]
                ]
            ];

            if ($linkedToExistingProduct) {
                $offerCategoryParameters = $offerCategoryId === (string) $categoryId ? $getParameters : $allegroUser->getCategoryParameters($offerCategoryId);
                $missingParameters       = $this->missingOfferParameters($portfolio, $offerCategoryParameters, $proposedProduct);

                if ($missingParameters['product']) {
                    $offerData['productSet'][0]['product']['parameters'] = $missingParameters['product'];
                }
                if ($missingParameters['offer']) {
                    $offerData['parameters'] = $missingParameters['offer'];
                }
            }

            $allegroOffer = $allegroUser->createOffer($offerData);
            $allegroOfferId = Arr::get($allegroOffer, 'id');

            if (!$allegroOfferId) {
                $offerError = Arr::get($allegroOffer, 'message', 'Failed to create Allegro offer: no offer ID returned.');

                throw new \Exception(Str::contains($offerError, 'Complaints Terms') ? self::NO_COMPLAINTS_TERMS_MESSAGE : $offerError);
            }

            UpdatePortfolio::run($portfolio, [
                'platform_product_id' => $allegroOfferId,
                'platform_product_variant_id' => $allegroOfferId,
                'has_valid_platform_product_id' => true,
                'exist_in_platform' => true,
                'errors_response' => null
            ]);

            $this->activateOffer($allegroUser, $portfolio);

            if (CheckAllegroPortfolio::isLiveOrActivating($portfolio)) {
                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::OK,
                    'response' => json_encode([
                        'offer_id' => $allegroOfferId,
                        'catalogue_product' => [
                            'id' => $allegroProductId,
                            'existing' => $linkedToExistingProduct,
                            'name' => Arr::get($proposedProduct, 'name'),
                            'gtins' => $this->catalogueProductGtins($proposedProduct),
                            'image' => Arr::get($proposedProduct, 'images.0.url'),
                        ],
                    ])
                ]);
            } else {
                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => json_encode(['offer_id' => $allegroOfferId, 'errors_response' => $portfolio->errors_response])
                ]);
            }

            return $portfolio;
        } catch (\Throwable $e) {
            UpdatePlatformPortfolioLog::run($logs, [
                'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                'response' => $e->getMessage()
            ]);

            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($e->getMessage())
            ]);

            return $portfolio;
        }
    }

    /**
     * The warnings we hold for the product, in the language the offer is declared in: many were typed in another
     * language than their shop's, and Allegro refuses a safety text in another language than the offer. A product with
     * warnings is never declared safe for use, so when they cannot be translated the upload fails and can be repeated.
     * The shop's language is not given to the detector, which would answer with it when it cannot tell.
     *
     * @throws \Exception
     */
    public function safetyText(Product $product, string $offerLanguage): string
    {
        $warnings = Str::squish((string) $product->gpsr_warnings);

        if (mb_strlen($warnings) < self::MIN_WARNINGS_LENGTH) {
            return __('This product is safe for use.', [], $this->allegroOfferTextLocale($offerLanguage));
        }

        $warningsLanguage = DetectLanguageWithJev::run($warnings);
        $targetLanguage   = Language::where('code', Str::before($offerLanguage, '-'))->firstOrFail();
        $safetyText       = $warningsLanguage ? Translate::run($warnings, $warningsLanguage, $targetLanguage, 'catalogue', true) : $warnings;

        if (!$warningsLanguage || ($safetyText === $warnings && $warningsLanguage->code !== $targetLanguage->code)) {
            throw new \Exception(__('Translation failed, please try again'));
        }

        return Str::substr($safetyText, 0, self::MAX_SAFETY_TEXT_LENGTH);
    }

    /**
     * @param array<int, string|null> $phrases
     *
     * @throws \Exception
     */
    public function recommendedCategoryId(AllegroUser $allegroUser, array $phrases): string
    {
        $phrases = collect($phrases)->map(fn (?string $phrase) => Str::squish((string) $phrase))->filter()->unique()->values();

        foreach ($phrases as $phrase) {
            $recommendedCategory = $allegroUser->getRecommendedCategory($phrase);

            if ($categoryId = Arr::get($recommendedCategory, 'matchingCategories.0.id')) {
                return (string) $categoryId;
            }

            if ($error = Arr::get($recommendedCategory, 'message')) {
                throw new \Exception($error);
            }
        }

        throw new \Exception('Allegro has no matching category for "'.$phrases->implode('", "').'".');
    }

    public function activateOffer(AllegroUser $allegroUser, Portfolio $portfolio): Portfolio
    {
        $commandId = (string) Str::uuid();

        $publishResponse = $allegroUser->publishOffers($commandId, [$portfolio->platform_product_id]);

        if ($publishError = Arr::get($publishResponse, 'message')) {
            UpdatePortfolio::run($portfolio, [
                'platform_status' => false,
                'errors_response' => $this->portfolioErrorResponse("Allegro refused to activate this offer: $publishError"),
            ]);

            return $portfolio;
        }

        UpdatePortfolio::run($portfolio, [
            'has_valid_platform_product_id' => true,
            'exist_in_platform'             => true,
            'platform_status'               => false,
            'errors_response'               => ['message' => CheckAllegroPortfolio::ACTIVATING_MESSAGE],
            'data'                          => ['allegro_publication' => ['status' => 'ACTIVATING', 'ended_by' => null]],
        ]);

        CheckAllegroPortfolio::dispatch($portfolio, $commandId)->delay(now()->addSeconds(CheckAllegroPortfolio::RECHECK_AFTER_PUBLISH_SECONDS));

        return $portfolio;
    }

    public function catalogueProductWithBarcode(array $catalogueProducts, string $barcode): ?array
    {
        foreach ($catalogueProducts as $catalogueProduct) {
            if ($this->catalogueProductHasBarcode($catalogueProduct, $barcode)) {
                return $catalogueProduct;
            }
        }

        return null;
    }

    public function catalogueProductHasBarcode(array $catalogueProduct, string $barcode): bool
    {
        return in_array($this->normalizeGtin($barcode), array_map($this->normalizeGtin(...), $this->catalogueProductGtins($catalogueProduct)), true);
    }

    /**
     * @throws \Exception
     */
    public function ensureCatalogueProductIsOurs(array $catalogueProduct, Portfolio $portfolio): void
    {
        /** @var Product $product */
        $product = $portfolio->item;

        if ($this->catalogueProductIsOurs($catalogueProduct, $product->code, [$product->name, $portfolio->customer_product_name])) {
            return;
        }

        throw new \Exception('Allegro already has a catalogue product with barcode '.$product->barcode.', but it is "'.Arr::get($catalogueProduct, 'name').'", which does not look like this product, so it was not listed under it. Ask Allegro to correct that catalogue product.');
    }

    /**
     * Required parameters the catalogue product we list under does not carry, split into
     * those that describe the product and those that belong to the offer.
     *
     * @return array{product: array<int, array<string, mixed>>, offer: array<int, array<string, mixed>>}
     */
    public function missingOfferParameters(Portfolio $portfolio, array $categoryParameters, array $catalogueProduct): array
    {
        $describesProduct = collect(Arr::get($categoryParameters, 'parameters', []))
            ->mapWithKeys(fn ($parameter) => [(string) $parameter['id'] => Arr::get($parameter, 'options.describesProduct', true)]);

        $catalogueParameterIds = collect(Arr::get($catalogueProduct, 'parameters', []))
            ->map(fn ($parameter) => (string) Arr::get($parameter, 'id'));

        $catalogueValueIds = collect(Arr::get($catalogueProduct, 'parameters', []))
            ->flatMap(fn ($parameter) => Arr::get($parameter, 'valuesIds', []))
            ->map(fn ($valueId) => (string) $valueId)
            ->all();

        [$productParameters, $offerParameters] = collect(ProposeAllegroProduct::make()->buildParameters($portfolio, $categoryParameters, $catalogueValueIds))
            ->reject(fn ($parameter) => $catalogueParameterIds->contains((string) $parameter['id']))
            ->partition(fn ($parameter) => $describesProduct->get((string) $parameter['id'], true));

        return [
            'product' => $productParameters->values()->all(),
            'offer'   => $offerParameters->values()->all(),
        ];
    }

    /**
     * @param array<int, string|null> $ourNames
     */
    public function catalogueProductIsOurs(array $catalogueProduct, ?string $productCode, array $ourNames): bool
    {
        $parameterValues = collect(Arr::get($catalogueProduct, 'parameters', []))
            ->flatMap(fn ($parameter) => Arr::get($parameter, 'values', []))
            ->map(fn ($value) => Str::lower(trim((string) $value)));

        if ($productCode && $parameterValues->contains(Str::lower($productCode))) {
            return true;
        }

        if ($this->nameCarriesCode(Arr::get($catalogueProduct, 'name'), $productCode)) {
            return true;
        }

        $ourWords = collect($ourNames)->flatMap($this->significantWords(...))->unique();

        return $ourWords->intersect($this->significantWords(Arr::get($catalogueProduct, 'name')))->isNotEmpty();
    }

    /**
     * DS at the end of a code marks its dropshipping version, and Allegro's catalogue carries the code without it.
     */
    private function nameCarriesCode(?string $name, ?string $productCode): bool
    {
        $code = preg_replace('/DS$/', '', (string) $productCode);

        return preg_match('/^(?=.*\d)(?=.*\p{L}).{5,}$/u', $code)
            && preg_match('/(?<![\p{L}\p{N}-])'.preg_quote($code, '/').'(?![\p{L}\p{N}-])/iu', (string) $name);
    }

    /**
     * @return array<int, string>
     */
    private function significantWords(?string $name): array
    {
        return collect(preg_split('/[^\p{L}\p{N}]+/u', Str::lower((string) $name), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn (string $word) => mb_strlen($word) >= 4 && !in_array($word, ['with', 'from', 'pack', 'size'], true))
            ->values()
            ->all();
    }

    private function catalogueProductGtins(array $catalogueProduct): array
    {
        return collect(Arr::get($catalogueProduct, 'parameters', []))
            ->filter(fn ($parameter) => Arr::get($parameter, 'options.isGTIN') || preg_match('/\b(ean|gtin)\b/i', (string) Arr::get($parameter, 'name')))
            ->flatMap(fn ($parameter) => Arr::get($parameter, 'values', []))
            ->map(fn ($value) => (string) $value)
            ->values()
            ->all();
    }

    private function normalizeGtin(string $gtin): string
    {
        return ltrim(preg_replace('/\D/', '', $gtin), '0');
    }

    private function resolveOfferCategoryId(
        AllegroUser $allegroUser,
        array $productResponse,
        ?string $allegroProductId,
        string $categoryId
    ): string {
        $productCategoryId = Arr::get($productResponse, 'category.id')
            ?? Arr::get($productResponse, 'product.category.id')
            ?? Arr::get($productResponse, 'products.0.category.id');

        if (!$productCategoryId && $allegroProductId) {
            $productCategoryId = Arr::get($allegroUser->getProduct($allegroProductId), 'category.id');
        }

        return (string) ($productCategoryId ?: $categoryId);
    }
}
