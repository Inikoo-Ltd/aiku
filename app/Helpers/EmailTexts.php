<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Helpers;

use App\Enums\Comms\Outbox\OutboxBuilderEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Comms\EmailTextTranslation;
use App\Models\Comms\Outbox;
use App\Models\CRM\Customer;

/**
 * The subjects and bodies of a shop's emails and their translations (INI-581). A translation is found by the sha1 of
 * the shop's own text exactly as stored, and an email goes in the customer's language only when both its subject
 * and its body are translated, so nobody gets a German subject on an English email.
 */
final class EmailTexts
{
    private const string MERGE_TAG = '/\[(.*?)]/u';

    public static function hash(string $text): string
    {
        return sha1($text);
    }

    /**
     * @return array<string, string> source hash => text
     */
    public static function collect(Shop $shop, ?Outbox $onlyOutbox = null): array
    {
        $outboxes = $onlyOutbox ? collect([$onlyOutbox]) : $shop->outboxes()->where('state', OutboxStateEnum::ACTIVE)->get();

        $texts = [];
        foreach ($outboxes as $outbox) {
            foreach (self::outboxTexts($outbox) as $text) {
                $texts[self::hash($text)] = $text;
            }
        }

        return $texts;
    }

    /**
     * The language the customer gets this outbox's email in: theirs when its subject and body are translated into
     * it, otherwise the shop's.
     */
    public static function localeFor(Customer $customer, Outbox $outbox): string
    {
        $shopLocale = $customer->shop->language->code;
        $locale     = $customer->emailsLocale();
        if ($locale === $shopLocale) {
            return $shopLocale;
        }

        if ($outbox->builder === OutboxBuilderEnum::BLADE || !WebsiteTexts::hasWords((string) $outbox->emailOngoingRun?->email?->liveSnapshot?->compiled_layout)) {
            return $shopLocale;
        }

        $hashes = array_unique(array_map(self::hash(...), self::outboxTexts($outbox)));

        $translated = EmailTextTranslation::where('shop_id', $customer->shop_id)->where('locale', $locale)->whereIn('source_hash', $hashes)->count();

        return $translated === count($hashes) ? $locale : $shopLocale;
    }

    /**
     * A subject or body in the language the email is being written in (the app locale, which the sender set), or as
     * it is.
     */
    public static function inCurrentLocale(Shop $shop, ?string $text): ?string
    {
        return self::inLocale($shop, app()->getLocale(), $text);
    }

    public static function inLocale(Shop $shop, string $locale, ?string $text): ?string
    {
        if ($text === null || trim($text) === '' || $locale === $shop->language->code || !$shop->sendsEmailsInCustomerLanguage()) {
            return $text;
        }

        return EmailTextTranslation::where('shop_id', $shop->id)->where('locale', $locale)->where('source_hash', self::hash($text))->value('text') ?? $text;
    }

    /**
     * Merge tags such as [Order Number] become {{aiku-merge-N}}, which the translation must keep as they are.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    public static function maskMergeTags(string $text): array
    {
        $tags   = [];
        $masked = (string) preg_replace_callback(self::MERGE_TAG, function (array $match) use (&$tags) {
            $tags[] = $match[0];

            return '{{aiku-merge-'.(count($tags) - 1).'}}';
        }, $text);

        return [$masked, $tags];
    }

    /**
     * Null when the translation lost, repeated or changed a merge tag, so the email stays in the shop's language.
     *
     * @param array<int, string> $tags
     */
    public static function unmaskMergeTags(string $text, array $tags): ?string
    {
        foreach ($tags as $index => $tag) {
            $placeholder = '{{aiku-merge-'.$index.'}}';
            if (substr_count($text, $placeholder) !== 1) {
                return null;
            }
            $text = str_replace($placeholder, $tag, $text);
        }

        return str_contains($text, 'aiku-merge-') ? null : $text;
    }

    /**
     * @return array<int, string>
     */
    private static function outboxTexts(Outbox $outbox): array
    {
        $email = $outbox->emailOngoingRun?->email;

        return array_values(array_filter(
            [$email?->subject, $email?->liveSnapshot?->compiled_layout],
            fn (?string $text) => $text !== null && WebsiteTexts::hasWords($text)
        ));
    }
}
