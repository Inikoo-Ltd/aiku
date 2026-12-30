<?php

namespace App\Actions\Web\Announcement\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebAuthorisation;
use App\Actions\Traits\WithMobileCheck;
use App\Models\Web\Announcement;
use App\Models\Web\Website;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowAnnouncementPreview extends OrgAction
{
    use WithWebAuthorisation;
    use WithMobileCheck;

    public function asController(Website $website, Announcement $announcement, ActionRequest $request): Announcement
    {
        abort_unless($announcement->website_id === $website->id, 404);
        $this->initialisationFromShop($website->shop, $request);

        return $announcement;
    }

    public function htmlResponse(Announcement $announcement): Response
    {
        $draft = $announcement->unpublishedSnapshot;

        return Inertia::render(
            'Web/PreviewAnnouncement',
            [
                'announcement'    => [
                    'ulid'                 => $announcement->ulid,
                    'template_code'        => $announcement->template_code,
                    'fields'               => Arr::get($draft?->layout, 'fields'),
                    'container_properties' => Arr::get($draft?->layout, 'container_properties'),
                    'settings'             => Arr::get($draft?->layout, 'settings'),
                ],
                'layout'          => Arr::get($announcement->website->published_layout, 'theme'),
                'draft_checksums' => ['announcement' => $this->draftChecksum($draft)],
            ]
        );
    }
}
