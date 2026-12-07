<?php

/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created: Mon, 07 Dec 2026
 * Copyright (c) 2026, Inikoo
 */

namespace App\Actions\Web\Redirect;

use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Redirect;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Re-points redirects that send visitors to a website's storefront to the page given for them in a spreadsheet
 * (HELP-5115). Every sheet is read; a sheet needs a "From URL" and a "New URL Destination" column, and each row
 * belongs to the website whose domain is in its From URL. Only redirects that still point to the storefront are
 * changed, to a live page of the same website, through UpdateRedirect so caches are cleared as in the UI.
 * Nothing is saved unless told to apply, and running it again changes nothing already done.
 */
class RepointRedirectsFromSpreadsheet
{
    use AsAction;

    public const string FROM_HEADER = 'from url';

    public const string TO_HEADER = 'new url destination';

    public string $commandSignature = 'website:repoint_redirects_from_spreadsheet
        {file : path to the spreadsheet (.xlsx)}
        {--website=* : only these website slugs; every website in the file when left out}
        {--apply : change the redirects; without it nothing is saved}';

    public string $commandDescription = 'Point redirects that go to the storefront to the pages given in a spreadsheet (dry run unless --apply)';

    /**
     * @param  array<int, string>  $websiteSlugs
     *
     * @return Collection<int, array{website: string, from: string, to: string, status: string}>
     */
    public function handle(string $path, array $websiteSlugs = [], bool $apply = false): Collection
    {
        return $this->readRows($path)
            ->groupBy(fn (array $row) => $this->domainOf($row['from']))
            ->flatMap(function (Collection $rows, string $domain) use ($websiteSlugs, $apply) {
                $website = Website::whereRaw('lower(domain) = ?', [$domain])->first();
                if ($websiteSlugs && !in_array($website?->slug, $websiteSlugs)) {
                    return [];
                }

                if (!$website) {
                    return $rows->map(fn (array $row) => ['website' => $domain, 'from' => $row['from'], 'to' => $row['to'], 'status' => 'error: no website with domain '.$domain]);
                }

                $redirects    = Redirect::where('website_id', $website->id)->get()->groupBy(fn (Redirect $redirect) => $this->normalise((string) $redirect->from_url));
                $liveWebpages = Webpage::where('website_id', $website->id)->where('state', WebpageStateEnum::LIVE)->get(['id', 'url', 'canonical_url']);
                $livePages    = $liveWebpages->groupBy(fn (Webpage $webpage) => $this->normalise((string) $webpage->canonical_url));
                $livePaths    = $liveWebpages->pluck('url')->flip();

                return $rows->map(fn (array $row) => [
                    'website' => $website->slug,
                    'from'    => $row['from'],
                    'to'      => $row['to'],
                    'status'  => $this->repoint(
                        $redirects->get($this->normalise($row['from'])),
                        $livePages->get($this->normalise($row['to'])),
                        $livePaths,
                        $website->storefront_id,
                        $apply
                    ),
                ]);
            })->values();
    }

    /**
     * @param  Collection<int, Redirect>|null  $redirects
     * @param  Collection<int, Webpage>|null  $targets
     * @param  Collection<string, int>  $livePaths
     */
    private function repoint(?Collection $redirects, ?Collection $targets, Collection $livePaths, ?int $storefrontId, bool $apply): string
    {
        if (!$redirects) {
            return 'error: no redirect from this url';
        }
        if ($redirects->count() > 1) {
            return 'error: several redirects from this url';
        }
        if (!$targets) {
            return 'error: the new url is not a live page of this website';
        }
        if ($targets->count() > 1) {
            return 'error: several live pages have the new url';
        }

        $redirect = $redirects->first();
        $target   = $targets->first();

        if ($redirect->to_webpage_id === $target->id) {
            return 'unchanged';
        }

        if ($redirect->to_webpage_id !== $storefrontId) {
            return 'skipped: no longer points to the storefront';
        }

        if ($livePaths->has($redirect->from_path)) {
            return 'skipped: the old page is live again';
        }

        if ($apply) {
            UpdateRedirect::make()->action($redirect, ['to_webpage_id' => $target->id]);

            return 'changed';
        }

        return 'change';
    }

    /**
     * @return Collection<int, array{from: string, to: string}>
     */
    private function readRows(string $path): Collection
    {
        $rows = collect();

        foreach (IOFactory::load($path)->getAllSheets() as $sheet) {
            $sheetRows = $sheet->toArray(null, true, false);
            $header    = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($sheetRows) ?? []);
            $fromIndex = array_search(self::FROM_HEADER, $header, true);
            $toIndex   = array_search(self::TO_HEADER, $header, true);
            if ($fromIndex === false || $toIndex === false) {
                continue;
            }

            foreach ($sheetRows as $sheetRow) {
                $from = trim((string) ($sheetRow[$fromIndex] ?? ''));
                $to   = trim((string) ($sheetRow[$toIndex] ?? ''));
                if ($from !== '' && $to !== '') {
                    $rows->push(['from' => $from, 'to' => $to]);
                }
            }
        }

        return $rows;
    }

    private function normalise(string $url): string
    {
        return rtrim(strtolower(trim($url)), '/');
    }

    private function domainOf(string $url): string
    {
        return Str::of($this->normalise($url))->after('://')->before('/')->replaceStart('www.', '')->toString();
    }

    public function asCommand(Command $command): int
    {
        $path = $command->argument('file');
        if (!is_readable($path)) {
            $command->error("Cannot read $path");

            return 1;
        }

        $apply   = (bool) $command->option('apply');
        $results = $this->handle($path, $command->option('website'), $apply);

        $command->table(
            ['Website', 'Status', 'Rows'],
            $results->groupBy(fn (array $row) => $row['website'].'|'.Str::before($row['status'], ':'))
                ->map(fn (Collection $rows, string $key) => [...explode('|', $key), $rows->count()])
                ->sort()
                ->values()
                ->all()
        );

        $problems = $results->filter(fn (array $row) => str_starts_with($row['status'], 'error') || str_starts_with($row['status'], 'skipped'));
        if ($problems->isNotEmpty()) {
            $command->table(['Website', 'From', 'To', 'Status'], $problems->map(fn (array $row) => array_values($row))->all());
        }

        if (!$apply) {
            $command->info('Dry run: nothing was changed. Run again with --apply to change the rows marked change.');
        }

        return 0;
    }
}
