<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Production\MaterialRequest;

use App\Actions\Dispatching\ProductionMaterials\IndexProductionMaterialRequestItems;
use App\Actions\OrgAction;
use App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestItemStateEnum;
use App\Enums\Production\ProductionMaterialRequestItem\ProductionMaterialRequestUnitEnum;
use App\Models\Production\Production;
use App\Models\Production\ProductionMaterialRequestItem;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class UpdateProductionMaterialRequestItem extends OrgAction
{
    /**
     * Corrects a line the factory asked for while it is still to bring (HELP-5073). The warehouse sees
     * what it was asked before and who changed it on the line; every change is in the line's history.
     *
     * @param array{requested_quantity?: float|null, requested_unit?: string, production_drop_point_id?: int, is_urgent?: bool, needed_by?: string|null, note?: string|null} $modelData
     */
    public function handle(ProductionMaterialRequestItem $item, array $modelData, ?User $user): ProductionMaterialRequestItem
    {
        return DB::transaction(function () use ($item, $modelData, $user) {
            $item = ProductionMaterialRequestItem::lockForUpdate()->findOrFail($item->id);

            if ($item->state !== ProductionMaterialRequestItemStateEnum::PENDING) {
                throw ValidationException::withMessages(['item' => __('This material is no longer waiting to be brought')]);
            }
            if (!$item->requested_unit) {
                throw ValidationException::withMessages(['item' => __('Lines from the morning check can only be cancelled')]);
            }
            if (array_key_exists('needed_by', $modelData) && $modelData['needed_by'] && $modelData['needed_by'] !== $item->needed_by && $modelData['needed_by'] < now()->toDateString()) {
                throw ValidationException::withMessages(['needed_by' => __('The date cannot be in the past')]);
            }

            $unit           = ProductionMaterialRequestUnitEnum::from($modelData['requested_unit'] ?? $item->requested_unit->value);
            $quantity       = array_key_exists('requested_quantity', $modelData) ? $modelData['requested_quantity'] : $item->requested_quantity;
            $previousBring  = IndexProductionMaterialRequestItems::bringLabel($item, (float) $item->orgStock->packed_in);
            $quantityFields = StoreManualProductionMaterialRequest::quantityAttributes($item->org_stock_id, $unit, $quantity);

            if ((float) $item->delivered_skos > 0 && ($unit !== $item->requested_unit || ($quantityFields['skos_to_bring'] !== null && $quantityFields['skos_to_bring'] < (float) $item->delivered_skos))) {
                throw ValidationException::withMessages(['requested_quantity' => __('Part of it is already brought: keep the unit and ask for at least :skos SKOs', ['skos' => (float) $item->delivered_skos])]);
            }

            $changes = array_filter(
                array_merge(Arr::only($modelData, ['production_drop_point_id', 'is_urgent', 'needed_by', 'note']), $quantityFields),
                fn ($value, string $key) => !self::isSame($item->getAttribute($key), $value),
                ARRAY_FILTER_USE_BOTH
            );
            if (!$changes) {
                return $item;
            }

            $item->update($changes + [
                'previous_bring'    => array_key_exists('requested_quantity', $changes) || array_key_exists('requested_unit', $changes) ? $previousBring : $item->previous_bring,
                'edited_at'         => now(),
                'edited_by_user_id' => $user?->id,
            ]);

            return $item;
        });
    }

    private static function isSame(mixed $current, mixed $new): bool
    {
        if (is_numeric($current) && is_numeric($new)) {
            return abs((float) $current - (float) $new) < 0.0005;
        }
        if (is_bool($current) || is_bool($new)) {
            return (bool) $current === (bool) $new;
        }

        $current = $current instanceof \BackedEnum ? $current->value : $current;
        $new     = $new instanceof \BackedEnum ? $new->value : $new;

        return $current === $new || ($current !== null && $new !== null && (string) $current === (string) $new);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return MaterialsCheckAuthorisation::canChangeRequestItem($request->user(), $request->route('productionMaterialRequestItem'));
    }

    public function rules(): array
    {
        return [
            'requested_unit'           => ['sometimes', 'required', Rule::enum(ProductionMaterialRequestUnitEnum::class)],
            'requested_quantity'       => ['sometimes', 'nullable', 'required_unless:requested_unit,all', 'numeric', 'gt:0', 'max:1000000'],
            'production_drop_point_id' => ['sometimes', 'required', 'integer', Rule::exists('production_drop_points', 'id')->where('production_id', $this->production->id)->whereNull('deleted_at')],
            'is_urgent'                => ['sometimes', 'boolean'],
            'needed_by'                => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note'                     => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function action(ProductionMaterialRequestItem $item, array $modelData, ?User $user = null): ProductionMaterialRequestItem
    {
        $this->asAction = true;
        $this->initialisationFromProduction($item->request->production, $modelData);

        return $this->handle($item, $this->validatedData, $user);
    }

    public function asController(Production $production, ProductionMaterialRequestItem $productionMaterialRequestItem, ActionRequest $request): ProductionMaterialRequestItem
    {
        if ($productionMaterialRequestItem->request->production_id !== $production->id) {
            abort(404);
        }
        $this->initialisationFromProduction($production, $request);

        return $this->handle($productionMaterialRequestItem, $this->validatedData, $request->user());
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
