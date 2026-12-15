<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 06 Mar 2023 13:30:46 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

use App\Actions\UI\Dispatch\ShowGroupDispatchHub;
use App\Actions\DevOps\UI\IndexAppDeployments;
use App\Actions\Docs\UI\ShowAikuPublicAnalytics;
use App\Actions\Docs\UI\ShowDocsDashboard;
use App\Actions\Docs\UI\ShowWhatAikuRecords;
use App\Actions\Comms\Mailbox\CallbackShopMailbox;
use App\Actions\CRM\Appointment\GoogleCalendar\CallbackShopGoogleCalendar;
use App\Actions\HumanResources\ClockingMachine\UI\RedirectClockingMachineQrScan;
use App\Actions\SysAdmin\Group\Seeders\SeedWebBlockTypes;
use App\Actions\SysAdmin\UI\ShowGrpLlmsTxt;
use App\Actions\Web\Webpage\BanVarnishWebpage;
use App\Actions\Web\Website\BreakAllWebsitesVarnishCache;
use App\Actions\Web\Website\BreakWebsiteVarnishCache;
use App\Models\SysAdmin\Group;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Nightwatch\Http\Middleware\Sample;

require __DIR__."/auth.php";

Route::middleware(
    [
        "auth",
        "two_fa",
        Sample::rate(0.5)
    ]
)->group(function () {
    Route::get('/', function () {
        return redirect('/dashboard');
    });

    Route::get('llms.txt', ShowGrpLlmsTxt::class)->name('llms_txt');

    Route::get('gmail/callback', CallbackShopMailbox::class)->name('gmail.callback');
    Route::get('google-calendar/callback', CallbackShopGoogleCalendar::class)->name('google_calendar.callback');

    if (!app()->isProduction()) {
        Route::get('routes', function () {
            $routeCollection = Route::getRoutes();
            echo "<style>
                table.route-table tr:hover { background-color: #ffff0055 !important; }
                table.route-table td { padding: 10px 6px; }
                * { font-family: sans-serif; }
            </style>";
            echo "<table class='route-table' style='width:100%'>";
            echo "<tr>";
            echo "<td><h4>HTTP Method</h4></td>";
            echo "<td><h4>Route</h4></td>";
            echo "<td><h4>Name</h4></td>";
            echo "<td><h4>Corresponding Action</h4></td>";
            echo "</tr>";
            $i = 0;
            foreach ($routeCollection as $value) {
                $background = $i % 2 == 0 ? 'background-color: #EEEEEE;' : '';
                echo "<tr style='$background'>";
                echo "<td>".$value->methods()[0]."</td>";
                echo "<td>".$value->uri()."</td>";
                echo "<td>".$value->getName()."</td>";
                $actionName                = $value->getActionName();
                $fileNameWithoutActionName = preg_replace('/@.*$/', '', $actionName);
                $highlighted               = preg_replace(
                    '/([^\\\\]+)$/',
                    '<span class="copy-action" data-copy="'.$fileNameWithoutActionName.'" style="cursor:pointer;background:#c790ff;padding:2px 4px">$1</span>',
                    $actionName
                );

                echo "<td>$highlighted</td>";
                echo "</tr>";
                $i++;
            }
            echo "</table>";
            echo "
                <script>
                document.addEventListener('DOMContentLoaded', function () {
                    document.querySelectorAll('.copy-action').forEach(function (el) {
                        el.addEventListener('click', function () {
                            const text = this.getAttribute('data-copy');

                            // Notification
                            navigator.clipboard.writeText(text).then(() => {
                                const toast = document.createElement('div');
                                toast.innerText = 'Copied: ' + text;
                                toast.style.position = 'fixed';
                                toast.style.bottom = '20px';
                                toast.style.right = '20px';
                                toast.style.background = '#4caf50';
                                toast.style.color = 'white';
                                toast.style.padding = '10px 14px';
                                toast.style.borderRadius = '6px';
                                toast.style.boxShadow = '0 2px 6px rgba(0,0,0,0.2)';
                                toast.style.zIndex = '9999';
                                document.body.appendChild(toast);

                                setTimeout(() => toast.remove(), 1500);
                            });
                        });
                    });
                });
                </script>
            ";
        });
    }


    Route::get('artisan-seed', function () {
        foreach (Group::all() as $group) {
            SeedWebBlockTypes::run($group);
        }
    });

    Route::get('ban/varnish', BreakAllWebsitesVarnishCache::class)->name('varnish');
    Route::get('ban/varnish/webpage/{webpage}', BanVarnishWebpage::class)->name('varnish.webpage');
    Route::get('ban/varnish/website/{website}', BreakWebsiteVarnishCache::class)->name('varnish.website');

    Route::get('/deploys', IndexAppDeployments::class)->name('deploys');
    Route::get('/docs', ShowDocsDashboard::class)->name('docs');
    Route::get('/what-aiku-records', ShowWhatAikuRecords::class)->name('what_aiku_records');
    Route::get('/docs/aiku-public-analytics', ShowAikuPublicAnalytics::class)->name('docs.aiku-public-analytics');
    Route::prefix("overview")
        ->name("overview.")
        ->group(__DIR__."/overview.php");
    Route::get('/dispatching', ShowGroupDispatchHub::class)->name('dispatching.show');
    Route::prefix("organisations")
        ->name("organisations.")
        ->group(__DIR__."/organisations.php");
    Route::prefix("dashboard")
        ->name("dashboard.")
        ->group(__DIR__."/dashboard.php");
    Route::prefix("supply-chain")
        ->name("supply-chain.")
        ->group(__DIR__."/supply-chain.php");
    Route::prefix("dropshipping")
        ->name("dropshipping.")
        ->group(__DIR__."/dropshipping.php");
    Route::prefix("masters")
        ->name("masters.")
        ->group(__DIR__."/masters.php");
    Route::prefix("product-developments")
        ->name("product_developments.")
        ->group(__DIR__."/product_developments.php");
    Route::prefix("trade-units")
        ->name("trade_units.")
        ->group(__DIR__."/trade_units.php");
    Route::prefix("goods")
        ->name("goods.")
        ->group(__DIR__."/goods.php");
    Route::prefix("profile")
        ->name("profile.")
        ->group(__DIR__."/profile.php");
    Route::prefix("sysadmin")
        ->name("sysadmin.")
        ->group(__DIR__."/sysadmin.php");
    Route::prefix("financials")
        ->name("financials.")
        ->group(function () {
            Route::get('/', [App\Actions\Accounting\UI\ShowFinancialsDashboard::class, 'inGroup'])->name('dashboard');
            Route::prefix('bank-incoming')->name('bank_incoming.')->group(function () {
                Route::get('/', [App\Actions\Accounting\BankTransaction\UI\ShowBankIncomingDashboard::class, 'inGroup'])->name('index');
                foreach (['customers' => 'customers', 'marketplaces' => 'marketplaces', 'payment-accounts' => 'payment_accounts', 'other' => 'other', 'needs-a-person' => 'needs_person'] as $path => $name) {
                    Route::get("/$path", [App\Actions\Accounting\BankTransaction\UI\IndexBankIncoming::class, 'inGroup'])->name($name);
                }
            });
            Route::prefix('bank-outgoing')->name('bank_outgoing.')->group(function () {
                Route::get('/', [App\Actions\Accounting\BankTransaction\UI\ShowBankOutgoingDashboard::class, 'inGroup'])->name('index');
                foreach (App\Actions\Accounting\BankTransaction\UI\IndexBankOutgoing::SECTIONS as $section) {
                    Route::get('/'.($section === 'needs_person' ? 'needs-a-person' : str_replace('_', '-', $section)), [App\Actions\Accounting\BankTransaction\UI\IndexBankOutgoing::class, 'inGroup'])->name($section);
                }
            });
            Route::get('/cash', [App\Actions\Accounting\BankBalance\UI\ShowCash::class, 'inGroup'])->name('cash.index');
            Route::get('/cash-flow', [App\Actions\Accounting\BankBalance\UI\ShowCashFlow::class, 'inGroup'])->name('cash_flow.index');
            Route::get('/payouts', [App\Actions\Accounting\BankTransaction\UI\ShowPayouts::class, 'inGroup'])->name('payouts.index');
            Route::get('/payment-methods', App\Actions\Accounting\Payment\UI\ShowGroupPaymentMethods::class)->name('payment_methods.index');
            Route::get('/profit-and-loss', [App\Actions\Accounting\ProfitAndLoss\UI\ShowProfitAndLoss::class, 'inGroup'])->name('profit_and_loss.index');
            Route::prefix('payables')->name('payables.')->group(function () {
                Route::get('/', [App\Actions\Accounting\Payables\ShowPayablesDashboard::class, 'inGroup'])->name('index');
                foreach (array_keys(App\Actions\Accounting\Payables\IndexPayables::sections()) as $section) {
                    Route::get('/'.str_replace('_', '-', $section), [App\Actions\Accounting\Payables\IndexPayables::class, 'inGroup'])->name($section);
                }
            });
            Route::prefix('receivables')->name('receivables.')->group(function () {
                Route::get('/', [App\Actions\Accounting\Receivables\UI\ShowReceivablesDashboard::class, 'inGroup'])->name('index');
                foreach (App\Actions\Accounting\Receivables\UI\IndexReceivables::SECTIONS as $section) {
                    Route::get('/'.str_replace('_', '-', $section), [App\Actions\Accounting\Receivables\UI\IndexReceivables::class, 'inGroup'])->name($section);
                }
            });
        });
    Route::prefix("marketing")
        ->name("marketing.")
        ->group(function () {
            Route::get('/', [App\Actions\UI\Marketing\ShowAggregatedMarketingDashboard::class, 'inGroup'])->name('dashboard');
            Route::get('/channels/{channelType}', [App\Actions\UI\Marketing\ShowAggregatedMarketingChannel::class, 'inGroup'])->name('channels.show');
            Route::get('/social-media', [App\Actions\UI\Marketing\ShowSocialMediaDashboard::class, 'inGroup'])->name('social_media.dashboard');
            Route::get('/social-media/export', [App\Actions\UI\Marketing\ExportSocialMediaPosts::class, 'inGroup'])->name('social_media.export');
            Route::get('/info-websites', App\Actions\Web\StaticWebsite\UI\IndexStaticWebsites::class)->name('info_websites.index');
            Route::prefix('info-websites/{staticWebsite}')->name('info_websites.')->scopeBindings()->group(function () {
                Route::get('', App\Actions\Web\StaticWebsite\UI\ShowStaticWebsite::class)->name('show');
                Route::get('edit', App\Actions\Web\StaticWebsite\UI\EditStaticWebsite::class)->name('edit');
                Route::get('webpages', App\Actions\Web\StaticWebsite\UI\IndexStaticWebpages::class)->name('webpages.index');
                Route::get('webpages/{webpage:id}', App\Actions\Web\StaticWebsite\UI\ShowStaticWebpage::class)->name('webpages.show');
                Route::get('components/{component:code}', App\Actions\Web\StaticWebsite\UI\ShowStaticWebsiteComponent::class)->name('components.show');
                Route::get('snapshots/{snapshot:id}/preview', App\Actions\Web\StaticWebsite\UI\ShowStaticWebsiteSnapshotPreview::class)->name('snapshots.preview')->withoutScopedBindings();
                Route::get('changes/{change}/preview', App\Actions\Web\StaticWebsite\UI\ShowStaticWebsiteChangePreview::class)->name('changes.preview')->whereUuid('change')->withoutScopedBindings();
                Route::get('preview/{path?}', App\Actions\Web\StaticWebsite\UI\ShowStaticWebsitePreview::class)->where('path', '.*')->name('preview');
            });
        });
    Route::prefix("org/{organisation}")
        ->name("org.")
        ->group(__DIR__."/org/org.php");
    Route::prefix("models")
        ->name("models.")
        ->group(__DIR__."/models.php");
    Route::prefix("search")
        ->name("search.")
        ->group(__DIR__."/search.php");
    Route::prefix("ask-bot")
        ->name("ask-bot.")
        ->group(__DIR__."/ask_bot.php");
    Route::prefix("media")
        ->name("media.")
        ->group(__DIR__."/media.php");
    Route::prefix("gallery")
        ->name("gallery.")
        ->group(__DIR__."/gallery.php");

    Route::prefix("json")
        ->name("json.")
        ->group(__DIR__."/json.php");

    Route::prefix("websites")
        ->name("websites.")
        ->group(__DIR__."/websites.php");

    Route::prefix("seo")
        ->name("seo.")
        ->group(__DIR__."/seo.php");

    Route::prefix("majordomo")
        ->name("majordomo.")
        ->group(__DIR__."/majordomo.php");

    Route::prefix("helpers")
        ->name("helpers.")
        ->group(__DIR__."/helpers.php");

    Route::prefix("pdfs")
        ->name("pdfs.")
        ->group(__DIR__."/pdfs.php");

    Route::prefix("sales-channels")
        ->name("sales_channels.")
        ->group(__DIR__."/sales_channels.php");

    Route::prefix("clocking-employees")
        ->name("clocking_employees.")
        ->group(__DIR__."/clocking_employees.php");

    Route::get('clocking-scan/{hash}', RedirectClockingMachineQrScan::class)->name('clocking_scan');

    Route::prefix("platforms")
        ->name("dashboard.platforms.")
        ->group(__DIR__."/platforms.php");

    Route::prefix("catalogue")
        ->name("dashboard.catalogue.")
        ->group(__DIR__."/catalogue.php");

    Route::prefix("chat")
        ->name("chat.")
        ->group(__DIR__."/chat.php");

    Route::get("chat/staff/{path?}", \App\Actions\Chat\Staff\UI\RedirectLegacyStaffChat::class)
        ->where("path", ".*")
        ->name("chat.staff.legacy");

    Route::prefix("vx")
        ->name("chat.")
        ->group(__DIR__."/verba.php");

    Route::prefix("tickets")
        ->name("tickets.")
        ->group(__DIR__."/tickets.php");

    Route::prefix("tasks")
        ->name("tasks.")
        ->group(__DIR__."/tasks.php");

    Route::prefix("projects")
        ->name("projects.")
        ->group(__DIR__."/projects.php");

    Route::prefix("devops")
        ->name("devops.")
        ->group(__DIR__."/devops.php");

    Route::prefix("ai")
        ->name("ai.")
        ->group(__DIR__."/ai.php");

    Route::fallback(function () {
        $status = 404;

        return Inertia::render('Errors/Error404', compact('status'))
            ->toResponse(request())
            ->setStatusCode($status);
    })->name('fallback');
});
