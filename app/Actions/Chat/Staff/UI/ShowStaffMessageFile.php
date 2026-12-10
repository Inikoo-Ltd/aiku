<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\UI;

use App\Models\Chat\SlackFile;
use App\Models\Chat\StaffMessage;
use App\Models\Helpers\Media;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class ShowStaffMessageFile
{
    use AsAction;

    private const array INLINE_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    public function asController(StaffMessage $staffMessage, ActionRequest $request): Response
    {
        abort_unless($staffMessage->isFile() && $staffMessage->isReadableBy($request->user()), 404);

        $media = $staffMessage->attachment;
        abort_unless($media && $media->collection_name === StaffMessage::FILE_COLLECTION, 404);

        return $this->serve($media, (string) ($staffMessage->file['name'] ?? $media->file_name), $request->boolean('download'));
    }

    public function inAttachment(StaffMessage $staffMessage, int $index, ActionRequest $request): Response
    {
        $attachment = ($staffMessage->attachments ?? [])[$index] ?? null;
        abort_unless($attachment && $staffMessage->isReadableBy($request->user()), 404);

        if (isset($attachment['slack_file_id'])) {
            return $this->fromDetachedSlack($staffMessage, (int) $attachment['slack_file_id'], $request);
        }

        $media = Media::find($attachment['media_id']);
        abort_unless($media && $media->model_type === $staffMessage->getMorphClass() && (int) $media->model_id === $staffMessage->id && $media->collection_name === StaffMessage::ATTACHMENTS_COLLECTION, 404);

        return $this->serve($media, (string) $attachment['name'], $request->boolean('download'));
    }

    /**
     * A message copied by Detach (INI-479) points at its Slack file instead of a copy of its own: served only when the file
     * belongs to the very Slack message this one was copied from, in the channel this conversation was detached from.
     */
    private function fromDetachedSlack(StaffMessage $staffMessage, int $slackFileId, ActionRequest $request): Response
    {
        $slackFile = SlackFile::where('id', $slackFileId)
            ->where('is_private', (bool) $staffMessage->conversation->slackChannel?->is_private)
            ->whereHas('message', fn ($query) => $query->withTrashed()
                ->where('slack_channel_id', $staffMessage->conversation->slack_channel_id)
                ->where('ts', $staffMessage->slack_ts))
            ->first();
        abort_unless($staffMessage->slack_ts && $staffMessage->conversation->slack_channel_id && $slackFile, 404);

        return ShowSlackMessageFile::make()->handle($slackFile, $request->query('variant') === 'thumbnail');
    }

    private function serve(Media $media, string $name, bool $download): Response
    {
        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        $isPdf    = $media->mime_type === ShowSlackMessageFile::PDF && !$download;
        $isImage  = in_array($media->mime_type, self::INLINE_IMAGE_TYPES, true) && !$download;
        $isVideo  = StaffMessage::isVideo(pathinfo($name, PATHINFO_EXTENSION), $media->mime_type) && !$download;
        $fallback = Str::ascii($name) ?: 'file';
        $headers  = ($isPdf ? Arr::except(ShowSlackMessageFile::SAFE_HEADERS, 'Content-Security-Policy') : ShowSlackMessageFile::SAFE_HEADERS) + [
            'Content-Type'        => match (true) {
                $isVideo && $media->mime_type === 'video/quicktime' => 'video/mp4',
                $isPdf || $isImage || $isVideo                       => $media->mime_type,
                default                                              => 'application/octet-stream',
            },
            'Content-Disposition' => HeaderUtils::makeDisposition($isPdf || $isImage || $isVideo ? 'inline' : 'attachment', $name, preg_replace('/[^\x20-\x7e]|[%\/\\\\]/', '_', $fallback)),
            'Cache-Control'       => 'private, max-age=86400',
        ];

        if (config("filesystems.disks.$media->disk.driver") === 'local') {
            if ($accelLocation = config("filesystems.disks.$media->disk.accel_location")) {
                return $this->servedByNginx($accelLocation, $path, $headers);
            }

            return $this->servedInRanges($disk->path($path), $headers);
        }

        return $disk->response($path, null, $headers);
    }

    /**
     * Octane would read the whole file into the worker for every play or seek, so nginx sends the bytes (and the ranges)
     * from its internal location over the media disk, after aiku has checked who may see the file.
     *
     * @param  array<string, string>  $headers
     */
    private function servedByNginx(string $accelLocation, string $path, array $headers): Response
    {
        $location = rtrim($accelLocation, '/').'/'.implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return new Response('', 200, $headers + ['X-Accel-Redirect' => $location]);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function servedInRanges(string $absolutePath, array $headers): BinaryFileResponse
    {
        $response = new BinaryFileResponse($absolutePath, 200, $headers, false, null, false, false);
        $response->headers->set('Accept-Ranges', 'bytes');

        return $response;
    }
}
