<?php

/*
 * Author: Raul A Perusquía-Flores <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquía-Flores
 */

namespace App\Actions\Web\Seo;

use App\Models\Web\SeoSite;
use App\Services\GoogleAnalytics\Ga4Client;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The GA4 properties the group's service account sees, for Check access on an SEO site (INI-760).
 */
class ListSeoSiteGa4Properties
{
    use AsAction;

    /**
     * @return array<int, array{property: string, name: string, account: string, hosts: array<int, string>, matches_domain: bool}>
     */
    public function handle(SeoSite $site): array
    {
        return Ga4Client::listProperties($site);
    }
}
