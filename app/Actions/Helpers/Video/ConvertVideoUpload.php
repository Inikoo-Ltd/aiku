<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * The website workshop's video upload (INI-699): a block has no column to save the video in, so the conversion
 * leaves its result under the upload key and the editor asks for it (GetVideoUploadStatus) until it is ready.
 */
class ConvertVideoUpload
{
    use AsAction;

    public string $jobQueue = 'default';

    public int $jobTimeout = 1800;

    public int $jobTries = 1;

    public static function cacheKey(string $incomingKey): string
    {
        return 'hosted-video-upload:'.$incomingKey;
    }

    public function handle(string $incomingKey): string
    {
        $url = ProcessUploadedVideo::convertIncoming($incomingKey);
        Cache::put(self::cacheKey($incomingKey), ['url' => $url], now()->addDay());

        return $url;
    }

    public function jobFailed(Throwable $exception, string $incomingKey): void
    {
        Cache::put(self::cacheKey($incomingKey), ['failed' => true], now()->addDay());
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function rules(): array
    {
        return [
            'video_upload' => ['required', 'string', 'regex:'.StoreHostedVideo::INCOMING_KEY_PATTERN],
        ];
    }

    /**
     * @return array{key: string}
     */
    public function asController(ActionRequest $request): array
    {
        $incomingKey = $request->validated('video_upload');
        StoreHostedVideo::checkIncomingUpload($incomingKey);

        if (!Cache::add(self::cacheKey($incomingKey), ['converting' => true], now()->addDay())) {
            throw ValidationException::withMessages(['video_upload' => __('This video is already being converted.')]);
        }

        self::dispatch($incomingKey);

        return ['key' => $incomingKey];
    }
}
