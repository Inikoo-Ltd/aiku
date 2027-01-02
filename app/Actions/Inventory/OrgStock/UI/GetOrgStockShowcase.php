<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 13 Aug 2024 17:14:05 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Inventory\OrgStock\UI;

use App\Actions\Catalogue\Product\GetProductIncomingStock;
use App\Actions\UI\Incoming\ShowIncomingHub;
use App\Actions\Production\Artefact\GetOrgStockArtefact;
use App\Actions\Production\Artefact\UI\GetArtefactShowcase;
use App\Actions\Inventory\OrgStock\Stock\Concerns\CalculatesOrgStockHistories;
use App\Http\Resources\Inventory\LocationOrgStocksResource;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementClassEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementReasonEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Enums\Inventory\OrgStock\OrgStockValuationMethodEnum;
use App\Models\Goods\TradeUnit;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\OrgStockMovement;
use App\Models\Inventory\Warehouse;
use Lorisleiva\Actions\Concerns\AsObject;
use App\Actions\Traits\HasBucketImages;
use App\Actions\Traits\WithMarginData;
use App\Actions\SupplyChain\SupplierProduct\UI\GetSupplierProductsShowcaseData;
use App\Actions\Procurement\GetOrganisationStockCoverBuckets;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use Illuminate\Support\Facades\DB;

class GetOrgStockShowcase
{
    use AsObject;
    use HasBucketImages;
    use CalculatesOrgStockHistories;
    use WithMarginData;

    public function handle(Warehouse $warehouse, OrgStock $orgStock): \Illuminate\Support\Collection
    {
        $dataTradeUnits = [];
        if ($orgStock->tradeUnits) {
            $dataTradeUnits = $this->getDataTradeUnit($orgStock->tradeUnits);
        }

        $locationOrgStocks = $orgStock->locationOrgStocks()->whereHas('location')->with(['location.organisation', 'location.warehouse'])->get()
            ->each(fn ($locationOrgStock) => $locationOrgStock->setRelation('orgStock', $orgStock));
        $locations = LocationOrgStocksResource::collection($locationOrgStocks)->toArray(request());
        usort($locations, function ($a, $b) {
            return $a['code'] <=> $b['code'];
        });
        $batches   = GetOrgStockLocationBatches::run($orgStock);
        $locations = array_map(fn (array $location) => [...$location, 'batches' => $batches->get($location['location']['id'], [])], $locations);

        $canEditStock = (bool) request()->user()?->authTo(WarehousePermissionsEnum::getStockEditPermissionNames($warehouse->organisation));

        return collect(
            [
                'trade_units'        => $dataTradeUnits,
                'currency_code'      => $orgStock->organisation->currency->code,
                'sales_data'         => GetOrgStockTimeSeriesData::run($orgStock),
                'barcodes'           => GetOrgStockBarcodes::run($orgStock),
                'supplier_products'  => GetSupplierProductsShowcaseData::make()->forOrgSupplierProducts($orgStock->orgSupplierProducts),
                'barcode_update_route' => $canEditStock ? [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.update',
                    'parameters' => [
                        'organisation' => $warehouse->organisation->slug,
                        'warehouse'    => $warehouse->slug,
                        'orgStock'     => $orgStock->slug,
                    ],
                    'method'     => 'patch',
                ] : null,
                'can_edit_unit_barcode' => (bool) request()->user()?->authTo("supervisor-stocks.{$warehouse->id}"),
                'unit_barcode_update_route' => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.update_unit_barcode',
                    'parameters' => [
                        'organisation' => $warehouse->organisation->slug,
                        'warehouse'    => $warehouse->slug,
                        'orgStock'     => $orgStock->slug,
                    ],
                    'method'     => 'patch',
                ],
                'label_route'        => [
                    'name'       => 'grp.org.warehouses.show.inventory.org_stocks.label',
                    'parameters' => [
                        'organisation' => $warehouse->organisation->slug,
                        'warehouse'    => $warehouse->slug,
                        'orgStock'     => $orgStock->slug,
                    ],
                ],
                'label_options_route' => [
                    'name'       => 'grp.json.warehouse.org_stock.label_options',
                    'parameters' => [
                        'warehouse' => $warehouse->slug,
                        'orgStock'  => $orgStock->id,
                    ],
                ],
                'future_orders'      => $this->getFutureOrders($orgStock, $warehouse),
                'production'         => $this->getProduction($orgStock),
                'is_quantity_excess' => in_array(GetOrganisationStockCoverBuckets::make()->bucketOf($orgStock), ['excess', 'dead'], true),
                'has_no_products'    => $this->hasNoProducts($orgStock),
                'tariff_code_mismatch' => $orgStock->hasTariffCodeHeadingMismatch() ? [
                    'org_stock'  => $orgStock->tariff_code,
                    'trade_unit' => $orgStock->tradeUnits->first()->tariff_code,
                ] : null,
                'latest_movements'   => $this->getLatestMovements($orgStock),
                'stock_history_route' => [
                    'name'       => preg_replace('/\.(stock_history|procurement|products|delivery_notes|batch_codes|labels)$/', '', request()->route()->getName()).'.stock_history',
                    'parameters' => request()->route()->originalParameters(),
                ],
                'stocks_management'  => [
                    'can_edit'        => $canEditStock,
                    'routes'          => [
                        'location_route'                         => [
                            'name'       => 'grp.org.warehouses.show.infrastructure.locations.index.excluded_in_org_stock',
                            'parameters' => [
                                'organisation' => $warehouse->organisation->slug,
                                'warehouse'    => $warehouse->slug,
                                'orgStock'     => $orgStock->slug
                            ]
                        ],
                        'associate_location_route'               => [
                            'method'     => 'post',
                            'name'       => 'grp.models.org_stock.location.store',
                            'parameters' => [
                                'orgStock' => $orgStock->id
                            ]
                        ],
                        'disassociate_location_route'            => [
                            'method' => 'delete',
                            'name'   => 'grp.models.location_org_stock.delete',
                        ],
                        'audit_route'                            => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.location_org_stock.audit',
                            'parameters' => [
                                'locationOrgStock' => null, // Fill in FE
                            ]
                        ],
                        'bulk_audit_route' => [
                            'method'     => 'patch',
                            'name'       => 'grp.models.org_stock.bulk_audit',
                            'parameters' => [
                                'orgStock' => null, // Fill in FE
                            ]
                        ],
                        'move_location_route'                    => [
                            'method' => 'patch',
                            'name'   => 'grp.models.location_org_stock.move',
                        ],
                        'set_location_as_picking_priority_route' => [],  // TODO
                        'add_parts_location_note'                => [],  // TODO
                    ],
                    'cover'           => $this->getCover($orgStock),
                    'stock_cost'      => $this->getStockCost($orgStock),
                    'margins'         => $this->getOrgStocksMargins([$orgStock->id], $orgStock->organisation, $warehouse->id)[$orgStock->id] ?? null,
                    'summary'         => $this->getSummary($orgStock),
                    'lost_and_found'  => $this->getLostAndFound($orgStock),
                    'waiting_delivery_notes_route' => [
                        'name'       => preg_replace('/\.(stock_history|procurement|products|delivery_notes|batch_codes|labels)$/', '', request()->route()->getName()).'.delivery_notes',
                        'parameters' => [...request()->route()->originalParameters(), 'elements' => ['state' => 'waiting']],
                    ],
                    'locations'       => $locations,
                    'qty_in_location'               => $orgStock->quantity_in_locations,
                    'qty_in_location_fractional'    => $this->getFractionalQuantity($orgStock->quantity_in_locations, $orgStock->packed_in),
                ]
            ]
        );
    }


    public function getSummary(OrgStock $orgStock): array
    {
        return [
            'quantity_in_locations' => [
                'icon_state' => [
                    'icon'    => 'fas fa-inventory',
                    'tooltip' => __("Stock in locations"),
                ],
                'value'            => $orgStock->quantity_in_locations,
                'value_fractional' => $this->getFractionalQuantity($orgStock->quantity_in_locations, $orgStock->packed_in),
            ],
            'quantity_in_submitted_orders' => [
                'icon_state' => [
                    'icon'    => 'fas fa-shopping-cart',
                    'tooltip' => __("Reserved paid parts in process by customer services"),
                ],
                'value'            => $orgStock->quantity_in_submitted_orders,
                'value_fractional' => $this->getFractionalQuantity($orgStock->quantity_in_submitted_orders, $orgStock->packed_in),
            ],
            'quantity_to_be_picked'        => [
                'icon_state' => [
                    'icon'    => 'fas fa-shopping-basket',
                    'tooltip' => __("Parts to be picked"),
                ],
                'value'            => $orgStock->quantity_to_be_picked,
                'value_fractional' => $this->getFractionalQuantity($orgStock->quantity_to_be_picked, $orgStock->packed_in),
            ],
        ];
    }

    /**
     * Days of cover and the date the shelf empties at the forecast rate, as
     * OrgStockHydrateOutOfStockForecast last worked them out.
     *
     * @return array{days: int, out_at: ?string, daily_usage: ?float}|null
     */
    public function getCover(OrgStock $orgStock): ?array
    {
        $stats = $orgStock->stats;

        if (!$stats || $stats->days_of_cover === null) {
            return null;
        }

        return [
            'days'        => (int) $stats->days_of_cover,
            'out_at'      => $stats->predicted_out_of_stock_at,
            'daily_usage' => $stats->predicted_daily_usage !== null ? round((float) $stats->predicted_daily_usage, 2) : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getFutureOrders(OrgStock $orgStock, Warehouse $warehouse): array
    {
        $canViewGoodsIn = ShowIncomingHub::canViewGoodsIn(request()->user(), $warehouse);

        return collect(GetProductIncomingStock::make()->forOrgStocks([$orgStock->id]))
            ->map(fn (array $line) => [
                ...$line,
                'quantity' => in_array($line['type'], ['stock_delivery', 'purchase_order'], true)
                    ? $line['quantity'] / ($orgStock->packed_in ?: 1)
                    : $line['quantity'],
            ])
            ->map(fn (array $line, int $index) => [
                'id'                    => $line['type'].':'.$line['reference'].':'.$index,
                'reference'             => $line['reference'],
                'supplier_name'         => $line['type'] === 'partner_request' ? null : $line['supplier_name'],
                'delivery_state_label'  => $line['state_label'],
                'estimated_received_at' => $line['eta'],
                'is_estimate'           => $line['is_estimate'],
                'quantity'              => trimDecimalZeros(round($line['quantity'], 3)),
                'quantity_fractional'   => $this->getFractionalQuantity($line['quantity'], $orgStock->packed_in),
                'route'                 => match ($line['type']) {
                    'purchase_order' => [
                        'name'       => 'grp.org.procurement.purchase_orders.show',
                        'parameters' => ['organisation' => $line['organisation_slug'], 'purchaseOrder' => $line['slug']],
                    ],
                    'stock_delivery' => $canViewGoodsIn ? [
                        'name'       => 'grp.org.warehouses.show.incoming.stock_deliveries.show',
                        'parameters' => ['organisation' => $line['organisation_slug'], 'warehouse' => $warehouse->slug, 'stockDelivery' => $line['slug']],
                    ] : [
                        'name'       => 'grp.org.procurement.stock_deliveries.show',
                        'parameters' => ['organisation' => $line['organisation_slug'], 'stockDelivery' => $line['slug']],
                    ],
                    default          => [
                        'name'       => 'grp.org.procurement.org_partners.show.shopping_list.index',
                        'parameters' => ['organisation' => $line['organisation_slug'], 'orgPartner' => $line['org_partner_id']],
                    ],
                },
            ])
            ->all();
    }

    private function hasNoProducts(OrgStock $orgStock): bool
    {
        if (!in_array($orgStock->state, [OrgStockStateEnum::ACTIVE, OrgStockStateEnum::DISCONTINUING])) {
            return false;
        }

        return !DB::table('product_has_org_stocks')->where('org_stock_id', $orgStock->id)->exists();
    }

    /**
     * @return array{0: int|float, 1: array{0: int|float, 1: int|float}}
     */
    /**
     * @return array{sku_value: ?float, total_stock_value: float, current_supplier_sku_cost: ?float, fifo_per_sku: ?float, wac_per_sku: ?float, lpp_per_sku: ?float}
     */
    private function getStockCost(OrgStock $orgStock): array
    {
        $now       = now();
        $valuation = $this->getValuationPerSku($orgStock, $now);
        $perSku    = [
            OrgStockValuationMethodEnum::FIFO->value => $valuation['fifo'],
            OrgStockValuationMethodEnum::WAC->value  => $valuation['wac'],
            OrgStockValuationMethodEnum::LPP->value  => $this->getLppPerSku($orgStock, $now),
        ];
        $officialPerSku = $perSku[OrgStockValuationMethodEnum::official()->value] ?? $perSku[OrgStockValuationMethodEnum::LPP->value];

        return [
            'sku_value'                 => $officialPerSku,
            'total_stock_value'         => $officialPerSku * $orgStock->quantity_available,
            'current_supplier_sku_cost' => $orgStock->current_supplier_sku_cost,
            'official_method'           => OrgStockValuationMethodEnum::official()->label(),
            'valuations'                => array_map(fn (OrgStockValuationMethodEnum $method) => [
                'label' => $method->labelWithStatus(),
                'value' => $perSku[$method->value],
            ], OrgStockValuationMethodEnum::ordered()),
        ];
    }

    private function getFractionalQuantity(int|float|null $quantity, int|float|null $packedIn): array
    {
        return riseDivisor(divideWithRemainder(findSmallestFactors($quantity ?? 0)), $packedIn ?? 1);
    }

    /**
     * Stock found and lost in audits. Aurora audit rows hold the counted quantity, not the change,
     * so Aurora's gains and losses come from its Found and Write-off movements instead. Packing-change
     * conversions, data repairs and revaluations are not stock found or lost, so they are left out.
     *
     * @return array{found: string, lost: string, movements: list<array<string, mixed>>}
     */
    public function getLostAndFound(OrgStock $orgStock): array
    {
        $movements = $orgStock->orgStockMovements()
            ->whereNot('class', OrgStockMovementClassEnum::GARBAGE)
            ->where('quantity', '!=', 0)
            ->where(fn ($query) => $query
                ->whereIn('type', [OrgStockMovementTypeEnum::FOUND, OrgStockMovementTypeEnum::WRITE_OFF])
                ->orWhere(fn ($query) => $query->where('type', OrgStockMovementTypeEnum::AUDIT)->whereNull('source_id')))
            ->where(fn ($query) => $query->whereNull('reason')->orWhereNotIn('reason', [
                OrgStockMovementReasonEnum::UOM,
                OrgStockMovementReasonEnum::DATA_FIX,
                OrgStockMovementReasonEnum::REVALUATION,
            ]))
            ->with(['location', 'user'])
            ->orderByDesc('date')
            ->get();

        return [
            'found'     => trimDecimalZeros($movements->where('quantity', '>', 0)->sum('quantity')),
            'lost'      => trimDecimalZeros(abs($movements->where('quantity', '<', 0)->sum('quantity'))),
            'movements' => $movements->map(fn (OrgStockMovement $movement) => [
                'id'            => $movement->id,
                'date'          => $movement->date,
                'quantity'      => trimDecimalZeros($movement->quantity),
                'location_code' => $movement->location?->code,
                'user_name'     => $movement->user?->contact_name,
                'reason_label'  => $movement->reason?->label() ?? ($movement->source_id ? __('No reason recorded (Aurora)') : null),
                'note'          => $movement->note,
            ])->values()->all(),
        ];
    }

    private function getLatestMovements(OrgStock $orgStock): array
    {
        return $orgStock->orgStockMovements()
            ->whereNot('class', OrgStockMovementClassEnum::GARBAGE)
            ->with(['location', 'user', 'parent'])
            ->orderByDesc('date')
            ->limit(5)
            ->get()
            ->map(function (OrgStockMovement $orgStockMovement) use ($orgStock) {
                return [
                    'id'                                    => $orgStockMovement->id,
                    'date'                                  => $orgStockMovement->date,
                    'type_label'                            => $orgStockMovement->type->label(),
                    'class_icon'                            => $orgStockMovement->class->icon(),
                    'quantity'                              => trimDecimalZeros($orgStockMovement->quantity),
                    'quantity_fractional'                   => $this->getFractionalQuantity(abs($orgStockMovement->quantity ?? 0), $orgStock->packed_in),
                    'is_negative'                           => ($orgStockMovement->quantity ?? 0) < 0,
                    'running_quantity_org_stock'            => trimDecimalZeros($orgStockMovement->running_quantity_org_stock),
                    'running_quantity_org_stock_fractional' => $orgStockMovement->running_quantity_org_stock === null ? null : $this->getFractionalQuantity(abs($orgStockMovement->running_quantity_org_stock), $orgStock->packed_in),
                    'is_running_negative'                   => ($orgStockMovement->running_quantity_org_stock ?? 0) < 0,
                    'location_code'                         => $orgStockMovement->location?->code,
                    'user_name'                             => $orgStockMovement->user?->contact_name,
                    'reason_label'                          => $orgStockMovement->reason?->label(),
                    'parent_reference'                      => $orgStockMovement->parent?->reference,
                ];
            })->toArray();
    }

    private function getDataTradeUnit($tradeUnits): array
    {
        return $tradeUnits->map(function (TradeUnit $tradeUnit) {
            return [
                'slug'   => $tradeUnit->slug,
                'status' => $tradeUnit->status,
                'code'   => $tradeUnit->code,
                'id'     => $tradeUnit->id,
                'stock'  => $tradeUnit->orgStocks->sum('quantity_in_locations'),
                'name'   => $tradeUnit->name,
                'unit'   => $tradeUnit->type,
                'units'  => trimDecimalZeros($tradeUnit->pivot->quantity),
                'images' => $this->getImagesData($tradeUnit),
            ];
        })->toArray();
    }

    private function getProduction(OrgStock $orgStock): ?array
    {
        $artefact = GetOrgStockArtefact::run($orgStock, request()->user());

        return $artefact ? GetArtefactShowcase::make()->overview($artefact) : null;
    }
}
