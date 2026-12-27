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
