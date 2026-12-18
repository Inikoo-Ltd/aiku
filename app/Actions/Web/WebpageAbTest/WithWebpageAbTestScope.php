<?php

namespace App\Actions\Web\WebpageAbTest;

use App\Models\Catalogue\Shop;
use App\Models\Web\WebpageAbTest;
use App\Models\Web\Website;

trait WithWebpageAbTestScope
{
    protected function ensureWebpageAbTestScope(Shop $shop, Website $website, ?WebpageAbTest $webpageAbTest = null): void
    {
        if ($website->shop_id !== $shop->id) {
            abort(404);
        }

        if ($webpageAbTest && $webpageAbTest->website_id !== $website->id) {
            abort(404);
        }
    }
}
