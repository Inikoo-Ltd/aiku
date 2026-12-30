<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Thu, 26 Sep 2024 13:20:03 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Helpers\Video\UI\IndexHostedVideos;
use App\Actions\UI\Websites\WebsitesDashboard;
use App\Actions\Web\Announcement\UI\ShowAnnouncementPreview;
use App\Actions\Web\Banner\UI\ShowBannerPreview;
use App\Actions\Web\GoogleTagManager\ConnectGoogleTagManager;
use App\Actions\Web\GoogleTagManager\UI\ShowGoogleTagManager;
use App\Actions\Web\Webpage\UI\ShowFooterPreview;
use App\Actions\Web\Webpage\UI\ShowHeaderPreview;
use App\Actions\Web\Webpage\UI\ShowSidebarPreview;
use App\Actions\Web\Webpage\UI\ShowWebpageWorkshopPreview;
use App\Actions\Web\Webpage\UI\ShowWebsitePreview;

Route::get('/', WebsitesDashboard::class)->name('index');
// SEO moved to its own menu (INI-708)
Route::permanentRedirect('seo/portfolio', '/seo/sites');
Route::permanentRedirect('seo/portfolio/export', '/seo/sites/export');
Route::permanentRedirect('seo/api-usage', '/seo/api-usage');
Route::permanentRedirect('seo/sites/{seoSite}', '/seo/sites/{seoSite}');
Route::permanentRedirect('seo/sites/{seoSite}/audits/{seoAudit}/pdf', '/seo/sites/{seoSite}/audits/{seoAudit}/pdf');
Route::permanentRedirect('crawler', '/seo/crawler');
Route::permanentRedirect('crawler/{crawl}', '/seo/crawler/{crawl}');
Route::permanentRedirect('crawler/{crawl}/{page}', '/seo/crawler/{crawl}/{page}')->whereIn('page', ['export', 'report', 'compare', 'structure']);
Route::permanentRedirect('ai-assistant', '/ai/shopping-assistant');
Route::permanentRedirect('ai-assistant/conversations/{conversation}', '/ai/shopping-assistant/conversations/{conversation}');
Route::get('videos', IndexHostedVideos::class)->name('videos.index');
Route::get('google-tag-manager', ShowGoogleTagManager::class)->name('google_tag_manager.index');
Route::get('google-tag-manager/connect', ConnectGoogleTagManager::class)->name('google_tag_manager.connect');
Route::get('{website}/webpages/{webpage}/workshop/preview', [ShowWebpageWorkshopPreview::class, 'inWebsite'])->name('webpage.preview');
Route::get('{website}/webpages/{webpage}/website/preview', ShowWebsitePreview::class)->name('preview');
Route::get('banners/{banner}/preview', ShowBannerPreview::class)->name('banner.preview');
Route::get('{website}/announcements/{announcement:ulid}/preview', ShowAnnouncementPreview::class)->name('announcement.preview')->withoutScopedBindings();
Route::get('{website}/footer/preview', ShowFooterPreview::class)->name('footer.preview');
Route::get('{website}/header/preview', ShowHeaderPreview::class)->name('header.preview');
Route::get('{website}/sidebar/preview', ShowSidebarPreview::class)->name('sidebar.preview');
