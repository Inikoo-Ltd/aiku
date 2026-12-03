<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\Call\Recording;

use App\Models\Chat\StaffCallRecording;
use App\Models\Chat\StaffCallRecordingTrack;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

class MixStaffCallRecordingAudio
{
    use AsAction;

    public string $commandSignature = 'staff-calls:mix-kept-audio';

    public string $commandDescription = 'Mix the speakers of every call recording whose audio is kept into one file, for recordings kept before mixing existed';

    public function handle(StaffCallRecording $recording): void
    {
        if ($recording->audio_deleted_at !== null || $recording->keep_audio_months === 0) {
            return;
        }

        $disk   = Storage::disk(StaffCallRecording::DISK);
        $tracks = $recording->tracks()->whereIn('status', [StaffCallRecordingTrack::STATUS_ENDED, StaffCallRecordingTrack::STATUS_STOPPING, StaffCallRecordingTrack::STATUS_ACTIVE])->orderBy('started_at')->get()
            ->filter(fn (StaffCallRecordingTrack $track) => $disk->exists($track->path))
            ->values();
        if ($tracks->isEmpty()) {
            return;
        }

        $directory = storage_path('app/tmp/call-mix-'.Str::random(16));
        File::ensureDirectoryExists($directory);

        try {
            $command = ['ffmpeg', '-nostdin', '-loglevel', 'error'];
            $filters = [];
            foreach ($tracks as $index => $track) {
                file_put_contents($directory.'/track-'.$index.'.ogg', $disk->get($track->path));
                $command[] = '-i';
                $command[] = 'track-'.$index.'.ogg';
                $delayMs   = max(0, (int) $recording->started_at->diffInMilliseconds($track->started_at, false));
                $filters[] = '['.$index.':a]aresample=async=1:first_pts=0,adelay='.$delayMs.':all=1[a'.$index.']';
            }
            $inputs    = implode('', array_map(fn (int $index) => '[a'.$index.']', array_keys($tracks->all())));
            $filters[] = $inputs.'amix=inputs='.$tracks->count().':duration=longest:normalize=0[out]';

            $result = Process::timeout(900)->path($directory)->run([
                ...$command,
                '-filter_complex', implode(';', $filters), '-map', '[out]',
                '-ac', '1', '-ar', '24000', '-c:a', 'libopus', '-b:a', '32k', 'mixed.ogg',
            ]);
            if ($result->failed() || !file_exists($directory.'/mixed.ogg')) {
                throw new RuntimeException('ffmpeg could not mix the call audio: '.Str::limit($result->errorOutput(), 150));
            }

            $path = $recording->audioDirectory().'/mixed.ogg';
            $disk->put($path, fopen($directory.'/mixed.ogg', 'r'));
            $recording->update(['mixed_audio_path' => $path]);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function asCommand(Command $command): int
    {
        $recordings = StaffCallRecording::where('status', StaffCallRecording::STATUS_DONE)
            ->where('keep_audio_months', '>', 0)
            ->whereNull('audio_deleted_at')
            ->whereNull('mixed_audio_path')
            ->get();

        foreach ($recordings as $recording) {
            $error = rescue(fn () => $this->handle($recording), fn ($exception) => $exception->getMessage());
            $command->line($recording->ulid.': '.($error ?: ($recording->refresh()->mixed_audio_path ? 'mixed' : 'nothing to mix')));
        }

        $command->info($recordings->count().' recordings checked');

        return 0;
    }
}
