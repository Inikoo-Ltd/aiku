<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Fri, 21 Oct 2022 08:31:09 British Summer Time, Sheffield, UK
 *  Copyright (c) 2022, Raul A Perusquia Flores
 */

namespace App\Actions\Catalogue\ProductCategory;

use App\Actions\Catalogue\TextVersion\RecordCatalogueTextVersion;
use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Actions\Catalogue\WithWebsiteTranslationFields;
use App\Actions\Catalogue\Product\Hydrators\ProductHydratePricesFromMaster;
use App\Actions\Catalogue\ProductCategory\LabelingGuide\StoreLabelingGuide;
use App\Actions\Discounts\Offer\FinishOffer;
use App\Actions\Discounts\Offer\UpdateOfferAllowanceSignature;
use App\Actions\Discounts\Offer\UpdateProductCategoryOffersData;
use App\Actions\Discounts\Offer\VolGr\StoreVolumeGRDiscount;
use App\Actions\Discounts\Offer\VolGr\UpdateVolumeGrOfferFromMaster;
use App\Actions\Helpers\ClearCacheByWildcard;
use App\Actions\Helpers\Translations\RecordTranslationReview;
use App\Actions\Masters\MasterAsset\PropagateMasterContentToProducts;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\UI\WithImageCatalogue;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Website\TranslateWebsiteTexts;
use App\Actions\Web\Webpage\CloseDiscontinuedWebpage;
use App\Actions\Web\Webpage\ReopenDiscontinuedWebpage;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Actions\Web\Webpage\UpdateWebpageTitleFromName;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Http\Resources\Catalogue\DepartmentsResource;
use App\Http\Resources\Catalogue\FamilyResource;
use App\Http\Resources\Catalogue\SubDepartmentResource;
use App\Models\Catalogue\ProductCategory;
use App\Models\Discounts\Offer;
use App\Models\SysAdmin\User;
use App\Models\Web\Webpage;
use App\Rules\AlphaDashDot;
use App\Rules\IUnique;
use App\Rules\MaxPlainTextLength;
use App\Traits\SanitizeInputs;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

class UpdateProductCategory extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithImageCatalogue;
    use WithProductCategoryHydrators;
    use SanitizeInputs;
    use WithWebsiteTranslationFields;

    private ProductCategory $productCategory;
    private ?User $user = null;

    public function handle(ProductCategory $productCategory, array $modelData): ProductCategory
    {
        $modelData = $this->forgetBlankWebsiteTranslations($productCategory, $modelData);
        if (Arr::hasAny($modelData, ['storage_conditions', 'storage_temperature', 'storage_guidelines'])) {
            $storageOption = $productCategory->storage_option;

            if (Arr::has($modelData, 'storage_conditions')) {
                data_set($storageOption, 'storage_conditions', Arr::pull($modelData, 'storage_conditions'));
            }

            if (Arr::has($modelData, 'storage_temperature')) {
                data_set($storageOption, 'storage_temperature', Arr::pull($modelData, 'storage_temperature'));
            }

            if (Arr::has($modelData, 'storage_guidelines')) {
                data_set($storageOption, 'storage_guidelines', Arr::pull($modelData, 'storage_guidelines'));
            }

            data_set($modelData, 'storage_option', $storageOption);
        }

        $originalImageId = $productCategory->image_id;
        $oldState        = $productCategory->state;

        $webpageData = [];
        foreach (['webpage_title' => 'title', 'webpage_description' => 'description', 'webpage_url' => 'url'] as $field => $webpageField) {
            if (Arr::has($modelData, $field)) {
                $webpageData[$webpageField] = Arr::pull($modelData, $field) ?? '';
            }
        }
        if ($productCategory->webpage && $webpageData) {
            UpdateWebpage::make()->action($productCategory->webpage, $webpageData);
        }

        if ($productCategory->type !== ProductCategoryTypeEnum::FAMILY) {
            Arr::pull($modelData, 'trade_unit_family_id'); // Safeguard so only family would have relationship with TradeUnitFamilyId
        }

        if ($chosenMainWebpageId = Arr::pull($modelData, 'set_main_webpage')) {
            $webpage = Webpage::find($chosenMainWebpageId);

            data_set($modelData, 'url', $webpage->url);
        }

        if (Arr::has($modelData, 'department_id')) {
            $departmentId = Arr::pull($modelData, 'department_id');
            if ($productCategory->type == ProductCategoryTypeEnum::FAMILY) {
                $productCategory = UpdateFamilyDepartment::make()->action($productCategory, [
                    'department_id' => $departmentId,
                ]);
            } elseif ($productCategory->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
                $productCategory = UpdateSubDepartmentDepartment::make()->action($productCategory, [
                    'department_id' => $departmentId,
                ]);
            }
        }

        if (Arr::has($modelData, 'sub_department_id') && data_get($modelData, 'sub_department_id')) { // Null handling. If the key is present but the value is null, it will be ignored. HELP-1083 fix.
            $subDepartmentId = Arr::pull($modelData, 'sub_department_id');
            if ($productCategory->type == ProductCategoryTypeEnum::FAMILY) {
                $productCategory = UpdateFamilySubDepartment::make()->action($productCategory, [
                    'sub_department_id' => $subDepartmentId,
                ]);
            }
        }

        if (Arr::has($modelData, 'image')) {
            $imageData = ['image' => Arr::pull($modelData, 'image')];
            if ($imageData['image']) {
                $this->processCatalogueImage($imageData, $productCategory);
            } else {
                data_set($modelData, 'image_id', null, false);
            }
        }

        $originalMasterProductCategory = null;
        if (Arr::has($modelData, 'master_product_category_id')) {
            $originalMasterProductCategory = $productCategory->masterProductCategory;
        }

        if (Arr::has($modelData, 'vol_gr_offer')) {
            $volGrData = Arr::pull($modelData, 'vol_gr_offer');
            if ($volGrData) {
                $this->updateFamilyGrOffer($productCategory, $volGrData);
            } else {
                $this->finishFamilyGrOffer($productCategory);
            }
        }

        // Handle labeling_guide pdf file upload
        if (Arr::has($modelData, 'labeling_guide_file') && data_get($modelData, 'labeling_guide_file', null) instanceof \Illuminate\Http\UploadedFile) {
            StoreLabelingGuide::make()->action($productCategory, Arr::only($modelData, 'labeling_guide_file'));
            Arr::forget($modelData, 'labeling_guide_file');
        }

        $oldTexts        = $productCategory->only(SyncTextFromMaster::TEXT_FIELDS);
        $productCategory = $this->update($productCategory, $modelData, ['data']);
        $productCategory->refresh();


        if (!$productCategory->image_id && $originalImageId) {
            $productCategory->images()->detach($originalImageId);
        }

        $changes = Arr::except($productCategory->getChanges(), ['updated_at']);
        RecordCatalogueTextVersion::run($productCategory, $changes, $oldTexts);

        if (Arr::has($changes, 'state')) {
            $this->productCategoryHydrators($productCategory);
        }

        if (Arr::has($changes, 'image_id')) {
            UpdateProductCategoryWebImages::run($productCategory);
        }

        if (Arr::hasAny($changes, ['type', 'state', 'master_product_category_id'])) {
            $this->masterProductCategoryUsageHydrators($productCategory, $productCategory->masterProductCategory);
            if ($originalMasterProductCategory != null && $originalMasterProductCategory->id != $productCategory->master_product_category_id) {
                $this->masterProductCategoryUsageHydrators($productCategory, $originalMasterProductCategory);
            }
        }

        if (Arr::has($changes, 'name')) {
            UpdateWebpageTitleFromName::run($productCategory);
            UpdateProductCategoryAndMasterTranslations::make()->action($productCategory, [
                'translations' => [
                    'name' => [$productCategory->shop->language->code => Arr::pull($modelData, 'name')],
                ]
            ]);
        }

        if (Arr::has($changes, 'description_title')) {
            UpdateProductCategoryAndMasterTranslations::make()->action($productCategory, [
                'translations' => [
                    'description_title' => [$productCategory->shop->language->code => Arr::pull($modelData, 'description_title')]
                ]
            ]);
        }

        if (Arr::has($changes, 'description')) {
            UpdateProductCategoryAndMasterTranslations::make()->action($productCategory, [
                'translations' => [
                    'description' => [$productCategory->shop->language->code => Arr::pull($modelData, 'description')]
                ]
            ]);
        }

        if (Arr::has($changes, 'description_extra')) {
            UpdateProductCategoryAndMasterTranslations::make()->action($productCategory, [
                'translations' => [
                    'description_extra' => [$productCategory->shop->language->code => Arr::pull($modelData, 'description_extra')]
                ]
            ]);
        }

        if (Arr::has($changes, 'not_follow_master_prices') && !$productCategory->not_follow_master_prices) {
            ProductHydratePricesFromMaster::dispatch($productCategory);
        }

        if (Arr::hasAny($changes, ['faq']) && $productCategory->webpage) {
            BreakWebpageCache::run($productCategory->webpage);
            if ($productCategory->webpage->website) {
                TranslateWebsiteTexts::dispatchIfTranslated($productCategory->webpage->website, $productCategory->webpage);
            }
        }

        if (Arr::hasAny($changes, [
            'code',
            'name',
            'type',
            'state',
            'name_i8n',
            'faq',
            'description_title',
            'description_title_i8n',
            'description',
            'description_i8n',
            'description_extra',
            'customize_option',
            'storage_option',
            'follow_tuf_labeling_guide',
            'labeling_guide_file',
        ])) {
            $this->productCategoryHydrators($productCategory);

            if ($productCategory->webpage) {
                BreakWebpageCache::run($productCategory->webpage, true);
            }

            if ($productCategory->webpage_id) {
                ClearCacheByWildcard::run("irisData:website:{$productCategory->webpage->website_id}:*");
            }
        }

        if (Arr::has($changes, 'follow_master_gr') && $productCategory->follow_master_gr && $productCategory->masterProductCategory) {
            UpdateVolumeGrOfferFromMaster::run($productCategory->masterProductCategory);
        }

        if ($oldState != $productCategory->state && $productCategory->webpage) {
            if ($productCategory->state == ProductCategoryStateEnum::DISCONTINUED) {
                CloseDiscontinuedWebpage::run($productCategory->webpage);
            }

            if ($productCategory->state == ProductCategoryStateEnum::ACTIVE && $oldState == ProductCategoryStateEnum::DISCONTINUED) {
                ReopenDiscontinuedWebpage::run($productCategory->webpage);
            }
        }

        $productCategory->refresh();

        return $productCategory;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("products.{$this->shop->id}.edit");
    }

    public function prepareForValidation(): void
    {
        $this->discardBlankStorageGuidelines();

        if ($this->has('department_or_sub_department_id')) {
            $parent = ProductCategory::find($this->get('department_or_sub_department_id'));
            if ($parent->type == ProductCategoryTypeEnum::DEPARTMENT) {
                $this->set('department_id', $parent->id);
                $this->set('sub_department_id', null);
            } elseif ($parent->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
                $this->set('sub_department_id', $parent->id);
                $this->set('department_id', $parent->department->id);
            }
        }
    }


    /**
     * Rows added but left blank arrive as null once empty strings are converted, drop them
     * instead of failing validation on guidelines the user never wrote.
     */
    private function discardBlankStorageGuidelines(): void
    {
        if (!$this->has('storage_guidelines') || !is_array($this->get('storage_guidelines'))) {
            return;
        }

        $this->set('storage_guidelines', array_values(array_filter(
            $this->get('storage_guidelines'),
            fn ($guideline) => !is_array($guideline) || !Arr::exists($guideline, 'text') || filled($guideline['text'])
        )));
    }

    public function rules(): array
    {
        $rules = [
            'code'                          => [
                'sometimes',
                $this->strict ? 'max:32' : 'max:255',
                new AlphaDashDot(),
                new IUnique(
                    table: 'product_categories',
                    extraConditions: [
                        ['column' => 'shop_id', 'value' => $this->shop->id],
                        ['column' => 'type', 'value' => $this->productCategory->type, 'operator' => '='],
                        ['column' => 'id', 'value' => $this->productCategory->id, 'operator' => '!='],
                        ['column' => 'deleted_at', 'operator' => 'null'],

                    ]
                ),
            ],
            'name'                          => ['sometimes', 'max:250', 'string'],
            'image_id'                      => ['sometimes', Rule::exists('media', 'id')->where('group_id', $this->organisation->group_id)],
            'state'                         => ['sometimes', 'required', Rule::enum(ProductCategoryStateEnum::class)],
            'description'                   => ['sometimes', 'nullable', 'max:65500'],
            'description_title'             => ['sometimes', 'nullable', 'max:255'],
            'description_extra'             => ['sometimes', 'nullable', 'max:65500'],
            'department_id'                 => [
                'sometimes',
                Rule::exists('product_categories', 'id')
                    ->where('type', ProductCategoryTypeEnum::DEPARTMENT)
                    ->where('shop_id', $this->shop->id)
            ],
            'sub_department_id'             => [
                'sometimes',
                'nullable',
                Rule::exists('product_categories', 'id')
                    ->where('type', ProductCategoryTypeEnum::SUB_DEPARTMENT)
                    ->where('shop_id', $this->shop->id)
            ],
            'follow_master'                 => ['sometimes', 'boolean'],
            'follow_master_gr'              => ['sometimes', 'boolean'],
            'vol_gr_offer'                  => ['sometimes', 'nullable', 'array'],
            'vol_gr_offer.item_quantity'    => ['sometimes', 'integer', 'min:1'],
            'vol_gr_offer.percentage_off'   => ['sometimes', 'numeric', 'min:1', 'max:100'],
            'image'                         => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],
            'webpage_id'                    => ['sometimes', 'integer', 'nullable', Rule::exists('webpages', 'id')->where('shop_id', $this->shop->id)],
            'url'                           => ['sometimes', 'nullable', 'string', 'max:250'],
            'webpage_title'                 => ['sometimes', 'string'],
            'webpage_description'           => ['sometimes', 'nullable', 'string'],
            'webpage_url'                   => ['sometimes', 'string'],
            'images'                        => ['sometimes', 'array'],
            'master_product_category_id'    => ['sometimes', 'integer', 'nullable', Rule::exists('master_product_categories', 'id')->where('master_shop_id', $this->shop->master_shop_id)],
            'name_i8n'                      => ['sometimes', 'array'],
            'description_title_i8n'         => ['sometimes', 'array'],
            'description_i8n'               => ['sometimes', 'array'],
            'description_extra_i8n'         => ['sometimes', 'array'],
            'is_name_reviewed'              => ['sometimes', 'boolean'],
            'is_description_title_reviewed' => ['sometimes', 'boolean'],
            'is_description_reviewed'       => ['sometimes', 'boolean'],
            'is_description_extra_reviewed' => ['sometimes', 'boolean'],
            'set_main_webpage'              => ['sometimes', 'string'],
            'trade_unit_family_id'          => ['sometimes', 'integer', 'exists:trade_unit_families,id'],
            'faq'                           => ['sometimes', 'array'],
            'faq.*.question'                => ['sometimes', 'nullable', 'string'],
            'faq.*.answer'                  => ['sometimes', 'nullable', 'string'],
            'faq.*.source_question'         => ['sometimes', 'nullable', 'string'],
            'faq.*.source_answer'           => ['sometimes', 'nullable', 'string'],
            'not_follow_master_prices'      => ['sometimes', 'boolean'],
            // customize_option
            'customize_option'              => ['sometimes', 'array'],
            'customize_option.*'            => ['sometimes', 'array'],
            'customize_option.*.key'        => ['sometimes', 'nullable', 'string'],
            'customize_option.*.label'      => ['sometimes', 'nullable', 'string'],
            'customize_option.*.icon'       => ['sometimes', 'nullable', 'string'],
            'customize_option.*.available'  => ['sometimes', 'boolean'],
            'customize_option.*.moq'        => ['sometimes', 'nullable', 'string'],
            'customize_option.*.notes'      => ['sometimes', 'nullable', 'string', new MaxPlainTextLength(255)],
            // storage_option
            'storage_conditions'            => ['sometimes', 'array'],
            'storage_conditions.*.key'      => ['sometimes', 'nullable', 'string'],
            'storage_conditions.*.label'    => ['sometimes', 'nullable', 'string'],
            'storage_conditions.*.value'    => ['sometimes', 'nullable', 'string'],
            'storage_temperature'           => ['sometimes', 'nullable', 'string'],
            'storage_guidelines'            => ['sometimes', 'array'],
            'storage_guidelines.*.text'     => ['sometimes', 'string', 'max:250'],
            // labeling_guide_file
            'follow_tuf_labeling_guide'     => ['sometimes', 'boolean'],
            'labeling_guide_file'           => ['sometimes', 'nullable', File::types(['pdf'])->max(64000)], // 64mb max, following server max (prod on php.ini max file size upload)
            // category_comparison
            'category_comparison'                   => ['sometimes', 'array'],
            'category_comparison.template'          => ['sometimes', 'string'],
            'category_comparison.items'             => ['sometimes', 'array'],
            'category_comparison.items.*.show'      => ['sometimes', 'boolean', 'nullable'],
            'category_comparison.items.*.label'     => ['sometimes', 'string', 'nullable'],
            'category_comparison.items.*.value'     => ['sometimes', 'string'],
        ];

        if (!$this->strict) {
            $rules['source_department_id'] = ['sometimes', 'string', 'max:255'];
            $rules['source_family_id']     = ['sometimes', 'string', 'max:255'];
            $rules                         = $this->noStrictUpdateRules($rules);
        }

        if (!$this->asAction && $this->productCategory->type == ProductCategoryTypeEnum::FAMILY) {
            // Hard limit for Family (To accommodate design) if it's via UI update
            $rules['description']       = [
                'sometimes',
                'nullable',
                function ($value, $fail) {
                    $count = count(explode(' ', str_replace("&nbsp;", ' ', trim($this->sanitizeValue($value)))));
                    if ($count > 100) {
                        $fail(__("The description must not exceed 100 words."));
                    }
                }
            ];
            $rules['description_extra'] = [
                'sometimes',
                'nullable',
                function ($value, $fail) {
                    $count = count(explode(' ', str_replace("&nbsp;", ' ', trim($this->sanitizeValue($value)))));
                    if ($count > 250) {
                        $fail(__("The description extra must not exceed 250 words."));
                    }
                }
            ];
        }

        return $rules;
    }

    /**
     * @throws \Throwable
     */
    public function updateFamilyGrOffer(ProductCategory $productCategory, ?array $volGrData): void
    {
        if (!$volGrData || empty($volGrData['item_quantity']) || empty($volGrData['percentage_off'])) {
            $productCategory->updateQuietly(['has_gr_vol_discount' => false]);

            return;
        }

        $itemQuantity  = (int)$volGrData['item_quantity'];
        $percentageOff = (float)$volGrData['percentage_off'] / 100;

        $offer = Offer::where('trigger_id', $productCategory->id)
            ->where('trigger_type', class_basename(ProductCategory::class))
            ->where('type', OfferTypeEnum::CATEGORY_QUANTITY_ORDERED_ORDER_INTERVAL->value)
            ->with('offerAllowances')
            ->first();

        $oldOfferData = $offer ? clone $offer : null;

        if (!$offer) {
            $offer = StoreVolumeGRDiscount::make()->action($productCategory, [
                'trigger_data_item_quantity' => $itemQuantity,
                'percentage_off'             => $percentageOff,
                'interval'                   => 30,
            ]);
        } else {
            $triggerData = $offer->trigger_data;
            data_set($triggerData, 'item_quantity', $itemQuantity);

            $offer->update([
                'state'        => OfferStateEnum::ACTIVE,
                'status'       => true,
                'end_at'       => null,
                'trigger_data' => $triggerData,
            ]);

            foreach ($offer->offerAllowances as $offerAllowance) {
                $allowanceData = $offerAllowance->data;
                data_set($allowanceData, 'percentage_off', $percentageOff);

                $offerAllowance->update([
                    'state'  => $offer->state->value,
                    'status' => $offer->status,
                    'data'   => $allowanceData,
                    'end_at' => null,
                ]);
            }

            UpdateOfferAllowanceSignature::run($offer);
        }

        $productCategory->updateQuietly(['has_gr_vol_discount' => true]);

        $productCategory->auditEvent = 'updated_gold_reward';
        $productCategory->isCustomEvent = true;

        $productCategory->auditCustomOld = $this->getAuditedOffers($oldOfferData);

        $productCategory->auditCustomNew = $this->getAuditedOffers($offer);

        Event::dispatch(new AuditCustom($productCategory));

        if ($offer) {
            $offer->refresh();
            UpdateProductCategoryOffersData::run($offer);
            if ($productCategory->webpage) {
                BreakWebpageCache::dispatch($productCategory->webpage, true);
            }
        }

    }

    private function getAuditedOffers(?Offer $offer = null): array
    {
        preg_match('/percentage_off:([^:]+)/', $offer?->allowance_signature, $matches);

        return [
            'gold_reward_state'             => ucfirst($offer?->state->value),
            'gold_reward_code'              => $offer?->code,
            'gold_reward_type'              => $offer?->type,
            'gold_reward_min_quantity'      => data_get($offer?->trigger_data, 'item_quantity', null),
            'gold_reward_percentage_off'    => isset($matches[1]) ? (float) $matches[1] : null,
        ];
    }

    private function finishFamilyGrOffer(ProductCategory $productCategory): void
    {
        $offer = Offer::where('trigger_id', $productCategory->id)
            ->where('trigger_type', class_basename(ProductCategory::class))
            ->where('type', OfferTypeEnum::CATEGORY_QUANTITY_ORDERED_ORDER_INTERVAL->value)
            ->with('offerAllowances')
            ->first();

        if ($offer) {
            FinishOffer::run($offer);
        }

        $productCategory->updateQuietly(['has_gr_vol_discount' => false]);



    }

    public function action(ProductCategory $productCategory, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): ProductCategory
    {
        if (!$audit) {
            ProductCategory::disableAuditing();
        }
        $this->asAction        = true;
        $this->productCategory = $productCategory;
        $this->hydratorsDelay  = $hydratorsDelay;
        $this->strict          = $strict;
        $this->initialisationFromShop($productCategory->shop, $modelData);

        return $this->handle($productCategory, $this->validatedData);
    }

    public function asController(ProductCategory $productCategory, ActionRequest $request): ProductCategory
    {
        $this->productCategory = $productCategory;
        $this->user = $request->user();

        $this->initialisationFromShop($productCategory->shop, $request);
        RecordTranslationReview::make()->fromEdit($productCategory, $this->validatedData, $request->user());

        return $this->handle($productCategory, $this->markWrittenTextAsReviewed($this->validatedData));
    }

    /**
     * A person writing the text is what counts as reviewing it. Only here, on the controller: the
     * master cascade and TranslateModel call handle() with machine text that still needs a person.
     *
     * @param array<string, mixed> $modelData
     *
     * @return array<string, mixed>
     */
    private function markWrittenTextAsReviewed(array $modelData): array
    {
        foreach (PropagateMasterContentToProducts::REVIEW_FLAGS as $field => $reviewFlag) {
            if (Arr::has($modelData, $field)) {
                data_set($modelData, $reviewFlag, true, false);
            }
        }

        return $modelData;
    }


    public function jsonResponse(ProductCategory $productCategory): DepartmentsResource|SubDepartmentResource|FamilyResource
    {
        if ($productCategory->type == ProductCategoryTypeEnum::DEPARTMENT) {
            return new DepartmentsResource($productCategory);
        } elseif ($productCategory->type == ProductCategoryTypeEnum::SUB_DEPARTMENT) {
            return new SubDepartmentResource($productCategory);
        } else {
            return new FamilyResource($productCategory);
        }
    }
}
