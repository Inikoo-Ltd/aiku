<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Web\Webpage;
use App\Models\Web\Website;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Links and pictures the assistant may set on a webpage block. A link to a page of the same website is stored as the
 * workshop's internal link (webpage id, url and canonical url), any other one as an external https link to a website
 * of this group or a social network. Pictures can only be one already on this page: its whole source (original and
 * the avif, webp and png copies the media server made) is copied, so a person uploads any new picture in the workshop.
 */
trait WithWebpageLinks
{
    use WithMcpLinkChecks;

    public const array LINK_KEYS = ['link', 'link_data'];

    public const array LINK_TARGETS = ['_self', '_blank'];

    /**
     * The links of a block by path: link objects the workshop's link field edits (button.link, images.N.link_data…).
     *
     * @return array<string, ?string>
     */
    public static function layoutLinks(array $layout): array
    {
        $links = [];
        $walk  = function ($node, string $path) use (&$walk, &$links) {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                if (in_array($key, ['container', 'properties'], true)) {
                    continue;
                }
                $childPath = "$path.$key";
                if (in_array($key, self::LINK_KEYS, true) && ($value === null || (is_array($value) && (array_key_exists('href', $value) || array_key_exists('type', $value))))) {
                    $links[$childPath] = is_array($value) ? ($value['href'] ?? null) : null;

                    continue;
                }
                $walk($value, $childPath);
            }
        };
        $walk(Arr::get($layout, 'data.fieldValue'), 'data.fieldValue');

        return $links;
    }

    /**
     * The pictures of a block by path: objects holding a source with an original, outside styling.
     *
     * @return array<string, string>
     */
    public static function layoutPictures(array $layout): array
    {
        $pictures = [];
        $walk     = function ($node, string $path) use (&$walk, &$pictures) {
            if (!is_array($node)) {
                return;
            }
            if (is_array($node['source'] ?? null) && is_string($node['source']['original'] ?? null) && $node['source']['original'] !== '') {
                $pictures[$path] = $node['source']['original'];
            }
            foreach ($node as $key => $value) {
                if (!in_array($key, ['container', 'properties', 'source'], true)) {
                    $walk($value, "$path.$key");
                }
            }
        };
        $walk(Arr::get($layout, 'data.fieldValue'), 'data.fieldValue');

        return $pictures;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function pagePictureSources(array $blocks): array
    {
        $sources = [];
        foreach ($blocks as $block) {
            $walk = function ($node) use (&$walk, &$sources) {
                if (!is_array($node)) {
                    return;
                }
                if (is_array($node['source'] ?? null) && is_string($node['source']['original'] ?? null)) {
                    $sources[$node['source']['original']] ??= $node['source'];
                }
                foreach ($node as $value) {
                    $walk($value);
                }
            };
            $walk($block['layout']);
        }

        return $sources;
    }

    private function setBlockLink(array &$blocks, array $change, Website $website): string
    {
        $index = $this->unlockedBlock($blocks, $change, 'restyle');
        $block = &$blocks[$index];
        $path  = (string) ($change['path'] ?? '');
        $links = self::layoutLinks($block['layout']);
        if (!array_key_exists($path, $links)) {
            throw new DomainException($path === '' ? 'set_link needs the path of the link, as listed under the block\'s links' : "$path is not a link of this block; use the paths listed under its links");
        }

        $target = (string) ($change['target'] ?? data_get($block['layout'], "$path.target") ?? '_self');
        if (!in_array($target, self::LINK_TARGETS, true)) {
            throw new DomainException('target must be _self (same tab) or _blank (new tab)');
        }

        $link = $this->linkTo((string) ($change['href'] ?? ''), $website);
        data_set($block['layout'], $path, [...$link, 'target' => $target]);

        return 'link '.$this->describeBlock($block).': '.($links[$path] ?? '-').' → '.$link['href'];
    }

    /**
     * @return array<string, mixed>
     */
    private function linkTo(string $href, Website $website): array
    {
        $href = trim($href);
        if ($href === '') {
            throw new DomainException('set_link needs the href to link to');
        }
        if (str_starts_with($href, '//')) {
            throw new DomainException("'".Str::limit($href, 80)."' is not a plain https address");
        }

        $domain = Str::of($website->domain)->lower()->replaceStart('www.', '')->toString();
        $host   = str_starts_with($href, '/') ? $domain : strtolower((string) parse_url($href, PHP_URL_HOST));
        if (!str_starts_with($href, '/')) {
            $this->urlParts($href);
        }

        if ($host === $domain || $host === 'www.'.$domain) {
            if (preg_match('/[\s"\'<>\\\\?#]/', $href)) {
                throw new DomainException('a link to a page of this website is its plain path, such as /about-us');
            }
            $webpage = collect($this->pathCandidates($website, $href))
                ->map(fn (string $path) => Webpage::where('website_id', $website->id)->where('url', $path)->first())
                ->filter()
                ->first();
            if (!$webpage) {
                throw new DomainException("no page of {$website->domain} answers to $href");
            }

            return [
                'type'          => 'internal',
                'id'            => $webpage->id,
                'url'           => $webpage->url,
                'href'          => $webpage->canonical_url,
                'canonical_url' => $webpage->canonical_url,
            ];
        }

        return [
            'type' => 'external',
            'id'   => null,
            'url'  => null,
            'href' => $this->checkedLink($href, ['link_domains' => self::websiteDomains($website->group_id)]),
        ];
    }

    private function setBlockPicture(array &$blocks, array $change): string
    {
        $index    = $this->unlockedBlock($blocks, $change, 'restyle');
        $sources  = $this->pagePictureSources($blocks);
        $block    = &$blocks[$index];
        $path     = (string) ($change['path'] ?? '');
        $pictures = self::layoutPictures($block['layout']);
        if (!array_key_exists($path, $pictures)) {
            throw new DomainException($path === '' ? 'set_image needs the path of the picture, as listed under the block\'s pictures' : "$path is not a picture of this block; use the paths listed under its pictures");
        }

        $src = trim((string) ($change['src'] ?? ''));
        if (!isset($sources[$src])) {
            throw new DomainException('a picture must be one already on this page (an original listed under pictures); a person uploads new pictures in the workshop');
        }

        data_set($block['layout'], "$path.source", $sources[$src]);
        if (array_key_exists('alt', $change) && $change['alt'] !== null) {
            $alt = trim((string) $change['alt']);
            if ($this->hasMarkup($alt) || mb_strlen($alt) > 500) {
                throw new DomainException('a picture description is plain text, up to 500 characters');
            }
            data_set($block['layout'], "$path.alt", $alt);
        }

        return 'picture '.$this->describeBlock($block).': '.Str::limit($pictures[$path], 70).' → '.Str::limit($src, 70);
    }

    private function hasMarkup(string $value): bool
    {
        return $value !== strip_tags($value) || preg_match('/[<>]/', $value);
    }
}
