<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 11 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\Warehouse;

use App\Actions\OrgAction;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\User;
use App\Models\Tasks\StaffTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5243, For production page: how few SKOs left on the shelves after "Delivered" show the running low
 * warning (for SKOs without their own minimum stock), and who gets the task to reorder them.
 */
class UpdateWarehouseProductionMaterialSettings extends OrgAction
{
    use WithActionUpdate;

    public function handle(Warehouse $warehouse, array $modelData): Warehouse
    {
        $settings = [];
        if (Arr::has($modelData, 'production_material_low_threshold')) {
            data_set($settings, 'settings.production_material_low_threshold', (float) $modelData['production_material_low_threshold']);
        }
        if (Arr::has($modelData, 'production_material_buyer_id')) {
            data_set($settings, 'settings.production_material_buyer_id', $modelData['production_material_buyer_id']);
        }

        return $this->update($warehouse, $settings, ['settings']);
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo(WarehousePermissionsEnum::getStockEditPermissionNames($this->organisation));
    }

    public function rules(): array
    {
        return [
            'production_material_low_threshold' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999'],
            'production_material_buyer_id'      => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)->where('status', true),
                fn ($attribute, $value, $fail) => $value && !StaffTask::canBeAssigned(User::find($value)) ? $fail(__('Engineers and QA get tickets, not tasks')) : null,
            ],
        ];
    }

    public function asController(Warehouse $warehouse, ActionRequest $request): Warehouse
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($warehouse, $this->validatedData);
    }

    public function action(Warehouse $warehouse, array $modelData): Warehouse
    {
        $this->asAction = true;
        $this->initialisationFromWarehouse($warehouse, $modelData);

        return $this->handle($warehouse, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return Redirect::back();
    }
}
