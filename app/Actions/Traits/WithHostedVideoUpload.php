<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 11:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Traits;

use App\Actions\Helpers\Video\ProcessUploadedVideo;
use App\Actions\Helpers\Video\StoreHostedVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The finish step of a video upload is a field of the model's own update images action, so it is authorised exactly
 * like pasting a video link there.
 */
trait WithHostedVideoUpload
{
    protected function hostedVideoUploadRules(): array
    {
        return [
            'video_upload' => ['sometimes', 'string', 'regex:'.StoreHostedVideo::INCOMING_KEY_PATTERN],
        ];
    }

    /**
     * Queues the conversion of an uploaded video and returns the model data without the upload key, or null when the
     * upload was all there was to save: the job saves the video once converted, so nothing runs before it exists.
     */
    protected function queueHostedVideoUpload(Model $model, string $column, array $modelData): ?array
    {
        $incomingKey = Arr::pull($modelData, 'video_upload');

        if ($incomingKey) {
            $disk = Storage::disk(StoreHostedVideo::DISK);

            try {
                $size = $disk->fileSize($incomingKey);
            } catch (Throwable) {
                throw ValidationException::withMessages(['video_upload' => __('The uploaded video was not found. Please upload it again.')]);
            }

            if ($size > StoreHostedVideo::MAX_UPLOAD_BYTES) {
                $disk->delete($incomingKey);
                throw ValidationException::withMessages(['video_upload' => __('The video is larger than 2 GB.')]);
            }

            ProcessUploadedVideo::dispatch(static::class, $model, $column, $incomingKey);

            if ($modelData === []) {
                return null;
            }
        }

        return $modelData;
    }
}
