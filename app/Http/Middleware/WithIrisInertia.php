<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 05 May 2025 13:32:34 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Http\Middleware;

use App\Actions\Helpers\Images\GetPictureSources;
use App\Actions\Web\WebBlock\Concerns\WithIrisImageVariants;
use App\Http\Resources\Helpers\LanguageResource;
use App\Helpers\WebsiteTexts;
use App\Http\Resources\Web\WebsiteIrisResource;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Language;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Throwable;

trait WithIrisInertia
{
    use WithIrisImageVariants;

    public const int HEADER_LOGO_SIZE = 160;

    public const int MOBILE_HEADER_LOGO_HEIGHT = 50;

    public const int MOBILE_HEADER_LOGO_MIN_HEIGHT = 30;

    public const int MOBILE_HEADER_LOGO_MAX_HEIGHT = 120;

    /**
     * Header logos are stored as unresized originals in published_layout;
     * rebuild the desktop source capped at HEADER_LOGO_SIZE and the mobile one at its display height
     * (2x variant added by GetPictureSources).
     */
    protected function resizeHeaderLogo(array $header): array
    {
        $mobileLogoHeight = (int) Arr::get($header, 'header.data.fieldValue.mobile.logo.height') ?: self::MOBILE_HEADER_LOGO_HEIGHT;
        $mobileLogoHeight = min(self::MOBILE_HEADER_LOGO_MAX_HEIGHT, max(self::MOBILE_HEADER_LOGO_MIN_HEIGHT, $mobileLogoHeight));

        $desktopSource = Arr::get($header, 'header.data.fieldValue.logo.image.source');
        if (!is_array(Arr::get($header, 'header.data.fieldValue.mobile.logo.image.source')) && is_array($desktopSource)) {
            data_set($header, 'header.data.fieldValue.mobile.logo.image.source', $desktopSource);
        }

        $header = $this->resizeLogoAt($header, 'header.data.fieldValue.logo.image.source', self::HEADER_LOGO_SIZE, self::HEADER_LOGO_SIZE);

        return $this->resizeLogoAt($header, 'header.data.fieldValue.mobile.logo.image.source', 0, $mobileLogoHeight);
    }

    protected function resizeLogoAt(array $header, string $path, int $width, int $height): array
    {
        $source = Arr::get($header, $path);
        if (!is_array($source)) {
            return $header;
        }

        $media = $this->findMediaFromImgProxyUrl(Arr::get($source, 'original'));
        if ($media) {
            data_set($header, $path, GetPictureSources::run($media->getImage()->resize($width, $height)));
        }

        return $header;
    }
    public function getIrisData(Website $website, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        $cacheKey = "irisData:website:$website->id:locale:".$locale;
        $ttl      = config('iris.cache.iris_website_data_ttl');

        $compute = function () use ($website, $locale) {
            $shop = $website->shop;

            $headerLayout   = Arr::get($website->published_layout, 'header');
            $isHeaderActive = Arr::get($headerLayout, 'status');
            $menuLayout     = Arr::get($website->published_layout, 'menu');
            $isMenuActive   = Arr::get($menuLayout, 'status');

            $migrationRedirect = null;
            if ($website->is_migrating) {
                $migrationRedirect = [
                    'need_changes_url' => [
                        'https://'.$website->domain,
                        'http://'.$website->domain,
                        'https://www.'.$website->domain.'/',
                    ],
                    'to_url'           => 'https://v2.'.$website->domain
                ];
            }


            $currentLanguage = Language::where('code', $locale)->first();

            return [
                'header'               => $isHeaderActive == 'active'
                    ? $this->resizeHeaderLogo(WebsiteTexts::forVisitor($website->id, Arr::get($website->published_layout, 'header', [])))
                    : [],
                'menu'                 => $isMenuActive == 'active' ? WebsiteTexts::forVisitor($website->id, Arr::get($website->published_layout, 'menu')) : [],
                'shop'                 => [
                    'type'                  => $shop->type->value,
                    'id'                    => $shop->id,
                    'slug'                  => $shop->slug,
                    'name'                  => $shop->name,
                    'number_brands'         => $shop->stats->number_brands,
                    'number_current_brands' => $shop->stats->number_current_brands,
                    'number_tags'           => $shop->stats->number_brands,
                    'number_current_tags'   => $shop->stats->number_current_tags,
                    'location'              => is_string($shop->location) ? json_decode($shop->location, true) : $shop->location,
                ],
                "website"              => WebsiteIrisResource::make($website)->getArray(),
                'theme'                => Arr::get($website->published_layout, 'theme'),
                'is_have_gtm'          => (bool)Arr::get($website->settings, 'google_tag_id'),
                'currency'             => [
                    'code'   => $shop->currency->code,
                    'symbol' => $shop->currency->symbol,
                    'name'   => $shop->currency->name,
                ],
                'show_price' => (bool) Arr::get($website->settings, 'webpage.show_price', false),
                'search_keep_exploring' => (bool) Arr::get($website->settings, 'search_keep_exploring', false),
                'product_variant_setting' => Arr::only(Arr::get($website->published_layout, 'product.data.fieldValue.setting') ?? [], ['variant_display', 'variant_sizes_table', 'variant_price_ladder']),
                'sound_player_style'   => Arr::get($website->settings, 'sound_player_style', 'rainbow'),
                'locale'               => $locale,
                'website_i18n'         => [
                    'current_language' => LanguageResource::make($currentLanguage)->getArray(),
                    'shop_language'    => LanguageResource::make($shop->language)->getArray(),
                    'enabled_languages' => $this->enabledLanguages($shop),
                ],
                'migration_redirect'   => $migrationRedirect
            ];
        };

        try {
            $irisData = Cache::remember($cacheKey, $ttl, $compute);
        } catch (Throwable) {
            $irisData = $compute();
        }

        return $irisData;
    }

    /**
     * @return array<int, array{id: int, code: string, name: string, native_name: ?string}>
     */
    private function enabledLanguages(Shop $shop): array
    {
        $languageIds = $shop->enabledLanguageIds();
        if (count($languageIds) === 1) {
            return [];
        }

        $offersDocuments = $shop->issuesDocumentsInCustomerLanguage();

        return Language::whereIn('id', $languageIds)->orderBy('name')->get()
            ->map(fn (Language $language) => [
                'id'              => $language->id,
                'code'            => $language->code,
                'name'            => $language->name,
                'native_name'     => $language->native_name,
                'documents_offer' => $offersDocuments ? $this->documentsOffer($language) : null,
            ])->all();
    }

    /**
     * What the language switch asks a signed-in customer about their invoices (INI-581), in the language they just chose.
     *
     * @return array{title: string, body: string, checkbox: string, hint: string, continue: string, back: string, error: string}
     */
    private function documentsOffer(Language $language): array
    {
        $code = $language->code;

        return [
            'title'    => __('Invoices and documents', [], $code),
            'body'     => __('Your invoices and documents stay in their current language unless you choose otherwise.', [], $code),
            'checkbox' => __('Also issue my invoices and documents in :language', ['language' => $language->native_name ?: $language->name], $code),
            'hint'     => __('You can change this any time in your profile.', [], $code),
            'continue' => __('Save changes', [], $code),
            'back'     => __('Back', [], $code),
            'error'    => __('Your invoices language could not be changed. Try again, or change it later in your profile.', [], $code),
        ];
    }
}
