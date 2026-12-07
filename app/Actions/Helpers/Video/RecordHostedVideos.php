<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Lists the videos already on the video bucket into hosted_videos, so the overview gallery shows files stored before
 * the table existed. Vimeo ids come from the copy map when this box has it. Safe to run again.
 */
class RecordHostedVideos
{
    use AsAction;

    public string $commandSignature = 'videos:record-hosted';

    public string $commandDescription = 'Record the videos on the video bucket in hosted_videos (HELP-5131)';

    public function handle(): int
    {
        $disk    = Storage::disk(StoreHostedVideo::DISK);
        $vimeoBy = collect(CopyVimeoVideos::map())->mapWithKeys(fn (string $url, string $vimeoId) => ['v/'.Str::afterLast($url, '/v/') => $vimeoId]);
        $keys    = collect($disk->files('v'))->filter(fn (string $key) => str_ends_with($key, '.mp4'));

        foreach ($keys as $key) {
            $video = HostedVideo::firstOrNew(['key' => $key]);
            $video->size ??= $disk->size($key);
            $video->vimeo_id ??= $vimeoBy[$key] ?? null;
            $video->save();
        }

        return $keys->count();
    }

    public function asCommand(Command $command): int
    {
        $command->info($this->handle().' videos recorded.');

        return 0;
    }
}
