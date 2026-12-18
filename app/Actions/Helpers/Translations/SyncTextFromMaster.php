<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Translations;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\TextVersion\RecordCatalogueTextVersion;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Actions\Catalogue\ProductCategory\UpdateProductCategory;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Helpers\Language;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;

/**
 * Brings the texts of one shop page in step with its master, translated into the shop language,
 * for a shop that follows the master (HELP-5345). It runs queued, one page per job, because
 * translating every shop inside the master's save timed out part way and left the later shops
 * behind for good. The master's current text is read when the job runs, so a later edit always
 * wins. A failed translation throws and the job is tried again: the page keeps its old text and
 * its review flag rather than taking the English source, and so does a translation that comes
 * back as the English source unchanged.
 */
class SyncTextFromMaster
{
    use AsAction;

    public const array TEXT_FIELDS = ['name', 'description_title', 'description', 'description_extra'];

    public const array WEBPAGE_FIELDS = ['meta_description', 'seo_image_alt'];

    public string $jobQueue = 'translate-model';

    public int $jobTries = 5;

    public array $jobBackoff = [60, 300, 900, 3600];

    /** Below this, a text that is the same in both languages is taken as it is: a brand or a size. */
    public const int ECHO_MIN_LENGTH = 30;

    /**
     * @param array<int, string> $fields
     * @param bool $fromEnglishTranslation the master was edited through its translation form,
     *        which writes the English entry of the map and leaves the scalar column as it was
     *
     * @throws \RuntimeException when a translation came back as the English source, so the job is tried again
     */
    public function handle(Product|ProductCategory $model, array $fields, bool $fromEnglishTranslation = false): void
    {
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;

        if (!$master || !$this->followsMaster($model)) {
            return;
        }

        $english  = Language::where('code', 'en')->first();
        $language = $model->shop->language;
        $brief    = GetCatalogueTranslationBrief::run($language, $model instanceof Product ? $model->family : $model, $model->shop);
        $echoed   = [];
        $localCheck = [];

        $translate = function (string $field, ?string $text) use ($english, $language, $brief, &$echoed, &$localCheck): ?string {
            if (blank($text)) {
                return $text;
            }
            $translated = Translate::run($text, $english, $language, 'catalogue', throwOnFailure: true, brief: $brief);
            if (str_contains($translated, GetCatalogueTranslationBrief::NEEDS_LOCAL_CHECK)) {
                $localCheck[$field] = true;

                return null;
            }
            if ($language->code !== 'en' && $translated === $text && mb_strlen($text) >= self::ECHO_MIN_LENGTH) {
                $echoed[] = $field;

                return null;
            }

            return $translated;
        };

        $modelData = [];
        foreach (array_intersect($fields, self::TEXT_FIELDS) as $field) {
            $englishText = $fromEnglishTranslation ? $master->getTranslation($field.'_i8n', 'en', false) : self::englishText($master, $field);

            if ($model->{'is_'.$field.'_reviewed'} && $model->{$field} !== $englishText) {
                continue;
            }

            if (blank($englishText)) {
                if ($field !== 'name' && !($model instanceof Product && $field === 'description')) {
                    $modelData[$field] = $englishText;
                }
                continue;
            }

            $translated = $translate($field, $englishText);
            if ($translated !== null) {
                $modelData[$field]                   = $translated;
                $modelData['is_'.$field.'_reviewed'] = false;
            }
        }

        if ($model instanceof ProductCategory && in_array('category_comparison', $fields) && $master->category_comparison) {
            $translatedComparison = $translate('category_comparison', json_encode($master->category_comparison));
            $translatedComparison = $translatedComparison === null ? null : json_decode($translatedComparison, true);
            if (is_array($translatedComparison)) {
                $modelData['category_comparison'] = $translatedComparison;
            }
        }

        $webpageData = [];
        if ($model->webpage) {
            if (in_array('meta_description', $fields) && filled($master->meta_description)) {
                $translated = $translate('meta_description', $master->meta_description);
                if ($translated !== null) {
                    $webpageData['description'] = $translated;
                }
            }
            if (in_array('seo_image_alt', $fields)) {
                $translated = filled($master->seo_image_alt) ? $translate('seo_image_alt', $master->seo_image_alt) : '';
                if ($translated !== null) {
                    $webpageData['seo_image_alt'] = $translated === '' ? null : $translated;
                }
            }
        }

        $this->saveValid($modelData, fn (array $data) => $model instanceof ProductCategory
            ? UpdateProductCategory::make()->action($model, $data)
            : UpdateProduct::make()->action($model, $data));

        if ($model->webpage) {
            $this->saveValid($webpageData, fn (array $data) => UpdateWebpage::make()->action($model->webpage, $data));
        }

        $data            = $model->fresh()->data ?? [];
        $needsLocalCheck = Arr::except($data['needs_local_check'] ?? [], $fields) + $localCheck;
        if ($needsLocalCheck !== ($data['needs_local_check'] ?? [])) {
            $model->updateQuietly(['data' => [...$data, 'needs_local_check' => $needsLocalCheck]]);
        }

        if ($echoed) {
            throw new RuntimeException('Master text came back untranslated for '.class_basename($model).' '.$model->id.': '.implode(', ', $echoed));
        }
    }

    /**
     * A shop that stopped following the master while the job waited keeps its text.
     */
    public function followsMaster(Product|ProductCategory $model): bool
    {
        $setting = $model instanceof Product ? 'product' : $model->type->value;

        return (bool) data_get($model->shop->settings, "catalog.{$setting}_follow_master");
    }

    /**
     * A translation can come out longer than the shop column allows (a 1,400 character English
     * description in German). That field is dropped and reported rather than failing the job
     * on every try and losing the fields that were fine.
     *
     * @param array<string, mixed> $data
     */
    private function saveValid(array $data, callable $save): void
    {
        if (!$data) {
            return;
        }

        $save = fn (array $data) => RecordCatalogueTextVersion::as(CatalogueTextVersion::SOURCE_MASTER, fn () => $save($data));

        try {
            $save($data);
        } catch (ValidationException $e) {
            Sentry::captureMessage('SyncTextFromMaster dropped fields: '.implode(', ', array_keys($e->errors())));
            $rejected = array_keys($e->errors());
            $data     = array_filter($data, fn (string $key) => !in_array($key, $rejected) && !in_array(str_replace(['is_', '_reviewed'], '', $key), $rejected), ARRAY_FILTER_USE_KEY);
            if ($data) {
                $save($data);
            }
        }
    }

    /**
     * The scalar is what a master save has just written; the English entry of the translation map
     * is only the fallback, as it can be older than the scalar.
     */
    public static function englishText(MasterAsset|MasterProductCategory $master, string $field): ?string
    {
        return filled($master->{$field}) ? $master->{$field} : $master->getTranslation($field.'_i8n', 'en', false);
    }
}
