<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Jul 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Stock items (SKOs) of a warehouse: quantity on hand, value in the organisation currency, the minimum stock set for it (if any) and the locations in that warehouse holding it, with the quantity per location. Search by code or name with query, or with below_minimum=true list the active SKOs whose stock is below the minimum set for them (what needs replenishing), biggest shortfall first. Only SKOs with a minimum set can be below it: when none is set, say so rather than guessing.')]
#[IsReadOnly]
class StockLevelsTool extends AikuWarehouseTool
{
    public const int LIMIT = 20;

    protected function permission(): WarehousePermissionsEnum
    {
        return WarehousePermissionsEnum::STOCKS_VIEW;
    }

    public function handle(Request $request): Response
    {
        $request->validate([
            'warehouse'         => ['required', 'string'],
            'query'             => ['required_unless:below_minimum,true', 'nullable', 'string'],
            'below_minimum'     => ['sometimes', 'boolean'],
        ]);

        $warehouse = $this->authorisedWarehouse($request);
        if (!$warehouse) {
            return $this->warehouseNotFoundError($request);
        }

        $belowMinimum = $request->boolean('below_minimum');
        $search   = $request->filled('query') ? '%'.$request->string('query').'%' : null;

        $stocks = OrgStock::where('organisation_id', $warehouse->organisation_id)
            ->when($search, fn ($query) => $query->where(fn ($query) => $query->where('code', 'ilike', $search)->orWhere('name', 'ilike', $search)))
            ->when($belowMinimum, fn ($query) => $query->where('state', OrgStockStateEnum::ACTIVE)->where('minimum_stock', '>', 0)
                ->whereColumn('quantity_in_locations', '<', 'minimum_stock')
                ->orderByRaw('minimum_stock - quantity_in_locations desc')
                ->orderBy('code'));

        $total  = $belowMinimum ? (clone $stocks)->count() : null;
        $stocks = $stocks->limit(self::LIMIT)->get(['id', 'code', 'name', 'quantity_in_locations', 'value_in_locations', 'state', 'minimum_stock']);

        $locations = LocationOrgStock::whereIn('org_stock_id', $stocks->pluck('id'))
            ->where('warehouse_id', $warehouse->id)
            ->where('quantity', '>', 0)
            ->whereHas('location')
            ->with('location:id,code')
            ->orderByDesc('quantity')
            ->get()
            ->groupBy('org_stock_id');

        return Response::json(array_filter([
            'warehouse' => $warehouse->name,
            'currency'  => $warehouse->organisation->currency->code,
            'total'     => $total,
            'results'   => $stocks->map(fn (OrgStock $stock) => [
                'code'                  => $stock->code,
                'name'                  => $stock->name,
                'quantity_in_locations' => $stock->quantity_in_locations,
                'value_in_locations'    => $stock->value_in_locations,
                'state'                 => $stock->state->value,
                'minimum_stock'         => $stock->minimum_stock,
                'locations'             => ($locations[$stock->id] ?? collect())->map(fn (LocationOrgStock $locationOrgStock) => [
                    'location' => $locationOrgStock->location->code,
                    'quantity' => (float) $locationOrgStock->quantity,
                ])->values()->all(),
            ])->values(),
        ], fn ($value) => $value !== null));
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'warehouse'       => $schema->string()->description('Warehouse slug or code')->required(),
            'query'           => $schema->string()->description('Search text matched against stock code or name; required unless below_minimum is true'),
            'below_minimum'   => $schema->boolean()->description('true: only active SKOs below their minimum stock, biggest shortfall first, with the total count'),
        ];
    }
}
