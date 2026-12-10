<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 19 Oct 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Models\Web\SeoKeywordTag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreSeoKeywordTag extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @param  array{name: string}  $modelData
     */
    public function handle(SeoSite $site, array $modelData): SeoKeywordTag
    {
        return $site->keywordTags()->create([...$modelData, 'shop_id' => $site->shop_id]);
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($this->has('name')) {
            $this->set('name', trim(preg_replace('/\s+/u', ' ', (string) $this->get('name'))));
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:64', Rule::unique('seo_keyword_tags', 'name')->where('seo_site_id', $this->site->id)],
        ];
    }

    public function asController(SeoSite $seoSite, ActionRequest $request): SeoKeywordTag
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
