<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoClient;
use App\Services\SeoApi\SeoApiBudget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Fetch data: queues the backlink fetch for one SEO site and its competitors now instead of
 * waiting for the weekly run. A domain already fetched today is skipped, so pressing twice costs
 * nothing, and the link lists of our own website are fetched only when they are due.
 */
class RunSeoBacklinkFetch extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $site): void
    {
        if (!DataForSeoClient::make()) {
            throw ValidationException::withMessages(['fetch' => __('DataForSEO is not set up, so no backlink is fetched.')]);
        }

        if (SeoApiBudget::isReached()) {
            throw ValidationException::withMessages(['fetch' => __('The monthly SEO API budget is spent, so no backlink is fetched.')]);
        }

        FetchBacklinks::dispatch($site);
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): void
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        $this->handle($seoSite);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back()->with('notification', [
            'status'      => 'success',
            'title'       => __('Fetching backlinks'),
            'description' => __('The backlinks of this site and its competitors are being fetched. The new figures appear within a few minutes.'),
        ]);
    }
}
