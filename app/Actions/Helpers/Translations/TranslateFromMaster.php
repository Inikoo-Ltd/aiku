<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 02 Oct 2026 03:10:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Translations;

use App\Actions\OrgAction;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;

/**
 * One button instead of one per field: every text of the page that nobody has reviewed is
 * translated again from the master and saved, still unreviewed, so the webmaster reads, rates
 * and fixes it. Text a person wrote is never touched: reviewed fields are skipped, and so is any
 * field a person ever saved according to the audit log, because until 2 Oct 2026 a category save
 * never raised the review flag.
 */
class TranslateFromMaster extends OrgAction
{
    private const array MASTER_PAGE_URLS = ['/models/master-', '/models/mater-department/'];

    /** @var array<int, string> the fields that kept their text because the translation could not be used */
    private array $keptFields = [];

    /**
     * @return array<int, string> the fields sent to the translator, also those that kept their text
     */
    public function handle(Product|ProductCategory $model): array
    {
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;

        if (!$master || $model->shop->language->code === 'en') {
            return [];
        }

        $writtenByPeople = $this->fieldsSavedByPeople($model);
        $translationData = [];

        foreach (RecordTranslationReview::FIELDS as $field) {
            $english = data_get($master->{$field.'_i8n'}, 'en') ?? $master->{$field};

            if (blank($english) || $model->{'is_'.$field.'_reviewed'} || in_array($field, $writtenByPeople)) {
                continue;
            }

            $translationData[$field] = $english;
        }

        $this->keptFields = [];

        if ($translationData) {
            $before = $model->only(array_keys($translationData));
            TranslateModel::run($model, $translationData);
            $after = $model->fresh();

            $this->keptFields = array_values(array_filter(
                array_keys($translationData),
                fn (string $field) => data_get($after->data, "needs_local_check.$field") && $after->{$field} === $before[$field]
            ));
        }

        return array_keys($translationData);
    }

    /**
     * A queue job is recorded under the user who set it off, a master edit or the follow master
     * switch, so its records never count as text that user wrote (HELP-5352). Histories fetched
     * from Aurora do count: they name the person who typed the text there. A save on a master page
     * counts too, because its form could carry the text of one language, unless the shop text still
     * is the master's own English, copied down. The audit log leaves out the title and extra
     * description, so the text versions are asked as well.
     *
     * @return array<int, string>
     */
    public function fieldsSavedByPeople(Product|ProductCategory $model): array
    {
        $typedFields = CatalogueTextVersion::where('model_type', $model->getMorphClass())
            ->where('model_id', $model->id)
            ->where('source', CatalogueTextVersion::SOURCE_USER)
            ->distinct()
            ->pluck('field')
            ->all();
        $master = $model instanceof Product ? $model->masterProduct : $model->masterProductCategory;

        return array_values(array_filter(RecordTranslationReview::FIELDS, fn (string $field) => in_array($field, $typedFields) || DB::table('audits')
            ->where('auditable_type', $model->getMorphClass())
            ->where('auditable_id', $model->id)
            ->whereNotNull('user_id')
            ->where('event', 'updated')
            ->whereJsonContainsKey('new_values->'.$field)
            ->where(fn ($query) => $query->whereNull('url')->orWhere(fn ($query) => $query
                ->where('url', 'not like', '%/translate-from-master')
                ->where('url', 'not like', 'artisan horizon:work%')))
            ->pluck('url')
            ->pipe(fn (Collection $urls) => $urls->contains(fn (?string $url) => !Str::contains((string) $url, self::MASTER_PAGE_URLS))
                || ($urls->isNotEmpty() && !($master && self::isMasterText($master, $field, $model->{$field}))))));
    }

    /**
     * Word for word the English the master holds now, or held before according to its audit log.
     */
    public static function isMasterText(MasterAsset|MasterProductCategory $master, string $field, ?string $text): bool
    {
        return filled($text) && ($text === SyncTextFromMaster::englishText($master, $field) || DB::table('audits')
            ->where('auditable_type', $master->getMorphClass())
            ->where('auditable_id', $master->id)
            ->where(fn ($query) => $query->where("new_values->$field", $text)->orWhere("old_values->$field", $text))
            ->exists());
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "products.{$this->shop->id}.edit",
            "web.{$this->shop->id}.edit",
            'group-webmaster.edit',
            'masters.edit',
        ]);
    }

    public function inProduct(Product $product, ActionRequest $request): array
    {
        $this->initialisationFromShop($product->shop, $request);

        return $this->handle($product);
    }

    public function inProductCategory(ProductCategory $productCategory, ActionRequest $request): array
    {
        $this->initialisationFromShop($productCategory->shop, $request);

        return $this->handle($productCategory);
    }

    public function htmlResponse(array $translatedFields): RedirectResponse
    {
        $translatedFields = array_diff($translatedFields, $this->keptFields);

        if ($this->keptFields) {
            return back()->with('notification', [
                'status'      => 'warning',
                'title'       => __('Needs a local check').': '.implode(', ', $this->keptFields),
                'description' => $translatedFields
                    ? __('Translated: :fields. Read them and rate the translations.', ['fields' => implode(', ', $translatedFields)])
                    : '',
            ]);
        }

        return back()->with('notification', [
            'status'      => 'success',
            'title'       => __('Translated from master'),
            'description' => $translatedFields
                ? __('Translated: :fields. Read them and rate the translations.', ['fields' => implode(', ', $translatedFields)])
                : __('Nothing to translate: every text here has been reviewed by a person.'),
        ]);
    }
}
