<?php

/*
 * Author Louis Perez
 * Created on 20-08-2026-10h-33m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Masters\MasterProductCategory\Traits;

use App\Actions\Helpers\Translations\GetCatalogueTranslationBrief;
use App\Actions\Helpers\Translations\SyncTextFromMaster;
use App\Actions\Helpers\Translations\Translate;
use App\Models\Catalogue\ProductCategory;
use App\Models\Helpers\Language;
use App\Models\Masters\MasterProductCategory;

trait TranslateJsonbField
{
    private function getJsonbForShopLanguage(MasterProductCategory $masterProductCategory, ProductCategory $productCategory, ?Language $english, string $fieldName): array
    {
        $field = $masterProductCategory->{$fieldName} ?? [];

        $shopLanguage = $productCategory->shop->language;
        if (!$english || !$shopLanguage || $shopLanguage->code == 'en') {
            return $field;
        }

        $text            = json_encode($field);
        $brief           = GetCatalogueTranslationBrief::run($shopLanguage, null, $productCategory->shop);
        $translatedField = Translate::run($text, $english, $shopLanguage, 'catalogue', brief: $brief);
        $needsLocalCheck = str_contains($translatedField, GetCatalogueTranslationBrief::NEEDS_LOCAL_CHECK)
            || SyncTextFromMaster::cameBackInEnglish($text, $translatedField, $shopLanguage);
        SyncTextFromMaster::flagLocalCheck($productCategory, $translatedField === $text ? [] : [$fieldName], $needsLocalCheck ? [$fieldName => true] : []);

        if ($needsLocalCheck) {
            $shopField = $productCategory->{$fieldName};
            if ($shopField && $shopField != $field) {
                return $shopField;
            }
            $translatedField = Translate::run($text, $english, $shopLanguage, 'catalogue', brief: GetCatalogueTranslationBrief::run($shopLanguage, null, $productCategory->shop, false));
        }

        $decodedField = json_decode($translatedField, true);

        if ($fieldName === 'faq' && SyncTextFromMaster::hasQuestions($field)
            && (!SyncTextFromMaster::hasQuestions($decodedField) || SyncTextFromMaster::cameBackInEnglish($text, $translatedField, $shopLanguage))) {
            SyncTextFromMaster::flagLocalCheck($productCategory, ['faq'], ['faq' => true]);
            $shopFaq = $productCategory->faq;

            return $shopFaq && $shopFaq != $field ? $shopFaq : [];
        }

        return is_array($decodedField) ? $decodedField : $field;
    }
}
