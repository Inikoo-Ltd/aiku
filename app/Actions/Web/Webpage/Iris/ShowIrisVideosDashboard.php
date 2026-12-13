<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 13 Dec 2026 09:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage\Iris;

use App\Actions\Iris\Blog\IndexIrisBlogs;
use App\Actions\Web\Webpage\Traits\WithIrisBlogBreadcrumbs;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Http\Resources\Web\BlogsIrisResource;
use App\Models\Web\Webpage;
use App\Models\Web\Website;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowIrisVideosDashboard
{
    use AsAction;
    use WithIrisBlogBreadcrumbs;

    private const SUB_TYPES = [WebpageSubTypeEnum::VIDEOS];

    public function handle(Website $website): LengthAwarePaginator
    {
        return IndexIrisBlogs::make()->handle($website, IndexIrisBlogs::PREFIX, self::SUB_TYPES);
    }

    public function asController(ActionRequest $request): LengthAwarePaginator
    {
        /** @var Website $website */
        $website = $request->input('website');

        abort_unless($this->hasVideos($website), 404);

        return $this->handle($website);
    }

    /**
     * Every website answers /videos, so a website that has not published a video yet has no such page rather than an empty one.
     */
    public function hasVideos(Website $website): bool
    {
        return Webpage::where('website_id', $website->id)
            ->where('type', WebpageTypeEnum::BLOG)
            ->where('sub_type', WebpageSubTypeEnum::VIDEOS)
            ->where('state', WebpageStateEnum::LIVE)
            ->exists();
    }

    public function htmlResponse(LengthAwarePaginator $blogs, ActionRequest $request): Response
    {
        /** @var Website $website */
        $website = $request->input('website');

        return Inertia::render(
            'BlogDashboard',
            [
                'breadcrumbs' => $this->getIrisBlogDashboardBreadcrumbs(WebpageSubTypeEnum::VIDEOS),
                'title'       => __('Videos'),
                'blog_category' => WebpageSubTypeEnum::VIDEOS->value,
                'data'  => BlogsIrisResource::collection($blogs),
            ]
        )->table(IndexIrisBlogs::make()->tableStructure($website, IndexIrisBlogs::PREFIX, self::SUB_TYPES));
    }
}
