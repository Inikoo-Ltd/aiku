<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 15:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Takes the poster of every recorded video again with the current rule (first frame unless it is black), reading
 * only the start of each video from the video domain. Cloudflare keeps serving the old posters until the video
 * domain's cache is purged.
 */
class RetakeHostedVideoPosters
{
    use AsAction;

    public string $commandSignature = 'videos:retake-posters';

    public string $commandDescription = 'Take the poster of every hosted video again from its first frame (HELP-5131)';

    /**
     * @return array{retaken: int, failed: array<string, string>}
     */
    public function handle(?callable $progress = null): array
    {
        $storeHostedVideo = StoreHostedVideo::make();
        $retaken          = 0;
        $failed           = [];

        foreach (HostedVideo::orderBy('id')->pluck('key') as $key) {
            $poster = sys_get_temp_dir().'/hosted-video-poster-'.Str::ulid().'.jpg';

            try {
                $storeHostedVideo->takePoster(StoreHostedVideo::publicUrl($key), $poster);
                $storeHostedVideo->storePoster(preg_replace('/\.mp4$/', '.jpg', $key), $poster);
                $retaken++;
                $progress && $progress($key, null);
            } catch (Throwable $exception) {
                $failed[$key] = $exception->getMessage();
                $progress && $progress($key, $exception->getMessage());
            } finally {
                @unlink($poster);
            }
        }

        return ['retaken' => $retaken, 'failed' => $failed];
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle(function (string $key, ?string $error) use ($command) {
            $error ? $command->error("$key: $error") : $command->line($key);
        });

        $command->info($result['retaken'].' posters retaken, '.count($result['failed']).' failed. Purge the video domain cache in Cloudflare to show them.');

        return $result['failed'] ? Command::FAILURE : Command::SUCCESS;
    }
}
