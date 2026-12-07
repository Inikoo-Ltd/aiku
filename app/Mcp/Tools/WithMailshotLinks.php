<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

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
    use WithMcpLinkChecks;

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

    protected function checkedPicture(string $src, array $context): string
    {
        $src   = trim($src);
        $parts = $this->urlParts($src);

        if (($parts['host'] ?? '') !== $context['media_host'] && !in_array($src, $context['email_pictures'], true)) {
            throw new DomainException('a picture must be one uploaded to aiku ('.$context['media_host'].') or one already in this email; a person uploads new pictures in the workshop');
        }

        return $src;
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
