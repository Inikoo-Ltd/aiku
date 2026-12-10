<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 08 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Our hosted videos for the website workshop's "Choose from our videos", newest first, searched by title or Vimeo id.
 */
class GetHostedVideosForPicker
{
    use AsAction;

    private const int LIMIT = 48;

    /**
     * @return array<int, array{url: string, poster: ?string, title: ?string}>
     */
    public function handle(?string $search): array
    {
        return HostedVideo::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'ilike', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('vimeo_id', $search)))
            ->latest('id')
            ->limit(self::LIMIT)
            ->get(['key', 'title'])
            ->map(function (HostedVideo $video) {
                $url = StoreHostedVideo::publicUrl($video->key);

                return [
                    'url'    => $url,
                    'poster' => StoreHostedVideo::posterUrl($url),
                    'title'  => $video->title,
                ];
            })
            ->all();
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, array{url: string, poster: ?string, title: ?string}>
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle(trim((string) $request->validated('search')) ?: null);
    }
}
