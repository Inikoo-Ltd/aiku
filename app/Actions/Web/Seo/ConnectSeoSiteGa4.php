<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Services\GoogleAnalytics\Ga4Client;
use App\Services\SearchConsole\SearchConsoleClient;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Check access for GA4 (INI-760): finds the property with a web stream on the domain of an SEO site without a website
 * of ours among those the group's service account was added to, saves it and fetches its data.
 */
class ConnectSeoSiteGa4 extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $site): SeoSite
    {
        abort_if((bool) $site->website_id, 404);

        if (!SearchConsoleClient::serviceAccountEmail($site)) {
            throw ValidationException::withMessages(['ga4' => __('No Google service account is set up on this installation.')]);
        }

        try {
            $property = Ga4Client::findProperty($site);
        } catch (GoogleServiceException $e) {
            throw ValidationException::withMessages(['ga4' => __('Google refused: :error', ['error' => Arr::get($e->getErrors(), '0.message', $e->getMessage())])]);
        }

        if (!$property) {
            throw ValidationException::withMessages(['ga4' => __('Our account cannot see a GA4 property with a web stream on :domain yet. Add it as a Viewer on the property, then check again.', ['domain' => $site->domain])]);
        }

        $site->update(['ga4_property' => $property]);
        FetchSeoSiteGa4::dispatch($site);

        return $site;
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): SeoSite
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite);
    }

    public function htmlResponse(SeoSite $site): RedirectResponse
    {
        return back()->with('notification', [
            'status'      => 'success',
            'title'       => __('GA4 connected'),
            'description' => __(':property is connected. The last 16 months are being fetched.', ['property' => $site->ga4_property]),
        ]);
    }
}
