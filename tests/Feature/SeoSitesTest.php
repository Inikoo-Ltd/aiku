<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\Web\Crawl\AuditWebsite;
use App\Actions\Web\Seo\CompareSeoAudits;
use App\Actions\Web\Seo\GetSeoPortfolio;
use App\Actions\Web\Seo\Json\GetSeoAuditEstimate;
use App\Actions\Web\Seo\RunScheduledSeoAudits;
use App\Actions\Web\Seo\RunSeoAudit;
use App\Actions\Web\Seo\ScoreSeoAudit;
use App\Actions\Web\Seo\StoreSeoCompetitor;
use App\Actions\Web\Seo\StoreSeoSite;
use App\Actions\Web\Seo\StoreSerpResult;
use App\Actions\Web\Seo\SyncSeoSites;
use App\Actions\Web\Seo\TakeSeoAuditSnapshot;
use App\Actions\Web\Seo\UpdateSeoApiBudget;
use App\Actions\Web\Seo\UpdateSeoSite;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Seo\SeoAuditStateEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Web\SeoApiRequest;
use App\Models\Web\SeoSite;
use App\Services\SeoApi\SeoApiBudget;
use App\Services\SeoApi\SeoApiContext;
use Illuminate\Support\Facades\DB;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list($this->organisation, $this->user, $this->shop) = createShop();
    $this->website = createWebsite($this->shop);
    App\Services\SiteAudit\PublicHost::resolveWith(fn (string $host) => ['93.184.215.14']);
});

afterEach(function () {
    App\Services\SiteAudit\PublicHost::resolveWith(null);
});

test('a website gets one Internal SEO site, and syncing again changes nothing', function () {
    SyncSeoSites::run();
    $count = SeoSite::count();
    SyncSeoSites::run();

    expect(SeoSite::count())->toBe($count);

    $site = SeoSite::where('website_id', $this->website->id)->sole();

    expect($site->ownership)->toBe(SeoSiteOwnershipEnum::INTERNAL)
        ->and($site->domain)->toBe(StoreSerpResult::normaliseDomain($this->website->domain))
        ->and($site->shop_id)->toBe($this->shop->id)
        ->and($site->country_code)->toBe($this->shop->country->code)
        ->and($site->plan)->toBeNull();
});

test('a closed website is Inactive and stays our own', function () {
    $this->website->update(['state' => WebsiteStateEnum::CLOSED]);

    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());

    expect($site->status)->toBe(SeoSiteStatusEnum::INACTIVE)
        ->and(SeoSite::ownDomains())->toContain($site->domain);
});

test('group domains outside Aiku are our own, external sites are not', function () {
    SyncSeoSites::run();

    SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'puckator.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE]
    );

    expect(SeoSite::ownDomains())->toContain('hatinest.co.uk', 'emmyjaneboutique.com')
        ->not->toContain('puckator.co.uk');
});

test('a group domain is one internal SEO site in GB, merged with an external copy that keeps its data, and cannot be added again, INI-744', function () {
    $group = group();
    SeoSite::where('group_id', $group->id)->where('domain', 'hatinest.co.uk')->delete();

    $empty    = SeoSite::create(['group_id' => $group->id, 'domain' => 'hatinest.co.uk', 'ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'brand_terms' => ['hatinest']]);
    $external = SeoSite::create(['group_id' => $group->id, 'domain' => 'hatinest.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'brand_terms' => ['hatinest']]);
    $competitor = StoreSeoCompetitor::make()->handle($external, ['domain' => 'aw-test-hat-rival.co.uk']);

    SyncSeoSites::run();

    $sites = SeoSite::where('group_id', $group->id)->where('domain', 'hatinest.co.uk')->get();

    expect($sites)->toHaveCount(1)
        ->and($sites->first()->id)->toBe($external->id)
        ->and($sites->first()->ownership)->toBe(SeoSiteOwnershipEnum::INTERNAL)
        ->and($sites->first()->plan)->toBeNull()
        ->and($sites->first()->country_code)->toBe('GB')
        ->and($sites->first()->language_code)->toBe('en')
        ->and(SeoSite::find($empty->id))->toBeNull()
        ->and($competitor->refresh()->seo_site_id)->toBe($external->id)
        ->and(SeoSite::where('domain', 'eazycolours.co.uk')->value('country_code'))->toBe('GB');

    expect(fn () => StoreSeoSite::make()->action($group, ['domain' => 'hatinest.co.uk', 'country_code' => 'FR', 'language_code' => 'fr', 'status' => 'research', 'plan' => 'free']))
        ->toThrow(Illuminate\Validation\ValidationException::class, 'This domain is one of our own websites');
});

test('brand terms are guessed from the domain name', function () {
    expect(SyncSeoSites::brandTerms('www.awgifts.sk'))->toBe(['awgifts'])
        ->and(SyncSeoSites::brandTerms('aw-dropship.eu'))->toBe(['aw-dropship', 'aw dropship']);
});

test('new SEO rows are keyed on their SEO site, which is required, INI-720', function () {
    $site = SyncSeoSites::make()->syncWebsite($this->website);
    App\Models\Web\SeoCompetitor::where('domain', 'aw-test-rival.co.uk')->delete();
    $this->website->crawlSchedule()->delete();

    $competitor = StoreSeoCompetitor::make()->handle($site, ['domain' => 'aw-test-rival.co.uk']);
    $schedule   = App\Actions\Web\Crawl\SaveCrawlSchedule::make()->handle($this->website, ['frequency' => 'weekly', 'weekday' => 1, 'hour' => 3, 'is_active' => false]);
    $audit      = App\Actions\Web\Crawl\AuditWebsite::startFor($this->website, CrawlTriggerEnum::USER);

    expect($competitor->seo_site_id)->toBe($site->id)
        ->and($competitor->brand_terms)->toBe(['aw-test-rival', 'aw test rival'])
        ->and($schedule->seo_site_id)->toBe($site->id)
        ->and($audit->seo_site_id)->toBe($site->id)
        ->and(fn () => App\Models\Web\SeoCompetitor::create(['domain' => 'aw-test-no-site.co.uk']))->toThrow(Illuminate\Database\QueryException::class);

    $audit->delete();
});

test('scheduled fetches cover our live websites only; an external site keeps competitors without a shop', function () {
    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $internal->update(['status' => SeoSiteStatusEnum::ACTIVE]);

    $external = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'puckator.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE]
    );
    $external->competitors()->firstOrCreate(['domain' => 'somethingdifferentwholesale.com']);

    $onSchedule = SeoSite::onSchedule()->pluck('id');

    expect($onSchedule)->toContain($internal->id)
        ->not->toContain($external->id)
        ->and(SeoSite::where('domain', 'hatinest.co.uk')->value('id'))->not->toBeIn($onSchedule->all());
});

test('the SEO team adds an external site, listed with its labels in the portfolio', function () {
    SeoSite::where('domain', 'aw-test-prospect.co.uk')->delete();

    $site = StoreSeoSite::make()->action(group(), ['domain' => 'https://www.AW-Test-Prospect.co.uk/shop', 'country_code' => 'gb', 'language_code' => 'EN', 'status' => 'research', 'plan' => 'free']);

    expect($site->domain)->toBe('aw-test-prospect.co.uk')
        ->and($site->ownership)->toBe(SeoSiteOwnershipEnum::EXTERNAL)
        ->and($site->country_code)->toBe('GB')
        ->and($site->language_code)->toBe('en')
        ->and($site->brand_terms)->toBe(['aw-test-prospect', 'aw test prospect']);

    expect(fn () => StoreSeoSite::make()->action(group(), ['domain' => 'aw-test-prospect.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'status' => 'research', 'plan' => 'free']))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $row = collect(GetSeoPortfolio::run()['websites'])->firstWhere('id', $site->id);

    expect($row)->toMatchArray(['ownership' => 'external', 'status' => 'research', 'plan' => 'free', 'visitors' => null])->not->toHaveKey('route');
});

test('the SEO team edits labels of external sites and brand terms of any site', function () {
    $external = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'puckator.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE]
    );

    UpdateSeoSite::make()->action($external, ['status' => 'active', 'plan' => 'paid', 'brand_terms' => ' Puckator , puckator ltd,,PUCKATOR ']);

    expect($external->refresh()->status)->toBe(SeoSiteStatusEnum::ACTIVE)
        ->and($external->plan)->toBe(SeoSitePlanEnum::PAID)
        ->and($external->brand_terms)->toBe(['puckator', 'puckator ltd']);

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());

    UpdateSeoSite::make()->action($internal, ['brand_terms' => ['aw gifts']]);
    expect($internal->refresh()->brand_terms)->toBe(['aw gifts']);

    expect(fn () => UpdateSeoSite::make()->action($internal, ['status' => 'research']))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

test('API requests made during an audit are traced to its site and audit', function () {
    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());

    $request = SeoApiContext::run($site->id, null, fn () => SeoApiRequest::create(['provider' => 'dataforseo', 'endpoint' => 'test/endpoint', 'is_success' => true, 'rows' => 1, 'duration_ms' => 1, 'cost' => 0.01]));
    $outside = SeoApiRequest::create(['provider' => 'dataforseo', 'endpoint' => 'test/endpoint', 'is_success' => true, 'rows' => 1, 'duration_ms' => 1, 'cost' => 0.01]);

    expect($request->seo_site_id)->toBe($site->id)
        ->and($outside->seo_site_id)->toBeNull();

    $request->delete();
    $outside->delete();
});

test('an audit is blocked when the monthly SEO API budget is spent', function () {
    $site   = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $budget = SeoApiBudget::monthlyBudget();

    UpdateSeoApiBudget::make()->handle(group(), 0);

    try {
        $audit = RunSeoAudit::run($site);
    } finally {
        UpdateSeoApiBudget::make()->handle(group(), $budget);
    }

    expect($audit->state)->toBe(SeoAuditStateEnum::BLOCKED)
        ->and($audit->finished_at)->not->toBeNull()
        ->and((float) $audit->cost)->toBe(0.0);
});

test('a smaller fetch of a domain keeps its longer stored list, and the estimate prices no market DataForSEO cannot fetch, INI-756', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Cache::forget('dataforseo:labs_locations');
    App\Models\Web\SeoDomainOverview::where('domain', 'aw-test-sibling.co.uk')->delete();
    App\Models\Web\SeoDomainOverview::create(['domain' => 'aw-test-sibling.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'date' => today()->subDays(30), 'organic_keywords' => 516, 'stored_keywords' => 516, 'ai_overview_keywords' => 0]);
    $task = fn (array $result) => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'cost' => 0.01, 'tasks' => [['status_code' => 20000, 'result' => [$result]]]]);
    Illuminate\Support\Facades\Http::fake([
        '*locations_and_languages*' => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [
            ['location_code' => 2826, 'location_type' => 'Country', 'country_iso_code' => 'GB', 'available_languages' => [['language_code' => 'en']]],
            ['location_code' => 2703, 'location_type' => 'Country', 'country_iso_code' => 'SK', 'available_languages' => [['language_code' => 'sk']]],
        ]]]]),
        '*ranked_keywords*'         => $task(['items_count' => 0, 'metrics' => ['organic' => ['count' => 516]], 'items' => []]),
        '*domain_rank_overview*'    => $task(['items' => []]),
    ]);

    App\Actions\Web\Seo\FetchDomainKeywords::run('aw-test-sibling.co.uk', 'GB', 'en', null, true, App\Actions\Web\Seo\GetSeoCannibalisation::SIBLING_KEYWORDS);

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'ranked_keywords') && $request->data()[0]['limit'] === 516);

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-estimate-sk.eu', 'country_code' => 'SK'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $keywords = collect(GetSeoAuditEstimate::make()->handle($site)['modules'])->keyBy('module')['keywords'];

    expect($keywords['domains'])->toBe(0)->and($keywords['cost'])->toBe(0.0);
});

test('the audit estimate counts only data that is not fresh', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-estimate.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );

    $estimate = GetSeoAuditEstimate::make()->handle($site);
    $modules  = collect($estimate['modules'])->keyBy('module');

    expect($estimate['domains'])->toBe(1)
        ->and($modules['keywords']['domains'])->toBe(1)
        ->and($modules['ai_mentions']['cost'])->toBeGreaterThan(0)
        ->and($estimate['total'])->toBeGreaterThan(0);

    App\Models\Web\SeoBacklinkSummary::updateOrCreate(['domain' => 'aw-test-estimate.co.uk', 'date' => today()], ['backlinks' => 1, 'referring_domains' => 1, 'referring_main_domains' => 1]);

    expect(collect(GetSeoAuditEstimate::make()->handle($site)['modules'])->keyBy('module')['backlinks']['cost'])->toBe(0.0);
});

test('an audit keeps a snapshot of its figures and compares with an earlier one', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-snapshot.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $overview = fn (int $keywords, string $date) => App\Models\Web\SeoDomainOverview::updateOrCreate(
        ['domain' => 'aw-test-snapshot.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'date' => $date],
        ['organic_keywords' => $keywords, 'estimated_traffic' => $keywords * 2, 'top_3' => 1, 'top_10' => 5, 'stored_keywords' => 0]
    );
    App\Models\Web\SeoDomainOverview::where('domain', 'aw-test-snapshot.co.uk')->delete();
    $audit = fn (string $version) => $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now(), 'formula_version' => $version, 'figures' => TakeSeoAuditSnapshot::run($site->refresh())]);

    $overview(100, today()->subMonth()->toDateString());
    $previous = $audit('1.0');

    $overview(130, today()->toDateString());
    $current = $audit('1.0');

    expect($previous->refresh()->figures['site']['keywords'])->toBe(100)
        ->and($current->figures['site']['keywords'])->toBe(130);

    $comparison = CompareSeoAudits::run($current, $previous);

    expect($comparison['figures']['keywords'])->toMatchArray(['current' => 130, 'previous' => 100, 'change' => 30])
        ->and($comparison['formula_changed'])->toBeFalse()
        ->and(CompareSeoAudits::run($current, tap($previous)->update(['formula_version' => '0.9']))['formula_changed'])->toBeTrue();
});

test('RelLog, bands and registrable domains follow the scoring spec', function () {
    expect(ScoreSeoAudit::relLog(10, [5, 10, 20]))->toBe(50.0)
        ->and(round(ScoreSeoAudit::relLog(100, [10]), 2))->toBe(75.0)
        ->and(round(ScoreSeoAudit::relLog(1, [10]), 2))->toBe(25.0)
        ->and(ScoreSeoAudit::relLog(10000, [10]))->toBe(100.0)
        ->and(ScoreSeoAudit::relLog(0, [10]))->toBe(0.0)
        ->and(ScoreSeoAudit::relLog(0, [0, 0]))->toBe(50.0)
        ->and(ScoreSeoAudit::band(89.99, ['weak' => 0, 'fair' => 40, 'good' => 70, 'excellent' => 90]))->toBe('good')
        ->and(ScoreSeoAudit::registrableDomain('shop.example.co.uk'))->toBe('example.co.uk')
        ->and(ScoreSeoAudit::registrableDomain('www.blog.example.com'))->toBe('example.com')
        ->and(ScoreSeoAudit::registrableDomain('gabriella.blogspot.com'))->toBe('gabriella.blogspot.com');
});

test('Authority Rating counts strong outside links against competitors, and its points lost add up', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-authority.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $links = function (string $domain, array $ranks, int $backlinks = 100, int $broken = 0) {
        App\Models\Web\SeoBacklinkSummary::updateOrCreate(['domain' => $domain, 'date' => today()], ['backlinks' => $backlinks, 'broken_backlinks' => $broken, 'referring_domains' => count($ranks), 'referring_main_domains' => count($ranks)]);
        App\Models\Web\SeoReferringDomain::where('domain', $domain)->delete();
        foreach ($ranks as $referring => $rank) {
            App\Models\Web\SeoReferringDomain::create(['domain' => $domain, 'referring_domain' => $referring, 'rank' => $rank, 'backlinks' => 1, 'is_own_website' => false, 'dofollow_pages' => 1, 'spam_score' => 0, 'first_fetched_at' => now(), 'last_fetched_at' => now()]);
        }
    };

    // Two subdomains of one site count once, at the higher rank; spam and group links do not count
    $links('aw-test-authority.co.uk', ['news.example.com' => 80, 'shop.example.com' => 40, 'other.org' => 20], 100, 10);
    App\Models\Web\SeoReferringDomain::create(['domain' => 'aw-test-authority.co.uk', 'referring_domain' => 'spammy.biz', 'rank' => 90, 'backlinks' => 1, 'is_own_website' => false, 'dofollow_pages' => 1, 'spam_score' => 80, 'first_fetched_at' => now(), 'last_fetched_at' => now()]);
    App\Models\Web\SeoReferringDomain::create(['domain' => 'aw-test-authority.co.uk', 'referring_domain' => 'awgifts.sk', 'rank' => 90, 'backlinks' => 1, 'is_own_website' => true, 'dofollow_pages' => 1, 'spam_score' => 0, 'first_fetched_at' => now(), 'last_fetched_at' => now()]);

    $site->competitors()->delete();
    foreach (['aw-test-rival-a.com' => 50, 'aw-test-rival-b.com' => 60, 'aw-test-rival-c.com' => 70] as $rival => $rank) {
        $site->competitors()->create(['domain' => $rival]);
        $links($rival, ['ref.'.$rival => $rank]);
    }

    $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    $score = ScoreSeoAudit::run($audit)->scores()->where('score_key', 'authority_rating')->sole();
    $parts = collect($score->components)->keyBy('key');

    expect($score->details['link_power'])->toBe(0.68)
        ->and($score->benchmark)->toBe(['type' => 'competitors', 'domains' => 3])
        ->and($parts['link_power']['benchmark_median'])->toBe(0.36)
        ->and($parts['link_health']['toxic_share'])->toBe(0.3333)
        ->and($parts['link_health']['broken_share'])->toBe(0.1)
        ->and(round(100 - (float) $score->score, 2))->toEqualWithDelta(collect($score->components)->sum('points_lost'), 0.01)
        ->and($audit->refresh()->formula_version)->toBe('1.0');

    $site->competitors()->delete();
    $again = ScoreSeoAudit::run($audit)->scores()->where('score_key', 'authority_rating')->sole();

    expect($again->missing)->toContain('link_power');
});

test('Visibility leaves out brand traffic, scores share of voice and AI Overview share, and its points lost add up', function () {
    $site     = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $country  = $site->country_code;
    $language = $site->language_code;
    $site->update(['brand_terms' => ['awtestbrand']]);
    $site->competitors()->delete();
    $site->trackedKeywords()->where('keyword', 'like', 'aw test vis%')->delete();
    App\Models\Web\SeoKeyword::where('seo_site_id', $site->id)->where('keyword', 'like', 'aw test vis%')->delete();

    $overview = fn (string $domain, float $traffic, int $top10) => App\Models\Web\SeoDomainOverview::updateOrCreate(
        ['domain' => $domain, 'country_code' => $country, 'language_code' => $language, 'date' => today()],
        ['organic_keywords' => 10, 'estimated_traffic' => $traffic, 'top_3' => 1, 'top_10' => $top10, 'stored_keywords' => 1]
    );

    $overview($site->domain, 1000, 50);
    App\Models\Web\SeoDomainKeyword::where('domain', $site->domain)->where('country_code', $country)->where('language_code', $language)->delete();
    App\Models\Web\SeoDomainKeyword::insert([
        ['domain' => $site->domain, 'country_code' => $country, 'language_code' => $language, 'keyword' => 'awtestbrand shop', 'position' => 1, 'estimated_traffic' => 400, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ['domain' => $site->domain, 'country_code' => $country, 'language_code' => $language, 'keyword' => 'crystals', 'position' => 3, 'estimated_traffic' => 100, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);

    foreach (['aw-test-vis-a.com', 'aw-test-vis-b.com', 'aw-test-vis-c.com'] as $rival) {
        $site->competitors()->create(['domain' => $rival, 'brand_terms' => []]);
        $overview($rival, 600, 50);
    }

    foreach ([['aw test vis one', 1, true], ['aw test vis two', 30, false]] as [$keyword, $position, $inAiOverview]) {
        $site->trackedKeywords()->create(['keyword' => $keyword, 'country_code' => $country, 'language_code' => $language, 'device' => 'desktop', 'frequency' => 'weekly', 'is_active' => true, 'last_checked_at' => now(), 'position' => $position, 'serp_features' => ['ai_overview'], 'in_ai_overview' => $inAiOverview]);
        App\Models\Web\SeoKeyword::create(['seo_site_id' => $site->id, 'keyword' => $keyword, 'country_code' => $country, 'language_code' => $language, 'avg_monthly_searches' => 100, 'source' => 'test', 'fetched_at' => now()]);
    }

    $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    $score = ScoreSeoAudit::run($audit)->scores()->where('score_key', 'visibility')->sole();
    $parts = collect($score->components)->keyBy('key');

    expect($score->details['non_brand_traffic'])->toEqual(600)
        ->and($parts['O1']['score'])->toEqual(50)
        ->and($parts['O2']['score'])->toEqual(50)
        ->and($parts['O3']['score'])->toEqual(50)
        ->and($parts['A2']['score'])->toEqual(50)
        ->and($score->missing)->toContain('A1')
        ->and((float) $score->score)->toBe(50.0)
        ->and(round(100 - (float) $score->score, 2))->toEqualWithDelta(collect($score->components)->sum('points_lost'), 0.01);

    $site->trackedKeywords()->where('keyword', 'like', 'aw test vis%')->delete();
    App\Models\Web\SeoDomainKeyword::where('domain', $site->domain)->where('country_code', $country)->where('language_code', $language)->update(['serp_features' => json_encode(['ai_overview'])]);
    App\Models\Web\SeoDomainKeyword::where('domain', $site->domain)->where('keyword', 'crystals')->update(['in_ai_overview' => true]);
    $ranked = collect(ScoreSeoAudit::run($audit)->scores()->where('score_key', 'visibility')->sole()->components)->keyBy('key')['A2'];

    expect($ranked)->toMatchArray(['from' => 'ranked', 'keywords' => 2])
        ->and($ranked['score'])->toEqual(50);
});

test('Site Health weighs pages by depth, its points lost add up, clearing an issue restores its share, and gates cap it', function () {
    $site  = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $crawl = App\Models\Web\Crawl::create(['website_id' => $this->website->id, 'seo_site_id' => $site->id, 'type' => 'audit', 'state' => 'finish', 'finish_reason' => 'completed', 'trigger' => 'user', 'depth' => 0, 'concurrency' => 1, 'is_full_audit' => true]);

    $page = fn (string $path, int $depth, int $status = 200) => DB::table('crawl_pages')->insertGetId(['crawl_id' => $crawl->id, 'url' => 'https://'.$site->domain.$path, 'url_hash' => md5('https://'.$site->domain.$path), 'depth' => $depth, 'status_code' => $status, 'is_indexable' => true]);

    $home  = $page('/', 0);
    $pages = collect(range(1, 59))->map(fn ($i) => $page('/p'.$i, 1));

    // Half the depth-1 pages miss their meta description: share = 30 × 0.5 / (1 + 59 × 0.5)
    foreach ($pages->take(30) as $pageId) {
        DB::table('crawl_issues')->insert(['crawl_id' => $crawl->id, 'crawl_page_id' => $pageId, 'type' => 'missing_meta_description', 'severity' => 'warning', 'created_at' => now()]);
    }

    $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    $score = fn () => ScoreSeoAudit::run($audit)->scores()->where('score_key', 'site_health')->sole();

    $health = $score();
    $meta   = collect($health->components)->firstWhere('group', 'meta_descriptions');

    expect($meta['points_lost'])->toEqual(round(5 * 15 / 30.5, 2))
        ->and($meta['pages'])->toBe(30)
        ->and((float) $health->score)->toBe(round(100 - 5 * 15 / 30.5, 2))
        ->and($health->gate)->toBeNull()
        ->and((float) $health->margin)->toBe(0.0)
        ->and($health->details['sub_scores']['on_page'])->toEqual(round(100 - 2 * 5 * 15 / 30.5, 2))
        ->and(round(100 - $health->details['score_before_gate'], 2))->toEqualWithDelta(collect($health->components)->sum('points_lost'), 0.01);

    DB::table('crawl_issues')->where('crawl_id', $crawl->id)->delete();
    expect((float) $score()->score)->toBe(100.0);

    DB::table('crawl_pages')->where('id', $home)->update(['status_code' => 500]);
    $gated = $score();

    expect($gated->gate)->toBe('homepage_unavailable')
        ->and((float) $gated->score)->toBe(30.0);
});

test('a snapshot keeps the top keywords by estimated traffic and pages by the traffic they bring; Free sites store fewer keywords', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-top.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->update(['plan' => SeoSitePlanEnum::FREE]);
    App\Models\Web\SeoDomainKeyword::where('domain', 'aw-test-top.co.uk')->delete();
    $keyword = fn (string $keyword, int $position, float $traffic, string $url, array $features = []) => App\Models\Web\SeoDomainKeyword::create([
        'domain'            => 'aw-test-top.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'keyword' => $keyword, 'position' => $position,
        'url'               => $url, 'search_volume' => 1000, 'estimated_traffic' => $traffic, 'serp_features' => $features, 'fetched_at' => now(),
    ]);
    $keyword('candles', 4, 50, 'https://aw-test-top.co.uk/candles', ['ai_overview']);
    $keyword('soap', 1, 300, 'https://aw-test-top.co.uk/soap');
    $keyword('soap bars', 12, 20, 'https://aw-test-top.co.uk/soap');
    // No estimated traffic: last, not first (Postgres sorts NULL first in DESC)
    App\Models\Web\SeoDomainKeyword::create(['domain' => 'aw-test-top.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'keyword' => 'soap dish', 'position' => 40, 'url' => 'https://aw-test-top.co.uk/dish', 'fetched_at' => now()]);

    $figures = TakeSeoAuditSnapshot::run($site);

    expect(collect($figures['top_keywords'])->pluck('keyword')->all())->toBe(['soap', 'candles', 'soap bars', 'soap dish'])
        ->and($figures['top_keywords'][1]['serp_features'])->toBe(['ai_overview'])
        ->and($figures['top_pages'][0])->toEqual(['url' => 'https://aw-test-top.co.uk/soap', 'keywords' => 2, 'estimated_traffic' => 320])
        ->and($site->keywordLimit())->toBe(100)
        ->and(tap($site)->update(['plan' => SeoSitePlanEnum::PAID])->keywordLimit())->toBe(App\Actions\Web\Seo\FetchDomainKeywords::MAX_KEYWORDS);
});

test('a domain overview keeps traffic value, all positions, keyword movement and paid search, and ranked keywords are asked by estimated traffic', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    App\Models\Web\SeoDomainOverview::where('domain', 'aw-test-overview.co.uk')->delete();
    $task = fn (array $result) => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'cost' => 0.01, 'tasks' => [['status_code' => 20000, 'result' => [$result]]]]);
    Illuminate\Support\Facades\Http::fake([
        '*locations_and_languages*' => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['location_code' => 2826, 'location_type' => 'Country', 'country_iso_code' => 'GB', 'available_languages' => [['language_code' => 'en']]]]]]]),
        '*ranked_keywords*'         => $task(['items_count' => 1, 'metrics' => ['organic' => [
            'pos_1'  => 2, 'pos_2_3' => 3, 'pos_4_10' => 5, 'pos_11_20' => 10, 'etv' => 120.5, 'count' => 20,
            'estimated_paid_traffic_cost' => 88.4, 'is_new' => 4, 'is_up' => 3, 'is_down' => 2, 'is_lost' => 1,
        ]], 'items' => [['keyword_data' => ['keyword' => 'soap', 'keyword_info' => ['search_volume' => 500]], 'ranked_serp_element' => ['serp_item' => ['rank_group' => 1, 'etv' => 90, 'url' => 'https://aw-test-overview.co.uk/soap']]]]]),
        '*domain_rank_overview*'    => $task(['items' => [['metrics' => ['paid' => ['count' => 7, 'etv' => 30.2, 'estimated_paid_traffic_cost' => 12.6]]]]]),
    ]);

    $overview = App\Actions\Web\Seo\FetchDomainKeywords::run('aw-test-overview.co.uk', 'GB', 'en', null, true, 100);

    expect($overview->only(['organic_keywords', 'top_3', 'top_10', 'new_keywords', 'up_keywords', 'down_keywords', 'lost_keywords', 'paid_keywords', 'stored_keywords']))
        ->toEqual(['organic_keywords' => 20, 'top_3' => 5, 'top_10' => 10, 'new_keywords' => 4, 'up_keywords' => 3, 'down_keywords' => 2, 'lost_keywords' => 1, 'paid_keywords' => 7, 'stored_keywords' => 1])
        ->and((float) $overview->traffic_value)->toBe(88.4)
        ->and((float) $overview->paid_traffic)->toBe(30.2)
        ->and($overview->refresh()->positions)->toBe(['1' => 2, '2_3' => 3, '4_10' => 5, '11_20' => 10]);

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'ranked_keywords')
        && $request->data()[0]['order_by'] === ['ranked_serp_element.serp_item.etv,desc'] && $request->data()[0]['limit'] === 100);
});

test('ranked keywords keep the AI Overview citations of the domain from the same request, and the audit shows them, INI-755', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    $domain = 'aw-test-aio.co.uk';
    App\Models\Web\SeoDomainOverview::where('domain', $domain)->delete();
    App\Models\Web\SeoDomainKeyword::where('domain', $domain)->delete();
    $task = fn (array $result) => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'cost' => 0.01, 'tasks' => [['status_code' => 20000, 'result' => [$result]]]]);
    $item = fn (string $keyword, string $type, int $rank) => ['keyword_data' => ['keyword' => $keyword, 'keyword_info' => ['search_volume' => 500], 'serp_info' => ['serp_item_types' => ['organic', 'ai_overview']]], 'ranked_serp_element' => ['serp_item' => ['type' => $type, 'rank_group' => $rank, 'etv' => 40, 'url' => "https://$domain/soap"]]];
    Illuminate\Support\Facades\Http::fake([
        '*locations_and_languages*' => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 20000, 'result' => [['location_code' => 2826, 'location_type' => 'Country', 'country_iso_code' => 'GB', 'available_languages' => [['language_code' => 'en']]]]]]]),
        '*ranked_keywords*'         => $task([
            'metrics' => ['organic' => ['pos_1' => 1, 'etv' => 80, 'count' => 2], 'ai_overview_reference' => ['pos_1' => 1, 'etv' => 12.5, 'count' => 3]],
            'items'   => [$item('Soap', 'organic', 1), $item('soap', 'ai_overview_reference', 1), $item('candles', 'organic', 8), $item('bath salts', 'ai_overview_reference', 2)],
        ]),
        '*domain_rank_overview*'    => $task(['items' => []]),
    ]);

    $overview = App\Actions\Web\Seo\FetchDomainKeywords::run($domain, 'GB', 'en', null, true, 4);
    $keywords = App\Models\Web\SeoDomainKeyword::where('domain', $domain)->orderBy('keyword')->get();

    expect($overview->only(['ai_overview_keywords', 'stored_keywords']))->toEqual(['ai_overview_keywords' => 3, 'stored_keywords' => 4])
        ->and((float) $overview->ai_overview_traffic)->toBe(12.5)
        ->and($keywords->pluck('in_ai_overview', 'keyword')->all())->toEqual(['candles' => false, 'soap' => true]);

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), 'ranked_keywords') && $request->data()[0]['item_types'] === ['organic', 'ai_overview_reference']);

    $rankedCalls = fn () => Illuminate\Support\Facades\Http::recorded(fn ($request) => str_contains($request->url(), 'ranked_keywords'))->count();

    App\Actions\Web\Seo\FetchDomainKeywords::run($domain, 'GB', 'en', null, true, 4);
    expect($rankedCalls())->toBe(1);

    $overview->update(['ai_overview_keywords' => null]);
    App\Actions\Web\Seo\FetchDomainKeywords::run($domain, 'GB', 'en', null, true, 4);
    expect($rankedCalls())->toBe(2);

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => $domain, 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $figures = TakeSeoAuditSnapshot::run($site);

    expect($figures['site'])->toMatchArray(['ai_overview_keywords' => 3, 'ai_overview_traffic' => 12.5, 'chatgpt_mention_rate' => null])
        ->and(collect($figures['top_keywords'])->pluck('in_ai_overview', 'keyword')->all())->toEqual(['soap' => true, 'candles' => false]);
});

test('our site sees the keywords another of our domains takes in its market, in the Keywords tab, the audit, the export and the weekly email, INI-756', function () {
    Pest\Laravel\actingAs($this->user);
    $site     = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $country  = $site->country_code;
    $language = strtolower((string) $site->language_code);
    $group    = $site->group_id;

    $sibling      = SeoSite::firstOrCreate(['group_id' => $group, 'domain' => 'aw-test-sibling.com', 'country_code' => 'US'], ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'language_code' => $site->language_code, 'brand_terms' => ['awtestsibling']]);
    $otherLanguage = SeoSite::firstOrCreate(['group_id' => $group, 'domain' => 'aw-test-sibling.de', 'country_code' => 'DE'], ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'language_code' => 'xx']);
    $external     = SeoSite::firstOrCreate(['group_id' => $group, 'domain' => 'aw-test-rival-sibling.com', 'country_code' => $country], ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => $site->language_code]);

    App\Models\Web\SeoDomainKeyword::whereIn('domain', [$site->domain, $sibling->domain, $otherLanguage->domain, $external->domain])->delete();
    $rank = fn (string $domain, string $keyword, int $position, float $traffic) => App\Models\Web\SeoDomainKeyword::create(['domain' => $domain, 'country_code' => $country, 'language_code' => $language, 'keyword' => $keyword, 'position' => $position, 'url' => "https://$domain/$keyword", 'search_volume' => 1000, 'estimated_traffic' => $traffic, 'fetched_at' => now()]);
    $rank($site->domain, 'soap', 5, 10);
    $rank($site->domain, 'candles', 2, 80);
    $rank($sibling->domain, 'soap', 1, 50);
    $rank($sibling->domain, 'candles', 4, 5);
    $rank($sibling->domain, 'incense', 3, 20);
    $rank($site->domain, 'aw test sibling soap', 6, 1);
    $rank($sibling->domain, 'aw test sibling soap', 1, 30);
    $rank($otherLanguage->domain, 'bath', 1, 90);
    $rank($external->domain, 'oils', 1, 70);

    $cannibalisation = App\Actions\Web\Seo\GetSeoCannibalisation::run($site);

    expect(App\Actions\Web\Seo\GetSeoCannibalisation::siblings($site)->all())->toContain('aw-test-sibling.com')->not->toContain('aw-test-sibling.de', 'aw-test-rival-sibling.com', $site->domain)
        ->and(collect($cannibalisation['rows'])->pluck('keyword')->all())->toBe(['soap'])
        ->and($cannibalisation['rows'][0])->toMatchArray(['position' => 5, 'sibling_domain' => 'aw-test-sibling.com', 'sibling_position' => 1, 'traffic' => 50.0])
        ->and($cannibalisation)->toMatchArray(['keywords' => 1, 'traffic' => 50.0])
        ->and(App\Actions\Web\Seo\GetSeoCannibalisation::siblings($external)->all())->toBe([]);

    Pest\Laravel\get(route('grp.seo.sites.keywords', [$site->id, 'tab' => 'cannibalisation']))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('tabs.current', 'cannibalisation')
            ->where('cannibalisation.keywords', 1)
            ->has('tabs.navigation.cannibalisation'));
    Pest\Laravel\get(route('grp.seo.sites.keywords', [$external->id]))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->missing('tabs.navigation.cannibalisation'));

    Pest\Laravel\get(route('grp.seo.sites.export_table', [$site->id, 'cannibalisation']))->assertOk()->assertDownload();
    Pest\Laravel\get(route('grp.seo.sites.export_table', [$external->id, 'cannibalisation']))->assertNotFound();

    $figures = TakeSeoAuditSnapshot::run($site);

    expect($figures['site'])->toMatchArray(['cannibalised_keywords' => 1, 'cannibalised_traffic' => 50.0])
        ->and(collect($figures['cannibalisation'])->pluck('keyword')->all())->toBe(['soap'])
        ->and(TakeSeoAuditSnapshot::run($external)['site']['cannibalised_keywords'])->toBeNull()
        ->and(collect(App\Actions\Web\Seo\GetSeoWeeklyReport::run($site))->pluck('title')->all())->toContain('Cannibalisation')
        ->and(collect(GetSeoAuditEstimate::make()->handle($site)['modules'])->keyBy('module')['keywords']['domains'])->toBeGreaterThan(0);
});

test('an external site is crawled from the host it redirects to, as our bot, within robots.txt, on that host only', function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Sleep::fake();
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-crawl.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $html = fn (string $body) => Illuminate\Support\Facades\Http::response("<html><head><title>Test</title></head><body>$body</body></html>", 200, ['Content-Type' => 'text/html']);
    Illuminate\Support\Facades\Http::fake([
        'https://aw-test-crawl.co.uk/'            => Illuminate\Support\Facades\Http::response('', 301, ['Location' => 'https://www.aw-test-crawl.co.uk/']),
        'https://www.aw-test-crawl.co.uk/robots.txt' => Illuminate\Support\Facades\Http::response("User-agent: *\nDisallow: /private\nCrawl-delay: 3"),
        'https://www.aw-test-crawl.co.uk/sitemap.xml' => Illuminate\Support\Facades\Http::response('', 404),
        'https://www.aw-test-crawl.co.uk/a'       => $html('<p>A</p>'),
        'https://www.aw-test-crawl.co.uk/'        => $html('<a href="/a">A</a><a href="/private/x">X</a><a href="https://shop.aw-test-crawl.co.uk/b">B</a>'),
        '*'                                       => Illuminate\Support\Facades\Http::response('', 404),
    ]);

    $crawl = AuditWebsite::startForSeoSite($site, CrawlTriggerEnum::USER);

    expect($crawl->base_url)->toBe('https://www.aw-test-crawl.co.uk')
        ->and($crawl->website_id)->toBeNull()
        ->and($crawl->concurrency)->toBe(1)
        ->and($crawl->max_pages)->toBe(AuditWebsite::FREE_MAX_PAGES)
        ->and(AuditWebsite::config(tap($crawl)->update(['config' => ['respect_robots_txt' => false, 'crawl_subdomains' => true]]))['respect_robots_txt'])->toBeTrue();

    $crawl = AuditWebsite::make()->handle($crawl->refresh(), 0, true);

    expect($crawl->finish_reason)->toBe('completed')
        ->and(DB::table('crawl_pages')->where('crawl_id', $crawl->id)->orderBy('url')->pluck('url')->all())->toBe(['https://www.aw-test-crawl.co.uk/', 'https://www.aw-test-crawl.co.uk/a'])
        ->and(App\Services\SiteAudit\RobotsTxt::parse("User-agent: *\nCrawl-delay: 3", 'AikuSiteAuditBot')->crawlDelay())->toBe(3.0);

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->url() === 'https://www.aw-test-crawl.co.uk/a' && $request->header('User-Agent')[0] === AuditWebsite::EXTERNAL_USER_AGENT);
    Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_contains($request->url(), '/private'));
    // Crawl-delay of 3 seconds: two pages, one at a time
    Illuminate\Support\Sleep::assertSlept(fn ($duration) => $duration->totalMicroseconds > 2_000_000, 2);
});

test('an external crawl stops as Blocked by site when refused, and as blocked after repeated 429s; Site Health then says so', function () {
    Illuminate\Support\Sleep::fake();
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-blocked.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en']
    );
    $status = 403;
    Illuminate\Support\Facades\Http::fake(function ($request) use (&$status) {
        return Illuminate\Support\Facades\Http::response('', $request->url() === 'https://aw-test-blocked.co.uk/' ? $status : 404);
    });
    $crawlWith = function (int $answer) use ($site, &$status) {
        $status = $answer;

        return AuditWebsite::make()->handle(AuditWebsite::startForSeoSite($site, CrawlTriggerEnum::USER), 0, true);
    };

    expect($crawlWith(403)->finish_reason)->toBe('blocked_by_site')
        ->and($crawlWith(429)->finish_reason)->toBe('blocked');

    $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    ScoreSeoAudit::make()->handle($audit, 'site_health');

    expect($audit->scores()->where('score_key', 'site_health')->first()->details['reason'])->toBe('blocked')
        ->and($audit->scores()->count())->toBe(1);
});

test('a page linking to a broken page of the site gets broken_internal_link, and robots.txt blocking the homepage caps Site Health', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-derived.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en']
    );
    App\Models\Web\Crawl::where('seo_site_id', $site->id)->delete();
    $crawl = App\Models\Web\Crawl::create(['seo_site_id' => $site->id, 'type' => 'audit', 'state' => 'finish', 'finish_reason' => 'completed', 'trigger' => 'user', 'depth' => 0, 'concurrency' => 1, 'is_full_audit' => true]);
    $url   = fn (string $path) => 'https://www.aw-test-derived.co.uk'.$path;
    $page  = fn (string $path, int $depth, int $status = 200) => DB::table('crawl_pages')->insertGetId([
        'crawl_id' => $crawl->id, 'url' => $url($path), 'url_hash' => md5($url($path)), 'depth' => $depth, 'link_depth' => $depth, 'status_code' => $status, 'is_indexable' => $status === 200,
        'content_type' => 'text/html', 'title' => 'Page '.$path, 'canonical' => $url($path),
    ]);
    $link = fn (string $from, string $to) => DB::table('crawl_links')->insert(['crawl_id' => $crawl->id, 'from_url_hash' => md5($url($from)), 'to_url' => $url($to), 'to_url_hash' => md5($url($to)), 'kind' => 'hyperlink', 'is_internal' => true]);

    $home = $page('/', 0);
    $page('/gone', 1, 404);
    collect(range(1, 55))->each(fn ($i) => $page('/p'.$i, 1));
    $link('/', '/gone');
    $link('/', '/p1');
    $link('/p1', '/p2');

    App\Actions\Web\Crawl\DetectCrawlIssues::run($crawl);
    $broken = DB::table('crawl_issues')->where('crawl_id', $crawl->id)->where('type', 'broken_internal_link')->get();

    expect($broken)->toHaveCount(1)
        ->and($broken->first()->crawl_page_id)->toBe($home)
        ->and(json_decode($broken->first()->details, true))->toMatchArray(['count' => 1, 'links' => [$url('/gone')]]);

    DB::table('crawl_resources')->insert(['crawl_id' => $crawl->id, 'kind' => AuditWebsite::BLOCKED_BY_ROBOTS, 'url' => $url('/'), 'url_hash' => md5('robots'.$crawl->id), 'fetch_error' => 'Blocked by robots.txt', 'created_at' => now()]);
    $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    $health = ScoreSeoAudit::make()->handle($audit, 'site_health')->scores()->where('score_key', 'site_health')->sole();

    expect($health->gate)->toBe('homepage_blocked_by_robots')
        ->and((float) $health->score)->toBe(30.0)
        ->and(collect($health->components)->firstWhere('group', 'broken_internal_links')['pages'])->toBe(1);
});

test('the AI review of an external crawl picks the home page and the pages its keywords bring most traffic to', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-review.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en']
    );
    App\Models\Web\SeoDomainKeyword::where('domain', 'aw-test-review.co.uk')->delete();
    $crawl = App\Models\Web\Crawl::create(['seo_site_id' => $site->id, 'type' => 'audit', 'state' => 'finish', 'finish_reason' => 'completed', 'trigger' => 'user', 'depth' => 0, 'concurrency' => 1, 'is_full_audit' => true]);
    $url   = fn (string $path) => 'https://www.aw-test-review.co.uk'.$path;
    foreach (['/' => 0, '/soap' => 1, '/candles' => 1, '/quiet' => 1] as $path => $depth) {
        DB::table('crawl_pages')->insert(['crawl_id' => $crawl->id, 'url' => $url($path), 'url_hash' => md5($url($path)), 'depth' => $depth, 'link_depth' => $depth, 'status_code' => 200, 'is_indexable' => true]);
    }
    foreach ([['soap', '/soap', 50], ['candles', '/candles', 200], ['candle gifts', '/candles', 30]] as [$keyword, $path, $traffic]) {
        App\Models\Web\SeoDomainKeyword::create(['domain' => 'aw-test-review.co.uk', 'country_code' => 'GB', 'language_code' => 'en', 'keyword' => $keyword, 'position' => 3, 'url' => $url($path), 'search_volume' => 100, 'estimated_traffic' => $traffic, 'fetched_at' => now()]);
    }

    expect(App\Actions\Web\Crawl\ReviewSiteAuditPagesWithAi::make()->pagesToReview($crawl)->pluck('url')->all())->toBe([$url('/'), $url('/candles'), $url('/soap')]);
});

test('Core Web Vitals of a site come from the Chrome UX Report of its origin, www included, once a week, our visitors when Chrome has none, and go in the snapshot, INI-746', function () {
    config(['app.analytics.google.crux_api_key' => 'test']);
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-speed.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    App\Models\Web\SeoPageSpeed::where('seo_site_id', $site->id)->delete();
    $record = ['record' => ['metrics' => [
        'largest_contentful_paint'  => ['percentiles' => ['p75' => 2300]],
        'interaction_to_next_paint' => ['percentiles' => ['p75' => 180]],
        'cumulative_layout_shift'   => ['percentiles' => ['p75' => '0.12']],
    ]]];
    Illuminate\Support\Facades\Http::fake(fn ($request) => $request['origin'] === 'https://www.aw-test-speed.co.uk' && $request['formFactor'] === 'PHONE'
        ? Illuminate\Support\Facades\Http::response($record)
        : Illuminate\Support\Facades\Http::response(['error' => ['code' => 404, 'message' => 'chrome ux report data not found']], 404));

    expect(App\Actions\Web\Seo\FetchSeoPageSpeed::run($site))->toBe(['mobile' => 'stored', 'desktop' => 'no_data'])
        ->and(App\Actions\Web\Seo\FetchSeoPageSpeed::run($site))->toBe(['mobile' => 'fresh', 'desktop' => 'no_data']);

    $performance = TakeSeoAuditSnapshot::run($site)['performance'];

    expect($performance['mobile'])->toMatchArray(['field_scope' => 'origin', 'lcp_ms' => 2300, 'inp_ms' => 180, 'cls' => 0.12, 'url' => 'https://www.aw-test-speed.co.uk'])
        ->and($performance['desktop'])->toBeNull();
    Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_contains($request->url(), 'pagespeedonline'));

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    App\Models\Web\SeoPageSpeed::where('seo_site_id', $internal->id)->delete();
    app()->instance(App\Actions\Web\WebVital\GetWebsitePageSpeedSummary::class, Mockery::mock(App\Actions\Web\WebVital\GetWebsitePageSpeedSummary::class)
        ->shouldReceive('handle')->andReturn(['crux' => null, 'visitors' => ['days' => 28, 'devices' => ['phone' => ['samples' => 80, 'lcp' => 2900, 'inp' => 240, 'cls' => 0.05], 'desktop' => null]]])->getMock());

    expect(App\Actions\Web\Seo\FetchSeoPageSpeed::run($internal))->toBe(['mobile' => 'visitors', 'desktop' => 'no_data'])
        ->and(App\Models\Web\SeoPageSpeed::where('seo_site_id', $internal->id)->where('strategy', 'mobile')->value('field_scope'))->toBe('visitors');

    $audit = fn () => App\Models\Web\SeoAudit::create(['seo_site_id' => $site->id, 'state' => App\Enums\Web\Seo\SeoAuditStateEnum::RUNNING, 'plan' => $site->plan, 'started_at' => now()]);
    App\Models\Web\SeoPageSpeed::where('seo_site_id', $site->id)->delete();

    $answered = $audit();
    SeoApiContext::run($site->id, $answered->id, fn () => App\Actions\Web\Seo\FetchSeoPageSpeed::run($site));

    $failed = $audit();
    SeoApiContext::run($site->id, $failed->id, fn () => SeoApiRequest::create(['provider' => 'google', 'endpoint' => 'chromeuxreport/v1/records:queryRecord', 'is_success' => false, 'rows' => 0, 'duration_ms' => 1, 'cost' => 0, 'error' => 'Permission denied on the service.']));

    expect(App\Actions\Web\Seo\FetchSeoPageSpeed::chromeAnswered($answered->id))->toBeTrue()
        ->and(App\Actions\Web\Seo\FetchSeoPageSpeed::chromeAnswered($failed->id))->toBeFalse()
        ->and(App\Actions\Web\Seo\FetchSeoPageSpeed::chromeAnswered($audit()->id))->toBeFalse();
});

test('a domain profile keeps technologies for 30 days and WHOIS for 90, WHOIS only on Paid, and the snapshot and estimate use it', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-profile.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->update(['plan' => SeoSitePlanEnum::FREE]);
    App\Models\Web\SeoDomainProfile::where('domain', 'aw-test-profile.co.uk')->delete();
    Illuminate\Support\Facades\Cache::put('dataforseo:labs_locations', ['GB' => ['location_code' => 2826, 'languages' => ['en']]]);
    $task = fn (array $result) => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'cost' => 0.01, 'tasks' => [['status_code' => 20000, 'result' => [$result]]]]);
    Illuminate\Support\Facades\Http::fake([
        '*domain_technologies*' => $task(['technologies' => ['web_development' => ['javascript_frameworks' => ['Vue.js']]]]),
        '*whois*'               => $task(['items' => [['registrar' => 'Tucows Domains Inc.', 'created_datetime' => '2001-11-23 16:06:29 +00:00', 'expiration_datetime' => '2027-11-22 23:59:59 +00:00']]]),
    ]);

    $estimate = fn () => collect(GetSeoAuditEstimate::make()->handle($site->refresh())['modules'])->keyBy('module')['domain_profile']['cost'];

    // Free: technologies only, WHOIS left out
    expect($estimate())->toBe(0.01);
    App\Actions\Web\Seo\FetchDomainProfile::run('aw-test-profile.co.uk', withWhois: $site->hasPaidFeatures());
    Illuminate\Support\Facades\Http::assertSentCount(1);
    expect(TakeSeoAuditSnapshot::run($site)['profile'])->toMatchArray(['whois_included' => false, 'registrar' => null])
        ->and($estimate())->toEqual(0);

    // Switched to Paid: WHOIS on the next audit
    $site->update(['plan' => SeoSitePlanEnum::PAID]);
    expect($estimate())->toBe(0.12);
    App\Actions\Web\Seo\FetchDomainProfile::run('aw-test-profile.co.uk', withWhois: $site->hasPaidFeatures());
    App\Actions\Web\Seo\FetchDomainProfile::run('aw-test-profile.co.uk', withWhois: $site->hasPaidFeatures());

    Illuminate\Support\Facades\Http::assertSentCount(2);
    expect(TakeSeoAuditSnapshot::run($site)['profile'])->toMatchArray([
        'technologies' => ['web_development' => ['javascript_frameworks' => ['Vue.js']]],
        'registrar'    => 'Tucows Domains Inc.', 'registered_at' => '2001-11-23', 'expires_at' => '2027-11-22',
    ])->and($estimate())->toEqual(0);

    App\Models\Web\SeoDomainProfile::where('domain', 'aw-test-profile.co.uk')->update(['technologies_date' => today()->subDays(30)]);

    expect($estimate())->toBe(0.01);
});

test('an audit exports as a PDF with the figures and sources of its snapshot, the same for Free and Paid', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-pdf.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $figures = [
        'country_code' => 'GB',
        'site'         => ['domain' => 'aw-test-pdf.co.uk', 'keywords' => 1234, 'estimated_traffic' => 5678.9, 'positions' => ['1' => 3, '2_3' => 4], 'data_dates' => ['overview' => '2026-12-01']],
        'top_keywords' => [['keyword' => 'lavender soap', 'position' => 2, 'search_volume' => 900, 'estimated_traffic' => 120.5, 'url' => 'https://aw-test-pdf.co.uk/soap', 'intent' => null, 'serp_features' => ['ai_overview']]],
        'competitors'  => [['domain' => 'rival-soaps.co.uk', 'keywords' => 4321]],
    ];
    $audit = fn (SeoSitePlanEnum $plan) => $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'plan' => $plan, 'started_at' => now(), 'finished_at' => now(), 'figures' => $figures]);

    $response = App\Actions\Web\Seo\UI\ExportSeoAuditPdf::make()->handle($site, $audit(SeoSitePlanEnum::FREE));

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');

    $html = fn (SeoSitePlanEnum $plan) => view('seo.audit-pdf', ['site' => $site, 'audit' => $audit($plan), 'figures' => $figures, 'scores' => collect(), 'comparison' => null, 'topKeywords' => 25])->render();
    $free = $html(SeoSitePlanEnum::FREE);

    expect($free)->toContain('1,234')->toContain('5,678.9')->toContain('lavender soap')->toContain('rival-soaps.co.uk')->toContain('4,321')
        ->toContain('Source: DataForSEO. Keywords from 1 Dec 2026, backlinks from -')
        ->not->toContain('watermark')
        ->and(str_replace(' · Paid</div>', ' · Free</div>', $html(SeoSitePlanEnum::PAID)))->toBe($free);

    $score = App\Actions\Web\Seo\UI\ShowSeoSiteOverview::make()->score(new App\Models\Web\SeoAuditScore([
        'score_key'  => 'site_health', 'score' => 60, 'band' => 'fair', 'missing' => [],
        'components' => [['group' => 'broken_internal_links', 'points_lost' => 2, 'pages' => 4], ['key' => 'crawl', 'points_lost' => 0]],
    ]), null);

    expect($score['components'][0]['label'])->toBe('Broken internal links')
        ->and($score['components'][1])->not->toHaveKey('label')
        ->and(view('seo.audit-pdf', ['site' => $site, 'audit' => $audit(SeoSitePlanEnum::FREE), 'figures' => $figures, 'scores' => collect(['site_health' => $score]), 'comparison' => null, 'topKeywords' => 25])->render())
        ->toContain('>Fair</span>')->toContain('Broken internal links');

    $dated = [...$figures, 'performance' => ['mobile' => ['date' => '2026-12-15', 'lcp_ms' => null, 'inp_ms' => null, 'cls' => null, 'field_scope' => null]], 'profile' => ['registered_at' => null, 'expires_at' => null, 'whois_date' => '2026-12-16', 'technologies_date' => null]];
    app()->setLocale('es');
    $spanish = view('seo.audit-pdf', ['site' => $site, 'audit' => $audit(SeoSitePlanEnum::FREE), 'figures' => $dated, 'scores' => collect(), 'comparison' => null, 'chromeAnswered' => true, 'topKeywords' => 25])->render();
    app()->setLocale('en');

    expect($spanish)->toContain('15 de dic. de 2026')->toContain('16 de dic. de 2026')->toContain('1 de dic. de 2026')
        ->toContain(e(__('Source: DataForSEO Domain Analytics, :date.', ['date' => '-'], 'es')))
        ->not->toContain('2026-12-')
        ->toContain('(IA)')
        ->not->toContain('(AI)');

    Pest\Laravel\actingAs($this->user);
    $overview = Pest\Laravel\get(route('grp.seo.sites.show', $site->id))->assertOk()->viewData('page')['props'];

    expect(json_encode($overview))->toContain('"label":"'.now()->locale('en_GB')->isoFormat('ll').'"');
});

test('the summary of an audit names the weakest score, the change and the next competitor, and orders what to do first by points lost with at most two per score', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-summary.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $audit = function (int $traffic, array $scores) use ($site) {
        $audit = $site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'plan' => SeoSitePlanEnum::FREE, 'started_at' => now(), 'finished_at' => '2026-12-01 10:00', 'formula_version' => '1.0', 'figures' => [
            'site'        => ['domain' => 'aw-test-summary.co.uk', 'keywords' => 1200, 'top_10' => 40, 'estimated_traffic' => $traffic],
            'competitors' => [['domain' => 'big.co.uk', 'estimated_traffic' => 9000], ['domain' => 'near.co.uk', 'estimated_traffic' => 2500], ['domain' => 'small.co.uk', 'estimated_traffic' => 5]],
        ]]);

        return $audit->setRelation('scores', (new App\Models\Web\SeoAuditScore())->newCollection(array_map(fn (array $score) => new App\Models\Web\SeoAuditScore($score), $scores)));
    };
    $visibility = ['score_key' => 'visibility', 'score' => 30, 'band' => 'weak', 'missing' => [], 'components' => [
        ['key' => 'O2', 'points_lost' => 20, 'value' => 40, 'benchmark_median' => 90], ['key' => 'O3', 'points_lost' => 30, 'score' => 12], ['key' => 'A2', 'points_lost' => 19, 'score' => 3],
    ]];
    $health   = ['score_key' => 'site_health', 'score' => 95, 'band' => 'excellent', 'missing' => [], 'details' => ['crawl_id' => 7], 'components' => [['group' => 'titles', 'points_lost' => 3, 'pages' => 1500], ['group' => 'length', 'points_lost' => 0.1, 'pages' => 9]]];
    $links    = ['score_key' => 'authority_rating', 'score' => 60, 'band' => 'fair', 'missing' => [], 'components' => [['key' => 'link_health', 'points_lost' => 8, 'toxic_share' => 0.5, 'broken_share' => 0.1]]];
    $previous = $audit(2000, [[...$visibility, 'score' => 32.5], $health]);
    $current  = $audit(2100, [$visibility, $health, $links]);

    $summary = App\Actions\Web\Seo\GetSeoAuditSummary::run($current, $previous);

    expect($summary['sentences'])->toBe([
        'Strongest score: Site Health 95 of 100 (Excellent). Weakest score: Visibility 30 of 100 (Weak).',
        'Keywords in Google: 1,200, of which in the top 10: 40. Estimated visits a month: 2,100.',
        'Since the audit of 1 Dec 2026: Visibility −2.5, Estimated traffic +100.',
        'By estimated traffic the site is number 3 of 4 sites compared. Next one up: near.co.uk, 2,500 visits a month.',
    ])->and(array_column($summary['recommendations'], 'points'))->toBe([30.0, 20.0, 8.0, 3.0])
        ->and(array_column(array_column($summary['recommendations'], 'route'), 'name'))->toBe(['grp.seo.sites.keywords', 'grp.seo.sites.keywords', 'grp.seo.sites.backlinks', 'grp.seo.crawler.show'])
        ->and($summary['recommendations'][2]['text'])->toBe('Review the referring domains outside our group that look toxic: 50% of them.')
        ->and($summary['recommendations'][3]['text'])->toBe('Fix the issues of the group "Titles". Pages: 1,500.');

    $current->scores->firstWhere('score_key', 'site_health')->gate = 'homepage_not_https';
    $current->formula_version = '2.0';
    $gated = App\Actions\Web\Seo\GetSeoAuditSummary::run($current, $previous);

    expect($gated['recommendations'][0]['text'])->toBe('Fix this first: The homepage is not served over HTTPS.')
        ->and($gated['sentences'][2])->toBe('Since the audit of 1 Dec 2026: Estimated traffic +100.')
        ->and(App\Actions\Web\Seo\GetSeoAuditSummary::run($site->audits()->make(['figures' => null]))['sentences'])->toBe([]);

    $ahead  = [...$visibility, 'components' => [['key' => 'O1', 'points_lost' => 17, 'value' => 346, 'benchmark_median' => 83], ['key' => 'A2', 'points_lost' => 21, 'score' => 0, 'from' => 'ranked']]];
    $broken = [...$links, 'components' => [['key' => 'link_health', 'points_lost' => 40, 'toxic_share' => 0, 'broken_share' => 1]]];
    $later  = $audit(2100, [$ahead, $broken]);
    $later->figures = [...$later->figures, 'site' => [...$later->figures['site'], 'broken_backlinks' => 86350]];
    $advice = array_column(App\Actions\Web\Seo\GetSeoAuditSummary::run($later)['recommendations'], 'text');

    expect($advice)->toBe([
        'Repair or redirect the pages that broken backlinks point to. Broken backlinks: 86,350.',
        'Get cited in more AI Overviews of the keywords the site ranks for. Now: 0 of 100.',
    ]);

    $change = fn (array $scores, string $formula = '1.0') => implode(' ', App\Actions\Web\Seo\GetSeoAuditSummary::run(tap($audit(2100, $scores))->forceFill(['formula_version' => $formula]), $later)['sentences']);

    expect($change([$ahead, $broken]))->toContain('No change in the scores or the traffic since the audit of 1 Dec 2026.')
        ->and($change([$ahead, $broken], '2.0'))->not->toContain('since the audit')
        ->and($change([$ahead, $broken, $health]))->not->toContain('since the audit')
        ->and(implode(' ', App\Actions\Web\Seo\GetSeoAuditSummary::run($previous, $later)['sentences']))->not->toContain('ince the audit');
});

test('the SEO menu holds the SEO tools of the group SEO team, WebOps keeps the rest, and the old SEO URLs redirect', function () {
    $navigation = App\Actions\UI\Grp\Layout\GetGroupNavigation::make()->handle($this->user);

    expect(collect($navigation['seo']['topMenu']['subSections'])->pluck('route.name')->all())->toBe(['grp.seo.sites.index', 'grp.seo.crawler.index', 'grp.seo.api_usage'])
        ->and(collect($navigation['website']['topMenu']['subSections'])->pluck('route.name')->all())->toBe(['grp.websites.index', 'grp.websites.videos.index', 'grp.websites.google_tag_manager.index'])
        ->and(parse_url(route('grp.seo.sites.show', 46), PHP_URL_PATH))->toBe('/seo/sites/46');

    $old = fn (string $path) => str_replace('/seo/sites', $path, route('grp.seo.sites.index'));

    Pest\Laravel\actingAs($this->user);
    Pest\Laravel\get($old('/websites/seo/portfolio'))->assertStatus(301)->assertRedirectContains('/seo/sites');
    Pest\Laravel\get($old('/websites/seo/sites/46'))->assertStatus(301)->assertRedirectContains('/seo/sites/46');
    Pest\Laravel\get($old('/websites/crawler/12/structure'))->assertStatus(301)->assertRedirectContains('/seo/crawler/12/structure');
});

test('the workspace of an SEO site shows every tab of our own sites, and Traffic and Search Console but not the website-only tabs on an external site or a group domain outside Aiku', function () {
    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $external = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-workspace.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $groupDomain = SyncSeoSites::make()->syncGroupDomain(group(), 'aw-test-group-domain.co.uk');
    $tabs = fn (SeoSite $site) => array_keys(App\Enums\UI\Web\SeoSiteTabsEnum::workspace($site, App\Enums\UI\Web\SeoSiteTabsEnum::OVERVIEW)['navigation']);

    $workspace = App\Enums\UI\Web\SeoSiteTabsEnum::workspace($internal, App\Enums\UI\Web\SeoSiteTabsEnum::SEARCH_CONSOLE);

    expect($tabs($internal))->toBe(['overview', 'keywords', 'backlinks', 'competitors', 'ai_visibility', 'site_audit', 'traffic', 'search_console', 'page_speed', 'missing_pages', 'content'])
        ->and($tabs($external))->toBe(['overview', 'keywords', 'backlinks', 'competitors', 'ai_visibility', 'site_audit', 'traffic', 'search_console'])
        ->and($tabs($groupDomain))->toBe(['overview', 'keywords', 'backlinks', 'competitors', 'ai_visibility', 'site_audit', 'traffic', 'search_console'])
        ->and($workspace['current'])->toBe('search_console')
        ->and($workspace['routes']['search_console'])->toBe(['name' => 'grp.seo.sites.search_console', 'parameters' => [$internal->id]]);
});

test('the SEO team manages the competitors of any SEO site from its Competitors tab, at most five, and the shop page redirects there', function () {
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-rivals.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->competitors()->delete();
    Pest\Laravel\actingAs($this->user);
    $add = fn (string $domain) => Pest\Laravel\post(route('grp.models.group.seo_site.competitor.store', $site->id), ['domain' => $domain]);

    $add('https://www.Rival-One.co.uk/shop')->assertSessionHasNoErrors();
    $add('rival-one.co.uk')->assertSessionHasErrors('domain');
    $add('aw-test-rivals.co.uk')->assertSessionHasErrors('domain');
    foreach (['rival-two.co.uk', 'rival-three.co.uk', 'rival-four.co.uk', 'rival-five.co.uk'] as $domain) {
        $add($domain)->assertSessionHasNoErrors();
    }
    $add('rival-six.co.uk')->assertSessionHasErrors('domain');

    $competitor = $site->competitors()->where('domain', 'rival-one.co.uk')->sole();

    expect($site->competitors()->count())->toBe(5)
        ->and($competitor->brand_terms)->toBe(['rival-one', 'rival one']);

    Pest\Laravel\patch(route('grp.models.seo_competitor.update', $competitor->id), ['label' => 'Rival', 'brand_terms' => 'Rival One, RIVAL, rival'])->assertSessionHasNoErrors();
    expect($competitor->refresh()->only(['label', 'brand_terms']))->toBe(['label' => 'Rival', 'brand_terms' => ['rival one', 'rival']]);

    Pest\Laravel\delete(route('grp.models.seo_competitor.delete', $competitor->id));
    expect($site->competitors()->count())->toBe(4);

    Pest\Laravel\get(route('grp.seo.sites.competitors', [$site->id, 'tab' => 'keyword_gap']))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Web/SeoSiteCompetitors', false)
            ->where('workspace.current', 'competitors')
            ->where('maxCompetitors', 5)
            ->where('keyword_gap.paid_only', true));
    Pest\Laravel\get(route('grp.seo.sites.export_table', [$site->id, 'keyword_gap', 'gap_domains' => 'rival-two.co.uk']))->assertNotFound();

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    Pest\Laravel\get(route('grp.org.shops.show.seo.competitors.show', [$this->organisation->slug, $this->shop->slug, 'tab' => 'comparison']))
        ->assertStatus(301)
        ->assertRedirectContains('/seo/sites/'.$internal->id.'/competitors?tab=comparison');
});

test('the Backlinks tab works for any SEO site: summary and referring domains on every plan, the link list and the gap on Paid, and the shop page redirects there, INI-712', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Pest\Laravel\actingAs($this->user);

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-links.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    App\Models\Web\SeoBacklink::where('seo_site_id', $site->id)->delete();
    App\Models\Web\SeoBacklinkSummary::where('domain', $site->domain)->delete();
    App\Models\Web\SeoReferringDomain::where('domain', $site->domain)->delete();

    $task = fn (array $result) => Illuminate\Support\Facades\Http::response(['status_code' => 20000, 'cost' => 0.01, 'tasks' => [['status_code' => 20000, 'result' => [$result]]]]);
    Illuminate\Support\Facades\Http::fake([
        '*backlinks/summary/live*'           => $task(['rank' => 40, 'backlinks' => 12, 'referring_domains' => 2, 'referring_main_domains' => 2]),
        '*backlinks/referring_domains/live*' => $task(['total_count' => 2, 'items' => [['domain' => 'blog-a.com', 'rank' => 50, 'backlinks' => 10], ['domain' => 'blog-b.com', 'rank' => 20, 'backlinks' => 2]]]),
        '*backlinks/backlinks/live*'         => $task(['items' => [['url_from' => 'https://blog-a.com/post', 'url_to' => 'https://aw-test-links.co.uk/soap', 'domain_from' => 'blog-a.com', 'domain_from_rank' => 50, 'anchor' => 'lavender soap', 'dofollow' => true]]]),
    ]);
    $props = fn (string $tab) => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.backlinks', [$site->id, 'tab' => $tab]))->assertOk()->viewData('page')['props']), true);

    // Free: the summary and the referring domains, not the link list
    App\Actions\Web\Seo\FetchBacklinks::run($site);

    expect(App\Models\Web\SeoBacklink::where('seo_site_id', $site->id)->count())->toBe(0)
        ->and($props('overview')['overview']['latest']['referring_domains'])->toBe(2)
        ->and(collect($props('referring_domains')['referring_domains']['data'])->pluck('referring_domain')->all())->toBe(['blog-a.com', 'blog-b.com'])
        ->and($props('backlinks')['backlinks'])->toBe(['paid_only' => true])
        ->and($props('gap')['gap'])->toBe(['paid_only' => true])
        ->and($props('overview')['workspace']['current'])->toBe('backlinks')
        ->and($props('overview')['fetchRoute'])->toBe(['name' => 'grp.models.group.seo_site.backlink_fetch.store', 'parameters' => [$site->id]]);

    // Paid: the link list too, kept on the site without a website
    $site->update(['plan' => SeoSitePlanEnum::PAID]);
    expect(collect(GetSeoAuditEstimate::make()->handle($site)['modules'])->keyBy('module')['backlinks'])->toMatchArray(['domains' => 1, 'cost' => 0.24]);

    App\Actions\Web\Seo\FetchBacklinks::run($site);
    $link = App\Models\Web\SeoBacklink::where('seo_site_id', $site->id)->sole();

    expect($link->website_id)->toBeNull()
        ->and($link->anchor)->toBe('lavender soap')
        ->and(collect($props('backlinks')['backlinks']['data'])->pluck('anchor')->all())->toBe(['lavender soap'])
        ->and($props('gap')['gap'])->toHaveKeys(['competitors', 'domains', 'max'])
        ->and(collect(GetSeoAuditEstimate::make()->handle($site)['modules'])->keyBy('module')['backlinks']['cost'])->toBe(0.0);

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    Pest\Laravel\get(route('grp.org.shops.show.seo.backlinks.show', [$this->organisation->slug, $this->shop->slug, 'tab' => 'referring_domains']))
        ->assertStatus(301)
        ->assertRedirectContains('/seo/sites/'.$internal->id.'/backlinks?tab=referring_domains');
});

test('the AI visibility tab works for any SEO site: prompts, brand names, answers and citations of its own domain, and the shop page redirects there, INI-713', function () {
    config(['services.dataforseo.login' => null, 'services.dataforseo.password' => null]);
    Pest\Laravel\actingAs($this->user);

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-ai.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->aiPrompts()->delete();
    $site->competitors()->delete();
    $rival = $site->competitors()->create(['domain' => 'rival-candles.co.uk', 'label' => 'Rival Candles']);

    Pest\Laravel\post(route('grp.models.group.seo_site.ai_prompt.store', $site->id), ['prompt' => 'Where can I buy scented candles in bulk?', 'country_code' => 'gb', 'language_code' => 'en'])->assertSessionHasNoErrors();
    Pest\Laravel\post(route('grp.models.group.seo_site.ai_prompt.store', $site->id), ['prompt' => 'Where can I buy scented candles in bulk?', 'country_code' => 'GB', 'language_code' => 'en'])->assertSessionHasErrors('prompt');
    Pest\Laravel\patch(route('grp.models.group.seo_site.ai_brand_names.update', $site->id), ['names' => ['AI Test Candles', 'ai test candles']])->assertSessionHasNoErrors();

    $prompt = $site->aiPrompts()->sole();

    expect($site->refresh()->ai_brand_names)->toBe(['AI Test Candles'])
        ->and(App\Actions\Web\Seo\StoreSeoAiAnswer::brandNames($site))->toBe(['AI Test Candles']);

    App\Actions\Web\Seo\StoreSeoAiAnswer::make()->handle($prompt, [
        'datetime' => now()->toDateTimeString(),
        'model'    => 'gpt-test',
        'markdown' => "Good places:\n\n1. **AI Test Candles** sells in bulk\n2. **Rival Candles** has trade prices\n",
        'sources'  => [
            ['url' => 'https://www.aw-test-ai.co.uk/bulk', 'title' => 'Bulk candles'],
            ['url' => 'https://rival-candles.co.uk/trade', 'title' => 'Trade'],
        ],
    ]);

    $props = fn (string $tab) => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.ai_visibility', [$site->id, 'tab' => $tab]))->assertOk()->viewData('page')['props']), true);
    $latest = $props('prompts')['prompts']['prompts'][0]['latest'];
    $cited  = $props('cited_pages')['cited_pages'];
    $ours   = $props('overview')['overview']['brands'][0];

    expect($latest['is_mentioned'])->toBeTrue()
        ->and($latest['brand_position'])->toBe(1)
        ->and($latest['is_cited'])->toBeTrue()
        ->and($latest['our_citations'])->toBe([['url' => 'https://www.aw-test-ai.co.uk/bulk', 'title' => 'Bulk candles']])
        ->and($latest['competitors'])->toBe([['name' => 'Rival Candles', 'is_mentioned' => true, 'is_cited' => true]])
        ->and(collect($cited['pages'])->pluck('url')->all())->toBe(['https://www.aw-test-ai.co.uk/bulk'])
        ->and(collect($cited['domains'])->firstWhere('domain', 'aw-test-ai.co.uk')['is_ours'])->toBeTrue()
        ->and(collect($cited['domains'])->firstWhere('domain', 'rival-candles.co.uk')['competitor'])->toBe('Rival Candles')
        ->and($ours['domain'])->toBe('aw-test-ai.co.uk')
        ->and($ours['mention_rate'])->toEqual(100)
        ->and($props('overview')['workspace']['current'])->toBe('ai_visibility')
        ->and($props('overview')['runRoute'])->toBe(['name' => 'grp.models.group.seo_site.ai_visibility_run.store', 'parameters' => [$site->id]])
        ->and($props('overview')['overview']['prompts'])->toBe(['active' => 1, 'answered' => 1]);

    $prompt->update(['is_active' => false]);
    expect($props('overview')['overview']['prompts'])->toBe(['active' => 0, 'answered' => 0]);
    $prompt->update(['is_active' => true]);

    Pest\Laravel\post(route('grp.models.group.seo_site.ai_visibility_run.store', $site->id))->assertSessionHasErrors('fetch');

    // Scheduled runs keep to our live websites; an external site's prompts run on demand
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Queue::fake();
    $prompt->update(['last_run_at' => null, 'queued_at' => null]);

    App\Actions\Web\Seo\AskSeoAiPrompts::run();
    Illuminate\Support\Facades\Queue::assertNotPushed(App\Actions\Web\Seo\AskSeoAiPrompt::class, fn ($job) => $job->parameters[0]->is($prompt));

    expect(App\Actions\Web\Seo\AskSeoAiPrompts::run($site))->toBe(1);

    $prompt->refresh()->update(['last_run_at' => today()->subDays(2), 'queued_at' => null]);
    Pest\Laravel\post(route('grp.models.group.seo_site.ai_visibility_run.store', $site->id))
        ->assertSessionHas('notification', fn (array $notification) => $notification['title'] === 'No prompt is due' && str_contains($notification['description'], today()->addDays(5)->isoFormat('LL')));

    $prompt->refresh()->update(['last_run_at' => null, 'queued_at' => null]);
    Pest\Laravel\post(route('grp.models.group.seo_site.ai_visibility_run.store', $site->id))
        ->assertSessionHas('notification', fn (array $notification) => $notification['title'] === 'Sending 1 prompt to ChatGPT');

    Pest\Laravel\post(route('grp.models.group.seo_site.ai_visibility_run.store', $site->id))
        ->assertSessionHas('notification', fn (array $notification) => $notification['title'] === '1 prompt is still being asked');

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    Pest\Laravel\get(route('grp.org.shops.show.seo.ai_visibility.show', [$this->organisation->slug, $this->shop->slug, 'tab' => 'prompts']))
        ->assertStatus(301)
        ->assertRedirectContains('/seo/sites/'.$internal->id.'/ai-visibility?tab=prompts');
});

test('the Site audit tab reads the latest audit crawl of any SEO site, a capped Free crawl included, and the shop pages redirect there, INI-714', function () {
    Pest\Laravel\actingAs($this->user);
    Illuminate\Support\Facades\Queue::fake();

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-crawl.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    App\Models\Web\Crawl::where('seo_site_id', $site->id)->delete();

    $crawl = App\Models\Web\Crawl::create([
        'seo_site_id' => $site->id, 'base_url' => 'https://aw-test-crawl.co.uk', 'type' => App\Enums\Web\Crawl\CrawlTypeEnum::AUDIT, 'state' => App\Enums\Web\Crawl\CrawlStateEnum::FINISH,
        'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 1, 'max_pages' => 100, 'is_full_audit' => false,
        'end_at' => now(), 'health_score' => 80, 'finish_reason' => 'completed', 'urls_processed' => 1, 'number_errors' => 1,
    ]);
    $page = App\Models\Web\CrawlPage::create(['crawl_id' => $crawl->id, 'url' => 'https://aw-test-crawl.co.uk/soap', 'url_hash' => md5('https://aw-test-crawl.co.uk/soap'), 'status_code' => 200, 'title' => 'Soap', 'link_depth' => 1]);
    App\Models\Web\CrawlIssue::create(['crawl_id' => $crawl->id, 'crawl_page_id' => $page->id, 'type' => App\Enums\Web\Crawl\CrawlIssueTypeEnum::MISSING_H1, 'severity' => App\Enums\Web\Crawl\CrawlIssueTypeEnum::MISSING_H1->severity()]);

    $props = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.site_audit', $site->id))->assertOk()->viewData('page')['props']), true);

    expect($props['audit']['latest']['id'])->toBe($crawl->id)
        ->and(collect($props['audit']['issues'])->pluck('type')->all())->toBe(['missing_h1'])
        ->and($props['workspace']['current'])->toBe('site_audit')
        ->and($props['runRoute']['name'])->toBe('grp.models.group.seo_site.site_audit.store');

    $issue = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.site_audit.issue', [$site->id, 'missing_h1']))->assertOk()->viewData('page')['props']), true);

    expect(collect($issue['data']['data'])->pluck('url')->all())->toBe(['https://aw-test-crawl.co.uk/soap'])
        ->and($issue['askToFixRoute'])->toBeNull()
        ->and($issue['webpageParameters'])->toBeNull();

    Pest\Laravel\get(route('grp.seo.sites.site_audit.pages', $site->id))->assertOk();
    Pest\Laravel\get(route('grp.seo.sites.site_audit.export', $site->id))->assertOk()->assertDownload();
    Pest\Laravel\get(route('grp.seo.sites.export_table', [$site->id, 'site_audit_issue_pages', 'issue_type' => 'missing_h1']))->assertOk()->assertDownload();

    // Run audit now starts the external site's crawl, not a website's
    Pest\Laravel\post(route('grp.models.group.seo_site.site_audit.store', $site->id))->assertSessionHasNoErrors();
    $started = App\Models\Web\Crawl::where('seo_site_id', $site->id)->latest('id')->first();

    expect($started->id)->not->toBe($crawl->id)
        ->and($started->website_id)->toBeNull()
        ->and($started->max_pages)->toBe(App\Actions\Web\Crawl\AuditWebsite::FREE_MAX_PAGES);

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    Pest\Laravel\get(route('grp.org.shops.show.seo.site_audit.issue', [$this->organisation->slug, $this->shop->slug, 'missing_h1']))
        ->assertStatus(301)
        ->assertRedirectContains('/seo/sites/'.$internal->id.'/site-audit/issues/missing_h1');
    Pest\Laravel\get(route('grp.org.shops.show.seo.site_audit.show', [$this->organisation->slug, $this->shop->slug]))
        ->assertStatus(301)
        ->assertRedirectContains('/seo/sites/'.$internal->id.'/site-audit');

    App\Models\Web\Crawl::where('seo_site_id', $site->id)->delete();
});

test('our own SEO site has Search Console, Page speed, Missing pages and Content tabs, an external one none of them, INI-715', function () {
    Pest\Laravel\actingAs($this->user);

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $external = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-internal-tabs.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en']
    );

    $webpage = $this->website->webpages()->first() ?? App\Actions\Web\Webpage\StoreWebpage::make()->action($this->website, ['code' => 'seo-content-test', 'url' => 'seo-content-test', 'type' => App\Enums\Web\Webpage\WebpageTypeEnum::CONTENT, 'sub_type' => App\Enums\Web\Webpage\WebpageSubTypeEnum::CONTENT]);
    $suggestion = App\Models\Web\SeoContentSuggestion::create([
        'website_id' => $this->website->id, 'webpage_id' => $webpage->id, 'field' => 'description', 'current_value' => null, 'suggestion' => 'A clear meta description of this test page.',
        'reason' => 'missing_meta_description', 'state' => App\Enums\Web\Seo\SeoContentSuggestionStateEnum::PENDING,
    ]);

    foreach (['search_console' => 'search_queries', 'page_speed' => 'data', 'missing_pages' => 'missing_pages', 'content' => 'suggestions'] as $tab => $prop) {
        $props = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.'.$tab, $internal->id))->assertOk()->viewData('page')['props']), true);

        expect($props['workspace']['current'])->toBe($tab)
            ->and($props)->toHaveKey($prop);

        if ($tab !== 'search_console') {
            Pest\Laravel\get(route('grp.seo.sites.'.$tab, $external->id))->assertNotFound();
        }
    }

    $content = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.content', $internal->id))->viewData('page')['props']), true);

    expect(collect($content['suggestions'])->firstWhere('id', $suggestion->id)['webpage']['code'])->toBe($webpage->code)
        ->and($content['content_briefs']['storeRoute'])->toBe(['name' => 'grp.models.group.seo_site.content_brief.store', 'parameters' => [$internal->id]]);

    Pest\Laravel\patch(route('grp.models.seo_content_suggestion.dismiss', $suggestion->id))->assertSessionHasNoErrors();

    expect($suggestion->refresh()->state)->toBe(App\Enums\Web\Seo\SeoContentSuggestionStateEnum::DISMISSED);
});

test('an SEO site without a website of ours connects its Search Console property with Check access, shows its queries, and disconnects keeping the data, INI-759', function () {
    Pest\Laravel\actingAs($this->user);
    $site = SeoSite::updateOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-gsc-client.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en', 'search_console_site_url' => null]
    );
    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $props    = fn () => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.search_console', $site->id))->assertOk()->viewData('page')['props']), true);

    $before = $props();
    expect($before['search']['is_connected'])->toBeFalse()
        ->and($before['connection']['connect'])->toBe(['name' => 'grp.models.group.seo_site.search_console.connect', 'parameters' => [$site->id], 'method' => 'post'])
        ->and(array_keys($before['tabs']['navigation']))->toBe(['search_queries', 'search_opportunities']);

    $settings = group()->settings;
    group()->update(['settings' => data_set($settings, 'gcp.oauthClientSecret', null)]);
    config(['app.analytics.google.client_oauth_secret' => null]);
    Pest\Laravel\post(route('grp.models.group.seo_site.search_console.connect', $site->id))->assertSessionHasErrors('search_console');
    Pest\Laravel\post(route('grp.models.group.seo_site.search_console.connect', $internal->id))->assertNotFound();

    $site->update(['search_console_site_url' => 'sc-domain:aw-test-gsc-client.co.uk']);
    App\Models\Web\SeoSearchConsoleDay::create(['seo_site_id' => $site->id, 'date' => today()->subDays(3), 'country' => 'gbr', 'device' => 'mobile', 'clicks' => 7, 'impressions' => 140, 'position' => 4.5]);
    App\Models\Web\SeoSearchConsoleQuery::create(['seo_site_id' => $site->id, 'date' => today()->subDays(3), 'page_url' => 'https://aw-test-gsc-client.co.uk/', 'query' => 'gsc client query', 'page_query_hash' => md5('x'), 'clicks' => 7, 'impressions' => 140, 'position' => 4.5]);

    $after = $props();
    expect($after['search']['is_connected'])->toBeTrue()
        ->and($after['search']['site_url'])->toBe('sc-domain:aw-test-gsc-client.co.uk')
        ->and($after['search']['clicks'])->toBe(7)
        ->and($after['search_queries']['data'][0]['query'])->toBe('gsc client query');

    Pest\Laravel\delete(route('grp.models.group.seo_site.search_console.disconnect', $site->id))->assertSessionHasNoErrors();

    expect($site->refresh()->search_console_site_url)->toBeNull()
        ->and(App\Models\Web\SeoSearchConsoleDay::where('seo_site_id', $site->id)->count())->toBe(1)
        ->and(App\Actions\Web\SearchConsole\FetchSeoSiteSearchConsole::run($site))->toBe(0);
});

test('SEO > Site crawler lists the audit crawls of every SEO site, external ones included, and WebOps only the cache warming crawls, INI-716', function () {
    Pest\Laravel\actingAs($this->user);

    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $external = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-crawler-split.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $crawl = fn (array $attributes) => App\Models\Web\Crawl::create([
        'base_url' => 'https://example.test', 'state' => App\Enums\Web\Crawl\CrawlStateEnum::FINISH, 'trigger' => CrawlTriggerEnum::USER, 'depth' => 0, 'concurrency' => 1, ...$attributes,
    ]);

    $externalAudit = $crawl(['seo_site_id' => $external->id, 'type' => App\Enums\Web\Crawl\CrawlTypeEnum::AUDIT, 'name' => 'split external']);
    $internalAudit = $crawl(['website_id' => $this->website->id, 'type' => App\Enums\Web\Crawl\CrawlTypeEnum::AUDIT, 'name' => 'split internal']);
    $cacheWarming  = $crawl(['website_id' => $this->website->id, 'type' => App\Enums\Web\Crawl\CrawlTypeEnum::HTML, 'name' => 'split warming']);

    $listed = fn (array $query = []) => collect(json_decode(json_encode(Pest\Laravel\get(route('grp.seo.crawler.index', [...$query, 'filter' => ['global' => 'split']]))->assertOk()->viewData('page')['props']['data']), true)['data']);

    expect($listed()->pluck('id')->sort()->values()->all())->toBe(collect([$externalAudit->id, $internalAudit->id])->sort()->values()->all())
        ->and($listed()->firstWhere('id', $externalAudit->id)['website_domain'])->toBe('aw-test-crawler-split.co.uk')
        ->and($listed(['site' => $external->id])->pluck('id')->all())->toBe([$externalAudit->id])
        ->and($listed(['site' => $internal->id])->pluck('id')->all())->toBe([$internalAudit->id]);

    app()->instance('request', Illuminate\Http\Request::create('/'));
    expect(App\Actions\Web\Crawl\UI\IndexCrawls::make()->handle($this->website)->getCollection()->pluck('id')->all())->toContain($cacheWarming->id)->not->toContain($internalAudit->id);

    App\Models\Web\Crawl::whereKey([$externalAudit->id, $internalAudit->id, $cacheWarming->id])->delete();
});

test('our SEO site with a website has a Traffic tab showing its Website analytics traffic, INI-752', function () {
    Pest\Laravel\actingAs($this->user);

    $site        = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $groupDomain = SyncSeoSites::make()->syncGroupDomain(group(), 'aw-test-traffic-domain.co.uk');

    Pest\Laravel\get(route('grp.seo.sites.traffic', [$site->id]))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Web/WebsiteTraffic', false)
            ->where('workspace.current', 'traffic')
            ->where('site.id', $site->id)
            ->where('pageTabs.current', 'overview')
            ->where('website.domain', $this->website->domain)
            ->has('performance'));

    Pest\Laravel\get(route('grp.seo.sites.traffic', [$site->id, 'tab' => 'visitors']))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('pageTabs.current', 'visitors')
            ->has('visitors.table'));

    Pest\Laravel\get(route('grp.seo.sites.traffic', [$groupDomain->id]))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->component('Org/Web/SeoSiteGa4Traffic', false));
});

test('an SEO site without a website of ours connects its GA4 property, shows sessions by channel and landing page compared with the previous period, keeps organic sessions in the audit, and disconnects keeping the data, INI-760', function () {
    Pest\Laravel\actingAs($this->user);
    $site = SeoSite::updateOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-ga4-client.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en', 'ga4_property' => null]
    );
    $internal = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $traffic  = fn (array $query = []) => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.traffic', [$site->id, ...$query]))->assertOk()->viewData('page')['props']), true);

    expect($traffic()['traffic']['is_connected'])->toBeFalse()
        ->and($traffic()['connection']['connect']['name'])->toBe('grp.models.group.seo_site.ga4.connect');

    $settings = group()->settings;
    group()->update(['settings' => data_set($settings, 'gcp.oauthClientSecret', null)]);
    config(['app.analytics.google.client_oauth_secret' => null]);
    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $site->id))->assertSessionHasErrors('ga4');
    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $internal->id))->assertNotFound();

    $site->update(['ga4_property' => 'properties/123']);
    $day = fn (int $ago, string $channel, int $sessions, float $conversions) => App\Models\Web\SeoGa4Day::create(['seo_site_id' => $site->id, 'date' => today()->subDays($ago), 'channel' => $channel, 'sessions' => $sessions, 'users' => $sessions, 'new_users' => 1, 'engaged_sessions' => 1, 'conversions' => $conversions, 'revenue' => 10]);
    $day(3, 'Organic Search', 40, 2);
    $day(3, 'Direct', 10, 1);
    $day(40, 'Organic Search', 20, 1);
    App\Models\Web\SeoGa4LandingPage::create(['seo_site_id' => $site->id, 'date' => today()->subDays(3), 'landing_page' => '/sale', 'landing_page_hash' => md5('/sale'), 'sessions' => 30, 'conversions' => 2]);

    $this->user->update(['settings' => [...($this->user->settings ?? []), 'selected_interval' => 'ctm', 'range_interval' => today()->subDays(29)->format('Ymd').'-'.today()->format('Ymd')]]);
    $props = $traffic(['compare' => 'previous_period'])['traffic'];

    expect($props['is_connected'])->toBeTrue()
        ->and($props['totals']['sessions'])->toBe(50)
        ->and($props['totals']['organic_sessions'])->toBe(40)
        ->and($props['comparison']['organic_sessions'])->toBe(20)
        ->and(collect($props['channels'])->pluck('channel')->all())->toBe(['Organic Search', 'Direct'])
        ->and($props['landing_pages'][0])->toEqual(['landing_page' => '/sale', 'sessions' => 30, 'conversions' => 2])
        ->and(App\Actions\Web\Seo\GetSeoGa4Traffic::lastDays($site))->toBe(['organic_sessions' => 40, 'organic_conversions' => 2.0, 'sessions' => 50])
        ->and(App\Actions\Web\Seo\TakeSeoAuditSnapshot::run($site)['site']['ga4_organic_sessions'])->toBe(40);

    Pest\Laravel\delete(route('grp.models.group.seo_site.ga4.disconnect', $site->id))->assertSessionHasNoErrors();

    expect($site->refresh()->ga4_property)->toBeNull()
        ->and(App\Models\Web\SeoGa4Day::where('seo_site_id', $site->id)->count())->toBe(3)
        ->and(App\Actions\Web\Seo\GetSeoGa4Traffic::lastDays($site))->toBeNull()
        ->and(App\Actions\Web\Seo\FetchSeoSiteGa4::run($site))->toBe(0);
});

test('traffic opens from Website analytics, and the old shop SEO dashboard addresses land on Traffic or on the SEO site, INI-717', function () {
    Pest\Laravel\actingAs($this->user);

    $site    = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $webpage = $this->website->webpages()->firstOrFail();
    $old     = fn (string $name, array $extra = []) => route('grp.org.shops.show.seo.'.$name, [$this->organisation->slug, $this->shop->slug, ...$extra]);
    $traffic = fn (string $name = '', array $extra = []) => route('grp.org.shops.show.web.analytics.traffic'.$name, [$this->organisation->slug, $this->shop->slug, $this->website->slug, ...$extra]);

    Pest\Laravel\get($traffic('', ['tab' => 'visitors']))
        ->assertOk()
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Web/WebsiteTraffic', false)
            ->where('pageTabs.current', 'visitors')
            ->has('visitors.table'));
    Pest\Laravel\get($traffic('.webpage', [$webpage->slug]))->assertOk();

    Pest\Laravel\get($old('dashboard'))->assertStatus(301)->assertRedirect($traffic());
    Pest\Laravel\get($old('dashboard', ['tab' => 'journey']))->assertRedirect($traffic('', ['tab' => 'journey']));
    Pest\Laravel\get($old('visitors.index'))->assertRedirect($traffic('', ['tab' => 'visitors']));
    Pest\Laravel\get($old('page_views.index'))->assertRedirect($traffic('', ['tab' => 'page_views']));
    Pest\Laravel\get($old('visitors.webpage', [$webpage->slug]))->assertRedirect($traffic('.webpage', [$webpage->slug]));
    Pest\Laravel\get($old('page_views.visitor', [123]))->assertRedirect($traffic('.visitor', [123]));
    Pest\Laravel\get($old('not_found.index'))->assertRedirect(route('grp.seo.sites.missing_pages', $site->id));
    Pest\Laravel\get($old('dashboard', ['tab' => 'missing_pages']))->assertRedirect(route('grp.seo.sites.missing_pages', $site->id));
    Pest\Laravel\get($old('dashboard', ['table' => 'search_opportunities']))->assertRedirect(route('grp.seo.sites.search_console', [$site->id, 'tab' => 'search_opportunities']));
    Pest\Laravel\get($old('dashboard', ['table' => 'page_speed']))->assertRedirect(route('grp.seo.sites.page_speed', $site->id));
});

test('the SEO team subscribes to the weekly report of any SEO site, and an external site gets the parts that need no website of ours, INI-718', function () {
    Pest\Laravel\actingAs($this->user);
    Illuminate\Support\Facades\Notification::fake();

    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-weekly.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en']
    );
    App\Models\Web\SeoReportSubscription::where('seo_site_id', $site->id)->delete();
    $site->trackedKeywords()->create([
        'keyword' => 'weekly soap', 'country_code' => 'GB', 'language_code' => 'en', 'device' => App\Enums\Web\Seo\SeoKeywordDeviceEnum::DESKTOP, 'frequency' => 'weekly',
        'position' => 3, 'previous_position' => 8, 'last_checked_at' => now(), 'previous_checked_at' => now()->subWeek(),
    ]);
    App\Models\Web\SeoBacklinkSummary::updateOrCreate(['domain' => $site->domain, 'date' => today()], ['backlinks' => 10, 'referring_domains' => 4, 'referring_main_domains' => 4]);

    $header = fn () => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.show', $site->id))->assertOk()->viewData('page')['props']['site']), true)['report_subscription'];

    expect($header())->toBe(['is_subscribed' => false, 'route' => ['name' => 'grp.models.group.seo_site.report_subscription.toggle', 'parameters' => [$site->id]]]);

    Pest\Laravel\post(route('grp.models.group.seo_site.report_subscription.toggle', $site->id))->assertSessionHasNoErrors();

    expect($header()['is_subscribed'])->toBeTrue()
        ->and(collect(App\Actions\Web\Seo\GetSeoWeeklyReport::run($site))->pluck('title')->all())->toBe([__('Tracked keywords'), __('Backlinks')]);

    App\Actions\Web\Seo\SendSeoWeeklyReports::run();

    Illuminate\Support\Facades\Notification::assertSentTo($this->user, App\Notifications\SeoWeeklyReportNotification::class);

    Pest\Laravel\post(route('grp.models.group.seo_site.report_subscription.toggle', $site->id));
    expect($header()['is_subscribed'])->toBeFalse();
});

test('no shop page shows SEO any more: the shop menu has no SEO, the old shop export lands on the SEO site, and Traffic exports its own tables, INI-719', function () {
    Pest\Laravel\actingAs($this->user);

    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());

    expect(App\Actions\UI\Grp\Layout\GetShopNavigation::make()->handle($this->shop->refresh(), $this->user))->not->toHaveKey('seo');

    Pest\Laravel\get(route('grp.org.shops.show.seo.export', [$this->organisation->slug, $this->shop->slug, 'tracked_keywords']))
        ->assertStatus(301)
        ->assertRedirect(route('grp.seo.sites.export_table', [$site->id, 'tracked_keywords']));

    Pest\Laravel\get(route('grp.org.shops.show.web.analytics.traffic.export', [$this->organisation->slug, $this->shop->slug, $this->website->slug, 'top_pages']))->assertOk()->assertDownload();
    Pest\Laravel\get(route('grp.org.shops.show.web.analytics.traffic.export', [$this->organisation->slug, $this->shop->slug, $this->website->slug, 'tracked_keywords']))->assertNotFound();
});

test('starting an audit while one is running is refused and queues nothing; a running audit started 3 hours ago is failed and a new one starts', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Queue::fake();
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-start.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->audits()->delete();
    $budget = SeoApiBudget::monthlyBudget();
    UpdateSeoApiBudget::make()->handle(group(), SeoApiBudget::monthSpend() + 1000);
    Pest\Laravel\actingAs($this->user);
    $start = fn () => Pest\Laravel\post(route('grp.models.group.seo_site.audit.store', $site->id));

    try {
        $stale = $site->audits()->create(['state' => SeoAuditStateEnum::RUNNING, 'started_at' => now()->subHours(3)]);
        $start()->assertSessionHasNoErrors();
        $start()->assertSessionHasErrors('audit');
    } finally {
        UpdateSeoApiBudget::make()->handle(group(), $budget);
    }

    expect($stale->refresh()->state)->toBe(SeoAuditStateEnum::FAILED)
        ->and($stale->error)->toBe('The audit was interrupted.')
        ->and($site->audits()->where('state', SeoAuditStateEnum::RUNNING)->count())->toBe(1);
    RunSeoAudit::assertPushed(1);
});

test('the monthly audit queues our active sites and Paid external ones, not Free, inactive, recently audited or running ones, and the Overview marks it scheduled, INI-758', function () {
    Illuminate\Support\Facades\Queue::fake();
    $site = fn (string $domain, array $labels) => SeoSite::updateOrCreate(['group_id' => $this->shop->group_id, 'domain' => $domain, 'country_code' => 'GB'], [...$labels, 'language_code' => 'en']);
    $ours     = $site('aw-monthly-ours.co.uk', ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => null]);
    $paid     = $site('aw-monthly-paid.co.uk', ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => SeoSitePlanEnum::PAID]);
    $free     = $site('aw-monthly-free.co.uk', ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => SeoSitePlanEnum::FREE]);
    $inactive = $site('aw-monthly-inactive.co.uk', ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::INACTIVE, 'plan' => null]);
    $recent   = $site('aw-monthly-recent.co.uk', ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => null]);
    $running  = $site('aw-monthly-running.co.uk', ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => null]);
    $old      = $ours->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now()->subDays(30), 'finished_at' => now()->subDays(30), 'user_id' => $this->user->id]);
    $recent->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now()->subDays(2), 'finished_at' => now()->subDays(2)]);
    $running->audits()->create(['state' => SeoAuditStateEnum::RUNNING, 'started_at' => now()]);

    RunScheduledSeoAudits::run();

    $queued = fn (SeoSite $s) => fn ($action, array $parameters) => $parameters[0]->is($s);
    RunSeoAudit::assertPushed(1, $queued($ours));
    RunSeoAudit::assertPushed(1, $queued($paid));
    foreach ([$free, $inactive, $recent, $running] as $skipped) {
        RunSeoAudit::assertNotPushed($queued($skipped));
    }

    $scheduled = $ours->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]);
    Pest\Laravel\actingAs($this->user);
    Pest\Laravel\get(route('grp.seo.sites.show', $ours->id))
        ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->where('audits.0.id', $scheduled->id)->where('audits.0.scheduled', true)
            ->where('audits.1.id', $old->id)->where('audits.1.scheduled', false));
});

test('an audit whose estimated cost is more than the budget left is refused', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Queue::fake();
    $site = SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-over-budget.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::RESEARCH, 'plan' => SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $site->audits()->delete();
    $budget = SeoApiBudget::monthlyBudget();
    UpdateSeoApiBudget::make()->handle(group(), SeoApiBudget::monthSpend() + 0.01);
    Pest\Laravel\actingAs($this->user);

    try {
        Pest\Laravel\post(route('grp.models.group.seo_site.audit.store', $site->id))->assertSessionHasErrors('audit');
    } finally {
        UpdateSeoApiBudget::make()->handle(group(), $budget);
    }

    expect($site->audits()->count())->toBe(0);
    RunSeoAudit::assertNotPushed();
});

test('an unexpected error during an audit leaves it failed with a short message, not running', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Http::fake();
    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    App\Actions\Web\Seo\FetchCompetitorResearch::shouldRun()->andThrow(new RuntimeException('secret detail'));

    $audit = RunSeoAudit::run($site);

    expect($audit->refresh()->state)->toBe(SeoAuditStateEnum::FAILED)
        ->and($audit->error)->not->toContain('secret detail')
        ->and($audit->finished_at)->not->toBeNull();
});

test('a domain profile error other than the budget leaves the audit completed', function () {
    config(['services.dataforseo.login' => 'test', 'services.dataforseo.password' => 'test']);
    Illuminate\Support\Facades\Http::fake();
    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    App\Actions\Web\Seo\FetchCompetitorResearch::shouldRun();
    App\Actions\Web\Seo\FetchCompetitorTraffic::shouldRun();
    App\Actions\Web\Seo\FetchBacklinks::shouldRun();
    App\Actions\Web\Seo\FetchSeoAiMentions::shouldRun();
    app()->instance(App\Actions\Web\Seo\FetchSeoPageSpeed::class, Mockery::mock(App\Actions\Web\Seo\FetchSeoPageSpeed::class)->shouldReceive('handle')->andReturn([])->getMock());
    app()->instance(App\Actions\Web\Seo\FetchDomainProfile::class, Mockery::mock(App\Actions\Web\Seo\FetchDomainProfile::class)->shouldReceive('handle')->andThrow(new App\Services\DataForSeo\DataForSeoException('Task not found', 40400))->getMock());

    $audit = RunSeoAudit::run($site);

    expect($audit->refresh()->state)->toBe(SeoAuditStateEnum::COMPLETED)
        ->and($audit->scores()->count())->toBe(3);
});

test('re-scoring Site Health keeps the formula version the audit was scored with', function () {
    $site  = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $audit = ScoreSeoAudit::run($site->audits()->create(['state' => SeoAuditStateEnum::COMPLETED, 'started_at' => now(), 'finished_at' => now()]));
    $version = $audit->refresh()->formula_version;
    $newer   = App\Models\Web\SeoScoreConfig::create(['formula_version' => 'test9.9', 'config' => App\Models\Web\SeoScoreConfig::current()->config]);

    try {
        ScoreSeoAudit::make()->handle($audit, 'site_health');
    } finally {
        $newer->delete();
    }

    expect($audit->refresh()->formula_version)->toBe($version)
        ->and($audit->scores()->where('score_key', 'site_health')->sole()->formula_version)->toBe($version);
});

test('a missing page counts the live backlinks of its SEO site, INI-743', function () {
    Pest\Laravel\actingAs($this->user);
    $site = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $path = '/aw-test-missing-'.uniqid();

    App\Models\Web\WebsiteNotFoundPath::create([
        'website_id' => $this->website->id, 'path' => $path, 'path_hash' => md5($path), 'last_segment' => ltrim($path, '/'),
        'hits' => 3, 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    $backlink = fn (string $source, ?Carbon\Carbon $lostAt) => App\Models\Web\SeoBacklink::create([
        'seo_site_id' => $site->id, 'website_id' => $this->website->id, 'source_url' => $source, 'source_url_hash' => md5($source), 'source_domain' => 'blog.example.com',
        'target_url' => 'https://'.$site->domain.$path, 'target_url_hash' => md5($site->domain.$path), 'target_path' => $path, 'lost_at' => $lostAt, 'fetched_at' => now(),
    ]);
    $backlink('https://blog.example.com/live', null);
    $backlink('https://blog.example.com/lost', now());

    $props = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.missing_pages', [$site->id, 'missing_pages_filter' => ['global' => $path]]))->assertOk()->viewData('page')['props']), true);

    expect(collect($props['missing_pages']['table']['data'])->firstWhere('path', $path)['backlinks'])->toBe(1);
});

test('the nightly index status stores the sitemaps Google read and the canonical Google chose for each live webpage, HELP-5325', function () {
    $webpages = $this->website->webpages()->orderBy('id')->take(2)->get();
    expect($webpages)->toHaveCount(2);
    $webpages->each(fn ($webpage, $i) => $webpage->update(['state' => App\Enums\Web\Webpage\WebpageStateEnum::LIVE, 'canonical_url' => "https://www.help5325.test/page-$i"]));
    DB::table('search_console_webpage_inspections')->where('website_id', $this->website->id)->delete();
    DB::table('search_console_sitemaps')->insert(['website_id' => $this->website->id, 'path' => 'https://www.help5325.test/old.xml', 'created_at' => now(), 'updated_at' => now()]);

    $client = Mockery::mock(App\Services\SearchConsole\SearchConsoleClient::class);
    $client->shouldReceive('sitemaps')->andReturn([[
        'path' => 'https://www.help5325.test/sitemap.xml', 'is_sitemaps_index' => true, 'is_pending' => false,
        'last_submitted_at' => '2026-04-28T08:23:14.934Z', 'last_downloaded_at' => '2026-12-15T09:21:41.888Z',
        'submitted_pages' => 11707, 'errors' => 0, 'warnings' => 1,
    ]]);
    $client->shouldReceive('inspect')->with('https://www.help5325.test/page-0')->andReturn([
        'verdict' => 'NEUTRAL', 'coverage_state' => 'Duplicate, Google chose different canonical than user', 'indexing_state' => 'INDEXING_ALLOWED', 'page_fetch_state' => 'SUCCESSFUL',
        'google_canonical' => 'https://www.other.test/page-0', 'user_canonical' => 'https://www.help5325.test/page-0', 'last_crawled_at' => '2026-12-17T23:44:20Z',
    ]);
    $client->shouldReceive('inspect')->with('https://www.help5325.test/page-1')->andThrow(new Google\Service\Exception('URL not in property', 403, null, [['reason' => 'forbidden', 'message' => 'URL not in property']]));
    $client->shouldReceive('inspect')->andReturn(['verdict' => 'PASS', 'coverage_state' => 'Submitted and indexed', 'indexing_state' => null, 'page_fetch_state' => null, 'google_canonical' => null, 'user_canonical' => null, 'last_crawled_at' => null]);

    $result = App\Actions\Web\SearchConsole\FetchSearchConsoleIndexStatus::make()->handle($this->website, $client);

    expect($result['sitemaps'])->toBe(1)
        ->and($result['inspections'])->toBeGreaterThanOrEqual(2)
        ->and(DB::table('search_console_sitemaps')->where('website_id', $this->website->id)->pluck('path')->all())->toBe(['https://www.help5325.test/sitemap.xml']);

    $inspections = DB::table('search_console_webpage_inspections')->whereIn('webpage_id', $webpages->pluck('id'))->orderBy('webpage_id')->get();
    expect($inspections[0]->google_canonical)->toBe('https://www.other.test/page-0')
        ->and($inspections[0]->coverage_state)->toBe('Duplicate, Google chose different canonical than user')
        ->and($inspections[1]->error)->toBe('URL not in property')
        ->and($inspections[1]->coverage_state)->toBeNull();

    Pest\Laravel\actingAs($this->user);
    DB::table('search_console_page_days')->insert(['website_id' => $this->website->id, 'webpage_id' => $webpages[0]->id, 'date' => now()->subDays(3)->toDateString(), 'page_url' => 'https://www.help5325.test/page-0', 'page_url_hash' => md5('help5325'), 'clicks' => 3, 'impressions' => 40, 'position' => 4, 'created_at' => now(), 'updated_at' => now()]);
    $site  = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $props = json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.search_console', [$site->id, 'tab' => 'webpages']))->assertOk()->viewData('page')['props']), true);

    expect($props['sitemaps'][0]['path'])->toBe('https://www.help5325.test/sitemap.xml')
        ->and(collect($props['webpages']['data'])->firstWhere('id', $webpages[0]->id)['google'])->toMatchArray(['google_canonical' => 'https://www.other.test/page-0', 'is_other_canonical' => true]);
});

test('the webpages table counts distinct search queries for the rows shown and when sorted by them, and its total matches its rows', function () {
    Pest\Laravel\actingAs($this->user);
    $this->user->update(['settings' => [...($this->user->settings ?? []), 'selected_interval' => 'all']]);
    [$first, $second] = $this->website->webpages()->orderBy('id')->take(2)->get()->all();
    $day   = fn (int $ago) => now()->subDays($ago)->toDateString();
    $stamp = ['created_at' => now(), 'updated_at' => now()];
    foreach ([$first, $second] as $webpage) {
        DB::table('search_console_page_days')->insert(['website_id' => $this->website->id, 'webpage_id' => $webpage->id, 'date' => $day(2), 'page_url' => 'https://queries.test/'.$webpage->id, 'page_url_hash' => md5('queries-'.$webpage->id), 'clicks' => 1, 'impressions' => 10, 'position' => 3, ...$stamp]);
    }
    foreach ([[$first, 'tea', 2], [$first, 'tea', 3], [$first, 'cups', 3], [$second, 'pots', 2]] as [$webpage, $query, $ago]) {
        DB::table('search_console_page_queries')->insert(['website_id' => $this->website->id, 'webpage_id' => $webpage->id, 'date' => $day($ago), 'page_url' => 'https://queries.test/'.$webpage->id, 'query' => $query, 'page_query_hash' => md5($webpage->id.$query.$ago), 'clicks' => 1, 'impressions' => 5, 'position' => 2, ...$stamp]);
    }
    $site  = SyncSeoSites::make()->syncWebsite($this->website->refresh());
    $table = fn (array $query = []) => json_decode(json_encode(Pest\Laravel\get(route('grp.seo.sites.search_console', [$site->id, 'tab' => 'webpages', ...$query]))->assertOk()->viewData('page')['props']['webpages']), true);

    foreach ([[], ['webpages_sort' => '-search_queries']] as $query) {
        $rows = collect($table([...$query, 'webpages_perPage' => 150])['data'])->keyBy('id');
        expect($rows[$first->id]['search_queries'])->toBe(2)
            ->and($rows[$second->id]['search_queries'])->toBe(1);
    }

    $all = $table(['webpages_perPage' => 150]);
    expect($table(['webpages_perPage' => 1])['meta']['total'])->toBe(count($all['data']))
        ->and($table(['webpages_perPage' => 1, 'webpagesPage' => 99999])['meta']['total'])->toBe(count($all['data']));
});

test('GA4 check access lists the properties our account sees with the domain one marked, saves only a property the account can read, INI-760', function () {
    Pest\Laravel\actingAs($this->user);
    Illuminate\Support\Facades\Queue::fake();
    $site = SeoSite::updateOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => 'aw-test-ga4-picker.co.uk', 'country_code' => 'GB'],
        ['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'plan' => SeoSitePlanEnum::PAID, 'language_code' => 'en', 'ga4_property' => null]
    );
    $settings = group()->settings;
    group()->update(['settings' => data_set($settings, 'gcp.oauthClientSecret', base64_encode(json_encode(['type' => 'service_account', 'client_email' => 'aiku@test.iam.gserviceaccount.com'])))]);
    $properties = [
        ['property' => 'properties/1', 'name' => 'Client shop', 'account' => 'Client', 'hosts' => ['aw-test-ga4-picker.co.uk'], 'matches_domain' => true],
        ['property' => 'properties/2', 'name' => 'Client app', 'account' => 'Client', 'hosts' => ['shop.other-host.com'], 'matches_domain' => false],
    ];
    App\Actions\Web\Seo\ListSeoSiteGa4Properties::shouldRun()->andReturn($properties, $properties, $properties, []);

    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $site->id))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('ga4_properties', $properties);
    expect($site->refresh()->ga4_property)->toBeNull();

    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $site->id), ['property' => 'properties/999'])->assertSessionHasErrors('ga4');
    expect($site->refresh()->ga4_property)->toBeNull();

    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $site->id), ['property' => 'properties/2'])->assertSessionHasNoErrors();
    expect($site->refresh()->ga4_property)->toBe('properties/2');
    App\Actions\Web\Seo\FetchSeoSiteGa4::assertPushed();

    $site->update(['ga4_property' => null]);
    Pest\Laravel\post(route('grp.models.group.seo_site.ga4.connect', $site->id))->assertSessionHasErrors('ga4');

    expect(App\Services\GoogleAnalytics\Ga4Client::bareHost('WWW.Aw-Test.co.uk'))->toBe('aw-test.co.uk')
        ->and(App\Services\GoogleAnalytics\Ga4Client::bareHost('awww.co.uk'))->toBe('awww.co.uk');

    group()->update(['settings' => $settings]);
});

test('the snapshot keeps the traffic trend, the Authority extras, Search Console for our own sites and the keyword overlap with competitors, INI-687', function () {
    $domain = 'aw-test-extras.co.uk';
    $rival  = 'aw-test-extras-rival.co.uk';
    $site   = SeoSite::firstOrCreate(['group_id' => $this->shop->group_id, 'domain' => $domain, 'country_code' => 'GB'], ['ownership' => SeoSiteOwnershipEnum::INTERNAL, 'status' => SeoSiteStatusEnum::ACTIVE, 'language_code' => 'en']);
    $site->competitors()->firstOrCreate(['domain' => $rival]);

    App\Models\Web\SeoDomainTraffic::whereIn('domain', [$domain, $rival])->delete();
    App\Models\Web\SeoReferringDomain::where('domain', $domain)->delete();
    App\Models\Web\SeoDomainKeyword::whereIn('domain', [$domain, $rival])->delete();
    App\Models\Web\SeoSearchConsoleDay::where('seo_site_id', $site->id)->delete();
    App\Models\Web\SeoBacklinkSummary::where('domain', $domain)->delete();

    foreach ([30, 2, 1] as $monthsAgo) {
        App\Models\Web\SeoDomainTraffic::create(['domain' => $domain, 'country_code' => 'GB', 'language_code' => 'en', 'month' => today()->startOfMonth()->subMonths($monthsAgo), 'organic_traffic' => 100 * $monthsAgo, 'paid_traffic' => 0]);
    }

    $referring = fn (string $from, bool $own, int $rank, int $backlinks, ?Carbon\Carbon $firstSeen = null, ?Carbon\Carbon $lostAt = null) => App\Models\Web\SeoReferringDomain::create([
        'domain' => $domain, 'referring_domain' => $from, 'rank' => $rank, 'backlinks' => $backlinks, 'is_own_website' => $own,
        'first_seen' => $firstSeen ?? now()->subYear(), 'first_fetched_at' => now()->subMonths(3), 'last_fetched_at' => now(), 'lost_at' => $lostAt,
    ]);
    $referring('strong.example', false, 50, 10);
    $referring('fresh.example', false, 20, 5, now()->subDays(3));
    $referring('ours.example', true, 60, 85);
    $referring('gone.example', false, 30, 4, null, now()->subDays(5));

    foreach ([1, 20, 40] as $daysAgo) {
        App\Models\Web\SeoSearchConsoleDay::create(['seo_site_id' => $site->id, 'date' => today()->subDays($daysAgo), 'country' => 'gbr', 'device' => 'DESKTOP', 'clicks' => 10, 'impressions' => 100, 'position' => 4]);
    }

    $rank = fn (string $on, string $keyword) => App\Models\Web\SeoDomainKeyword::create(['domain' => $on, 'country_code' => 'GB', 'language_code' => 'en', 'keyword' => $keyword, 'position' => 3, 'fetched_at' => now()]);
    $rank($domain, 'soap');
    $rank($rival, 'soap');
    $rank($rival, 'candles');

    $figures = TakeSeoAuditSnapshot::run($site->refresh());

    expect(collect($figures['traffic_trend'])->pluck('organic_traffic')->all())->toBe([200.0, 100.0])
        ->and($figures['authority'])->toMatchArray(['is_partial' => false, 'external_referring_domains' => 2, 'new_30' => 1, 'lost_30' => 1, 'own_backlinks_share' => 85.0])
        ->and(collect($figures['authority']['top_referring_domains'])->pluck('domain')->all())->toBe(['strong.example', 'fresh.example'])
        ->and($figures['search_console'])->toMatchArray(['clicks' => 20, 'impressions' => 200, 'position' => 4.0])
        ->and($figures['keyword_overlap'])->toBe([['domain' => $rival, 'keywords' => 2, 'shared' => 1]]);

    App\Models\Web\SeoBacklinkSummary::create(['domain' => $domain, 'date' => today(), 'referring_main_domains' => 100]);
    $site->update(['ownership' => SeoSiteOwnershipEnum::EXTERNAL, 'plan' => SeoSitePlanEnum::FREE]);
    $external = TakeSeoAuditSnapshot::run($site->refresh());

    expect($external['search_console'])->toBeNull()
        ->and($external['authority']['is_partial'])->toBeTrue();
});
