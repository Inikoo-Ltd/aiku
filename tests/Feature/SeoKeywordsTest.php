<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Web\Seo\StoreSerpResult;
use App\Actions\Web\Seo\SyncSeoSites;
use App\Enums\UI\Web\SeoKeywordsTabsEnum;
use App\Enums\Web\Seo\SeoKeywordDeviceEnum;
use App\Models\Catalogue\Shop;
use App\Models\Web\SeoKeywordTag;
use App\Models\Web\SeoTrackedKeyword;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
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

    Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
    actingAs($this->user);
    $this->withoutVite();

    $this->token = strtolower(Str::random(8));
    // Keywords belong to the shop's SEO site (INI-711)
    $this->site = SyncSeoSites::make()->syncWebsite(createWebsite($this->shop)->refresh());
    $this->shop->refresh();
});

/**
 * One tracked row per device in Spain, with its latest check and keyword data.
 */
function trackSeoKeyword(Shop $shop, string $keyword, array $check = [], array $data = []): void
{
    foreach (['mobile', 'desktop'] as $device) {
        $shop->seoSite->trackedKeywords()->create([
            'keyword'       => $keyword,
            'country_code'  => 'ES',
            'language_code' => 'es',
            'device'        => $device,
            'frequency'     => 'weekly',
            ...$check,
        ]);
    }

    if ($data) {
        DB::table('seo_keywords')->insert([
            'seo_site_id'   => $shop->seoSite->id,
            'keyword'       => $keyword,
            'country_code'  => 'ES',
            'language_code' => 'es',
            'source'        => 'dataforseo_labs',
            'fetched_at'    => now(),
            'created_at'    => now(),
            'updated_at'    => now(),
            ...$data,
        ]);
    }
}

/**
 * @return array<int, string>
 */
function seoKeywordsMatching(Shop $shop, string $tab, string $token, array $filters): array
{
    $parameters = [$shop->seoSite->id, 'tab' => $tab, $tab.'_filter' => ['global' => $token], $tab.'_filters' => $filters, $tab.'_perPage' => 100];

    $data = json_decode(json_encode(get(route('grp.seo.sites.keywords', $parameters))->assertOk()->viewData('page')['props'][$tab]), true);

    $rows = $tab === SeoKeywordsTabsEnum::RANKINGS->value ? $data['table']['data'] : $data['data'];

    return collect($rows)->pluck('keyword')->sort()->values()->all();
}

test('bulk add previews the list, then tracks the new keywords with their tags and skips the rest, HELP-4115', function () {
    $t = $this->token;
    trackSeoKeyword($this->shop, "$t tracked");
    $this->site->trackedKeywords()->create(['keyword' => "$t mobile only", 'country_code' => 'ES', 'language_code' => 'es', 'device' => 'mobile', 'frequency' => 'weekly']);
    $tag = $this->site->keywordTags()->create(['name' => "campaign $t"]);

    $request = [
        'lines'         => ["$t one", '  '.strtoupper("$t one").'  ', "$t   two", "$t tracked", '!!!', str_repeat('a', 256), '', "$t mobile only"],
        'country_codes' => ['es'],
        'language_code' => 'ES',
        'frequency'     => 'weekly',
        'tag_ids'       => [$tag->id],
    ];

    $preview = postJson(route('grp.models.group.seo_site.tracked_keywords.bulk_store', $this->site->id), [...$request, 'dry_run' => true])->assertOk()->json();

    expect(collect($preview['rows'])->pluck('status', 'line')->all())->toBe([1 => 'new', 2 => 'duplicate', 3 => 'new', 4 => 'tracked', 5 => 'invalid', 6 => 'invalid', 8 => 'new'])
        ->and($preview['summary']['new'])->toBe(3)
        ->and($this->site->trackedKeywords()->where('keyword', "$t one")->exists())->toBeFalse();

    $result = postJson(route('grp.models.group.seo_site.tracked_keywords.bulk_store', $this->site->id), $request)->assertOk()->json();

    expect($result['summary'])->toMatchArray(['new' => 3, 'add_countries' => 0, 'duplicate' => 1, 'tracked' => 1, 'invalid' => 2, 'failed' => 0])
        ->and($this->site->trackedKeywords()->where('keyword', "$t two")->where('frequency', 'weekly')->pluck('device')->all())->toBe([SeoKeywordDeviceEnum::DESKTOP])
        ->and($this->site->trackedKeywords()->where('keyword', "$t mobile only")->count())->toBe(2)
        ->and(DB::table('seo_keyword_tag_keyword')->where('tag_id', $tag->id)->orderBy('keyword')->pluck('keyword')->all())->toBe(["$t mobile only", "$t one", "$t tracked", "$t two"]);
});

test('keyword tags are created, renamed, put on and taken off keywords, and deleting one keeps the keywords, HELP-4115', function () {
    $t = $this->token;
    trackSeoKeyword($this->shop, "$t alpha");
    trackSeoKeyword($this->shop, "$t beta");

    post(route('grp.models.group.seo_site.keyword_tag.store', $this->site->id), ['name' => "  oils   $t "])->assertSessionHasNoErrors();
    post(route('grp.models.group.seo_site.keyword_tag.store', $this->site->id), ['name' => "oils $t"])->assertSessionHasErrors('name');

    $tag = SeoKeywordTag::where('seo_site_id', $this->site->id)->where('name', "oils $t")->firstOrFail();
    expect($tag->seo_site_id)->toBe($this->site->id);

    patch(route('grp.models.seo_keyword_tag.update', $tag->id), ['name' => "essential oils $t"])->assertSessionHasNoErrors();
    expect($tag->refresh()->name)->toBe("essential oils $t");

    post(route('grp.models.group.seo_site.keyword_tags.assign', $this->site->id), ['keywords' => ["$t alpha", "$t beta", "$t not tracked"], 'add_tag_ids' => [$tag->id]])->assertSessionHasNoErrors();
    expect(DB::table('seo_keyword_tag_keyword')->where('tag_id', $tag->id)->count())->toBe(2);

    post(route('grp.models.group.seo_site.keyword_tags.assign', $this->site->id), ['keywords' => ["$t beta"], 'remove_tag_ids' => [$tag->id]])->assertSessionHasNoErrors();
    expect(DB::table('seo_keyword_tag_keyword')->where('tag_id', $tag->id)->pluck('keyword')->all())->toBe(["$t alpha"]);

    delete(route('grp.models.seo_keyword_tag.delete', $tag->id))->assertSessionHasNoErrors();

    expect(SeoKeywordTag::find($tag->id))->toBeNull()
        ->and(DB::table('seo_keyword_tag_keyword')->where('tag_id', $tag->id)->count())->toBe(0)
        ->and($this->site->trackedKeywords()->where('keyword', "$t alpha")->count())->toBe(2);
});

test('rankings filter by position, change, SERP feature, tags, intent, volume, difficulty and keyword conditions, HELP-4115', function () {
    $t       = $this->token;
    $checked = ['last_checked_at' => now(), 'previous_checked_at' => now()->subWeek()];

    trackSeoKeyword($this->shop, "$t top", [...$checked, 'position' => 2, 'previous_position' => 5, 'serp_features' => ['local_pack'], 'serp_features_owned' => ['local_pack']], ['avg_monthly_searches' => 1000, 'keyword_difficulty' => 30, 'intent' => 'commercial']);
    trackSeoKeyword($this->shop, "$t middle", [...$checked, 'position' => 15, 'previous_position' => 9, 'serp_features' => ['local_pack']], ['avg_monthly_searches' => 0, 'keyword_difficulty' => 70, 'intent' => 'informational']);
    trackSeoKeyword($this->shop, "$t lost", [...$checked, 'position' => null, 'previous_position' => 8], ['avg_monthly_searches' => 50]);
    trackSeoKeyword($this->shop, "$t new", [...$checked, 'position' => 20, 'previous_position' => null]);

    $tag = $this->site->keywordTags()->create(['name' => "tag $t"]);
    DB::table('seo_keyword_tag_keyword')->insert(['tag_id' => $tag->id, 'keyword' => "$t top"]);

    $rankings = fn (array $filters) => seoKeywordsMatching($this->shop, SeoKeywordsTabsEnum::RANKINGS->value, $t, $filters);

    expect($rankings([]))->toBe(["$t lost", "$t middle", "$t new", "$t top"])
        ->and($rankings(['position' => 'top_3']))->toBe(["$t top"])
        ->and($rankings(['position' => 'not_ranked']))->toBe(["$t lost"])
        ->and($rankings(['position_min' => 10, 'position_max' => 20]))->toBe(["$t middle", "$t new"])
        ->and($rankings(['change' => ['improved']]))->toBe(["$t top"])
        ->and($rankings(['change' => ['declined', 'lost']]))->toBe(["$t lost", "$t middle"])
        ->and($rankings(['change' => ['new']]))->toBe(["$t new"])
        ->and($rankings(['serp_feature' => 'local_pack']))->toBe(["$t middle", "$t top"])
        ->and($rankings(['serp_feature' => 'local_pack', 'serp_mode' => 'ours']))->toBe(["$t top"])
        ->and($rankings(['serp_feature' => 'local_pack', 'serp_mode' => 'not_ours']))->toBe(["$t middle"])
        ->and($rankings(['serp_feature' => 'local_pack', 'serp_mode' => 'not_on_serp']))->toBe(["$t lost", "$t new"])
        ->and($rankings(['tags' => [(string) $tag->id]]))->toBe(["$t top"])
        ->and($rankings(['tags' => ['none']]))->toBe(["$t lost", "$t middle", "$t new"])
        ->and($rankings(['tags' => [(string) $tag->id], 'tags_mode' => 'exclude']))->toBe(["$t lost", "$t middle", "$t new"])
        ->and($rankings(['intents' => ['commercial', 'informational']]))->toBe(["$t middle", "$t top"])
        ->and($rankings(['volume_max' => 100]))->toBe(["$t lost", "$t middle"])
        ->and($rankings(['volume_unknown' => 'true']))->toBe(["$t new"])
        ->and($rankings(['kd_min' => 50]))->toBe(["$t middle"])
        ->and($rankings(['rules' => [['type' => 'include', 'match' => 'ends', 'value' => 'top'], ['type' => 'include', 'match' => 'contains', 'value' => 'mid']], 'logic' => 'or']))->toBe(["$t middle", "$t top"])
        ->and($rankings(['rules' => [['type' => 'exclude', 'match' => 'contains', 'value' => 'top'], ['type' => 'exclude', 'match' => 'exact', 'value' => "$t new"]]]))->toBe(["$t lost", "$t middle"]);

    expect($rankings(['change' => [['improved']], 'serp_feature' => ['local_pack'], 'tags' => [['x']], 'rules' => [['value' => ['top']]]]))->toBe(["$t lost", "$t middle", "$t new", "$t top"]);

    $tracked = seoKeywordsMatching($this->shop, SeoKeywordsTabsEnum::TRACKED_KEYWORDS->value, $t, ['tags' => [(string) $tag->id]]);

    expect($tracked)->toBe(["$t lost", "$t middle", "$t new", "$t top"]);
});

test('a SERP check records the result-page features that show our website, HELP-4115', function () {
    $website = createWebsite($this->shop);
    trackSeoKeyword($this->shop, "$this->token serp");

    $trackedKeyword = SeoTrackedKeyword::where('seo_site_id', $this->site->id)->where('keyword', "$this->token serp")->where('device', 'mobile')->firstOrFail();

    StoreSerpResult::run($trackedKeyword, [
        'datetime' => now()->toDateTimeString(),
        'items'    => [
            ['type' => 'local_pack', 'domain' => 'www.'.$website->domain],
            ['type' => 'featured_snippet', 'domain' => 'other-shop.com'],
            ['type' => 'ai_overview', 'references' => [['url' => "https://$website->domain/page"]]],
            ['type' => 'organic', 'rank_group' => 4, 'domain' => $website->domain, 'url' => "https://$website->domain/x"],
        ],
    ]);

    expect($trackedKeyword->refresh()->serp_features_owned)->toBe(['local_pack', 'ai_overview'])
        ->and($trackedKeyword->serp_features)->toBe(['local_pack', 'featured_snippet', 'ai_overview'])
        ->and($trackedKeyword->position)->toBe(4);
});

test('an external site tracks rankings on the Paid plan only, a check reads its own domain and competitors, and alerts open the site tab, INI-711', function () {
    $site = App\Models\Web\SeoSite::firstOrCreate(
        ['group_id' => $this->shop->group_id, 'domain' => "$this->token-rival.co.uk", 'country_code' => 'GB'],
        ['ownership' => App\Enums\Web\Seo\SeoSiteOwnershipEnum::EXTERNAL, 'status' => App\Enums\Web\Seo\SeoSiteStatusEnum::RESEARCH, 'plan' => App\Enums\Web\Seo\SeoSitePlanEnum::FREE, 'language_code' => 'en']
    );
    $competitor     = $site->competitors()->create(['domain' => "$this->token-other.com"]);
    $trackedKeyword = $site->trackedKeywords()->create(['keyword' => "$this->token soap", 'country_code' => 'GB', 'language_code' => 'en', 'device' => SeoKeywordDeviceEnum::DESKTOP, 'frequency' => 'on_request']);
    $rankings       = fn () => get(route('grp.seo.sites.keywords', [$site->id, 'tab' => 'rankings']))->assertOk()->viewData('page')['props'];

    // Free: no SERP checks, the tab says so
    expect(array_keys($rankings()['tabs']['navigation']))->toBe(['research', 'tracked_keywords', 'rankings'])
        ->and($rankings()['rankings'])->toBe(['paid_only' => true])
        ->and(App\Actions\Web\Seo\PostSerpTasks::make()->requestableKeywords($site)->count())->toBe(0);
    post(route('grp.models.group.seo_site.keyword_checks.store', $site->id))->assertSessionHasErrors('checks');

    // Paid: the keyword can be checked, and the check is read for the site's domain and competitors
    $site->update(['plan' => App\Enums\Web\Seo\SeoSitePlanEnum::PAID]);

    expect(App\Actions\Web\Seo\PostSerpTasks::make()->requestableKeywords($site)->pluck('id')->all())->toBe([$trackedKeyword->id]);

    StoreSerpResult::run($trackedKeyword, [
        'datetime' => now()->toDateTimeString(),
        'items'    => [
            ['type' => 'organic', 'rank_group' => 1, 'domain' => "$this->token-other.com", 'url' => "https://$this->token-other.com/soap"],
            ['type' => 'organic', 'rank_group' => 2, 'domain' => "www.$this->token-rival.co.uk", 'url' => "https://www.$this->token-rival.co.uk/soap"],
        ],
    ]);

    $props = $rankings();

    expect($trackedKeyword->refresh()->position)->toBe(2)
        ->and(App\Models\Web\SeoCompetitorRanking::where('tracked_keyword_id', $trackedKeyword->id)->where('competitor_id', $competitor->id)->value('position'))->toBe(1)
        ->and($props['rankings']['summary']['top_3'])->toBe(1)
        ->and($props['rankings']['competitors'][0]['top_3'])->toBe(1)
        ->and($props['rankings']['checkNow']['route'])->toBe(['name' => 'grp.models.group.seo_site.keyword_checks.store', 'parameters' => [$site->id]])
        ->and(collect($props['rankings']['table']['data'] ?? json_decode(json_encode($props['rankings']['table']), true)['data'])->pluck('keyword')->all())->toBe(["$this->token soap"]);

    $alert = new App\Notifications\SeoRankingAlertsNotification($site, collect());

    expect($alert->toArray($this->user)['route'])->toBe(['name' => 'grp.seo.sites.keywords', 'parameters' => [$site->id, 'tab' => 'rankings']]);
});

test('a content brief without our page in the results falls back to the ranking URL tracked on the shop\'s SEO site', function () {
    trackSeoKeyword($this->shop, "$this->token brief", ['ranking_url' => "https://example.com/$this->token", 'position' => 7, 'last_checked_at' => now()]);

    $brief = App\Models\Web\SeoContentBrief::create([
        'shop_id'       => $this->shop->id,
        'keyword'       => strtoupper("$this->token brief"),
        'country_code'  => 'ES',
        'language_code' => 'es',
        'state'         => App\Enums\Web\Seo\SeoContentBriefStateEnum::PENDING,
    ]);

    $ourResult = new ReflectionMethod(App\Actions\Web\Seo\GenerateSeoContentBrief::class, 'ourResult');

    expect($ourResult->invoke(App\Actions\Web\Seo\GenerateSeoContentBrief::make(), $brief, collect([['url' => 'https://other.com', 'is_ours' => false, 'position' => 1]])))
        ->toMatchArray(['url' => "https://example.com/$this->token", 'position' => 7.0]);
});

test('the group SEO team opens a content brief of another organisation\'s shop', function () {
    $brief = App\Models\Web\SeoContentBrief::create([
        'shop_id'       => $this->shop->id,
        'keyword'       => "$this->token group brief",
        'country_code'  => 'ES',
        'language_code' => 'es',
        'state'         => App\Enums\Web\Seo\SeoContentBriefStateEnum::READY,
    ]);

    setPermissionsTeamId($this->shop->group_id);
    $role    = App\Models\SysAdmin\Role::create(['name' => "seo-clerk-$this->token", 'guard_name' => 'web', 'group_id' => $this->shop->group_id, 'scope_type' => 'Organisation', 'scope_id' => 999]);
    $seoUser = App\Models\SysAdmin\User::factory()->create(['group_id' => $this->shop->group_id]);
    $seoUser->assignRole($role);

    actingAs($seoUser);

    get(route('grp.json.seo_content_brief.show', $brief->id))->assertOk()->assertJsonPath('keyword', "$this->token group brief");
});

test('the nightly sync carries on past a website whose domain collides with another SEO site, and stops the site of a deleted website', function () {
    $website = $this->shop->website;
    $domain  = $website->domain;
    $other   = App\Models\Web\SeoSite::create(['group_id' => $website->group_id, 'domain' => "$this->token-taken.com", 'country_code' => $this->site->country_code, 'ownership' => App\Enums\Web\Seo\SeoSiteOwnershipEnum::EXTERNAL, 'status' => App\Enums\Web\Seo\SeoSiteStatusEnum::RESEARCH]);
    App\Models\Web\SeoSite::where('group_id', $website->group_id)->where('domain', SyncSeoSites::GROUP_DOMAINS[0])->delete();

    DB::table('websites')->where('id', $website->id)->update(['domain' => "$this->token-taken.com"]);

    try {
        SyncSeoSites::run();

        expect($this->site->refresh()->domain)->not->toBe("$this->token-taken.com")
            ->and(App\Models\Web\SeoSite::where('group_id', $website->group_id)->where('domain', SyncSeoSites::GROUP_DOMAINS[0])->exists())->toBeTrue();

        $other->delete();
        DB::table('websites')->where('id', $website->id)->update(['domain' => $domain, 'deleted_at' => now()]);
        $this->site->update(['status' => App\Enums\Web\Seo\SeoSiteStatusEnum::ACTIVE]);

        expect(App\Models\Web\SeoSite::onSchedule()->whereKey($this->site->id)->exists())->toBeFalse();

        SyncSeoSites::run();

        expect($this->site->refresh()->status)->toBe(App\Enums\Web\Seo\SeoSiteStatusEnum::INACTIVE);
    } finally {
        $other->delete();
        DB::table('websites')->where('id', $website->id)->update(['domain' => $domain, 'deleted_at' => null]);
        SyncSeoSites::make()->syncWebsite($website->refresh());
    }
});
