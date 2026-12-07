<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 04 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Models\Web\Website;
use DomainException;
use Illuminate\Support\Str;

/**
 * Where a link the assistant writes may go (decided 4 Dec 2026, INI-639): plain https, without user:password, to a
 * website of a shop of this group or one of its subdomains, or to a social network.
 */
trait WithMcpLinkChecks
{
    public const array SOCIAL_DOMAINS = ['facebook.com', 'instagram.com', 'youtube.com', 'youtu.be', 'linkedin.com', 'tiktok.com', 'x.com', 'twitter.com', 'pinterest.com'];

    public const int MAX_URL_LENGTH = 2048;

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

    /**
     * @return array<string, mixed>
     */
    protected function urlParts(string $url): array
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
}
