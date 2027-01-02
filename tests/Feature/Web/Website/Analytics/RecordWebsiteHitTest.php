<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 03 Aug 2026 21:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Web\Website\Analytics\TrackWebsiteVisitorActivity;
use App\Actions\Web\WebsiteVisitor\ProcessWebsiteVisitorTracking;
use App\Enums\Web\Website\WebsiteTypeEnum;
use App\Models\Web\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Lorisleiva\Actions\Decorators\JobDecorator;

use function Pest\Laravel\post;

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list($this->organisation, $this->user, $this->shop) = createShop();
    $this->website = Website::factory()->create([
        'organisation_id' => $this->organisation->id,
        'shop_id'         => $this->shop->id,
        'group_id'        => $this->organisation->group_id,
        'type'            => WebsiteTypeEnum::B2C,
        'status'          => true,
    ]);
});

it('queues visitor tracking instead of doing it inside the request', function () {
    Queue::fake();

    $response = post('https://'.$this->website->domain.'/analytics/hit', [
        'analytics_app'        => 'iris',
        'analytics_webpage'    => 'home',
        'analytics_page_title' => 'Home Page',
    ], [
        'referer'      => 'https://www.google.com/search?q=test',
        'CF-IPCountry' => 'GB',
        'CF-IPCity'    => 'Sheffield',
        'CF-Region'    => 'England',
        'User-Agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
    ]);

    $response->assertStatus(200);

    Queue::assertPushed(JobDecorator::class, function (JobDecorator $job) {
        if (!$job->decorates(TrackWebsiteVisitorActivity::class)) {
            return false;
        }

        [$website, $sessionId, $hit] = $job->getParameters();

        return $website->id === $this->website->id
            && $sessionId !== ''
            && $hit['country'] === 'GB'
            && $hit['city'] === 'Sheffield'
            && $hit['region'] === 'England'
            && $hit['page_title'] === 'Home Page'
            && $hit['web_user_id'] === null
            && str_contains($hit['user_agent'], 'Chrome');
    });
});

it('queues a visitor whose headers hold bytes that are not UTF-8, which a queue payload cannot carry', function () {
    Queue::fake();

    post('https://'.$this->website->domain.'/analytics/hit', [
        'analytics_app' => 'iris',
        'website'       => $this->website->id,
    ], [
        'referer'      => "https://www.example.com/caf\xE9",
        'CF-IPCountry' => 'FR',
        'CF-IPCity'    => "Orl\xE9ans",
        'CF-Region'    => "Centre-Val de Loire\xE9",
        'User-Agent'   => "Mozilla/5.0 \xE9",
    ])->assertOk();

    $queued = Queue::pushed(JobDecorator::class, fn (JobDecorator $job) => $job->decorates(TrackWebsiteVisitorActivity::class) || $job->decorates(ProcessWebsiteVisitorTracking::class));
    expect($queued)->toHaveCount(2);
    $queued->each(fn (JobDecorator $job) => expect(mb_check_encoding(serialize($job->getParameters()), 'UTF-8'))->toBeTrue());
});

it('does not track visitors when the live visitors switch is off', function () {
    config()->set('iris.analytics.live_visitors', false);
    Queue::fake();

    post('https://'.$this->website->domain.'/analytics/hit', [
        'analytics_app'     => 'iris',
        'analytics_webpage' => 'home',
    ], [
        'referer'    => 'https://www.google.com/search?q=test',
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/91.0',
    ])->assertStatus(200);

    Queue::assertNotPushed(JobDecorator::class, fn (JobDecorator $job) => $job->decorates(TrackWebsiteVisitorActivity::class));
});

it('stores the web vitals a visitor browser measured, dropping a webpage of another website', function () {
    post('https://'.$this->website->domain.'/analytics/web-vitals', [
        'webpage_id' => 999999999,
        'device'     => 'phone',
        'lcp'        => 2345,
        'cls'        => 0.123,
        'ttfb'       => 410,
    ])->assertOk();

    $sample = DB::table('web_vital_samples')->where('website_id', $this->website->id)->sole();

    expect($sample->device)->toBe('phone')
        ->and($sample->webpage_id)->toBeNull()
        ->and($sample->lcp)->toBe(2345)
        ->and((float)$sample->cls)->toBe(0.123)
        ->and($sample->inp)->toBeNull();

    post('https://'.$this->website->domain.'/analytics/web-vitals', ['device' => 'desktop'])->assertOk();
    post('https://'.$this->website->domain.'/analytics/web-vitals', ['device' => 'tablet', 'lcp' => 100], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(DB::table('web_vital_samples')->where('website_id', $this->website->id)->count())->toBe(1);
});

it('keeps what bots and automated browsers measure out of the web vitals', function (string $userAgent, int $stored) {
    post('https://'.$this->website->domain.'/analytics/web-vitals', [
        'device' => 'desktop',
        'lcp'    => 6300,
        'cls'    => 0.578,
    ], ['User-Agent' => $userAgent])->assertOk();

    expect(DB::table('web_vital_samples')->where('website_id', $this->website->id)->count())->toBe($stored);
})->with([
    'a visitor on Chrome'             => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36', 1],
    'a visitor on an iPhone'          => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.5 Mobile/15E148 Safari/604.1', 1],
    'headless Chrome'                 => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/146.0.0.0 Safari/537.36', 0],
    'a search engine that runs pages' => ['Mozilla/5.0 (compatible; Baiduspider-render/2.0; +http://www.baidu.com/search/spider.html)', 0],
    'a crawler'                       => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', 0],
    'no browser name'                 => ['', 0],
]);
