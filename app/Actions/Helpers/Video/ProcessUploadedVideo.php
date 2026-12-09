<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 11:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * Converts a video the browser uploaded into incoming/, then saves its URL through the same update images action the
 * staff member used, so products following a trade unit or master get it copied down as with any other video. On a
 * failure the model keeps the video it had.
 */
class ProcessUploadedVideo
{
    use AsAction;

    public string $jobQueue = 'default';

    public int $jobTimeout = 1800;

    public int $jobTries = 1;

    /**
     * @param  class-string  $updateAction  an Update…Images action whose handle takes ($model, $modelData, $updateDependants)
     */
    public function handle(string $updateAction, Model $model, string $column, string $incomingKey): string
    {
        $url = self::convertIncoming($incomingKey);

        $updateAction::run($model, [$column => $url], true);

        return $url;
    }

    /**
     * Converts and stores the upload, returns its URL and always deletes the incoming file.
     */
    public static function convertIncoming(string $incomingKey): string
    {
        $disk  = Storage::disk(StoreHostedVideo::DISK);
        $local = tempnam(sys_get_temp_dir(), 'incoming-video-');

        try {
            $source = $disk->readStream($incomingKey);
            $target = fopen($local, 'w');
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);

            return StoreHostedVideo::run($local);
        } finally {
            @unlink($local);
            $disk->delete($incomingKey);
        }
    }

    public function jobFailed(Throwable $exception, string $updateAction, Model $model, string $column, string $incomingKey): void
    {
        Log::warning('Uploaded video could not be processed', [
            'model'  => $model::class,
            'id'     => $model->getKey(),
            'column' => $column,
            'key'    => $incomingKey,
            'error'  => $exception->getMessage(),
        ]);
    }
}
