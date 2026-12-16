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
use Illuminate\Support\Arr;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5255: the title and the text shown under a video. The blog pages that show the video are rewritten with
 * them, so a website never keeps an old description.
 * HELP-5315: one save is one language (English when none is given), and only the live pages of websites in that
 * language are rewritten, so a Slovak edit leaves the German pages as they are.
 */
class UpdateHostedVideo extends OrgAction
{
    use WithActionUpdate;

    public function handle(HostedVideo $hostedVideo, array $modelData): HostedVideo
    {
        $languageCode = Arr::pull($modelData, 'language') ?? HostedVideo::SOURCE_LANGUAGE;
        $textBefore   = $hostedVideo->textIn($languageCode);

        if ($languageCode === HostedVideo::SOURCE_LANGUAGE) {
            $hostedVideo = $this->update($hostedVideo, $modelData);
        } else {
            foreach (['title' => 'title_i8n', 'description' => 'description_i8n'] as $field => $column) {
                if (!array_key_exists($field, $modelData)) {
                    continue;
                }
                if (blank($modelData[$field])) {
                    $hostedVideo->forgetTranslation($column, $languageCode);
                } else {
                    $hostedVideo->setTranslation($column, $languageCode, trim($modelData[$field]));
                }
            }
            $hostedVideo->save();
        }

        if ($hostedVideo->textIn($languageCode) !== $textBefore) {
            $hostedVideo->webpages()
                ->where('state', WebpageStateEnum::LIVE)
                ->with('website.shop.language')
                ->get()
                ->filter(fn (Webpage $webpage) => PublishHostedVideoOnWebsite::languageCode($webpage->website) === $languageCode)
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
            'language'    => ['sometimes', 'string', 'exists:languages,code'],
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
