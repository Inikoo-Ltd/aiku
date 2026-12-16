<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026 13:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Actions\Helpers\Translations\Translate;
use App\Models\Helpers\HostedVideo;
use App\Models\Helpers\Language;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5315: an AI translation of a video's English title and text for the Edit dialog. Nothing is saved: staff
 * check it, change it if needed and save it as that language.
 */
class TranslateHostedVideoText
{
    use AsAction;

    /**
     * @return array{title: string, description: string|null}
     */
    public function handle(HostedVideo $hostedVideo, Language $language): array
    {
        $english = Language::where('code', HostedVideo::SOURCE_LANGUAGE)->firstOrFail();
        $title   = trim((string) $hostedVideo->title);

        $translatedTitle = trim(Translate::run($title, $english, $language, null, true));
        // the translator hands the English back when it fails, so an unchanged text counts as failed
        if ($title === '' || $translatedTitle === '' || $translatedTitle === $title) {
            throw ValidationException::withMessages(['language' => __('The translation did not work, try again or write it yourself.')]);
        }

        $description           = trim((string) $hostedVideo->description);
        $translatedDescription = $description === '' ? null : trim(Translate::run($description, $english, $language, null, true));
        if ($translatedDescription === $description) {
            throw ValidationException::withMessages(['language' => __('The translation did not work, try again or write it yourself.')]);
        }

        return [
            'title'       => $translatedTitle,
            'description' => $translatedDescription,
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(['group-webmaster.edit', 'group-webmaster.media-edit']);
    }

    public function rules(): array
    {
        return [
            'language' => ['required', 'string', 'exists:languages,code'],
        ];
    }

    /**
     * @return array{title: string, description: string|null}
     */
    public function asController(HostedVideo $hostedVideo, ActionRequest $request): array
    {
        return $this->handle($hostedVideo, Language::where('code', $request->validated('language'))->firstOrFail());
    }
}
