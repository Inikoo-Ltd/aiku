<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Thu, 25 Apr 2024 16:56:22 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage\UI;

use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\WithMobileCheck;
use App\Actions\OrgAction;
use App\Actions\Web\Website\GetWebsiteWorkshopFooter;
use App\Models\Web\Website;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Illuminate\Support\Arr;

class ShowFooterPreview extends OrgAction
{
    use AsAction;
    use WithWebAuthorisation;
    use WithMobileCheck;

    public function handle(Website $website): Website
    {
        return $website;
    }

    public function htmlResponse(Website $website, ActionRequest $request): Response
    {
        return Inertia::render(
            'Web/PreviewWorkshop',
            [
                'footer' => GetWebsiteWorkshopFooter::run($website),
                'layout' => Arr::get($website->published_layout, 'theme'),
                'draft_checksums' => ['footer' => $this->draftChecksum($website->unpublishedFooterSnapshot)],
            ]
        );
    }

    public function asController(Website $website, ActionRequest $request): Website
    {
        $this->initialisationFromShop($website->shop, $request);

        return $website;
    }
}
