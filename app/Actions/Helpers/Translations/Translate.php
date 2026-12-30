<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 10 Sept 2025 11:33:31 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Translations;

use App\Actions\Helpers\AI\AskJev;
use App\Actions\OrgAction;
use App\Models\Helpers\Language;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Sentry;
use VildanBina\LaravelAutoTranslation\TranslationWorkflowService;
use VildanBina\LaravelAutoTranslation\Services\TranslationEngineService;

class Translate extends OrgAction
{
    use AsAction;

    /**
     * @throws \Exception
     */
    public function handle(?string $text, Language $languageFrom, Language $languageTo, ?string $translationDriver = null, bool $throwOnFailure = false, ?string $brief = null): string
    {
        try {
            if ($text == null || $text == '' || $languageFrom->code == $languageTo->code) {
                return $text ?? '';
            }

            $translationDriver ??= config('auto-translations.default_driver');
            if ($brief === null && $translationDriver === 'catalogue') {
                $brief = GetCatalogueTranslationBrief::run($languageTo);
            }
            if ($brief !== null && config('auto-translations.terms_in_brief')) {
                $brief .= GetCatalogueTranslationBrief::make()->termsFor($languageTo, $text);
            }
            $cacheKey          = 'translate:'.$translationDriver.':'.sha1($languageFrom->code.'|'.$languageTo->code.'|'.$text.($brief === null ? '' : '|'.$brief));
            $cachedTranslation = Cache::get($cacheKey);
            if (filled($cachedTranslation)) {
                return $this->unescapeJsonEchoes($text, str_replace("\0", '', $cachedTranslation));
            }

            if (app()->environment('local') && !config('app.sandbox.translate')) {
                return $text;
            }
            $translated = $this->translateWith($text, $languageFrom, $languageTo, $translationDriver, $brief);

            $qualityCheck = config("auto-translations.drivers.$translationDriver.quality_check");
            $isConfirmed  = (bool) $qualityCheck;
            if ($qualityCheck && (blank($translated) || $this->isBelowQuality($text, $translated, $languageFrom, $languageTo, $qualityCheck['min_score']))) {
                $retried     = rescue(fn () => $this->translateWith($text, $languageFrom, $languageTo, $qualityCheck['retry_driver'], $brief));
                $retried     = filled($retried) ? $retried : null;
                $isConfirmed = $retried !== null;
                $keepsSource = $retried === $text && $translated !== $text && (blank($translated) || $this->isAlreadyIn($text, $languageTo, $languageFrom));
                $translated  = $retried !== null && ($retried !== $text || $keepsSource) ? $retried : $translated;
            }

            if (blank($translated) && filled($text)) {
                throw new RuntimeException("Translation from $languageFrom->code to $languageTo->code came back blank");
            }

            if ($translated !== $text) {
                $cacheTtlHours = mb_strlen($translated) < 32 ? 1440 : (mb_strlen($translated) < 256 ? 480 : 72);
                Cache::put($cacheKey, $translated, now()->addHours($cacheTtlHours));
            } elseif ($isConfirmed) {
                Cache::put($cacheKey, $translated, now()->addHours(24));
            }

            return $translated;
        } catch (\Throwable $e) {
            Sentry::captureMessage($e->getMessage());
            if ($throwOnFailure) {
                abort(503, __('Translation failed, please try again'));
            }

            return $text;
        }
    }

    /**
     * A retry that hands the text back unchanged is either a silent failure or right because the
     * text was already in the target language. Labelled English, an Italian staff answer came back
     * from the first model translated into English, and that English reached the Italian customer
     * because the retry's unchanged Italian was taken as a failure (PRE-133). The source language
     * is listed first so that without Jev the first translation stands, as before.
     */
    public function isAlreadyIn(string $text, Language $languageTo, Language $languageFrom): bool
    {
        return rescue(fn () => DetectLanguageWithJev::run($text, [$languageFrom, $languageTo])?->code === $languageTo->code, false, false);
    }

    /**
     * The package builds the driver itself, so the brief reaches it through the container, bound
     * only for this one call so the next translation in the same worker starts without it.
     * The driver leaves out a text it could not translate or got back blank: that comes back as ''.
     */
    public function translateWith(string $text, Language $languageFrom, Language $languageTo, string $translationDriver, ?string $brief = null): string
    {
        $translationWorkflowService = new TranslationWorkflowService(new TranslationEngineService());
        $translationWorkflowService->setInMemoryTexts(['text_to_translate' => $text]);

        if ($brief !== null) {
            app()->instance(ChatGPT5Driver::BRIEF, $brief);
        }

        try {
            $translatedTexts = $translationWorkflowService->translate($languageFrom->code, $languageTo->code, $translationDriver);
        } finally {
            app()->forgetInstance(ChatGPT5Driver::BRIEF);
        }

        return str_replace("\0", '', $this->unescapeJsonEchoes($text, Arr::get($translatedTexts, 'text_to_translate', '')));
    }

    /**
     * Several short texts in one model request, for pages that show many at once. Each text is
     * cached under the same key a single translation would use, so a text seen before costs nothing.
     * A text that could not be translated is missing from the result.
     *
     * @param  array<string, string>  $texts
     *
     * @return array<string, string>
     */
    public function many(array $texts, Language $languageFrom, Language $languageTo, string $translationDriver = 'email'): array
    {
        if ($languageFrom->code === $languageTo->code) {
            return [];
        }

        $cacheKey     = fn (string $text) => 'translate:'.$translationDriver.':'.sha1($languageFrom->code.'|'.$languageTo->code.'|'.$text);
        $translations = [];
        $missing      = [];
        foreach ($texts as $key => $text) {
            if (trim($text) === '') {
                continue;
            }
            $cached = Cache::get($cacheKey($text));
            if (filled($cached)) {
                $translations[$key] = $cached;
            } else {
                $missing[$key] = $text;
            }
        }

        if (!$missing || (app()->environment('local') && !config('app.sandbox.translate'))) {
            return $translations;
        }

        $translationWorkflowService = new TranslationWorkflowService(new TranslationEngineService());
        $translationWorkflowService->setInMemoryTexts($missing);
        $translated = rescue(fn () => $translationWorkflowService->translate($languageFrom->code, $languageTo->code, $translationDriver), []);

        foreach ($missing as $key => $text) {
            $translation = Arr::get($translated, $key);
            if (!is_string($translation) || trim($translation) === '') {
                continue;
            }
            $translation        = str_replace("\0", '', $this->unescapeJsonEchoes($text, $translation));
            $translations[$key] = $translation;
            Cache::put($cacheKey($text), $translation, now()->addHours(72));
        }

        return $translations;
    }

    /**
     * Jev grades the cheap model's translation for a fraction of a cent; the drivers that ask for
     * it redo the weak ones with a stronger model. No verdict (no key, Jev down) keeps the translation.
     */
    public function isBelowQuality(string $source, string $translated, Language $languageFrom, Language $languageTo, float $minScore): bool
    {
        $verdict = Arr::get(AskJev::run(
            [
                'source_language' => $languageFrom->code,
                'target_language' => $languageTo->code,
                'source'          => $source,
                'translation'     => $translated,
            ],
            ['quality' => [
                'type'         => 'score',
                'instructions' => 'How good is this translation for a native speaker of the target language, ready to publish on a web shop or send to a customer?',
                'criteria'     => [
                    'Unusable: wrong language, left untranslated, or meaning lost',
                    'Serious errors: wrong meaning in parts, broken grammar, missing content or broken HTML',
                    'Understandable but with errors a native speaker would fix',
                    'Good: only minor slips',
                    'Publishable as is: accurate and natural',
                ],
            ]]
        ), 'quality');

        return isset($verdict['score']) && $verdict['score'] < $minScore;
    }

    /**
     * LLM translation drivers round-trip through a JSON payload and frequently echo the
     * JSON escaping back as literal characters, storing style=\\" and <\\/strong> in the text.
     */
    public function unescapeJsonEchoes(string $original, string $translated): string
    {
        if (str_contains($original, '\\') || json_validate($original)) {
            return $translated;
        }

        return self::stripJsonEscapes($translated);
    }

    /**
     * True only when every backslash in the text is part of a JSON escape a translation driver
     * could have echoed. Text carrying any other backslash is ambiguous - a literal one cannot be
     * told apart from a double-escaped one - so callers without a clean source must leave it alone.
     *
     * Deliberately narrower than what stripJsonEscapes can undo: \n is excluded because in stored
     * text it may always have been a literal, while stripJsonEscapes only ever sees it behind a
     * source known to carry no backslash at all, where it can only be an echo.
     */
    public static function hasOnlyJsonEchoEscapes(string $text): bool
    {
        return substr_count($text, '\\') === preg_match_all('/\\\\(?:["\\/\']|u[0-9a-fA-F]{4})/', $text);
    }

    public static function stripJsonEscapes(string $text): string
    {
        for ($pass = 0; $pass < 5; $pass++) {
            $stripped = preg_replace_callback(
                '/\\\\u([dD][89abAB][0-9a-fA-F]{2})\\\\u([dD][c-fC-F][0-9a-fA-F]{2})|\\\\u([0-9a-fA-F]{4})/',
                function (array $m) {
                    /* A complete high/low pair can only ever have meant one emoji, so it decodes.
                       A surrogate on its own cannot, and neither can a null: both stay as they are
                       rather than becoming half a character. */
                    if (($m[3] ?? '') === '') {
                        $codepoint = 0x10000 + ((hexdec($m[1]) - 0xD800) << 10) + (hexdec($m[2]) - 0xDC00);

                        return mb_chr($codepoint, 'UTF-8') ?: $m[0];
                    }

                    $codepoint = hexdec($m[3]);
                    if ($codepoint === 0 || ($codepoint >= 0xD800 && $codepoint <= 0xDFFF)) {
                        return $m[0];
                    }

                    return mb_chr($codepoint, 'UTF-8') ?: $m[0];
                },
                str_replace(
                    ['\\"', '\\/', "\\'", '\\n', '\\r', '\\t'],
                    ['"', '/', "'", "\n", "\r", "\t"],
                    $text
                )
            );

            if ($stripped === $text) {
                return $text;
            }

            $text = $stripped;
        }

        return $text;
    }

    public function getCommandSignature(): string
    {
        return 'translate {languageFrom} {languageTo} {text}';
    }


    public function rules(): array
    {
        return [
            'text'      => ['required', 'string'],
            'catalogue' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws \Exception
     */
    public function asController(string $languageFrom, string $languageTo, ActionRequest $request): string
    {
        set_time_limit(100);

        $this->initialisationFromGroup(group(), $request);
        $languageFrom = Language::where('code', $languageFrom)->first();
        $languageTo   = Language::where('code', $languageTo)->first();
        $text         = Arr::get($this->validatedData, 'text');
        $brief        = Arr::get($this->validatedData, 'catalogue') ? GetCatalogueTranslationBrief::run($languageTo) : null;

        return $this->handle($text, $languageFrom, $languageTo, throwOnFailure: true, brief: $brief);
    }

    /**
     * @throws \Exception
     */
    public function asCommand($command): void
    {
        $text         = $command->argument('text');
        $languageFrom = Language::where('code', $command->argument('languageFrom'))->firstOrFail();
        $languageTo   = Language::where('code', $command->argument('languageTo'))->firstOrFail();

        $translation = $this->handle($text, $languageFrom, $languageTo);
        $command->info($text.' -> '.$translation);
    }


}
