<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\PalletMovement\UI;

use App\Actions\Inventory\PalletMovement\GetPalletTypes;
use App\Actions\Inventory\UI\ShowInventoryDashboard;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithInventoryAuthorisation;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Enums\Inventory\PalletMovement\PalletMovementTypeEnum;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\PalletMovement;
use App\Models\Inventory\Warehouse;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

/**
 * HELP-5084: where our pallets are (empty, holding goods, broken), what moved them month by month,
 * what was recharged to fulfilment customers and what a count found missing.
 */
class ShowPalletLedger extends OrgAction
{
    use WithInventoryAuthorisation;

    private const int MONTHS = 12;

    public function asController(Organisation $organisation, Warehouse $warehouse, ActionRequest $request): array
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($this->organisation);
    }

    public function handle(Organisation $organisation): array
    {
        $pallets = GetPalletTypes::run($organisation);
        $from    = now()->startOfMonth()->subMonths(self::MONTHS - 1);

        return [
            'types'      => $this->balances($pallets),
            'months'     => $this->months($organisation, $pallets, $from),
            'recharges'  => $this->recharges($organisation, $from),
            'movements'  => $this->recentMovements($organisation),
            'last_count' => PalletMovement::where('organisation_id', $organisation->id)->where('type', PalletMovementTypeEnum::COUNT)->max('date'),
        ];
    }

    private function balances(Collection $pallets): array
    {
        $buckets = PalletMovement::whereIn('org_stock_id', $pallets->pluck('id'))
            ->groupBy('org_stock_id')
            ->selectRaw("org_stock_id, sum(in_use_delta) as in_use, sum(broken_delta) as broken, max(date) filter (where type = 'count') as last_counted_at")
            ->get()
            ->keyBy('org_stock_id');

        return $pallets->map(function (OrgStock $pallet) use ($buckets) {
            $floating = (int) round((float) $pallet->quantity_in_locations);
            $inUse    = (int) ($buckets[$pallet->id]->in_use ?? 0);
            $broken   = (int) ($buckets[$pallet->id]->broken ?? 0);

            return [
                'id'       => $pallet->id,
                'code'     => $pallet->code,
                'name'     => $pallet->name,
                'floating' => $floating,
                'in_use'   => $inUse,
                'broken'   => $broken,
                'total'    => $floating + $inUse + $broken,
                'last_counted_at' => $buckets[$pallet->id]->last_counted_at ?? null,
            ];
        })->values()->all();
    }

    private function months(Organisation $organisation, Collection $pallets, Carbon $from): array
    {
        $ids = $pallets->pluck('id');

        $bought = DB::table('org_stock_movements')
            ->whereIn('org_stock_id', $ids)
            ->whereIn('type', [OrgStockMovementTypeEnum::PURCHASE->value, OrgStockMovementTypeEnum::CANCEL_PURCHASE->value])
            ->where('date', '>=', $from)
            ->groupByRaw("org_stock_id, to_char(date, 'YYYY-MM')")
            ->selectRaw("org_stock_id, to_char(date, 'YYYY-MM') as month, sum(quantity) as quantity")
            ->get();

        $openingCountIds = PalletMovement::where('organisation_id', $organisation->id)
            ->whereIn('org_stock_id', $ids)
            ->where('type', PalletMovementTypeEnum::COUNT)
            ->whereNull('reversed_by_id')
            ->groupBy('org_stock_id')
            ->selectRaw('min(id) as id')
            ->pluck('id');

        $moved = PalletMovement::where('organisation_id', $organisation->id)
            ->whereIn('org_stock_id', $ids)
            ->whereNull('reversed_by_id')
            ->where('date', '>=', $from)
            ->groupByRaw("org_stock_id, type, to_char(date, 'YYYY-MM')")
            ->selectRaw("org_stock_id, type, to_char(date, 'YYYY-MM') as month, sum(case when id = any(?::int[]) then floating_delta else quantity end) as quantity, sum(amount) as amount", ['{'.$openingCountIds->implode(',').'}'])
            ->toBase()
            ->get();

        $rows = [];
        for ($month = $from->copy(); $month->lte(now()); $month->addMonth()) {
            foreach ($pallets as $pallet) {
                $key = $month->format('Y-m');
                $row = ['month' => $key, 'org_stock_id' => $pallet->id, 'bought' => 0];
                foreach (PalletMovementTypeEnum::cases() as $type) {
                    $row[$type->value] = 0;
                }
                $row['bought'] = (int) $bought->where('org_stock_id', $pallet->id)->where('month', $key)->sum('quantity');
                foreach ($moved->where('org_stock_id', $pallet->id)->where('month', $key) as $line) {
                    $row[$line->type] = (int) $line->quantity;
                }
                $row['collected_amount'] = (float) $moved->where('org_stock_id', $pallet->id)->where('month', $key)->where('type', PalletMovementTypeEnum::COLLECTED->value)->sum('amount');
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function recharges(Organisation $organisation, Carbon $from): array
    {
        $assetIds = Arr::get($organisation->settings, 'pallet_ledger.recharge_asset_ids', []);
        if (!$assetIds) {
            return [];
        }

        return DB::table('invoice_transactions')
            ->join('assets', 'assets.id', 'invoice_transactions.asset_id')
            ->whereIn('invoice_transactions.asset_id', $assetIds)
            ->whereNull('invoice_transactions.deleted_at')
            ->where('invoice_transactions.date', '>=', $from)
            ->groupByRaw("assets.id, assets.code, assets.name, to_char(invoice_transactions.date, 'YYYY-MM')")
            ->selectRaw("assets.id, assets.code, assets.name, to_char(invoice_transactions.date, 'YYYY-MM') as month, sum(invoice_transactions.quantity) as quantity, sum(invoice_transactions.net_amount) as amount")
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'asset_id' => $row->id,
                'code'     => $row->code,
                'name'     => $row->name,
                'month'    => $row->month,
                'quantity' => (float) $row->quantity,
                'amount'   => (float) $row->amount,
            ])
            ->all();
    }

    private function recentMovements(Organisation $organisation): array
    {
        return PalletMovement::where('organisation_id', $organisation->id)
            ->with(['orgStock:id,code', 'user:id,contact_name'])
            ->orderByDesc('date')->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (PalletMovement $movement) => [
                'id'          => $movement->id,
                'date'        => $movement->date,
                'type'        => $movement->type->value,
                'type_label'  => $movement->type->label(),
                'org_stock_id' => $movement->org_stock_id,
                'quantity'    => $movement->quantity,
                'code'        => $movement->orgStock?->code,
                'floating'    => $movement->floating_delta,
                'in_use'      => $movement->in_use_delta,
                'broken'      => $movement->broken_delta,
                'left'        => $movement->off_property,
                'amount'      => $movement->amount,
                'parent'      => $movement->parent_type ? trim($movement->parent_type.' '.($this->parentReference($movement) ?? '')) : null,
                'note'        => $movement->note,
                'user'        => $movement->user?->contact_name,
                'is_reversed' => $movement->reversed_by_id !== null,
            ])
            ->all();
    }

    private function parentReference(PalletMovement $movement): ?string
    {
        $table = match ($movement->parent_type) {
            'StockDelivery'  => 'stock_deliveries',
            'PalletDelivery' => 'pallet_deliveries',
            'PalletReturn'   => 'pallet_returns',
            'DeliveryNote'   => 'delivery_notes',
            default          => null,
        };

        return $table ? DB::table($table)->where('id', $movement->parent_id)->value('reference') : null;
    }

    public function htmlResponse(array $ledger, ActionRequest $request): Response
    {
        return Inertia::render('Org/Inventory/PalletLedger', [
            'breadcrumbs' => $this->getBreadcrumbs($request->route()->originalParameters()),
            'title'       => __('Pallet ledger'),
            'pageHead'    => [
                'title' => __('Pallet ledger'),
                'icon'  => ['icon' => ['fal', 'fa-pallet'], 'title' => __('Pallet ledger')],
            ],
            'ledger'      => $ledger,
            'currency'    => $this->organisation->currency->code,
            'canEdit'     => $this->canEdit,
            'configured'  => $ledger['types'] !== [],
            'settings'    => GetPalletTypes::settings($this->organisation),
            'options'     => [
                'pallets'   => $this->canEdit ? GetPalletTypes::candidateOptions($this->organisation) : [],
                'recharges' => $this->canEdit ? GetPalletTypes::rechargeOptions($this->organisation) : [],
            ],
            'routes'      => [
                'movement' => ['name' => 'grp.models.org.pallet_movement.store', 'parameters' => [$this->organisation->id]],
                'count'    => ['name' => 'grp.models.org.pallet_count.store', 'parameters' => [$this->organisation->id]],
                'settings' => ['name' => 'grp.models.org.pallet_ledger_settings.update', 'parameters' => [$this->organisation->id]],
            ],
        ]);
    }

    public function getBreadcrumbs(array $routeParameters): array
    {
        return array_merge(
            ShowInventoryDashboard::make()->getBreadcrumbs($routeParameters),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => ['name' => 'grp.org.warehouses.show.inventory.pallet_ledger', 'parameters' => $routeParameters],
                        'label' => __('Pallet ledger'),
                        'icon'  => 'fal fa-pallet',
                    ],
                ],
            ]
        );
    }
}
