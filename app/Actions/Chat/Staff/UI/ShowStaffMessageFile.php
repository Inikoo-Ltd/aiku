<?php

/*
 * Author Louis Perez
 * Created on 03-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

namespace App\Actions\Chat\Staff\UI;

use App\Models\Chat\StaffMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class ShowStaffMessageFile
{
    use AsAction;

    public function asController(StaffMessage $staffMessage, ActionRequest $request): Response
    {
        abort_unless($staffMessage->isFile() && $staffMessage->isReadableBy($request->user()), 404);

        $media = $staffMessage->attachment;
        abort_unless($media && $media->collection_name === StaffMessage::FILE_COLLECTION, 404);

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        $isPdf      = $media->mime_type === ShowSlackMessageFile::PDF && !$request->boolean('download');
        $name       = (string) ($staffMessage->file['name'] ?? $media->file_name);
        $fallback   = Str::ascii($name) ?: 'file';
        $headers    = $isPdf ? Arr::except(ShowSlackMessageFile::SAFE_HEADERS, 'Content-Security-Policy') : ShowSlackMessageFile::SAFE_HEADERS;

        return $disk->response($path, null, $headers + [
            'Content-Type'        => $isPdf ? ShowSlackMessageFile::PDF : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($isPdf ? 'inline' : 'attachment', $name, preg_replace('/[^\x20-\x7e]|[%\/\\\\]/', '_', $fallback)),
            'Cache-Control'       => 'private, max-age=86400',
        ]);
    }
}
