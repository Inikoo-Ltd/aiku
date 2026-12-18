<?php

namespace App\Actions\Web\WebsiteFeaturedLine;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Models\Catalogue\Shop;
use App\Models\Web\WebsiteFeaturedLine;
use App\Models\Web\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Lorisleiva\Actions\ActionRequest;

/**
 * Hands a pinned or removed line back to the automatic choice, which picks it up on its next run.
 */
class DeleteWebsiteFeaturedLineOverride extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithWebsiteFeaturedLineScope;

    public function handle(WebsiteFeaturedLine $line): void
    {
        $website = $line->website;
        $line->delete();

        RefreshWebsiteFeaturedLines::run($website);

        foreach (RefreshWebsiteFeaturedLines::make()->webpagesShowingLines($website) as $webpage) {
            BreakWebpageCache::run($webpage);
        }
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function asController(Shop $shop, Website $website, WebsiteFeaturedLine $websiteFeaturedLine, ActionRequest $request): void
    {
        $this->ensureWebsiteFeaturedLineScope($shop, $website, $websiteFeaturedLine);
        $this->initialisationFromShop($shop, $request);

        $this->handle($websiteFeaturedLine);
    }
}
