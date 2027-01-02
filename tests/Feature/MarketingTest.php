<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 08 Aug 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

/*
 * Every marketing and attribution test lives here rather than in a file per subject.
 * Each test file pays its own loadDB() restore, and that restore dominates the run: twenty-one
 * files meant twenty-one restores of the same database to run the same suite. One file, one
 * restore, and each former file keeps its own setup inside its own describe() block.
 */

use App\Actions\CRM\SocialMedia\GetSocialMediaPerformance;
use App\Actions\Accounting\Invoice\StoreInvoice;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\CRM\Customer\UI\GetCustomerJourney;
use App\Actions\CRM\Customer\UI\IndexCustomers;
use App\Actions\CRM\Prospect\StoreProspect;
use App\Actions\CRM\TrafficSource\AttachTrafficSourcesToModel;
use App\Actions\CRM\TrafficSource\GetAggregatedMarketingOverview;
use App\Actions\CRM\TrafficSource\GetAttributionWindow;
use App\Actions\CRM\TrafficSource\GetShopAttributionDataQuality;
use App\Actions\CRM\TrafficSource\GetShopEmailMarketingPerformance;
use App\Actions\CRM\TrafficSource\GetShopMarketingOverview;
use App\Actions\CRM\TrafficSource\GetShopOfferPerformance;
use App\Actions\CRM\TrafficSource\GetTrafficSourceFromRefererHeader;
use App\Actions\CRM\TrafficSource\ReclassifyAiTrafficSourceTouches;
use App\Actions\CRM\TrafficSource\RepairHostReferencedCampaignAttribution;
use App\Actions\CRM\TrafficSource\Hydrator\TrafficSourceCampaignHydrateStats;
use App\Actions\CRM\TrafficSource\Hydrator\TrafficSourceHydrateCosts;
use App\Actions\CRM\TrafficSource\Hydrator\TrafficSourceHydrateCustomers;
use App\Actions\CRM\TrafficSource\ProcessTrafficSourceShare;
use App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution;
use App\Actions\CRM\TrafficSource\ReceiveTrafficSourceCostWebhook;
use App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint;
use App\Actions\CRM\TrafficSource\RecordTrafficSourceClick;
use App\Actions\Iris\CaptureTrafficSource;
use App\Actions\CRM\TrafficSource\StoreTrafficSourceCost;
use App\Actions\CRM\TrafficSource\UI\IndexTrafficSources;
use App\Actions\CRM\TrafficSourceCampaign\UI\IndexGoogleAdsCampaigns;
use App\Enums\CRM\TrafficSource\GoogleAdsCampaignStateEnum;
use App\Actions\CRM\TrafficSourceCampaign\UI\IndexGoogleAdsOrders;
use App\Actions\CRM\TrafficSourceCampaign\GoogleAds\RepairGoogleAdsGhostCampaigns;
use App\Actions\CRM\TrafficSourceCampaign\UI\ShowGoogleAdsCampaign;
use App\Actions\CRM\TrafficSource\UI\TrafficSourceTabsEnum;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Comms\EmailTrackingEvent\StoreEmailTrackingEvent;
use App\Actions\Comms\Mailshot\StoreMailshot;
use App\Actions\Ordering\Order\ProcessOrderTrafficSource;
use App\Actions\Ordering\Order\UpdateState\CancelOrder;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum;
use App\Enums\Comms\EmailTrackingEvent\EmailTrackingEventTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Ordering\Order\OrderPayStatusEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Order\OrderStatusEnum;
use App\Enums\UI\Marketing\MarketingPeriodEnum;
use App\Models\Accounting\Invoice;
use App\Models\CRM\Customer;
use App\Models\CRM\Prospect;
use App\Models\CRM\TrafficSource;
use App\Models\CRM\TrafficSourceCampaign;
use App\Models\CRM\TrafficSourceCampaignMetric;
use App\Models\CRM\TrafficSourceCost;
use App\Models\Catalogue\Shop;
use App\Models\Comms\DispatchedEmail;
use App\Models\Comms\Mailshot;
use App\Models\Comms\MailshotRecipient;
use App\Models\Inventory\OrgStock;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeAll(function () {
    loadDBWithShop();
});

/*
 * Every block below shares one shop and one customer: createShop() hands back Shop::first() and
 * createCustomer() the shop's first customer. That was harmless while each block was its own file,
 * because a file restored the database before it ran. Sharing one database in sequence, a block
 * inherits whatever the blocks above it left behind, and the failures that causes are always a count
 * too high, never one too low.
 *
 * Called as the first line of every block's beforeEach rather than from a beforeEach of its own: the
 * reset has to happen before the block builds its fixtures, and calling it explicitly is the only
 * ordering that cannot be got wrong.
 */
function resetMarketingFixtures(): void
{
    DB::table('model_has_traffic_sources')->delete();
    DB::table('traffic_source_costs')->delete();
    DB::table('traffic_source_campaign_stats')->delete();
    DB::table('traffic_source_campaigns')->delete();
    DB::table('traffic_source_visits')->delete();
    DB::table('customers')->update(['traffic_sources' => null]);

    /* Only the rows the fixtures insert. A real invoice or order has a dozen FK children, and the
       seeded ones some blocks read are not ours to delete; createInvoiceFor and
       createDispatchedOrderFor stamp theirs with these prefixes. */
    DB::table('invoices')->where('reference', 'like', 'INV-%')->delete();
    DB::table('orders')->where('slug', 'like', 'ord-%')->delete();

    /* GetAttributionStartedAt caches the earliest touch on record for an hour, which is right in
       production - it only ever moves once - and wrong the moment the touch history is rewritten.
       Left cached, the first block's touch marks where recording began for the whole run, and every
       later block's dashboard is clipped to it: revenue, orders and registrations dated before it
       read zero, which is what six of these blocks were failing on. */
    Cache::forget('marketing:attribution_started_at');
}

/**
 * Removes the mailshots a previous block sent from this shop, for blocks whose figures must not
 * include them. GetEstimatedEmailCost prices marketing spend off
 * `mailshot_stats.number_dispatched_emails` for the shop, so a block that sent nothing otherwise
 * carries the previous block's sends as spend it never made.
 *
 * Called from the blocks that must not see them, never globally: the blocks that send the mailshots
 * assert on exactly these rows, and deleting them for everyone breaks those instead.
 */
function clearMailshotsFor($shop): void
{
    $mailshots = DB::table('mailshots')->where('shop_id', $shop->id)->pluck('id');

    if ($mailshots->isEmpty()) {
        return;
    }

    $emails = DB::table('mailshot_has_dispatched_emails')->whereIn('mailshot_id', $mailshots)->pluck('dispatched_email_id');

    DB::table('mailshot_has_dispatched_emails')->whereIn('mailshot_id', $mailshots)->delete();
    DB::table('mailshot_recipients')->whereIn('mailshot_id', $mailshots)->delete();
    DB::table('mailshot_stats')->whereIn('mailshot_id', $mailshots)->delete();

    if ($emails->isNotEmpty()) {
        DB::table('customer_has_dispatched_emails')->whereIn('dispatched_email_id', $emails)->delete();
        DB::table('model_has_dispatched_emails')->whereIn('dispatched_email_id', $emails)->delete();
        DB::table('email_bulk_run_has_dispatched_emails')->whereIn('dispatched_email_id', $emails)->delete();
        DB::table('email_ongoing_run_has_dispatched_emails')->whereIn('dispatched_email_id', $emails)->delete();
        DB::table('dispatched_emails')->whereIn('id', $emails)->delete();
    }

    DB::table('mailshots')->whereIn('id', $mailshots)->delete();
}

function windowInvoice(string $date, float $net, $customer, $shop): void
{
    DB::table('invoices')->insert([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'customer_id'     => $customer->id,
        'currency_id'     => $shop->currency_id,
        'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
        'reference'       => 'INV-'.uniqid(),
        'slug'            => 'inv-'.uniqid(),
        'type'            => 'invoice',
        'net_amount'      => $net,
        'total_amount'    => $net,
        'in_process'      => false,
        'payment_data'    => '{}',
        'data'            => '{}',
        'date'            => $date,
        'created_at'      => $date,
        'updated_at'      => $date,
    ]);
}

function dataQualityCheck(string $key, $shop, MarketingPeriodEnum $period = MarketingPeriodEnum::LAST_30): array
{
    $checks = GetShopAttributionDataQuality::run($shop, $period->startsAt())['checks'];

    return collect($checks)->firstWhere('key', $key);
}

function journeyCustomer(Shop $shop, ?string $trafficSources): Customer
{
    return StoreCustomer::make()->action(
        $shop,
        array_merge(Customer::factory()->definition(), [
            'traffic_sources' => $trafficSources,
        ])
    );
}

function journeyInvoice(Customer $customer, string $date, float $netAmount): Invoice
{
    return StoreInvoice::make()->action(
        $customer,
        array_merge(Invoice::factory()->definition(), [
            'date'       => $date,
            'net_amount' => $netAmount,
            'in_process' => false,
        ])
    );
}

function pretendWeOwn(string $domain): void
{
    Cache::put('marketing:our_own_domains', collect([$domain]), now()->addHour());
}

function fakeRouteForCustomers(): void
{
    $route = (new Route('GET', '/_test', []))->name('test.traffic_sources.show');

    request()->setRouteResolver(fn () => $route);
}

function campaignFor($trafficSource, string $reference): TrafficSourceCampaign
{
    return TrafficSourceCampaign::firstOrCreate(
        ['traffic_source_id' => $trafficSource->id, 'reference' => $reference],
        ['name' => 'Campaign '.$reference, 'type' => $trafficSource->type]
    );
}

function postChannelTypeCosts(array $costs, string $token): \Illuminate\Testing\TestResponse
{
    return test()->withHeaders(['Authorization' => 'Bearer '.$token])
        ->postJson(route('webhooks.traffic_source_costs'), [
            'source'   => 'google-ads',
            'currency' => test()->shop->currency->code,
            'costs'    => $costs,
        ]);
}

function fakeCurrentRoute(): void
{
    $route = (new Route('GET', '/_test', []))->name('test.traffic_sources.index');

    request()->setRouteResolver(fn () => $route);
}

function costCsvFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'costs').'.csv';
    file_put_contents($path, "shop,source,campaign,date,amount,currency\n".implode("\n", $rows)."\n");

    return $path;
}

function importCosts(array $rows, array $options = []): int
{
    return Artisan::call('traffic-source:import-costs', array_merge(
        ['file' => costCsvFile($rows)],
        $options
    ));
}

function postCosts(string $token, array $payload)
{
    return test()->withHeaders(['Authorization' => "Bearer {$token}"])
        ->postJson(route('webhooks.traffic_source_costs'), $payload);
}

function costPayload(array $overrides = []): array
{
    return array_merge([
        'source'   => 'google-ads',
        'currency' => test()->shop->currency->code,
        'costs'    => [
            ['date' => '2026-08-06', 'campaign' => '21723300927', 'campaign_name' => 'Brand', 'amount' => 153.22],
        ],
    ], $overrides);
}

function metaInsights(array $rows, ?string $next = null): array
{
    return array_filter([
        'data'   => $rows,
        'paging' => $next ? ['next' => $next] : null,
    ]);
}

function metaRow(string $campaignId, float $spend, string $currency, string $date = '2026-08-07', string $platform = 'facebook'): array
{
    return [
        'campaign_id'        => $campaignId,
        'campaign_name'      => 'Campaign '.$campaignId,
        'publisher_platform' => $platform,
        'spend'              => (string) $spend,
        'account_currency'   => $currency,
        'date_start'         => $date,
        'date_stop'          => $date,
    ];
}

function googleAdsCampaignRow(string $campaignId, string $name, string $status, string $channelType, int $budgetAmountMicros): array
{
    return [
        'campaign'       => [
            'id'                        => $campaignId,
            'name'                      => $name,
            'status'                    => $status,
            'advertisingChannelType'    => $channelType,
        ],
        'campaignBudget' => ['amountMicros' => (string) $budgetAmountMicros],
        'customer'       => ['currencyCode' => 'GBP'],
    ];
}

function googleAdsAdRow(string $campaignId, string $adGroupId, string $adGroupName, array $headlines): array
{
    return [
        'campaign' => ['id' => $campaignId],
        'adGroup'  => ['id' => $adGroupId, 'name' => $adGroupName, 'status' => 'ENABLED'],
        'adGroupAd' => [
            'status' => 'ENABLED',
            'ad'     => [
                'id'   => '999',
                'type' => 'RESPONSIVE_SEARCH_AD',
                'finalUrls' => ['https://example.com'],
                'responsiveSearchAd' => [
                    'headlines'    => collect($headlines)->map(fn ($text) => ['text' => $text])->all(),
                    'descriptions' => [['text' => 'Great products, fast delivery.']],
                ],
            ],
        ],
    ];
}

function googleAdsKeywordRow(string $campaignId, string $adGroupId, string $text): array
{
    return [
        'campaign'          => ['id' => $campaignId],
        'adGroup'           => ['id' => $adGroupId],
        'adGroupCriterion'  => [
            'criterionId' => '1',
            'keyword'     => ['text' => $text, 'matchType' => 'BROAD'],
            'status'      => 'ENABLED',
        ],
    ];
}

function googleAdsMetricsRow(string $campaignId, string $date, int $impressions, int $clicks, int $costMicros): array
{
    return [
        'campaign' => ['id' => $campaignId],
        'segments' => ['date' => $date],
        'metrics'  => [
            'impressions'      => $impressions,
            'clicks'           => $clicks,
            'costMicros'       => $costMicros,
            'conversions'      => 1,
            'conversionsValue' => 20,
        ],
    ];
}

function igSplitInsights(array $rows): array
{
    return ['data' => $rows];
}

function igSplitRow(string $campaignId, float $spend, string $currency, string $platform, string $date = '2026-08-07'): array
{
    return [
        'campaign_id'        => $campaignId,
        'campaign_name'      => 'Campaign '.$campaignId,
        'publisher_platform' => $platform,
        'spend'              => (string) $spend,
        'account_currency'   => $currency,
        'date_start'         => $date,
        'date_stop'          => $date,
    ];
}

function dispatchedEmailFor($outbox, $customer): DispatchedEmail
{
    $dispatchedEmail = $outbox->dispatchedEmails()->create([
        'email_address_id' => $customer->email ? null : null,
        'data'             => [],
    ]);

    $customer->dispatchedEmails()->attach($dispatchedEmail);

    return $dispatchedEmail;
}

function makeMailshot($shop): Mailshot
{
    $outbox = $shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();

    return StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());
}

function redeemOffer($customer, $shop, int $offerId, string $date, ?int $campaignId = null, ?int $allowanceId = null): int
{
    $orderId = DB::table('orders')->insertGetId([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'customer_id'     => $customer->id,
        'currency_id'     => $shop->currency_id,
        'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
        'slug'            => 'ord-'.uniqid(),
        'state'           => 'dispatched',
        'status'          => 'settled',
        'net_amount'      => 200,
        'payment_data'    => '{}',
        'data'            => '{}',
        'date'            => $date,
        'created_at'      => $date,
        'updated_at'      => $date,
    ]);

    /* Two allowance rows for one order: an offer is written per transaction, so a basket of several
       discounted lines must still count as one redemption. */
    foreach ([1, 2] as $ignored) {
        DB::table('transaction_has_offer_allowances')->insert([
            'order_id'          => $orderId,
            'offer_id'          => $offerId,
            'offer_campaign_id'  => $campaignId,
            'offer_allowance_id' => $allowanceId,
            'model_type'        => 'Order',
            'model_id'          => $orderId,
            'discounted_amount' => 5,
            'data'              => '{}',
            'created_at'        => $date,
            'updated_at'        => $date,
        ]);
    }

    return $orderId;
}

function invoiceOn(string $date, float $net, $customer, $shop, bool $inProcess = false): void
{
    DB::table('invoices')->insert([
        'group_id'        => $shop->group_id,
        'organisation_id' => $shop->organisation_id,
        'shop_id'         => $shop->id,
        'customer_id'     => $customer->id,
        'currency_id'     => $shop->currency_id,
        'tax_category_id' => $shop->taxCategory?->id ?? App\Models\Helpers\TaxCategory::firstOrFail()->id,
        'reference'       => 'INV-'.uniqid(),
        'slug'            => 'inv-'.uniqid(),
        'type'            => 'invoice',
        'net_amount'      => $net,
        'total_amount'    => $net,
        'in_process'      => $inProcess,
        'payment_data'    => '{}',
        'data'            => '{}',
        'date'            => $date,
        'created_at'      => $date,
        'updated_at'      => $date,
    ]);
}

describe('traffic source attribution', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('traffic source attribution');
    });

    it('attaches a single traffic source without a campaign to a newly registered customer', function () {
        $trafficSource = createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000a',
            ])
        );

        expect($customer->trafficSources()->count())->toBe(1);

        $pivot = $customer->trafficSources()->first()->pivot;
        expect($pivot->traffic_source_id)->toBe($trafficSource->id);
        expect((float) $pivot->share)->toBe(1.0);
        expect($pivot->traffic_source_campaign_id)->toBeNull();
    });

    it('still registers the customer when attributing the traffic source fails', function () {
        Exceptions::fake();
        AttachTrafficSourcesToModel::shouldRun()->once()->andThrow(new RuntimeException('attribution failed'));

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000a',
            ])
        );

        expect($customer->exists)->toBeTrue();
        Exceptions::assertReported(fn (RuntimeException $exception) => $exception->getMessage() === 'attribution failed');
    });

    it('splits credit across multiple distinct traffic sources on registration', function () {
        createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000a|1700000100b',
            ])
        );

        expect($customer->trafficSources()->count())->toBe(2);

        $totalShare = (float) $customer->trafficSources()->sum('model_has_traffic_sources.share');
        expect(round($totalShare, 2))->toBe(1.0);
    });

    it('links the matching campaign reference to the pivot record', function () {
        $trafficSource = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $trafficSource->id,
            'reference'         => 'summer-'.uniqid(),
            'name'              => 'Summer Sale',
            'type'              => 'search',
        ]);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000b'.$campaign->reference,
            ])
        );

        $pivot = $customer->trafficSources()->first()->pivot;
        expect($pivot->traffic_source_campaign_id)->toBe($campaign->id);
    });

    it('keeps a row per campaign with the source credit summing to one', function () {
        $trafficSource = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $campaigns = collect(['spring', 'summer'])->map(fn (string $season) => TrafficSourceCampaign::create([
            'traffic_source_id' => $trafficSource->id,
            'reference'         => $season.'-'.uniqid(),
            'name'              => ucfirst($season).' Sale',
            'type'              => 'search',
        ]));

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000b'.$campaigns[0]->reference.'|1700000100b'.$campaigns[1]->reference,
            ])
        );

        $rows = $customer->trafficSources()->get();

        expect($rows)->toHaveCount(2);
        expect($rows->pluck('pivot.traffic_source_campaign_id')->sort()->values()->all())
            ->toBe([$campaigns[0]->id, $campaigns[1]->id]);
        expect(round($rows->sum(fn ($row) => (float) $row->pivot->share), 2))->toBe(1.0);
    });

    it('creates the campaign from a touch when the reference looks like an ad platform id', function () {
        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $reference = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000b'.$reference,
            ])
        );

        $campaign = TrafficSourceCampaign::where('reference', $reference)->first();

        expect($campaign)->not->toBeNull();
        expect($customer->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBe($campaign->id);
    });

    it('refuses to mint a campaign from a non-numeric reference', function () {
        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $reference = 'crafted-'.uniqid();

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000b'.$reference,
            ])
        );

        expect(TrafficSourceCampaign::where('reference', $reference)->exists())->toBeFalse();

        $pivot = $customer->trafficSources()->first()->pivot;
        expect($pivot->traffic_source_campaign_id)->toBeNull();
        expect((float) $pivot->share)->toBe(1.0);
    });

    it('does not attach anything when the abbreviation does not match a known traffic source type', function () {
        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => '1700000000z',
            ])
        );

        expect($customer->trafficSources()->count())->toBe(0);
    });

    it('ignores blank traffic source data', function () {
        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => null,
            ])
        );

        expect($customer->trafficSources()->count())->toBe(0);
    });

    it('does not credit a channel with a registration that happened before the touch', function () {
        $newsletter = createTrafficSource($this->shop, 'newsletter', 'Newsletter');
        $customer   = createOwnCustomer($this->shop, 'traffic source attribution');
        $customer->trafficSources()->detach();
        $customer->update(['created_at' => now()->subDays(30)]);

        $customer->trafficSources()->attach($newsletter->id, [
            'share'          => 1,
            'first_touch_at' => now()->subDay(),
            'last_touch_at'  => now()->subDay(),
        ]);

        TrafficSourceHydrateCustomers::run($newsletter);

        expect((float) $newsletter->stats->fresh()->number_customers)->toBe(0.0);
    });

    it('credits a channel with a registration that followed the touch', function () {
        $organic  = createTrafficSource($this->shop, 'organic-google', 'Organic Google');
        $customer = createOwnCustomer($this->shop, 'traffic source attribution');
        $customer->trafficSources()->detach();
        $customer->update(['created_at' => now()->subDay()]);

        $customer->trafficSources()->attach($organic->id, [
            'share'          => 1,
            'first_touch_at' => now()->subDays(2),
            'last_touch_at'  => now()->subDays(2),
        ]);

        TrafficSourceHydrateCustomers::run($organic);

        expect((float) $organic->stats->fresh()->number_customers)->toBe(1.0);
    });

    it('adds up the same revenue as judging each invoice by the shared attributable date', function (int $window) {
        $settings = $this->shop->settings;
        $this->shop->update(['settings' => array_replace_recursive($this->shop->settings ?? [], ['marketing' => ['attribution_window_days' => $window]])]);
        $source   = createTrafficSource($this->shop, 'newsletter', 'Newsletter');
        $customer = createOwnCustomer($this->shop, 'traffic source attribution');
        $legacy   = createOwnCustomer($this->shop, 'traffic source attribution legacy');

        foreach ([$customer, $legacy] as $index => $touched) {
            $touched->trafficSources()->detach();
            $touched->trafficSources()->attach($source->id, [
                'share'          => $index === 0 ? 0.3333 : 0.5,
                'first_touch_at' => $index === 0 ? now()->subDays(20) : null,
                'last_touch_at'  => $index === 0 ? now()->subDays(18) : null,
            ]);
        }

        $invoice = function ($customer, int $invoicedDaysAgo, float $net, ?array $order = null, bool $inProcess = false): void {
            $orderId = null;
            if ($order) {
                createDispatchedOrderFor($customer, $this->shop, now()->subDays($order['date'])->toDateTimeString());
                $orderId = DB::table('orders')->max('id');
                DB::table('orders')->where('id', $orderId)->update([
                    'submitted_at' => isset($order['submitted']) ? now()->subDays($order['submitted']) : null,
                    'deleted_at'   => $order['deleted'] ?? null,
                ]);
            }
            createInvoiceFor($customer, $this->shop, now()->subDays($invoicedDaysAgo)->toDateTimeString(), $net, $inProcess);
            DB::table('invoices')->where('id', DB::table('invoices')->max('id'))->update(['order_id' => $orderId, 'org_net_amount' => $net * 2]);
        };

        $invoice($customer, 17, 10.01);
        $invoice($customer, 30, 20.02);
        $invoice($customer, 1, 40.04);
        $invoice($customer, 1, 80.08, ['date' => 40, 'submitted' => 15]);
        $invoice($customer, 15, 160.16, ['date' => 40]);
        $invoice($customer, 1, 320.32, ['date' => 16, 'deleted' => now()]);
        $invoice($customer, 15, 640.64, ['date' => 15, 'submitted' => 25]);
        $invoice($customer, 15, 1280.28, null, true);
        $invoice($legacy, 400, 2560.56, ['date' => 401]);

        $date     = TrafficSourceHydrateCustomers::ATTRIBUTABLE_DATE;
        $inWindow = $window > 0 ? "and $date <= p.last_touch_at + interval '$window days'" : '';
        $expected = DB::table('invoices')
            ->join('model_has_traffic_sources as p', fn ($join) => $join->on('p.model_id', '=', 'invoices.customer_id')->where('p.model_type', 'Customer'))
            ->where('p.traffic_source_id', $source->id)
            ->where('invoices.in_process', false)
            ->whereRaw("(p.first_touch_at is null or ($date >= p.first_touch_at $inWindow))")
            ->selectRaw('round(sum(invoices.net_amount * p.share), 2) as revenue, round(sum(invoices.org_net_amount * p.share), 2) as org_revenue, count(*) as invoices')
            ->first();

        try {
            TrafficSourceHydrateCustomers::run($source->fresh());
        } finally {
            $this->shop->update(['settings' => $settings]);
        }
        $stats = DB::table('traffic_source_stats')->where('traffic_source_id', $source->id)->first();

        expect($expected->invoices)->toBe($window > 0 ? 4 : 5)
            ->and(round((float) $stats->total_customer_revenue, 2))->toBe((float) $expected->revenue)
            ->and(round((float) $stats->org_total_customer_revenue, 2))->toBe((float) $expected->org_revenue);
    })->with([10, 0]);

    it('gives the whole credit to the remaining touches when a channel has no row in the shop', function () {
        $shop = $this->shop;

        createTrafficSource($shop, 'organic-google', 'Organic Google');
        App\Models\CRM\TrafficSource::where('shop_id', $shop->id)->where('type', 'organic-bing')->delete();

        $customer = createOwnCustomer($shop, 'traffic source attribution');
        $customer->trafficSources()->detach();
        $customer->update([
            'traffic_sources' => now()->subDays(2)->timestamp.'a|'.now()->subDay()->timestamp.'c',
        ]);

        App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution::run($customer->fresh());

        $credited = $customer->trafficSources()->get();

        expect($credited)->toHaveCount(1)
            ->and($credited->first()->type)->toBe('organic-google')
            ->and((float) $credited->first()->pivot->share)->toBe(1.0);
    });

    it('refreshes a channel\'s rollups when the customer is invoiced, not only when a touch lands', function () {
        $source   = createTrafficSource($this->shop, 'organic-google', 'Organic Google');
        $customer = createOwnCustomer($this->shop, 'traffic source attribution');
        $customer->trafficSources()->detach();
        $customer->trafficSources()->attach($source->id, [
            'share'          => 1,
            'first_touch_at' => now()->subDays(2),
            'last_touch_at'  => now()->subDays(2),
        ]);

        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 400);

        App\Actions\CRM\TrafficSource\Hydrator\RefreshCustomerTrafficSourceStats::run($customer->fresh());

        expect((float) $source->stats()->first()->total_customer_revenue)->toBe(400.0);
    });
});

describe('recalculating attribution', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('recalculating attribution');

        $this->customer = createOwnCustomer($this->shop, 'recalculating attribution');

        $this->customer->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);

        createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        createTrafficSource($this->shop, 'google-ads', 'Google Ads');
    });

    it('rebuilds attribution for a customer under the requested model', function () {
        $this->customer->update(['traffic_sources' => '1700000000a|1700000100b']);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH);

        $trafficSources = $this->customer->trafficSources()->get();
        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe('organic-google');
        expect((float) $trafficSources->first()->pivot->share)->toBe(1.0);
        expect($trafficSources->first()->pivot->attribution_model)->toBe(ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH);
    });

    it('is idempotent: rerunning the same model does not create duplicate pivot rows', function () {
        $this->customer->update(['traffic_sources' => '1700000000a|1700000100b']);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LINEAR);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LINEAR);

        expect($this->customer->trafficSources()->count())->toBe(2);
    });

    it('replaces the attribution cleanly when switching models', function () {
        $this->customer->update(['traffic_sources' => '1700000000a|1700000100b']);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LINEAR);
        expect($this->customer->trafficSources()->count())->toBe(2);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LAST_TOUCH);

        $trafficSources = $this->customer->trafficSources()->get();
        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe('google-ads');
    });

    it('attaches one merged row when several touches resolve to the same source without a campaign', function () {
        createTrafficSource($this->shop, 'newsletter', 'Newsletter');
        $this->customer->update(['traffic_sources' => '1700000000pmailshot-901|1700000100pmailshot-902|1700000200pmailshot-903']);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LINEAR);

        $pivot = DB::table('model_has_traffic_sources')
            ->where('model_type', $this->customer->getMorphClass())
            ->where('model_id', $this->customer->id)
            ->get();

        expect($pivot)->toHaveCount(1)
            ->and($pivot->first()->traffic_source_campaign_id)->toBeNull()
            ->and((float) $pivot->first()->share)->toBe(1.0)
            ->and(\Carbon\Carbon::parse($pivot->first()->first_touch_at)->timestamp)->toBe(1700000000)
            ->and(\Carbon\Carbon::parse($pivot->first()->last_touch_at)->timestamp)->toBe(1700000200);
    });

    it('detaches everything and does nothing else when there is no touch history', function () {
        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_LINEAR);

        expect($this->customer->trafficSources()->count())->toBe(0);
    });

    it('recalculates customers via the artisan command', function () {
        $this->customer->update(['traffic_sources' => '1700000000a|1700000100b']);

        Artisan::call('traffic-source:recalculate-attribution', [
            '--shop'  => $this->shop->slug,
            '--model' => ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH,
        ]);

        $trafficSources = $this->customer->trafficSources()->get();
        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe('organic-google');
    });

    it('does not modify records when the artisan command runs in dry-run mode', function () {
        $this->customer->update(['traffic_sources' => '1700000000a|1700000100b']);

        Artisan::call('traffic-source:recalculate-attribution', [
            '--shop'    => $this->shop->slug,
            '--model'   => ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH,
            '--dry-run' => true,
        ]);

        expect($this->customer->trafficSources()->count())->toBe(0);
    });
});

describe('attribution window', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        config()->set('marketing.attribution_window_days', 90);

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('attribution window');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->customer  = createOwnCustomer($this->shop, 'attribution window');

        $this->customer->trafficSources()->detach();
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();

        // One touch, 10 days ago.
        $this->touchedAt = now()->subDays(10);
        $this->customer->update(['traffic_sources' => $this->touchedAt->timestamp.'b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());
    });

    it('records when each touch happened', function () {
        $pivot = $this->customer->trafficSources()->first()->pivot;

        expect($pivot->first_touch_at)->not->toBeNull();
        expect(substr((string) $pivot->first_touch_at, 0, 10))->toBe($this->touchedAt->toDateString());
    });

    it('ignores revenue invoiced before the touch', function () {
        windowInvoice(now()->subDays(400)->toDateTimeString(), 5000, $this->customer, $this->shop);
        windowInvoice(now()->subDays(2)->toDateTimeString(), 300, $this->customer, $this->shop);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt());

        // Only the invoice raised after the click counts; the 5,000 predates it.
        expect($overview['totals']['revenue'])->toBe(300.0);
    });

    it('ignores revenue invoiced after the window closes', function () {
        // Touch was 10 days ago, so a 5-day window has already expired.
        config()->set('marketing.attribution_window_days', 5);

        windowInvoice(now()->subDays(2)->toDateTimeString(), 300, $this->customer, $this->shop);

        expect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt())['totals']['revenue'])
            ->toBe(0.0);
    });

    it('counts revenue inside the window', function () {
        config()->set('marketing.attribution_window_days', 90);

        windowInvoice(now()->subDays(2)->toDateTimeString(), 300, $this->customer, $this->shop);

        expect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt())['totals']['revenue'])
            ->toBe(300.0);
    });

    it('lets a shop override the group window', function () {
        expect(GetAttributionWindow::run($this->shop))->toBe(90);

        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], [
            'marketing' => ['attribution_window_days' => 30],
        ])]);

        expect(GetAttributionWindow::run($this->shop->fresh()))->toBe(30);
    });

    it('disables the window when it is set to zero', function () {
        config()->set('marketing.attribution_window_days', 0);

        windowInvoice(now()->subDays(400)->toDateTimeString(), 5000, $this->customer, $this->shop);
        windowInvoice(now()->subDays(2)->toDateTimeString(), 300, $this->customer, $this->shop);

        // Causality still applies: the pre-touch invoice never counts, window or no window.
        expect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt())['totals']['revenue'])
            ->toBe(300.0);
    });

    it('credits revenue by the date the customer ordered, not the date the invoice was raised', function () {
        $customer = $this->customer;
        $customer->trafficSources()->detach();
        DB::table('invoices')->where('customer_id', $customer->id)->delete();

        /* Ordered yesterday, touched this morning, invoiced after that: the touch cannot have caused an
           order that was already placed. */
        $customer->trafficSources()->attach($this->googleAds->id, [
            'share'          => 1,
            'first_touch_at' => now()->subHours(6),
            'last_touch_at'  => now()->subHours(6),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'slug'            => 'ord-'.uniqid(),
            'state'           => 'dispatched',
            'status'          => 'settled',
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subDay()->toDateTimeString(),
            'created_at'      => now()->subDay()->toDateTimeString(),
            'updated_at'      => now()->subDay()->toDateTimeString(),
        ]);

        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'order_id'        => $orderId,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-'.uniqid(),
            'slug'            => 'inv-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 500,
            'org_net_amount'  => 500,
            'grp_net_amount'  => 500,
            'total_amount'    => 500,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->toDateTimeString(),
            'created_at'      => now()->toDateTimeString(),
            'updated_at'      => now()->toDateTimeString(),
        ]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', $this->googleAds->type);

        expect($channel['revenue'] ?? 0.0)->toBe(0.0);
    });

    it('credits a basket opened before the touch but checked out after it', function () {
        $customer = $this->customer;
        $customer->trafficSources()->detach();
        DB::table('invoices')->where('customer_id', $customer->id)->delete();

        $customer->trafficSources()->attach($this->googleAds->id, [
            'share'          => 1,
            'first_touch_at' => now()->subHours(6),
            'last_touch_at'  => now()->subHours(6),
        ]);

        $orderId = DB::table('orders')->insertGetId([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'slug'            => 'ord-'.uniqid(),
            'state'           => 'dispatched',
            'status'          => 'settled',
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subDays(30)->toDateTimeString(),
            'submitted_at'    => now()->subHours(2)->toDateTimeString(),
            'created_at'      => now()->subDays(30)->toDateTimeString(),
            'updated_at'      => now()->toDateTimeString(),
        ]);

        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $customer->id,
            'order_id'        => $orderId,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-'.uniqid(),
            'slug'            => 'inv-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 500,
            'org_net_amount'  => 500,
            'grp_net_amount'  => 500,
            'total_amount'    => 500,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->toDateTimeString(),
            'created_at'      => now()->toDateTimeString(),
            'updated_at'      => now()->toDateTimeString(),
        ]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', $this->googleAds->type);

        expect($channel['revenue'])->toBe(500.0)
            ->and($channel['orders'])->toBe(1.0);
    });

    it('lets the recording start date be set, so a fix to capture is not judged by what came before it', function () {
        config()->set('marketing.attribution_started_at', '2026-08-07 19:30:00');

        expect(App\Actions\CRM\TrafficSource\GetAttributionStartedAt::run()->toDateTimeString())
            ->toBe('2026-08-07 19:30:00');

        config()->set('marketing.attribution_started_at', null);
    });
});

describe('attribution data quality', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('attribution data quality');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->customer  = createOwnCustomer($this->shop, 'attribution data quality');
        $this->customer->trafficSources()->detach();
    });

    it('reports registrations with no attribution as a proportion', function () {
        $this->customer->update(['traffic_sources' => now()->subDay()->timestamp.'b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        $unattributed = createOwnCustomer($this->shop, 'attribution data quality');
        $unattributed->trafficSources()->detach();

        $check = dataQualityCheck('registrations_without_attribution', $this->shop);

        $registrations = DB::table('customers')
            ->where('shop_id', $this->shop->id)
            ->where('created_at', '>=', now()->subDays(30)->startOfDay())
            ->count();

        expect($check['value'])->toContain('/ '.$registrations);
    });

    it('flags customers whose attribution shares do not sum to one', function () {
        $this->customer->trafficSources()->attach($this->googleAds->id, ['share' => 0.5]);

        $check = dataQualityCheck('shares_not_summing_to_one', $this->shop);

        expect($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_ERROR)
            ->and($check['items'][0])->toContain('#'.$this->customer->id)
            ->and($check['items'][0])->toContain('0.50');
    });

    it('passes the share invariant check for a correctly attributed customer', function () {
        $this->customer->update(['traffic_sources' => now()->subDay()->timestamp.'b|'.now()->timestamp.'a']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        $check = dataQualityCheck('shares_not_summing_to_one', $this->shop);

        expect($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_OK)
            ->and($check['items'])->toBe([]);
    });

    it('flags a channel with no traffic source row in the shop', function () {
        TrafficSource::where('shop_id', $this->shop->id)->where('type', 'newsletter')->delete();

        $check = dataQualityCheck('missing_traffic_sources', $this->shop);

        expect($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_ERROR)
            ->and($check['items'])->toContain('Newsletter');
    });

    it('lists channels that have never been credited a customer', function () {
        $this->customer->update(['traffic_sources' => now()->subDay()->timestamp.'b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        $check = dataQualityCheck('never_credited_traffic_sources', $this->shop);

        expect($check['items'])->not->toContain('Google Ads')
            ->and($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_WARNING);
    });

    it('flags campaign references that matched no campaign', function () {
        $this->customer->update(['traffic_sources' => now()->subDay()->timestamp.'b'.'not-a-campaign']);

        $check = dataQualityCheck('unmatched_campaign_references', $this->shop);

        expect($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_WARNING)
            ->and($check['items'][0])->toContain('not-a-campaign');
    });

    it('does not flag a campaign reference that resolves to a campaign', function () {
        $this->customer->update(['traffic_sources' => now()->subDay()->timestamp.'b'.'987654']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        $check = dataQualityCheck('unmatched_campaign_references', $this->shop);

        expect($check['status'])->toBe(GetShopAttributionDataQuality::STATUS_OK)
            ->and($check['items'])->toBe([]);
    });

    it('surfaces the capture counters so nobody has to run a command to see them', function () {
        $day = now()->toDateString();

        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:matched', 8, now()->addDay());
        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:direct', 2, now()->addDay());
        /* Browsing must not dilute the percentage: one identified arrival is followed by a dozen
           own-site page views, and counting those as hits is what made 7% read as capture failing. */
        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:internal', 90, now()->addDay());
        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':hosts', ['app.aiku.io' => 26], now()->addDay());

        $capture = GetShopAttributionDataQuality::run($this->shop)['capture'];

        expect($capture['arrivals'])->toBe(10)
            ->and($capture['identified_pct'])->toBe(80.0)
            ->and($capture['rows'][0]['internal'])->toBe(90)
            ->and($capture['rejected'][0])->toBe(['host' => 'app.aiku.io', 'hits' => 26]);
    });

    it('reports identified as a share of arrivals in the capture stats command too', function () {
        $day = now()->toDateString();

        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:matched', 8, now()->addDay());
        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:direct', 2, now()->addDay());
        Illuminate\Support\Facades\Cache::put('traffic_capture:'.$day.':anon:internal', 90, now()->addDay());

        Illuminate\Support\Facades\Artisan::call('traffic-source:capture-stats', ['--days' => 1]);
        $output = Illuminate\Support\Facades\Artisan::output();

        expect($output)->toContain('Arrivals')
            ->and($output)->toContain('80%')
            ->and($output)->not->toContain('7.2%');
    });
});

describe('customer journey', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('customer journey');

        createTrafficSource($this->shop, 'organic-google', 'Organic Google');
        createTrafficSource($this->shop, 'google-ads', 'Google Ads');
    });

    it('interleaves touches and invoices in chronological order', function () {
        $touchA = now()->subDays(20)->timestamp;
        $touchB = now()->subDays(5)->timestamp;

        $customer = journeyCustomer($this->shop, $touchA.'a|'.$touchB.'b');
        journeyInvoice($customer, now()->subDays(10)->toDateTimeString(), 100);

        $journey = GetCustomerJourney::run($customer->refresh());

        expect(array_column($journey['events'], 'type'))->toBe(['touch', 'invoice', 'touch']);
        expect($journey['events'][1]['net_amount'])->toBe(100.0);
        expect($journey['events'][0]['label'])->toBe('Organic Google');
    });

    it('returns an empty journey for a customer with no touches and no invoices', function () {
        $customer = journeyCustomer($this->shop, null);

        $journey = GetCustomerJourney::run($customer->refresh());

        expect($journey['events'])->toBe([])
            ->and($journey['attribution'])->toBe([])
            ->and($journey['attribution_window_days'])->toBe(90);
    });

    it('flags a touch that falls outside the attribution window of the following purchase', function () {
        $staleTouch  = now()->subDays(200)->timestamp;
        $recentTouch = now()->subDays(3)->timestamp;

        $customer = journeyCustomer($this->shop, $staleTouch.'a|'.$recentTouch.'b');
        journeyInvoice($customer, now()->toDateTimeString(), 50);

        $journey = GetCustomerJourney::run($customer->refresh());

        $touches = array_values(array_filter($journey['events'], fn ($event) => $event['type'] === 'touch'));

        expect($touches[0]['in_window'])->toBeFalse()
            ->and($touches[1]['in_window'])->toBeTrue();
    });

    it('honours the per shop attribution window override', function () {
        $touch = now()->subDays(30)->timestamp;

        $this->shop->settings = array_merge($this->shop->settings ?? [], [
            'marketing' => ['attribution_window_days' => 7],
        ]);
        $this->shop->save();

        $customer = journeyCustomer($this->shop, $touch.'a');

        $journey = GetCustomerJourney::run($customer->refresh());

        expect($journey['attribution_window_days'])->toBe(7)
            ->and($journey['events'][0]['in_window'])->toBeFalse();
    });

    it('caps the timeline at the most recent events and reports how many were omitted', function () {
        $cap    = GetCustomerJourney::MAX_EVENTS;
        $extra  = 5;
        $oldest = now()->subDays($cap + $extra + 1);

        $touches = collect(range(0, $cap + $extra - 1))
            ->map(fn (int $offset) => $oldest->copy()->addDays($offset)->timestamp.'a')
            ->implode('|');

        $customer = journeyCustomer($this->shop, $touches);

        $journey = GetCustomerJourney::run($customer->refresh());

        expect($journey['events'])->toHaveCount($cap)
            ->and($journey['omitted_events'])->toBe($extra)
            ->and($journey['events'][0]['datetime'])->toBe($oldest->copy()->addDays($extra)->toIso8601String())
            ->and($journey['events'][$cap - 1]['datetime'])->toBe($oldest->copy()->addDays($cap + $extra - 1)->toIso8601String());
    });

    it('reports no omitted events for a short journey', function () {
        $customer = journeyCustomer($this->shop, now()->subDays(2)->timestamp.'a');

        expect(GetCustomerJourney::run($customer->refresh())['omitted_events'])->toBe(0);
    });
});

describe('referral traffic sources', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('referral traffic sources');

        $this->referral = createTrafficSource($this->shop, 'referral', 'Referral');
    });

    it('records an unrecognised external referrer as a referral touch carrying its host', function () {
        $touch = GetTrafficSourceFromRefererHeader::run('https://www.esources.co.uk/directory/x');

        expect($touch)->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::REFERRAL->value].'esources.co.uk');
    });

    it('still prefers a known channel over the referral fallback', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://www.google.com/search?q=x'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_GOOGLE->value]);
    });

    it('does not treat our own systems as a referral', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://app.aiku.io/org/aw'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::normaliseHost('not a host'))->toBeNull();
    });

    it('creates a campaign per referring host and shows it in the dashboard top referrers', function () {
        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDay()->timestamp.'qesources.co.uk',
            ])
        );

        createInvoiceFor($customer, $this->shop, now()->toDateTimeString(), 250);

        $campaign = TrafficSourceCampaign::where('traffic_source_id', $this->referral->id)
            ->where('reference', 'esources.co.uk')
            ->first();

        expect($campaign)->not->toBeNull();

        $referrers = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['referrers'])
            ->keyBy('host');

        expect($referrers['esources.co.uk']['registrations'])->toBe(1.0)
            ->and($referrers['esources.co.uk']['revenue'])->toBe(250.0);
    });

    it('counts a referring host\'s visits from the click log, one per browser per day, bots excluded', function () {
        StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDay()->timestamp.'qesources.co.uk',
            ])
        );

        $click = fn (array $overrides = []) => DB::table('traffic_source_clicks')->insert($overrides + [
            'shop_id'      => $this->shop->id,
            'type'         => 'referral',
            'campaign_ref' => 'esources.co.uk',
            'ip'           => '203.0.113.7',
            'user_agent'   => 'Mozilla/5.0',
            'is_bot'       => false,
            'created_at'   => now()->subDay()->toDateTimeString(),
        ]);
        $click();
        $click(['created_at' => now()->subDay()->addHours(3)->toDateTimeString()]);
        $click(['created_at' => now()->toDateTimeString()]);
        $click(['ip' => '198.51.100.9']);
        $click(['is_bot' => true, 'ip' => '192.0.2.1']);

        $referrers = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['referrers'])
            ->keyBy('host');

        expect($referrers['esources.co.uk']['visits'])->toBe(3);
    });

    it('refuses a referral campaign whose reference is not a hostname', function () {
        StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDay()->timestamp.'qnot-a-host',
            ])
        );

        /* Asserted by reference, not by count: createShop() reuses the shop across the file, so the
           referral source still carries the campaign the earlier test created. */
        expect(TrafficSourceCampaign::where('traffic_source_id', $this->referral->id)
            ->where('reference', 'not-a-host')->exists())->toBeFalse();
    });

    /* Primed rather than seeded from the websites table: the test database carries no live domains, and
       what is under test is the exclusion, not the lookup. */
    it('does not record one of our own storefronts as a referral', function () {
        pretendWeOwn('awgifts.eu');

        expect(GetTrafficSourceFromRefererHeader::run('https://awgifts.eu/products'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://www.awgifts.eu/products'))->toBeNull();
    });

    it('drops a referral touch for our own storefront instead of crediting it', function () {
        $domain   = 'awgifts.eu';
        $customer = createOwnCustomer($this->shop, 'referral traffic sources');
        $customer->trafficSources()->detach();

        pretendWeOwn($domain);

        $customer->update([
            'traffic_sources' => now()->subDay()->timestamp.'q'.$domain.'|'.now()->timestamp.'a',
        ]);
        RecalculateTrafficSourceAttribution::run($customer->fresh());

        $credited = $customer->trafficSources()->get();

        expect($credited)->toHaveCount(1)
            ->and($credited->first()->type)->toBe('organic-google')
            ->and((float) $credited->first()->pivot->share)->toBe(1.0);
    });

    it('records the search engines we have no channel of their own for as organic search', function () {
        $searchAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_SEARCH->value];

        expect(GetTrafficSourceFromRefererHeader::run('https://duckduckgo.com/?q=incense'))->toBe($searchAbbr.'duckduckgo.com')
            ->and(GetTrafficSourceFromRefererHeader::run('https://uk.search.yahoo.com/search?p=x'))->toBe($searchAbbr.'uk.search.yahoo.com')
            ->and(GetTrafficSourceFromRefererHeader::run('https://search.brave.com/search?q=x'))->toBe($searchAbbr.'search.brave.com');
    });

    it('separates a search engine from the webmail on the same domain', function () {
        $searchAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_SEARCH->value];

        expect(GetTrafficSourceFromRefererHeader::run('https://search.seznam.cz/?q=x'))->toBe($searchAbbr.'search.seznam.cz')
            ->and(GetTrafficSourceFromRefererHeader::run('https://email.seznam.cz/message/1'))->toBeNull();
    });

    it('counts a click arriving through the google ads redirect as paid google', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://www.googleadservices.com/pagead/aclk?x=1'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::GOOGLE_ADS->value]);
    });

    it('keeps a search engine that has its own channel out of the generic bucket', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://www.google.co.uk/search?q=x'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_GOOGLE->value])
            ->and(GetTrafficSourceFromRefererHeader::run('https://www.bing.com/search?q=x'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_BING->value]);
    });

    it('records no touch for a click arriving from webmail', function () {
        /* Our own mailshot click is already recorded server-side; counting the webmail host as well
           would split that click's credit away from the newsletter. */
        expect(GetTrafficSourceFromRefererHeader::run('https://mail02.orange.fr/inbox/1'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://messageriepro.orange.fr/x'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://email.seznam.cz/message/1'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://poczta.wp.pl/w/message/1'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://outlook.live.com/mail/0/'))->toBeNull();
    });

    it('still records an email marketing platform that is not a mailbox', function () {
        $referralAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::REFERRAL->value];

        expect(GetTrafficSourceFromRefererHeader::run('https://mailchimp.com/blog/x'))->toBe($referralAbbr.'mailchimp.com');
    });

    it('does not record our own mailshot editor as a referral', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://app.getbee.io/editor'))->toBeNull();
    });

    it('records no touch for a webmail provider whose subdomain gives nothing away', function () {
        /* abv.bg serves its webmail from nm20.abv.bg, which no prefix rule would catch. */
        expect(GetTrafficSourceFromRefererHeader::run('https://nm20.abv.bg/mail/1'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://abv.bg/'))->toBeNull()
            ->and(GetTrafficSourceFromRefererHeader::run('https://mail.ru/inbox'))->toBeNull();
    });

    it('reads an assistant filed as a referral by an old cookie as AI, so registration cannot mint a Referral campaign for it', function () {
        $ai       = createTrafficSource($this->shop, TrafficSourcesTypeEnum::AI->value, 'AI Assistants');
        $recorded = now()->subDay()->timestamp;

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => $recorded.'qchatgpt.com|'.$recorded.'qesources.co.uk',
            ])
        );

        $aiAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::AI->value];

        expect($customer->refresh()->traffic_sources)->toBe($recorded.$aiAbbr.'chatgpt.com|'.$recorded.'qesources.co.uk')
            ->and(TrafficSourceCampaign::where('reference', 'chatgpt.com')->pluck('traffic_source_id')->all())->toBe([$ai->id])
            ->and($customer->trafficSources()->pluck('type')->all())->toContain(TrafficSourcesTypeEnum::AI->value);
    });

    it('reclassifies the AI touches recorded before the channel existed', function () {
        $ai       = createTrafficSource($this->shop, TrafficSourcesTypeEnum::AI->value, 'AI Assistants');
        $recorded = now()->subDay()->timestamp;

        /* The AI source already knows the host from arrivals since the channel existed: the old
           Referral row must fold into this one rather than collide with it. */
        $aiCampaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $ai->id,
            'reference'         => 'chatgpt.com',
            'name'              => 'chatgpt.com',
            'type'              => TrafficSourcesTypeEnum::AI->value,
        ]);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => $recorded.'qchatgpt.com|'.$recorded.'qesources.co.uk',
            ])
        );

        /* Two ChatGPT arrivals from one browser and one from another, all filed under Referral on the
           day, plus the day's Referral visit row that counted them. */
        $day = now()->subDay()->startOfDay();
        foreach ([['203.0.113.7', 0], ['203.0.113.7', 2], ['198.51.100.9', 1]] as [$ip, $hours]) {
            DB::table('traffic_source_clicks')->insert([
                'shop_id'      => $this->shop->id,
                'type'         => 'referral',
                'campaign_ref' => 'chatgpt.com',
                'ip'           => $ip,
                'user_agent'   => 'Mozilla/5.0',
                'is_bot'       => false,
                'created_at'   => $day->copy()->addHours($hours)->toDateTimeString(),
            ]);
        }
        DB::table('traffic_source_visits')->insert([
            'shop_id'           => $this->shop->id,
            'traffic_source_id' => $this->referral->id,
            'date'              => $day->toDateString(),
            'visits'            => 5,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        ReclassifyAiTrafficSourceTouches::run();

        expect(DB::table('traffic_source_clicks')->where('campaign_ref', 'chatgpt.com')->where('type', 'ai')->count())->toBe(3)
            ->and(DB::table('traffic_source_visits')->where('traffic_source_id', $this->referral->id)->where('date', $day->toDateString())->value('visits'))->toBe(3)
            ->and(DB::table('traffic_source_visits')->where('traffic_source_id', $ai->id)->where('date', $day->toDateString())->value('visits'))->toBe(2);

        $aiAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::AI->value];

        expect($customer->refresh()->traffic_sources)
            ->toBe($recorded.$aiAbbr.'chatgpt.com|'.$recorded.'qesources.co.uk')
            ->and(TrafficSourceCampaign::where('reference', 'chatgpt.com')->pluck('id')->all())->toBe([$aiCampaign->id])
            ->and($customer->trafficSources()->wherePivot('traffic_source_campaign_id', $aiCampaign->id)->exists())->toBeTrue()
            ->and($customer->trafficSources()->pluck('type')->all())
            ->toContain(TrafficSourcesTypeEnum::AI->value)
            ->and(TrafficSourceCampaign::where('reference', 'esources.co.uk')->value('traffic_source_id'))
            ->toBe($this->referral->id);
    });

    it('lets every shop carry the same referring host as its own campaign', function () {
        list(, , $otherShop) = createOwnShop('referral traffic sources other shop');
        $otherReferral = createTrafficSource($otherShop, 'referral', 'Referral');
        $host          = 'tradeleads.co.uk';

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), ['traffic_sources' => now()->subDay()->timestamp.'q'.$host])
        );
        $otherCustomer = StoreCustomer::make()->action(
            $otherShop,
            array_merge(Customer::factory()->definition(), ['traffic_sources' => now()->subDay()->timestamp.'q'.$host])
        );

        $campaign      = TrafficSourceCampaign::where('traffic_source_id', $this->referral->id)->where('reference', $host)->first();
        $otherCampaign = TrafficSourceCampaign::where('traffic_source_id', $otherReferral->id)->where('reference', $host)->first();

        expect($campaign)->not->toBeNull()
            ->and($otherCampaign)->not->toBeNull()
            ->and($otherCampaign->id)->not->toBe($campaign->id)
            ->and($customer->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBe($campaign->id)
            ->and($otherCustomer->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBe($otherCampaign->id);
    });

    it('keeps an ad-platform campaign id unique across shops', function () {
        list(, , $otherShop) = createOwnShop('referral traffic sources other shop');
        $googleAds      = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $otherGoogleAds = createTrafficSource($otherShop, 'google-ads', 'Google Ads');

        campaignFor($googleAds, '777000123');

        expect(fn () => TrafficSourceCampaign::create([
            'traffic_source_id' => $otherGoogleAds->id,
            'reference'         => '777000123',
            'name'              => '777000123',
            'type'              => 'google-ads',
        ]))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
    });

    it('repairs the shops whose host campaigns were locked out by the old table-wide uniqueness', function () {
        list(, , $otherShop) = createOwnShop('referral traffic sources other shop');
        $otherReferral = createTrafficSource($otherShop, 'referral', 'Referral');
        $host          = 'findabusiness.co.uk';
        $recorded      = now()->subDay()->timestamp;

        campaignFor($this->referral, $host);

        $customer = StoreCustomer::make()->action(
            $otherShop,
            array_merge(Customer::factory()->definition(), ['traffic_sources' => $recorded.'q'.$host])
        );
        $undecidedCustomer = StoreCustomer::make()->action(
            $otherShop,
            array_merge(Customer::factory()->definition(), ['traffic_sources' => $recorded.'q'.$host.'|'.$recorded.'qother-directory.co.uk'])
        );

        $orderFor = fn (Customer $orderCustomer) => \App\Actions\Ordering\Order\StoreOrder::make()->action($orderCustomer, [
            'reference'        => 'ref-'.$orderCustomer->id,
            'date'             => now()->toDateString(),
            'customer_id'      => $orderCustomer->id,
            'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
            'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        ]);
        $order          = $orderFor($customer);
        $undecidedOrder = $orderFor($undecidedCustomer);

        foreach ([$order, $undecidedOrder] as $snapshotOrder) {
            $snapshotOrder->trafficSources()->detach();
            $snapshotOrder->trafficSources()->attach($otherReferral->id, [
                'share'             => 1.0,
                'attribution_model' => ProcessTrafficSourceShare::ATTRIBUTION_LINEAR,
            ]);
        }

        TrafficSourceCampaign::where('traffic_source_id', $otherReferral->id)->where('reference', $host)->delete();

        expect($customer->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBeNull();

        $summary = RepairHostReferencedCampaignAttribution::run($otherShop);

        $otherCampaign = TrafficSourceCampaign::where('traffic_source_id', $otherReferral->id)->where('reference', $host)->first();

        expect($otherCampaign)->not->toBeNull()
            ->and($customer->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBe($otherCampaign->id)
            ->and($order->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBe($otherCampaign->id)
            ->and($undecidedOrder->trafficSources()->first()->pivot->traffic_source_campaign_id)->toBeNull()
            ->and($undecidedCustomer->trafficSources()->pluck('traffic_source_campaign_id')->filter()->count())->toBe(2)
            ->and($summary)->toMatchArray(['customers' => 2, 'orders' => 1, 'orders_ambiguous' => 1, 'failed' => 0])
            ->and(TrafficSourceCampaign::where('traffic_source_id', $this->referral->id)->where('reference', $host)->exists())->toBeTrue();
    });

    it('records an arrival from an AI assistant as AI traffic, named by the assistant', function () {
        $aiAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::AI->value];

        expect(GetTrafficSourceFromRefererHeader::run('https://chatgpt.com/c/abc'))->toBe($aiAbbr.'chatgpt.com')
            ->and(GetTrafficSourceFromRefererHeader::run('https://claude.ai/chat/1'))->toBe($aiAbbr.'claude.ai')
            ->and(GetTrafficSourceFromRefererHeader::run('https://www.perplexity.ai/search/x'))->toBe($aiAbbr.'perplexity.ai')
            ->and(GetTrafficSourceFromRefererHeader::run('https://copilot.microsoft.com/chats/1'))->toBe($aiAbbr.'copilot.microsoft.com');
    });

    it('keeps Gemini out of organic Google', function () {
        expect(GetTrafficSourceFromRefererHeader::run('https://gemini.google.com/app/1'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::AI->value].'gemini.google.com')
            ->and(GetTrafficSourceFromRefererHeader::run('https://www.google.com/search?q=x'))
            ->toBe(TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_GOOGLE->value]);
    });

    it('groups AI traffic as its own channel group', function () {
        expect(TrafficSourcesTypeEnum::AI->group()['key'])->toBe('ai')
            ->and(TrafficSourcesTypeEnum::REFERRAL->group()['key'])->toBe('other')
            ->and(TrafficSourcesTypeEnum::hostReferenced())->toContain(TrafficSourcesTypeEnum::AI)
            ->and(TrafficSourcesTypeEnum::referrerKind(TrafficSourcesTypeEnum::AI->value))->toBe('ai');
    });

    it('keeps a search engine matched before the webmail rules can reject it', function () {
        $searchAbbr = TrafficSourcesTypeEnum::abbr()[TrafficSourcesTypeEnum::ORGANIC_SEARCH->value];

        expect(GetTrafficSourceFromRefererHeader::run('https://search.seznam.cz/?q=x'))->toBe($searchAbbr.'search.seznam.cz');
    });
});

describe('showing a traffic source', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('showing a traffic source');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->organic   = createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        $this->customer = createOwnCustomer($this->shop, 'showing a traffic source');
        $this->customer->trafficSources()->detach();
    });

    it('lists the customers attributed to a traffic source', function () {
        $this->customer->update(['traffic_sources' => '1700000000b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        fakeRouteForCustomers();

        $customers = IndexCustomers::make()->handle($this->googleAds, TrafficSourceTabsEnum::CUSTOMERS->value);

        expect($customers->pluck('id'))->toContain($this->customer->id);
    });

    it('shows how much of a shared customer the source actually owns', function () {
        $this->customer->update(['traffic_sources' => '1700000000b|1700000100a']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        fakeRouteForCustomers();

        $row = IndexCustomers::make()->handle($this->googleAds, TrafficSourceTabsEnum::CUSTOMERS->value)
            ->firstWhere('id', $this->customer->id);

        expect((float) $row->attribution_share)->toBe(0.5);
    });

    it('excludes customers attributed to a different source', function () {
        $this->customer->update(['traffic_sources' => '1700000000b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        fakeRouteForCustomers();

        $customers = IndexCustomers::make()->handle($this->organic, TrafficSourceTabsEnum::CUSTOMERS->value);

        expect($customers->pluck('id'))->not->toContain($this->customer->id);
    });

    it('lists an attributed revenue that adds up to the channel total', function () {
        $this->customer->update(['traffic_sources' => '1700000000b|1700000100a']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        journeyInvoice($this->customer, '2023-12-01', 100);
        TrafficSourceHydrateCustomers::run($this->googleAds);

        fakeRouteForCustomers();

        $row = IndexCustomers::make()->handle($this->googleAds, TrafficSourceTabsEnum::CUSTOMERS->value)
            ->firstWhere('id', $this->customer->id);

        expect(round((float) $row->attributed_revenue, 2))->toBe(50.0)
            ->and(round((float) $row->attributed_revenue, 2))
            ->toBe(round((float) $this->googleAds->refresh()->stats->total_customer_revenue, 2));
    });

    it('leaves trade placed before the touch out of the attributed revenue', function () {
        $this->customer->update(['traffic_sources' => '1700000000b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        fakeRouteForCustomers();

        $attributedRevenue = fn () => (float) IndexCustomers::make()
            ->handle($this->googleAds, TrafficSourceTabsEnum::CUSTOMERS->value)
            ->firstWhere('id', $this->customer->id)
            ->attributed_revenue;

        $before = $attributedRevenue();

        journeyInvoice($this->customer, '2020-01-01', 500);

        expect(round($attributedRevenue(), 2))->toBe(round($before, 2));
    });
});

describe('campaign stats', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('campaign stats');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
    });

    it('rolls a campaign\'s attributed customers and revenue into its own stats', function () {
        $reference = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDays(10)->timestamp.'b'.$reference,
            ])
        );

        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 900);

        foreach (range(1, 3) as $ignored) {
            createDispatchedOrderFor($customer, $this->shop, now()->subDay()->toDateTimeString());
        }

        $campaign = TrafficSourceCampaign::where('reference', $reference)->firstOrFail();
        TrafficSourceCampaignHydrateStats::run($campaign);

        $stats = $campaign->stats()->first();

        expect((float) $stats->number_customers)->toBe(1.0);
        expect((float) $stats->total_customer_revenue)->toBe(900.0);
        expect((float) $stats->number_customer_purchases)->toBe(3.0);
    });

    it('rolls campaign level spend into the campaign stats', function () {
        $campaign = campaignFor($this->googleAds, (string) random_int(10000000000, 99999999999));

        StoreTrafficSourceCost::run($this->googleAds, [
            'date'                       => now()->subDay()->toDateString(),
            'source_amount'              => 120.00,
            'source_currency_id'         => $this->shop->currency_id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        TrafficSourceCampaignHydrateStats::run($campaign);

        expect((float) $campaign->stats()->first()->total_cost)->toBe(120.0);
    });

    it('keeps a campaign with spend but no customers visible', function () {
        $campaign = campaignFor($this->googleAds, (string) random_int(10000000000, 99999999999));

        StoreTrafficSourceCost::run($this->googleAds, [
            'date'                       => now()->subDay()->toDateString(),
            'source_amount'              => 75.00,
            'source_currency_id'         => $this->shop->currency_id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        TrafficSourceCampaignHydrateStats::run($campaign);
        $stats = $campaign->stats()->first();

        expect((float) $stats->total_cost)->toBe(75.0);
        expect((float) $stats->number_customers)->toBe(0.0);
        expect((float) $stats->total_customer_revenue)->toBe(0.0);
    });

    it('never lets a source\'s campaigns claim more than the source itself', function () {
        $first  = (string) random_int(10000000000, 99999999999);
        $second = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDays(10)->timestamp.'b'.$first.'|'.now()->subDays(9)->timestamp.'b'.$second,
            ])
        );

        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 1000);

        TrafficSourceHydrateCustomers::run($this->googleAds);

        $campaignRevenue = 0.0;
        foreach ([$first, $second] as $reference) {
            $campaign = TrafficSourceCampaign::where('reference', $reference)->firstOrFail();
            TrafficSourceCampaignHydrateStats::run($campaign);
            $campaignRevenue += (float) $campaign->stats()->first()->total_customer_revenue;
        }

        // The two campaigns split this customer's revenue between them, never duplicating it...
        expect($campaignRevenue)->toBe(1000.0);

        // ...and campaigns can never claim more than the source they belong to. (Other tests in this file
        // share the shop, so the source legitimately carries their customers too - hence not equality.)
        expect($campaignRevenue)
            ->toBeLessThanOrEqual(round((float) $this->googleAds->stats()->first()->total_customer_revenue, 2));
    });

    it('hydrates every campaign through the artisan command', function () {
        $campaign = campaignFor($this->googleAds, (string) random_int(10000000000, 99999999999));

        StoreTrafficSourceCost::run($this->googleAds, [
            'date'                       => now()->subDay()->toDateString(),
            'source_amount'              => 33.00,
            'source_currency_id'         => $this->shop->currency_id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        Artisan::call('traffic-source:hydrate-campaign-stats', ['--shop' => $this->shop->slug]);

        expect((float) $campaign->stats()->first()->total_cost)->toBe(33.0);
    });

    it('reports campaign performance for the selected period on the dashboard', function () {
        $reference = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDays(10)->timestamp.'b'.$reference,
            ])
        );

        $campaign = TrafficSourceCampaign::where('reference', $reference)->firstOrFail();

        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 400);

        StoreTrafficSourceCost::run($this->googleAds, [
            'date'                       => now()->subDay()->toDateString(),
            'source_amount'              => 100.00,
            'source_currency_id'         => $this->shop->currency_id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        $campaigns = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['campaigns'])
            ->keyBy('name');

        expect($campaigns[$campaign->name]['spend'])->toBe(100.0);
        expect($campaigns[$campaign->name]['revenue'])->toBe(400.0);
        expect($campaigns[$campaign->name]['roas'])->toBe(4.0);
    });

    it('counts a campaign\'s registrations as customers rather than as invoices', function () {
        $reference = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDays(10)->timestamp.'b'.$reference,
            ])
        );

        $campaign = TrafficSourceCampaign::where('reference', $reference)->firstOrFail();

        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 400);
        createInvoiceFor($customer, $this->shop, now()->subDay()->toDateTimeString(), 200);

        $campaigns = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['campaigns'])
            ->keyBy('name');

        expect($campaigns[$campaign->name]['registrations'])->toBe(1.0)
            ->and($campaigns[$campaign->name]['revenue'])->toBe(600.0);
    });

    it('does not credit a campaign with a registration that preceded its touch', function () {
        $reference = (string) random_int(10000000000, 99999999999);

        $customer = StoreCustomer::make()->action(
            $this->shop,
            array_merge(Customer::factory()->definition(), [
                'traffic_sources' => now()->subDay()->timestamp.'b'.$reference,
            ])
        );

        $customer->update(['created_at' => now()->subDays(5)]);
        $campaign = TrafficSourceCampaign::where('reference', $reference)->firstOrFail();

        createInvoiceFor($customer, $this->shop, now()->toDateTimeString(), 400);

        $campaigns = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['campaigns'])
            ->keyBy('name');

        expect($campaigns[$campaign->name]['registrations'])->toBe(0.0);
    });
});

describe('campaign channel type', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('campaign channel type');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $this->token = $this->shop->createToken('ads-script', [ReceiveTrafficSourceCostWebhook::ABILITY])->plainTextToken;

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
    });

    it('labels a campaign with the channel type the ad platform reports', function () {
        $reference = 'ref-'.uniqid();

        postChannelTypeCosts([[
            'date'          => '2026-08-07',
            'campaign'      => $reference,
            'campaign_name' => 'Brand Video Push',
            'channel_type'  => 'VIDEO',
            'amount'        => 42.50,
        ]], $this->token)->assertOk();

        expect(TrafficSourceCampaign::where('reference', $reference)->first()->channel_type)->toBe('VIDEO');
    });

    it('fills in the channel type of a campaign that was created by a click', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->googleAds->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Known from a gclid only',
            'type'              => 'google-ads',
        ]);

        expect($campaign->channel_type)->toBeNull();

        postChannelTypeCosts([[
            'date'         => '2026-08-07',
            'campaign'     => $campaign->reference,
            'channel_type' => 'PERFORMANCE_MAX',
            'amount'       => 10.00,
        ]], $this->token)->assertOk();

        expect($campaign->refresh()->channel_type)->toBe('PERFORMANCE_MAX');
    });

    it('keeps the spend on the same channel the touch history knows, whatever the label says', function () {
        $reference = 'ref-'.uniqid();

        postChannelTypeCosts([[
            'date'         => '2026-08-07',
            'campaign'     => $reference,
            'channel_type' => 'VIDEO',
            'amount'       => 99.00,
        ]], $this->token)->assertOk();

        $campaign = TrafficSourceCampaign::where('reference', $reference)->first();

        expect($campaign->traffic_source_id)->toBe($this->googleAds->id)
            ->and($campaign->type)->toBe('google-ads')
            ->and((float) TrafficSourceCost::where('traffic_source_campaign_id', $campaign->id)->first()->source_amount)->toBe(99.00);
    });

    it('still accepts a script that has not been updated to send a channel type', function () {
        $reference = 'ref-'.uniqid();

        postChannelTypeCosts([[
            'date'     => '2026-08-07',
            'campaign' => $reference,
            'amount'   => 5.00,
        ]], $this->token)->assertOk();

        expect(TrafficSourceCampaign::where('reference', $reference)->first()->channel_type)->toBeNull();
    });
});

describe('traffic source costs', function () {
    /**
     * IndexTrafficSources names its paginator after the current route, which does not exist when the
     * action is called directly rather than through a request.
     */
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('traffic source costs');

        $this->trafficSource = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->currency      = $this->shop->currency;

        // The shop and traffic source are shared across the tests in this file, so clear anything a
        // previous test left on them.
        TrafficSourceCost::where('traffic_source_id', $this->trafficSource->id)->delete();
        $this->trafficSource->stats()->updateOrCreate(
            ['traffic_source_id' => $this->trafficSource->id],
            [
                'total_cost'                 => 0,
                'org_total_cost'             => 0,
                'total_customer_revenue'     => 0,
                'org_total_customer_revenue' => 0,
                'number_customers'           => 0,
            ]
        );
    });

    it('records a cost and rolls it into the traffic source stats', function () {
        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'               => '2026-08-01',
            'source_amount'      => 153.22,
            'source_currency_id' => $this->currency->id,
        ]);

        TrafficSourceHydrateCosts::run($this->trafficSource);

        expect((float) $this->trafficSource->stats()->first()->total_cost)->toBe(153.22);
    });

    it('keeps the originally billed amount alongside the converted one', function () {
        $cost = StoreTrafficSourceCost::run($this->trafficSource, [
            'date'               => '2026-08-01',
            'source_amount'      => 99.5,
            'source_currency_id' => $this->currency->id,
        ]);

        expect((float) $cost->source_amount)->toBe(99.5);
        expect($cost->source_currency_id)->toBe($this->currency->id);
        expect((float) $cost->amount)->toBe(99.5);
    });

    it('updates rather than duplicates when the same day is imported again', function () {
        foreach ([100.00, 137.65] as $amount) {
            StoreTrafficSourceCost::run($this->trafficSource, [
                'date'               => '2026-08-01',
                'source_amount'      => $amount,
                'source_currency_id' => $this->currency->id,
            ]);
        }

        $costs = TrafficSourceCost::where('traffic_source_id', $this->trafficSource->id)->get();

        expect($costs)->toHaveCount(1);
        expect((float) $costs->first()->source_amount)->toBe(137.65);
    });

    it('keeps campaign level and source level spend as separate rows for the same day', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'camp-'.uniqid(),
            'name'              => 'August Push',
            'type'              => 'search',
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'               => '2026-08-01',
            'source_amount'      => 40.00,
            'source_currency_id' => $this->currency->id,
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'                       => '2026-08-01',
            'source_amount'              => 60.00,
            'source_currency_id'         => $this->currency->id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        TrafficSourceHydrateCosts::run($this->trafficSource);

        expect(TrafficSourceCost::where('traffic_source_id', $this->trafficSource->id)->count())->toBe(2);
        expect((float) $this->trafficSource->stats()->first()->total_cost)->toBe(100.0);
    });

    it('sums spend across days', function () {
        foreach (['2026-08-01' => 10.00, '2026-08-02' => 15.50] as $date => $amount) {
            StoreTrafficSourceCost::run($this->trafficSource, [
                'date'               => $date,
                'source_amount'      => $amount,
                'source_currency_id' => $this->currency->id,
            ]);
        }

        TrafficSourceHydrateCosts::run($this->trafficSource);

        expect((float) $this->trafficSource->stats()->first()->total_cost)->toBe(25.5);
    });

    it('exposes cost, roas and cac on the shop traffic sources listing', function () {
        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'               => '2026-08-01',
            'source_amount'      => 50.00,
            'source_currency_id' => $this->currency->id,
        ]);

        TrafficSourceHydrateCosts::run($this->trafficSource);

        $this->trafficSource->stats()->update([
            'total_customer_revenue' => 200.00,
            'number_customers'       => 4,
        ]);

        fakeCurrentRoute();

        $row = IndexTrafficSources::make()->handle($this->shop)
            ->firstWhere('id', $this->trafficSource->id);

        expect((float) $row->cost)->toBe(50.0);
        expect((float) $row->roas)->toBe(4.0);
        expect((float) $row->cac)->toBe(12.5);
    });

    it('lists the shop Google Ads campaigns with their spend', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Spring Sale',
            'type'              => 'google-ads',
            'data'              => [
                'status'        => 'ENABLED',
                'channel_type'  => 'SEARCH',
                'budget_amount' => 25.00,
                'currency'      => $this->currency->code,
            ],
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'                       => now()->subDays(1)->toDateString(),
            'source_amount'              => 10.00,
            'source_currency_id'         => $this->currency->id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        fakeCurrentRoute();

        $row = IndexGoogleAdsCampaigns::make()->handle($this->shop)
            ->firstWhere('id', $campaign->id);

        expect($row->name)->toBe('Spring Sale');
        expect($row->status)->toBe('ENABLED');
        expect((float) $row->spend)->toBe(10.0);
    });

    it('lists only active Google Ads campaigns unless asked for other statuses', function () {
        $campaigns = collect([
            'serving'   => ['status' => 'ENABLED', 'primary_status' => 'ELIGIBLE'],
            'limited'   => ['status' => 'ENABLED', 'primary_status' => 'LIMITED'],
            'paused'    => ['status' => 'PAUSED', 'primary_status' => 'PAUSED'],
            'ended'     => ['status' => 'ENABLED', 'primary_status' => 'ENDED'],
            'removed'   => ['status' => 'REMOVED'],
            'unread'    => [],
        ])->map(fn (array $data, string $name) => TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Status '.$name,
            'type'              => 'google-ads',
            'data'              => $data,
        ]));

        $ghostReference = (string) random_int(10000000000, 99999999999);
        $campaigns['ghost'] = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => $ghostReference,
            'name'              => $ghostReference,
            'type'              => 'google-ads',
        ]);

        $spendingReference = (string) random_int(10000000000, 99999999999);
        $campaigns['unnamed'] = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => $spendingReference,
            'name'              => $spendingReference,
            'type'              => 'google-ads',
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'                       => now()->subDays(1)->toDateString(),
            'source_amount'              => 5.00,
            'source_currency_id'         => $this->currency->id,
            'traffic_source_campaign_id' => $campaigns['unnamed']->id,
        ]);

        $campaigns['draft'] = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Status draft',
            'type'              => 'google-ads',
            'state'             => GoogleAdsCampaignStateEnum::IN_PROCESS,
            'data'              => [],
        ]);

        fakeCurrentRoute();

        $listed = fn () => IndexGoogleAdsCampaigns::make()->handle($this->shop)->pluck('id')
            ->intersect($campaigns->pluck('id'))
            ->map(fn (int $id) => $campaigns->search(fn ($campaign) => $campaign->id === $id))
            ->sort()->values()->all();

        expect($listed())->toBe(['limited', 'serving', 'unnamed', 'unread']);

        request()->merge(['elements' => ['status' => 'paused,ended']]);
        expect($listed())->toBe(['ended', 'paused', 'removed']);

        request()->merge(['elements' => ['status' => 'in_process']]);
        expect($listed())->toBe(['draft']);

        request()->merge(['elements' => ['status' => 'active,paused,ended,in_process']]);
        expect($listed())->toHaveCount(8)->not->toContain('ghost');

        request()->offsetUnset('elements');
    });

    it('shows a Google Ads campaign with its spend', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Spring Sale',
            'type'              => 'google-ads',
            'data'              => [
                'status'        => 'ENABLED',
                'channel_type'  => 'SEARCH',
                'budget_amount' => 25.00,
                'currency'      => $this->currency->code,
            ],
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'                       => now()->subDays(1)->toDateString(),
            'source_amount'              => 10.00,
            'source_currency_id'         => $this->currency->id,
            'traffic_source_campaign_id' => $campaign->id,
        ]);

        $testRequest = \Illuminate\Http\Request::create('/'.$this->organisation->slug.'/'.$this->shop->slug.'/'.$campaign->slug);
        $adminUser   = createAdminGuest($this->organisation->group)->getUser();
        $route = (new Route('GET', '/{organisation}/{shop}/{trafficSourceCampaign}', []))->name('test.traffic_sources.show');
        $route->bind($testRequest);
        $testRequest->setRouteResolver(fn () => $route);
        $actionRequest = \Lorisleiva\Actions\ActionRequest::createFrom($testRequest);
        request()->setUserResolver(fn () => $adminUser);
        $actionRequest->setUserResolver(fn () => $adminUser);

        $action          = ShowGoogleAdsCampaign::make();
        $model           = $action->asController($this->organisation, $this->shop, $campaign, $actionRequest);
        $inertiaResponse = $action->htmlResponse($model, $actionRequest);

        $reflection = new ReflectionClass($inertiaResponse);
        $component  = $reflection->getProperty('component');
        $component->setAccessible(true);
        $props = $reflection->getProperty('props');
        $props->setAccessible(true);

        expect($component->getValue($inertiaResponse))->toBe('Org/Shop/CRM/GoogleAdsCampaign');
        expect($props->getValue($inertiaResponse)['campaign']['name'])->toBe('Spring Sale');
    });

    it('aggregates period spend per channel into the marketing overview', function () {
        $organic = createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        foreach ([2, 1] as $daysAgo) {
            StoreTrafficSourceCost::run($this->trafficSource, [
                'date'               => now()->subDays($daysAgo)->toDateString(),
                'source_amount'      => 100.00,
                'source_currency_id' => $this->currency->id,
            ]);
        }
        TrafficSourceHydrateCosts::run($this->trafficSource);

        // A channel with attributed customers but no spend still has to appear, with no ROAS to show.
        $customer = createOwnCustomer($this->shop, 'traffic source costs');
        $customer->trafficSources()->detach();
        $customer->update(['traffic_sources' => now()->subDays(2)->timestamp.'a']);
        App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution::run($customer->fresh());

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt());
        $channels = collect($overview['channels'])->keyBy('type');

        expect($overview['totals']['spend'])->toBe(200.0);
        expect($overview['currency_code'])->toBe($this->currency->code);
        expect((float) $channels['google-ads']['spend'])->toBe(200.0);
        expect($channels['organic-google']['roas'])->toBeNull();
        expect($channels['organic-google']['registrations'])->toBe(1.0);
    });

    it('reports a null roas and cac in the overview when nothing was spent', function () {
        $overview = GetShopMarketingOverview::run($this->shop);

        expect($overview['totals']['spend'])->toBe(0.0);
        expect($overview['totals']['roas'])->toBeNull();
        expect($overview['totals']['cac'])->toBeNull();
        expect($overview['spend_by_day'])->toBe([]);
    });

    it('reports no roas or cac for a source with no recorded spend', function () {
        $this->trafficSource->stats()->update([
            'total_customer_revenue' => 200.00,
            'number_customers'       => 4,
        ]);

        fakeCurrentRoute();

        $row = IndexTrafficSources::make()->handle($this->shop)
            ->firstWhere('id', $this->trafficSource->id);

        expect($row->roas)->toBeNull();
        expect($row->cac)->toBeNull();
    });

    it('renders whole share weighted counts without decimals and keeps genuine fractions', function () {
        $this->trafficSource->stats()->update([
            'number_customers'          => 333.00,
            'number_customer_purchases' => 0.50,
        ]);

        fakeCurrentRoute();

        $row = IndexTrafficSources::make()->handle($this->shop)
            ->firstWhere('id', $this->trafficSource->id);

        expect($row->number_customers)->toBe('333')
            ->and($row->number_customer_purchases)->toBe('0.5');
    });
});

describe('importing costs from a csv', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('importing costs from a csv');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->metaAds   = createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
    });

    it('imports spend from a csv', function () {
        $currency = $this->shop->currency->code;

        $exit = importCosts([
            "{$this->shop->slug},google-ads,,2026-08-01,153.22,{$currency}",
            "{$this->shop->slug},meta-ads,,2026-08-01,88.40,{$currency}",
        ]);

        expect($exit)->toBe(0);

        $costs = TrafficSourceCost::where('shop_id', $this->shop->id)->get();
        expect($costs)->toHaveCount(2);
        expect((float) $costs->firstWhere('traffic_source_id', $this->googleAds->id)->source_amount)->toBe(153.22);
    });

    it('matches a campaign by the reference the touch history already stores', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->googleAds->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'August Push',
            'type'              => 'search',
        ]);

        importCosts([
            "{$this->shop->slug},google-ads,{$campaign->reference},2026-08-01,25.00,{$this->shop->currency->code}",
        ]);

        $cost = TrafficSourceCost::where('shop_id', $this->shop->id)->first();
        expect($cost->traffic_source_campaign_id)->toBe($campaign->id);
    });

    it('rejects the row and reports failure when the traffic source is unknown', function () {
        $exit = importCosts([
            "{$this->shop->slug},not-a-real-source,,2026-08-01,10.00,{$this->shop->currency->code}",
        ]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('rejects a bad row without discarding the good ones around it', function () {
        $currency = $this->shop->currency->code;

        $exit = importCosts([
            "{$this->shop->slug},google-ads,,2026-08-01,10.00,{$currency}",
            "{$this->shop->slug},nonsense,,2026-08-01,10.00,{$currency}",
            "{$this->shop->slug},meta-ads,,2026-08-01,20.00,{$currency}",
        ]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(2);
    });

    it('writes nothing in dry run mode', function () {
        $exit = importCosts(
            ["{$this->shop->slug},google-ads,,2026-08-01,10.00,{$this->shop->currency->code}"],
            ['--dry-run' => true]
        );

        expect($exit)->toBe(0);
        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('is safe to import the same report twice', function () {
        $row = "{$this->shop->slug},google-ads,,2026-08-01,153.22,{$this->shop->currency->code}";

        importCosts([$row]);
        importCosts([$row]);

        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(1);
    });

    it('fails clearly when the header is missing a column', function () {
        $path = tempnam(sys_get_temp_dir(), 'costs').'.csv';
        file_put_contents($path, "shop,source,date,amount\nuk,google-ads,2026-08-01,10\n");

        expect(Artisan::call('traffic-source:import-costs', ['file' => $path]))->toBe(1);
    });
});

describe('the cost webhook', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('the cost webhook');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();

        $this->token = $this->shop->createToken('Test Agency', [ReceiveTrafficSourceCostWebhook::ABILITY])->plainTextToken;
    });

    it('stores spend posted with a valid token', function () {
        $response = postCosts($this->token, costPayload());

        $response->assertOk()->assertJsonPath('stored', 1);

        $cost = TrafficSourceCost::where('shop_id', $this->shop->id)->first();
        expect((float) $cost->source_amount)->toBe(153.22)
            ->and($cost->traffic_source_id)->toBe($this->googleAds->id);

        $campaign = TrafficSourceCampaign::find($cost->traffic_source_campaign_id);
        expect($campaign->reference)->toBe('21723300927')
            ->and($campaign->name)->toBe('Brand');
    });

    it('rejects a request with no token or a made up one', function () {
        postCosts('', costPayload())->assertForbidden();
        postCosts('999|nonsense', costPayload())->assertForbidden();

        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('rejects a token belonging to another shop', function () {
        $otherShop  = StoreShop::run($this->organisation, Shop::factory()->definition());
        $otherToken = $otherShop->createToken('Other Agency', [ReceiveTrafficSourceCostWebhook::ABILITY])->plainTextToken;

        postCosts($otherToken, costPayload(['shop' => $this->shop->slug]))->assertForbidden();

        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('rejects a shop token minted for something other than costs', function () {
        $wrongAbility = $this->shop->createToken('Reporting', ['reports'])->plainTextToken;

        postCosts($wrongAbility, costPayload())->assertForbidden();
    });

    it('does not double count when the same day is posted twice', function () {
        postCosts($this->token, costPayload())->assertOk();
        postCosts($this->token, costPayload())->assertOk();

        $costs = TrafficSourceCost::where('shop_id', $this->shop->id)->get();
        expect($costs)->toHaveCount(1)
            ->and((float) $costs->first()->source_amount)->toBe(153.22);
    });

    it('updates the day when a corrected figure is posted', function () {
        postCosts($this->token, costPayload())->assertOk();
        postCosts($this->token, costPayload([
            'costs' => [['date' => '2026-08-06', 'campaign' => '21723300927', 'amount' => 160.00]],
        ]))->assertOk();

        $costs = TrafficSourceCost::where('shop_id', $this->shop->id)->get();
        expect($costs)->toHaveCount(1)
            ->and((float) $costs->first()->source_amount)->toBe(160.00);
    });

    it('rejects a malformed payload without writing anything', function () {
        postCosts($this->token, ['source' => 'google-ads'])->assertStatus(422);
        postCosts($this->token, costPayload(['source' => 'not-a-source']))->assertStatus(422);
        postCosts($this->token, costPayload([
            'costs' => [['date' => '06/08/2026', 'amount' => 'lots']],
        ]))->assertStatus(422);

        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('rejects an unknown currency', function () {
        postCosts($this->token, costPayload(['currency' => 'ZZZ']))->assertStatus(422);

        expect(TrafficSourceCost::where('shop_id', $this->shop->id)->count())->toBe(0);
    });

    it('revokes a token so it stops working', function () {
        postCosts($this->token, costPayload())->assertOk();

        $tokenId = explode('|', $this->token)[0];

        expect(Artisan::call('traffic-source:cost-token', ['--revoke' => $tokenId]))->toBe(0);

        postCosts($this->token, costPayload())->assertForbidden();
    });
});

describe('fetching meta ads costs', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('fetching meta ads costs');

        $this->metaAds      = createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');
        $this->instagramAds = createTrafficSource($this->shop, 'instagram-ads', 'Instagram Ads');

        $settings = $this->shop->settings ?? [];
        data_set($settings, 'meta_ads', ['ad_account_id' => '1234567890']);
        $this->shop->update(['settings' => $settings]);

        config()->set('services.meta_ads.access_token', 'system-user-token');

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
    });

    it('stores a day of campaign spend from the insights api', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000001', 88.40, $this->shop->currency->code),
                metaRow('120000002', 12.10, $this->shop->currency->code),
            ])),
        ]);

        $exit = Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(0);

        $costs = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();
        expect($costs)->toHaveCount(2);
        expect((float) $costs->sum('source_amount'))->toBe(100.50);
    });

    it('credits spend to the campaign the touch history already knows', function () {
        $campaign = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->metaAds->id,
            'reference'         => '120000003',
            'name'              => 'August Push',
            'type'              => 'meta-ads',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000003', 25.00, $this->shop->currency->code),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $cost = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->first();
        expect($cost->traffic_source_campaign_id)->toBe($campaign->id);
    });

    it('replaces rather than adds when the same day is fetched twice', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(metaInsights([metaRow('120000004', 50.00, $this->shop->currency->code)]))
                ->push(metaInsights([metaRow('120000004', 57.25, $this->shop->currency->code)])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);
        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $costs = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();
        expect($costs)->toHaveCount(1);
        expect((float) $costs->first()->source_amount)->toBe(57.25);
    });

    it('follows pagination so a long day is not silently cut short', function () {
        /* Order matters: the stubs are filtered and the FIRST match answers, so the page-two pattern
           has to come before the catch-all. Behind it, the catch-all answers page two as well, the
           command follows a next link back to the page it just read, and the repeated-page guard
           ends the run one page short. */
        Http::fake([
            'graph.facebook.com/*page2*' => Http::response(metaInsights([
                metaRow('120000006', 10.00, $this->shop->currency->code),
            ])),
            'graph.facebook.com/*' => Http::response(metaInsights(
                [metaRow('120000005', 10.00, $this->shop->currency->code)],
                'https://graph.facebook.com/v21.0/act_1234567890/insights?page2=1'
            )),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(2);
    });

    it('skips campaign days that cost nothing', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000007', 0, $this->shop->currency->code),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(0);
        expect(TrafficSourceCampaign::where('reference', '120000007')->first())->toBeNull();
    });

    it('fails loudly when meta rejects the token', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.']], 401),
        ]);

        $exit = Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(0);
    });

    it('reports instagram spend as its own channel', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000009', 40.00, $this->shop->currency->code, '2026-08-07', 'facebook'),
                metaRow('120000009', 15.00, $this->shop->currency->code, '2026-08-07', 'instagram'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $meta      = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();
        $instagram = TrafficSourceCost::where('traffic_source_id', $this->instagramAds->id)->get();

        expect((float) $meta->sum('source_amount'))->toBe(40.00);
        expect((float) $instagram->sum('source_amount'))->toBe(15.00);

        /* Both halves of the campaign keep a campaign row, which they only can if their references differ. */
        expect(TrafficSourceCampaign::where('reference', '120000009')->value('traffic_source_id'))->toBe($this->metaAds->id);
        expect(TrafficSourceCampaign::where('reference', 'ig-120000009')->value('traffic_source_id'))->toBe($this->instagramAds->id);
    });

    it('sums the non instagram platforms into one meta ads row', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000010', 10.00, $this->shop->currency->code, '2026-08-07', 'facebook'),
                metaRow('120000010', 4.00, $this->shop->currency->code, '2026-08-07', 'audience_network'),
                metaRow('120000010', 1.50, $this->shop->currency->code, '2026-08-07', 'messenger'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $costs = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();

        expect($costs)->toHaveCount(1);
        expect((float) $costs->first()->source_amount)->toBe(15.50);
    });

    it('fails loudly when the instagram source has not been seeded', function () {
        $this->instagramAds->delete();

        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000011', 10.00, $this->shop->currency->code),
            ])),
        ]);

        $exit = Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(0);
    });

    it('writes nothing on a dry run', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000008', 33.00, $this->shop->currency->code),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug, '--dry-run' => true]);

        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(0);
    });

    it('keeps impressions and link clicks per campaign day, summed across facebook platforms', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000020', 10.00, $this->shop->currency->code) + ['impressions' => '1000', 'inline_link_clicks' => '25'],
                metaRow('120000020', 5.00, $this->shop->currency->code, platform: 'audience_network') + ['impressions' => '500', 'inline_link_clicks' => '5'],
                metaRow('120000020', 7.00, $this->shop->currency->code, platform: 'instagram') + ['impressions' => '800', 'inline_link_clicks' => '12'],
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $metrics = TrafficSourceCampaignMetric::whereIn(
            'traffic_source_campaign_id',
            TrafficSourceCampaign::whereIn('traffic_source_id', [$this->metaAds->id, $this->instagramAds->id])->pluck('id')
        )->get()->keyBy(fn ($metric) => $metric->trafficSourceCampaign->traffic_source_id);

        expect($metrics[$this->metaAds->id]->impressions)->toBe(1500)
            ->and($metrics[$this->metaAds->id]->clicks)->toBe(30)
            ->and((float) $metrics[$this->metaAds->id]->source_cost)->toBe(15.0)
            ->and($metrics[$this->instagramAds->id]->impressions)->toBe(800)
            ->and($metrics[$this->instagramAds->id]->clicks)->toBe(12);
    });

    it('keeps the purchases and purchase value meta reports, once per order whatever the action types', function () {
        $purchases = fn (string $count, string $value) => [
            'actions'       => [
                ['action_type' => 'omni_purchase', 'value' => $count],
                ['action_type' => 'purchase', 'value' => $count],
                ['action_type' => 'offsite_conversion.fb_pixel_purchase', 'value' => $count],
                ['action_type' => 'link_click', 'value' => '40'],
            ],
            'action_values' => [
                ['action_type' => 'omni_purchase', 'value' => $value],
                ['action_type' => 'purchase', 'value' => $value],
            ],
        ];

        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000030', 10.00, $this->shop->currency->code) + $purchases('3', '150.50'),
                metaRow('120000030', 5.00, $this->shop->currency->code, platform: 'audience_network') + $purchases('1', '20'),
                metaRow('120000030', 7.00, $this->shop->currency->code, platform: 'instagram'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $metrics = TrafficSourceCampaignMetric::whereIn(
            'traffic_source_campaign_id',
            TrafficSourceCampaign::whereIn('traffic_source_id', [$this->metaAds->id, $this->instagramAds->id])->pluck('id')
        )->get()->keyBy(fn ($metric) => $metric->trafficSourceCampaign->traffic_source_id);

        expect((float) $metrics[$this->metaAds->id]->conversions)->toBe(4.0)
            ->and((float) $metrics[$this->metaAds->id]->source_conversions_value)->toBe(170.5)
            ->and((float) $metrics[$this->instagramAds->id]->conversions)->toBe(0.0);
    });

    it('shows a meta campaign as one row on the social media dashboard, as ads manager does', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                metaRow('120000040', 10.00, $this->shop->currency->code) + [
                    'impressions'   => '1000',
                    'actions'       => [['action_type' => 'omni_purchase', 'value' => '3'], ['action_type' => 'omni_complete_registration', 'value' => '4'], ['action_type' => 'complete_registration', 'value' => '4']],
                    'action_values' => [['action_type' => 'omni_purchase', 'value' => '90']],
                ],
                metaRow('120000040', 5.00, $this->shop->currency->code, platform: 'instagram') + [
                    'impressions'   => '500',
                    'actions'       => [['action_type' => 'omni_purchase', 'value' => '1'], ['action_type' => 'omni_complete_registration', 'value' => '1']],
                    'action_values' => [['action_type' => 'omni_purchase', 'value' => '30']],
                ],
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $period   = fn (array $filters) => GetSocialMediaPerformance::run($this->organisation, Carbon::parse('2026-08-01')->startOfDay(), Carbon::parse('2026-08-31')->endOfDay(), ['shop' => $this->shop->slug, ...$filters]);
        $campaign = collect($period([])['paid']['campaigns'])->firstWhere('name', 'Campaign 120000040');
        $facebook = collect($period(['platform' => 'facebook'])['paid']['campaigns'])->firstWhere('name', 'Campaign 120000040');

        expect($campaign['spend'])->toBe(15.0)
            ->and($campaign['impressions'])->toBe(1500)
            ->and($campaign['placements'])->toHaveCount(2)
            ->and($campaign['meta_purchases'])->toBe(4.0)
            ->and($campaign['meta_roas'])->toBe(8.0)
            ->and($campaign['meta_registrations'])->toBe(5.0)
            ->and($campaign['meta_cost_per_registration'])->toBe(3.0)
            ->and($facebook['meta_registrations'])->toBe(4.0)
            ->and($facebook['meta_cost_per_registration'])->toBe(2.5)
            ->and($facebook['spend'])->toBe(10.0)
            ->and($facebook['meta_roas'])->toBe(9.0);
    });
});

describe('meta ad account shared by several shops', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        $this->shops = collect(['meta shared account eu', 'meta shared account at'])->map(function (string $key) {
            $shop = createOwnShop($key)[2];
            createTrafficSource($shop, 'meta-ads', 'Meta Ads');
            createTrafficSource($shop, 'instagram-ads', 'Instagram Ads');

            $settings = $shop->settings ?? [];
            data_set($settings, 'meta_ads', ['ad_account_id' => '5550001111']);
            $shop->update(['settings' => $settings]);

            TrafficSourceCost::where('shop_id', $shop->id)->delete();
            TrafficSourceCampaign::whereIn('traffic_source_id', TrafficSource::where('shop_id', $shop->id)->pluck('id'))->delete();

            return $shop;
        });

        config()->set('services.meta_ads.access_token', 'system-user-token');
    });

    $setPrefix = function (Shop $shop, ?string $prefix): void {
        $settings = $shop->settings;
        data_set($settings, 'meta_ads.campaign_name_prefix', $prefix);
        $shop->update(['settings' => $settings]);
    };

    $namedRow = fn (string $campaignId, string $name, float $spend, string $currency) => ['campaign_name' => $name] + metaRow($campaignId, $spend, $currency);

    it('skips a shop with no campaign name prefix rather than storing the whole account as its spend', function () use ($setPrefix, $namedRow) {
        [$eu, $at] = $this->shops->all();
        $setPrefix($at, 'AT_');

        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                $namedRow('130000001', 'EU_Purchase', 40.00, $eu->currency->code),
                $namedRow('130000002', 'AT_Registration', 10.00, $eu->currency->code),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $eu->slug]);

        expect(TrafficSourceCost::where('shop_id', $eu->id)->count())->toBe(0)
            ->and(Artisan::output())->toContain('shared with other shops');
    });

    it('takes every campaign named by any of the shop\'s comma separated prefixes', function () use ($setPrefix, $namedRow) {
        [$eu, $at] = $this->shops->all();
        $setPrefix($eu, 'EU_');
        $setPrefix($at, 'AT_, Boost AWGifts AT');

        Http::fake([
            'graph.facebook.com/*' => Http::response(metaInsights([
                $namedRow('130000011', 'EU_Purchase', 40.00, $at->currency->code),
                $namedRow('130000012', 'AT_Registration', 10.00, $at->currency->code),
                $namedRow('130000013', 'Boost AWGifts AT - XFOSET', 3.00, $at->currency->code),
                $namedRow('130000014', 'AWG HU | Registration', 7.00, $at->currency->code),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $at->slug]);

        expect((float) TrafficSourceCost::where('shop_id', $at->id)->sum('source_amount'))->toBe(13.0)
            ->and(TrafficSourceCost::where('shop_id', $at->id)->whereNull('traffic_source_campaign_id')->count())->toBe(0);
    });

    it('sums the spend of campaigns another shop owns into one campaign-less row a day', function () use ($setPrefix, $namedRow) {
        [$eu, $at] = $this->shops->all();
        $setPrefix($eu, 'AWG');
        $setPrefix($at, 'AWG');

        $insights = metaInsights([
            $namedRow('130000021', 'AWG HU | Registration', 7.00, $eu->currency->code),
            $namedRow('130000022', 'AWG NL | Remarketing', 5.00, $eu->currency->code),
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response($insights)]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $eu->slug]);
        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $at->slug]);

        $atCosts = TrafficSourceCost::where('shop_id', $at->id)->get();

        expect(TrafficSourceCost::where('shop_id', $eu->id)->whereNotNull('traffic_source_campaign_id')->count())->toBe(2)
            ->and($atCosts)->toHaveCount(1)
            ->and($atCosts->first()->traffic_source_campaign_id)->toBeNull()
            ->and((float) $atCosts->first()->source_amount)->toBe(12.0);
    });
});

describe('fetching google ads campaigns', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('fetching google ads campaigns');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $settings = $this->shop->settings ?? [];
        data_set($settings, 'google_ads.refresh_token', 'refresh-token');
        data_set($settings, 'google_ads.customer_id', '123-456-7890');
        data_set($settings, 'google_ads.login_customer_id', '999-888-7777');
        $this->shop->update(['settings' => $settings]);

        config()->set('services.google_ads.client_id', 'client-id');
        config()->set('services.google_ads.client_secret', 'client-secret');
        config()->set('services.google_ads.developer_token', 'developer-token');
    });

    it('stores campaigns from the search api, following pagination', function () {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'fake-access-token']);
            }

            $query = $request['query'] ?? '';

            if (str_starts_with($query, 'SELECT campaign.id, campaign.name')) {
                if ($request['pageToken'] ?? null) {
                    return Http::response([
                        'results' => [googleAdsCampaignRow('222', 'Search Brand', 'PENDING_REVIEW', 'SEARCH', 5_000_000)],
                    ]);
                }

                return Http::response([
                    'results'       => [googleAdsCampaignRow('111', 'Video Push', 'ENABLED', 'VIDEO', 10_000_000)],
                    'nextPageToken' => 'page2',
                ]);
            }

            if (str_contains($query, 'FROM ad_group_ad')) {
                return Http::response(['results' => [googleAdsAdRow('111', '11', 'Video Ad Group', ['Great deal', 'Buy now'])]]);
            }

            if (str_contains($query, 'FROM keyword_view')) {
                return Http::response(['results' => [googleAdsKeywordRow('111', '11', 'video push')]]);
            }

            if (str_contains($query, 'FROM campaign WHERE segments.date')) {
                return Http::response(['results' => [googleAdsMetricsRow('111', '2026-09-01', 100, 8, 4_000_000)]]);
            }

            return Http::response(['results' => []]);
        });

        $exit = Artisan::call('google-ads:fetch-campaigns', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(0);

        $campaigns = TrafficSourceCampaign::where('traffic_source_id', $this->googleAds->id)->get()->keyBy('reference');
        expect($campaigns)->toHaveCount(2);
        expect($campaigns['111']->name)->toBe('Video Push');
        expect($campaigns['111']->data['status'])->toBe('ENABLED');
        expect((float) $campaigns['111']->data['budget_amount'])->toBe(10.0);
        expect($campaigns['222']->data['status'])->toBe('PENDING_REVIEW');
        expect($campaigns['111']->data['ad_groups'][0]['ads'][0]['headlines'])->toBe(['Great deal', 'Buy now']);
        expect((int) TrafficSourceCampaignMetric::where('traffic_source_campaign_id', $campaigns['111']->id)->sum('clicks'))->toBe(8);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleads.googleapis.com')
            && $request->hasHeader('developer-token', 'developer-token')
            && $request->hasHeader('login-customer-id', '9998887777'));
    });

    it('reports failure and stores nothing when the api rejects the request', function () {
        Http::fake([
            'oauth2.googleapis.com/*'    => Http::response(['access_token' => 'fake-access-token']),
            'googleads.googleapis.com/*' => Http::response(['error' => ['message' => 'User does not have permission to access customer.']], 403),
        ]);

        $exit = Artisan::call('google-ads:fetch-campaigns', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCampaign::where('traffic_source_id', $this->googleAds->id)->get())->toHaveCount(0);
    });

    it('waits for the google ads quota as long as google says and reads again, once, and never repeats a write', function () {
        Illuminate\Support\Sleep::fake();
        $tooMany = Http::response(['error' => ['code' => 429, 'message' => 'Resource has been exhausted', 'details' => [['errors' => [['message' => 'Too many requests. Retry in 286 seconds.', 'errorCode' => ['quotaError' => 'RESOURCE_TEMPORARILY_EXHAUSTED']]]]]]], 429);
        $answer  = function (...$answers) {
            Http::swap(new Illuminate\Http\Client\Factory());
            Http::fake([
                'oauth2.googleapis.com/*'    => Http::response(['access_token' => 'fake-access-token']),
                'googleads.googleapis.com/*' => array_reduce($answers, fn ($sequence, $answer) => $sequence->pushResponse($answer), Http::sequence()),
            ]);
        };
        $client = App\Services\GoogleAds\GoogleAdsClient::forShop($this->shop->refresh());

        $answer($tooMany, Http::response(['results' => [['campaign' => ['id' => '111']]]]));
        expect($client->search('SELECT campaign.id FROM campaign'))->toHaveCount(1);
        Illuminate\Support\Sleep::assertSequence([Illuminate\Support\Sleep::usleep(287_000_000)]);

        $answer($tooMany, $tooMany);
        expect(fn () => $client->search('SELECT campaign.id FROM campaign'))->toThrow(App\Services\GoogleAds\GoogleAdsException::class, 'Too many requests');

        $answer($tooMany);
        expect(fn () => $client->mutate('campaigns', [['remove' => 'customers/1/campaigns/1']]))->toThrow(App\Services\GoogleAds\GoogleAdsException::class, 'Too many requests');
        Illuminate\Support\Sleep::assertSleptTimes(2);
    });

    it('leaves a shop without a customer match list out of the nightly google ads customer sync', function () {
        Http::fake();
        \Illuminate\Support\Facades\Exceptions::fake();

        expect(data_get($this->shop->refresh()->settings, 'google_ads.user_list_id'))->toBeNull();

        Artisan::call('sync:customers-to-google-ads', ['--all' => true]);

        \Illuminate\Support\Facades\Exceptions::assertNotReported(
            fn (Exception $exception) => str_contains($exception->getMessage(), 'not configured for shop '.$this->shop->slug)
        );
    });
});

describe('splitting instagram from meta', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('splitting instagram from meta');

        $this->metaAds      = createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');
        $this->instagramAds = createTrafficSource($this->shop, 'instagram-ads', 'Instagram Ads');

        $settings = $this->shop->settings ?? [];
        data_set($settings, 'meta_ads', ['ad_account_id' => '1234567891']);
        $this->shop->update(['settings' => $settings]);

        config()->set('services.meta_ads.access_token', 'system-user-token');

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
    });

    /* Named apart from the helpers in MetaAdsCostFetchTest: Pest test files share one process, so two
       global functions of the same name are a fatal redeclaration rather than an override. */
    it('reports instagram spend as its own channel', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(igSplitInsights([
                igSplitRow('120000009', 40.00, $this->shop->currency->code, 'facebook'),
                igSplitRow('120000009', 15.00, $this->shop->currency->code, 'instagram'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $meta      = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();
        $instagram = TrafficSourceCost::where('traffic_source_id', $this->instagramAds->id)->get();

        expect((float) $meta->sum('source_amount'))->toBe(40.00);
        expect((float) $instagram->sum('source_amount'))->toBe(15.00);
    });

    it('keeps a campaign row for each half of the same meta campaign', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(igSplitInsights([
                igSplitRow('120000012', 40.00, $this->shop->currency->code, 'facebook'),
                igSplitRow('120000012', 15.00, $this->shop->currency->code, 'instagram'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        /* References are unique across every traffic source, so both halves only keep their campaign
           breakdown while the Instagram one claims a different string. */
        expect(TrafficSourceCampaign::where('reference', '120000012')->value('traffic_source_id'))->toBe($this->metaAds->id);
        expect(TrafficSourceCampaign::where('reference', 'ig-120000012')->value('traffic_source_id'))->toBe($this->instagramAds->id);
    });

    it('sums the non instagram platforms into one meta ads row', function () {
        Http::fake([
            'graph.facebook.com/*' => Http::response(igSplitInsights([
                igSplitRow('120000010', 10.00, $this->shop->currency->code, 'facebook'),
                igSplitRow('120000010', 4.00, $this->shop->currency->code, 'audience_network'),
                igSplitRow('120000010', 1.50, $this->shop->currency->code, 'messenger'),
            ])),
        ]);

        Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        $costs = TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get();

        expect($costs)->toHaveCount(1);
        expect((float) $costs->first()->source_amount)->toBe(15.50);
    });

    it('fails loudly when the instagram source has not been seeded', function () {
        $this->instagramAds->delete();

        Http::fake([
            'graph.facebook.com/*' => Http::response(igSplitInsights([
                igSplitRow('120000011', 10.00, $this->shop->currency->code, 'facebook'),
            ])),
        ]);

        $exit = Artisan::call('traffic-source:fetch-meta-costs', ['shop' => $this->shop->slug]);

        expect($exit)->toBe(1);
        expect(TrafficSourceCost::where('traffic_source_id', $this->metaAds->id)->get())->toHaveCount(0);
    });
});

describe('mailshot click attribution', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('mailshot click attribution');

        $this->customer = createOwnCustomer($this->shop, 'mailshot click attribution');
        $this->customer->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);
        $this->outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    });

    it('resolves the mailshot through mailshot_recipients, not the dropped column', function () {
        $mailshot        = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        MailshotRecipient::create([
            'mailshot_id'         => $mailshot->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ]);

        // The legacy relation is dead: its column was dropped in May 2025.
        expect($dispatchedEmail->fresh()->mailshot)->toBeNull();

        // The working one finds it.
        expect($dispatchedEmail->fresh()->sentMailshot?->id)->toBe($mailshot->id);
    });

    it('queues a touchpoint when a mailshot email is clicked', function () {
        $mailshot        = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        MailshotRecipient::create([
            'mailshot_id'         => $mailshot->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ]);

        $this->customer->update(['traffic_sources' => null]);

        StoreEmailTrackingEvent::make()->handle($dispatchedEmail->fresh(), [
            'type' => EmailTrackingEventTypeEnum::CLICKED,
            'data' => [],
        ]);

        expect($this->customer->fresh()->traffic_sources)
            ->toContain(App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint::CAMPAIGN_REF_PREFIX.$mailshot->id);
    });

    it('records a click row with ip and user agent when the ses event carries them', function () {
        $mailshot        = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        MailshotRecipient::create([
            'mailshot_id'         => $mailshot->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ]);

        Illuminate\Support\Facades\Queue::fake();

        StoreEmailTrackingEvent::make()->handle($dispatchedEmail->fresh(), [
            'type' => EmailTrackingEventTypeEnum::CLICKED,
            'data' => ['l' => 'https://ancientwisdom.biz/offers', 'ipAddress' => '203.0.113.77', 'userAgent' => 'Mozilla/5.0'],
        ]);

        Illuminate\Support\Facades\Queue::assertPushed(
            Lorisleiva\Actions\Decorators\JobDecorator::class,
            fn ($job) => $job->decorates(RecordTrafficSourceClick::class)
                && $job->getParameters()[0]['ip'] === '203.0.113.77'
                && $job->getParameters()[0]['url'] === 'https://ancientwisdom.biz/offers'
        );
    });

    it('gives a scanner burst no touch', function () {
        $mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());

        foreach (range(1, 5) as $i) {
            RecordTrafficSourceClick::countScannerClick(
                '198.51.100.30',
                App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint::CAMPAIGN_REF_PREFIX.$mailshot->id
            );
        }

        $this->customer->update(['traffic_sources' => null]);

        App\Actions\CRM\TrafficSource\RecordEmailClickTouchpoint::run(
            $this->customer,
            now(),
            $mailshot,
            null,
            '198.51.100.30'
        );

        expect($this->customer->fresh()->traffic_sources)->toBeNull();
    });

    it('records no click row for replayed events without an ip, so aurora imports stay out', function () {
        $mailshot        = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        MailshotRecipient::create([
            'mailshot_id'         => $mailshot->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ]);

        Illuminate\Support\Facades\Queue::fake();

        StoreEmailTrackingEvent::make()->handle($dispatchedEmail->fresh(), [
            'type' => EmailTrackingEventTypeEnum::CLICKED,
            'data' => [],
        ]);

        Illuminate\Support\Facades\Queue::assertNotPushed(
            Lorisleiva\Actions\Decorators\JobDecorator::class,
            fn ($job) => $job->decorates(RecordTrafficSourceClick::class)
        );
    });

    it('queues nothing when a transactional email is clicked', function () {
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        $this->customer->update(['traffic_sources' => null]);

        StoreEmailTrackingEvent::make()->handle($dispatchedEmail->fresh(), [
            'type' => EmailTrackingEventTypeEnum::CLICKED,
            'data' => [],
        ]);

        expect($this->customer->fresh()->traffic_sources)->toBeNull();
    });

    it('credits a reorder reminder click to the automated emails channel, not to newsletter', function () {
        $automated = createTrafficSource($this->shop, 'email-automated', 'Automated Emails');

        RecordEmailClickTouchpoint::run($this->customer, now(), null, 'reorder_reminder');

        $credited = $this->customer->fresh()->trafficSources()->get();

        expect($credited)->toHaveCount(1)
            ->and($credited->first()->type)->toBe('email-automated');

        $campaign = App\Models\CRM\TrafficSourceCampaign::where('traffic_source_id', $automated->id)
            ->where('reference', 'outbox-reorder_reminder')
            ->first();

        expect($campaign)->not->toBeNull()
            ->and($campaign->name)->toBe('Reorder Reminder');
    });

    it('keeps a second reorder reminder click on the same day from counting twice', function () {
        createTrafficSource($this->shop, 'email-automated', 'Automated Emails');

        RecordEmailClickTouchpoint::run($this->customer, now(), null, 'reorder_reminder');
        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->addMinutes(5), null, 'reorder_reminder');

        expect(App\Actions\CRM\TrafficSource\ParseTrafficSourceTouches::run($this->customer->fresh()->traffic_sources))
            ->toHaveCount(1);
    });

    it('counts a mailshot click as a visit, since nothing identifies it once the reader lands', function () {
        $key = 'traffic_visits:'.now()->toDateString().':'.$this->shop->id.':newsletter';

        Illuminate\Support\Facades\Cache::forget($key);

        $mailshot        = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $dispatchedEmail = dispatchedEmailFor($this->outbox, $this->customer);

        MailshotRecipient::create([
            'mailshot_id'         => $mailshot->id,
            'dispatched_email_id' => $dispatchedEmail->id,
            'recipient_type'      => 'Customer',
            'recipient_id'        => $this->customer->id,
            'channel'             => 1,
        ]);

        StoreEmailTrackingEvent::make()->handle($dispatchedEmail->fresh(), [
            'type' => EmailTrackingEventTypeEnum::CLICKED,
            'data' => [],
        ]);

        expect((int) Illuminate\Support\Facades\Cache::get($key, 0))->toBe(1);
    });

    it('sends a marketing mailshot click to its own channel, apart from the newsletter', function () {
        createTrafficSource($this->shop, 'marketing-mailshot', 'Marketing Mailshots');

        $mailshot = StoreMailshot::make()->action($this->outbox, array_merge(
            Mailshot::factory()->definition(),
            ['type' => App\Enums\Comms\Mailshot\MailshotTypeEnum::MARKETING]
        ));

        $this->customer->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);

        RecordEmailClickTouchpoint::run($this->customer, now(), $mailshot);

        $credited = $this->customer->fresh()->trafficSources()->get();

        expect($credited)->toHaveCount(1)
            ->and($credited->first()->type)->toBe('marketing-mailshot');
    });

    it('keeps a newsletter click on the newsletter channel', function () {
        $mailshot = StoreMailshot::make()->action($this->outbox, array_merge(
            Mailshot::factory()->definition(),
            ['type' => App\Enums\Comms\Mailshot\MailshotTypeEnum::NEWSLETTER]
        ));

        $this->customer->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);

        RecordEmailClickTouchpoint::run($this->customer, now(), $mailshot);

        expect($this->customer->fresh()->trafficSources()->first()->type)->toBe('newsletter');
    });

    it('does not collide when a mailshot already has a campaign under the newsletter channel', function () {
        /* AIKU-18ZB: traffic_source_campaigns.reference is unique across the whole table, so once
           newsletters and marketing mailshots became separate channels, the same mailshot-N reference
           could not be created twice. */
        createTrafficSource($this->shop, 'marketing-mailshot', 'Marketing Mailshots');

        $mailshot = StoreMailshot::make()->action($this->outbox, array_merge(
            Mailshot::factory()->definition(),
            ['type' => App\Enums\Comms\Mailshot\MailshotTypeEnum::MARKETING]
        ));

        $newsletter = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'newsletter')->first();

        App\Models\CRM\TrafficSourceCampaign::create([
            'traffic_source_id' => $newsletter->id,
            'reference'         => RecordEmailClickTouchpoint::CAMPAIGN_REF_PREFIX.$mailshot->id,
            'slug'              => 'ms-'.uniqid(),
            'name'              => 'Already there',
            'type'              => 'newsletter',
        ]);

        $this->customer->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);

        RecordEmailClickTouchpoint::run($this->customer, now(), $mailshot);

        expect($this->customer->fresh()->trafficSources()->first()->type)->toBe('marketing-mailshot');
    });
});

describe('recording email click touchpoints', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('recording email click touchpoints');

        $this->customer = createOwnCustomer($this->shop, 'recording email click touchpoints');
        $this->customer->update(['traffic_sources' => null]);
        $this->customer->trafficSources()->detach();
    });

    it('records an email click as a newsletter touch and attributes it', function () {
        RecordEmailClickTouchpoint::run($this->customer, Carbon::parse('2026-01-01 10:00:00'));

        $trafficSources = $this->customer->fresh()->trafficSources()->get();

        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe(TrafficSourcesTypeEnum::NEWSLETTER->value);
        expect((float) $trafficSources->first()->pivot->share)->toBe(1.0);
    });

    it('does not record a duplicate touch for a repeat click on the same day', function () {
        RecordEmailClickTouchpoint::run($this->customer, Carbon::parse('2026-01-01 10:00:00'));
        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-01 18:00:00'));

        $touches = explode('|', $this->customer->fresh()->traffic_sources);

        expect($touches)->toHaveCount(1);
    });

    it('records a new touch for a click occurring on a later day', function () {
        RecordEmailClickTouchpoint::run($this->customer, Carbon::parse('2026-01-01 10:00:00'));
        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-02 10:00:00'));

        $touches = explode('|', $this->customer->fresh()->traffic_sources);

        expect($touches)->toHaveCount(2);
    });

    it('preserves earlier touches and layers the newsletter click on top for attribution', function () {
        $this->customer->update(['traffic_sources' => '1700000000a']);

        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-01 10:00:00'));

        $trafficSources = $this->customer->fresh()->trafficSources()->get();

        expect($trafficSources)->toHaveCount(2);
        expect($trafficSources->pluck('type')->all())->toEqualCanonicalizing([
            TrafficSourcesTypeEnum::ORGANIC_GOOGLE->value,
            TrafficSourcesTypeEnum::NEWSLETTER->value,
        ]);
    });

    it('links the touch to a traffic source campaign matching the mailshot', function () {
        $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

        RecordEmailClickTouchpoint::run($this->customer, Carbon::parse('2026-01-01 10:00:00'), $mailshot);

        $trafficSource = TrafficSource::where('shop_id', $this->shop->id)
            ->where('type', TrafficSourcesTypeEnum::NEWSLETTER->value)
            ->first();

        $campaign = TrafficSourceCampaign::where('traffic_source_id', $trafficSource->id)
            ->where('reference', RecordEmailClickTouchpoint::CAMPAIGN_REF_PREFIX.$mailshot->id)
            ->first();

        expect($campaign)->not->toBeNull();

        $pivot = $this->customer->fresh()->trafficSources()->wherePivot('traffic_source_campaign_id', $campaign->id)->first();

        expect($pivot)->not->toBeNull();
    });

    it('does not record a duplicate touch for a repeat click on the same mailshot on the same day', function () {
        $outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $mailshot = StoreMailshot::make()->action($outbox, Mailshot::factory()->definition());

        RecordEmailClickTouchpoint::run($this->customer, Carbon::parse('2026-01-01 10:00:00'), $mailshot);
        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-01 18:00:00'), $mailshot);

        $touches = explode('|', $this->customer->fresh()->traffic_sources);

        expect($touches)->toHaveCount(1);
    });

    it('caps the touch history, keeping the first touch and dropping the oldest of the rest', function () {
        $history = collect(range(1, RecordEmailClickTouchpoint::MAX_TOUCHES))
            ->map(fn (int $i) => (1700000000 + $i).'a')
            ->implode('|');

        $this->customer->update(['traffic_sources' => $history]);

        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-01 10:00:00'));

        $touches = explode('|', $this->customer->fresh()->traffic_sources);

        expect($touches)->toHaveCount(RecordEmailClickTouchpoint::MAX_TOUCHES);
        expect($touches[0])->toBe('1700000001a');
        expect($touches[1])->toBe('1700000003a');
    });

    it('keeps the attribution model already stamped on the record when recording a click', function () {
        $this->customer->update(['traffic_sources' => '1700000000a']);

        RecalculateTrafficSourceAttribution::run($this->customer->fresh(), ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH);

        RecordEmailClickTouchpoint::run($this->customer->fresh(), Carbon::parse('2026-01-01 10:00:00'));

        $trafficSources = $this->customer->fresh()->trafficSources()->get();

        expect($trafficSources->pluck('pivot.attribution_model')->unique()->all())
            ->toBe([ProcessTrafficSourceShare::ATTRIBUTION_FIRST_TOUCH]);
    });

    it('also records an email click as a newsletter touch for a prospect', function () {
        $prospect = StoreProspect::make()->action($this->shop, Prospect::factory()->definition());

        RecordEmailClickTouchpoint::run($prospect, Carbon::parse('2026-01-01 10:00:00'));

        $trafficSources = $prospect->fresh()->trafficSources()->get();

        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe(TrafficSourcesTypeEnum::NEWSLETTER->value);
    });

    it('does not record a duplicate touch for a prospect clicking again on the same day', function () {
        $prospect = StoreProspect::make()->action($this->shop, Prospect::factory()->definition());

        RecordEmailClickTouchpoint::run($prospect, Carbon::parse('2026-01-01 10:00:00'));
        RecordEmailClickTouchpoint::run($prospect->fresh(), Carbon::parse('2026-01-01 18:00:00'));

        $touches = explode('|', $prospect->fresh()->traffic_sources);

        expect($touches)->toHaveCount(1);
    });
});

describe('email marketing performance', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        config()->set('services.ses.cost_per_thousand_usd', 100.0);

        // Pin the USD rate so the estimated-cost assertions never depend on a live exchange fetch.
        \Illuminate\Support\Facades\Cache::put('current-currency-exchange:USD-GBP', 1.0, 600);
        \Illuminate\Support\Facades\Cache::put('current-currency-exchange:USD-EUR', 1.0, 600);

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('email marketing performance');

        $this->customer = createOwnCustomer($this->shop, 'email marketing performance');
        $this->customer->update(['traffic_sources' => null]);
        $this->customer->trafficSources()->detach();

        // Shared fixtures: clear invoices so revenue assertions do not accumulate across tests.
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();

        $this->googleAds  = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->newsletter = createTrafficSource($this->shop, 'newsletter', 'Newsletter');
    });

    it('returns empty performance for a shop that has sent nothing', function () {
        $performance = GetShopEmailMarketingPerformance::run($this->shop);

        expect($performance['mailshots'])->toBe([]);
        expect($performance['totals']['sent'])->toBe(0);
        expect($performance['totals']['attributed_revenue'])->toBe(0.0);
    });

    it('splits customer credit between channels so their stats sum to the real totals', function () {
        $this->customer->update(['traffic_sources' => now()->subDays(11)->timestamp.'b']);
        \App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(10));

        createInvoiceFor($this->customer, $this->shop, now()->subDay()->toDateTimeString(), 1000);
        foreach (range(1, 4) as $ignored) {
            createDispatchedOrderFor($this->customer, $this->shop, now()->subDay()->toDateTimeString());
        }

        TrafficSourceHydrateCustomers::run($this->googleAds);
        TrafficSourceHydrateCustomers::run($this->newsletter);

        $googleStats     = $this->googleAds->stats()->first();
        $newsletterStats = $this->newsletter->stats()->first();

        expect((float) $googleStats->total_customer_revenue)->toBe(500.0);
        expect((float) $newsletterStats->total_customer_revenue)->toBe(500.0);
        expect((float) $googleStats->number_customers)->toBe(0.5);
        expect((float) $googleStats->number_customer_purchases)->toBe(2.0);

        expect(
            (float) $googleStats->total_customer_revenue + (float) $newsletterStats->total_customer_revenue
        )->toBe(1000.0);
    });

    it('reports engagement, estimated cost and attributed revenue per mailshot', function () {
        $mailshot = makeMailshot($this->shop);

        $mailshot->stats()->update([
            'number_dispatched_emails'                    => 2000,
            'number_dispatched_emails_state_opened'       => 500,
            'number_dispatched_emails_state_clicked'      => 100,
            'number_dispatched_emails_state_unsubscribed' => 7,
        ]);

        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(10), $mailshot);

        createInvoiceFor($this->customer, $this->shop, now()->subDay()->toDateTimeString(), 250);

        $performance = GetShopEmailMarketingPerformance::run($this->shop);

        expect($performance['mailshots'])->toHaveCount(1);
        $row = $performance['mailshots'][0];

        expect($row['sent'])->toBe(2000);
        expect($row['opened'])->toBe(600);
        expect($row['clicked'])->toBe(100);
        expect($row['unsubscribed'])->toBe(7);
        expect($row['estimated_cost'])->toBe(200.0);
        expect($row['attributed_revenue'])->toBe(250.0);
        expect($row['attributed_customers'])->toBe(1.0);

        expect($performance['totals']['estimated_cost'])->toBe(200.0);
        expect($performance['totals']['attributed_revenue'])->toBe(250.0);
    });

    it('attributes only the newsletter share of a customer other channels also touched', function () {
        $mailshot = makeMailshot($this->shop);
        $mailshot->stats()->update(['number_dispatched_emails' => 100]);

        $this->customer->update(['traffic_sources' => now()->subDays(11)->timestamp.'b']);
        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(10), $mailshot);

        createInvoiceFor($this->customer, $this->shop, now()->subDay()->toDateTimeString(), 1000);

        $performance = GetShopEmailMarketingPerformance::run($this->shop);

        expect($performance['mailshots'][0]['attributed_revenue'])->toBe(500.0);
        expect($performance['mailshots'][0]['attributed_customers'])->toBe(0.5);
    });

    it('credits the mailshot channel with the registration when a prospect converts', function () {
        createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        $mailshot = makeMailshot($this->shop);
        $mailshot->stats()->update(['number_dispatched_emails' => 50]);

        $prospect = \App\Actions\CRM\Prospect\StoreProspect::make()->action(
            $this->shop,
            array_merge(\App\Models\CRM\Prospect::factory()->definition(), [
                'email' => 'converting-'.uniqid().'@example.com',
            ])
        );

        RecordEmailClickTouchpoint::run($prospect, now()->subDays(10), $mailshot);

        $customer = \App\Actions\CRM\Customer\StoreCustomer::make()->action(
            $this->shop,
            array_merge(\App\Models\CRM\Customer::factory()->definition(), [
                'email'           => $prospect->email,
                'traffic_sources' => '1735689600a',
            ])
        );

        // StoreCustomer only runs the prospect match on is_aiku shops; invoke it directly here.
        \App\Actions\CRM\Customer\MatchCustomerProspects::run($customer);

        expect($customer->fresh()->traffic_sources)->toContain('pmailshot-'.$mailshot->id);
        expect($customer->fresh()->traffic_sources)->toContain('1735689600a');

        $types = $customer->trafficSources()->pluck('type')->all();
        expect($types)->toContain('newsletter');
        expect($types)->toContain('organic-google');

        $performance = GetShopEmailMarketingPerformance::run($this->shop);
        expect($performance['mailshots'][0]['prospects_registered'])->toBe(1);
    });

    it('serves honest share-weighted numbers through the sql views', function () {
        $mailshot = makeMailshot($this->shop);
        $mailshot->stats()->update(['number_dispatched_emails' => 100]);

        $this->customer->update(['traffic_sources' => now()->subDays(11)->timestamp.'b']);
        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(10), $mailshot);

        createInvoiceFor($this->customer, $this->shop, now()->subDay()->toDateTimeString(), 1000);
        TrafficSourceHydrateCustomers::run($this->googleAds);
        TrafficSourceHydrateCustomers::run($this->newsletter);

        $channels = collect(DB::select(
            'SELECT * FROM marketing_channel_performance WHERE shop_id = ?',
            [$this->shop->id]
        ))->keyBy('type');

        expect((float) $channels['google-ads']->revenue)->toBe(500.0);
        expect((float) $channels['newsletter']->revenue)->toBe(500.0);
        expect((float) $channels['google-ads']->registrations)->toBe(0.5);

        $mailshotRow = collect(DB::select(
            'SELECT * FROM marketing_mailshot_performance WHERE mailshot_id = ?',
            [$mailshot->id]
        ))->first();

        expect((int) $mailshotRow->sent)->toBe(100);
        expect((float) $mailshotRow->attributed_revenue)->toBe(500.0);
        expect((float) $mailshotRow->attributed_customers)->toBe(0.5);
    });

    it('folds a second device cookie into the customer journey', function () {
        createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        // Desktop: registered from a google-ads click.
        $this->customer->update(['traffic_sources' => '1700000000b']);
        \App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        // Phone: an organic visit this browser saw but the server never did.
        \App\Actions\CRM\TrafficSource\SyncCustomerTrafficSourcesFromDevice::run(
            $this->customer->fresh(),
            '1700000000b|1700000100a'
        );

        $customer = $this->customer->fresh();
        expect($customer->traffic_sources)->toBe('1700000000b|1700000100a');

        $shares = $customer->trafficSources()->get();
        expect($shares)->toHaveCount(2);
        expect(round($shares->sum(fn ($row) => (float) $row->pivot->share), 2))->toBe(1.0);
    });

    it('does nothing when the device cookie holds nothing new', function () {
        $this->customer->update(['traffic_sources' => '1700000000b']);
        \App\Actions\CRM\TrafficSource\RecalculateTrafficSourceAttribution::run($this->customer->fresh());
        $updatedAt = $this->customer->fresh()->updated_at;

        \App\Actions\CRM\TrafficSource\SyncCustomerTrafficSourcesFromDevice::run($this->customer->fresh(), '1700000000b');

        expect($this->customer->fresh()->updated_at->eq($updatedAt))->toBeTrue();
    });

    it('keeps repeat clickers visible to every mailshot they clicked', function () {
        $first  = makeMailshot($this->shop);
        $second = makeMailshot($this->shop);
        $first->stats()->update(['number_dispatched_emails' => 10]);
        $second->stats()->update(['number_dispatched_emails' => 10]);

        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(10), $first);
        RecordEmailClickTouchpoint::run($this->customer->fresh(), now()->subDays(9), $second);

        createInvoiceFor($this->customer, $this->shop, now()->subDay()->toDateTimeString(), 1000);

        $performance = collect(GetShopEmailMarketingPerformance::run($this->shop)['mailshots'])->keyBy('id');

        expect($performance[$first->id]['attributed_revenue'])->toBe(500.0);
        expect($performance[$second->id]['attributed_revenue'])->toBe(500.0);
        expect($performance[$first->id]['attributed_customers'])->toBe(0.5);
    });

    it('counts prospects who clicked a mailshot and later registered', function () {
        $mailshot = makeMailshot($this->shop);
        $mailshot->stats()->update(['number_dispatched_emails' => 50]);

        $prospect = \App\Actions\CRM\Prospect\StoreProspect::make()->action(
            $this->shop,
            \App\Models\CRM\Prospect::factory()->definition()
        );

        RecordEmailClickTouchpoint::run($prospect, now()->subDays(10), $mailshot);

        $performance = GetShopEmailMarketingPerformance::run($this->shop);
        expect($performance['mailshots'][0]['prospects_registered'])->toBe(0);

        $prospect->update(['customer_id' => $this->customer->id]);

        $performance = GetShopEmailMarketingPerformance::run($this->shop);
        expect($performance['mailshots'][0]['prospects_registered'])->toBe(1);
    });

    it('prices the newsletter channel from the emails it sent, instead of showing it as free', function () {
        $mailshot = App\Models\Comms\Mailshot::where('shop_id', $this->shop->id)->first();

        expect($mailshot)->not->toBeNull();

        $mailshot->stats()->update(['number_dispatched_emails' => 100000]);
        $mailshot->update(['sent_at' => now()->subDay()]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'newsletter');

        expect($channel['spend'])->toBeGreaterThan(0.0)
            ->and($channel['spend_is_estimated'])->toBeTrue();
    });

    it('separates what the ads cost from what the emails cost', function () {
        $mailshot = App\Models\Comms\Mailshot::where('shop_id', $this->shop->id)->first();
        $mailshot->stats()->update(['number_dispatched_emails' => 100000]);
        $mailshot->update(['sent_at' => now()->subDay()]);

        $googleAds = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'google-ads')->first();

        App\Actions\CRM\TrafficSource\StoreTrafficSourceCost::run($googleAds, [
            'date'               => now()->subDay()->toDateString(),
            'source_amount'      => 200,
            'source_currency_id' => $this->shop->currency_id,
        ]);

        $totals = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['totals'];

        expect($totals['spend_ads'])->toBe(200.0)
            ->and($totals['spend_email'])->toBeGreaterThan(0.0)
            ->and(round($totals['spend_ads'] + $totals['spend_email'], 2))->toBe($totals['spend']);
    });

    it('shows subscribers lost beside the newsletter, never subtracted from registrations', function () {
        $mailshot = App\Models\Comms\Mailshot::where('shop_id', $this->shop->id)->first();
        $mailshot->stats()->update([
            'number_dispatched_emails'                    => 5000,
            'number_dispatched_emails_state_unsubscribed' => 4,
        ]);
        $mailshot->update(['sent_at' => now()->subDay()]);

        $channel = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->firstWhere('type', 'newsletter');

        expect($channel['unsubscribed'])->toBe(4)
            ->and($channel['registrations'])->toBeGreaterThanOrEqual(0.0);
    });

    it('charges automated marketing for its sends, at the same rate as any other email', function () {
        $outbox = $this->shop->outboxes()->where('code', 'oos_notification')->first();

        expect($outbox)->not->toBeNull();

        foreach (range(1, 500) as $ignored) {
            $outbox->dispatchedEmails()->create(['data' => [], 'sent_at' => now()]);
        }

        $channel = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->firstWhere('type', 'email-automated');

        expect($channel)->not->toBeNull()
            ->and($channel['spend'])->toBeGreaterThan(0.0)
            ->and($channel['spend_is_estimated'])->toBeTrue();
    });

    it('does not charge automated marketing for emails that were never sent', function () {
        $outbox = $this->shop->outboxes()->where('code', 'oos_notification')->first();

        $spend = fn () => collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->firstWhere('type', 'email-automated')['spend'] ?? 0.0;

        $before = $spend();

        foreach (range(1, 500) as $ignored) {
            $outbox->dispatchedEmails()->create(['data' => [], 'sent_at' => null]);
        }

        expect($spend())->toBe($before);
    });
});

describe('offer performance', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('offer performance');

        $this->customer = createOwnCustomer($this->shop, 'offer performance');

        /* createShop()/createCustomer() reuse the same records across the file, so redemptions from an
           earlier test would otherwise still be counted here. */
        DB::table('transaction_has_offer_allowances')
            ->whereIn('order_id', DB::table('orders')->where('customer_id', $this->customer->id)->pluck('id'))
            ->delete();
        DB::table('orders')->where('customer_id', $this->customer->id)->delete();

        $this->campaignId = DB::table('offer_campaigns')->insertGetId([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'slug'            => 'oc-'.uniqid(),
            'code'            => 'oc-'.uniqid(),
            'name'            => 'Test Campaign',
            'type'            => 'discretionary',
            'data'            => '{}',
            'settings'        => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $this->offerId = DB::table('offers')->insertGetId([
            'offer_campaign_id' => $this->campaignId,
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'slug'            => 'off-'.uniqid(),
            'code'            => 'test-'.uniqid(),
            'name'            => 'Test Offer',
            'type'            => 'Amount',
            'state'           => 'active',
            'status'          => true,
            'trigger_data'    => '{}',
            'data'            => '{}',
            'settings'        => '{}',
            'source_data'     => '{}',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $this->allowanceId = DB::table('offer_allowances')->insertGetId([
            'group_id'          => $this->shop->group_id,
            'organisation_id'   => $this->shop->organisation_id,
            'shop_id'           => $this->shop->id,
            'offer_campaign_id' => $this->campaignId,
            'offer_id'          => $this->offerId,
            'slug'              => 'oa-'.uniqid(),
            'data'              => '{}',
            'source_data'       => '{}',
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    });

    it('counts one redemption per order, however many discounted lines it has', function () {
        redeemOffer($this->customer, $this->shop, $this->offerId, now()->subDay()->toDateTimeString(), $this->campaignId, $this->allowanceId);

        $offer = collect(GetShopOfferPerformance::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['offers'])
            ->firstWhere('name', 'Test Offer');

        expect($offer['orders'])->toBe(1)
            ->and($offer['customers'])->toBe(1)
            ->and($offer['discount'])->toBe(10.0);
    });

    it('reports the shop reach so uptake can be read as a proportion', function () {
        $performance = GetShopOfferPerformance::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($performance['reach'])->toHaveKeys(['emailed', 'customers'])
            ->and($performance['reach']['customers'])->toBeGreaterThan(0);
    });

    it('leaves lift empty when nobody was emailed, rather than inventing one', function () {
        redeemOffer($this->customer, $this->shop, $this->offerId, now()->subDay()->toDateTimeString(), $this->campaignId, $this->allowanceId);

        $offer = collect(GetShopOfferPerformance::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['offers'])
            ->firstWhere('name', 'Test Offer');

        expect($offer['emailed_customers'])->toBe(0)
            ->and($offer['lift'])->toBeNull();
    });

    it('ignores a cancelled order when counting redemptions', function () {
        $orderId = redeemOffer($this->customer, $this->shop, $this->offerId, now()->subDay()->toDateTimeString(), $this->campaignId, $this->allowanceId);
        DB::table('orders')->where('id', $orderId)->update(['state' => 'cancelled']);

        $offer = collect(GetShopOfferPerformance::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['offers'])
            ->firstWhere('name', 'Test Offer');

        expect($offer)->toBeNull();
    });

    it('leaves discretionary discounts out, since no campaign caused them', function () {
        DB::table('offers')->where('id', $this->offerId)->update(['type' => 'Discretionary']);

        redeemOffer($this->customer, $this->shop, $this->offerId, now()->subDay()->toDateTimeString(), $this->campaignId, $this->allowanceId);

        $offers = GetShopOfferPerformance::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['offers'];

        expect(collect($offers)->firstWhere('name', 'Test Offer'))->toBeNull();
    });
});

describe('marketing periods', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('marketing periods');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->customer  = createOwnCustomer($this->shop, 'marketing periods');

        $this->customer->trafficSources()->detach();
        // Touch 70 days ago: old enough to precede the fixtures' invoices, recent enough that they
        // fall inside the 90-day attribution window.
        $this->touchedAt = now()->subDays(70);
        $this->customer->update(['traffic_sources' => $this->touchedAt->timestamp.'b']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        TrafficSourceCost::where('shop_id', $this->shop->id)->delete();
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();
        DB::table('orders')->where('customer_id', $this->customer->id)->delete();

        /* Marketing spend prices in an estimated cost per email sent, so mailshots a previous block
           sent from this shop land in this block's spend as pence nobody here spent. This block
           measures spend from advertising costs alone - as its own file it saw a database where no
           mailshot had ever been sent, and these two lines are what that condition looks like when
           the database is shared. */
        clearMailshotsFor($this->shop);
        config()->set('services.ses.cost_per_thousand_usd', 0);
    });

    it('counts only revenue and spend inside the selected period', function () {
        invoiceOn(now()->subDays(3)->toDateTimeString(), 400, $this->customer, $this->shop);
        invoiceOn(now()->subDays(60)->toDateTimeString(), 1000, $this->customer, $this->shop);

        StoreTrafficSourceCost::run($this->googleAds, [
            'date'               => now()->subDays(3)->toDateString(),
            'source_amount'      => 100,
            'source_currency_id' => $this->shop->currency_id,
        ]);
        StoreTrafficSourceCost::run($this->googleAds, [
            'date'               => now()->subDays(60)->toDateString(),
            'source_amount'      => 500,
            'source_currency_id' => $this->shop->currency_id,
        ]);

        $recent = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($recent['totals']['revenue'])->toBe(400.0);
        expect($recent['totals']['spend'])->toBe(100.0);
        expect($recent['totals']['roas'])->toBe(4.0);

        $allTime = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt());

        // The -60d invoice postdates the touch and is inside the window, so all-time sees both.
        expect($allTime['totals']['revenue'])->toBe(1400.0);
        expect($allTime['totals']['spend'])->toBe(600.0);
    });

    it('reproduces the lifetime stats figure when the period is all time', function () {
        // The 200-day-old invoice predates the touch, so neither the dashboard nor the rollup counts it.
        invoiceOn(now()->subDays(200)->toDateTimeString(), 250, $this->customer, $this->shop);
        invoiceOn(now()->subDay()->toDateTimeString(), 750, $this->customer, $this->shop);

        // sales_all is maintained by its own hydrator; bring it in sync before comparing the two paths.
        App\Actions\CRM\Customer\Hydrators\CustomerHydrateInvoices::run($this->customer->id);
        TrafficSourceHydrateCustomers::run($this->googleAds);

        $allTime = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt());

        expect($allTime['totals']['revenue'])
            ->toBe(round((float) $this->googleAds->stats()->first()->total_customer_revenue, 2));
    });

    it('splits period revenue between channels by their shares', function () {
        $organic = createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        $this->customer->update(['traffic_sources' => $this->touchedAt->timestamp.'b|'.$this->touchedAt->addSecond()->timestamp.'a']);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        invoiceOn(now()->subDay()->toDateTimeString(), 1000, $this->customer, $this->shop);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channels = collect($overview['channels'])->keyBy('type');

        expect($channels['google-ads']['revenue'])->toBe(500.0);
        expect($channels['organic-google']['revenue'])->toBe(500.0);
        expect($overview['totals']['revenue'])->toBe(1000.0);
    });

    it('excludes in-process refund invoices', function () {
        invoiceOn(now()->subDay()->toDateTimeString(), 500, $this->customer, $this->shop);
        invoiceOn(now()->subDay()->toDateTimeString(), 9999, $this->customer, $this->shop, inProcess: true);

        expect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['totals']['revenue'])
            ->toBe(500.0);
    });

    it('reports the selected period back to the dashboard', function () {
        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::MONTH_TO_DATE->startsAt());

        expect($overview['from'])->toBe(now()->startOfMonth()->toDateString());
        expect($overview['to'])->toBeNull();

        /* All time means since we started recording, not since the beginning: every figure on the screen
           is capped at the attribution marker, so the window it reports has to say so. */
        expect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt())['from'])
            ->toBe(App\Actions\CRM\TrafficSource\GetAttributionStartedAt::run()?->toDateString());
    });

    it('serves the same period numbers through the daily sql view', function () {
        invoiceOn(now()->subDays(3)->toDateTimeString(), 400, $this->customer, $this->shop);
        StoreTrafficSourceCost::run($this->googleAds, [
            'date'               => now()->subDays(3)->toDateString(),
            'source_amount'      => 100,
            'source_currency_id' => $this->shop->currency_id,
        ]);

        $row = collect(DB::select(
            'SELECT SUM(revenue) AS revenue, SUM(cost) AS cost
             FROM marketing_channel_daily
             WHERE shop_id = ? AND date >= ?',
            [$this->shop->id, now()->subDays(7)->toDateString()]
        ))->first();

        expect(round((float) $row->revenue, 2))->toBe(400.0);
        expect(round((float) $row->cost, 2))->toBe(100.0);
    });

    it('shows placed but uninvoiced order value as pending revenue, separate from invoiced', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted');
        invoiceOn(now()->subDay()->toDateTimeString(), 400, $this->customer, $this->shop);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['revenue'])->toBe(400.0)
            ->and($overview['totals']['pending'])->toBe(100.0);

        $channel = collect($overview['channels'])->firstWhere('type', 'google-ads');
        expect($channel['pending'])->toBe($overview['totals']['pending']);
    });

    it('drops an order out of pending once it has an invoice', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted');

        $orderId = DB::table('orders')->where('customer_id', $this->customer->id)->orderByDesc('id')->value('id');
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();
        invoiceOn(now()->subHour()->toDateTimeString(), 100, $this->customer, $this->shop);
        DB::table('invoices')->where('customer_id', $this->customer->id)->update(['order_id' => $orderId]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['pending'])->toBe(0.0);
    });

    it('does not count a cancelled order as pending', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'cancelled');

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['pending'])->toBe(0.0);
    });

    it('reports the shop baseline alongside the attributed figures', function () {
        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['baseline'])->toHaveKeys(['registrations', 'orders', 'revenue'])
            ->and($overview['baseline']['registrations'])->toBeGreaterThan(0.0);
    });

    it('reports direct visits and the unattributed remainder as an untraced row on the shop dashboard', function () {
        $direct = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'direct')->first();

        DB::table('traffic_source_visits')->insert([
            'shop_id'           => $this->shop->id,
            'traffic_source_id' => $direct->id,
            'date'              => now()->subDay()->toDateString(),
            'visits'            => 33,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect(collect($overview['channels'])->firstWhere('type', 'direct'))->toBeNull()
            ->and($overview['untraced']['visits'])->toBe(33)
            ->and($overview['untraced']['revenue'])->toBe(round($overview['baseline']['revenue'] - $overview['totals']['revenue'], 2))
            ->and($overview['untraced']['orders'])->toBe(round($overview['baseline']['orders'] - array_sum(array_column($overview['channels'], 'orders')), 2));
    });

    it('shows visits a channel sent even when none of them converted', function () {
        $source = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'google-ads')->first();

        DB::table('traffic_source_visits')->insert([
            'shop_id'           => $this->shop->id,
            'traffic_source_id' => $source->id,
            'date'              => now()->subDay()->toDateString(),
            'visits'            => 480,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel)->not->toBeNull()
            ->and($channel['visits'])->toBe(480)
            ->and($channel['revenue'])->toBe(0.0);
    });

    it('does not report a roas of zero while money is still awaiting invoice', function () {
        $source = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'google-ads')->first();

        App\Actions\CRM\TrafficSource\StoreTrafficSourceCost::run($source, [
            'date'               => now()->subDay()->toDateString(),
            'source_amount'      => 100,
            'source_currency_id' => $this->shop->currency_id,
        ]);
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted');

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel['pending'])->toBeGreaterThan(0.0)
            ->and($channel['revenue'])->toBe(0.0)
            ->and($channel['roas'])->toBeNull();
    });

    it('reports orders per channel so a visit count can be read against what it produced', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted');

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel['orders'])->toBe(1.0);
    });

    it('caps spend at the attribution marker, like every other figure on the screen', function () {
        $source = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'google-ads')->first();

        App\Actions\CRM\TrafficSource\StoreTrafficSourceCost::run($source, [
            'date'               => now()->subYears(2)->toDateString(),
            'source_amount'      => 5000,
            'source_currency_id' => $this->shop->currency_id,
        ]);

        /* One window for the whole screen: spend from before we were measuring cannot be set against
           revenue we could not have attributed, or ROAS compares two different stretches of time. */
        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::ALL_TIME->startsAt());

        expect($overview['totals']['spend'])->toBe(0.0);
    });

    it('groups channels so nineteen rows read as four questions', function () {
        $groups = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->pluck('group', 'type');

        expect($groups['google-ads'] ?? null)->toBe('paid');

        expect(App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum::ORGANIC_GOOGLE->group()['key'])->toBe('organic')
            ->and(App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum::NEWSLETTER->group()['key'])->toBe('email')
            ->and(App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum::EMAIL_AUTOMATED->group()['key'])->toBe('email')
            ->and(App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum::REFERRAL->group()['key'])->toBe('other')
            ->and(App\Enums\CRM\TrafficSource\TrafficSourcesTypeEnum::YOUTUBE->group()['key'])->toBe('other');
    });

    it('gives the shop dashboard every field its grouped table needs', function () {
        $channel = collect(GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->firstWhere('type', 'google-ads');

        expect($channel)->toHaveKeys([
            'name', 'type', 'group', 'group_label', 'group_position',
            'visits', 'orders', 'spend', 'spend_is_estimated', 'pending', 'revenue',
            'registrations', 'unsubscribed', 'roas',
        ]);
    });
});

describe('the aggregated marketing overview', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('the aggregated marketing overview');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');
        $this->customer  = createOwnCustomer($this->shop, 'the aggregated marketing overview');
        $this->customer->trafficSources()->detach();

        $this->customer->update([
            'created_at'      => now()->subDays(3),
            'traffic_sources' => now()->subDays(4)->timestamp.'b',
        ]);
        RecalculateTrafficSourceAttribution::run($this->customer->fresh());

        DB::table('orders')->where('customer_id', $this->customer->id)->delete();
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();
    });

    it('reports the organisation total in the organisation currency, not the shop currency', function () {
        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $this->customer->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-'.uniqid(),
            'slug'            => 'inv-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 100,
            'org_net_amount'  => 250,
            'grp_net_amount'  => 400,
            'total_amount'    => 100,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subDay()->toDateTimeString(),
            'created_at'      => now()->subDay()->toDateTimeString(),
            'updated_at'      => now()->subDay()->toDateTimeString(),
        ]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['revenue'])->toBe(250.0)
            ->and($overview['currency_code'])->toBe($this->organisation->currency->code);

        $channel = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel['revenue'])->toBe(250.0)
            ->and($channel['registrations'])->toBe(1.0);
    });

    it('reports direct visits and the unattributed remainder as an untraced row, not a channel', function () {
        $direct = App\Models\CRM\TrafficSource::where('shop_id', $this->shop->id)->where('type', 'direct')->first();

        DB::table('traffic_source_visits')->insert([
            'shop_id'           => $this->shop->id,
            'traffic_source_id' => $direct->id,
            'date'              => now()->subDay()->toDateString(),
            'visits'            => 77,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        expect(collect($overview['channels'])->firstWhere('type', 'direct'))->toBeNull()
            ->and($overview['untraced']['visits'])->toBe(77)
            ->and($overview['untraced']['revenue'])->toBe(round($overview['baseline']['revenue'] - $overview['totals']['revenue'], 2))
            ->and($overview['untraced']['orders'])->toBe(round($overview['baseline']['orders'] - $overview['totals']['orders'], 2))
            ->and($overview['untraced']['registrations'])->toBe(round($overview['baseline']['registrations'] - $overview['totals']['registrations'], 2));
    });

    it('lists phone and marketplace sales as out of scope and takes them off the direct remainder', function () {
        /* A phone order from somebody a channel touched would be claimed twice; the row is about the
           trade nobody touched. */
        $this->customer->trafficSources()->detach();

        $phone = App\Models\Ordering\SalesChannel::where('type', 'phone')->first()
            ?? App\Models\Ordering\SalesChannel::create(['name' => 'Phone', 'code' => 'phone', 'type' => 'phone']);

        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $this->customer->id,
            'sales_channel_id' => $phone->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-PHONE-'.uniqid(),
            'slug'            => 'inv-phone-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 40,
            'org_net_amount'  => 40,
            'grp_net_amount'  => 40,
            'total_amount'    => 40,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subDay()->toDateTimeString(),
            'created_at'      => now()->subDay()->toDateTimeString(),
            'updated_at'      => now()->subDay()->toDateTimeString(),
        ]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());
        $row      = collect($overview['out_of_scope'])->firstWhere('name', 'Phone');

        expect($row['revenue'])->toBe(40.0)
            ->and($row['kind'])->toBe('non_web')
            ->and($overview['untraced']['revenue'] + $overview['totals']['revenue'] + array_sum(array_column($overview['out_of_scope'], 'revenue')))
                ->toBe($overview['baseline']['revenue']);
    });

    it('reports the slice of direct that comes from customers who registered before tracking started', function () {
        config()->set('marketing.attribution_started_at', now()->subDays(3)->toDateTimeString());
        $this->customer->trafficSources()->detach();
        $this->customer->update(['created_at' => now()->subDays(30)]);
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();
        windowInvoice(now()->subDay()->toDateTimeString(), 120, $this->customer, $this->shop);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['before_tracking']['revenue'])->toBeGreaterThanOrEqual(120.0)
            ->and($overview['before_tracking']['revenue'])->toBeLessThanOrEqual($overview['untraced']['revenue'])
            ->and($overview['before_tracking']['reliable_from'])->toBe(now()->subDays(3)->addDays(90)->toDateString());

        $this->customer->trafficSources()->attach($this->googleAds->id, [
            'share' => 1, 'first_touch_at' => now()->subDays(2), 'last_touch_at' => now()->subDays(2),
        ]);

        $overview = GetShopMarketingOverview::run($this->shop, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['before_tracking']['revenue'])->toBeLessThan(120.0);

        config()->set('marketing.attribution_started_at', null);
    });

    it('lists a sister company as a partner, whatever sales channel its orders were keyed under', function () {
        $this->customer->trafficSources()->detach();
        DB::table('invoices')->where('customer_id', $this->customer->id)->delete();

        $phone = App\Models\Ordering\SalesChannel::where('type', 'phone')->first()
            ?? App\Models\Ordering\SalesChannel::create(['name' => 'Phone', 'code' => 'phone', 'type' => 'phone']);
        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $this->customer->id,
            'sales_channel_id' => $phone->id,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-PARTNER-'.uniqid(),
            'slug'            => 'inv-partner-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 70,
            'org_net_amount'  => 70,
            'grp_net_amount'  => 70,
            'total_amount'    => 70,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subDay()->toDateTimeString(),
            'created_at'      => now()->subDay()->toDateTimeString(),
            'updated_at'      => now()->subDay()->toDateTimeString(),
        ]);

        /* A partner is a customer that is one of our own organisations; the flag travels onto the
           invoice at creation, which is what the query reads. */
        DB::table('invoices')->where('customer_id', $this->customer->id)->update(['as_organisation_id' => $this->organisation->id]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());
        $rows     = collect($overview['out_of_scope']);

        expect($rows->firstWhere('kind', 'partners')['revenue'])->toBe(70.0)
            ->and($rows->firstWhere('kind', 'partners')['name'])->toBe($this->organisation->name)
            ->and($rows->firstWhere('name', 'Phone')['revenue'] ?? 0.0)->toBe(0.0);

    });

    it('links each shop of the organisation to its own dashboard instead of repeating it', function () {
        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        $child = collect($overview['children'])->firstWhere('slug', $this->shop->slug);

        expect($child)->not->toBeNull()
            ->and($child['route']['name'])->toBe('grp.org.shops.show.marketing.dashboard')
            ->and($child['route']['parameters'])->toBe([$this->organisation->slug, $this->shop->slug]);
    });

    it('reports the group total and its spend in the group currency', function () {
        App\Actions\CRM\TrafficSource\StoreTrafficSourceCost::run($this->googleAds, [
            'date'               => now()->subDay()->toDateString(),
            'source_amount'      => 100,
            'source_currency_id' => $this->shop->currency_id,
        ]);

        $group    = $this->organisation->group;
        $overview = GetAggregatedMarketingOverview::run($group, MarketingPeriodEnum::LAST_7->startsAt());

        $expected = (float) App\Models\CRM\TrafficSourceCost::where('traffic_source_id', $this->googleAds->id)
            ->sum('grp_amount');

        /* spend_ads rather than spend: the headline adds the estimated cost of every mailshot the
           group has sent, and the mailshots other blocks send from their own shops are still in the
           database. Ad spend is the half this test is about. */
        expect($overview['currency_code'])->toBe($group->currency->code)
            ->and($expected)->toBeGreaterThan(0.0)
            ->and($overview['totals']['spend_ads'])->toBe(round($expected, 2));
    });

    it('links the group children to each organisation dashboard', function () {
        $overview = GetAggregatedMarketingOverview::run($this->organisation->group, MarketingPeriodEnum::LAST_7->startsAt());

        $child = collect($overview['children'])->firstWhere('slug', $this->organisation->slug);

        expect($child)->not->toBeNull()
            ->and($child['route']['name'])->toBe('grp.org.marketing.dashboard');
    });

    it('does not credit a registration that preceded the touch in the aggregate either', function () {
        /* createCustomer() reuses the shop's customer, so this rewrites the one the aggregate would
           otherwise have counted: its touch now lands after it registered. */
        $this->customer->trafficSources()->detach();
        $this->customer->update(['created_at' => now()->subDays(30)]);
        $this->customer->trafficSources()->attach($this->googleAds->id, [
            'share'          => 1,
            'first_touch_at' => now()->subDay(),
            'last_touch_at'  => now()->subDay(),
        ]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel['registrations'] ?? 0.0)->toBe(0.0);
    });

    it('shows pending order value in the aggregate, in the parent currency', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted', 100);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['pending'])->toBe(100.0);

        $channel = collect($overview['channels'])->firstWhere('type', 'google-ads');
        expect($channel['pending'])->toBe(100.0);
    });

    it('counts a submitted order in the orders figure without waiting for dispatch', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'submitted');

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());
        $channel  = collect($overview['channels'])->firstWhere('type', 'google-ads');

        expect($channel['orders'])->toBe(1.0);
    });

    it('lets a user who can see marketing on a shop open the organisation dashboard', function () {
        $shopId = $this->shop->id;

        setPermissionsTeamId($this->organisation->group_id);
        $this->user->refresh();

        expect($this->user->authTo("marketing.$shopId.view"))->toBeTrue()
            ->and($this->user->authTo('marketing.view'))->toBeFalse();
    });

    it('reports what happened without marketing, so nought attributed can be told from nought happening', function () {
        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['baseline']['registrations'])->toBeGreaterThan(0.0)
            ->and($overview['baseline'])->toHaveKeys(['registrations', 'orders', 'revenue']);
    });

    it('does not repeat invoiced revenue in the pending figure', function () {
        createDispatchedOrderFor($this->customer, $this->shop, now()->subHours(2)->toDateTimeString(), 'dispatched', 100);

        $orderId = DB::table('orders')->where('customer_id', $this->customer->id)->orderByDesc('id')->value('id');

        DB::table('invoices')->insert([
            'group_id'        => $this->shop->group_id,
            'organisation_id' => $this->shop->organisation_id,
            'shop_id'         => $this->shop->id,
            'customer_id'     => $this->customer->id,
            'order_id'        => $orderId,
            'currency_id'     => $this->shop->currency_id,
            'tax_category_id' => App\Models\Helpers\TaxCategory::firstOrFail()->id,
            'reference'       => 'INV-'.uniqid(),
            'slug'            => 'inv-'.uniqid(),
            'type'            => 'invoice',
            'net_amount'      => 100,
            'org_net_amount'  => 100,
            'grp_net_amount'  => 100,
            'total_amount'    => 100,
            'in_process'      => false,
            'payment_data'    => '{}',
            'data'            => '{}',
            'date'            => now()->subHour()->toDateTimeString(),
            'created_at'      => now()->subHour()->toDateTimeString(),
            'updated_at'      => now()->subHour()->toDateTimeString(),
        ]);

        $overview = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt());

        expect($overview['totals']['revenue'])->toBe(100.0)
            ->and($overview['totals']['pending'])->toBe(0.0);
    });

    it('pools referring sites across every shop underneath', function () {
        $referral = createTrafficSource($this->shop, 'referral', 'Referral');

        $campaignId = DB::table('traffic_source_campaigns')->insertGetId([
            'traffic_source_id' => $referral->id,
            'slug'              => 'r-'.uniqid(),
            'reference'         => 'esources.co.uk-'.uniqid(),
            'name'              => 'esources.co.uk',
            'type'              => 'referral',
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $this->customer->trafficSources()->detach();
        $this->customer->trafficSources()->attach($referral->id, [
            'share'                      => 1,
            'traffic_source_campaign_id' => $campaignId,
            'first_touch_at'             => now()->subDays(2),
            'last_touch_at'              => now()->subDays(2),
        ]);

        $referrers = GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt())['referrers'];

        expect(collect($referrers)->firstWhere('host', 'esources.co.uk'))->not->toBeNull()
            ->and(collect($referrers)->firstWhere('host', 'esources.co.uk')['visitors'])->toBe(1.0);
    });

    it('gives each child the total it is a share of, so a zero can be read', function () {
        $child = collect(GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt())['children'])
            ->firstWhere('slug', $this->shop->slug);

        expect($child)->toHaveKeys(['registrations_total', 'orders_total'])
            ->and($child['registrations_total'])->toBeGreaterThanOrEqual($child['registrations']);
    });

    it('lists search engines alongside referring sites, marked as searches', function () {
        $search = createTrafficSource($this->shop, 'organic-search', 'Organic Search (other)');

        $campaignId = DB::table('traffic_source_campaigns')->insertGetId([
            'traffic_source_id' => $search->id,
            'slug'              => 's-'.uniqid(),
            'reference'         => 'duckduckgo.com-'.uniqid(),
            'name'              => 'duckduckgo.com',
            'type'              => 'organic-search',
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $this->customer->trafficSources()->detach();
        $this->customer->trafficSources()->attach($search->id, [
            'share'                      => 1,
            'traffic_source_campaign_id' => $campaignId,
            'first_touch_at'             => now()->subDays(2),
            'last_touch_at'              => now()->subDays(2),
        ]);

        $entry = collect(GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt())['referrers'])
            ->firstWhere('host', 'duckduckgo.com');

        expect($entry)->not->toBeNull()
            ->and($entry['kind'])->toBe('search');
    });

    it('gives each child its pending and its revenue total, so the share can be read', function () {
        $child = collect(GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt())['children'])
            ->firstWhere('slug', $this->shop->slug);

        expect($child)->toHaveKeys(['pending', 'revenue_total'])
            ->and($child['revenue_total'])->toBeGreaterThanOrEqual($child['revenue']);
    });

    it('lists an email channel that has cost but no touches yet', function () {
        /* A channel with spend and nothing to show for it is exactly the one worth seeing, so it must not
           need a touch to appear. */
        $outbox   = $this->shop->outboxes()->where('type', App\Enums\Comms\Outbox\OutboxCodeEnum::MARKETING)->first();
        $mailshot = App\Actions\Comms\Mailshot\StoreMailshot::make()->action($outbox, array_merge(
            App\Models\Comms\Mailshot::factory()->definition(),
            ['type' => App\Enums\Comms\Mailshot\MailshotTypeEnum::MARKETING]
        ));

        $mailshot->update(['sent_at' => now()->subDay()]);
        $mailshot->stats()->update(['number_dispatched_emails' => 200000]);

        createTrafficSource($this->shop, 'marketing-mailshot', 'Marketing Mailshots');

        $channel = collect(GetAggregatedMarketingOverview::run($this->organisation, MarketingPeriodEnum::LAST_7->startsAt())['channels'])
            ->firstWhere('type', 'marketing-mailshot');

        expect($channel)->not->toBeNull()
            ->and($channel['spend'])->toBeGreaterThan(0.0)
            ->and($channel['group'])->toBe('email');
    });
});

describe('order attribution', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('order attribution');

        list(
            $this->tradeUnit,
            $this->product
        ) = createProduct($this->shop);

        $this->customer = createOwnCustomer($this->shop, 'order attribution');
        $this->order     = createOrder($this->customer, $this->product);

        // The shared fixtures above are reused across tests, reset any state left by a previous test.
        $this->customer->trafficSources()->detach();
        $this->order->trafficSources()->detach();
        $this->customer->update(['traffic_sources' => null]);
        $this->order->update([
            'traffic_sources' => null,
            'state'           => OrderStateEnum::CREATING,
            'status'          => OrderStatusEnum::CREATING,
            'pay_status'      => OrderPayStatusEnum::UNPAID,
            'submitted_at'    => null,
            'cancelled_at'    => null,
        ]);
    });

    it('exposes a traffic sources relationship on the order model', function () {
        expect($this->order->trafficSources()->count())->toBe(0);
    });

    it('logs basket ups, downs and removals with the basket value at that time', function () {
        $this->order->update(['data' => array_merge((array) $this->order->data, ['basket_log' => []])]);
        $transaction = $this->order->transactions()->where('model_type', 'Product')->first();
        $startingQuantity = (float) $transaction->quantity_ordered;

        App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction, ['quantity_ordered' => $startingQuantity + 5]);
        App\Actions\Ordering\Transaction\UpdateTransaction::make()->action($transaction->fresh(), ['quantity_ordered' => $startingQuantity + 2]);

        $log = collect(data_get($this->order->fresh()->data, 'basket_log'));

        expect($log->pluck('e')->all())->toBe(['up', 'down'])
            ->and((float) $log->first()['q'])->toBeGreaterThan(0)
            ->and((float) $log->last()['q'])->toBeLessThan(0)
            ->and($log->last())->toHaveKey('basket');

        $journey = App\Actions\Ordering\Order\UI\GetOrderMarketingJourney::run($this->order->fresh());
        $kinds   = collect($journey['events'])->where('type', 'product')->pluck('kind');

        expect($kinds->all())->toBe(['up', 'down']);
    });

    it('tells the order marketing story on one time axis, registration included for a first order', function () {
        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $this->customer->update(['traffic_sources' => '1700000000b']);
        $this->order->update(['submitted_at' => now()]);
        ProcessOrderTrafficSource::run($this->order->fresh());

        $journey = App\Actions\Ordering\Order\UI\GetOrderMarketingJourney::run($this->order->fresh());

        $types = collect($journey['events'])->pluck('type');

        expect($journey['is_first_order'])->toBeTrue()
            ->and($types)->toContain('touch')
            ->and($types)->toContain('registration')
            ->and($types)->toContain('product')
            ->and(collect($journey['events'])->firstWhere('type', 'touch')['attributed'])->toBeTrue()
            ->and(collect($journey['events'])->last()['id'])->toBe('order-submitted')
            ->and($journey['attribution'][0]['label'])->toBe('Google Ads');
    });

    it('attributes an order from the customer touch history when the order has none of its own', function () {
        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $this->customer->update(['traffic_sources' => '1700000000b']);

        ProcessOrderTrafficSource::run($this->order->fresh());

        expect($this->order->trafficSources()->count())->toBe(1);
        expect((float) $this->order->trafficSources()->first()->pivot->share)->toBe(1.0);
    });

    it('prefers the order own touch history over the customer one when present', function () {
        createTrafficSource($this->shop, 'organic-google', 'Organic Google');

        createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $this->customer->update(['traffic_sources' => '1700000000a']);
        $this->order->update(['traffic_sources' => '1700000100b']);

        ProcessOrderTrafficSource::run($this->order->fresh());

        $trafficSources = $this->order->trafficSources()->get();
        expect($trafficSources)->toHaveCount(1);
        expect($trafficSources->first()->type)->toBe('google-ads');
    });

    it('does nothing when there is no touch history at all', function () {
        ProcessOrderTrafficSource::run($this->order->fresh());

        expect($this->order->trafficSources()->count())->toBe(0);
    });

    it('attributes the order automatically when it is submitted', function () {
        createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');

        $this->customer->update(['traffic_sources' => '1700000000f']);

        $order = SubmitOrder::make()->action($this->order);

        expect($order->state)->toBe(OrderStateEnum::SUBMITTED);
        expect($order->trafficSources()->count())->toBe(1);
    });

    it('re-attributes instead of duplicating when an order is submitted again', function () {
        createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');

        $this->customer->update(['traffic_sources' => '1700000000f']);

        ProcessOrderTrafficSource::run($this->order->fresh());
        ProcessOrderTrafficSource::run($this->order->fresh());

        expect($this->order->trafficSources()->count())->toBe(1);
    });

    it('leaves the submit time attribution intact when an order without its own touch history is recalculated', function () {
        createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');

        $this->customer->update(['traffic_sources' => '1700000000f']);

        ProcessOrderTrafficSource::run($this->order->fresh());
        expect($this->order->trafficSources()->count())->toBe(1);

        RecalculateTrafficSourceAttribution::run($this->order->fresh());

        expect($this->order->trafficSources()->count())->toBe(1);
    });

    it('refreshes the traffic source stats but keeps the attribution audit trail when an order is cancelled', function () {
        $trafficSource = createTrafficSource($this->shop, 'meta-ads', 'Meta Ads');

        $this->customer->update(['traffic_sources' => '1700000000f']);

        $order = SubmitOrder::make()->action($this->order);
        expect($order->trafficSources()->count())->toBe(1);

        $order = CancelOrder::make()->action($order->fresh());

        expect($order->state)->toBe(OrderStateEnum::CANCELLED);
        expect($order->trafficSources()->count())->toBe(1);
        expect($order->trafficSources()->first()->id)->toBe($trafficSource->id);
        expect((float) $order->trafficSources()->first()->pivot->share)->toBe(1.0);
    });
});

describe('traffic source clicks', function () {
    beforeEach(function () {
        resetMarketingFixtures();
        App\Models\CRM\TrafficSourceClick::query()->delete();
        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('traffic source clicks');
    });

    it('records the click-level detail the aggregates drop', function () {
        RecordTrafficSourceClick::run([
            'shop_id'      => $this->shop->id,
            'website_id'   => null,
            'type'         => 'google-ads',
            'campaign_ref' => '12345',
            'click_id'     => 'TESTCLICK',
            'ip'           => '203.0.113.9',
            'country_code' => 'GB',
            'user_agent'   => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
            'url'          => 'https://ancientwisdom.biz/?gclid=TESTCLICK',
            'is_repeat'    => false,
        ]);

        $click = App\Models\CRM\TrafficSourceClick::sole();

        expect($click->type)->toBe('google-ads')
            ->and($click->click_id)->toBe('TESTCLICK')
            ->and($click->ip)->toBe('203.0.113.9')
            ->and($click->country_code)->toBe('GB')
            ->and($click->device_type)->toBe('Smartphone')
            ->and($click->is_bot)->toBeFalse()
            ->and($click->is_repeat)->toBeFalse();
    });

    it('marks a crawler click as a bot', function () {
        RecordTrafficSourceClick::run([
            'shop_id'      => $this->shop->id,
            'website_id'   => null,
            'type'         => 'google-ads',
            'campaign_ref' => null,
            'click_id'     => null,
            'ip'           => '203.0.113.10',
            'country_code' => null,
            'user_agent'   => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'url'          => null,
            'is_repeat'    => true,
        ]);

        expect(App\Models\CRM\TrafficSourceClick::sole()->is_bot)->toBeTrue();
    });

    it('marks a scanner burst as bot clicks and counts it no visits', function () {
        Illuminate\Support\Facades\Cache::flush();

        foreach (range(1, 5) as $i) {
            RecordTrafficSourceClick::countScannerClick('198.51.100.20', 'mailshot-99');
        }

        RecordTrafficSourceClick::run([
            'shop_id'       => $this->shop->id,
            'website_id'    => null,
            'type'          => 'newsletter',
            'campaign_ref'  => 'mailshot-99',
            'click_id'      => null,
            'ip'            => '198.51.100.20',
            'country_code'  => null,
            'user_agent'    => 'Mozilla/5.0',
            'url'           => null,
            'is_repeat'     => false,
            'check_scanner' => true,
            'count_visit'   => true,
        ]);

        $visitKey = 'traffic_visits:'.now()->toDateString().':'.$this->shop->id.':newsletter';

        expect(App\Models\CRM\TrafficSourceClick::sole()->is_bot)->toBeTrue()
            ->and((int) Illuminate\Support\Facades\Cache::get($visitKey, 0))->toBe(0);
    });

    it('counts the visit for an email click below the scanner threshold', function () {
        Illuminate\Support\Facades\Cache::flush();

        RecordTrafficSourceClick::countScannerClick('198.51.100.21', 'mailshot-99');

        RecordTrafficSourceClick::run([
            'shop_id'       => $this->shop->id,
            'website_id'    => null,
            'type'          => 'newsletter',
            'campaign_ref'  => 'mailshot-99',
            'click_id'      => null,
            'ip'            => '198.51.100.21',
            'country_code'  => null,
            'user_agent'    => 'Mozilla/5.0',
            'url'           => null,
            'is_repeat'     => false,
            'check_scanner' => true,
            'count_visit'   => true,
        ]);

        $visitKey = 'traffic_visits:'.now()->toDateString().':'.$this->shop->id.':newsletter';

        expect(App\Models\CRM\TrafficSourceClick::sole()->is_bot)->toBeFalse()
            ->and((int) Illuminate\Support\Facades\Cache::get($visitKey, 0))->toBe(1);
    });

    it('surfaces bots and same-ip clusters as suspicious, computed at read time', function () {
        foreach (range(1, 6) as $i) {
            App\Models\CRM\TrafficSourceClick::create([
                'shop_id'    => $this->shop->id,
                'type'       => 'google-ads',
                'ip'         => '198.51.100.7',
                'is_repeat'  => $i > 1,
                'created_at' => now(),
            ]);
        }
        App\Models\CRM\TrafficSourceClick::create([
            'shop_id'    => $this->shop->id,
            'type'       => 'google-ads',
            'ip'         => '198.51.100.8',
            'is_bot'     => true,
            'created_at' => now(),
        ]);
        App\Models\CRM\TrafficSourceClick::create([
            'shop_id'    => $this->shop->id,
            'type'       => 'referral',
            'ip'         => '198.51.100.9',
            'created_at' => now(),
        ]);

        $fraud = App\Actions\CRM\TrafficSource\GetShopClickFraud::run($this->shop);

        expect($fraud['totals'])->toMatchArray(['clicks' => 8, 'bots' => 1, 'ips' => 3, 'repeats' => 5])
            ->and(collect($fraud['suspect_ips'])->pluck('ip')->all())->toBe(['198.51.100.7', '198.51.100.8'])
            ->and($fraud['suspect_ips'][0]['clicks'])->toBe(6)
            ->and($fraud['recent_bots'])->toHaveCount(1)
            ->and($fraud['recent_bots'][0]['ip'])->toBe('198.51.100.8')
            ->and(collect($fraud['channels'])->firstWhere('channel', 'Google Ads')['bot_pct'])->toBe(14.3);
    });

    it('counts an arrival with no referrer as a direct visit, once a day, and never an internal page view', function () {
        $visitKey = 'traffic_visits:'.now()->toDateString().':'.$this->shop->id.':direct';
        Illuminate\Support\Facades\Cache::forget($visitKey);

        /* The fetch that runs capture always carries the storefront page as its Referer; only
           document.referrer, forwarded as X-Original-Referer, says where the visitor came from. */
        $arrive = function (array $server = [], array $cookies = []) {
            $request = Illuminate\Http\Request::create('https://ecom.test/json/first-hit', 'GET', [], $cookies, [], $server + ['HTTP_REFERER' => 'https://ecom.test/']);
            $request->attributes->set('website', (object) ['id' => 1, 'shop_id' => $this->shop->id, 'type' => null]);
            app()->instance('request', $request);

            return CaptureTrafficSource::make()->getCookies();
        };

        $cookies = $arrive();

        expect(Illuminate\Support\Facades\Cache::get($visitKey))->toBe(1)
            ->and($cookies['aiku_vcd']['value'])->toBe(now()->toDateString().'|w');

        $arrive([], ['aiku_vcd' => $cookies['aiku_vcd']['value']]);
        expect(Illuminate\Support\Facades\Cache::get($visitKey))->toBe(1);

        $arrive(['HTTP_X_ORIGINAL_REFERER' => 'https://ecom.test/products']);
        expect(Illuminate\Support\Facades\Cache::get($visitKey))->toBe(1);
    });

    it('queues a click record when capture matches a source', function () {
        Illuminate\Support\Facades\Queue::fake();

        $request = Illuminate\Http\Request::create('https://ecom.test/?gclid=TESTCLICK&gad_campaignid=123', 'GET', [], [], [], [
            'HTTP_CF_IPCOUNTRY' => 'PL',
            'HTTP_USER_AGENT'   => 'Mozilla/5.0',
        ]);
        $request->attributes->set('website', (object) ['id' => 1, 'shop_id' => $this->shop->id, 'type' => null]);
        app()->instance('request', $request);

        CaptureTrafficSource::make()->getCookies();

        Illuminate\Support\Facades\Queue::assertPushed(
            Lorisleiva\Actions\Decorators\JobDecorator::class,
            fn ($job) => $job->decorates(RecordTrafficSourceClick::class)
                && $job->getParameters()[0]['click_id'] === 'TESTCLICK'
                && $job->getParameters()[0]['country_code'] === 'PL'
        );
    });
});

describe('mailshot link address', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list($this->organisation, $this->user, $this->shop) = createOwnShop('mailshot link address');
        $this->outbox = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
    });

    it('changes a link everywhere in the email and keeps its tracking', function () {
        $mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $old      = 'https://awgifts.test/old-page?a=1&b=2';
        $new      = 'https://awgifts.test/new-page';
        $other    = 'https://awgifts.test/other';

        $mailshot->email->unpublishedSnapshot->update(['layout' => [
            'rows' => [
                ['button' => ['href' => $old, 'label' => 'Shop now']],
                ['text' => '<p><a href="https://awgifts.test/old-page?a=1&amp;b=2">here</a> and <a href="'.$other.'">there</a></p>'],
            ],
        ]]);
        $live = $mailshot->email->unpublishedSnapshot->replicate();
        $live->fill(['compiled_layout' => '<a href="https://awgifts.test/old-page?a=1&amp;b=2">x</a><a href="'.$other.'">y</a>'])->save();
        $mailshot->email->update(['live_snapshot_id' => $live->id]);

        App\Actions\Comms\Mailshot\UpdateMailshotUrlUtm::make()->action($mailshot, ['url' => $old, 'new_url' => $new, 'utm_source' => 'spring']);

        $mailshot->refresh();
        $layout = $mailshot->email->unpublishedSnapshot->refresh()->layout;
        expect($layout['rows'][0]['button']['href'])->toBe($new)
            ->and($layout['rows'][1]['text'])->toBe('<p><a href="'.$new.'">here</a> and <a href="'.$other.'">there</a></p>')
            ->and($live->refresh()->compiled_layout)->toBe('<a href="'.$new.'">x</a><a href="'.$other.'">y</a>')
            ->and($mailshot->data['utm_links'])->toBe([['url' => $new, 'utm' => ['utm_source' => 'spring']]])
            ->and($mailshot->data['replaced_links'])->toEqual([['from' => $old, 'to' => $new]]);

        App\Actions\Comms\Mailshot\UpdateWorkshopMailShot::make()->handle($mailshot, ['layout' => ['rows' => [['button' => ['href' => $old]]]]]);
        expect($mailshot->email->unpublishedSnapshot->refresh()->layout['rows'][0]['button']['href'])->toBe($new);

        App\Actions\Comms\Mailshot\PublishMailShot::make()->handle($mailshot->refresh(), [
            'layout'          => ['rows' => [['button' => ['href' => $old]]]],
            'compiled_layout' => '<a href="https://awgifts.test/old-page?a=1&amp;b=2">x</a>',
        ]);
        expect($mailshot->email->refresh()->liveSnapshot->compiled_layout)->toBe('<a href="'.$new.'">x</a>');
    });

    it('checks the unsubscribe link of the layout just published, not the previous one', function () {
        $mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $mailshot->email->liveSnapshot;

        $action = App\Actions\Comms\Mailshot\PublishMailShot::make();
        $action->handle($mailshot, [
            'layout'          => ['rows' => []],
            'compiled_layout' => '<a ses:no-track href="[Unsubscribe Url]">Unsubscribe</a>',
        ]);

        expect($action->jsonResponse($mailshot)['has_unsubscribelink'])->toBeTrue();
    });

    it('labels the links of a draft that was only auto saved', function () {
        $domain   = createWebsite($this->shop)->domain;
        $mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $button   = 'https://'.$domain.'/button-page';
        $text     = 'https://'.$domain.'/text-page';
        $layout   = ['rows' => [
            ['button' => ['href' => $button, 'label' => 'Shop now']],
            ['text' => '<p><a href="'.$text.'">here</a></p>'],
        ]];

        App\Actions\Comms\Mailshot\UpdateWorkshopMailShot::make()->handle($mailshot, [
            'layout'          => $layout,
            'compiled_layout' => '<a class="button" href="'.$button.'" target="_blank"><span>Shop now</span></a><p><a href="'.$text.'">here</a></p>',
        ]);

        $roles = collect(App\Actions\Comms\Mailshot\GetMailshotUrls::make()->handle($mailshot->refresh())['links'])->pluck('roles', 'url');
        expect($roles[$button])->toBe(['hero_button'])
            ->and($roles[$text])->toBe(['text_1']);

        App\Actions\Comms\Mailshot\UpdateWorkshopMailShot::make()->handle($mailshot->refresh(), ['layout' => $layout]);
        expect($mailshot->email->unpublishedSnapshot->refresh()->compiled_layout)->toBeNull();
    });

    it('keeps a saved link when the mailshot also has the email copied from aurora', function () {
        $mailshot      = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $workshopEmail = $mailshot->email;

        $auroraSnapshot = $workshopEmail->unpublishedSnapshot->replicate();
        $auroraSnapshot->fill(['layout' => ['rows' => [['text' => '<p>Aurora template</p>']]]])->save();
        $auroraEmail = $workshopEmail->replicate();
        $auroraEmail->fill(['source_id' => $this->organisation->id.':'.fake()->unique()->numberBetween(900000, 999999), 'unpublished_snapshot_id' => $auroraSnapshot->id])->save();
        $mailshot->updateQuietly(['email_id' => $auroraEmail->id]);

        $link = '<p><a href="https://awgifts.test/new-in" target="_blank">New in</a></p>';
        App\Actions\Comms\Mailshot\UpdateWorkshopMailShot::make()->handle($mailshot->refresh(), ['layout' => ['rows' => [['text' => $link]]]]);

        $reloaded = Mailshot::find($mailshot->id);
        $eagerLoaded = Mailshot::with('email')->whereKey($mailshot->id)->first();
        expect($reloaded->email->id)->toBe($workshopEmail->id)
            ->and($eagerLoaded->email->id)->toBe($workshopEmail->id)
            ->and($reloaded->email->unpublishedSnapshot->layout['rows'][0]['text'])->toBe($link)
            ->and($auroraSnapshot->refresh()->layout['rows'][0]['text'])->toBe('<p>Aurora template</p>');
    });

    it('does not change the links of an email that has gone out', function () {
        $mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $mailshot->updateQuietly(['state' => App\Enums\Comms\Mailshot\MailshotStateEnum::SENT]);

        App\Actions\Comms\Mailshot\UpdateMailshotUrlUtm::make()->action($mailshot, ['url' => 'https://awgifts.test/a', 'new_url' => 'https://awgifts.test/b']);
    })->throws(Illuminate\Validation\ValidationException::class);
});

describe('info websites on the aggregated marketing dashboard', function () {
    beforeEach(function () {
        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createShop();

        Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
        Pest\Laravel\actingAs($this->user);

        $this->infoDomain = 'info-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test';
    });

    it('stores an info website in the group, without a shop, on a clean domain', function () {
        $staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain'     => 'https://www.'.strtoupper($this->infoDomain).'/home',
            'name'       => 'Freedom Fund',
            'source_url' => 'https://www.'.$this->infoDomain,
        ]);

        expect($staticWebsite->domain)->toBe($this->infoDomain)
            ->and($staticWebsite->group_id)->toBe($this->organisation->group_id)
            ->and($staticWebsite->state)->toBe(App\Enums\Web\StaticWebsite\StaticWebsiteStateEnum::IN_PROCESS)
            ->and($staticWebsite->slug)->not->toBeEmpty()
            ->and($staticWebsite->getAttributes())->not->toHaveKey('shop_id');
    });

    it('refuses a domain a shop website is already served on', function () {
        $website = $this->shop->website ?? App\Actions\Web\Website\StoreWebsite::make()->action($this->shop, App\Models\Web\Website::factory()->definition());

        App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => $website->domain,
            'name'   => 'Clash',
        ]);
    })->throws(Illuminate\Validation\ValidationException::class);

    it('lists the info websites with their page count on their own page', function () {
        $staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => $this->infoDomain,
            'name'   => 'Freedom Fund',
        ]);
        $staticWebsite->webpages()->createMany([
            ['path' => '/', 'title' => 'Home'],
            ['path' => '/our-story', 'title' => 'Our story'],
        ]);

        $response = Pest\Laravel\get(route('grp.marketing.info_websites.index'));

        $response->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Marketing/StaticWebsites')
            ->where('breadcrumbs', fn ($breadcrumbs) => collect($breadcrumbs)->last()['simple']['route']['name'] === 'grp.marketing.info_websites.index')
            ->where('data.data', fn ($rows) => collect($rows)->contains(
                fn ($row) => $row['domain'] === $this->infoDomain
                    && $row['webpages_count'] === 2
                    && $row['url'] === 'https://www.'.$this->infoDomain
                    && str_contains($row['preview_url'], '/marketing/info-websites/')
                    && $row['state'] === 'in_process'
            ))
            ->etc());
    });

    it('opens the group and organisation dashboards on the deferred overview, without tabs', function () {
        foreach ([route('grp.marketing.dashboard'), route('grp.org.marketing.dashboard', [$this->organisation->slug])] as $url) {
            $response = Pest\Laravel\get($url);

            $response->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->component('Org/Marketing/AggregatedMarketingDashboard')
                ->missing('tabs')
                ->missing('info_websites')
                ->etc());

            expect(collect($response->original->getData()['page']['deferredProps'] ?? [])->flatten()->all())->toContain('overview');
        }
    });

    it('puts the group marketing dashboard and the info websites in the top menu of group marketing', function () {
        $subSections = collect(App\Actions\UI\Grp\Layout\GetGroupNavigation::run($this->user)['marketing']['topMenu']['subSections']);

        expect($subSections->pluck('route.name')->all())->toBe(['grp.marketing.dashboard', 'grp.marketing.info_websites.index'])
            ->and($subSections->pluck('icon')->all())->toBe([['fal', 'fa-bullhorn'], ['fal', 'fa-globe']])
            ->and($subSections->first()['roots'])->toContain('grp.marketing.social_media.');
    });
});

describe('importing a frozen info website', function () {
    beforeEach(function () {
        list($this->organisation) = createShop();

        Illuminate\Support\Facades\Storage::fake(config('media-library.disk_name'));

        $this->staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'frozen-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Frozen info website',
        ]);

        $this->bundle = storage_path('framework/testing/static-websites/'.$this->staticWebsite->domain);
        Illuminate\Support\Facades\File::ensureDirectoryExists($this->bundle.'/assets');
        Illuminate\Support\Facades\File::ensureDirectoryExists($this->bundle.'/pages');
        Illuminate\Support\Facades\File::put($this->bundle.'/assets/site.css', 'body{background:url(/_assets/background.png)}');
        Illuminate\Support\Facades\File::put($this->bundle.'/assets/background.png', 'png');
        Illuminate\Support\Facades\File::put($this->bundle.'/pages/home.html', '<!DOCTYPE html><html><head><link rel="stylesheet" href="/_assets/site.css"></head><body>Home</body></html>');
        Illuminate\Support\Facades\File::put($this->bundle.'/pages/our-story.html', '<!DOCTYPE html><html><body><form></form>Our story</body></html>');
        Illuminate\Support\Facades\File::put($this->bundle.'/pages.json', json_encode([
            'domain'    => $this->staticWebsite->domain,
            'source'    => 'https://www.'.$this->staticWebsite->domain,
            'frozen_at' => now()->subDay()->toIso8601String(),
            'pages'     => [
                ['path' => '/', 'source_url' => 'https://www.'.$this->staticWebsite->domain.'/', 'title' => 'Home', 'description' => 'The home page', 'file' => 'pages/home.html'],
                ['path' => '/our-story', 'source_url' => 'https://www.'.$this->staticWebsite->domain.'/our-story', 'title' => 'Our story', 'description' => null, 'file' => 'pages/our-story.html'],
            ],
        ]));
    });

    afterEach(function () {
        Illuminate\Support\Facades\File::deleteDirectory($this->bundle);
    });

    it('stores every page and puts the assets on the media disk under the domain', function () {
        $summary = App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle);

        $disk = Illuminate\Support\Facades\Storage::disk(config('media-library.disk_name'));
        $home = $this->staticWebsite->webpages()->where('path', '/')->first();

        expect($summary['pages_created'])->toBe(2)
            ->and($summary['assets_uploaded'])->toBe(2)
            ->and($home->title)->toBe('Home')
            ->and($home->html)->toContain('/_assets/site.css')
            ->and($home->crawled_at)->not->toBeNull()
            ->and($this->staticWebsite->refresh()->crawled_at)->not->toBeNull()
            ->and($disk->exists('static-websites/'.$this->staticWebsite->domain.'/site.css'))->toBeTrue()
            ->and($disk->exists('static-websites/'.$this->staticWebsite->domain.'/background.png'))->toBeTrue();
    });

    it('keeps a page edited in Aiku after the import unless forced', function () {
        App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle);
        $this->staticWebsite->webpages()->where('path', '/our-story')->first()->update(['html' => '<p>Edited by the UK team</p>']);

        $summary = App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle);

        expect($summary['pages_skipped_as_edited'])->toBe(['/our-story'])
            ->and($summary['pages_updated'])->toBe(1)
            ->and($this->staticWebsite->webpages()->where('path', '/our-story')->value('html'))->toBe('<p>Edited by the UK team</p>');

        App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle, force: true);

        expect($this->staticWebsite->webpages()->where('path', '/our-story')->value('html'))->toContain('Our story');
    });

    it('passes verification once nothing points at the old host, and lists the forms to replace', function () {
        App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle);

        $result = App\Actions\Web\StaticWebsite\VerifyStaticWebsite::run($this->staticWebsite);

        expect($result['pages'])->toBe(2)
            ->and($result['assets_checked'])->toBe(2)
            ->and($result['forbidden_references'])->toBeEmpty()
            ->and($result['missing_assets'])->toBeEmpty()
            ->and($result['pages_with_forms'])->toBe(['/our-story']);
    });

    it('fails verification on a squarespace reference or a missing asset', function () {
        App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($this->staticWebsite, $this->bundle);
        $this->staticWebsite->webpages()->where('path', '/')->first()->update([
            'html' => '<img src="https://images.squarespace-cdn.com/logo.png"><img src="/_assets/gone.png">',
        ]);

        $result = App\Actions\Web\StaticWebsite\VerifyStaticWebsite::run($this->staticWebsite);

        expect($result['forbidden_references'])->toHaveCount(1)
            ->and($result['forbidden_references'][0]['where'])->toBe('/')
            ->and(collect($result['missing_assets'])->pluck('asset')->all())->toBe(['gone.png']);
    });

    it('refuses a bundle frozen for another domain', function () {
        $other = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'other-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Other',
        ]);

        App\Actions\Web\StaticWebsite\ImportStaticWebsite::run($other, $this->bundle);
    })->throws(RuntimeException::class);
});

describe('serving an info website on its own domain', function () {
    beforeEach(function () {
        list($this->organisation, $this->user) = createShop();

        Illuminate\Support\Facades\Storage::fake(config('media-library.disk_name'));

        $this->staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'served-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Served info website',
        ]);
        $this->staticWebsite->webpages()->createMany([
            ['path' => '/', 'title' => 'Home', 'html' => '<!DOCTYPE html><html><head><title>Home</title><link rel="stylesheet" href="/_assets/site.css"></head><body><h1>Welcome home</h1><a href="/our-story">Our story</a><a href="https://example.org/elsewhere">Elsewhere</a></body></html>'],
            ['path' => '/our-story', 'title' => 'Our story', 'html' => '<!DOCTYPE html><html><head><title>Our story</title></head><body><h1>How it started</h1></body></html>'],
        ]);
        Illuminate\Support\Facades\Storage::disk(config('media-library.disk_name'))->put($this->staticWebsite->assetStoragePath('site.css'), 'body{color:#222}');

        App\Actions\Web\StaticWebsite\LaunchStaticWebsite::run($this->staticWebsite);

        $this->www = 'https://www.'.$this->staticWebsite->domain;
    });

    it('serves the stored page with the runtime that replaces the old host scripts', function () {
        $response = Pest\Laravel\get($this->www.'/our-story/');

        $response->assertOk()
            ->assertHeader('X-AIKU-STATIC-WEBSITE', (string) $this->staticWebsite->id)
            ->assertSee('How it started')
            ->assertSee('/static-websites/static-site.css?v=', false)
            ->assertSee('/static-websites/static-site.js?v=', false);

        expect($response->headers->get('Cache-Control'))->toContain('public')
            ->and($response->headers->has('Set-Cookie'))->toBeFalse();
    });

    it('loads the Elfsight platform script once, only on pages with an Elfsight widget', function () {
        $this->staticWebsite->webpages()->where('path', '/our-story')->update(['html' => '<!DOCTYPE html><html><head><title>Our story</title></head><body><h1>How it started</h1>'
            .'<div class="elfsight-app-38e4796d-6f09-4e6c-9a6f-89ca8c59d9ef" data-elfsight-app-lazy></div><div class="elfsight-app-11111111-2222-3333-4444-555555555555"></div></body></html>']);

        $story = Pest\Laravel\get($this->www.'/our-story')->assertOk()->getContent();
        $home  = Pest\Laravel\get($this->www.'/')->assertOk()->getContent();

        expect(substr_count($story, '<script src="https://elfsightcdn.com/platform.js" async></script>'))->toBe(1)
            ->and($home)->not->toContain('elfsightcdn.com');
    });

    it('sends the bare domain to the www address, keeping the path and query', function () {
        Pest\Laravel\get('https://'.$this->staticWebsite->domain.'/our-story?ref=old')
            ->assertStatus(301)
            ->assertRedirect($this->www.'/our-story?ref=old');
    });

    it('serves frozen assets for a year and nothing outside them', function () {
        $asset = Pest\Laravel\get($this->www.'/_assets/site.css');

        $asset->assertOk()->assertSee('body{color:#222}', false);
        expect($asset->headers->get('Content-Type'))->toStartWith('text/css')
            ->and($asset->headers->get('Cache-Control'))->toContain('immutable');

        Pest\Laravel\get($this->www.'/_assets/missing.png')->assertNotFound();
        Pest\Laravel\get($this->www.'/_assets/..%2F..%2F.env')->assertNotFound();
    });

    it('answers an unknown page with a not found page', function () {
        Pest\Laravel\get($this->www.'/no-such-page')->assertNotFound()->assertSee('Page not found');
    });

    it('builds robots.txt and sitemap.xml from the stored pages', function () {
        Pest\Laravel\get($this->www.'/robots.txt')->assertOk()->assertSee('Sitemap: '.$this->www.'/sitemap.xml', false);

        Pest\Laravel\get($this->www.'/sitemap.xml')->assertOk()
            ->assertSee('<loc>'.$this->www.'/</loc>', false)
            ->assertSee('<loc>'.$this->www.'/our-story</loc>', false);
    });

    it('records whether the live domain shows the pages in Aiku or another website', function () {
        $www = 'https://www.'.$this->staticWebsite->domain.'/';

        Illuminate\Support\Facades\Http::fake([$www => Illuminate\Support\Facades\Http::sequence()
            ->push('<h1>Welcome home</h1>', 200, ['X-AIKU-STATIC-WEBSITE' => '1'])
            ->push('<h1>Old host</h1>', 200, ['Server' => 'Squarespace'])
            ->pushFailedConnection()]);
        App\Actions\Web\StaticWebsite\CheckStaticWebsiteLiveDomain::run($this->staticWebsite);
        expect($this->staticWebsite->live_domain_status)->toBe(App\Enums\Web\StaticWebsite\StaticWebsiteLiveDomainStatusEnum::AIKU)
            ->and($this->staticWebsite->live_domain_checked_at)->not->toBeNull()
            ->and($this->staticWebsite->liveDomainWarning())->toBeNull();

        App\Actions\Web\StaticWebsite\CheckStaticWebsiteLiveDomain::run($this->staticWebsite);
        expect($this->staticWebsite->live_domain_status)->toBe(App\Enums\Web\StaticWebsite\StaticWebsiteLiveDomainStatusEnum::ELSEWHERE)
            ->and($this->staticWebsite->liveDomainWarning())->toContain('still shows a website hosted somewhere else');

        App\Actions\Web\StaticWebsite\CheckStaticWebsiteLiveDomain::run($this->staticWebsite);
        expect($this->staticWebsite->live_domain_status)->toBe(App\Enums\Web\StaticWebsite\StaticWebsiteLiveDomainStatusEnum::UNREACHABLE);

        Pest\Laravel\actingAs($this->user);
        Pest\Laravel\get(route('grp.marketing.info_websites.index'))->assertOk()
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('data.data.0.live_domain_status', fn ($status) => in_array($status, ['aiku', 'elsewhere', 'unreachable', null], true)));
        Pest\Laravel\get(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug]))->assertOk()
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('live_domain_warning', $this->staticWebsite->liveDomainWarning()));
    });

    it('leaves the domain to the rest of Aiku while the info website is not live', function () {
        $this->staticWebsite->update(['state' => App\Enums\Web\StaticWebsite\StaticWebsiteStateEnum::IN_PROCESS]);

        $response = Pest\Laravel\get($this->www.'/our-story');

        expect($response->headers->has('X-AIKU-STATIC-WEBSITE'))->toBeFalse()
            ->and($response->getContent())->not->toContain('How it started');
    });

    it('previews a stored page inside Aiku, sandboxed, with its links and assets kept in the preview', function () {
        Pest\Laravel\actingAs($this->user);

        $response = Pest\Laravel\get(route('grp.marketing.info_websites.preview', [$this->staticWebsite->slug]));

        $previewRoot = route('grp.marketing.info_websites.preview', [$this->staticWebsite->slug]);
        $assetUrl    = route('static_website_preview_asset', [$this->staticWebsite->slug, 'site.css']);

        $response->assertOk()
            ->assertSee('Welcome home')
            ->assertSee('href="'.$assetUrl.'"', false)
            ->assertSee('href="'.$previewRoot.'/our-story"', false)
            ->assertSee('href="https://example.org/elsewhere"', false)
            ->assertSee('/static-websites/static-site.js?v=', false);

        expect($response->headers->get('Content-Security-Policy'))->toStartWith('sandbox')
            ->and($response->headers->get('Content-Security-Policy'))->not->toContain('allow-same-origin')
            ->and($response->getContent())->not->toContain('"/_assets/');
    });

    it('keeps the preview behind the Aiku login', function () {
        Pest\Laravel\get(route('grp.marketing.info_websites.preview', [$this->staticWebsite->slug]))->assertRedirect();
    });

    it('serves the preview assets publicly so the sandboxed page can load its fonts', function () {
        $response = Pest\Laravel\get(route('static_website_preview_asset', [$this->staticWebsite->slug, 'site.css']));

        $response->assertOk()->assertSee('body{color:#222}', false);
        expect($response->headers->get('Access-Control-Allow-Origin'))->toBe('*');
    });

    it('refuses to launch while a page still points at the old host', function () {
        $this->staticWebsite->update(['state' => App\Enums\Web\StaticWebsite\StaticWebsiteStateEnum::IN_PROCESS]);
        $this->staticWebsite->webpages()->where('path', '/')->update(['html' => '<img src="https://images.squarespace-cdn.com/logo.png">']);

        App\Actions\Web\StaticWebsite\LaunchStaticWebsite::run($this->staticWebsite);
    })->throws(RuntimeException::class);
});

describe('sharing the header and footer of an info website', function () {
    beforeEach(function () {
        list($this->organisation) = createShop();

        Illuminate\Support\Facades\Storage::fake(config('media-library.disk_name'));

        $this->staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'shared-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Shared parts',
        ]);
        $this->staticWebsite->update(['crawled_at' => now()->subDay()]);

        $page = fn (string $path, string $menu, string $headerTheme, string $body) => '<!DOCTYPE html><html><head><title>'.$path.'</title></head><body>'
            .'<header id="header" class="'.$headerTheme.' header">'
            .'<a href="'.$path.'#page" class="header-skip-link">Skip</a>'
            .'<div class="header-nav-item'.($path === '/about' ? ' header-nav-item--active' : '').'"><a href="/about"'.($path === '/about' ? ' aria-current="page"' : '').' class="preFade" style="transition-delay: 0.'.strlen($path).'s;">'.$menu.'</a></div>'
            .'</header><main>'.$body.'</main>'
            .'<footer class="sections" id="footer-sections"><p>Shared footer</p></footer></body></html>';

        $this->staticWebsite->webpages()->createMany([
            ['path' => '/', 'html' => $page('/', 'About us', 'black', 'Home body')],
            ['path' => '/about', 'html' => $page('/about', 'About us', 'white', 'About body')],
            ['path' => '/odd', 'html' => $page('/odd', 'A different menu', 'white', 'Odd body')],
        ]);
    });

    it('stores the header and footer once and leaves a marker in every page that shares them', function () {
        $summary = App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite);

        $header = $this->staticWebsite->components()->where('code', 'header')->first();
        $about  = $this->staticWebsite->webpages()->where('path', '/about')->value('html');

        expect($summary['header']['pages_linked'])->toBe(2)
            ->and($summary['header']['pages_left_inline'])->toBe(['/odd'])
            ->and($summary['footer']['pages_linked'])->toBe(3)
            ->and($header->html)->toContain('About us')
            ->and($header->html)->not->toContain('header-nav-item--active')
            ->and($header->html)->not->toContain('aria-current')
            ->and($header->html)->toContain('href="#page"')
            ->and($about)->toContain('<header id="header" class="white header"><!--aiku:component:header--></header>')
            ->and($about)->toContain('About body')
            ->and($this->staticWebsite->webpages()->where('path', '/odd')->value('html'))->toContain('A different menu');
    });

    it('puts the shared parts back when a page is served, so one edit reaches every page', function () {
        App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite);
        App\Actions\Web\StaticWebsite\LaunchStaticWebsite::run($this->staticWebsite);

        $this->staticWebsite->components()->where('code', 'header')->first()->update(['html' => '<div class="header-nav-item"><a href="/about">Our story</a></div>']);

        foreach (['/', '/about'] as $path) {
            Pest\Laravel\get('https://www.'.$this->staticWebsite->domain.$path)
                ->assertOk()
                ->assertSee('Our story')
                ->assertSee('Shared footer')
                ->assertDontSee('aiku:component', false);
        }
    });

    it('keeps a component edited in Aiku when the pages are extracted again, unless forced', function () {
        App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite);
        $header = $this->staticWebsite->components()->where('code', 'header')->first();
        $header->update(['html' => '<p>Edited by the UK team</p>']);

        $this->staticWebsite->webpages()->where('path', '/')->update(['html' => '<html><body><header id="header" class="black header"><div class="header-nav-item"><a href="/about">About us</a></div></header></body></html>']);

        $summary = App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite);

        expect($summary['header']['status'])->toBe('kept, edited in Aiku')
            ->and($header->refresh()->html)->toBe('<p>Edited by the UK team</p>')
            ->and($this->staticWebsite->webpages()->where('path', '/')->value('html'))->toContain('<!--aiku:component:header-->');

        $this->staticWebsite->webpages()->where('path', '/')->update(['html' => '<html><body><header id="header" class="black header"><div class="header-nav-item"><a href="/about">About us</a></div></header></body></html>']);
        App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite, force: true);

        expect($header->refresh()->html)->toContain('About us');
    });

    it('does not let an info website go live while a page uses a shared part that is missing', function () {
        App\Actions\Web\StaticWebsite\ExtractStaticWebsiteComponents::run($this->staticWebsite);
        $this->staticWebsite->components()->where('code', 'footer')->delete();

        $result = App\Actions\Web\StaticWebsite\VerifyStaticWebsite::run($this->staticWebsite);

        expect(collect($result['missing_components'])->pluck('component')->unique()->all())->toBe(['footer'])
            ->and(App\Actions\Web\StaticWebsite\VerifyStaticWebsite::isReady($result))->toBeFalse();
    });
});

describe('browsing and restoring an info website', function () {
    beforeEach(function () {
        list($this->organisation, $this->user) = createShop();

        Illuminate\Support\Facades\Config::set('inertia.pages.paths', [resource_path('js/Pages/Grp')]);
        Illuminate\Support\Facades\Storage::fake(config('media-library.disk_name'));

        $this->staticWebsite = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'browse-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Browsed info website',
        ]);
        $this->home = $this->staticWebsite->webpages()->create([
            'path'  => '/',
            'title' => 'Home',
            'html'  => '<!DOCTYPE html><html><body><header id="header" class="header"><!--aiku:component:header--></header><h1>First words</h1></body></html>',
        ]);
        $this->header = $this->staticWebsite->components()->create(['code' => 'header', 'html' => '<nav>Menu</nav>']);
    });

    it('keeps a snapshot of every change, and none for an unchanged save', function () {
        expect($this->home->snapshots()->count())->toBe(1);

        $this->home->snapshotComment = 'Typo fixed';
        $this->home->update(['html' => str_replace('First words', 'Better words', $this->home->html)]);
        $this->home->update(['html' => $this->home->html]);

        $snapshots = $this->home->snapshots()->orderBy('id')->get();

        expect($snapshots)->toHaveCount(2)
            ->and($snapshots[0]->state)->toBe(App\Enums\Helpers\Snapshot\SnapshotStateEnum::HISTORIC)
            ->and($snapshots[1]->state)->toBe(App\Enums\Helpers\Snapshot\SnapshotStateEnum::LIVE)
            ->and($snapshots[1]->comment)->toBe('Typo fixed')
            ->and($snapshots[1]->compiled_layout)->toContain('Better words')
            ->and($snapshots[1]->builder)->toBe(App\Enums\Helpers\Snapshot\SnapshotBuilderEnum::STATIC_HTML);
    });

    it('restores an earlier version and keeps the restore as a snapshot too', function () {
        $first = $this->home->snapshots()->first();
        $this->home->update(['html' => '<p>A mistake</p>']);

        App\Actions\Web\StaticWebsite\RestoreStaticWebsiteSnapshot::make()->action($first);

        $snapshots = $this->home->snapshots()->orderBy('id')->get();

        expect($this->home->refresh()->html)->toContain('First words')
            ->and($snapshots)->toHaveCount(3)
            ->and($snapshots->last()->state)->toBe(App\Enums\Helpers\Snapshot\SnapshotStateEnum::LIVE)
            ->and($snapshots->last()->comment)->toStartWith('Restored the version of');
    });

    it('shows the info website with its webpages, shared parts and snapshots', function () {
        Pest\Laravel\actingAs($this->user);

        foreach (['showcase', 'webpages', 'components', 'snapshots', 'history'] as $tab) {
            Pest\Laravel\get(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug, 'tab' => $tab]))
                ->assertOk()
                ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                    ->component('Org/Marketing/StaticWebsite')
                    ->where('tabs.current', $tab)
                    ->has($tab)
                    ->etc());
        }

        Pest\Laravel\get(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug, 'tab' => 'components']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->where('components.data.0.code', 'header')
                ->where('components.data.0.webpages_count', 1)
                ->etc());
    });

    it('lists the webpages and shows a webpage and a shared part with their snapshots', function () {
        Pest\Laravel\actingAs($this->user);

        Pest\Laravel\get(route('grp.marketing.info_websites.webpages.index', [$this->staticWebsite->slug]))
            ->assertOk()
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->component('Org/Marketing/StaticWebpages')
                ->where('data.data.0.path', '/')
                ->etc());

        Pest\Laravel\get(route('grp.marketing.info_websites.webpages.show', [$this->staticWebsite->slug, $this->home->id]))
            ->assertOk()
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->component('Org/Marketing/StaticWebsitePart')
                ->where('showcase.shared_parts.0.label', 'Shared header')
                ->etc());

        Pest\Laravel\get(route('grp.marketing.info_websites.components.show', [$this->staticWebsite->slug, 'header', 'tab' => 'snapshots']))
            ->assertOk()
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->component('Org/Marketing/StaticWebsitePart')
                ->has('snapshots.data', 1)
                ->where('breadcrumbs', fn ($breadcrumbs) => collect($breadcrumbs)->contains(
                    fn ($breadcrumb) => ($breadcrumb['simple']['route']['parameters'] ?? null) == ['staticWebsite' => $this->staticWebsite->slug, 'tab' => 'components']
                ))
                ->etc());
    });

    it('does not show a webpage under another info website', function () {
        Pest\Laravel\actingAs($this->user);

        $other = App\Actions\Web\StaticWebsite\StoreStaticWebsite::make()->action($this->organisation->group, [
            'domain' => 'other-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(10)).'.test',
            'name'   => 'Other',
        ]);

        Pest\Laravel\get(route('grp.marketing.info_websites.webpages.show', [$other->slug, $this->home->id]))->assertNotFound();
    });

    it('previews an earlier version of a shared part on the homepage, sandboxed', function () {
        Pest\Laravel\actingAs($this->user);

        $original = $this->header->snapshots()->first();
        $this->header->update(['html' => '<nav>New menu</nav>']);

        $response = Pest\Laravel\get(route('grp.marketing.info_websites.snapshots.preview', [$this->staticWebsite->slug, $original->id]));

        $response->assertOk()->assertSee('<nav>Menu</nav>', false)->assertDontSee('New menu')->assertSee('First words');
        expect($response->headers->get('Content-Security-Policy'))->toStartWith('sandbox');
    });

    it('shows the storefront, header and footer shortcuts, the counts on the tabs and the page speed deferred on the overview', function () {
        Pest\Laravel\actingAs($this->user);

        $response = Pest\Laravel\get(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug]));

        $response->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Marketing/StaticWebsite')
            ->where('showcase.url', 'https://www.'.$this->staticWebsite->domain)
            ->where('showcase.route_storefront.name', 'grp.marketing.info_websites.webpages.show')
            ->where('showcase.route_storefront.parameters', [$this->staticWebsite->slug, $this->home->id])
            ->where('showcase.route_header.parameters', [$this->staticWebsite->slug, 'header'])
            ->where('showcase.route_footer', null)
            ->where('showcase.can_edit', true)
            ->where('tabs.navigation.webpages.number', 1)
            ->where('tabs.navigation.components.number', 1)
            ->where('tabs.navigation.snapshots.number', 2)
            ->missing('tabs.navigation.showcase.number')
            ->missing('real_user_speed_history')
            ->etc());

        expect(collect($response->original->getData()['page']['deferredProps'] ?? [])->flatten()->all())->toContain('real_user_speed_history');
    });

    it('bans every page of the info website and its robots and sitemap from each varnish host', function () {
        Pest\Laravel\actingAs($this->user);
        $this->staticWebsite->webpages()->create(['path' => '/our story', 'title' => 'Our story']);

        config()->set('iris.cache.varnish', true);
        config()->set('iris.cache.varnish_hosts', ['http://varnish-a.test', 'http://varnish-b.test']);
        Illuminate\Support\Facades\Http::fake();

        Pest\Laravel\from(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug]))
            ->post(route('grp.models.static_website.break_cache', [$this->staticWebsite->id]))
            ->assertRedirect(route('grp.marketing.info_websites.show', [$this->staticWebsite->slug]));

        $bans = collect(Illuminate\Support\Facades\Http::recorded())->map(fn ($pair) => [
            'host'  => $pair[0]->url(),
            'ban'   => $pair[0]->method(),
            'page'  => $pair[0]->header('x-ban-host')[0].$pair[0]->header('x-ban-url')[0],
        ]);

        $domain = 'www.'.$this->staticWebsite->domain;

        expect($bans->pluck('ban')->unique()->all())->toBe(['BAN'])
            ->and($bans->where('host', 'http://varnish-a.test')->pluck('page')->sort()->values()->all())->toBe([
                "$domain/",
                "$domain/our%20story",
                "$domain/our%20story/",
                "$domain/robots.txt",
                "$domain/sitemap.xml",
            ])
            ->and($bans->where('host', 'http://varnish-b.test'))->toHaveCount(5);
    });

    it('bans the pages a change makes stale from varnish once the change is committed', function () {
        config()->set('iris.cache.varnish', true);
        config()->set('iris.cache.varnish_hosts', ['http://varnish-a.test']);
        Illuminate\Support\Facades\Http::fake();

        $domain   = 'www.'.$this->staticWebsite->domain;
        $recorded = 0;
        $bans     = function () use (&$recorded) {
            $requests = Illuminate\Support\Facades\Http::recorded();
            $banned   = collect($requests)->slice($recorded)->map(fn ($pair) => $pair[0]->header('x-ban-host')[0].$pair[0]->header('x-ban-url')[0])->sort()->values()->all();
            $recorded = count($requests);

            return $banned;
        };

        $this->home->update(['html' => str_replace('First words', 'New words', $this->home->html)]);
        expect($bans())->toBe(["$domain/", "$domain/sitemap.xml"]);

        $this->home->update(['html' => $this->home->html, 'title' => 'Only the title']);
        expect($bans())->toBe([]);

        $story = $this->staticWebsite->webpages()->create(['path' => '/story', 'title' => 'Story', 'html' => '<p>Story</p>']);
        expect($bans())->toBe(["$domain/sitemap.xml", "$domain/story", "$domain/story/"]);

        $story->update(['path' => '/our-story']);
        expect($bans())->toBe(["$domain/our-story", "$domain/our-story/", "$domain/sitemap.xml", "$domain/story", "$domain/story/"]);

        $story->delete();
        expect($bans())->toBe(["$domain/our-story", "$domain/our-story/", "$domain/sitemap.xml"]);

        $this->header->update(['html' => '<nav>New menu</nav>']);
        expect($bans())->toBe(["$domain/", "$domain/robots.txt", "$domain/sitemap.xml"]);

        $this->home->getConnection()->transaction(function () use ($bans) {
            $this->home->update(['html' => '<p>Inside a transaction</p>']);

            expect($bans())->toBe([]);
        });
        expect($bans())->toBe(["$domain/", "$domain/sitemap.xml"]);
    });

    it('drops what varnish kept for the domain before launch, on www and on the bare domain', function () {
        config()->set('iris.cache.varnish', true);
        config()->set('iris.cache.varnish_hosts', ['http://varnish-a.test']);
        Illuminate\Support\Facades\Http::fake();

        App\Actions\Web\StaticWebsite\LaunchStaticWebsite::run($this->staticWebsite);

        $banned = collect(Illuminate\Support\Facades\Http::recorded())
            ->map(fn ($pair) => $pair[0]->header('x-ban-host')[0].$pair[0]->header('x-ban-url')[0]);
        $domain = $this->staticWebsite->domain;

        expect($banned)->toContain("www.$domain/", "www.$domain/robots.txt", "$domain/", "$domain/robots.txt")
            ->and($banned->filter(fn (string $page) => str_starts_with($page, "$domain/"))->count())
            ->toBe($banned->filter(fn (string $page) => str_starts_with($page, "www.$domain/"))->count());
    });

    it('shows a webpage on a showcase with its preview, its search and sharing tags and its page speed deferred', function () {
        Pest\Laravel\actingAs($this->user);

        $this->home->update(['html' => '<!DOCTYPE html><html><head><title>Nomad home</title>'
            .'<meta name="description" content="Travel clothing">'
            .'<meta name="robots" content="noindex">'
            .'<link rel="canonical" href="https://www.example.com/">'
            .'<link rel="alternate" hreflang="de" href="https://www.example.de/">'
            .'<meta property="og:title" content="Nomad on the road">'
            .'<meta property="og:image" content="https://www.example.com/_assets/share.webp">'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization"},{"@type":"WebSite"}]}</script>'
            .'</head><body><h1>First words</h1></body></html>']);

        $response = Pest\Laravel\get(route('grp.marketing.info_websites.webpages.show', [$this->staticWebsite->slug, $this->home->id]));

        $response->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
            ->component('Org/Marketing/StaticWebsitePart')
            ->where('tabs.navigation.showcase.title', 'Showcase')
            ->where('showcase.preview_url', route('grp.marketing.info_websites.preview', [$this->staticWebsite->slug, '']))
            ->where('showcase.domain', 'www.'.$this->staticWebsite->domain)
            ->where('showcase.can_edit', true)
            ->where('showcase.seo.title', 'Nomad home')
            ->where('showcase.seo.page_title', 'Nomad on the road')
            ->where('showcase.seo.description', 'Travel clothing')
            ->where('showcase.seo.canonical_url', 'https://www.example.com/')
            ->where('showcase.seo.robots', 'noindex, follow')
            ->where('showcase.seo.index_page', false)
            ->where('showcase.seo.share_image.url', 'https://www.example.com/_assets/share.webp')
            ->where('showcase.seo.structured_data_types', ['Organization', 'WebSite'])
            ->where('showcase.seo.hreflang', [['hreflang' => 'de', 'href' => 'https://www.example.de/']])
            ->missing('showcase.seo.breadcrumb_label')
            ->missing('real_user_speed')
            ->etc());

        expect(collect($response->original->getData()['page']['deferredProps'] ?? [])->flatten()->all())->toContain('real_user_speed');

        Pest\Laravel\get(route('grp.marketing.info_websites.components.show', [$this->staticWebsite->slug, 'header']))
            ->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page
                ->where('tabs.navigation.showcase.title', 'Overview')
                ->missing('showcase.seo')
                ->etc());
    });

    it('breaks the cache of one info webpage only', function () {
        Pest\Laravel\actingAs($this->user);
        config()->set('iris.cache.varnish', true);
        config()->set('iris.cache.varnish_hosts', ['http://varnish-a.test']);
        Illuminate\Support\Facades\Http::fake();

        Pest\Laravel\post(route('grp.models.static_webpage.break_cache', [$this->home->id]))->assertRedirect();

        $domain = 'www.'.$this->staticWebsite->domain;

        expect(collect(Illuminate\Support\Facades\Http::recorded())->map(fn ($pair) => $pair[0]->header('x-ban-host')[0].$pair[0]->header('x-ban-url')[0])->sort()->values()->all())
            ->toBe(["$domain/", "$domain/sitemap.xml"]);
    });

    it('reads the real user speed of one info webpage from the chrome ux report, and none when google has no visits for it', function () {
        config()->set('app.analytics.google.crux_api_key', 'test-key');
        $this->staticWebsite->update(['domain' => 'crux-page-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)).'.com']);
        $story = $this->staticWebsite->webpages()->create(['path' => '/our-story', 'title' => 'Story', 'html' => '<p>Story</p>']);
        foreach ([$this->home, $story] as $webpage) {
            Illuminate\Support\Facades\Cache::forget(App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::cacheKey($this->staticWebsite, $webpage));
        }

        $storyUrl = 'https://www.'.$this->staticWebsite->domain.'/our-story';
        $record   = [
            'metrics'           => ['largest_contentful_paint' => ['percentilesTimeseries' => ['p75s' => [1700]]]],
            'collectionPeriods' => [['firstDate' => ['year' => 2026, 'month' => 10, 'day' => 25], 'lastDate' => ['year' => 2026, 'month' => 11, 'day' => 21]]],
        ];

        Illuminate\Support\Facades\Http::fake(fn (Illuminate\Http\Client\Request $request) => ($request->data()['url'] ?? null) === $storyUrl
            ? Illuminate\Support\Facades\Http::response(['record' => $record])
            : Illuminate\Support\Facades\Http::response(['error' => ['code' => 404]], 404));

        $storyReport = App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::run($this->staticWebsite, $story);
        $homeReport  = App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::run($this->staticWebsite, $this->home);

        expect($storyReport['scope'])->toBe('page')
            ->and($storyReport['url'])->toBe($storyUrl)
            ->and($storyReport['history']['all'][0]['lcp'])->toBe(1700)
            ->and($homeReport['scope'])->toBeNull()
            ->and($homeReport['url'])->toBe('https://www.'.$this->staticWebsite->domain.'/')
            ->and(collect(Illuminate\Support\Facades\Http::recorded())->every(fn ($pair) => isset($pair[0]->data()['url']) && !isset($pair[0]->data()['origin'])))->toBeTrue();
    });

    it('reads the real user speed of the whole info website domain from the chrome ux report once a day', function () {
        config()->set('app.analytics.google.crux_api_key', 'test-key');
        $this->staticWebsite->update(['domain' => 'crux-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)).'.com']);
        Illuminate\Support\Facades\Cache::forget(App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::cacheKey($this->staticWebsite));

        $origin = 'https://www.'.$this->staticWebsite->domain;
        $record = [
            'metrics'           => [
                'largest_contentful_paint' => ['percentilesTimeseries' => ['p75s' => [2100, 1900]]],
                'cumulative_layout_shift'  => ['percentilesTimeseries' => ['p75s' => [null, '0.04']]],
            ],
            'collectionPeriods' => [
                ['firstDate' => ['year' => 2026, 'month' => 10, 'day' => 18], 'lastDate' => ['year' => 2026, 'month' => 11, 'day' => 14]],
                ['firstDate' => ['year' => 2026, 'month' => 10, 'day' => 25], 'lastDate' => ['year' => 2026, 'month' => 11, 'day' => 21]],
            ],
        ];

        Illuminate\Support\Facades\Http::fake(fn (Illuminate\Http\Client\Request $request) => ($request->data()['formFactor'] ?? null) === 'PHONE'
            ? Illuminate\Support\Facades\Http::response(['error' => ['code' => 404]], 404)
            : Illuminate\Support\Facades\Http::response(['record' => $record]));

        $report = App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::run($this->staticWebsite);

        expect($report['scope'])->toBe('website')
            ->and($report['url'])->toBe($origin)
            ->and(array_keys($report['history']))->toBe(['all', 'desktop'])
            ->and(end($report['history']['desktop']))->toMatchArray(['period_end' => '2026-11-21', 'lcp' => 1900, 'cls' => 0.04, 'inp' => null])
            ->and(collect(Illuminate\Support\Facades\Http::recorded())->map(fn ($pair) => $pair[0]->data()['origin'])->unique()->all())->toBe([$origin]);

        $callsBefore = count(Illuminate\Support\Facades\Http::recorded());

        expect(App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::run($this->staticWebsite))->toBe($report)
            ->and(count(Illuminate\Support\Facades\Http::recorded()))->toBe($callsBefore);

        $this->staticWebsite->update(['domain' => 'local-'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(8)).'.test']);

        expect(App\Actions\Web\StaticWebsite\GetStaticWebsiteCruxReport::run($this->staticWebsite))->toBe(['scope' => null, 'url' => null, 'history' => []]);
    });
});

describe('mailshot ready-made links', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list($this->organisation, $this->user, $this->shop) = createOwnShop('mailshot ready-made links');
        $this->shop->update(['settings' => array_replace_recursive($this->shop->settings ?? [], ['whatsapp' => ['phone_number_id' => '1000000004']])]);
        $this->outbox   = $this->shop->outboxes()->where('type', OutboxCodeEnum::MARKETING)->first();
        $this->website  = createWebsite($this->shop);
        $this->mailshot = StoreMailshot::make()->action($this->outbox, Mailshot::factory()->definition());
        $this->link     = collect(App\Actions\Comms\Mailshot\GetMailshotReadyMadeLinks::run($this->mailshot))->firstWhere('key', 'whatsapp_opt_in');
    });

    it('offers the WhatsApp opt-in link on the website of the mailshot', function () {
        expect($this->link['url'])->toEndWith('/app/dashboard#whatsapp-updates')
            ->and($this->link['url'])->toContain($this->website->domain);
    });

    it('tags a ready-made link with its own campaign and keeps the anchor at the end', function () {
        $html = App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot, '<a href="'.$this->link['url'].'">Choose WhatsApp updates</a>');

        preg_match('/href="([^"]+)"/', $html, $matches);
        $sent = html_entity_decode($matches[1]);
        parse_str((string) parse_url($sent, PHP_URL_QUERY), $query);

        expect($query['utm_campaign'])->toBe('whatsapp_optin')
            ->and($query['utm_source'])->toBe('newsletter')
            ->and($query['utm_medium'])->toBe('email')
            ->and($sent)->toEndWith('#whatsapp-updates');
    });

    it('replaces campaign values typed into a ready-made link instead of adding a second one', function () {
        $typed = str_replace('#', '?utm_source=newsletter&utm_campaign=typed#', $this->link['url']);
        $html  = App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot, '<a href="'.$typed.'">x</a>');

        expect(substr_count($html, 'utm_campaign='))->toBe(1)
            ->and($html)->toContain('utm_campaign=whatsapp_optin');
    });

    it('lets a hand override in link tracking win over the ready-made campaign', function () {
        App\Actions\Comms\Mailshot\UpdateMailshotUrlUtm::make()->action($this->mailshot, ['url' => $this->link['url'], 'utm_campaign' => 'spring']);

        $html = App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot->refresh(), '<a href="'.$this->link['url'].'">x</a>');

        expect($html)->toContain('utm_campaign=spring')
            ->and($html)->not->toContain('whatsapp_optin');
    });

    it('keeps the ready-made campaign when automatic tagging is off, and leaves other links alone', function () {
        $this->mailshot->update(['data' => array_merge($this->mailshot->data ?? [], ['utm' => ['is_enabled' => false]])]);
        $other = 'http://'.$this->website->domain.'/catalogue';

        $html = App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot->refresh(), '<a href="'.$this->link['url'].'">x</a><a href="'.$other.'">y</a>');

        expect($html)->toContain('utm_campaign=whatsapp_optin')
            ->and($html)->toContain('utm_source=newsletter')
            ->and($html)->not->toContain('utm_id=')
            ->and($html)->toContain('href="'.$other.'"');
    });

    it('tags normal links exactly as before when ready-made links are on offer', function () {
        $normal   = 'http://'.$this->website->domain.'/catalogue';
        $dashboard = 'http://'.$this->website->domain.'/app/dashboard';
        $campaign = App\Actions\Comms\Mailshot\GetMailshotUtmSettings::run($this->mailshot)['parameters']['utm_campaign'];

        $html = App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot, '<a href="'.$normal.'">x</a><a href="'.$dashboard.'">y</a><a href="https://example.com/page">z</a>');

        expect(substr_count($html, 'utm_campaign='.$campaign))->toBe(2)
            ->and($html)->not->toContain('whatsapp_optin')
            ->and($html)->toContain('href="https://example.com/page"');

        $this->mailshot->update(['data' => array_merge($this->mailshot->data ?? [], ['utm' => ['is_enabled' => false]])]);
        $untouched = '<a href="'.$normal.'">x</a><a href="https://example.com/page">z</a>';

        expect(App\Actions\Comms\Mailshot\InjectUtmToEmailLinks::run($this->mailshot->refresh(), $untouched))->toBe($untouched);
    });

    it('shows normal links in link tracking without a ready-made mark', function () {
        $normal = 'http://'.$this->website->domain.'/catalogue';
        $this->mailshot->email->unpublishedSnapshot->update(['layout' => ['rows' => [['button' => ['href' => $normal, 'label' => 'Shop']]]]]);

        $link = collect(App\Actions\Comms\Mailshot\GetMailshotUrls::make()->handle($this->mailshot->refresh())['links'])->firstWhere('url', $normal);

        expect($link['ready_made'])->toBeNull()
            ->and($link['is_internal'])->toBeTrue()
            ->and($link['utm'])->toBe([]);
    });

    it('marks the ready-made link in link tracking', function () {
        $this->mailshot->email->unpublishedSnapshot->update(['layout' => ['rows' => [['button' => ['href' => $this->link['url'], 'label' => 'Choose WhatsApp updates']]]]]);

        $link = collect(App\Actions\Comms\Mailshot\GetMailshotUrls::make()->handle($this->mailshot->refresh())['links'])->firstWhere('url', $this->link['url']);

        expect($link['ready_made']['key'])->toBe('whatsapp_opt_in')
            ->and($link['ready_made']['utm'])->toBe(['utm_campaign' => 'whatsapp_optin'])
            ->and($link['is_internal'])->toBeTrue();
    });
});

function createGoogleAdsOrder(Shop $shop, string $customerKey, \App\Models\Catalogue\Product $product, int $quantity, ?string $clickId, string $state = 'dispatched'): int
{
    $order = \App\Actions\Ordering\Order\StoreOrder::make()->action(createOwnCustomer($shop, $customerKey), [
        'date'             => now()->toDateString(),
        'delivery_address' => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
        'billing_address'  => new \App\Models\Helpers\Address(\App\Models\Helpers\Address::factory()->definition()),
    ]);

    \App\Actions\Ordering\Transaction\StoreTransaction::make()->action(
        $order,
        $product->historicAsset,
        array_merge(\App\Models\Ordering\Transaction::factory()->definition(), ['quantity_ordered' => $quantity])
    );

    DB::table('orders')->where('id', $order->id)->update([
        'state'                    => $state,
        'submitted_at'             => now()->subDays(2),
        'google_ads_click_id'      => $clickId,
        'google_ads_click_id_type' => $clickId ? 'gclid' : null,
        'google_ads_clicked_at'    => $clickId ? now()->subDays(3) : null,
    ]);

    return $order->id;
}

function recordGoogleAdsClick(Shop $shop, string $clickId, string $campaignRef): void
{
    DB::table('traffic_source_clicks')->insert([
        'shop_id'       => $shop->id,
        'type'          => 'google-ads',
        'campaign_ref'  => $campaignRef,
        'click_id'      => $clickId,
        'click_id_type' => 'gclid',
        'is_bot'        => false,
        'is_repeat'     => false,
        'created_at'    => now()->subDays(3),
    ]);
}

/**
 * What the margin box of the order shows, with every unit costed at the last purchase price.
 */
function googleAdsOrderProfit(int $orderId, float $unitCost): float
{
    $lines = DB::table('transactions')
        ->where('order_id', $orderId)
        ->where('model_type', 'Product')
        ->whereNull('deleted_at')
        ->get();

    $net    = (float) $lines->sum('net_amount');
    $orgNet = (float) $lines->sum('org_net_amount');
    $cost   = $unitCost * (float) $lines->sum('quantity_ordered');

    return round($net * ($orgNet - $cost) / $orgNet, 2);
}

describe('google ads profit', function () {
    beforeEach(function () {
        resetMarketingFixtures();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('google ads profit');

        DB::table('orders')->where('shop_id', $this->shop->id)->whereNotNull('google_ads_click_id')->update(['google_ads_click_id' => null]);
        DB::table('traffic_source_clicks')->where('shop_id', $this->shop->id)->where('type', 'google-ads')->delete();

        list(, $this->product) = createProduct($this->shop);

        $orgStock = OrgStock::where('organisation_id', $this->shop->organisation_id)->orderBy('id')->firstOrFail();
        DB::table('product_has_org_stocks')->where('product_id', $this->product->id)->delete();
        DB::table('product_has_org_stocks')->insert([
            'product_id'   => $this->product->id,
            'org_stock_id' => $orgStock->id,
            'quantity'     => 1,
            'dividend'     => 1,
            'divisor'      => 1,
        ]);
        DB::table('org_stocks')->where('id', $orgStock->id)->update(['lpp_per_sku' => 4]);

        $this->trafficSource = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $this->spring = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Spring Sale',
            'type'              => 'google-ads',
            'data'              => ['status' => 'ENABLED', 'currency' => $this->shop->currency->code],
        ]);
        $this->brand = TrafficSourceCampaign::create([
            'traffic_source_id' => $this->trafficSource->id,
            'reference'         => 'ref-'.uniqid(),
            'name'              => 'Brand',
            'type'              => 'google-ads',
            'data'              => ['status' => 'ENABLED', 'currency' => $this->shop->currency->code],
        ]);

        StoreTrafficSourceCost::run($this->trafficSource, [
            'date'                       => now()->subDays(1)->toDateString(),
            'source_amount'              => 50.00,
            'source_currency_id'         => $this->shop->currency_id,
            'traffic_source_campaign_id' => $this->spring->id,
        ]);

        $clicks = [];
        foreach (['spring_a', 'spring_b', 'brand', 'unmatched', 'cancelled'] as $name) {
            $clicks[$name] = 'gclid-'.$name.'-'.uniqid();
        }
        recordGoogleAdsClick($this->shop, $clicks['spring_a'], $this->spring->reference);
        recordGoogleAdsClick($this->shop, $clicks['spring_b'], $this->spring->reference);
        recordGoogleAdsClick($this->shop, $clicks['brand'], $this->brand->reference);
        recordGoogleAdsClick($this->shop, $clicks['unmatched'], 'not-a-campaign-'.uniqid());
        recordGoogleAdsClick($this->shop, $clicks['cancelled'], $this->spring->reference);

        $this->springOrderA = createGoogleAdsOrder($this->shop, 'google ads profit a', $this->product, 2, $clicks['spring_a']);
        $this->springOrderB = createGoogleAdsOrder($this->shop, 'google ads profit b', $this->product, 1, $clicks['spring_b']);
        $this->brandOrder   = createGoogleAdsOrder($this->shop, 'google ads profit brand', $this->product, 1, $clicks['brand']);
        $this->unmatched    = createGoogleAdsOrder($this->shop, 'google ads profit unmatched', $this->product, 1, $clicks['unmatched']);
        createGoogleAdsOrder($this->shop, 'google ads profit cancelled', $this->product, 3, $clicks['cancelled'], 'cancelled');
        createGoogleAdsOrder($this->shop, 'google ads profit no click', $this->product, 1, null);

        $this->springProfit = googleAdsOrderProfit($this->springOrderA, 4) + googleAdsOrderProfit($this->springOrderB, 4);
        $this->brandProfit  = googleAdsOrderProfit($this->brandOrder, 4);

        fakeCurrentRoute();
    });

    it('sets the profit of the orders a campaign won the last click of against what it cost', function () {
        $index               = IndexGoogleAdsCampaigns::make();
        $index->canSeeProfit = true;

        $row = $index->handle($this->shop)->firstWhere('id', $this->spring->id);

        expect((int) $row->ad_orders)->toBe(2)
            ->and((float) $row->profit)->toEqualWithDelta($this->springProfit, 0.01)
            ->and((float) $row->profit_after_spend)->toEqualWithDelta($this->springProfit - 50, 0.01)
            ->and((float) $row->poas)->toEqualWithDelta(round($this->springProfit / 50, 2), 0.001);
    });

    it('leaves profit out of the campaigns listing for staff who may not see margins', function () {
        $row = IndexGoogleAdsCampaigns::make()->handle($this->shop)->firstWhere('id', $this->spring->id);

        expect(array_key_exists('profit', $row->getAttributes()))->toBeFalse();
    });

    it('sets what one campaign earned against what it cost', function () {
        $summary = IndexGoogleAdsCampaigns::make()->googleAdsProfitSummary($this->shop, campaignId: $this->spring->id);

        expect($summary['spend'])->toBe(50.0)
            ->and($summary['orders'])->toBe(2)
            ->and($summary['orders_without_profit'])->toBe(0)
            ->and($summary['profit'])->toEqualWithDelta($this->springProfit, 0.01)
            ->and($summary['profit_after_spend'])->toEqualWithDelta($this->springProfit - 50, 0.01)
            ->and($summary['poas'])->toEqualWithDelta(round($this->springProfit / 50, 2), 0.001);
    });

    it('gives a campaign with no spend in the period no POAS', function () {
        $summary = IndexGoogleAdsCampaigns::make()->googleAdsProfitSummary($this->shop, campaignId: $this->brand->id);

        expect($summary['spend'])->toBe(0.0)
            ->and($summary['orders'])->toBe(1)
            ->and($summary['profit'])->toEqualWithDelta($this->brandProfit, 0.01)
            ->and($summary['poas'])->toBeNull();
    });

    it('counts every order after an ad click in the shop total, matched to a campaign or not, and none without one', function () {
        $summary = IndexGoogleAdsCampaigns::make()->googleAdsProfitSummary($this->shop);

        expect($summary['orders'])->toBe(4)
            ->and($summary['profit'])->toEqualWithDelta($this->springProfit + $this->brandProfit + googleAdsOrderProfit($this->unmatched, 4), 0.01);
    });

    it('leaves an order it could not cost out of the profit but still counts it', function () {
        DB::table('org_stocks')
            ->whereIn('id', DB::table('product_has_org_stocks')->where('product_id', $this->product->id)->pluck('org_stock_id'))
            ->update(['lpp_per_sku' => 0, 'sku_value' => 0]);

        $summary = IndexGoogleAdsCampaigns::make()->googleAdsProfitSummary($this->shop, campaignId: $this->spring->id);

        expect($summary['orders'])->toBe(2)
            ->and($summary['orders_without_profit'])->toBe(2)
            ->and($summary['profit'])->toBeNull()
            ->and($summary['poas'])->toBeNull();
    });

    it('lists the orders of a campaign with the profit their margin box shows', function () {
        $index  = IndexGoogleAdsOrders::make();
        $orders = $index->handle($this->shop, $this->spring);

        $orderA = $orders->firstWhere('id', $this->springOrderA);

        expect($orders->total())->toBe(2)
            ->and($index->totals['orders'])->toBe(2)
            ->and($index->totals['profit'])->toEqualWithDelta($this->springProfit, 0.01)
            ->and($orderA->campaign)->toBe('Spring Sale')
            ->and((float) $orderA->profit)->toEqualWithDelta(googleAdsOrderProfit($this->springOrderA, 4), 0.01)
            ->and((bool) $orderA->is_estimated)->toBeTrue();
    });

    it('keeps an order on its campaign once the click log has dropped its click', function () {
        $clicks = DB::table('traffic_source_clicks')->where('shop_id', $this->shop->id)->where('type', 'google-ads');
        (clone $clicks)->update(['created_at' => now()->subDays(91)]);

        App\Actions\CRM\TrafficSource\PruneTrafficSourceClicks::run();

        $orders = IndexGoogleAdsCampaigns::make()->googleAdsOrders($this->shop)->pluck('traffic_source_campaign_id', 'order_id');

        expect((clone $clicks)->count())->toBe(0)
            ->and($orders[$this->springOrderA])->toBe($this->spring->id)
            ->and($orders[$this->springOrderB])->toBe($this->spring->id)
            ->and($orders[$this->brandOrder])->toBe($this->brand->id)
            ->and($orders[$this->unmatched])->toBeNull()
            ->and($orders)->toHaveCount(4);
    });

    it('keeps the campaign Google reported when a later visit through the same link only has the one in its URL', function () {
        $clickId = DB::table('orders')->where('id', $this->springOrderA)->value('google_ads_click_id');
        DB::table('traffic_source_clicks')->where('click_id', $clickId)->update([
            'google_campaign_ref' => $this->brand->reference,
            'created_at'          => now()->subDays(91),
        ]);
        recordGoogleAdsClick($this->shop, $clickId, $this->spring->reference);

        $campaigns = fn () => IndexGoogleAdsCampaigns::make()->googleAdsOrders($this->shop)->where('order_id', $this->springOrderA)->pluck('traffic_source_campaign_id')->all();

        App\Actions\CRM\TrafficSource\PruneTrafficSourceClicks::run();
        expect($campaigns())->toBe([$this->brand->id]);

        App\Actions\CRM\TrafficSource\PruneTrafficSourceClicks::run();
        expect($campaigns())->toBe([$this->brand->id])
            ->and(DB::table('traffic_source_clicks')->where('click_id', $clickId)->count())->toBe(1);
    });
});

describe('merging Google Ads ghost campaigns', function () {
    beforeEach(function () {
        resetMarketingFixtures();
        Illuminate\Support\Facades\Queue::fake();

        list(
            $this->organisation,
            $this->user,
            $this->shop
        ) = createOwnShop('ghost campaign merge');

        $this->googleAds = createTrafficSource($this->shop, 'google-ads', 'Google Ads');

        $campaign = fn (string $name, array $data = []) => TrafficSourceCampaign::create([
            'traffic_source_id' => $this->googleAds->id,
            'reference'         => (string) random_int(10000000000, 99999999999),
            'name'              => $name,
            'type'              => 'google-ads',
            'data'              => $data,
        ]);

        $this->pmax   = $campaign('PMax | Best Selling Product', ['status' => 'ENABLED']);
        $this->ghostA = $campaign('ghost a');
        $this->ghostB = $campaign('ghost b');

        $this->attribute = function (string $type, int $id, TrafficSourceCampaign $campaign, float $share, string $first, string $last): void {
            DB::table('model_has_traffic_sources')->insert([
                'model_type'                 => $type,
                'model_id'                   => $id,
                'traffic_source_id'          => $this->googleAds->id,
                'traffic_source_campaign_id' => $campaign->id,
                'share'                      => $share,
                'first_touch_at'             => $first,
                'last_touch_at'              => $last,
                'created_at'                 => now(),
                'updated_at'                 => now(),
            ]);
        };
    });

    it('folds attribution the target already has instead of failing on the unique key', function () {
        ($this->attribute)('Order', 9000001, $this->ghostA, 0.5, '2026-11-10 10:00:00', '2026-11-12 10:00:00');
        ($this->attribute)('Order', 9000001, $this->pmax, 0.5, '2026-11-11 10:00:00', '2026-11-11 10:00:00');
        ($this->attribute)('Order', 9000002, $this->ghostA, 1, '2026-11-15 10:00:00', '2026-11-15 10:00:00');

        $folded = RepairGoogleAdsGhostCampaigns::make()->merge($this->ghostA, $this->pmax);

        $rows = DB::table('model_has_traffic_sources')->where('model_type', 'Order')->orderBy('model_id')->get();

        expect($folded)->toBe(1)
            ->and($rows)->toHaveCount(2)
            ->and($rows->pluck('traffic_source_campaign_id')->unique()->all())->toBe([$this->pmax->id])
            ->and((float) $rows[0]->share)->toBe(1.0)
            ->and(Carbon::parse($rows[0]->first_touch_at)->toDateTimeString())->toBe('2026-11-10 10:00:00')
            ->and(Carbon::parse($rows[0]->last_touch_at)->toDateTimeString())->toBe('2026-11-12 10:00:00')
            ->and($this->ghostA->fresh()->merged_into_id)->toBe($this->pmax->id);
    });

    it('merges a second ghost into a campaign an earlier ghost already filled', function () {
        ($this->attribute)('Order', 9000003, $this->ghostA, 0.5, '2026-11-10 10:00:00', '2026-11-10 10:00:00');
        ($this->attribute)('Order', 9000003, $this->ghostB, 0.5, '2026-11-11 10:00:00', '2026-11-11 10:00:00');

        RepairGoogleAdsGhostCampaigns::make()->merge($this->ghostA, $this->pmax);
        RepairGoogleAdsGhostCampaigns::make()->merge($this->ghostB, $this->pmax);

        $rows = DB::table('model_has_traffic_sources')->where('model_id', 9000003)->get();

        expect($rows)->toHaveCount(1)
            ->and($rows[0]->traffic_source_campaign_id)->toBe($this->pmax->id)
            ->and((float) $rows[0]->share)->toBe(1.0)
            ->and($this->ghostB->fresh()->merged_into_id)->toBe($this->pmax->id);
    });

    it('points ghosts merged into a ghost at the final campaign', function () {
        $this->ghostB->update(['merged_into_id' => $this->ghostA->id]);

        RepairGoogleAdsGhostCampaigns::make()->merge($this->ghostA, $this->pmax);

        expect($this->ghostB->fresh()->merged_into_id)->toBe($this->pmax->id);
    });
});
