<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use App\Actions\Chat\Staff\TranslateStaffMessage;
use App\Events\StaffMessageSent;
use App\Models\Chat\StaffMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The transcript of a voice message becomes its body, so translation, search, erasure and the access route treat it
 * like any typed message. Carries the message id only, never the audio.
 */
class TranscribeStaffVoiceMessage
{
    use AsAction;

    public const int MAX_SECONDS = 180;

    public const int MAX_KILOBYTES = 10240;

    /** Browsers record audio-only WebM/MP4, which the server's type sniffing may report as video. */
    public const array MIME_TYPES = ['audio/webm', 'audio/ogg', 'audio/mp4', 'audio/x-m4a', 'audio/mpeg', 'audio/aac', 'video/webm', 'video/mp4'];

    public string $jobQueue = 'translate-chat';

    public int $jobTries = 1;

    public function handle(int $messageId): void
    {
        $message = StaffMessage::with('attachment')->find($messageId);
        if (!$message?->isVoice() || ($message->voice['status'] ?? null) !== StaffMessage::VOICE_TRANSCRIBING) {
            return;
        }

        $text = '';
        try {
            $media = $message->attachment;
            if ($media) {
                $audio = Storage::disk($media->disk)->get($media->getPathRelativeToRoot());
                $text = $audio === null ? '' : TranscribeAudio::run($audio, $media->file_name);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $text    = mb_substr($text, 0, 5000);
        $written = DB::update(
            "update staff_messages set body = ?, voice = voice || jsonb_build_object('status', ?::text)
             where id = ? and deleted_at is null and voice->>'status' = ?",
            [$text, $text === '' ? StaffMessage::VOICE_NOT_TRANSCRIBED : StaffMessage::VOICE_TRANSCRIBED, $message->id, StaffMessage::VOICE_TRANSCRIBING]
        );
        if ($written === 0) {
            return;
        }
        $message->refresh();

        StaffMessageSent::dispatch($message, 'staff-message-updated');
        if ($text !== '') {
            TranslateStaffMessage::dispatch($message->id);
        }
    }
}
