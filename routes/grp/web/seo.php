<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use App\Actions\Web\Crawl\UI\CompareCrawls;
use App\Actions\Web\Crawl\UI\ExportCrawlReport;
use App\Actions\Web\Crawl\UI\ExportCrawlTab;
use App\Actions\Web\Crawl\UI\IndexSiteCrawls;
use App\Actions\Web\Crawl\UI\ShowCrawl;
use App\Actions\Web\Crawl\UI\ShowCrawlStructure;
use App\Actions\Web\Seo\ExportSeoPortfolio;
use App\Actions\Web\Seo\UI\ExportSeoAuditPdf;
use App\Actions\Web\Seo\UI\ShowSeoApiUsage;
use App\Actions\Web\Seo\UI\ShowSeoPortfolio;
use App\Actions\Web\Seo\ExportSeoTable;
use App\Actions\Web\Crawl\ExportSiteAudit;
use App\Actions\Web\Crawl\UI\IndexSiteAuditIssuePages;
use App\Actions\Web\Crawl\UI\IndexSiteAuditPages;
use App\Actions\Web\Crawl\UI\ShowSiteAudit;
use App\Actions\Web\Seo\UI\ShowSeoSiteAiVisibility;
use App\Actions\Web\Seo\UI\ShowSeoSiteContent;
use App\Actions\Web\Seo\UI\ShowSeoSiteMissingPages;
use App\Actions\Web\Seo\UI\ShowSeoSitePageSpeed;
use App\Actions\Web\Seo\UI\ShowSeoSiteSearchConsole;
use App\Actions\Web\Seo\UI\ShowSeoSiteTraffic;
use App\Actions\Web\Seo\UI\ShowSeoSiteBacklinks;
use App\Actions\Web\Seo\UI\ShowSeoSiteCompetitors;
use App\Actions\Web\Seo\UI\ShowSeoSiteKeywords;
use App\Actions\Web\Seo\UI\ShowSeoSiteOverview;

Route::get('sites', ShowSeoPortfolio::class)->name('sites.index');
Route::get('sites/export', ExportSeoPortfolio::class)->name('sites.export');
Route::get('sites/{seoSite:id}', ShowSeoSiteOverview::class)->name('sites.show');
Route::get('sites/{seoSite:id}/keywords', ShowSeoSiteKeywords::class)->name('sites.keywords');
Route::get('sites/{seoSite:id}/backlinks', ShowSeoSiteBacklinks::class)->name('sites.backlinks');
Route::get('sites/{seoSite:id}/competitors', ShowSeoSiteCompetitors::class)->name('sites.competitors');
Route::get('sites/{seoSite:id}/ai-visibility', ShowSeoSiteAiVisibility::class)->name('sites.ai_visibility');
Route::get('sites/{seoSite:id}/site-audit', ShowSiteAudit::class)->name('sites.site_audit');
Route::get('sites/{seoSite:id}/site-audit/issues/{issueType}', IndexSiteAuditIssuePages::class)->name('sites.site_audit.issue');
Route::get('sites/{seoSite:id}/site-audit/pages', IndexSiteAuditPages::class)->name('sites.site_audit.pages');
Route::get('sites/{seoSite:id}/site-audit/export', ExportSiteAudit::class)->name('sites.site_audit.export');
Route::get('sites/{seoSite:id}/traffic', ShowSeoSiteTraffic::class)->name('sites.traffic');
Route::get('sites/{seoSite:id}/search-console', ShowSeoSiteSearchConsole::class)->name('sites.search_console');
Route::get('sites/{seoSite:id}/page-speed', ShowSeoSitePageSpeed::class)->name('sites.page_speed');
Route::get('sites/{seoSite:id}/missing-pages', ShowSeoSiteMissingPages::class)->name('sites.missing_pages');
Route::get('sites/{seoSite:id}/content', ShowSeoSiteContent::class)->name('sites.content');
Route::get('sites/{seoSite:id}/export/{table}', [ExportSeoTable::class, 'inSite'])->name('sites.export_table');
Route::get('sites/{seoSite:id}/audits/{seoAudit:id}/pdf', ExportSeoAuditPdf::class)->withoutScopedBindings()->name('sites.audit_pdf');
Route::get('api-usage', ShowSeoApiUsage::class)->name('api_usage');
Route::get('crawler', IndexSiteCrawls::class)->name('crawler.index');
Route::get('crawler/{crawl:id}', ShowCrawl::class)->name('crawler.show');
Route::get('crawler/{crawl:id}/export', ExportCrawlTab::class)->name('crawler.export');
Route::get('crawler/{crawl:id}/report', ExportCrawlReport::class)->name('crawler.report');
Route::get('crawler/{crawl:id}/compare', CompareCrawls::class)->name('crawler.compare');
Route::get('crawler/{crawl:id}/structure', ShowCrawlStructure::class)->name('crawler.structure');
