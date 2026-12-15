<?php

/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created: Mon, 07 Dec 2026
 * Copyright (c) 2026, Inikoo
 */

namespace App\Actions\Web\Redirect;

use App\Actions\Web\Webpage\PurgeVarnishPath;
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
 *
 * HELP-5257: "Old URL" / "New URL" columns (and .csv files) are read too. An old URL with no redirect of its own is
 * matched by its last path segment, as the storefront does. With --any-target a redirect is re-pointed wherever it
 * goes now, and with --create an old URL with no redirect gets a new 301, unless its path is a live page.
 *
 * HELP-5277: a "Recommended Destination URL" column is read as the new URL.
 */
class RepointRedirectsFromSpreadsheet
{
    use AsAction;

    /** @var array<int, string> */
    public const array FROM_HEADERS = ['from url', 'old url'];

    /** @var array<int, string> */
    public const array TO_HEADERS = ['new url destination', 'new url', 'recommended destination url'];

    public string $commandSignature = 'website:repoint_redirects_from_spreadsheet
        {file : path to the spreadsheet (.xlsx or .csv)}
        {--website=* : only these website slugs; every website in the file when left out}
        {--any-target : also re-point redirects that do not go to the storefront}
        {--create : add a redirect for an old url that has none}
        {--apply : change the redirects; without it nothing is saved}';

    public string $commandDescription = 'Point redirects that go to the storefront to the pages given in a spreadsheet (dry run unless --apply)';

    /**
     * @param  array<int, string>  $websiteSlugs
     *
     * @return Collection<int, array{website: string, from: string, to: string, status: string}>
     */
    public function handle(string $path, array $websiteSlugs = [], bool $apply = false, bool $anyTarget = false, bool $create = false): Collection
    {
        return $this->readRows($path)
            ->groupBy(fn (array $row) => $this->domainOf($row['from']))
            ->flatMap(function (Collection $rows, string $domain) use ($websiteSlugs, $apply, $anyTarget, $create) {
                $website = Website::whereRaw('lower(domain) = ?', [$domain])->first();
                if ($websiteSlugs && !in_array($website?->slug, $websiteSlugs)) {
                    return [];
                }

                if (!$website) {
                    return $rows->map(fn (array $row) => ['website' => $domain, 'from' => $row['from'], 'to' => $row['to'], 'status' => 'error: no website with domain '.$domain]);
                }

                $allRedirects = Redirect::where('website_id', $website->id)->get();
                $redirects    = $allRedirects->groupBy(fn (Redirect $redirect) => $this->normalise((string) $redirect->from_url));
                $byPath       = $allRedirects->groupBy(fn (Redirect $redirect) => strtolower((string) $redirect->from_path));
                $liveWebpages = Webpage::where('website_id', $website->id)->where('state', WebpageStateEnum::LIVE)->get(['id', 'url', 'canonical_url']);
                $livePages    = $liveWebpages->groupBy(fn (Webpage $webpage) => $this->normalise((string) $webpage->canonical_url));
                $livePaths    = $liveWebpages->pluck('url')->flip();
                $rowsPerPath  = $rows->countBy(fn (array $row) => $this->lastSegment($row['from']));

                return $rows->map(fn (array $row) => [
                    'website' => $website->slug,
                    'from'    => $row['from'],
                    'to'      => $row['to'],
                    'status'  => $this->repoint(
                        $website,
                        $row['from'],
                        $redirects->get($this->normalise($row['from'])) ?? $byPath->get($this->lastSegment($row['from'])),
                        $livePages->get($this->normalise($row['to'])),
                        $livePaths,
                        $apply,
                        $anyTarget,
                        $create,
                        $rowsPerPath->get($this->lastSegment($row['from'])) > 1
                    ),
                ]);
            })->values();
    }

    /**
     * @param  Collection<int, Redirect>|null  $redirects
     * @param  Collection<int, Webpage>|null  $targets
     * @param  Collection<string, int>  $livePaths
     */
    private function repoint(Website $website, string $from, ?Collection $redirects, ?Collection $targets, Collection $livePaths, bool $apply, bool $anyTarget, bool $create, bool $sharesPathWithOtherRows): string
    {
        if (!$redirects && !$create) {
            return 'error: no redirect from this url';
        }
        if ($sharesPathWithOtherRows) {
            return 'error: several rows end with the same path';
        }
        if ($redirects && $redirects->count() > 1) {
            return 'error: several redirects from this url';
        }
        if (!$targets) {
            return 'error: the new url is not a live page of this website';
        }
        if ($targets->count() > 1) {
            return 'error: several live pages have the new url';
        }

        $target = $targets->first();

        if (!$redirects) {
            if ($livePaths->has($this->lastSegment($from))) {
                return 'skipped: the old url is a live page';
            }
            if ($apply) {
                StoreRedirectFromWebsite::make()->action($website, [
                    'from_url' => $this->pathOf($from),
                    'to_url'   => $target->id,
                ]);
                $this->purgeFullPath($website, $from);

                return 'created';
            }

            return 'create';
        }

        $redirect = $redirects->first();

        if ($redirect->to_webpage_id === $target->id) {
            return 'unchanged';
        }

        if (!$anyTarget && $redirect->to_webpage_id !== $website->storefront_id) {
            return 'skipped: no longer points to the storefront';
        }

        if ($livePaths->has($redirect->from_path)) {
            return 'skipped: the old page is live again';
        }

        if ($apply) {
            UpdateRedirect::make()->action($redirect, ['to_webpage_id' => $target->id]);
            $this->purgeFullPath($website, $from);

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
            $fromIndex = $this->columnOf($header, self::FROM_HEADERS);
            $toIndex   = $this->columnOf($header, self::TO_HEADERS);
            if ($fromIndex === null || $toIndex === null) {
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

    /**
     * @param  array<int, string>  $header
     * @param  array<int, string>  $names
     */
    private function columnOf(array $header, array $names): ?int
    {
        foreach ($names as $name) {
            $index = array_search($name, $header, true);
            if ($index !== false) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Varnish keys a cached answer by the full request path, while redirects purge only "/<last segment>"
     */
    private function purgeFullPath(Website $website, string $from): void
    {
        $path = $this->pathOf($from);
        if (str_contains($path, '/')) {
            PurgeVarnishPath::run($website, $path);
        }
    }

    private function pathOf(string $url): string
    {
        return Str::of($this->normalise($url))->after('://')->after('/')->toString();
    }

    private function lastSegment(string $url): string
    {
        return Str::afterLast($this->pathOf($url), '/');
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
        $results = $this->handle($path, $command->option('website'), $apply, (bool) $command->option('any-target'), (bool) $command->option('create'));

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
            $command->info('Dry run: nothing was changed. Run again with --apply to change the rows marked change or create.');
        }

        return 0;
    }
}
