<?php

namespace App\Actions\Web\Banner\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Models\Web\Banner;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * An empty phone page the banner workshop fills with the slides on screen, because those are what it publishes.
 */
class ShowBannerPreview extends OrgAction
{
    use WithWebAuthorisation;

    public function asController(Banner $banner, ActionRequest $request): Banner
    {
        $this->initialisationFromShop($banner->shop, $request);

        return $banner;
    }

    public function htmlResponse(Banner $banner): Response
    {
        return Inertia::render(
            'Web/PreviewBanner',
            [
                'ratio'  => $banner->ratio,
                'layout' => Arr::get($banner->website?->published_layout, 'theme'),
            ]
        );
    }
}
