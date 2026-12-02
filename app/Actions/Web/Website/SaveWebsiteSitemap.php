<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 09-06-2025, Bali, Indonesia
 * GitHub: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Web\Website;

use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\Helpers\Images\ShortenWebsiteImageUrls;
use App\Actions\Web\Webpage\GetWebpageHreflangAlternates;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Models\Helpers\Media;
use App\Models\Web\Website;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapIndex;
use Spatie\Sitemap\Tags\Url;

class SaveWebsiteSitemap implements ShouldBeUnique
{
    use AsAction;

    public int $jobTries = 1;
    public string $jobQueue = 'hydrators-slave';

    public function getJobUniqueId(Website $website): string
    {
        return $website->id;
    }

    public function handle(Website $website, Command|null $command = null): int
    {
        $baseDir   = 'sitemaps';
        $disk      = Storage::disk('local');
        $chunkSize = 100;

        if (!$disk->exists($baseDir)) {
            $disk->makeDirectory($baseDir);
        }

        $groups = [
            "products"        => Sitemap::create(),
            "departments"     => Sitemap::create(),
            "sub_departments" => Sitemap::create(),
            "families"        => Sitemap::create(),
            "contents"        => Sitemap::create(),
            "blogs"           => Sitemap::create(),
            "pages"           => Sitemap::create(),
            "collections"     => Sitemap::create(),
        ];

        $groupsCount = [
            "products"        => 0,
            "departments"     => 0,
            "sub_departments" => 0,
            "families"        => 0,
            "contents"        => 0,
            "blogs"           => 0,
            "pages"           => 0,
            "collections"     => 0,
        ];

        $count   = 0;
        $scheme  = app()->environment('production') ? 'https' : 'http';
        $baseUrl = $scheme.'://www.'.$website->domain;


        $map   = [
            WebpageSubTypeEnum::PRODUCT->value              => "products",
            WebpageSubTypeEnum::PRODUCTS->value             => "products",
            WebpageSubTypeEnum::CATALOGUE->value            => "products",
            WebpageSubTypeEnum::DEPARTMENT->value           => "departments",
            WebpageSubTypeEnum::SUB_DEPARTMENT->value       => "sub_departments",
            WebpageSubTypeEnum::FAMILY->value               => "families",
            WebpageSubTypeEnum::CONTENT->value              => "contents",
            WebpageSubTypeEnum::ABOUT_US->value             => "contents",
            WebpageSubTypeEnum::CONTACT->value              => "contents",
            WebpageSubTypeEnum::RETURNS->value              => "contents",
            WebpageSubTypeEnum::SHIPPING->value             => "contents",
            WebpageSubTypeEnum::SHOWROOM->value             => "contents",
            WebpageSubTypeEnum::TERMS_AND_CONDITIONS->value => "contents",
            WebpageSubTypeEnum::PRIVACY->value              => "contents",
            WebpageSubTypeEnum::COOKIES_POLICY->value       => "contents",
            WebpageSubTypeEnum::PRICING->value              => "contents",
            WebpageSubTypeEnum::ARTICLE->value              => "blogs",
            WebpageSubTypeEnum::COLLECTION->value           => "collections",
            WebpageSubTypeEnum::STOREFRONT->value           => "pages",
            WebpageSubTypeEnum::BASKET->value               => "pages",
            WebpageSubTypeEnum::CHECKOUT->value             => "pages",
            WebpageSubTypeEnum::LOGIN->value                => "pages",
            WebpageSubTypeEnum::REGISTER->value             => "pages",
            WebpageSubTypeEnum::CALL_BACK->value            => "pages",
            WebpageSubTypeEnum::APPOINTMENT->value          => "pages",
        ];

        foreach ($this->getBlogSubTypes() as $blogSubType) {
            $map[$blogSubType] = "blogs";
        }

        $limit = 50000;

        $groupWebsites = GetWebpageHreflangAlternates::make()->groupWebsites($website);
        $storefrontAlternates = $this->storefrontAlternates($website, $groupWebsites);

        DB::connection('aiku_no_sticky')->table('products')
            ->select(['webpages.id', 'webpages.url', 'webpages.sub_type', 'snapshots.published_at', 'webpages.canonical_url', 'webpages.model_type', 'webpages.model_id', 'products.master_product_id as master_id', 'products.image_id', 'products.name', 'products.code'])
            ->leftJoin('webpages', 'products.webpage_id', '=', 'webpages.id')
            ->leftJoin('snapshots', 'webpages.live_snapshot_id', '=', 'snapshots.id')
            ->where('products.is_for_sale', true)
            ->whereNull('products.deleted_at')
            ->where('products.shop_id', $website->shop_id)
            ->whereIn('products.state', [
                ProductStateEnum::ACTIVE->value,
                ProductStateEnum::DISCONTINUING->value
            ])
            ->where('webpages.state', WebpageStateEnum::LIVE->value)
            ->chunkById($chunkSize, function ($webpages) use (&$count, &$groups, &$groupsCount, $limit, $groupWebsites, $website) {
                return $this->processWebpagesChunk(
                    $webpages,
                    $count,
                    $groups,
                    $groupsCount,
                    $limit,
                    'products',
                    alternates: $this->chunkAlternates($webpages, 'products', 'master_product_id', $groupWebsites),
                    imageUrls: $this->chunkImageUrls($webpages, $website)
                );
            }, 'webpages.id', 'id');

        DB::connection('aiku_no_sticky')->table('product_categories')
            ->select(['webpages.id', 'webpages.url', 'webpages.sub_type', DB::raw('GREATEST(snapshots.published_at, product_categories.updated_at) as published_at'), 'webpages.canonical_url', 'webpages.model_type', 'webpages.model_id', 'product_categories.master_product_category_id as master_id'])
            ->leftJoin('webpages', 'product_categories.webpage_id', '=', 'webpages.id')
            ->leftJoin('snapshots', 'webpages.live_snapshot_id', '=', 'snapshots.id')
            ->whereNull('product_categories.deleted_at')
            ->where('product_categories.shop_id', $website->shop_id)
            ->whereIn('product_categories.state', [
                ProductCategoryStateEnum::ACTIVE->value,
                ProductCategoryStateEnum::DISCONTINUING->value
            ])
            ->where('webpages.state', WebpageStateEnum::LIVE->value)
            ->chunkById($chunkSize, function ($webpages) use (&$count, &$groups, &$groupsCount, $map, $limit, $groupWebsites) {
                return $this->processWebpagesChunk(
                    $webpages,
                    $count,
                    $groups,
                    $groupsCount,
                    $limit,
                    null,
                    $map,
                    $this->chunkAlternates($webpages, 'product_categories', 'master_product_category_id', $groupWebsites)
                );
            }, 'webpages.id', 'id');


        DB::connection('aiku_no_sticky')->table('webpages')
            ->select(['webpages.id', 'webpages.url', 'webpages.sub_type', 'snapshots.published_at', 'webpages.canonical_url', 'webpages.model_type', 'webpages.model_id'])
            ->leftJoin('snapshots', 'webpages.live_snapshot_id', '=', 'snapshots.id')
            ->whereNotIn('sub_type', ['product', 'department', 'family', 'sub_department'])
            ->whereNull('webpages.deleted_at')
            ->where('website_id', $website->id)
            ->where('webpages.state', WebpageStateEnum::LIVE->value)
            ->chunkById($chunkSize, function ($webpages) use (&$count, &$groups, &$groupsCount, $map, $limit, $storefrontAlternates) {
                return $this->processWebpagesChunk(
                    $webpages,
                    $count,
                    $groups,
                    $groupsCount,
                    $limit,
                    null,
                    $map,
                    $storefrontAlternates
                );
            }, 'webpages.id', 'id');


        foreach ($groups as $name => $sitemap) {
            $sitemap->writeToDisk('local', "sitemaps/{$name}_$website->id.xml");
        }

        $indexSitemap = SitemapIndex::create();
        foreach ($groups as $name => $sitemap) {
            $command?->info("Sitemap $website->slug $name has been saved. (".$groupsCount[$name].")");
            $indexSitemap->add($baseUrl."/sitemaps/$name.xml");
        }
        $command?->info("Sitemaps for website $website->domain done. ($count)");
        $indexSitemap->writeToDisk('local', "sitemaps/sitemap_$website->id.xml");

        return $count;
    }

    /**
     * Every sub type read as a blog category, including the legacy ones still stored on webpages.
     *
     * @return array<int, string>
     */
    private function getBlogSubTypes(): array
    {
        $subTypes = array_map(
            fn (WebpageSubTypeEnum $blogCategory): string => $blogCategory->value,
            WebpageSubTypeEnum::allBlogCategories()
        );

        return array_merge($subTypes, array_keys(WebpageSubTypeEnum::legacyBlogCategoryAliases()));
    }

    private function processWebpagesChunk(
        iterable $webpages,
        int &$count,
        array $groups,
        array &$groupsCount,
        int $limit,
        ?string $forcedGroupName = null,
        array $map = [],
        array $alternates = [],
        array $imageUrls = []
    ): bool {
        foreach ($webpages as $webpage) {
            if ($count >= $limit) {
                return false;
            }

            if (WebpageSubTypeEnum::fromValue($webpage->sub_type ?? null)?->isHiddenFromSearchEngines()) {
                continue;
            }

            $groupName = $forcedGroupName;

            if (!$groupName) {
                $subtype = $webpage->sub_type ?? null;

                if (!isset($map[$subtype])) {
                    continue;
                }

                $groupName = $map[$subtype];
            }

            $this->addSitemapEntry($groups[$groupName], $webpage->canonical_url, $webpage->published_at, $alternates[$webpage->id] ?? [], $imageUrls[$webpage->id] ?? null);

            $groupsCount[$groupName]++;
            $count++;
        }

        return true;
    }

    /**
     * @param  array<int, array{hreflang: string, href: string}>  $alternates
     */
    private function addSitemapEntry(Sitemap $sitemap, string $url, mixed $publishedAt, array $alternates = [], ?string $imageUrl = null): void
    {
        $entry = Url::create($url);

        if ($imageUrl) {
            $entry->addImage($imageUrl);
        }

        if ($publishedAt) {
            $entry->setLastModificationDate(Carbon::parse($publishedAt));
        }

        foreach ($alternates as $alternate) {
            $entry->addAlternate($alternate['href'], $alternate['hreflang']);
        }

        $sitemap->add($entry);
    }

    /**
     * @return array<int, string>
     */
    private function chunkImageUrls(Collection $webpages, Website $website): array
    {
        $media = Media::whereIn('id', $webpages->pluck('image_id')->filter())->get()->keyBy('id');

        $products = [];
        foreach ($webpages as $webpage) {
            if ($image = $media->get($webpage->image_id)) {
                $products[$webpage->id] = ['name' => $webpage->name, 'code' => $webpage->code, 'web_images' => null, 'image' => GetImgProxyUrl::run($image->getImage())];
            }
        }

        return array_map(fn (array $product) => $product['image'], ShortenWebsiteImageUrls::run($products, $website, $website->storefront?->getCanonicalUrl() ?? $website->getUrl()));
    }

    /**
     * @return array<int, array<int, array{hreflang: string, href: string}>>
     */
    private function chunkAlternates(Collection $webpages, string $table, string $masterColumn, Collection $groupWebsites): array
    {
        if ($groupWebsites->isEmpty()) {
            return [];
        }

        $hreflang     = GetWebpageHreflangAlternates::make();
        $counterparts = $hreflang->counterpartsByMaster(
            $table,
            $masterColumn,
            $webpages->pluck('master_id')->filter()->unique()->values()->all(),
            $groupWebsites,
            'aiku_no_sticky'
        );

        $alternates = [];

        foreach ($webpages as $webpage) {
            if ($webpage->master_id && $counterparts->has($webpage->master_id)) {
                $alternates[$webpage->id] = $hreflang->alternatesFor($webpage->id, $counterparts->get($webpage->master_id), $groupWebsites);
            }
        }

        return $alternates;
    }

    /**
     * @return array<int, array<int, array{hreflang: string, href: string}>>
     */
    private function storefrontAlternates(Website $website, Collection $groupWebsites): array
    {
        if ($groupWebsites->isEmpty() || !$website->storefront_id) {
            return [];
        }

        $hreflang = GetWebpageHreflangAlternates::make();

        return [
            $website->storefront_id => $hreflang->alternatesFor(
                $website->storefront_id,
                $hreflang->storefrontCounterparts($groupWebsites, 'aiku_no_sticky'),
                $groupWebsites
            ),
        ];
    }

    public string $commandSignature = 'website_sitemap {website}';

    public function asCommand(Command $command): int
    {
        /** @var Website $website */
        $website = Website::where('slug', $command->argument('website'))->firstOrFail();

        $this->handle($website, $command);

        return 0;
    }
}
