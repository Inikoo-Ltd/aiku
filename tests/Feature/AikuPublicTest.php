<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 23 Aug 2026 14:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\UI\AikuPublic\BlogPosts;
use App\Actions\UI\AikuPublic\IndexNotesInTypesense;
use App\Actions\UI\AikuPublic\PingIndexNow;
use App\Actions\UI\AikuPublic\ShowDoc;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\get;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->host = 'http://'.config('app.domain');
    cache()->put('aiku_public_article_commit_dates', ['anatomy-of-a-deploy' => '2026-08-19T10:00:00+08:00'], 600);
});

test('home renders server side with drawings and latest notes', function () {
    $response = get($this->host.'/');

    $response->assertOk()
        ->assertSee('open source operating system for commerce', false)
        ->assertSee('draw-dashboard.svg', false)
        ->assertSee(BlogPosts::all()->first()['title']);
});

test('blog index paginates twenty per page, newest first', function () {
    $all = BlogPosts::all();
    $first = get($this->host.'/blog')->assertOk();
    $all->take(20)->each(fn (array $post) => $first->assertSee(route('aiku-public.blog.show', $post['slug']), false));

    if ($all->count() > 20) {
        $first->assertSee('Older notes', false)->assertDontSee(route('aiku-public.blog.show', $all->last()['slug']), false);
        get($this->host.'/blog?page=2')->assertOk()->assertSee(route('aiku-public.blog.show', $all[20]['slug']), false);
    }

    get($this->host.'/blog?page=999')->assertOk()->assertSee(route('aiku-public.blog.show', $all->last()['slug']), false);
});

test('blog index filters by tag and ignores unknown tags', function () {
    $first = BlogPosts::all()->first();
    $tag = $first['tags'][0];
    $count = BlogPosts::all()->filter(fn (array $post) => in_array($tag, $post['tags'], true))->count();

    get($this->host.'/blog?tag='.$tag)
        ->assertOk()
        ->assertSee(route('aiku-public.blog.show', $first['slug']), false)
        ->assertSee('#'.$tag.' <span>'.$count.'</span>', false);

    $response = get($this->host.'/blog?tag=nope');
    $response->assertOk();
    BlogPosts::all()->take(20)->each(fn (array $post) => $response->assertSee(route('aiku-public.blog.show', $post['slug']), false));
});

test('blog index searches title, summary and body', function () {
    $first = BlogPosts::all()->first();
    $word = collect(preg_split('/\W+/', $first['title']))->filter(fn ($w) => mb_strlen($w) > 5)->first();

    get($this->host.'/blog?q='.urlencode($word))->assertOk()->assertSee(route('aiku-public.blog.show', $first['slug']), false);
    get($this->host.'/blog?q=zzqqxxnothing')->assertOk()->assertSee('Nothing matches', false);
});

test('blog post renders markdown and structured data', function () {
    $post = BlogPosts::all()->first();

    get($this->host.'/blog/'.$post['slug'])
        ->assertOk()
        ->assertSee('<h2>', false)
        ->assertSee('"@type":"BlogPosting"', false)
        ->assertSee($post['title'], false);
});

test('renamed slugs redirect permanently', function () {
    get($this->host.'/blog/an-mcp-server-for-a-whole-business')->assertRedirect(route('aiku-public.blog.show', 'rag-is-dead-give-the-model-the-tools'))->assertStatus(301);
    get($this->host.'/docs/staff-chat-es')->assertRedirect(route('aiku-public.docs.show', 'verba-es'))->assertStatus(301);
});

test('unknown post is 404 and slug is validated', function () {
    get($this->host.'/blog/does-not-exist')->assertNotFound();
    expect(BlogPosts::find('../../.env'))->toBeNull();
});

test('sitemap and robots are served', function () {
    get($this->host.'/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.route('aiku-public.blog.index').'</loc>', false);

    get($this->host.'/robots.txt')
        ->assertOk()
        ->assertSee('Sitemap: '.route('aiku-public.sitemap'), false);
});

test('the bot page in our crawler user agent is served, listed in the sitemap, and its robots.txt example stops the crawler', function () {
    $response = get($this->host.'/bot')->assertOk()->assertSee('AikuSiteAuditBot/1.0 (+https://aiku.io/bot)', false);

    preg_match('/<pre><code>(User-agent: AikuSiteAuditBot\nDisallow: \/)<\/code><\/pre>/', $response->getContent(), $example);
    $robots = App\Services\SiteAudit\RobotsTxt::parse($example[1], 'AikuSiteAuditBot');

    expect($robots->isAllowed('/'))->toBeFalse()
        ->and($robots->isAllowed('/any/page'))->toBeFalse();

    get($this->host.'/sitemap.xml')->assertSee('<loc>'.route('aiku-public.bot').'</loc>', false);
});

test('search.json returns hits for a word from the first post title', function () {
    try {
        (new IndexNotesInTypesense())->handle();
    } catch (Throwable) {
    }

    $first = BlogPosts::all()->first();
    $word = collect(preg_split('/\W+/', $first['title']))->filter(fn ($w) => mb_strlen($w) > 5)->first();

    $response = get($this->host.'/blog/search.json?q='.urlencode($word))->assertOk();
    $response->assertJsonStructure(['hits', 'found', 'engine']);
    expect($response->json('hits'))->not->toBeEmpty();
    expect(collect($response->json('hits'))->pluck('slug'))->toContain($first['slug']);
    expect(collect($response->json('hits'))->firstWhere('slug', $first['slug'])['url'])
        ->toBe(route('aiku-public.blog.show', $first['slug']));
});

test('search.json returns empty for a query shorter than 2 characters', function () {
    get($this->host.'/blog/search.json?q=a')
        ->assertOk()
        ->assertJson(['hits' => [], 'found' => 0]);
});

test('feed.xml lists every note with link, date and categories', function () {
    $all = BlogPosts::all();
    $response = get($this->host.'/feed.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')
        ->assertSee('<rss version="2.0"', false);

    $all->each(fn (array $post) => $response->assertSee('<link>'.route('aiku-public.blog.show', $post['slug']).'</link>', false));
    $first = $all->first();
    $response->assertSee('<pubDate>'.$first['date']->toRssString().'</pubDate>', false)
        ->assertSee('<category>'.$first['tags'][0].'</category>', false);
    expect(simplexml_load_string($response->getContent()))->not->toBeFalse();

    get($this->host.'/')->assertSee('type="application/rss+xml"', false);
});

test('llms.txt and home JSON-LD are served', function () {
    get($this->host.'/llms.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee(route('aiku-public.blog.index'), false);

    get($this->host.'/')
        ->assertSee('"@type":"Organization"', false)
        ->assertSee('"@type":"WebSite"', false);
});

test('visit beacon logs humans with referrer and country', function () {
    $visits = fn () => \Illuminate\Support\Facades\DB::table('aiku_public_visits');
    $before = $visits()->count();

    get($this->host.'/visit.json?p=/blog&r=https://news.ycombinator.com/item', ['CF-IPCountry' => 'ES'])->assertNoContent();
    expect($visits()->count())->toBe($before + 1);
    $visit = $visits()->latest('id')->first();
    expect($visit->path)->toBe('/blog')
        ->and($visit->referrer)->toBe('news.ycombinator.com')
        ->and($visit->country)->toBe('ES')
        ->and(mb_strlen($visit->visitor_hash))->toBe(16);

    get($this->host.'/visit.json?p=https://evil.example/x')->assertNoContent();
    get($this->host.'/visit.json')->assertNoContent();
    expect($visits()->count())->toBe($before + 1);

    get($this->host.'/blog')->assertDontSee('document.referrer', false);
});

test('page views are logged server-side from the referer header so ad blockers cannot hide them', function () {
    $visits = fn () => \Illuminate\Support\Facades\DB::table('aiku_public_visits');
    $before = $visits()->count();

    get($this->host.'/blog?msclkid=10f2b6be38c513c19b70dc2834d4cb88', ['Referer' => 'https://laravel-news.com/links/x', 'CF-IPCountry' => 'MY'])->assertOk();
    $visit = $visits()->latest('id')->first();
    expect($visits()->count())->toBe($before + 1)
        ->and($visit->path)->toBe('/blog')
        ->and($visit->referrer)->toBe('laravel-news.com')
        ->and($visit->country)->toBe('MY');

    get($this->host.'/feed.xml')->assertOk();
    get($this->host.'/nope-'.uniqid())->assertNotFound();
    expect($visits()->count())->toBe($before + 1);

    get($this->host.'/blog', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->assertOk();
    $bot = $visits()->latest('id')->first();
    expect($visits()->count())->toBe($before + 2)
        ->and($bot->is_bot)->toBeTrue()
        ->and($visit->is_bot)->toBeFalse()
        ->and($bot->user_agent)->toContain('Googlebot');

    get($this->host.'/blog', ['User-Agent' => 'Mozilla/5.0 (compatible)'])->assertOk();
    expect($visits()->latest('id')->first()->is_bot)->toBeTrue();

    $stats = \App\Actions\Docs\UI\ShowAikuPublicAnalytics::make()->handle();
    expect(collect($stats['bots'])->pluck('user_agent')->first(fn ($ua) => str_contains($ua, 'Googlebot')))->not->toBeNull();
});

test('visit stats aggregate for devops dashboard widget and analytics page', function () {
    get($this->host.'/visit.json?p=/~search/warehouse%20layout')->assertNoContent();
    get($this->host.'/visit.json?p=/blog/anatomy-of-a-deploy&r=https://lobste.rs/s/abc', ['CF-IPCountry' => 'SK'])->assertNoContent();

    $stats = \App\Actions\Docs\UI\ShowAikuPublicAnalytics::make()->handle();
    expect(collect($stats['searches'])->pluck('query'))->toContain('warehouse layout')
        ->and(collect($stats['pages'])->pluck('path'))->toContain('/blog/anatomy-of-a-deploy')
        ->and(collect($stats['pages'])->pluck('path'))->not->toContain('/~search/warehouse%20layout')
        ->and(collect($stats['referrers'])->pluck('referrer'))->toContain('lobste.rs')
        ->and(collect($stats['page_referrers'])->first(fn ($row) => $row->path === '/blog/anatomy-of-a-deploy')->referrer)->toBe('lobste.rs')
        ->and(collect($stats['countries'])->pluck('country'))->toContain('SK')
        ->and(collect($stats['pages'])->first(fn ($row) => $row->path === '/blog/anatomy-of-a-deploy')->last_visited_at)->not->toBeNull();

    get($this->host.'/visit.json?p=/docs/scraped-once', ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0', 'CF-IPCountry' => 'BD'])->assertNoContent();
    $stats = \App\Actions\Docs\UI\ShowAikuPublicAnalytics::make()->handle();
    expect(collect($stats['pages'])->pluck('path'))->not->toContain('/docs/scraped-once')
        ->and(collect($stats['countries'])->pluck('country'))->not->toContain('BD')
        ->and((int) collect($stats['daily'])->sum('suspect'))->toBe(1);

    $widget = \App\Actions\Docs\UI\ShowDocsDashboard::make()->getPublicSiteVisits();
    expect($widget['views'])->toBeGreaterThanOrEqual(2)
        ->and($widget['visitors'])->toBeGreaterThanOrEqual(1)
        ->and($widget['daily'])->not->toBeEmpty();
});

test('indexnow key file is served and the ping submits every public url', function () {
    expect(route('aiku-public.indexnow-key'))->toEndWith('.txt');
    get(route('aiku-public.indexnow-key'))->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    config(['services.indexnow.key' => 'abc123']);

    Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
    expect((new PingIndexNow())->handle())->toBe(BlogPosts::all()->count() + 2);
    Http::assertSent(fn ($request) => $request['key'] === 'abc123'
        && $request['host'] === config('app.domain')
        && in_array(route('aiku-public.blog.show', BlogPosts::all()->first()['slug']), $request['urlList'], true));

    config(['services.indexnow.key' => null]);
    expect((new PingIndexNow())->handle())->toBe(0);
});

test('future-dated posts stay hidden until their date', function () {
    $slug = 'test-scheduled-post-'.uniqid();
    $path = resource_path("markdown/aiku-public/blog/{$slug}.md");
    File::partialMock()->shouldReceive('glob')->with(resource_path('markdown/aiku-public/blog/*.md'))->andReturn([$path]);
    File::shouldReceive('isFile')->with($path)->andReturnTrue();
    File::shouldReceive('lastModified')->with($path)->andReturn(0);
    File::shouldReceive('hash')->with($path)->andReturn($slug);
    File::shouldReceive('get')->with($path)->andReturn("---\ntitle: Scheduled\nsummary: Not yet\ndate: ".now()->addDays(3)->toDateString()."\ntags: test\n---\n\nSoon.\n");

    expect(BlogPosts::all()->pluck('slug'))->not->toContain($slug)
        ->and(BlogPosts::find($slug))->toBeNull();
    get($this->host.'/blog/'.$slug)->assertNotFound();
});

test('analytics articles tab lists every note with real commit date and visit stats', function () {
    get($this->host.'/visit.json?p=/blog/anatomy-of-a-deploy')->assertNoContent();

    $articles = collect(\App\Actions\Docs\UI\ShowAikuPublicAnalytics::make()->getArticleStats());
    expect($articles)->toHaveCount(BlogPosts::all()->count());

    $row = $articles->firstWhere('slug', 'anatomy-of-a-deploy');
    expect($row['views'])->toBeGreaterThanOrEqual(1)
        ->and($row['url'])->toBe('https://aiku.io/blog/anatomy-of-a-deploy')
        ->and($row['date'])->toBe('2026-08-19')
        ->and($row['committed_at'])->toStartWith('2026-08-19');
});

test('blog post shows related notes ranked by shared tags', function () {
    $post = BlogPosts::all()->first(fn (array $candidate) => count($candidate['tags']) > 0);

    $bestMatch = BlogPosts::all()
        ->where('slug', '!=', $post['slug'])
        ->sortByDesc(fn (array $other) => count(array_intersect($other['tags'], $post['tags'])) * 1e12 + $other['date']->timestamp)
        ->first();

    get($this->host.'/blog/'.$post['slug'])
        ->assertOk()
        ->assertSee('Related notes', false)
        ->assertSee(route('aiku-public.blog.show', $bestMatch['slug']), false);
});

test('docs index and article render with layout nav', function () {
    $docs = BlogPosts::all('docs');
    expect($docs)->not->toBeEmpty();

    get($this->host.'/docs')->assertOk()
        ->assertSee('Documentation', false)
        ->assertSee(route('aiku-public.docs.show', $docs->first()['slug']), false);

    get($this->host.'/docs/'.$docs->first()['slug'])->assertOk()
        ->assertSee($docs->first()['title'], false);

    get($this->host.'/docs/does-not-exist')->assertNotFound();
});

test('a rendered doc page is cached until a doc file changes', function () {
    $slug = BlogPosts::all('docs')->first()['slug'];
    $key  = ShowDoc::cacheKey($slug);
    cache()->forget($key);

    $host = 'https://'.config('app.domain');

    get($host.'/docs/'.$slug, ['X-Forwarded-Port' => '1337'])->assertOk()->assertSee(':1337', false);
    expect(cache()->has($key))->toBeFalse();

    $first = get($host.'/docs/'.$slug)->assertOk()->getContent();

    expect($first)->not->toContain(':1337')
        ->and(cache()->get($key))->toBe($first)
        ->and(get($host.'/docs/'.$slug)->assertOk()->getContent())->toBe($first);

    get($host.'/docs/does-not-exist')->assertNotFound();
    expect(cache()->has(ShowDoc::cacheKey('does-not-exist')))->toBeFalse();
});

test('doc caches survive a deploy that only gives the files new mtimes', function () {
    $files   = File::glob(resource_path('markdown/aiku-public/docs').'/*.md');
    $version = BlogPosts::version('docs');
    BlogPosts::everything('docs');
    $postsKey = 'aiku-public-posts:'.BlogPosts::contentHash($files);

    touch($files[0], time() + 60);
    clearstatcache();

    expect(BlogPosts::version('docs'))->toBe($version)
        ->and(cache()->has('aiku-public-posts:'.BlogPosts::contentHash($files)))->toBeTrue()
        ->and('aiku-public-posts:'.BlogPosts::contentHash($files))->toBe($postsKey);
});

test('production docs render and paint the production island', function () {
    foreach (['fulfilling-partner-orders' => 'To produce', 'who-makes-what' => 'Usually made by', 'preparing-mixes' => 'Made in-house as', 'preparing-mixes-ro' => 'Made in-house as', 'factory-positions' => 'Floor supervisor', 'factory-positions-ro' => 'Production', 'factory-positions-pl' => 'Production', 'factory-positions-lv' => 'Production', 'factory-positions-cs' => 'Production'] as $slug => $text) {
        get($this->host.'/docs/'.$slug)->assertOk()->assertSee($text, false);
    }
    get($this->host.'/docs?category=production')->assertOk()->assertSee('/docs/who-makes-what', false);
});

test('related docs on a translated article link to the same language when it exists', function () {
    $response = get($this->host.'/docs/factory-positions-ro')->assertOk();
    $response->assertSee('/docs/who-makes-what-ro', false)
        ->assertDontSee('href="/docs/who-makes-what"', false);
});

test('the partner and factory series is complete in every worker language', function () {
    $series = BlogPosts::all('docs')->where('series', 'Ordering from partners');
    expect($series)->not->toBeEmpty();
    foreach ($series as $english) {
        foreach (['es', 'sk', 'ro', 'pl', 'lv', 'cs'] as $lang) {
            $translation = BlogPosts::everything('docs')->firstWhere('slug', $english['slug'].'-'.$lang);
            expect($translation)->not->toBeNull($english['slug'].' has no '.$lang.' translation')
                ->and($translation['source_date']?->toDateString())->toBe($english['date']->toDateString(), $english['slug'].'-'.$lang.' is stale');
        }
    }
})->group('editorial');

test('docs index shows the clickable module map', function () {
    get($this->host.'/docs')->assertOk()
        ->assertSee('Map of aiku modules', false)
        ->assertSee(route('aiku-public.docs.index', ['category' => 'procurement']), false)
        ->assertSee(route('aiku-public.docs.index', ['category' => 'production']), false);

    get($this->host.'/docs?category=procurement')->assertOk()
        ->assertSee('docsmap-mini', false)
        ->assertDontSee('docsmap"', false)
        ->assertSee('Buying from a partner', false)
        ->assertDontSee('Setting up a new employee', false);

    get($this->host.'/docs?tag=clocking')->assertOk()
        ->assertSee('docsmap-mini', false)
        ->assertSee('Types of clocking machines', false);
});

test('helpFor matches grp routes to docs by longest prefix', function () {
    expect(BlogPosts::helpFor('grp.org.procurement.org_partners.show.shopping.dashboard')['title'])->toBe('Reading the partner shopping dashboard')
        ->and(BlogPosts::helpFor('grp.org.procurement.org_partners.show.shopping_list.index')['title'])->toBe('Buying from a partner')
        ->and(BlogPosts::helpFor('grp.org.procurement.org_partners.index')['title'])->toBe('Ordering from a partner organisation')
        ->and(BlogPosts::helpFor('grp.org.shops.show.chat.reports')['url'])->toContain('/docs/customer-chat')
        ->and(BlogPosts::helpFor('grp.chat.staff.show', 'sk')['url'])->toEndWith('/docs/verba-verbations-and-v-ds-sk')
        ->and(BlogPosts::helpFor('grp.chat.staff.calls.index')['url'])->toEndWith('/docs/verba-calls')
        ->and(BlogPosts::helpFor('grp.chat.staff.reports')['url'])->toEndWith('/docs/verba')
        ->and(BlogPosts::helpFor('grp.profile.edit')['url'])->toContain('/docs/getting-notifications-on-your-computer-and-phone')
        ->and(BlogPosts::helpFor('grp.org.warehouses.show.inventory.org_stock_families.show.org_stocks.show.labels')['title'])->toBe('Making compliance labels')
        ->and(BlogPosts::helpFor('grp.org.procurement.agent_labels.index', 'zh-hans')['url'])->toEndWith('/docs/printing-labels-as-an-agent-zh-hans')
        ->and(BlogPosts::helpFor('grp.masters.master_shops.show.master_families.master_variants.show')['url'])->toEndWith('/docs/checking-master-product-prices')
        ->and(BlogPosts::helpFor('grp.masters.master_shops.show.master_departments.show.master_families.show.master_products.create', 'es')['url'])->toEndWith('/docs/checking-master-product-prices-es')
        ->and(BlogPosts::helpFor('grp.masters.master_shops.show.master_collections.show')['url'])->toEndWith('/docs/master-collections')
        ->and(BlogPosts::helpFor('grp.org.shops.show.crm.customers.show.customer_sales_channels.show.portfolios.index')['url'])->toEndWith('/docs/store-upload-errors-ours-or-theirs')
        ->and(BlogPosts::helpFor('grp.org.shops.show.crm.customers.show.customer_sales_channels.index', 'sk')['url'])->toEndWith('/docs/store-upload-errors-ours-or-theirs-sk')
        ->and(BlogPosts::helpFor('grp.org.shops.show.crm.customers.show.customer_sales_channels.show')['url'])->toEndWith('/docs/dropshipping-pricing-rules')
        ->and(BlogPosts::helpFor('grp.org.shops.show.dashboard.comms.customer_notification_outboxes.index')['url'])->toEndWith('/docs/whatsapp-customer-notifications')
        ->and(BlogPosts::helpFor('grp.org.shops.show.dashboard.comms.whatsapp_outboxes.show')['title'])->toBe('WhatsApp customer notifications')
        ->and(BlogPosts::helpFor('grp.dashboard.show'))->toBeNull()
        ->and(BlogPosts::helpFor(null))->toBeNull();
});

test('helpFor links the reader to the doc in their own language when one exists', function () {
    expect(BlogPosts::helpFor('grp.org.shops.show.ordering.orders.show', 'es')['url'])->toEndWith('/docs/following-an-order-from-basket-to-dispatch-es')
        ->and(BlogPosts::helpFor('grp.org.shops.show.ordering.orders.show', 'sk')['url'])->toEndWith('/docs/following-an-order-from-basket-to-dispatch-sk')
        ->and(BlogPosts::helpFor('grp.org.shops.show.ordering.orders.show', 'hi')['url'])->toEndWith('/docs/following-an-order-from-basket-to-dispatch')
        ->and(BlogPosts::helpFor('grp.org.shops.show.ordering.orders.show', 'en')['url'])->toEndWith('/docs/following-an-order-from-basket-to-dispatch');
});

test('translated docs are served, linked and kept out of the English listings', function () {
    $english = BlogPosts::all('docs')->firstWhere('slug', 'your-clean-handover-score');
    expect($english)->not->toBeNull()
        ->and($english['lang'])->toBe('en');

    expect(BlogPosts::all('docs')->pluck('slug'))
        ->not->toContain('your-clean-handover-score-id')
        ->not->toContain('your-clean-handover-score-zh-hans');

    $translations = BlogPosts::translations($english, 'docs');
    expect($translations->pluck('lang')->all())->toBe(['en', 'es', 'hi', 'id', 'ne', 'sk', 'zh-hans'])
        ->and($translations->every(fn (array $doc) => $doc['base_slug'] === 'your-clean-handover-score'))->toBeTrue();

    get($this->host.'/docs/your-clean-handover-score-id')->assertOk()
        ->assertSee('Skor Serah Terima Bersih', false)
        ->assertSee('versi bahasa Inggris yang berlaku', false)
        ->assertSee(route('aiku-public.docs.show', 'your-clean-handover-score-zh-hans'), false);

    get($this->host.'/docs/your-clean-handover-score')->assertOk()
        ->assertSee('Bahasa Indonesia', false)
        ->assertDontSee('versi bahasa Inggris yang berlaku', false);
});

test('staff guides have Spanish and Slovak, engineer and QA guides Indonesian, made from the current English', function () {
    $docs = BlogPosts::everything('docs')->keyBy('slug');
    $issues = [];

    foreach ($docs->where('lang', 'en') as $english) {
        foreach ($english['audience'] ? ['id'] : ['es', 'sk'] as $lang) {
            $slug = $english['slug'].'-'.$lang;
            $translation = $docs->get($slug);

            if (!$translation) {
                $issues[] = $slug.' is missing';
            } elseif ($translation['source_date']?->toDateString() !== $english['date']->toDateString()) {
                $issues[] = $slug.' is stale';
            }
        }
    }

    expect($issues)->toBeEmpty(implode("\n", $issues));
})->group('editorial');

test('translation freshness is shown against the English source date', function (string $sourceDate, bool $stale) {
    $slug = 'test-freshness-'.uniqid();
    $englishPath = resource_path("markdown/aiku-public/docs/{$slug}.md");
    $translationPath = resource_path("markdown/aiku-public/docs/{$slug}-id.md");
    File::partialMock()->shouldReceive('glob')->with(resource_path('markdown/aiku-public/docs/*.md'))->andReturn([$englishPath, $translationPath]);
    File::shouldReceive('isFile')->with($englishPath)->andReturnTrue();
    File::shouldReceive('isFile')->with($translationPath)->andReturnTrue();
    File::shouldReceive('lastModified')->with($englishPath)->andReturn(0);
    File::shouldReceive('lastModified')->with($translationPath)->andReturn(0);
    File::shouldReceive('hash')->with($englishPath)->andReturn($slug.$sourceDate);
    File::shouldReceive('hash')->with($translationPath)->andReturn($slug.$sourceDate.'-id');
    File::shouldReceive('get')->with($englishPath)->andReturn("---\ntitle: English guide\nsummary: Test guide\ndate: 2026-01-02\ncategory: production\n---\nEnglish body\n");
    File::shouldReceive('get')->with($translationPath)->andReturn("---\ntitle: Panduan\nsummary: Test guide\ndate: 2026-01-03\nsource_date: {$sourceDate}\ncategory: production\n---\nIndonesian body\n");
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-01-10'));

    $response = get($this->host.'/docs/'.$slug.'-id')->assertOk();

    if ($stale) {
        $response->assertSee('telah berubah setelah terjemahan ini', false);
    } else {
        $response->assertDontSee('telah berubah setelah terjemahan ini', false);
    }
})->with([
    'current translation' => ['2026-01-02', false],
    'stale translation' => ['2026-01-01', true],
]);

test('help falls back to English when the requested translation is missing', function () {
    $slug = 'test-fallback-'.uniqid();
    $path = resource_path("markdown/aiku-public/docs/{$slug}.md");
    File::partialMock()->shouldReceive('glob')->with(resource_path('markdown/aiku-public/docs/*.md'))->andReturn([$path]);
    File::shouldReceive('lastModified')->with($path)->andReturn(0);
    File::shouldReceive('hash')->with($path)->andReturn($slug);
    File::shouldReceive('get')->with($path)->andReturn("---\ntitle: English guide\nsummary: Test guide\ndate: 2026-01-02\nhelp_routes: grp.fixture.\n---\nEnglish body\n");
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-01-10'));

    expect(BlogPosts::helpFor('grp.fixture.index', 'es'))->toBe([
        'title' => 'English guide',
        'url' => 'https://'.config('app.domain').'/docs/'.$slug,
    ]);
});

test('reading time counts non-latin scripts instead of reporting one minute', function () {
    $devanagari = BlogPosts::everything('docs')->firstWhere('slug', 'your-clean-handover-score-hi');
    $chinese = BlogPosts::everything('docs')->firstWhere('slug', 'your-clean-handover-score-zh-hans');

    expect($devanagari['reading_minutes'])->toBeGreaterThan(3)
        ->and($chinese['reading_minutes'])->toBeGreaterThan(3);
});

test('architecture page serves the interactive diagram', function () {
    $response = get($this->host.'/architecture')->assertOk();

    expect($response->baseResponse->getFile()->getPathname())->toBe(resource_path('aiku-public/architecture/aiku-architecture.html'))
        ->and(file_get_contents($response->baseResponse->getFile()->getPathname()))->toContain('Aiku Platform Architecture');
});

test('privacy policy and terms of service are public, linked and in the sitemap', function () {
    get($this->host.'/privacy')->assertOk()
        ->assertSee('Privacy policy', false)
        ->assertSee('gmail.modify', false)
        ->assertSee('Limited Use', false)
        ->assertDontSee('Inikoo Ltd', false);

    get($this->host.'/terms')->assertOk()
        ->assertSee('Terms of service', false)
        ->assertSee('at your own risk', false)
        ->assertSee('no liability whatsoever', false)
        ->assertSee(route('aiku-public.privacy'), false)
        ->assertDontSee('Inikoo Ltd', false);

    get($this->host.'/')->assertSee(route('aiku-public.terms'), false);
    get($this->host.'/sitemap.xml')->assertSee(route('aiku-public.privacy'), false);
});
