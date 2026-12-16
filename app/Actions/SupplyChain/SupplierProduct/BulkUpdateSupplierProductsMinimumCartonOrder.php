<?php

/*
 * Author: Vika Aqordi
 * Created on 16-12-2026
 * Github: https://github.com/aqordeon
 * Copyright: 2026
 */

namespace App\Actions\SupplyChain\SupplierProduct;

use App\Actions\OrgAction;
use App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class BulkUpdateSupplierProductsMinimumCartonOrder extends OrgAction
{
    /**
     * A null MOQ clears it. All rows change or none do.
     *
     * @param  array{supplier_products: array<int, int>, minimum_carton_order: int|null}  $modelData
     */
    public function handle(Group $group, array $modelData): int
    {
        $minimumCartonOrder = $modelData['minimum_carton_order'];

        $supplierProducts = SupplierProduct::where('group_id', $group->id)
            ->whereIn('id', $modelData['supplier_products'])
            ->where(fn ($query) => $minimumCartonOrder === null
                ? $query->whereNotNull('minimum_carton_order')
                : $query->whereNull('minimum_carton_order')->orWhere('minimum_carton_order', '!=', $minimumCartonOrder))
            ->get();

        DB::transaction(function () use ($supplierProducts, $minimumCartonOrder) {
            foreach ($supplierProducts as $supplierProduct) {
                UpdateSupplierProduct::make()->action($supplierProduct, ['minimum_carton_order' => $minimumCartonOrder]);
            }
        });

        return $supplierProducts->count();
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        if ($request->input('minimum_carton_order') === '') {
            $this->set('minimum_carton_order', null);
        }
    }

    public function rules(): array
    {
        return [
            'supplier_products'    => ['required', 'array', 'min:1', 'max:200'],
            'supplier_products.*'  => ['integer', Rule::exists('supplier_products', 'id')->where('group_id', $this->group->id)],
            'minimum_carton_order' => ['present', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo(GroupPermissionsEnum::SUPPLY_CHAIN_EDIT->value);
    }

    public function asController(ActionRequest $request): int
    {
        $this->initialisationFromGroup(group(), $request);

        return $this->handle($this->group, $this->validatedData);
    }

    public function jsonResponse(int $updatedCount): JsonResponse
    {
        return response()->json(['updated' => $updatedCount]);
    }
}
