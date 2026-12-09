<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 11:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;
use Throwable;

/**
 * Shop videos (product, trade unit, master and category videos) live on their own R2 bucket in a Cloudflare account
 * kept apart from the main one (HELP-5131), served from the video domain. Each upload is converted to an H.264/AAC MP4
 * that starts playing before it has fully downloaded, and its poster frame sits beside it with the same name and .jpg.
 * The stored value is the plain URL, so leaving Cloudflare means copying the files and repointing the domain.
 */
class StoreHostedVideo
{
    use AsObject;

    public const string DISK = 'video-r2';

    public const int MAX_UPLOAD_BYTES = 2 * 1024 * 1024 * 1024;

    public const int UPLOAD_LINK_HOURS = 2;

    public const int CONVERT_TIMEOUT_SECONDS = 1700;

    public const array UPLOAD_CONTENT_TYPES = [
        'mp4'  => 'video/mp4',
        'mov'  => 'video/quicktime',
        'm4v'  => 'video/x-m4v',
        'webm' => 'video/webm',
    ];

    public const string INCOMING_KEY_PATTERN = '#^incoming/[0-9A-Z]{26}\.(mp4|mov|m4v|webm)$#';

    /**
     * Converts the file at $sourcePath, stores the video and its poster, and returns the video's public URL.
     */
    public function handle(string $sourcePath): string
    {
        $workDirectory = sys_get_temp_dir().'/hosted-video-'.Str::ulid();
        File::ensureDirectoryExists($workDirectory);

        try {
            $video  = $workDirectory.'/video.mp4';
            $poster = $workDirectory.'/poster.jpg';

            $this->convert($sourcePath, $video);
            $this->takePoster($video, $poster);

            $key = 'v/'.md5_file($video);
            $this->store($key.'.mp4', $video, 'video/mp4');
            $this->storePoster($key.'.jpg', $poster);
            HostedVideo::updateOrCreate(['key' => $key.'.mp4'], ['size' => filesize($video)]);

            return self::publicUrl($key.'.mp4');
        } finally {
            File::deleteDirectory($workDirectory);
        }
    }

    /**
     * The browser PUTs the file straight to R2 with this link, because a request through Aiku stops at 45 seconds.
     * The content type is signed, so the browser must send exactly the one returned here.
     *
     * @return array{key: string, url: string, content_type: string}
     */
    public static function uploadLink(string $extension): array
    {
        $key         = 'incoming/'.Str::ulid().'.'.$extension;
        $contentType = self::UPLOAD_CONTENT_TYPES[$extension];
        $link        = Storage::disk(self::DISK)->temporaryUploadUrl(
            $key,
            now()->addHours(self::UPLOAD_LINK_HOURS),
            ['ContentType' => $contentType]
        );

        return [
            'key'          => $key,
            'url'          => $link['url'],
            'content_type' => $contentType,
        ];
    }

    /**
     * The browser's upload into incoming/ must be there and within the size limit before it is converted.
     */
    public static function checkIncomingUpload(string $incomingKey): void
    {
        $disk = Storage::disk(self::DISK);

        try {
            $size = $disk->fileSize($incomingKey);
        } catch (Throwable) {
            throw ValidationException::withMessages(['video_upload' => __('The uploaded video was not found. Please upload it again.')]);
        }

        if ($size > self::MAX_UPLOAD_BYTES) {
            $disk->delete($incomingKey);
            throw ValidationException::withMessages(['video_upload' => __('The video is larger than 2 GB.')]);
        }
    }

    public static function publicUrl(string $key): string
    {
        return rtrim((string) config('filesystems.disks.'.self::DISK.'.url'), '/').'/'.$key;
    }

    public static function isHostedVideo(?string $url): bool
    {
        $videoHost = parse_url((string) config('filesystems.disks.'.self::DISK.'.url'), PHP_URL_HOST);

        return $url && $videoHost && parse_url($url, PHP_URL_HOST) === $videoHost;
    }

    public static function posterUrl(?string $videoUrl): ?string
    {
        if (!self::isHostedVideo($videoUrl)) {
            return null;
        }

        return preg_replace('/\.mp4$/', '.jpg', $videoUrl);
    }

    private function convert(string $sourcePath, string $target): void
    {
        Process::timeout(self::CONVERT_TIMEOUT_SECONDS)->run([
            config('services.ffmpeg.path', 'ffmpeg'),
            '-y',
            '-i', $sourcePath,
            '-map', '0:v:0',
            '-map', '0:a:0?',
            '-vf', "scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '23',
            '-pix_fmt', 'yuv420p',
            '-c:a', 'aac',
            '-b:a', '128k',
            '-ac', '2',
            '-movflags', '+faststart',
            $target,
        ])->throw();

        if (!is_file($target) || filesize($target) === 0) {
            throw new RuntimeException('The video could not be converted.');
        }
    }

    /**
     * The first frame, so the poster matches the picture the video starts on; a video that opens on a blank frame (one
     * flat colour, black or an empty backdrop) gets the frame one second in instead. $video may be a path or a URL.
     */
    public function takePoster(string $video, string $poster): void
    {
        $this->takeFrame($video, $poster, '0');

        if (!$this->hasFrame($poster)) {
            throw new RuntimeException('The poster frame could not be taken.');
        }

        if (!$this->isBlank($poster)) {
            return;
        }

        $later = $poster.'.later.jpg';
        $this->takeFrame($video, $later, '1');

        if ($this->hasFrame($later) && !$this->isBlank($later)) {
            rename($later, $poster);
        }

        @unlink($later);
    }

    public function storePoster(string $key, string $poster): void
    {
        $this->store($key, $poster, 'image/jpeg');
    }

    private function takeFrame(string $video, string $frame, string $second): void
    {
        Process::timeout(120)->run([
            config('services.ffmpeg.path', 'ffmpeg'),
            '-y',
            '-ss', $second,
            '-i', $video,
            '-frames:v', '1',
            '-q:v', '3',
            $frame,
        ]);
    }

    private function hasFrame(string $frame): bool
    {
        return is_file($frame) && filesize($frame) > 0;
    }

    private function isBlank(string $frame): bool
    {
        $image = @imagecreatefromjpeg($frame);

        if (!$image) {
            return false;
        }

        $sample = imagescale($image, 16, 16);
        $levels = [];

        for ($x = 0; $x < 16; $x++) {
            for ($y = 0; $y < 16; $y++) {
                $rgb      = imagecolorat($sample, $x, $y);
                $levels[] = ((($rgb >> 16) & 0xFF) + (($rgb >> 8) & 0xFF) + ($rgb & 0xFF)) / 3;
            }
        }

        $mean     = array_sum($levels) / count($levels);
        $variance = array_sum(array_map(fn (float $level) => ($level - $mean) ** 2, $levels)) / count($levels);

        return $mean < 20 || sqrt($variance) < 8;
    }

    private function store(string $key, string $path, string $contentType): void
    {
        $stream = fopen($path, 'r');

        try {
            Storage::disk(self::DISK)->writeStream($key, $stream, [
                'ContentType'  => $contentType,
                'CacheControl' => 'public, max-age=31536000, immutable',
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
