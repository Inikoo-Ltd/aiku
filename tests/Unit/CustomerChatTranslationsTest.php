<?php

/*
    * Author: Eka Yudianta
    * Created on: 2026-12-18
    * Copyright: 2026
*/

function customerChatTranslationKeys(): array
{
    preg_match_all(
        '/ctrans\(\s*(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\')/',
        file_get_contents(base_path('resources/js/Components/Chat/Customer/MessageArea.vue')),
        $matches,
        PREG_SET_ORDER
    );

    $keys = [];
    foreach ($matches as $match) {
        $keys[] = ($match[1] ?? '') !== '' ? $match[1] : str_replace("\\'", "'", $match[2]);
    }

    return array_values(array_unique($keys));
}

test('every text of the website chat box is translated in every language', function () {
    $keys = customerChatTranslationKeys();

    expect($keys)->toContain('Maximum 10 attachments', 'Image format not supported', 'Maximum file size 10MB', 'Upload image');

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
