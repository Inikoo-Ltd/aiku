<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video;

use App\Models\Helpers\HostedVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Throwable;

/**
 * HELP-5131: copies every Vimeo video the catalogue and the website blocks link to onto the video bucket, through the same conversion as a
 * staff upload, and records Vimeo id => hosted URL in storage/app/vimeo-videos.json. It changes no row; the
 * links are switched afterwards from that file. Videos already in the file are skipped, so it can be run again.
 */
class CopyVimeoVideos
{
    use AsAction;

    public const string MAP_FILE = 'vimeo-videos.json';

    public const string ACCOUNT_CSV_FILE = 'vimeo-videos.csv';

    public const string VIMEO_ID_PATTERN = '#^https?://(?:player\.)?vimeo\.com/(?:video/)?(\d+)#';

    public string $commandSignature = 'videos:copy-from-vimeo {--limit=0 : Copy at most this many videos} {--all : Also copy the account videos nothing links to, and save their details to storage/app/vimeo-videos.csv}';

    public string $commandDescription = 'Copy the Vimeo videos the catalogue links to onto the video bucket (HELP-5131)';

    /**
     * @return array{copied: list<string>, failed: array<string, string>}
     */
    public function handle(string $vimeoToken, int $limit = 0, ?callable $progress = null, bool $wholeAccount = false): array
    {
        $map    = self::map();
        $ids    = $wholeAccount ? self::linkedVimeoIds()->merge($this->accountVideoIds($vimeoToken))->unique()->values() : self::linkedVimeoIds();
        $ids    = $ids->reject(fn (string $id) => isset($map[$id]))->values();
        $ids    = $limit > 0 ? $ids->take($limit) : $ids;
        $copied = [];
        $failed = [];

        foreach ($ids as $id) {
            try {
                $map[$id] = $this->copy($vimeoToken, $id);
                Storage::disk('local')->put(self::MAP_FILE, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                $copied[] = $id;
                $progress && $progress($id, $map[$id]);
            } catch (Throwable $exception) {
                $failed[$id] = $exception->getMessage();
                $progress && $progress($id, null, $exception->getMessage());
            }
        }

        return ['copied' => $copied, 'failed' => $failed];
    }

    /**
     * @return array<string, string>
     */
    public static function map(): array
    {
        $json = Storage::disk('local')->get(self::MAP_FILE);

        return $json ? json_decode($json, true) : [];
    }

    /**
     * @return Collection<int, string>
     */
    public static function linkedVimeoIds(): Collection
    {
        $columns = [
            'products'                  => 'video_url',
            'trade_units'               => 'video_url',
            'master_assets'             => 'video_url',
            'product_categories'        => 'desc_video_url',
            'master_product_categories' => 'desc_video_url',
        ];

        $catalogueIds = collect($columns)
            ->flatMap(fn (string $column, string $table) => DB::table($table)->where($column, 'ilike', '%vimeo.com/%')->distinct()->pluck($column))
            ->map(fn (string $url) => preg_match(self::VIMEO_ID_PATTERN, $url, $match) ? $match[1] : null);

        $webBlockIds = DB::table('web_blocks')->whereRaw('layout::text ilike ?', ['%vimeo.com/%'])->pluck('layout')
            ->flatMap(fn (string $layout) => preg_match_all('#vimeo\.com/(?:video/)?(\d{6,})#', $layout, $matches) ? $matches[1] : []);

        return $catalogueIds->merge($webBlockIds)
            ->filter()
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function accountVideoIds(string $vimeoToken): Collection
    {
        $rows = collect();
        $next = '/me/videos?per_page=100&fields=uri,name,description,duration,tags.name,parent_folder.name,created_time';

        while ($next) {
            $page = Http::withToken($vimeoToken)
                ->accept('application/vnd.vimeo.*+json;version=3.4')
                ->get('https://api.vimeo.com'.$next)
                ->throw()
                ->json();

            foreach ($page['data'] ?? [] as $video) {
                $rows->push([
                    Str::afterLast($video['uri'], '/'),
                    $video['name'] ?? '',
                    $video['description'] ?? '',
                    $video['duration'] ?? '',
                    collect($video['tags'] ?? [])->pluck('name')->implode(', '),
                    $video['parent_folder']['name'] ?? '',
                    $video['created_time'] ?? '',
                ]);
            }

            $next = $page['paging']['next'] ?? null;
        }

        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['vimeo_id', 'title', 'description', 'duration_seconds', 'tags', 'folder', 'uploaded_at']);
        $rows->each(fn (array $row) => fputcsv($csv, $row));
        rewind($csv);
        Storage::disk('local')->put(self::ACCOUNT_CSV_FILE, stream_get_contents($csv));

        $rows->each(fn (array $row) => HostedVideo::where('vimeo_id', $row[0])->whereNull('title')->update(['title' => $row[1]]));

        return $rows->pluck(0);
    }

    private function copy(string $vimeoToken, string $id): string
    {
        $video = Http::withToken($vimeoToken)
            ->accept('application/vnd.vimeo.*+json;version=3.4')
            ->get("https://api.vimeo.com/videos/$id", ['fields' => 'name,download'])
            ->throw()
            ->json();

        $download = collect($video['download'] ?? [])
            ->filter(fn (array $file) => !empty($file['link']))
            ->sortByDesc(fn (array $file) => [($file['quality'] ?? '') === 'source', $file['width'] ?? 0])
            ->first();

        if (!$download) {
            throw new RuntimeException('Vimeo gave no download link; check the token has the video_files scope.');
        }

        $sourcePath = sys_get_temp_dir().'/vimeo-'.$id.'-'.Str::ulid();

        try {
            Http::timeout(StoreHostedVideo::CONVERT_TIMEOUT_SECONDS)->sink($sourcePath)->get($download['link'])->throw();

            $url = StoreHostedVideo::run($sourcePath);
            HostedVideo::where('key', 'v/'.Str::afterLast($url, '/v/'))->update(['vimeo_id' => $id, 'title' => $video['name'] ?? null]);

            return $url;
        } finally {
            @unlink($sourcePath);
        }
    }

    public function asCommand(Command $command): int
    {
        $token = trim((string) $command->secret('Vimeo access token'));
        if ($token === '') {
            $command->error('A Vimeo access token is needed.');

            return 1;
        }

        $command->info(self::linkedVimeoIds()->count().' Vimeo videos linked, '.count(self::map()).' already copied.');

        $result = $this->handle($token, (int) $command->option('limit'), function (string $id, ?string $url, ?string $error = null) use ($command) {
            $error ? $command->error("$id: $error") : $command->line("$id => $url");
        }, (bool) $command->option('all'));

        $command->info(count($result['copied']).' copied, '.count($result['failed']).' failed. Map: storage/app/'.self::MAP_FILE);

        return $result['failed'] ? 1 : 0;
    }
}
