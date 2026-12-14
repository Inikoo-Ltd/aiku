<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 07 Jun 2023 01:32:24 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Enums\Web\Webpage;

use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\WebBlockType\WebBlockTemplateEnum;
use App\Enums\EnumHelperTrait;
use Illuminate\Support\Arr;

enum WebpageSubTypeEnum: string
{
    use EnumHelperTrait;

    case STOREFRONT = 'storefront';
    case CATALOGUE = 'catalogue';
    case PRODUCTS = 'products';
    case PRODUCT = 'product';
    case FAMILY = 'family';
    case DEPARTMENT = 'department';
    case SUB_DEPARTMENT = 'sub_department';
    case COLLECTION = 'collection';
    case LANDING_PAGE = 'landing_page';
    case CONTENT = 'content';
    case ABOUT_US = 'about-us';
    case CONTACT = 'contact';
    case RETURNS = 'returns';
    case SHIPPING = 'shipping';
    case SHOWROOM = 'showroom';
    case TERMS_AND_CONDITIONS = 'terms-and-conditions';
    case PRIVACY = 'privacy';
    case COOKIES_POLICY = 'cookies-policy';
    case BASKET = 'basket';
    case CHECKOUT = 'checkout';
    case LOGIN = 'login';
    case REGISTER = 'register';
    case CALL_BACK = 'call_back';
    case APPOINTMENT = 'appointment';
    case PRICING = 'pricing';
    case ARTICLE = 'article';
    case MAILSHOT = 'mailshot';
    case ADS_TESTING = 'ads_testing';

    /** System Sub Type */
    case LOGIN_PAGE = "login_page";
    case REGISTER_PAGE = "register_page";
    case REGISTER_DASHBOARD_PAGE = "register_dashboard_page";
    case FORGOT_PASSWORD_PAGE = "forgot_password_page";
    case BLOG_DASHBOARD_PAGE = "blog_dashboard_page";
    case NEW_IN_PAGE = "new_in_page";

    /** Legacy catch all still stored on existing webpages, resolved by resolveBlogCategory. */
    case BLOG = 'blog';
    case NEWSLETTERS    = 'newsletters';
    case PRODUCT_GUIDES = 'product_guides';
    case BUSINESS_TIPS  = 'business_tips';
    case INTEGRATIONS_GUIDES = 'integrations_guides';
    case DROPSHIPPING_GUIDES = 'dropshipping_guides';
    case VIDEOS = 'videos';

    /**
     * System pages that back a website column, keyed by sub type.
     * A page with template_web_blocks gets the families and product list blocks the website uses on its
     * catalogue pages, so it looks like them and follows the website templates. A page whose url another
     * webpage has is created at url_when_taken, see RepairCreateSystemPages. shop_types limits the
     * websites that get the page.
     *
     * @return array<string, array{web_block: string|null, website_field: string, url: string, title: string, replaces_web_blocks?: array<int, string>, template_web_blocks?: array<int, WebBlockTemplateEnum>, url_when_taken?: string, shop_types?: array<int, ShopTypeEnum>}>
     */
    public static function systemPages(): array
    {
        return [
            self::LOGIN_PAGE->value           => ['web_block' => 'login', 'website_field' => 'login_page_id', 'url' => 'login', 'title' => 'Login'],
            self::REGISTER_PAGE->value        => ['web_block' => 'register', 'website_field' => 'register_page_id', 'url' => 'register', 'title' => 'Register'],
            self::REGISTER_DASHBOARD_PAGE->value => ['web_block' => 'register-dashboard-2', 'website_field' => 'register_dashboard_page_id', 'url' => 'register-dashboard', 'title' => 'Register Dashboard', 'replaces_web_blocks' => ['register-dashboard']],
            self::FORGOT_PASSWORD_PAGE->value => ['web_block' => 'forgot-password', 'website_field' => 'forgot_password_page_id', 'url' => 'forgot-password', 'title' => 'Forgot Password'],
            self::BLOG_DASHBOARD_PAGE->value  => ['web_block' => 'blog-categories', 'website_field' => 'blog_dashboard_page_id', 'url' => 'blog', 'title' => 'Our Blog'],
            self::NEW_IN_PAGE->value          => [
                'web_block'           => null,
                'template_web_blocks' => [WebBlockTemplateEnum::FAMILIES, WebBlockTemplateEnum::LIST_PRODUCTS],
                'website_field'       => 'new_in_page_id',
                'url'                 => 'new',
                'title'               => 'New In',
                'url_when_taken'      => 'new-in',
                'shop_types'          => [ShopTypeEnum::B2B, ShopTypeEnum::B2C, ShopTypeEnum::DROPSHIPPING],
            ],
        ];
    }

    public static function labels(): array
    {
        return [
            'storefront'            => __('Storefront'),
            'appointment'           => __('Appointment'),
            'login'                 => __('Login'),
            'register'              => __('Register'),
            'mailshot'              => __('Mailshot'),
            'article'               => __('Article'),
            'content'               => __('Content'),
            'ads_testing'           => __('Ads Testing'),

            'blog'                  => __('Blog'),
            'newsletters'           => __('Newsletters'),
            'product_guides'        => __('Product Guides'),
            'business_tips'         => __('Business Tips'),
            'integrations_guides'   => __('Integrations Guides'),
            'dropshipping_guides'   => __('Dropshipping Guides'),
            'videos'                => __('Videos'),

            'login_page'            => __('Login'),
            'register_page'         => __('Register'),
            'register_dashboard_page' => __('Register Dashboard'),
            'forgot_password_page'  => __('Forgot Password'),
            'blog_dashboard_page'   => __('Blog Dashboard'),
            'new_in_page'           => __('New In'),
        ];
    }

    /**
     * Sub types a content webpage can be created as by hand, every other sub type being decided by
     * the catalogue entry or the system page it backs.
     *
     * @return array<int, self>
     */
    public static function contentSubTypes(): array
    {
        return [
            self::CONTENT,
            self::ADS_TESTING,
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function contentSubTypesWithLabel(): array
    {
        $labels = self::labels();

        return array_map(
            fn (self $subType): array => [
                'value' => $subType->value,
                'label' => Arr::get($labels, $subType->value, $subType->value),
            ],
            self::contentSubTypes()
        );
    }

    /**
     * Sub types never offered to search engines. A page that only exists to try an advert out is
     * kept out of the index, its links unfollowed and its url out of the sitemap, and that is not a
     * per page choice: the webpage settings do not offer the toggles and nothing can turn it back
     * on, so an advert can never compete with the catalogue in search results.
     */
    public function isHiddenFromSearchEngines(): bool
    {
        return $this === self::ADS_TESTING;
    }

    /**
     * @return array{index_page: bool, follow_link: bool}
     */
    public function searchEngineVisibility(): array
    {
        $isVisible = !$this->isHiddenFromSearchEngines();

        return [
            'index_page'  => $isVisible,
            'follow_link' => $isVisible,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function hiddenFromSearchEnginesValues(): array
    {
        $subTypes = array_filter(
            self::cases(),
            fn (self $subType): bool => $subType->isHiddenFromSearchEngines()
        );

        return array_map(fn (self $subType): string => $subType->value, array_values($subTypes));
    }

    public static function fromValue(self|string|null $subType): ?self
    {
        if ($subType instanceof self || $subType === null) {
            return $subType;
        }

        return self::tryFrom($subType);
    }

    /**
     * Blog categories offered by a shop type. A dropshipping shop writes about a different set of
     * subjects than a shop selling its own catalogue, so each type is given its own categories.
     *
     * @return array<int, self>
     */
    public static function blogCategories(?ShopTypeEnum $shopType = null): array
    {
        if ($shopType === ShopTypeEnum::DROPSHIPPING) {
            return [
                self::INTEGRATIONS_GUIDES,
                self::DROPSHIPPING_GUIDES,
                self::PRODUCT_GUIDES,
                self::VIDEOS,
            ];
        }

        return [
            self::NEWSLETTERS,
            self::PRODUCT_GUIDES,
            self::BUSINESS_TIPS,
            self::VIDEOS,
        ];
    }

    /**
     * Blog categories of every shop type, used to read sub types already stored on webpages, which
     * keep their category when the shop they belong to is not at hand.
     *
     * @return array<int, self>
     */
    public static function allBlogCategories(): array
    {
        $categories = self::blogCategories();

        foreach (ShopTypeEnum::cases() as $shopType) {
            foreach (self::blogCategories($shopType) as $category) {
                if (!in_array($category, $categories, true)) {
                    $categories[] = $category;
                }
            }
        }

        return $categories;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function blogCategoriesWithLabel(?ShopTypeEnum $shopType = null): array
    {
        $labels = self::labels();

        return array_map(
            fn (self $category): array => [
                'value' => $category->value,
                'label' => Arr::get($labels, $category->value, $category->value),
            ],
            self::blogCategories($shopType)
        );
    }

    /**
     * Iris path of the dashboard listing each blog category.
     *
     * @return array<string, string>
     */
    public static function blogCategoryUrls(): array
    {
        return [
            self::NEWSLETTERS->value    => '/david-aw-news',
            self::PRODUCT_GUIDES->value => '/product-guides',
            self::BUSINESS_TIPS->value  => '/business-tips',
            self::INTEGRATIONS_GUIDES->value => '/integrations-guides',
            self::DROPSHIPPING_GUIDES->value => '/dropshipping-guides',
            self::VIDEOS->value         => '/videos',
        ];
    }

    public function blogCategoryUrl(): ?string
    {
        return self::blogCategoryUrls()[$this->value] ?? null;
    }

    /**
     * Path in front of a blog's own url in its canonical url, ending with a slash, e.g. "product-guides/".
     */
    public static function blogUrlPrefix(?self $blogCategory): string
    {
        return ($blogCategory ? str_replace('_', '-', $blogCategory->value) : 'blog').'/';
    }

    /**
     * Sub types no longer backed by an enum case but still stored on existing webpages,
     * mapped to the blog category they are read as.
     *
     * @return array<string, self>
     */
    public static function legacyBlogCategoryAliases(): array
    {
        return [
            'blog'               => self::PRODUCT_GUIDES,
            'insight'            => self::BUSINESS_TIPS,
            'tips'               => self::BUSINESS_TIPS,
            'davids_travel_blog' => self::NEWSLETTERS,
            'david_aw_news'      => self::NEWSLETTERS,
        ];
    }

    /**
     * Legacy sub types that were used as a catch all and therefore do not identify a blog
     * category on their own; they are read as the alias they are mapped to. A dropshipping shop
     * offers a single guide category the catch all can belong to, so there it decides a category
     * like any other sub type and can be persisted as one.
     *
     * @return array<int, string>
     */
    public static function ambiguousBlogSubTypes(?ShopTypeEnum $shopType = null): array
    {
        if ($shopType === ShopTypeEnum::DROPSHIPPING) {
            return [];
        }

        return ['blog'];
    }

    /**
     * Resolves the blog category of a webpage. A catch all sub type does not identify a category on
     * its own and is read as its alias, unless $withAmbiguousFallback is disabled, which callers
     * persisting the result use to leave undecidable webpages alone. Which sub types are undecidable
     * depends on the shop type, so a shop offering a single home for the catch all decides it here.
     */
    public static function resolveBlogCategory(?string $subType, bool $withAmbiguousFallback = true, ?ShopTypeEnum $shopType = null): ?self
    {
        if ($subType === null) {
            return null;
        }

        $aliases = self::legacyBlogCategoryAliases();

        if (in_array($subType, self::ambiguousBlogSubTypes($shopType), true)) {
            return $withAmbiguousFallback ? ($aliases[$subType] ?? null) : null;
        }

        $category = self::tryFrom($subType);

        if ($category && in_array($category, self::allBlogCategories(), true)) {
            return $category;
        }

        return $aliases[$subType] ?? null;
    }

    /**
     * SQL expression resolving the blog category of a webpage row, applying the same rules as
     * resolveBlogCategory so queries and counts read the legacy sub types the same way.
     */
    public static function blogCategorySqlExpression(string $table = 'webpages'): string
    {
        $quote = fn (string $value): string => "'".str_replace("'", "''", $value)."'";
        $list  = fn (array $values): string => implode(', ', array_map($quote, $values));

        $ambiguous = self::ambiguousBlogSubTypes();
        $aliases   = self::legacyBlogCategoryAliases();
        $branches  = [];

        foreach (self::allBlogCategories() as $category) {
            $storedValues = [$category->value];

            foreach ($aliases as $legacyValue => $aliasedCategory) {
                if ($aliasedCategory === $category && !in_array($legacyValue, $ambiguous, true)) {
                    $storedValues[] = $legacyValue;
                }
            }

            $branches[] = "WHEN $table.sub_type IN ({$list($storedValues)}) THEN {$quote($category->value)}";
        }

        foreach ($ambiguous as $legacyValue) {
            if (isset($aliases[$legacyValue])) {
                $branches[] = "WHEN $table.sub_type = {$quote($legacyValue)} THEN {$quote($aliases[$legacyValue]->value)}";
            }
        }

        return 'CASE '.implode(' ', $branches).' END';
    }

    /**
     * @return array<int, string>
     */
    public static function blogCategoryValues(?ShopTypeEnum $shopType = null): array
    {
        return array_map(fn (self $subType) => $subType->value, self::blogCategories($shopType));
    }

    /**
     * @return array<int, string>
     */
    public static function allBlogCategoryValues(): array
    {
        return array_map(fn (self $subType) => $subType->value, self::allBlogCategories());
    }

    public static function catalogueLabels(): array
    {
        return [
            self::PRODUCT->value           => 'Product',
            self::FAMILY->value            => 'Family',
            self::DEPARTMENT->value        => 'Department',
            self::SUB_DEPARTMENT->value    => 'Sub Department',
            self::COLLECTION->value        => 'Collection',
        ];
    }

    public static function catalogueCount(): array
    {
        return [
            self::PRODUCT->value           => null,
            self::FAMILY->value            => null,
            self::DEPARTMENT->value        => null,
            self::SUB_DEPARTMENT->value    => null,
            self::COLLECTION->value        => null,
        ];
    }
}
