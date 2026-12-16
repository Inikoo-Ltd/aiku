<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Helpers\Video\UI;

use App\Actions\Helpers\Video\PublishHostedVideoOnWebsite;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\UI\Websites\WebsitesDashboard;
use App\Http\Resources\Helpers\HostedVideosResource;
use App\InertiaTable\InertiaTable;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Helpers\HostedVideo;
use App\Models\Web\Website;
use App\Services\QueryBuilder;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;

class IndexHostedVideos extends OrgAction
{
    use WithShopPpcPermissions;

    /**
     * Videos live in WebOps (HELP-5302), not in the Overview, so webmasters get them without
     * seeing the Overview's sales and stock figures.
     */
    public function authorize(ActionRequest $request): bool
    {
        return $this->canViewHostedVideos($request->user());
    }

    public function handle(): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->where('hosted_videos.title', 'ilike', "%$value%")
                    ->orWhere('hosted_videos.vimeo_id', $value);
            });
        });

        return QueryBuilder::for(HostedVideo::class)
            ->with(['webpages.website.shop.language', 'webpages.shop', 'webpages.organisation'])
            ->defaultSort('-created_at')
            ->allowedSorts(['title', 'vimeo_id', 'size', 'created_at'])
            ->allowedFilters([$globalSearch])
            ->withPaginator(null)
            ->withQueryString();
    }

    public function tableStructure(): Closure
    {
        return function (InertiaTable $table) {
            $table
                ->withGlobalSearch()
                ->withEmptyState(['title' => __('No videos yet'), 'count' => 0])
                ->column(key: 'poster', label: ['fal', 'fa-image'])
                ->column(key: 'title', label: __('Title'), sortable: true)
                ->column(key: 'vimeo_id', label: __('Vimeo'), sortable: true)
                ->column(key: 'pages', label: __('Websites'))
                ->column(key: 'size', label: __('Size'), sortable: true, align: 'right')
                ->column(key: 'created_at', label: __('Added'), sortable: true)
                ->column(key: 'actions', label: '')
                ->defaultSort('-created_at');
        };
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle();
    }

    public function htmlResponse(LengthAwarePaginator $videos, ActionRequest $request): Response
    {
        return Inertia::render(
            'Org/Web/HostedVideos',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => __('Videos'),
                'pageHead'    => [
                    'title'     => __('Videos'),
                    'iconRight' => [
                        'title' => __('Videos'),
                        'icon'  => 'fal fa-video'
                    ],
                ],
                'data'        => HostedVideosResource::collection($videos),
                'websites'    => $this->websites(),
                'canEdit'     => $request->user()->authTo(['group-webmaster.edit', 'group-webmaster.media-edit']),
            ]
        )->table($this->tableStructure());
    }

    /**
     * Websites a video can get a blog page on: the live websites of shops that sell, with the language their
     * pages are written in (HELP-5315).
     *
     * @return list<array{id: int, name: string, language: string, language_name: string}>
     */
    private function websites(): array
    {
        return Website::query()
            ->where('state', WebsiteStateEnum::LIVE)
            ->whereHas('shop', fn ($query) => $query->whereIn('type', [ShopTypeEnum::B2B, ShopTypeEnum::B2C, ShopTypeEnum::DROPSHIPPING]))
            ->with('shop.language')
            ->orderBy('name')
            ->get(['id', 'shop_id', 'name', 'domain'])
            ->map(fn (Website $website) => [
                'id'            => $website->id,
                'name'          => $website->name.' · '.$website->domain,
                'language'      => PublishHostedVideoOnWebsite::languageCode($website),
                'language_name' => $website->shop->language?->name ?? 'English',
            ])
            ->all();
    }

    public function getBreadcrumbs(): array
    {
        return array_merge(
            WebsitesDashboard::make()->getBreadcrumbs(),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.websites.videos.index'],
                        'label' => __('Videos'),
                        'icon'  => 'fal fa-video'
                    ],
                ],
            ]
        );
    }
}
