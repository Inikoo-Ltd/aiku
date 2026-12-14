<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Web\Seo\GetSeoAiVisibility;
use App\Actions\Web\Seo\StoreSeoAiAnswer;
use App\Actions\Web\Seo\UpdateSeoAiBrandNames;
use App\Enums\UI\Web\SeoAiVisibilityTabsEnum;
use App\Enums\UI\Web\SeoSiteTabsEnum;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use Closure;
use App\InertiaTable\InertiaTable;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowSeoSiteAiVisibility extends OrgAction
{
    use WithWebAuthorisation;

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request)->withTab(SeoAiVisibilityTabsEnum::values());

        return $seoSite;
    }

    private function prompts(SeoSite $site): array
    {
        return [
            'prompts'          => GetSeoAiVisibility::make()->prompts($site),
            'days'             => GetSeoAiVisibility::DAYS,
            'isScheduled'      => $site->ownership === SeoSiteOwnershipEnum::INTERNAL,
            'brandNames'       => StoreSeoAiAnswer::brandNames($site),
            'maxBrandNames'    => UpdateSeoAiBrandNames::MAX_NAMES,
            'brandNamesRoute'  => [
                'name'       => 'grp.models.group.seo_site.ai_brand_names.update',
                'parameters' => [$site->id],
                'method'     => 'patch',
            ],
            'storeRoute'       => [
                'name'       => 'grp.models.group.seo_site.ai_prompt.store',
                'parameters' => [$site->id],
            ],
            'defaults'         => [
                'country_code'  => $site->country_code ?? $site->shop?->country?->code,
                'language_code' => $site->language_code ?? $site->shop?->language?->code,
            ],
            'options'          => [
                'countries' => Country::orderBy('name')->get(['code', 'name'])->map(fn (Country $country) => ['value' => $country->code, 'label' => $country->name])->all(),
                'languages' => Language::orderBy('name')->get(['code', 'name'])->map(fn (Language $language) => ['value' => $language->code, 'label' => $language->name])->all(),
            ],
        ];
    }

    private function tabProp(SeoAiVisibilityTabsEnum $tab, Closure $resolver): mixed
    {
        return $this->tab === $tab->value ? $resolver : Inertia::optional($resolver);
    }

    public function htmlResponse(SeoSite $site, ActionRequest $request): Response
    {
        $title = __('AI visibility');

        return Inertia::render(
            'Org/Web/SeoSiteAiVisibility',
            [
                'breadcrumbs'  => ShowSeoSiteOverview::make()->getBreadcrumbs($site),
                'title'        => $site->domain.' · '.$title,
                'pageHead'     => [
                    'title' => $site->domain,
                    'model' => __('SEO site'),
                    'icon'  => ['icon' => ['fal', 'fa-globe'], 'title' => __('SEO site')],
                ],
                'site'         => ShowSeoSiteOverview::make()->siteHeader($site),
                'workspace'    => SeoSiteTabsEnum::workspace($site, SeoSiteTabsEnum::AI_VISIBILITY),
                'tabs'         => [
                    'current'    => $this->tab,
                    'navigation' => SeoAiVisibilityTabsEnum::navigation(),
                ],
                'canEdit'      => $this->canEdit,
                'isConfigured' => DataForSeoClient::make() !== null,
                'runRoute'     => $this->canEdit ? [
                    'name'       => 'grp.models.group.seo_site.ai_visibility_run.store',
                    'parameters' => [$site->id],
                ] : null,

                SeoAiVisibilityTabsEnum::OVERVIEW->value => $this->tabProp(
                    SeoAiVisibilityTabsEnum::OVERVIEW,
                    fn () => GetSeoAiVisibility::make()->overview($site)
                ),

                SeoAiVisibilityTabsEnum::PROMPTS->value => $this->tabProp(
                    SeoAiVisibilityTabsEnum::PROMPTS,
                    fn () => $this->prompts($site)
                ),

                SeoAiVisibilityTabsEnum::CITED_PAGES->value => $this->tabProp(
                    SeoAiVisibilityTabsEnum::CITED_PAGES,
                    fn () => GetSeoAiVisibility::make()->citedPages($site)
                ),
            ]
        )->table(fn (InertiaTable $table) => $table->name('ai_prompts')
            ->column(key: 'prompt', label: __('Prompt'), canBeHidden: false)
            ->column(key: 'latest', label: __('Last answer'), canBeHidden: false)
            ->column(key: 'is_mentioned', label: __('Brand named'), canBeHidden: false, align: 'center')
            ->column(key: 'is_cited', label: __('Cited'), canBeHidden: false, align: 'center')
            ->column(key: 'competitors', label: __('Competitors named'), canBeHidden: false)
            ->column(key: 'named', label: __('Named, :days days', ['days' => GetSeoAiVisibility::DAYS]), tooltip: __('Answers naming us out of the answers of the last :days days', ['days' => GetSeoAiVisibility::DAYS]), canBeHidden: false, align: 'right')
            ->column(key: 'is_active', label: __('Active'), canBeHidden: false, align: 'center')
            ->column(key: 'actions', label: '', canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('ai_cited_pages')
                ->column(key: 'page', label: __('Page'), canBeHidden: false)
                ->column(key: 'prompts', label: __('Prompts'), canBeHidden: false, align: 'right')
                ->column(key: 'citations', label: __('Citations'), tooltip: __('Times cited, counting every weekly answer'), canBeHidden: false, align: 'right')
                ->column(key: 'best_position', label: __('Best place'), tooltip: __('Best place among the sources of an answer. 1 is the first source.'), canBeHidden: false, align: 'right')
                ->column(key: 'last_cited', label: __('Last cited'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('ai_cited_domains')
                ->column(key: 'domain', label: __('Website'), canBeHidden: false)
                ->column(key: 'prompts', label: __('Prompts'), canBeHidden: false, align: 'right')
                ->column(key: 'citations', label: __('Citations'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('ai_share_of_voice')
                ->column(key: 'brand', label: __('Brand'), canBeHidden: false)
                ->column(key: 'mention_rate', label: __('Brand named'), tooltip: __('Answers that write one of the brand names or link to the website'), canBeHidden: false)
                ->column(key: 'citation_rate', label: __('Cited'), tooltip: __('Answers that cite a page of the website as a source'), canBeHidden: false, align: 'right')
                ->column(key: 'brand_position', label: __('Place in the list'), tooltip: __('Average place in the list an answer gives (its numbered suppliers or headings), when the brand is in it. 1 is the first entry.'), canBeHidden: false, align: 'right'))
            ->table(fn (InertiaTable $table) => $table->name('ai_llm_mentions')
                ->column(key: 'domain', label: __('Domain'), canBeHidden: false)
                ->column(key: 'mentions', label: __('Mentions'), tooltip: __('Answers mentioning the domain'), canBeHidden: false, align: 'right')
                ->column(key: 'share', label: __('Share of total'), tooltip: __('Share of the mentions of all the domains here'), canBeHidden: false, align: 'right')
                ->column(key: 'ai_search_volume', label: __('AI search volume'), tooltip: __('Estimated monthly searches behind the answers that mention the domain'), canBeHidden: false, align: 'right'));
    }
}
