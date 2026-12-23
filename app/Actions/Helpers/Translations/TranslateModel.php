<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 17 Sept 2025 18:03:48 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Translations;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategory;
use App\Actions\Catalogue\TextVersion\RecordCatalogueTextVersion;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Helpers\Language;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class TranslateModel
{
    use AsAction;

    public string $jobQueue = 'translate-model';

    public function handle(ProductCategory|Product $model, array $translationData, bool $overwrite = false): void
    {
        $english      = Language::where('code', 'en')->first();
        $shopLanguage = $model->shop->language;
        $brief        = GetCatalogueTranslationBrief::run($shopLanguage, $model instanceof Product ? $model->family : $model);

        $modelData = [];


        if ($model instanceof Product && Arr::get($translationData, 'unit') && (!$model->unit || $overwrite)) {
            data_set($modelData, 'unit', Translate::run($translationData['unit'], $english, $shopLanguage, 'catalogue', brief: $brief));
        }
        if (Arr::get($translationData, 'name') && (!$model->is_name_reviewed || $overwrite)) {
            data_set($modelData, 'name', Translate::run($translationData['name'], $english, $shopLanguage, 'catalogue', brief: $brief));
        }
        if (Arr::get($translationData, 'description') && (!$model->is_description_reviewed || $overwrite)) {
            data_set($modelData, 'description', Translate::run($translationData['description'], $english, $shopLanguage, 'catalogue', brief: $brief));
        }
        if (Arr::get($translationData, 'description_title') && (!$model->is_description_title_reviewed || $overwrite)) {
            data_set($modelData, 'description_title', Translate::run($translationData['description_title'], $english, $shopLanguage, 'catalogue', brief: $brief));
        }
        if (Arr::get($translationData, 'description_extra') && (!$model->is_description_extra_reviewed || $overwrite)) {
            data_set($modelData, 'description_extra', Translate::run($translationData['description_extra'], $english, $shopLanguage, 'catalogue', brief: $brief));
        }
        if (Arr::get($translationData, 'faq') && $model instanceof ProductCategory) {
            $translatedFaq = Translate::run(json_encode($model->faq), $english, $shopLanguage, 'catalogue', brief: $brief);
            if (is_string($translatedFaq)) {
                data_set($modelData, 'faq', json_decode($translatedFaq, true));
            }
        }

        RecordCatalogueTextVersion::as(
            CatalogueTextVersion::SOURCE_MACHINE_TRANSLATION,
            fn () => $model instanceof ProductCategory
                ? UpdateProductCategory::run($model, $modelData)
                : UpdateProduct::run($model, $modelData),
            Arr::only($translationData, SyncTextFromMaster::TEXT_FIELDS)
        );
    }

}
