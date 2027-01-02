<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 19 Sept 2025 03:58:21 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Console;

use App\Actions\SupplyChain\AgentMonthlyInvoice\IssueAgentsMonthlyInvoices;
use App\Actions\Helpers\Ticket\StoreTicketUpload;
use App\Actions\Ordering\PreOrder\AllocatePreOrderStock;
use App\Actions\Ordering\PreOrder\ProcessPreOrders;
use App\Actions\Accounting\Invoice\RedoDailyInvoiceTimeSeries;
use App\Actions\Accounting\Payment\CheckoutCom\SweepStuckCheckoutComPaymentApiPoints;
use App\Actions\Catalogue\ProductCategory\SaveShopFamilyPageScores;
use App\Actions\Catalogue\Shop\NotifyShopStockArrivals;
use App\Actions\Catalogue\RebuildCatalogueRankings;
use App\Actions\Dispatching\DeliveryNote\SweepStrandedDeliveryNotes;
use App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint;
use App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipments;
use App\Actions\Dispatching\Shipment\ApiCalls\TrackGlsEsShipments;
use App\Actions\Inventory\LocationOrgStock\DisassociateEmptyLocationOrgStocks;
use App\Actions\Inventory\OrgStock\ApplyScheduledOrgStockStateChanges;
use App\Actions\Catalogue\Shop\External\Faire\GetFaireOrdersAllShops;
use App\Actions\Dropshipping\Orderchamp\GetOrderchampOrders;
use App\Actions\Dropshipping\Ankorstore\GetAnkorstoreOrders;
use App\Actions\Catalogue\Shop\External\Faire\GetFaireProductsAllShops;
use App\Actions\Catalogue\Shop\External\Faire\SyncDispatchedFaireOrdersTax;
use App\Actions\Catalogue\Shop\External\Shopify\GetShopifyOrdersAllShops;
use App\Actions\Catalogue\Shop\External\Shopify\GetShopifyProductsAllShops;
use App\Actions\Catalogue\Shop\External\Shopify\RetryShippingShopifyOrders;
use App\Actions\Catalogue\Shop\External\Wix\GetWixOrdersAllShops;
use App\Actions\Catalogue\Shop\External\Wix\GetWixProductsAllShops;
use App\Actions\Comms\Mailshot\RunMailshotScheduled;
use App\Actions\Web\Webpage\RunScheduledWebpagePublishes;
use App\Actions\Comms\WhatsappCampaign\RunWhatsappCampaignScheduled;
use App\Actions\Comms\Mailshot\RunMailshotAbTestVariants;
use App\Actions\Comms\Mailshot\RunMailshotSecondWave;
use App\Actions\Comms\Mailshot\RunMailshotTrackingUpdates;
use App\Actions\Comms\Mailshot\RunNewsletterScheduled;
use App\Actions\Comms\Outbox\AbandonedCart\RunAbandonedCartReminderEmailBulkRuns;
use App\Actions\Comms\Outbox\AbandonedCheckout\RunAbandonedCheckoutEmailBulkRuns;
use App\Actions\Comms\Outbox\BackInStockNotification\RunBackInStockEmailBulkRuns;
use App\Actions\Comms\Outbox\GoldRewardReminder\RunGoldRewardReminderEmailBulkRuns;
use App\Actions\Comms\Outbox\DueToReorder\RunDueToReorderEmailBulkRuns;
use App\Actions\Comms\Outbox\LowStockInBasket\RunBasketLowStockEmailBulkRuns;
use App\Actions\Comms\Outbox\NewCustomerPush\RunNewCustomerPushEmailBulkRuns;
use App\Actions\Comms\Outbox\OutOfStockInOrder\RunOutOfStockInOrderEmailBulkRuns;
use App\Actions\Comms\WhatsappBulkRun\RunWhatsappBulkRuns;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Actions\Ordering\CheckoutAbandonment\RunCheckoutAbandonmentScan;
use App\Actions\Ordering\Order\SweepGoldRewardWindowBaskets;
use App\Actions\Comms\Outbox\BasketOnOffer\RunBasketOnOfferEmailBulkRuns;
use App\Actions\Comms\Outbox\FavouritesOnOffer\RunFavouritesOnOfferEmailBulkRuns;
use App\Actions\Comms\Outbox\PriceChangeNotification\RunPriceChangeNotificationEmailBulkRuns;
use App\Actions\Comms\Outbox\ProspectConversion\RunProspectConvertionEmailBulkRuns;
use App\Actions\Comms\Outbox\PriceChange\RunPriceChangeEmailBulkRunsToSubscribers;
use App\Actions\Comms\Outbox\ReviewReminder\RunReviewReminderEmailBulkRuns;
use App\Actions\CRM\Customer\HydrateCustomersClv;
use App\Actions\CRM\Customer\PruneCustomerWebActivities;
use App\Actions\CRM\Customer\PruneRetinaApiRequests;
use App\Actions\CRM\Prospect\Mailshots\RunProspectMailshotScheduled;
use App\Actions\CRM\Prospect\Mailshots\RunProspectMailshotSecondWave;
use App\Actions\CRM\TrafficSource\PruneTrafficSourceClicks;
use App\Actions\CRM\WebUserPasswordReset\PurgeWebUserPasswordReset;
use App\Actions\DevOps\MonitorAICredit;
use App\Actions\DevOps\MonitorDatabaseReplicas;
use App\Actions\DevOps\MonitorNightowlIngest;
use App\Actions\DevOps\WarmNightOwlTelemetry;
use App\Actions\Comms\Email\RemindChannelOrdersOnHold;
use App\Actions\Comms\Email\RemindUnpaidBankTransferOrders;
use App\Actions\DevOps\MonitorOrdersInLimbo;
use App\Actions\DevOps\MonitorStockLocationIntegrity;
use App\Actions\DevOps\MonitorQueueBacklogs;
use App\Actions\DevOps\MonitorRetinaApiInflow;
use App\Actions\DevOps\WebsiteHealthLog\MonitorWebsitesUptime;
use App\Actions\Web\Website\Cloudflare\FetchFirewallBlockedCountryEvents;
use App\Actions\Web\Website\Cloudflare\MonitorCloudflarePurges;
use App\Actions\Web\Website\Cloudflare\MonitorEdgeRedirects;
use App\Actions\Reviews\AutoPublishReviews;
use App\Actions\Dropshipping\Ebay\Orders\FetchEbayOrders;
use App\Actions\Dropshipping\Wix\Order\FetchWixOrders;
use App\Actions\Dropshipping\Shopify\Product\UpdateShopifyInventory;
use App\Actions\Fulfilment\ConsolidateRecurringBills;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomersHydrateStatus;
use App\Actions\Fulfilment\UpdateCurrentRecurringBillsTemporalAggregates;
use App\Actions\Helpers\AI\WarmAiDashboardHighlights;
use App\Actions\Helpers\Intervals\ResetDailyIntervals;
use App\Actions\Helpers\Intervals\ResetMonthlyIntervals;
use App\Actions\Helpers\Intervals\ResetQuarterlyIntervals;
use App\Actions\Helpers\Intervals\ResetWeeklyIntervals;
use App\Actions\Helpers\Intervals\ResetYearIntervals;
use App\Actions\Helpers\Isdoc\DeleteTempIsdoc;
use App\Actions\HydrateHealthRank;
use App\Actions\Retina\Dropshipping\Portfolio\PurgeDownloadPortfolioCustomerSalesChannel;
use App\Actions\Web\Crawl\PurgeStaleCrawls;
use App\Actions\Web\Website\PruneWebsiteConversionEvents;
use App\Actions\Web\Website\FetchCruxRecords;
use App\Actions\Web\Website\PruneWebsitePageViews;
use App\Actions\Web\WebVital\PruneWebVitalSamples;
use App\Actions\Web\ExternalLink\RecheckExternalLinkStatuses;
use App\Actions\Web\Seo\AskSeoAiPrompts;
use App\Actions\Web\Seo\CollectSerpTasks;
use App\Actions\Web\Seo\FetchBacklinks;
use App\Actions\Web\Seo\FetchCompetitorResearch;
use App\Actions\Web\Seo\FetchCompetitorTraffic;
use App\Actions\Web\Seo\FetchSeoAiMentions;
use App\Actions\Web\Seo\PostSerpTasks;
use App\Actions\Web\Seo\SyncSeoSites;
use App\Actions\Web\Seo\RefreshTrackedKeywordVolumes;
use App\Actions\Web\Seo\RunScheduledSeoAudits;
use App\Actions\Web\Seo\SendSeoWeeklyReports;
use App\Actions\Web\Seo\SuggestSeoContent;
use App\Actions\Web\Website\PruneWebsiteVisitors;
use App\Actions\Web\WebsiteNotFoundPath\PruneWebsiteNotFoundPaths;
use App\Actions\Web\Website\SaveWebsitesSitemap;
use App\Models\Catalogue\Shop;
use App\Models\Comms\WhatsappOutbox;
use App\Traits\LoggableSchedule;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    use LoggableSchedule;

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
        $schedule->command('server-metrics:aggregate')->hourlyAt(5)->onOneServer()->withoutOverlapping();
        $schedule->command('tickets:cancel_stale')->everyFifteenMinutes()->onOneServer();
        $schedule->command('fulfilment:confirm-ai-order-email-returns')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        $schedule->call(fn () => StoreTicketUpload::pruneAbandoned())->name('ticket-uploads:prune')->daily()->onOneServer();
        $schedule->command('staff-tasks:morning-nudge')->hourlyAt(1)->onOneServer()->withoutOverlapping();
        $schedule->command('static_website:check_live_domain')->hourlyAt(35)->onOneServer()->withoutOverlapping(30);
        $schedule->command('staff-calls:close-stale')->everyMinute()->onOneServer()->withoutOverlapping();
        $schedule->command('staff-calls:sweep-recordings')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        $schedule->command('webpages:break_new_in_pages_cache')->dailyAt('03:10')->timezone('Europe/London')->onOneServer()->withoutOverlapping();
        $schedule->command('intrastat-import:redo_time_series --from='.now()->subMonths(6)->toDateString().' --to='.now()->toDateString().' --async')->dailyAt('02:40')->timezone('Europe/Madrid')->onOneServer()->withoutOverlapping();
        $schedule->command('accounting:refresh-payment-methods-dashboard')->everySixHours()->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('accounting:refresh-invoice-countries-dashboard')->everySixHours()->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('sysadmin:refresh-request-shares')->everySixHours()->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('supply-chain:warm-overview')->everyTwoHours()->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('procurement:send-minimum-poke-digests')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        $schedule->command('e-invoices:poll')->everyTenMinutes()->onOneServer()->withoutOverlapping(30)->runInBackground();
        $schedule->command('e-invoices:fetch-received sk')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('customers:verify-dic')->dailyAt('02:30')->timezone('Europe/Bratislava')->onOneServer()->withoutOverlapping(120)->runInBackground();
        $schedule->command('customers:request-company-details --organisation=sk --limit=154')->dailyAt('09:00')->timezone('Europe/Bratislava')
            ->when(fn () => now('Europe/Bratislava')->isSameDay('2026-11-30'))->onOneServer()->withoutOverlapping(120);
        $schedule->command('customers:request-company-details --organisation=sk')->dailyAt('09:00')->timezone('Europe/Bratislava')
            ->when(fn () => now('Europe/Bratislava')->isSameDay('2026-12-02'))->onOneServer()->withoutOverlapping(120);
        foreach (['awd' => 2, 'dssk' => 2, 'dse' => 2] as $shopSlug => $handlingDays) {
            $schedule->command("ebay:handling_days $shopSlug $handlingDays")->dailyAt('09:00')->timezone('Europe/London')
                ->when(fn () => now('Europe/London')->isSameDay('2027-01-15') && (int) data_get(Shop::firstWhere('slug', $shopSlug)?->settings, 'ebay.handling_days') > $handlingDays)
                ->onOneServer()->withoutOverlapping(120);
        }
        $schedule->command('bank-connections:sync')->everyFifteenMinutes()->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('bank-transactions:cod-payouts --commit --days=30')->hourlyAt(20)->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('bank-transactions:checkout-payouts --commit')->hourlyAt(25)->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('checkout:financial-actions')->hourlyAt(35)->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('staff-tasks:remind-due')->hourly()->onOneServer();
        $schedule->command('product-developments:remind')->dailyAt('08:00')->timezone('Europe/London')->onOneServer();
        $schedule->command('product-developments:components')->hourly()->withoutOverlapping()->onOneServer();
        $schedule->command('product-developments:stages')->hourly()->withoutOverlapping()->onOneServer();
        $schedule->command('stock-deliveries:auto-close-booking-in')->dailyAt('06:00')->timezone('Europe/Madrid')->onOneServer()->withoutOverlapping();
        $schedule->command('appointments:close-past')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        $schedule->command('appointments:remind')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
        $schedule->command('appointments:reconcile-google-calendar')->everyTwoHours()->onOneServer()->withoutOverlapping();
        $schedule->command('hr:sync-leave-cover-roles')->hourly()->onOneServer()->withoutOverlapping();
        $schedule->command('currency:warm')->everyFourHours()->onOneServer()->withoutOverlapping(30);
        $schedule->command('currency:fill-today')->dailyAt('23:30')->timezone('UTC')->onOneServer()->withoutOverlapping(30);
        $schedule->command('cloudflare:reload')->daily()->onOneServer();
        $schedule->command('packeta:refresh_pickup_points')->dailyAt('02:40')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('packeta:refresh_pickup_points')->hourlyAt(50)->when(fn () => !Cache::has(FindPacketaPickupPoint::CACHE_KEY))->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('repair:eu-tax-numbers')->dailyAt('02:30')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('customers:count-won-back')->hourlyAt(10)->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('sales-analysis:warm')->dailyAt('01:30')->onOneServer()->withoutOverlapping();
        $schedule->command('accounting:hydrate-cost-of-goods-months')->dailyAt('02:50')->timezone('UTC')->onOneServer()->withoutOverlapping(60);
        $schedule->command('epr:build-flow-lines')->dailyAt('03:15')->timezone('UTC')->onOneServer()->withoutOverlapping();
        $schedule->command('mailbox:fetch')->everyMinute()->onOneServer()->withoutOverlapping();
        $schedule->command('sentry:send-request-sessions')->everyMinute()->onOneServer()->withoutOverlapping();
        $schedule->command('procurement-mailbox:fetch')->everyMinute()->onOneServer()->withoutOverlapping();
        $schedule->command('accounts-payable-mailbox:fetch')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        /* Every five minutes: the run reads a counter per shop channel and writes only the ones that
           moved, so it is cheap, and the alternative is a dashboard whose visit column is an hour
           stale while everything beside it is live. */
        $schedule->command('traffic-source:collect-visits')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        /* Two days rather than one: Meta revises the previous day's spend for a while after the fact,
           and re-sending a day replaces its figure instead of adding to it, so the later, better
           number wins and a missed night repairs itself. */
        $schedule->command('traffic-source:fetch-meta-costs --days=2')->dailyAt('06:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('social-media:fetch-meta --days=28')->dailyAt('06:15')->timezone('UTC')->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('sync:customers-to-google-ads --all')->dailyAt('04:45')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->runInBackground();
        $schedule->command('google-ads:fetch-campaigns')->dailyAt('05:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('google-ads:fetch-click-campaigns --days=3')->dailyAt('05:10')->timezone('UTC')->onOneServer()->withoutOverlapping()->runInBackground();
        $schedule->command('google-ads:repair-ghost-campaigns --days=14')->weeklyOn(1, '05:30')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->runInBackground();
        /* Three days rather than one: an account's own time zone can still be on the previous day at
           05:15 UTC, and Google keeps adjusting a day's cost after it closes. Re-fetching a day
           replaces its figure, and takes precedence over the same day posted by an account's script,
           so a shop on both paths lands on one row carrying the later, better number. */
        $schedule->command('traffic-source:fetch-google-ads-costs --days=3')->dailyAt('05:15')->timezone('UTC')->onOneServer()->withoutOverlapping();
        $schedule->command('traffic-source:check-google-ads-click-capture')->dailyAt('07:00')->timezone('UTC')->onOneServer()->withoutOverlapping();
        $schedule->call(fn () => PruneTrafficSourceClicks::run())
            ->name('prune-traffic-source-clicks')->dailyAt('04:30')->timezone('UTC')->onOneServer();
        $schedule->command('procurement:reprice_partner_purchase_orders')->dailyAt('01:00')->timezone('UTC')->onOneServer()->withoutOverlapping(60);
        $schedule->command('procurement:send_stuck_purchase_orders_summary')->weeklyOn(1, '07:00')->timezone('Europe/London')->onOneServer();
        $schedule->command('supplier-portal:escalate_planning_notes')->dailyAt('07:45')->timezone('Europe/London')->onOneServer()->withoutOverlapping(30);
        $schedule->command('production:remind-overtime')->weeklyOn(1, '09:00')->timezone('Europe/London')->onOneServer();
        $schedule->command('procurement:stamp_purchase_orders_online')->hourlyAt(20)->onOneServer()->withoutOverlapping(30);
        $schedule->command('procurement:send_compliance_documents_reminders')->dailyAt('07:30')->timezone('Europe/London')->onOneServer()->withoutOverlapping(60);
        $schedule->command('search:propose-synonyms')->weeklyOn(1, '03:00')->onOneServer()->runInBackground();
        $schedule->command('customers:product-suggestions')->weeklyOn(1, '02:00')->timezone('UTC')->onOneServer();
        $schedule->command('range-advisor:rebuild-sales')->dailyAt('01:30')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->runInBackground();
        $schedule->command('shopping-assistant:remind-sales-leads')->everyFifteenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping();
        $schedule->command('shopping-assistant:tag-challenges')->dailyAt('00:40')->timezone('UTC')->onOneServer()->withoutOverlapping(60);
        $schedule->command('shopping-assistant:wipe-old')->dailyAt('03:40')->timezone('UTC')->onOneServer()->withoutOverlapping(60);
        $schedule->command('shopping-assistant:weekly-summary')->weeklyOn(1, '07:00')->timezone('Europe/London')->onOneServer();
        $schedule->command('shopping-assistant:unmet-needs')->weeklyOn(1, '07:05')->timezone('Europe/London')->onOneServer();
        $schedule->command('shopping-assistant:tell-waiting-customers')->everyFiveMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping(10);
        $schedule->command('catalogue:embed-search')->dailyAt('02:30')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->runInBackground();
        $schedule->command('nightowl:prune')->dailyAt('04:00')->timezone('UTC')->onOneServer()->withoutOverlapping(180)->runInBackground();
        $schedule->command('nightowl:freeze-cold-partitions')->dailyAt('05:00')->timezone('UTC')->onOneServer()->withoutOverlapping(180)->runInBackground();
        $schedule->command('comms:archive_dispatched_emails')->dailyAt('03:00')->timezone('UTC')->onOneServer()->withoutOverlapping(180)->runInBackground();
        $schedule->command('chat:archive_media')->dailyAt('03:20')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->runInBackground();
        $schedule->command('inventory:archive_stock_histories --dates=5')->dailyAt('03:40')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->runInBackground()
            ->when(fn () => config('archive.stock_history_nightly'));
        $schedule->call(function () {
            foreach (glob(sys_get_temp_dir().'/product_images_*') ?: [] as $leftover) {
                if (filemtime($leftover) < now()->subHours(2)->timestamp) {
                    @unlink($leftover);
                }
            }
        })->name('prune-product-image-zips')->hourly()->onOneServer();
        $schedule->command('mobile-offline:purge')->dailyAt('04:20')->timezone('UTC')->onOneServer()->withoutOverlapping(60);

        if (config('app.master')) {
            $this->logSchedule(
                $schedule->job(SweepGoldRewardWindowBaskets::makeJob())->dailyAt('02:15')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SweepGoldRewardWindowBaskets',
                ),
                name: 'SweepGoldRewardWindowBaskets',
                type: 'job',
                scheduledAt: '02:15'
            );


            $this->logSchedule(
                $schedule->command('offer:update_status_from_dates')->everyFifteenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'OfferUpdateStatusFromDates',
                ),
                name: 'OfferUpdateStatusFromDates',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SweepStuckCheckoutComPaymentApiPoints::makeJob())->everyThirtyMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SweepStuckCheckoutComPaymentApiPoints',
                ),
                name: 'SweepStuckCheckoutComPaymentApiPoints',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SweepStrandedDeliveryNotes::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SweepStrandedDeliveryNotes',
                ),
                name: 'SweepStrandedDeliveryNotes',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(DisassociateEmptyLocationOrgStocks::makeJob())->hourlyAt(50)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'DisassociateEmptyLocationOrgStocks',
                ),
                name: 'DisassociateEmptyLocationOrgStocks',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(TrackGlsEsShipments::makeJob())->hourlyAt(40)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'TrackGlsEsShipments',
                ),
                name: 'TrackGlsEsShipments',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(TrackCttEsShipments::makeJob())->hourlyAt(20)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'TrackCttEsShipments',
                ),
                name: 'TrackCttEsShipments',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(NotifyShopStockArrivals::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'NotifyShopStockArrivals',
                ),
                name: 'NotifyShopStockArrivals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RebuildCatalogueRankings::makeJob())->hourlyAt(25)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RebuildCatalogueRankings',
                ),
                name: 'RebuildCatalogueRankings',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ApplyScheduledOrgStockStateChanges::makeJob())->dailyAt('00:10')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'ApplyScheduledOrgStockStateChanges',
                ),
                name: 'ApplyScheduledOrgStockStateChanges',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('org_stocks:flag_wrong_weight')->dailyAt('03:40')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FlagOrgStocksWithWrongWeight',
                ),
                name: 'FlagOrgStocksWithWrongWeight',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('org_stocks:learn_packed_volume')->dailyAt('03:50')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'LearnOrgStocksPackedVolume',
                ),
                name: 'LearnOrgStocksPackedVolume',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorWebsitesUptime::makeJob())->everyTwoMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorWebsitesUptime',
                ),
                name: 'MonitorWebsitesUptime',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorQueueBacklogs::makeJob(), 'urgent')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorQueueBacklogs',
                ),
                name: 'MonitorQueueBacklogs',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shops:order_alert_sizes')->dailyAt('02:45')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'CalculateShopOrderAlertSizes',
                ),
                name: 'CalculateShopOrderAlertSizes',
                type: 'command',
                scheduledAt: '02:45'
            );

            $this->logSchedule(
                $schedule->job(RemindChannelOrdersOnHold::makeJob())->dailyAt('08:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RemindChannelOrdersOnHold',
                ),
                name: 'RemindChannelOrdersOnHold',
                type: 'job',
                scheduledAt: '08:00'
            );

            $this->logSchedule(
                $schedule->job(RemindUnpaidBankTransferOrders::makeJob())->dailyAt('08:05')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RemindUnpaidBankTransferOrders',
                ),
                name: 'RemindUnpaidBankTransferOrders',
                type: 'job',
                scheduledAt: '08:05'
            );

            $this->logSchedule(
                $schedule->job(ProcessPreOrders::makeJob())->dailyAt('08:15')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'ProcessPreOrders',
                ),
                name: 'ProcessPreOrders',
                type: 'job',
                scheduledAt: '08:15'
            );

            $this->logSchedule(
                $schedule->job(AllocatePreOrderStock::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'AllocatePreOrderStock',
                ),
                name: 'AllocatePreOrderStock',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorOrdersInLimbo::makeJob())->dailyAt('07:30')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorOrdersInLimbo',
                ),
                name: 'MonitorOrdersInLimbo',
                type: 'job',
                scheduledAt: '07:30'
            );

            $this->logSchedule(
                $schedule->job(MonitorStockLocationIntegrity::makeJob())->dailyAt('05:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorStockLocationIntegrity',
                ),
                name: 'MonitorStockLocationIntegrity',
                type: 'job',
                scheduledAt: '05:00'
            );

            $this->logSchedule(
                $schedule->job(MonitorRetinaApiInflow::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorRetinaApiInflow',
                ),
                name: 'MonitorRetinaApiInflow',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorNightowlIngest::makeJob())->everyFifteenMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorNightowlIngest',
                ),
                name: 'MonitorNightowlIngest',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorDatabaseReplicas::makeJob())->everyFiveMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorDatabaseReplicas',
                ),
                name: 'MonitorDatabaseReplicas',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(WarmNightOwlTelemetry::makeJob())->everyMinute()->withoutOverlapping()->onOneServer(),
                name: 'WarmNightOwlTelemetry',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(WarmAiDashboardHighlights::makeJob())->everyFiveMinutes()->withoutOverlapping()->onOneServer(),
                name: 'WarmAiDashboardHighlights',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorCloudflarePurges::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorCloudflarePurges',
                ),
                name: 'MonitorCloudflarePurges',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorEdgeRedirects::makeJob())->hourlyAt(20)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorEdgeRedirects',
                ),
                name: 'MonitorEdgeRedirects',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(MonitorAICredit::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'MonitorAICredit',
                ),
                name: 'MonitorAICredit',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunNewsletterScheduled::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunNewsletterScheduled',
                ),
                name: 'RunNewsletterScheduled',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunMailshotScheduled::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunMailshotScheduled',
                ),
                name: 'RunMailshotScheduled',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunScheduledWebpagePublishes::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunScheduledWebpagePublishes',
                ),
                name: 'RunScheduledWebpagePublishes',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunWhatsappCampaignScheduled::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunWhatsappCampaignScheduled',
                ),
                name: 'RunWhatsappCampaignScheduled',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunMailshotAbTestVariants::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunMailshotAbTestVariants',
                ),
                name: 'RunMailshotAbTestVariants',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunMailshotSecondWave::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunMailshotSecondWave',
                ),
                name: 'RunMailshotSecondWave',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunProspectMailshotScheduled::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunProspectMailshotScheduled',
                ),
                name: 'RunProspectMailshotScheduled',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunProspectMailshotSecondWave::makeJob())->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunProspectMailshotSecondWave',
                ),
                name: 'RunProspectMailshotSecondWave',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->job(RunOutOfStockInOrderEmailBulkRuns::makeJob())->hourly()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunOutOfStockInOrderEmailBulkRuns',
                ),
                name: 'RunOutOfStockInOrderEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunWhatsappBulkRuns::makeJob(OutboxCodeEnum::OOS_IN_ORDER_NOTIFICATION))->hourly()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunWhatsappOutOfStockInOrderBulkRuns',
                ),
                name: 'RunWhatsappOutOfStockInOrderBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('run:current_stock_history')->twiceDailyAt(0, 22, 5)->onOneServer()->withoutOverlapping()->timezone('UTC')->sentryMonitor(
                    monitorSlug: 'RunCurrentStockHistory',
                ),
                name: 'RunCurrentStockHistory',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('stock_values:check --route')->dailyAt('01:30')->onOneServer()->withoutOverlapping(60)->timezone('UTC'),
                name: 'CheckStockValues',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->command('master_assets:hydrate_effective_cost')->dailyAt('02:30')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'MasterAssetHydrateEffectiveCost',
                ),
                name: 'MasterAssetHydrateEffectiveCost',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('warehouse:hydrate_picking_packing_speed')->dailyAt('02:45')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'WarehouseHydratePickingPackingSpeed',
                ),
                name: 'WarehouseHydratePickingPackingSpeed',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:org-stock-out-of-stock-forecast')->dailyAt('01:30')->timezone('UTC')->onOneServer()->withoutOverlapping(360)->sentryMonitor(
                    monitorSlug: 'OrgStockHydrateOutOfStockForecast',
                    maxRuntime: 120,
                ),
                name: 'OrgStockHydrateOutOfStockForecast',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('org_stocks:hydrate_top_customer_share')->dailyAt('02:30')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->sentryMonitor(
                    monitorSlug: 'OrgStockHydrateTopCustomerShare',
                ),
                name: 'OrgStockHydrateTopCustomerShare',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:org-stock-demand-forecast')->dailyAt('01:00')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->sentryMonitor(
                    monitorSlug: 'ForecastOrgStockDemand',
                ),
                name: 'ForecastOrgStockDemand',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:organisation-stock-out-projection')->dailyAt('02:45')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'ProjectOrganisationStockOuts',
                ),
                name: 'ProjectOrganisationStockOuts',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FulfilmentCustomersHydrateStatus::makeJob())->dailyAt('00:00')->onOneServer()->timezone('UTC')->sentryMonitor(
                    monitorSlug: 'FulfilmentCustomersHydrateStatus'
                ),
                name: 'FulfilmentCustomersHydrateStatus',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ResetYearIntervals::makeJob())->yearlyOn(1, 1, '00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ResetYearIntervals'
                ),
                name: 'ResetYearIntervals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ResetMonthlyIntervals::makeJob())->monthlyOn(1, '00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ResetMonthlyIntervals',
                ),
                name: 'ResetMonthlyIntervals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ResetQuarterlyIntervals::makeJob())->quarterlyOn(1, '00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ResetQuarterlyIntervals',
                ),
                name: 'ResetQuarterlyIntervals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ResetWeeklyIntervals::makeJob())->weeklyOn(1, '00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ResetWeeklyIntervals',
                ),
                name: 'ResetWeeklyIntervals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(ResetDailyIntervals::makeJob())->dailyAt('00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ResetDailyIntervals',
                ),
                name: 'ResetDailyIntervals',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(UpdateCurrentRecurringBillsTemporalAggregates::makeJob())->dailyAt('00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateCurrentRecurringBillsTemporalAggregates',
                ),
                name: 'UpdateCurrentRecurringBillsTemporalAggregates',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            foreach (['aw' => '5:05', 'sk' => '5:15', 'es' => '5:25', 'aroma' => '5:35'] as $organisationSlug => $scheduledAt) {
                $this->logSchedule(
                    $schedule->command('org_stock_movement:calculate_running_values '.$organisationSlug.' --days=2')->dailyAt($scheduledAt)->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'CalculateOrgStockMovementRunningValues'.ucfirst($organisationSlug),
                    ),
                    name: 'CalculateOrgStockMovementRunningValues'.ucfirst($organisationSlug),
                    type: 'command',
                    scheduledAt: now()->format('H:i')
                );
            }


            $this->logSchedule(
                $schedule->job(FetchWixOrders::makeJob())->hourlyAt(20)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchWixOrders',
                ),
                name: 'FetchWixOrders',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchEbayOrders::makeJob(true))->everyFifteenMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchEbayOrdersActiveChannels',
                ),
                name: 'FetchEbayOrdersActiveChannels',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchEbayOrders::makeJob())->hourly()->between('6:00', '17:00')->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchEbayOrders',
                    checkInMargin: 15,
                    maxRuntime: 10,
                    schedule: '0 6-16 * * *',
                ),
                name: 'FetchEbayOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchEbayOrders::makeJob())->everyTwoHours(30)->unlessBetween('6:00', '17:00')->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchEbayOrdersAfterHours',
                    checkInMargin: 15,
                    maxRuntime: 10,
                    schedule: '30 0,2,4,18,20,22 * * *',
                ),
                name: 'FetchEbayOrdersAfterHours',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('allegro:fetch-orders')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchAllegroOrders',
                ),
                name: 'FetchAllegroOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('allegro:fetch-cancelled-orders')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchCancelledAllegroOrders',
                ),
                name: 'FetchCancelledAllegroOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('fetch:woo-orders')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchWooOrders',
                    checkInMargin: 15,
                    maxRuntime: 10,
                ),
                name: 'FetchWooOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('woo:ping_active_channel')->everySixHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'PingActiveWooChannel',
                ),
                name: 'PingActiveWooChannel',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('ebay:ping')->daily()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'CheckAllEbayChannels',
                ),
                name: 'CheckAllEbayChannels',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:check')->dailyAt('02:40')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'CheckAllShopifyChannels',
                ),
                name: 'CheckAllShopifyChannels',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('woo:retry-timed-out-uploads --dispatch --days=3 --max-attempts=3')->dailyAt('01:15')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RetryTimedOutWooUploads',
                ),
                name: 'RetryTimedOutWooUploads',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('woo:update-inventory')->everyThreeHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateWooStockInventories',
                    checkInMargin: 15,
                    maxRuntime: 10,
                ),
                name: 'UpdateWooStockInventories',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('dropshipping:tiktok:product:inventory:update')->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateTiktokInventory',
                ),
                name: 'UpdateTiktokInventory',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('products:hydrate-stock-from-other-warehouses')->dailyAt('02:15')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateProductsStockFromOtherWarehouses',
                ),
                name: 'HydrateProductsStockFromOtherWarehouses',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('cross-dispatch:cost-charges')->dailyAt('03:10')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'CostCrossDispatchCharges',
                ),
                name: 'CostCrossDispatchCharges',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('cross-dispatch:issue-invoices')->dailyAt('04:10')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'IssueCrossDispatchInvoices',
                ),
                name: 'IssueCrossDispatchInvoices',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('tiktok:sync-fulfilment-orders')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SyncTiktokFulfilmentOrderStatus',
                ),
                name: 'SyncTiktokFulfilmentOrderStatus',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:sync-fulfilment-orders')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SyncShopifyFulfilmentOrders',
                ),
                name: 'SyncShopifyFulfilmentOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('ebay:update-inventory')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateInventoryInEbayPortfolio',
                    checkInMargin: 15,
                    maxRuntime: 90,
                ),
                name: 'UpdateInventoryInEbayPortfolio',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('allegro:update-inventory')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateInventoryInAllegroPortfolio',
                ),
                name: 'UpdateInventoryInAllegroPortfolio',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('wix:update-inventory')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateInventoryInWixPortfolio',
                ),
                name: 'UpdateInventoryInWixPortfolio',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:refresh-offline-tokens')->daily()->withoutOverlapping()->onOneServer()->sentryMonitor(),
                name: 'UpdateShopifyAccessTokens',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:sweep-missed-orders')->hourlyAt(10)->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SweepShopifyMissedOrders',
                ),
                name: 'SweepShopifyMissedOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:sweep-cancellation-requests')->everyThirtyMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SweepShopifyCancellationRequests',
                ),
                name: 'SweepShopifyCancellationRequests',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shopify:sync-delivery-profile')->dailyAt('03:30')->withoutOverlapping()->onOneServer()->sentryMonitor(),
                name: 'SyncShopifyDeliveryProfiles',
                type: 'job',
                scheduledAt: '03:30'
            );

            $this->logSchedule(
                $schedule->command('shopify:sync-delivery-profile --changed')->everyTenMinutes()->withoutOverlapping()->onOneServer()->sentryMonitor(),
                name: 'SyncChangedShopifyDeliveryProfiles',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(UpdateShopifyInventory::makeJob())->everySixHours()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateShopifyInventory',
                ),
                name: 'UpdateShopifyInventory',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('shop-external:check-all-shop-connections')->everyTwoHours()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'CheckExternalShopConnection',
                ),
                name: 'CheckExternalShopConnection',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('platform-logs:delete')->daily()->onOneServer()->sentryMonitor(
                    monitorSlug: 'PlatformDeletePortfolioLogs',
                ),
                name: 'PlatformDeletePortfolioLogs',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('delete:debug-webhook 10')->daily()->onOneServer()->sentryMonitor(
                    monitorSlug: 'DeleteDebugWebhookPeriodically',
                ),
                name: 'DeleteDebugWebhookPeriodically',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->job(ConsolidateRecurringBills::makeJob())->dailyAt('17:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'ConsolidateRecurringBills',
                ),
                name: 'ConsolidateRecurringBills',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunGoldRewardReminderEmailBulkRuns::makeJob())->dailyAt('15:00')->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunGoldRewardReminderEmailBulkRuns',
                ),
                name: 'RunGoldRewardReminderEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunDueToReorderEmailBulkRuns::makeJob())->dailyAt('15:30')->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunDueToReorderEmailBulkRuns',
                ),
                name: 'RunDueToReorderEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunBackInStockEmailBulkRuns::makeJob())->dailyAt('15:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'BackToStockHydrateEmailBulkRuns',
                ),
                name: 'BackToStockHydrateEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunWhatsappBulkRuns::makeJob(OutboxCodeEnum::OOS_NOTIFICATION))->dailyAt('15:05')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunWhatsappBackInStockBulkRuns',
                ),
                name: 'RunWhatsappBackInStockBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunWhatsappBulkRuns::makeJob(OutboxCodeEnum::REVIEW_REMINDER))->dailyAt('15:10')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunWhatsappReviewReminderBulkRuns',
                ),
                name: 'RunWhatsappReviewReminderBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunWhatsappBulkRuns::makeJob(WhatsappOutbox::GOLD_REWARD_REMINDER_CODE))->dailyAt('15:10')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunWhatsappGoldRewardReminder1BulkRuns',
                ),
                name: 'RunWhatsappGoldRewardReminder1BulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetFaireOrdersAllShops::makeJob())->everyFifteenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetFaireOrdersAllShops',
                ),
                name: 'GetFaireOrdersAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetOrderchampOrders::makeJob())->everyFifteenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetOrderchampOrders',
                ),
                name: 'GetOrderchampOrders',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetAnkorstoreOrders::makeJob())->everyFifteenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetAnkorstoreOrders',
                ),
                name: 'GetAnkorstoreOrders',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetFaireProductsAllShops::makeJob())->twiceDailyAt(12, 17)->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetFaireProductsAllShops',
                ),
                name: 'GetFaireProductsAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SyncDispatchedFaireOrdersTax::makeJob())->dailyAt('03:40')->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'SyncDispatchedFaireOrdersTax',
                ),
                name: 'SyncDispatchedFaireOrdersTax',
                type: 'job',
                scheduledAt: '03:40'
            );

            $this->logSchedule(
                $schedule->job(GetWixOrdersAllShops::makeJob())->everyFifteenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetWixOrdersAllShops',
                ),
                name: 'GetWixOrdersAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetWixProductsAllShops::makeJob())->twiceDailyAt(12, 17)->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetWixProductsAllShops',
                ),
                name: 'GetWixProductsAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetShopifyOrdersAllShops::makeJob())->everyTenMinutes()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetShopifyOrdersAllShops',
                ),
                name: 'GetShopifyOrdersAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(GetShopifyProductsAllShops::makeJob())->twiceDailyAt(12, 17)->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'GetShopifyProductsAllShops',
                ),
                name: 'GetShopifyProductsAllShops',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('external_shop:shopify_inventory')->hourlyAt(25)->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'UpdateShopifyExternalShopInventory',
                ),
                name: 'UpdateShopifyExternalShopInventory',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RetryShippingShopifyOrders::makeJob())->hourlyAt(40)->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'RetryShippingShopifyOrders',
                ),
                name: 'RetryShippingShopifyOrders',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->job(RunPriceChangeNotificationEmailBulkRuns::makeJob())->dailyAt('15:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunPriceChangeNotificationEmailBulkRuns',
                ),
                name: 'RunPriceChangeNotificationEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunBasketOnOfferEmailBulkRuns::makeJob())->dailyAt('10:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunBasketOnOfferEmailBulkRuns',
                ),
                name: 'RunBasketOnOfferEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunFavouritesOnOfferEmailBulkRuns::makeJob())->dailyAt('09:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunFavouritesOnOfferEmailBulkRuns',
                ),
                name: 'RunFavouritesOnOfferEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunPriceChangeEmailBulkRunsToSubscribers::makeJob())->everyTenMinutes()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunPriceChangeEmailBulkRunsToSubscribers',
                ),
                name: 'RunPriceChangeEmailBulkRunsToSubscribers',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunBasketLowStockEmailBulkRuns::makeJob())->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunBasketLowStockEmailBulkRuns',
                ),
                name: 'RunBasketLowStockEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunNewCustomerPushEmailBulkRuns::makeJob())->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunNewCustomerPushEmailBulkRuns',
                ),
                name: 'RunNewCustomerPushEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunAbandonedCartReminderEmailBulkRuns::makeJob())->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunAbandonedCartReminderEmailBulkRuns',
                ),
                name: 'RunAbandonedCartReminderEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunCheckoutAbandonmentScan::makeJob())->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunCheckoutAbandonmentScan',
                ),
                name: 'RunCheckoutAbandonmentScan',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunAbandonedCheckoutEmailBulkRuns::makeJob())->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunAbandonedCheckoutEmailBulkRuns',
                ),
                name: 'RunAbandonedCheckoutEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunReviewReminderEmailBulkRuns::makeJob())->dailyAt('15:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunReviewReminderEmailBulkRuns',
                ),
                name: 'RunReviewReminderEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunProspectConvertionEmailBulkRuns::makeJob())->dailyAt('15:00')->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'RunProspectConvertionEmailBulkRuns',
                ),
                name: 'RunProspectConvertionEmailBulkRuns',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->job(PurgeDownloadPortfolioCustomerSalesChannel::makeJob())->everyMinute()->withoutOverlapping()->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PurgeDownloadPortfolioCustomerSalesChannel',
                ),
                name: 'PurgeDownloadPortfolioCustomerSalesChannel',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('dispatched-email:clean-provider-dispatch-id')->dailyAt('3:30')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'CleanProviderDispatchID',
                ),
                name: 'CleanProviderDispatchID',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );
        }

        if (config('app.slave')) {
            $this->logSchedule(
                $schedule->job(RunMailshotTrackingUpdates::makeJob())->hourly()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RunMailshotTrackingUpdates',
                ),
                name: 'RunMailshotTrackingUpdates',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PurgeStaleCrawls::makeJob())->everyTenMinutes()->timezone('UTC')->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'PurgeStaleCrawls',
                ),
                name: 'PurgeStaleCrawls',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('data_feeds:save')->hourly()->timezone('UTC')->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'SaveDataFeeds',
                ),
                name: 'SaveDataFeeds',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneWebsiteVisitors::makeJob())->dailyAt('03:45')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneWebsiteVisitors',
                ),
                name: 'PruneWebsiteVisitors',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SaveWebsitesSitemap::makeJob())->dailyAt('19:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'SaveWebsitesSitemap',
                ),
                name: 'SaveWebsitesSitemap',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PurgeWebUserPasswordReset::makeJob())->dailyAt('03:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PurgeWebUserPasswordReset',
                ),
                name: 'PurgeWebUserPasswordReset',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(DeleteTempIsdoc::makeJob())->dailyAt('00:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'DeleteTempIsdoc',
                ),
                name: 'DeleteTempIsdoc',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(HydrateHealthRank::makeJob())->dailyAt('04:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateHealthRank',
                ),
                name: 'HydrateHealthRank',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RedoDailyInvoiceTimeSeries::makeJob())->dailyAt('22:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RedoDailyInvoiceTimeSeries',
                ),
                name: 'RedoDailyInvoiceTimeSeries',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('users:process_time_series')->dailyAt('22:30')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ProcessUserTimeSeriesRecords',
                ),
                name: 'ProcessUserTimeSeriesRecords',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('ai:process_time_series --from='.now()->subDay()->toDateString())->dailyAt('22:40')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ProcessAiTimeSeriesRecords',
                ),
                name: 'ProcessAiTimeSeriesRecords',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneCustomerWebActivities::makeJob())->dailyAt('03:30')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneCustomerWebActivities',
                ),
                name: 'PruneCustomerWebActivities',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneRetinaApiRequests::makeJob())->dailyAt('03:25')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneRetinaApiRequests',
                ),
                name: 'PruneRetinaApiRequests',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneWebsitePageViews::makeJob())->dailyAt('03:35')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneWebsitePageViews',
                ),
                name: 'PruneWebsitePageViews',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneWebVitalSamples::makeJob())->dailyAt('03:38')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneWebVitalSamples',
                ),
                name: 'PruneWebVitalSamples',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchCruxRecords::makeJob())->weeklyOn(2, '01:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'FetchCruxRecords',
                ),
                name: 'FetchCruxRecords',
                type: 'job',
                scheduledAt: 'Tuesday 01:00'
            );

            $this->logSchedule(
                $schedule->job(PruneWebsiteConversionEvents::makeJob())->dailyAt('03:40')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'PruneWebsiteConversionEvents',
                ),
                name: 'PruneWebsiteConversionEvents',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(HydrateCustomersClv::makeJob())->dailyAt('01:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateCustomersClv',
                ),
                name: 'HydrateCustomersClv',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:customers-tag')->dailyAt('02:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateCustomersTag',
                ),
                name: 'HydrateCustomersTag',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('crm:customers:recalculate-states')->dailyAt('01:40')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RecalculateCustomerStates',
                ),
                name: 'RecalculateCustomerStates',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:shop-customers-dashboard')->dailyAt('02:20')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateShopCustomersDashboard',
                ),
                name: 'HydrateShopCustomersDashboard',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:shop-customer-value-curve')->monthlyOn(1, '04:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydrateShopCustomerValueCurve',
                ),
                name: 'HydrateShopCustomerValueCurve',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:shop-sales-forecast')->dailyAt('00:40')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ForecastShopSales',
                ),
                name: 'ForecastShopSales',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:best_seller')->dailyAt('03:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateBestSellerProduct',
                ),
                name: 'HydrateBestSellerProduct',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:mismatch_detected')->weeklyOn(1, '03:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'HydrateMismatchDetected',
                ),
                name: 'HydrateMismatchDetected',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('ui:recache-user-props')->weeklyOn(1, '06:00')->timezone('UTC')->onOneServer()->sentryMonitor(
                    monitorSlug: 'BreakUserUiProps',
                ),
                name: 'BreakUserUiProps',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );


            $schedule->command('queue:prune-failed --hours=168')->daily()->onOneServer();

            $this->logSchedule(
                $schedule->command('hydrate:fulfilments')->dailyAt('00:30')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydrateFulfilments',
                ),
                name: 'HydrateFulfilments',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:stored_items')->dailyAt('00:40')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydrateStoredItems',
                ),
                name: 'HydrateStoredItems',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:pallet_returns')->dailyAt('00:50')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydratePalletReturns',
                ),
                name: 'HydratePalletReturns',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('hydrate:pallet_stored_items')->dailyAt('01:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydratePalletStoredItems',
                ),
                name: 'HydratePalletStoredItems',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );
            $this->logSchedule(
                $schedule->command('charge:hydrate-stats')->dailyAt('02:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ChargeHydrateStats',
                ),
                name: 'ChargeHydrateStats',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('leave:generate-balances')->dailyAt('01:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'LeaveGenerateBalances',
                ),
                name: 'LeaveGenerateBalances',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->job(AutoPublishReviews::makeJob())->hourly()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'AutoPublishReviews',
                ),
                name: 'AutoPublishReviews',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchFirewallBlockedCountryEvents::makeJob())->hourly()->withoutOverlapping()->onOneServer()->sentryMonitor(
                    monitorSlug: 'FetchFirewallBlockedCountryEvents',
                ),
                name: 'FetchFirewallBlockedCountryEvents',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );


            $this->logSchedule(
                $schedule->command('outboxes:redo_time_series --from='.now()->subDays()->format('Y-m-d').' --to='.now()->format('Y-m-d').' --async')
                    ->dailyAt('16:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'OutboxRedoTimeSeries',
                    ),
                name: 'OutboxRedoTimeSeries',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('websites:fetch_edge_time_series')
                    ->everyFiveMinutes()
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'WebsiteFetchEdgeTimeSeries',
                    ),
                name: 'WebsiteFetchEdgeTimeSeries',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('websites:refresh_featured_lines')
                    ->dailyAt('02:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'WebsiteRefreshFeaturedLines',
                    ),
                name: 'WebsiteRefreshFeaturedLines',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('websites:redo_time_series --from='.now()->subDays()->format('Y-m-d').' --to='.now()->format('Y-m-d').' --async')
                    ->dailyAt('01:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'WebsiteRedoTimeSeries',
                    ),
                name: 'WebsiteRedoTimeSeries',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('webpages:redo_time_series --from='.now()->subDays()->format('Y-m-d').' --to='.now()->format('Y-m-d').' --async')
                    ->dailyAt('01:05')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'WebpageRedoTimeSeries',
                    ),
                name: 'WebpageRedoTimeSeries',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('search_console:fetch --async')
                    ->dailyAt('02:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchSearchConsoleAnalytics',
                    ),
                name: 'FetchSearchConsoleAnalytics',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('search_console:fetch_seo_sites')
                    ->dailyAt('02:40')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchSeoSiteSearchConsole',
                    ),
                name: 'FetchSeoSiteSearchConsole',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('search_console:fetch_index_status')
                    ->dailyAt('04:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchSearchConsoleIndexStatus',
                    ),
                name: 'FetchSearchConsoleIndexStatus',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('seo:fetch_ga4')
                    ->dailyAt('02:45')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchSeoSiteGa4',
                    ),
                name: 'FetchSeoSiteGa4',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('google_tag_manager:fetch')
                    ->dailyAt('02:50')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchGoogleTagManagerContainers',
                    ),
                name: 'FetchGoogleTagManagerContainers',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('crawl:audit --async')
                    ->weeklyOn(0, '03:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'AuditWebsites',
                    ),
                name: 'AuditWebsites',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SaveShopFamilyPageScores::makeJob())
                    ->dailyAt('00:15')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'SaveShopFamilyPageScores',
                    ),
                name: 'SaveShopFamilyPageScores',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('crawl:collect-ai-reviews')
                    ->everyTenMinutes()
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'CollectSiteAuditAiReviews',
                    ),
                name: 'CollectSiteAuditAiReviews',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('crawl:scheduled')
                    ->hourly()
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'RunScheduledCrawls',
                    ),
                name: 'RunScheduledCrawls',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SyncSeoSites::makeJob())
                    ->dailyAt('00:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'SyncSeoSites',
                    ),
                name: 'SyncSeoSites',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchBacklinks::makeJob())
                    ->weeklyOn(1, '01:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchBacklinks',
                    ),
                name: 'FetchBacklinks',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SendSeoWeeklyReports::makeJob())
                    ->weeklyOn(1, '07:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'SendSeoWeeklyReports',
                    ),
                name: 'SendSeoWeeklyReports',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchCompetitorResearch::makeJob())
                    ->weeklyOn(1, '02:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchCompetitorResearch',
                    ),
                name: 'FetchCompetitorResearch',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RunScheduledSeoAudits::makeJob())
                    ->monthlyOn(1, '04:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'RunScheduledSeoAudits',
                    ),
                name: 'RunScheduledSeoAudits',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(SuggestSeoContent::makeJob())
                    ->weeklyOn(2, '04:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'SuggestSeoContent',
                    ),
                name: 'SuggestSeoContent',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RefreshTrackedKeywordVolumes::makeJob())
                    ->dailyAt('00:15')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'RefreshTrackedKeywordVolumes',
                    ),
                name: 'RefreshTrackedKeywordVolumes',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PostSerpTasks::makeJob())
                    ->dailyAt('00:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'PostSerpTasks',
                    ),
                name: 'PostSerpTasks',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(CollectSerpTasks::makeJob())
                    ->everyFifteenMinutes()
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'CollectSerpTasks',
                    ),
                name: 'CollectSerpTasks',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(AskSeoAiPrompts::makeJob())
                    ->weeklyOn(3, '01:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'AskSeoAiPrompts',
                    ),
                name: 'AskSeoAiPrompts',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchSeoAiMentions::makeJob())
                    ->monthlyOn(1, '03:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchSeoAiMentions',
                    ),
                name: 'FetchSeoAiMentions',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(IssueAgentsMonthlyInvoices::makeJob())
                    ->dailyAt('01:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'IssueAgentsMonthlyInvoices',
                    ),
                name: 'IssueAgentsMonthlyInvoices',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(FetchCompetitorTraffic::makeJob())
                    ->monthlyOn(2, '02:30')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'FetchCompetitorTraffic',
                    ),
                name: 'FetchCompetitorTraffic',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(RecheckExternalLinkStatuses::makeJob())
                    ->weeklyOn(0, '02:00')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'RecheckExternalLinkStatuses',
                    ),
                name: 'RecheckExternalLinkStatuses',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->job(PruneWebsiteNotFoundPaths::makeJob())
                    ->dailyAt('03:50')
                    ->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                        monitorSlug: 'PruneWebsiteNotFoundPaths',
                    ),
                name: 'PruneWebsiteNotFoundPaths',
                type: 'job',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:prune-agent-presence')->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'PruneStaleChatAgentPresence',
                ),
                name: 'PruneStaleChatAgentPresence',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:alert-spikes')->everyFifteenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'AlertChatMessageSpikes',
                ),
                name: 'AlertChatMessageSpikes',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:start-claude-routines')->everyMinute()->timezone('UTC')->onOneServer()->withoutOverlapping(5)->sentryMonitor(
                    monitorSlug: 'StartClaudeRoutines',
                ),
                name: 'StartClaudeRoutines',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:keep-whatsapp-window-open')->everyTenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping(9)->sentryMonitor(
                    monitorSlug: 'KeepWhatsappWindowOpen',
                ),
                name: 'KeepWhatsappWindowOpen',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:edit-stories')->everyThirtyMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping(25)->sentryMonitor(
                    monitorSlug: 'EditStaffMessageStories',
                ),
                name: 'EditStaffMessageStories',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:hydrate-reply-examples')->dailyAt('03:50')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydrateChatReplyExamples',
                ),
                name: 'HydrateChatReplyExamples',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:learn-knowledge --days=7')->dailyAt('04:10')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'LearnChatKnowledge',
                ),
                name: 'LearnChatKnowledge',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('sales-targets:daily-tips')->dailyAt('05:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'GenerateSalesTargetTips',
                ),
                name: 'GenerateSalesTargetTips',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('tasks:daily-sales')->dailyAt('06:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'GenerateDailySalesTasks',
                ),
                name: 'GenerateDailySalesTasks',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('masters:price-tips')->dailyAt('05:30')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'GenerateMasterAssetPriceTips',
                ),
                name: 'GenerateMasterAssetPriceTips',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('masters:competitor-feeds')->dailyAt('04:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ImportCompetitorFeed',
                ),
                name: 'ImportCompetitorFeed',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('masters:competitor-intel')->weeklyOn(1, '05:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'FetchCompetitorIntel',
                ),
                name: 'FetchCompetitorIntel',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('masters:competitor-prices')->dailyAt('02:00')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ResearchCompetitorPrices',
                ),
                name: 'ResearchCompetitorPrices',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:hydrate-knowledge')->hourlyAt(35)->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'HydrateChatKnowledge',
                ),
                name: 'HydrateChatKnowledge',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:score-suggestions')->dailyAt('04:55')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ScoreChatSuggestions',
                ),
                name: 'ScoreChatSuggestions',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:measure-drafts')->dailyAt('04:40')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'MeasureChatAiDraft',
                ),
                name: 'MeasureChatAiDraft',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:judge-drafts')->dailyAt('04:50')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'JudgeChatAiDraft',
                ),
                name: 'JudgeChatAiDraft',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:measure-claims')->dailyAt('05:10')->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'MeasureChatAiClaim',
                ),
                name: 'MeasureChatAiClaim',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:summarise-idle')->hourlyAt(17)->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'SummarizeIdleChatSessions',
                ),
                name: 'SummarizeIdleChatSessions',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:close-empty')->hourlyAt(47)->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'CloseEmptyChatSessions',
                ),
                name: 'CloseEmptyChatSessions',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:classify-noise')->hourlyAt(37)->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ClassifyIdleChatSessionsNoise',
                ),
                name: 'ClassifyIdleChatSessionsNoise',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('chat:close-stale-phone-calls')->everyFiveMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'AutoCloseStaleChatPhoneCalls',
                ),
                name: 'AutoCloseStaleChatPhoneCalls',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $schedule->command('verba:send-due')->everyMinute()->onOneServer()->withoutOverlapping(5);
            $schedule->command('verba:sync-teams')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
            $schedule->command('verba:close-team-votes')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
            $schedule->command('verba:archive-idle-projects')->dailyAt('03:30')->timezone('UTC')->onOneServer()->withoutOverlapping(30);

            $this->logSchedule(
                $schedule->command('slack:sync-public-channels --history --catch-up')->dailyAt('02:40')->timezone('UTC')->onOneServer()->withoutOverlapping(180)->sentryMonitor(
                    monitorSlug: 'SyncSlackPublicChannels',
                ),
                name: 'SyncSlackPublicChannels',
                type: 'command',
                scheduledAt: '02:40'
            );

            $this->logSchedule(
                $schedule->command('slack:sync-users')->dailyAt('03:40')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'SyncSlackUsers',
                ),
                name: 'SyncSlackUsers',
                type: 'command',
                scheduledAt: '03:40'
            );

            $this->logSchedule(
                $schedule->command('slack:sync-channel-members')->dailyAt('03:45')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'SyncSlackChannelMembers',
                ),
                name: 'SyncSlackChannelMembers',
                type: 'command',
                scheduledAt: '03:45'
            );

            $this->logSchedule(
                $schedule->command('slack:sync-pins-and-bookmarks')->dailyAt('03:50')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'SyncSlackPinsAndBookmarks',
                ),
                name: 'SyncSlackPinsAndBookmarks',
                type: 'command',
                scheduledAt: '03:50'
            );

            $this->logSchedule(
                $schedule->command('slack:sync-emojis')->dailyAt('03:55')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'SyncSlackEmojis',
                ),
                name: 'SyncSlackEmojis',
                type: 'command',
                scheduledAt: '03:55'
            );

            $this->logSchedule(
                $schedule->command('slack:sync-private-channels --history')->dailyAt('04:00')->timezone('UTC')->onOneServer()->withoutOverlapping(120)->sentryMonitor(
                    monitorSlug: 'SyncSlackPrivateChannels',
                ),
                name: 'SyncSlackPrivateChannels',
                type: 'command',
                scheduledAt: '04:00'
            );

            $this->logSchedule(
                $schedule->command('slack:bring-direct-history')->dailyAt('04:20')->timezone('UTC')->onOneServer()->withoutOverlapping(10)->sentryMonitor(
                    monitorSlug: 'BringSlackDirectHistory',
                ),
                name: 'BringSlackDirectHistory',
                type: 'command',
                scheduledAt: '04:20'
            );

            $this->logSchedule(
                $schedule->command('slack:erase-direct-words --due')->dailyAt('04:30')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'EraseSlackDirectWords',
                ),
                name: 'EraseSlackDirectWords',
                type: 'command',
                scheduledAt: '04:30'
            );

            $this->logSchedule(
                $schedule->command('slack:refresh-message-search')->dailyAt('04:05')->timezone('UTC')->onOneServer()->withoutOverlapping(60)->sentryMonitor(
                    monitorSlug: 'RefreshSlackMessageSearch',
                ),
                name: 'RefreshSlackMessageSearch',
                type: 'command',
                scheduledAt: '04:05'
            );

            $this->logSchedule(
                $schedule->command('fulfilment:stop_work_sessions_left_running')->everyFifteenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'StopFulfilmentWorkSessionsLeftRunning',
                ),
                name: 'StopFulfilmentWorkSessionsLeftRunning',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('production:release_pre_pick')->everyTenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'ReleaseFullyStockedPrePickLines',
                ),
                name: 'ReleaseFullyStockedPrePickLines',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('production:stop_sessions_after_shift')->everyFifteenMinutes()->timezone('UTC')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'StopManufactureTaskSessionsAfterShift',
                ),
                name: 'StopManufactureTaskSessionsAfterShift',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('production:raise_scheduled_partner_orders')->dailyAt('06:00')->timezone('Europe/London')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'RaiseScheduledPartnerOrders',
                ),
                name: 'RaiseScheduledPartnerOrders',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );

            $this->logSchedule(
                $schedule->command('production:ask-to-review-development')->dailyAt('07:00')->timezone('Europe/London')->onOneServer()->withoutOverlapping()->sentryMonitor(
                    monitorSlug: 'AskToReviewArtefactDevelopment',
                ),
                name: 'AskToReviewArtefactDevelopment',
                type: 'command',
                scheduledAt: now()->format('H:i')
            );
        }

        foreach ($schedule->events() as $event) {
            $this->expireOverlapLockWithinRuns($event);
        }
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
