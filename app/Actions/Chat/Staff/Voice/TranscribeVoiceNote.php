<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use Illuminate\Http\JsonResponse;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * For voice messages sent to Slack (V·Desks, Slack DMs): the box records, uploads the audio as a Slack file and sends it
 * with this transcript as the message text, so Slack keeps one message that is never edited afterwards. Nothing is
 * stored here; a failed transcription answers an empty text and the voice message goes without one.
 */
class TranscribeVoiceNote
{
    use AsAction;

    public function rules(): array
    {
        return [
            'voice' => ['required', 'file', 'mimetypes:'.implode(',', TranscribeStaffVoiceMessage::MIME_TYPES), 'max:'.TranscribeStaffVoiceMessage::MAX_KILOBYTES],
        ];
    }

    public function asController(ActionRequest $request): JsonResponse
    {
        $voice = $request->file('voice');

        try {
            $text = TranscribeAudio::run((string) file_get_contents($voice->getPathname()), 'voice.'.($voice->getClientOriginalExtension() ?: 'webm'), 30);
        } catch (Throwable $exception) {
            report($exception);
            $text = '';
        }

        return response()->json(['text' => mb_substr($text, 0, 3500)]);
    }
}
