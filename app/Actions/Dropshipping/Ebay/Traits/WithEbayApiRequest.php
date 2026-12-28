<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Wed, 11 Jun 2025 16:19:36 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Ebay\Traits;

use App\Actions\Dropshipping\Ebay\UpdateEbayUser;
use App\Exceptions\Dropshipping\Ebay\EbayApiException;
use App\Helpers\NaturalLanguage;
use App\Models\Catalogue\Product;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;

trait WithEbayApiRequest
{
    public int $timeOut = 30;

    public const int NEW_CONDITION_ID = 1000;

    public const int DEFAULT_HANDLING_DAYS = 3;

    public const int OFFER_LOOKUP_CHUNK = 25;

    /** Trading API answers for an expired, revoked or invalid token: the only ones worth a token refresh */
    public const array TRADING_TOKEN_ERROR_CODES = ['931', '932', '21917053'];

    public const string TRADING_ITEM_NOT_ACCESSIBLE_ERROR_CODE = '17';

    public const int ASPECT_VALUE_MAX_LENGTH = 65;

    public const int RETURN_DESCRIPTION_MAX_LENGTH = 250;

    /**
     * eBay reads its own placeholder as no answer at all, so it can never satisfy a required item specific
     */
    public const string UNSPECIFIED_ASPECT_VALUE = 'Not Specified';

    public const string DEFAULT_BRAND = 'Ancient Wisdom';

    public const float FALLBACK_DIMENSION_IN_METRES = 0.5;

    /**
     * Item specifics answered from the product itself, sent whether or not the category asks for them
     */
    public const array PRODUCT_ASPECTS = ['Brand', 'Country/Region of Manufacture', 'Material', 'EAN'];

    public const int ENGLISH_CATEGORY_TREE_ID = 3;

    /**
     * eBay names item specifics in the marketplace's language: the English name each one answers to
     */
    public const array LOCALIZED_ASPECT_NAMES = [
        'Marke'             => 'Brand',
        'Marca'             => 'Brand',
        'Abteilung'         => 'Department',
        'Departamento'      => 'Department',
        'Herstellernummer'  => 'MPN',
        'Außenmaterial'     => 'Exterior Material',
        'Material exterior' => 'Exterior Material',
    ];

    public function setTimeout(int $timeOut): void
    {
        $this->timeOut = $timeOut;
    }

    /**
     * Fields that require user action to fix
     */
    public const array ACTIONABLE_FIELDS = [
        'sku',
        'title',
        'description',
        'price',
        'quantity',
        'availableQuantity',
        'categoryId',
        'imageUrls',
        'aspects',
        'brand',
        'mpn',
        'upc',
        'ean',
        'isbn',
        'condition',
        'conditionDescription',
        'format',
        'listingPolicies',
        'fulfillmentPolicyId',
        'paymentPolicyId',
        'returnPolicyId',
        'merchantLocationKey',
        'pricingSummary',
    ];

    public function sanitizeForEbay($text): string
    {
        // Remove or replace problematic keywords
        $problematic = [
            'includes'   => 'contains',
            'include'    => 'contain',
            'javascript' => '',
            '.cookie'    => '',
            'cookie('    => '',
            'replace('   => '',
            'IFRAME'     => '',
            'META'       => '',
            'base href'  => '',
        ];

        $text = str_ireplace(array_keys($problematic), array_values($problematic), $text);

        return preg_replace('/\b(includes?|javascript)\b/i', '', $text);
    }

    /**
     * Check if an error requires user action
     */
    public static function isActionableError($errorResponse): bool
    {
        if (empty($errorResponse)) {
            return false;
        }

        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!isset($errors['errors']) || !is_array($errors['errors'])) {
            return false;
        }

        foreach ($errors['errors'] as $error) {
            // Check if the error has parameters with field names
            if (isset($error['parameters']) && is_array($error['parameters'])) {
                foreach ($error['parameters'] as $param) {
                    if (isset($param['name']) && in_array($param['name'], self::ACTIONABLE_FIELDS)) {
                        return true;
                    }
                }
            }

            // Check inputRefIds for field references (e.g., "$.product.title")
            if (isset($error['inputRefIds']) && is_array($error['inputRefIds'])) {
                foreach ($error['inputRefIds'] as $inputRef) {
                    foreach (self::ACTIONABLE_FIELDS as $field) {
                        if (str_contains(strtolower($inputRef), strtolower($field))) {
                            return true;
                        }
                    }
                }
            }

            // Check error-category-REQUEST errors often need user action
            if (isset($error['category']) && $error['category'] === 'REQUEST') {
                // Check if a message mentions any actionable fields
                $message = strtolower($error['message'] ?? '');
                foreach (self::ACTIONABLE_FIELDS as $field) {
                    if (str_contains($message, strtolower($field))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Get user-friendly error messages for display
     */
    public static function getDisplayErrors($errorResponse): ?array
    {
        if (!self::isActionableError($errorResponse)) {
            return null;
        }

        $errors        = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;
        $displayErrors = [];

        foreach ($errors['errors'] as $error) {
            $fieldName    = null;
            $errorMessage = $error['message'] ?? 'Unknown error';

            // Extract field name from parameters
            if (isset($error['parameters'])) {
                foreach ($error['parameters'] as $param) {
                    if (isset($param['name']) && in_array($param['name'], self::ACTIONABLE_FIELDS)) {
                        $fieldName = $param['name'];
                        break;
                    }
                }
            }

            // Extract field name from inputRefIds
            if (!$fieldName && isset($error['inputRefIds'])) {
                foreach ($error['inputRefIds'] as $inputRef) {
                    // Parse field name from JSON path like "$.product.title"
                    if (preg_match('/\$\.(?:\w+\.)*(\w+)/', $inputRef, $matches)) {
                        $possibleField = $matches[1];
                        if (in_array($possibleField, self::ACTIONABLE_FIELDS)) {
                            $fieldName = $possibleField;
                            break;
                        }
                    }
                }
            }

            // Try to extract a field from an error message
            if (!$fieldName) {
                foreach (self::ACTIONABLE_FIELDS as $field) {
                    if (stripos($errorMessage, $field) !== false) {
                        $fieldName = $field;
                        break;
                    }
                }
            }

            if ($fieldName) {
                if (!isset($displayErrors[$fieldName])) {
                    $displayErrors[$fieldName] = [];
                }
                $displayErrors[$fieldName][] = $errorMessage;
            }
        }

        return !empty($displayErrors) ? $displayErrors : null;
    }

    /**
     * The item specifics sent with the inventory item: every aspect the category requires, plus the ones
     * the product itself can answer.
     *
     * @param  array<string, mixed>  $categoryAspects
     * @return array<string, array<int, string>>
     */
    public function extractProductAttributes(Product $product, $categoryAspects): array
    {
        $aspectsByName = $this->aspectsByName($categoryAspects);
        $attributes    = [];

        foreach ($aspectsByName as $aspectName => $aspect) {
            if (!Arr::get($aspect, 'aspectConstraint.aspectRequired', false)) {
                continue;
            }

            $value = $this->pickAspectValue($aspect, $this->aspectCandidates($product, $aspectName, true));

            if ($value !== null) {
                $attributes[$aspectName] = [$value];
            }
        }

        $categoryNameFor = collect(array_keys($aspectsByName))
            ->mapWithKeys(fn (string $name) => [self::LOCALIZED_ASPECT_NAMES[$name] ?? $name => $name]);

        $isLocalizedCategory = $this->getCategoryTreeId() !== self::ENGLISH_CATEGORY_TREE_ID;

        foreach (self::PRODUCT_ASPECTS as $aspectName) {
            $sentAs = $categoryNameFor[$aspectName] ?? ($isLocalizedCategory ? null : $aspectName);

            if ($sentAs === null || isset($attributes[$sentAs])) {
                continue;
            }

            $candidates = array_filter($this->aspectCandidates($product, $aspectName, false));

            if (blank($candidates)) {
                continue;
            }

            $value = $this->pickAspectValue($aspectsByName[$sentAs] ?? [], $candidates);

            if ($value !== null) {
                $attributes[$sentAs] = [$value];
            }
        }

        return $attributes;
    }

    /**
     * A SELECTION_ONLY aspect only holds a value eBay itself lists: anything else is dropped, and the
     * listing is then refused for an item specific that is missing.
     *
     * @param  array<string, mixed>  $aspect
     * @param  array<int, mixed>  $candidates
     */
    public function pickAspectValue(array $aspect, array $candidates): ?string
    {
        $allowedValues = collect(Arr::get($aspect, 'aspectValues', []))
            ->pluck('localizedValue')
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->values();

        $selectionOnly = Arr::get($aspect, 'aspectConstraint.aspectMode') === 'SELECTION_ONLY' && $allowedValues->isNotEmpty();

        foreach ($candidates as $candidate) {
            $candidate = $this->sanitizeAspectValue($candidate);

            if ($candidate === null) {
                continue;
            }

            if (!$selectionOnly) {
                return $candidate;
            }

            $allowedValue = $allowedValues->first(fn (string $value) => strcasecmp($value, $candidate) === 0)
                ?? $allowedValues->first(fn (string $value) => mb_strlen($value) > 1 && preg_match('/\\b'.preg_quote($value, '/').'\\b/iu', $candidate) === 1);

            if ($allowedValue !== null) {
                return $allowedValue;
            }
        }

        return $allowedValues->first();
    }

    /**
     * The values worth trying for an aspect, best first. Only a required aspect falls back to naming the
     * product, since eBay will not publish without a value while an extra item specific can be left out.
     *
     * @return array<int, mixed>
     */
    private function aspectCandidates(Product $product, string $aspectName, bool $isRequired): array
    {
        $candidates = match (self::LOCALIZED_ASPECT_NAMES[$aspectName] ?? $aspectName) {
            'Brand'                                 => [$product->getBrand()?->name, self::DEFAULT_BRAND],
            'Department'                            => ['Unisex Adults', 'Unisex Adult', 'Unisex'],
            'EAN'                                   => [$product->barcode],
            'MPN', 'Manufacturer Part Number'       => [$product->code],
            'Material', 'Exterior Material'         => [$product->marketing_ingredients],
            'Country/Region of Manufacture'         => [$this->countryOfOriginName($product)],
            'Item Height'                           => [$this->dimensionAspectValue($product, 'h')],
            'Item Width'                            => [$this->dimensionAspectValue($product, 'w')],
            'Item Length', 'Item Depth'             => [$this->dimensionAspectValue($product, 'l')],
            default                                 => [],
        };

        if ($isRequired) {
            $candidates[] = $product->family?->name;
            $candidates[] = $product->name;
        }

        return $candidates;
    }

    /**
     * Marketing dimensions are held in metres, item specifics read in centimetres.
     */
    private function dimensionAspectValue(Product $product, string $dimension): string
    {
        $value = Arr::get($product->marketing_dimensions, $dimension);

        if (!is_numeric($value) || (float) $value <= 0) {
            $value = self::FALLBACK_DIMENSION_IN_METRES;
        }

        return round((float) $value * 100, 1).'cm';
    }

    /**
     * eBay names the country in full, the product holds its three letter code
     */
    private function countryOfOriginName(Product $product): ?string
    {
        return Arr::get(NaturalLanguage::make()->country($product->country_of_origin), 'name');
    }

    private function sanitizeAspectValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = Arr::first(Arr::flatten($value));
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || strcasecmp($value, self::UNSPECIFIED_ASPECT_VALUE) === 0) {
            return null;
        }

        return Str::limit($value, self::ASPECT_VALUE_MAX_LENGTH, '');
    }

    /**
     * @param  array<string, mixed>  $categoryAspects
     * @return array<string, array<string, mixed>>
     */
    private function aspectsByName($categoryAspects): array
    {
        return collect(Arr::get($categoryAspects, 'aspects', []))
            ->filter(fn ($aspect) => is_array($aspect) && filled(Arr::get($aspect, 'localizedAspectName')))
            ->keyBy('localizedAspectName')
            ->all();
    }

    /**
     * The item specifics eBay refused to publish the listing without, or refused because the category only
     * takes its own values for them. eBay reports them one at a time and separates the name from the rest
     * of the sentence with a non-breaking space.
     *
     * @return array<int, string>
     */
    public function parseMissingAspects(mixed $errorResponse): array
    {
        return array_values(array_unique(array_merge(
            $this->matchAspectNames($errorResponse, '/item specific\s+(.+?)\s+is missing/ui'),
            $this->parseStandardValueAspects($errorResponse)
        )));
    }

    /**
     * The item specifics eBay refused a custom value for: only a value from the category's own list publishes
     *
     * @return array<int, string>
     */
    public function parseStandardValueAspects(mixed $errorResponse): array
    {
        return $this->matchAspectNames($errorResponse, '/no longer support custom values for\s+(.+?)\./ui');
    }

    /**
     * @return array<int, string>
     */
    private function matchAspectNames(mixed $errorResponse, string $pattern): array
    {
        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!is_array($errors)) {
            return [];
        }

        $messages = collect(Arr::get($errors, 'errors', $errors))
            ->map(fn ($error) => is_array($error) ? Arr::get($error, 'message') : $error)
            ->push(Arr::get($errors, 'error'))
            ->filter(fn ($message) => is_string($message));

        $missingAspects = [];

        foreach ($messages as $message) {
            $message = str_replace(['\\u00a0', "\u{a0}"], ' ', $message);

            if (preg_match($pattern, $message, $matches)) {
                $missingAspects[] = trim($matches[1]);
            }
        }

        return array_values(array_unique($missingAspects));
    }

    /**
     * @param  array<string, mixed>  $categoryAspects
     * @param  array<int, string>  $missingAspects
     * @param  array<string, array<int, string>>  $aspects
     * @param  array<int, string>  $standardValueAspects  names eBay only takes its own values for, whatever the taxonomy says
     * @return array<string, array<int, string>>
     */
    public function fillMissingAspects(Product $product, $categoryAspects, array $missingAspects, array $aspects, array $standardValueAspects = []): array
    {
        $aspectsByName = $this->aspectsByName($categoryAspects);

        foreach ($missingAspects as $aspectName) {
            $aspect = $aspectsByName[$aspectName] ?? [];

            if (in_array($aspectName, $standardValueAspects, true)) {
                data_set($aspect, 'aspectConstraint.aspectMode', 'SELECTION_ONLY');
            }

            $value = $this->pickAspectValue($aspect, $this->aspectCandidates($product, $aspectName, true));

            if ($value === null || ($aspects[$aspectName] ?? null) === [$value]) {
                continue;
            }

            $aspects[$aspectName] = [$value];
        }

        return $aspects;
    }

    public function getFormattedDescriptions(string $description): string
    {
        $descriptions = mb_substr($description, 0, 4000);
        $descriptions = html_entity_decode($descriptions, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $descriptions = strip_tags($descriptions);

        $bannedWords = [
            'heal', 'heals', 'healing', 'healed',
            'cure', 'cures', 'cured', 'curing',
            'treat', 'treats', 'treated', 'treatment', 'treatments',
            'remedy', 'remedies',
            'therapy', 'therapies', 'therapeutic',
            'diagnose', 'diagnosis',
            'prevent', 'prevents', 'prevention',
            'medicine', 'medicinal', 'medicate',
            'antibacterial', 'antimicrobial', 'antifungal', 'antiviral',
            'detox', 'detoxify', 'detoxification',
            'pain relief', 'pain killer', 'painkiller',
        ];

        $pattern = '/\b(' . implode('|', array_map('preg_quote', $bannedWords)) . ')\b/iu';
        $descriptions = preg_replace($pattern, '', $descriptions);

        $descriptions = preg_replace('/\s+/', ' ', $descriptions);
        return trim($descriptions);
    }

    public function getCategoryTreeId(): int
    {
        $marketplace = Arr::get($this->getEbayConfig(), 'marketplace_id');

        return match ($marketplace) {
            'EBAY_ES' => 186,
            'EBAY_DE' => 77,
            default => self::ENGLISH_CATEGORY_TREE_ID
        };
    }

    /**
     * The item specifics a category defines, required or not, as returned by the Taxonomy API.
     *
     * Read on every upload, so the answer is held like the condition policies. Only an answer that
     * carries aspects is kept: a throttled or failed read would otherwise leave every later listing in
     * that category without its item specifics until the cache expired.
     *
     * @return array<string, mixed>
     */
    public function getItemAspectsForCategory($categoryId): array
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');
        $cacheKey      = 'ebay_item_aspects_'.$marketplaceId.'_'.$categoryId;

        $cachedAspects = Cache::get($cacheKey);
        if (is_array($cachedAspects)) {
            return $cachedAspects;
        }

        $categoryTree = $this->getCategoryTreeId();

        try {
            $endpoint = "/commerce/taxonomy/v1/category_tree/$categoryTree/get_item_aspects_for_category";

            $response = $this->makeEbayRequest('get', $endpoint, [
                'category_id' => $categoryId
            ]);
        } catch (Exception $e) {
            Log::error('Get Item Aspects For Category Error: '.$e->getMessage());

            return ['aspects' => []];
        }

        if (blank(Arr::get($response, 'aspects'))) {
            return ['aspects' => []];
        }

        Cache::put($cacheKey, $response, now()->addWeek());

        return $response;
    }

    /**
     * Names eBay asked for that this category's item specifics say nothing about
     *
     * @param  array<string, mixed>  $categoryAspects
     * @param  array<int, string>  $aspectNames
     * @return array<int, string>
     */
    public function unknownAspects($categoryAspects, array $aspectNames): array
    {
        return array_values(array_diff($aspectNames, array_keys($this->aspectsByName($categoryAspects))));
    }

    public function getRequiredItemAspectsForCategory($categoryId)
    {
        return collect(Arr::get($this->getItemAspectsForCategory($categoryId), 'aspects', []))->filter(function ($aspect, $key) {
            return $aspect['aspectConstraint']['aspectRequired'] === true;
        })->map(function ($aspect) {
            return [
                'name' => $aspect['localizedAspectName'],
                'dataType' => $aspect['aspectConstraint']['aspectDataType'],
                'mode' => $aspect['aspectConstraint']['aspectMode'],
                'cardinality' => $aspect['aspectConstraint']['itemToAspectCardinality']
            ];
        })->values();
    }

    /**
     * Item conditions eBay accepts for a category, as returned by the Sell Metadata API
     *
     * @return array<int, array{conditionId: string, conditionDescription: string}>
     */
    public function getItemConditionsForCategory(string $categoryId): array
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');
        $cacheKey      = 'ebay_item_conditions_'.$marketplaceId.'_'.$categoryId;

        $cachedConditions = Cache::get($cacheKey);
        if (is_array($cachedConditions)) {
            return $cachedConditions;
        }

        try {
            $endpoint = "/sell/metadata/v1/marketplace/$marketplaceId/get_item_condition_policies";

            $response = $this->makeEbayRequest('get', $endpoint, [], [
                'filter' => 'categoryIds:{'.$categoryId.'}'
            ]);
        } catch (Exception $e) {
            Log::error('Get Item Condition Policies Error: '.$e->getMessage());

            return [];
        }

        $conditions = Arr::get($response, 'itemConditionPolicies.0.itemConditions');

        if (!is_array($conditions)) {
            return [];
        }

        Cache::put($cacheKey, $conditions, now()->addWeek());

        return $conditions;
    }

    /**
     * Categories restrict which item conditions they take, and everything uploaded from Aiku is new.
     * An unreadable policy is treated as accepting it, so a metadata outage does not stop uploads.
     */
    public function categoryAcceptsNewCondition(string $categoryId): bool
    {
        $conditions = $this->getItemConditionsForCategory($categoryId);

        if (blank($conditions)) {
            return true;
        }

        return collect($conditions)->contains(
            fn ($condition) => (int) Arr::get($condition, 'conditionId') === self::NEW_CONDITION_ID
        );
    }

    public function getServicesWithCarrierInfo(): array
    {
        $marketplace = Arr::get($this->getEbayConfig(), 'marketplace_id');

        $services = [
            'EBAY_GB' => [
                'UK_RoyalMailNextDay' => [
                    'service_code' => 'UK_RoyalMailNextDay',
                    'service_name' => 'Royal Mail',
                    'carrier_code' => 'RoyalMail',
                    'carrier_name' => 'Royal Mail',
                ]
            ],
            'EBAY_DE' => [
                'DE_DHLPaket'              => [
                    'service_code' => 'DE_DHLPaket',
                    'service_name' => 'DHL Paket',
                    'carrier_code' => 'DHL',
                    'carrier_name' => 'DHL',
                ],
                'DE_DHLPackchen'           => [
                    'service_code' => 'DE_DHLPackchen',
                    'service_name' => 'DHL Päckchen',
                    'carrier_code' => 'DHL',
                    'carrier_name' => 'DHL',
                ],
                'DE_deutschePostWarenpost' => [
                    'service_code' => 'DE_deutschePostWarenpost',
                    'service_name' => 'DHL Kleinpaket',
                    'carrier_code' => 'DHL',
                    'carrier_name' => 'DHL',
                ],
                'DE_DHLExpress'            => [
                    'service_code' => 'DE_DHLExpress',
                    'service_name' => 'DHL Express',
                    'carrier_code' => 'DHL',
                    'carrier_name' => 'DHL',
                ],
                'DE_HermesPackchen'        => [
                    'service_code' => 'DE_HermesPackchen',
                    'service_name' => 'Hermes Päckchen',
                    'carrier_code' => 'HERMES',
                    'carrier_name' => 'Hermes',
                ],
                'DE_HermesPaket'           => [
                    'service_code' => 'DE_HermesPaket',
                    'service_name' => 'Hermes Paket',
                    'carrier_code' => 'HERMES',
                    'carrier_name' => 'Hermes',
                ],
                'DE_DPDClassic'            => [
                    'service_code' => 'DE_DPDClassic',
                    'service_name' => 'DPD Classic',
                    'carrier_code' => 'DPD',
                    'carrier_name' => 'DPD',
                ],
                'DE_DPDExpress'            => [
                    'service_code' => 'DE_DPDExpress',
                    'service_name' => 'DPD Express',
                    'carrier_code' => 'DPD',
                    'carrier_name' => 'DPD',
                ],
                'DE_GLSPaket'              => [
                    'service_code' => 'DE_GLSPaket',
                    'service_name' => 'GLS Paket',
                    'carrier_code' => 'GLS',
                    'carrier_name' => 'GLS',
                ],
                'DE_glsExpress'            => [
                    'service_code' => 'DE_glsExpress',
                    'service_name' => 'GLS Express',
                    'carrier_code' => 'GLS',
                    'carrier_name' => 'GLS',
                ],
                'DE_UPSStandard'           => [
                    'service_code' => 'DE_UPSStandard',
                    'service_name' => 'UPS Standard',
                    'carrier_code' => 'UPS',
                    'carrier_name' => 'UPS',
                ],
                'DE_UPSExpress'            => [
                    'service_code' => 'DE_UPSExpress',
                    'service_name' => 'UPS Express',
                    'carrier_code' => 'UPS',
                    'carrier_name' => 'UPS',
                ],
                'DE_DeutschePostBrief'     => [
                    'service_code' => 'DE_DeutschePostBrief',
                    'service_name' => 'Deutsche Post Brief',
                    'carrier_code' => 'DEUTSCHEPOST',
                    'carrier_name' => 'Deutsche Post',
                ],
                'DE_Pickup'                => [
                    'service_code' => 'DE_Pickup',
                    'service_name' => 'Selbstabholung (Collection)',
                    'carrier_code' => 'OTHER',
                    'carrier_name' => 'Sonstige (Other)',
                ],
                'DE_Sonstige'              => [
                    'service_code' => 'DE_Sonstige',
                    'service_name' => 'Sonstige (Other)',
                    'carrier_code' => 'OTHER',
                    'carrier_name' => 'Sonstige (Other)',
                ],
            ],
            'EBAY_ES' => [
                'ES_Correos'            => [
                    'service_code' => 'ES_Correos',
                    'service_name' => 'Correos',
                    'carrier_code' => 'CORREOS',
                    'carrier_name' => 'Correos',
                ],
                'ES_CorreosPaqueteAzul' => [
                    'service_code' => 'ES_CorreosPaqueteAzul',
                    'service_name' => 'Correos Paquete Azul',
                    'carrier_code' => 'CORREOS',
                    'carrier_name' => 'Correos',
                ],
                'ES_CorreosExpress'     => [
                    'service_code' => 'ES_CorreosExpress',
                    'service_name' => 'Correos Express',
                    'carrier_code' => 'CORREOSEXPRESS',
                    'carrier_name' => 'Correos Express',
                ],
                'ES_SEUR'               => [
                    'service_code' => 'ES_SEUR',
                    'service_name' => 'SEUR',
                    'carrier_code' => 'SEUR',
                    'carrier_name' => 'SEUR',
                ],
                'ES_Other'              => [
                    'service_code' => 'ES_Other',
                    'service_name' => 'Otro (Other)',
                    'carrier_code' => 'OTHER',
                    'carrier_name' => 'Otro (Other)',
                ],
            ],
        ];

        return $services[$marketplace] ?? $services['EBAY_GB'];
    }

    public function defaultCarrier(): array
    {
        return [
            'EBAY_GB' => [
                'service_code' => 'UK_RoyalMailNextDay',
                'service_name' => 'UK Royal Mail Next Day',
                'carrier_code' => 'RoyalMail',
                'carrier_name' => 'Royal Mail',
            ],
            'EBAY_DE' => [
                'service_code' => 'DE_Sonstige',
                'service_name' => 'Sonstige (Other)',
                'carrier_code' => 'Other',
                'carrier_name' => 'Other',
            ],
            'EBAY_ES' => [
                'service_code' => 'ES_Otros',
                'service_name' => 'Otro (Other)',
                'carrier_code' => 'Other',
                'carrier_name' => 'Otro (Other)',
            ]
        ];
    }

    /**
     * @return array{service_code: string, service_name: string, carrier_code: string, carrier_name: string}
     */
    public function getDefaultCarrierForMarketplace(?string $marketplaceId): array
    {
        $carriers = $this->defaultCarrier();

        return $carriers[$marketplaceId] ?? $carriers['EBAY_GB'];
    }

    protected function firstFilledValue(array $values, mixed $fallback): mixed
    {
        foreach ($values as $value) {
            if (filled($value)) {
                return $value;
            }
        }

        return $fallback;
    }

    /**
     * @return array{fulfillmentPolicyId: ?string, paymentPolicyId: ?string, returnPolicyId: ?string}
     */
    public function channelListingPolicies(): array
    {
        return [
            'fulfillmentPolicyId' => $this->fulfillment_policy_id,
            'paymentPolicyId'     => $this->payment_policy_id,
            'returnPolicyId'      => $this->return_policy_id,
        ];
    }

    /**
     * eBay's 25019 only says the listing or seller breaks an eBay policy; which policy (item location,
     * overseas warehouse, open account issues) is in the error's first parameter, and that is the message shown:
     * appended to eBay's generic text it would be cut off at the 300 characters the portfolio warning keeps
     *
     * @param  array<string, mixed>|null  $errorResponse
     */
    public static function errorMessage(?array $errorResponse): ?string
    {
        if ($errorResponse === null) {
            return null;
        }

        $message = Arr::get($errorResponse, 'errors.0.message');
        $reason  = Arr::get($errorResponse, 'errors.0.parameters.0.value');

        if (!$message || (int) Arr::get($errorResponse, 'errors.0.errorId') !== 25019 || !is_string($reason)) {
            return $message;
        }

        $reason = html_entity_decode(strip_tags($reason), ENT_QUOTES | ENT_HTML5);
        $reason = trim(preg_replace(['/\{e\d+-\d+x\}/', '/[\s\x{00A0}]+/u'], ['', ' '], $reason));

        return $reason ?: $message;
    }

    /**
     * eBay answers 25007 when the offer's postage policy is gone or has no service it can use, and spells it
     * "fulfilment" or "fulfillment" depending on the marketplace.
     */
    public function isFulfilmentPolicyError(mixed $errorResponse): bool
    {
        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!is_array($errors)) {
            return false;
        }

        return collect(Arr::get($errors, 'errors', []))
            ->contains(fn ($error) => (int) Arr::get($error, 'errorId') === 25007
                || preg_match('/fulfil+ment polic/i', (string) Arr::get($error, 'message')));
    }

    /**
     * eBay answers 25008 or 25009 when the offer's payment or return policy was deleted by the seller (PRE-47).
     *
     * @return array<int, string> the channel columns holding the refused policies
     */
    public function getRefusedPaymentOrReturnPolicyColumns(mixed $errorResponse): array
    {
        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!is_array($errors)) {
            return [];
        }

        $errors = collect(Arr::get($errors, 'errors', []));

        return array_keys(array_filter([
            'payment_policy_id' => $errors->contains(fn ($error) => (int) Arr::get($error, 'errorId') === 25008 || preg_match('/payment business polic/i', (string) Arr::get($error, 'message'))),
            'return_policy_id'  => $errors->contains(fn ($error) => (int) Arr::get($error, 'errorId') === 25009 || preg_match('/return business polic/i', (string) Arr::get($error, 'message'))),
        ]));
    }

    /**
     * The stored payment or return policy while eBay still lists it, otherwise the seller's first one, preferring
     * one that covers listings outside motor vehicles.
     * Null when eBay lists none, or could not be read.
     */
    public function getListedPolicyId(string $column, ?string $preferredPolicyId = null): ?string
    {
        [$policies, $idKey] = match ($column) {
            'payment_policy_id' => [Arr::get($this->getPaymentPolicies(), 'paymentPolicies', []), 'paymentPolicyId'],
            'return_policy_id'  => [Arr::get($this->getReturnPolicies(), 'returnPolicies', []), 'returnPolicyId'],
        };

        $listedPolicyIds = collect($policies)
            ->sortByDesc(fn ($policy) => collect(Arr::get($policy, 'categoryTypes', []))
                ->contains(fn ($categoryType) => Arr::get($categoryType, 'name') === 'ALL_EXCLUDING_MOTORS_VEHICLES'))
            ->pluck($idKey)
            ->filter()
            ->values();

        if ($preferredPolicyId && $listedPolicyIds->contains($preferredPolicyId)) {
            return $preferredPolicyId;
        }

        return $listedPolicyIds->first();
    }

    public function isLocationNotFoundError(mixed $errorResponse): bool
    {
        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!is_array($errors)) {
            return false;
        }

        return collect(Arr::get($errors, 'errors', []))
            ->contains(fn ($error) => str_contains((string) Arr::get($error, 'message'), 'Location information not found'));
    }

    public function isSystemError(mixed $errorResponse): bool
    {
        $errors = is_string($errorResponse) ? json_decode($errorResponse, true) : $errorResponse;

        if (!is_array($errors)) {
            return false;
        }

        return collect(Arr::get($errors, 'errors', []))
            ->contains(fn ($error) => (int) Arr::get($error, 'errorId') === 25001);
    }

    public function getMissingListingPolicy(): ?string
    {
        $requiredListingPolicies = [
            'postage policy'   => $this->fulfillment_policy_id,
            'payment policy'   => $this->payment_policy_id,
            'return policy'    => $this->return_policy_id,
            'inventory location' => $this->location_key,
        ];

        foreach ($requiredListingPolicies as $name => $value) {
            if (blank($value)) {
                return $name;
            }
        }

        return null;
    }

    public function getUsableFulfilmentPolicyIds(): Collection
    {
        $policies = Arr::get($this->getFulfilmentPolicies(), 'fulfillmentPolicies', []);

        return collect($policies)
            ->filter(function ($policy) {
                $coversListingCategory = collect(Arr::get($policy, 'categoryTypes', []))
                    ->contains(fn ($categoryType) => Arr::get($categoryType, 'name') === 'ALL_EXCLUDING_MOTORS_VEHICLES');

                $hasShippingService = collect(Arr::get($policy, 'shippingOptions', []))
                    ->flatMap(fn ($shippingOption) => Arr::get($shippingOption, 'shippingServices', []))
                    ->contains(fn ($shippingService) => filled(Arr::get($shippingService, 'shippingServiceCode')));

                return $coversListingCategory && $hasShippingService;
            })
            ->map(fn ($policy) => Arr::get($policy, 'fulfillmentPolicyId'))
            ->filter()
            ->values();
    }

    public function getUsableFulfilmentPolicyId(?string $preferredPolicyId = null): ?string
    {
        $usablePolicyIds = $this->getUsableFulfilmentPolicyIds();

        if ($preferredPolicyId && $usablePolicyIds->contains($preferredPolicyId)) {
            return $preferredPolicyId;
        }

        return $usablePolicyIds->first();
    }

    public function getServicesForOptions(): array
    {
        return array_map(function ($service) {
            return $service['service_name'];
        }, $this->getServicesWithCarrierInfo());
    }

    /**
     * eBay API configuration
     *
     * @throws \Exception
     */
    protected function getEbayConfig(): array
    {
        $shop = $this->shop ?? $this->customer?->shop ?? $this->customerSalesChannel?->shop;

        if ($shop === null) {
            throw new Exception('Shop not found');
        }

        $marketplace = $this->marketplace ?? Arr::get($shop->settings, 'ebay.marketplace_id');

        return [
            'client_id'      => config('services.ebay.client_id'),
            'client_secret'  => config('services.ebay.client_secret'),
            'redirect_uri'   => Arr::get($shop->settings, 'ebay.redirect_key'),
            'sandbox'        => config('services.ebay.sandbox'),
            'access_token'   => Arr::get($this->settings, 'credentials.ebay_access_token'),
            'refresh_token'  => Arr::get($this->settings, 'credentials.ebay_refresh_token'),
            'marketplace_id' => $marketplace,
            'handling_days'  => (int) Arr::get($shop->settings, 'ebay.handling_days', self::DEFAULT_HANDLING_DAYS),
            'currency'       => match ($marketplace) {
                'EBAY_ES', 'EBAY_DE' => 'EUR',
                'EBAY_GB' => 'GBP',
                default => $shop->currency?->code
            }
        ];
    }

    /**
     * Get eBay OAuth token endpoint URL
     *
     * @throws \Exception
     */
    protected function getEbayTokenUrl(): string
    {
        $config = $this->getEbayConfig();

        return $config['sandbox']
            ? 'https://api.sandbox.ebay.com/identity/v1/oauth2/token'
            : 'https://api.ebay.com/identity/v1/oauth2/token';
    }

    /**
     * Get eBay API base URL
     *
     * @throws \Exception
     */
    protected function getEbayBaseUrl(): string
    {
        $config = $this->getEbayConfig();

        return $config['sandbox']
            ? 'https://api.sandbox.ebay.com'
            : 'https://api.ebay.com';
    }

    /**
     * Get eBay OAuth base URL
     *
     * @throws \Exception
     */
    protected function getEbayOAuthUrl(): string
    {
        $config = $this->getEbayConfig();

        return $config['sandbox']
            ? 'https://auth.sandbox.ebay.com'
            : 'https://auth.ebay.com';
    }

    /**
     * Generate eBay OAuth authorization URL
     *
     * @throws \Exception
     */
    public function getEbayAuthUrl($state = null): string
    {
        $config = $this->getEbayConfig();

        $scopes = [
            'https://api.ebay.com/oauth/api_scope',
            'https://api.ebay.com/oauth/api_scope/sell.marketing.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.marketing',
            'https://api.ebay.com/oauth/api_scope/sell.inventory.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.inventory',
            'https://api.ebay.com/oauth/api_scope/sell.account.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.account',
            'https://api.ebay.com/oauth/api_scope/sell.fulfillment.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.fulfillment',
            'https://api.ebay.com/oauth/api_scope/sell.analytics.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.stores',
            'https://api.ebay.com/oauth/api_scope/sell.stores.readonly',
            'https://api.ebay.com/oauth/api_scope/commerce.identity.readonly'
        ];

        $params = [
            'client_id'     => $config['client_id'],
            'redirect_uri'  => $config['redirect_uri'],
            'response_type' => 'code',
            'scope'         => implode(' ', $scopes),
        ];

        if ($state) {
            $params['state'] = $state;
        }

        $queryString = http_build_query($params);


        return $this->getEbayOAuthUrl()."/oauth2/authorize?$queryString";
    }

    /**
     * Refresh access token using refresh token
     *
     * @throws \Exception
     */
    public bool $ebayAuthRevoked = false;

    public function refreshEbayToken()
    {
        $config = $this->getEbayConfig();

        $scopes = [
            'https://api.ebay.com/oauth/api_scope',
            'https://api.ebay.com/oauth/api_scope/sell.marketing.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.marketing',
            'https://api.ebay.com/oauth/api_scope/sell.inventory.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.inventory',
            'https://api.ebay.com/oauth/api_scope/sell.account.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.account',
            'https://api.ebay.com/oauth/api_scope/sell.fulfillment.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.fulfillment',
            'https://api.ebay.com/oauth/api_scope/sell.analytics.readonly',
            'https://api.ebay.com/oauth/api_scope/sell.stores',
            'https://api.ebay.com/oauth/api_scope/sell.stores.readonly',
            'https://api.ebay.com/oauth/api_scope/commerce.identity.readonly'
        ];

        if (!$config['refresh_token']) {
            throw new EbayApiException('No refresh token available');
        }

        try {
            $response = Http::asForm()->withHeaders([
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Authorization' => 'Basic '.base64_encode($config['client_id'].':'.$config['client_secret'])
            ])->post($this->getEbayTokenUrl(), [
                'grant_type'    => 'refresh_token',
                'refresh_token' => $config['refresh_token'],
                'scope'         => implode(' ', $scopes),
            ]);

            if ($response->successful()) {
                $tokenData = $response->json();

                // Update stored tokens
                UpdateEbayUser::run($this, [
                    'settings' => [
                        'credentials' => [
                            'ebay_access_token'     => $tokenData['access_token'],
                            'ebay_refresh_token'    => $config['refresh_token'],
                            'ebay_token_expires_at' => now()->addSeconds($tokenData['expires_in'])
                        ]
                    ]
                ]);

                return $tokenData;
            }

            if ($response->status() === 400 && Arr::get($response->json(), 'error') === 'invalid_grant') {
                $this->ebayAuthRevoked = true;
            }
        } catch (Exception $e) {
            Log::error('eBay Token Refresh Error: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Get a valid eBay access token (refresh if needed)
     *
     * @throws \Exception
     */
    public function getEbayAccessToken()
    {
        $config = $this->getEbayConfig();

        // Check if a token exists and is not expired
        if ($config['access_token'] && Arr::get($this->settings, 'credentials.ebay_token_expires_at')) {
            return $config['access_token'];
        }

        // Try to refresh the token if we have a refresh token
        if ($config['refresh_token']) {
            $tokenData = $this->refreshEbayToken();

            return $tokenData['access_token'];
        }

        return null;
    }

    /**
     * Check if a user is authenticated with eBay
     */
    public function isEbayAuthenticated(): bool
    {
        return !empty(Arr::get($this->settings, 'credentials.ebay_access_token')) && !empty(Arr::get($this->settings, 'credentials.ebay_refresh_token'));
    }

    /**
     * Revoke eBay tokens
     */
    public function revokeEbayTokens(): bool
    {
        try {
            $config = $this->getEbayConfig();

            if ($config['access_token']) {
                Http::withHeaders([
                    'Authorization' => 'Basic '.base64_encode($config['client_id'].':'.$config['client_secret'])
                ])->post($this->getEbayOAuthUrl().'/identity/v1/oauth2/revoke', [
                    'token' => $config['access_token']
                ]);
            }

            // Clear stored tokens
            UpdateEbayUser::run($this, [
                'settings' => [
                    'credentials' => []
                ]
            ]);

            return true;
        } catch (Exception $e) {
            Log::error('eBay Token Revocation Error: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Make an authenticated request to eBay API
     *
     * @throws \Exception
     */
    protected function makeEbayRequest($method, $endpoint, $data = [], $queryParams = [])
    {
        try {
            $token = $this->getEbayAccessToken();
            $url   = $this->getEbayBaseUrl().$endpoint;
            $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

            $contentLanguage = match ($marketplaceId) {
                'EBAY_DE' => 'de-DE',
                'EBAY_ES' => 'es-ES',
                default => 'en-GB'
            };

            $response = Http::withHeaders([
                'Authorization'           => 'Bearer '.$token,
                'Content-Type'            => 'application/json',
                'Accept'                  => 'application/json',
                'Content-Language'        => $contentLanguage,
                'X-EBAY-C-MARKETPLACE-ID' => $marketplaceId
            ])->withQueryParameters($queryParams)
                ->$method(
                    $url,
                    $data
                );

            if ($response->successful()) {
                return $response->json();
            }

            // If unauthorized, try to refresh the token once
            if ($response->status() === 401) {
                $token    = Arr::get($this->refreshEbayToken(), 'access_token');
                $response = Http::withHeaders([
                    'Authorization'           => 'Bearer '.$token,
                    'Content-Type'            => 'application/json',
                    'Accept'                  => 'application/json',
                    'Content-Language'        => $contentLanguage,
                    'X-EBAY-C-MARKETPLACE-ID' => $marketplaceId
                ])->withQueryParameters($queryParams)
                    ->$method(
                        $url,
                        $data
                    );

                return $response->json() ?? [];
            }

            return $response->json();
        } catch (Exception $e) {
            Log::error('eBay Token Error: '.$e->getMessage());

            return [$e->getMessage()];
        }

        return [];
    }

    /**
     * Get user's eBay products/listings
     */
    public function getProducts($limit = 50, $offset = 0)
    {
        try {
            $params = [
                'offset' => $offset,
                'limit'  => $limit,
            ];

            $endpoint    = "/sell/inventory/v1/inventory_item";

            return $this->makeEbayRequest('get', $endpoint, queryParams: $params);
        } catch (Exception $e) {
            Log::error('Get eBay Products Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Search products by SKU or title
     */
    public function searchProducts($query, $type = 'sku', $limit = 50, $offset = 0)
    {
        try {
            $params = [
                'limit'  => $limit,
                'offset' => $offset
            ];

            if ($type === 'title') {
                $params['q'] = $query;
            } elseif ($type === 'id') {
                $params['id'] = $query;
            } else {
                $params['sku'] = $query;
            }

            $queryString = http_build_query($params);
            $endpoint    = "/sell/inventory/v1/inventory_item?$queryString";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Search eBay Products Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get a specific product by SKU
     */
    public function getProduct($sku)
    {
        try {
            $endpoint = "/sell/inventory/v1/inventory_item/$sku";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get eBay Product Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }


    /**
     * Create/Store product on eBay
     */
    public function storeProduct($productData)
    {
        try {
            $sku      = Arr::pull($productData, 'sku');
            $endpoint = "/sell/inventory/v1/inventory_item/$sku";

            return $this->makeEbayRequest('put', $endpoint, $productData);
        } catch (Exception $e) {
            Log::error('Store eBay Product Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Update existing product on eBay
     */
    public function updateProduct($sku, $productData)
    {
        try {
            $endpoint = "/sell/inventory/v1/inventory_item/$sku";

            return $this->makeEbayRequest('put', $endpoint, $productData);
        } catch (Exception $e) {
            Log::error('Update eBay Product Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Update existing product on eBay
     */
    public function updateProductPriceAndQuantity($productData)
    {
        try {
            $endpoint = "/sell/inventory/v1/bulk_update_price_quantity";

            return $this->makeEbayRequest('post', $endpoint, $productData);
        } catch (Exception $e) {
            Log::error('Update eBay Product Price and Quantity Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Store offer on eBay
     *
     * @throws \Exception
     */
    public function storeOffer($offerData)
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');
        $currency      = Arr::get($this->getEbayConfig(), 'currency');

        if ($missingListingPolicy = $this->getMissingListingPolicy()) {
            return ['error' => 'The eBay channel has no '.$missingListingPolicy.', reconnect the channel or run ebay:check before uploading.'];
        }

        $data = [
            "sku"                 => Arr::get($offerData, 'sku'),
            "marketplaceId"       => $marketplaceId,
            "format"              => "FIXED_PRICE",
            "listingDescription"  => Arr::get($offerData, 'description'),
            "availableQuantity"   => Arr::get($offerData, 'quantity', 1),
            "pricingSummary"      => [
                "price" => [
                    "value"    => Arr::get($offerData, 'price', 0),
                    "currency" => $currency
                ]
            ],
            "listingPolicies"     => $this->channelListingPolicies(),
            "categoryId"          => Arr::get($offerData, 'category_id'),
            "merchantLocationKey" => $this->location_key,
        ];

        try {
            $endpoint = "/sell/inventory/v1/offer";

            return $this->makeEbayRequest('post', $endpoint, $data);
        } catch (Exception $e) {
            Log::error('Create eBay Product Offer: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get listing by SKU
     */
    public function getListing($sku)
    {
        try {
            $endpoint = "/sell/inventory/v1/listing/$sku";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get eBay Listing Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function getListings($limit = 50, $offset = 0)
    {
        try {
            $endpoint = "/sell/inventory/v1/listing";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'limit'  => $limit,
                'offset' => $offset
            ]);
        } catch (Exception $e) {
            Log::error('Get eBay Listings Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * The price the seller set on a live listing, read from the listing itself (Trading GetItem): StartPrice, or
     * the price before a markdown sale while one runs. On a multi-variation listing it is the price of the variation
     * with this SKU. The Inventory API offer never learns of a price the seller changes in Seller Hub.
     *
     * @return array{value: string, currency: string}|null null when no variation has this SKU or its sale hides the price
     *
     * @throws \Exception when eBay does not give the listing
     */
    public function getListingPrice(string $listingId, ?string $sku = null): ?array
    {
        $response = $this->getTradingItem($listingId, ['Item.StartPrice', 'Item.SellingStatus.PromotionalSaleDetails', 'Item.Variations']);

        $item = $response?->Item;

        if (!$item) {
            throw new Exception('eBay did not give listing '.$listingId.': '.((string) $response?->Errors?->LongMessage ?: 'no answer'));
        }

        $price = $item->SellingStatus->PromotionalSaleDetails->OriginalPrice ?? $item->StartPrice;

        if (isset($item->Variations)) {
            $price = null;

            foreach ($item->Variations->Variation as $variation) {
                if (strcasecmp((string) $variation->SKU, (string) $sku) === 0 && !isset($variation->SellingStatus->PromotionalSaleDetails)) {
                    $price = $variation->StartPrice;
                }
            }
        }

        return filled((string) $price) ? ['value' => (string) $price, 'currency' => (string) $price['currencyID']] : null;
    }

    /**
     * What eBay itself holds for a listing (Trading GetItem). The Inventory API offer is not the last word: it can
     * say PUBLISHED on a listing that ended, and its quantity is wrong on sold-out listings (PRE-179).
     *
     * A listing hidden for a policy or KYC problem is answered as a failure that still carries the item, Active:
     * it comes back when the seller fixes the problem, so it is not gone. Gone is a listing eBay has ended
     * (Completed, Ended) or no longer gives at all (error 17).
     *
     * @return array{gone: bool, left: int|null}|null left is null when it can not be read, the whole answer is null when eBay gave nothing to go by
     */
    public function getListingState(string $listingId, ?string $sku = null): ?array
    {
        $response = $this->getTradingItem($listingId, ['Item.Quantity', 'Item.SellingStatus', 'Item.Variations']);

        foreach ($response?->Errors ?? [] as $error) {
            if ((string) $error->ErrorCode === self::TRADING_ITEM_NOT_ACCESSIBLE_ERROR_CODE) {
                return ['gone' => true, 'left' => 0];
            }
        }

        $item   = $response?->Item;
        $status = (string) $item?->SellingStatus?->ListingStatus;

        if ($status === '') {
            return null;
        }

        $counted = $item;

        if (isset($item->Variations)) {
            $counted = null;

            foreach ($item->Variations->Variation as $variation) {
                if (strcasecmp((string) $variation->SKU, (string) $sku) === 0) {
                    $counted = $variation;
                }
            }
        }

        return [
            'gone' => in_array($status, ['Completed', 'Ended'], true),
            'left' => $counted && isset($counted->Quantity) ? (int) $counted->Quantity - (int) $counted->SellingStatus->QuantitySold : null,
        ];
    }

    /**
     * @param  array<int, string>  $outputSelectors
     */
    private function getTradingItem(string $listingId, array $outputSelectors): ?SimpleXMLElement
    {
        $request = '<?xml version="1.0" encoding="utf-8"?><GetItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"><ItemID>'.e($listingId).'</ItemID>'
            .implode('', array_map(fn (string $selector) => '<OutputSelector>'.$selector.'</OutputSelector>', [...$outputSelectors, 'Errors'])).'</GetItemRequest>';

        $siteId = match (Arr::get($this->getEbayConfig(), 'marketplace_id')) {
            'EBAY_ES' => '186',
            'EBAY_DE' => '77',
            default => '3'
        };

        $read = fn (?string $token) => @simplexml_load_string(Http::withHeaders([
            'X-EBAY-API-IAF-TOKEN'           => $token,
            'X-EBAY-API-CALL-NAME'           => 'GetItem',
            'X-EBAY-API-SITEID'              => $siteId,
            'X-EBAY-API-COMPATIBILITY-LEVEL' => '1193',
        ])->withBody($request, 'text/xml')->post($this->getEbayBaseUrl().'/ws/api.dll')->body()) ?: null;

        $response = $read($this->getEbayAccessToken());

        if (in_array((string) $response?->Errors?->ErrorCode, self::TRADING_TOKEN_ERROR_CODES, true)) {
            $response = $read(Arr::get($this->refreshEbayToken(), 'access_token'));
        }

        return $response;
    }

    /**
     * Every Inventory API write to a live listing can put the offer's stored price back on it, so a write that
     * is not meant to change the price must carry the listing's own price when the seller changed it in Seller Hub.
     *
     * When eBay does not give the listing the write goes ahead without it, as it did before: holding back a stock
     * push to zero would leave the product on sale, and an ended listing must still reach markBrokenIfListingEnded.
     *
     * @return array{value: string, currency: string}|null null when the offer already holds the listing's price
     */
    public function sellerPriceToKeep(array $offer): ?array
    {
        $listingId = Arr::get($offer, 'listing.listingId');

        if (Arr::get($offer, 'status') !== 'PUBLISHED' || Arr::get($offer, 'format') !== 'FIXED_PRICE' || blank($listingId)) {
            return null;
        }

        try {
            $listingPrice = $this->getListingPrice($listingId, Arr::get($offer, 'sku'));
        } catch (Exception $e) {
            Log::warning('eBay listing price not read, write sent without it: '.$e->getMessage());

            return null;
        }

        return !$listingPrice || (float) $listingPrice['value'] === (float) Arr::get($offer, 'pricingSummary.price.value') ? null : $listingPrice;
    }

    /**
     * Writes the seller's Seller Hub price into the offer before a write that would otherwise put the offer's old price back.
     *
     * @return array<string, mixed>|null eBay's refusal, null when nothing was needed or eBay took it
     */
    public function keepSellerPriceOnOffer(array $offer): ?array
    {
        if (!$sellerPrice = $this->sellerPriceToKeep($offer)) {
            return null;
        }

        $response = $this->updateProductPriceAndQuantity([
            'requests' => [['sku' => Arr::get($offer, 'sku'), 'offers' => [['offerId' => Arr::get($offer, 'offerId'), 'price' => $sellerPrice]]]],
        ]);

        return in_array((int) Arr::get($response, 'responses.0.statusCode'), [200, 204]) ? null : (array) $response;
    }

    /**
     * Get offers by inventory item SKU
     */
    public function getOffers($fields)
    {
        try {
            $endpoint = "/sell/inventory/v1/offer";

            $response = $this->makeEbayRequest('get', $endpoint, [], $fields);

            if (is_array(Arr::get($response, 'offers'))) {
                [$response['offers'], $response['offersOnOtherMarketplaces']] = $this->splitOffersByMarketplace($response['offers']);
            }

            return $response;
        } catch (Exception $e) {
            Log::error('Get eBay Offers Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * eBay answers every offer the account holds for a SKU, whichever marketplace the request names, and one
     * account can serve channels on several marketplaces (PRE-221: eBay.co.uk and eBay.de). An offer on another
     * marketplace belongs to another channel: it is never this channel's to read a price from, replace or delete.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} this channel's offers, then the others
     */
    public function splitOffersByMarketplace(array $offers): array
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        return collect($offers)
            ->partition(fn ($offer) => blank($marketplaceId) || Arr::get($offer, 'marketplaceId', $marketplaceId) === $marketplaceId)
            ->map(fn ($part) => $part->values()->all())
            ->all();
    }

    /**
     * eBay only serves offers one SKU at a time, so a whole page of SKUs is looked up
     * concurrently rather than in a chain of round trips.
     *
     * @param  array<int, string>  $skus
     * @return array<string, array> offers keyed by SKU, SKUs without an offer are left out
     */
    public function getOffersForSkus(array $skus): array
    {
        if (blank($skus)) {
            return [];
        }

        try {
            $token       = $this->getEbayAccessToken();
            $offersBySku = [];
            $retried     = false;

            foreach (array_chunk(array_values(array_unique($skus)), self::OFFER_LOOKUP_CHUNK) as $chunk) {
                $responses = $this->poolOfferRequests($chunk, $token);

                $unauthorised = collect($responses)->contains(
                    fn ($response) => $response instanceof Response && $response->status() === 401
                );

                if ($unauthorised && !$retried) {
                    $retried   = true;
                    $token     = Arr::get($this->refreshEbayToken(), 'access_token');
                    $responses = $this->poolOfferRequests($chunk, $token);
                }

                foreach ($chunk as $sku) {
                    $response = $responses[$sku] ?? null;

                    if (!$response instanceof Response || !$response->successful()) {
                        continue;
                    }

                    [$offers] = $this->splitOffersByMarketplace(Arr::get($response->json(), 'offers', []));

                    if (filled($offers)) {
                        $offersBySku[$sku] = $offers;
                    }
                }
            }

            return $offersBySku;
        } catch (Exception $e) {
            Log::error('Get eBay Offers For Skus Error: '.$e->getMessage());

            return [];
        }
    }

    /**
     * @param  array<int, string>  $skus
     */
    private function poolOfferRequests(array $skus, ?string $token): array
    {
        $url           = $this->getEbayBaseUrl().'/sell/inventory/v1/offer';
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        return Http::pool(fn (Pool $pool) => array_map(
            fn ($sku) => $pool->as($sku)
                ->withHeaders([
                    'Authorization'           => 'Bearer '.$token,
                    'Accept'                  => 'application/json',
                    'X-EBAY-C-MARKETPLACE-ID' => $marketplaceId
                ])
                ->get($url, ['sku' => $sku]),
            $skus
        ));
    }

    /**
     * Get offer by offer ID
     */
    public function getOffer($offerId)
    {
        try {
            $endpoint = "/sell/inventory/v1/offer/$offerId";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get eBay Offer Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }


    /**
     * Update offer by offer ID.
     *
     * eBay's offer PUT is a full replace: any field omitted from the payload is deleted
     * from the offer. To avoid wiping seller data (listing description, policies, category,
     * pricing) the current offer is fetched first and only the provided fields are overlaid.
     *
     * @throws \Exception
     */
    public function updateOffer($offerId, array $offerData)
    {
        $currency = Arr::get($this->getEbayConfig(), 'currency');

        try {
            $currentOffer = $this->getOffer($offerId);

            if (!Arr::get($currentOffer, 'offerId')) {
                return $currentOffer;
            }

            $data = Arr::only($currentOffer, [
                'availableQuantity',
                'categoryId',
                'charity',
                'extendedProducerResponsibility',
                'format',
                'hideBuyerDetails',
                'includeCatalogProductDetails',
                'listingDescription',
                'listingDuration',
                'listingPolicies',
                'listingStartDate',
                'lotSize',
                'merchantLocationKey',
                'pricingSummary',
                'quantityLimitPerBuyer',
                'regulatory',
                'secondaryCategoryId',
                'storeCategoryNames',
                'tax',
            ]);
            $data = array_filter($data, fn ($value) => $value !== []);

            if (filled(Arr::get($offerData, 'description'))) {
                data_set($data, 'listingDescription', Arr::get($offerData, 'description'));
            }

            if (Arr::has($offerData, 'quantity')) {
                data_set($data, 'availableQuantity', Arr::get($offerData, 'quantity'));
            }

            if (Arr::has($offerData, 'price')) {
                data_set($data, 'pricingSummary.price', [
                    'value'    => Arr::get($offerData, 'price'),
                    'currency' => $currency
                ]);
            }

            if (Arr::get($offerData, 'category_id')) {
                data_set($data, 'categoryId', Arr::get($offerData, 'category_id'));
            }

            if (blank(Arr::get($data, 'format'))) {
                data_set($data, 'format', 'FIXED_PRICE');
            }

            if (Arr::has($offerData, 'fulfillment_policy_from')) {
                if (Arr::get($data, 'listingPolicies.fulfillmentPolicyId') !== Arr::get($offerData, 'fulfillment_policy_from')) {
                    return ['skipped' => true];
                }

                data_set($data, 'listingPolicies.fulfillmentPolicyId', $this->fulfillment_policy_id);
            }

            if (!Arr::has($offerData, 'price') && $sellerPrice = $this->sellerPriceToKeep($currentOffer)) {
                data_set($data, 'pricingSummary.price', $sellerPrice);
            }

            $useChannelPolicies = (bool) Arr::get($offerData, 'use_channel_policies');

            if ($useChannelPolicies || blank(Arr::get($data, 'merchantLocationKey'))) {
                data_set($data, 'merchantLocationKey', $this->location_key);
            }

            if (filled(Arr::get($offerData, 'merchant_location_key'))) {
                data_set($data, 'merchantLocationKey', Arr::get($offerData, 'merchant_location_key'));
            }

            if ($useChannelPolicies || blank(Arr::get($data, 'listingPolicies'))) {
                data_set($data, 'listingPolicies', $this->channelListingPolicies());
            }

            $endpoint      = "/sell/inventory/v1/offer/$offerId";
            $offerResponse = $this->makeEbayRequest('put', $endpoint, $data);

            if (self::ebayResponseError($offerResponse) || blank(Arr::get($offerData, 'title')) || blank(Arr::get($currentOffer, 'sku'))) {
                return $offerResponse;
            }

            $titleResponse = $this->updateInventoryItemTitle(Arr::get($currentOffer, 'sku'), Arr::get($offerData, 'title'));

            return self::ebayResponseError($titleResponse) ? $titleResponse : $offerResponse;
        } catch (Exception $e) {
            Log::error('Update eBay Offer Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }


    /**
     * The listing title belongs to the inventory item, not the offer, and eBay carries it to the live listing.
     * The inventory item PUT is a full replace too, so the current item is read back and only the title changes.
     */
    public function updateInventoryItemTitle(string $sku, string $title): array
    {
        $title         = mb_substr($title, 0, 80);
        $inventoryItem = $this->getProduct($sku);

        if (!is_array($inventoryItem) || !Arr::has($inventoryItem, 'product')) {
            return ['error' => self::ebayResponseError($inventoryItem) ?? 'eBay inventory item '.$sku.' not found'];
        }

        if (filled(Arr::get($inventoryItem, 'groupIds'))) {
            return ['error' => 'Multi-variation listing: its title is set on the eBay group, change it on eBay'];
        }

        if (Arr::get($inventoryItem, 'product.title') === $title) {
            return [];
        }

        $data = Arr::only($inventoryItem, [
            'availability',
            'condition',
            'conditionDescription',
            'conditionDescriptors',
            'locale',
            'packageWeightAndSize',
            'product',
        ]);
        data_set($data, 'product.title', $title);

        $response = $this->updateProduct($sku, $data);
        $error    = self::ebayResponseError($response);

        return $error ? ['error' => $error] : [];
    }

    /**
     * makeEbayRequest reports failure as ['errors' => [...]] from eBay, ['error' => msg], or [msg] when the request itself threw.
     */
    public static function ebayResponseError(mixed $response): ?string
    {
        if (!is_array($response) || blank($response)) {
            return null;
        }

        if ($errors = Arr::get($response, 'errors')) {
            $message = Arr::get($errors, '0.message');
            if ($message === null) {
                return json_encode($errors);
            }

            $longMessage = Arr::get($errors, '0.longMessage');
            $parameters  = collect(Arr::get($errors, '0.parameters', []))
                ->map(fn ($parameter) => trim(Arr::get($parameter, 'name', '').' '.Arr::get($parameter, 'value', '')))
                ->filter()
                ->implode(', ');

            return trim(implode(' ', array_filter([
                $message,
                filled($longMessage) && $longMessage !== $message ? $longMessage : null,
                $parameters !== '' ? '('.$parameters.')' : null,
            ])));
        }

        if ($error = Arr::get($response, 'error')) {
            return is_string($error) ? $error : json_encode($error);
        }

        if (array_is_list($response)) {
            return is_string($response[0]) ? $response[0] : json_encode($response);
        }

        return null;
    }

    /**
     * Delete product from eBay
     */
    public function deleteProduct($sku)
    {
        try {
            $endpoint = "/sell/inventory/v1/inventory_item/$sku";

            return $this->makeEbayRequest('delete', $endpoint);
        } catch (Exception $e) {
            Log::error('Delete eBay Product Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function deleteOffer(string $offerId): array
    {
        try {
            return $this->makeEbayRequest('delete', "/sell/inventory/v1/offer/$offerId") ?? [];
        } catch (Exception $e) {
            Log::error('Delete eBay Offer Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Delete offer from eBay
     */
    public function withdrawOffer($offerId)
    {
        try {
            $endpoint = "/sell/inventory/v1/offer/$offerId/withdraw";

            return $this->makeEbayRequest('post', $endpoint);
        } catch (Exception $e) {
            Log::error('Delete eBay Offer Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay orders
     */
    public function getOrders($limit = 50, $offset = 0, $orderIds = null, $filter = null)
    {
        try {
            $params = [
                'limit'  => $limit,
                'offset' => $offset
            ];

            if ($orderIds) {
                $params['orderIds'] = is_array($orderIds) ? implode(',', $orderIds) : $orderIds;
            }

            if ($filter) {
                $params['filter'] = $filter;
            }

            $endpoint    = "/sell/fulfillment/v1/order";

            return $this->makeEbayRequest('get', $endpoint, [], $params);
        } catch (Exception $e) {
            Log::error('Get eBay Orders Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get a specific order by ID
     */
    public function getOrder($orderId)
    {
        try {
            $endpoint = "/sell/fulfillment/v1/order/$orderId";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get eBay Order Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Fulfill/Ship an order
     */
    public function fulfillOrder($orderId, $fulfillmentData)
    {
        try {
            $endpoint = "/sell/fulfillment/v1/order/$orderId/shipping_fulfillment";

            $fulfillment = [
                'lineItems'   => $fulfillmentData['line_items'],
                'shippedDate' => now()->toISOString(),
            ];

            if (filled(Arr::get($fulfillmentData, 'tracking_number'))) {
                $fulfillment['trackingNumber']      = $fulfillmentData['tracking_number'];
                $fulfillment['shippingCarrierCode'] = Arr::get($fulfillmentData, 'carrier_code') ?: 'Other';
            }

            return $this->makeEbayRequest('post', $endpoint, $fulfillment);
        } catch (Exception $e) {
            $errMsg = 'Fulfill eBay Order Error: '.$e->getMessage();
            \Sentry::captureMessage($errMsg);

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get buyer/customer information (from orders)
     */
    public function getCustomers($limit = 50, $offset = 0)
    {
        try {
            // eBay doesn't have a direct customer endpoint, we get customers from orders
            $orders = $this->getOrders($limit, $offset);

            if (isset($orders['orders'])) {
                $customers = [];
                foreach ($orders['orders'] as $order) {
                    if (isset($order['buyer'])) {
                        $customers[] = [
                            'username' => $order['buyer']['username'],
                            'email'    => $order['buyer']['buyerRegistrationAddress']['email'] ?? null,
                            'name'     => $order['buyer']['buyerRegistrationAddress']['fullName'] ?? null,
                            'address'  => $order['fulfillmentStartInstructions'][0]['shippingStep']['shipTo'] ?? null
                        ];
                    }
                }

                return array_unique($customers, SORT_REGULAR);
            }

            return $orders;
        } catch (Exception $e) {
            Log::error('Get eBay Customers Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Publish listing to eBay
     */
    public function publishListing($offerId)
    {
        try {
            $endpoint = "/sell/inventory/v1/offer/$offerId/publish";

            return $this->makeEbayRequest('post', $endpoint);
        } catch (Exception $e) {
            Log::error('Publish eBay Listing Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay account information
     */
    public function getAccountInfo()
    {
        try {
            $endpoint = "/sell/stores/v1/store";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get eBay Account Info Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Create a user's eBay account opt in
     */
    public function createOptInProgram()
    {
        $optInProgram = [
            'programType' => 'SELLING_POLICY_MANAGEMENT'
        ];

        try {
            $endpoint = "/sell/account/v1/program/opt_in";

            return $this->makeEbayRequest('post', $endpoint, $optInProgram);
        } catch (Exception $e) {
            Log::error('Opt in Program Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get a user's eBay account to opt in
     */
    public function getOptInProgram()
    {
        try {
            $endpoint = "/sell/account/v1/program/get_opted_in_programs";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get Opt in Program Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function ownFulfilmentPolicyName(): string
    {
        return 'Shipping-'.$this->customerSalesChannel?->slug;
    }

    public function ownReturnPolicyName(): string
    {
        return 'Return Policy-'.$this->customerSalesChannel?->slug;
    }

    /**
     * Create a user's eBay fulfilment policy
     *
     * @throws \Exception
     */
    public function createFulfilmentPolicy($attributes)
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');
        $currency      = Arr::get($this->getEbayConfig(), 'currency');

        $default = $this->getDefaultCarrierForMarketplace($marketplaceId);

        $price           = $this->firstFilledValue([Arr::get($attributes, 'price')], 0);
        $maxDispatchTime = $this->firstFilledValue([Arr::get($attributes, 'max_dispatch_time')], Arr::get($this->getEbayConfig(), 'handling_days'));

        $data = [
            "categoryTypes"   => [
                [
                    "name" => "ALL_EXCLUDING_MOTORS_VEHICLES"
                ]
            ],
            "marketplaceId"   => $marketplaceId,
            "name"            => $this->ownFulfilmentPolicyName(),
            "handlingTime"    => [
                "unit"  => "DAY",
                "value" => (int) $maxDispatchTime
            ],
            "shippingOptions" => [
                [
                    "costType"         => "FLAT_RATE",
                    "optionType"       => "DOMESTIC",
                    "shippingServices" => [
                        [
                            "buyerResponsibleForShipping" => "false",
                            "freeShipping"                => (float) $price === 0.0 ? "true" : "false",
                            "shippingCost"                => [
                                'currency' => $currency,
                                'value'    => (string) $price
                            ],
                            "shippingCarrierCode"         => $this->firstFilledValue([Arr::get($attributes, 'carrier_code')], $default['carrier_code']),
                            "shippingServiceCode"         => $this->firstFilledValue([Arr::get($attributes, 'service_code')], $default['service_code'])
                        ]
                    ]
                ]
            ]
        ];

        try {
            $endpoint = "/sell/account/v1/fulfillment_policy";

            return $this->makeEbayRequest('post', $endpoint, $data);
        } catch (Exception $e) {
            Log::error('Create Fulfilment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * @throws \Exception
     */
    public function updateFulfilmentPolicy($fulfillmentPolicyId, $attributes)
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');
        $currency      = Arr::get($this->getEbayConfig(), 'currency');

        $defaults   = Arr::get($this->settings, 'shipping', []);
        $attributes = Arr::get($attributes, 'settings.shipping', []);

        $default = $this->getDefaultCarrierForMarketplace($marketplaceId);

        $price           = $this->firstFilledValue([Arr::get($attributes, 'price'), Arr::get($defaults, 'price')], 0);
        $maxDispatchTime = $this->firstFilledValue([Arr::get($attributes, 'max_dispatch_time'), Arr::get($defaults, 'max_dispatch_time')], Arr::get($this->getEbayConfig(), 'handling_days'));
        $carrierCode     = $this->firstFilledValue([Arr::get($attributes, 'carrier_code'), Arr::get($defaults, 'carrier_code')], $default['carrier_code']);
        $serviceCode     = $this->firstFilledValue([Arr::get($attributes, 'service_code'), Arr::get($defaults, 'service_code')], $default['service_code']);

        $data = [
            "categoryTypes"   => [
                [
                    "name" => "ALL_EXCLUDING_MOTORS_VEHICLES"
                ]
            ],
            "marketplaceId"   => $marketplaceId,
            "name"            => $this->ownFulfilmentPolicyName(),
            "globalShipping"  => false,
            "handlingTime"    => [
                "unit"  => "DAY",
                "value" => (int) $maxDispatchTime
            ],
            "shippingOptions" => [
                [
                    "costType"         => "FLAT_RATE",
                    "optionType"       => "DOMESTIC",
                    "shippingServices" => [
                        [
                            "buyerResponsibleForShipping" => "false",
                            "freeShipping"                => (float) $price === 0.0 ? "true" : "false",
                            "shippingCost"                => [
                                'currency' => $currency,
                                'value'    => (string) $price
                            ],
                            "shippingCarrierCode"         => $carrierCode,
                            "shippingServiceCode"         => $serviceCode
                        ]
                    ]
                ]
            ]
        ];

        try {
            $endpoint = "/sell/account/v1/fulfillment_policy/$fulfillmentPolicyId";

            return $this->makeEbayRequest('put', $endpoint, $data);
        } catch (Exception $e) {
            Log::error('Edit Fulfilment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function getFulfilmentPolicy(string $fulfillmentPolicyId)
    {
        try {
            return $this->makeEbayRequest('get', "/sell/account/v1/fulfillment_policy/$fulfillmentPolicyId");
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public function replaceFulfilmentPolicy(string $fulfillmentPolicyId, array $policy)
    {
        try {
            return $this->makeEbayRequest('put', "/sell/account/v1/fulfillment_policy/$fulfillmentPolicyId", $policy);
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay Fulfillment Policies
     *
     * @throws \Exception
     */
    public function getFulfilmentPolicies()
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        try {
            $endpoint = "/sell/account/v1/fulfillment_policy";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'marketplace_id' => $marketplaceId
            ]);
        } catch (Exception $e) {
            Log::error('Get Fulfilment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function deleteFulfilmentPolicies($fulfilmentPolicyId)
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        try {
            $endpoint = "/sell/account/v1/fulfillment_policy/$fulfilmentPolicyId";

            return $this->makeEbayRequest('delete', $endpoint, [], [
                'marketplace_id' => $marketplaceId
            ]);
        } catch (Exception $e) {
            Log::error('Delete Fulfilment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Create a user's eBay payment policy
     *
     * @throws \Exception
     */
    public function createPaymentPolicy()
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        $data = [
            "name"          => "Payment Policy-".$this->customerSalesChannel?->slug,
            "marketplaceId" => $marketplaceId,
            "categoryTypes" => [
                [
                    "name" => "ALL_EXCLUDING_MOTORS_VEHICLES"
                ]
            ]
        ];

        try {
            $endpoint = "/sell/account/v1/payment_policy";

            return $this->makeEbayRequest('post', $endpoint, $data);
        } catch (Exception $e) {
            Log::error('Create Payment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay Payment Policies
     *
     * @throws \Exception
     */
    public function getPaymentPolicies()
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        try {
            $endpoint = "/sell/account/v1/payment_policy";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'marketplace_id' => $marketplaceId
            ]);
        } catch (Exception $e) {
            Log::error('Get Payment Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Create a user's eBay return policy, with the channel's return settings when given.
     * eBay refuses a policy with the same terms as one the account already holds; that one is used instead.
     *
     * @throws \Exception
     */
    public function createReturnPolicy(?array $returnData = null)
    {
        $data = $returnData === null
            ? $this->returnPolicyBody(['accepted' => true, 'payer' => 'SELLER', 'within' => 30])
            : $this->returnPolicyBody(Arr::get($returnData, 'settings.return', []));

        try {
            return $this->returnPolicyAnswer('create', $data, $this->makeEbayRequest('post', '/sell/account/v1/return_policy', $data));
        } catch (Exception $e) {
            Log::error('Create Return Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * @throws \Exception
     */
    public function updateReturnPolicy($returnId, $returnData)
    {
        $data = $this->returnPolicyBody(Arr::get($returnData, 'settings.return', []));

        try {
            return $this->returnPolicyAnswer('update '.$returnId, $data, $this->makeEbayRequest('put', "/sell/account/v1/return_policy/$returnId", $data));
        } catch (Exception $e) {
            Log::error('Update Return Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * No refundMethod: eBay refuses it on some UK accounts (200002 "Return method in request is not supported on this site", PRE-216) and money back is its default.
     * No payer and no period when returns are off: eBay refuses them together (100014 "Policy option dependency error", PRE-216).
     * A description stored before the limit was checked is left out when it is too long: eBay refuses the whole policy for it.
     */
    private function returnPolicyBody(array $attributes): array
    {
        $defaults = Arr::get($this->settings, 'return');
        $accepted = Arr::get($attributes, 'accepted', Arr::get($defaults, 'accepted'));
        $description = Arr::get($attributes, 'description', Arr::get($defaults, 'description'));

        return array_filter([
            'name'                    => $this->ownReturnPolicyName(),
            'categoryTypes'           => [['name' => 'ALL_EXCLUDING_MOTORS_VEHICLES']],
            'marketplaceId'           => Arr::get($this->getEbayConfig(), 'marketplace_id'),
            'description'             => mb_strlen((string) $description) <= self::RETURN_DESCRIPTION_MAX_LENGTH ? $description : null,
            'returnsAccepted'         => $accepted,
            'returnShippingCostPayer' => $accepted ? Arr::get($attributes, 'payer', Arr::get($defaults, 'payer')) : null,
            'returnPeriod'            => $accepted ? [
                'value' => Arr::get($attributes, 'within', Arr::get($defaults, 'within')),
                'unit'  => 'DAY',
            ] : null,
        ], fn ($value) => $value !== null);
    }

    private function returnPolicyAnswer(string $action, array $sent, mixed $response): mixed
    {
        $duplicateOf = collect(is_array($response) ? Arr::get($response, 'errors', []) : [])
            ->flatMap(fn ($error) => Arr::get($error, 'parameters', []))
            ->firstWhere('name', 'duplicatePolicyId')['value'] ?? null;

        if ($duplicateOf) {
            $policy = $this->makeEbayRequest('get', "/sell/account/v1/return_policy/$duplicateOf");

            return Arr::get($policy, 'returnPolicyId') ? $policy : ['returnPolicyId' => $duplicateOf];
        }

        return $this->logReturnPolicyRefusal($action, $sent, $response);
    }

    private function logReturnPolicyRefusal(string $action, array $sent, mixed $response): mixed
    {
        if (static::ebayResponseError($response)) {
            Log::warning('eBay refused return policy '.$action, [
                'customer_sales_channel_id' => $this->customer_sales_channel_id,
                'marketplace_id'            => Arr::get($sent, 'marketplaceId'),
                'sent'                      => $sent,
                'response'                  => $response,
            ]);
        }

        return $response;
    }

    /**
     * Get user's eBay Return Policies
     *
     * @throws \Exception
     */
    public function getReturnPolicies()
    {
        $marketplaceId = Arr::get($this->getEbayConfig(), 'marketplace_id');

        try {
            $endpoint = "/sell/account/v1/return_policy";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'marketplace_id' => $marketplaceId
            ]);
        } catch (Exception $e) {
            Log::error('Get Return Policy Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get a user's eBay inventory location
     */
    public function getInventoryLocations()
    {
        try {
            $endpoint = "/sell/inventory/v1/location?limit=100&offset=0";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get Inventory Location Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    public function enableInventoryLocation(string $locationKey)
    {
        try {
            return $this->makeEbayRequest('post', "/sell/inventory/v1/location/$locationKey/enable");
        } catch (Exception $e) {
            Log::error('Enable Inventory Location Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Create a user's eBay inventory location
     */
    public function createInventoryLocation($locationData)
    {
        $data = [
            "location"               => [
                "address" => [
                    "city"            => Arr::get($locationData, 'city'),
                    "stateOrProvince" => Arr::get($locationData, 'state'),
                    "country"         => Arr::get($locationData, 'country'),
                ]
            ],
            "name"                   => Arr::get($locationData, 'name', 'Default Location'),
            "merchantLocationStatus" => "ENABLED",
            "locationTypes"          => [
                "WAREHOUSE"
            ]
        ];

        try {
            $locationKey = Arr::get($locationData, 'locationKey');
            $endpoint    = "/sell/inventory/v1/location/$locationKey";

            return $this->makeEbayRequest('post', $endpoint, $data);
        } catch (Exception $e) {
            Log::error('Create Inventory Location Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay category suggestions
     */
    public function getCategorySuggestions($keyword)
    {
        try {
            $categoryTree = $this->getCategoryTreeId();
            $endpoint     = "/commerce/taxonomy/v1/category_tree/$categoryTree/get_category_suggestions";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'q' => $keyword
            ]);
        } catch (Exception $e) {
            Log::error('Get Category Suggestions Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay category suggestions
     */
    public function searchAvailableProducts($keyword)
    {
        try {
            $endpoint = "/buy/browse/v1/item_summary/search";

            return $this->makeEbayRequest('get', $endpoint, [], [
                'q'     => $keyword,
                'limit' => 10
            ]);
        } catch (Exception $e) {
            Log::error('Get Category Suggestions Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay category suggestions
     */
    public function getPrivileges()
    {
        try {
            $endpoint = "/sell/account/v1/privilege";

            return $this->makeEbayRequest('get', $endpoint);
        } catch (Exception $e) {
            Log::error('Get Privilege Error: '.$e->getMessage());

            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get user's eBay category suggestions
     *
     */
    public function getUser($data = [], $queryParams = [])
    {
        try {
            $url = $this->identityUserUrl();

            $response = Http::withHeaders($this->identityUserHeaders($this->getEbayAccessToken()))
                ->withQueryParameters($queryParams)
                ->get($url, $data);

            return $this->identityUserFromResponse($response, $url, $data);
        } catch (Exception $e) {
            Log::error('eBay API Request Error: '.$e->getMessage());
        }

        return null;
    }

    /**
     * getUser() for many eBay users at once: the first identity request of each goes out in parallel,
     * the token refresh and retry after a 401 stay sequential
     *
     * @param  array<int|string, self>  $ebayUsers
     *
     * @return array<int|string, mixed>
     */
    public static function getUsers(array $ebayUsers): array
    {
        $results  = [];
        $requests = [];

        foreach ($ebayUsers as $key => $ebayUser) {
            try {
                $requests[$key] = [$ebayUser->identityUserUrl(), $ebayUser->identityUserHeaders($ebayUser->getEbayAccessToken())];
            } catch (Exception $e) {
                Log::error('eBay API Request Error: '.$e->getMessage());
                $results[$key] = null;
            }
        }

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn ($key) => $pool->as((string) $key)->withHeaders($requests[$key][1])->get($requests[$key][0]),
            array_keys($requests)
        ));

        foreach ($requests as $key => [$url]) {
            $results[$key] = null;

            try {
                $response = $responses[$key];

                if ($response instanceof Exception) {
                    throw $response;
                }

                $results[$key] = $ebayUsers[$key]->identityUserFromResponse($response, $url);
            } catch (Exception $e) {
                Log::error('eBay API Request Error: '.$e->getMessage());
            }
        }

        return $results;
    }

    protected function identityUserUrl(): string
    {
        $baseUrl = $this->getEbayConfig()['sandbox'] ? "https://apiz.sandbox.ebay.com" : "https://apiz.ebay.com";

        return $baseUrl."/commerce/identity/v1/user/";
    }

    protected function identityUserHeaders($token): array
    {
        return [
            'Authorization'    => 'Bearer '.$token,
            'Content-Type'     => 'application/json',
            'Accept'           => 'application/json',
            'Content-Language' => 'en-GB'
        ];
    }

    protected function identityUserFromResponse(Response $response, string $url, array $data = [])
    {
        if ($response->successful()) {
            return $response->json();
        }

        // If unauthorized, try to refresh the token once
        if ($response->status() === 401) {
            $token = Arr::get($this->refreshEbayToken(), 'access_token');

            if (!$token) {
                return [];
            }

            $response = Http::withHeaders($this->identityUserHeaders($token))->get($url, $data);

            if ($response->successful()) {
                return $response->json();
            }
        }

        return null;
    }
}
