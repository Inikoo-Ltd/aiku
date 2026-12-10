<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Helpers\Country;
use App\Models\Helpers\Language;
use App\Models\Web\SeoAiPrompt;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreSeoAiPrompt extends OrgAction
{
    use WithSeoSiteAuthorisation;

    public function handle(SeoSite $site, array $modelData): SeoAiPrompt
    {
        /** @var SeoAiPrompt $prompt */
        $prompt = $site->aiPrompts()->create(['shop_id' => $site->shop_id, ...$modelData]);

        return $prompt;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($this->has('prompt')) {
            $this->set('prompt', trim(preg_replace('/\s+/u', ' ', (string) $this->get('prompt'))));
        }

        if ($this->has('country_code')) {
            $this->set('country_code', strtoupper((string) $this->get('country_code')));
        }

        if ($this->has('language_code')) {
            $this->set('language_code', strtolower((string) $this->get('language_code')));
        }
    }

    public function rules(): array
    {
        return [
            'prompt'        => [
                'required',
                'string',
                'min:10',
                'max:500',
                Rule::unique(SeoAiPrompt::class, 'prompt')->where(fn ($query) => $query
                    ->where('seo_site_id', $this->site->id)
                    ->where('country_code', $this->get('country_code'))
                    ->where('language_code', $this->get('language_code'))),
            ],
            'country_code'  => ['required', 'string', Rule::exists(Country::class, 'code')],
            'language_code' => ['required', 'string', Rule::exists(Language::class, 'code')],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'prompt.unique' => __('This prompt is already asked for that country and language.'),
        ];
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoAiPrompt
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
