<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 21 Sep 2023 11:35:41 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage\UI;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\WithMobileCheck;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Http\Resources\Web\WebBlockTypesResource;
use App\Http\Resources\Web\WebpageWorkshopResource;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\Organisation;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowWebpageWorkshop extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithMobileCheck;

    public function asController(Organisation $organisation, Shop $shop, Website $website, Webpage $webpage, ActionRequest $request): Webpage
    {
        $this->initialisationFromShop($shop, $request);

        return $webpage;
    }

    /** @noinspection PhpUnusedParameterInspection */
    public function inFulfilment(Organisation $organisation, Fulfilment $fulfilment, Website $website, Webpage $webpage, ActionRequest $request): Webpage
    {
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $webpage;
    }

    public function htmlResponse(Webpage $webpage, ActionRequest $request): Response
    {
        $website = $webpage->website;
        $url = $website->domain.'/'.$webpage->url;
        if ($website->is_migrating) {
            $url = 'https://v2.'.$url;
        } else {
            $url = 'https://'.$url;
        }
        $webBlockTypes = $this
            ->organisation
            ->group
            ->webBlockTypes()
            ->where('fixed', false)
            ->where('scope', 'webpage')
            ->whereJsonContains('website_type', $website->shop->type)
            ->where(function ($q) use ($website) {
                $q->whereJsonContains('shop_availability', $website->shop->slug)
                    ->orWhere('shop_availability', '[]');
            })
            ->get();
        if (!in_array($webpage->sub_type, [WebpageSubTypeEnum::PRODUCT, WebpageSubTypeEnum::FAMILY])) {
            $webBlockTypes = $this->organisation->group
                ->webBlockTypes()
                ->where('fixed', false)
                ->where('scope', 'webpage')
                ->where('name', 'not like', '%see-also%')
                ->whereJsonContains('website_type', $website->shop->type)
                ->where(function ($q) use ($website) {
                    $q->whereJsonContains('shop_availability', $website->shop->slug)
                        ->orWhere('shop_availability', '[]');
                })
                ->get();
        }

        $canonicalPath = parse_url($webpage->canonical_url ?? '', PHP_URL_PATH);

        return Inertia::render(
            'Org/Web/WebpageWorkshop',
            [
                'title'         => $webpage->code.' '.__("workshop"),
                'breadcrumbs'   => $this->getBreadcrumbs(
                    $request->route()->getName(),
                    $request->route()->originalParameters()
                ),
                'pageHead'      => [
                    'title'      => $webpage->code,
                    'afterTitle' => [
                        'label' => '..' . $canonicalPath,
                    ],
                    'icon'       => [
                        'title' => __('Webpage'),
                        'icon'  => 'fal fa-browser'
                    ],
                    'iconRight'  => $webpage->state->stateIcon()[$webpage->state->value],
                    'model'      => __('Workshop'),

                    'actions' => [
                        [
                            'type'  => 'button',
                            'style' => 'exit',
                            'label' => __('Exit workshop'),
                            'route' => [
                                'name'       => preg_replace('/workshop$/', 'show', $request->route()->getName()),
                                'parameters' => array_values($request->route()->originalParameters()),
                            ]
                        ],
                        [
                            'type'  => 'button',
                            'style' => 'save',
                            'key'   => 'publish',
                            'label' => __('publish'),
                            'route' => [
                                'name'       => 'grp.models.webpage.publish',
                                'parameters' => $webpage->id,
                                'method'     => 'post'
                            ]
                        ],
                    ],
                ],
                'url'           => $url,
                'webpage'       => WebpageWorkshopResource::make($webpage)->getArray(),
                'lock' => GetWebpageLock::run($webpage, $request->user()),
                'webBlockTypes' => WebBlockTypesResource::collection($webBlockTypes),
                'editable'      => $webpage->canBeEditedBy($request->user()),
                'mobile_check' => $this->mobileCheckProps('webpage', route('grp.websites.preview', ['website' => $website->slug, 'webpage' => $webpage->slug, 'mode' => 'iris']), $request->user(), $website->shop, true),
            ]
        );
    }

    public function getBreadcrumbs(string $routeName, array $routeParameters): array
    {
        return ShowWebpage::make()->getBreadcrumbs(
            $routeName,
            $routeParameters,
            suffix: '('.__('Workshop').')'
        );
    }


}
