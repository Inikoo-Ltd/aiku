<?php

/*
 * Author: Yudhistira Arya
 * Created: Tue, 15 Dec 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Helpers\Ticket\StoreTicketUpload;
use App\Actions\Web\ModelHasWebBlocks\ImportSocialVideoToModelHasWebBlocks;
use App\Actions\Web\ModelHasWebBlocks\UploadVideoToModelHasWebBlocks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Adds a video to a video carousel on an info website: pass the link of an Instagram reel as url, or, for a reel Instagram does not share (licensed music) or any other video, an MP4 or WebM of up to 50 MB uploaded to the link from ticket-upload-link-tool as upload_id. A reel must have been posted by the Instagram account set in the info website\'s settings in Aiku, or by one connected to a shop of the group; its video and cover are copied to our own storage, so the page never loads Instagram or a widget and shows no third-party branding. Returns video_url, poster_url and item_html, one carousel item. Call it once per video, then put the items, in the order the user wants, inside one <div class="aiku-video-carousel"> with info-website-preview-tool. The site runtime turns it into a portrait carousel whose videos play muted and loop while on screen, with arrows and swipe; a click opens the video in a pop-up on the site with sound, pause, previous and next. Optional attributes on the div: data-per-view (videos visible at once on desktop, default 4), data-per-view-tablet (default 3), data-per-view-mobile (default 2), data-autoplay="false", aria-label; and in its style --aiku-video-gap (default 16px), --aiku-video-radius (default 12px), --aiku-video-arrow (arrow colour). A heading or a follow button goes outside the div. To remove a video, remove its item. Only for group administrators and group webmasters.')]
class InfoWebsiteVideoTool extends AikuInfoWebsiteTool
{
    public function handle(Request $request): Response
    {
        $request->validate([
            'website'   => ['required', 'string'],
            'url'       => ['sometimes', 'nullable', 'string', 'max:1000'],
            'upload_id' => ['sometimes', 'nullable', 'string'],
            'title'     => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        $denied = $this->denied($request);
        if ($denied) {
            return $denied;
        }

        $staticWebsite = $this->staticWebsite($request);
        if ($staticWebsite instanceof Response) {
            return $staticWebsite;
        }

        $url      = trim((string) $request->get('url'));
        $uploadId = (string) $request->get('upload_id');
        if ($url === '' && $uploadId === '') {
            return Response::error('Pass the link of an Instagram reel as url, or a video file as upload_id. Nothing was stored.');
        }

        try {
            $video = $uploadId !== '' ? $this->fromUpload($request, $uploadId) : ImportSocialVideoToModelHasWebBlocks::make()->fromInstagramInGroup($staticWebsite->group, $url, $staticWebsite->instagramAccount());
        } catch (ValidationException $exception) {
            return Response::error(implode(' ', $exception->validator->errors()->all()).' Nothing was stored.');
        }

        $title = trim((string) $request->get('title')) ?: $staticWebsite->name.' video';

        return Response::json([
            'website'    => $staticWebsite->domain,
            'video_url'  => $video['video_url'],
            'poster_url' => $video['poster_url'],
            'permalink'  => $video['permalink'],
            'item_html'  => $this->itemHtml($video, $title),
            'next'       => 'Put item_html with the other items inside one <div class="aiku-video-carousel" data-per-view="4" data-per-view-tablet="3" data-per-view-mobile="2"> through info-website-preview-tool (replacing the Elfsight widget if the page has one), then show the user the preview_url before confirming.',
        ]);
    }

    /**
     * @return array{platform: string, video_url: string, poster_url: string|null, permalink: string|null}
     */
    private function fromUpload(Request $request, string $uploadId): array
    {
        $upload = StoreTicketUpload::find($request->user()->id, $uploadId);
        if (!$upload) {
            throw ValidationException::withMessages(['upload_id' => "No file uploaded for $uploadId. Upload it to the link from ticket-upload-link-tool first, as the same user."]);
        }
        if (!in_array($upload->getMimeType(), ['video/mp4', 'video/webm'], true)) {
            throw ValidationException::withMessages(['upload_id' => 'Only MP4 and WebM videos can be added.']);
        }
        if ($upload->getSize() > UploadVideoToModelHasWebBlocks::MAX_VIDEO_KB * 1024) {
            throw ValidationException::withMessages(['upload_id' => 'The video is bigger than 50 MB.']);
        }

        $video = UploadVideoToModelHasWebBlocks::make()->handle($upload);
        StoreTicketUpload::forget($request->user()->id, $uploadId);

        return $video;
    }

    /**
     * Without the runtime the item still shows: the cover linking to the reel, or the video's first frame.
     */
    private function itemHtml(array $video, string $title): string
    {
        $source = e($video['video_url']);
        $label  = e($title);

        if ($video['poster_url']) {
            $inner = '<img src="'.e($video['poster_url']).'" alt="'.$label.'" loading="lazy" width="540" height="960">';
        } else {
            $inner = '<video src="'.$source.'#t=0.1" muted playsinline preload="metadata" aria-label="'.$label.'"></video>';
        }

        if ($video['permalink']) {
            return '<a class="aiku-video-carousel__item" href="'.e($video['permalink']).'" data-aiku-video="'.$source.'">'.$inner.'</a>';
        }

        return '<div class="aiku-video-carousel__item" data-aiku-video="'.$source.'">'.$inner.'</div>';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'website'   => $schema->string()->description('Domain or slug of the info website')->required(),
            'url'       => $schema->string()->description('Link of an Instagram reel, as copied from Instagram'),
            'upload_id' => $schema->string()->description('Instead of url: upload_id of an MP4 or WebM sent with curl to the link from ticket-upload-link-tool'),
            'title'     => $schema->string()->description('Short description of the video, for screen readers'),
        ];
    }
}
