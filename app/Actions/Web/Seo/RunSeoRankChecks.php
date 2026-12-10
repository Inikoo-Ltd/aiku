<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Web\Seo;

use App\Actions\OrgAction;
use App\Models\Web\SeoSite;
use App\Services\DataForSeo\DataForSeoException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * Runs the rank tracking jobs for one SEO site at once instead of waiting for the scheduler, so the
 * flow can be tried locally. Only routed in the local environment: on a server every press would
 * spend DataForSEO credit outside the planned schedule.
 */
class RunSeoRankChecks extends OrgAction
{
    use WithSeoSiteAuthorisation;

    /**
     * @return array{refreshed: int, posted: int, collected: int}
     * @throws ValidationException
     */
    public function handle(SeoSite $site): array
    {
        try {
            return [
                'refreshed' => RefreshTrackedKeywordVolumes::run($site),
                'posted'    => PostSerpTasks::run($site),
                'collected' => CollectSerpTasks::run(),
            ];
        } catch (DataForSeoException $e) {
            throw ValidationException::withMessages(['checks' => $e->getMessage()]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function asController(SeoSite $seoSite, ActionRequest $request): array
    {
        abort_unless(app()->environment('local'), 404);

        $this->site = $seoSite;
        $this->initialisationFromGroup($seoSite->group, $request);

        return $this->handle($seoSite);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
