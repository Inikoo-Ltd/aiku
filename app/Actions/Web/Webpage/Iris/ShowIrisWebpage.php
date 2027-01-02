<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 14 May 2025 14:48:48 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage\Iris;

use App\Actions\Web\WebBlock\Iris\GetIrisAutoBanner;
use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteHomepageBannerState;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Actions\Web\WebpageAbTest\GetRunningWebpageAbTest;
use App\Actions\Web\WebpageAbTest\ResolveWebpageAbTestVariant;
use App\Helpers\WebsiteLanguage;
use App\Helpers\WebsiteTexts;
use App\Actions\Web\WebsiteNotFoundPath\RecordWebsiteNotFoundHit;
use App\Actions\Helpers\Images\ShortenWebsiteImageUrls;
use App\Actions\Web\RefreshGrpAssetUrls;
use App\Actions\Web\Webpage\GetWebpageHreflangAlternates;
use App\Actions\Web\Webpage\Traits\WithIrisBlogBreadcrumbs;
use App\Actions\Web\Webpage\WithIrisGetWebpageWebBlocks;
use App\Actions\Web\Webpage\WithWebpageSeoData;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use App\Http\Middleware\HideRetailPricesFromIrisVisitors;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowIrisWebpage
{
    use AsAction;
    use WithIrisGetWebpageWebBlocks;
    use WithIrisBlogBreadcrumbs;
    use WithWebpageSeoData;


    public function getCanonicalUrl($webpageID): ?string
    {
        $webpageData = DB::table('webpages')->select('canonical_url')->where('id', $webpageID)->first();

        return $webpageData?->canonical_url;
    }

    /**
     * The shop's own language keeps the key it always had; any other language the visitor chose gets its own copy.
     */
    public static function webpageCacheKey(Website $website, int $webpageId, bool $loggedIn, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return config('iris.cache.webpage.prefix').'_'.$website->id.'_'.($loggedIn ? 'in' : 'out').'_'.$webpageId
            .($locale === $website->shop->language->code ? '' : '_'.$locale);
    }

    public static function abVariantCacheKeySuffix(?array $abVariant): string
    {
        if (!$abVariant || $abVariant['is_control'] || !$abVariant['source_webpage_id']) {
            return '';
        }

        return '_ab'.$abVariant['test_id'].$abVariant['code'];
    }

    public static function forgetWebpageCache(Webpage $webpage): void
    {
        $runningTest = GetRunningWebpageAbTest::run($webpage->id);

        foreach ($webpage->shop->websiteLanguageCodes() as $locale) {
            foreach ([true, false] as $loggedIn) {
                $key = self::webpageCacheKey($webpage->website, $webpage->id, $loggedIn, $locale);
                Cache::forget($key);

                foreach (array_keys($runningTest['variants'] ?? []) as $code) {
                    Cache::forget($key.'_ab'.$runningTest['id'].$code);
                }
            }
        }
    }

    /**
     * Page render data averages 345KB and reaches 20MB, and 80k of them are live at once, so it is
     * stored deflated. An array is an entry written before this was introduced.
     */
    public function rememberCompressed(string $key, \Closure $build): array
    {
        $cached = cache()->get($key);

        if (is_array($cached)) {
            return $cached;
        }

        if (is_string($cached)) {
            $webpageData = @unserialize((string) @gzuncompress($cached));
            if (is_array($webpageData)) {
                return $webpageData;
            }
        }

        $webpageData = $build();
        cache()->put($key, gzcompress(serialize($webpageData)), config('iris.cache.webpage.ttl'));

        return $webpageData;
    }

    public function getWebpageData($webpageID, array $parentPaths, bool $loggedIn, ?int $abSourceWebpageId = null): array
    {
        $webpage = Webpage::find($webpageID);
        if (!$webpage) {
            return [
                'status' => 'not_found',
            ];
        }

        $layoutWebpage = $abSourceWebpageId ? (Webpage::find($abSourceWebpageId) ?? $webpage) : $webpage;

        $webBlocks = HideRetailPricesFromIrisVisitors::resolved($this->getIrisWebBlocks(
            webpage: $webpage,
            webBlocks: WebsiteTexts::forVisitor($webpage->website_id, Arr::get($layoutWebpage->published_layout, 'web_blocks', [])),
            isLoggedIn: $loggedIn
        ));

        $webBlocksForVisitors = HideRetailPricesFromIrisVisitors::withoutHiddenKeys($webBlocks);
        $isDifferentWhenLoggedIn = $webpage->is_different_when_logged_in || $webBlocksForVisitors !== $webBlocks || $this->showsFeaturedLines($layoutWebpage, $webpage);

        if (!$loggedIn) {
            $webBlocks = $webBlocksForVisitors;
        }


        $webpageImg = $this->getWebpageShareImageSources($webpage);
        $visibility = $webpage->searchEngineVisibility();

        $title = $this->getWebpageSeoTitle($webpage);
        $baseWebpageData = [
            'breadcrumbs'                 => $this->getIrisBreadcrumbs(
                webpage: $webpage,
                parentPaths: $parentPaths
            ),
            'navigation'                  => $this->getIrisProductNavigation($webpage),
            'webpage_data'                => [
                'seo_data'      => $webpage->seo_data,
                'seo_image_alt' => $this->getWebpageShareImageAlt($webpage),
                'title'         => $title,
                'description'   => WebsiteLanguage::webpageText($webpage, 'description'),
                'canonical_url' => $webpage->canonical_url,
                'hreflang'      => GetWebpageHreflangAlternates::run($webpage),
                'type'          => $webpage->type,
                'sub_type'      => $webpage->sub_type,  // 'sub_department', 'department', 'product', 'category'
                'model_type'    => $webpage->model_type,  // Product, ProductCategory, etc
                'model_slug'   => $webpage->model?->slug,
                'product_page'  => $webpage->model instanceof Product
                    ? ['department' => [
                        'name'          => $webpage->model->department ? WebsiteLanguage::text($webpage->model->department, 'name') : null,
                        'webpage_title' => $webpage->model->department?->webpage ? WebsiteLanguage::webpageText($webpage->model->department->webpage, 'title') : null,
                    ]]
                    : null,
            ],
            'webpage_img'                       => $webpageImg,
            'index_page'                        => $visibility['index_page'],
            'follow_link'                       => $visibility['follow_link'],
            'webpage_slug'                      => $webpage->slug,
            'webpage_id'                        => $webpage->id,
            'allow_review_reaction'             => Arr::get($webpage->shop->settings, 'reviews.allow_reactions', true),
            'allow_review_reply_reaction'       => Arr::get($webpage->shop->settings, 'reviews.allow_reactions', true),
            'minimum_reviews_to_show'           => Arr::get($webpage->shop->settings, 'reviews.minimum_reviews_to_show', 0),
            'webpage_reviews_count'             => $this->getApprovedReviewsCount($webpage),
            'show_staff_who_reply'              => Arr::get($webpage->shop->settings, 'reviews.show_staff_who_reply', false),
            'is_different_when_logged_in'       => $isDifferentWhenLoggedIn,
        ];

        return array_merge($baseWebpageData, [
            'status'     => 'ok',
            'webpage_id' => $webpageID,
            'web_blocks' => RefreshGrpAssetUrls::run($webBlocks),
        ]);
    }


    /**
     * Featured lines are chosen per homepage audience, so a page that shows them differs when logged in.
     */
    private function showsFeaturedLines(Webpage $layoutWebpage, Webpage $webpage): bool
    {
        if (collect(Arr::get($layoutWebpage->published_layout, 'web_blocks', []))->contains('type', GetIrisAutoBanner::TYPE)) {
            return true;
        }

        return $webpage->id === $webpage->website->storefront_id
            && collect(WebsiteFeaturedLineAudienceEnum::cases())->contains(fn ($audience) => GetWebsiteHomepageBannerState::isAutomatic($webpage->website, $audience));
    }

    private function getApprovedReviewsCount(Webpage $webpage): ?int
    {
        $model = $webpage->model ?? $webpage->shop;

        if ($model instanceof Product || $model instanceof ProductCategory) {
            return (int) $model->reviewStats?->number_reviews_approved;
        }

        return null;
    }

    public function handle(?string $path, array $parentPaths, ActionRequest $request): string|array
    {
        if ($path == 'robots.txt') {
            return 'robots';
        } elseif (in_array($path, ['login.sys', 'register.sys', 'index.php', 'asset_label.php', 'home.sys', 'login', 'register', 'register-dashboard', 'forgot-password'])) {
            return $path;
        }


        $loggedStatusFromHeader = $request->header('X-Logged-Status');
        if ($loggedStatusFromHeader !== null) {
            $loggedIn = $loggedStatusFromHeader === 'In';
        } else {
            $loggedIn = auth()->check();
        }

        if (config('iris.cache.webpage_path.ttl') == 0) {
            $webpageID = $this->getWebpageID($request->input('website'), $path);
        } else {
            $key       = config('iris.cache.webpage_path.prefix').'_'.$request->input('website')->id.'_'.$path;
            $webpageID = cache()->remember($key, config('iris.cache.webpage_path.ttl'), function () use ($request, $path) {
                return $this->getWebpageID($request->input('website'), $path);
            });
        }


        if ($webpageID === null) {
            RecordWebsiteNotFoundHit::dispatch(
                $request->input('website')->id,
                mb_scrub('/'.$request->path(), 'UTF-8'),
                mb_scrub((string) $request->header('referer'), 'UTF-8') ?: null,
                mb_scrub((string) $request->userAgent(), 'UTF-8')
            );

            abort(404, 'Not found');
        }


        if (config('iris.cache.webpage.ttl') == 0) {
            $canonicalUrl = $this->getCanonicalUrl($webpageID);
        } else {
            $key = config('iris.cache.webpage.prefix').'_'.$request->input('website')->id.'_canonicals_'.$webpageID;

            $canonicalUrl = cache()->remember($key, config('iris.cache.webpage.ttl'), function () use ($webpageID) {
                return $this->getCanonicalUrl($webpageID);
            });
        }


        if (!empty($canonicalUrl)) {
            $currentUrl      = rtrim($request->url(), '/');
            $normalizedCanon = rtrim($this->getEnvironmentUrl($canonicalUrl), '/');

            if ($normalizedCanon !== $currentUrl) {
                $request->attributes->set('iris_redirect_webpage_id', $webpageID);

                return $normalizedCanon;
            }
        }

        // Products sold to named customers only never appear on the public site. Their customers
        // reach them through retina, which is never cached, so the answer here is the same for
        // everyone and this 404 is safe to cache.
        if ($this->getExclusiveProduct($webpageID)) {
            abort(404, 'Not found');
        }

        $abVariant         = $loggedIn ? null : ResolveWebpageAbTestVariant::run($webpageID, $request);
        $abSourceWebpageId = $abVariant['source_webpage_id'] ?? null;

        if (config('iris.cache.webpage.ttl') == 0) {
            $webpageData = $this->withShortImageUrls($this->getWebpageData($webpageID, $parentPaths, $loggedIn, $abSourceWebpageId), $request->input('website'));
        } else {
            $key         = self::webpageCacheKey($request->input('website'), $webpageID, $loggedIn).self::abVariantCacheKeySuffix($abVariant);
            $webpageData = $this->rememberCompressed($key, fn () => $this->withShortImageUrls($this->getWebpageData($webpageID, $parentPaths, $loggedIn, $abSourceWebpageId), $request->input('website')));
        }

        if (Arr::get($webpageData, 'status') != 'ok') {
            abort(404, 'Not found');
        }

        if ($abVariant) {
            $webpageData['ab_test'] = [
                'id'      => $abVariant['test_id'],
                'variant' => $abVariant['code'],
            ];
        }

        return $webpageData;
    }

    /**
     * The product behind this webpage when it is sold to named customers only, otherwise null.
     */
    public function getExclusiveProduct(int $webpageID): ?Product
    {
        $webpage = DB::table('webpages')->where('id', $webpageID)->select('model_type', 'model_id')->first();

        if (!$webpage || $webpage->model_type != 'Product' || !$webpage->model_id) {
            return null;
        }

        $product = Product::find($webpage->model_id);

        return $product && $product->isExclusive() ? $product : null;
    }


    /**
     * Storefront pictures offer avif with the original as fallback; the webp variants stored in
     * web_images are for the back office only.
     */
    public function withoutWebpImages(array $data): array
    {
        foreach ($data as $key => $value) {
            if (($key === 'webp' || $key === 'webp_2x') && is_string($value)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->withoutWebpImages($value);
            }
        }

        return $data;
    }

    private function withShortImageUrls(array $webpageData, Website $website): array
    {
        return ShortenWebsiteImageUrls::run($this->withoutWebpImages($webpageData), $website, $this->getEnvironmentUrl($website->storefront()->first(['id', 'shop_id', 'canonical_url'])?->getCanonicalUrl() ?? $website->getUrl()));
    }

    public function getEnvironmentUrl($url)
    {
        $environment = app()->environment();
        if ($environment == 'production') {
            return $url;
        }
        if ($environment === 'local') {
            $website  = request()->website ?? null;
            $shopType = $website?->shop?->type ?? null;

            $localDomain = match ($shopType) {
                ShopTypeEnum::FULFILMENT => 'fulfilment.test',
                ShopTypeEnum::DROPSHIPPING => 'ds.test',
                default => 'ecom.test',
            };

            return replaceUrlSubdomain(replaceUrlDomain($url, $localDomain), '');
        }
        if ($environment == 'staging') {
            return replaceUrlSubdomain($url, 'canary');
        }

        return $url;
    }

    public function asController(ActionRequest $request, ?string $path = null): string|array
    {
        return $this->handle($path, [], $request);
    }

    public function deep1(ActionRequest $request, string $parentPath1, ?string $path = null): string|array
    {
        return $this->handle($path, [$parentPath1], $request);
    }

    public function deep2(ActionRequest $request, string $parentPath1, string $parentPath2, ?string $path = null): string|array
    {
        return $this->handle($path, [$parentPath1, $parentPath2], $request);
    }

    public function deep3(ActionRequest $request, string $parentPath1, string $parentPath2, string $parentPath3, ?string $path = null): string|array
    {
        return $this->handle($path, [$parentPath1, $parentPath2, $parentPath3], $request);
    }

    public function deep4(ActionRequest $request, string $parentPath1, string $parentPath2, string $parentPath3, string $parentPath4, ?string $path = null): string|array
    {
        return $this->handle($path, [$parentPath1, $parentPath2, $parentPath3, $parentPath4], $request);
    }


    public function htmlResponse($webpageData): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse|\Symfony\Component\HttpFoundation\Response|string
    {
        if (is_string($webpageData)) {

            // Depends on the visitor, so it must never reach Varnish or the browser cache.
            if (in_array($webpageData, ['login', 'register', 'register-dashboard', 'forgot-password'])) {
                $redirect = match($webpageData) {
                    'login'             => '/app/login',
                    'register'          => '/app/register',
                    'register-dashboard' => '/app/register',
                    'forgot-password'   => '/app/reset-password-send',
                    default             => null,
                };

                $normalizedCanon = rtrim($this->getEnvironmentUrl(request()->input('website')->storefront->getCanonicalUrl()), '/') . $redirect;

                return redirect()->to($normalizedCanon)
                    ->withHeaders([
                        'Cache-Control'             => 'private, no-store',
                        'X-Aiku-Cacheable-Redirect' => '0',
                    ]);
            }

            if ($webpageData == 'robots') {
                $robotText = ShowIrisRobotsTxt::make()->getRobotText(request()->website);
                if (!$robotText) {
                    $robotText = 'User-agent: *';
                }

                return response($robotText, 200, [
                    'Content-Type'  => 'text/plain; charset=UTF-8',
                    'Cache-Control' => 'public, max-age=3600',
                ]);
            } elseif (in_array($webpageData, ['login.sys', 'register.sys', 'index.php', 'asset_label.php', 'home.sys'])) {
                $webpageData = match($webpageData) {
                    'login.sys'         => request()->website->getUrl() . '/app/login',
                    'register.sys'      => request()->website->getUrl() . '/app/register',
                    'index.php',
                    'asset_label.php',
                    'home.sys'          =>
                        request()->website->storefront->getCanonicalUrl(),
                };
            }

            $queryParameters = Arr::except(request()->query(), [
                'favicons',
                'website',
                'domain',
                'currency_data',
                'shop_type',
                'locale'
            ]);

            if ($visitorLocale = WebsiteLanguage::translateTo()) {
                $queryParameters['locale'] = $visitorLocale;
            }

            $cacheRedirectInVarnish = '1';
            $queryString     = http_build_query($queryParameters);

            if ($queryString) {
                $webpageData = $webpageData.'?'.$queryString;
                $cacheRedirectInVarnish = '0';
            }

            if (request()->url() == $webpageData) {
                $cacheRedirectInVarnish = '0';
            }


            $redirectResponse = redirect()->to($webpageData, 301)
                ->withHeaders([
                    'Cache-Control'             => 'public, s-maxage=300, max-age=0',
                    'X-Aiku-Cacheable-Redirect' => $cacheRedirectInVarnish,
                ]);

            $redirectResponse->header('X-AIKU-WEBSITE', (string)request()->website->id);

            $redirectWebpageID = request()->attributes->get('iris_redirect_webpage_id');
            if ($redirectWebpageID) {
                $redirectResponse->header('X-AIKU-WEBPAGE', (string)$redirectWebpageID);
            }

            return $redirectResponse;
        }

        $browserTitle            = Arr::get($webpageData, 'webpage_data.title', '');
        $isDifferentWhenLoggedIn = Arr::pull($webpageData, 'is_different_when_logged_in');

        $response = Inertia::render(
            'IrisWebpage',
            $webpageData
        )->withViewData([
            'browserTitle' => $browserTitle,
        ])->toResponse(request());

        $response->headers->set('Cache-Control', 'public, s-maxage=300, max-age=0');
        $response->headers->set('X-Aiku-Cacheable-Inertia', '1');
        $response->headers->set('X-Is-Diff', $isDifferentWhenLoggedIn ? 'Y' : 'N');

        $response->header('X-AIKU-WEBSITE', (string)request()->website->id);
        if (isset($webpageData['webpage_id'])) {
            $response->header('X-AIKU-WEBPAGE', (string)$webpageData['webpage_id']);
        }

        return $response;
    }


    public function getWebpageID(Website $website, ?string $path): ?int
    {
        if ($path === null) {
            $webpageID = $website->storefront_id;
        } else {
            $webpage = Webpage::where('website_id', $website->id)
                ->where('url', strtolower($path))
                ->whereNull('deleted_at')
                ->first();

            if ($webpage?->state === WebpageStateEnum::LIVE) {
                $webpageID = $webpage->id;
            } else {
                $webpageID = DB::table('redirects')
                    ->select('to_webpage_id')
                    ->where('from_path', $path)
                    ->where('website_id', $website->id)
                    ->first()?->to_webpage_id;
            }
        }


        return $webpageID;
    }


    public function getPathWebpage(Webpage $webpage, string $parentPath): ?Webpage
    {
        $parentWebpage = $this->getWebpageAtPath($webpage->website, $parentPath);

        return $parentWebpage?->id === $webpage->id ? null : $parentWebpage;
    }

    private function getWebpageAtPath(Website $website, string $path): ?Webpage
    {
        $webpage = Webpage::where('website_id', $website->id)
            ->where('url', strtolower($path))
            ->first();

        if ($webpage?->state === WebpageStateEnum::LIVE) {
            return $webpage;
        }

        $redirectedToWebpageId = DB::table('redirects')
            ->where('from_path', $path)
            ->where('website_id', $website->id)
            ->first(['to_webpage_id'])?->to_webpage_id;

        return $redirectedToWebpageId ? Webpage::find($redirectedToWebpageId) : null;
    }

    public function getIrisBreadcrumbs(Webpage $webpage, array $parentPaths): array
    {
        if ($webpage->type == WebpageTypeEnum::BLOG) {
            return $this->getIrisBlogBreadcrumbs($webpage);
        }

        $breadcrumbs[] = [
            'type'   => 'simple',
            'simple' => [
                'icon' => 'fal fa-home',
                'url'  => '/'
            ]
        ];


        foreach ($parentPaths as $parentPath) {
            /** @var Webpage $parentWebpage */
            $parentWebpage = $this->getPathWebpage($webpage, $parentPath);


            if ($parentWebpage && $parentWebpage->url) {
                $breadcrumbs[] =
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'short_label' => $this->getBreadcrumbShortLabel($parentWebpage),
                            'label'       => $this->getBreadcrumbLabel($parentWebpage),
                            'url'         => $this->getEnvironmentUrl($parentWebpage->canonical_url)
                        ]

                    ];
            }
        }

        if ($webpage->url && $webpage->url != '/') {
            $breadcrumbs[] = [
                'type'   => 'simple',
                'simple' => [
                    'short_label' => $this->getBreadcrumbShortLabel($webpage),
                    'label'       => $this->getBreadcrumbLabel($webpage),
                    'url'         => $this->getEnvironmentUrl($webpage->canonical_url)
                ]

            ];
        }

        if (count($breadcrumbs) == 1) {
            return [];
        }

        return $breadcrumbs;
    }

    private function getIrisBlogBreadcrumbs(Webpage $webpage): array
    {
        $breadcrumbs = $this->getIrisBlogDashboardBreadcrumbs($webpage->getBlogCategory());

        $breadcrumbs[] = [
            'type'   => 'simple',
            'simple' => [
                'short_label' => $this->getBreadcrumbShortLabel($webpage),
                'label'       => $this->getBreadcrumbLabel($webpage),
                'url'         => $this->getEnvironmentUrl($webpage->canonical_url)
            ]
        ];

        return $breadcrumbs;
    }

    public function getIrisProductNavigation(Webpage $webpage): ?array
    {
        if (!$webpage->model instanceof Product) {
            return null;
        }

        /** @var Product $product */
        $product = $webpage->model;
        if (!$product->family_id) {
            return null;
        }

        $siblings = Product::query()
            ->select(['products.id', 'products.name', 'products.name_i8n'])
            ->where('products.family_id', $product->family_id)
            ->where(function ($query) {
                $query->whereNull('products.variant_id')
                    ->orWhere('products.is_variant_leader', true);
            })
            ->where(function ($query) {
                $query->where('products.is_for_sale', true)
                    ->orWhere('products.is_variant_leader', true);
            })
            ->whereHas('webpage', function ($query) use ($webpage) {
                $query->where('state', WebpageStateEnum::LIVE)
                    ->where('website_id', $webpage->website_id);
            })
            ->with(['webpage' => function ($query) use ($webpage) {
                $query->select(['id', 'model_id', 'model_type', 'state', 'canonical_url'])
                    ->where('state', WebpageStateEnum::LIVE)
                    ->where('website_id', $webpage->website_id);
            }])
            ->orderBy('index_under_family')
            ->orderBy('code')
            ->get();

        $currentIndex = $siblings->search(fn (Product $sibling) => $sibling->id === $product->id);
        if ($currentIndex === false) {
            return null;
        }

        $navigation = [
            'previous' => $this->getProductNavigationItem($siblings, $currentIndex, -1),
            'next'     => $this->getProductNavigationItem($siblings, $currentIndex, 1),
        ];

        if (!$navigation['previous'] && !$navigation['next']) {
            return null;
        }

        return $navigation;
    }

    /**
     * @param EloquentCollection<int, Product> $siblings
     *
     * @return array{label: string, url: string}|null
     */
    private function getProductNavigationItem(EloquentCollection $siblings, int $currentIndex, int $step): ?array
    {
        for ($index = $currentIndex + $step; $index >= 0 && $index < $siblings->count(); $index += $step) {
            $sibling = $siblings->get($index);

            if (!$sibling instanceof Product) {
                continue;
            }

            $siblingWebpage = $sibling->webpage;

            if (!$siblingWebpage || $siblingWebpage->state !== WebpageStateEnum::LIVE || !$siblingWebpage->canonical_url) {
                continue;
            }

            return [
                'label' => WebsiteLanguage::text($sibling, 'name'),
                'url'   => $this->getEnvironmentUrl($siblingWebpage->canonical_url),
            ];
        }

        return null;
    }

    public function getBreadcrumbShortLabel(Webpage $webpage): string
    {
        if ($webpage->model_type == 'Product') {
            /** @var Product $product */
            $product = $webpage->model;
            if ($product) {
                return $product->code;
            }
        } elseif ($webpage->model_type == 'ProductCategory') {
            /** @var ProductCategory $productCategory */
            $productCategory = $webpage->model;
            if ($productCategory) {
                return $productCategory->code;
            }
        }

        $label = $webpage->code;

        return $label ?? '';
    }

    public function getBreadcrumbLabel(Webpage $webpage): string
    {
        if ($webpage->model_type == 'Product') {
            /** @var Product $product */
            $product = $webpage->model;
            if ($product) {
                return $product->code;
            }
        }

        $label = WebsiteLanguage::webpageText($webpage, 'breadcrumb_label');

        if (!$label) {
            $label = WebsiteLanguage::webpageText($webpage, 'title') ?? $webpage->code;
        }

        return $label ?? '';
    }

}
