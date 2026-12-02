<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Comms\Outbox;

use App\Actions\Traits\AsUniqueUntilProcessingAction;
use App\Actions\Web\Website\TranslateWebsiteTexts;
use App\Helpers\EmailTexts;
use App\Models\Catalogue\Shop;
use App\Models\Comms\EmailTextTranslation;
use App\Models\Comms\Outbox;
use App\Models\Helpers\Language;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;

/**
 * Machine translates the subjects and bodies of a shop's emails that have no translation yet into every other
 * language the shop's website shows (INI-581). Only new texts cost anything, and an existing row, machine or human,
 * is never replaced. Runs when an email is published and when the shop's languages change.
 */
class TranslateEmailTexts implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    public string $commandSignature = 'emails:translate_texts {shop : shop slug} {--locale= : only this language} {--dry-run : count what would be translated}';

    public string $jobQueue = 'low-priority';

    public function getJobUniqueId(Shop $shop, ?Outbox $outbox = null, ?string $onlyLocale = null): string
    {
        return $shop->id.'-'.($outbox?->id ?? 'all').($onlyLocale ? '-'.$onlyLocale : '');
    }

    public static function dispatchIfTranslated(Shop $shop, ?Outbox $outbox = null): void
    {
        if ($shop->sendsEmailsInCustomerLanguage() && count($shop->websiteLanguageCodes()) > 1) {
            self::dispatch($shop, $outbox);
        }
    }

    /**
     * @return array<string, array{texts: int, missing: int, written: int}>
     */
    public function handle(Shop $shop, ?Outbox $outbox = null, ?string $onlyLocale = null, bool $dryRun = false): array
    {
        $locales = array_values(array_diff($shop->websiteLanguageCodes(), [$shop->language->code]));
        if ($onlyLocale) {
            $locales = array_values(array_intersect($locales, [$onlyLocale]));
        }
        if (!$locales) {
            return [];
        }

        $texts = EmailTexts::collect($shop, $outbox);
        $stats = [];
        foreach (Language::whereIn('code', $locales)->get() as $language) {
            $existing = EmailTextTranslation::where('shop_id', $shop->id)->where('locale', $language->code)->pluck('source_hash')->flip()->all();
            $missing  = array_diff_key($texts, $existing);
            $written  = ($dryRun || !$missing) ? 0 : $this->translate($shop, $missing, $language);

            $stats[$language->code] = ['texts' => count($texts), 'missing' => count($missing), 'written' => $written];
        }

        return $stats;
    }

    /**
     * @param array<string, string> $texts
     */
    private function translate(Shop $shop, array $texts, Language $to): int
    {
        $masked = [];
        $tags   = [];
        foreach ($texts as $hash => $text) {
            [$masked[$hash], $tags[$hash]] = EmailTexts::maskMergeTags($text);
        }

        $rows = [];
        foreach (TranslateWebsiteTexts::make()->translateTexts($masked, $shop->language, $to) as $hash => $translated) {
            $text = EmailTexts::unmaskMergeTags($translated, $tags[$hash]);
            if ($text === null) {
                continue;
            }
            $rows[] = [
                'shop_id'     => $shop->id,
                'locale'      => $to->code,
                'source_hash' => $hash,
                'source_text' => $texts[$hash],
                'text'        => $text,
                'origin'      => EmailTextTranslation::MACHINE,
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
        }

        return $rows ? EmailTextTranslation::insertOrIgnore($rows) : 0;
    }

    public function asCommand(Command $command): int
    {
        $shop  = Shop::where('slug', $command->argument('shop'))->firstOrFail();
        $stats = $this->handle($shop, null, $command->option('locale') ?: null, (bool) $command->option('dry-run'));

        if (!$stats) {
            $command->warn('The shop\'s website shows no language other than its own.');
        }
        foreach ($stats as $locale => $row) {
            $command->info("$locale: {$row['texts']} texts, {$row['missing']} without translation, {$row['written']} translated");
        }

        return 0;
    }
}
