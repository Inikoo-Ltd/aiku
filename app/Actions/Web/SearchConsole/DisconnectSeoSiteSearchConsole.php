<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\SearchConsole;

use App\Actions\OrgAction;
use App\Actions\Web\Seo\WithSeoSiteAuthorisation;
use App\Models\Web\SeoSite;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * Disconnect (INI-759): Aiku stops reading the Search Console property of an SEO site without a website of ours.
 * The data already fetched is kept.
 */
class DisconnectSeoSiteSearchConsole extends OrgAction
{
    use WithSeoSiteAuthorisation;

    public function handle(SeoSite $site): void
    {
        abort_if((bool) $site->website_id, 404);
        $site->update(['search_console_site_url' => null]);
    }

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
            'title'       => __('Search Console disconnected'),
            'description' => __('The data already fetched is kept.'),
        ]);
    }
}
