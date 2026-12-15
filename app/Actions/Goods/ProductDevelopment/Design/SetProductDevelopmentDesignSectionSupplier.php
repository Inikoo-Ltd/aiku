<?php

/*
 * Author Louis Perez
 * Created on 14-12-2026-14h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment\Design;

use App\Actions\Goods\ProductDevelopment\RecordProductDevelopmentActivity;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProductDevelopmentAuthorisation;
use App\Models\Goods\ProductDevelopmentDesignSection;
use App\Models\SupplyChain\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * Chooses the supplier a design section's pieces (labels, tags, boxes) are bought from. Purchasing may change it after
 * the artwork is signed off, since reprints are ordered long after launch.
 */
class SetProductDevelopmentDesignSectionSupplier extends OrgAction
{
    use WithProductDevelopmentAuthorisation;

    private ProductDevelopmentDesignSection $section;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $productDevelopment = $this->section->productDevelopment;

        return $this->canViewProductDevelopment($request->user(), $productDevelopment)
            && $this->productDevelopmentAccess()->canEdit($request->user(), $productDevelopment);
    }

    public function handle(ProductDevelopmentDesignSection $section, array $modelData): ProductDevelopmentDesignSection
    {
        $supplier = ($supplierId = Arr::get($modelData, 'packaging_supplier_id')) ? Supplier::find($supplierId) : null;

        $section->fill([
            'packaging_supplier_id' => $supplier?->id,
            'packaging_supplier'    => $supplier ? ($supplier->nickname() ?? $supplier->officialName()) : null,
        ]);

        if ($section->isDirty('packaging_supplier_id')) {
            $old = ['packaging_supplier' => $section->getOriginal('packaging_supplier')];
            $section->save();

            RecordProductDevelopmentActivity::record(
                $section->productDevelopment,
                RecordProductDevelopmentActivity::DESIGN_SECTION_CHANGED,
                [...$old, 'section' => $section->name],
                ['packaging_supplier' => $section->packaging_supplier, 'section' => $section->name]
            );
        }

        return $section;
    }

    public function rules(): array
    {
        return [
            'packaging_supplier_id' => [
                'present',
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->where('group_id', $this->section->productDevelopment->group_id)->whereNull('deleted_at'),
            ],
        ];
    }

    public function asController(ProductDevelopmentDesignSection $productDevelopmentDesignSection, ActionRequest $request): ProductDevelopmentDesignSection
    {
        $this->section = $productDevelopmentDesignSection;
        $this->initialisationFromGroup($productDevelopmentDesignSection->productDevelopment->group, $request);

        return $this->handle($productDevelopmentDesignSection, $this->validatedData);
    }

    public function action(ProductDevelopmentDesignSection $section, array $modelData): ProductDevelopmentDesignSection
    {
        $this->asAction = true;
        $this->section  = $section;
        $this->initialisationFromGroup($section->productDevelopment->group, $modelData);

        return $this->handle($section, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }

    public function jsonResponse(ProductDevelopmentDesignSection $section): JsonResponse
    {
        return response()->json(['packaging_supplier_id' => $section->packaging_supplier_id, 'packaging_supplier' => $section->packaging_supplier]);
    }
}
