<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Chat\Staff;

use App\Models\Chat\StaffConversation;
use App\Models\Chat\StaffMessage;
use App\Models\SysAdmin\User;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A video bigger than one request may carry (Cloudflare refuses bodies over 100 MB) is sent in pieces, in order, each
 * appended to a part file of its sender; SendStaffMessage takes the finished part as an attachment (HELP-5198).
 */
class UploadStaffVideoChunk
{
    use AsAction;

    public const int CHUNK_KILOBYTES = 8192;

    public const int MAX_KILOBYTES = 1048576;

    public const int STALE_HOURS = 24;

    /** An upload nobody added to for this long was given up, so it makes room for a new one. */
    public const int IDLE_MINUTES = 5;

    public static function partPath(User $user, string $uploadId): string
    {
        return storage_path('app/verba-video-uploads/'.$user->id.'/'.strtolower($uploadId).'.part');
    }

    public function handle(User $user, string $uploadId, int $offset, string $chunkPath): int
    {
        $path = self::partPath($user, $uploadId);
        if ($offset === 0) {
            File::ensureDirectoryExists(dirname($path));
            $this->removeStaleParts(dirname($path));
            File::delete($path);
            $this->makeRoom(dirname($path));
            if (count(glob(dirname($path).'/*.part') ?: []) >= StaffMessage::MAX_ATTACHMENTS) {
                throw ValidationException::withMessages(['upload_id' => __('Too many videos are still uploading. Send those first.')]);
            }
        }

        $current = is_file($path) ? (int) filesize($path) : 0;
        if ($current !== $offset) {
            throw ValidationException::withMessages(['offset' => __('This piece of the video came out of order. Send the video again.')]);
        }
        if ($current + (int) filesize($chunkPath) > self::MAX_KILOBYTES * 1024) {
            File::delete($path);
            throw ValidationException::withMessages(['chunk' => __('A video can be up to :size.', ['size' => '1 GB'])]);
        }

        file_put_contents($path, fopen($chunkPath, 'rb'), FILE_APPEND);
        clearstatcache(true, $path);

        return (int) filesize($path);
    }

    private function makeRoom(string $directory): void
    {
        $parts = glob($directory.'/*.part') ?: [];
        if (count($parts) < StaffMessage::MAX_ATTACHMENTS) {
            return;
        }
        clearstatcache();
        foreach ($parts as $part) {
            if (filemtime($part) < now()->subMinutes(self::IDLE_MINUTES)->getTimestamp()) {
                File::delete($part);
            }
        }
    }

    private function removeStaleParts(string $directory): void
    {
        foreach (glob($directory.'/*.part') ?: [] as $part) {
            if (filemtime($part) < now()->subHours(self::STALE_HOURS)->getTimestamp()) {
                File::delete($part);
            }
        }
    }

    public function authorize(ActionRequest $request): bool
    {
        return SendStaffMessage::make()->authorize($request);
    }

    public function rules(): array
    {
        return [
            'upload_id' => ['required', 'uuid'],
            'offset'    => ['required', 'integer', 'min:0'],
            'chunk'     => ['required', 'file', 'max:'.self::CHUNK_KILOBYTES],
        ];
    }

    /**
     * @return array{size: int}
     */
    public function asController(StaffConversation $staffConversation, ActionRequest $request): array
    {
        return ['size' => $this->handle($request->user(), $request->validated('upload_id'), (int) $request->validated('offset'), $request->file('chunk')->getPathname())];
    }
}
