<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Fri, 04 Dec 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Models\SysAdmin\Guest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    // Tracked keywords belong to the shop's SEO site (INI-711)
    App\Actions\Web\Seo\SyncSeoSites::make()->syncWebsite(createWebsite($this->shop)->refresh());
    $this->shop->refresh();

    $this->lookerKey = $this->user->createToken('looker', ['seo-read'])->plainTextToken;
});

function getWithKey(string $url, string $key): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($key)->getJson($url);
}

test('a Looker Studio key lists the shops whose SEO the user sees and opens nothing else, HELP-5114', function () {
    $shops = getWithKey(route('grp.api.seo.shops.index'), $this->lookerKey)->assertOk()->json();

    expect(collect($shops)->pluck('id'))->toContain($this->shop->id);

    getWithKey(route('grp.api.profile'), $this->lookerKey)->assertUnauthorized();
    getWithKey(route('grp.api.shops.index'), $this->lookerKey)->assertUnauthorized();

    app('auth')->forgetGuards();
    $this->withToken($this->lookerKey)->postJson('/mcp/aiku', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();

    getWithKey(route('grp.api.profile'), $this->user->createToken('full')->plainTextToken)->assertOk();
});

test('the ranking history comes typed for Looker Studio and keeps to the date range, HELP-5114', function () {
    $keyword = 'looker '.strtolower(Str::random(8));
    $tracked = $this->shop->seoSite->trackedKeywords()->create([
        'keyword'       => $keyword,
        'country_code'  => 'ES',
        'language_code' => 'es',
        'device'        => 'desktop',
        'frequency'     => 'weekly',
    ]);

    foreach (['2026-11-01' => 7, '2026-11-08' => 4, '2026-11-15' => 2] as $date => $position) {
        DB::table('seo_keyword_rankings')->insert([
            'tracked_keyword_id' => $tracked->id,
            'date'               => $date,
            'position'           => $position,
            'depth'              => 100,
            'created_at'         => now(),
            'updated_at'         => now(),
        ]);
    }

    $table = getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'ranking_history', 'from' => '2026-11-05', 'to' => '2026-11-30']), $this->lookerKey)->assertOk()->json();

    $fields = collect($table['fields'])->pluck('type', 'name');
    $rows   = collect($table['rows'])->filter(fn (array $row) => $row[1] === $keyword)->values();

    expect($fields->only(['date', 'keyword', 'position'])->all())->toBe(['date' => 'YEAR_MONTH_DAY', 'keyword' => 'STRING', 'position' => 'NUMBER'])
        ->and($rows->pluck(0)->all())->toBe(['20261115', '20261108'])
        ->and($rows->pluck(4)->all())->toBe([2, 4]);
});

test('the SEO API refuses tables that spend DataForSEO credit, bad dates and users who cannot see the shop SEO, HELP-5114', function () {
    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'research']), $this->lookerKey)->assertNotFound();
    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'rankings', 'from' => '01/11/2026']), $this->lookerKey)->assertUnprocessable();
    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'rankings']), $this->lookerKey)->assertOk();

    $guest = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]));
    $key   = $guest->getUser()->createToken('looker', ['seo-read'])->plainTextToken;

    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'rankings']), $key)->assertForbidden();
    expect(getWithKey(route('grp.api.seo.shops.index'), $key)->assertOk()->json())->toBe([]);
});

test('a key made for Looker Studio on the profile page gets only seo-read, HELP-5114', function () {
    $this->user->update(['can_use_mcp' => true]);
    actingAs($this->user);

    $lookerKey = postJson(route('grp.profile.api-tokens.store'), ['name' => 'looker', 'seo_only' => true])->assertOk()->json('token');
    $fullKey   = postJson(route('grp.profile.api-tokens.store'), ['name' => 'perplexity'])->assertOk()->json('token');

    expect(PersonalAccessToken::findToken($lookerKey)->abilities)->toBe(['seo-read'])
        ->and(PersonalAccessToken::findToken($fullKey)->abilities)->toBe(['*']);
});

test('organic registrations, orders and revenue per day come weighted by share and leave other channels out, HELP-5392', function () {
    config(['marketing.attribution_started_at' => '2026-01-01']);

    $organic    = createTrafficSource($this->shop, 'organic-google', 'Organic Google');
    $newsletter = createTrafficSource($this->shop, 'newsletter', 'Newsletter');
    $customer   = createOwnCustomer($this->shop, 'organic looker');
    $customer->trafficSources()->detach();
    $customer->update(['created_at' => '2026-11-10 10:00:00']);

    foreach ([$organic, $newsletter] as $source) {
        $customer->trafficSources()->attach($source->id, ['share' => 0.5, 'first_touch_at' => '2026-11-09 09:00:00', 'last_touch_at' => '2026-11-09 09:00:00']);
    }

    createDispatchedOrderFor($customer, $this->shop, '2026-11-12 11:00:00');
    createInvoiceFor($customer, $this->shop, '2026-11-12 12:00:00', 100);
    DB::table('invoices')->where('id', DB::table('invoices')->max('id'))->update(['grp_net_amount' => 80]);
    createInvoiceFor($customer, $this->shop, '2026-12-20 12:00:00', 999);

    $table = getWithKey(route('grp.api.seo.organic', ['shop' => $this->shop->id, 'from' => '2026-11-01', 'to' => '2026-11-30']), $this->lookerKey)->assertOk()->json();

    $fields = collect($table['fields'])->pluck('name')->all();
    $rows   = collect($table['rows'])->map(fn (array $row) => array_combine($fields, $row));

    expect($rows->pluck('traffic_source_type')->unique()->all())->toBe(['organic-google'])
        ->and($rows->firstWhere('date', '20261110'))->toMatchArray(['shop' => $this->shop->name, 'registrations' => 0.5, 'orders' => 0, 'revenue' => 0])
        ->and($rows->firstWhere('date', '20261112'))->toMatchArray(['registrations' => 0, 'orders' => 0.5, 'revenue' => 50, 'revenue_gbp' => 40])
        ->and($rows->firstWhere('date', '20261220'))->toBeNull();

    getWithKey(route('grp.api.seo.organic', ['shop' => $this->shop->id]), $this->lookerKey)->assertUnprocessable();

    $guest = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]));
    $key   = $guest->getUser()->createToken('looker', ['seo-read'])->plainTextToken;

    expect(getWithKey(route('grp.api.seo.organic', ['from' => '2026-11-01', 'to' => '2026-11-30']), $key)->assertOk()->json('rows'))->toBe([]);
});

test('an SEO site without a shop is listed and gives its audits, and empty tables where it has no data, HELP-5402', function () {
    $site = App\Models\Web\SeoSite::create([
        'group_id'      => $this->organisation->group_id,
        'domain'        => 'looker-'.strtolower(Str::random(8)).'.co.uk',
        'country_code'  => 'GB',
        'language_code' => 'en',
        'ownership'     => App\Enums\Web\Seo\SeoSiteOwnershipEnum::EXTERNAL,
        'status'        => App\Enums\Web\Seo\SeoSiteStatusEnum::RESEARCH,
        'plan'          => App\Enums\Web\Seo\SeoSitePlanEnum::FREE,
    ]);

    $sites = getWithKey(route('grp.api.seo.sites.index'), $this->lookerKey)->assertOk()->json();
    expect(collect($sites)->firstWhere('id', $site->id))->toBe(['id' => $site->id, 'domain' => $site->domain, 'ownership' => 'external'])
        ->and(collect($sites)->pluck('id'))->not->toContain($this->shop->seoSite->id);

    foreach (['2026-11-10 06:00:00' => 30.5, '2026-12-15 06:00:00' => 44.76] as $finishedAt => $authority) {
        $audit = App\Models\Web\SeoAudit::create([
            'seo_site_id' => $site->id,
            'state'       => App\Enums\Web\Seo\SeoAuditStateEnum::COMPLETED,
            'started_at'  => $finishedAt,
            'finished_at' => $finishedAt,
            'figures'     => ['site' => ['keywords' => 81, 'top_10' => 5, 'estimated_traffic' => 29.53, 'rank' => 16]],
        ]);
        $audit->scores()->create(['score_key' => 'authority_rating', 'formula_version' => '1', 'score' => $authority, 'band' => 'fair', 'components' => [], 'missing' => []]);
        $audit->scores()->create(['score_key' => 'site_health', 'formula_version' => '1', 'score' => null, 'band' => null, 'components' => [], 'missing' => []]);
    }

    $table  = getWithKey(route('grp.api.seo.sites.table', [$site->id, 'audits', 'from' => '2026-12-01', 'to' => '2026-12-31']), $this->lookerKey)->assertOk()->json();
    $fields = collect($table['fields'])->pluck('name')->all();
    $rows   = collect($table['rows'])->map(fn (array $row) => array_combine($fields, $row));

    expect(collect($table['fields'])->pluck('type', 'name')->only(['date', 'authority_rating', 'authority_rating_band', 'keywords'])->all())
        ->toBe(['date' => 'YEAR_MONTH_DAY', 'authority_rating' => 'NUMBER', 'authority_rating_band' => 'STRING', 'keywords' => 'NUMBER'])
        ->and($rows->all())->toHaveCount(1)
        ->and($rows->first())->toMatchArray(['date' => '20261215', 'authority_rating' => 44.76, 'authority_rating_band' => 'fair', 'site_health' => null, 'keywords' => 81.0, 'domain_rank' => 16.0]);

    foreach (['audit_issues', 'backlinks', 'rankings', 'referring_domains'] as $empty) {
        $table = getWithKey(route('grp.api.seo.sites.table', [$site->id, $empty]), $this->lookerKey)->assertOk()->json();
        expect($table['fields'])->not->toBeEmpty()->and($table['rows'])->toBe([]);
    }

    getWithKey(route('grp.api.seo.sites.table', [$site->id, 'top_pages']), $this->lookerKey)->assertNotFound();
    getWithKey(route('grp.api.seo.sites.table', [$site->id, 'research']), $this->lookerKey)->assertNotFound();

    $guest = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]));
    $key   = $guest->getUser()->createToken('looker', ['seo-read'])->plainTextToken;

    getWithKey(route('grp.api.seo.sites.table', [$site->id, 'audits']), $key)->assertForbidden();
    expect(getWithKey(route('grp.api.seo.sites.index'), $key)->assertOk()->json())->toBe([]);
});

test('a shop without a website says why it has no SEO tables instead of a bare refusal, HELP-5402', function () {
    $this->shop->website->delete();
    $this->shop->refresh();

    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'top_pages']), $this->lookerKey)
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'has no website in Aiku'));

    getWithKey(route('grp.api.seo.shops.table', [$this->shop->id, 'rankings']), $this->lookerKey)->assertOk();
});
