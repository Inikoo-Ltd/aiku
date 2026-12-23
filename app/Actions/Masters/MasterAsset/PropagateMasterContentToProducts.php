<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Masters\MasterAsset;

use App\Actions\Catalogue\Product\AskShopkeeperToReviewMasterText;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\TextVersion\RecordCatalogueTextVersion;
use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Models\Catalogue\CatalogueTextVersion;
use App\Models\Catalogue\Product;
use App\Models\Helpers\Language;
use App\Models\Masters\MasterAsset;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

class PropagateMasterContentToProducts
{
    use AsObject;

    public const REVIEW_FLAGS = [
        'name'              => 'is_name_reviewed',
        'description_title' => 'is_description_title_reviewed',
        'description'       => 'is_description_reviewed',
        'description_extra' => 'is_description_extra_reviewed',
    ];

    /**
     * A shop that speaks the master's language has nothing to translate, so it takes the new
     * text verbatim, the same way the unit label already does. A shop in another language that
     * follows the master (Settings › Catalogue) takes the master's text machine translated, on
     * the queue, still flagged for review (HELP-5345). Any other shop keeps the copy its
     * shopkeeper wrote, is flagged for review and its shopkeeper is asked to look.
     *
     * @param array<int, string> $changedFields
     */
    /**
     * @param array<int, string> $changedFields
     * @param array<int, string>|null $englishTranslationFields set when the master was edited through
     *        its translation form: only these fields had their English entry changed, so only they
     *        are translated, and from that entry rather than the untouched scalar
     */
    public function handle(MasterAsset $masterAsset, array $changedFields, ?array $englishTranslationFields = null): void
    {
        $changedFields = array_intersect($changedFields, array_keys(self::REVIEW_FLAGS));

        if (!$changedFields) {
            return;
        }

        $english         = Language::where('code', 'en')->first();
        $flaggedProducts = collect();

        foreach ($masterAsset->products()->with('shop.language')->get() as $product) {
            if ($product->shop->language_id == $english->id) {
                $this->writeMasterText($masterAsset, $product, $changedFields, $englishTranslationFields ?? $changedFields);

                continue;
            }

            $this->flagForReview($masterAsset, $product, $changedFields);

            if (data_get($product->shop->settings, 'catalog.product_follow_master')) {
                $fieldsToTranslate = $englishTranslationFields === null ? $changedFields : array_values(array_intersect($changedFields, $englishTranslationFields));
                if ($fieldsToTranslate) {
                    SyncTextFromMaster::dispatch($product, $fieldsToTranslate, $englishTranslationFields !== null);
                }

                continue;
            }

            $flaggedProducts->push($product);
        }

        $this->askShopkeepersToReview($flaggedProducts, $changedFields);
    }

    /**
     * @param Collection<int, Product> $flaggedProducts
     * @param array<int, string> $changedFields
     */
    private function askShopkeepersToReview(Collection $flaggedProducts, array $changedFields): void
    {
        $requester = auth()->user();

        if (!$requester instanceof User) {
            return;
        }

        $flaggedProducts
            ->filter(fn (Product $product) => $product->shop->state === ShopStateEnum::OPEN)
            ->groupBy('shop_id')
            ->each(fn (Collection $products) => AskShopkeeperToReviewMasterText::run($products->first()->shop, $products, $changedFields, $requester));
    }

    /**
     * A text restored from the history stays, and shows in the Master changed list instead.
     *
     * @param array<int, string> $changedFields
     * @param array<int, string> $changedEnglishFields
     */
    private function writeMasterText(MasterAsset $masterAsset, Product $product, array $changedFields, array $changedEnglishFields): void
    {
        $dataToBeUpdated = [];
        $restoredFields  = array_intersect($changedFields, CatalogueTextVersion::restoredFields($product));

        foreach (array_diff($changedFields, $restoredFields) as $field) {
            $dataToBeUpdated[$field] = $this->englishValue($masterAsset, $field);
        }

        $dataToBeUpdated = array_filter($dataToBeUpdated, fn ($value) => $value !== null);

        if ($dataToBeUpdated) {
            RecordCatalogueTextVersion::as(CatalogueTextVersion::SOURCE_MASTER, fn () => UpdateProduct::make()->action($product, $dataToBeUpdated));
        }

        $fieldsToCheck = array_intersect($restoredFields, $changedEnglishFields);
        if ($fieldsToCheck) {
            $data                      = $product->fresh()->data ?? [];
            $data['needs_local_check'] = [...($data['needs_local_check'] ?? []), ...array_fill_keys($fieldsToCheck, true)];
            $product->updateQuietly(['data' => $data]);
        }
    }

    /**
     * The shop's visible text is left alone, but the translation map is still kept in step with
     * the master for every OTHER language: those entries are the master's to fill, nobody edits
     * them from the shop, and leaving them stale was how the previous propagation earned its
     * keep. The shop's own locale is skipped, because that is the copy the shopkeeper wrote, and so is
     * every language its website shows: those are filled per shop and corrected by staff (INI-510).
     *
     * Written straight to the row rather than through UpdateProduct: a review flag is not
     * business data, and the full update pipeline would fire an audit event and re-run the asset
     * sync on every child of every master text edit.
     *
     * @param array<int, string> $changedFields
     */
    private function flagForReview(MasterAsset $masterAsset, Product $product, array $changedFields): void
    {
        $shopLocale = $product->shop->language->code;
        $attributes = [];

        foreach ($changedFields as $field) {
            $attributes[self::REVIEW_FLAGS[$field]] = false;

            $masterTranslations = array_diff_key(
                $masterAsset->getTranslations($field.'_i8n'),
                array_flip([$shopLocale, ...$product->shop->websiteLanguageCodes()])
            );

            if ($masterTranslations) {
                $productTranslations = array_merge(
                    $product->getTranslations($field.'_i8n'),
                    $masterTranslations
                );

                $attributes[$field.'_i8n'] = json_encode($productTranslations);
            }
        }

        $product->newQuery()->whereKey($product->id)->update($attributes);
    }

    /**
     * A master edited through its translation form writes the English text into the i8n map
     * rather than the scalar column, so the map is read first and the scalar is the fallback.
     */
    private function englishValue(MasterAsset $masterAsset, string $field): ?string
    {
        return data_get($masterAsset->{$field.'_i8n'}, 'en') ?? $masterAsset->$field;
    }
}
