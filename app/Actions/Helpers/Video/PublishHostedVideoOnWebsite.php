<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\ModelHasWebBlocks\UpdateModelHasWebBlocks;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\Webpage\StoreWebpage;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Models\Catalogue\Product;
use App\Models\Helpers\HostedVideo;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5255: a video gets a blog page of its own on a website, in the blog category Videos, so customers and
 * search engines find it there and the website's own products are linked under it. The page is the video's
 * blog page: publishing again rewrites it from the video (title, description, products), never a second page.
 */
class PublishHostedVideoOnWebsite extends OrgAction
{
    use WithWebEditAuthorisation;

    public function handle(HostedVideo $hostedVideo, Website $website, ?int $authorId = null): Webpage
    {
        $webpage = $hostedVideo->webpages()->where('website_id', $website->id)->first();
        $content = $this->blogFieldValue($hostedVideo, $website);

        if ($webpage) {
            $blogBlock = $webpage->modelHasWebBlocks()->whereHas('webBlock.webBlockType', fn ($query) => $query->where('code', 'blog'))->first();
            $layout    = json_decode(json_encode($blogBlock->webBlock->layout), true);
            data_set($layout, 'data.fieldValue', array_merge(Arr::get($layout, 'data.fieldValue', []), $content));

            UpdateModelHasWebBlocks::make()->action($blogBlock, ['layout' => $layout]);
            $webpage->update([
                'title'       => $this->title($hostedVideo),
                'description' => $this->summary($hostedVideo),
                'seo_data'    => array_merge($webpage->seo_data ?? [], ['structured_data' => $this->videoObject($hostedVideo, $webpage->canonical_url)]),
            ]);
        } else {
            $address = $this->address($hostedVideo, $website);
            $webpage = StoreWebpage::make()->action(
                $website,
                [
                    'title'       => $this->title($hostedVideo),
                    'code'        => $address,
                    'url'         => $address,
                    'type'        => WebpageTypeEnum::BLOG,
                    'sub_type'    => WebpageSubTypeEnum::VIDEOS,
                    'model_type'  => class_basename(HostedVideo::class),
                    'model_id'    => $hostedVideo->id,
                    'fieldValue'  => $content,
                    'author_id'   => $authorId,
                ]
            );
            $webpage->refresh();
            $webpage->update([
                'description' => $this->summary($hostedVideo),
                'seo_data'    => array_merge($webpage->seo_data ?? [], ['structured_data' => $this->videoObject($hostedVideo, $webpage->canonical_url)]),
            ]);
        }

        return PublishWebpage::make()->action($webpage->refresh(), ['comment' => __('Video published from Overview → Videos')]);
    }

    private function title(HostedVideo $hostedVideo): string
    {
        return $hostedVideo->title ?: __('Video').' '.$hostedVideo->id;
    }

    private function summary(HostedVideo $hostedVideo): ?string
    {
        return $hostedVideo->description ? Str::limit(Str::squish($hostedVideo->description), 155) : null;
    }

    /**
     * The page address and code from the title, made unique on the website with the video id when another page
     * already has it. Codes are at most 64 characters.
     */
    private function address(HostedVideo $hostedVideo, Website $website): string
    {
        $address = Str::limit(Str::slug($this->title($hostedVideo)), 50, '') ?: 'video';

        $taken = $website->webpages()
            ->where(fn ($query) => $query->whereRaw('lower(url) = ?', [$address])->orWhereRaw('lower(code) = ?', [$address]))
            ->exists();

        return $taken ? $address.'-'.$hostedVideo->id : $address;
    }

    /**
     * @return array{title: string, content: string, third_party_image_preview: string, image: array{source: null, alt: null}}
     */
    public function blogFieldValue(HostedVideo $hostedVideo, Website $website): array
    {
        $url    = StoreHostedVideo::publicUrl($hostedVideo->key);
        $poster = StoreHostedVideo::posterUrl($url);

        $content = '<video src="'.e($url).'" poster="'.e($poster).'" controls preload="metadata" playsinline style="display:block;max-width:100%;max-height:75vh;margin:0 auto;background:#000;border-radius:8px"></video>';

        if ($hostedVideo->description) {
            $content .= '<p>'.nl2br(e(trim($hostedVideo->description))).'</p>';
        }

        $productLinks = $this->productLinks($url, $website);
        if ($productLinks) {
            $content .= '<h2>'.e(__('Products in this video', [], $website->shop->language?->code)).'</h2><ul>'.implode('', $productLinks).'</ul>';
        }

        return [
            'title'                     => $this->title($hostedVideo),
            'content'                   => $content,
            'third_party_image_preview' => $poster,
            'image'                     => ['source' => null, 'alt' => null],
        ];
    }

    /**
     * Links to the live product pages of the website that show this video, as paths so they work on any of the
     * website's hosts.
     *
     * @return list<string>
     */
    private function productLinks(string $videoUrl, Website $website): array
    {
        return Product::query()
            ->where('shop_id', $website->shop_id)
            ->where('video_url', $videoUrl)
            ->where('is_for_sale', true)
            ->whereHas('webpage', fn ($query) => $query->where('state', WebpageStateEnum::LIVE))
            ->with('webpage')
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(function (Product $product): string {
                $path = parse_url((string) $product->webpage->canonical_url, PHP_URL_PATH) ?: '/'.$product->webpage->url;

                return '<li><a href="'.e($path).'">'.e($product->name).'</a></li>';
            })
            ->all();
    }

    /**
     * schema.org VideoObject, so search engines can show the video in their video results.
     *
     * @return array<string, mixed>
     */
    public function videoObject(HostedVideo $hostedVideo, ?string $pageUrl): array
    {
        $url = StoreHostedVideo::publicUrl($hostedVideo->key);

        return array_filter([
            '@context'     => 'https://schema.org',
            '@type'        => 'VideoObject',
            'name'         => $this->title($hostedVideo),
            'description'  => $this->summary($hostedVideo) ?? $this->title($hostedVideo),
            'thumbnailUrl' => [StoreHostedVideo::posterUrl($url)],
            'uploadDate'   => $hostedVideo->created_at?->toIso8601String(),
            'duration'     => $hostedVideo->duration_seconds ? 'PT'.$hostedVideo->duration_seconds.'S' : null,
            'contentUrl'   => $url,
            'url'          => $pageUrl,
        ]);
    }

    public function action(HostedVideo $hostedVideo, Website $website, ?int $authorId = null): Webpage
    {
        $this->asAction = true;
        $this->initialisationFromShop($website->shop, []);

        return $this->handle($hostedVideo, $website, $authorId);
    }

    public function asController(HostedVideo $hostedVideo, Website $website, ActionRequest $request): Webpage
    {
        $this->initialisationFromShop($website->shop, $request);

        return $this->handle($hostedVideo, $website, $request->user()->id);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
