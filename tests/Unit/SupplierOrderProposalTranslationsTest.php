<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-17 08:43
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

function supplierOrderProposalTranslationKeys(): array
{
    $sources = [
        'resources/js/Components/Procurement/SupplierPortalOrderNow.vue',
        'resources/js/Components/Procurement/SupplierOrderProposals.vue',
        'resources/js/Pages/Grp/Procurement/SupplierShoppingDashboard.vue',
        'app/Actions/SupplyChain/SupplierShareLink/NotifyPurchasingOfSupplierOrderProposal.php',
        'app/Actions/SupplyChain/SupplierShareLink/UI/GetSupplierPortalOrderNow.php',
        'app/Actions/Procurement/SupplierOrderProposal/UI/GetSupplierOrderProposals.php',
    ];

    $keys = [];
    foreach ($sources as $source) {
        preg_match_all(
            '/(?:ctrans|trans_choice|__)\(\s*(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\')/',
            file_get_contents(base_path($source)),
            $matches,
            PREG_SET_ORDER
        );
        foreach ($matches as $match) {
            $keys[] = ($match[1] ?? '') !== '' ? $match[1] : str_replace("\\'", "'", $match[2]);
        }
    }

    return array_values(array_unique($keys));
}

test('every supplier order proposal text is translated in every language', function () {
    $keys = supplierOrderProposalTranslationKeys();

    expect($keys)->not->toBeEmpty();

    $missing = [];
    foreach (glob(lang_path('*.json')) as $file) {
        $locale = basename($file, '.json');
        if (in_array($locale, ['en', 'php_en', 'texts_to_translate'])) {
            continue;
        }
        $translations = json_decode(file_get_contents($file), true);
        foreach ($keys as $key) {
            if (blank($translations[$key] ?? null)) {
                $missing[] = "$locale: $key";
            }
        }
    }

    expect($missing)->toBe([]);
});

test('the order proposal notification counts its lines with a singular and a plural', function () {
    $source = file_get_contents(base_path('app/Actions/SupplyChain/SupplierShareLink/NotifyPurchasingOfSupplierOrderProposal.php'));

    preg_match_all("/__\\('[^']*:count[^']*'/", $source, $countedWithoutPlural);
    preg_match("/trans_choice\\('(:supplier proposes :count line to order\\|[^']*)'/", $source, $title);

    expect($countedWithoutPlural[0])->toBe([])
        ->and($title)->not->toBeEmpty()
        ->and(trans_choice($title[1], 1, ['supplier' => 'HEM', 'count' => 1]))->toBe('HEM proposes 1 line to order')
        ->and(trans_choice($title[1], 2, ['supplier' => 'HEM', 'count' => 2]))->toBe('HEM proposes 2 lines to order');
});
