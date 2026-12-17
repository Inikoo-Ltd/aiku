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
 * Disconnect GA4 (INI-760): Aiku stops reading the property of an SEO site without a website of ours. The data
 * already fetched is kept.
 */
class DisconnectSeoSiteGa4 extends OrgAction
{
    use WithSeoSiteAuthorisation;

    public function handle(SeoSite $site): void
    {
        abort_if((bool) $site->website_id, 404);
        $site->update(['ga4_property' => null]);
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
            'title'       => __('GA4 disconnected'),
            'description' => __('The data already fetched is kept.'),
        ]);
    }
}
