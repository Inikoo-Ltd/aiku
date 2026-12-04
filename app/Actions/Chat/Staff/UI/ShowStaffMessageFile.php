<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\UI;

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

        $media = Media::find($attachment['media_id']);
        abort_unless($media && $media->model_type === $staffMessage->getMorphClass() && (int) $media->model_id === $staffMessage->id && $media->collection_name === StaffMessage::ATTACHMENTS_COLLECTION, 404);

        return $this->serve($media, (string) $attachment['name'], $request->boolean('download'));
    }

    private function serve(Media $media, string $name, bool $download): Response
    {
        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        $isPdf    = $media->mime_type === ShowSlackMessageFile::PDF && !$download;
        $isImage  = in_array($media->mime_type, self::INLINE_IMAGE_TYPES, true) && !$download;
        $fallback = Str::ascii($name) ?: 'file';
        $headers  = ($isPdf ? Arr::except(ShowSlackMessageFile::SAFE_HEADERS, 'Content-Security-Policy') : ShowSlackMessageFile::SAFE_HEADERS) + [
            'Content-Type'        => $isPdf || $isImage ? $media->mime_type : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($isPdf || $isImage ? 'inline' : 'attachment', $name, preg_replace('/[^\x20-\x7e]|[%\/\\\\]/', '_', $fallback)),
            'Cache-Control'       => 'private, max-age=86400',
        ];

        if (config("filesystems.disks.$media->disk.driver") === 'local') {
            return $this->servedInRanges($disk->path($path), $headers);
        }

        return $disk->response($path, null, $headers);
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
