<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Product\CheckProductWebpage;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\Catalogue\Product\UI\GetProductPageScore;
use App\Actions\Catalogue\Product\UI\GetProductWebpageAudit;
use App\Actions\Catalogue\ProductCategory\CheckFamilyWebpage;
use App\Actions\Catalogue\ProductCategory\SaveFamilyPageScore;
use App\Actions\Catalogue\ProductCategory\SaveShopFamilyPageScores;
use App\Actions\Catalogue\ProductCategory\StoreProductCategoryWebpage;
use App\Actions\Catalogue\ProductCategory\UI\GetFamilyPageScore;
use App\Actions\Catalogue\ProductCategory\UI\GetFamilySeoIssues;
use App\Actions\Web\Webpage\RenderWebpageHtml;
use App\Actions\Web\Crawl\AuditWebsite;
use App\Actions\Web\Crawl\CrawlWebsite;
use App\Actions\Web\Crawl\PurgeStaleCrawls;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\CheckWebpageLinks;
use App\Actions\Web\Website\UI\IndexFamilyPageScores;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Models\Catalogue\ProductCategoryTimeSeries;
use App\Models\Catalogue\ProductCategoryTimeSeriesRecord;
use App\Models\Catalogue\Shop;
use App\Models\Web\FamilyPageScore;
use App\Models\Web\FamilyPageScoreMonth;
use Illuminate\Support\Carbon;
use App\Enums\Web\Crawl\CrawlIssueTypeEnum;
use App\Enums\Web\Crawl\CrawlStateEnum;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Seo\SeoContentSuggestionStateEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Crawl;
use App\Models\Web\CrawlIssue;
use App\Models\Web\CrawlPage;
use App\Models\Web\SeoContentSuggestion;
use App\Models\Web\Webpage;
use App\Events\BroadcastWebpageLinksChecked;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use App\Actions\Web\Crawl\AskWebmastersToFixSiteAuditIssue;
use App\Actions\Web\Crawl\ReviewSiteAuditPagesWithAi;
use App\Actions\Web\Crawl\UI\IndexSiteAuditPages;
use App\Actions\Web\Crawl\UI\ShowSiteAudit;
use App\Enums\Tasks\StaffTaskStatusEnum;
use App\Http\Middleware\TagSentryWithSiteAudit;
use App\Models\Web\SeoApiRequest;
use App\Models\Web\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Sleep;
use Sentry\Event as SentryEvent;
use Sentry\SentrySdk;
use Sentry\State\Scope;

beforeEach(function () {
    loadDBWithWebsite();
    $this->organisation = createOrganisation();
    $this->shop         = createShop($this->organisation)[2];
    $this->website      = createWebsite($this->shop);
    // Site audits belong to the website's SEO site (INI-714)
    $this->seoSite      = App\Actions\Web\Seo\SyncSeoSites::make()->syncWebsite($this->website->refresh());

    [, $product] = createProduct($this->shop);
    $product->updateQuietly(['is_for_sale' => true, 'price' => 10]);
    $this->product = $product;

    $this->family = $product->family;
    $this->family->updateQuietly([
        'description'       => '<p>Top description</p>',
        'description_extra' => '<p> </p>',
        'faq'               => [['question' => 'Why?', 'answer' => 'Because']],
        'image_id'          => null,
    ]);

    $this->webpage = $this->family->webpage ?? StoreProductCategoryWebpage::make()->action($this->family);
    $this->webpage->updateQuietly([
        'title'            => 'Family title',
        'description'      => 'Family description',
        'breadcrumb_label' => 'Family',
        'canonical_url'    => 'https://ecom.test/page-score-family',
        'url'              => 'page-score-family',
        'state'            => WebpageStateEnum::LIVE,
        'index_page'       => true,
        'follow_link'      => true,
        'structured_data'  => null,
        'seo_data'         => [],
    ]);

    CrawlPage::where('webpage_id', $this->webpage->id)->delete();
    SeoContentSuggestion::where('webpage_id', $this->webpage->id)->delete();
    forgetPageCheck($this->webpage);
    RenderWebpageHtml::shouldRun()->andReturnNull()->byDefault();
});

afterEach(function () {
    forgetPageCheck($this->webpage);

    if ($this->product->webpage) {
        forgetPageCheck($this->product->webpage);
    }
});

function forgetPageCheck(Webpage $webpage): void
{
    Webpage::whereKey($webpage->id)->toBase()->update(['data->page_check' => null]);
}

function pageScoreChecks(array $pageScore): array
{
    return collect($pageScore['areas'])->flatMap(fn (array $area) => $area['checks'])->pluck('is_passed', 'key')->all();
}

test('checks read from the site audit are not checked before the page is crawled', function () {
    SeoContentSuggestion::create([
        'website_id'    => $this->webpage->website_id,
        'webpage_id'    => $this->webpage->id,
        'field'         => 'title',
        'current_value' => 'Family title',
        'suggestion'    => 'Better family title',
        'reason'        => SeoContentSuggestion::REASON_SEO_REVIEW,
        'state'         => SeoContentSuggestionStateEnum::PENDING,
    ]);

    $pageScore = GetFamilyPageScore::run($this->family->fresh());
    $checks    = pageScoreChecks($pageScore);

    expect($checks)->toHaveCount(22)
        ->and(array_keys(array_filter($checks, fn ($isPassed) => $isPassed === null)))->toBe(['crawlable_content', 'h1', 'structured_data', 'sitemap', 'alt_image', 'broken_links', 'internal_links', 'robots_txt', 'page_speed'])
        ->and(array_keys(array_filter($checks, fn ($isPassed) => $isPassed === false)))->toBe(['extra_description', 'image'])
        ->and(collect($pageScore['areas'])->pluck('key')->all())->toBe(['content', 'structure', 'links', 'indexing', 'performance'])
        ->and(collect($pageScore['scores'])->pluck('score', 'key')->all())->toBe([
            'ai_discoverability' => 3,
            'seo'                => 6,
            'product_data'       => 5,
            'content_quality'    => 5,
        ])
        ->and($pageScore['passed'])->toBe(11)
        ->and($pageScore['score'])->toBe(50)
        ->and($pageScore['impact']['level'])->toBe('high')
        ->and($pageScore['last_crawl_at'])->toBeNull()
        ->and(route($pageScore['setting_route']['name'], $pageScore['setting_route']['parameters'], false))
        ->toBe("/org/{$this->organisation->slug}/shops/{$this->shop->slug}/catalogue/families/{$this->family->slug}?tab=edit_page&section=page_setting")
        ->and(route($pageScore['issues_route']['name'], $pageScore['issues_route']['parameters'], false))
        ->toBe("/org/{$this->organisation->slug}/shops/{$this->shop->slug}/catalogue/families/{$this->family->slug}?tab=edit_page&section=issues")
        ->and(collect($pageScore['areas'])->flatMap(fn (array $area) => $area['checks'])->where('is_crawl', true)->pluck('key')->all())
        ->toBe(['crawlable_content', 'h1', 'canonical_url', 'structured_data', 'sitemap', 'alt_image', 'broken_links', 'internal_links', 'robots_txt', 'page_speed'])
        ->and(collect($pageScore['steps'])->pluck('is_done', 'key')->all())->toBe([
            'created'     => true,
            'published'   => true,
            'seo_review'  => true,
            'implemented' => false,
        ])
        ->and(collect($pageScore['steps'])->map(fn (array $step) => $step['route'] ? route($step['route']['name'], $step['route']['parameters'], false) : null)->all())->toBe([
            null,
            null,
            "/org/{$this->organisation->slug}/shops/{$this->shop->slug}/catalogue/families/{$this->family->slug}?tab=edit_page&section=seo_review",
            "/org/{$this->organisation->slug}/shops/{$this->shop->slug}/catalogue/families/{$this->family->slug}?tab=edit_page&section=webmaster_validation",
        ]);
});

test('the latest finished site audit fails the checks it found issues for, broken links included', function () {
    $crawl = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $crawl->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now()]);

    $pageUrl   = 'https://ecom.test/page-score-family';
    $crawlPage = CrawlPage::create([
        'crawl_id'      => $crawl->id,
        'webpage_id'    => $this->webpage->id,
        'url'           => $pageUrl,
        'url_hash'      => md5($pageUrl),
        'status_code'   => 200,
        'is_in_sitemap' => true,
        'is_indexable'  => true,
    ]);
    $brokenPage = CrawlPage::create([
        'crawl_id'    => $crawl->id,
        'url'         => 'https://ecom.test/gone',
        'url_hash'    => md5('https://ecom.test/gone'),
        'status_code' => 404,
    ]);

    CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $crawlPage->id, 'type' => CrawlIssueTypeEnum::MISSING_H1, 'severity' => CrawlIssueTypeEnum::MISSING_H1->severity()]);
    CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $brokenPage->id, 'type' => CrawlIssueTypeEnum::HTTP_4XX, 'severity' => CrawlIssueTypeEnum::HTTP_4XX->severity(), 'details' => ['linked_from' => [$pageUrl]]]);

    $pageScore = GetFamilyPageScore::run($this->family->fresh());
    $checks    = pageScoreChecks($pageScore);

    expect(array_keys(array_filter($checks, fn ($isPassed) => $isPassed === null)))->toBe(['crawlable_content', 'structured_data', 'internal_links', 'robots_txt'])
        ->and(array_keys(array_filter($checks, fn ($isPassed) => $isPassed === false)))->toBe(['extra_description', 'h1', 'broken_links', 'image'])
        ->and($pageScore['passed'])->toBe(14)
        ->and($pageScore['score'])->toBe(64)
        ->and($pageScore['impact']['level'])->toBe('medium')
        ->and($pageScore['last_crawl_at'])->not->toBeNull()
        ->and($pageScore['steps'][2]['is_done'])->toBeFalse();
});

test('the issues tab groups the latest site audit findings by kind, most severe first, with the broken links from the page', function () {
    expect(GetFamilySeoIssues::run($this->family->fresh()))->toBe(['last_crawl_at' => null, 'total' => 0, 'groups' => []]);

    $crawl = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $crawl->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now()]);

    $pageUrl    = 'https://ecom.test/page-score-family';
    $crawlPage  = CrawlPage::create([
        'crawl_id'      => $crawl->id,
        'webpage_id'    => $this->webpage->id,
        'url'           => $pageUrl,
        'url_hash'      => md5($pageUrl),
        'status_code'   => 200,
        'is_in_sitemap' => true,
        'is_indexable'  => true,
    ]);
    $brokenPage = CrawlPage::create([
        'crawl_id'    => $crawl->id,
        'url'         => 'https://ecom.test/gone',
        'url_hash'    => md5('https://ecom.test/gone'),
        'status_code' => 404,
    ]);

    CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $crawlPage->id, 'type' => CrawlIssueTypeEnum::TITLE_TOO_SHORT, 'severity' => CrawlIssueTypeEnum::TITLE_TOO_SHORT->severity(), 'details' => ['title' => 'Family title', 'length' => 12]]);
    CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $crawlPage->id, 'type' => CrawlIssueTypeEnum::MULTIPLE_H1, 'severity' => CrawlIssueTypeEnum::MULTIPLE_H1->severity(), 'details' => ['h1_count' => 2]]);
    CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $brokenPage->id, 'type' => CrawlIssueTypeEnum::HTTP_4XX, 'severity' => CrawlIssueTypeEnum::HTTP_4XX->severity(), 'details' => ['linked_from' => [$pageUrl], 'status_code' => 404]]);

    $issues = GetFamilySeoIssues::run($this->family->fresh());

    expect($issues['total'])->toBe(3)
        ->and($issues['last_crawl_at'])->not->toBeNull()
        ->and(collect($issues['groups'])->pluck('key')->all())->toBe([GetFamilySeoIssues::BROKEN_LINKS, 'multiple_h1', 'title_too_short'])
        ->and($issues['groups'][0]['items'][0])->toMatchArray(['title' => 'Broken link', 'type' => 'http_4xx', 'severity' => 'error', 'url' => 'https://ecom.test/gone'])
        ->and($issues['groups'][1]['items'][0])->toMatchArray(['severity' => 'warning', 'details' => ['h1_count' => 2], 'url' => null]);
});

test('crawl page checks the family webpage alone and its findings stand in for the audit in the page score and issues', function () {
    Http::fake(['*' => Http::response(
        '<html><head><title>Short</title></head><body><h1>One</h1><h1>Two</h1><img src="a.png"></body></html>',
        200,
        ['Content-Type' => 'text/html; charset=UTF-8']
    )]);

    $check = CheckFamilyWebpage::run($this->webpage->fresh());

    expect(collect($check['issues'])->pluck('type')->all())->toBe(['images_without_alt', 'missing_canonical', 'title_too_short', 'missing_meta_description', 'multiple_h1', 'invalid_structured_data'])
        ->and(CheckFamilyWebpage::pageCheck($this->webpage->fresh()))->toBe($check);

    $pageScore = GetFamilyPageScore::run($this->family->fresh());
    $checks    = pageScoreChecks($pageScore);

    $notes = collect($pageScore['areas'])->flatMap(fn (array $area) => $area['checks'])->pluck('note', 'key');

    expect($pageScore['last_crawl_at'])->not->toBeNull()
        ->and($notes['meta_title'])->toBe('The title is shorter than 20 characters. It is 5 characters now.')
        ->and($notes['meta_description'])->toBe(CrawlIssueTypeEnum::descriptions()['missing_meta_description'])
        ->and($checks)->toMatchArray([
            'meta_title'       => true,
            'meta_description' => true,
            'h1'               => false,
            'canonical_url'    => false,
            'alt_image'        => false,
            'sitemap'          => true,
            'page_speed'       => true,
            'broken_links'     => true,
            'structured_data'  => false,
        ]);

    $issues = GetFamilySeoIssues::run($this->family->fresh());

    expect($issues['total'])->toBe(6)
        ->and($issues['last_crawl_at'])->toBe($pageScore['last_crawl_at'])
        ->and(collect($issues['groups'])->pluck('key')->all())->toContain('multiple_h1', 'title_too_short');
});

test('the break cache button beside crawl page is offered only to users who can edit the website', function () {
    $user                = createShop($this->organisation)[1];
    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    request()->setUserResolver(fn () => $user);

    try {
        actingAsUserWithOnlyPermissions($user, ["web.{$this->shop->id}.edit"]);

        expect(GetFamilyPageScore::run($this->family->fresh())['break_cache_route'])->toBe([
            'name'       => 'grp.models.webpage.break_cache',
            'parameters' => ['webpage' => $this->webpage->id],
            'method'     => 'post',
        ]);

        actingAsUserWithOnlyPermissions($user, []);

        expect(GetFamilyPageScore::run($this->family->fresh())['break_cache_route'])->toBeNull();
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
        request()->setUserResolver(fn () => null);
    }
});

test('crawl page breaks the webpage cache first and fetches the page past the cloudflare edge', function () {
    Http::fake(['*' => Http::response('<html><head><title>Electric Aroma Diffusers</title></head><body></body></html>', 200, ['Content-Type' => 'text/html'])]);
    BreakWebpageCache::shouldRun()->once()->withArgs(fn (Webpage $webpage) => $webpage->is($this->webpage));

    CheckFamilyWebpage::run($this->webpage->fresh());

    Http::assertSent(fn ($request) => $request->url() === 'https://ecom.test/page-score-family' && $request->header('User-Agent') === [CrawlWebsite::USER_AGENT]);
});

test('crawl page asks every page the webpage content links to, live, and the broken ones fail the check without a site audit', function () {
    Event::fake([BroadcastWebpageLinksChecked::class]);
    Http::fake([
        '*/gone'        => Http::response('Not found', 404),
        '*/menu-gone'   => Http::response('Not found', 404),
        '*/broken-down' => Http::response('Error', 503),
        '*/still-here'  => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        '*'             => Http::response(
            '<html><body><header><a href="/menu-gone">Menu</a></header><main><a href="/gone">Gone</a><a href="/gone#reviews">Gone again</a><a href="/broken-down?page=2">Down</a><a href="/still-here">Here</a><a href="/missing.png">Image</a><a href="https://elsewhere.test/gone">Elsewhere</a><a href="tel:123">Call</a></main><footer><a href="/menu-gone">Footer</a></footer></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        ),
    ]);

    $check = CheckFamilyWebpage::run($this->webpage->fresh(), 7);

    expect(collect($check['broken_links'])->map(fn (array $link) => [parse_url($link['url'], PHP_URL_PATH), $link['status_code']])->all())->toBe([['/gone', 404], ['/broken-down', 503]])
        ->and($check['links_state'])->toBe('done')
        ->and(CheckFamilyWebpage::linksCheck($this->webpage))->toBe(['webpage_id' => $this->webpage->id, 'is_checking' => false])
        ->and(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh()))['broken_links'])->toBeFalse();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'elsewhere.test') || str_ends_with($request->url(), '.png') || str_ends_with($request->url(), '/menu-gone'));
    Event::assertDispatched(BroadcastWebpageLinksChecked::class, fn (BroadcastWebpageLinksChecked $event) => $event->userId === 7 && $event->webpageId === $this->webpage->id && $event->brokenLinks === 2);

    $brokenLinks = collect(GetFamilySeoIssues::run($this->family->fresh())['groups'])->firstWhere('key', GetFamilySeoIssues::BROKEN_LINKS);

    expect(collect($brokenLinks['items'])->map(fn (array $item) => [$item['type'], parse_url($item['url'], PHP_URL_PATH)])->all())->toBe([['http_4xx', '/gone'], ['http_5xx', '/broken-down']]);
});

test('crawl page asks the images of the content too, and the issues tell the link text or the image alt and the text near it', function () {
    Http::fake([
        '*/gone'              => Http::response('Not found', 404),
        '*/missing.webp'      => Http::response('Not found', 404),
        '*/local-missing.jpg' => Http::response('Not found', 404),
        '*'                   => Http::response(
            '<html><body><header><img src="https://media.test/logo-gone.webp" alt="Logo"></header><main><a href="/gone">Bath bombs</a><div><a href="/gone"><img src="https://media.test/ok.webp" alt="Bath bomb"></a><p>Shop bath bombs</p></div><div><img src="https://media.test/missing.webp" alt="Lavender bath bomb"><p>Lavender bath bomb £3.50</p></div><img src="/local-missing.jpg"><img src="data:image/png;base64,AAAA" alt="Inline"></main></body></html>',
            200,
            ['Content-Type' => 'text/html']
        ),
    ]);

    CheckFamilyWebpage::run($this->webpage->fresh());

    $brokenLinks = collect(GetFamilySeoIssues::run($this->family->fresh())['groups'])->firstWhere('key', GetFamilySeoIssues::BROKEN_LINKS);

    expect(collect($brokenLinks['items'])->map(fn (array $item) => [$item['title'], parse_url($item['url'], PHP_URL_PATH), $item['places']])->all())->toBe([
        ['Broken link', '/gone', ['Link text: "Bath bombs"', 'Image link, alt: "Bath bomb", near "Shop bath bombs"']],
        ['Broken image', '/missing.webp', ['Image alt: "Lavender bath bomb", near "Lavender bath bomb £3.50"']],
        ['Broken image', '/local-missing.jpg', ['Image without alt text']],
    ]);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'logo-gone') || str_starts_with($request->url(), 'data:'));

    $productWebpage = $this->product->webpage ?? StoreProductWebpage::make()->action($this->product);
    forgetPageCheck($productWebpage);
    CheckProductWebpage::run($productWebpage->fresh());

    $productIssues = collect(GetProductWebpageAudit::run($productWebpage->fresh())['issue_groups'])->firstWhere('key', 'broken_links')['issues'];

    expect(collect($productIssues)->map(fn (array $issue) => [$issue['title'], parse_url($issue['found'], PHP_URL_PATH), $issue['places']])->all())->toBe([
        ['Link to a page answering with 404', '/gone', ['Link text: "Bath bombs"', 'Image link, alt: "Bath bomb", near "Shop bath bombs"']],
        ['Image answering with 404', '/missing.webp', ['Image alt: "Lavender bath bomb", near "Lavender bath bomb £3.50"']],
        ['Image answering with 404', '/local-missing.jpg', ['Image without alt text']],
    ]);
});

test('a link check started for an older page check leaves the newer one alone', function () {
    Http::fake(['*' => Http::response('<html><body></body></html>', 200, ['Content-Type' => 'text/html'])]);

    $check = CheckFamilyWebpage::run($this->webpage->fresh());

    expect(CheckWebpageLinks::run($this->webpage, '2026-01-01T00:00:00+00:00', ['https://ecom.test/gone']))->toBeNull()
        ->and(CheckFamilyWebpage::pageCheck($this->webpage->fresh()))->toBe($check);
});

test('crawl page runs one link check at a time per webpage', function () {
    Http::fake(['*' => Http::response('<html><body><a href="/other-page">Other</a></body></html>', 200, ['Content-Type' => 'text/html'])]);
    Cache::lock(CheckWebpageLinks::lockKey($this->webpage))->forceRelease();

    CheckFamilyWebpage::run($this->webpage->fresh());
    CheckFamilyWebpage::run($this->webpage->fresh());

    Queue::fake();

    CheckFamilyWebpage::run($this->webpage->fresh());

    expect(CheckFamilyWebpage::linksCheck($this->webpage->fresh())['is_checking'])->toBeTrue()
        ->and(fn () => CheckFamilyWebpage::run($this->webpage->fresh()))->toThrow(ValidationException::class);

    CheckWebpageLinks::assertPushedOn('long-high-priority', 1);
});

test('crawl page reads robots.txt, internal links and whether the description is in the html', function () {
    Http::fake([
        '*/robots.txt' => Http::response("User-agent: *\nDisallow: /page-score-family"),
        '*'            => Http::response(
            '<html><head><title>Family</title></head><body><h1>Family</h1><div><p>Top description</p></div><a href="/other-page">Other</a><a href="mailto:a@b.c">Mail</a></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        ),
    ]);

    CheckFamilyWebpage::run($this->webpage->fresh());

    expect(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh())))->toMatchArray([
        'robots_txt'        => false,
        'internal_links'    => true,
        'crawlable_content' => true,
    ]);
});

test('crawl page passes robots.txt and flags content only rendered by javascript', function () {
    Http::fake([
        '*/robots.txt' => Http::response("User-agent: *\nDisallow: /basket"),
        '*'            => Http::response(
            '<html><body><script data-page="app" type="application/json">{"description":"Top description"}</script><div id="app"></div><script>render("Top description")</script></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        ),
    ]);

    CheckFamilyWebpage::run($this->webpage->fresh());

    expect(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh())))->toMatchArray([
        'robots_txt'        => true,
        'internal_links'    => false,
        'crawlable_content' => false,
    ]);
});

test('crawlable content passes when the page shows the description without the h1 the iris blocks drop', function () {
    $this->family->updateQuietly(['description' => '<h1 class="description_title">Wholesale Backflow Burners&nbsp;</h1><p>Incense burners have a calming effect.</p>']);

    Http::fake([
        '*/robots.txt' => Http::response("User-agent: *\nDisallow: /basket"),
        '*'            => Http::response(
            '<html><body><h1>Backflow Burner</h1><!----><div><p>Incense burners have a calming effect.</p></div></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        ),
    ]);

    CheckFamilyWebpage::run($this->webpage->fresh());

    expect(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh()))['crawlable_content'])->toBeTrue();
});

test('crawl page ignores robots.txt groups of other bots whose name is part of ours', function () {
    Http::fake([
        '*/robots.txt' => Http::response("User-agent: *\nDisallow: /basket\n\nUser-agent: SemrushBot\nUser-agent: SiteAuditBot\nDisallow: /\n\nUser-agent:\nDisallow: /"),
        '*'            => Http::response('<html><body></body></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
    ]);

    CheckFamilyWebpage::run($this->webpage->fresh());

    expect(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh()))['robots_txt'])->toBeTrue();
});

test('crawl page on a product webpage passes robots.txt when only other bots are disallowed', function () {
    $webpage = $this->product->webpage ?? StoreProductWebpage::make()->action($this->product);

    Http::fake([
        '*/robots.txt' => Http::response("User-agent: *\nDisallow: /app/basket\n\nUser-agent: SiteAuditBot\nDisallow: /"),
        '*'            => Http::response('<html><body></body></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    CheckProductWebpage::run($webpage->fresh());

    expect(CheckProductWebpage::pageCheck($webpage->fresh())['is_allowed_by_robots_txt'])->toBeTrue();
});

test('a product meta title and description pass once filled in, with the length the crawl found in their note', function () {
    $webpage = $this->product->webpage ?? StoreProductWebpage::make()->action($this->product);
    $webpage->updateQuietly(['title' => 'Product title', 'description' => 'Product description']);
    forgetPageCheck($webpage);

    Http::fake(['*' => Http::response('<html><head><title>Short</title></head><body></body></html>', 200, ['Content-Type' => 'text/html'])]);
    CheckProductWebpage::run($webpage->fresh());

    $checks = collect(GetProductPageScore::run($this->product->fresh(), GetProductWebpageAudit::run($webpage->fresh()))['areas'])
        ->flatMap(fn (array $area) => $area['checks'])
        ->keyBy('key');

    expect($checks['meta_title'])->toMatchArray(['is_passed' => true, 'note' => 'The title is shorter than 20 characters. It is 5 characters now.'])
        ->and($checks['meta_description'])->toMatchArray(['is_passed' => true, 'note' => CrawlIssueTypeEnum::descriptions()['missing_meta_description']]);

    $webpage->updateQuietly(['title' => '']);

    expect(collect(GetProductPageScore::run($this->product->fresh(), GetProductWebpageAudit::run($webpage->fresh()))['areas'])
        ->flatMap(fn (array $area) => $area['checks'])
        ->firstWhere('key', 'meta_title')['is_passed'])->toBeFalse();
});

test('crawl page checks the structured data like the rich results test, rendering the page when the html has none', function () {
    $html = fn (array ...$jsonLd) => '<html><head><title>Family</title></head><body>'.implode('', array_map(fn (array $data) => '<script type="application/ld+json">'.json_encode($data).'</script>', $jsonLd)).'</body></html>';

    $breadcrumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'https://ecom.test/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Family'],
    ]];
    $collection = ['@context' => 'https://schema.org', '@graph' => [['@type' => 'CollectionPage', 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'item' => ['@type' => 'Product', 'name' => 'Candle', 'offers' => ['@type' => 'Offer', 'price' => '10.00', 'priceCurrency' => 'GBP', 'availability' => 'https://schema.org/InStock']]],
    ]]]]];

    $body = $html($breadcrumbs, $collection);
    Http::fake(function () use (&$body) {
        return Http::response($body, 200, ['Content-Type' => 'text/html']);
    });

    $check = CheckFamilyWebpage::run($this->webpage->fresh());

    expect($check['structured_data']['is_valid'])->toBeTrue()
        ->and(collect($check['structured_data']['items'])->pluck('type')->all())->toBe(['BreadcrumbList', 'Product'])
        ->and($check['structured_data']['items'][1]['warnings'])->toContain('Missing field "brand" in Product (optional)')
        ->and(collect($check['issues'])->pluck('type'))->not->toContain('invalid_structured_data')
        ->and(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh()))['structured_data'])->toBeTrue();

    $collection['@graph'][0]['mainEntity']['itemListElement'][0]['item']['offers']['price'] = '10,00';
    unset($breadcrumbs['itemListElement'][0]['item']);
    $body = $html($breadcrumbs, $collection).'<script type="application/ld+json">{oops</script>';

    $check = CheckFamilyWebpage::run($this->webpage->fresh());

    expect($check['structured_data']['is_valid'])->toBeFalse()
        ->and(collect($check['issues'])->firstWhere('type', 'invalid_structured_data')['details']['errors'])->toBe([
            'Unparsable structured data in 1 block(s)',
            'Missing field "item" in BreadcrumbList.itemListElement',
            'Invalid price format in Product.offers',
        ])
        ->and(pageScoreChecks(GetFamilyPageScore::run($this->family->fresh()))['structured_data'])->toBeFalse();

    RenderWebpageHtml::shouldRun()->with('https://ecom.test/page-score-family')->once()->andReturn($html($breadcrumbs + ['itemListElement' => []], ['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'Why?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Because']]]]));
    $body = '<html><body><div id="app"></div></body></html>';

    expect(collect(CheckFamilyWebpage::run($this->webpage->fresh())['structured_data']['items'])->pluck('type')->all())->toBe(['BreadcrumbList', 'FAQPage']);
});

test('crawl page on a product webpage feeds its structured data check and lists what fails', function () {
    $webpage = $this->product->webpage ?? StoreProductWebpage::make()->action($this->product);
    forgetPageCheck($webpage);

    expect(GetProductWebpageAudit::run($webpage->fresh())['checks']['structured_data']['is_passed'])->toBeNull();

    $page = fn (array $product) => '<html><head><title>Product</title></head><body><script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@type' => 'Product'] + $product).'</script></body></html>';

    $body = $page(['name' => 'Candle', 'offers' => ['@type' => 'Offer', 'price' => 10, 'priceCurrency' => 'GBP']]);
    Http::fake(function () use (&$body) {
        return Http::response($body, 200, ['Content-Type' => 'text/html']);
    });
    CheckProductWebpage::run($webpage->fresh());

    expect(GetProductWebpageAudit::run($webpage->fresh())['checks']['structured_data']['is_passed'])->toBeTrue();

    $body = $page(['name' => 'Candle']);
    CheckProductWebpage::run($webpage->fresh());
    $audit = GetProductWebpageAudit::run($webpage->fresh());

    expect($audit['checks']['structured_data']['is_passed'])->toBeFalse()
        ->and(collect($audit['issue_groups'])->firstWhere('key', 'other')['issues'])->toContain([
            'id'          => 'check-'.(count(CheckProductWebpage::pageCheck($webpage->fresh())['issues']) - 1),
            'title'       => 'Structured data not eligible for rich results',
            'description' => CrawlIssueTypeEnum::descriptions()['invalid_structured_data'],
            'severity'    => 'warning',
            'found'       => 'Either "offers", "review", "aggregateRating" should be specified in Product',
        ]);
});

test('a site audit started while the fetch budget is taken stays ready and asks again later', function () {
    Queue::fake();

    $busyCrawl = $this->website->crawls()->create([
        'type'        => CrawlTypeEnum::HTML,
        'state'       => CrawlStateEnum::RUNNING,
        'trigger'     => CrawlTriggerEnum::USER,
        'depth'       => 0,
        'concurrency' => 8,
        'running'     => true,
    ]);
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);

    AuditWebsite::run($audit);

    expect($audit->refresh()->state)->toBe(CrawlStateEnum::READY)
        ->and($audit->running)->toBeFalse();
    AuditWebsite::assertPushedWith(fn (Crawl $crawl, int $part, bool $untilFinished, int $waits) => $crawl->id === $audit->id && $part === 0 && $waits === 1);

    $busyCrawl->delete();
    $audit->delete();
});

test('stale crawl purge leaves a site audit waiting between parts and closes it only once abandoned', function () {
    $html    = $this->website->crawls()->create(['type' => CrawlTypeEnum::HTML, 'state' => CrawlStateEnum::RUNNING, 'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 1, 'running' => true]);
    $waiting = $this->website->crawls()->create(['type' => CrawlTypeEnum::AUDIT, 'state' => CrawlStateEnum::RUNNING, 'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 1, 'running' => true]);
    $lost    = $this->website->crawls()->create(['type' => CrawlTypeEnum::AUDIT, 'state' => CrawlStateEnum::RUNNING, 'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 1, 'running' => true]);
    Crawl::whereKey([$html->id, $waiting->id])->toBase()->update(['updated_at' => now()->subMinutes(20)]);
    Crawl::whereKey($lost->id)->toBase()->update(['updated_at' => now()->subMinutes(70)]);

    PurgeStaleCrawls::run();

    expect($html->refresh()->finish_reason)->toBe('stale')
        ->and($waiting->refresh()->running)->toBeTrue()
        ->and($lost->refresh()->running)->toBeFalse()
        ->and($lost->finish_reason)->toBe('interrupted');

    Crawl::whereKey([$html->id, $waiting->id, $lost->id])->delete();
});

test('a site audit waiting for a fetch slot keeps itself alive, and one whose wait was lost is closed so a new audit can start', function () {
    Queue::fake();

    $busyCrawl = $this->website->crawls()->create(['type' => CrawlTypeEnum::HTML, 'state' => CrawlStateEnum::RUNNING, 'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 8, 'running' => true]);
    $waiting   = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    Crawl::whereKey($waiting->id)->toBase()->update(['updated_at' => now()->subMinutes(70)]);

    AuditWebsite::run($waiting->refresh());

    expect(AuditWebsite::closeIfAbandoned($waiting->refresh()))->toBeFalse()
        ->and($waiting->state)->toBe(CrawlStateEnum::READY);

    Crawl::whereKey($waiting->id)->toBase()->update(['updated_at' => now()->subMinutes(70)]);

    expect(AuditWebsite::closeIfAbandoned($waiting->refresh()))->toBeTrue()
        ->and($waiting->refresh()->state)->toBe(CrawlStateEnum::FINISH)
        ->and($waiting->finish_reason)->toBe('interrupted');

    Crawl::whereKey([$busyCrawl->id, $waiting->id])->delete();
});

function siteAuditHtml(string $title, array $links = []): string
{
    return '<!doctype html><html><head><title>'.$title.'</title><meta name="description" content="A description long enough for the audit to leave it alone, well over seventy characters."></head><body><main><h1>'.$title.'</h1>'
        .implode('', array_map(fn (string $href) => '<a href="'.$href.'">'.$href.'</a>', $links)).'</main></body></html>';
}

function runSiteAudit(Website $website, array $pages): Crawl
{
    $baseUrl = AuditWebsite::publicBaseUrl($website);

    Http::fake(array_merge(
        [$baseUrl.'/robots.txt' => Http::response('', 404), $baseUrl.'/sitemap.xml' => Http::response('', 404)],
        collect($pages)->mapWithKeys(fn ($response, string $path) => [$baseUrl.$path => $response])->all(),
        ['*' => Http::response('', 404)]
    ));

    $audit = AuditWebsite::startFor($website, CrawlTriggerEnum::USER);

    return AuditWebsite::make()->handle($audit, untilFinished: true)->refresh();
}

test('a site audit asks a page that failed once more before reporting it, and tags every request so Sentry links its errors', function () {
    Sleep::fake();
    $baseUrl = AuditWebsite::publicBaseUrl($this->website);

    $audit = runSiteAudit($this->website, [
        '/'      => Http::response(siteAuditHtml('Home of the audit test shop', ['/flaky', '/broken', '/empty']), 200, ['Content-Type' => 'text/html']),
        '/flaky' => Http::sequence()->push('', 503)->push(siteAuditHtml('A page that failed once'), 200, ['Content-Type' => 'text/html']),
        '/broken' => Http::response('', 500),
        '/empty' => Http::response(siteAuditHtml('A page rendered without SSR'), 200, ['Content-Type' => 'text/html', 'X-Aiku-Ssr-Fallback' => '1']),
    ]);

    $statuses = CrawlPage::where('crawl_id', $audit->id)->pluck('status_code', 'url');
    $issues   = CrawlIssue::where('crawl_id', $audit->id)->get();
    $broken   = $issues->firstWhere('type', CrawlIssueTypeEnum::HTTP_5XX);

    expect($audit->finish_reason)->toBe('completed')
        ->and($audit->urls_processed)->toBe(4)
        ->and($statuses->get($baseUrl.'/flaky'))->toBe(200)
        ->and($statuses->get($baseUrl.'/broken'))->toBe(500)
        ->and($issues->where('type', CrawlIssueTypeEnum::HTTP_5XX))->toHaveCount(1)
        ->and($broken->details['sentry_url'])->toContain('site_audit%3A'.$audit->id)
        ->and($issues->where('type', CrawlIssueTypeEnum::SSR_FALLBACK))->toHaveCount(1);
    Http::assertSent(fn ($request) => $request->url() === $baseUrl.'/' && $request->header(AuditWebsite::AUDIT_HEADER) === [(string) $audit->id]);
    Http::assertSentCount(8);
    Sleep::assertSlept(fn ($duration) => $duration->totalMilliseconds > 0 && $duration->totalMilliseconds <= 250, $audit->concurrency === 1 ? 6 : 4);

    $audit->delete();
});

test('a site audit robots.txt keeps out of every page finishes as blocked and the site audit page says so', function () {
    $baseUrl = AuditWebsite::publicBaseUrl($this->website);
    Http::fake([$baseUrl.'/robots.txt' => Http::response("User-agent: *\nDisallow: /"), '*' => Http::response('', 404)]);

    $audit = AuditWebsite::make()->handle(AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER), untilFinished: true)->refresh();

    expect($audit->finish_reason)->toBe('blocked_by_robots')
        ->and(ShowSiteAudit::make()->handle($this->seoSite)['stopped'])->toMatchArray(['finish_reason' => 'blocked_by_robots', 'urls_processed' => 0]);

    $audit->delete();
});

test('a site audit whose part failed still gets the report of the pages it read', function () {
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::RUNNING, 'running' => true, 'urls_processed' => 2]);
    foreach (['https://ecom.test/' => 200, 'https://ecom.test/gone' => 404] as $url => $status) {
        CrawlPage::create(['crawl_id' => $audit->id, 'url' => $url, 'url_hash' => md5($url), 'status_code' => $status, 'link_depth' => $status === 200 ? 0 : 1, 'content_type' => 'text/html', 'is_indexable' => $status === 200]);
    }

    AuditWebsite::make()->jobFailed(new RuntimeException('worker lost'), $audit);

    $audit->refresh();
    $report = ShowSiteAudit::make()->handle($this->seoSite);

    expect($audit->finish_reason)->toBe('failed')
        ->and($audit->health_score)->not->toBeNull()
        ->and($audit->number_errors)->toBeGreaterThan(0)
        ->and($report['latest']['id'])->toBe($audit->id)
        ->and($report['stopped'])->toBeNull();

    $audit->delete();
});

test('the site audit pages list shows every page the latest audit read with its issues', function () {
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now(), 'health_score' => 50]);
    $page = CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/listed', 'url_hash' => md5('https://ecom.test/listed'), 'status_code' => 200, 'title' => 'Listed page', 'link_depth' => 2]);
    CrawlIssue::create(['crawl_id' => $audit->id, 'crawl_page_id' => $page->id, 'type' => CrawlIssueTypeEnum::MISSING_H1, 'severity' => CrawlIssueTypeEnum::MISSING_H1->severity()]);

    $rows = IndexSiteAuditPages::make()->handle($audit);

    expect($rows->total())->toBe(1)
        ->and($rows->first()->title)->toBe('Listed page')
        ->and((int) $rows->first()->issues)->toBe(1);

    $audit->delete();
});

test('asking webmasters to fix a site audit issue opens one task, and the first audit without the issue closes it', function () {
    $user  = createAdminGuest($this->organisation->group)->getUser();
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now(), 'health_score' => 50, 'finish_reason' => 'completed']);
    $page = CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/no-h1', 'url_hash' => md5('https://ecom.test/no-h1'), 'status_code' => 200]);
    CrawlIssue::create(['crawl_id' => $audit->id, 'crawl_page_id' => $page->id, 'type' => CrawlIssueTypeEnum::MISSING_H1, 'severity' => CrawlIssueTypeEnum::MISSING_H1->severity()]);

    $task  = AskWebmastersToFixSiteAuditIssue::make()->handle($this->website, CrawlIssueTypeEnum::MISSING_H1, $user);
    $again = AskWebmastersToFixSiteAuditIssue::make()->handle($this->website, CrawlIssueTypeEnum::MISSING_H1, $user);

    expect($again->id)->toBe($task->id)
        ->and($task->department)->toBe('webmaster')
        ->and($task->data)->toMatchArray(['kind' => 'site_audit_issue', 'issue_type' => 'missing_h1'])
        ->and(fn () => AskWebmastersToFixSiteAuditIssue::make()->handle($this->website, CrawlIssueTypeEnum::MULTIPLE_H1, $user))->toThrow(ValidationException::class);

    AskWebmastersToFixSiteAuditIssue::closeFixed($audit);
    expect($task->refresh()->status)->not->toBe(StaffTaskStatusEnum::DONE);

    $fixedAudit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    AskWebmastersToFixSiteAuditIssue::closeFixed($fixedAudit);
    expect($task->refresh()->status)->toBe(StaffTaskStatusEnum::DONE);

    Crawl::whereKey([$audit->id, $fixedAudit->id])->delete();
});

test('the most visited pages of a completed site audit are reviewed by AI and shown on the site audit page', function () {
    config(['services.openrouter.api_key' => 'test-key']);
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now(), 'health_score' => 90]);
    $home = CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/', 'url_hash' => md5('https://ecom.test/'), 'status_code' => 200, 'is_indexable' => true, 'link_depth' => 0, 'title' => 'Home']);
    CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/quiet', 'url_hash' => md5('https://ecom.test/quiet'), 'status_code' => 200, 'is_indexable' => true, 'link_depth' => 1]);
    DB::table('search_console_page_days')->where('website_id', $this->website->id)->delete();
    DB::table('search_console_page_days')->insert(['website_id' => $this->website->id, 'webpage_id' => $this->webpage->id, 'date' => now()->toDateString(), 'page_url' => 'https://ecom.test/family', 'page_url_hash' => md5('https://ecom.test/family'), 'clicks' => 7]);
    Http::fake([
        'https://ecom.test/'  => Http::response(siteAuditHtml('Home')),
        'openrouter.ai/*'     => Http::response(['choices' => [['message' => ['content' => json_encode(['score' => 40, 'summary' => 'Clear offer, thin text.', 'findings' => [['priority' => 'high', 'area' => 'content', 'finding' => 'Only 20 words', 'fix' => 'Write a paragraph']]])]]], 'usage' => ['cost' => 0.05]]),
    ]);
    $requestsBefore = SeoApiRequest::where('endpoint', 'site_audit_ai_review')->count();

    expect(ReviewSiteAuditPagesWithAi::run($audit))->toBe(1)
        ->and($home->refresh()->ai_review)->toMatchArray(['score' => 40, 'model' => ReviewSiteAuditPagesWithAi::MODEL])
        ->and(SeoApiRequest::where('endpoint', 'site_audit_ai_review')->count())->toBe($requestsBefore + 1)
        ->and(ShowSiteAudit::make()->handle($this->seoSite)['reviews'][0])->toMatchArray(['url' => 'https://ecom.test/', 'score' => 40, 'summary' => 'Clear offer, thin text.']);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'openrouter.ai') && $request['model'] === ReviewSiteAuditPagesWithAi::MODEL);

    $audit->delete();
});

test('a site audit keeps the last AI review of a page that reads the same, and pays again when it changed or the review is old', function () {
    config(['services.openrouter.api_key' => 'test-key']);
    DB::table('search_console_page_days')->where('website_id', $this->website->id)->delete();
    Http::fake([
        'https://ecom.test/' => Http::response(siteAuditHtml('Home')),
        'openrouter.ai/*'    => Http::response(['choices' => [['message' => ['content' => json_encode(['score' => 70, 'summary' => 'New review.', 'findings' => []])]]], 'usage' => ['cost' => 0.05]]),
    ]);
    $auditedHome = function (array $attributes = []) {
        $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
        $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now()]);

        return CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/', 'url_hash' => md5('https://ecom.test/'), 'status_code' => 200, 'is_indexable' => true, 'link_depth' => 0, 'title' => 'Home', 'content_hash' => md5('same text'), ...$attributes]);
    };
    $review   = fn (int $daysAgo) => ['score' => 40, 'summary' => 'Old review.', 'findings' => [], 'model' => ReviewSiteAuditPagesWithAi::MODEL, 'reviewed_at' => now()->subDays($daysAgo)->toIso8601String()];
    $reviewed = $auditedHome(['ai_review' => $review(7)]);

    $same = $auditedHome();
    expect(ReviewSiteAuditPagesWithAi::run(Crawl::find($same->crawl_id)))->toBe(0)
        ->and($same->refresh()->ai_review)->toEqual($reviewed->refresh()->ai_review);
    Http::assertNothingSent();

    foreach ([['content_hash' => md5('other text')], ['title' => 'New title'], ['meta_description' => 'New description'], ['h1' => 'New heading']] as $change) {
        $changed = $auditedHome($change);
        expect(ReviewSiteAuditPagesWithAi::run(Crawl::find($changed->crawl_id)))->toBe(1)
            ->and($changed->refresh()->ai_review['summary'])->toBe('New review.');
    }

    $reviewed->update(['ai_review' => $review(29)]);
    $same->update(['ai_review' => $review(29)]);
    $stale = $auditedHome();
    expect(ReviewSiteAuditPagesWithAi::run(Crawl::find($stale->crawl_id)))->toBe(1)
        ->and($stale->refresh()->ai_review['summary'])->toBe('New review.');
});

test('the AI reviews of a site audit nobody waits for go out as one half price batch, and a page the batch does not answer is asked for directly', function () {
    config(['services.openrouter.api_key' => 'test-key']);
    DB::table('search_console_page_days')->where('website_id', $this->website->id)->delete();
    $answer  = fn (string $summary) => ['choices' => [['message' => ['content' => json_encode(['score' => 70, 'summary' => $summary, 'findings' => []])]]], 'usage' => ['cost' => 0.05]];
    $audited = function () {
        $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::COMMAND);
        $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now()]);
        $pages = collect(['a', 'b'])->map(fn (string $path) => CrawlPage::create(['crawl_id' => $audit->id, 'webpage_id' => $path === 'a' ? $this->webpage->id : null, 'url' => "https://ecom.test/$path", 'url_hash' => md5("https://ecom.test/$path"), 'status_code' => 200, 'is_indexable' => true, 'link_depth' => 0, 'title' => $path]));

        return [$audit, ...$pages];
    };
    $batch = ['status' => 'in_progress'];
    $sent  = 202;
    Http::fake([
        'https://ecom.test/*'                   => Http::response(siteAuditHtml('Page')),
        'openrouter.ai/api/v1/batches/*'        => function () use (&$batch) {
            return Http::response($batch);
        },
        'openrouter.ai/api/v1/batches'          => function () use (&$sent) {
            return Http::response($sent === 202 ? ['id' => 'batch-1'] : ['error' => ['message' => 'No batch']], $sent);
        },
        'openrouter.ai/api/v1/chat/completions' => Http::response($answer('Asked directly.')),
    ]);
    $direct = fn () => Http::recorded(fn ($request) => str_ends_with($request->url(), 'chat/completions'))->count();

    [$audit, $first, $second] = $audited();
    expect(ReviewSiteAuditPagesWithAi::run($audit))->toBe(0)
        ->and($audit->refresh()->ai_review_batch_id)->toBe('batch-1')
        ->and($direct())->toBe(0);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/batches') && $request['model'] === ReviewSiteAuditPagesWithAi::MODEL && collect($request['requests'])->pluck('custom_id')->sort()->values()->all() === [(string) $first->id, (string) $second->id] && $request['requests'][0]['body']['max_tokens'] === 8000);

    $this->artisan('crawl:collect-ai-reviews')->assertSuccessful();
    expect($audit->refresh()->ai_review_batch_id)->toBe('batch-1')
        ->and($first->refresh()->ai_review)->toBeNull();

    $batch = ['status' => 'completed', 'results' => null];
    expect(ReviewSiteAuditPagesWithAi::run($audit, 'batch-1'))->toBe(0)
        ->and(ReviewSiteAuditPagesWithAi::run($audit->refresh()))->toBe(0)
        ->and($audit->refresh()->ai_review_batch_id)->toBe('batch-1')
        ->and($direct())->toBe(0)
        ->and(Http::recorded(fn ($request) => str_ends_with($request->url(), '/batches'))->count())->toBe(1);

    $logged = SeoApiRequest::where('endpoint', 'site_audit_ai_review')->max('id') ?? 0;
    $batch  = ['status' => 'completed', 'usage' => ['cost' => 0, 'is_byok' => true, 'cost_details' => ['upstream_inference_cost' => 0.06]], 'results' => [
        ['custom_id' => (string) $second->id, 'response' => null, 'error' => ['message' => 'Overloaded']],
        ['custom_id' => (string) $first->id, 'response' => ['status_code' => 200, 'body' => $answer('From the batch.')], 'error' => null],
    ]];
    $this->artisan('crawl:collect-ai-reviews')->assertSuccessful();
    expect($audit->refresh()->ai_review_batch_id)->toBeNull()
        ->and($first->refresh()->ai_review['summary'])->toBe('From the batch.')
        ->and($second->refresh()->ai_review['summary'])->toBe('Asked directly.')
        ->and($direct())->toBe(1)
        ->and((float) SeoApiRequest::where('endpoint', 'site_audit_ai_review')->where('id', '>', $logged)->sum('cost'))->toEqualWithDelta(0.11, 0.0001)
        ->and(ReviewSiteAuditPagesWithAi::run($audit, 'batch-1'))->toBe(0)
        ->and($direct())->toBe(1);

    [$failedAudit, $third, $fourth] = $audited();
    ReviewSiteAuditPagesWithAi::run($failedAudit);
    $batch = ['status' => 'failed', 'error' => ['message' => 'Rejected'], 'results' => null];
    expect(ReviewSiteAuditPagesWithAi::run($failedAudit->refresh(), 'batch-1'))->toBe(2)
        ->and($third->refresh()->ai_review['summary'])->toBe('Asked directly.');

    [$partAudit, $answered, $missing] = $audited();
    ReviewSiteAuditPagesWithAi::run($partAudit);
    $batch = ['status' => 'expired', 'request_counts' => ['total' => 2], 'usage' => ['cost' => 0.03], 'results' => [['custom_id' => (string) $answered->id, 'response' => ['body' => $answer('From the batch.')]]]];
    expect(ReviewSiteAuditPagesWithAi::run($partAudit->refresh(), 'batch-1'))->toBe(2)
        ->and($answered->refresh()->ai_review['summary'])->toBe('From the batch.')
        ->and($missing->refresh()->ai_review['summary'])->toBe('Asked directly.');

    [$stuckAudit, $stuck] = $audited();
    ReviewSiteAuditPagesWithAi::run($stuckAudit);
    $batch = ['status' => 'in_progress'];
    $this->travel(49)->hours();
    expect(ReviewSiteAuditPagesWithAi::run($stuckAudit->refresh(), 'batch-1'))->toBe(2)
        ->and($stuckAudit->refresh()->ai_review_batch_id)->toBeNull()
        ->and($stuck->refresh()->ai_review['summary'])->toBe('Asked directly.');
    $this->travelBack();

    $sent                    = 400;
    [$refusedAudit, $fifth] = $audited();
    expect(ReviewSiteAuditPagesWithAi::run($refusedAudit))->toBe(2)
        ->and($refusedAudit->refresh()->ai_review_batch_id)->toBeNull()
        ->and($fifth->refresh()->ai_review['summary'])->toBe('Asked directly.');
});

test('a site audit AI review cut off at the token limit is logged as cut off, not as a bad answer', function () {
    config(['services.openrouter.api_key' => 'test-key']);
    $audit = AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now(), 'health_score' => 90]);
    $home = CrawlPage::create(['crawl_id' => $audit->id, 'url' => 'https://ecom.test/', 'url_hash' => md5('https://ecom.test/'), 'status_code' => 200, 'is_indexable' => true, 'link_depth' => 0, 'title' => 'Home']);
    DB::table('search_console_page_days')->where('website_id', $this->website->id)->delete();
    Http::fake([
        'https://ecom.test/' => Http::response(siteAuditHtml('Home')),
        'openrouter.ai/*'    => Http::response(['choices' => [['message' => ['content' => "```json\n{\"score\": 50, \"summary\": \"Clear topic, but the copy is about"], 'finish_reason' => 'length']], 'usage' => ['cost' => 0.05]]),
    ]);

    expect(ReviewSiteAuditPagesWithAi::run($audit))->toBe(0)
        ->and($home->refresh()->ai_review)->toBeNull()
        ->and(SeoApiRequest::where('endpoint', 'site_audit_ai_review')->latest('id')->value('error'))->toStartWith('The answer was cut off at 8000 tokens');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'openrouter.ai') && $request['max_tokens'] === 8000);

    $audit->delete();
});

test('a storefront request from a site audit tags its Sentry events with the audit', function () {
    $hub = SentrySdk::getCurrentHub();
    $hub->pushScope();

    $request = Request::create('/');
    $request->headers->set(AuditWebsite::AUDIT_HEADER, '41811');
    (new TagSentryWithSiteAudit())->handle($request, fn () => response(''));

    $event = SentryEvent::createEvent();
    $hub->configureScope(function (Scope $scope) use (&$event) {
        $event = $scope->applyToEvent($event);
    });
    $hub->popScope();

    expect($event->getTags())->toMatchArray(['site_audit' => '41811']);
});

function auditedCleanFamilyPage(Website $website, Webpage $webpage): Crawl
{
    $audit = AuditWebsite::startFor($website, CrawlTriggerEnum::USER);
    $audit->update(['state' => CrawlStateEnum::FINISH, 'end_at' => now()]);
    CrawlPage::create(['crawl_id' => $audit->id, 'webpage_id' => $webpage->id, 'url' => 'https://ecom.test/page-score-family', 'url_hash' => md5('https://ecom.test/page-score-family'), 'status_code' => 200, 'is_indexable' => true]);

    return $audit;
}

test('the webmaster score counts only the checks a webmaster fixes, and a page is credited once, the first time it reaches 100 after failing', function () {
    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::ACTIVE]);
    FamilyPageScore::where('product_category_id', $this->family->id)->delete();

    $pageScore = GetFamilyPageScore::run($this->family->fresh());
    $labels    = GetFamilyPageScore::webmasterCheckLabels();
    $save      = fn () => SaveFamilyPageScore::run($this->family->fresh());

    expect(collect($pageScore['areas'])->flatMap(fn (array $area) => $area['checks'])->where('is_webmaster', true)->pluck('label', 'key')->all())->toEqualCanonicalizing($labels)
        ->and($pageScore['webmaster_score'])->toBe(62);

    $saved = $save();

    expect($saved->score)->toBe(50)
        ->and($saved->webmaster_score)->toBe(62)
        ->and($saved->shop_id)->toBe($this->shop->id)
        ->and(array_values(array_intersect($saved->failed_checks, array_keys($labels))))->toBe(['extra_description', 'h1', 'alt_image'])
        ->and($saved->failed_checks)->toContain('image', 'robots_txt')
        ->and($saved->is_active)->toBeTrue()
        ->and($saved->was_below_100)->toBeTrue()
        ->and($saved->webmaster_first_100_at)->toBeNull()
        ->and($saved->webmaster_reached_100_at)->toBeNull();

    $this->family->updateQuietly(['description_extra' => '<p>More about the family</p>']);
    $audit = auditedCleanFamilyPage($this->website, $this->webpage);

    $this->travelTo(now()->addHour());
    $reached = SaveFamilyPageScore::make()->scored($this->family->fresh());
    $saved   = FamilyPageScore::where('product_category_id', $this->family->id)->sole();

    expect($reached['webmaster_score'])->toBe(100)
        ->and($saved->webmaster_score)->toBe(100)
        ->and($saved->score)->toBeLessThan(100)
        ->and($saved->webmaster_reached_100_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($saved->webmaster_first_100_at->eq($saved->webmaster_reached_100_at))->toBeTrue();

    $reachedAt = $saved->webmaster_reached_100_at;

    $this->travelTo(now()->addHour());
    $this->family->updateQuietly(['faq' => []]);
    $dropped = $save();

    $this->travelTo(now()->addHour());
    $this->family->updateQuietly(['faq' => [['question' => 'Why?', 'answer' => 'Because']]]);
    $back = $save();

    expect($dropped->webmaster_score)->toBe(87)
        ->and($dropped->webmaster_reached_100_at->eq($reachedAt))->toBeTrue()
        ->and($back->webmaster_score)->toBe(100)
        ->and($back->webmaster_reached_100_at->eq($reachedAt))->toBeTrue();

    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::DISCONTINUED]);
    $discontinued = $save();
    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::ACTIVE]);
    $this->webpage->updateQuietly(['state' => WebpageStateEnum::CLOSED]);
    $closed = $save();
    $this->webpage->updateQuietly(['state' => WebpageStateEnum::LIVE]);
    $live = $save();

    expect($discontinued->is_active)->toBeFalse()
        ->and($discontinued->webmaster_reached_100_at->eq($reachedAt))->toBeTrue()
        ->and($closed->is_active)->toBeFalse()
        ->and($closed->webmaster_score)->toBe(100)
        ->and($live->is_active)->toBeTrue()
        ->and($live->webmaster_reached_100_at->eq($reachedAt))->toBeTrue()
        ->and(FamilyPageScore::where('product_category_id', $this->family->id)->count())->toBe(1);

    FamilyPageScore::where('product_category_id', $this->family->id)->delete();
    $alreadyThere = $save();
    $this->family->updateQuietly(['faq' => []]);
    $save();
    $this->family->updateQuietly(['faq' => [['question' => 'Why?', 'answer' => 'Because']]]);
    $backAgain = $save();

    expect($alreadyThere->webmaster_score)->toBe(100)
        ->and($alreadyThere->webmaster_first_100_at)->not->toBeNull()
        ->and($alreadyThere->webmaster_reached_100_at)->toBeNull()
        ->and($backAgain->webmaster_score)->toBe(100)
        ->and($backAgain->was_below_100)->toBeTrue()
        ->and($backAgain->webmaster_reached_100_at)->toBeNull();

    FamilyPageScore::where('product_category_id', $this->family->id)->delete();
    $audit->delete();
    $notCrawled = $save();
    $audit      = auditedCleanFamilyPage($this->website, $this->webpage);
    $crawled    = $save();

    expect($notCrawled->webmaster_score)->toBe(75)
        ->and($notCrawled->was_below_100)->toBeFalse()
        ->and($crawled->webmaster_score)->toBe(100)
        ->and($crawled->webmaster_first_100_at)->not->toBeNull()
        ->and($crawled->webmaster_reached_100_at)->toBeNull();

    CrawlPage::where('crawl_id', $audit->id)->update(['status_code' => 503]);
    $unread = GetFamilyPageScore::run($this->family->fresh());
    CrawlPage::where('crawl_id', $audit->id)->update(['status_code' => 200, 'is_indexable' => false]);
    $hidden = GetFamilyPageScore::run($this->family->fresh());

    expect(pageScoreChecks($unread))->toMatchArray(['h1' => null, 'alt_image' => null])
        ->and($unread['webmaster_score'])->toBe(75)
        ->and(pageScoreChecks($hidden))->toMatchArray(['h1' => null, 'alt_image' => true])
        ->and($hidden['webmaster_score'])->toBe(87);

    $audit->delete();
});

test('the scores of a shop are saved with the sales the list is sorted by, and a month is kept every night and sealed once it has passed', function () {
    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::ACTIVE]);
    FamilyPageScore::where('shop_id', $this->shop->id)->delete();
    FamilyPageScoreMonth::where('shop_id', $this->shop->id)->delete();

    $this->travelTo(Carbon::parse('2027-01-20 10:00:00'));

    $series = ProductCategoryTimeSeries::firstOrCreate(['product_category_id' => $this->family->id, 'frequency' => TimeSeriesFrequencyEnum::DAILY], ['type' => 'family']);
    ProductCategoryTimeSeriesRecord::where('product_category_time_series_id', $series->id)->delete();
    foreach (['2027-01-10' => 120.5, '2026-06-01' => 30, '2025-12-01' => 999] as $day => $sales) {
        ProductCategoryTimeSeriesRecord::create(['product_category_time_series_id' => $series->id, 'type' => 'F', 'frequency' => 'D', 'period' => $day, 'from' => $day, 'to' => $day, 'sales_external' => $sales]);
    }

    $gone = FamilyPageScore::create(['product_category_id' => $this->product->department_id, 'shop_id' => $this->shop->id, 'score' => 10, 'webmaster_score' => 10, 'failed_checks' => []]);
    $month = fn (string $month) => FamilyPageScoreMonth::where('shop_id', $this->shop->id)->where('month', $month)->sole();

    $pages = SaveShopFamilyPageScores::run($this->shop);

    expect($pages)->toBeGreaterThanOrEqual(1)
        ->and($gone->fresh()->is_active)->toBeFalse()
        ->and((float)FamilyPageScore::where('product_category_id', $this->family->id)->sole()->sales_1y)->toBe(150.5)
        ->and($month('2027-01-01'))->toMatchArray(['pages' => $pages, 'pages_reached_100' => 0, 'closed_at' => null]);

    $this->family->updateQuietly(['description_extra' => '<p>More about the family</p>']);
    $audit = auditedCleanFamilyPage($this->website, $this->webpage);
    $this->travelTo(Carbon::parse('2027-01-25 10:00:00'));
    SaveShopFamilyPageScores::run($this->shop);

    $figures = IndexFamilyPageScores::make()->monthFigures($this->shop);

    expect($figures['months'])->toHaveCount(0)
        ->and($figures['current'])->toMatchArray(['month' => '2027-01-01', 'pages' => $pages, 'pages_reached_100' => 1])
        ->and($figures['current']['reached_pages'][0])->toMatchArray(['id' => $this->family->id, 'code' => $this->family->code, 'webmaster_score' => 100])
        ->and($month('2027-01-01')->pages_reached_100)->toBe(1);

    $this->travelTo(Carbon::parse('2027-02-01 00:15:00'));
    SaveShopFamilyPageScores::run($this->shop);

    $january = $month('2027-01-01');

    expect($january->closed_at->toDateTimeString())->toBe('2027-02-01 00:15:00')
        ->and($january->pages)->toBe($pages)
        ->and($january->pages_at_100)->toBe($figures['current']['pages_at_100'])
        ->and($january->pages_reached_100)->toBe(1)
        ->and($january->reached_pages[0]['code'])->toBe($this->family->code)
        ->and($month('2027-02-01')->closed_at)->toBeNull();

    $this->family->updateQuietly(['faq' => []]);
    $this->travelTo(Carbon::parse('2027-02-02 00:15:00'));
    SaveShopFamilyPageScores::run($this->shop);
    $this->family->updateQuietly(['faq' => [['question' => 'Why?', 'answer' => 'Because']]]);
    $this->travelTo(Carbon::parse('2027-02-03 00:15:00'));
    SaveShopFamilyPageScores::run($this->shop);

    $figures = IndexFamilyPageScores::make()->monthFigures($this->shop);

    expect($month('2027-01-01')->only(['pages', 'pages_at_100', 'pages_reached_100', 'reached_pages', 'closed_at']))->toEqual($january->only(['pages', 'pages_at_100', 'pages_reached_100', 'reached_pages', 'closed_at']))
        ->and($figures['months'])->toHaveCount(1)
        ->and($figures['months'][0]['month'])->toBe('2027-01-01')
        ->and($figures['current'])->toMatchArray(['month' => '2027-02-01', 'pages_reached_100' => 0, 'pages_at_100' => $january->pages_at_100]);

    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::DISCONTINUED]);
    $this->travelTo(Carbon::parse('2027-03-05 00:15:00'));
    SaveShopFamilyPageScores::run($this->shop);

    $february = $month('2027-02-01');
    $this->travelTo(Carbon::parse('2027-05-10 00:15:00'));
    SaveShopFamilyPageScores::run($this->shop);

    expect($february->closed_at)->not->toBeNull()
        ->and($month('2027-03-01')->closed_at)->not->toBeNull()
        ->and(FamilyPageScoreMonth::where('shop_id', $this->shop->id)->whereNull('closed_at')->pluck('month')->map->toDateString()->all())->toBe(['2027-05-01'])
        ->and($february->pages)->toBe($pages)
        ->and($february->pages_at_100)->toBe($january->pages_at_100)
        ->and($february->pages_reached_100)->toBe(0)
        ->and($month('2027-03-01')->pages)->toBe($pages - 1);

    $audit->delete();
});

test('a family whose page score cannot be worked out is reported and does not stop the month of its shop from being saved', function () {
    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::ACTIVE]);
    FamilyPageScoreMonth::where('shop_id', $this->shop->id)->delete();
    SaveFamilyPageScore::run($this->family->fresh());

    Exceptions::fake();
    SaveFamilyPageScore::shouldRun()->andThrow(new RuntimeException('A page that cannot be scored'));

    SaveShopFamilyPageScores::run($this->shop);

    Exceptions::assertReported(RuntimeException::class);
    expect(FamilyPageScoreMonth::where('shop_id', $this->shop->id)->whereNull('closed_at')->count())->toBe(1)
        ->and(FamilyPageScore::where('product_category_id', $this->family->id)->sole()->is_active)->toBeTrue();
});

test('the page scores list of a shop shows the bestsellers first with the webmaster checks still to fix, and filters by failing check', function () {
    $this->family->updateQuietly(['state' => ProductCategoryStateEnum::ACTIVE]);
    FamilyPageScore::where('shop_id', $this->shop->id)->delete();
    SaveFamilyPageScore::run($this->family->fresh());
    FamilyPageScore::where('product_category_id', $this->family->id)->update(['sales_1y' => 500]);

    $other = FamilyPageScore::create(['product_category_id' => $this->product->department_id, 'shop_id' => $this->shop->id, 'score' => 90, 'webmaster_score' => 100, 'failed_checks' => ['robots_txt'], 'sales_1y' => 900]);

    $rows = IndexFamilyPageScores::make()->handle($this->shop);

    expect($rows->total())->toBe(2)
        ->and($rows->items()[0])->toMatchArray(['webmaster_score' => 100, 'failed_checks' => [], 'other_failed' => 1])
        ->and($rows->items()[1])->toMatchArray(['code' => $this->family->code, 'webmaster_score' => 62, 'sales_1y' => 500.0, 'failed_checks' => ['Extra description', 'H1', 'Alt image']])
        ->and(route($rows->items()[1]['family_route']['name'], $rows->items()[1]['family_route']['parameters'], false))
        ->toBe("/org/{$this->organisation->slug}/shops/{$this->shop->slug}/catalogue/families/{$this->family->slug}?tab=edit_page");

    request()->merge(['elements' => ['check' => 'h1']]);
    $failingH1 = IndexFamilyPageScores::make()->handle($this->shop);
    request()->merge(['elements' => ['check' => 'meta_title']]);
    $failingTitle = IndexFamilyPageScores::make()->handle($this->shop);
    request()->replace([]);

    $other->update(['is_active' => false]);

    expect($failingH1->total())->toBe(1)
        ->and($failingH1->items()[0]['code'])->toBe($this->family->code)
        ->and($failingTitle->total())->toBe(0)
        ->and(IndexFamilyPageScores::make()->handle($this->shop)->total())->toBe(1);

    $other->delete();
});

test('a completed site audit queues saving the family page scores of its shop', function () {
    Sleep::fake();
    Queue::fake();

    $audit = runSiteAudit($this->website, ['/' => Http::response(siteAuditHtml('Home of the audit test shop'), 200, ['Content-Type' => 'text/html'])]);

    expect($audit->finish_reason)->toBe('completed');
    SaveShopFamilyPageScores::assertPushedWith(fn (?Shop $shop) => $shop?->id === $this->shop->id);

    $audit->delete();
});
