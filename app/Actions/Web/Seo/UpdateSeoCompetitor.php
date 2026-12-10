<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoCompetitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;

/**
 * The SEO team renames a competitor or edits its brand terms (INI-710): keywords holding them are
 * left out of the competitor's non-brand traffic in the Visibility benchmark (INI-672).
 */
class UpdateSeoCompetitor extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || $this->canViewGroupSeo($request->user());
    }

    public function handle(SeoCompetitor $competitor, array $modelData): SeoCompetitor
    {
        $competitor->update($modelData);

        return $competitor;
    }

    /**
     * Brand terms are typed comma separated, like those of an SEO site (UpdateSeoSite).
     */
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
            'label'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_terms'   => ['sometimes', 'array', 'max:20'],
            'brand_terms.*' => ['string', 'max:100'],
        ];
    }

    public function asController(SeoCompetitor $seoCompetitor, ActionRequest $request): SeoCompetitor
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($seoCompetitor, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
