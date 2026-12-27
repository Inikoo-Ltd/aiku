<?php

use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\Iris\Blog\IndexIrisBlogs;
use App\Actions\Web\WebBlock\Iris\GetIrisBlogProductCarousels;
use App\Actions\Web\WebBlock\Iris\GetIrisWebBlockBlog;
use App\Actions\Web\WebBlock\Workshop\GetWebBlockBlog;
use App\Actions\Web\Webpage\Json\DiffWebpageSnapshotText;
use App\Actions\Web\Webpage\Json\GetWebpageSnapshotsComparison;
use App\Actions\Web\Webpage\UI\IndexBlogWebpages;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\Webpage\UpdateWebpageContent;
use App\Actions\Web\Webpage\ProcessUpdateWebpageUrl;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Models\Web\Redirect;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use App\Http\Resources\Web\WebpagesResource;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

beforeEach(function () {
    loadDBWithWebsite();
    $this->organisation = createOrganisation();
    [, $this->user, $this->shop] = createShop();
    $this->website      = createWebsite($this->shop);
    $this->shopLanguageId = $this->shop->language_id;
});

function createBlogWebpage(Website $website, string $title, array $attributes): Webpage
{
    $webpage = StoreWebpage::make()->action($website, array_merge(
        Webpage::factory()->definition(),
        [
            'title'    => $title,
            'type'     => WebpageTypeEnum::BLOG->value,
            'sub_type' => WebpageSubTypeEnum::BLOG->value,
        ]
    ));

    $webpage->updateQuietly(array_merge(['state' => WebpageStateEnum::LIVE], $attributes));

    return $webpage->refresh();
}

function publishedLayoutWithDate(?string $publishedDate): array
{
    return [
        'web_blocks' => [
            [
                'web_block' => [
                    'layout' => [
                        'data' => [
                            'fieldValue' => [
                                'published_date' => $publishedDate,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];
}

test('iris blogs ascending sort lists the oldest published layout date first', function () {
    $oldest = createBlogWebpage($this->website, 'Oldest published blog', [
        'live_at'          => '2026-03-01 10:00:00',
        'published_layout' => publishedLayoutWithDate('2012-08-31T14:01:00.004Z'),
    ]);

    $newest = createBlogWebpage($this->website, 'Newest published blog', [
        'live_at'          => '2026-01-01 10:00:00',
        'published_layout' => publishedLayoutWithDate('2025-01-10T15:00:00.004Z'),
    ]);

    $middle = createBlogWebpage($this->website, 'Middle published blog', [
        'live_at'          => '2026-02-01 10:00:00',
        'published_layout' => publishedLayoutWithDate('2021-09-17T12:09:00.001Z'),
    ]);

    request()->query->set('sort', 'last_published_at');
    $ascending = IndexIrisBlogs::make()->handle($this->website)->pluck('id')->all();

    request()->query->set('sort', '-last_published_at');
    $descending = IndexIrisBlogs::make()->handle($this->website)->pluck('id')->all();

    expect($ascending)->toBe([$oldest->id, $middle->id, $newest->id])
        ->and($descending)->toBe([$newest->id, $middle->id, $oldest->id]);
});

test('iris blogs without a published date in the layout fall back to the webpage dates', function () {
    $withLayoutDate = createBlogWebpage($this->website, 'Blog with layout date', [
        'live_at'          => '2026-01-01 10:00:00',
        'published_layout' => publishedLayoutWithDate('2026-05-05T10:00:00.000Z'),
    ]);

    $withoutLayoutDate = createBlogWebpage($this->website, 'Blog without layout date', [
        'live_at'           => '2026-01-02 10:00:00',
        'last_published_at' => '2026-06-06 10:00:00',
        'published_layout'  => publishedLayoutWithDate(null),
    ]);

    request()->query->set('sort', 'last_published_at');

    expect(IndexIrisBlogs::make()->handle($this->website)->pluck('id')->all())
        ->toBe([$withLayoutDate->id, $withoutLayoutDate->id]);
});

test('a blog article saved with an empty published date shows when it went live, and keeps a date it was given', function () {
    Queue::fake();

    $blog = createBlogWebpage($this->website, 'Blog saved without a date', ['state' => WebpageStateEnum::IN_PROCESS]);
    PublishWebpage::make()->action($blog, ['comment' => 'first publish'], strict: false);
    $blog->refresh();

    $articleBlock = fn (?string $publishedDate) => Arr::get(publishedLayoutWithDate($publishedDate), 'web_blocks.0') + ['type' => 'blog'];
    $liveSince    = $blog->liveSnapshot->published_at;

    $withoutDate = GetIrisWebBlockBlog::run($blog, $articleBlock(null));
    $withDate    = GetIrisWebBlockBlog::run($blog, $articleBlock('2012-08-31T14:01:00.000Z'));
    $workshop    = GetWebBlockBlog::run($blog, $articleBlock(''));

    expect($liveSince)->not->toBeNull()
        ->and($withoutDate['structure']['published_date']->equalTo($liveSince))->toBeTrue()
        ->and($withDate['structure']['published_date'])->toBe('2012-08-31T14:01:00.000Z')
        ->and(Arr::get($workshop, 'web_block.layout.data.fieldValue.published_date')->equalTo($liveSince))->toBeTrue();
});

test('renaming a blog url refreshes its canonical url and only redirects the old url once the blog is live', function () {
    $draft = createBlogWebpage($this->website, 'Draft blog', ['state' => WebpageStateEnum::IN_PROCESS, 'url' => 'draft-blog-renamed']);

    ProcessUpdateWebpageUrl::run($draft, 'draft-blog-old');

    expect($draft->refresh()->canonical_url)->toEndWith('/draft-blog-renamed')
        ->and(Redirect::where('website_id', $this->website->id)->where('from_path', 'draft-blog-old')->exists())->toBeFalse();

    $live = createBlogWebpage($this->website, 'Live blog', ['url' => 'live-blog-renamed']);

    ProcessUpdateWebpageUrl::run($live, 'live-blog-old');

    expect($live->refresh()->canonical_url)->toEndWith('/live-blog-renamed')
        ->and(Redirect::where('website_id', $this->website->id)->where('from_path', 'live-blog-old')->value('to_webpage_id'))->toBe($live->id);
});

test('a blog url changed only by its slashes, or renamed back to an old url that already redirects, is not redirected again', function () {
    $slug = 'slash-blog-'.Str::lower(Str::random(6));
    $live = createBlogWebpage($this->website, 'Slash blog', ['url' => $slug]);

    ProcessUpdateWebpageUrl::run($live, '/'.$slug);

    expect(Redirect::where('website_id', $this->website->id)->where('from_path', $slug)->exists())->toBeFalse();

    $live->update(['url' => $slug.'-renamed']);
    ProcessUpdateWebpageUrl::run($live, $slug);
    $live->update(['url' => $slug.'-again']);
    ProcessUpdateWebpageUrl::run($live, '/'.$slug.'/');

    expect(Redirect::where('website_id', $this->website->id)->where('from_path', $slug)->count())->toBe(1);
});

test('back office blog list shows the published date the website shows', function () {
    $published = createBlogWebpage($this->website, 'Published blog', [
        'live_at'          => '2026-01-01 10:00:00',
        'published_layout' => publishedLayoutWithDate('2012-08-31T14:01:00.000Z'),
    ]);

    $draft = createBlogWebpage($this->website, 'Draft blog', ['state' => WebpageStateEnum::IN_PROCESS]);

    $rows = collect(WebpagesResource::collection(IndexBlogWebpages::make()->handle($this->website, bucket: 'blog'))->resolve())->keyBy('id');

    expect($rows[$published->id]['published_at'])->toBe('2012-08-31T14:01:00+00:00')
        ->and($rows[$draft->id]['published_at'])->toBeNull()
        ->and($rows[$draft->id]['last_edited_by'])->toBeNull();
});

test('a content change by a user records them as the last editor, a change made without a user clears it', function () {
    $draft = createBlogWebpage($this->website, 'Draft edited blog', ['state' => WebpageStateEnum::IN_PROCESS]);
    $draft->unpublishedSnapshot->updateQuietly(['checksum' => 'content before the edit']);

    actingAs($this->user);
    UpdateWebpageContent::run($draft->refresh());

    expect($draft->unpublishedSnapshot->refresh()->publisher_id)->toBe($this->user->id)
        ->and($draft->unpublishedSnapshot->publisher_type)->toBe('User');

    $row = collect(WebpagesResource::collection(IndexBlogWebpages::make()->handle($this->website, bucket: 'blog'))->resolve())->firstWhere('id', $draft->id);

    expect($row['last_edited_by'])->toBe($this->user->contact_name);

    UpdateWebpageContent::run($draft->refresh());

    expect($draft->unpublishedSnapshot->refresh()->publisher_id)->toBe($this->user->id);

    auth()->logout();
    $draft->unpublishedSnapshot->updateQuietly(['checksum' => 'content before a repair']);
    UpdateWebpageContent::run($draft->refresh());

    expect($draft->unpublishedSnapshot->refresh()->publisher_id)->toBeNull();
});

test('publishing a blog bans the blog dashboard and its category listing so the new blog shows there', function () {
    config(['iris.cache.varnish' => true, 'iris.cache.varnish_hosts' => ['http://varnish.test']]);
    Http::fake();
    Queue::fake();

    $blog = createBlogWebpage($this->website, 'Freshly published guide', [
        'state'    => WebpageStateEnum::IN_PROCESS,
        'sub_type' => WebpageSubTypeEnum::BUSINESS_TIPS,
    ]);

    PublishWebpage::make()->action($blog, ['comment' => 'first publish'], strict: false);

    $bannedUrls = collect(Http::recorded())
        ->map(fn (array $exchange) => $exchange[0])
        ->filter(fn (Request $request) => $request->method() === 'BAN' && $request->hasHeader('x-ban-url'))
        ->map(fn (Request $request) => $request->header('x-ban-url')[0])
        ->values()
        ->all();

    expect($blog->refresh()->state)->toBe(WebpageStateEnum::LIVE)
        ->and($bannedUrls)->toContain('/blog')
        ->and($bannedUrls)->toContain(WebpageSubTypeEnum::BUSINESS_TIPS->blogCategoryUrl());
});

function blogArticleLayout(string $title, string $content, string $image, array $extraBlocks = []): array
{
    return [
        'web_blocks' => array_merge([
            [
                'id'        => 9001,
                'name'      => 'Blog',
                'type'      => 'blog',
                'show'      => true,
                'web_block' => [
                    'layout' => [
                        'data' => [
                            'fieldValue' => [
                                'title'   => $title,
                                'content' => $content,
                                'image'   => ['source' => ['original' => $image, 'webp' => $image.'.webp']],
                            ],
                        ],
                    ],
                ],
            ],
        ], $extraBlocks),
    ];
}

function publishBlogLayout(Webpage $blog, array $layout, string $comment): Webpage
{
    $blog->refresh()->unpublishedSnapshot->updateQuietly(['layout' => $layout, 'checksum' => md5(json_encode($layout))]);

    return PublishWebpage::make()->action($blog->refresh(), ['comment' => $comment], strict: false);
}

test('text comparison marks only the changed words of an edited paragraph and keeps unchanged paragraphs', function () {
    $rows = DiffWebpageSnapshotText::run(
        "Candles for the home\nBuy wholesale scented candles today\nThe end",
        "Candles for the home\nBuy wholesale soy candles today\nNew closing line\nThe end"
    );

    expect(array_column($rows, 'type'))->toBe(['equal', 'changed', 'added', 'equal'])
        ->and(collect($rows[1]['segments'])->where('type', 'removed')->pluck('text')->implode(''))->toBe('scented')
        ->and(collect($rows[1]['segments'])->where('type', 'added')->pluck('text')->implode(''))->toBe('soy')
        ->and($rows[2]['segments'])->toBe([['type' => 'added', 'text' => 'New closing line']]);
});

test('comparing a published blog version with the one before shows the changed fields, images and added blocks', function () {
    config(['iris.cache.varnish' => false]);
    Queue::fake();

    $blog = createBlogWebpage($this->website, 'Blog with edit history', ['state' => WebpageStateEnum::IN_PROCESS]);

    publishBlogLayout($blog, blogArticleLayout(
        '<p>Scented candles</p>',
        '<p>Our candles burn for <strong>40 hours</strong>.</p><p>Read the <a href="https://example.com/old">guide</a>.</p>',
        'https://media.test/first.png'
    ), 'first');
    $firstSnapshot = $blog->refresh()->liveSnapshot;

    publishBlogLayout($blog, blogArticleLayout(
        '<p>Scented candles</p>',
        '<p>Our candles burn for <strong>50 hours</strong>.</p><p>Read the <a href="https://example.com/new">guide</a>.</p><p><img src="https://media.test/inline.png" alt="Candle on a table"></p>',
        'https://media.test/second.png',
        [['id' => 9002, 'name' => 'Text', 'type' => 'text', 'show' => true, 'web_block' => ['layout' => ['data' => ['fieldValue' => ['value' => '<p>Free delivery</p>']]]]]]
    ), 'second');
    $secondSnapshot = $blog->refresh()->liveSnapshot;

    $comparison = GetWebpageSnapshotsComparison::make()->handle($blog, $secondSnapshot);

    expect($comparison['from']['id'])->toBe($firstSnapshot->id)
        ->and($comparison['to']['id'])->toBe($secondSnapshot->id)
        ->and($comparison['to']['comment'])->toBe('second')
        ->and(array_column($comparison['options'], 'id'))->toContain($firstSnapshot->id, $secondSnapshot->id);

    $blocks = collect($comparison['blocks'])->keyBy('key');
    $fields = collect($blocks['9001']['fields'])->keyBy('field');

    expect($blocks['9001']['status'])->toBe('changed')
        ->and($fields->keys()->all())->toEqualCanonicalizing(['content', 'image'])
        ->and($fields['image']['kind'])->toBe('image')
        ->and($fields['image']['before'])->toBe('https://media.test/first.png')
        ->and($fields['image']['after'])->toBe('https://media.test/second.png')
        ->and($fields['content']['kind'])->toBe('html')
        ->and($fields['content']['after'])->toContain('guide ⟨https://example.com/new⟩', '[Image: Candle on a table]')
        ->and(collect($fields['content']['rows'])->firstWhere('type', 'changed')['segments'])->toContain(['type' => 'removed', 'text' => '40'], ['type' => 'added', 'text' => '50'])
        ->and($blocks['9002']['status'])->toBe('added')
        ->and($blocks['9002']['fields'][1]['after'])->toBe('Free delivery');

    $firstVersion = GetWebpageSnapshotsComparison::make()->handle($blog, $firstSnapshot);

    expect($firstVersion['from'])->toBeNull()
        ->and($firstVersion['blocks'][0]['status'])->toBe('added');
});

test('the snapshots comparison endpoint only compares snapshots of the requested webpage', function () {
    config(['iris.cache.varnish' => false]);
    Queue::fake();

    $blog = createBlogWebpage($this->website, 'Blog compared over http', ['state' => WebpageStateEnum::IN_PROCESS]);
    publishBlogLayout($blog, blogArticleLayout('<p>One</p>', '<p>Body</p>', 'https://media.test/a.png'), 'one');
    publishBlogLayout($blog, blogArticleLayout('<p>Two</p>', '<p>Body</p>', 'https://media.test/a.png'), 'two');

    $otherBlog = createBlogWebpage($this->website, 'Another blog', ['state' => WebpageStateEnum::IN_PROCESS]);
    publishBlogLayout($otherBlog, blogArticleLayout('<p>Other</p>', '<p>Body</p>', 'https://media.test/b.png'), 'other');

    actingAs($this->user);

    getJson(route('grp.json.webpage.snapshots_comparison', ['webpage' => $blog->id, 'to' => $blog->refresh()->live_snapshot_id]))
        ->assertOk()
        ->assertJsonPath('blocks.0.fields.0.field', 'title')
        ->assertJsonPath('blocks.0.fields.0.before', 'One')
        ->assertJsonPath('blocks.0.fields.0.after', 'Two');

    getJson(route('grp.json.webpage.snapshots_comparison', ['webpage' => $blog->id, 'to' => $otherBlog->refresh()->live_snapshot_id]))
        ->assertUnprocessable();
});

test('editing the meta description of a blog is recorded in its changelog with the value before and after', function () {
    Webpage::enableAuditing();

    $blog = createBlogWebpage($this->website, 'Blog with audited seo', ['description' => 'Old meta description']);

    actingAs($this->user);
    UpdateWebpage::make()->action($blog, ['description' => 'New meta description']);

    $audit = $blog->audits()->latest('id')->first();

    expect($audit->old_values['description'])->toBe('Old meta description')
        ->and($audit->new_values['description'])->toBe('New meta description')
        ->and($audit->user_id)->toBe($this->user->id);
});

test('a blog product carousel reads the codes of every carousel in the article, once each and capped per carousel', function () {
    $manyCodes = collect(range(1, GetIrisBlogProductCarousels::MAX_PRODUCTS_PER_CAROUSEL + 5))->map(fn (int $number) => "MANY-$number")->implode(',');

    $content = '<p>Gift ideas</p>'
        .'<div data-product-carousel="" data-codes="XMAS-01, Xmas-02,XMAS-01" data-per-view="4"></div>'
        .'<p>More</p><div data-title="Candles &amp; more" data-product-carousel="" data-codes="xmas-02,CANDLE&amp;CO"></div>'
        .'<div data-product-carousel="" data-codes="'.$manyCodes.'"></div>'
        .'<div data-script-block="" data-codes="SCRIPT-1"></div>';

    $codes = GetIrisBlogProductCarousels::make()->codesInContent($content);

    expect(array_slice($codes, 0, 3))->toBe(['xmas-01', 'xmas-02', 'candle&co'])
        ->and($codes)->not->toContain('script-1')
        ->and($codes)->toContain('many-'.GetIrisBlogProductCarousels::MAX_PRODUCTS_PER_CAROUSEL)
        ->and($codes)->not->toContain('many-'.(GetIrisBlogProductCarousels::MAX_PRODUCTS_PER_CAROUSEL + 1))
        ->and(GetIrisBlogProductCarousels::make()->codesInContent('<p>No carousel</p>'))->toBe([]);
});

test('a blog product carousel shows only products of the website shop with a live webpage, as storefront product cards', function () {
    [, $product] = createProduct($this->shop);
    $productWebpage = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $productWebpage->updateQuietly(['state' => WebpageStateEnum::LIVE]);
    $product->refresh()->updateQuietly(['is_for_sale' => true, 'is_minion_variant' => false, 'price' => 100]);

    $withoutWebpage = $product->replicate(['slug', 'webpage_id', 'is_variant_leader']);
    $withoutWebpage->forceFill([
        'code' => $product->code.'-NOPAGE',
        'slug' => strtolower($product->slug.'-nopage'),
    ])->saveQuietly();

    $blog    = createBlogWebpage($this->website, 'Christmas gift ideas', []);
    $content = '<div data-product-carousel="" data-codes="'.strtoupper($product->code).',NOT-A-PRODUCT,'.$withoutWebpage->code.'" data-per-view="4"></div>';
    $block   = [
        'type'      => 'blog',
        'web_block' => ['layout' => ['data' => ['fieldValue' => ['content' => $content]]]],
    ];

    $carouselProducts = GetIrisWebBlockBlog::run($blog, $block)['structure']['carousel_products'];
    $workshopProducts = Arr::get(GetWebBlockBlog::run($blog, $block), 'web_block.layout.data.fieldValue.carousel_products');
    $card             = $carouselProducts[mb_strtolower($product->code)];

    expect(array_keys($carouselProducts))->toBe([mb_strtolower($product->code)])
        ->and(array_keys($workshopProducts))->toBe([mb_strtolower($product->code)])
        ->and($card['id'])->toBe($product->id)
        ->and($card['url'])->toBe($productWebpage->fresh()->canonical_url)
        ->and($card)->toHaveKeys(['name', 'web_images', 'price', 'stock', 'units', 'unit'])
        ->and(GetIrisWebBlockBlog::run($blog, ['type' => 'blog', 'web_block' => ['layout' => ['data' => ['fieldValue' => ['content' => '<p>Text</p>']]]]])['structure']['carousel_products'])->toBe([]);
});

test('a blog family carousel shows the family products of the website shop with a live webpage, up to its limit', function () {
    [, $product] = createProduct($this->shop);
    $productWebpage = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $productWebpage->updateQuietly(['state' => WebpageStateEnum::LIVE]);
    $product->refresh()->updateQuietly(['is_for_sale' => true, 'is_minion_variant' => false, 'price' => 100]);
    $family = $product->family;

    $blog    = createBlogWebpage($this->website, 'Family carousel', []);
    $content = '<div data-product-carousel="" data-source="family" data-family="'.strtoupper($family->code).'" data-limit="1"></div>'
        .'<div data-product-carousel="" data-source="family" data-family="NOT-A-FAMILY" data-limit="5"></div>';
    $block   = [
        'type'      => 'blog',
        'web_block' => ['layout' => ['data' => ['fieldValue' => ['content' => $content]]]],
    ];

    $structure   = GetIrisWebBlockBlog::run($blog, $block)['structure'];
    $familyCodes = $structure['carousel_families'][mb_strtolower($family->code)];

    expect($familyCodes)->toHaveCount(1)
        ->and(array_keys($structure['carousel_families']))->toBe([mb_strtolower($family->code)])
        ->and(array_keys($structure['carousel_products']))->toBe($familyCodes)
        ->and(GetIrisBlogProductCarousels::make()->codesInContent($content))->toBe([]);
});

test('the blog workshop previews one product carousel with the storefront cards in their order, before it is saved', function () {
    [, $product] = createProduct($this->shop);
    $productWebpage = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $productWebpage->updateQuietly(['state' => WebpageStateEnum::LIVE]);
    $product->refresh()->updateQuietly(['is_for_sale' => true, 'is_minion_variant' => false, 'price' => 100]);
    $family = $product->family;

    $blog = createBlogWebpage($this->website, 'Carousel preview', []);

    actingAs($this->user);

    getJson(route('grp.json.webpage.blog_product_carousel_preview', [
        'webpage' => $blog->id,
        'source'  => 'products',
        'codes'   => 'NOT-A-PRODUCT,'.strtoupper($product->code),
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $product->id)
        ->assertJsonPath('data.0.code', $product->code)
        ->assertJsonPath('currency_code', $this->shop->currency->code)
        ->assertJsonStructure(['data' => [['name', 'web_images', 'stock', 'url', 'price', 'units', 'unit', 'rrp_per_unit']]]);

    getJson(route('grp.json.webpage.blog_product_carousel_preview', [
        'webpage' => $blog->id,
        'source'  => 'family',
        'family'  => strtoupper($family->code),
        'limit'   => 1,
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    getJson(route('grp.json.webpage.blog_product_carousel_preview', ['webpage' => $blog->id, 'source' => 'products']))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    getJson(route('grp.json.webpage.blog_product_carousel_preview', ['webpage' => $blog->id, 'source' => 'collection']))
        ->assertUnprocessable();
});

afterEach(function () {
    $this->shop->updateQuietly(['language_id' => $this->shopLanguageId]);
});

/**
 * Video pages take the text in their website's language (HELP-5315), so the shop gets a real one for the test and
 * afterEach puts the fixture's back.
 */
function hostedVideoForBlog(string $key, array $attributes = [], string $shopLanguage = 'en'): \App\Models\Helpers\HostedVideo
{
    config(['filesystems.disks.video-r2.url' => 'https://v.video-test.test']);
    test()->shop->updateQuietly(['language_id' => \App\Models\Helpers\Language::where('code', $shopLanguage)->value('id')]);
    test()->website->refresh();

    return \App\Models\Helpers\HostedVideo::updateOrCreate(['key' => $key], array_merge(['title' => 'Incense cones in use', 'size' => 10], $attributes));
}

test('publishing a video gives it one Videos blog page on the website, with the video, its text, the products showing it and video data for search engines', function () {
    Queue::fake();
    Http::fake();
    $video = hostedVideoForBlog('v/blog-video-1.mp4', ['description' => "How to light them.\nSafe on any holder.", 'duration_seconds' => 42]);

    [, $product] = createProduct($this->shop);
    $productWebpage = $product->webpage ?? StoreProductWebpage::make()->action($product);
    $productWebpage->updateQuietly(['state' => WebpageStateEnum::LIVE, 'canonical_url' => 'https://www.shop-test.test/incense/cones']);
    $product->refresh()->updateQuietly(['is_for_sale' => true, 'video_url' => 'https://v.video-test.test/v/blog-video-1.mp4']);

    expect(collect(\App\Actions\Web\Webpage\Iris\ShowIrisBlogDashboard::make()->getCategories($this->website))->pluck('value'))
        ->not->toContain(WebpageSubTypeEnum::VIDEOS->value)
        ->and(\App\Actions\Web\Webpage\Iris\ShowIrisVideosDashboard::make()->hasVideos($this->website))->toBeFalse();

    $page = \App\Actions\Helpers\Video\PublishHostedVideoOnWebsite::make()->action($video, $this->website);
    $again = \App\Actions\Helpers\Video\PublishHostedVideoOnWebsite::make()->action($video, $this->website);

    $fieldValue = (array) data_get($page->refresh()->modelHasWebBlocks()->first()->webBlock->layout, 'data.fieldValue');

    expect($again->id)->toBe($page->id)
        ->and(\App\Actions\Web\Webpage\Iris\ShowIrisVideosDashboard::make()->hasVideos($this->website))->toBeTrue()
        ->and($video->webpages()->count())->toBe(1)
        ->and($page->state)->toBe(WebpageStateEnum::LIVE)
        ->and($page->type)->toBe(WebpageTypeEnum::BLOG)
        ->and($page->sub_type)->toBe(WebpageSubTypeEnum::VIDEOS)
        ->and($page->url)->toBe('incense-cones-in-use')
        ->and($page->canonical_url)->toContain('/videos/incense-cones-in-use')
        ->and($fieldValue['content'])->toContain('<video src="https://v.video-test.test/v/blog-video-1.mp4" poster="https://v.video-test.test/v/blog-video-1.jpg"')
        ->and($fieldValue['content'])->toContain('How to light them.<br />')
        ->and($fieldValue['content'])->toContain('<a href="/incense/cones">'.e($product->name).'</a>')
        ->and($fieldValue['third_party_image_preview'])->toBe('https://v.video-test.test/v/blog-video-1.jpg')
        ->and($page->seo_data['structured_data'])->toMatchArray(['@type' => 'VideoObject', 'duration' => 'PT42S', 'contentUrl' => 'https://v.video-test.test/v/blog-video-1.mp4'])
        ->and(collect(\App\Actions\Web\Webpage\Iris\ShowIrisBlogDashboard::make()->getCategories($this->website))->firstWhere('value', WebpageSubTypeEnum::VIDEOS->value))
        ->url->toBe('/videos')
        ->count->toBe(1);
});

test('a video whose title another page has gets the video id in its address', function () {
    Queue::fake();
    Http::fake();
    createBlogWebpage($this->website, 'Taken', ['url' => 'same-title', 'code' => 'same-title']);
    $video = hostedVideoForBlog('v/blog-video-2.mp4', ['title' => 'Same title']);

    $page = \App\Actions\Helpers\Video\PublishHostedVideoOnWebsite::make()->action($video, $this->website);

    expect($page->url)->toBe('same-title-'.$video->id);
});

test('staff edit a video text and its live blog pages follow; the embed code links back with a plain link', function () {
    Queue::fake();
    Http::fake();
    $video = hostedVideoForBlog('v/blog-video-3.mp4', ['title' => 'Old title']);

    actingAs($this->user)
        ->post(route('grp.models.hosted_video.website.publish', ['hostedVideo' => $video->id, 'website' => $this->website->id]))
        ->assertRedirect();

    actingAs($this->user)
        ->patch(route('grp.models.hosted_video.update', ['hostedVideo' => $video->id]), ['title' => 'New title', 'description' => 'New words'])
        ->assertRedirect();

    $page       = $video->webpages()->sole();
    $fieldValue = (array) data_get($page->modelHasWebBlocks()->first()->webBlock->layout, 'data.fieldValue');
    $embedCode  = \App\Http\Resources\Helpers\HostedVideosResource::make($video->refresh()->load('webpages.website'))->resolve()['pages'][0]['embed_code'];

    expect($page->title)->toBe('New title')
        ->and($fieldValue['title'])->toBe('New title')
        ->and($fieldValue['content'])->toContain('<p>New words</p>')
        ->and($embedCode)->toContain('<video src="https://v.video-test.test/v/blog-video-3.mp4"')
        ->and($embedCode)->toContain('<a href="'.$page->canonical_url.'">New title</a>')
        ->and($embedCode)->not->toContain('<iframe');
});

test('a video page on a website in another language takes the text in that language, never the English one', function () {
    Queue::fake();
    Http::fake();
    $video   = hostedVideoForBlog('v/blog-video-4.mp4', ['title' => 'Incense cones', 'description' => 'English words'], 'sk');
    $website = $this->website;

    actingAs($this->user)
        ->post(route('grp.models.hosted_video.website.publish', ['hostedVideo' => $video->id, 'website' => $website->id]))
        ->assertSessionHasErrors('language');
    expect($video->webpages()->count())->toBe(0);

    actingAs($this->user)
        ->patch(route('grp.models.hosted_video.update', ['hostedVideo' => $video->id]), ['language' => 'sk', 'title' => 'Vonné kužele', 'description' => 'Slovenské slová'])
        ->assertSessionHasNoErrors();

    $page = \App\Actions\Helpers\Video\PublishHostedVideoOnWebsite::make()->action($video->refresh(), $website);

    actingAs($this->user)
        ->patch(route('grp.models.hosted_video.update', ['hostedVideo' => $video->id]), ['title' => 'New English title', 'description' => 'New English words'])
        ->assertSessionHasNoErrors();

    $page       = $page->refresh();
    $fieldValue = (array) data_get($page->modelHasWebBlocks()->first()->webBlock->layout, 'data.fieldValue');
    $resource   = \App\Http\Resources\Helpers\HostedVideosResource::make($video->refresh()->load('webpages.website.shop.language'))->resolve();

    expect($video->title)->toBe('New English title')
        ->and($page->title)->toBe('Vonné kužele')
        ->and($page->description)->toBe('Slovenské slová')
        ->and($page->seo_data['structured_data'])->toMatchArray(['name' => 'Vonné kužele', 'description' => 'Slovenské slová'])
        ->and($fieldValue['title'])->toBe('Vonné kužele')
        ->and($fieldValue['content'])->toContain('<p>Slovenské slová</p>')
        ->and($fieldValue['content'])->not->toContain('English')
        ->and($resource['translations']['sk'])->toBe(['title' => 'Vonné kužele', 'description' => 'Slovenské slová'])
        ->and($resource['pages'][0]['language'])->toBe('sk')
        ->and($resource['pages'][0]['embed_code'])->toContain('>Vonné kužele</a>');

    actingAs($this->user)
        ->patch(route('grp.models.hosted_video.update', ['hostedVideo' => $video->id]), ['language' => 'sk', 'title' => 'Vonné tyčinky'])
        ->assertSessionHasNoErrors();

    expect($page->refresh()->title)->toBe('Vonné tyčinky');
});

test('staff get an AI translation of a video text to check before saving it', function () {
    $video = hostedVideoForBlog('v/blog-video-5.mp4', ['title' => 'Incense cones', 'description' => 'How to light them']);
    \App\Actions\Helpers\Translations\Translate::shouldRun()->andReturnUsing(fn (string $text) => 'SK '.$text);

    actingAs($this->user)
        ->getJson(route('grp.json.hosted_video.translate', ['hostedVideo' => $video->id, 'language' => 'sk']))
        ->assertOk()
        ->assertExactJson(['title' => 'SK Incense cones', 'description' => 'SK How to light them']);

    expect($video->refresh()->textIn('sk'))->toBeNull();
});
