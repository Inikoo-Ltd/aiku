<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Enums\UI\Web;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Web\SeoSite;
use Illuminate\Support\Facades\Route;

/**
 * The tabs of the workspace of an SEO site (INI-709). Each tab is its own page; a tab shows once its
 * route exists (the modules move in INI-710 to INI-715), and internal-only tabs only show for our
 * sites with a website in Aiku: external sites and the group domains outside Aiku have no such data.
 */
enum SeoSiteTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case OVERVIEW       = 'overview';
    case KEYWORDS       = 'keywords';
    case BACKLINKS      = 'backlinks';
    case COMPETITORS    = 'competitors';
    case AI_VISIBILITY  = 'ai_visibility';
    case SITE_AUDIT     = 'site_audit';
    case TRAFFIC        = 'traffic';
    case SEARCH_CONSOLE = 'search_console';
    case PAGE_SPEED     = 'page_speed';
    case MISSING_PAGES  = 'missing_pages';
    case CONTENT        = 'content';

    public function blueprint(): array
    {
        return match ($this) {
            self::OVERVIEW       => ['title' => __('Overview'), 'icon' => 'fal fa-tachometer-alt-fast', 'tooltip' => __('The latest audit: scores, figures, keywords and competitors')],
            self::KEYWORDS       => ['title' => __('Keywords'), 'icon' => 'fal fa-key', 'tooltip' => __('Keyword research and tracked keywords')],
            self::BACKLINKS      => ['title' => __('Backlinks'), 'icon' => 'fal fa-link', 'tooltip' => __('Backlinks and referring domains')],
            self::COMPETITORS    => ['title' => __('Competitors'), 'icon' => 'fal fa-users', 'tooltip' => __('The competitors the site is compared with')],
            self::AI_VISIBILITY  => ['title' => __('AI visibility'), 'icon' => 'fal fa-robot', 'tooltip' => __('How AI answers mention the site')],
            self::SITE_AUDIT     => ['title' => __('Site audit'), 'icon' => 'fal fa-spider', 'tooltip' => __('Issues and pages of the latest audit crawl')],
            self::TRAFFIC        => ['title' => __('Traffic'), 'icon' => 'fal fa-chart-line', 'tooltip' => __('Visitors, page views, journeys and conversions of our website')],
            self::SEARCH_CONSOLE => ['title' => __('Search Console'), 'icon' => 'fab fa-google', 'tooltip' => __('Google Search clicks, impressions and positions')],
            self::PAGE_SPEED     => ['title' => __('Page speed'), 'icon' => 'fal fa-tachometer-alt', 'tooltip' => __('Core Web Vitals of our real visitors')],
            self::MISSING_PAGES  => ['title' => __('Missing pages'), 'icon' => 'fal fa-unlink', 'tooltip' => __('Paths visitors opened that have no page (404)')],
            self::CONTENT        => ['title' => __('Content'), 'icon' => 'fal fa-pen-fancy', 'tooltip' => __('Content suggestions and briefs for our webpages')],
        };
    }

    public function routeName(): string
    {
        return $this === self::OVERVIEW ? 'grp.seo.sites.show' : 'grp.seo.sites.'.$this->value;
    }

    /**
     * Tabs that need our own website data: traffic, visitors, our webpages. Search Console works for any site, its
     * property connected with Check access when there is no website of ours (INI-759).
     */
    public function isInternalOnly(): bool
    {
        return in_array($this, [self::TRAFFIC, self::PAGE_SPEED, self::MISSING_PAGES, self::CONTENT], true);
    }

    public function isAvailableFor(SeoSite $site): bool
    {
        return Route::has($this->routeName()) && (!$this->isInternalOnly() || ($site->ownership === SeoSiteOwnershipEnum::INTERNAL && $site->website_id));
    }

    /**
     * The tabs of a site's workspace, with the page each one opens.
     *
     * @return array{current: string, navigation: array<string, array<string, mixed>>, routes: array<string, array{name: string, parameters: array<int, int>}>}
     */
    public static function workspace(SeoSite $site, self $current): array
    {
        $tabs = collect(self::cases())->filter(fn (self $tab) => $tab->isAvailableFor($site));

        return [
            'current'    => $current->value,
            'navigation' => $tabs->mapWithKeys(fn (self $tab) => [$tab->value => $tab->blueprint()])->all(),
            'routes'     => $tabs->mapWithKeys(fn (self $tab) => [$tab->value => ['name' => $tab->routeName(), 'parameters' => [$site->id]]])->all(),
        ];
    }
}
