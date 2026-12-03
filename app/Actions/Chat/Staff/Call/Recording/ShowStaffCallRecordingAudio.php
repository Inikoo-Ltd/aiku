<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-15h-50m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call\Recording;

use App\Models\Chat\StaffCallRecording;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowStaffCallRecordingAudio
{
    use AsAction;

    public const int LINK_MINUTES = 30;

    public function authorize(ActionRequest $request): bool
    {
        return $request->route('staffCallRecording')->isVisibleTo($request->user());
    }

    public function asController(StaffCallRecording $staffCallRecording): RedirectResponse
    {
        abort_unless($staffCallRecording->hasPlayableAudio(), 404);

        $disk = Storage::disk(StaffCallRecording::DISK);
        abort_unless($disk->exists($staffCallRecording->mixed_audio_path), 404);

        return redirect()->away($disk->temporaryUrl($staffCallRecording->mixed_audio_path, now()->addMinutes(self::LINK_MINUTES), [
            'ResponseContentType'  => 'audio/ogg',
            'ResponseCacheControl' => 'no-store',
        ]));
    }
}
