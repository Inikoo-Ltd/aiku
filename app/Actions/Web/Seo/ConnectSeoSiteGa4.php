<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Services\SearchConsole\SearchConsoleClient;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Check access for GA4 (INI-760): lists the GA4 properties the group's service account was added to, with the domain's
 * own marked, for the user to pick the one of an SEO site without a website of ours; the pick is saved only when the
 * account can still read it, and its data is fetched.
 */
class ConnectSeoSiteGa4 extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @return array<int, array{property: string, name: string, account: string, hosts: array<int, string>, matches_domain: bool}> the properties to pick from, empty once connected
     *
     * @throws ValidationException
     */
    public function handle(SeoSite $site, ?string $property = null): array
    {
        abort_if((bool) $site->website_id, 404);

        if (!SearchConsoleClient::serviceAccountEmail($site)) {
            throw ValidationException::withMessages(['ga4' => __('No Google service account is set up on this installation.')]);
        }

        try {
            $properties = ListSeoSiteGa4Properties::run($site);
        } catch (GoogleServiceException $e) {
            throw ValidationException::withMessages(['ga4' => __('Google refused: :error', ['error' => Arr::get($e->getErrors(), '0.message', $e->getMessage())])]);
        }

        if (!$properties) {
            throw ValidationException::withMessages(['ga4' => __('Our account cannot see any GA4 property yet. Add it as a Viewer on the property of :domain, then check again.', ['domain' => $site->domain])]);
        }

        if (!$property) {
            return $properties;
        }

        if (!in_array($property, array_column($properties, 'property'), true)) {
            throw ValidationException::withMessages(['ga4' => __('Our account cannot read this property any more. Check access again.')]);
        }

        $site->update(['ga4_property' => $property]);
        FetchSeoSiteGa4::dispatch($site);

        return [];
    }

    public function rules(): array
    {
        return [
            'property' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): array
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite, Arr::get($this->validatedData, 'property'));
    }

    public function htmlResponse(array $properties): RedirectResponse
    {
        if ($properties) {
            return back()->with('ga4_properties', $properties);
        }

        return back()->with('notification', [
            'status'      => 'success',
            'title'       => __('GA4 connected'),
            'description' => __(':property is connected. The last 16 months are being fetched.', ['property' => $this->site->ga4_property]),
        ]);
    }

    public function jsonResponse(array $properties): array
    {
        return ['properties' => $properties];
    }
}
