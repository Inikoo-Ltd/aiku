<?php

/*
 * author Arya Permana - Kirin
 * created on 12-03-2025-11h-27m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Web\Redirect;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\PurgeVarnishPath;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Actions\Web\Website\HydrateRedirect;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Models\Web\Redirect;
use App\Models\Web\Webpage;
use App\Actions\Web\Webpage\BanVarnishWebpage;
use App\Rules\NoDomainString;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateRedirect extends OrgAction
{
    use WithActionUpdate;
    use WithWebEditAuthorisation;

    public function handle(Redirect $redirect, array $modelData): Redirect
    {
        if (Arr::exists($modelData, 'path')) {
            $path = Arr::get($modelData, 'path');
            $url = $redirect->website->domain.'/'.$path;
            data_set($modelData, 'url', $url);
        }
        $previousToWebpageId = $redirect->to_webpage_id;
        $redirect            = $this->update($redirect, $modelData);

        $toWebpage = Webpage::find($redirect->to_webpage_id);

        if ($webpage = $redirect->webpage) {
            $webpage->update([
                'redirect_webpage_id'   => $toWebpage->id
            ]);
        }

        HydrateRedirect::run($toWebpage);
        if ($previousToWebpageId != $toWebpage->id && $previousWebpage = Webpage::find($previousToWebpageId)) {
            HydrateRedirect::run($previousWebpage);
            BanVarnishWebpage::run($previousWebpage);
        }

        $this->breakCache($redirect, $toWebpage);

        return $redirect;
    }

    private function breakCache(Redirect $redirect, ?Webpage $toWebpage): void
    {
        $key = config('iris.cache.webpage_path.prefix').'_'.$redirect->website_id.'_'.$redirect->from_path;
        Cache::forget($key);

        PurgeVarnishPath::run($redirect->website, $redirect->from_path);

        BreakWebpageCache::run($redirect->webpage);
        BreakWebpageCache::run($toWebpage);
    }

    public function rules(): array
    {
        return [
            'type'                     => ['sometimes', Rule::enum(RedirectTypeEnum::class)],
            'path'                     => ['sometimes', 'string', new NoDomainString()],
            'to_webpage_id' => [
                'required',
                Rule::exists(Webpage::class, 'id')->where('website_id', $this->shop->website->id)->where('state', WebpageStateEnum::LIVE),
            ],
        ];
    }

    public function action(Redirect $redirect, array $modelData): Redirect
    {
        $this->asAction       = true;
        $this->initialisationFromShop($redirect->shop, $modelData);

        return $this->handle($redirect, $this->validatedData);
    }

    public function asController(Redirect $redirect, ActionRequest $request)
    {
        $this->initialisationFromShop($redirect->shop, $request);

        $redirect = $this->handle($redirect, $this->validatedData);
        PurgeCloudflareWebsitePages::purgeSoon($redirect->website);

        return $redirect;
    }


}
