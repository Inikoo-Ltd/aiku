<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Services\SeoApi;

/**
 * The SEO site and audit the SEO API requests made inside run() belong to, so their cost can be
 * traced per site and per audit (INI-685). SeoApiRequest reads it when a request is logged.
 */
class SeoApiContext
{
    private static ?int $seoSiteId = null;

    private static ?int $seoAuditId = null;

    public static function run(?int $seoSiteId, ?int $seoAuditId, callable $callback): mixed
    {
        [$previousSite, $previousAudit] = [self::$seoSiteId, self::$seoAuditId];
        [self::$seoSiteId, self::$seoAuditId] = [$seoSiteId, $seoAuditId];

        try {
            return $callback();
        } finally {
            [self::$seoSiteId, self::$seoAuditId] = [$previousSite, $previousAudit];
        }
    }

    public static function seoSiteId(): ?int
    {
        return self::$seoSiteId;
    }

    public static function seoAuditId(): ?int
    {
        return self::$seoAuditId;
    }
}
