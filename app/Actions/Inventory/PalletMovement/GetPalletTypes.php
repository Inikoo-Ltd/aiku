<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement;

use App\Enums\Catalogue\Asset\AssetTypeEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Catalogue\Asset;
use App\Models\Inventory\OrgStock;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class GetPalletTypes
{
    use AsAction;

    /**
     * @return Collection<int, OrgStock>
     */
    public function handle(Organisation $organisation): Collection
    {
        $ids = Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', []);
        if (!$ids) {
            return collect();
        }

        return OrgStock::where('organisation_id', $organisation->id)->whereIn('id', $ids)->orderBy('code')->get();
    }

    public static function goodsInRequired(Organisation $organisation, string $kind): bool
    {
        return (bool) Arr::get($organisation->settings, "pallet_ledger.goods_in_required_$kind", false)
            && Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', []) !== [];
    }

    /**
     * @return array<int, array{id: int, code: string, name: string}>
     */
    public static function options(Organisation $organisation): array
    {
        return GetPalletTypes::run($organisation)
            ->map(fn (OrgStock $orgStock) => ['id' => $orgStock->id, 'code' => $orgStock->code, 'name' => $orgStock->name])
            ->values()->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    public static function candidateOptions(Organisation $organisation): array
    {
        $palletIds = Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', []);

        return OrgStock::where('organisation_id', $organisation->id)
            ->where(fn ($query) => $query
                ->whereIn('id', $palletIds)
                ->orWhere(fn ($query) => $query
                    ->where('state', '!=', OrgStockStateEnum::DISCONTINUED->value)
                    ->where(fn ($query) => $query
                        ->whereRaw('code COLLATE "C" ILIKE ?', ['%palet%'])->orWhereRaw('name COLLATE "C" ILIKE ?', ['%palet%'])
                        ->orWhereRaw('code COLLATE "C" ILIKE ?', ['%pallet%'])->orWhereRaw('name COLLATE "C" ILIKE ?', ['%pallet%']))))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (OrgStock $orgStock) => ['id' => $orgStock->id, 'name' => $orgStock->code.' · '.$orgStock->name])
            ->values()->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    public static function rechargeOptions(Organisation $organisation): array
    {
        $assetIds = Arr::get($organisation->settings, 'pallet_ledger.recharge_asset_ids', []);

        return Asset::where('organisation_id', $organisation->id)
            ->where('type', AssetTypeEnum::SERVICE->value)
            ->where(fn ($query) => $query->whereIn('id', $assetIds)->orWhereRaw('name COLLATE "C" ILIKE ?', ['%pallet%']))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Asset $asset) => ['id' => $asset->id, 'name' => $asset->code.' · '.$asset->name])
            ->values()->all();
    }

    /**
     * @return array{org_stock_ids: array<int>, recharge_asset_ids: array<int>, goods_in_required_stock_deliveries: bool, goods_in_required_fulfilment_deliveries: bool}
     */
    public static function settings(Organisation $organisation): array
    {
        return [
            'org_stock_ids'                          => array_map('intval', Arr::get($organisation->settings, 'pallet_ledger.org_stock_ids', [])),
            'recharge_asset_ids'                     => array_map('intval', Arr::get($organisation->settings, 'pallet_ledger.recharge_asset_ids', [])),
            'goods_in_required_stock_deliveries'     => (bool) Arr::get($organisation->settings, 'pallet_ledger.goods_in_required_stock_deliveries', false),
            'goods_in_required_fulfilment_deliveries' => (bool) Arr::get($organisation->settings, 'pallet_ledger.goods_in_required_fulfilment_deliveries', false),
        ];
    }
}
