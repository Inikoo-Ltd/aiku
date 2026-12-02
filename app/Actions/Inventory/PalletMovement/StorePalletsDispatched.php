<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\Inventory\PalletMovement;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\Organisation;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Parcels marked as a pallet leave the property when the delivery note or the return is dispatched: one parcel is one pallet.
 */
class StorePalletsDispatched
{
    use AsAction;

    public function handle(Model $parent, PalletMovementTypeEnum $type = PalletMovementTypeEnum::DISPATCHED, ?int $userId = null): void
    {
        $alreadyRecorded = PalletMovement::where('parent_type', class_basename($parent))
            ->where('parent_id', $parent->getKey())
            ->whereNull('reversed_by_id')
            ->exists();
        if ($alreadyRecorded) {
            return;
        }

        $palletCounts = collect($parent->parcels ?? [])
            ->map(fn (mixed $parcel) => is_array($parcel) ? Arr::get($parcel, 'pallet_org_stock_id') : null)
            ->filter()
            ->countBy();

        foreach ($palletCounts as $orgStockId => $quantity) {
            $pallet = OrgStock::where('organisation_id', $parent->organisation_id)->find($orgStockId);
            if ($pallet) {
                StorePalletMovement::run($pallet, $type, $quantity, $parent, ['user_id' => $userId]);
            }
        }
    }

    public static function parcelRule(Organisation $organisation): Closure
    {
        $palletIds = array_map('intval', Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', []));

        return function (string $attribute, mixed $parcels, Closure $fail) use ($palletIds) {
            foreach (is_array($parcels) ? $parcels : [] as $parcel) {
                $palletId = data_get($parcel, 'pallet_org_stock_id');
                if ($palletId !== null && !in_array((int) $palletId, $palletIds, true)) {
                    $fail(__('Choose one of the pallet types of the organisation.'));
                }
            }
        };
    }
}
