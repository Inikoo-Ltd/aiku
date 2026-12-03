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
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * Pallet movements nobody else records: pallets freed by consolidating or emptying, broken ones put on the pile,
 * and broken ones the pallet company collected.
 */
class StoreManualPalletMovement extends OrgAction
{
    public function handle(Organisation $organisation, array $modelData): PalletMovement
    {
        $pallet = OrgStock::where('organisation_id', $organisation->id)->findOrFail($modelData['org_stock_id']);

        return StorePalletMovement::run(
            $pallet,
            PalletMovementTypeEnum::from($modelData['type']),
            (int) $modelData['quantity'],
            null,
            [
                'from'    => Arr::get($modelData, 'from'),
                'amount'  => Arr::get($modelData, 'amount'),
                'note'    => Arr::get($modelData, 'note'),
                'user_id' => Arr::get($modelData, 'user_id'),
                'strict'  => true,
            ]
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
            'type'         => ['required', Rule::in([PalletMovementTypeEnum::FREED->value, PalletMovementTypeEnum::BROKEN->value, PalletMovementTypeEnum::COLLECTED->value])],
            'quantity'     => ['required', 'integer', 'min:1', 'max:10000'],
            'from'         => ['sometimes', 'nullable', Rule::in(['floating', 'in_use'])],
            'amount'       => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'note'         => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $type     = PalletMovementTypeEnum::from($this->get('type'));
        $deltas   = $type->deltas((int) $this->get('quantity'), $this->get('from'));
        $balances = PalletMovement::where('org_stock_id', $this->get('org_stock_id'))
            ->selectRaw('coalesce(sum(in_use_delta), 0) as in_use, coalesce(sum(broken_delta), 0) as broken')
            ->toBase()->first();

        if ($deltas['in_use'] < 0 && $balances->in_use + $deltas['in_use'] < 0) {
            $validator->errors()->add('quantity', __('Only :count pallets of this type hold goods. Count them first if the ledger is wrong.', ['count' => (int) $balances->in_use]));
        }
        if ($deltas['broken'] < 0 && $balances->broken + $deltas['broken'] < 0) {
            $validator->errors()->add('quantity', __('Only :count broken pallets of this type are waiting. Count them first if the ledger is wrong.', ['count' => (int) $balances->broken]));
        }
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
