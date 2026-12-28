<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 21:22:15 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Web\ShoppingAssistant\UI\ShowShoppingAssistantConversation;
use App\Actions\Web\ShoppingAssistant\UI\ShowShoppingAssistantPerformance;
use App\Actions\Comms\Mailshot\UI\ShowMailshot;
use App\Actions\Comms\Outbox\UI\IndexOutboxes;
use App\Actions\Comms\Outbox\UI\ShowOutbox;
use App\Actions\Comms\Outbox\UI\ShowOutboxWorkshop;
use App\Actions\Helpers\Snapshot\UI\IndexSnapshots;
use App\Actions\Helpers\Snapshot\UI\ShowSnapshot;
use App\Actions\Helpers\Snapshot\UI\ShowSnapshotPreview;
use App\Actions\SysAdmin\WebUserRequest\UI\IndexWebUserRequests;
use App\Actions\Web\Announcement\UI\CreateAnnouncement;
use App\Actions\Web\Announcement\UI\EditAnnouncement;
use App\Actions\Web\Announcement\UI\IndexAnnouncements;
use App\Actions\Web\Announcement\UI\ShowAnnouncement;
use App\Actions\Web\Announcement\UI\ShowAnnouncementWorkshop;
use App\Actions\Web\Website\UI\IndexFamilyPageScores;
use App\Actions\Web\Website\UI\IndexMasterChangedPages;
use App\Actions\Web\WebpageAbTest\UI\IndexWebpageAbTests;
use App\Actions\Web\WebsiteFeaturedLine\UI\IndexWebsiteFeaturedLines;
use App\Actions\Web\WebpageAbTest\UI\ShowWebpageAbTest;
use App\Actions\Web\WebsiteDialog\UI\CreateWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UI\EditWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UI\IndexWebsiteDialogs;
use App\Actions\Web\WebsiteDialog\UI\ShowWebsiteDialog;
use App\Actions\Web\WebsiteDialog\UI\ShowWebsiteDialogWorkshop;
use App\Actions\Web\Banner\UI\CreateBanner;
use App\Actions\Web\Banner\UI\EditBanner;
use App\Actions\Web\Banner\UI\IndexBanners;
use App\Actions\Web\Banner\UI\ShowBanner;
use App\Actions\Web\Banner\UI\ShowBannerWorkshop;
use App\Actions\Web\Crawl\UI\IndexCrawls;
use App\Actions\Web\Redirect\ExportRedirects;
use App\Actions\Web\Redirect\UI\CreateRedirect;
use App\Actions\Web\Redirect\UI\EditRedirect;
use App\Actions\Web\Redirect\UI\IndexRedirects;
use App\Actions\Web\Redirect\UI\ShowRedirect;
use App\Actions\Web\Webpage\ExportWebpages;
use App\Actions\Web\Webpage\UI\CreateBlogWebpage;
use App\Actions\Web\Webpage\UI\CreateWebpage;
use App\Actions\Web\Webpage\UI\EditWebpage;
use App\Actions\Web\Webpage\UI\IndexBlogWebpages;
use App\Actions\Web\Webpage\UI\IndexDepartmentWebpages;
use App\Actions\Web\Webpage\UI\IndexFamilyWebpages;
use App\Actions\Web\Webpage\UI\IndexProductWebpages;
use App\Actions\Web\Webpage\UI\IndexSubDepartmentWebpages;
use App\Actions\Web\Webpage\UI\IndexWebpages;
use App\Actions\Web\Webpage\UI\ShowBlogWebpage;
use App\Actions\Web\Webpage\UI\ShowBlogWebpageWorkshop;
use App\Actions\Web\Webpage\UI\ShowFooterWorkshop;
use App\Actions\Web\Webpage\UI\ShowHeaderWorkshop;
use App\Actions\Web\Webpage\UI\ShowMenuWorkshop;
use App\Actions\Web\Webpage\UI\ShowSidebarWorkshop;
use App\Actions\Web\Webpage\UI\ShowWebpage;
use App\Actions\Web\Webpage\UI\ShowWebpagesTree;
use App\Actions\Web\Webpage\UI\ShowWebpageWorkshop;
use App\Actions\Web\Webpage\UI\ShowWebpageWorkshopPreview;
use App\Actions\Web\Webpage\UI\ShowWorkshopBlueprint;
use App\Actions\Search\DecideSearchSynonymSuggestion;
use App\Actions\Search\DeleteSearchSynonym;
use App\Actions\Search\IndexSearchSynonyms;
use App\Actions\Search\IndexSearchSynonymSuggestions;
use App\Actions\Search\StoreSearchSynonym;
use App\Actions\Web\Website\UI\CreateWebsite;
use App\Actions\Web\Website\UI\GetWebsiteSearchBoostCandidates;
use App\Actions\Web\Website\UpdateWebsiteSearchBoosts;
use App\Actions\Web\Website\UpdateWebsiteSearchFeaturedItems;
use App\Actions\Web\Website\UI\EditWebsite;
use App\Actions\Web\Website\UI\IndexWebsites;
use App\Actions\Web\Website\UI\ShowRestrictedCountry;
use App\Actions\Web\Website\UI\ShowWebsite;
use App\Actions\Web\Website\UI\ShowWebsiteAnalyticsDashboard;
use App\Actions\Web\Seo\ExportSeoTable;
use App\Actions\Web\Website\UI\ShowWebsiteTraffic;
use App\Actions\Web\WebsitePageView\UI\IndexWebsitePageViews;
use App\Actions\Web\Website\UI\ShowLiveUsers;
use App\Actions\Web\Website\UI\ShowWebsiteCookieConsentStats;
use App\Actions\Web\Website\UI\ShowWebsiteSearchAnalytics;
use App\Actions\Web\Website\UI\ShowWebsiteSearchCustomer;
use App\Actions\Web\Website\UI\ShowWebsiteSearchOpportunities;
use App\Actions\Web\Website\UI\ShowWebsiteSearchPage;
use App\Actions\Web\Website\UI\ShowWebsiteSearchQuery;
use App\Actions\Web\Website\UI\ShowWebsiteWorkshop;
use App\Actions\Web\Website\UI\ShowWebsiteWorkshopPreview;
use App\Actions\Web\WebsiteVisitor\UI\IndexWebsiteVisitors;
use Illuminate\Support\Facades\Route;

Route::name('websites.')->group(function () {
    Route::get('/', [IndexWebsites::class, 'inShop'])->name('index');
    Route::get('/create', CreateWebsite::class)->name('create');

    Route::prefix('{website}')
        ->group(function () {
            Route::get('', ShowWebsite::class)->name('show');
            Route::get('restricted-country', ShowRestrictedCountry::class)->name('restricted_country');
            Route::get('edit', EditWebsite::class)->name('edit');
            Route::get('outboxes', [IndexOutboxes::class, 'inWebsite'])->name('outboxes');
            Route::get('outboxes/{outbox}', [ShowOutbox::class, 'inWebsite'])->name('outboxes.show');
            Route::get('outboxes/{outbox}/workshop', [ShowOutboxWorkshop::class, 'inWebsite'])->name('outboxes.workshop');
            Route::name("outboxes.mailshots.")->prefix('outboxes/{outbox}/mailshots')
                ->group(function () {
                    Route::get('{mailshot}', [ShowMailshot::class, 'inOutboxInWebsite'])->name('show');
                });
            Route::name('workshop')->prefix('workshop')
                ->group(function () {
                    Route::get('', ShowWebsiteWorkshop::class)->name('');
                    Route::get('preview', ShowWebsiteWorkshopPreview::class)->name('.preview');
                    Route::get('footer', ShowFooterWorkshop::class)->name('.footer');
                    Route::get('header', ShowHeaderWorkshop::class)->name('.header');
                    Route::get('menu', ShowMenuWorkshop::class)->name('.menu');
                    Route::get('sidebar', ShowSidebarWorkshop::class)->name('.sidebar');

                    Route::name('.snapshots')->prefix('snapshots')
                        ->group(function () {
                            Route::get('footer', [IndexSnapshots::class, 'inFooterWorkshop'])->name('.footer');
                            Route::get('header', [IndexSnapshots::class, 'inHeaderWorkshop'])->name('.header');
                            Route::get('menu', [IndexSnapshots::class, 'inMenuWorkshop'])->name('.menu');
                        });
                });
        });
});


Route::name('redirect')->prefix('{website}/redirect')->group(function () {
    Route::get('/', IndexRedirects::class)->name('.index');
    Route::get('/export', ExportRedirects::class)->name('.export');
    Route::get('/{redirect}', [ShowRedirect::class, 'inWebsite'])->name('.show');
    Route::get('/{redirect}/edit', [EditRedirect::class, 'inWebsite'])->name('.edit');
});


Route::prefix('{website}/webpages')->name('webpages.')->group(function () {
    Route::get('', IndexWebpages::class)->name('index');
    Route::get('tree', ShowWebpagesTree::class)->name('tree');
    Route::get('/type/catalogue', [IndexWebpages::class, 'catalogue'])->name('index.type.catalogue');
    Route::get('/type/content', [IndexWebpages::class, 'content'])->name('index.type.content');
    Route::get('/type/system', [IndexWebpages::class, 'system'])->name('index.type.system');
    Route::get('/type/info', [IndexWebpages::class, 'info'])->name('index.type.info');

    Route::get('/type/operations', [IndexWebpages::class, 'operations'])->name('index.type.operations');
    Route::get('/sub-type/department', IndexDepartmentWebpages::class)->name('index.sub_type.department');
    Route::get('/sub-type/department/families-overview', [IndexDepartmentWebpages::class, 'familiesOverviewPages'])->name('index.sub_type.department.families_overview');
    Route::get('/sub-type/department/{scope}/sub-departments', [IndexSubDepartmentWebpages::class, 'inDepartmentWebpages'])->name('index.sub_type.department.sub_departments');
    Route::get('/sub-type/department/{scope}/families', [IndexFamilyWebpages::class, 'inDepartmentWebpages'])->name('index.sub_type.department.families');
    Route::get('/sub-type/department/{scope}/products', [IndexProductWebpages::class, 'inDepartmentWebpages'])->name('index.sub_type.department.products');
    Route::get('/sub-type/sub-department', IndexSubDepartmentWebpages::class)->name('index.sub_type.sub_department');
    Route::get('/sub-type/sub-department/{scope}/families', [IndexFamilyWebpages::class, 'inSubDepartmentWebpages'])->name('index.sub_type.sub_department.families');
    Route::get('/sub-type/sub-department/{scope}/products', [IndexProductWebpages::class, 'inSubDepartmentWebpages'])->name('index.sub_type.sub_department.products');
    Route::get('/sub-type/family', IndexFamilyWebpages::class)->name('index.sub_type.family');
    Route::get('/sub-type/family/{scope}/products', [IndexProductWebpages::class, 'inFamilyWebpages'])->name('index.sub_type.family.products');
    Route::get('/sub-type/product', IndexProductWebpages::class)->name('index.sub_type.product');
    Route::get('/sub-type/ads-testing', [IndexWebpages::class, 'adsTesting'])->name('index.sub_type.ads_testing');

    Route::get('/{webpage}/redirect-options', [IndexWebpages::class, 'asRedirectOption'])->name('index.redirect-options');

    Route::get('export', ExportWebpages::class)->name('export');
    Route::get('create', CreateWebpage::class)->name('create');
    Route::prefix('{webpage}')
        ->group(function () {
            Route::get('edit', EditWebpage::class)->name('edit');
            Route::get('', ShowWebpage::class)->name('show');
            Route::get('blueprint', ShowWorkshopBlueprint::class)->name('show.blueprint.show');
            Route::get('workshop', ShowWebpageWorkshop::class)->name('workshop');
            Route::get('workshop/preview', ShowWebpageWorkshopPreview::class)->name('preview');
            Route::get('webpages', [IndexWebpages::class, 'inWebpage'])->name('show.webpages.index');

            Route::name('redirect')->prefix('redirect')
                ->group(function () {
                    Route::get('create', [CreateRedirect::class, 'inWebpage'])->name('.create');
                    Route::get('{redirect}', [ShowRedirect::class, 'inWebpage'])->name('.show');
                    Route::get('{redirect}/edit', [EditRedirect::class, 'inWebpage'])->name('.edit');
                });
            Route::name('snapshot')->prefix('snapshot')
                ->group(function () {
                    Route::get('{snapshot}', ShowSnapshot::class)->name('.show');
                    Route::get('{snapshot}/preview', ShowSnapshotPreview::class)->name('.preview');
                });
        });
});

Route::prefix('{website}/blogs')->name('blogs.')->group(function () {
    Route::get('', IndexBlogWebpages::class)->name('index');
    Route::get('create', CreateBlogWebpage::class)->name('create');
    Route::get('{webpage}', ShowBlogWebpage::class)->name('show');
    Route::get('{webpage}/edit', EditWebpage::class)->name('edit');
    Route::get('{webpage}/workshop', ShowBlogWebpageWorkshop::class)->name('workshop');
});

Route::prefix('{website}/banners')->name('banners.')->group(function () {
    Route::get('', IndexBanners::class)->name('index');
    Route::get('/create', CreateBanner::class)->name('create');
    Route::get('/{banner}/workshop', ShowBannerWorkshop::class)->name('workshop');
    Route::get('/{banner}/edit', EditBanner::class)->name('edit');
    Route::get('/{banner}', ShowBanner::class)->name('show');
});

Route::prefix('{website}/announcements')->name('announcements.')->group(function () {
    Route::get('', IndexAnnouncements::class)->name('index');
    Route::get('create', CreateAnnouncement::class)->name('create')->withoutScopedBindings();
    Route::get('{announcement:ulid}/edit', EditAnnouncement::class)->name('edit')->withoutScopedBindings();
    Route::get('/{announcement:ulid}/workshop', ShowAnnouncementWorkshop::class)->name('workshop');
    Route::get('/{announcement:ulid}', ShowAnnouncement::class)->name('show')->withoutScopedBindings();
});

Route::get('{website}/master-changed', IndexMasterChangedPages::class)->name('master_changed.index');

Route::get('{website}/page-scores', IndexFamilyPageScores::class)->name('page_scores.index');

Route::get('{website}/homepage-lines', IndexWebsiteFeaturedLines::class)->name('featured_lines.index');

Route::prefix('{website}/ab-tests')->name('ab_tests.')->group(function () {
    Route::get('', IndexWebpageAbTests::class)->name('index');
    Route::get('{webpageAbTest}', ShowWebpageAbTest::class)->name('show')->withoutScopedBindings();
});

Route::prefix('{website}/dialogs')->name('website_dialogs.')->group(function () {
    Route::get('', IndexWebsiteDialogs::class)->name('index');
    Route::get('create', CreateWebsiteDialog::class)->name('create');
    Route::get('{websiteDialog:ulid}/edit', EditWebsiteDialog::class)->name('edit')->withoutScopedBindings();
    Route::get('{websiteDialog:ulid}/workshop', ShowWebsiteDialogWorkshop::class)->name('workshop')->withoutScopedBindings();
    Route::get('{websiteDialog:ulid}', ShowWebsiteDialog::class)->name('show')->withoutScopedBindings();
});

Route::prefix('{website}/crawls')->name('crawls.')->group(function () {
    Route::get('', IndexCrawls::class)->name('index');
});

Route::prefix('{website}/analytics')->name('analytics.')->group(function () {
    Route::get('', ShowWebsiteAnalyticsDashboard::class)->name('dashboard');
    Route::get('web-user-requests', IndexWebUserRequests::class)->name('web_user_requests.index');
    Route::get('visitors', IndexWebsiteVisitors::class)->name('visitors.index');
    // Traffic, moved from the shop SEO dashboard (INI-717)
    Route::get('traffic', ShowWebsiteTraffic::class)->name('traffic');
    Route::get('traffic/webpages/{webpage}', [IndexWebsiteVisitors::class, 'inTrafficWebpage'])->name('traffic.webpage')->withoutScopedBindings();
    Route::get('traffic/visitors/{websiteVisitor}', [IndexWebsitePageViews::class, 'inVisitor'])->name('traffic.visitor')->withoutScopedBindings();
    Route::get('traffic/export/{table}', [ExportSeoTable::class, 'inTraffic'])->name('traffic.export');
    Route::get('live-users', ShowLiveUsers::class)->name('live_users');
    Route::get('search', ShowWebsiteSearchAnalytics::class)->name('search');
    Route::get('cookie-consent', ShowWebsiteCookieConsentStats::class)->name('cookie_consent');
    Route::get('search/boost-candidates', GetWebsiteSearchBoostCandidates::class)->name('search.boost_candidates');
    Route::post('search/boosts', UpdateWebsiteSearchBoosts::class)->name('search.boosts.update');
    Route::post('search/featured-items', UpdateWebsiteSearchFeaturedItems::class)->name('search.featured_items.update');
    Route::get('search/synonyms', IndexSearchSynonyms::class)->name('search.synonyms.index');
    Route::post('search/synonyms', StoreSearchSynonym::class)->name('search.synonyms.store');
    Route::delete('search/synonyms/{synonym}', DeleteSearchSynonym::class)->name('search.synonyms.delete');
    Route::get('search/synonym-suggestions', IndexSearchSynonymSuggestions::class)->name('search.synonym_suggestions.index');
    Route::post('search/synonym-suggestions/{suggestion}/{decision}', DecideSearchSynonymSuggestion::class)->name('search.synonym_suggestions.decide')->whereIn('decision', ['approve', 'dismiss']);
    Route::get('search/opportunities', ShowWebsiteSearchOpportunities::class)->name('search.opportunities');
    Route::get('search/query', ShowWebsiteSearchQuery::class)->name('search.query');
    Route::get('search/page', ShowWebsiteSearchPage::class)->name('search.page');
    Route::get('search/customer/{customer}', ShowWebsiteSearchCustomer::class)->name('search.customer');
    Route::get('ai-assistant', [ShowShoppingAssistantPerformance::class, 'inWebsite'])->name('shopping_assistant.show');
    Route::get('ai-assistant/conversations/{conversation:ulid}', [ShowShoppingAssistantConversation::class, 'inWebsite'])->name('shopping_assistant.conversations.show')->withoutScopedBindings();
});
