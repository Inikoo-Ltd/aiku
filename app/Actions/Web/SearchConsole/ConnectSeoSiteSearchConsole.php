<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\SearchConsole;

use App\Actions\OrgAction;
use App\Actions\Web\Seo\WithSeoSiteAuthorisation;
use App\Models\Web\SeoSite;
use App\Services\SearchConsole\SearchConsoleClient;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Check access (INI-759): finds the Search Console property of an SEO site without a website of ours among those
 * the group's service account was added to, saves it and fetches its data.
 */
class ConnectSeoSiteSearchConsole extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(SeoSite $site): SeoSite
    {
        abort_if((bool) $site->website_id, 404);

        if (!SearchConsoleClient::serviceAccountEmail($site)) {
            throw ValidationException::withMessages(['search_console' => __('No Google service account is set up on this installation.')]);
        }

        try {
            $siteUrl = SearchConsoleClient::findSeoSiteUrl($site);
        } catch (GoogleServiceException $e) {
            throw ValidationException::withMessages(['search_console' => __('Google refused: :error', ['error' => Arr::get($e->getErrors(), '0.message', $e->getMessage())])]);
        }

        if (!$siteUrl) {
            throw ValidationException::withMessages(['search_console' => __('Our account cannot see a Search Console property of :domain yet. Add it as a user on the property, then check again.', ['domain' => $site->domain])]);
        }

        $site->update(['search_console_site_url' => $siteUrl]);
        FetchSeoSiteSearchConsole::dispatch($site);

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
            'title'       => __('Search Console connected'),
            'description' => __(':property is connected. The last 16 months are being fetched.', ['property' => $site->search_console_site_url]),
        ]);
    }
}
