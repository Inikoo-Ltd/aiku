<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 10 Mar 2025 16:53:20 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Tiktok\Product;

use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use App\Actions\Dropshipping\WithPortfolioErrorResponse;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\TiktokUser;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;

class StoreProductToTiktok extends RetinaAction
{
    use AsAction;
    use WithAttributes;
    use WithActionUpdate;
    use WithPortfolioErrorResponse;
    public const float FALLBACK_DIMENSION_IN_CM = 10;
    public const int FALLBACK_WEIGHT_IN_GRAMS = 100;
    /**
     * TikTok names attribute values in the shop's language: a French shop answers "Non", not "No" (PRE-158).
     */
    private const array NO_ANSWERS = ['no', 'non', 'nein', 'nee', 'nie', 'ne', 'nē', 'nej', 'não', 'nao', 'nem', 'nu', 'ei', 'не', 'όχι'];
    /**
     * "Is there a warning or safety information on the product packaging?", answered from the product's own label data, never a blanket no (PRE-158).
     */
    private const array PACKAGING_WARNING_ATTRIBUTE_IDS = ['102277'];
    private const array YES_ANSWERS = ['yes', 'oui', 'ja', 'jā', 'jah', 'sí', 'si', 'sì', 'sim', 'tak', 'ano', 'áno', 'igen', 'da', 'да', 'kyllä', 'taip', 'ναι'];
    private const int MAX_FALLBACK_CATEGORIES = 20;
    private const string NO_SAFE_CATEGORY = 'none';
    /**
     * Shorter warnings are placeholders such as "N/A", "NVT" or "sdf", not a label text.
     */
    private const int MIN_WARNING_LENGTH = 5;

    /** @var array<string, array> */
    private array $rulesByCategory = [];
    /** @var array<string, array> */
    private array $attributesByCategory = [];
    private const array HAZARD_PICTOGRAMS = ['pictogram_toxic', 'pictogram_corrosive', 'pictogram_explosive', 'pictogram_flammable', 'pictogram_gas', 'pictogram_environment', 'pictogram_health', 'pictogram_oxidising', 'pictogram_danger'];
    /**
     * TikTok's own words for these two refusals, so the customer gets the same translated hint as when TikTok says it.
     */
    public const string MANUFACTURER_REQUIRED_MESSAGE = 'Product manufacturer is required';
    public const string RESPONSIBLE_PERSON_REQUIRED_MESSAGE = 'Product Responsible Person is required';
    public const string NO_ANSWER_MESSAGE = 'TikTok did not give a usable answer. Nothing is wrong with your product, try again in a few minutes.';
    /** @var array{code: mixed, request_id: mixed}|null */
    private ?array $refusalReference = null;
    public const string CERTIFICATIONS_REQUIRED_MESSAGE = 'TikTok needs certification documents for this type of product, and we cannot send them from here. Create the product in TikTok Seller Center with its documents, then match it in My Products.';

    /**
     * @throws \Exception
     */
    public function handle(Portfolio $portfolio): Portfolio
    {
        /** @var TiktokUser $tiktokUser */
        $tiktokUser = $portfolio->customerSalesChannel->user;

        if (! $tiktokUser) {
            throw new \Exception('No authenticated TikTok channel found.');
        }

        $logs = StorePlatformPortfolioLog::run($portfolio, [
            'type' => PlatformPortfolioLogsTypeEnum::UPLOAD
        ]);

        $this->refusalReference = null;

        try {
            /** @var Product $product */
            $product = $portfolio->item;

            $recommendCategory = $tiktokUser->recommendCategory([
                'product_title' => $product->family?->name ?? Str::words($product->name, 2, '')
            ]);

            $leafCategoryId = Arr::get($recommendCategory, 'data.leaf_category_id', '600009');
            $leafCategoryId = $this->resolveSafeCategoryId($tiktokUser, $product, $leafCategoryId, Arr::get($recommendCategory, 'data.categories', []));

            $categoryRules = $this->categoryRules($tiktokUser, $leafCategoryId);

            foreach ([$categoryRules, $this->categoryAttributes($tiktokUser, $leafCategoryId)] as $categoryResponse) {
                if (Arr::get($categoryResponse, 'error')) {
                    throw $this->refusal($categoryResponse);
                }
            }

            $productAttributes = $this->productAttributes($tiktokUser, $product, $leafCategoryId);

            if (self::requiresCertifications($categoryRules, $productAttributes)) {
                throw new \Exception(self::CERTIFICATIONS_REQUIRED_MESSAGE);
            }

            $requiredPersonResponsible = Arr::get($categoryRules, 'data.responsible_person.is_required')
                ? ['responsible_person_ids' => [$this->firstRegisteredId($tiktokUser->getPersonResponsible(), 'responsible_persons', self::RESPONSIBLE_PERSON_REQUIRED_MESSAGE)]]
                : [];

            $requiredManufacturer = Arr::get($categoryRules, 'data.manufacturer.is_required')
                ? ['manufacturer_ids' => [$this->firstRegisteredId($tiktokUser->getManufacturers(), 'manufacturers', self::MANUFACTURER_REQUIRED_MESSAGE)]]
                : [];

            $productImages = [];
            foreach ($product->orderedImages() as $image) {
                $productImage = UploadProductImageToTiktok::run($tiktokUser, $image);

                if (Arr::get($productImage, 'error')) {
                    throw $this->refusal($productImage);
                }

                $productImages[] = [
                    'uri' => Arr::get($productImage, 'data.uri')
                ];
            }

            $identifierCode = blank($product->barcode) ? [] : [
                'identifier_code' => [
                    'code' => (string) $product->barcode,
                    'type' => 'EAN'
                ]
            ];

            $description = $portfolio->customer_description;

            if (! $description) {
                $description = $portfolio->item_name;
            }

            $productData = [
                'title' => $portfolio->customer_product_name,
                'description' => $description,
                'price' => (string) $portfolio->customer_price,
                'category_id' => $leafCategoryId,
                'main_images' => $productImages,
                'package_weight' => self::packageWeight($product),
                'package_dimensions' => self::packageDimensions($product),
                'product_certifications' => [],
                ...$requiredPersonResponsible,
                ...$requiredManufacturer,
                ...$identifierCode,
                'external_product_id' => (string) $portfolio->id,
                'product_attributes' => $productAttributes,
                'skus' => [
                    [
                        'sales_attributes' => [],
                        'inventory' => [
                            [
                                'quantity' => $product->homeAvailableQuantity(),
                                'warehouse_id' => (string) $tiktokUser->tiktok_warehouse_id
                            ]
                        ],
                        'seller_sku' => $portfolio->sku,
                        'price' => [
                            'amount' => (string) $portfolio->customer_price,
                            'currency' => $tiktokUser->customer->shop->currency->code
                        ],
                    ]
                ]
            ];

            $tiktokProduct = $tiktokUser->uploadProductToTiktok($productData);

            UpdatePortfolio::run($portfolio, [
                'platform_product_id' => Arr::get($tiktokProduct, 'data.product_id'),
                'platform_product_variant_id' => Arr::get($tiktokProduct, 'data.product_id')
            ]);

            CheckTiktokPortfolio::run($portfolio);

            $portfolio->refresh();

            if ($portfolio->platform_status) {
                $warnings = collect(Arr::get($tiktokProduct, 'data.warnings', []))
                    ->pluck('message')
                    ->filter()
                    ->implode(' ');

                UpdatePortfolio::run($portfolio, [
                    'errors_response' => null,
                    'upload_warning'  => $warnings ?: $portfolio->upload_warning
                ]);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::OK
                ]);
            } else {
                UpdatePortfolio::run($portfolio, [
                    'errors_response' => $this->portfolioErrorResponse(Arr::get($tiktokProduct, 'data'))
                ]);

                UpdatePlatformPortfolioLog::run($logs, [
                    'status' => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => Arr::get($tiktokProduct, 'data'),
                    'platform_errors' => self::tiktokReference($tiktokProduct)
                ]);
            }

            return $portfolio;
        } catch (\Exception $e) {
            UpdatePortfolio::run($portfolio, [
                'errors_response' => $this->portfolioErrorResponse($e->getMessage())
            ]);

            if ($logs) {
                UpdatePlatformPortfolioLog::run($logs, [
                    'status'   => PlatformPortfolioLogsStatusEnum::FAIL,
                    'response' => $e->getMessage(),
                    'platform_errors' => $this->refusalReference
                ]);
            }

            return $portfolio;
        }
    }

    public function asController(TiktokUser $tiktokUser, Portfolio $portfolio, ActionRequest $request): void
    {
        $this->initialisation($request);

        $this->handle($portfolio);
    }

    /**
     * The seller registers these in Seller Center, so a shop with none is told before anything is sent:
     * the create could only be refused. A lookup TikTok did not answer is never read as "none registered".
     *
     * @throws \Exception
     */
    private function firstRegisteredId(array $lookup, string $listKey, string $noneRegisteredMessage): string
    {
        if (Arr::get($lookup, 'error')) {
            throw $this->refusal($lookup);
        }

        $id = Arr::get(collect(Arr::get($lookup, "data.$listKey", []))->first(), 'id');

        if (blank($id)) {
            throw new \Exception($noneRegisteredMessage);
        }

        return (string) $id;
    }

    /**
     * TikTok's code and request id are kept on the upload log where only staff read them:
     * "invalid params" alone says nothing about which call or why.
     */
    private function refusal(array $response): \Exception
    {
        $this->refusalReference = self::tiktokReference($response);

        return new \Exception((string) Arr::get($response, 'data') ?: self::NO_ANSWER_MESSAGE);
    }

    /**
     * @return array{code: mixed, request_id: mixed}|null
     */
    private static function tiktokReference(array $response): ?array
    {
        return Arr::get($response, 'error') && Arr::get($response, 'code')
            ? Arr::only($response, ['code', 'request_id'])
            : null;
    }

    /**
     * The recommended category is kept unless the seller is not qualified for it (TikTok answers "Precondition Required")
     * or it needs certifications we cannot supply; only then is the seller's fallback category used.
     */
    private function resolveSafeCategoryId(TiktokUser $tiktokUser, Product $product, string $categoryId, array $recommendedCategories = []): string
    {
        $sellerCategories   = null;
        $permissionStatuses = Arr::get(collect($recommendedCategories)->firstWhere('id', $categoryId), 'permission_statuses');

        if (!is_array($permissionStatuses)) {
            $sellerCategories   = Arr::get($tiktokUser->getCategories(), 'data.categories', []);
            $permissionStatuses = Arr::get(collect($sellerCategories)->firstWhere('id', $categoryId), 'permission_statuses');
        }

        $sellerIsQualified = !is_array($permissionStatuses) || in_array('AVAILABLE', $permissionStatuses);

        if ($sellerIsQualified) {
            if (!$this->categoryNeedsCertifications($tiktokUser, $product, $categoryId)) {
                return $categoryId;
            }
        }

        if (self::hasPackagingWarning($product)) {
            return $categoryId;
        }

        $cacheKey = "tiktok_safe_category_v2_$tiktokUser->id";

        $cachedSafeId = cache()->get($cacheKey);
        if ($cachedSafeId) {
            return $cachedSafeId === self::NO_SAFE_CATEGORY ? $categoryId : $cachedSafeId;
        }

        $sellerCategories ??= Arr::get($tiktokUser->getCategories(), 'data.categories', []);
        $leafAvailable = collect($sellerCategories)
            ->filter(
                fn ($cat) =>
                Arr::get($cat, 'is_leaf') === true &&
                in_array('AVAILABLE', Arr::get($cat, 'permission_statuses', []))
            )
            ->take(self::MAX_FALLBACK_CATEGORIES)
            ->values();

        foreach ($leafAvailable as $cat) {
            $catId = Arr::get($cat, 'id');
            if (!$this->categoryNeedsCertifications($tiktokUser, $product, $catId)) {
                cache()->put($cacheKey, $catId, now()->addHours(24));
                return $catId;
            }
        }

        $everyCategoryAnswered = $leafAvailable->every(fn ($cat) => !Arr::get($this->categoryRules($tiktokUser, Arr::get($cat, 'id')), 'error')
            && !Arr::get($this->categoryAttributes($tiktokUser, Arr::get($cat, 'id')), 'error'));

        if ($everyCategoryAnswered) {
            cache()->put($cacheKey, self::NO_SAFE_CATEGORY, now()->addHours(24));
        }

        return $categoryId;
    }

    /**
     * A category TikTok did not answer for is never taken as safe.
     */
    private function categoryNeedsCertifications(TiktokUser $tiktokUser, Product $product, string $categoryId): bool
    {
        $rules = $this->categoryRules($tiktokUser, $categoryId);

        if (Arr::get($rules, 'error') || Arr::get($this->categoryAttributes($tiktokUser, $categoryId), 'error')) {
            return true;
        }

        return self::requiresCertifications($rules, $this->productAttributes($tiktokUser, $product, $categoryId));
    }

    private function categoryRules(TiktokUser $tiktokUser, string $categoryId): array
    {
        return $this->rulesByCategory[$categoryId] ??= (array) $tiktokUser->getCategoryRules($categoryId);
    }

    private function categoryAttributes(TiktokUser $tiktokUser, string $categoryId): array
    {
        return $this->attributesByCategory[$categoryId] ??= (array) $tiktokUser->getCategoryAttributes($categoryId);
    }

    /**
     * Required attributes only. A yes/no question is answered no, except the packaging warning one, which follows the product.
     */
    private function productAttributes(TiktokUser $tiktokUser, Product $product, string $categoryId): array
    {
        $attributes = Arr::get($this->categoryAttributes($tiktokUser, $categoryId), 'data.attributes', []);

        return collect($attributes)
            ->filter(fn ($attribute) => in_array(true, [Arr::get($attribute, 'is_requried'), Arr::get($attribute, 'is_required')]))
            ->map(function ($attribute) use ($product) {
                $attributeValues = collect(Arr::get($attribute, 'values', []));
                $answers         = fn (array $words) => fn ($value) => in_array(Str::lower(Str::trim((string) Arr::get($value, 'name'))), $words, true);
                $answer          = in_array((string) Arr::get($attribute, 'id'), self::PACKAGING_WARNING_ATTRIBUTE_IDS, true) && self::hasPackagingWarning($product)
                    ? $attributeValues->first($answers(self::YES_ANSWERS))
                    : $attributeValues->first($answers(self::NO_ANSWERS));

                $firstValue = $answer ?? $attributeValues->first();

                if ($firstValue) {
                    return [
                        'id'     => (string) Arr::get($attribute, 'id'),
                        'values' => [
                            [
                                'id'   => (string) Arr::get($firstValue, 'id'),
                                'name' => Arr::get($firstValue, 'name')
                            ]
                        ]
                    ];
                }

                if (Arr::get($attribute, 'is_customizable')) {
                    return [
                        'id'     => (string) Arr::get($attribute, 'id'),
                        'values' => [['name' => 'N/A']]
                    ];
                }

                return null;
            })
            ->filter()
            ->values()
            ->toArray();
    }

    private static function hasPackagingWarning(Product $product): bool
    {
        return Str::length(Str::trim((string) $product->gpsr_warnings)) >= self::MIN_WARNING_LENGTH || collect(self::HAZARD_PICTOGRAMS)->contains(fn ($pictogram) => (bool) $product->{$pictogram});
    }

    /**
     * Our upload carries no documents, so TikTok refuses every create in such a category (PRE-140).
     * A certification with is_required false is still required when one of the attribute values we send
     * matches its requirement_conditions (PRE-158: "Oui" to a packaging warning asks for a packaging photo).
     */
    private static function requiresCertifications(mixed $categoryRules, array $productAttributes = []): bool
    {
        $sentValues = collect($productAttributes)
            ->flatMap(fn ($attribute) => collect(Arr::get($attribute, 'values', []))
                ->map(fn ($value) => Arr::get($attribute, 'id').':'.Arr::get($value, 'id')))
            ->all();

        return collect(Arr::get($categoryRules, 'data.product_certifications', []))
            ->contains(fn ($cert) => Arr::get($cert, 'is_required') === true
                || collect(Arr::get($cert, 'requirement_conditions', []))->contains(
                    fn ($condition) => Arr::get($condition, 'condition_type') === 'VALUE_ID_MATCH'
                        && in_array(Arr::get($condition, 'attribute_id').':'.Arr::get($condition, 'attribute_value_id'), $sentValues, true)
                ));
    }

    /**
     * TikTok refuses a weight of 0, so a product without one is sent with its unit weight, else a nominal 100 g like eBay.
     *
     * @return array{value: string, unit: string}
     */
    public static function packageWeight(Product $product): array
    {
        $grams = $product->gross_weight ?: $product->marketing_weight ?: self::FALLBACK_WEIGHT_IN_GRAMS;

        return [
            'value' => (string) ($grams / 1000),
            'unit'  => 'KILOGRAM',
        ];
    }

    /**
     * Marketing dimensions are held in metres, TikTok reads the package in centimetres.
     *
     * @return array{width: string, length: string, height: string, unit: string}
     */
    public static function packageDimensions(Product $product): array
    {
        $centimetres = function (string $dimension) use ($product): string {
            $value = Arr::get($product->marketing_dimensions, $dimension);

            $value = is_numeric($value) && (float) $value > 0
                ? (float) $value * 100
                : self::FALLBACK_DIMENSION_IN_CM;

            return number_format(ceil($value), 2, '.', '');
        };

        return [
            'width'  => $centimetres('w'),
            'length' => $centimetres('l'),
            'height' => $centimetres('h'),
            'unit'   => 'CENTIMETER',
        ];
    }
}
