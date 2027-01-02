<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 28 Jan 2024 15:08:30 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Product\BreakProductInWebpagesCache;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Enums\Catalogue\Product\ProductStatusEnum;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\Catalogue\ProductCategory\StoreProductCategoryWebpage;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\Ordering\CheckoutAbandonment\RunCheckoutAbandonmentScan;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\SysAdmin\User\SetUserAuthorisedModels;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Actions\Web\Announcement\DeleteAnnouncement;
use App\Actions\Web\Announcement\PublishAnnouncement;
use App\Actions\Web\Announcement\StoreAnnouncement;
use App\Actions\Web\Announcement\UpdateAnnouncement;
use App\Actions\Web\Banner\DeleteBanner;
use App\Actions\Web\Banner\StoreBanner;
use App\Actions\Web\Banner\UpdateBanner;
use App\Actions\Web\Crawl\CrawlWebsite;
use App\Actions\Web\Crawl\CrawlWebsites;
use App\Actions\Web\ExternalLink\AttachExternalLinkToWebBlock;
use App\Actions\Web\ExternalLink\CheckExternalLinkStatus;
use App\Actions\Web\ExternalLink\StoreExternalLink;
use App\Actions\Web\ModelHasWebBlocks\DeleteModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\DuplicateModelHasWebBlock;
use App\Actions\Web\ModelHasWebBlocks\ReplaceModelHasWebBlockContent;
use App\Actions\Web\ModelHasWebBlocks\StoreModelHasWebBlock;
use App\Actions\Web\WebBlock\RemapWebBlockLayoutLinksToWebsite;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Actions\Web\Redirect\StoreRedirect;
use App\Actions\Web\Redirect\StoreRedirectFromWebsite;
use App\Actions\Web\Webpage\ProcessUpdateWebpageUrl;
use App\Actions\Web\Redirect\StoreRedirectFromWebpage;
use App\Actions\Web\Website\FetchCruxRecords;
use App\Actions\Web\Webpage\HydrateWebpage;
use App\Actions\Web\Webpage\Iris\ShowIrisRobotsTxt;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaLogin;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaRegisterChooseMethod;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpage;
use App\Actions\Web\Webpage\ProcessWebpageTimeSeriesRecords;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Actions\Web\Website\FetchCruxHistory;
use App\Actions\Web\Website\GetCruxReport;
use App\Actions\Web\Webpage\UpdateWebpage;
use Illuminate\Support\Arr;
use App\Actions\Web\Webpage\LockWebpage;
use App\Actions\Web\Webpage\UnlockWebpage;
use App\Actions\Web\Webpage\RequestWebpageEditAccess;
use App\Actions\Web\Webpage\ApproveWebpageEditAccess;
use App\Actions\Web\Webpage\DeclineWebpageEditAccess;
use App\Notifications\WebpageEditAccessNotification;
use App\Actions\Web\Webpage\UI\GetWebpageLock;
use App\Events\BroadcastPersonalNotification;
use Illuminate\Support\Facades\Notification;
use App\Actions\SysAdmin\Guest\StoreGuest;
use App\Models\SysAdmin\Guest;
use App\Actions\Web\Webpage\UpdateWebpageCanonicalUrl;
use App\Actions\Web\Website\AutosaveWebsiteMarginal;
use App\Actions\Maintenance\Web\RepairWebsiteV2Links;
use App\Actions\Maintenance\Web\RepairRedirectMissingWorldWideWeb;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use App\Actions\Web\Website\Cloudflare\BlockCountriesInCloudflare;
use App\Actions\Web\Website\Cloudflare\MonitorCloudflarePurges;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Actions\Web\Website\BreakWebsiteVarnishCache;
use App\Actions\Web\Webpage\BanVarnishWebpage;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\PurgeVarnishPath;
use App\Actions\Web\Website\HydrateWebsite;
use App\Actions\Web\Website\Hydrators\WebsiteHydrateNumberHitsLast24Hours;
use App\Actions\Web\Website\Hydrators\WebsiteHydrateNumberVisitorsLast24Hours;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\Layouts\FetchUsedFamiliesWebBlock;
use App\Actions\Web\Website\Layouts\FetchUsedProductsWebBlock;
use App\Enums\Web\WebBlockType\WebBlockTemplateEnum;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Actions\Web\Website\ProcessWebsiteTimeSeriesRecords;
use App\Actions\Web\Website\PublishWebsiteMarginal;
use App\Actions\Web\Webpage\DeleteWebpage;
use App\Actions\Web\Webpage\ReopenWebpage;
use App\Models\Web\CruxRecord;
use App\Actions\Web\WebVital\GetWebVitalsReport;
use App\Actions\Web\Webpage\GetWebpageEngagementMetrics;
use App\Actions\Web\WebsitePageView\GetWebsiteOrderJourneys;
use App\Actions\Web\WebsitePageView\StoreWebsitePageView;
use App\Actions\Web\Webpage\GetWebpageSeo;
use App\Enums\Web\WebsiteConversionEvent\WebsiteConversionEventTypeEnum;
use App\Actions\Web\Webpage\GetWebpagePerformance;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\UpdateDescriptionBlockToWebsiteAndChild;
use App\Http\Resources\Web\WebpageWorkshopResource;
use App\Enums\Helpers\Audit\AuditEventEnum;
use App\Actions\Web\Website\SaveWebsiteRobotsTxt;
use App\Actions\Web\Website\SaveWebsiteSitemap;
use App\Actions\Web\Website\SaveWebsitesSitemap;
use App\Actions\Web\Website\StoreWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;
use App\Actions\Web\Website\UpdateWebsite;
use App\Actions\Web\Website\Analytics\GetLiveVisitorTrail;
use App\Actions\Web\Website\Analytics\TrackWebsiteVisitorActivity;
use App\Actions\Web\Website\UpdateWebsiteSearchBoosts;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Helpers\Snapshot\SnapshotStateEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\UI\Web\WebsiteTrafficTabsEnum;
use App\Enums\UI\Web\WebsiteTabsEnum;
use App\Enums\Web\Banner\BannerStateEnum;
use App\Enums\Web\Banner\BannerTypeEnum;
use App\Enums\Web\Crawl\CrawlTriggerEnum;
use App\Enums\Web\Crawl\CrawlTypeEnum;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Enums\Web\Website\WebsiteTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Events\Web\WebsiteVisitorCountUpdated;
use App\Events\Web\WebsiteVisitorHit;
use App\Models\Analytics\AikuScopedSection;
use App\Models\CRM\Customer;
use App\Models\Helpers\Address;
use App\Models\Helpers\TaxCategory;
use App\Models\Ordering\CheckoutAbandonment;
use App\Models\Ordering\Order;
use App\Models\Catalogue\ProductCategory;
use App\Models\Dropshipping\ModelHasWebBlocks;
use App\Models\Helpers\Snapshot;
use App\Models\Helpers\SnapshotStats;
use App\Models\Web\Announcement;
use App\Actions\Web\Announcement\ResumeSupersededAnnouncement;
use App\Enums\Announcement\AnnouncementStatusEnum;
use App\Http\Middleware\HandleIrisInertiaRequests;
use App\Actions\Web\WebsiteDialog\ApplyWebsiteDialogSchedule;
use App\Actions\Web\WebsiteDialog\DeleteWebsiteDialog;
use App\Actions\Web\WebsiteDialog\PublishWebsiteDialog;
use App\Actions\Web\WebsiteDialog\ResetWebsiteDialog;
use App\Actions\Web\WebsiteDialog\ResumeSupersededWebsiteDialog;
use App\Actions\Web\WebsiteDialog\StoreWebsiteDialog;
use App\Actions\Web\WebsiteDialog\ToggleWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UpdateWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UI\GetIrisWebsiteDialogs;
use App\Enums\Web\WebsiteDialog\WebsiteDialogStateEnum;
use App\Enums\Web\WebsiteDialog\WebsiteDialogStatusEnum;
use App\Models\Web\WebsiteDialog;
use App\Models\Web\WebsiteDialogTemplate;
use App\Actions\Iris\WebsiteDialog\GetIrisWebsiteDialogDismissals;
use App\Actions\Iris\WebsiteDialog\StoreIrisWebsiteDialogDismissal;
use App\Actions\SysAdmin\Group\Seeders\SeedWebsiteDialogTemplates;
use App\Models\Catalogue\Shop;
use Illuminate\Validation\ValidationException;
use App\Models\Web\Banner;
use App\Models\Web\Crawl;
use App\Models\Web\ExternalLink;
use App\Models\Web\Redirect;
use App\Models\Web\WebBlock;
use App\Models\Web\WebBlockType;
use App\Models\SysAdmin\User;
use App\Models\Web\Webpage;
use App\Models\Web\WebpageStats;
use App\Models\Web\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use App\Enums\Catalogue\ProductCategory\ProductCategoryStateEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use App\Actions\Web\WebsiteVisitor\ProcessWebsiteVisitorTracking;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use App\Actions\Helpers\Images\GetImgProxyUrl;
use App\Actions\Helpers\Images\ShortenWebsiteImageUrls;
use App\Actions\Maintenance\Web\RepairScriptWebBlocksBase64Files;
use App\Actions\Iris\Media\DownloadIrisAttachment;
use App\Actions\Helpers\Media\SaveModelImages;
use Inertia\Testing\AssertableInertia;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Web\WebpageAbTest\GetRunningWebpageAbTest;
use App\Actions\Web\WebpageAbTest\GetWebpageAbTestResults;
use App\Actions\Web\WebpageAbTest\LinkWebpageAbTestExposuresToWebUser;
use App\Actions\Web\WebpageAbTest\RecordWebpageAbTestClicks;
use App\Actions\Web\WebpageAbTest\RecordWebpageAbTestExposure;
use App\Actions\Web\WebpageAbTest\StartWebpageAbTest;
use App\Actions\Web\WebpageAbTest\StopWebpageAbTest;
use App\Actions\Web\WebpageAbTest\StoreWebpageAbTest;
use App\Actions\Web\WebsiteFeaturedLine\CheckWebsiteHomepageBanners;
use App\Actions\Web\WebsiteFeaturedLine\ConfirmWebsiteHomepageBanners;
use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteFeaturedLines;
use App\Actions\Web\WebsiteFeaturedLine\GetWebsiteHomepageBannerState;
use App\Enums\Web\WebpageAbTest\WebpageAbTestStateEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineAudienceEnum;
use App\Enums\Web\WebsiteFeaturedLine\WebsiteFeaturedLineReasonEnum;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\WebsiteVisitor;
use Lorisleiva\Actions\Decorators\JobDecorator;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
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
    $this->warehouse  = createWarehouse();
    $this->fulfilment = createFulfilment($this->organisation);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->user);

    $this->artisan('group:seed_aiku_scoped_sections')->assertExitCode(0);
});

test('create b2b website', function () {
    $website = StoreWebsite::make()->action(
        $this->shop,
        Website::factory()->definition()
    );


    expect($website)->toBeInstanceOf(Website::class)
        ->and($website->storefront)->toBeInstanceOf(Webpage::class)
        ->and($website->webStats->number_webpages)->toBe(9);


    return $website;
});

test('launch website', function (Website $website) {
    $website = LaunchWebsite::make()->action($website);
    $website->refresh();

    expect($website->state)->toBe(WebsiteStateEnum::LIVE)
        ->and($website->status)->toBeTrue()
        ->and($website->launched_at)->toBeInstanceOf(Carbon::class);


    $home = $website->storefront;
    expect($home)->toBeInstanceOf(Webpage::class)
        ->and($home->state)->toBe(WebpageStateEnum::LIVE)
        ->and($home->live_at)->toBeInstanceOf(Carbon::class)
        ->and($home->stats->number_snapshots)->toBe(2)
        ->and($home->stats->number_deployments)->toBe(1);

    return $website;
})->depends('create b2b website');


test('update website', function (Website $website) {
    $updateData = [
        'name' => 'Test Website Updated',
    ];

    $shop = UpdateWebsite::make()->action($website, $updateData);
    $shop->refresh();

    expect($shop->name)->toBe('Test Website Updated');
})->depends('create b2b website');

test('update website sound player style', function (Website $website) {
    $website = UpdateWebsite::make()->action($website, ['sound_player_style' => 'mono']);
    $website->refresh();

    expect(Arr::get($website->settings, 'sound_player_style'))->toBe('mono');

    expect(fn () => UpdateWebsite::make()->action($website, ['sound_player_style' => 'disco']))
        ->toThrow(Illuminate\Validation\ValidationException::class);
})->depends('create b2b website');

test('create webpage', function (Website $website) {
    $webpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    expect($webpage)->toBeInstanceOf(Webpage::class)
        ->and($webpage->level)->toBe(2)
        ->and($webpage->state)->toBe(WebpageStateEnum::IN_PROCESS)
        ->and($webpage->is_fixed)->toBeFalse()
        ->and($webpage->stats)->toBeInstanceOf(WebpageStats::class)
        ->and($webpage->unpublishedSnapshot)->toBeInstanceOf(Snapshot::class);

    $snapshot = $webpage->unpublishedSnapshot;


    expect($snapshot->layout)->toBeArray()
        ->and($snapshot->stats)->toBeInstanceOf(SnapshotStats::class)
        ->and($snapshot->layout['web_blocks'])->toBeArray()
        ->and($snapshot->checksum)->toBeString()
        ->and($snapshot->state)->toBe(SnapshotStateEnum::UNPUBLISHED);

    return $webpage;
})->depends('create b2b website');

test('create ads testing webpage is hidden from search engines', function (Website $website) {
    $adsTestingWebpage = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]
    ));

    $contentWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    expect($adsTestingWebpage->sub_type)->toBe(WebpageSubTypeEnum::ADS_TESTING)
        ->and($adsTestingWebpage->index_page)->toBeFalse()
        ->and($adsTestingWebpage->follow_link)->toBeFalse()
        ->and($contentWebpage->index_page)->toBeTrue()
        ->and($contentWebpage->follow_link)->toBeTrue();

    return $adsTestingWebpage;
})->depends('create b2b website');

test('ads testing webpage cannot be put back in the index', function (Webpage $adsTestingWebpage) {
    $adsTestingWebpage = UpdateWebpage::make()->action($adsTestingWebpage, [
        'index_page'  => true,
        'follow_link' => true,
    ]);

    expect($adsTestingWebpage->index_page)->toBeFalse()
        ->and($adsTestingWebpage->follow_link)->toBeFalse()
        ->and(GetWebpageSeo::run($adsTestingWebpage)['robots'])->toBe('noindex, nofollow');
})->depends('create ads testing webpage is hidden from search engines');

test('internal link options leave out ads testing pages', function (Website $website) {
    $adsTestingWebpage = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]
    ));
    $contentWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    foreach ([$adsTestingWebpage, $contentWebpage] as $webpage) {
        $webpage->update(['state' => WebpageStateEnum::LIVE]);
    }

    $routeParams = [$this->organisation->slug, $this->shop->slug, $website->slug];

    // Searched by code because the options are paginated and a content page sorts last.
    $optionCodes = fn (string $routeName, array $parameters, string $code) => collect(
        getJson(route($routeName, $parameters).'?'.http_build_query(['filter' => ['global' => $code]]))
            ->assertOk()
            ->json('data')
    )->pluck('code');

    $workshopSelect = 'grp.json.webpages_for_workshop_select';
    $webpagesIndex  = 'grp.org.shops.show.web.webpages.index';
    $redirectOption = 'grp.org.shops.show.web.webpages.index.redirect-options';

    expect($optionCodes($workshopSelect, ['website' => $website->slug], $contentWebpage->code))->toContain($contentWebpage->code)
        ->and($optionCodes($workshopSelect, ['website' => $website->slug], $adsTestingWebpage->code))->toBeEmpty()
        ->and($optionCodes($webpagesIndex, $routeParams, $contentWebpage->code))->toContain($contentWebpage->code)
        ->and($optionCodes($webpagesIndex, $routeParams, $adsTestingWebpage->code))->toBeEmpty()
        ->and($optionCodes($redirectOption, array_merge($routeParams, [$contentWebpage->slug]), $adsTestingWebpage->code))
        ->toContain($adsTestingWebpage->code);
})->depends('launch website');

test('UI edit ads testing webpage does not offer the indexing settings', function (Website $website, Webpage $adsTestingWebpage) {
    $response = get(route('grp.org.shops.show.web.webpages.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
        $adsTestingWebpage->slug,
    ]));

    $response->assertOk();

    $fieldKeys = collect($response->original->getData()['page']['props']['formData']['blueprint'])
        ->flatMap(fn (array $section) => array_keys($section['fields'] ?? []));

    expect($fieldKeys)->not->toContain('index_page')
        ->and($fieldKeys)->not->toContain('follow_link')
        ->and($response->original->getData()['page']['props']['warning']['title'])->toBe('Hidden from search engines');
})->depends('create b2b website', 'create ads testing webpage is hidden from search engines');

test('create model has web block', function (Webpage $webpage) {
    /** @var WebBlockType $webBlockType */
    $webBlockType = $webpage->group->webBlockTypes()->where('code', 'text')->first();
    expect($webBlockType)->toBeInstanceOf(WebBlockType::class);

    $modelHasWebBlock = StoreModelHasWebBlock::make()->action(
        $webpage,
        [
            'web_block_type_id' => $webBlockType->id,
            'position'          => 0
        ]
    );

    expect($modelHasWebBlock)->toBeInstanceOf(ModelHasWebBlocks::class)
        ->and($modelHasWebBlock->webBlock)->toBeInstanceOf(WebBlock::class);

    $webpage->refresh();
    expect($webpage->is_dirty)->toBeTrue();

    return $modelHasWebBlock;
})->depends('create webpage');


test('duplicate model has web block lands at the requested position', function (Website $website) {
    $webpage      = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $webBlockType = $webpage->group->webBlockTypes()->where('code', 'text')->first();

    $firstBlock  = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id]);
    $secondBlock = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id]);

    $copy = DuplicateModelHasWebBlock::make()->action($webpage, $firstBlock, ['position' => 1]);

    $orderedIds = $webpage->modelHasWebBlocks()->orderBy('position')->pluck('id')->all();

    expect($orderedIds)->toBe([$firstBlock->id, $copy->id, $secondBlock->id])
        ->and($copy->webBlock->layout)->toEqual($firstBlock->webBlock->layout);

    $appendedCopy = DuplicateModelHasWebBlock::make()->action($webpage, $secondBlock);

    expect($webpage->modelHasWebBlocks()->orderBy('position')->pluck('id')->last())->toBe($appendedCopy->id);
})->depends('create b2b website');

test('paste model has web block into another webpage belongs to that webpage', function (Website $website) {
    $sourceWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $targetWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $webBlockType  = $sourceWebpage->group->webBlockTypes()->where('code', 'text')->first();

    $sourceBlock = StoreModelHasWebBlock::make()->action($sourceWebpage, ['web_block_type_id' => $webBlockType->id]);

    $pastedBlock = DuplicateModelHasWebBlock::make()->action($targetWebpage, $sourceBlock, ['position' => 0]);

    expect($pastedBlock->webpage_id)->toBe($targetWebpage->id)
        ->and($pastedBlock->model_id)->toBe($targetWebpage->id)
        ->and($pastedBlock->model_type)->toBe('Webpage')
        ->and($sourceWebpage->modelHasWebBlocks()->count())->toBe(1)
        ->and($targetWebpage->modelHasWebBlocks()->count())->toBe(1);
})->depends('create b2b website');

test('paste web block from another store points its links at this store and keeps its images', function (Website $website) {
    [, , $sourceShop] = createOwnShop('paste-web-block-source');
    $sourceWebsite    = createWebsite($sourceShop);

    $sharedCode          = 'showroom-'.Str::random(6);
    $sourceSharedWebpage = StoreWebpage::make()->action($sourceWebsite->storefront, array_merge(Webpage::factory()->definition(), ['code' => $sharedCode]));
    $targetSharedWebpage = StoreWebpage::make()->action($website->storefront, array_merge(Webpage::factory()->definition(), ['code' => $sharedCode]));
    $sourceOnlyWebpage   = StoreWebpage::make()->action($sourceWebsite->storefront, Webpage::factory()->definition());
    $targetWebpage       = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    $webBlockType = $website->group->webBlockTypes()->where('code', 'text')->first();
    $sourceBlock  = StoreModelHasWebBlock::make()->action($sourceSharedWebpage, ['web_block_type_id' => $webBlockType->id]);
    $sourceBlock->webBlock->update(['layout' => [
        'data' => ['fieldValue' => [
            'home'     => ['type' => 'internal', 'id' => $sourceWebsite->storefront_id, 'href' => 'https://source.test/', 'workshop' => 'https://grp.test/source'],
            'showroom' => ['type' => 'internal', 'id' => $sourceSharedWebpage->id, 'href' => $sourceSharedWebpage->canonical_url],
            'only'     => ['type' => 'internal', 'id' => $sourceOnlyWebpage->id, 'href' => $sourceOnlyWebpage->canonical_url],
            'external' => ['type' => 'external', 'id' => $sourceOnlyWebpage->id, 'href' => 'https://example.com'],
            'empty'    => [],
        ]],
    ]]);

    $media = \App\Models\Helpers\Media::create([
        'group_id'              => $website->group_id,
        'ulid'                  => Str::ulid(),
        'name'                  => 'pasted block picture',
        'is_animated'           => false,
        'file_name'             => 'picture.jpg',
        'disk'                  => 'media',
        'collection_name'       => 'default',
        'size'                  => 1,
        'manipulations'         => [],
        'custom_properties'     => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);
    DB::table('model_has_media')->insert([
        'id'         => DB::table('model_has_media')->max('id') + $media->id + 1000,
        'group_id'   => $website->group_id,
        'media_id'   => $media->id,
        'model_type' => 'WebBlock',
        'model_id'   => $sourceBlock->web_block_id,
        'scope'      => 'image',
        'data'       => '{}',
        'source_id'  => 'paste-web-block-'.$media->id,
    ]);

    $remapped = RemapWebBlockLayoutLinksToWebsite::run($sourceBlock->webBlock->fresh()->layout, $website);
    expect($remapped['number_unmatched_links'])->toBe(1);

    $pastedBlock = DuplicateModelHasWebBlock::make()->action($targetWebpage, $sourceBlock->fresh());
    $fieldValue  = $pastedBlock->webBlock->layout->data->fieldValue;

    expect($fieldValue->home->id)->toBe($website->storefront_id)
        ->and($fieldValue->home->href)->toBe($website->storefront->canonical_url)
        ->and($fieldValue->home->workshop)->toBeNull()
        ->and($fieldValue->showroom->id)->toBe($targetSharedWebpage->id)
        ->and($fieldValue->showroom->canonical_url)->toBe($targetSharedWebpage->canonical_url)
        ->and($fieldValue->only->id)->toBe($sourceOnlyWebpage->id)
        ->and($fieldValue->external->id)->toBe($sourceOnlyWebpage->id)
        ->and($fieldValue->empty)->toBe([])
        ->and($sourceBlock->webBlock->fresh()->layout->data->fieldValue->home->id)->toBe($sourceWebsite->storefront_id)
        ->and($pastedBlock->webBlock->images()->pluck('media.id')->all())->toBe([$media->id]);

    \App\Actions\Web\WebBlock\DeleteWebBlock::make()->handle($sourceBlock->webBlock->fresh());

    expect(\App\Models\Helpers\Media::find($media->id))->not->toBeNull();
})->depends('create b2b website');

test('paste content and style replaces a block of the same type and keeps where and how it is shown', function (Website $website) {
    [, , $sourceShop] = createOwnShop('paste-web-block-source');
    $sourceWebsite    = createWebsite($sourceShop);
    $sourceWebpage    = StoreWebpage::make()->action($sourceWebsite->storefront, Webpage::factory()->definition());
    $targetWebpage    = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $textType         = $website->group->webBlockTypes()->where('code', 'text')->first();
    $otherType        = $website->group->webBlockTypes()->where('code', 'script')->first();

    $sourceBlock = StoreModelHasWebBlock::make()->action($sourceWebpage, ['web_block_type_id' => $textType->id]);
    $sourceBlock->webBlock->update(['layout' => [
        'data' => ['fieldValue' => [
            'value'     => '<p>EU showroom</p>',
            'container' => ['properties' => ['background' => ['color' => 'red']]],
            'home'      => ['type' => 'internal', 'id' => $sourceWebsite->storefront_id, 'href' => 'https://source.test/'],
        ]],
    ]]);
    $media = \App\Models\Helpers\Media::create([
        'group_id'              => $website->group_id,
        'ulid'                  => Str::ulid(),
        'name'                  => 'replaced block picture',
        'is_animated'           => false,
        'file_name'             => 'picture.jpg',
        'disk'                  => 'media',
        'collection_name'       => 'default',
        'size'                  => 1,
        'manipulations'         => [],
        'custom_properties'     => [],
        'generated_conversions' => [],
        'responsive_images'     => [],
    ]);
    DB::table('model_has_media')->insert([
        'id'         => DB::table('model_has_media')->max('id') + $media->id + 1000,
        'group_id'   => $website->group_id,
        'media_id'   => $media->id,
        'model_type' => 'WebBlock',
        'model_id'   => $sourceBlock->web_block_id,
        'scope'      => 'image',
        'data'       => '{}',
    ]);

    $targetBlock = StoreModelHasWebBlock::make()->action($targetWebpage, ['web_block_type_id' => $textType->id]);
    $targetBlock->update(['show' => false]);
    $numberHistories = $targetWebpage->webBlockHistories()->count();

    $replaced   = ReplaceModelHasWebBlockContent::make()->action($targetBlock->fresh(), $sourceBlock->fresh());
    $fieldValue = $replaced->webBlock->fresh()->layout->data->fieldValue;

    expect($replaced->id)->toBe($targetBlock->id)
        ->and($replaced->web_block_id)->toBe($targetBlock->web_block_id)
        ->and($replaced->fresh()->show)->toBeFalse()
        ->and($fieldValue->value)->toBe('<p>EU showroom</p>')
        ->and($fieldValue->container->properties->background->color)->toBe('red')
        ->and($fieldValue->home->id)->toBe($website->storefront_id)
        ->and($replaced->webBlock->images()->pluck('media.id')->all())->toBe([$media->id])
        ->and($targetWebpage->webBlockHistories()->count())->toBe($numberHistories + 1);

    ReplaceModelHasWebBlockContent::make()->action($targetBlock->fresh(), $sourceBlock->fresh());
    expect($targetBlock->webBlock->images()->count())->toBe(1);

    $otherBlock = StoreModelHasWebBlock::make()->action($targetWebpage, ['web_block_type_id' => $otherType->id]);
    expect(fn () => ReplaceModelHasWebBlockContent::make()->action($otherBlock, $sourceBlock->fresh()))
        ->toThrow(ValidationException::class);
})->depends('create b2b website');

/**
 * Any access to a shop grants websites-view on its whole organisation, so a source the user can not read has to live in another organisation.
 */
function pasteSourceShopInAnotherOrganisation(Website $website): \App\Models\Catalogue\Shop
{
    $organisation = \App\Models\SysAdmin\Organisation::where('code', 'pst2')->first()
        ?? \App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action(
            $website->group,
            array_merge(\App\Models\SysAdmin\Organisation::factory()->definition(), ['code' => 'pst2', 'type' => \App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP])
        );

    return $organisation->shops()->first()
        ?? \App\Actions\Catalogue\Shop\StoreShop::make()->action($organisation, \App\Models\Catalogue\Shop::factory()->definition());
}

test('paste content and style needs edit access to this store and read access to the store it comes from', function (Website $website) {
    $sourceShop       = pasteSourceShopInAnotherOrganisation($website);
    $sourceWebpage    = StoreWebpage::make()->action(createWebsite($sourceShop)->storefront, Webpage::factory()->definition());
    $targetWebpage    = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $webBlockType     = $website->group->webBlockTypes()->where('code', 'text')->first();
    $sourceBlock      = StoreModelHasWebBlock::make()->action($sourceWebpage, ['web_block_type_id' => $webBlockType->id]);
    $targetBlock      = StoreModelHasWebBlock::make()->action($targetWebpage, ['web_block_type_id' => $webBlockType->id]);
    $replace          = fn () => post(route('grp.models.model_has_web_block.replace_content', [
        'modelHasWebBlocks' => $targetBlock->id,
        'source'            => $sourceBlock->id,
    ]));

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["web.{$website->shop_id}.view", "web.{$sourceShop->id}.view"]);
        $replace()->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["web.{$website->shop_id}.edit"]);
        $replace()->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["web.{$website->shop_id}.edit", "web.{$sourceShop->id}.view"]);
        $replace()->assertSuccessful();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
})->depends('create b2b website');

test('paste web block needs edit access to this store and read access to the store it comes from', function (Website $website) {
    $sourceShop       = pasteSourceShopInAnotherOrganisation($website);
    $sourceWebpage    = StoreWebpage::make()->action(createWebsite($sourceShop)->storefront, Webpage::factory()->definition());
    $targetWebpage    = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $webBlockType     = $website->group->webBlockTypes()->where('code', 'text')->first();
    $sourceBlock      = StoreModelHasWebBlock::make()->action($sourceWebpage, ['web_block_type_id' => $webBlockType->id]);
    $paste            = fn () => post(route('grp.models.webpage.web_block.duplicate', [
        'webpage'          => $targetWebpage->id,
        'modelHasWebBlock' => $sourceBlock->id,
    ]), ['position' => 0]);

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["websites-view.{$website->organisation_id}", "web.{$sourceShop->id}.view"]);
        $paste()->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["web.{$website->shop_id}.edit"]);
        $paste()->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["web.{$website->shop_id}.edit", "web.{$sourceShop->id}.view"]);
        $paste()->assertRedirect();
        expect($targetWebpage->modelHasWebBlocks()->count())->toBe(1);
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
})->depends('create b2b website');

test('model external link', function () {
    $externalLink = ExternalLink::class;
    expect($externalLink)->toBe(ExternalLink::class);

    return $externalLink;
});

test('store external link', function (ModelHasWebBlocks $modelHasWebBlock) {
    $group    = $modelHasWebBlock->group;
    $webpage  = $modelHasWebBlock->webpage;
    $webBlock = $modelHasWebBlock->webBlock;


    CheckExternalLinkStatus::shouldRun()->andReturn(200);

    $link   = 'https://www.google.com';
    $status = CheckExternalLinkStatus::run($link);


    $externalLink = StoreExternalLink::make()->action($group, [
        'url'    => $link,
        'status' => $status,
    ]);
    AttachExternalLinkToWebBlock::make()->action($webpage, $webBlock, $externalLink, [
        'show' => true
    ]);

    expect($externalLink)->toBeInstanceOf(ExternalLink::class)
        ->and($externalLink->group_id)->toBe($group->id)
        ->and($externalLink->number_websites_shown)->toBe(1)
        ->and($externalLink->number_webpages_shown)->toBe(1)
        ->and($externalLink->number_web_blocks_shown)->toBe(1)
        ->and($externalLink->number_websites_hidden)->toBe(0)
        ->and($externalLink->number_webpages_hidden)->toBe(0)
        ->and($externalLink->number_web_blocks_hidden)->toBe(0);


    return $externalLink;
})->depends("create model has web block");

test('model external link has web blocks', function (ExternalLink $externalLink) {
    $webBlocks = $externalLink->webBlocks;
    expect($webBlocks)->toBeInstanceOf(Collection::class)
        ->and(count($webBlocks->toArray()))->toBeGreaterThan(0)
        ->and($webBlocks[0])->toBeInstanceOf(WebBlock::class);
})->depends('store external link');

test('model external link has webpages', function (ExternalLink $externalLink) {
    $webpages = $externalLink->webpages;
    expect($webpages)->toBeInstanceOf(Collection::class)
        ->and(count($webpages->toArray()))->toBeGreaterThan(0)
        ->and($webpages[0])->toBeInstanceOf(Webpage::class);
})->depends('store external link');

test('model external link has websites', function (ExternalLink $externalLink) {
    $websites = $externalLink->websites;
    expect($websites)->toBeInstanceOf(Collection::class)
        ->and(count($websites->toArray()))->toBeGreaterThan(0)
        ->and($websites[0])->toBeInstanceOf(Website::class);
})->depends('store external link');

test('update model has web block', function (ModelHasWebBlocks $modelHasWebBlock) {
    $modelHasWebBlock = UpdateModelHasWebBlocks::make()->action($modelHasWebBlock, ['layout' => ['text' => 'Test Text']]);
    expect($modelHasWebBlock)->toBeInstanceOf(ModelHasWebBlocks::class);
})->depends('create model has web block');

test('script web block accepts base64 data so it can be repaired before publishing', function (Website $website) {
    $webpage         = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $scriptBlockType = $webpage->group->webBlockTypes()->where('code', 'script')->first();
    $scriptLayout    = fn (string $code) => ['data' => ['fieldValue' => ['value' => $code]]];

    $scriptBlock = StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $scriptBlockType->id,
        'layout'            => $scriptLayout('<img src="data:image/png;base64,iVBORw0KGgo=">'),
    ]);

    $scriptBlock = UpdateModelHasWebBlocks::make()->action($scriptBlock, [
        'layout' => $scriptLayout('<script>eval(atob("YWxlcnQoMSk="))</script><img src="data:image/webp;base64,UklGRg==">'),
    ]);

    expect(data_get($scriptBlock->webBlock->layout, 'data.fieldValue.value'))->toContain('data:image/webp;base64,');
})->depends('create b2b website');

test('repair moves base64 files in script web blocks to uploaded images and webpage attachments', function (Website $website) {
    $webpage         = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $scriptBlockType = $webpage->group->webBlockTypes()->where('code', 'script')->first();
    $scriptBlock     = StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $scriptBlockType->id,
        'layout'            => ['data' => ['fieldValue' => ['value' => '<p>pending</p>']]],
    ]);
    $webBlock = $scriptBlock->webBlock;

    $pngBase64 = base64_encode(UploadedFile::fake()->image('banner.png', 4, 4)->getContent());
    $pdfBase64 = chunk_split(base64_encode("%PDF-1.4\n%%EOF\n"), 8, "\n");
    $webBlock->update(['layout' => ['data' => ['fieldValue' => ['value' =>
        "<img src=\"data:image/png;base64,$pngBase64\"><div style=\"background:url(data:image/png;base64,$pngBase64)\"></div>".
        "<a class=\"btn\" href=\"data:application/pdf;base64,$pdfBase64\" download=\"Soaps - Labeling Guide.pdf\">Download</a>",
    ]]]]);

    expect(RepairScriptWebBlocksBase64Files::run($webBlock->refresh(), false))->toBe(2)
        ->and($webBlock->images()->count())->toBe(0);

    expect(RepairScriptWebBlocksBase64Files::run($webBlock))->toBe(2);

    $webBlock->refresh();
    $repairedCode = data_get($webBlock->layout, 'data.fieldValue.value');
    $imageUrl     = GetImgProxyUrl::run($webBlock->images()->first()->getImage());
    $pdf          = $webpage->attachments()->first();

    expect($webBlock->images()->count())->toBe(1)
        ->and($repairedCode)->not->toContain('base64')
        ->and(substr_count($repairedCode, $imageUrl))->toBe(2)
        ->and($repairedCode)->toContain("href=\"/attachment/$pdf->ulid\" download=\"Soaps - Labeling Guide.pdf\"")
        ->and($pdf->name)->toBe('Soaps - Labeling Guide.pdf')
        ->and($pdf->pivot->scope)->toBe('webpage')
        ->and(DownloadIrisAttachment::isPublic($pdf))->toBeTrue()
        ->and(data_get($webpage->refresh()->unpublishedSnapshot->layout, 'web_blocks'))->not->toBeEmpty()
        ->and(RepairScriptWebBlocksBase64Files::run($webBlock))->toBe(0);
})->depends('create b2b website');

test('workshop repair uploads one base64 file of a script block and leaves publishing to the editor', function (Website $website) {
    $webpage         = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $scriptBlockType = $webpage->group->webBlockTypes()->where('code', 'script')->first();
    $scriptBlock     = StoreModelHasWebBlock::make()->action($webpage, [
        'web_block_type_id' => $scriptBlockType->id,
        'layout'            => ['data' => ['fieldValue' => ['value' => '<p>pending</p>']]],
    ]);
    $webpage = PublishWebpage::make()->action($webpage->refresh(), ['comment' => 'first publish']);

    $pngDataUri = 'data:image/png;base64,'.base64_encode(UploadedFile::fake()->image('banner.png', 4, 4)->getContent());
    $svgDataUri = 'data:image/svg+xml;base64,PHN2Zy8+';
    $scriptBlock->webBlock->update(['layout' => ['data' => ['fieldValue' => ['value' =>
        "<img src=\"$pngDataUri\"><div style=\"background:url($pngDataUri)\"></div><img src=\"$svgDataUri\">",
    ]]]]);
    $liveSnapshotId = $webpage->live_snapshot_id;
    $repairRoute    = route('grp.models.webpage.web_block.repair_base64_file', ['webpage' => $webpage->id, 'modelHasWebBlock' => $scriptBlock->id]);

    $url = postJson($repairRoute, ['data_uri' => $pngDataUri])->assertOk()->json('url');

    post($repairRoute, ['data_uri' => $svgDataUri])->assertSessionHasErrors('data_uri');

    $repairedCode = data_get($scriptBlock->webBlock->refresh()->layout, 'data.fieldValue.value');
    $webpage->refresh();

    expect(substr_count($repairedCode, $url))->toBe(2)
        ->and($repairedCode)->not->toContain('image/png;base64')
        ->and($repairedCode)->toContain($svgDataUri)
        ->and($webpage->live_snapshot_id)->toBe($liveSnapshotId)
        ->and($webpage->is_dirty)->toBeTrue();

    $otherWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    post(route('grp.models.webpage.web_block.repair_base64_file', ['webpage' => $otherWebpage->id, 'modelHasWebBlock' => $scriptBlock->id]), ['data_uri' => $svgDataUri])
        ->assertNotFound();
})->depends('create b2b website');

test('an animated GIF with more pixels over all its frames than imgproxy takes is refused on a website, a lighter one is stored', function (Website $website) {
    $uploadRoute = route('grp.models.website.header.images.store', $website->id);

    $animatedGif = function (int $frames): UploadedFile {
        $header = 'GIF89a'.pack('vv', 1080, 1080)."\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF";
        $frame  = "\x00\x21\xF9\x04\x00\x03\x00\x00\x00\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01";

        return UploadedFile::fake()->createWithContent("spin-$frames.gif", $header.substr(str_repeat($frame, $frames), 1)."\x00\x3B");
    };
    postJson($uploadRoute, ['images' => [$animatedGif(86)]])->assertUnprocessable()->assertJsonValidationErrors([
        'images.0' => 'Animated GIF spin-86.gif is too heavy to be shown: it has 86 frames of 1080 x 1080 pixels, and at that size the most is 85.',
    ]);
    postJson($uploadRoute, ['images' => [$animatedGif(85)]])->assertSuccessful()->assertJsonCount(1, 'data');
})->depends('create b2b website');

test('delete model has web block', function (ModelHasWebBlocks $modelHasWebBlock) {
    // clean up external links
    DB::table('web_block_has_external_link')->where('group_id', $modelHasWebBlock->group_id)->delete();
    DB::table('model_has_web_blocks')->where('group_id', $modelHasWebBlock->group_id)->delete();

    $modelHasWebBlock = DeleteModelHasWebBlocks::make()->action($modelHasWebBlock, []);
    expect($modelHasWebBlock)->toBeInstanceOf(ModelHasWebBlocks::class);
})->depends('create model has web block');

// Fulfilment Website

test('create fulfilment website', function () {
    $website = StoreWebsite::make()->action(
        $this->fulfilment->shop,
        Website::factory()->definition()
    );


    expect($website)->toBeInstanceOf(Website::class)
        ->and($website->type)->toBe(WebsiteTypeEnum::FULFILMENT)
        ->and($website->state)->toBe(WebsiteStateEnum::IN_PROCESS)
        ->and($website->storefront)->toBeInstanceOf(Webpage::class)
        ->and($website->webStats->number_webpages)->toBe(7);

    /** @var Webpage $homeWebpage */
    $homeWebpage = $website->webpages()->where('type', WebpageTypeEnum::STOREFRONT)->first();

    expect($homeWebpage->state)->toBe(WebpageStateEnum::READY)
        ->and($homeWebpage->ready_at)->toBeInstanceOf(Carbon::class)
        ->and($homeWebpage->level)->toBe(1)
        ->and($homeWebpage->stats->number_child_webpages)->toBe(2)
        ->and($homeWebpage->stats->number_snapshots)->toBe(1)
        ->and($homeWebpage->stats->number_deployments)->toBe(0)
        ->and($homeWebpage->unpublishedSnapshot)->toBeInstanceOf(Snapshot::class)
        ->and($homeWebpage->unpublishedSnapshot->layout)->toBeArray();

    return $website;
});

test('launch fulfilment website from command', function (Website $website) {
    $this->artisan('website:launch', ['website' => $website->slug])
        ->expectsOutput('Website launched 🚀')
        ->assertExitCode(0);
    $website->refresh();

    expect($website->state)->toBe(WebsiteStateEnum::LIVE);

    /** @var Webpage $homeWebpage */
    $homeWebpage = $website->webpages()->where('type', WebpageTypeEnum::STOREFRONT)->first();
    expect($homeWebpage->ready_at)->toBeInstanceOf(Carbon::class)
        ->and($homeWebpage->live_at)->toBeInstanceOf(Carbon::class)
        ->and($homeWebpage->stats->number_snapshots)->toBe(2)
        ->and($homeWebpage->stats->number_deployments)->toBe(1);

    return $website;
})->depends('create fulfilment website');


// Hydrator commands


test('store hello banner', function (Website $website) {
    $banner = StoreBanner::make()->action($website, [
        'name' => 'hello',
        'type' => BannerTypeEnum::LANDSCAPE,
        'ratio' => '16/9'
    ]);

    expect($banner)->toBeInstanceOf(Banner::class)
        ->and($banner->name)->toBe('hello')
        ->and($banner->type)->toBe(BannerTypeEnum::LANDSCAPE);

    return $banner;
})->depends('create b2b website');

test('update hello banner', function (Banner $banner) {
    $banner = UpdateBanner::make()->action($banner, [
        'name' => 'hello2',
    ]);

    expect($banner)->toBeInstanceOf(Banner::class)
        ->and($banner->name)->toBe('hello2')
        ->and($banner->type)->toBe(BannerTypeEnum::LANDSCAPE);

    return $banner;
})->depends('store hello banner');


test('delete hello banner', function (Banner $banner) {
    $banner = DeleteBanner::make()->action($banner);

    expect($banner)->toBeInstanceOf(Banner::class)
        ->and($banner->trashed())->toBeTrue();
})->depends('update hello banner');


test('hydrate website', function () {
    $website = Website::first();
    $this->artisan('hydrate:websites', [
        'organisations' => $this->organisation->slug,
        '--slugs'       => $website->slug
    ])
        ->assertExitCode(0);

    HydrateWebsite::run($website);
    $website->refresh();
});

test('hydrate webpage', function () {
    $webpage = Webpage::first();
    $this->artisan('hydrate:webpages', [
        '--slugs' => $webpage->slug
    ])
        ->assertExitCode(0);

    HydrateWebpage::run($webpage);
});

test('web hydrator', function () {
    $this->artisan('hydrate -s web')->assertExitCode(0);
});

test('store redirect', function (Webpage $webpage) {
    $homepage = $webpage->website->storefront;

    $pathCacheKey = config('iris.cache.webpage_path.prefix').'_'.$webpage->website_id.'_'.$webpage->url;
    cache()->put($pathCacheKey, $webpage->id, 60);

    $redirect = StoreRedirect::make()->action($webpage, [
        'type'          => RedirectTypeEnum::PERMANENT,
        'to_webpage_id' => $homepage->id
    ]);

    expect($redirect)->toBeInstanceOf(Redirect::class)
        ->and($redirect->type)->toBe(RedirectTypeEnum::PERMANENT)
        ->and($redirect->from_path)->toBe($webpage->url)
        ->and($redirect->from_url)->toBe('https://www.'.$redirect->website->domain.'/'.$webpage->url)
        ->and(cache()->has($pathCacheKey))->toBeFalse();

    return $redirect;
})->depends('create webpage');

test('a shop viewer sees the webpage but none of the controls to change it', function (Webpage $webpage, Redirect $redirect) {
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($this->user, [RolesEnum::getRoleName(RolesEnum::CUSTOMER_SERVICE_VIEWER->value, $this->shop)]);
    SetUserAuthorisedModels::run($this->user);
    \Illuminate\Support\Facades\Cache::tags('auth-user:'.$this->user->id)->flush();

    expect($this->user->refresh()->authTo('websites-view.'.$this->organisation->id))->toBeTrue();

    $response = get(route('grp.org.shops.show.web.webpages.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $webpage->website->slug,
        $webpage->slug
    ]));

    $props          = $response->viewData('page')['props'];
    $actionRoutes   = collect($props['pageHead']['actions'])->pluck('route.name')->filter();

    expect($props['can_edit'])->toBeFalse()
        ->and($actionRoutes->contains(fn (string $name) => str_ends_with($name, '.workshop') || str_ends_with($name, '.edit')))->toBeFalse();

    delete(route('grp.models.redirect.delete', ['redirect' => $redirect->id]))->assertForbidden();
    post(route('grp.models.website.break_cache', ['website' => $webpage->website_id]))->assertForbidden();
    expect(Redirect::find($redirect->id))->not->toBeNull();

    $productCategory = \App\Models\Catalogue\ProductCategory::where('shop_id', $this->shop->id)->first();
    if ($productCategory) {
        post(route('grp.models.webpages.product_category.store', ['productCategory' => $productCategory->id]))->assertForbidden();
    }

    actingAsUserWithRoles($this->user, $originalRoles);
    SetUserAuthorisedModels::run($this->user);
})->depends('create webpage', 'store redirect');

test('the create blog and webpage pages and buttons show only to users who can save, group webmasters included', function (Website $website) {
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    $shopId        = $website->shop_id;
    $websiteRoute  = [$this->organisation->slug, $this->shop->slug, $website->slug];
    $createActions = fn (string $indexRoute) => collect(get(route($indexRoute, $websiteRoute))->viewData('page')['props']['pageHead']['actions'])
        ->pluck('route.name')
        ->filter(fn (?string $name) => $name && str_ends_with($name, '.create'));

    actingAsUserWithOnlyPermissions($this->user, ["web.$shopId.view", "web.$shopId.edit.landing-pages", "supervisor-web.$shopId"]);

    get(route('grp.org.shops.show.web.blogs.create', $websiteRoute))->assertForbidden();
    get(route('grp.org.shops.show.web.webpages.create', $websiteRoute))->assertForbidden();
    expect($createActions('grp.org.shops.show.web.blogs.index'))->toBeEmpty()
        ->and($createActions('grp.org.shops.show.web.webpages.index'))->toBeEmpty();
    post(route('grp.models.shop.blog_webpage.store', [$shopId, $website->id]), [
        'code'     => 'viewer-blog',
        'title'    => 'Коледни украси',
        'url'      => 'viewer-blog',
        'sub_type' => WebpageSubTypeEnum::BUSINESS_TIPS->value,
    ])->assertForbidden();

    foreach ([["web.$shopId.view", "web.$shopId.edit"], ['group-webmaster']] as $index => $editorPermissions) {
        actingAsUserWithOnlyPermissions($this->user, $editorPermissions);

        get(route('grp.org.shops.show.web.blogs.create', $websiteRoute))->assertOk();
        get(route('grp.org.shops.show.web.webpages.create', $websiteRoute))->assertOk();
        expect($createActions('grp.org.shops.show.web.blogs.index'))->toContain('grp.org.shops.show.web.blogs.create')
            ->and($createActions('grp.org.shops.show.web.webpages.index'))->toContain('grp.org.shops.show.web.webpages.create');

        post(route('grp.models.shop.blog_webpage.store', [$shopId, $website->id]), [
            'code'     => "editor-blog-$index",
            'title'    => 'Коледни украси на едро',
            'url'      => "editor-blog-$index",
            'sub_type' => WebpageSubTypeEnum::BUSINESS_TIPS->value,
        ])->assertRedirect();
        expect(Webpage::where('website_id', $website->id)->where('code', "editor-blog-$index")->exists())->toBeTrue();
    }

    actingAsUserWithRoles($this->user, $originalRoles);
    SetUserAuthorisedModels::run($this->user);
})->depends('launch website');

test('the create announcement page, button and save are refused to users who can only view the website', function (Website $website) {
    $originalRoles = $this->user->roles->pluck('name')->toArray();
    $shopId        = $website->shop_id;
    $websiteRoute  = [$this->organisation->slug, $this->shop->slug, $website->slug];
    $createActions = fn () => collect(get(route('grp.org.shops.show.web.announcements.index', $websiteRoute))->viewData('page')['props']['pageHead']['actions'] ?? [])
        ->pluck('route.name')
        ->filter(fn (?string $name) => $name && str_ends_with($name, '.create'));

    actingAsUserWithOnlyPermissions($this->user, ["web.$shopId.view", "web.$shopId.edit.landing-pages"]);

    get(route('grp.org.shops.show.web.announcements.create', $websiteRoute))->assertForbidden();
    expect($createActions())->toBeEmpty();
    post(route('grp.models.shop.website.announcement.store', [$shopId, $website->id]), ['name' => 'Viewer announcement'])->assertForbidden();
    expect($website->announcements()->where('name', 'Viewer announcement')->exists())->toBeFalse();

    actingAsUserWithOnlyPermissions($this->user, ["web.$shopId.view", "web.$shopId.edit"]);

    get(route('grp.org.shops.show.web.announcements.create', $websiteRoute))->assertOk();
    expect($createActions())->toContain('grp.org.shops.show.web.announcements.create');
    post(route('grp.models.shop.website.announcement.store', [$shopId, $website->id]), ['name' => 'Editor announcement'])->assertRedirect();
    expect($website->announcements()->where('name', 'Editor announcement')->exists())->toBeTrue();

    actingAsUserWithRoles($this->user, $originalRoles);
    SetUserAuthorisedModels::run($this->user);
})->depends('launch website');


test('web sitemap creation', function () {

    SaveWebsitesSitemap::run();
    $this->artisan('sitemaps:create')->assertExitCode(0);

});

// UI

test('UI show website exposes showcase props the component actually reads', function (Website $website) {
    $response = get(route('grp.org.shops.show.web.websites.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
    ]));

    // These live under the showcase tab payload, not the top level: WebsiteShowcase.vue reads
    // them as props.data.*, so a key in the wrong array silently reads as undefined.
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Web/Website')
        ->has(
            'showcase',
            fn (AssertableInertia $showcase) => $showcase
                ->has('migrated')
                ->has('live_visitors')
                ->has('live_visitors_enabled')
                ->has('currency_code')
                ->has('route_live_users')
                ->etc()
        )
        ->etc());

    expect($response->original->getData()['page']['deferredProps'] ?? [])->toHaveKey('real_user_speed_history');
})->depends('launch website');

test('UI show website showcase offers the ads testing card', function (Website $website) {
    $response = get(route('grp.org.shops.show.web.websites.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
    ]));

    $adsTestingCard = collect($response->original->getData()['page']['props']['showcase']['content_blog_stats'])
        ->firstWhere('label', 'Ads Testing');

    expect($adsTestingCard)->not->toBeNull()
        ->and($adsTestingCard['route']['name'])->toBe('grp.org.shops.show.web.webpages.index.sub_type.ads_testing')
        ->and($adsTestingCard['value'])->toBe($website->refresh()->webStats->number_webpages_sub_type_ads_testing);
})->depends('launch website');

test('UI index websites in organisation', function () {
    $response = get(
        route('grp.org.websites.index', [$this->organisation->slug])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Websites')
            ->has('title')
            ->has('breadcrumbs', 2)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "websites")->etc()
            )
            ->has('data');
    });
})->depends('create b2b website');

test('UI index websites shows the visitors of the last 30 whole days, and says so when a website has none', function (Website $website, Website $fulfilmentWebsite) {
    $this->travelTo(now()->startOfDay()->addHours(12));

    $timeSeries = $website->timeSeries()->firstOrCreate(['frequency' => TimeSeriesFrequencyEnum::DAILY]);
    $timeSeries->records()->delete();
    foreach ([31 => 900, 30 => 7, 1 => 5, 0 => 800] as $daysAgo => $visitors) {
        $timeSeries->records()->create([
            'frequency' => TimeSeriesFrequencyEnum::DAILY->singleLetter(),
            'period'    => now()->subDays($daysAgo)->toDateString(),
            'visitors'  => $visitors,
        ]);
    }

    $response = get(route('grp.org.websites.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($website, $fulfilmentWebsite) {
        $page->where('noVisitorsLabel', 'No data');

        $rows = collect($page->toArray()['props']['data']['data'])->keyBy('slug');

        expect($rows[$website->slug]['unique_visitors'])->toBe([
            'days'     => [now()->subDays(30)->toDateString(), now()->subDay()->toDateString()],
            'visitors' => [7, 5],
            'total'    => 12,
        ])
            ->and($rows[$fulfilmentWebsite->slug]['unique_visitors'])->toBeNull()
            ->and($rows[$website->slug])->not->toHaveKey('routeUniqueVisitor')
            ->and(collect($page->toArray()['props']['queryBuilderProps']['default']['columns'])->firstWhere('key', 'unique_visitors')['label'])->toBe('Visitors, last 30 days');
    });
})->depends('create b2b website', 'create fulfilment website');

test('UI show fulfilment website', function (Website $website) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.fulfilments.show.web.websites.show', [
            $this->organisation->slug,
            $this->fulfilment,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Website')
            ->has('title')
            ->has('breadcrumbs', 2);
    });
})->depends('launch fulfilment website from command');

test('UI show fulfilment website (tab showcase)', function (Website $website) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.fulfilments.show.web.websites.show', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            'tab' => WebsiteTabsEnum::SHOWCASE->value
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Website')
            ->has('title')
            ->has(
                "tabs",
                fn (AssertableInertia $page) => $page->where("current", WebsiteTabsEnum::SHOWCASE->value)->etc()
            )
            ->has(WebsiteTabsEnum::SHOWCASE->value)
            ->has('breadcrumbs', 2);
    });
})->depends('launch fulfilment website from command');

test('UI show fulfilment website (tab external links)', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.websites.show', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            'tab' => WebsiteTabsEnum::EXTERNAL_LINKS->value
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Website')
            ->has('title')
            ->has(
                "tabs",
                fn (AssertableInertia $page) => $page->where("current", WebsiteTabsEnum::EXTERNAL_LINKS->value)->etc()
            )
            ->has(WebsiteTabsEnum::EXTERNAL_LINKS->value)
            ->has('breadcrumbs', 2);
    });
})->depends('launch fulfilment website from command');

test('UI index webpages in fulfilment website', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.webpages.index', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Webpages')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('data.data', 7);
    });
})->depends('launch fulfilment website from command');

test('UI index webpages search with a comma searches what was typed', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.webpages.index', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            'filter' => ['global' => 'home, about'],
        ])
    );
    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Web/Webpages'));
})->depends('launch fulfilment website from command');

test('table global search callbacks get what was typed, not the query builder list or boolean', function (string|array $typed, string $expected) {
    $received = null;

    \App\Services\QueryBuilder::for(Webpage::class, Request::create('/', 'GET', ['filter' => ['global' => $typed]]))
        ->allowedFilters([\Spatie\QueryBuilder\AllowedFilter::callback('global', function ($query, string $value) use (&$received) {
            $received = $value;
        })]);

    expect($received)->toBe($expected);
})->with([
    'comma'  => ['home, about', 'home, about'],
    'list'   => [['home', 'about'], 'home,about'],
    'true'   => ['true', 'true'],
    'false'  => ['false', 'false'],
    'string' => ['about', 'about'],
]);

test('UI show fulfilment website workshop', function (Website $website) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.fulfilments.show.web.websites.workshop', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Workshop/WebsiteWorkshop')
            ->where('title', "Website's workshop")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Workshop")->etc()
            )
            ->has('breadcrumbs', 2)
            ->has('tabs');
    });
})->depends('launch fulfilment website from command');

test('UI show fulfilment website workshop (header)', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.websites.workshop.header', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Workshop/Header/HeaderWorkshop')
            ->where('title', "Website Header's Workshop")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Header's Workshop")->etc()
            )
            ->has('breadcrumbs', 0)
            ->has('uploadImageRoute')
            ->has('autosaveRoute')
            ->has('route_list')
            ->has('data')
            ->has('web_block_types');
    });
})->depends('launch fulfilment website from command');

test('UI show fulfilment website workshop (footer)', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.websites.workshop.footer', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($website) {
        $page
            ->component('Org/Web/Workshop/Footer/FooterWorkshop')
            ->where('title', "footer")
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $website->code)->etc()
            )
            ->has('breadcrumbs', 0)
            ->has('uploadImageRoute')
            ->has('autosaveRoute')
            ->has('data')
            ->has('webBlockTypes');
    });
})->depends('launch fulfilment website from command');

test('UI website workshop menu', function (Website $website) {
    $response = get(
        route('grp.org.shops.show.web.websites.workshop.menu', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Workshop/Menu/MenuWorkshop')
            ->where('title', "Website Menu's Workshop")
            ->has('breadcrumbs')
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Menu's Workshop")->etc()
            )
            ->has('autosaveRoute')
            ->has('data')
            ->has('webBlockTypes')
            ->has('uploadImageRoute');
    });
})->depends('launch fulfilment website from command');

test('UI edit fulfilment website', function (Website $website, Banner $banner) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.fulfilments.show.web.websites.edit', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            $banner->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('navigation')
            ->has('breadcrumbs', 2)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'Settings')->etc()
            )
            ->has('formData');
    });

    $logoField = collect($response->viewData('page')['props']['formData']['blueprint'])->firstWhere('fields.image')['fields']['image'];

    expect($logoField['label'])->toBe('Login page logo')
        ->and($logoField['link']['route']['name'])->toBe('grp.org.fulfilments.show.web.websites.workshop.header')
        ->and(route($logoField['link']['route']['name'], $logoField['link']['route']['parameters']))->toEndWith("/web/$website->slug/workshop/header");
})->depends('launch fulfilment website from command', 'UI store fulfilment banner');

test('UI store fulfilment banner', function (Website $website) {
    $banner = StoreBanner::make()->action($website, [
        'name' => 'fulfilmentBanner',
        'type' => BannerTypeEnum::LANDSCAPE,
        'ratio' => '16/9',
    ]);
    $banner->refresh();

    expect($banner)->toBeInstanceOf(Banner::class)
        ->and($banner->name)->toBe('fulfilmentBanner');

    return $banner;
})->depends('launch fulfilment website from command');

test('UI create banner', function (Website $website) {
    get(route('grp.org.shops.show.web.banners.create', [$this->organisation->slug, $this->shop->slug, $website->slug]))->assertNotFound();

    $response = get(
        route('grp.org.shops.show.web.banners.create', [
            $this->organisation->slug,
            $website->shop->slug,
            $website->slug,
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->where('title', 'New banner')
            ->has('breadcrumbs', 4)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", 'Banner')->etc()
            )
            ->has('formData');
    });
})->depends('launch fulfilment website from command');

test('UI index fulfilment banners', function (Website $website) {
    $response = get(
        route('grp.org.fulfilments.show.web.banners.index', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Banners/Banners')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "banners")->etc()
            )
            ->has('data');
    });
})->depends('launch fulfilment website from command');

test('UI show fulfilment banner', function (Website $website, Banner $banner) {
    $response = get(
        route('grp.org.fulfilments.show.web.banners.show', [
            $this->organisation->slug,
            $this->fulfilment,
            $website->slug,
            $banner->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($banner) {
        $page
            ->component('Org/Web/Banners/Banner')
            ->has('title')
            ->has('navigation')
            ->has('breadcrumbs', 1)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $banner->name)->etc()
            )
            ->has('tabs');
    });
})->depends('launch fulfilment website from command', 'UI store fulfilment banner');

test('UI edit fulfilment banner', function (Website $website, Banner $banner) {
    $this->withoutExceptionHandling();
    $oldState = $banner->state;
    if ($banner->state != BannerStateEnum::LIVE) {
        $banner->update(['state' => BannerStateEnum::LIVE->value]);
    }

    $response = get(
        route('grp.org.fulfilments.show.web.banners.edit', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            $banner->slug,
            'section' => 'properties'
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($banner) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 1)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $banner->name)->etc()
            )
            ->has('formData');
    });

    $banner->update(['state' => $oldState]);
})->depends('launch fulfilment website from command', 'UI store fulfilment banner');

test('UI show fulfilment banner workshop', function (Website $website, Banner $banner) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.fulfilments.show.web.banners.workshop', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $website->slug,
            $banner->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Web/Banners/BannerWorkshop')
            ->has('title')
            ->has('navigation')
            ->has('breadcrumbs', 1)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", "Banner's workshop")->etc()
            )
            ->has('publishRoute')
            ->has('imagesUploadRoute')
            ->has('galleryRoute')
            ->has('banner');
    });
})->depends('launch fulfilment website from command', 'UI store fulfilment banner');

test('UI delete banner in shop', function (Website $website) {
    $this->withoutExceptionHandling();
    $banner = StoreBanner::make()->action($website, [
        'name' => 'delete shop banner',
        'type' => BannerTypeEnum::LANDSCAPE,
        'ratio' => '16/9',
    ]);

    $response = delete(
        route('grp.models.shop.website.banner.delete', [
            $this->shop->id,
            $website->id,
            $banner->id,
        ])
    );
    $response->assertRedirect(
        route('grp.org.shops.show.web.banners.index', [
            'organisation' => $this->organisation->slug,
            'shop'         => $this->shop->slug,
            'website'      => $website->slug,
            'banner'       => $banner->slug
        ])
    );
})->depends('create b2b website');

test('UI show webpage in shop website', function (Website $website, Webpage $webpage) {
    $this->withoutExceptionHandling();

    $originalState = $webpage->state;
    $webpage->update(['state' => WebpageStateEnum::LIVE]);

    $response = get(
        route('grp.org.shops.show.web.webpages.show', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug,
            $webpage->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($webpage) {
        $page
            ->component('Org/Web/Webpage')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $webpage->code)->etc()
            )
            ->has('tabs')
            ->has('seo');
    });

    expect($response->original->getData()['page']['deferredProps'] ?? [])->toHaveKey('real_user_speed');

    $webpage->update(['state' => $originalState]);
})->depends('create b2b website', 'create webpage');

test('a webpage set offline shows when it closed and where visitors are redirected', function (Website $website) {
    $closingWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $targetWebpage  = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $closingWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $targetWebpage->update(['state' => WebpageStateEnum::LIVE]);

    $closingWebpage = UpdateWebpage::make()->action($closingWebpage, [
        'state_data' => [
            'state'               => WebpageStateEnum::CLOSED->value,
            'redirect_webpage_id' => $targetWebpage->id,
        ],
    ]);

    expect($closingWebpage->state)->toBe(WebpageStateEnum::CLOSED)
        ->and($closingWebpage->closed_at)->not->toBeNull();

    get(
        route('grp.org.shops.show.web.webpages.show', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug,
            $closingWebpage->slug
        ])
    )->assertInertia(fn (AssertableInertia $page) => $page
        ->where('closed.closed_at', fn ($closedAt) => $closedAt !== null)
        ->where('redirected_to.code', $targetWebpage->code)
        ->etc());
})->depends('create b2b website');

test('a closed webpage set live again stops redirecting', function (Website $website) {
    $reopenedWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $targetWebpage   = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $reopenedWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $targetWebpage->update(['state' => WebpageStateEnum::LIVE]);

    UpdateWebpage::make()->action($reopenedWebpage, [
        'state_data' => [
            'state'               => WebpageStateEnum::CLOSED->value,
            'redirect_webpage_id' => $targetWebpage->id,
        ],
    ]);
    expect(Redirect::where('from_webpage_id', $reopenedWebpage->id)->exists())->toBeTrue();

    $reopenedWebpage = UpdateWebpage::make()->action($reopenedWebpage->refresh(), [
        'state_data' => ['state' => WebpageStateEnum::LIVE->value],
    ]);

    expect($reopenedWebpage->state)->toBe(WebpageStateEnum::LIVE)
        ->and($reopenedWebpage->redirect_webpage_id)->toBeNull()
        ->and(Redirect::where('from_webpage_id', $reopenedWebpage->id)->exists())->toBeFalse();
})->depends('create b2b website');

test('a webpage whose address already has a redirect can still be set offline, and the redirect follows, HELP-5119', function (Website $website) {
    $closingWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $oldTarget      = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $newTarget      = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $oldTarget->update(['state' => WebpageStateEnum::LIVE]);
    $newTarget->update(['state' => WebpageStateEnum::LIVE]);

    $redirectOnTheAddress = StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/'.$closingWebpage->url, 'to_url' => $oldTarget->id]);
    $closingWebpage->update(['state' => WebpageStateEnum::LIVE]);
    expect($redirectOnTheAddress->from_webpage_id)->toBeNull();

    $closingWebpage = UpdateWebpage::make()->action($closingWebpage, [
        'state_data' => [
            'state'               => WebpageStateEnum::CLOSED->value,
            'redirect_webpage_id' => $newTarget->id,
        ],
    ]);

    $redirectsOnTheAddress = Redirect::where('website_id', $website->id)->where('from_path', $closingWebpage->url)->get();

    expect($closingWebpage->state)->toBe(WebpageStateEnum::CLOSED)
        ->and($redirectsOnTheAddress)->toHaveCount(1)
        ->and($redirectsOnTheAddress->first()->id)->toBe($redirectOnTheAddress->id)
        ->and($redirectsOnTheAddress->first()->to_webpage_id)->toBe($newTarget->id)
        ->and($redirectsOnTheAddress->first()->from_webpage_id)->toBe($closingWebpage->id);
})->depends('create b2b website');

test('a live webpage renamed onto an address that redirects takes the address, and the redirect it would hide is removed, HELP-5119', function (Website $website) {
    $renamedWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $target         = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $renamedWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $target->update(['state' => WebpageStateEnum::LIVE]);

    $takenPath = 'taken-'.Str::lower(Str::random(6));
    $oldPath   = $renamedWebpage->url;
    StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/'.$takenPath, 'to_url' => $target->id]);

    $renamedWebpage->update(['url' => $takenPath]);
    ProcessUpdateWebpageUrl::run($renamedWebpage, $oldPath);

    expect(Redirect::where('website_id', $website->id)->where('from_path', $takenPath)->exists())->toBeFalse()
        ->and(Redirect::where('website_id', $website->id)->where('from_path', $oldPath)->value('to_webpage_id'))->toBe($renamedWebpage->id);
})->depends('create b2b website');

test('a webpage that is not live offers no page speed report', function (Website $website, Webpage $webpage) {
    $this->withoutExceptionHandling();

    $originalState = $webpage->state;
    $webpage->update(['state' => WebpageStateEnum::IN_PROCESS]);

    $response = get(
        route('grp.org.shops.show.web.webpages.show', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug,
            $webpage->slug
        ])
    );

    $response->assertInertia(fn (AssertableInertia $page) => $page->where('real_user_speed', null)->etc());

    expect($response->original->getData()['page']['deferredProps'] ?? [])->not->toHaveKey('real_user_speed');

    $webpage->update(['state' => $originalState]);
})->depends('create b2b website', 'create webpage');

test('the seo block of a webpage reads back the head the public site renders', function (Webpage $webpage) {
    $asItWas = $webpage->only(['title', 'description', 'index_page', 'follow_link', 'seo_data', 'settings']);

    $webpage->update([
        'title'       => 'Blue widgets',
        'description' => 'The best blue widgets',
        'index_page'  => false,
        'follow_link' => true,
        'seo_data'    => [
            'image_alt'       => 'A blue widget',
            'structured_data' => ['@type' => 'Product'],
        ],
        'settings'    => ['webpage' => ['title_prefix' => 'Shop', 'title_suffix' => '| Aiku']],
    ]);

    $seo = GetWebpageSeo::run($webpage->refresh());

    expect($seo['title'])->toBe('Shop Blue widgets | Aiku')
        ->and($seo['page_title'])->toBe('Blue widgets')
        ->and($seo['description'])->toBe('The best blue widgets')
        ->and($seo['robots'])->toBe('noindex, follow')
        ->and($seo['share_image']['url'])->toBeNull()
        ->and($seo['share_image']['alt'])->toBe('A blue widget')
        ->and($seo['structured_data'])->toBe(['@type' => 'Product'])
        ->and($seo['structured_data_types'])->toBe(['Product'])
        ->and($seo['canonical_url'])->toBe($webpage->canonical_url);

    $webpage->update(['title' => 'shop Blue widgets | aiku']);

    expect(GetWebpageSeo::run($webpage->refresh())['title'])->toBe('shop Blue widgets | aiku');

    $webpage->update(['title' => 'Blue widgets', 'seo_data' => ['use_title_prefix_suffix' => false]]);

    expect(GetWebpageSeo::run($webpage->refresh())['title'])->toBe('Blue widgets');

    $webpage->update($asItWas);
})->depends('create webpage');

test('UI show webpage workshop in shop website', function (Website $website, Webpage $webpage) {
    $this->withoutExceptionHandling();

    $response = get(
        route('grp.org.shops.show.web.webpages.workshop', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug,
            $webpage->slug
        ])
    );
    $response->assertInertia(function (AssertableInertia $page) use ($webpage) {
        $page
            ->component('Org/Web/WebpageWorkshop')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                "pageHead",
                fn (AssertableInertia $page) => $page->where("title", $webpage->code)->etc()
            )
            ->has('webpage')
            ->where('webBlockTypes.data', fn ($webBlockTypes) => collect($webBlockTypes)->contains('code', 'appointment-1'));
    });
})->depends('create b2b website', 'create webpage');

test('a new web block type is available to every shop by default', function () {
    $webBlockType = new WebBlockType();

    expect($webBlockType->shop_availability)->toBe([]);
});

test('UI get section route show shop website', function (Website $website) {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.show.web.websites.show', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug,
        'website'      => $website->slug
    ]);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::SHOP_WEBSITE->value)
        ->and($sectionScope->model_slug)->toBe($this->shop->slug);
})->depends('create b2b website');

test('UI store announcement', function (Website $website) {
    $announcement = StoreAnnouncement::make()->action($website, [
        'name' => 'test announcement',
    ]);

    $website->refresh();

    expect($announcement)->toBeInstanceOf(Announcement::class)
        ->and($announcement->name)->toBe('test announcement')
        ->and($website->webStats->number_announcements)->toBe($website->announcements()->count());

    return $announcement;
})->depends('create b2b website');

test('UI blueprint returns 404 for a non catalogue webpage', function (Website $website, Webpage $webpage) {
    $website->refresh();

    $response = get(
        route('grp.org.shops.show.web.webpages.show.blueprint.show', [
            $this->organisation->slug,
            $this->shop->slug,
            $website->slug,
            $webpage->slug,
        ])
    );

    $response->assertNotFound();
})->depends('create b2b website', 'create webpage');

test('UI smoke shop web GET routes', function (Website $website, Webpage $webpage, Redirect $redirect, \App\Models\Web\Announcement $announcement) {
    $website->refresh();
    $webpage->refresh();

    $org   = $this->organisation->slug;
    $shop  = $this->shop->slug;
    $w     = $website->slug;

    $base        = [$org, $shop, $w];
    $withWebpage = [$org, $shop, $w, $webpage->slug];
    $customer    = createCustomer($this->shop);

    $routes = [
        'grp.org.shops.show.web.websites.index'              => [$org, $shop],
        'grp.org.shops.show.web.websites.create'             => [$org, $shop],
        'grp.org.shops.show.web.websites.show'               => $base,
        'grp.org.shops.show.web.websites.edit'               => $base,
        'grp.org.shops.show.web.websites.workshop'           => $base,
        'grp.org.shops.show.web.websites.workshop.header'    => $base,
        'grp.org.shops.show.web.websites.workshop.footer'    => $base,
        'grp.org.shops.show.web.websites.workshop.menu'      => $base,
        'grp.org.shops.show.web.websites.workshop.sidebar'   => $base,
        'grp.org.shops.show.web.websites.workshop.preview'   => $base,
        'grp.org.shops.show.web.websites.restricted_country' => $base,
        'grp.org.shops.show.web.analytics.dashboard'         => $base,
        'grp.org.shops.show.web.analytics.visitors.index'    => $base,
        'grp.org.shops.show.web.analytics.live_users'        => $base,
        'grp.org.shops.show.web.analytics.web_user_requests.index' => $base,
        'grp.org.shops.show.web.analytics.search'            => $base,
        'grp.org.shops.show.web.analytics.search.query'      => array_merge($base, ['q' => 'tea']),
        'grp.org.shops.show.web.analytics.search.opportunities' => $base,
        'grp.org.shops.show.web.analytics.search.boost_candidates' => array_merge($base, ['q' => 'tea']),
        'grp.org.shops.show.web.analytics.search.page'       => array_merge($base, ['url' => 'https://example.com/p/tea']),
        'grp.org.shops.show.web.analytics.search.customer'   => [$org, $shop, $w, $customer->slug],
        'grp.org.shops.show.web.announcements.index'         => $base,
        'grp.org.shops.show.web.announcements.create'        => $base,
        'grp.org.shops.show.web.announcements.show'          => [$org, $shop, $w, $announcement->ulid],
        'grp.org.shops.show.web.announcements.edit'          => [$org, $shop, $w, $announcement->ulid],
        'grp.org.shops.show.web.announcements.workshop'      => [$org, $shop, $w, $announcement->ulid],
        'grp.org.shops.show.web.banners.index'               => $base,
        'grp.org.shops.show.web.blogs.index'                 => $base,
        'grp.org.shops.show.web.blogs.create'                => $base,
        'grp.org.shops.show.web.crawls.index'                => $base,
        'grp.org.shops.show.web.redirect.index'              => $base,
        'grp.org.shops.show.web.redirect.export'             => $base,
        'grp.org.shops.show.web.redirect.show'               => [$org, $shop, $w, $redirect->id],
        'grp.org.shops.show.web.redirect.edit'               => [$org, $shop, $w, $redirect->id],
        'grp.org.shops.show.web.webpages.index'              => $base,
        'grp.org.shops.show.web.webpages.create'             => $base,
        'grp.org.shops.show.web.webpages.export'             => $base,
        'grp.org.shops.show.web.webpages.tree'               => $base,
        'grp.org.shops.show.web.webpages.show'               => $withWebpage,
        'grp.org.shops.show.web.webpages.edit'               => $withWebpage,
        'grp.org.shops.show.web.webpages.workshop'           => $withWebpage,
        'grp.org.shops.show.web.webpages.preview'            => $withWebpage,
        'grp.org.shops.show.web.webpages.redirect.create'    => $withWebpage,
        'grp.org.shops.show.web.webpages.show.webpages.index' => $withWebpage,
        // Excluded: webpages.show.blueprint.show only renders for ProductCategory-backed webpages
        // (it now 404s for the plain content webpage used here).
    ];

    $failures = [];
    foreach ($routes as $name => $params) {
        $status = get(route($name, $params))->status();
        if ($status >= 400) {
            $failures[] = "$name => $status";
        }
    }

    expect($failures)->toBe([]);

    get(route('grp.org.shops.show.web.redirect.edit', [$org, $shop, $w, $redirect->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('EditModel'));
})->depends('launch website', 'create webpage', 'store redirect', 'UI store announcement');

test('UI smoke fulfilment web GET routes', function (Website $website) {
    $website->refresh();
    $webpage = $website->webpages()->first();

    $org = $this->organisation->slug;
    $ful = $this->fulfilment->slug;
    $w   = $website->slug;

    $base        = [$org, $ful, $w];
    $withWebpage = [$org, $ful, $w, $webpage->slug];

    $routes = [
        'grp.org.fulfilments.show.web.websites.index'             => [$org, $ful],
        'grp.org.fulfilments.show.web.websites.create'            => [$org, $ful],
        'grp.org.fulfilments.show.web.websites.show'              => $base,
        'grp.org.fulfilments.show.web.websites.edit'             => $base,
        'grp.org.fulfilments.show.web.websites.workshop'         => $base,
        'grp.org.fulfilments.show.web.websites.workshop.header'  => $base,
        'grp.org.fulfilments.show.web.websites.workshop.footer'  => $base,
        'grp.org.fulfilments.show.web.websites.workshop.menu'    => $base,
        'grp.org.fulfilments.show.web.websites.workshop.sidebar' => $base,
        'grp.org.fulfilments.show.web.websites.workshop.preview' => $base,
        'grp.org.fulfilments.show.web.websites.restricted_country' => $base,
        'grp.org.fulfilments.show.web.analytics.dashboard'       => $base,
        'grp.org.fulfilments.show.web.analytics.visitors.index'  => $base,
        'grp.org.fulfilments.show.web.analytics.live_users'      => $base,
        'grp.org.fulfilments.show.web.analytics.web_user_requests.index' => $base,
        'grp.org.fulfilments.show.web.banners.index'             => $base,
        'grp.org.fulfilments.show.web.crawls.index'              => $base,
        'grp.org.fulfilments.show.web.redirect.index'            => $base,
        'grp.org.fulfilments.show.web.redirect.export'           => $base,
        'grp.org.fulfilments.show.web.webpages.index'            => $base,
        'grp.org.fulfilments.show.web.webpages.create'           => $base,
        'grp.org.fulfilments.show.web.webpages.export'           => $base,
        'grp.org.fulfilments.show.web.webpages.tree'             => $base,
        'grp.org.fulfilments.show.web.webpages.show'             => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.edit'             => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.workshop'         => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.preview'          => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.redirect.create'  => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.show.webpages.index' => $withWebpage,
        'grp.org.fulfilments.show.web.webpages.index.type.content'   => $base,
        'grp.org.fulfilments.show.web.webpages.index.type.info'      => $base,
        'grp.org.fulfilments.show.web.webpages.index.type.operations' => $base,
    ];

    $failures = [];
    foreach ($routes as $name => $params) {
        $status = get(route($name, $params))->status();
        if ($status >= 400) {
            $failures[] = "$name => $status";
        }
    }

    expect($failures)->toBe([]);
})->depends('launch fulfilment website from command');

test('update announcement', function (Website $website) {
    $announcement = StoreAnnouncement::make()->action($website, ['name' => 'to update']);

    UpdateAnnouncement::make()->handle($announcement, ['name' => 'updated name']);
    $announcement->refresh();

    expect($announcement->name)->toBe('updated name')
        ->and($announcement->is_dirty)->toBeTrue();

    UpdateAnnouncement::make()->handle($announcement, ['settings' => ['position' => 'bottom-bar']]);
    get(route('grp.org.shops.show.web.announcements.show', [$this->organisation->slug, $website->shop->slug, $website->slug, $announcement->ulid, 'tab' => 'history']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('history.data.0.new_values', fn ($values) => collect($values)->get('settings.position') === 'bottom-bar')->etc());
})->depends('create b2b website');

test('delete announcement', function (Website $website) {
    $announcement = StoreAnnouncement::make()->action($website, ['name' => 'to delete']);

    DeleteAnnouncement::make()->handle($announcement);

    expect(Announcement::find($announcement->id))->toBeNull();
})->depends('create b2b website');

test('create catalogue webpages', function (Website $website) {
    createProduct($this->shop);

    $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();
    $family     = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::FAMILY)->first();
    $product    = $this->shop->products()->first();

    $subDepartment = StoreProductCategory::make()->action($department, array_merge(
        ProductCategory::factory()->definition(),
        ['type' => ProductCategoryTypeEnum::SUB_DEPARTMENT->value]
    ));

    $departmentWebpage    = StoreProductCategoryWebpage::make()->action($department);
    $familyWebpage        = StoreProductCategoryWebpage::make()->action($family);
    $subDepartmentWebpage = StoreProductCategoryWebpage::make()->action($subDepartment);
    $productWebpage       = StoreProductWebpage::make()->action($product);

    $blogWebpage = StoreWebpage::make()->action($website, array_merge(
        Webpage::factory()->definition(),
        ['type' => WebpageTypeEnum::BLOG->value, 'sub_type' => WebpageSubTypeEnum::BLOG->value]
    ));

    expect($departmentWebpage)->toBeInstanceOf(Webpage::class)
        ->and($familyWebpage)->toBeInstanceOf(Webpage::class)
        ->and($subDepartmentWebpage)->toBeInstanceOf(Webpage::class)
        ->and($blogWebpage->type)->toBe(WebpageTypeEnum::BLOG)
        ->and($productWebpage->model_type)->toBe('Product');

    return compact('department', 'family', 'subDepartment', 'product', 'departmentWebpage', 'familyWebpage', 'subDepartmentWebpage', 'productWebpage', 'blogWebpage');
})->depends('launch website');

test('publishing the family description template puts only the description live, a family page draft stays unpublished, INI-642', function (Website $website, array $catalogueWebpages) {
    $template = [
        'family-2'                   => ['fieldValue' => ['marker' => 'INI-642 description']],
        'family-2-extra-description' => ['fieldValue' => ['marker' => 'INI-642 extra']],
    ];
    $descriptionTypes = array_keys($template);

    $webpage = $catalogueWebpages['familyWebpage']->refresh();
    UpdateDescriptionBlockToWebsiteAndChild::run($website, $template, 'family_description');
    $webpage = PublishWebpage::make()->action($webpage->refresh(), ['comment' => 'live']);

    $textBlockType = $webpage->group->webBlockTypes()->where('code', 'text')->first();
    $draftBlock    = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $textBlockType->id, 'position' => 0]);
    expect($webpage->refresh()->is_dirty)->toBeTrue();
    $liveOtherBlocks = collect($webpage->liveSnapshot->layout['web_blocks'])->whereNotIn('type', $descriptionTypes)->values();
    $liveTypes       = collect($webpage->liveSnapshot->layout['web_blocks'])->pluck('type')->all();

    UpdateDescriptionBlockToWebsiteAndChild::run($website, $template, 'family_description');

    $webpage->refresh();
    $liveBlocks  = collect($webpage->liveSnapshot->layout['web_blocks']);
    $draftBlocks = collect($webpage->unpublishedSnapshot->layout['web_blocks']);

    expect($webpage->is_dirty)->toBeTrue()
        ->and($liveBlocks->pluck('type')->all())->toBe($liveTypes)
        ->and($liveBlocks->where('type', 'family-2')->pluck('web_block.layout.data.fieldValue.marker')->all())->toBe(['INI-642 description'])
        ->and($liveBlocks->where('type', 'family-2-extra-description')->pluck('web_block.layout.data.fieldValue.marker')->all())->toBe(['INI-642 extra'])
        ->and($liveBlocks->whereNotIn('type', $descriptionTypes)->values()->all())->toEqual($liveOtherBlocks->all())
        ->and($liveBlocks->pluck('id'))->not->toContain($draftBlock->id)
        ->and($draftBlocks->pluck('id'))->toContain($draftBlock->id)
        ->and($webpage->published_layout)->toEqual($webpage->liveSnapshot->layout);

    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'draft reviewed']);
    $renamedLayout = $webpage->unpublishedSnapshot->layout;
    data_set($renamedLayout, 'web_blocks.0.name', 'Renamed block type');
    $webpage->unpublishedSnapshot->update(['layout' => $renamedLayout]);
    $webpage->update(['is_dirty' => true, 'published_checksum' => null]);

    UpdateDescriptionBlockToWebsiteAndChild::run($website, $template, 'family_description');

    $webpage->refresh();
    expect($webpage->is_dirty)->toBeFalse()
        ->and($webpage->published_checksum)->toBe($webpage->unpublishedSnapshot->checksum)
        ->and($webpage->liveSnapshot->layout)->toEqual($webpage->unpublishedSnapshot->layout);
})->depends('launch website', 'create catalogue webpages');

test('a blog offers a page speed report only once it is live', function (Website $website, array $catalogueWebpages) {
    $this->withoutExceptionHandling();

    /** @var Webpage $blogWebpage */
    $blogWebpage   = $catalogueWebpages['blogWebpage'];
    $originalState = $blogWebpage->state;
    $showBlog      = fn () => get(route('grp.org.shops.show.web.blogs.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
        $blogWebpage->slug
    ]));

    $blogWebpage->update(['state' => WebpageStateEnum::IN_PROCESS]);
    $notLiveResponse = $showBlog();
    $notLiveResponse->assertInertia(fn (AssertableInertia $page) => $page->where('real_user_speed', null)->etc());
    expect($notLiveResponse->original->getData()['page']['deferredProps'] ?? [])->not->toHaveKey('real_user_speed');

    $blogWebpage->update(['state' => WebpageStateEnum::LIVE]);
    expect($showBlog()->original->getData()['page']['deferredProps'] ?? [])->toHaveKey('real_user_speed');

    $blogWebpage->update(['state' => $originalState]);
})->depends('launch website', 'create catalogue webpages');

test('update website search boosts', function (Website $website) {
    $website->refresh();
    createProduct($this->shop);
    $product = $this->shop->products()->first();

    $routeParams = [$this->organisation->slug, $this->shop->slug, $website->slug];

    $response = post(route('grp.org.shops.show.web.analytics.search.boosts.update', $routeParams), [
        'boosts' => [['type' => 'product', 'id' => $product->id]],
    ]);
    $response->assertSuccessful();

    expect(data_get($website->refresh()->settings, 'search_boosts'))
        ->toEqual([['type' => 'product', 'id' => $product->id]]);

    $tooMany = array_fill(0, 4, ['type' => 'product', 'id' => $product->id]);
    post(route('grp.org.shops.show.web.analytics.search.boosts.update', $routeParams), ['boosts' => $tooMany])
        ->assertSessionHasErrors('boosts');

    $product->updateQuietly(['available_quantity' => 5]);
    expect(UpdateWebsiteSearchBoosts::activeBoostIds($website->refresh()))
        ->toEqual(['product' => [$product->id]]);

    $product->updateQuietly(['available_quantity' => 0]);
    expect(UpdateWebsiteSearchBoosts::activeBoostIds($website))->toBe([]);

    post(route('grp.org.shops.show.web.analytics.search.boosts.update', $routeParams), [
        'boosts' => [['type' => 'product', 'id' => $product->id + 999999]],
    ])->assertSuccessful();

    expect(data_get($website->refresh()->settings, 'search_boosts'))->toBe([]);
})->depends('launch website');

test('manage search synonyms', function (Website $website) {
    $website->refresh();
    $routeParams = [$this->organisation->slug, $this->shop->slug, $website->slug];

    $set = 'catalogue-'.$this->shop->language->code;

    Http::fake([
        "*/synonym_sets/$set/items/*" => Http::response(['id' => 'aromcandles']),
        "*/synonym_sets/$set/items"   => Http::response([
            ['id' => 'aromcandles', 'synonyms' => ['aromcandles', 'aroma candles'], 'root' => ''],
        ]),
        "*/synonym_sets/$set"         => Http::response(['name' => $set]),
    ]);

    post(route('grp.org.shops.show.web.analytics.search.synonyms.store', $routeParams), [
        'words' => ['Aromcandles', 'aroma candles', 'aromcandles '],
    ])->assertSuccessful();

    Http::assertSent(fn ($request) => str_contains($request->url(), "/synonym_sets/$set/items/aromcandles")
        && $request['synonyms'] === ['aromcandles', 'aroma candles']);

    get(route('grp.org.shops.show.web.analytics.search.synonyms.index', $routeParams))
        ->assertSuccessful()
        ->assertExactJson([['id' => 'aromcandles', 'synonyms' => ['aromcandles', 'aroma candles']]]);

    delete(route('grp.org.shops.show.web.analytics.search.synonyms.delete', array_merge($routeParams, ['aromcandles'])))
        ->assertSuccessful();

    post(route('grp.org.shops.show.web.analytics.search.synonyms.store', $routeParams), ['words' => ['only-one']])
        ->assertSessionHasErrors('words');
})->depends('launch website');

test('import search synonyms command', function () {
    Http::fake(['*/synonym_sets/*' => Http::response(['id' => 'laboradite'])]);

    $file = tempnam(sys_get_temp_dir(), 'synonyms').'.json';
    file_put_contents($file, json_encode([
        ['language' => 'en', 'words' => ['laboradite', 'labradorite']],
        ['language' => 'en', 'words' => ['only-one']],
    ]));

    $this->artisan('search:import-synonyms', ['file' => $file])
        ->expectsOutputToContain('Imported 1 synonyms, 1 failed/skipped')
        ->assertExitCode(1);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/synonym_sets/catalogue-en/items/laboradite')
        && $request['synonyms'] === ['laboradite', 'labradorite']);

    unlink($file);
});

test('propose and decide search synonym suggestions', function (Website $website) {
    $website->refresh();
    $lang = $this->shop->language->code;
    $set  = 'catalogue-'.$lang;

    \App\Models\Helpers\WebsiteSearchLog::create([
        'ulid'          => (string)\Illuminate\Support\Str::ulid(),
        'group_id'      => $this->shop->group_id,
        'organisation_id' => $this->organisation->id,
        'shop_id'       => $this->shop->id,
        'website_id'    => $website->id,
        'scope'         => 'catalogue',
        'query'         => 'aromcandles',
        'results_count' => 0,
    ]);

    $suggestionId = $lang.'-aromcandles';

    Http::fake([
        'api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => '[{"q":"aromcandles","action":"synonym","words":["aromcandles","aroma candles"]}]']]],
        ]),
        "*/collections/synonym_suggestions/documents/search*" => Http::response(['hits' => []]),
        "*/collections/synonym_suggestions/documents?action=upsert" => Http::response(['id' => $suggestionId]),
        "*/collections/synonym_suggestions/documents/$suggestionId" => Http::response([
            'id' => $suggestionId, 'language' => $lang, 'query' => 'aromcandles',
            'words' => ['aromcandles', 'aroma candles'], 'sessions' => 1, 'status' => 'pending',
        ]),
        "*/collections/synonym_suggestions" => Http::response(['name' => 'synonym_suggestions']),
        "*/collections/products/documents/search*" => Http::response(['found' => 5]),
        "*/synonym_sets/$set/items/*" => Http::response(['id' => 'aromcandles']),
        "*/synonym_sets/$set*" => Http::response(['items' => []]),
    ]);

    $this->artisan('search:propose-synonyms')
        ->expectsOutputToContain('suggestions staged for approval')
        ->assertExitCode(0);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'documents?action=upsert')
        && $request['query'] === 'aromcandles' && $request['status'] === 'pending');

    $routeParams = [$this->organisation->slug, $this->shop->slug, $website->slug];

    post(route('grp.org.shops.show.web.analytics.search.synonym_suggestions.decide', array_merge($routeParams, [$suggestionId, 'approve'])))
        ->assertSuccessful()
        ->assertJson(['status' => 'approved']);

    Http::assertSent(fn ($request) => str_contains($request->url(), "/synonym_sets/$set/items/aromcandles")
        && $request['synonyms'] === ['aromcandles', 'aroma candles']);
})->depends('launch website');

test('UI smoke catalogue webpage routes', function (Website $website, array $cat) {
    $website->refresh();

    $org  = $this->organisation->slug;
    $shop = $this->shop->slug;
    $w    = $website->slug;

    $base    = [$org, $shop, $w];
    $dept    = [$org, $shop, $w, $cat['departmentWebpage']->slug];
    $fam     = [$org, $shop, $w, $cat['familyWebpage']->slug];
    $subDept = [$org, $shop, $w, $cat['subDepartmentWebpage']->slug];

    $routes = [
        'grp.org.shops.show.web.webpages.index.type.catalogue'                      => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.department'                 => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.department.families_overview' => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.family'                     => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.product'                    => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.sub_department'             => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.department.families'        => $dept,
        'grp.org.shops.show.web.webpages.index.sub_type.department.products'        => $dept,
        'grp.org.shops.show.web.webpages.index.sub_type.department.sub_departments' => $dept,
        'grp.org.shops.show.web.webpages.index.sub_type.family.products'            => $fam,
        'grp.org.shops.show.web.webpages.index.sub_type.sub_department.families'    => $subDept,
        'grp.org.shops.show.web.webpages.index.sub_type.sub_department.products'    => $subDept,
        'grp.org.shops.show.web.webpages.index.type.content'                        => $base,
        'grp.org.shops.show.web.webpages.index.sub_type.ads_testing'                => $base,
        'grp.org.shops.show.web.webpages.index.type.info'                           => $base,
        'grp.org.shops.show.web.webpages.index.type.operations'                     => $base,
        'grp.org.shops.show.web.webpages.index.redirect-options'                    => [$org, $shop, $w, $cat['departmentWebpage']->slug],
        'grp.org.shops.show.web.blogs.create'                                       => $base,
        'grp.org.shops.show.web.webpages.show.blueprint.show'                       => $dept,
        'grp.org.shops.show.web.blogs.show'                                         => [$org, $shop, $w, $cat['blogWebpage']->slug],
        'grp.org.shops.show.web.blogs.edit'                                         => [$org, $shop, $w, $cat['blogWebpage']->slug],
        'grp.org.shops.show.web.blogs.workshop'                                     => [$org, $shop, $w, $cat['blogWebpage']->slug],
    ];

    $failures = [];
    foreach ($routes as $name => $params) {
        $status = get(route($name, $params))->status();
        if ($status >= 400) {
            $failures[] = "$name => $status";
        }
    }

    foreach (['departmentWebpage', 'familyWebpage', 'subDepartmentWebpage', 'productWebpage'] as $key) {
        foreach (['grp.org.shops.show.web.webpages.show', 'grp.org.shops.show.web.webpages.workshop'] as $name) {
            $status = get(route($name, [$org, $shop, $w, $cat[$key]->slug]))->status();
            if ($status >= 400) {
                $failures[] = "$name ($key) => $status";
            }
        }
    }

    expect($failures)->toBe([]);
})->depends('launch website', 'create catalogue webpages');

test('UI show blog webpage sends the webpage lock and whether the user can edit, which shows the break cache button', function (Website $website, array $cat) {
    $website->refresh();

    get(route('grp.org.shops.show.web.blogs.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
        $cat['blogWebpage']->slug,
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Web/Webpage')
        ->has('lock.editors')
        ->where('lock.is_locked', false)
        ->where('can_edit', true));
})->depends('launch website', 'create catalogue webpages');

test('UI smoke iris storefront routes', function (Website $website, array $cat) {
    $website->refresh();
    DetectWebsiteFromDomain::mock()->shouldReceive('parseDomain')->andReturn($website->domain);

    $host = 'http://'.$website->domain;

    $routes = [
        '/',
        '/catalogue',
        '/catalogue/department/'.$cat['department']->slug,
        '/catalogue/family/'.$cat['family']->slug,
        '/catalogue/sub-department/'.$cat['subDepartment']->slug,
        '/catalogue/products/'.$cat['product']->slug,
        '/blog',
        '/robots.txt',
        '/llms.txt',
        '/search',
        '/warming_base.txt',
        '/warming_families.txt',
        '/warming_products.txt',
    ];

    $failures = [];
    foreach ($routes as $path) {
        $status = get($host.$path)->getStatusCode();
        if ($status >= 400) {
            $failures[] = "$path => $status";
        }
    }

    expect($failures)->toBe([]);
})->depends('launch website', 'create catalogue webpages');

test('update webpage', function (Website $website) {
    $webpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    $updated = UpdateWebpage::make()->action($webpage, ['seo_data' => ['description' => 'updated seo']]);

    expect($updated)->toBeInstanceOf(Webpage::class)
        ->and($updated->id)->toBe($webpage->id);
})->depends('launch website');

test('delete webpage that is not yet live', function (Website $website) {
    $webpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    expect($webpage->state)->toBe(WebpageStateEnum::IN_PROCESS);

    $deleted = DeleteWebpage::make()->action($webpage, false, ['redirects' => null]);

    expect($deleted->trashed())->toBeTrue()
        ->and(Webpage::find($webpage->id))->toBeNull()
        ->and(Redirect::where('website_id', $website->id)->where('from_path', $webpage->url)->exists())->toBeFalse();
})->depends('launch website');

test('url of a deleted webpage can be reused', function (Website $website) {
    $webpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $url     = $webpage->url;
    $code    = $webpage->code;

    DeleteWebpage::make()->action($webpage, false, ['redirects' => null]);

    $reused = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['url' => $url, 'code' => $code]
    ));

    expect($reused->id)->not->toBe($webpage->id)
        ->and($reused->url)->toBe($url)
        ->and($reused->code)->toBe($code);

    $reusedUnderWebsite = StoreWebpage::make()->action($website, array_merge(
        Webpage::factory()->definition(),
        ['url' => $url.'-2', 'code' => $code.'-2']
    ));
    DeleteWebpage::make()->action($reusedUnderWebsite, false, ['redirects' => null]);

    expect(StoreWebpage::make()->action($website, array_merge(
        Webpage::factory()->definition(),
        ['url' => $url.'-2', 'code' => $code.'-2']
    ))->url)->toBe($url.'-2');
})->depends('launch website');

test('deleting or reopening a webpage leaves the redirects of other websites with the same path alone', function () {
    [$website, $otherWebsite] = collect(range(1, 2))->map(function () {
        $shop = StoreShop::make()->action($this->organisation, array_merge(Shop::factory()->definition(), ['type' => ShopTypeEnum::B2B->value]));

        return LaunchWebsite::make()->action(StoreWebsite::make()->action($shop, Website::factory()->definition()));
    })->all();

    $livePage = function (Website $website, string $url): Webpage {
        $webpage = StoreWebpage::make()->action($website, array_merge(Webpage::factory()->definition(), ['url' => $url, 'code' => $url]));

        return PublishWebpage::make()->action($webpage, ['comment' => 'live']);
    };

    $deletedPath  = 'new-arrivals-'.Str::lower(Str::random(6));
    $reopenedPath = 'sale-'.Str::lower(Str::random(6));
    $target       = $livePage($website, 'target-'.Str::lower(Str::random(6)));
    $otherTarget  = $livePage($otherWebsite, 'target-'.Str::lower(Str::random(6)));

    $otherDeletedRedirect  = StoreRedirectFromWebsite::make()->action($otherWebsite, ['from_url' => 'https://'.$otherWebsite->domain.'/'.$deletedPath, 'to_url' => $otherTarget->id]);
    $otherReopenedRedirect = StoreRedirectFromWebsite::make()->action($otherWebsite, ['from_url' => 'https://'.$otherWebsite->domain.'/'.$reopenedPath, 'to_url' => $otherTarget->id]);

    DeleteWebpage::make()->action($livePage($website, $deletedPath), false, ['redirects' => $target->id]);

    $reopenedPage = $livePage($website, $reopenedPath);
    UpdateWebpage::make()->action($reopenedPage, ['state_data' => ['state' => WebpageStateEnum::CLOSED->value, 'redirect_webpage_id' => $target->id]]);
    ReopenWebpage::run($reopenedPage->refresh());

    expect(Redirect::where('website_id', $website->id)->where('from_path', $deletedPath)->value('to_webpage_id'))->toBe($target->id)
        ->and(Redirect::where('website_id', $website->id)->where('from_path', $reopenedPath)->exists())->toBeFalse()
        ->and(Redirect::find($otherDeletedRedirect->id)?->to_webpage_id)->toBe($otherTarget->id)
        ->and(Redirect::find($otherReopenedRedirect->id)?->to_webpage_id)->toBe($otherTarget->id);
});

test('deleting a webpage with a redirect points the redirects that led to it at the new target', function (Website $website) {
    $livePage = function (string $url) use ($website): Webpage {
        $webpage = StoreWebpage::make()->action($website, array_merge(Webpage::factory()->definition(), ['url' => $url, 'code' => $url]));

        return PublishWebpage::make()->action($webpage, ['comment' => 'live']);
    };

    $deletedPage   = $livePage('old-family-'.Str::lower(Str::random(6)));
    $target        = $livePage('new-family-'.Str::lower(Str::random(6)));
    $olderRedirect = StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/older-family-'.Str::lower(Str::random(6)), 'to_url' => $deletedPage->id]);

    DeleteWebpage::make()->action($deletedPage, false, ['redirects' => $target->id]);

    expect(Redirect::find($olderRedirect->id)?->to_webpage_id)->toBe($target->id)
        ->and(Redirect::where('website_id', $website->id)->where('from_path', $deletedPage->url)->value('to_webpage_id'))->toBe($target->id);
})->depends('launch website');

test('webpage title can skip the title prefix and suffix', function (Website $website) {
    $webpage = StoreWebpage::make()->action($website->storefront, array_merge(Webpage::factory()->definition(), ['title' => 'Bath bombs']));
    $webpage = UpdateWebpage::make()->action($webpage, [
        'webpage_title_prefix' => 'Wholesale',
        'webpage_title_suffix' => '| AW',
    ]);

    expect(Arr::get($webpage->seo_data, 'use_title_prefix_suffix', true))->toBeTrue()
        ->and(ShowIrisWebpage::make()->getWebpageData($webpage->id, [], false)['webpage_data']['title'])->toBe('Wholesale Bath bombs | AW');

    $webpage = UpdateWebpage::make()->action($webpage, ['use_title_prefix_suffix' => false]);

    expect(Arr::get($webpage->seo_data, 'use_title_prefix_suffix'))->toBeFalse()
        ->and(ShowIrisWebpage::make()->getWebpageData($webpage->id, [], false)['webpage_data']['title'])->toBe('Bath bombs');

    UpdateWebsite::make()->action($website, ['webpage_title_suffix' => '| Website']);
    $webpage = UpdateWebpage::make()->action($webpage, ['use_title_prefix_suffix' => true, 'webpage_title_suffix' => null]);

    expect(ShowIrisWebpage::make()->getWebpageData($webpage->id, [], false)['webpage_data']['title'])->toBe('Wholesale Bath bombs | Website');

    UpdateWebsite::make()->action($website, ['webpage_title_suffix' => null]);
})->depends('launch website');

test('store redirect from webpage', function (Webpage $webpage) {
    $path = 'legacy-'.uniqid();
    $redirect = StoreRedirectFromWebpage::make()->action($webpage, [
        'type'      => RedirectTypeEnum::PERMANENT->value,
        'from_path' => $path,
        'from_url'  => 'https://'.$webpage->website->domain.'/'.$path,
    ]);

    expect($redirect)->toBeInstanceOf(Redirect::class)
        ->and($redirect->to_webpage_id)->toBe($webpage->id)
        ->and($redirect->type)->toBe(RedirectTypeEnum::PERMANENT);
})->depends('create webpage');

test('repair redirect www leaves the v2 redirects of a website still migrating', function (Webpage $webpage) {
    $website = $webpage->website;
    $shop    = $website->shop;
    $wasAiku = $shop->is_aiku;
    $shop->update(['is_aiku' => true]);

    $path     = 'v2-legacy-'.uniqid();
    $redirect = StoreRedirectFromWebpage::make()->action($webpage, [
        'type'      => RedirectTypeEnum::PERMANENT->value,
        'from_path' => $path,
        'from_url'  => 'https://www.'.$website->domain.'/'.$path,
    ]);
    $v2Url = 'https://v2.'.$website->domain.'/'.$path;
    DB::table('redirects')->where('id', $redirect->id)->update(['from_url' => $v2Url]);

    $website->update(['is_migrating' => true]);
    RepairRedirectMissingWorldWideWeb::run(null, false);
    $fromUrlWhileMigrating = $redirect->fresh()->from_url;

    $website->update(['is_migrating' => false]);
    RepairRedirectMissingWorldWideWeb::run(null, false);
    $fromUrlAfterMigration = $redirect->fresh()->from_url;

    $shop->update(['is_aiku' => $wasAiku]);

    expect($fromUrlWhileMigrating)->toBe($v2Url)
        ->and($fromUrlAfterMigration)->toBe('https://www.'.$website->domain.'/'.$path);
})->depends('create webpage');

test('autosave website marginals', function (Website $website) {
    request()->setUserResolver(fn () => $this->user);
    $publisher = ['publisher_id' => $this->user->id, 'publisher_type' => $this->user->getMorphClass()];

    $marginals = [
        'header', 'footer', 'menu', 'sidebar', 'department', 'sub_department',
        'family', 'families_overview', 'families_description', 'departments_description',
        'product', 'products', 'collection',
    ];

    foreach ($marginals as $marginal) {
        AutosaveWebsiteMarginal::make()->action($website, $marginal, array_merge(['layout' => ['blocks' => []]], $publisher));
    }

    $website->refresh();

    expect($website->unpublishedHeaderSnapshot->layout)->toHaveKey('header')
        ->and($website->unpublishedFooterSnapshot->layout)->toHaveKey('footer');
})->depends('launch website');

test('publish website marginal header', function (Website $website) {
    request()->setUserResolver(fn () => $this->user);
    AutosaveWebsiteMarginal::make()->action($website, 'header', ['layout' => ['blocks' => []]]);

    PublishWebsiteMarginal::make()->action($website, 'header', ['layout' => ['blocks' => []]]);

    $website->refresh();

    expect($website->liveHeaderSnapshot)->not->toBeNull();
})->depends('launch website');

test('repair website v2 links points v2 links of our websites at www in marginals, pages and web blocks', function (Website $website) {
    request()->setUserResolver(fn () => $this->user);
    $domain   = $website->domain;
    $v2Link   = "https://v2.$domain/shipping";
    $wwwLink  = "https://www.$domain/shipping";
    $richText = "<p>See <a href=\"$v2Link\">shipping</a>, <a href=\"https://v2.not-our-site.test/page\">elsewhere</a> and https://v2.$domain.not-our-site.test/x</p>";

    $menuLayout = ['status' => 'active', 'data' => ['fieldValue' => ['navigation' => [
        ['label' => 'Shipping', 'link' => ['type' => 'internal', 'href' => $v2Link, 'canonical_url' => "https://V2.$domain/shipping"]],
    ]]]];
    AutosaveWebsiteMarginal::make()->action($website, 'menu', ['layout' => $menuLayout]);
    PublishWebsiteMarginal::make()->action($website, 'menu', ['layout' => $menuLayout]);
    PublishWebsiteMarginal::make()->action($website, 'footer', ['layout' => ['data' => ['fieldValue' => ['text' => $richText]]]]);

    $webpage          = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $webBlockType     = $webpage->group->webBlockTypes()->where('code', 'text')->first();
    $modelHasWebBlock = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id, 'position' => 0]);
    $webBlockLayout   = ['data' => ['fieldValue' => ['value' => $richText]]];
    DB::table('web_blocks')->where('id', $modelHasWebBlock->web_block_id)->update(['layout' => json_encode($webBlockLayout)]);
    $webpage->updateQuietly(['published_layout' => ['web_blocks' => [['web_block' => ['layout' => $webBlockLayout]]]]]);
    $webpage->unpublishedSnapshot->update(['layout' => ['web_blocks' => [['web_block' => ['layout' => $webBlockLayout]]]]]);

    $preview = RepairWebsiteV2Links::run($website->fresh());

    expect($preview['website layout'])->toBe(1)
        ->and($preview['website snapshots'])->toBe(3)
        ->and($preview['webpages'])->toBe(1)
        ->and($preview['webpage snapshots'])->toBe(1)
        ->and($preview['web blocks'])->toBe(1)
        ->and(json_encode($webpage->fresh()->published_layout, JSON_UNESCAPED_SLASHES))->toContain($v2Link);

    $backupDir = storage_path('framework/testing/repair-website-v2-links-'.uniqid());
    RepairWebsiteV2Links::run($website->fresh(), true, $backupDir);
    $website->refresh();
    $webpage->refresh();

    $copies = [
        $website->published_layout,
        $website->liveMenuSnapshot->layout,
        $website->unpublishedMenuSnapshot->layout,
        $website->liveFooterSnapshot->layout,
        $webpage->published_layout,
        $webpage->unpublishedSnapshot->layout,
        json_decode(DB::table('web_blocks')->where('id', $modelHasWebBlock->web_block_id)->value('layout'), true),
    ];
    foreach ($copies as $copy) {
        $encoded = json_encode($copy, JSON_UNESCAPED_SLASHES);
        expect(stripos($encoded, "v2.$domain/"))->toBeFalse()
            ->and($encoded)->toContain($wwwLink);
    }

    expect(json_encode($webpage->published_layout, JSON_UNESCAPED_SLASHES))
        ->toContain('https://v2.not-our-site.test/page')
        ->toContain("https://v2.$domain.not-our-site.test/x")
        ->and(File::exists("$backupDir/$website->slug.json"))->toBeTrue()
        ->and(array_sum(RepairWebsiteV2Links::run($website)))->toBe(0);

    File::deleteDirectory($backupDir);
})->depends('launch website');

test('repair website v2 links command skips websites still migrating', function (Website $website) {
    $v2Link = "https://v2.$website->domain/aromatherapy";
    $website->update([
        'published_layout->footer' => ['data' => ['fieldValue' => ['text' => "<a href=\"$v2Link\">Aromatherapy</a>"]]],
        'is_migrating'             => true,
    ]);

    $this->artisan('repair:website-v2-links', ['website' => $website->slug, '--apply' => true])
        ->expectsOutputToContain('still migrating')
        ->assertExitCode(0);
    $website->update(['is_migrating' => false]);

    expect(json_encode($website->fresh()->published_layout, JSON_UNESCAPED_SLASHES))->toContain($v2Link);
})->depends('launch website');

test('save website sitemap', function (Website $website) {
    $count = SaveWebsiteSitemap::run($website);

    expect($count)->toBeInt()->toBeGreaterThanOrEqual(0);
})->depends('launch website');

test('save website sitemap leaves out ads testing pages', function (Website $website) {
    $adsTestingWebpage = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]
    ));
    $contentWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    foreach ([$adsTestingWebpage, $contentWebpage] as $webpage) {
        $webpage->update(['state' => WebpageStateEnum::LIVE]);
    }

    SaveWebsiteSitemap::run($website);

    $sitemap = Storage::disk('local')->get("sitemaps/contents_$website->id.xml");

    expect($sitemap)->toContain($contentWebpage->canonical_url)
        ->not->toContain($adsTestingWebpage->canonical_url);
})->depends('launch website');

test('robots txt is generated on demand with absolute sitemap urls', function (Website $website) {
    Storage::disk('local')->put("robots/robots_$website->id.txt", "'Disallow: /stale',");

    SaveWebsiteRobotsTxt::run($website);

    $robotsTxt = ShowIrisRobotsTxt::make()->getRobotText($website);

    expect($robotsTxt)->not->toContain('stale');

    expect($robotsTxt)
        ->toContain('User-agent: *')
        ->toContain('Disallow: /app/interest/favourites')
        ->toContain("://www.$website->domain/sitemap.xml")
        ->toContain("://www.$website->domain/sitemaps/products.xml")
        ->not->toContain('Sitemap: /');

    expect($robotsTxt)
        ->toContain("User-agent: Amazonbot\nDisallow: /*?variant")
        ->toContain("Disallow: /email-protection\nDisallow: /i/\n")
        ->toContain("User-agent: SiteAuditBot\n")
        ->toContain("User-agent: SplitSignalBot\nDisallow: /\n");
})->depends('launch website');

test('llms txt core is generated and an upload is only appended', function (Website $website) {
    $website->update(['settings' => array_merge($website->settings ?? [], ['webpage' => ['show_price' => false]])]);

    $core = App\Actions\Web\Website\LlmsTxt\GetLlmsTxt::run($website->refresh());

    expect($core)
        ->toContain('# '.$website->name)
        ->toContain('register first at https://www.'.$website->domain.'/app/register')
        ->toContain('There is no public ordering API')
        ->not->toContain('## Additional information');

    App\Models\Web\WebsiteLlmsTxt::create([
        'group_id'        => $website->group_id,
        'organisation_id' => $website->organisation_id,
        'website_id'      => $website->id,
        'path'            => '',
        'file_size'       => 10,
        'content'         => 'THIS IS A TEST UPLOAD',
        'is_active'       => true,
        'use_fallback'    => false,
        'uploaded_at'     => now(),
    ]);

    $withUpload = App\Actions\Web\Website\LlmsTxt\GetLlmsTxt::run($website);

    expect($withUpload)
        ->toStartWith('# '.$website->name)
        ->toContain('register first at')
        ->toContain("## Additional information\n\nTHIS IS A TEST UPLOAD");

    $website->update(['settings' => array_merge($website->settings, ['webpage' => ['show_price' => true]])]);

    expect(App\Actions\Web\Website\LlmsTxt\GetLlmsTxt::run($website->refresh()))->toContain('Prices are public.');
})->depends('launch website');

test('llms txt reads the organisation fallback fresh even from a cached website', function (Website $website) {
    $website->loadMissing(['organisation', 'group']);
    $organisation     = $website->organisation;
    $originalSettings = $organisation->settings;
    App\Models\Web\WebsiteLlmsTxt::where('website_id', $website->id)->update(['is_active' => false]);

    $organisation->newQuery()->whereKey($organisation->id)->update(['settings' => json_encode(array_merge($originalSettings ?? [], ['llms_txt' => ['content' => 'ORGANISATION FALLBACK EDITED']]))]);

    $content = App\Actions\Web\Website\LlmsTxt\GetLlmsTxt::run($website);

    $organisation->newQuery()->whereKey($organisation->id)->update(['settings' => json_encode($originalSettings ?? [])]);
    App\Models\Web\WebsiteLlmsTxt::where('website_id', $website->id)->update(['is_active' => true]);

    expect($content)->toContain("## Additional information\n\nORGANISATION FALLBACK EDITED");
})->depends('launch website');

test('update webpage canonical url', function (Webpage $webpage) {
    $canonicalUrl = UpdateWebpageCanonicalUrl::run($webpage);

    expect($canonicalUrl)->toBeString();
})->depends('create webpage');

test('update webpage canonical url bans stale varnish objects', function (Webpage $webpage) {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();

    $webpage->update(['canonical_url' => 'https://v2.stale-domain.test/old-path']);

    $canonicalUrl = UpdateWebpageCanonicalUrl::run($webpage, false);

    expect($canonicalUrl)->not->toBe('https://v2.stale-domain.test/old-path');

    Http::assertSent(fn ($request) => $request->hasHeader('x-ban-webpage', (string)$webpage->id));
    Http::assertSent(
        fn ($request) => $request->hasHeader('x-ban-host', 'v2.stale-domain.test')
            && $request->hasHeader('x-ban-url', '/old-path')
    );
    Http::assertSent(fn ($request) => $request->hasHeader('x-ban-host', parse_url($canonicalUrl, PHP_URL_HOST)));
})->depends('create webpage');

test('varnish bans book one cloudflare page purge per website every 10 minutes', function (Website $website) {
    $website = Website::find($website->id);
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();
    Queue::fake();
    Cache::forget('cloudflare-page-purge:'.$website->id);

    $website->cloudflare_zone_id = 'zone-test';
    $website->cloudflare_token   = encrypt('token-test');
    $storefront                  = $website->storefront->setRelation('website', $website);

    BanVarnishWebpage::run($storefront);
    BreakWebsiteVarnishCache::run($website);
    PurgeVarnishPath::run($website, '/old-path');

    PurgeCloudflareWebsitePages::assertPushed(
        1,
        fn ($action, array $params, JobDecorator $job) => $params[0]->is($website) && $job->delay === PurgeCloudflareWebsitePages::DEBOUNCE_SECONDS
    );

    $this->travel(PurgeCloudflareWebsitePages::DEBOUNCE_SECONDS + 1)->seconds();
    BanVarnishWebpage::run($storefront);

    PurgeCloudflareWebsitePages::assertPushed(2);
})->depends('launch website');

test('price, stock and offer changes ban varnish but leave the cloudflare copy, other page changes purge it', function (array $catalogue) {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();
    Queue::fake();

    $product         = $catalogue['product']->fresh();
    $originalProduct = $product->only(['status', 'state', 'is_for_sale', 'not_for_sale_since', 'name', 'price', 'rrp']);
    $originalWebpage = $catalogue['productWebpage']->fresh()->only(['state']);
    $product->updateQuietly(['status' => ProductStatusEnum::FOR_SALE]);

    $purgesEdge = function (array $change) use ($product): array {
        Queue::fake();
        UpdateProduct::make()->action($product, $change);

        return Queue::pushed(JobDecorator::class, fn (JobDecorator $job) => $job->getAction() instanceof BreakProductInWebpagesCache)
            ->map(fn (JobDecorator $job) => $job->getParameters()[1])->unique()->values()->all();
    };

    expect($purgesEdge(['price' => $product->price + 1]))->toBe([false])
        ->and($purgesEdge(['rrp' => ($product->rrp ?: 10) + 1]))->toBe([false])
        ->and($purgesEdge(['status' => ProductStatusEnum::OUT_OF_STOCK]))->toBe([false])
        ->and($purgesEdge(['name' => $product->name.' renamed']))->toBe([true])
        ->and($purgesEdge(['status' => ProductStatusEnum::DISCONTINUED]))->toBe([true]);

    $product->updateQuietly($originalProduct);
    $catalogue['productWebpage']->fresh()->updateQuietly($originalWebpage);

    $webpage = $catalogue['productWebpage']->fresh();
    $website = $webpage->website;
    Cache::forget('cloudflare-page-purge:'.$website->id);
    $website->cloudflare_zone_id = 'zone-test';
    $website->cloudflare_token   = encrypt('token-test');
    $webpage->setRelation('website', $website);

    BanVarnishWebpage::run($webpage, null, false);
    BreakWebpageCache::run($webpage, false, false);

    Http::assertSent(fn ($request) => $request->hasHeader('x-ban-webpage', $webpage->id));
    PurgeCloudflareWebsitePages::assertNotPushed();

    BanVarnishWebpage::run($webpage);

    PurgeCloudflareWebsitePages::assertPushed(1);
})->depends('create catalogue webpages');

test('cloudflare page purge clears the website cache tag and waits out rate limits', function (Website $website) {
    $website = Website::find($website->id);
    $website->cloudflare_zone_id = 'zone-test';
    $website->cloudflare_token   = encrypt('token-test');

    Http::fake([
        'api.cloudflare.com/*' => Http::sequence()
            ->push(['success' => true])
            ->push(['success' => false], 429, ['Retry-After' => '120'])
            ->push(['success' => false, 'errors' => [['code' => 10000]]], 403),
    ]);

    expect(PurgeCloudflareWebsitePages::run($website))->toBeNull();

    Http::assertSent(
        fn ($request) => $request->url() === 'https://api.cloudflare.com/client/v4/zones/zone-test/purge_cache'
            && $request['tags'] === ['aiku-website-'.$website->id]
            && $request->hasHeader('Authorization', 'Bearer token-test')
    );

    expect(PurgeCloudflareWebsitePages::run($website))->toBe(120)
        ->and(fn () => PurgeCloudflareWebsitePages::run($website))->toThrow(RuntimeException::class);
})->depends('launch website');

test('each cloudflare page purge is recorded with the bans that asked for it', function (Website $website) {
    $website = Website::find($website->id);
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true]), 'varnish.test*' => Http::response()]);
    Queue::fake();
    Cache::forget('cloudflare-page-purge:'.$website->id);
    Redis::del('cloudflare-page-purge-ban-sources:'.$website->id);

    $website->cloudflare_zone_id = 'zone-test';
    $website->cloudflare_token   = encrypt('token-test');
    $storefront                  = $website->storefront->setRelation('website', $website);

    BanVarnishWebpage::run($storefront);
    BanVarnishWebpage::run($storefront);
    PurgeVarnishPath::run($website, '/old-path');

    $lastId = DB::table('website_edge_purges')->max('id') ?? 0;
    PurgeCloudflareWebsitePages::run($website);

    $purge = DB::table('website_edge_purges')->where('id', '>', $lastId)->where('website_id', $website->id)->sole();
    expect($purge->trigger)->toBe('scheduled')
        ->and($purge->bans)->toBe(3)
        ->and(json_decode($purge->ban_sources, true))->toEqual(['BanVarnishWebpage' => 2, 'PurgeVarnishPath' => 1]);

    PurgeCloudflareWebsitePages::run($website, 'manual');
    $purge = DB::table('website_edge_purges')->where('website_id', $website->id)->orderByDesc('id')->first();
    expect($purge->trigger)->toBe('manual')->and($purge->bans)->toBe(0);
})->depends('launch website');

test('deploy purge of every website runs once and queues the rest when cloudflare rate limits', function (Website $website) {
    config()->set('iris.cache.varnish', true);
    Queue::fake();
    Cache::forget('cloudflare-page-purge:all');
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false], 429, ['Retry-After' => '90'])]);

    $original = Website::find($website->id)->only(['cloudflare_zone_id', 'cloudflare_token']);
    $website->update(['cloudflare_zone_id' => 'zone-test', 'cloudflare_token' => encrypt('token-test')]);

    $this->artisan('cloudflare:purge-host')->assertExitCode(0);
    $this->artisan('cloudflare:purge-host')->assertExitCode(0);

    $website->update($original);

    Http::assertSentCount(1);
    PurgeCloudflareWebsitePages::assertPushed(
        fn ($action, array $params, JobDecorator $job) => $params[0]->is($website) && $job->delay >= 90
    );
})->depends('launch website');

test('breaking a website cache by hand purges cloudflare at once, automatic bans stay debounced', function (Website $website) {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();
    Queue::fake();
    Cache::forget('cloudflare-page-purge:'.$website->id);

    $original = Website::find($website->id)->only(['cloudflare_zone_id', 'cloudflare_token']);
    $website->update(['cloudflare_zone_id' => 'zone-test', 'cloudflare_token' => encrypt('token-test')]);

    $this->artisan('varnish:website', ['slug' => $website->slug])->assertExitCode(0);

    $website->update($original);

    PurgeCloudflareWebsitePages::assertPushed(2);
    PurgeCloudflareWebsitePages::assertPushed(1, fn ($action, array $params, JobDecorator $job) => $job->delay === null);
    PurgeCloudflareWebsitePages::assertPushed(1, fn ($action, array $params, JobDecorator $job) => $job->delay === PurgeCloudflareWebsitePages::DEBOUNCE_SECONDS);
})->depends('launch website');

test('publishing a website menu purges cloudflare at once', function (Website $website) {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();
    Queue::fake();
    Cache::forget('cloudflare-page-purge:'.$website->id);

    $original = Website::find($website->id)->only(['cloudflare_zone_id', 'cloudflare_token']);
    $website->update(['cloudflare_zone_id' => 'zone-test', 'cloudflare_token' => encrypt('token-test')]);

    request()->setUserResolver(fn () => $this->user);
    PublishWebsiteMarginal::make()->action($website, 'menu', ['layout' => ['data' => ['fieldValue' => ['navigation' => []]]]]);

    $website->update($original);

    PurgeCloudflareWebsitePages::assertPushed(1, fn ($action, array $params, JobDecorator $job) => $params[0]->is($website) && $job->delay === null);
})->depends('launch website');

test('changing a redirect or setting a page offline or online by hand purges cloudflare seconds later, once for changes made together, HELP-5119', function (Website $website) {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://varnish.test']);
    Http::fake();

    $closingWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $targetWebpage  = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $otherTarget    = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $closingWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $targetWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $otherTarget->update(['state' => WebpageStateEnum::LIVE]);
    $handMadePath     = fn () => 'hand-made-'.Str::lower(Str::random(6));
    $deletedRedirect  = StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/'.$handMadePath(), 'to_url' => $targetWebpage->id]);
    $repointedRedirect = StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/'.$handMadePath(), 'to_url' => $targetWebpage->id]);

    Queue::fake();
    Cache::forget('cloudflare-page-purge:'.$website->id);
    Cache::forget('cloudflare-page-purge-soon:'.$website->id);

    $original = Website::find($website->id)->only(['cloudflare_zone_id', 'cloudflare_token']);
    $website->update(['cloudflare_zone_id' => 'zone-test', 'cloudflare_token' => encrypt('token-test')]);

    $assertPurgesBookedForSecondsLater = fn (int $purges) => PurgeCloudflareWebsitePages::assertPushed(
        $purges,
        fn ($action, array $params, JobDecorator $job) => $params[0]->is($website) && ($params[1] ?? null) === 'manual' && $job->delay === PurgeCloudflareWebsitePages::HAND_EDIT_SECONDS
    );
    $waitOutTheWindow = fn () => $this->travel(PurgeCloudflareWebsitePages::HAND_EDIT_SECONDS + 1)->seconds();

    patch(route('grp.models.webpage.update', ['webpage' => $closingWebpage->id]), [
        'state_data' => ['state' => WebpageStateEnum::CLOSED->value, 'redirect_webpage_id' => $targetWebpage->id],
    ])->assertSessionHasNoErrors();
    delete(route('grp.models.redirect.delete', ['redirect' => $deletedRedirect->id]))->assertSuccessful();
    $assertPurgesBookedForSecondsLater(1);

    $waitOutTheWindow();
    post(route('grp.models.website.redirect.store', ['website' => $website->id]), ['from_url' => $handMadePath(), 'to_url' => $targetWebpage->id])->assertSessionHasNoErrors();
    $assertPurgesBookedForSecondsLater(2);

    $waitOutTheWindow();
    post(route('grp.models.webpage.redirect.store', ['webpage' => $targetWebpage->id]), ['type' => RedirectTypeEnum::PERMANENT->value, 'from_url' => $handMadePath()])->assertSessionHasNoErrors();
    $assertPurgesBookedForSecondsLater(3);

    $waitOutTheWindow();
    patch(route('grp.models.redirect.update', ['redirect' => $repointedRedirect->id]), ['to_webpage_id' => $otherTarget->id])->assertSessionHasNoErrors();
    $assertPurgesBookedForSecondsLater(4);

    $waitOutTheWindow();
    patch(route('grp.models.webpage.update', ['webpage' => $closingWebpage->id]), [
        'state_data' => ['state' => WebpageStateEnum::LIVE->value],
    ])->assertSessionHasNoErrors();
    $assertPurgesBookedForSecondsLater(5);

    $website->update($original);

    expect($closingWebpage->refresh()->state)->toBe(WebpageStateEnum::LIVE)
        ->and(Redirect::find($deletedRedirect->id))->toBeNull()
        ->and($repointedRedirect->refresh()->to_webpage_id)->toBe($otherTarget->id);
})->depends('launch website');

test('cloudflare refusing a purge is recorded and the hourly monitor alerts once a site waits too long', function (Website $website) {
    $alerts = recordDeveloperAlerts();
    $original = Website::find($website->id)->only(['cloudflare_zone_id', 'cloudflare_token']);
    $website->update(['cloudflare_zone_id' => 'zone-test', 'cloudflare_token' => encrypt('token-test')]);
    Http::fake([
        'api.cloudflare.com/*' => Http::response(['success' => false], 429, ['Retry-After' => '90']),
    ]);

    expect(PurgeCloudflareWebsitePages::run($website))->toBe(90);
    $this->travel(MonitorCloudflarePurges::MAX_WAITING_MINUTES + 1)->minutes();

    $refusal = DB::table('website_edge_purges')->where('website_id', $website->id)->orderByDesc('id')->first();
    expect($refusal->trigger)->toBe(PurgeCloudflareWebsitePages::RATE_LIMITED);

    $result = MonitorCloudflarePurges::run();

    expect($result['waiting']->pluck('domain')->all())->toContain($website->domain);
    expect(implode("\n", $alerts->getArrayCopy()))->toContain($website->domain);

    DB::table('website_edge_purges')->insert(['website_id' => $website->id, 'trigger' => 'scheduled', 'created_at' => now()]);
    expect(MonitorCloudflarePurges::run()['waiting']->pluck('domain')->all())->not->toContain($website->domain);
    $this->travelBack();
    $website->update($original);
})->depends('launch website');

test('varnish restart bans every storefront on every varnish host and purges cloudflare at once', function () {
    config()->set('iris.cache.varnish', true);
    config()->set('iris.cache.varnish_hosts', ['http://boro.test:6081', 'http://litio.test:6081']);
    Http::fake();
    Queue::fake();

    $this->artisan('varnish:restart')->assertExitCode(0);

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->method() === 'BAN' && $request->url() === 'http://boro.test:6081' && $request->hasHeader('x-ban-all'));
    Http::assertSent(fn ($request) => $request->method() === 'BAN' && $request->url() === 'http://litio.test:6081' && $request->hasHeader('x-ban-all'));
    PurgeCloudflareWebsitePages::assertPushed(
        Website::where('status', true)->whereNotNull('cloudflare_zone_id')->whereNotNull('cloudflare_token')->count()
    );
});

test('iris webpage renders when canonical differs only by trailing slash', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);

    $website->storefront->update(['canonical_url' => 'https://'.$website->domain.'/']);

    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain));
    $request->merge(['website' => $website]);

    $result = ShowIrisWebpage::make()->handle(null, [], $request);

    expect($result)->toBeArray()
        ->and($result['status'])->toBe('ok');
})->depends('launch website');

test('iris webpage redirects to trimmed canonical url', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);

    $website->storefront->update(['canonical_url' => 'https://www.'.$website->domain.'/']);

    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain));
    $request->merge(['website' => $website]);

    $result = ShowIrisWebpage::make()->handle(null, [], $request);

    expect($result)->toBe('https://www.'.$website->domain)
        ->and($request->attributes->get('iris_redirect_webpage_id'))->toBe($website->storefront->id);
})->depends('launch website');

test('logged in visitor to an auth page is redirected without being cached', function (Website $website) {
    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain.'/login'));
    $request->merge(['website' => $website]);
    $request->headers->set('X-Logged-Status', 'In');

    $result = ShowIrisWebpage::make()->handle('login', [], $request);
    expect($result)->toBe('login');

    app()->instance('request', $request);
    $response = ShowIrisWebpage::make()->htmlResponse($result);

    expect($response->getStatusCode())->toBe(302)
        ->and($response->getTargetUrl())->toBe(rtrim($website->storefront->getCanonicalUrl(), '/').'/app/login')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Aiku-Cacheable-Redirect'))->toBe('0');
})->depends('launch website');

test('a page redirect keeps the language the visitor reads the website in', function (Website $website) {
    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain.'/old-path?locale=xx&page=2'));
    $request->merge(['website' => $website, 'locale' => $website->shop->language->code]);
    app()->instance('request', $request);
    \App\Helpers\WebsiteLanguage::set($website->shop, 'xx');

    $response = ShowIrisWebpage::make()->htmlResponse('https://'.$website->domain.'/new-path');

    expect($response->getStatusCode())->toBe(301)
        ->and($response->getTargetUrl())->toBe('https://'.$website->domain.'/new-path?page=2&locale=xx')
        ->and($response->headers->get('X-Aiku-Cacheable-Redirect'))->toBe('0');

    \App\Helpers\WebsiteLanguage::set($website->shop, $website->shop->language->code);
    $response = ShowIrisWebpage::make()->htmlResponse('https://'.$website->domain.'/new-path');

    expect($response->getTargetUrl())->toBe('https://'.$website->domain.'/new-path?page=2');
})->depends('launch website');

test('process website time series records', function (Website $website) {
    ProcessWebsiteTimeSeriesRecords::run(
        $website->id,
        TimeSeriesFrequencyEnum::DAILY,
        '2026-01-01',
        '2026-01-07'
    );

    expect($website->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::DAILY->value)->exists())->toBeTrue();
})->depends('launch website');

test('process webpage time series records', function (Webpage $webpage) {
    ProcessWebpageTimeSeriesRecords::run(
        $webpage->id,
        TimeSeriesFrequencyEnum::DAILY,
        '2026-01-01',
        '2026-01-07'
    );

    expect($webpage->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::DAILY->value)->exists())->toBeTrue();
})->depends('create webpage');

test('redo webpage time series with a window fills visitors only for webpages viewed in it', function (Website $website) {
    $viewedWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $idleWebpage   = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());

    $storeVisitor = fn () => DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => '2026-09-14 10:00:00',
        'last_seen_at'    => '2026-09-14 10:00:00',
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $storePageView = fn (int $visitorId, string $viewDate) => DB::table('website_page_views')->insert([
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $visitorId,
        'webpage_id'         => $viewedWebpage->id,
        'page_url'           => 'https://test/'.$viewedWebpage->url,
        'page_path'          => '/'.$viewedWebpage->url,
        'view_date'          => $viewDate,
        'duration_seconds'   => 10,
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    $returningVisitor = $storeVisitor();
    $storePageView($returningVisitor, '2026-09-14');
    $storePageView($returningVisitor, '2026-09-14');
    $storePageView($storeVisitor(), '2026-09-14');
    $storePageView($returningVisitor, '2026-09-15');

    $this->artisan('webpages:redo_time_series', ['--from' => '2026-09-14', '--to' => '2026-09-15'])->assertExitCode(0);

    $records = fn (TimeSeriesFrequencyEnum $frequency) => DB::table('webpage_time_series_records')
        ->where('webpage_time_series_id', $viewedWebpage->timeSeries()->where('frequency', $frequency->value)->value('id'))
        ->orderBy('from')
        ->get();

    expect($records(TimeSeriesFrequencyEnum::DAILY)->pluck('visitors', 'period')->all())->toBe(['2026-09-14' => 2, '2026-09-15' => 1])
        ->and($records(TimeSeriesFrequencyEnum::DAILY)->sum('page_views'))->toBe(4)
        ->and($records(TimeSeriesFrequencyEnum::WEEKLY)->sum('visitors'))->toBe(3)
        ->and($records(TimeSeriesFrequencyEnum::MONTHLY)->sum('page_views'))->toBe(4);

    Queue::fake();

    $this->artisan('webpages:redo_time_series', ['--from' => '2026-09-14', '--to' => '2026-09-15', '--async' => true])->assertExitCode(0);

    ProcessWebpageTimeSeriesRecords::assertPushedOn('sales_slave_historic', 1, fn ($action, $parameters) => $parameters[0] === $viewedWebpage->id && $parameters[1] === TimeSeriesFrequencyEnum::DAILY);
    ProcessWebpageTimeSeriesRecords::assertNotPushedWith(fn (int $webpageId) => $webpageId === $idleWebpage->id);
})->depends('launch website');

function cruxHistoryRecord(int $lcp): array
{
    return [
        'metrics'           => [
            'largest_contentful_paint'        => [
                'histogramTimeseries'   => [
                    ['start' => 0, 'end' => 2500, 'densities' => [0.8, 0.9]],
                    ['start' => 2500, 'end' => 4000, 'densities' => [0.15, 0.07]],
                    ['start' => 4000, 'densities' => [0.05, 0.03]],
                ],
                'percentilesTimeseries' => ['p75s' => [$lcp + 300, $lcp]],
            ],
            'interaction_to_next_paint'       => [
                'percentilesTimeseries' => ['p75s' => ['NaN', 103]],
            ],
            'cumulative_layout_shift'         => [
                'histogramTimeseries'   => [
                    ['start' => '0.00', 'end' => '0.10', 'densities' => ['NaN', 0.7]],
                    ['start' => '0.10', 'end' => '0.25', 'densities' => ['NaN', 0.2]],
                    ['start' => '0.25', 'densities' => ['NaN', 0.1]],
                ],
                'percentilesTimeseries' => ['p75s' => [null, '0.21']],
            ],
            'experimental_time_to_first_byte' => [
                'percentilesTimeseries' => ['p75s' => [300, 280]],
            ],
        ],
        'collectionPeriods' => [
            ['firstDate' => ['year' => 2026, 'month' => 8, 'day' => 16], 'lastDate' => ['year' => 2026, 'month' => 9, 'day' => 12]],
            ['firstDate' => ['year' => 2026, 'month' => 8, 'day' => 23], 'lastDate' => ['year' => 2026, 'month' => 9, 'day' => 19]],
        ],
    ];
}

test('real user speed from the chrome ux report is stored per page, and a page without data shows the whole website', function (Website $website) {
    config()->set('app.analytics.google.crux_api_key', 'test-key');

    $storefront          = $website->storefront;
    $storefrontCanonical = $storefront->canonical_url;
    $storefront->update(['canonical_url' => 'https://www.crux-example.com']);

    $visitedWebpage   = StoreWebpage::make()->action($storefront, Webpage::factory()->definition());
    $unvisitedWebpage = StoreWebpage::make()->action($storefront, Webpage::factory()->definition());
    $visitedWebpage->update(['canonical_url' => 'https://www.crux-example.com/visited']);
    $unvisitedWebpage->update(['canonical_url' => 'https://www.crux-example.com/unvisited']);

    foreach ([null, $visitedWebpage, $unvisitedWebpage] as $checked) {
        cache()->forget(FetchCruxHistory::checkedKey($website, $checked));
    }

    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        $query = $request->data();

        return match ($query['url'] ?? $query['origin']) {
            'https://www.crux-example.com/visited' => ($query['formFactor'] ?? null) === 'PHONE'
                ? Http::response(['error' => ['code' => 404]], 404)
                : Http::response(['record' => cruxHistoryRecord(1200)]),
            'https://www.crux-example.com' => Http::response(['record' => cruxHistoryRecord(2000)]),
            default => Http::response(['error' => ['code' => 404, 'message' => 'chrome ux report data not found']], 404),
        };
    });

    $pageReport = GetCruxReport::run($website, $visitedWebpage);

    $latest = CruxRecord::where('webpage_id', $visitedWebpage->id)->where('form_factor', 'desktop')->where('period_end', '2026-09-19')->first();
    $first  = CruxRecord::where('webpage_id', $visitedWebpage->id)->where('form_factor', 'desktop')->where('period_end', '2026-09-12')->first();

    expect($pageReport['scope'])->toBe('page')
        ->and(array_keys($pageReport['history']))->toEqualCanonicalizing(['all', 'desktop'])
        ->and($latest->lcp_p75)->toBe(1200)
        ->and($latest->inp_p75)->toBe(103)
        ->and($latest->cls_p75)->toBe(0.21)
        ->and($latest->ttfb_p75)->toBe(280)
        ->and($latest->fcp_p75)->toBeNull()
        ->and($latest->histograms)->toEqual(['lcp' => [0.9, 0.07, 0.03], 'cls' => [0.7, 0.2, 0.1]])
        ->and($first->inp_p75)->toBeNull()
        ->and($first->histograms)->toBe(['lcp' => [0.8, 0.15, 0.05]]);

    $unvisitedReport = GetCruxReport::run($website, $unvisitedWebpage);

    expect($unvisitedReport['scope'])->toBeNull()
        ->and($unvisitedReport['history'])->toBe([])
        ->and(CruxRecord::where('webpage_id', $unvisitedWebpage->id)->exists())->toBeFalse();

    expect(end(GetCruxReport::run($website)['history']['phone'])['lcp'])->toBe(2000);

    $callsBefore = count(Http::recorded());
    GetCruxReport::run($website, $visitedWebpage);
    GetCruxReport::run($website);

    expect(count(Http::recorded()))->toBe($callsBefore)
        ->and(GetCruxReport::run($website)['scope'])->toBe('website');

    cache()->forget(FetchCruxHistory::checkedKey($website, null));
    FetchCruxHistory::run($website);

    expect(CruxRecord::where('website_id', $website->id)->whereNull('webpage_id')->count())->toBe(6);

    $storefront->update(['canonical_url' => $storefrontCanonical]);
})->depends('launch website');

test('the weekly chrome ux report fetch queues every live website and the pages with enough views', function (Website $website) {
    Queue::fake();

    $busyWebpage  = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $quietWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $busyWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $quietWebpage->update(['state' => WebpageStateEnum::LIVE]);

    $visitorId = DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => now(),
        'last_seen_at'    => now(),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $pageViews = fn (Webpage $webpage, int $views) => DB::table('website_page_views')->insert(array_fill(0, $views, [
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $visitorId,
        'webpage_id'         => $webpage->id,
        'page_url'           => 'https://test/'.$webpage->url,
        'page_path'          => '/'.$webpage->url,
        'view_date'          => now()->toDateString(),
        'duration_seconds'   => 0,
        'created_at'         => now(),
        'updated_at'         => now(),
    ]));

    $pageViews($busyWebpage, FetchCruxRecords::MIN_PAGE_VIEWS);
    $pageViews($quietWebpage, FetchCruxRecords::MIN_PAGE_VIEWS - 1);

    FetchCruxRecords::run();

    $queued = collect(Queue::pushed(JobDecorator::class))
        ->filter(fn (JobDecorator $job) => $job->decorates(FetchCruxHistory::class))
        ->map(fn (JobDecorator $job) => [$job->getParameters()[0]->id, ($job->getParameters()[1] ?? null)?->id]);

    expect($queued)->toContain([$website->id, null])
        ->and($queued)->toContain([$website->id, $busyWebpage->id])
        ->and($queued)->not->toContain([$website->id, $quietWebpage->id]);
})->depends('launch website');

test('the cache warmer warms only the most visited pages that carry half the views', function (Website $website) {
    $visitorId = DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => now(),
        'last_seen_at'    => now(),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $pageWithViews = function (int $views) use ($website, $visitorId) {
        $webpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
        $webpage->update(['state' => WebpageStateEnum::LIVE, 'canonical_url' => 'https://warm.test/'.$webpage->id]);

        DB::table('website_page_views')->insert(array_fill(0, $views, [
            'group_id'           => $this->shop->group_id,
            'organisation_id'    => $this->shop->organisation_id,
            'shop_id'            => $this->shop->id,
            'website_id'         => $website->id,
            'website_visitor_id' => $visitorId,
            'webpage_id'         => $webpage->id,
            'page_url'           => 'https://test/'.$webpage->url,
            'page_path'          => '/'.$webpage->url,
            'view_date'          => now()->toDateString(),
            'duration_seconds'   => 0,
            'created_at'         => now(),
            'updated_at'         => now(),
        ]));

        return $webpage->canonical_url;
    };

    $busiest = $pageWithViews(2000);
    $second  = $pageWithViews(1500);
    $tail    = $pageWithViews(1000);

    $crawl = $website->crawls()->create([
        'depth'       => 0,
        'concurrency' => 1,
        'trigger'     => CrawlTriggerEnum::DEPLOYMENT,
        'type'        => CrawlTypeEnum::HTML,
    ]);

    $method = (new ReflectionClass(CrawlWebsite::class))->getMethod('getPrioritisedUrls');
    $urls   = $method->invoke(new CrawlWebsite(), $crawl);

    expect($urls)->toBe([$busiest, $second])
        ->and($urls)->not->toContain($tail);
})->depends('launch website');

test('our visitors web vitals are reported as the daily 75th percentile, weekly for a page with too few loads a day, never the whole website for a page', function (Website $website) {
    $measuredWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $quietWebpage    = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $sparseWebpage   = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $monday          = now()->utc()->startOfWeek();
    cache()->forget("web-vitals-report:$website->id");

    $sample = fn (?Webpage $webpage, string $device, int $lcp, int $daysAgo = 0) => [
        'website_id' => $website->id,
        'webpage_id' => $webpage?->id,
        'device'     => $device,
        'lcp'        => $lcp,
        'cls'        => 0.05,
        'created_at' => now()->subDays($daysAgo),
    ];

    DB::table('web_vital_samples')->insert([
        ...array_map(fn (int $lcp) => $sample($measuredWebpage, 'desktop', $lcp), [1000, 2000, 3000, 4000, 5000]),
        ...array_map(fn (int $lcp) => $sample($measuredWebpage, 'phone', $lcp), [6000, 7000]),
        ...array_map(fn (int $lcp) => $sample($quietWebpage, 'desktop', $lcp), [900, 900, 900, 900]),
        $sample($measuredWebpage, 'desktop', 1000, GetWebVitalsReport::DAYS + 2),
        ...array_map(fn (int $hours) => [...$sample($sparseWebpage, 'desktop', 800), 'created_at' => $monday->copy()->addHours($hours)], [1, 2, 3, 25, 26]),
    ]);

    $pageReport = GetWebVitalsReport::run($website, $measuredWebpage);
    $today      = now()->utc()->toDateString();

    expect($pageReport['scope'])->toBe('page')
        ->and($pageReport['history']['desktop'])->toHaveCount(1)
        ->and($pageReport['history']['desktop'][0])->toMatchArray(['period_end' => $today, 'samples' => 5, 'lcp' => 4000, 'cls' => 0.05, 'inp' => null])
        ->and($pageReport['history'])->not->toHaveKey('phone')
        ->and($pageReport['history']['all'][0]['samples'])->toBe(7);

    $quietReport = GetWebVitalsReport::run($website, $quietWebpage);

    expect($quietReport['scope'])->toBeNull()
        ->and($quietReport['history'])->toBe([]);

    $sparseReport = GetWebVitalsReport::run($website, $sparseWebpage);

    expect($sparseReport['scope'])->toBe('page')
        ->and($sparseReport['period'])->toBe('week')
        ->and($sparseReport['history']['desktop'][0])->toMatchArray(['period_start' => $monday->toDateString(), 'samples' => 5, 'lcp' => 800])
        ->and($pageReport['period'])->toBe('day')
        ->and(GetWebVitalsReport::run($website)['scope'])->toBe('website');
})->depends('launch website');

test('UI show ads testing webpage does not offer page speed', function (Website $website) {
    $adsTestingWebpage = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]
    ));
    $contentWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $contentWebpage->update(['state' => WebpageStateEnum::LIVE]);

    $showPage = fn (Webpage $webpage) => get(route('grp.org.shops.show.web.webpages.show', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
        $webpage->slug,
    ]))->assertOk()->original->getData()['page'];

    $adsTestingPage = $showPage($adsTestingWebpage);
    $contentPage    = $showPage($contentWebpage);

    // The showcase moves the detail up beside the preview when there is no page speed to show, and
    // shows how the visitors the advert is bought for behaved instead.
    expect($adsTestingPage['props']['real_user_speed'])->toBeNull()
        ->and($adsTestingPage['deferredProps'] ?? [])->not->toHaveKey('real_user_speed')
        ->and($adsTestingPage['deferredProps'] ?? [])->toHaveKey('engagement')
        ->and($adsTestingPage['props']['showcase']['is_hidden_from_search_engines'])->toBeTrue()
        ->and($contentPage['deferredProps'] ?? [])->toHaveKey('real_user_speed')
        ->and($contentPage['deferredProps'] ?? [])->not->toHaveKey('engagement')
        ->and($contentPage['props']['engagement'])->toBeNull()
        ->and($contentPage['props']['showcase']['is_hidden_from_search_engines'])->toBeFalse();
})->depends('launch website');

test('ads testing webpage metrics are read from the page views already recorded', function (Website $website) {
    $adsTestingWebpage = StoreWebpage::make()->action($website->storefront, array_merge(
        Webpage::factory()->definition(),
        ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]
    ));

    $storeVisitor = fn () => DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => now(),
        'last_seen_at'    => now(),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $storePageView = fn (int $visitorId, ?int $webpageId, string $path, int $duration = 0) => DB::table('website_page_views')->insert([
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $visitorId,
        'webpage_id'         => $webpageId,
        'page_url'           => 'https://test'.$path,
        'page_path'          => $path,
        'view_date'          => now()->toDateString(),
        'duration_seconds'   => $duration,
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    $adsTestingPath = '/'.$adsTestingWebpage->url;

    // A session that saw the advert page and nothing else: a bounce, and one the server cannot time.
    $storePageView($storeVisitor(), $adsTestingWebpage->id, $adsTestingPath);

    // A session that read the page for 40 seconds and went on somewhere else: not a bounce.
    $engagedVisitor = $storeVisitor();
    $storePageView($engagedVisitor, $adsTestingWebpage->id, $adsTestingPath, 40);
    $storePageView($engagedVisitor, null, '/elsewhere');

    DB::table('website_conversion_events')->insert([
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $engagedVisitor,
        'webpage_id'         => $adsTestingWebpage->id,
        'event_type'         => WebsiteConversionEventTypeEnum::ADD_TO_BASKET->value,
        'quantity'           => 1,
        'page_url'           => 'https://test'.$adsTestingPath,
        'page_path'          => $adsTestingPath,
        'event_date'         => now()->toDateString(),
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    DB::table('website_conversion_events')->insert([
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $engagedVisitor,
        'webpage_id'         => null,
        'landing_webpage_id' => $adsTestingWebpage->id,
        'event_type'         => WebsiteConversionEventTypeEnum::PURCHASE->value,
        'quantity'           => 1,
        'page_url'           => 'https://test/checkout',
        'page_path'          => '/checkout',
        'event_date'         => now()->toDateString(),
        'created_at'         => now(),
        'updated_at'         => now(),
    ]);

    $metrics = GetWebpageEngagementMetrics::run($adsTestingWebpage);

    expect($metrics['page_views'])->toBe(2)
        ->and($metrics['visitors'])->toBe(2)
        ->and($metrics['add_to_baskets'])->toBe(1)
        ->and($metrics['conversion_rate'])->toBe(50.0)
        ->and($metrics['bounces'])->toBe(1)
        ->and($metrics['bounce_rate'])->toBe(50.0)
        ->and($metrics['timed_page_views'])->toBe(1)
        ->and($metrics['avg_time_on_page'])->toBe(40)
        ->and($metrics['days'])->toBe(GetWebpageEngagementMetrics::DEFAULT_DAYS);

    // The chart is drawn from a row per day, including the days nothing happened on, and the last
    // one is today: a rate is left empty on a day with no views rather than drawn as nought.
    $today     = collect($metrics['history'])->last();
    $yesterday = collect($metrics['history'])->firstWhere('date', now()->subDay()->toDateString());

    expect($metrics['history'])->toHaveCount(GetWebpageEngagementMetrics::DEFAULT_DAYS)
        ->and($today['date'])->toBe(now()->toDateString())
        ->and($today['page_views'])->toBe(2)
        ->and($today['conversion_rate'])->toBe(50.0)
        ->and($today['bounce_rate'])->toBe(50.0)
        ->and($today['avg_time_on_page'])->toBe(40)
        ->and($yesterday['page_views'])->toBe(0)
        ->and($yesterday['conversion_rate'])->toBeNull()
        ->and($yesterday['avg_time_on_page'])->toBeNull();
})->depends('launch website');

test('SEO customer journey filters the tracked orders by source, visits, amount, landing page and search, page by page, HELP-4066', function (Website $website) {
    $shop  = $website->shop;
    $token = 'JRN'.strtoupper(Str::random(6));
    $from  = now()->subDays(30)->startOfDay();

    $baseline = GetWebsiteOrderJourneys::run($website, $from, now());

    $storeVisitor = fn (string $source, string $landingPage, Carbon $seenAt, ?int $webUserId = null) => DB::table('website_visitors')->insertGetId([
        'group_id'            => $shop->group_id,
        'organisation_id'     => $shop->organisation_id,
        'shop_id'             => $shop->id,
        'website_id'          => $website->id,
        'web_user_id'         => $webUserId,
        'session_id'          => 'sess-'.Str::random(10),
        'visitor_hash'        => Str::random(16),
        'device_type'         => 'desktop',
        'os'                  => 'linux',
        'browser'             => 'firefox',
        'user_agent'          => 'test-agent',
        'ip_hash'             => Str::random(16),
        'traffic_source_type' => $source,
        'landing_page'        => 'https://test'.$landingPage,
        'first_seen_at'       => $seenAt,
        'last_seen_at'        => $seenAt->copy()->addMinutes(10),
        'created_at'          => $seenAt,
        'updated_at'          => $seenAt,
    ]);

    $storePurchase = function (Customer $customer, string $reference, float $net, Carbon $submittedAt, int $visitorId) use ($shop, $website): int {
        $order = Order::factory()->create([
            'group_id'        => $shop->group_id,
            'organisation_id' => $shop->organisation_id,
            'shop_id'         => $shop->id,
            'customer_id'     => $customer->id,
            'reference'       => $reference,
            'slug'            => Str::slug($reference),
            'tax_category_id' => TaxCategory::first()->id,
            'currency_id'     => $shop->currency_id,
            'state'           => OrderStateEnum::SUBMITTED,
            'submitted_at'    => $submittedAt,
            'net_amount'      => $net,
        ]);

        return DB::table('website_conversion_events')->insertGetId([
            'group_id'           => $shop->group_id,
            'organisation_id'    => $shop->organisation_id,
            'shop_id'            => $shop->id,
            'website_id'         => $website->id,
            'website_visitor_id' => $visitorId,
            'order_id'           => $order->id,
            'event_type'         => WebsiteConversionEventTypeEnum::PURCHASE->value,
            'quantity'           => 1,
            'page_url'           => 'https://test/checkout',
            'page_path'          => '/checkout',
            'event_date'         => $submittedAt->toDateString(),
            'created_at'         => $submittedAt,
            'updated_at'         => $submittedAt,
        ]);
    };

    $singleVisitCustomer = createOwnCustomer($shop, 'journey-single-visit');
    $singleVisitPurchase = $storePurchase(
        $singleVisitCustomer,
        $token.'-A',
        30,
        now()->subDays(3),
        $storeVisitor('email', '/aromatherapy/oils', now()->subDays(3)->subMinutes(5))
    );

    $returningCustomer = createOwnCustomer($shop, 'journey-returning');
    $webUser           = StoreWebUser::make()->action($returningCustomer, [
        'username' => 'jrn-'.Str::random(8),
        'email'    => 'jrn-'.Str::random(8).'@testmail.com',
        'password' => 'test',
    ]);
    $storeVisitor('organic-google', '/candles', now()->subDays(6), $webUser->id);
    $storeVisitor('direct', '/', now()->subDays(4), $webUser->id);
    $returningPurchase = $storePurchase(
        $returningCustomer,
        $token.'-B',
        120,
        now()->subDays(2),
        $storeVisitor('direct', '/', now()->subDays(2)->subMinutes(5), $webUser->id)
    );

    $purchaseIds = fn (array $filters) => collect(GetWebsiteOrderJourneys::run($website, $from, now(), ['search' => $token, ...$filters])['orders'])->pluck('purchase_id')->all();

    $all = GetWebsiteOrderJourneys::run($website, $from, now(), ['search' => $token]);

    expect($all['total'])->toBe($baseline['total'] + 2)
        ->and($all['matching'])->toBe(2)
        ->and(collect($all['orders'])->pluck('purchase_id')->all())->toBe([$returningPurchase, $singleVisitPurchase])
        ->and(collect($all['orders'])->pluck('visits', 'purchase_id')->all())->toBe([$returningPurchase => 3, $singleVisitPurchase => 1])
        ->and(collect($all['source_options'])->pluck('label', 'value')->only(['email', 'organic-google'])->all())->toBe(['email' => 'Email', 'organic-google' => 'Organic Google'])
        ->and($purchaseIds(['sources' => 'email']))->toBe([$singleVisitPurchase])
        ->and($purchaseIds(['sources' => ['organic-google']]))->toBe([$returningPurchase])
        ->and($purchaseIds(['sources' => 'email,organic-google']))->toBe([$returningPurchase, $singleVisitPurchase])
        ->and($purchaseIds(['visits' => '1']))->toBe([$singleVisitPurchase])
        ->and($purchaseIds(['visits' => '2-3']))->toBe([$returningPurchase])
        ->and($purchaseIds(['visits' => '4+']))->toBe([])
        ->and($purchaseIds(['min' => '100']))->toBe([$returningPurchase])
        ->and($purchaseIds(['max' => '50']))->toBe([$singleVisitPurchase])
        ->and($purchaseIds(['min' => '20', 'max' => '200', 'sources' => 'direct']))->toBe([$returningPurchase])
        ->and($purchaseIds(['landing' => 'AROMATHERAPY']))->toBe([$singleVisitPurchase])
        ->and($purchaseIds(['landing' => 'candles']))->toBe([$returningPurchase])
        ->and($purchaseIds(['landing' => '100%']))->toBe([])
        ->and($purchaseIds(['visits' => 'every', 'min' => 'cheap']))->toBe([$returningPurchase, $singleVisitPurchase]);

    $beyondLastPage = GetWebsiteOrderJourneys::run($website, $from, now(), ['search' => $token], 5);
    expect($beyondLastPage['page'])->toBe(1)
        ->and($beyondLastPage['per_page'])->toBe(GetWebsiteOrderJourneys::ORDERS)
        ->and($beyondLastPage['currency_code'])->toBe($shop->currency->code)
        ->and(collect($beyondLastPage['orders'])->pluck('purchase_id')->all())->toBe([$returningPurchase, $singleVisitPurchase]);

    $returningCustomer->update(['name' => 'Returning '.$token]);
    $byCustomer = GetWebsiteOrderJourneys::run($website, $from, now(), ['search' => $returningCustomer->name]);
    expect(collect($byCustomer['orders'])->pluck('purchase_id')->all())->toContain($returningPurchase)
        ->not->toContain($singleVisitPurchase);

    // Traffic moved from the shop SEO dashboard to Website analytics (INI-717)
    get(route('grp.org.shops.show.seo.dashboard', [$shop->organisation->slug, $shop->slug, 'tab' => WebsiteTrafficTabsEnum::JOURNEY->value]))
        ->assertRedirect(route('grp.org.shops.show.web.analytics.traffic', [$shop->organisation->slug, $shop->slug, $website->slug, 'tab' => WebsiteTrafficTabsEnum::JOURNEY->value]));

    $parameters = [$shop->organisation->slug, $shop->slug, $website->slug, 'tab' => WebsiteTrafficTabsEnum::JOURNEY->value, 'journey_days' => 30, 'journey_search' => $token, 'journey_visits' => '2-3'];
    $page       = get(route('grp.org.shops.show.web.analytics.traffic', $parameters))->assertOk()->viewData('page');
    $journey    = $this->withHeaders([
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'Org/Web/WebsiteTraffic',
        'X-Inertia-Partial-Data'      => WebsiteTrafficTabsEnum::JOURNEY->value,
    ])->get(route('grp.org.shops.show.web.analytics.traffic', $parameters))->assertOk()->json('props.'.WebsiteTrafficTabsEnum::JOURNEY->value);

    expect($journey['filters']['search'])->toBe($token)
        ->and($journey['filters']['visits'])->toBe('2-3')
        ->and($journey['matching'])->toBe(1)
        ->and($journey['page'])->toBe(1)
        ->and($journey['orders'][0]['reference'])->toBe($token.'-B');
})->depends('launch website');

test('publish announcement', function (Website $website) {
    $announcement = StoreAnnouncement::make()->action($website, ['name' => 'to publish']);
    UpdateAnnouncement::make()->handle($announcement, ['fields' => ['title' => 'hi']]);
    $announcement->refresh();

    request()->setUserResolver(fn () => $this->user);
    PublishAnnouncement::make()->handle($announcement, [
        'text'                 => 'hello world',
        'container_properties' => [],
    ]);
    $announcement->refresh();

    expect($announcement->live_snapshot_id)->not->toBeNull();
})->depends('create b2b website');

function publishAnnouncementInPosition(Website $website, $user, string $name, string $position, array $modelData = []): Announcement
{
    $announcement = StoreAnnouncement::make()->action($website, ['name' => $name]);
    UpdateAnnouncement::make()->handle($announcement, [
        'fields'   => ['title' => 'hi'],
        'settings' => ['position' => $position]
    ]);
    $announcement->refresh();

    request()->setUserResolver(fn () => $user);
    PublishAnnouncement::make()->handle($announcement, [
        'text'                 => 'hello world',
        'container_properties' => [],
        ...$modelData
    ]);

    return $announcement->refresh();
}

test('publishing on top of an overlapping announcement is refused', function (Website $website) {
    $running = publishAnnouncementInPosition($website, $this->user, 'running', 'refused-spot');

    $challenger = StoreAnnouncement::make()->action($website, ['name' => 'challenger']);
    UpdateAnnouncement::make()->handle($challenger, [
        'fields'   => ['title' => 'hi'],
        'settings' => ['position' => 'refused-spot']
    ]);
    $challenger->refresh();
    request()->setUserResolver(fn () => $this->user);

    expect(fn () => PublishAnnouncement::make()->handle($challenger, [
        'text'                 => 'hello world',
        'container_properties' => [],
    ]))->toThrow(ValidationException::class);

    $running->refresh();
    $challenger->refresh();

    expect($running->status)->toBe(AnnouncementStatusEnum::ACTIVE)
        ->and($running->paused_by_announcement_id)->toBeNull()
        ->and($challenger->live_snapshot_id)->toBeNull();
})->depends('create b2b website');

test('superseding pauses the other announcement and it comes back by itself', function (Website $website) {
    $running = publishAnnouncementInPosition($website, $this->user, 'running', 'shared-spot');

    Queue::fake();
    $finishAt = now()->addHours(2);

    $challenger = publishAnnouncementInPosition($website, $this->user, 'challenger', 'shared-spot', [
        'schedule_finish_at' => $finishAt,
        'supersede'          => true
    ]);

    $running->refresh();

    expect($challenger->status)->toBe(AnnouncementStatusEnum::ACTIVE)
        ->and($running->status)->toBe(AnnouncementStatusEnum::INACTIVE)
        ->and($running->paused_by_announcement_id)->toBe($challenger->id)
        ->and($running->paused_until->timestamp)->toBe($finishAt->timestamp);

    $this->travelTo($finishAt->copy()->addSecond());

    ResumeSupersededAnnouncement::run($running, $challenger->id);
    $running->refresh();

    $this->travelBack();

    expect($running->status)->toBe(AnnouncementStatusEnum::ACTIVE)
        ->and($running->paused_by_announcement_id)->toBeNull()
        ->and($running->paused_until)->toBeNull();
})->depends('create b2b website');

test('announcements in the same position but different dates do not clash', function (Website $website) {
    $first = publishAnnouncementInPosition($website, $this->user, 'first', 'queued-spot', [
        'schedule_finish_at' => now()->addDay()
    ]);

    $second = publishAnnouncementInPosition($website, $this->user, 'second', 'queued-spot', [
        'schedule_at' => now()->addDays(2)
    ]);

    $first->refresh();

    expect($first->status)->toBe(AnnouncementStatusEnum::ACTIVE)
        ->and($first->paused_by_announcement_id)->toBeNull()
        ->and($second->live_snapshot_id)->not->toBeNull();
})->depends('create b2b website');

test('storefront cache expires at the next scheduled change', function (Website $website) {
    publishAnnouncementInPosition($website, $this->user, 'timed', 'cache-spot', [
        'schedule_finish_at' => now()->addMinutes(10)
    ]);

    $ttl = (new HandleIrisInertiaRequests())->getAnnouncementsCacheTtl($website->refresh());

    expect($ttl)->toBeLessThanOrEqual(600)->toBeGreaterThan(0);
})->depends('create b2b website');

function turnOffWebsiteDialogs(Website $website): void
{
    $website->websiteDialogs()->update([
        'status'                      => WebsiteDialogStatusEnum::INACTIVE,
        'paused_by_website_dialog_id' => null,
        'paused_until'                => null,
    ]);
    $website->websiteDialogs()->where('live_at', '>', now())->update(['live_at' => now()->subMinute()]);
    Cache::forget("irisData:website:$website->id:dialogs");
}

function pauseWebsiteDialog(WebsiteDialog $websiteDialog, WebsiteDialog $pausedBy): void
{
    $websiteDialog->update([
        'status'                      => WebsiteDialogStatusEnum::INACTIVE,
        'paused_by_website_dialog_id' => $pausedBy->id,
        'paused_until'                => $pausedBy->schedule_finish_at,
    ]);
}

function draftWebsiteDialog(Website $website, string $name, string $title = 'hello'): WebsiteDialog
{
    $websiteDialog = StoreWebsiteDialog::make()->action($website, ['name' => $name]);

    return UpdateWebsiteDialog::make()->action($websiteDialog, [
        'template_code'        => 'welcome-centered',
        'component'            => 'dialog-centered',
        'fields'               => ['title' => ['text' => $title]],
        'container_properties' => [],
        'settings'             => [
            'target_pages'      => ['type' => 'all', 'specific' => []],
            'target_users'      => ['auth_state' => 'all'],
            'display_frequency' => 'once',
            'delay_seconds'     => 3,
        ],
    ])->refresh();
}

function publishWebsiteDialog(WebsiteDialog $websiteDialog, $user, array $modelData = []): WebsiteDialog
{
    request()->setUserResolver(fn () => $user);

    return PublishWebsiteDialog::make()->action($websiteDialog, [
        'published_message' => 'first publish',
        ...$modelData
    ])->refresh();
}

function irisWebsiteDialogs(Website $website): array
{
    Cache::forget("irisData:website:$website->id:dialogs");

    return GetIrisWebsiteDialogs::run($website->refresh());
}

test('store website dialog', function (Website $website) {
    $websiteDialog = StoreWebsiteDialog::make()->action($website, ['name' => 'welcome dialog']);
    $website->refresh();

    expect($websiteDialog)->toBeInstanceOf(WebsiteDialog::class)
        ->and($websiteDialog->state)->toBe(WebsiteDialogStateEnum::IN_PROCESS)
        ->and($websiteDialog->status)->toBe(WebsiteDialogStatusEnum::INACTIVE)
        ->and($websiteDialog->unpublished_snapshot_id)->not->toBeNull()
        ->and($websiteDialog->getDisplayFrequency())->toBe('once_per_session')
        ->and($website->webStats->number_website_dialogs)->toBe($website->websiteDialogs()->count());

    return $websiteDialog;
})->depends('create b2b website');

test('editing a website dialog only changes the draft', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $websiteDialog = publishWebsiteDialog(draftWebsiteDialog($website, 'draft only', 'published title'), $this->user);

    UpdateWebsiteDialog::make()->action($websiteDialog, ['fields' => ['title' => ['text' => 'draft title']]]);
    $websiteDialog->refresh();

    $shown = collect(irisWebsiteDialogs($website))->firstWhere('ulid', $websiteDialog->ulid);

    expect($websiteDialog->is_dirty)->toBeTrue()
        ->and($websiteDialog->unpublishedSnapshot->layout['fields']['title']['text'])->toBe('draft title')
        ->and($shown['fields']['title']['text'])->toBe('published title');
})->depends('create b2b website');

test('publish website dialog shows it on the storefront', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $websiteDialog = publishWebsiteDialog(draftWebsiteDialog($website, 'to publish'), $this->user);

    $shown = collect(irisWebsiteDialogs($website))->firstWhere('ulid', $websiteDialog->ulid);

    expect($websiteDialog->state)->toBe(WebsiteDialogStateEnum::READY)
        ->and($websiteDialog->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($websiteDialog->is_dirty)->toBeFalse()
        ->and($websiteDialog->live_snapshot_id)->not->toBeNull()
        ->and($shown)->not->toBeNull()
        ->and($shown['component'])->toBe('dialog-centered')
        ->and($shown['version'])->toBe($websiteDialog->published_checksum)
        ->and($shown['settings']['display_frequency'])->toBe('once')
        ->and($shown['settings']['delay_seconds'])->toBe(3)
        ->and($shown['show_pages'])->toBe(['all']);
})->depends('create b2b website');

test('website dialog keeps its specific page rules', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $websiteDialog = draftWebsiteDialog($website, 'specific pages');

    $pageRules = [
        ['will' => 'show', 'when' => 'contain', 'url' => 'new-arrivals'],
        ['will' => 'hide', 'when' => 'contain', 'url' => 'checkout'],
    ];

    UpdateWebsiteDialog::make()->action($websiteDialog, [
        'settings' => [
            'target_pages'      => ['type' => 'specific', 'specific' => $pageRules],
            'target_users'      => ['auth_state' => 'all'],
            'display_frequency' => 'once',
            'delay_seconds'     => 0,
        ],
    ]);
    $websiteDialog->refresh();

    expect($websiteDialog->settings['target_pages']['specific'])->toEqual($pageRules)
        ->and($websiteDialog->unpublishedSnapshot->layout['settings']['target_pages']['specific'])->toEqual($pageRules);

    $websiteDialog = publishWebsiteDialog($websiteDialog, $this->user);
    $shown         = collect(irisWebsiteDialogs($website))->firstWhere('ulid', $websiteDialog->ulid);

    expect($shown['show_pages'])->toBe(['new-arrivals'])
        ->and($shown['hide_pages'])->toBe(['checkout']);
})->depends('create b2b website');

test('website dialog rejects a page rule without url', function (Website $website) {
    $websiteDialog = draftWebsiteDialog($website, 'broken page rule');

    UpdateWebsiteDialog::make()->action($websiteDialog, [
        'settings' => [
            'target_pages' => ['type' => 'specific', 'specific' => [['will' => 'show', 'when' => 'contain', 'url' => '']]],
        ],
    ]);
})->depends('create b2b website')->throws(ValidationException::class);

test('a website dialog without template cannot be published', function (Website $website) {
    $websiteDialog = StoreWebsiteDialog::make()->action($website, ['name' => 'empty']);
    request()->setUserResolver(fn () => $this->user);

    expect(fn () => PublishWebsiteDialog::make()->action($websiteDialog, ['published_message' => 'try']))
        ->toThrow(ValidationException::class);
})->depends('create b2b website');

test('a scheduled website dialog stays off the storefront until it starts', function (Website $website) {
    turnOffWebsiteDialogs($website);
    Queue::fake();

    $websiteDialog = publishWebsiteDialog(draftWebsiteDialog($website, 'scheduled'), $this->user, [
        'schedule_at' => now()->addDay(),
    ]);

    expect($websiteDialog->status)->toBe(WebsiteDialogStatusEnum::INACTIVE)
        ->and(collect(irisWebsiteDialogs($website))->firstWhere('ulid', $websiteDialog->ulid))->toBeNull();
})->depends('create b2b website');

test('publishing a website dialog leaves the live one on', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $running = publishWebsiteDialog(draftWebsiteDialog($website, 'running'), $this->user);
    $challenger = publishWebsiteDialog(draftWebsiteDialog($website, 'challenger'), $this->user);
    $running->refresh();

    $shownUlids = collect(irisWebsiteDialogs($website))->pluck('ulid')->all();

    expect($challenger->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($running->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($running->paused_by_website_dialog_id)->toBeNull()
        ->and($shownUlids)->toContain($running->ulid, $challenger->ulid);
})->depends('create b2b website');

test('a website dialog paused by another one comes back by itself', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $running = publishWebsiteDialog(draftWebsiteDialog($website, 'running'), $this->user);
    $finishAt = now()->addHours(2);
    $challenger = publishWebsiteDialog(draftWebsiteDialog($website, 'challenger'), $this->user, [
        'schedule_finish_at' => $finishAt,
    ]);
    pauseWebsiteDialog($running, $challenger);

    $this->travelTo($finishAt->copy()->addSecond());
    ResumeSupersededWebsiteDialog::run($running, $challenger->id);
    $this->travelBack();
    $running->refresh();

    expect($running->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($running->paused_by_website_dialog_id)->toBeNull();
})->depends('create b2b website');

test('a website dialog waiting for its start date is left alone and goes live on its date', function (Website $website) {
    turnOffWebsiteDialogs($website);
    Queue::fake();
    $startsAt = now()->addWeek();

    $scheduled  = publishWebsiteDialog(draftWebsiteDialog($website, 'scheduled'), $this->user, ['schedule_at' => $startsAt]);
    $challenger = publishWebsiteDialog(draftWebsiteDialog($website, 'challenger'), $this->user);
    $scheduled->refresh();

    expect($challenger->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($scheduled->status)->toBe(WebsiteDialogStatusEnum::INACTIVE)
        ->and($scheduled->paused_by_website_dialog_id)->toBeNull();

    $this->travelTo($startsAt->copy()->addSecond());
    ApplyWebsiteDialogSchedule::run($scheduled);
    $this->travelBack();

    expect($scheduled->refresh()->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($challenger->refresh()->status)->toBe(WebsiteDialogStatusEnum::ACTIVE);
})->depends('create b2b website');

test('a released website dialog takes the status its own dates call for', function (Website $website) {
    turnOffWebsiteDialogs($website);
    Queue::fake();

    $ending     = publishWebsiteDialog(draftWebsiteDialog($website, 'ending'), $this->user, ['schedule_finish_at' => now()->addHour()]);
    $challenger = publishWebsiteDialog(draftWebsiteDialog($website, 'challenger'), $this->user);
    pauseWebsiteDialog($ending, $challenger);

    $this->travelTo(now()->addHours(2));
    DeleteWebsiteDialog::make()->handle($challenger);
    $this->travelBack();

    expect($ending->refresh()->status)->toBe(WebsiteDialogStatusEnum::INACTIVE)
        ->and($ending->paused_by_website_dialog_id)->toBeNull();
})->depends('create b2b website');

test('deleting a website dialog gives the website back to the one it paused', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $running = publishWebsiteDialog(draftWebsiteDialog($website, 'running'), $this->user);
    $challenger = publishWebsiteDialog(draftWebsiteDialog($website, 'challenger'), $this->user);
    pauseWebsiteDialog($running, $challenger);

    DeleteWebsiteDialog::make()->handle($challenger);
    $running->refresh();

    expect(WebsiteDialog::find($challenger->id))->toBeNull()
        ->and($running->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($running->paused_by_website_dialog_id)->toBeNull();
})->depends('create b2b website');

test('reset website dialog goes back to the published version', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $websiteDialog = publishWebsiteDialog(draftWebsiteDialog($website, 'to reset', 'published title'), $this->user);
    UpdateWebsiteDialog::make()->action($websiteDialog, ['fields' => ['title' => ['text' => 'draft title']]]);

    ResetWebsiteDialog::make()->handle($websiteDialog);
    $websiteDialog->refresh();

    expect($websiteDialog->is_dirty)->toBeFalse()
        ->and($websiteDialog->fields['title']['text'])->toBe('published title')
        ->and($websiteDialog->unpublishedSnapshot->layout['fields']['title']['text'])->toBe('published title');
})->depends('create b2b website');

test('a website dialog not published yet cannot be turned on', function (Website $website) {
    $websiteDialog = StoreWebsiteDialog::make()->action($website, ['name' => 'not ready']);

    expect(fn () => ToggleWebsiteDialog::make()->handle($websiteDialog, WebsiteDialogStatusEnum::ACTIVE))
        ->toThrow(ValidationException::class);
})->depends('create b2b website');

test('seed website dialog templates', function (Website $website) {
    $group = $website->group;
    SeedWebsiteDialogTemplates::run($group);
    WebsiteDialogTemplate::create(['group_id' => $group->id, 'code' => 'removed-template', 'name' => 'gone', 'component' => 'dialog-centered']);

    $this->artisan('group:seed_website_dialog_templates')->assertSuccessful();

    $templates = WebsiteDialogTemplate::where('group_id', $group->id)->get();

    expect($templates->pluck('code')->all())->toContain('welcome-centered', 'promo-image-side')
        ->and($templates->pluck('code')->all())->not->toContain('removed-template')
        ->and($templates->firstWhere('code', 'promo-image-side')->component)->toBe('dialog-image-side')
        ->and($templates->firstWhere('code', 'welcome-centered')->data['fields']['title']['text'])->not->toBeEmpty()
        ->and($templates->firstWhere('code', 'newsletter-subscribe')->data['fields']['subscribe']['show_phone'])->toBeTrue()
        ->and($templates->firstWhere('code', 'newsletter-subscribe')->data['fields']['subscribe'])->not->toHaveKey('show_email');

    getJson(route('grp.json.website_dialog_templates.index'))
        ->assertOk()
        ->assertJsonFragment(['code' => 'welcome-centered', 'component' => 'dialog-centered']);
})->depends('create b2b website');

test('a website dialog opened by a button is live beside an automatic one', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $automatic = publishWebsiteDialog(draftWebsiteDialog($website, 'automatic'), $this->user);

    $onClick = draftWebsiteDialog($website, 'on click');
    UpdateWebsiteDialog::make()->action($onClick, ['settings' => [...$onClick->settings, 'trigger' => 'on_click']]);
    $onClick = publishWebsiteDialog($onClick->refresh(), $this->user);

    $shown = collect(irisWebsiteDialogs($website))->firstWhere('ulid', $onClick->ulid);

    expect($onClick->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($automatic->refresh()->status)->toBe(WebsiteDialogStatusEnum::ACTIVE)
        ->and($automatic->paused_by_website_dialog_id)->toBeNull()
        ->and($shown['settings']['trigger'])->toBe('on_click');

    getJson(route('grp.json.website_dialogs.link_select', [$website->slug]))
        ->assertOk()
        ->assertJsonFragment(['href' => '#website-dialog-'.$onClick->ulid, 'opens' => 'on_click']);
})->depends('create b2b website');

test('a customer closing a once per customer dialog keeps it closed until it is published again', function (Website $website) {
    turnOffWebsiteDialogs($website);
    $websiteDialog = draftWebsiteDialog($website, 'per customer');
    UpdateWebsiteDialog::make()->action($websiteDialog, ['settings' => [...$websiteDialog->settings, 'display_frequency' => 'once_per_customer']]);
    $websiteDialog = publishWebsiteDialog($websiteDialog->refresh(), $this->user);
    $customer = createCustomer($website->shop);

    StoreIrisWebsiteDialogDismissal::make()->handle($websiteDialog, $customer);
    StoreIrisWebsiteDialogDismissal::make()->handle($websiteDialog, $customer);

    expect(GetIrisWebsiteDialogDismissals::make()->handle($website, $customer))
        ->toBe([$websiteDialog->ulid => $websiteDialog->published_checksum])
        ->and($websiteDialog->dismissals()->count())->toBe(1);

    UpdateWebsiteDialog::make()->action($websiteDialog, ['fields' => ['title' => ['text' => 'new offer']]]);
    $republished = publishWebsiteDialog($websiteDialog->refresh(), $this->user);

    expect($republished->published_checksum)->not->toBe(GetIrisWebsiteDialogDismissals::make()->handle($website, $customer)[$websiteDialog->ulid]);
})->depends('create b2b website');

test('UI smoke website dialog GET routes', function (Website $website, WebsiteDialog $websiteDialog) {
    $website->refresh();
    $parameters = [$this->organisation->slug, $this->shop->slug, $website->slug];

    get(route('grp.org.shops.show.web.website_dialogs.index', $parameters))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Websites/WebsiteDialogs'));
    get(route('grp.org.shops.show.web.website_dialogs.create', $parameters))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('CreateModel'));
    get(route('grp.org.shops.show.web.website_dialogs.show', [...$parameters, $websiteDialog->ulid]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Websites/WebsiteDialog'));

    $this->travel(5)->seconds();
    UpdateWebsiteDialog::make()->action($websiteDialog, ['settings' => [...$websiteDialog->settings, 'display_frequency' => 'once_per_customer']]);
    get(route('grp.org.shops.show.web.website_dialogs.show', [...$parameters, $websiteDialog->ulid, 'tab' => 'history']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('history.data.0.new_values', ['settings.display_frequency' => 'once_per_customer'])->etc());
    get(route('grp.org.shops.show.web.website_dialogs.edit', [...$parameters, $websiteDialog->ulid]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('EditModel'));
    get(route('grp.org.shops.show.web.website_dialogs.workshop', [...$parameters, $websiteDialog->ulid]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Websites/WebsiteDialogWorkshop'));
})->depends('create b2b website', 'store website dialog');

test('website dialog model routes refuse a dialog through another shop', function (Website $website) {
    $otherShop = Shop::where('id', '!=', $website->shop_id)->first();
    $websiteDialog = StoreWebsiteDialog::make()->action($website, ['name' => 'not yours']);

    $this->patchJson(route('grp.models.shop.website.website_dialog.update', [
        'shop'          => $otherShop->id,
        'website'       => $website->id,
        'websiteDialog' => $websiteDialog->id,
    ]), ['name' => 'hijacked'])->assertNotFound();

    expect($websiteDialog->refresh()->name)->toBe('not yours');
})->depends('create b2b website');
// Cloudflare: mutate website slugs, so keep last to avoid stale slugs in UI tests above

it('correctly picks zone kind ruleset when multiple exist', function () {

    $website = Website::first();

    $website->update([
        'slug'               => 'ua',
        'cloudflare_zone_id' => 'zone_123',
        'cloudflare_token'   => encrypt('fake_token'),
    ]);

    // Mock Cloudflare API
    Http::fake([
        'https://api.cloudflare.com/client/v4/zones/zone_123/rulesets?phase=http_request_firewall_custom' => Http::response([
            'result' => [
                [
                    'id'   => 'managed_ruleset_id',
                    'kind' => 'managed',
                ],
                [
                    'id'   => 'zone_ruleset_id',
                    'kind' => 'zone',
                ],
            ],
        ]),
        'https://api.cloudflare.com/client/v4/zones/zone_123/rulesets/zone_ruleset_id' => Http::response([
            'result' => [
                'id'    => 'zone_ruleset_id',
                'rules' => [],
            ],
        ]),
        'https://api.cloudflare.com/client/v4/zones/zone_123/rulesets/zone_ruleset_id' => Http::response([
            'result' => [
                'id' => 'zone_ruleset_id',
            ],
        ]),
    ]);

    $result = BlockCountriesInCloudflare::run($website, ['UA', 'RU']);

    expect($result['result']['id'])->toBe('zone_ruleset_id');

    // Assert that the PUT request was made to the correct ruleset ID
    Http::assertSent(function ($request) {
        return $request->method() === 'PUT' &&
            $request->url() === 'https://api.cloudflare.com/client/v4/zones/zone_123/rulesets/zone_ruleset_id' &&
            count($request['rules']) === 1 &&
            $request['rules'][0]['expression'] === '(ip.src.country in {"UA" "RU"})';
    });
});

it('creates ruleset if none of zone kind exists', function () {

    $website = Website::first();

    $website->update([
        'slug'               => 'ua-new',
        'cloudflare_zone_id' => 'zone_456',
        'cloudflare_token'   => encrypt('fake_token'),
    ]);

    // Mock Cloudflare API
    Http::fake([
        'https://api.cloudflare.com/client/v4/zones/zone_456/rulesets?phase=http_request_firewall_custom' => Http::response([
            'result' => [
                [
                    'id'   => 'managed_ruleset_id',
                    'kind' => 'managed',
                ],
            ],
        ]),
        'https://api.cloudflare.com/client/v4/zones/zone_456/rulesets' => function ($request) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'result' => [
                        'id'   => 'new_zone_ruleset_id',
                        'kind' => 'zone',
                    ],
                ]);
            }
            return Http::response([], 404);
        },
        'https://api.cloudflare.com/client/v4/zones/zone_456/rulesets/new_zone_ruleset_id' => Http::response([
            'result' => [
                'id'    => 'new_zone_ruleset_id',
                'rules' => [],
            ],
        ]),
        'https://api.cloudflare.com/client/v4/zones/zone_456/rulesets/new_zone_ruleset_id' => Http::response([
            'result' => [
                'id' => 'new_zone_ruleset_id',
            ],
        ]),
    ]);

    $result = BlockCountriesInCloudflare::run($website, ['UA']);

    expect($result['result']['id'])->toBe('new_zone_ruleset_id');
});


/*
 * Folded in from its own file, which restored the whole database in beforeEach rather than beforeAll
 * and so paid eight restores for eight tests. It does not need them: the state these tests care about
 * lives in Redis, and the four keys are deleted below before each one.
 *
 * The one database-shaped assertion is the basket total, which sums the shared customer's orders in
 * CREATING. Nothing else in this file creates an order, and that is what keeps the figure at 906.30.
 */
describe('live visitor tracking', function () {
    beforeEach(function () {
        $this->website  = createWebsite($this->shop);
        $this->customer = createCustomer($this->shop);
        $this->webUser  = createWebUser($this->customer);
        $this->tracker  = TrackWebsiteVisitorActivity::make();

        Redis::del(
            "website:{$this->website->id}:visitors:logged_in",
            "website:{$this->website->id}:visitors:logged_out",
            "website:{$this->website->id}:live:watched",
            "website:{$this->website->id}:live:paused",
        );

        Event::fake();
    });

    it('counts a guest and a logged in visitor separately', function () {
        $this->tracker->handle($this->website, 'session-guest', ['country' => 'GB']);
        $this->tracker->handle($this->website, 'session-user', ['web_user_id' => $this->webUser->id]);

        expect($this->tracker->getCounts($this->website))->toBe([
            'logged_in'  => 1,
            'logged_out' => 1,
        ]);
    });

    it('stores booleans as redis strings and drops nulls', function () {
        $this->tracker->handle($this->website, 'session-guest', [
            'country'    => 'GB',
            'city'       => 'Sheffield',
            'page_title' => null,
        ]);

        $visitors = $this->tracker->getActiveVisitors($this->website);

        expect($visitors)->toHaveCount(1)
            ->and($visitors[0]['session_id'])->toBe('session-guest')
            ->and($visitors[0]['logged_in'])->toBe('0')
            ->and($visitors[0]['city'])->toBe('Sheffield')
            ->and($visitors[0])->not->toHaveKey('page_title');
    });

    it('moves a session between the guest and logged in sets when it signs in', function () {
        $this->tracker->handle($this->website, 'session-a', ['country' => 'GB']);
        expect($this->tracker->getCounts($this->website))->toBe(['logged_in' => 0, 'logged_out' => 1]);

        $this->tracker->handle($this->website, 'session-a', ['web_user_id' => $this->webUser->id]);
        expect($this->tracker->getCounts($this->website))->toBe(['logged_in' => 1, 'logged_out' => 0]);
    });

    it('attaches the customer name and basket total to a logged in visitor', function () {
        Order::factory()->create([
            'group_id'        => $this->organisation->group_id,
            'organisation_id' => $this->organisation->id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $this->customer->id,
            'slug'            => 'live-visitors-basket',
            'tax_category_id' => TaxCategory::first()->id,
            'currency_id'     => $this->shop->currency_id,
            'state'           => OrderStateEnum::CREATING,
            'total_amount'    => 906.30,
        ]);

        $this->tracker->handle($this->website, 'session-user', ['web_user_id' => $this->webUser->id]);

        $visitor = $this->tracker->getActiveVisitors($this->website)[0];

        expect($visitor['logged_in'])->toBe('1')
            ->and((float) $visitor['basket_amount'])->toBe(906.30)
            ->and($visitor['customer_name'])->not->toBeEmpty()
            ->and($visitor['customer_url'])->toBe("/org/{$this->organisation->slug}/shops/{$this->shop->slug}/crm/customers/{$this->customer->slug}");
    });

    it('keeps the pages a customer went through, across their sessions', function () {
        Redis::del(
            "website:{$this->website->id}:customer:{$this->customer->id}:trail",
            "website:{$this->website->id}:visitor:session-guest-trail:trail",
            "website:{$this->website->id}:visitor:session-guest-trail:data",
            "website:{$this->website->id}:visitor:session-a:data",
            "website:{$this->website->id}:visitor:session-b:data",
        );

        $hit = fn (string $session, string $page) => $this->tracker->handle($this->website, $session, [
            'web_user_id' => $this->webUser->id,
            'page'        => $page,
            'referer'     => "https://example.com/$page",
        ]);

        $hit('session-a', 'bath-salts');
        $hit('session-a', 'bath-salts');
        $hit('session-b', 'bath-salts');
        $hit('session-b', 'qsalt-28-eu');

        expect(array_column($this->tracker->getTrail($this->website, 'session-b'), 'url'))->toBe([
            'https://example.com/bath-salts',
            'https://example.com/qsalt-28-eu',
        ]);

        $this->tracker->handle($this->website, 'session-guest-trail', ['page' => 'home', 'referer' => 'https://example.com/']);

        expect(array_column(GetLiveVisitorTrail::run($this->website, 'session-guest-trail'), 'url'))->toBe(['https://example.com/']);
    });

    it('stays silent on soketi until somebody is watching the dashboard', function () {
        $this->tracker->handle($this->website, 'session-guest', ['country' => 'GB']);

        Event::assertNotDispatched(WebsiteVisitorCountUpdated::class);
        Event::assertNotDispatched(WebsiteVisitorHit::class);

        $this->tracker->markWatched($this->website);
        $this->tracker->handle($this->website, 'session-guest', ['country' => 'GB']);

        Event::assertDispatched(WebsiteVisitorCountUpdated::class);
        Event::assertDispatched(WebsiteVisitorHit::class, function ($event) {
            return $event->website->id === $this->website->id
                && $event->visitorData['session_id'] === 'session-guest'
                && $event->visitorData['country'] === 'GB';
        });
    });

    it('forgets visitors that fell outside the activity window', function () {
        $this->tracker->handle($this->website, 'session-stale', ['country' => 'GB']);

        Redis::zadd(
            "website:{$this->website->id}:visitors:logged_out",
            time() - TrackWebsiteVisitorActivity::WINDOW - 1,
            'session-stale'
        );

        expect($this->tracker->getCounts($this->website))->toBe(['logged_in' => 0, 'logged_out' => 0])
            ->and($this->tracker->getActiveVisitors($this->website))->toBe([]);
    });

    it('pauses tracking when a website is flooded with sessions', function () {
        $key = "website:{$this->website->id}:visitors:logged_out";

        $flood = [];
        for ($i = 0; $i < TrackWebsiteVisitorActivity::MAX_ACTIVE - 1; $i++) {
            $flood["flood-$i"] = time();
        }
        Redis::zadd($key, ...collect($flood)->flatMap(fn ($score, $member) => [$score, $member])->all());

        $this->tracker->handle($this->website, 'real-visitor', ['country' => 'GB']);
        expect($this->tracker->isPaused($this->website))->toBeFalse();

        $this->tracker->handle($this->website, 'one-too-many', ['country' => 'GB']);
        expect($this->tracker->isPaused($this->website))->toBeTrue();
    });

    it('does no work at all while paused', function () {
        $this->tracker->pause($this->website);
        $this->tracker->markWatched($this->website);

        $this->tracker->handle($this->website, 'blocked-session', ['country' => 'GB']);

        expect($this->tracker->getActiveVisitors($this->website))->toBe([]);
        Event::assertNotDispatched(WebsiteVisitorHit::class);
    });
});

/*
 * Folded in from its own file for the same reason as the block above: eight database restores for two
 * tests. The order is hung off a customer of its own, not the shared one createCustomer() hands back,
 * so its CREATING basket never lands in the 906.30 figure the tracking block asserts.
 */
describe('checkout abandonment', function () {
    beforeEach(function () {
        $this->website        = createWebsite($this->shop);
        $this->basketCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());

        $this->order = StoreOrder::make()->action($this->basketCustomer, [
            'reference'        => 'CA-'.Str::random(6),
            'date'             => now()->toDateString(),
            'customer_id'      => $this->basketCustomer->id,
            'delivery_address' => new Address(Address::factory()->definition()),
            'billing_address'  => new Address(Address::factory()->definition()),
        ]);

        DB::table('orders')->where('id', $this->order->id)->update([
            'state'        => OrderStateEnum::CREATING->value,
            'submitted_at' => null,
            'total_amount' => 99,
            'created_at'   => now()->subHours(48),
        ]);

        $this->basketCustomer->update(['current_order_in_basket_id' => $this->order->id]);

        $webUser = StoreWebUser::make()->action($this->basketCustomer, [
            'username' => 'ca-'.Str::random(8),
            'email'    => 'ca-'.Str::random(8).'@testmail.com',
            'password' => 'test',
        ]);

        $visitorId = DB::table('website_visitors')->insertGetId([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'website_id'      => $this->website->id,
            'web_user_id'     => $webUser->id,
            'session_id'      => 'sess-'.Str::random(8),
            'visitor_hash'    => Str::random(16),
            'device_type'     => 'desktop',
            'os'              => 'linux',
            'browser'         => 'firefox',
            'user_agent'      => 'test-agent',
            'ip_hash'         => Str::random(16),
            'first_seen_at'   => now()->subHours(48),
            'last_seen_at'    => now()->subHours(25),
            'created_at'      => now()->subHours(48),
            'updated_at'      => now()->subHours(25),
        ]);

        DB::table('website_page_views')->insert([
            'group_id'           => $this->shop->group_id,
            'organisation_id'    => $this->shop->organisation_id,
            'shop_id'            => $this->shop->id,
            'website_id'         => $this->website->id,
            'website_visitor_id' => $visitorId,
            'page_url'           => 'https://test/app/checkout',
            'page_path'          => '/app/checkout',
            'view_date'          => now()->subHours(25)->toDateString(),
            'created_at'         => now()->subHours(25),
            'updated_at'         => now()->subHours(25),
        ]);

        $this->order->refresh();
    });

    it('detects an abandoned checkout', function () {
        RunCheckoutAbandonmentScan::run();

        $this->assertDatabaseHas('checkout_abandonments', [
            'order_id'    => $this->order->id,
            'customer_id' => $this->order->customer_id,
            'state'       => 'abandoned',
        ]);

        expect((float) CheckoutAbandonment::where('order_id', $this->order->id)->value('total_amount'))->toBe(99.0);
    });

    it('marks an abandonment recovered when the order leaves creating', function () {
        RunCheckoutAbandonmentScan::run();
        $this->assertDatabaseHas('checkout_abandonments', [
            'order_id' => $this->order->id,
            'state'    => 'abandoned',
        ]);

        DB::table('orders')->where('id', $this->order->id)->update([
            'state'        => OrderStateEnum::SUBMITTED->value,
            'submitted_at' => now(),
        ]);

        RunCheckoutAbandonmentScan::run();

        $this->assertDatabaseHas('checkout_abandonments', [
            'order_id' => $this->order->id,
            'state'    => 'recovered',
        ]);

        expect(CheckoutAbandonment::where('order_id', $this->order->id)->value('recovered_at'))->not->toBeNull();
    });
});

describe('deployment crawling', function () {
    test('deployment crawls are delayed and staggered without delaying other crawls', function () {
        rollBackDatabaseAfter($this);

        Website::query()->update(['migrated' => false]);

        foreach (range(1, 3) as $index) {
            Website::factory()->create([
                'shop_id'         => $this->shop->id,
                'organisation_id' => $this->organisation->id,
                'group_id'        => $this->organisation->group_id,
                'code'            => "crawl-$index",
                'name'            => "Crawl $index",
                'type'            => WebsiteTypeEnum::INFO,
                'state'           => WebsiteStateEnum::LIVE,
                'migrated'        => true,
                'status'          => true,
            ]);
        }

        Queue::fake();

        CrawlWebsites::run(CrawlTriggerEnum::DEPLOYMENT);

        $deploymentDelays = Queue::pushed(JobDecorator::class)
            ->filter(fn (JobDecorator $job) => $job->decorates(CrawlWebsite::class))
            ->pluck('delay')
            ->sort()
            ->values()
            ->all();

        expect($deploymentDelays)->toBe([60, 65, 70]);

        Queue::fake();

        CrawlWebsites::run(CrawlTriggerEnum::COMMAND);

        $commandDelays = Queue::pushed(JobDecorator::class)
            ->filter(fn (JobDecorator $job) => $job->decorates(CrawlWebsite::class))
            ->pluck('delay')
            ->values()
            ->all();

        expect($commandDelays)->toBe([null, null, null]);
    });

    test('surge protection only lowers the assigned concurrency', function () {
        rollBackDatabaseAfter($this);

        $website = Website::factory()->create([
            'shop_id'         => $this->shop->id,
            'organisation_id' => $this->organisation->id,
            'group_id'        => $this->organisation->group_id,
            'code'            => 'crawl-surge',
            'type'            => WebsiteTypeEnum::INFO,
            'state'           => WebsiteStateEnum::LIVE,
            'migrated'        => true,
            'status'          => true,
        ]);

        $protectFromSurges = function (int $assigned) use ($website) {
            $crawl = $website->crawls()->create([
                'depth'       => 0,
                'concurrency' => $assigned,
                'trigger'     => CrawlTriggerEnum::DEPLOYMENT,
                'type'        => CrawlTypeEnum::HTML,
            ]);

            $method = (new ReflectionClass(CrawlWebsite::class))->getMethod('protectFromSurges');
            $method->setAccessible(true);

            return $method->invoke(new CrawlWebsite(), $crawl)->concurrency;
        };

        Crawl::query()->update(['running' => false]);

        expect($protectFromSurges(1))->toBe(1)
            ->and($protectFromSurges(5))->toBe(5);

        $website->crawls()->create([
            'depth'       => 0,
            'concurrency' => 7,
            'running'     => true,
            'trigger'     => CrawlTriggerEnum::DEPLOYMENT,
            'type'        => CrawlTypeEnum::HTML,
        ]);

        expect($protectFromSurges(5))->toBe(1);
    });

    test('deployment stops active crawls before restarting SSR', function () {
        $deployFile = file_get_contents(base_path('deploy/deploy.php'));

        preg_match('/\$deploySteps = \[(.*?)\];/s', $deployFile, $matches);

        $deploymentSteps  = $matches[1] ?? '';
        $stopCrawls       = strpos($deploymentSteps, "'deploy:stop-crawls'");
        $terminateHorizon = strpos($deploymentSteps, "'artisan:horizon:terminate'");
        $restartSsr       = strpos($deploymentSteps, "'deploy:restart-ssr-by-supervisorctl'");
        $flushVarnish     = strpos($deploymentSteps, "'deploy:flush-varnish'");

        expect($stopCrawls)->not->toBeFalse()
            ->and($terminateHorizon)->not->toBeFalse()
            ->and($restartSsr)->not->toBeFalse()
            ->and($flushVarnish)->not->toBeFalse()
            ->and($stopCrawls)->toBeLessThan($terminateHorizon)
            ->and($terminateHorizon)->toBeLessThan($restartSsr)
            ->and($restartSsr)->toBeLessThan($flushVarnish);

        $flushBranch = str($deployFile)->after('if ($shouldFlush) {')->before('} else {')->toString();

        expect(strpos($flushBranch, "artisan('cloudflare:purge-host'"))->not->toBeFalse()
            ->and(strpos($flushBranch, "artisan('cloudflare:purge-host'"))->toBeLessThan(strpos($flushBranch, "artisan('crawl --deployment'"));
    });

    test('a deploy that only changes a shop page template still flushes the page cache', function () {
        $deployFile = file_get_contents(base_path('deploy/deploy.php'));

        preg_match('/\$shopTemplatePaths\s*=\s*\'([^\']+)\';/', $deployFile, $matches);
        $shopTemplatePaths = $matches[1] ?? '';

        expect($shopTemplatePaths)->toContain('{{release_path}}/resources/views/app-iris.blade.php');

        $release = sys_get_temp_dir().'/shop-templates-'.bin2hex(random_bytes(6));
        File::copyDirectory(resource_path('views/partials'), $release.'/resources/views/partials');
        File::copy(resource_path('views/app-iris.blade.php'), $release.'/resources/views/app-iris.blade.php');
        File::copy(resource_path('views/app-grp.blade.php'), $release.'/resources/views/app-grp.blade.php');

        $checksum = fn (): string => trim(Process::run('cat '.str_replace('{{release_path}}', $release, $shopTemplatePaths)." | sha256sum | awk '{print $1}'")->output());

        $original = $checksum();
        File::append($release.'/resources/views/app-grp.blade.php', '<!-- back office -->');
        $afterBackOfficeChange = $checksum();
        File::append($release.'/resources/views/app-iris.blade.php', '<!-- shop -->');
        $afterShopTemplateChange = $checksum();
        File::append($release.'/resources/views/partials/consent-mode-defaults.blade.php', '<!-- partial -->');
        $afterPartialChange = $checksum();
        File::deleteDirectory($release);

        preg_match_all("/@include\\('([^']+)'/", file_get_contents(resource_path('views/app-iris.blade.php')), $includes);

        expect($original)->toMatch('/^[0-9a-f]{64}$/')
            ->and($afterBackOfficeChange)->toBe($original)
            ->and($afterShopTemplateChange)->not->toBe($original)
            ->and($afterPartialChange)->not->toBe($afterShopTemplateChange)
            ->and((new HandleIrisInertiaRequests())->rootView(request()))->toBe('app-iris')
            ->and(collect($includes[1])->reject(fn (string $view) => str_starts_with($view, 'partials.'))->all())->toBe([])
            ->and($deployFile)->toContain("\$clientManifestChecksum.'|'.\$shopTemplatesChecksum)")
            ->and($deployFile)->toContain("|| \$shopTemplatesChecksum === '')");
    });

    test('deployment removes deleted classes after the old workers are gone and before anything starts from the anchor', function () {
        preg_match('/\$deploySteps = \[(.*?)\];/s', file_get_contents(base_path('deploy/deploy.php')), $matches);
        preg_match_all("/'([^']+)'/", $matches[1], $steps);

        $anchorSteps = [
            'deploy:sync-octane-anchor',
            'artisan:octane:reload',
            'deploy:prune-octane-anchor-app',
            'deploy:restart-owl',
            'deploy:restart-ssr-by-supervisorctl',
            'deploy:flush-varnish',
            'deploy:prune-octane-anchor',
        ];

        expect(array_values(array_intersect($steps[1], $anchorSteps)))->toBe($anchorSteps);
    });
});

test('publish webpage records history and performance events', function (Webpage $webpage) {
    $webpage = PublishWebpage::make()->action($webpage, ['comment' => 'Added FAQ']);

    $audit = $webpage->audits()->where('event', AuditEventEnum::PUBLISHED->value)->latest('id')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->new_values)->toBe(['content' => 'Added FAQ']);

    $performance = GetWebpagePerformance::run($webpage, []);
    expect($performance['events'])->toHaveCount(1)
        ->and($performance['events'][0]['type'])->toBe('publish')
        ->and($performance['events'][0]['label'])->toBe('Added FAQ')
        ->and($performance['events'][0]['date'])->toBe(now()->toDateString())
        ->and($performance['sales'])->toBe([]);
})->depends('create webpage');

test('storing a system page wires it to the website', function (Website $website) {
    foreach (WebpageSubTypeEnum::systemPages() as $subTypeValue => $systemPage) {
        $webpage = StoreWebpage::make()->action($website, array_merge(
            Webpage::factory()->definition(),
            [
                'url'      => $systemPage['url'],
                'code'     => $systemPage['url'],
                'type'     => WebpageTypeEnum::SYSTEM_PAGE->value,
                'sub_type' => $subTypeValue,
            ]
        ));

        expect($website->refresh()->{$systemPage['website_field']})->toBe($webpage->id)
            ->and($webpage->webBlocks()->count())->toBeGreaterThan(0)
            ->and($webpage->webBlocks()->first()->webBlockType->code)->toBe($systemPage['web_block'] ?? FetchUsedFamiliesWebBlock::run($website))
            ->and(WebpageSubTypeEnum::labels())->toHaveKey($subTypeValue);
    }
})->depends('launch website');

test('repair create system pages puts back a missing system web block', function (Website $website) {
    $registerDashboard = $website->refresh()->registerDashboardPage;
    $registerDashboard->modelHasWebBlocks()->delete();
    expect($registerDashboard->webBlocks()->count())->toBe(0);

    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    $registerDashboard->refresh();
    expect($registerDashboard->webBlocks()->count())->toBe(1)
        ->and($registerDashboard->webBlocks()->first()->webBlockType->code)->toBe('register-dashboard-2')
        ->and($registerDashboard->state)->not->toBe(WebpageStateEnum::LIVE)
        ->and($website->refresh()->register_dashboard_page_id)->toBe($registerDashboard->id);
})->depends('launch website');

test('UI edit blog dashboard system page offers only the SEO settings and structured data', function (Website $website) {
    $blogDashboardPage = $website->refresh()->blogDashboardPage;

    $response = get(route('grp.org.shops.show.web.webpages.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $website->slug,
        $blogDashboardPage->slug,
    ]));

    $response->assertOk();

    $fieldKeys = collect($response->original->getData()['page']['props']['formData']['blueprint'])
        ->flatMap(fn (array $section) => array_keys($section['fields'] ?? []))
        ->values()
        ->all();

    expect($fieldKeys)->toBe(['seo_image', 'title', 'description', 'structured_data', 'state_data']);
})->depends('launch website');

test('repair create system pages replaces the register dashboard block with register dashboard 2', function (Website $website) {
    $registerDashboard = $website->refresh()->registerDashboardPage;
    $registerDashboard->modelHasWebBlocks()->delete();

    StoreModelHasWebBlock::make()->action($registerDashboard, [
        'web_block_type_id' => $website->group->webBlockTypes()->where('code', 'register-dashboard')->firstOrFail()->id,
        'position'          => 0,
    ]);
    expect($registerDashboard->refresh()->webBlocks()->first()->webBlockType->code)->toBe('register-dashboard');

    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    $registerDashboard->refresh();
    expect($registerDashboard->webBlocks()->count())->toBe(1)
        ->and($registerDashboard->webBlocks()->first()->webBlockType->code)->toBe('register-dashboard-2');
})->depends('launch website');

test('repair create system pages drafts the NEW IN page without touching the live /new page, and the switch puts it live there', function () {
    $shop    = StoreShop::make()->action($this->organisation, array_merge(Shop::factory()->definition(), ['type' => ShopTypeEnum::B2B->value]));
    $website = LaunchWebsite::make()->action(StoreWebsite::make()->action($shop, Website::factory()->definition()));

    $oldNewPage = StoreWebpage::make()->action($website, array_merge(Webpage::factory()->definition(), ['url' => 'new', 'code' => 'New']));
    PublishWebpage::make()->action($oldNewPage, ['comment' => 'hand picked new arrivals']);
    $newArrivalsPage = StoreWebpage::make()->action($website, array_merge(Webpage::factory()->definition(), ['url' => 'new-arrivals', 'code' => 'new-arrivals']));
    PublishWebpage::make()->action($newArrivalsPage, ['comment' => 'hand picked new arrivals']);
    $oldRedirect = StoreRedirectFromWebsite::make()->action($website, ['from_url' => 'https://'.$website->domain.'/new_arrivals', 'to_url' => $oldNewPage->id]);

    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    $newInPage = $website->refresh()->newInPage;
    $blockCodes = fn (): array => $newInPage->refresh()->webBlocks()->get()->map(fn ($webBlock) => $webBlock->webBlockType->code)->all();

    expect($newInPage->url)->toBe('new-in')
        ->and($newInPage->type)->toBe(WebpageTypeEnum::SYSTEM_PAGE)
        ->and($newInPage->sub_type)->toBe(WebpageSubTypeEnum::NEW_IN_PAGE)
        ->and($newInPage->state)->not->toBe(WebpageStateEnum::LIVE)
        ->and($blockCodes())->toBe([FetchUsedFamiliesWebBlock::run($website), FetchUsedProductsWebBlock::run($website)])
        ->and($oldNewPage->refresh()->url)->toBe('new')
        ->and($oldNewPage->state)->toBe(WebpageStateEnum::LIVE);

    $newInPage->modelHasWebBlocks()->whereHas('webBlock.webBlockType', fn ($query) => $query->whereIn('code', WebBlockTemplateEnum::LIST_PRODUCTS->templateCodes()))->delete();
    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    expect(Webpage::where('website_id', $website->id)->where('sub_type', WebpageSubTypeEnum::NEW_IN_PAGE)->count())->toBe(1)
        ->and($blockCodes())->toBe([FetchUsedFamiliesWebBlock::run($website), FetchUsedProductsWebBlock::run($website)]);

    $this->artisan('website:switch_to_new_in_page', ['website' => $website->slug, '--replace' => ['new-arrivals']])->assertSuccessful();

    $newInPage->refresh();
    $oldNewPage->refresh();

    expect($newInPage->url)->toBe('new')
        ->and($newInPage->state)->toBe(WebpageStateEnum::LIVE)
        ->and($oldNewPage->url)->toBe('new-old')
        ->and($oldNewPage->code)->toBe('new-old')
        ->and($oldNewPage->state)->toBe(WebpageStateEnum::CLOSED)
        ->and($newArrivalsPage->refresh()->state)->toBe(WebpageStateEnum::CLOSED)
        ->and(Redirect::where('website_id', $website->id)->where('from_path', 'new')->exists())->toBeFalse()
        ->and(Redirect::where('website_id', $website->id)->where('from_path', 'new-old')->value('to_webpage_id'))->toBe($newInPage->id)
        ->and(Redirect::where('website_id', $website->id)->where('from_path', 'new-arrivals')->value('to_webpage_id'))->toBe($newInPage->id)
        ->and($oldRedirect->refresh()->to_webpage_id)->toBe($newInPage->id);
});

test('switching to the NEW IN page refuses a page to replace that is not live, and changes nothing', function () {
    $shop    = StoreShop::make()->action($this->organisation, array_merge(Shop::factory()->definition(), ['type' => ShopTypeEnum::B2B->value]));
    $website = LaunchWebsite::make()->action(StoreWebsite::make()->action($shop, Website::factory()->definition()));
    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    $this->artisan('website:switch_to_new_in_page', ['website' => $website->slug, '--replace' => ['new-arrivals']])->assertFailed();

    expect($website->refresh()->newInPage->state)->not->toBe(WebpageStateEnum::LIVE);
});

test('repair create system pages gives a fulfilment website no NEW IN page', function (Website $website) {
    $this->artisan('repair:create_system_pages', ['--website_id' => $website->id])->assertSuccessful();

    expect($website->refresh()->new_in_page_id)->toBeNull()
        ->and($website->loginPage)->not->toBeNull();
})->depends('launch fulfilment website from command');

test('retina login renders the iris login block only when that page is live', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);

    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain.'/app/login'));
    $request->merge(['website' => $website]);
    app()->instance('request', $request);
    Inertia\Inertia::setRootView('app-retina');

    $login = $website->refresh()->loginPage;
    expect($login)->not->toBeNull()
        ->and($login->state)->not->toBe(WebpageStateEnum::LIVE);

    $inertiaResponse = (new ShowRetinaLogin())->handle($request);
    $component       = new ReflectionProperty($inertiaResponse, 'component');
    $component->setAccessible(true);

    expect($inertiaResponse)->toBeInstanceOf(Inertia\Response::class)
        ->and($component->getValue($inertiaResponse))->toBe('Auth/RetinaLogin');

    $login->update(['state' => WebpageStateEnum::LIVE]);

    $liveResponse = (new ShowRetinaLogin())->handle($request);
    expect($liveResponse)->toBeInstanceOf(Illuminate\Http\Response::class)
        ->and($liveResponse->headers->get('X-AIKU-WEBSITE'))->toBe((string) $website->id);
})->depends('launch website');

test('retina shares the google client id the iris login block needs to show login with google', function (Website $website) {
    config()->set('services.google.client_id', 'test-google-client-id');

    $request = Request::create('https://'.$website->domain.'/app/login');
    $request->merge(['website' => $website]);
    $request->setLaravelSession(app('session.store'));
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', 'app/login', []))->name('retina.login'));

    $shared = (new App\Http\Middleware\HandleRetinaInertiaRequests())->share($request);

    expect(data_get($shared, 'iris.google.client_id'))->toBe('test-google-client-id');
})->depends('launch website');

test('retina register renders the iris register dashboard block only when that page is live', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);

    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain.'/app/register'));
    $request->merge(['website' => $website]);
    app()->instance('request', $request);
    Inertia\Inertia::setRootView('app-retina');

    $registerDashboard = $website->refresh()->registerDashboardPage;
    expect($registerDashboard)->not->toBeNull()
        ->and($registerDashboard->state)->not->toBe(WebpageStateEnum::LIVE);

    $inertiaResponse = (new ShowRetinaRegisterChooseMethod())->handle($request);
    $component       = new ReflectionProperty($inertiaResponse, 'component');
    $component->setAccessible(true);

    expect($inertiaResponse)->toBeInstanceOf(Inertia\Response::class)
        ->and($component->getValue($inertiaResponse))->toBe('Auth/RegisterSelectMethod');

    $registerDashboard->update(['state' => WebpageStateEnum::LIVE]);

    $liveResponse = (new ShowRetinaRegisterChooseMethod())->handle($request);
    expect($liveResponse)->toBeInstanceOf(Illuminate\Http\Response::class)
        ->and($liveResponse->headers->get('X-AIKU-WEBSITE'))->toBe((string) $website->id)
        ->and($liveResponse->headers->get('X-AIKU-WEBPAGE'))->toBe((string) $registerDashboard->id);

    $irisPath = ShowIrisWebpage::make()->handle('register-dashboard', [], $request);
    $redirect = ShowIrisWebpage::make()->htmlResponse($irisPath);
    expect($irisPath)->toBe('register-dashboard')
        ->and($redirect->getTargetUrl())->toEndWith('/app/register');
})->depends('launch website');

test('locked webpage rejects writes from other users, accepts owner and granted editor, and relocks after publish', function (Webpage $webpage) {
    $owner = $this->user;
    $other = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();

    $webpage = LockWebpage::make()->action($webpage, $owner, [
        'reason'  => 'Optimisation completed',
        'editors' => [['user_id' => $other->id, 'until_publish' => true]],
    ]);
    expect($webpage->isLocked())->toBeTrue()
        ->and($webpage->locked_by_user_id)->toBe($owner->id)
        ->and($webpage->canBeEditedBy($other))->toBeTrue();

    PublishWebpage::make()->action($webpage, ['publisher_id' => $other->id, 'publisher_type' => 'User'], strict: false);
    $webpage->refresh();
    expect($webpage->canBeEditedBy($other))->toBeFalse();

    actingAs($other);
    $this->patchJson(route('grp.models.webpage.update', $webpage->id), ['title' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('message');
    $this->postJson(route('grp.models.webpage.unlock', $webpage->id), ['reason' => 'x'])->assertStatus(403);
    expect($webpage->fresh()->title)->not->toBe('nope');

    actingAs($owner);
    $this->patchJson(route('grp.models.webpage.update', $webpage->id), ['title' => 'owner edit'])->assertSuccessful();
    expect($webpage->fresh()->title)->toBe('owner edit');

    $webpage = LockWebpage::make()->action($webpage->fresh(), $owner, [
        'reason'  => 'Optimisation completed',
        'editors' => [['user_id' => $other->id, 'until' => now()->subMinute()->toIso8601String()]],
    ]);
    expect($webpage->canBeEditedBy($other))->toBeFalse();

    $webpage = UnlockWebpage::make()->action($webpage, $owner, []);
    expect($webpage->isLocked())->toBeFalse()
        ->and($webpage->lock_data['previous_lock']['reason'])->toBe('Optimisation completed')
        ->and($webpage->canBeEditedBy($other))->toBeTrue();
})->depends('create webpage');

test('webpage page style is saved in settings, keeps other settings and reaches the workshop', function (Webpage $webpage) {
    $webpage = $webpage->fresh();
    $webpage->update(['settings' => array_merge($webpage->settings ?? [], ['webpage' => ['show_price' => true]])]);

    actingAs($this->user);

    $pageStyle = [
        'colors'      => ['text' => 'rgba(17, 24, 39, 1)', 'background' => null, 'primary' => 'rgba(234, 88, 12, 1)', 'button_text' => 'rgba(255, 255, 255, 1)'],
        'font_family' => "'Raleway', sans-serif",
        'button'      => ['radius' => 8],
        'spacing'     => ['vertical' => 24, 'horizontal' => null],
    ];

    $this->patchJson(route('grp.models.webpage.page_style.update', $webpage->id), ['page_style' => $pageStyle])->assertSuccessful();

    $webpage->refresh();
    expect($webpage->settings['page_style']['colors']['primary'])->toBe('rgba(234, 88, 12, 1)')
        ->and($webpage->settings['page_style']['font_family'])->toBe("'Raleway', sans-serif")
        ->and($webpage->settings['page_style']['button']['radius'])->toBe(8)
        ->and($webpage->settings['page_style']['spacing']['vertical'])->toBe(24)
        ->and($webpage->settings['webpage']['show_price'])->toBeTrue();

    $workshop = WebpageWorkshopResource::make($webpage)->getArray();
    expect($workshop['page_style']['colors']['text'])->toBe('rgba(17, 24, 39, 1)')
        ->and($workshop['update_page_style_route']['name'])->toBe('grp.models.webpage.page_style.update');

    $this->patchJson(route('grp.models.webpage.page_style.update', $webpage->id), ['page_style' => ['button' => ['radius' => 500]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('page_style.button.radius');
})->depends('create webpage');

test('page style writes only the sent style paths into the blocks of its own webpage', function (Website $website) {
    $webBlockType = $website->group->webBlockTypes()->where('code', 'text')->first();
    $webpage      = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $block        = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $webBlockType->id]);
    $otherWebpage = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $otherBlock   = StoreModelHasWebBlock::make()->action($otherWebpage, ['web_block_type_id' => $webBlockType->id]);

    $otherLayoutBefore = json_encode($otherBlock->webBlock->fresh()->layout);

    actingAs($this->user);

    $this->patchJson(route('grp.models.webpage.page_style.update', $webpage->id), [
        'page_style' => ['spacing' => ['vertical' => 40]],
        'web_blocks' => [
            [
                'id'      => $block->id,
                'changes' => [
                    ['path' => ['container', 'properties', 'padding', 'unit'], 'value' => 'px'],
                    ['path' => ['container', 'properties', 'padding', 'top'], 'value' => ['value' => 40]],
                ],
            ],
            [
                'id'      => $otherBlock->id,
                'changes' => [['path' => ['container', 'properties', 'padding', 'top'], 'value' => ['value' => 99]]],
            ],
        ],
    ])->assertSuccessful();

    $layout = json_decode(json_encode($block->webBlock->fresh()->layout), true);
    expect(data_get($layout, 'data.fieldValue.container.properties.padding.top.value'))->toBe(40)
        ->and(data_get($layout, 'data.fieldValue.container.properties.padding.unit'))->toBe('px')
        ->and(json_encode($otherBlock->webBlock->fresh()->layout))->toBe($otherLayoutBefore);

    $snapshotBlock = collect($webpage->fresh()->unpublishedSnapshot->layout['web_blocks'])->firstWhere('id', $block->id);
    expect(data_get($snapshotBlock, 'web_block.layout.data.fieldValue.container.properties.padding.top.value'))->toBe(40);

    $this->patchJson(route('grp.models.webpage.page_style.update', $webpage->id), [
        'page_style' => ['button' => ['radius' => null]],
        'web_blocks' => [['id' => $block->id, 'changes' => [['path' => ['*', 'padding'], 'value' => 1]]]],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('web_blocks.0.changes.0.path.0');
})->depends('create b2b website');

test('locked webpage stays editable for group admins and read only for other users', function (Webpage $webpage) {
    $owner    = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();
    $outsider = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();

    $webpage = LockWebpage::make()->action($webpage->fresh(), $owner, ['reason' => 'Protected by owner']);

    expect($this->user->hasRole('group-admin'))->toBeTrue()
        ->and($webpage->canBeEditedBy($this->user))->toBeTrue()
        ->and($webpage->canBeEditedBy($outsider))->toBeFalse();

    actingAs($this->user);

    $this->postJson(route('grp.models.webpage.lock', $webpage->id), ['reason' => 'Taking over the lock'])->assertForbidden();
    expect($webpage->fresh()->lock_data['reason'])->toBe('Protected by owner')
        ->and($webpage->canEditLockBy($this->user))->toBeFalse()
        ->and($webpage->canEditLockBy($owner))->toBeTrue()
        ->and($webpage->canEditLockBy($outsider))->toBeFalse();

    $this->postJson(route('grp.models.webpage.unlock', $webpage->id), ['reason' => 'Admin override'])->assertForbidden();
    $this->postJson(route('grp.models.webpage.edit_access.approve', $webpage->id), ['user_id' => $outsider->id, 'mode' => 'one_hour'])->assertForbidden();
    expect($webpage->fresh()->isLocked())->toBeTrue()
        ->and($webpage->canManageLockBy($this->user))->toBeFalse()
        ->and($webpage->canManageLockBy($owner))->toBeTrue();

    $workshopParameters = [$this->organisation->slug, $this->shop->slug, $webpage->website->slug, $webpage->slug];

    get(route('grp.org.shops.show.web.webpages.workshop', $workshopParameters))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Web/WebpageWorkshop')
            ->where('editable', true)
            ->where('lock.can_edit', true));

    get(route('grp.websites.webpage.preview', [$webpage->website->slug, $webpage->slug, 'organisation' => $this->organisation->slug, 'shop' => $this->shop->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('editable', true));

    get(route('grp.org.shops.show.web.webpages.edit', $workshopParameters))->assertOk();

    get(route('grp.org.shops.show.web.webpages.show', $workshopParameters))
        ->assertInertia(fn (AssertableInertia $page) => $page->where(
            'pageHead.actions',
            fn ($actions) => collect($actions)->contains(fn ($action) => str_ends_with($action['route']['name'] ?? '', '.edit'))
        ));

    actingAs($outsider);
    $this->postJson(route('grp.models.webpage.publish', $webpage->id), [])->assertStatus(422)->assertJsonValidationErrors('message');

    UnlockWebpage::make()->action($webpage, $owner, []);
})->depends('create webpage');

test('publishing a page from the workshop needs a mobile check of the draft that goes live', function (Webpage $webpage) {
    actingAs($this->user);
    $webpage  = $webpage->fresh();
    $publish  = fn (array $data = []) => $this->postJson(route('grp.models.webpage.publish', $webpage->id), $data);
    $checksum = hash('sha256', json_encode($webpage->unpublishedSnapshot->layout));
    $check    = fn (array $overrides = []) => ['mobile_check' => ['confirmed' => true, 'views' => ['logged_out', 'logged_in'], 'checksum' => $checksum, ...$overrides]];
    $liveId   = $webpage->live_snapshot_id;

    $publish()->assertStatus(422)->assertJsonValidationErrors('mobile_check');
    $publish($check(['confirmed' => false]))->assertStatus(422)->assertJsonValidationErrors('mobile_check.confirmed');
    $publish($check(['views' => ['logged_out']]))->assertStatus(422)->assertJsonValidationErrors('mobile_check');
    $publish($check(['checksum' => 'another version']))->assertStatus(422)->assertJsonValidationErrors('mobile_check');
    expect($webpage->fresh()->live_snapshot_id)->toBe($liveId);

    $publish($check())->assertSuccessful();
    $snapshot = $webpage->fresh()->liveSnapshot;
    expect($snapshot->id)->not->toBe($liveId)
        ->and($snapshot->mobile_checked_at)->not->toBeNull()
        ->and($snapshot->publisher_id)->toBe($this->user->id)
        ->and($snapshot->mobile_check_skip_reason)->toBeNull();
})->depends('create webpage');

test('only a supervisor publishes a page without the mobile check, and the reason is kept', function (Webpage $webpage) {
    $url    = route('grp.models.webpage.publish', $webpage->id);
    $editor = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();
    setPermissionsTeamId($this->organisation->group_id);
    $editor->givePermissionTo("web.$webpage->shop_id.edit");

    actingAs($editor);
    $this->postJson($url, ['mobile_check_skip_reason' => 'Wrong price on the front page'])->assertStatus(422)->assertJsonValidationErrors('mobile_check_skip_reason');

    actingAs($this->user);
    $this->postJson($url, ['mobile_check_skip_reason' => 'Wrong price on the front page'])->assertSuccessful();

    $snapshot = $webpage->fresh()->liveSnapshot;
    expect($snapshot->mobile_check_skip_reason)->toBe('Wrong price on the front page')
        ->and($snapshot->mobile_checked_at)->toBeNull();
})->depends('create webpage');

test('publishing the header from the workshop puts the checked draft live, not what the browser sent', function (Website $website) {
    actingAs($this->user);
    request()->setUserResolver(fn () => $this->user);
    AutosaveWebsiteMarginal::make()->action($website, 'header', ['layout' => ['header' => ['code' => 'checked-header']]]);
    $checksum = hash('sha256', json_encode($website->fresh()->unpublishedHeaderSnapshot->layout));
    $url      = route('grp.models.website.publish.header', $website->id);

    $this->postJson($url, ['layout' => ['header' => ['code' => 'stale-tab']]])->assertStatus(422)->assertJsonValidationErrors('mobile_check');
    $this->postJson($url, [
        'layout'       => ['header' => ['code' => 'stale-tab'], 'status' => true],
        'mobile_check' => ['confirmed' => true, 'views' => ['logged_out', 'logged_in'], 'checksum' => $checksum],
    ])->assertSuccessful();

    $snapshot = $website->fresh()->liveHeaderSnapshot;
    expect(data_get($snapshot->layout, 'header.code'))->toBe('checked-header')
        ->and($snapshot->mobile_checked_at)->not->toBeNull();

    $row = \App\Http\Resources\Web\SnapshotsResource::make($snapshot)->resolve();
    expect($row['mobile_checked_at'])->toEqual($snapshot->mobile_checked_at)
        ->and($row)->toHaveKey('mobile_check_skip_reason', null);
})->depends('launch website');

test('locked webpage edit access can be requested, allowed temporarily and declined', function (Webpage $webpage) {
    Notification::fake();
    Event::fake([BroadcastPersonalNotification::class]);

    $owner     = $this->user;
    $requester = StoreGuest::make()->action($this->organisation->group, array_merge(Guest::factory()->definition(), ['positions' => []]))->getUser();

    $webpage = LockWebpage::make()->action($webpage->fresh(), $owner, ['reason' => 'Final copy approved']);

    actingAs($requester);
    $this->postJson(route('grp.models.webpage.edit_access.request', $webpage->id), ['note' => 'Fix a typo'])->assertSuccessful();
    $webpage->refresh();
    expect($webpage->lock_data['requests'])->toHaveCount(1)
        ->and($webpage->lock_data['requests'][0]['user_id'])->toBe($requester->id)
        ->and($webpage->lock_data['requests'][0]['note'])->toBe('Fix a typo');
    Notification::assertSentTo($owner, WebpageEditAccessNotification::class);
    Event::assertDispatched(BroadcastPersonalNotification::class, fn (BroadcastPersonalNotification $event) => $event->userId === $owner->id);

    $this->postJson(route('grp.models.webpage.edit_access.approve', $webpage->id), ['user_id' => $requester->id, 'mode' => 'one_hour'])->assertForbidden();

    actingAs($owner);
    $this->postJson(route('grp.models.webpage.edit_access.approve', $webpage->id), ['user_id' => $requester->id, 'mode' => 'until_date'])
        ->assertStatus(422)->assertJsonValidationErrors('until');
    $this->postJson(route('grp.models.webpage.edit_access.approve', $webpage->id), ['user_id' => $requester->id, 'mode' => 'until_publish'])->assertSuccessful();
    $webpage->refresh();
    expect($webpage->lock_data['requests'])->toBeEmpty()
        ->and($webpage->canBeEditedBy($requester))->toBeTrue();
    Notification::assertSentTo($requester, WebpageEditAccessNotification::class);

    PublishWebpage::make()->action($webpage, ['publisher_id' => $requester->id, 'publisher_type' => 'User'], strict: false);
    expect($webpage->refresh()->canBeEditedBy($requester))->toBeFalse();

    $webpage = RequestWebpageEditAccess::make()->action($webpage, $requester, []);
    $webpage = ApproveWebpageEditAccess::make()->action($webpage, $owner, ['user_id' => $requester->id, 'mode' => 'one_hour']);
    expect($webpage->canBeEditedBy($requester))->toBeTrue();
    $this->travel(61)->minutes();
    expect($webpage->fresh()->canBeEditedBy($requester))->toBeFalse();
    $this->travelBack();

    $webpage = RequestWebpageEditAccess::make()->action($webpage->fresh(), $requester, []);
    $webpage = LockWebpage::make()->action($webpage, $owner, ['reason' => 'Final copy approved']);
    expect($webpage->lock_data['requests'])->toHaveCount(1);

    $webpage = DeclineWebpageEditAccess::make()->action($webpage, $owner, ['user_id' => $requester->id, 'message' => 'Copy is final, raise a ticket instead']);
    $requesterLock = GetWebpageLock::run($webpage, $requester);
    expect($webpage->lock_data['requests'])->toBeEmpty()
        ->and($webpage->canBeEditedBy($requester))->toBeFalse()
        ->and($requesterLock['has_requested_access'])->toBeFalse()
        ->and($requesterLock['declined_request']['message'])->toBe('Copy is final, raise a ticket instead')
        ->and($requesterLock['declined_request']['declined_by'])->toBe($owner->contact_name ?: $owner->username)
        ->and(GetWebpageLock::run($webpage, $owner)['declined_request'])->toBeNull();

    $webpage = RequestWebpageEditAccess::make()->action($webpage, $requester, []);
    expect(GetWebpageLock::run($webpage, $requester)['declined_request'])->toBeNull()
        ->and($webpage->lock_data['requests'])->toHaveCount(1);

    $webpage = DeclineWebpageEditAccess::make()->action($webpage, $owner, ['user_id' => $requester->id]);

    UnlockWebpage::make()->action($webpage, $owner, []);

    get(route('grp.org.shops.show.web.webpages.workshop', [$this->organisation->slug, $this->shop->slug, $webpage->website->slug, $webpage->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('editable', true));
})->depends('create webpage');

test('iris page render data is cached deflated and entries written before that still read', function () {
    config(['iris.cache.webpage.ttl' => 60]);
    $key = 'iris_webpage_cache_test_out_1';
    cache()->forget($key);

    $pageData = ['status' => 'ok', 'web_blocks' => array_fill(0, 200, ['type' => 'family', 'layout' => ['title' => 'Bath bombs']])];

    expect(ShowIrisWebpage::make()->rememberCompressed($key, fn () => $pageData))->toBe($pageData)
        ->and(cache()->get($key))->toBeString()
        ->and(strlen(cache()->get($key)))->toBeLessThan(strlen(serialize($pageData)) / 4)
        ->and(ShowIrisWebpage::make()->rememberCompressed($key, fn () => ['status' => 'rebuilt']))->toBe($pageData);

    cache()->put($key, ['status' => 'written before'], 60);
    expect(ShowIrisWebpage::make()->rememberCompressed($key, fn () => ['status' => 'rebuilt']))->toBe(['status' => 'written before']);

    cache()->put($key, 'not a deflated page', 60);
    expect(ShowIrisWebpage::make()->rememberCompressed($key, fn () => ['status' => 'rebuilt']))->toBe(['status' => 'rebuilt'])
        ->and(ShowIrisWebpage::make()->rememberCompressed($key, fn () => ['status' => 'again']))->toBe(['status' => 'rebuilt']);

    cache()->forget($key);
});

test('a catalogue webpage with no share image of its own shares the image of its product', function (array $catalogue) {
    Storage::fake('public');

    $product        = $catalogue['product'];
    $productWebpage = $catalogue['productWebpage'];

    expect(GetWebpageSeo::run($productWebpage)['share_image']['url'])->toBeNull();

    $fakeImage = UploadedFile::fake()->image('bath-bomb.jpg');
    SaveModelImages::run(
        model: $product,
        mediaData: [
            'path'         => Storage::disk('public')->path($fakeImage->store('photos', 'public')),
            'originalName' => $fakeImage->getClientOriginalName(),
        ],
        mediaScope: 'product_images',
        modelHasMediaData: ['scope' => 'photo']
    );
    $product->refresh();
    $productWebpage->refresh();

    $seo = GetWebpageSeo::run($productWebpage);

    expect($seo['share_image']['url'])->not->toBeNull()
        ->and($seo['share_image']['alt'])->toBe($seo['title'])
        ->and(ShowIrisWebpage::make()->getWebpageData($productWebpage->id, [], false)['webpage_img'])->not->toBeEmpty();

    $chosen = UpdateWebpage::make()->action($productWebpage, ['seo_image_url' => 'https://cdn.example.com/chosen.png', 'seo_image_alt' => 'Chosen by hand']);
    $chosenSeo = GetWebpageSeo::run($chosen);

    expect($chosenSeo['share_image']['url'])->toBe('https://cdn.example.com/chosen.png')
        ->and($chosenSeo['share_image']['alt'])->toBe('Chosen by hand');

    UpdateWebpage::make()->action($chosen, ['seo_image_url' => null]);
})->depends('create catalogue webpages');

test('the website sitemap is an index of sitemaps, and lists each product with its main image', function (Website $website, array $catalogue) {
    Storage::fake('public');

    $product        = $catalogue['product'];
    $productWebpage = $catalogue['productWebpage'];

    if (!$product->image_id) {
        $fakeImage = UploadedFile::fake()->image('bath-bomb.jpg');
        SaveModelImages::run(
            model: $product,
            mediaData: [
                'path'         => Storage::disk('public')->path($fakeImage->store('photos', 'public')),
                'originalName' => $fakeImage->getClientOriginalName(),
            ],
            mediaScope: 'product_images',
            modelHasMediaData: ['scope' => 'photo']
        );
        $product->refresh();
    }

    $originalState = $productWebpage->state;
    $productWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $productWebpage->refresh();

    SaveWebsiteSitemap::run($website);

    $imageUrl = ShortenWebsiteImageUrls::run(
        ['name' => $product->name, 'code' => $product->code, 'web_images' => null, 'image' => GetImgProxyUrl::run($product->image->getImage())],
        $website,
        $website->storefront->getCanonicalUrl()
    )['image'];

    $products = Storage::disk('local')->get("sitemaps/products_$website->id.xml");
    $index    = Storage::disk('local')->get("sitemaps/sitemap_$website->id.xml");

    expect($products)->toContain('<loc>'.e($productWebpage->canonical_url).'</loc>')
        ->toContain('<image:loc>'.e($imageUrl).'</image:loc>')
        ->and($index)->toContain('<sitemapindex')
        ->toContain('<sitemap>')
        ->toContain('/sitemaps/products.xml</loc>')
        ->not->toContain('<urlset');

    $productWebpage->update(['state' => $originalState]);
})->depends('launch website', 'create catalogue webpages');

test('a family edited after its page was published shows the edit as its sitemap lastmod', function (Website $website, array $catalogue) {
    $family        = $catalogue['family'];
    $familyWebpage = $catalogue['familyWebpage'];

    $originalState = $familyWebpage->state;
    $familyWebpage->update(['state' => WebpageStateEnum::LIVE]);
    $family->update(['state' => ProductCategoryStateEnum::ACTIVE]);

    $editedAt = now()->addDays(3)->startOfSecond();
    DB::table('product_categories')->where('id', $family->id)->update(['updated_at' => $editedAt]);

    SaveWebsiteSitemap::run($website);

    expect(Storage::disk('local')->get("sitemaps/families_$website->id.xml"))
        ->toContain('<loc>'.e($familyWebpage->fresh()->canonical_url).'</loc>')
        ->toContain('<lastmod>'.$editedAt->toAtomString().'</lastmod>');

    $familyWebpage->update(['state' => $originalState]);
})->depends('launch website', 'create catalogue webpages');

test('last 24 hours website hydrators stay unique until their delayed run has finished', function () {
    $dispatchDelay    = 900;
    $analyticsTimeout = config('horizon.defaults.analytics.timeout');

    foreach ([WebsiteHydrateNumberHitsLast24Hours::class, WebsiteHydrateNumberVisitorsLast24Hours::class] as $hydrator) {
        expect($hydrator::makeJob(1)->uniqueFor)->toBeGreaterThan($dispatchDelay + $analyticsTimeout);
    }
});


/*
 * Folded in from BlogAuthorTest, which restored the database in beforeEach after the app had booted,
 * so it wrote to the shared test database and collided with other runs.
 */
describe('blog authors', function () {
    beforeEach(function () {
        $this->website = createWebsite($this->shop);
    });

    test('a blog created by a user has that user as its author', function () {
        $this->user->update(['contact_name' => 'Jane Writer']);

        actingAs($this->user)
            ->post(route('grp.models.shop.blog_webpage.store', [$this->shop->id, $this->website->id]), [
                'code'     => 'first-post',
                'title'    => 'First post',
                'url'      => 'first-post',
                'sub_type' => WebpageSubTypeEnum::BLOG->value,
            ])
            ->assertRedirect();

        $webpage = Webpage::where('website_id', $this->website->id)->where('code', 'first-post')->firstOrFail();

        expect(blogWebpageAuthor($webpage))->toBe(['id' => $this->user->id, 'name' => 'Jane Writer']);
    });

    test('a blog author can be another user', function () {
        $otherUser = User::where('group_id', $this->shop->group_id)->where('id', '!=', $this->user->id)->first() ?? $this->user;

        $webpage = StoreWebpage::make()->action($this->website, array_merge(
            Webpage::factory()->definition(),
            [
                'type'      => WebpageTypeEnum::BLOG->value,
                'sub_type'  => WebpageSubTypeEnum::BLOG->value,
                'author_id' => $otherUser->id,
            ]
        ));

        expect(blogWebpageAuthor($webpage))->toBe([
            'id'   => $otherUser->id,
            'name' => $otherUser->contact_name ?: $otherUser->username,
        ]);
    });

    test('blog authors lists the users of the group by name', function () {
        $this->user->update(['contact_name' => 'Jane Writer']);

        actingAs($this->user)
            ->getJson(route('grp.json.shop.blog_authors', [$this->shop->slug, 'filter[global]' => 'Jane']))
            ->assertOk()
            ->assertJsonFragment(['id' => $this->user->id, 'name' => 'Jane Writer']);
    });
});

function blogWebpageAuthor(Webpage $webpage): ?array
{
    return json_decode(json_encode(data_get($webpage->webBlocks()->first()->layout, 'data.fieldValue.author')), true);
}

test('website write routes need the web edit permission of the shop, INI-073', function (Website $website) {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.models.') && is_string($route->getAction('uses')))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => (str_starts_with($action, 'App\\Actions\\Web\\') || str_starts_with($action, 'App\\Actions\\Helpers\\Snapshot\\')) && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    $shop    = $website->shop;
    $webpage = $website->webpages()->firstOrFail();
    $title   = $webpage->title;

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["web.{$shop->id}.view", "products.{$shop->id}.edit"]);
        Pest\Laravel\patch(route('grp.models.website.autosave.header', $website->id), ['layout' => ['blocks' => []]])->assertForbidden();
        Pest\Laravel\post(route('grp.models.website.publish.header', $website->id), ['layout' => ['blocks' => []]])->assertForbidden();
        Pest\Laravel\patch(route('grp.models.webpage.update', $webpage->id), ['title' => 'Changed without permission'])->assertForbidden();
        Pest\Laravel\patch(route('grp.models.webpage.delete', $webpage->id))->assertForbidden();
        expect($webpage->refresh()->title)->toBe($title)
            ->and($webpage->trashed())->toBeFalse();

        $workshopButtons = fn () => collect(
            Pest\Laravel\get(route('grp.org.shops.show.web.websites.workshop', [$shop->organisation->slug, $shop->slug, $website->slug]))
                ->assertOk()->viewData('page')['props']['pageHead']['actions']
        )->filter()->pluck('label')->all();
        expect($workshopButtons())->not->toContain(__('Publish'));

        actingAsUserWithOnlyPermissions($this->user, ["web.{$shop->id}.edit"]);
        expect($workshopButtons())->toContain(__('Publish'));
        Pest\Laravel\patch(route('grp.models.website.autosave.header', $website->id), ['layout' => ['blocks' => []]])->assertRedirect()->assertSessionHasNoErrors();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }
})->depends('launch website');

test('website and webpage varnish purges need the web edit permission of the shop, INI-076', function (Website $website) {
    Config::set('iris.cache.varnish', false);
    $shop    = $website->shop;
    $webpage = $website->webpages()->firstOrFail();

    $originalRoles       = $this->user->roles->pluck('name')->toArray();
    $originalPermissions = $this->user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($this->user, ["web.{$shop->id}.view"]);
        get(route('grp.varnish.website', $website->slug))->assertForbidden();
        get(route('grp.varnish.webpage', $webpage->slug))->assertForbidden();

        actingAsUserWithOnlyPermissions($this->user, ["web.{$shop->id}.edit"]);
        get(route('grp.varnish.website', $website->slug))->assertOk();
        get(route('grp.varnish.webpage', $webpage->slug))->assertOk();
    } finally {
        setPermissionsTeamId($this->user->group_id);
        $this->user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($this->user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($this->user);
    }

    expect(app('router')->getRoutes()->getByName('grp.models.translate')->methods())->toBe(['POST'])
        ->and(Route::has('grp.profile.update'))->toBeFalse();
})->depends('launch website');

test('a browser that starts a new visitor on every page is dropped after 60 in an hour', function (Webpage $webpage) {
    Queue::fake();
    $website   = $webpage->website;
    $userAgent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36';
    $ip        = '203.0.113.'.random_int(1, 254);
    $visitors  = fn () => DB::table('website_visitors')->where('website_id', $website->id)->where('user_agent', $userAgent)->count();
    $before    = $visitors();
    $track     = fn (string $ip) => ProcessWebsiteVisitorTracking::run(
        'flood-'.Str::random(16),
        $website,
        null,
        $userAgent,
        $ip,
        'https://'.$website->domain.'/',
        'https://www.google.com/',
        ['GB', null, null, null, null],
    );

    foreach (range(1, ProcessWebsiteVisitorTracking::MAX_NEW_VISITORS_PER_HOUR + 5) as $ignored) {
        $track($ip);
    }
    $track('198.51.100.'.random_int(1, 254));

    expect($visitors() - $before)->toBe(ProcessWebsiteVisitorTracking::MAX_NEW_VISITORS_PER_HOUR + 1);
})->depends('create webpage');

test('store website page view looks an unknown path up once, then remembers there is no webpage', function (Webpage $webpage) {
    $website = $webpage->website;
    $visitorId = DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => now(),
        'last_seen_at'    => now(),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);
    $visitor = \App\Models\Web\WebsiteVisitor::find($visitorId);

    $unknownUrl = 'https://test/no-such-page-'.Str::random(8);

    DB::enableQueryLog();
    StoreWebsitePageView::make()->handle($visitor, $website, $unknownUrl);
    StoreWebsitePageView::make()->handle($visitor, $website, $unknownUrl);
    $lookups = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'substring(canonical_url'));
    DB::disableQueryLog();

    expect($lookups)->toHaveCount(1);
})->depends('create webpage');

test('website json lookups answer staff of the shop and refuse staff from elsewhere, INI-076', function (Website $website) {
    $shop     = $website->shop;
    $webpage  = $website->webpages()->firstOrFail();
    $template = \App\Models\Web\WebLayoutTemplate::create([
        'name'     => 'Json permissions template',
        'scope'    => 'Webpage',
        'type'     => $webpage->type->value,
        'sub_type' => $webpage->sub_type->value,
        'blocks'   => [['type' => 'overview-1']],
    ]);

    $routes = [
        route('grp.json.webpages_for_workshop_select', $website),
        route('grp.json.announcement_active.index', $website),
        route('grp.json.announcement_simulation.index', $website),
        route('grp.json.template_layouts.index', $webpage->id),
        route('grp.json.template_layouts.detail', [$webpage->id, $template->id]),
        route('grp.json.shop.products.no-webpage', $shop->id),
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ['goods.view']);
    foreach ($routes as $url) {
        getJson($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["web.$shop->id.view"]);
    foreach ($routes as $url) {
        getJson($url)->assertOk();
    }
})->depends('launch website');

test('banner and redirect create pages need web edit of the shop, and webpage and redirect exports web view, INI-076', function (Website $website) {
    $shop    = $website->shop;
    $webpage = $website->webpages()->firstOrFail();
    $params  = [$shop->organisation->slug, $shop->slug, $website->slug];

    $createPages = [
        route('grp.org.shops.show.web.banners.create', $params),
        route('grp.org.shops.show.web.webpages.redirect.create', [...$params, $webpage->slug]),
    ];
    $exports = [
        route('grp.org.shops.show.web.webpages.export', [...$params, 'type' => 'csv']),
        route('grp.org.shops.show.web.redirect.export', [...$params, 'type' => 'csv']),
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$shop->organisation_id}.view"]);
    foreach ([...$createPages, ...$exports] as $url) {
        get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["web.$shop->id.view"]);
    foreach ($createPages as $url) {
        get($url)->assertForbidden();
    }
    foreach ($exports as $url) {
        get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["web.$shop->id.view", "web.$shop->id.edit"]);
    foreach ($createPages as $url) {
        get($url)->assertOk();
    }
})->depends('launch website');

test('header, footer, sidebar and website previews answer web staff of the website shop, INI-076', function (Website $website) {
    $shop    = $website->shop;
    $webpage = $website->webpages()->firstOrFail();
    $routes  = [
        route('grp.websites.header.preview', $website->slug),
        route('grp.websites.footer.preview', $website->slug),
        route('grp.websites.sidebar.preview', $website->slug),
        route('grp.websites.preview', [$website->slug, $webpage->slug]),
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $shop->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.{$shop->organisation_id}.view"]);
    foreach ($routes as $url) {
        get($url)->assertForbidden();
    }

    foreach (["web.$shop->id.view", "web.$shop->id.edit"] as $permission) {
        actingAsUserWithOnlyPermissions($user, [$permission]);
        get($routes[1])->assertOk();
        foreach ($routes as $url) {
            expect(get($url)->status())->not->toBe(403);
        }
    }
})->depends('launch website');

test('rechecking external links marks a link that is not a url as an error and still checks the rest', function () {
    Http::fake(['*' => Http::response('ok')]);

    $notAUrl = StoreExternalLink::make()->action($this->organisation->group, ['url' => 'aromatherapy body lotion '.Str::random(6), 'status' => '200']);
    $url     = StoreExternalLink::make()->action($this->organisation->group, ['url' => 'https://example.com/'.Str::random(6), 'status' => 'error']);

    \App\Actions\Web\ExternalLink\RecheckExternalLinkStatuses::run();

    expect($notAUrl->refresh()->status)->toBe('error')
        ->and($url->refresh()->status)->toBe('200');
});

test('UI website languages tab shows each website language of a dropshipping shop, preview ones marked', function (Website $website) {
    $original = DB::table('shops')->where('id', $this->shop->id)->first(['type', 'settings']);
    $preview  = \App\Models\Helpers\Language::where('id', '!=', $this->shop->language_id)->whereIn('code', ['de', 'fr', 'es'])->orderBy('code')->first();
    $settings = json_decode($original->settings ?? '{}', true) ?: [];

    $page = function (array $query = []) use ($website): array {
        $response = get(route('grp.org.shops.show.web.websites.show', array_merge([$this->organisation->slug, $this->shop->slug, $website->slug], $query)))->assertOk();

        return $response->original->getData()['page']['props'];
    };

    try {
        expect($page()['tabs']['navigation'])->not->toHaveKey('languages');

        DB::table('shops')->where('id', $this->shop->id)->update([
            'type'     => ShopTypeEnum::DROPSHIPPING->value,
            'settings' => json_encode(array_merge($settings, ['preview_languages' => [$preview->id]])),
        ]);
        \Illuminate\Support\Facades\Cache::tags(["dashboard-shop-{$this->shop->id}"])->flush();

        $props = $page(['tab' => 'languages']);
        $rows  = collect($props['languages']['data'])->keyBy('code');

        expect($props['tabs']['navigation'])->toHaveKey('languages')
            ->and($rows[$this->shop->language->code]['is_main'])->toBeTrue()
            ->and($rows[$preview->code]['is_preview'])->toBeTrue()
            ->and($rows[$preview->code]['customers_route']['parameters']['filter[language]'])->toBe($preview->code);
    } finally {
        DB::table('shops')->where('id', $this->shop->id)->update(['type' => $original->type, 'settings' => $original->settings]);
    }
})->depends('launch website');

test('workshop web blocks stay a list when a block is dropped, so the editor can read them', function (Website $website) {
    $reader = new class () {
        use \App\Actions\Web\Webpage\WithGetWebpageWebBlocks;
    };

    $webBlocks = $reader->getWebBlocks($website->storefront, [
        ['type' => 'families-4', 'web_block' => ['layout' => ['data' => ['fieldValue' => []]]]],
        ['type' => 'text', 'web_block' => ['layout' => ['data' => ['fieldValue' => ['value' => 'kept']]]]],
    ]);

    expect(array_is_list($webBlocks))->toBeTrue()
        ->and($webBlocks)->toHaveCount(1)
        ->and($webBlocks[0]['type'])->toBe('text');
})->depends('create b2b website');

test('while Vimeo videos are switched off staff cannot give a workshop block a new Vimeo video, but can keep the saved one and the page\'s own catalogue video', function (Website $website) {
    $webpage   = StoreWebpage::make()->action($website->storefront, Webpage::factory()->definition());
    $videoType = $webpage->group->webBlockTypes()->where('code', 'video-1')->first() ?? $webpage->group->webBlockTypes()->first();
    $layout    = fn (string $embed) => ['data' => ['fieldValue' => ['video' => ['video_setup' => ['by_url' => false, 'source' => null, 'embed_code' => $embed]]]]];
    $saved     = '<iframe src="https://player.vimeo.com/video/111222333"></iframe>';

    $block = StoreModelHasWebBlock::make()->action($webpage, ['web_block_type_id' => $videoType->id, 'layout' => $layout($saved)]);
    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($webpage->group, ['allow_vimeo_videos' => false]);

    $newVimeo = ['layout' => $layout('<iframe src="https://player.vimeo.com/video/444555666"></iframe>')];
    expect(fn () => \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, $newVimeo))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Vimeo videos are no longer used. Upload the video instead.');

    \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, ['layout' => array_merge_recursive($layout($saved), ['data' => ['fieldValue' => ['title' => 'Edited']]])]);
    \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, ['show' => true]);

    expect(fn () => \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, ['layout' => ['moved' => 'https://vimeo.com/777888999']]))->toThrow(\Illuminate\Validation\ValidationException::class);
    \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, ['layout' => ['moved' => 'https://vimeo.com/111222333']]);

    $webpage->setRelation('model', new \App\Models\Catalogue\ProductCategory(['desc_video_url' => 'https://player.vimeo.com/video/444555666']));
    \App\Actions\Helpers\Video\VimeoVideos::rejectNewOnWebpage($webpage, $newVimeo);

    $block = UpdateModelHasWebBlocks::make()->action($block, $newVimeo);
    expect(\App\Actions\Helpers\Video\VimeoVideos::ids($block->webBlock->layout))->toBe(['444555666']);
})->depends('create b2b website');

test('while Vimeo videos are switched off a banner slide cannot be given a new Vimeo video, but our own video saves and publishes', function (Website $website) {
    $banner = StoreBanner::make()->action($website, ['name' => 'vimeo-guard', 'type' => BannerTypeEnum::LANDSCAPE, 'ratio' => '16/9']);
    \App\Actions\SysAdmin\Group\UpdateGroupSettings::make()->action($website->group, ['allow_vimeo_videos' => false]);
    $layout = fn (string $video) => ['type' => 'landscape', 'delay' => 5000, 'common' => [], 'navigation' => [], 'components' => [
        ['ulid' => '01KCDV0000000000000000000B', 'layout' => ['video' => ['desktop' => $video]], 'visibility' => true],
    ]];
    $ours = 'https://v.awreels.com/v/'.md5('banner').'.mp4';

    patch(route('grp.models.banner.layout.update', $banner->id), $layout('https://vimeo.com/444555666'))
        ->assertSessionHasErrors(['layout' => 'Vimeo videos are no longer used. Upload the video instead.']);
    patch(route('grp.models.banner.publish', $banner->id), $layout('https://vimeo.com/manage/videos/444555666'))
        ->assertSessionHasErrors(['layout' => 'Vimeo videos are no longer used. Upload the video instead.']);

    patch(route('grp.models.banner.layout.update', $banner->id), $layout($ours))->assertSessionHasNoErrors();
    expect(data_get($banner->refresh()->compiled_layout, 'components.0.layout.video.desktop'))->toBe($ours);
})->depends('create b2b website');

test('storefront json links product images on the website domain, not on the media host', function (Website $website, array $catalogue) {
    Storage::fake('public');
    config(['img-proxy.base_url' => 'https://media.example.test']);

    $product = $catalogue['product'];
    if (!$product->image_id) {
        $fakeImage = UploadedFile::fake()->image('bath-bomb.jpg');
        SaveModelImages::run(
            model: $product,
            mediaData: [
                'path'         => Storage::disk('public')->path($fakeImage->store('photos', 'public')),
                'originalName' => $fakeImage->getClientOriginalName(),
            ],
            mediaScope: 'product_images',
            modelHasMediaData: ['scope' => 'photo']
        );
        $product->refresh();
    }

    $originalSettings  = $website->settings;
    $website->settings = array_merge($website->settings ?? [], ['short_image_urls' => true]);

    $imageUrl = GetImgProxyUrl::run($product->image->getImage());
    expect($imageUrl)->toStartWith('https://media.example.test/');

    $request = Request::create('https://shop.example.test/json/product-category/1/in-stock-products');
    $request->merge(['website' => $website]);

    $response = new App\Http\Middleware\ShortenIrisJsonImageUrls()->handle(
        $request,
        fn () => new Illuminate\Http\JsonResponse(['data' => [['name' => $product->name, 'code' => $product->code, 'web_images' => ['main' => ['gallery' => ['original' => $imageUrl]]]]]])
    );

    $json = $response->getContent();
    expect($json)->not->toContain('media.example.test')
        ->and($response->getData(true)['data'][0]['web_images']['main']['gallery']['original'])->toStartWith('https://shop.example.test/i/');

    $website->settings = $originalSettings;
})->depends('launch website', 'create catalogue webpages');

function abTestIrisRequest(Website $website, ?string $arm, bool $loggedIn = false): ActionRequest
{
    $request = ActionRequest::createFrom(Request::create('https://'.$website->domain));
    $request->merge(['website' => $website]);
    $request->headers->set('X-Logged-Status', $loggedIn ? 'In' : 'Out');
    if ($arm) {
        $request->headers->set('X-Aiku-Ab', $arm);
    }

    return $request;
}

test('a/b test splits a page between versions at the edge and serves each arm its own layout (HELP-5338)', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);
    $website->storefront->update(['canonical_url' => 'https://'.$website->domain]);
    $website->update(['cloudflare_zone_id' => 'zone-ab', 'cloudflare_token' => encrypt('token-ab')]);

    $versionPage = StoreWebpage::make()->action($website->storefront, array_merge(Webpage::factory()->definition(), ['sub_type' => WebpageSubTypeEnum::ADS_TESTING->value]));
    $versionPage->update(['published_layout' => ['web_blocks' => [[
        'type'       => 'text',
        'show'       => true,
        'visibility' => ['in' => true, 'out' => true],
        'web_block'  => ['layout' => ['data' => ['fieldValue' => ['value' => 'Big hand made banner']]]],
    ]]]]);

    $otherRule = ['action' => 'rewrite', 'description' => 'aiku iris: drop the tracking parameters', 'enabled' => true, 'expression' => 'true', 'action_parameters' => ['uri' => ['query' => ['expression' => 'remove_query_args(http.request.uri.query, "gclid")']]]];
    Http::fake([
        'api.cloudflare.com/*' => fn ($request) => $request->method() === 'GET'
            ? Http::response(['result' => ['rules' => [$otherRule]]])
            : Http::response(['success' => true]),
    ]);

    expect(fn () => StoreWebpageAbTest::make()->action($website, [
        'name'       => 'Homepage banner',
        'webpage_id' => $website->storefront_id,
        'variants'   => [
            ['label' => 'Current', 'traffic_percent' => 60],
            ['label' => 'Big banner', 'traffic_percent' => 50, 'source_webpage_id' => $versionPage->id],
        ],
    ]))->toThrow(ValidationException::class);

    $test = StoreWebpageAbTest::make()->action($website, [
        'name'       => 'Homepage banner',
        'webpage_id' => $website->storefront_id,
        'variants'   => [
            ['label' => 'Current', 'traffic_percent' => 50],
            ['label' => 'Big banner', 'traffic_percent' => 50, 'source_webpage_id' => $versionPage->id],
        ],
    ]);

    expect($test->state)->toBe(WebpageAbTestStateEnum::DRAFT)
        ->and(ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, $test->id.'-b')))->not->toHaveKey('ab_test');

    $blankLayout = $versionPage->published_layout;
    $versionPage->update(['published_layout' => []]);
    expect(fn () => StartWebpageAbTest::make()->handle($test))->toThrow(ValidationException::class)
        ->and($test->refresh()->state)->toBe(WebpageAbTestStateEnum::DRAFT);
    $versionPage->update(['published_layout' => $blankLayout]);

    app()->detectEnvironment(fn () => 'staging');
    $refusal = rescue(fn () => StartWebpageAbTest::make()->handle($test), fn ($exception) => $exception, false);
    app()->detectEnvironment(fn () => 'testing');
    expect($refusal)->toBeInstanceOf(ValidationException::class)
        ->and($refusal->getMessage())->toBe('Visitors are split only on the live websites, never from a local or staging copy.')
        ->and($test->refresh()->state)->toBe(WebpageAbTestStateEnum::DRAFT);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.cloudflare.com'));

    $test = StartWebpageAbTest::make()->handle($test);
    expect($test->state)->toBe(WebpageAbTestStateEnum::RUNNING);

    Http::assertSent(function ($request) use ($test) {
        if ($request->method() !== 'PUT') {
            return false;
        }
        $rules = $request->data()['rules'];
        $armB  = $rules[2] ?? [];

        return count($rules) === 3
            && $rules[0]['description'] === 'aiku iris: drop the tracking parameters'
            && str_contains($armB['expression'], 'http.cookie contains "iris_ab_'.$test->id.'=b"')
            && str_contains($armB['expression'], 'not http.cookie contains "iris_ab_'.$test->id.'="')
            && str_contains($armB['expression'], 'hash_in_range(0, 100, cf.random_seed) in {50..99}')
            && str_contains($armB['expression'], 'not http.cookie contains "iris_vua"')
            && str_contains($armB['action_parameters']['uri']['query']['expression'], '"aiku_ab"), "&aiku_ab='.$test->id.'-b")');
    });

    $armB = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, $test->id.'-b'));
    $armA = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, $test->id.'-a'));
    $loggedIn = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, $test->id.'-b', loggedIn: true));
    $other = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, ($test->id + 1).'-b'));
    $arrayRequest = ActionRequest::createFrom(Request::create('https://'.$website->domain.'/?aiku_ab[]=1'));
    $arrayRequest->merge(['website' => $website]);
    $arrayRequest->headers->set('X-Logged-Status', 'Out');
    expect(ShowIrisWebpage::make()->handle(null, [], $arrayRequest))->not->toHaveKey('ab_test');

    expect($armB['ab_test'])->toBe(['id' => $test->id, 'variant' => 'b'])
        ->and(json_encode($armB['web_blocks']))->toContain('Big hand made banner')
        ->and($armA['ab_test'])->toBe(['id' => $test->id, 'variant' => 'a'])
        ->and(json_encode($armA['web_blocks']))->not->toContain('Big hand made banner')
        ->and($loggedIn)->not->toHaveKey('ab_test')
        ->and(json_encode($loggedIn['web_blocks']))->not->toContain('Big hand made banner')
        ->and($other)->not->toHaveKey('ab_test');

    app()->detectEnvironment(fn () => 'staging');
    $refusal = rescue(fn () => StopWebpageAbTest::make()->handle($test), fn ($exception) => $exception, false);
    app()->detectEnvironment(fn () => 'testing');
    expect($refusal)->toBeInstanceOf(ValidationException::class)
        ->and($refusal->getMessage())->toBe('Visitors are split only on the live websites, never from a local or staging copy.')
        ->and($test->refresh()->state)->toBe(WebpageAbTestStateEnum::RUNNING);

    $test = StopWebpageAbTest::make()->handle($test, ['winner_variant_id' => $test->variants->firstWhere('code', 'b')->id]);

    expect($test->state)->toBe(WebpageAbTestStateEnum::STOPPED)
        ->and($test->winnerVariant->code)->toBe('b')
        ->and(GetRunningWebpageAbTest::run($website->storefront_id))->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && count($request->data()['rules']) === 1);

    return $test;
})->depends('launch website');

test('a/b test keeps the arm a visitor first saw, their clicks and their sign-up, and calls a winner only after enough days and visitors (HELP-5338)', function (WebpageAbTest $stoppedTest) {
    $website = $stoppedTest->website;
    Http::fake(['api.cloudflare.com/*' => fn ($request) => $request->method() === 'GET' ? Http::response(['result' => ['rules' => []]]) : Http::response(['success' => true])]);

    $test = StartWebpageAbTest::make()->handle(StoreWebpageAbTest::make()->action($website, [
        'name'       => 'Homepage banner, second run',
        'webpage_id' => $stoppedTest->webpage_id,
        'variants'   => [
            ['label' => 'Current', 'traffic_percent' => 50],
            ['label' => 'Big banner', 'traffic_percent' => 50, 'source_webpage_id' => $stoppedTest->variants->firstWhere('code', 'b')->source_webpage_id],
        ],
    ]));
    $test->update(['started_at' => now()->subDays(3), 'minimum_new_visitors_per_variant' => 2]);

    $visitor = WebsiteVisitor::create([
        'group_id' => $website->group_id, 'organisation_id' => $website->organisation_id, 'shop_id' => $website->shop_id, 'website_id' => $website->id,
        'session_id' => 'ab-session', 'visitor_hash' => 'ab-hash', 'device_type' => 'Smartphone', 'os' => 'Android', 'browser' => 'Chrome', 'user_agent' => 'Mozilla/5.0 Mobile',
        'ip_hash' => 'ab-ip', 'first_seen_at' => now(), 'last_seen_at' => now(), 'is_new_visitor' => true,
    ]);
    $uuid = (string) Str::uuid();

    $exposure = RecordWebpageAbTestExposure::run($visitor, $uuid, ['id' => $test->id, 'variant' => 'b']);
    RecordWebpageAbTestExposure::run($visitor, $uuid, ['id' => $test->id, 'variant' => 'a']);
    expect(RecordWebpageAbTestExposure::run($visitor, $uuid, ['id' => $stoppedTest->id, 'variant' => 'a']))->toBeNull()
        ->and($exposure->refresh()->variant->code)->toBe('b')
        ->and($exposure->device_class->value)->toBe('mobile')
        ->and($test->exposures()->count())->toBe(1);

    RecordWebpageAbTestClicks::run($uuid, $test->id, ['0:auto-banner' => 2, 'bad key' => 5, '1:text' => 1]);
    expect($exposure->refresh()->number_clicks)->toBe(3)
        ->and($exposure->clicks)->toEqualCanonicalizing(['0:auto-banner' => 2, '1:text' => 1]);

    $webUser = createWebUser(createCustomer($website->shop));
    expect(LinkWebpageAbTestExposuresToWebUser::run($uuid, $webUser->id))->toBe(1)
        ->and(LinkWebpageAbTestExposuresToWebUser::run($uuid, $webUser->id))->toBe(0);

    $results = GetWebpageAbTestResults::run($test->refresh());
    expect($results['mobile']['variants'][1]['visitors'])->toBe(1)
        ->and($results['desktop']['variants'][1]['visitors'])->toBe(0)
        ->and($results['all']['verdict']['status'])->toBe('collecting')
        ->and($results['all']['verdict']['days_left'])->toBe(25);

    $verdict = GetWebpageAbTestResults::make();
    $test->started_at = now()->subDays(30);
    $test->minimum_new_visitors_per_variant = 500;
    $variants = [
        ['code' => 'a', 'is_control' => true, 'registrations' => 18, 'new_visitors' => 500],
        ['code' => 'b', 'is_control' => false, 'registrations' => 39, 'new_visitors' => 500],
    ];
    expect($verdict->verdict($test, $variants)['status'])->toBe('winner')
        ->and($verdict->verdict($test, $variants)['winner_code'])->toBe('b')
        ->and($verdict->verdict($test, [$variants[0], [...$variants[1], 'registrations' => 22]])['status'])->toBe('no_difference')
        ->and($verdict->verdict($test, [$variants[0], [...$variants[1], 'new_visitors' => 300]])['status'])->toBe('collecting');
})->depends('a/b test splits a page between versions at the edge and serves each arm its own layout (HELP-5338)');

test('automatic homepage banner takes over hand made banners nobody changed for 7 days, until the webmaster confirms them (HELP-5338)', function (Website $website) {
    config()->set('iris.cache.webpage_path.ttl', 0);
    config()->set('iris.cache.webpage.ttl', 0);
    Queue::fake();

    WebpageAbTest::where('webpage_id', $website->storefront_id)->update(['state' => WebpageAbTestStateEnum::STOPPED]);
    GetRunningWebpageAbTest::forget($website->storefront_id);

    [, $product] = createProduct($website->shop);
    $family = $product->family;
    $familyWebpage = $family->webpage ?? StoreProductCategoryWebpage::make()->action($family);
    $familyWebpage->update(['state' => WebpageStateEnum::LIVE]);

    WebsiteFeaturedLine::create([
        'website_id' => $website->id, 'product_category_id' => $family->id, 'audience' => WebsiteFeaturedLineAudienceEnum::LOGGED_OUT,
        'reason' => WebsiteFeaturedLineReasonEnum::TRENDING, 'position' => 0,
    ]);

    $storefront = $website->storefront;
    $layout     = $storefront->published_layout;
    $bannerBlock = [
        'type'       => 'banner',
        'show'       => true,
        'visibility' => ['in' => true, 'out' => true],
        'web_block'  => ['layout' => ['data' => ['fieldValue' => ['banner_id' => 999999]]]],
    ];
    $layout['web_blocks'] = [$bannerBlock, $bannerBlock];
    $storefront->update(['published_layout' => $layout]);
    $storefront->liveSnapshot?->update(['published_at' => now()->subDays(8)]);

    CheckWebsiteHomepageBanners::run($website);
    expect(GetWebsiteHomepageBannerState::isAutomatic($website->refresh(), WebsiteFeaturedLineAudienceEnum::LOGGED_OUT))->toBeFalse();

    $settings = $website->settings;
    data_set($settings, 'homepage_banners.out.watched_since', now()->subDays(8)->toIso8601String());
    data_set($settings, 'homepage_banners.in.watched_since', now()->subDays(8)->toIso8601String());
    $website->update(['settings' => $settings]);

    $lines = GetWebsiteFeaturedLines::run($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT);
    expect($lines)->toHaveCount(1)
        ->and($lines[0]['code'])->toBe($family->code)
        ->and(GetWebsiteHomepageBannerState::run($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT)['is_stale'])->toBeTrue();

    CheckWebsiteHomepageBanners::run($website);
    $website->refresh();

    $loggedOut = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, null));
    $loggedIn  = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, null, loggedIn: true));

    expect(GetWebsiteHomepageBannerState::isAutomatic($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT))->toBeTrue()
        ->and(GetWebsiteHomepageBannerState::isAutomatic($website, WebsiteFeaturedLineAudienceEnum::LOGGED_IN))->toBeFalse()
        ->and(collect($loggedOut['web_blocks'])->pluck('type')->values()->all())->toBe(['auto-banner'])
        ->and(collect($loggedIn['web_blocks'])->pluck('type')->all())->toContain('banner')
        ->and(DB::table('staff_tasks')->where('data->kind', CheckWebsiteHomepageBanners::TASK_KIND)->where('data->website_id', $website->id)->count())->toBe(1);

    CheckWebsiteHomepageBanners::run($website);
    expect(DB::table('staff_tasks')->where('data->kind', CheckWebsiteHomepageBanners::TASK_KIND)->where('data->website_id', $website->id)->count())->toBe(1);

    $runningTest = WebpageAbTest::create([
        'group_id' => $website->group_id, 'organisation_id' => $website->organisation_id, 'shop_id' => $website->shop_id, 'website_id' => $website->id,
        'webpage_id' => $website->storefront_id, 'name' => 'Banner test', 'state' => WebpageAbTestStateEnum::RUNNING, 'started_at' => now(),
    ]);
    GetRunningWebpageAbTest::forget($website->storefront_id);
    $duringTest = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, null));
    expect(collect($duringTest['web_blocks'])->pluck('type')->all())->not->toContain('auto-banner');
    $runningTest->delete();
    GetRunningWebpageAbTest::forget($website->storefront_id);

    ConfirmWebsiteHomepageBanners::make()->handle($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT);
    $website->refresh();
    $loggedOut = ShowIrisWebpage::make()->handle(null, [], abTestIrisRequest($website, null));

    expect(GetWebsiteHomepageBannerState::isAutomatic($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT))->toBeFalse()
        ->and(GetWebsiteHomepageBannerState::run($website, WebsiteFeaturedLineAudienceEnum::LOGGED_OUT)['is_stale'])->toBeFalse()
        ->and(collect($loggedOut['web_blocks'])->pluck('type')->all())->toContain('banner')
        ->and(DB::table('staff_tasks')->where('data->kind', CheckWebsiteHomepageBanners::TASK_KIND)->where('data->website_id', $website->id)->where('status', 'done')->count())->toBe(1);
})->depends('launch website');

test('bot detection answers a boolean when its cached answer is missing or unusable', function () {
    $human = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
    $bot   = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    Cache::put('bot_detection_v1:'.md5($human), 'stale', 60);

    expect(\App\Actions\Web\WebsiteVisitor\IsBot::run($human))->toBeFalse()
        ->and(\App\Actions\Web\WebsiteVisitor\IsBot::run($human))->toBeFalse()
        ->and(\App\Actions\Web\WebsiteVisitor\IsBot::run($bot))->toBeTrue()
        ->and(\App\Actions\Web\WebsiteVisitor\IsBot::run($bot))->toBeTrue();
});

test('the hits of the last 24 hours are decided by the moment of the view, also when its date is a day behind', function () {
    $website   = createWebsite($this->shop);
    $website->webStats()->firstOrCreate();
    $visitorId = DB::table('website_visitors')->insertGetId([
        'group_id'        => $this->shop->group_id,
        'organisation_id' => $this->shop->organisation_id,
        'shop_id'         => $this->shop->id,
        'website_id'      => $website->id,
        'session_id'      => 'sess-'.Str::random(10),
        'visitor_hash'    => Str::random(16),
        'device_type'     => 'desktop',
        'os'              => 'linux',
        'browser'         => 'firefox',
        'user_agent'      => 'test-agent',
        'ip_hash'         => Str::random(16),
        'first_seen_at'   => now(),
        'last_seen_at'    => now(),
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $this->travelTo(now()->addYears(5)->setTime(0, 0));

    $viewedAt = fn ($createdAt, ?string $viewDate = null) => DB::table('website_page_views')->insert([
        'group_id'           => $this->shop->group_id,
        'organisation_id'    => $this->shop->organisation_id,
        'shop_id'            => $this->shop->id,
        'website_id'         => $website->id,
        'website_visitor_id' => $visitorId,
        'page_url'           => 'https://test/',
        'page_path'          => '/',
        'view_date'          => $viewDate ?? $createdAt->toDateString(),
        'duration_seconds'   => 1,
        'created_at'         => $createdAt,
        'updated_at'         => $createdAt,
    ]);

    $viewedAt(now());
    $viewedAt(now()->subHours(3));
    $viewedAt(now()->subDay());
    $viewedAt(now()->subDay(), now()->subDays(2)->toDateString());
    $viewedAt(now()->subDay()->subSecond());
    $viewedAt(now()->subDays(2));
    $viewedAt(now()->subDays(30));

    $expected = DB::table('website_page_views')->where('website_id', $website->id)->where('created_at', '>=', now()->subDay())->count();

    WebsiteHydrateNumberHitsLast24Hours::run($website->id);

    expect($expected)->toBe(4)
        ->and($website->webStats()->first()->number_hits_last_24_hours)->toBe($expected);
});

test('webpage snapshot state counts leave out the snapshots of other models with the same id', function () {
    $website = createWebsite($this->shop);
    $webpage = $website->webpages()->has('snapshots')->firstOrFail();

    $bannerSnapshot = (array) DB::table('snapshots')->where('parent_type', 'Webpage')->where('parent_id', $webpage->id)->first();
    unset($bannerSnapshot['id']);
    DB::table('snapshots')->insert(array_merge($bannerSnapshot, ['parent_type' => 'Banner', 'state' => SnapshotStateEnum::HISTORIC->value]));

    \App\Actions\Web\Webpage\Hydrators\WebpageHydrateSnapshots::run($webpage);

    $stats = $webpage->stats()->firstOrFail();

    $snapshotsOfWebpage = fn () => DB::table('snapshots')->where('parent_type', 'Webpage')->where('parent_id', $webpage->id);

    expect($stats->number_snapshots)->toBe($snapshotsOfWebpage()->count())
        ->and($stats->number_snapshots_state_historic)->toBe($snapshotsOfWebpage()->where('state', SnapshotStateEnum::HISTORIC->value)->count())
        ->and(DB::table('snapshots')->where('parent_id', $webpage->id)->count())->toBeGreaterThan($stats->number_snapshots)
        ->and(collect(SnapshotStateEnum::cases())->sum(fn ($state) => $stats->{'number_snapshots_state_'.$state->snake()}))->toBe($stats->number_snapshots);
});

test('a new logo leaves the favicon and header pictures linked, and the old logo is deleted only when nothing else shows it', function () {
    $website = createWebsite($this->shop);
    $save    = function (string $action, string $scope, int $size) use ($website): \App\Models\Helpers\Media {
        $image   = \Illuminate\Http\UploadedFile::fake()->image("$scope-$size.jpg", $size, $size);
        $website = $action::run($website->fresh(), ['path' => $image->getPathname(), 'originalName' => "$scope-$size.jpg", 'extension' => 'jpg'], $scope);

        return $website->fresh()->$scope;
    };
    $saveLogo    = fn (int $size) => $save(\App\Actions\Helpers\Media\SaveModelLogo::class, 'logo', $size);
    $saveFavicon = fn (int $size) => $save(\App\Actions\Helpers\Media\SaveModelFavicon::class, 'favicon', $size);
    $linked      = fn () => $website->images()->pluck('media.id')->sort()->values()->all();

    $sharedLogo = $saveLogo(51);
    $favicon    = $saveFavicon(52);
    expect($linked())->toContain($sharedLogo->id, $favicon->id);

    $website->images()->attach($sharedLogo->id, ['group_id' => $website->group_id, 'scope' => 'header', 'data' => '{}']);
    $plainLogo = $saveLogo(53);
    expect($sharedLogo->fresh())->not->toBeNull()
        ->and($linked())->toContain($sharedLogo->id, $plainLogo->id, $favicon->id);

    $saveLogo(54);
    $saveFavicon(55);
    expect($plainLogo->fresh())->toBeNull()
        ->and($favicon->fresh())->toBeNull()
        ->and($linked())->toContain($sharedLogo->id);
});
