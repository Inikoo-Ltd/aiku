<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Design;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentKindEnum;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Gives several SKUs of a design section the same price from its packaging supplier at once, since a printer usually
 * charges the same for every label of a range. Each SKU goes through SetProductDevelopmentArtworkPrice with the
 * suggested trade unit code and name; all or nothing, and an error names the SKU it is about.
 */
class SetProductDevelopmentDesignSectionPrices extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopmentDesignSection $section;

    private User $user;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->section->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    /**
     * @return Collection<int, ProductDevelopmentArtwork>
     *
     * @throws ValidationException
     */
    public function handle(ProductDevelopmentDesignSection $section, User $user, array $modelData): Collection
    {
        $artworks = $section->artworks()->whereIn('id', $modelData['artwork_ids'])->with(['item.tradeUnit', 'section'])->orderBy('id')->get();

        return DB::transaction(fn () => $artworks->map(function (ProductDevelopmentArtwork $artwork) use ($user, $modelData) {
            try {
                return SetProductDevelopmentArtworkPrice::make()->action($artwork, $user, [
                    ...Arr::only($modelData, ['cost', 'units_per_carton', 'org_supplier_ids', 'quantity']),
                    'code' => CreateProductDevelopmentArtworkTradeUnit::suggestedCode($artwork),
                    'name' => CreateProductDevelopmentArtworkTradeUnit::suggestedName($artwork),
                ]);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages([
                    'artwork_ids' => $artwork->item->tradeUnit->code.': '.collect($exception->errors())->flatten()->first(),
                ]);
            }
        }));
    }

    /**
     * @return Collection<int, ProductDevelopmentArtwork>
     */
    private function priceableArtworks(): Collection
    {
        return $this->section->artworks()->get()->filter(fn (ProductDevelopmentArtwork $artwork) => ProductDevelopmentPackagingPurchases::isPriceable($artwork));
    }

    public function rules(): array
    {
        $needsQuantity = $this->section->productDevelopment->kind === ProductDevelopmentKindEnum::RECIPE
            && $this->priceableArtworks()->whereIn('id', (array) $this->get('artwork_ids', []))->contains(
                fn (ProductDevelopmentArtwork $artwork) => CreateProductDevelopmentArtworkTradeUnit::needsQuantity($artwork, CreateProductDevelopmentArtworkTradeUnit::existingTradeUnit($artwork))
            );

        return [
            'artwork_ids'        => ['required', 'array', 'min:1'],
            'artwork_ids.*'      => ['integer', 'distinct', Rule::in($this->priceableArtworks()->pluck('id')->all())],
            'cost'               => ['required', 'numeric', 'min:0'],
            'units_per_carton'   => ['required', 'integer', 'min:1'],
            'org_supplier_ids'   => ['required', 'array', 'min:1'],
            'org_supplier_ids.*' => ['integer', 'distinct', Rule::in(ProductDevelopmentPackagingPurchases::orgSuppliers($this->section, $this->user)->pluck('id')->all())],
            'quantity'           => [$needsQuantity ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:9999999'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'artwork_ids.required'      => __('Choose at least one SKU'),
            'artwork_ids.*.in'          => __('Only approved artwork can be priced'),
            'org_supplier_ids.required' => __('Choose at least one organisation'),
            'org_supplier_ids.*.in'     => __('Choose organisations that buy from this supplier'),
            'quantity.required'         => __('Enter how many are needed to start production'),
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->section->packaging_supplier_id) {
            $validator->errors()->add('cost', __('Choose the packaging supplier of :section first', ['section' => $this->section->name]));
        }
    }

    /**
     * @return Collection<int, ProductDevelopmentArtwork>
     *
     * @throws ValidationException
     */
    public function asController(ProductDevelopmentDesignSection $productDevelopmentDesignSection, ActionRequest $request): Collection
    {
        $this->section = $productDevelopmentDesignSection;
        $this->user    = $request->user();
        $this->initialisationFromGroup($productDevelopmentDesignSection->productDevelopment->group, $request);

        return $this->handle($productDevelopmentDesignSection, $request->user(), $this->validatedData);
    }

    /**
     * @return Collection<int, ProductDevelopmentArtwork>
     *
     * @throws ValidationException
     */
    public function action(ProductDevelopmentDesignSection $section, User $user, array $modelData): Collection
    {
        $this->asAction = true;
        $this->section  = $section;
        $this->user     = $user;
        $this->initialisationFromGroup($section->productDevelopment->group, $modelData);

        return $this->handle($section, $user, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function jsonResponse(Collection $artworks): JsonResponse
    {
        return response()->json(['priced' => $artworks->pluck('id')->all()]);
    }
}
