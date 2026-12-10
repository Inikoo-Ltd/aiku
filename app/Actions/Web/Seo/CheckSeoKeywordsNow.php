<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Models\Web\SeoTrackedKeyword;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Check now: queues a Google check for the site's active tracked keywords, or for the ones chosen,
 * without waiting for the schedule. The results are collected by the scheduler within minutes to an
 * hour. Each check is billed and counts against the SEO API budget.
 */
class CheckSeoKeywordsNow extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @param  array<int, int>|null  $trackedKeywordIds
     * @throws ValidationException
     */
    public function handle(SeoSite $site, ?array $trackedKeywordIds = null): int
    {
        if (!$site->hasPaidFeatures()) {
            throw ValidationException::withMessages(['checks' => __('Rank tracking is included in the Paid plan.')]);
        }

        try {
            return PostSerpTasks::make()->requested($site, $trackedKeywordIds);
        } catch (DataForSeoException $e) {
            throw ValidationException::withMessages(['checks' => $e->getMessage()]);
        }
    }

    public function rules(): array
    {
        return [
            'tracked_keyword_ids'   => ['sometimes', 'array', 'min:1'],
            'tracked_keyword_ids.*' => ['integer', Rule::exists(SeoTrackedKeyword::class, 'id')->where('seo_site_id', $this->site->id)],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): int
    {
        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite, $this->validatedData['tracked_keyword_ids'] ?? null);
    }

    public function htmlResponse(int $posted): RedirectResponse
    {
        if (!$posted) {
            return back()->with('notification', [
                'status'      => 'error',
                'title'       => __('No keyword was checked'),
                'description' => __('The keywords were checked today or are waiting for their result, the website is not live, the site is not on the Paid plan, or DataForSEO is not set up.'),
            ]);
        }

        return back()->with('notification', [
            'status'      => 'success',
            'title'       => __('Checking :count keywords in Google', ['count' => $posted]),
            'description' => __('The positions appear in the Rankings tab within minutes to an hour.'),
        ]);
    }
}
