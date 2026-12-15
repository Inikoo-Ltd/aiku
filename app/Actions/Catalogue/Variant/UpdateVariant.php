<?php

/*
 * author Louis Perez
 * created on 30-12-2025-14h-05m
 * github: https://github.com/louis-perez
 * copyright 2025
*/

namespace App\Actions\Catalogue\Variant;

use App\Actions\Catalogue\Product\BreakProductInWebpagesCache;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateAvailableQuantity;
use App\Actions\Catalogue\Product\Hydrators\ProductHydrateForSale;
use App\Actions\Catalogue\Product\StoreProductWebpage;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithCatalogueEditAuthorisation;
use App\Actions\Catalogue\Variant\Traits\WithVariantDataPreparation;
use App\Actions\Web\Redirect\StoreRedirectFromWebsite;
use App\Actions\Web\Redirect\UpdateRedirect;
use App\Actions\Web\Webpage\PublishWebpage;
use App\Actions\Web\Webpage\UpdateWebpage;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Http\Resources\Catalogue\VariantsResource;
use App\Models\Catalogue\Shop;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Variant;
use App\Models\Masters\MasterVariant;
use App\Models\Web\Redirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class UpdateVariant extends OrgAction
{
    use WithVariantDataPreparation;
    use WithCatalogueEditAuthorisation;

    protected MasterVariant $parent;
    protected Shop $shop;

    /**
     * @throws \Throwable
     */
    public function handle(Variant $variant, array $modelData): Variant
    {
        if (!Arr::hasAny($modelData, ['status', 'data', 'leader_id'])) {
            if (Arr::has($modelData, 'option_translations')) {
                $modelData['option_translations'] = array_filter($modelData['option_translations'], fn ($translation) => filled($translation));
            }

            $variant->update($modelData);

            if ($variant->wasChanged('option_translations') && $variant->leaderProduct) {
                BreakProductInWebpagesCache::dispatch($variant->leaderProduct);
            }

            return $variant;
        }

        $detachedProductIds = [];

        /** @var Variant $variant */
        $variant = DB::transaction(function () use ($modelData, $variant, &$detachedProductIds) {
            $variant->update($modelData);
            $variant->refresh();

            if ($variant->status) {
                $leader = $variant->leaderProduct;
                $productsInVariant = $variant->fetchProductFromData();
                $productIds = $productsInVariant->pluck('id');

                $website = $variant->shop->website;

                $detachedProductIds = Product::where('variant_id', $variant->id)
                    ->whereNotIn('id', $productIds)
                    ->pluck('id')
                    ->all();

                // Detach other product not in variant
                Product::where('variant_id', $variant->id)
                    ->whereNotIn('id', $productIds)
                    ->update([
                        'is_main'           => true,
                        'variant_id'        => null,
                        'is_variant_leader' => false,
                        'is_minion_variant' => false
                    ]);
                // Attach minion
                Product::whereIn('id', $productIds)
                    ->update([
                        'is_for_sale'       => true,
                        'is_main'           => false,
                        'variant_id'        => $variant->id,
                        'is_variant_leader' => false,
                        'is_minion_variant' => true
                    ]);
                // Attach leader
                Product::where('id', $variant->leader_id)
                    ->update([
                        'is_for_sale'       => true,
                        'is_main'           => true,
                        'is_variant_leader' => true,
                        'is_minion_variant' => false
                    ]);

                if (!$leader->webpage) {
                    $webpage = StoreProductWebpage::run($leader);
                    PublishWebpage::make()->action($webpage, [
                        'comment' => 'first publish'
                    ]);
                    $leader->refresh();
                } else {
                    UpdateWebpage::make()->action($leader->webpage()->first(), [
                        'state_data' => [
                            'state'                 => WebpageStateEnum::LIVE->value,
                        ]
                    ]);
                }

                foreach ($productsInVariant as $product) {
                    if ($product->id == $leader->id) {
                        continue;
                    } // Skip if leader

                    if ($product->webpage()->exists()) {
                        $webpage = $product->webpage()->first();

                        UpdateWebpage::make()->action($webpage, [
                             'state_data' => [
                                 'state'                 => WebpageStateEnum::CLOSED->value,
                                 'redirect_webpage_id'   => $leader->webpage->id,
                             ]
                        ]);

                    } else {
                        $webpage = $product->webpage()->first();
                        if ($redirect = $webpage?->redirectedTo) {
                            $redirect->update([
                                'from_webpage_id'   => $webpage->id
                            ]);
                            $redirect->refresh();
                            UpdateRedirect::make()->action($redirect, [
                                'to_webpage_id' => $leader->webpage->id,
                            ]);
                        } else {
                            $redirect = Redirect::where('from_path', strtolower($product->code))->where('shop_id', $leader->shop_id)->first();

                            if ($redirect) {
                                UpdateRedirect::make()->action($redirect, [
                                    'to_webpage_id' => $leader->webpage->id,
                                ]);
                            } else {
                                StoreRedirectFromWebsite::make()->action($website, [
                                    'from_url'     => strtolower($product->code),
                                    'to_url'       => $leader->webpage->id,
                                ]);
                            }
                        }
                    }
                }
            } else {
                $productsInVariant = $variant->allProduct();
                $productIds = $productsInVariant->pluck('id');
                $detachedProductIds = $productIds->all();

                Product::whereIn('id', $productIds)
                    ->update([
                        'is_main'           => true,
                        'variant_id'        => null,
                        'is_variant_leader' => false,
                        'is_minion_variant' => false
                    ]);

                foreach ($productsInVariant as $product) {
                    if ($product->webpage()->exists()) {
                        UpdateWebpage::make()->action($product->webpage()->first(), [
                             'state_data' => [
                                 'state'                 => WebpageStateEnum::LIVE->value,
                             ]
                        ]);
                    }
                }

            }

            return $variant;
        });

        foreach (Product::whereIn('id', $detachedProductIds)->get() as $detachedProduct) {
            ProductHydrateForSale::run($detachedProduct);
        }

        if ($variant->status) {
            foreach (Product::where('variant_id', $variant->id)->get() as $productInVariant) {
                ProductHydrateAvailableQuantity::run($productInVariant);
            }
        }

        if (Arr::has($modelData, 'data')) {
            TranslateVariantOptions::dispatch($variant);
        }

        return $variant;
    }

    public function prepareForValidation(): void
    {
        if (!$this->asAction && $this->get('variants')) {
            $this->data = $this->get('variants');
            unset($this->variants);
        }

        if (!$this->asAction && $this->has('label')) {
            $this->set('is_label_reviewed', true);
        }

        if (!$this->has('status') && !$this->has('data')) {
            return;
        }

        $this->prepareForVariantUpdate();
    }

    public function rules(): array
    {
        return [
            'leader_id'                     =>  ['sometimes', 'exists:products,id'],
            'number_minions'                =>  ['required_with:leader_id', 'numeric'],
            'number_dimensions'             =>  ['required_with:leader_id', 'numeric'],
            'number_used_slots'             =>  ['required_with:leader_id', 'numeric'],
            'number_used_slots_for_sale'    =>  ['required_with:leader_id', 'numeric'],
            'data'                          =>  ['required_with:leader_id', 'array'],
            'data.variants'                 =>  ['required_with:leader_id', 'array'],
            'data.groupBy'                  =>  ['required_with:leader_id', 'string'],
            'data.products'                 =>  ['required_with:leader_id', 'array', 'min:1'],
            'status'                        =>  ['sometimes', 'boolean'],
            'label'                         =>  ['sometimes', 'nullable', 'string', 'max:255'],
            'is_label_reviewed'             =>  ['sometimes', 'boolean'],
            'option_translations'           =>  ['sometimes', 'array'],
            'option_translations.*'         =>  ['nullable', 'string', 'max:255'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'leader_id.required'    => __('A leader product must be selected'),
            'data.groupBy'          => __('A grouping criteria must be selected'),
            'data.products'         => __('At least one product must be present in the variant'),
        ];
    }

    /**
     * @throws \Throwable
     */
    public function action(Variant $variant, array $modelData, int $hydratorsDelay = 0): Variant
    {
        $this->parent = $variant->masterVariant;
        $this->shop = $variant->shop;

        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromGroup($variant->group, $modelData);

        return $this->handle($variant, $this->validatedData);
    }

    public function asController(Variant $variant, ActionRequest $request): Variant
    {
        $this->parent = $variant->masterVariant;
        $this->shop = $variant->shop;

        $this->initialisationFromShop($variant->shop, $request);

        return $this->handle($variant, $this->validatedData);
    }

    public function jsonResponse(Variant $variant): VariantsResource
    {
        return new VariantsResource($variant);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
