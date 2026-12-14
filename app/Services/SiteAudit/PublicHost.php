<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Services\SiteAudit;

use Closure;
use GuzzleHttp\Promise\Create;
use Psr\Http\Message\RequestInterface;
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

    /** @var array<string, array{0: string|false|null, 1: int}> */
    private static array $cache = [];

    private static ?Closure $resolver = null;

    public static function resolveWith(?Closure $resolver): void
    {
        self::$resolver = $resolver;
        self::$cache    = [];
    }

    public static function allows(string $url): bool
    {
        return self::publicAddress(self::host($url)) !== false;
    }

    /**
     * Guzzle middleware for the fetches of a site that is not ours: every request, redirects
     * included, connects to the public address its host was checked on, so a DNS answer that
     * changes after the check cannot reach a private one.
     */
    public static function pinned(): Closure
    {
        return fn (callable $handler) => function (RequestInterface $request, array $options) use ($handler) {
            $uri     = $request->getUri();
            $host    = self::host((string) $uri);
            $address = self::publicAddress($host);

            if ($address === false) {
                return Create::rejectionFor(new RuntimeException(__(':url is not a public internet address.', ['url' => (string) $uri])));
            }

            if ($address !== null && !filter_var($host, FILTER_VALIDATE_IP)) {
                $port                              = $uri->getPort() ?? ($uri->getScheme() === 'http' ? 80 : 443);
                $options['curl'][CURLOPT_RESOLVE] = [$host.':'.$port.':'.(str_contains($address, ':') ? '['.$address.']' : $address)];
            }

            return $handler($request, $options);
        };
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

    private static function host(string $url): string
    {
        return trim(strtolower((string) parse_url($url, PHP_URL_HOST)), '[]');
    }

    /**
     * The address to connect to when every address of the host is public, null when it does not
     * resolve, false when one is not public.
     */
    private static function publicAddress(string $host): string|false|null
    {
        if ($host === '') {
            return false;
        }

        [$address, $checkedAt] = self::$cache[$host] ?? [null, 0];

        if ($checkedAt && time() - $checkedAt < self::CACHE_SECONDS) {
            return $address;
        }

        if (count(self::$cache) >= self::CACHE_MAX_HOSTS) {
            self::$cache = [];
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (self::$resolver ?? self::resolve(...))($host);
        $isPublic  = collect($addresses)->every(fn (string $address) => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false);
        $address   = $isPublic ? (array_values($addresses)[0] ?? null) : false;

        self::$cache[$host] = [$address, time()];

        return $address;
    }

    /**
     * @return array<int, string>
     */
    private static function resolve(string $host): array
    {
        return [...(gethostbynamel($host) ?: []), ...array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')];
    }
}
