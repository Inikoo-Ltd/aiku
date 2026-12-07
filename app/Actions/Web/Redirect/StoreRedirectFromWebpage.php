<?php

/*
 * author Louis Perez
 * created on 28-04-2026-11h-01m
 * GitHub: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\Web\Redirect;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Web\Webpage\BreakWebpageCache;
use App\Actions\Web\Webpage\PurgeVarnishPath;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Actions\Web\Website\HydrateRedirect;
use App\Actions\Web\Redirect\Traits\WithStoreRedirect;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\UI\Web\WebpageTabsEnum;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Models\Web\Redirect;
use App\Models\Web\Webpage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect as FacadesRedirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class StoreRedirectFromWebpage extends OrgAction
{
    use WithStoreRedirect;
    use WithWebEditAuthorisation;

    private Webpage $webpage;
    private mixed $disableReload;

    public function handle(Webpage $webpage, array $modelData): Redirect
    {
        $website = $webpage->website;
        data_set($modelData, 'group_id', $webpage->group_id);
        data_set($modelData, 'organisation_id', $webpage->organisation_id);
        data_set($modelData, 'shop_id', $webpage->shop_id);
        data_set($modelData, 'website_id', $website->id);

        data_set($modelData, 'type', RedirectTypeEnum::PERMANENT->value); // Todo: check this
        data_set($modelData, 'to_webpage_id', $webpage->id);

        $this->disableReload = Arr::pull($modelData, 'disableReload', false);

        $redirect = Redirect::create($modelData);

        HydrateRedirect::run($webpage);

        $key = config('iris.cache.webpage_path.prefix').'_'.$webpage->website_id.'_'.$redirect->from_path;
        Cache::forget($key);

        PurgeVarnishPath::run($website, $redirect->from_path);
        if ($redirect->from_webpage_id) {
            $fromWebpage = Webpage::find($redirect->from_webpage_id);
            if ($fromWebpage) {
                BreakWebpageCache::run($fromWebpage);
            }
        }

        return $redirect;
    }

    public function rules(): array
    {
        return [
            'type'          => [
                'required',
                Rule::enum(RedirectTypeEnum::class)
            ],
            'from_path'     => [
                'required',
                'string',
                'max:2048',
                Rule::unique(Webpage::class, 'url')
                    ->where(fn ($query) => $query->where('website_id', $this->shop->website->id)->where('state', 'live')->where('deleted_at')),
                Rule::unique(Redirect::class, 'from_path')
                    ->where(fn ($query) => $query->where('website_id', $this->shop->website->id))
            ],
            'from_url'      => [
                'required',
                'string',
                'max:2048',
                Rule::unique(Redirect::class, 'from_url')
                    ->where(fn ($query) => $query->where('website_id', $this->shop->website->id)),
            ],
            'disableReload' => [
                'sometimes',
                'boolean'
            ]
        ];
    }

    public function htmlResponse(Redirect $redirect): RedirectResponse
    {
        if ($this->disableReload) {
            return redirect()->back()->with('notification', [
                'status'      => 'success',
                'title'       => __('Success!'),
                'description' => __('Created new redirect route for this webpage'),
            ]);
        }

        if ($redirect->shop->type == ShopTypeEnum::FULFILMENT) {
            return FacadesRedirect::route(
                'grp.org.fulfilments.show.web.webpages.show',
                [
                    'organisation' => $redirect->organisation->slug,
                    'fulfilment'   => $redirect->shop->fulfilment->slug,
                    'website'      => $redirect->website->slug,
                    'webpage'      => $this->webpage->slug,
                    'tab'          => WebpageTabsEnum::REDIRECTS->value,
                ]
            );
        }

        return FacadesRedirect::route(
            'grp.org.shops.show.web.webpages.show',
            [
                'organisation' => $this->webpage->organisation->slug,
                'shop'         => $this->webpage->shop->slug,
                'website'      => $this->webpage->website->slug,
                'webpage'      => $this->webpage->slug,
                'tab'          => WebpageTabsEnum::REDIRECTS->value,
            ]
        );
    }

    public function asController(Webpage $webpage, ActionRequest $request): Redirect
    {
        $this->webpage = $webpage;
        $this->initialisationFromShop($webpage->shop, $request);

        $redirect = $this->handle($webpage, $this->validatedData);
        PurgeCloudflareWebsitePages::purgeSoon($webpage->website);

        return $redirect;
    }

    public function action(Webpage $webpage, array $modelData): Redirect
    {
        $this->asAction = true;
        $this->webpage = $webpage;
        $this->initialisationFromShop($webpage->shop, $modelData);

        return $this->handle($webpage, $this->validatedData);
    }
}
