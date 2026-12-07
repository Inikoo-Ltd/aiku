<?php

namespace App\Actions\Web\Redirect;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\PurgeVarnishPath;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Actions\Web\Website\HydrateRedirect;
use App\Models\Web\Redirect;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\ActionRequest;

class DeleteRedirect extends OrgAction
{
    use WithWebEditAuthorisation;

    public function handle(Redirect $redirect): void
    {
        $redirect->delete();

        Cache::forget(config('iris.cache.webpage_path.prefix').'_'.$redirect->website_id.'_'.$redirect->from_path);
        PurgeVarnishPath::run($redirect->website, $redirect->from_path);
        HydrateRedirect::run($redirect->redirectTo ?? $redirect->website);
    }

    public function asController(Redirect $redirect, ActionRequest $request)
    {
        $this->initialisationFromShop($redirect->shop, $request);

        $this->handle($redirect);
        PurgeCloudflareWebsitePages::purgeSoon($redirect->website);
    }
}
