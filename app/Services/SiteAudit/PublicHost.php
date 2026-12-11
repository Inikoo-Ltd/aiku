<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services\SiteAudit;

use Closure;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Whether a host typed by staff, or found on a site that is not ours, may be fetched: it must not
 * resolve to a private, loopback, link-local or reserved address. A host that does not resolve is
 * let through, since nothing can be fetched from it.
 */
class PublicHost
{
    private const int CACHE_SECONDS = 300;

    private const int CACHE_MAX_HOSTS = 1000;

    /** @var array<string, array{0: bool, 1: int}> */
    private static array $cache = [];

    private static ?Closure $resolver = null;

    public static function resolveWith(?Closure $resolver): void
    {
        self::$resolver = $resolver;
        self::$cache    = [];
    }

    public static function allows(string $url): bool
    {
        $host = trim(strtolower((string) parse_url($url, PHP_URL_HOST)), '[]');

        if ($host === '') {
            return false;
        }

        [$isAllowed, $checkedAt] = self::$cache[$host] ?? [null, 0];

        if ($isAllowed !== null && time() - $checkedAt < self::CACHE_SECONDS) {
            return $isAllowed;
        }

        if (count(self::$cache) >= self::CACHE_MAX_HOSTS) {
            self::$cache = [];
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (self::$resolver ?? self::resolve(...))($host);
        $isAllowed = collect($addresses)->every(fn (string $address) => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false);

        self::$cache[$host] = [$isAllowed, time()];

        return $isAllowed;
    }

    /**
     * Guzzle's `allow_redirects` option, refusing a redirect to a host that is not public.
     *
     * @return array{max: int, on_redirect: Closure}
     */
    public static function redirects(int $max = 5): array
    {
        return [
            'max'         => $max,
            'on_redirect' => function (mixed $request, mixed $response, UriInterface $uri) {
                if (!self::allows((string) $uri)) {
                    throw new RuntimeException(__('Redirected to :url, which is not a public internet address.', ['url' => (string) $uri]));
                }
            },
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function resolve(string $host): array
    {
        return [...(gethostbynamel($host) ?: []), ...array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')];
    }
}
