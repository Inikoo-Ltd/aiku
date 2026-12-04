<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Web\Website;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Links and pictures the assistant may put in a mailshot (Raul's call, 4 Dec 2026): links only over https to a website
 * of a shop of this group or to a social network, pictures only from aiku's media server or already in this email.
 * A person uploads any new picture in the workshop.
 */
trait WithMailshotLinks
{
    public const array SOCIAL_DOMAINS = ['facebook.com', 'instagram.com', 'youtube.com', 'youtu.be', 'linkedin.com', 'tiktok.com', 'x.com', 'twitter.com', 'pinterest.com'];

    public const int MAX_URL_LENGTH = 2048;

    public const array LINK_PATHS = [
        'button' => ['link' => 'descriptor.button.href'],
        'image'  => ['link' => 'descriptor.image.href', 'picture' => 'descriptor.image.src'],
    ];

    /**
     * What the links and pictures of one email are checked against.
     *
     * @return array{link_domains: array<int, string>, media_host: ?string, email_pictures: array<int, string>}
     */
    protected function linkContext(int $groupId, array $layout): array
    {
        $pictures = [];
        array_walk_recursive($layout, function ($value, $key) use (&$pictures) {
            if ($key === 'src' && is_string($value) && str_starts_with($value, 'https://')) {
                $pictures[$value] = true;
            }
        });

        return [
            'link_domains'   => self::websiteDomains($groupId),
            'media_host'     => parse_url((string) config('img-proxy.base_url'), PHP_URL_HOST) ?: null,
            'email_pictures' => array_keys($pictures),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function websiteDomains(int $groupId): array
    {
        return Website::where('group_id', $groupId)->whereNotNull('domain')->pluck('domain')
            ->map(fn (string $domain) => Str::of($domain)->lower()->trim()->after('://')->before('/')->replaceStart('www.', '')->toString())
            ->filter()->unique()->sort()->values()->all();
    }

    protected function checkedLink(string $href, array $context): string
    {
        $href  = trim($href);
        $parts = $this->urlParts($href);
        $host  = $parts['host'] ?? '';

        $allowed = collect([...$context['link_domains'], ...self::SOCIAL_DOMAINS])->contains(fn (string $domain) => $host === $domain || str_ends_with($host, '.'.$domain));
        if (!$allowed) {
            throw new DomainException("links may only go to a website of this group's shops or to a social network (".implode(', ', self::SOCIAL_DOMAINS)."); $host is neither");
        }

        return $href;
    }

    protected function checkedPicture(string $src, array $context): string
    {
        $src   = trim($src);
        $parts = $this->urlParts($src);

        if (($parts['host'] ?? '') !== $context['media_host'] && !in_array($src, $context['email_pictures'], true)) {
            throw new DomainException('a picture must be one uploaded to aiku ('.$context['media_host'].') or one already in this email; a person uploads new pictures in the workshop');
        }

        return $src;
    }

    /**
     * @return array<string, mixed>
     */
    private function urlParts(string $url): array
    {
        $parts = parse_url($url);
        $valid = $url !== ''
            && mb_strlen($url) <= self::MAX_URL_LENGTH
            && !preg_match('/[\s"\'<>\\\\]/', $url)
            && is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);

        if (!$valid) {
            throw new DomainException("'".Str::limit($url, 80)."' is not a plain https address");
        }

        return [...$parts, 'host' => strtolower($parts['host'])];
    }

    private function setLink(array &$layout, array $change, array $aliases, array $context): string
    {
        $found  = $this->locate($layout, $change['id'] ?? null, $aliases);
        $module = $this->assertBlockFree($layout, $found);
        $block  = self::blockType($module);
        $href   = trim((string) ($change['href'] ?? ''));

        if (!in_array($block, ['button', 'image'], true)) {
            throw new DomainException('only a button or an image has a link to set; links inside texts change in the workshop');
        }
        if ($href === '' && $block === 'button') {
            throw new DomainException('a button needs a link');
        }

        $module = &$layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'][$found['module']];
        $before = (string) Arr::get($module, "descriptor.$block.href");
        Arr::set($module, "descriptor.$block.href", $href === '' ? '' : $this->checkedLink($href, $context));

        return Str::squish("link $block ".$this->quoted($module).': '.($before ?: '-').' → '.($href ?: 'no link'));
    }

    private function setPicture(array &$layout, array $change, array $aliases, array $context): string
    {
        $found  = $this->locate($layout, $change['id'] ?? null, $aliases);
        $module = $this->assertBlockFree($layout, $found);
        if (self::blockType($module) !== 'image') {
            throw new DomainException('set_image needs an image block');
        }

        $module = &$layout['page']['rows'][$found['row']]['columns'][$found['column']]['modules'][$found['module']];
        $before = (string) Arr::get($module, 'descriptor.image.src');
        Arr::set($module, 'descriptor.image.src', $this->checkedPicture((string) ($change['src'] ?? ''), $context));
        if (array_key_exists('alt', $change) && $change['alt'] !== null) {
            Arr::set($module, 'descriptor.image.alt', $this->plainAlt((string) $change['alt']));
        }

        return 'picture '.($before ?: '-').' → '.Arr::get($module, 'descriptor.image.src');
    }

    private function plainAlt(string $alt): string
    {
        $alt = trim($alt);
        if ($this->hasMarkup($alt) || mb_strlen($alt) > 500) {
            throw new DomainException('a picture description is plain text, up to 500 characters');
        }

        return $alt;
    }
}
