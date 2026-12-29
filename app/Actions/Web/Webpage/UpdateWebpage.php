<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 28 Jan 2024 10:31:14 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Web\Webpage;

use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithWebEditAuthorisation;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\UI\WithImageSeo;
use App\Actions\Traits\WithActionUpdate;
use App\Actions\Web\Webpage\Traits\WithTrimmedWebpageUrl;
use App\Actions\Web\Webpage\Traits\WithWebpageHydrators;
use App\Actions\Catalogue\Product\BreakProductInWebpagesCache;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateHasLiveWebpage;
use App\Actions\Web\Redirect\StoreRedirect;
use App\Actions\Web\Redirect\UpdateRedirect;
use App\Actions\Web\Website\Cloudflare\PurgeCloudflareWebsitePages;
use App\Enums\Web\Redirect\RedirectTypeEnum;
use App\Enums\Web\Webpage\WebpageSubTypeEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Webpage\WebpageTypeEnum;
use App\Http\Resources\Web\WebpageResource;
use App\Models\Catalogue\Product;
use App\Models\Web\Redirect;
use App\Models\Web\Webpage;
use App\Rules\AlphaDashSlash;
use App\Rules\NotReservedIrisPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Lorisleiva\Actions\ActionRequest;

class UpdateWebpage extends OrgAction
{
    use WithWebEditAuthorisation;
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithImageSeo;
    use WithWebpageHydrators;
    use WithTrimmedWebpageUrl;

    private Webpage $webpage;

    public function handle(Webpage $webpage, array $modelData): Webpage
    {
        $oldSeoData = $webpage->seo_data;
        $oldUrl     = $webpage->url;


        $productData = [];
        if (Arr::has($modelData, 'product_name')) {
            $productData['name'] = Arr::pull($modelData, 'product_name');
        }
        if (Arr::has($modelData, 'product_description')) {
            $productData['description'] = Arr::pull($modelData, 'product_description');
        }
        if (Arr::has($modelData, 'product_description_extra')) {
            $productData['description_extra'] = Arr::pull($modelData, 'product_description_extra');
        }
        // Prepare new SEO data, keeping the keys that are not being submitted
        $newData = $oldSeoData ?? [];

        // Merge structured_data properly
        data_set(
            $newData,
            'structured_data',
            Arr::pull($modelData, 'structured_data', Arr::get($oldSeoData, 'structured_data', []))
        );

        if (Arr::has($modelData, 'seo_image_alt')) {
            data_set($newData, 'image_alt', Arr::pull($modelData, 'seo_image_alt'));
        }

        if (Arr::has($modelData, 'use_title_prefix_suffix')) {
            data_set($newData, 'use_title_prefix_suffix', (bool) Arr::pull($modelData, 'use_title_prefix_suffix'));
        }

        // Example: reassign back to model or continue processing
        $modelData['seo_data'] = $newData;


        if (Arr::has($modelData, 'seo_image_url')) {
            $seoImageUrl = Arr::get($modelData, 'seo_image_url');
            $modelData['seo_image_url'] = $seoImageUrl !== null && $seoImageUrl !== '' ? $seoImageUrl : null;
        }

        $imageSeo = Arr::pull($modelData, 'seo_image');
        if ($imageSeo) {
            $modelData['seo_image_url'] = null;
            $webpage = $this->processSeoImage([
                'image' => $imageSeo
            ], $webpage);

            $source = $webpage->imageSources(1200, 1200, 'seoImage');

            if (!Arr::get($modelData, 'seo_data')) {
                data_set($oldSeoData, 'image', $source);
                data_set($modelData, 'seo_data', $oldSeoData);
            } else {
                data_set($modelData, 'seo_data.image', $source);
            }
        }

        if (Arr::has($modelData, 'state_data')) {

            if (Arr::has($modelData, 'state_data.state')) {
                data_set($modelData, 'state', Arr::get($modelData, 'state_data.state'));

                if (Arr::get($modelData, 'state_data.state') == WebpageStateEnum::CLOSED->value && $webpage->state != WebpageStateEnum::CLOSED) {
                    data_set($modelData, 'closed_at', now());
                }
            }

            if (Arr::has($modelData, 'state_data.redirect_webpage_id')) {
                data_set($modelData, 'redirect_webpage_id', Arr::get($modelData, 'state_data.redirect_webpage_id'));
            }

            if (Arr::get($modelData, 'state_data.state') == 'closed' && $webpage->type != WebpageTypeEnum::SYSTEM_PAGE) {
                $redirect = $webpage->redirectedTo ?? Redirect::where('website_id', $webpage->website_id)->where('from_path', $webpage->url)->first();
                if ($redirect) {
                    $redirect->update([
                        'from_webpage_id'   => $webpage->id
                    ]);
                    $redirect->refresh();
                    UpdateRedirect::make()->action($redirect, [
                        'to_webpage_id' => Arr::get($modelData, 'state_data.redirect_webpage_id')
                    ]);
                } else {
                    StoreRedirect::make()->action($webpage, [
                        'type'          => RedirectTypeEnum::PERMANENT,
                        'to_webpage_id' => Arr::get($modelData, 'state_data.redirect_webpage_id')
                    ]);
                }
            } else {
                Redirect::where('from_path', $webpage->url)->where('website_id', $webpage->website->id)->delete();

                if (Arr::has($modelData, 'state_data.state') && Arr::get($modelData, 'state_data.state') != WebpageStateEnum::CLOSED->value) {
                    data_set($modelData, 'redirect_webpage_id', null);
                    Redirect::where('from_webpage_id', $webpage->id)->delete();
                    Cache::forget(config('iris.cache.webpage_path.prefix').'_'.$webpage->website_id.'_'.strtolower($webpage->url));
                }
            }

            if ($webpage->model instanceof Product) {
                ProductHydrateHasLiveWebpage::run($webpage->model);
            }

            data_forget($modelData, 'state_data');

        }

        if (Arr::has($modelData, 'webpage_title_prefix')) {
            data_set($modelData, 'settings.webpage.title_prefix', Arr::pull($modelData, 'webpage_title_prefix', null));
        }

        if (Arr::has($modelData, 'webpage_title_suffix')) {
            data_set($modelData, 'settings.webpage.title_suffix', Arr::pull($modelData, 'webpage_title_suffix', null));
        }

        if (Arr::has($modelData, 'show_price')) {
            data_set($modelData, 'settings.webpage.show_price', Arr::pull($modelData, 'show_price', false));
        }

        $subType = Arr::has($modelData, 'sub_type')
            ? WebpageSubTypeEnum::fromValue(Arr::get($modelData, 'sub_type'))
            : $webpage->sub_type;

        if ($subType?->isHiddenFromSearchEngines()) {
            foreach ($subType->searchEngineVisibility() as $field => $isVisible) {
                data_set($modelData, $field, $isVisible);
            }
        }

        $isPublishedOnReopening = in_array(Arr::get($modelData, 'state'), [WebpageStateEnum::LIVE, WebpageStateEnum::LIVE->value], true)
            && PublishBlankWebpage::run($webpage);

        $webpage = $this->update($webpage, $modelData, ['data', 'settings']);

        $changes = Arr::except($webpage->getChanges(), ['updated_at', 'last_fetched_at']);


        if ($webpage->model instanceof Product && !empty($productData)) {
            UpdateProduct::make()->action($webpage->model, $productData);
        }


        if (Arr::has($changes, 'url')) {
            ProcessUpdateWebpageUrl::dispatch($webpage, $oldUrl);
        } elseif (Arr::has($changes, 'sub_type') && $webpage->type == WebpageTypeEnum::BLOG) {
            UpdateWebpageCanonicalUrl::dispatch($webpage, false);
        }

        if ($isPublishedOnReopening || Arr::has($changes, 'state')) {
            $this->dispatchWebpageHydrators($webpage);
        }

        BreakWebpageCache::run($webpage);
        BreakProductInWebpagesCache::make()->breakCache($webpage);
        return $webpage;
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $this->trimSlashesFromUrl();

        $seoImageUrl = trim((string) $this->get('seo_image_url', ''));
        if ($seoImageUrl !== '' && !preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $seoImageUrl)) {
            $this->set('seo_image_url', 'https://'.$seoImageUrl);
        }
    }

    public function rules(): array
    {
        $rules = [
            'url'                            => [
                'sometimes',
                'required',
                'ascii',
                'lowercase',
                'max:255',
                new AlphaDashSlash(),
                new NotReservedIrisPath(),
                Rule::unique('webpages', 'url')
                    ->where(function ($query) {
                        return $query
                            ->where('website_id', $this->webpage->website_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($this->webpage->id),
            ],
            'code'                           => [
                'sometimes',
                'required',
                'ascii',
                'max:64',
                'alpha_dash',
                Rule::unique('webpages', 'code')
                    ->where(function ($query) {
                        return $query
                            ->where('website_id', $this->webpage->website_id)
                            ->whereNull('deleted_at');
                    })
                    ->ignore($this->webpage->id),
            ],
            'seo_image'                      => [
                'sometimes',
                'nullable',
                File::image()
                    ->max(12 * 1024)
            ],
            'seo_image_url'                  => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'seo_image_alt'                  => ['sometimes', 'nullable', 'string', 'max:255'],
            'use_title_prefix_suffix'        => ['sometimes', 'boolean'],
            'seo_data'                       => ['sometimes', 'array'],
            'structured_data'                => ['sometimes', 'nullable', 'string'],
            'level'                          => ['sometimes', 'integer'],
            'sub_type'                       => $this->subTypeRules(),
            'type'                           => ['sometimes', Rule::enum(WebpageTypeEnum::class)],
            'state_data'                     => ['sometimes', 'array'],
            'state_data.state'               => ['sometimes', Rule::enum(WebpageStateEnum::class)],
            'state_data.redirect_webpage_id' => [
                $this->webpage->type == WebpageTypeEnum::SYSTEM_PAGE
                    ? 'sometimes'
                    : 'required_if:state_data.state,'.WebpageStateEnum::CLOSED->value,
                'exists:webpages,id'
            ],
            'webpage_type'                   => ['sometimes', 'array'],
            'ready_at'                       => ['sometimes', 'date'],
            'live_at'                        => ['sometimes', 'date'],
            'title'                          => ['sometimes', 'string'],
            'show_in_parent'                 => ['sometimes', 'nullable', 'boolean'],
            'allow_fetch'                    => ['sometimes', 'nullable', 'boolean'],
            'description'                    => ['sometimes', 'nullable', 'string'],
            'product_name'                   => ['sometimes', 'required', 'max:250', 'string'],
            'product_description'            => ['sometimes', 'required', 'max:1500'],
            'product_description_extra'      => ['sometimes', 'nullable', 'max:65500'],
            'breadcrumb_label'               => ['sometimes', 'nullable', 'string', 'max:40'],
            'index_page'                     => ['sometimes', 'nullable', 'boolean'],
            'follow_link'                    => ['sometimes', 'nullable', 'boolean'],
            'webpage_title_prefix'           => ['sometimes', 'nullable', 'string'],
            'webpage_title_suffix'           => ['sometimes', 'nullable', 'string'],
            'show_price'                     => ['sometimes', 'nullable', 'boolean'],
        ];

        if ($this->asAction) {
            $rules['seo_image_id'] = ['sometimes', 'nullable', Rule::exists('media', 'id')->where('group_id', $this->organisation->group_id)];
        }

        if (!$this->strict) {
            $rules                   = $this->noStrictUpdateRules($rules);
            $rules['migration_data'] = ['sometimes', 'array'];
        }

        return $rules;
    }

    /**
     * A blog converted from a mailshot is edited with the Beefree builder, which the workshop picks
     * by the mailshot sub type, so the sub type is locked to keep the builder and its stored layout
     * in step.
     *
     * @return array<int, mixed>
     */
    protected function subTypeRules(): array
    {
        $rules = ['sometimes', Rule::enum(WebpageSubTypeEnum::class)];

        if ($this->strict && $this->webpage->sub_type == WebpageSubTypeEnum::MAILSHOT) {
            $rules[] = Rule::in([WebpageSubTypeEnum::MAILSHOT->value]);
        }

        return $rules;
    }

    public function getValidationMessages(): array
    {
        return [
            'sub_type.in' => __('The category of a blog made from a mailshot can not be changed.'),
        ];
    }

    public function action(Webpage $webpage, array $modelData, int $hydratorsDelay = 0, $strict = true, bool $audit = true): Webpage
    {
        if (!$audit) {
            Webpage::disableAuditing();
        }
        $this->strict         = $strict;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->asAction       = true;
        $this->webpage        = $webpage;



        $this->initialisation($webpage->organisation, $modelData);

        return $this->handle($webpage, $this->validatedData);
    }

    public function asController(Webpage $webpage, ActionRequest $request): Webpage
    {
        $this->webpage = $webpage;
        $this->initialisationFromShop($webpage->shop, $request);

        $webpage = $this->handle($webpage, $this->validatedData);

        if ($request->has('state_data') || $request->has('url')) {
            PurgeCloudflareWebsitePages::purgeSoon($webpage->website);
        }

        return $webpage;
    }


    public function jsonResponse(Webpage $webpage): WebpageResource
    {
        return new WebpageResource($webpage);
    }
}
