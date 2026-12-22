<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Actions\OrgAction;
use App\Actions\Traits\WithSettingsHistory;
use App\Enums\Catalogue\Asset\AssetTypeEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The pallet ledger is set up from its own page by whoever runs the stock, not from the sysadmin organisation settings.
 */
class UpdatePalletLedgerSettings extends OrgAction
{
    use WithSettingsHistory;

    public function handle(Organisation $organisation, array $modelData): Organisation
    {
        $settings = $organisation->settings ?? [];

        foreach (['org_stock_ids', 'recharge_asset_ids'] as $key) {
            if (Arr::has($modelData, $key)) {
                data_set($settings, "pallet_ledger.$key", array_values(array_unique(array_map('intval', $modelData[$key] ?? []))));
            }
        }
        foreach (['goods_in_required_stock_deliveries', 'goods_in_required_fulfilment_deliveries'] as $key) {
            if (Arr::has($modelData, $key)) {
                data_set($settings, "pallet_ledger.$key", (bool) $modelData[$key]);
            }
        }

        $this->updateSettings($organisation, $settings);

        return $organisation;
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
            'org_stock_ids'                           => ['sometimes', 'nullable', 'array', 'max:20'],
            'org_stock_ids.*'                         => ['integer', Rule::exists('org_stocks', 'id')->where('organisation_id', $this->organisation->id)],
            'recharge_asset_ids'                      => ['sometimes', 'nullable', 'array', 'max:20'],
            'recharge_asset_ids.*'                    => ['integer', Rule::exists('assets', 'id')->where('organisation_id', $this->organisation->id)->where('type', AssetTypeEnum::SERVICE->value)],
            'goods_in_required_stock_deliveries'      => ['sometimes', 'boolean'],
            'goods_in_required_fulfilment_deliveries' => ['sometimes', 'boolean'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        $ids = array_map('intval', (array) $this->get('org_stock_ids', []));
        $withLocation = LocationOrgStock::whereIn('org_stock_id', $ids)->pluck('org_stock_id')->all();

        foreach (OrgStock::whereIn('id', array_diff($ids, $withLocation))->pluck('code') as $code) {
            $validator->errors()->add('org_stock_ids', __('The pallet :code has no location: add it to a location first.', ['code' => $code]));
        }
    }

    public function asController(Organisation $organisation, ActionRequest $request): Organisation
    {
        $this->initialisation($organisation, $request);

        return $this->handle($organisation, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
