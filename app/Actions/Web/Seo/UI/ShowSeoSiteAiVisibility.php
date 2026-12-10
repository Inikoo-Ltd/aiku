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
        );
    }
}
