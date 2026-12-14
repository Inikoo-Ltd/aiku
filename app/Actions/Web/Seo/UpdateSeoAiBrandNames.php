<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * The names an AI answer may call the SEO site by ("AW Gifts", "AWGifts"), kept on the site (INI-713).
 * The answers already stored keep what was found when they came in.
 */
class UpdateSeoAiBrandNames extends OrgAction
{
    use WithSeoSiteAuthorisation;

    public const int MAX_NAMES = 10;

    /**
     * @param  array<int, string>  $names
     */
    /**
     * An empty list goes back to the default names (StoreSeoAiAnswer::brandNames).
     */
    public function handle(SeoSite $site, array $names): SeoSite
    {
        $names = collect($names)->map(fn (string $name) => trim($name))->filter()->unique(fn (string $name) => mb_strtolower($name))->values()->all();
        $site->update(['ai_brand_names' => $names ?: null]);

        return $site;
    }

    public function rules(): array
    {
        return [
            'names'   => ['present', 'array', 'max:'.self::MAX_NAMES],
            'names.*' => ['string', 'min:2', 'max:64'],
        ];
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite, $this->validatedData['names']);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
