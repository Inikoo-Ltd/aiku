<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Enums\Web\Seo\SeoSiteOwnershipEnum;
use App\Enums\Web\Seo\SeoSitePlanEnum;
use App\Enums\Web\Seo\SeoSiteStatusEnum;
use App\Models\SysAdmin\Group;
use App\Models\Web\SeoSite;
use App\Services\SiteAudit\PublicHost;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * An external website the SEO team audits: a client, a prospect or a competitor (INI-674).
 * Our own sites are created by SyncSeoSites.
 */
class StoreSeoSite extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewGroupSeo($request->user());
    }

    public function handle(Group $group, array $modelData): SeoSite
    {
        return SeoSite::create([
            'group_id'    => $group->id,
            'ownership'   => SeoSiteOwnershipEnum::EXTERNAL,
            'brand_terms' => SyncSeoSites::brandTerms($modelData['domain']),
            ...$modelData,
        ]);
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($this->has('domain')) {
            $this->set('domain', StoreSerpResult::normaliseDomain((string) $this->get('domain')));
        }

        if ($this->has('country_code')) {
            $this->set('country_code', strtoupper(trim((string) $this->get('country_code'))));
        }

        if ($this->has('language_code')) {
            $this->set('language_code', strtolower(trim((string) $this->get('language_code'))));
        }
    }

    public function rules(): array
    {
        return [
            'domain'        => [
                'required',
                'string',
                'max:255',
                'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/',
                Rule::unique(SeoSite::class, 'domain')->where('group_id', $this->group->id)->where('country_code', $this->get('country_code')),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && SeoSite::where('group_id', $this->group->id)->where('domain', $value)->where('ownership', SeoSiteOwnershipEnum::INTERNAL)->exists()) {
                        $fail(__('This domain is one of our own websites, already an internal SEO site.'));
                    }
                },
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && !PublicHost::allows('https://'.$value)) {
                        $fail(__('This domain points to a private network address, not a public website.'));
                    }
                },
            ],
            'country_code'  => ['required', 'string', 'size:2', Rule::exists('countries', 'code')],
            'language_code' => ['required', 'string', 'between:2,8', Rule::exists('languages', 'code')],
            'status'        => ['required', Rule::enum(SeoSiteStatusEnum::class)],
            'plan'          => ['required', Rule::enum(SeoSitePlanEnum::class)],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'domain.regex'  => __('Enter a domain such as example.com.'),
            'domain.unique' => __('This website is already an SEO site for that country.'),
        ];
    }

    public function asController(ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle(group(), $this->validatedData);
    }

    public function action(Group $group, array $modelData): SeoSite
    {
        $this->asAction = true;
        $this->initialisationFromGroup($group, $modelData);

        return $this->handle($group, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
