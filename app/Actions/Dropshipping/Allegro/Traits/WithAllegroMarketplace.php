<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dropshipping\Allegro\Traits;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

trait WithAllegroMarketplace
{
    /**
     * The language our catalogue content is written in.
     *
     * Allegro's `language` is the offer's *base* language: the one the name and description
     * we send are actually written in, which Allegro then translates from into every market
     * it lists on. It is not the language of the market the seller sells on — sending the
     * market's language makes Allegro reject the offer with "The description language and
     * the offer's original language do not match". Our content is English unless the channel
     * has a product language (ALLEGRO_OFFER_LANGUAGES); sending English lets Allegro translate
     * it to Polish, Czech and Slovak by itself.
     *
     * Hungary is the exception: Allegro rejects en-US there with "Unsupported offer
     * language. Supported languages: hu-HU", so that market's offers must be proposed
     * natively in hu-HU. See allegroMarketplaces()'s content_language per market.
     */
    public const string ALLEGRO_CONTENT_LANGUAGE = 'en-US';

    public const string ALLEGRO_HUNGARY_CONTENT_LANGUAGE = 'hu-HU';

    /**
     * Channel product languages Allegro takes as an offer's base language. A channel set to one
     * of them sends its translated name and description, so the offer is declared in that
     * language; Allegro refuses an offer whose texts are in another language than the one declared.
     */
    public const array ALLEGRO_OFFER_LANGUAGES = [
        'en' => 'en-US',
        'pl' => 'pl-PL',
        'cs' => 'cs-CZ',
        'sk' => 'sk-SK',
    ];

    /**
     * @return array<string, array{currency_code: string|null, price_decimals: int, price_step: float|null, content_language: string}>
     */
    protected function allegroMarketplaces(): array
    {
        return [
            'allegro-pl' => ['currency_code' => 'PLN', 'price_decimals' => 2, 'price_step' => null, 'content_language' => self::ALLEGRO_CONTENT_LANGUAGE],
            'allegro-cz' => ['currency_code' => 'CZK', 'price_decimals' => 2, 'price_step' => null, 'content_language' => self::ALLEGRO_CONTENT_LANGUAGE],
            'allegro-sk' => ['currency_code' => 'EUR', 'price_decimals' => 2, 'price_step' => null, 'content_language' => self::ALLEGRO_CONTENT_LANGUAGE],
            'allegro-hu' => ['currency_code' => 'HUF', 'price_decimals' => 0, 'price_step' => 5.0, 'content_language' => self::ALLEGRO_HUNGARY_CONTENT_LANGUAGE],
        ];
    }

    /**
     * @return array{currency_code: string|null, price_decimals: int, price_step: float|null, content_language: string}
     */
    public function getAllegroMarketplace(?string $marketplaceId): array
    {
        return Arr::get(
            $this->allegroMarketplaces(),
            (string) $marketplaceId,
            ['currency_code' => null, 'price_decimals' => 2, 'price_step' => null, 'content_language' => self::ALLEGRO_CONTENT_LANGUAGE]
        );
    }

    public function getAllegroOfferLanguage(?string $marketplaceId = null, ?string $productTextsLocale = null): string
    {
        $marketplaceLanguage = $this->getAllegroMarketplace($marketplaceId)['content_language'];

        if ($marketplaceLanguage !== self::ALLEGRO_CONTENT_LANGUAGE) {
            return $marketplaceLanguage;
        }

        return Arr::get(self::ALLEGRO_OFFER_LANGUAGES, (string) $productTextsLocale, $marketplaceLanguage);
    }

    /**
     * Hungarian offers keep our own texts in English: Allegro has accepted them that way on hu-HU offers.
     */
    public function allegroOfferTextLocale(string $offerLanguage): string
    {
        if ($offerLanguage === self::ALLEGRO_HUNGARY_CONTENT_LANGUAGE) {
            return 'en';
        }

        return Str::before($offerLanguage, '-');
    }

    public function getAllegroCurrencyCode(?string $marketplaceId): ?string
    {
        return $this->getAllegroMarketplace($marketplaceId)['currency_code'];
    }

    /**
     * Each Allegro market constrains the shape of the amount, and rejects the offer otherwise:
     *
     * - "Number of decimal places is incorrect for the specified market." — the Hungarian
     *   market prices in whole HUF, so the 2 decimals the other markets expect are invalid.
     * - "The price in HUF must be divisible by 5 HUF (acceptable endings: 0 or 5)." — the
     *   Hungarian market also only accepts amounts on a 5 HUF step.
     *
     * The step is applied upwards so that a converted price is never rounded below the price
     * the customer set.
     */
    public function formatAllegroPrice(float|int|string $price, ?string $marketplaceId): string
    {
        $marketplace = $this->getAllegroMarketplace($marketplaceId);

        $price = (float) $price;

        if ($marketplace['price_step']) {
            $steps = ceil(round($price / $marketplace['price_step'], 6));
            $price = $steps * $marketplace['price_step'];
        }

        return number_format($price, $marketplace['price_decimals'], '.', '');
    }
}
