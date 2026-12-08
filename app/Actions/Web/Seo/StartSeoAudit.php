<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The Run audit button of the SEO dashboard (INI-685): checks the budget, then runs the audit in the background.
 */
class StartSeoAudit extends OrgAction
{
    use WithShopPpcPermissions;

    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewGroupSeo($request->user());
    }

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $seoSite, ActionRequest $request): void
    {
        if (!DataForSeoClient::make()) {
            throw ValidationException::withMessages(['audit' => __('DataForSEO is not set up, so no audit can run.')]);
        }

        if (SeoApiBudget::isReached()) {
            throw ValidationException::withMessages(['audit' => __('The monthly SEO API budget is spent, so no audit can run until next month or until the budget is raised.')]);
        }

        RunSeoAudit::dispatch($seoSite, $request->user());
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): void
    {
        $this->initialisationFromGroup(group(), $request);

        $this->handle($seoSite, $request);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
