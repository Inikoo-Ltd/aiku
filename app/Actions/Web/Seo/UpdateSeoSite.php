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
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The SEO team changes an SEO site's labels and brand terms (INI-674, INI-675). The status of our own
 * sites follows their website (SyncSeoSites), so only external sites change status and plan here.
 */
class UpdateSeoSite extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $this->canViewGroupSeo($request->user());
    }

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $seoSite, array $modelData): SeoSite
    {
        if ($seoSite->ownership === SeoSiteOwnershipEnum::INTERNAL && Arr::hasAny($modelData, ['status', 'plan'])) {
            throw ValidationException::withMessages(['status' => __('Our own sites follow their website; only their brand terms can change.')]);
        }

        $seoSite->update($modelData);

        return $seoSite;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($this->has('brand_terms')) {
            $terms = is_array($this->get('brand_terms')) ? $this->get('brand_terms') : explode(',', (string) $this->get('brand_terms'));

            $this->set('brand_terms', collect($terms)->map(fn ($term) => Str::lower(trim((string) $term)))->filter()->unique()->values()->all());
        }
    }

    public function rules(): array
    {
        return [
            'status'        => ['sometimes', Rule::enum(SeoSiteStatusEnum::class)],
            'plan'          => ['sometimes', Rule::enum(SeoSitePlanEnum::class)],
            'brand_terms'   => ['sometimes', 'array', 'max:20'],
            'brand_terms.*' => ['string', 'max:100'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($seoSite, $this->validatedData);
    }

    /**
     * @throws ValidationException
     */
    public function action(SeoSite $seoSite, array $modelData): SeoSite
    {
        $this->asAction = true;
        $this->initialisationFromGroup($seoSite->group, $modelData);

        return $this->handle($seoSite, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
