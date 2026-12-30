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

/**
 * Writes the master texts of a page that is added to a shop, or translated again with the button, for
 * that shop: two shops of one language get their own wording (HELP-5351). A text the AI cannot adapt
 * keeps what the shop shows; while that is still the English master the shop gets a translation that
 * leaves the UK specifics in. Either way it is flagged in data.needs_local_check.
 * A translation that failed, or came back in English or blank, is not saved either: the page stays as it was, flagged.
 * The unit is a plain label, the same everywhere.
 */
class TranslateModel
{
    use AsAction;

    public string $jobQueue = 'translate-model';

    public function handle(ProductCategory|Product $model, array $translationData, bool $overwrite = false): void
    {
        $english      = Language::where('code', 'en')->first();
        $shopLanguage = $model->shop->language;
        $family       = $model instanceof Product ? $model->family : $model;
        $plainBrief   = GetCatalogueTranslationBrief::run($shopLanguage, $family);
        $shopBrief    = GetCatalogueTranslationBrief::run($shopLanguage, $family, $model->shop);
        $master       = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;
        $localCheck   = [];

        $translate = function (string $field, string $text, ?string $shopText) use ($model, $master, $family, $english, $shopLanguage, $shopBrief, &$localCheck): ?string {
            $translated = rescue(fn () => Translate::run($text, $english, $shopLanguage, 'catalogue', throwOnFailure: true, brief: $shopBrief), report: false);
            if ($translated === null || SyncTextFromMaster::cameBackInEnglish($text, $translated, $shopLanguage)) {
                $localCheck[$field] = true;

                return null;
            }
            if (!str_contains($translated, GetCatalogueTranslationBrief::NEEDS_LOCAL_CHECK)) {
                return $translated;
            }
            $localCheck[$field] = true;

            return blank($shopText) || $shopText === $text || $shopText === $master?->{$field}
                ? rescue(fn () => Translate::run($text, $english, $shopLanguage, 'catalogue', throwOnFailure: true, brief: GetCatalogueTranslationBrief::run($shopLanguage, $family, $model->shop, false)), report: false)
                : null;
        };

        $modelData = [];

        if ($model instanceof Product && Arr::get($translationData, 'unit') && (!$model->unit || $overwrite)) {
            data_set($modelData, 'unit', Translate::run($translationData['unit'], $english, $shopLanguage, 'catalogue', brief: $plainBrief));
        }
        if (Arr::get($translationData, 'name') && (!$model->is_name_reviewed || $overwrite)) {
            data_set($modelData, 'name', $translate('name', $translationData['name'], $model->name));
        }
        if (Arr::get($translationData, 'description') && (!$model->is_description_reviewed || $overwrite)) {
            data_set($modelData, 'description', $translate('description', $translationData['description'], $model->description));
        }
        if (Arr::get($translationData, 'description_title') && (!$model->is_description_title_reviewed || $overwrite)) {
            data_set($modelData, 'description_title', $translate('description_title', $translationData['description_title'], $model->description_title));
        }
        if (Arr::get($translationData, 'description_extra') && (!$model->is_description_extra_reviewed || $overwrite)) {
            data_set($modelData, 'description_extra', $translate('description_extra', $translationData['description_extra'], $model->description_extra));
        }
        if (Arr::get($translationData, 'faq') && $model instanceof ProductCategory) {
            $faq           = json_encode($model->faq);
            $translatedFaq = json_decode($translate('faq', $faq, $faq) ?? '', true);
            if (is_array($translatedFaq)) {
                data_set($modelData, 'faq', $translatedFaq);
            }
        }

        $modelData = Arr::except(Arr::whereNotNull($modelData), CatalogueTextVersion::restoredFields($model));

        RecordCatalogueTextVersion::as(
            CatalogueTextVersion::SOURCE_MACHINE_TRANSLATION,
            fn () => $model instanceof ProductCategory
                ? UpdateProductCategory::run($model, $modelData)
                : UpdateProduct::run($model, $modelData),
            Arr::only($translationData, SyncTextFromMaster::TEXT_FIELDS)
        );

        /** A short text that comes back in English may be a failure too: that field keeps its earlier flag. */
        $translated = array_filter($modelData, fn (mixed $text, string $field) => $text != Arr::get($translationData, $field), ARRAY_FILTER_USE_BOTH);
        SyncTextFromMaster::flagLocalCheck($model, array_keys($translated), $localCheck);
    }

}
