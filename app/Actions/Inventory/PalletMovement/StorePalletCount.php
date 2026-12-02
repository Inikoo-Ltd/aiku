<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Actions\OrgAction;
use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\PalletMovement;
use App\Models\SysAdmin\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

/**
 * A physical count of one pallet type: empty, holding goods and broken. The ledger is set to what was counted
 * and the difference is kept as found (+) or missing (-). The first count is the opening balance.
 */
class StorePalletCount extends OrgAction
{
    public function handle(Organisation $organisation, array $modelData): PalletMovement
    {
        $pallet = OrgStock::where('organisation_id', $organisation->id)->lockForUpdate()->findOrFail($modelData['org_stock_id']);

        $balances = PalletMovement::where('org_stock_id', $pallet->id)
            ->selectRaw('coalesce(sum(in_use_delta), 0) as in_use, coalesce(sum(broken_delta), 0) as broken')
            ->toBase()->first();

        $deltas = [
            'floating'     => (int) $modelData['floating'] - (int) round((float) $pallet->quantity_in_locations),
            'in_use'       => (int) $modelData['in_use'] - (int) $balances->in_use,
            'broken'       => (int) $modelData['broken'] - (int) $balances->broken,
            'off_property' => 0,
        ];

        return StorePalletMovement::run(
            $pallet,
            PalletMovementTypeEnum::COUNT,
            $deltas['floating'] + $deltas['in_use'] + $deltas['broken'],
            null,
            ['note' => Arr::get($modelData, 'note'), 'user_id' => Arr::get($modelData, 'user_id'), 'strict' => true],
            $deltas
        );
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
            'org_stock_id' => ['required', 'integer', Rule::in(Arr::get($this->organisation->settings, 'pallet_ledger.org_stock_ids', []))],
            'floating'     => ['required', 'integer', 'min:0', 'max:100000'],
            'in_use'       => ['required', 'integer', 'min:0', 'max:100000'],
            'broken'       => ['required', 'integer', 'min:0', 'max:100000'],
            'note'         => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function asController(Organisation $organisation, ActionRequest $request): PalletMovement
    {
        $this->initialisation($organisation, $request);

        return DB::transaction(fn () => $this->handle($organisation, array_merge($this->validatedData, ['user_id' => $request->user()->id])));
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
