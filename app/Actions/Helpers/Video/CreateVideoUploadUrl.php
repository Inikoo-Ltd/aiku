<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 11:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Signs a link for the browser to upload a video into incoming/. The file is only used once a staff member with edit
 * rights on the product or category saves it through that model's update images action. An upload that is never
 * saved is deleted from incoming/ after one day by the bucket lifecycle rule "Delete abandoned uploads".
 */
class CreateVideoUploadUrl
{
    use AsAction;

    /**
     * @return array{key: string, url: string, content_type: string}
     */
    public function handle(string $extension): array
    {
        return StoreHostedVideo::uploadLink($extension);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user() !== null;
    }

    public function rules(): array
    {
        return [
            'extension' => ['required', 'string', 'in:'.implode(',', array_keys(StoreHostedVideo::UPLOAD_CONTENT_TYPES))],
            'size'      => ['required', 'integer', 'min:1', 'max:'.StoreHostedVideo::MAX_UPLOAD_BYTES],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'extension.in' => __('Upload an MP4, MOV, M4V or WEBM video.'),
            'size.max'     => __('The video is larger than 2 GB.'),
        ];
    }

    /**
     * @return array{key: string, url: string, content_type: string}
     */
    public function asController(ActionRequest $request): array
    {
        return $this->handle(strtolower($request->validated('extension')));
    }
}
