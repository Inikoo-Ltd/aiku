<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Seo\GenerateSeoContentBrief;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoContentBriefStateEnum;
use App\Enums\Web\Seo\SeoContentSuggestionStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoContentBrief;
use App\Models\Web\SeoContentSuggestion;
use App\Models\Web\SeoSite;
use App\Models\Web\Website;
use App\Services\DataForSeo\DataForSeoClient;
use Illuminate\Support\Arr;
use App\InertiaTable\InertiaTable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Content tab of our own SEO site: the title and meta description suggestions waiting on its
 * webpages, and the content briefs written for its keywords (INI-715). Both edit Aiku webpages, so
 * an external site has no such tab.
 */
class ShowSeoSiteContent extends OrgAction
{
    use WithSeoSiteWorkspace;
    use WithWebAuthorisation;

    private const int BRIEFS = 50;

    private const int SUGGESTIONS = 200;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->internalWebsite($seoSite);
        abort_unless((bool) $seoSite->shop, 404);
        $this->initialisationFromGroup(group(), $request);

        return $seoSite;
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $website = $this->internalWebsite($site);
        $shop    = $site->shop;

        return Inertia::render(
            'Org/Web/SeoSiteContent',
            [
                ...$this->workspaceProps($site, SeoSiteTabsEnum::CONTENT),
                'canEdit'        => $this->canEdit,
                'suggestions'    => fn () => $this->suggestions($website, $shop),
                'content_briefs' => fn () => $this->contentBriefs($site, $shop),
                'options'        => [
                    'countries' => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['value' => $country->code, 'label' => $country->name])->all(),
                    'languages' => Language::orderBy('name')->get(['code', 'name'])->map(fn (Language $language) => ['value' => $language->code, 'label' => $language->name])->all(),
                ],
                'query'          => [
                    'country_code'  => $site->country_code ?? $shop->country?->code,
                    'language_code' => $site->language_code ?? $shop->language?->code,
                ],
            ]
        )->table(fn (InertiaTable $table) => $table->name('content_briefs')
            ->column(key: 'keyword', label: __('Keyword'), canBeHidden: false)
            ->column(key: 'title', label: __('Suggested title'), canBeHidden: false)
            ->column(key: 'typical_words', label: __('Typical length'), tooltip: __('Median length of the ranking pages that could be read'), canBeHidden: false, align: 'right')
            ->column(key: 'written', label: __('Written'), canBeHidden: false)
            ->column(key: 'actions', label: '', canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('content_brief_pages')
                ->column(key: 'position', label: '#', canBeHidden: false)
                ->column(key: 'page', label: __('Page'), canBeHidden: false)
                ->column(key: 'words', label: __('Words'), canBeHidden: false, align: 'right')
                ->column(key: 'headings', label: __('Headings'), tooltip: __('H2 and H3 headings in the content'), canBeHidden: false, align: 'right'));
    }

    /**
     * Title and meta description suggestions waiting on the website's webpages, newest first. Those of
     * a product or family SEO review are worked on in Catalogue.
     */
    private function suggestions(Website $website, Shop $shop): array
    {
        return SeoContentSuggestion::query()
            ->join('webpages', 'webpages.id', '=', 'seo_content_suggestions.webpage_id')
            ->where('seo_content_suggestions.website_id', $website->id)
            ->whereNot('seo_content_suggestions.reason', SeoContentSuggestion::REASON_SEO_REVIEW)
            ->where('seo_content_suggestions.state', SeoContentSuggestionStateEnum::PENDING)
            ->latest('seo_content_suggestions.created_at')
            ->limit(self::SUGGESTIONS)
            ->get(['seo_content_suggestions.*', 'webpages.code as webpage_code', 'webpages.slug as webpage_slug', 'webpages.url as webpage_url'])
            ->map(fn (SeoContentSuggestion $suggestion) => [
                'id'            => $suggestion->id,
                'field'         => $suggestion->field,
                'current_value' => $suggestion->current_value,
                'suggestion'    => $suggestion->suggestion,
                'reason'        => $suggestion->reason,
                'created_at'    => $suggestion->created_at?->toDateString(),
                'webpage'       => [
                    'code'  => $suggestion->getAttribute('webpage_code'),
                    'url'   => $suggestion->getAttribute('webpage_url'),
                    'route' => [
                        'name'       => 'grp.org.shops.show.web.webpages.show',
                        'parameters' => [$shop->organisation->slug, $shop->slug, $website->slug, $suggestion->getAttribute('webpage_slug')],
                    ],
                ],
                'accept_route'  => ['name' => 'grp.models.seo_content_suggestion.accept', 'parameters' => [$suggestion->id]],
                'dismiss_route' => ['name' => 'grp.models.seo_content_suggestion.dismiss', 'parameters' => [$suggestion->id]],
            ])
            ->all();
    }

    private function contentBriefs(SeoSite $site, Shop $shop): array
    {
        return [
            'results'      => GenerateSeoContentBrief::RESULTS,
            'isConfigured' => DataForSeoClient::make() !== null,
            'storeRoute'   => $this->canEdit ? [
                'name'       => 'grp.models.group.seo_site.content_brief.store',
                'parameters' => [$site->id],
            ] : null,
            'briefs'       => $shop->seoContentBriefs()
                ->with('requestedBy:id,contact_name,username')
                ->latest('created_at')
                ->limit(self::BRIEFS)
                ->get()
                ->map(fn (SeoContentBrief $brief) => [
                    'id'            => $brief->id,
                    'keyword'       => $brief->keyword,
                    'country_code'  => $brief->country_code,
                    'language_code' => $brief->language_code,
                    'state'         => $brief->state === SeoContentBriefStateEnum::PENDING && !$brief->isBeingWritten() ? SeoContentBriefStateEnum::FAILED->value : $brief->state->value,
                    'error'         => $brief->state === SeoContentBriefStateEnum::PENDING && !$brief->isBeingWritten() ? __('The brief was not finished. Write it again.') : $brief->error,
                    'title'         => Arr::get($brief->brief ?? [], 'title'),
                    'pages_read'    => Arr::get($brief->stats ?? [], 'pages_read'),
                    'median_words'  => Arr::get($brief->stats ?? [], 'median_words'),
                    'requested_by'  => $brief->requestedBy?->contact_name ?? $brief->requestedBy?->username,
                    'created_at'    => $brief->created_at?->toIso8601String(),
                    'show_route'    => ['name' => 'grp.json.seo_content_brief.show', 'parameters' => [$brief->id]],
                    'retry_route'   => $this->canEdit ? ['name' => 'grp.models.seo_content_brief.retry', 'parameters' => [$brief->id]] : null,
                    'delete_route'  => $this->canEdit ? ['name' => 'grp.models.seo_content_brief.delete', 'parameters' => [$brief->id]] : null,
                ])
                ->all(),
        ];
    }
}
