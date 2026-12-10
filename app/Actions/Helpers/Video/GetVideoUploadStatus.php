<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class GetVideoUploadStatus
{
    use AsAction;

    /**
     * @return array{status: string, url: ?string, poster: ?string}
     */
    public function handle(string $incomingKey): array
    {
        $result = Cache::get(ConvertVideoUpload::cacheKey($incomingKey));
        $url    = $result['url'] ?? null;

        return [
            'status' => $url ? 'ready' : (($result['converting'] ?? false) ? 'converting' : 'failed'),
            'url'    => $url,
            'poster' => StoreHostedVideo::posterUrl($url),
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:'.StoreHostedVideo::INCOMING_KEY_PATTERN],
        ];
    }

    /**
     * @return array{status: string, url: ?string, poster: ?string}
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle($request->validated('key'));
    }
}
