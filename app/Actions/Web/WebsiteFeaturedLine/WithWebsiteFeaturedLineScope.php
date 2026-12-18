<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Models\Catalogue\Shop;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\Website;

trait WithWebsiteFeaturedLineScope
{
    protected function ensureWebsiteFeaturedLineScope(Shop $shop, Website $website, ?WebsiteFeaturedLine $line = null): void
    {
        if ($website->shop_id !== $shop->id || ($line && $line->website_id !== $website->id)) {
            abort(404);
        }
    }
}
