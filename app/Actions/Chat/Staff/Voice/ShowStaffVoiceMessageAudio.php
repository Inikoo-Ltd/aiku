<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff\Voice;

use App\Actions\Chat\Staff\UI\ShowSlackMessageFile;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\Response;

/**
 * The audio of a voice message, for the people who may read the conversation (the same check as its messages, up to
 * the moment they left it). Deleted messages are hidden, so their audio is not found.
 */
class ShowStaffVoiceMessageAudio
{
    use AsAction;

    public static function mayHear(StaffMessage $message, User $user): bool
    {
        $conversation = $message->conversation;
        if (!$conversation || !$conversation->canBeAccessedBy($user)) {
            return false;
        }
        $leftAt = $conversation->leftAtFor($user);

        return $leftAt === null || $message->created_at->lte($leftAt);
    }

    public function asController(StaffMessage $staffMessage, ActionRequest $request): Response
    {
        abort_unless($staffMessage->isVoice() && self::mayHear($staffMessage, $request->user()), 404);

        $media = $staffMessage->attachment;
        abort_unless($media && $media->collection_name === StaffMessage::VOICE_COLLECTION, 404);

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ShowSlackMessageFile::SAFE_HEADERS + [
            'Content-Type'  => str_starts_with((string) $media->mime_type, 'video/') ? 'audio/'.substr($media->mime_type, 6) : $media->mime_type,
            'Cache-Control' => 'no-store',
        ]);
    }
}
