<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Pallets counted at goods in: they come off the empty pallet stock and hold stored goods from now on.
 */
class StorePalletsUsed
{
    use AsAction;

    /**
     * @param array<int, array{org_stock_id: int, quantity: int}> $pallets
     */
    public function handle(Model $parent, array $pallets, ?int $userId = null): void
    {
        foreach ($pallets as $line) {
            $quantity = (int) Arr::get($line, 'quantity', 0);
            if ($quantity <= 0) {
                continue;
            }
            StorePalletMovement::run(
                OrgStock::findOrFail($line['org_stock_id']),
                PalletMovementTypeEnum::USED,
                $quantity,
                $parent,
                ['user_id' => $userId]
            );
        }
    }

    public static function rules(Organisation $organisation, bool $required): array
    {
        $palletTypeIds = Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', []);

        return [
            'pallets'                => $required ? ['present', 'array', 'size:'.count($palletTypeIds)] : ['sometimes', 'array'],
            'pallets.*.org_stock_id' => ['required', 'integer', 'distinct', Rule::in($palletTypeIds)],
            'pallets.*.quantity'     => ['required', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
