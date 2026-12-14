<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Helpers\HostedVideo;
use App\Models\Web\Webpage;
use Illuminate\Http\RedirectResponse;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5255: the title and the text shown under a video. The blog pages that show the video are rewritten with
 * them, so a website never keeps an old description.
 */
class UpdateHostedVideo extends OrgAction
{
    use WithActionUpdate;

    public function handle(HostedVideo $hostedVideo, array $modelData): HostedVideo
    {
        $hostedVideo = $this->update($hostedVideo, $modelData);

        if ($hostedVideo->wasChanged(['title', 'description'])) {
            $hostedVideo->webpages()
                ->where('state', WebpageStateEnum::LIVE)
                ->with('website')
                ->get()
                ->each(fn (Webpage $webpage) => PublishHostedVideoOnWebsite::make()->action($hostedVideo, $webpage->website));
        }

        return $hostedVideo;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo(['group-webmaster.edit', 'group-webmaster.media-edit']);
    }

    public function rules(): array
    {
        return [
            'title'       => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    public function action(HostedVideo $hostedVideo, array $modelData): HostedVideo
    {
        $this->asAction = true;
        $this->initialisationFromGroup(group(), $modelData);

        return $this->handle($hostedVideo, $this->validatedData);
    }

    public function asController(HostedVideo $hostedVideo, ActionRequest $request): HostedVideo
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($hostedVideo, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
