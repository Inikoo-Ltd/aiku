<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Wed, 07 Oct 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoSite;
use App\Models\Web\SeoCompetitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreSeoCompetitor extends OrgAction
{
    use WithShopPpcPermissions;

    /** Competitors per SEO site (INI-672): at least 3 for a benchmark, at most 5 to keep the audit cost down */
    public const int MAX_COMPETITORS = 5;

    private SeoSite $site;

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || $this->canViewGroupSeo($request->user());
    }

    public function handle(SeoSite $site, array $modelData): SeoCompetitor
    {
        /** @var SeoCompetitor $competitor */
        $competitor = $site->competitors()->create([
            'shop_id'     => $site->shop_id,
            'brand_terms' => SyncSeoSites::brandTerms($modelData['domain']),
            ...$modelData,
        ]);

        return $competitor;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($this->has('domain')) {
            $domain = Str::lower(trim((string) $this->get('domain')));
            $domain = parse_url(str_contains($domain, '://') ? $domain : 'https://'.$domain, PHP_URL_HOST) ?: $domain;

            $this->set('domain', Str::after($domain, 'www.'));
        }
    }

    public function rules(): array
    {
        return [
            'domain' => [
                'required',
                'string',
                'max:255',
                'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/',
                Rule::unique(SeoCompetitor::class, 'domain')->where('seo_site_id', $this->site->id),
                Rule::notIn([$this->site->domain]),
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($this->site->competitors()->count() >= self::MAX_COMPETITORS) {
                        $fail(__('A site has at most :max competitors. Remove one first.', ['max' => self::MAX_COMPETITORS]));
                    }
                },
            ],
            'label'  => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'domain.regex'  => __('Enter a domain such as example.com.'),
            'domain.unique' => __('This competitor is already on the list.'),
            'domain.not_in' => __('This is the site itself.'),
        ];
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoCompetitor
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
