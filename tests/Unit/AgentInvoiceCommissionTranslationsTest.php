<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-17 11:05
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

function agentInvoiceCommissionTranslationKeys(): array
{
    $sources = [
        'resources/js/Pages/Grp/Org/Procurement/AgentInvoiceCommission.vue',
        'app/Actions/SupplyChain/AgentInvoice/UI/IndexAgentInvoiceCommission.php',
    ];

    $keys = [];
    foreach ($sources as $source) {
        preg_match_all(
            '/(?:ctrans|__)\(\s*(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\')/',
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

test('every invoice commission text is translated in every language', function () {
    $keys = agentInvoiceCommissionTranslationKeys();

    expect($keys)->toContain('Invoice commission', 'Click one month, or two months for a range', 'Quick period');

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

test('the invoice commission period names its months in the user language', function () {
    $source = file_get_contents(base_path('resources/js/Pages/Grp/Org/Procurement/AgentInvoiceCommission.vue'));

    expect($source)->not->toContain('toLocaleDateString(undefined')
        ->and($source)->toContain('toLocaleDateString(locale.language.code')
        ->and($source)->not->toContain('!w-56');
});
