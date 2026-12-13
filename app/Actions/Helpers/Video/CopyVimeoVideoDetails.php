<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5255: fills the description and length of the videos copied from Vimeo, read from the Vimeo account, so
 * their blog pages have the text that was under them on Vimeo. A description or length already set is kept.
 */
class CopyVimeoVideoDetails
{
    use AsAction;

    public string $commandSignature = 'videos:copy-vimeo-details';

    public string $commandDescription = 'Fill the description and length of the videos copied from Vimeo (HELP-5255)';

    /**
     * @return array{read: int, updated: int}
     */
    public function handle(string $vimeoToken): array
    {
        $read    = 0;
        $updated = 0;
        $next    = '/me/videos?per_page=100&fields=uri,description,duration';

        while ($next) {
            $page = Http::withToken($vimeoToken)
                ->accept('application/vnd.vimeo.*+json;version=3.4')
                ->get('https://api.vimeo.com'.$next)
                ->throw()
                ->json();

            foreach ($page['data'] ?? [] as $video) {
                $read++;
                $hostedVideo = HostedVideo::where('vimeo_id', Str::afterLast($video['uri'], '/'))->first();
                if (!$hostedVideo) {
                    continue;
                }

                $description = trim((string) ($video['description'] ?? ''));
                $hostedVideo->fill(array_filter([
                    'description'      => $hostedVideo->description === null && $description !== '' ? $description : null,
                    'duration_seconds' => $hostedVideo->duration_seconds === null && !empty($video['duration']) ? (int) $video['duration'] : null,
                ]));

                if ($hostedVideo->isDirty()) {
                    $hostedVideo->save();
                    $updated++;
                }
            }

            $next = $page['paging']['next'] ?? null;
        }

        return ['read' => $read, 'updated' => $updated];
    }

    public function asCommand(Command $command): int
    {
        $token = trim((string) $command->secret('Vimeo access token'));
        if ($token === '') {
            $command->error('A Vimeo access token is needed.');

            return 1;
        }

        $result = $this->handle($token);
        $command->info($result['read'].' Vimeo videos read, '.$result['updated'].' of ours updated.');

        return 0;
    }
}
