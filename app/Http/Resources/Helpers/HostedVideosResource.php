<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Helpers;

use App\Actions\Helpers\Video\PublishHostedVideoOnWebsite;
use App\Actions\Helpers\Video\StoreHostedVideo;
use App\Models\Helpers\HostedVideo;
use App\Models\Web\Webpage;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property HostedVideo $resource
 */
class HostedVideosResource extends JsonResource
{
    public function toArray($request): array
    {
        $url    = StoreHostedVideo::publicUrl($this->resource->key);
        $poster = StoreHostedVideo::posterUrl($url);

        return [
            'id'          => $this->resource->id,
            'url'         => $url,
            'poster'      => $poster,
            'title'       => $this->resource->title,
            'description' => $this->resource->description,
            'translations' => collect($this->resource->getTranslations('title_i8n'))
                ->map(fn ($title, string $code) => $this->resource->textIn($code))
                ->filter(),
            'vimeo_id'    => $this->resource->vimeo_id,
            'size'        => $this->resource->size,
            'created_at'  => $this->resource->created_at,
            'pages'       => $this->resource->webpages
                ->sortBy(fn (Webpage $webpage) => $webpage->website->name)
                ->map(fn (Webpage $webpage) => [
                    'website_id'   => $webpage->website_id,
                    'website_name' => $webpage->website->name,
                    'language'      => PublishHostedVideoOnWebsite::languageCode($webpage->website),
                    'language_name' => $webpage->website->shop->language?->name ?? 'English',
                    'state'        => $webpage->state->value,
                    'url'          => $webpage->getCanonicalUrl(),
                    'manage_url'   => route('grp.org.shops.show.web.blogs.show', [
                        'organisation' => $webpage->organisation->slug,
                        'shop'         => $webpage->shop->slug,
                        'website'      => $webpage->website->slug,
                        'webpage'      => $webpage->slug,
                    ]),
                    'embed_code'   => self::embedCode($url, $poster, (string) $webpage->title, $webpage->canonical_url),
                ])
                ->values(),
        ];
    }

    /**
     * What a partner pastes into their own site: the video itself (no iframe, so the link under it is a plain link
     * search engines count) and a link back to the video's page on our website.
     */
    public static function embedCode(string $videoUrl, string $posterUrl, string $title, ?string $pageUrl): string
    {
        $html = '<div style="max-width:720px">'
            .'<video src="'.e($videoUrl).'" poster="'.e($posterUrl).'" controls preload="none" playsinline style="display:block;max-width:100%;max-height:80vh;margin:0 auto;background:#000"></video>';

        if ($pageUrl) {
            $html .= '<p><a href="'.e($pageUrl).'">'.e($title).'</a></p>';
        }

        return $html.'</div>';
    }
}
