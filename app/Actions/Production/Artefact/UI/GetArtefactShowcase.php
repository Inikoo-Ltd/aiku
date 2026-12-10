<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 10 May 2024 17:29:22 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Production\Artefact\UI;

use App\Actions\Production\Artefact\GetArtefactUnitCost;
use App\Actions\Production\Artefact\RerateArtefactSessionsAsDevelopment;
use App\Actions\Production\Production\UI\ShowArtisansDashboard;
use App\Actions\Traits\WithMarginData;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Goods\TradeUnit;
use App\Actions\Production\JobOrderItem\GetOpenJobOrderItemsOffBatch;
use App\Actions\Production\Artefact\GetArtefactComplianceStatus;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Http\Resources\Production\ArtefactBatchesResource;
use App\Models\Inventory\LocationOrgStock;
use App\Models\Inventory\OrgStock;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Production\Artefact;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentFormulation;
use App\Models\Goods\ProductDevelopmentItem;
use Lorisleiva\Actions\Concerns\AsObject;

class GetArtefactShowcase
{
    use AsObject;
    use WithMarginData;

    public function handle(Artefact $artefact): array
    {
        $compliance = GetArtefactComplianceStatus::run($artefact);

        return [
            'code'              => $artefact->code,
            'name'              => $artefact->name,
            'state'             => $artefact->state,
            'state_label'       => $artefact->state->labels()[$artefact->state->value],
            'is_in_development' => $artefact->is_in_development,
            'artefact_department'   => $artefact->artefactDepartment ? ['slug' => $artefact->artefactDepartment->slug, 'name' => $artefact->artefactDepartment->name] : null,
            'tags'              => $artefact->tags->pluck('name'),
            'compliance_status' => $compliance['status'],
            'compliance_label'  => $compliance['label'],
            'recommended_batch_size' => $artefact->recommended_batch_size,
            'batch_pack'        => $this->getBatchPack($artefact),
            'jobs_off_batch'    => GetOpenJobOrderItemsOffBatch::run([$artefact->id])->map(fn (array $item) => array_merge($item, [
                'route' => [
                    'name'       => 'grp.org.productions.show.operations.job-orders.show',
                    'parameters' => [$artefact->organisation->slug, $artefact->production->slug, $item['job_order_slug']],
                ],
            ]))->all(),
            'recent_batches'    => ArtefactBatchesResource::collection(IndexArtefactBatches::make()->produced($artefact)->get())->resolve(),
            'todo_batches'      => ArtefactBatchesResource::collection(IndexArtefactBatches::make()->toDo($artefact)->get())->resolve(),
            'partners'          => $this->getPartners($artefact),
            'shelf_life_days'   => $artefact->shelf_life_days,
            'cost'              => $this->getCost($artefact),
            'update_route'      => [
                'name'       => 'grp.models.production.artefacts.update',
                'parameters' => [$artefact->production_id, $artefact->id]
            ],
            'product_developments' => ProductDevelopment::whereIn('id', ProductDevelopmentItem::where('artefact_id', $artefact->id)->select('product_development_id'))
                ->orWhereIn('id', ProductDevelopmentFormulation::where('artefact_id', $artefact->id)->select('product_development_id'))
                ->orderByDesc('id')
                ->get(['id', 'slug', 'code', 'name'])
                ->map(fn (ProductDevelopment $productDevelopment) => [
                    'code'  => $productDevelopment->code,
                    'name'  => $productDevelopment->name,
                    'stage' => ProductDevelopmentFormulation::where('artefact_id', $artefact->id)->where('product_development_id', $productDevelopment->id)->value('name'),
                    'route' => ['name' => 'grp.product_developments.show', 'parameters' => ['productDevelopment' => $productDevelopment->slug, 'tab' => 'formulation']],
                ])->all(),
            'trade_unit' => $artefact->tradeUnit ? [
                'id'   => $artefact->tradeUnit->id,
                'code' => $artefact->tradeUnit->code,
                'name' => $artefact->tradeUnit->name,
            ] : null,
            'org_stock' => $artefact->orgStock ? [
                'id'                     => $artefact->orgStock->id,
                'code'                   => $artefact->orgStock->code,
                'quantity_in_locations'  => (float) $artefact->orgStock->quantity_in_locations,
                'route'                  => $this->getOrgStockRoute($artefact->orgStock),
            ] : null,
            'manufacture_tasks' => $artefact->manufactureTasks->map(fn ($task) => [
                'id'                 => $task->id,
                'code'               => $task->code,
                'name'               => $task->name,
                'position'           => $task->pivot->position,
                'units_per_artefact' => $task->pivot->units_per_artefact,
                'standard_rate'      => $task->pivot->standard_rate ?? $task->standard_rate,
                'mix_batch_kg'       => $task->is_recorded_in_kg ? $task->pivot->mix_batch_kg : null,
            ]),
        ];
    }

    /**
     * HELP-5159: what one unit costs to make, beside what it sells for. Everyone gets the total with labour as paid,
     * as the customer's bespoke products tab does; what each step was paid goes only to who may see artisan pay.
     * Margins follow the shop's own rule. Products come through the trade unit, or the stock item when it holds one.
     *
     * @return array<string, mixed>
     */
    private function getCost(Artefact $artefact): array
    {
        $user    = request()->user();
        $withPay = $user !== null && ShowArtisansDashboard::canSeeArtisanPay($user, $artefact->production);
        $cost    = GetArtefactUnitCost::run($artefact);
        $total   = $cost['as_paid'];
        $currency = $artefact->organisation->currency->code;
        $soldAs   = $artefact->tradeUnit ?? ((float) $artefact->orgStock?->tradeUnits()->sum('model_has_trade_units.quantity') === 1.0 ? $artefact->orgStock : null);

        return [
            'currency_code'    => $currency,
            'materials'        => $cost['materials'],
            'number_materials' => $cost['number_materials'],
            'paid_days'        => GetArtefactUnitCost::PAID_LOOK_BACK_DAYS,
            'with_pay'         => $withPay,
            'steps'            => array_map(fn (array $step) => [
                'name'          => $step['name'],
                'target'        => $step['target'],
                'paid'          => $withPay ? $step['paid'] : null,
                'paid_quantity' => $withPay ? $step['paid_quantity'] : null,
            ], $cost['steps']),
            'as_paid'          => $cost['as_paid'],
            'at_target'        => $cost['at_target'],
            'products'         => $soldAs ? $soldAs->products()
                ->where('products.organisation_id', $artefact->organisation_id)
                ->whereIn('products.state', [ProductStateEnum::ACTIVE, ProductStateEnum::DISCONTINUING])
                ->has($soldAs instanceof TradeUnit ? 'tradeUnits' : 'orgStocks', '=', 1)
                ->with('shop.currency')
                ->orderBy('products.code')
                ->limit(8)
                ->get()
                ->map(function (Product $product) use ($total, $currency) {
                    $price = (float) $product->pivot->quantity > 0 ? (float) $product->price / (float) $product->pivot->quantity : 0.0;

                    return [
                        'code'          => $product->code,
                        'shop'          => $product->shop->code,
                        'currency_code' => $product->shop->currency->code,
                        'price'         => round($price, 6),
                        'margin'        => $total['cost'] !== null && $price > 0 && $product->shop->currency->code === $currency && $this->canSeeMargins($product->shop)
                            ? round(1 - $total['cost'] / $price, 4)
                            : null,
                    ];
                })
                ->all() : [],
        ];
    }

    /**
     * Production at a glance, for the stock page of a manufacturing hub.
     */
    public function overview(Artefact $artefact): array
    {
        $toDo = IndexArtefactBatches::make()->toDo($artefact)->get();

        return [
            'code'                   => $artefact->code,
            'route'                  => [
                'name'       => 'grp.org.productions.show.crafts.artefacts.show',
                'parameters' => [$artefact->organisation->slug, $artefact->production->slug, $artefact->slug],
            ],
            'recommended_batch_size' => $artefact->recommended_batch_size,
            'packed_in'              => $artefact->packedIn(),
            'open_jobs'              => $toDo->count(),
            'units_in_production'    => (float) $toDo->sum(fn ($batch) => $batch->quantity - $batch->quantity_received),
            'jobs_done'              => IndexArtefactBatches::make()->query($artefact)->where('job_order_items.quantity_received', '>', 0)->count(),
            'todo_batches'           => ArtefactBatchesResource::collection($toDo->take(5))->resolve(),
            'recent_batches'         => ArtefactBatchesResource::collection(IndexArtefactBatches::make()->produced($artefact, 5)->get())->resolve(),
            'partners'               => $this->getPartners($artefact),
        ];
    }

    /**
     * What each partner has open on its shopping list for this stock and what already waits in its goods-out bay, in SKOs.
     *
     * @return array<int, array{code: string, name: string, ordered: float, in_bay: float}>
     */
    private function getPartners(Artefact $artefact): array
    {
        $orgStock = $artefact->orgStock;

        if (!$orgStock) {
            return [];
        }

        return OrgPartner::where('organisation_id', $artefact->organisation_id)
            ->with('partner')
            ->get()
            ->map(fn (OrgPartner $orgPartner) => [
                'code'    => $orgPartner->partner->code,
                'name'    => $orgPartner->partner->name,
                'ordered' => (float) PartnerShoppingListItem::where('organisation_id', $orgPartner->partner_id)
                    ->where('partner_organisation_id', $artefact->organisation_id)
                    ->where('stock_id', $orgStock->stock_id)
                    ->where('state', ShoppingListItemStateEnum::OPEN)
                    ->sum('quantity'),
                'in_bay'  => (float) LocationOrgStock::where('org_stock_id', $orgStock->id)
                    ->whereIn('location_id', $orgPartner->bayIds())
                    ->sum('quantity'),
            ])
            ->filter(fn (array $partner) => $partner['ordered'] > 0 || $partner['in_bay'] > 0)
            ->values()
            ->all();
    }

    /**
     * The org stock lives in the warehouse section, only link to it for users allowed in there.
     *
     * @return array{name: string, parameters: array<string, int>}|null
     */
    private function getOrgStockRoute(OrgStock $orgStock): ?array
    {
        $user = request()->user();

        if (!$user) {
            return null;
        }

        $organisation  = $orgStock->organisation;
        $warehouseIds  = $organisation->warehouses()->pluck('id')->toArray();

        if (!$warehouseIds) {
            return null;
        }

        $permissions = [
            "inventory.{$organisation->id}.view",
            "accounting.{$organisation->id}.view",
        ];

        foreach ($warehouseIds as $warehouseId) {
            $permissions[] = "supervisor-stocks.$warehouseId.view";
            $permissions[] = "stocks.$warehouseId.view";
            $permissions[] = "fulfilment.$warehouseId.view";
        }

        if (!$user->authTo($permissions)) {
            return null;
        }

        return [
            'name'       => 'grp.majordomo.redirect_org_stock',
            'parameters' => ['orgStock' => $orgStock->id],
        ];
    }

    /**
     * The batch is made in units, the org stock is sold in packs, they do not have to agree.
     *
     * @return array{packed_in: int, batch_in_skos: float, suggested_batch_size: int|null}|null
     */
    private function getBatchPack(Artefact $artefact): ?array
    {
        $packedIn = $artefact->orgStock?->packed_in;

        if (!$artefact->recommended_batch_size || !$packedIn) {
            return null;
        }

        $remainder = $artefact->recommended_batch_size % $packedIn;

        return [
            'packed_in'            => $packedIn,
            'batch_in_skos'        => round($artefact->recommended_batch_size / $packedIn, 2),
            'suggested_batch_size' => $remainder
                ? max($packedIn, (int) round($artefact->recommended_batch_size / $packedIn) * $packedIn)
                : null,
        ];
    }

    /**
     * Sessions of the open pay weeks paid by speed on a product now paid as development (HELP-5140), offered to the production manager.
     *
     * @return array{sessions: int, hours: float, route: array{name: string, parameters: array<int, int>}}|null
     */
    public static function developmentRerate(Artefact $artefact): ?array
    {
        $user = request()->user();
        if (!$user?->authTo('org-supervisor.'.$artefact->organisation_id)) {
            return null;
        }

        $sessions = RerateArtefactSessionsAsDevelopment::candidates($artefact, $user);

        return $sessions->isEmpty() ? null : [
            'sessions' => $sessions->count(),
            'hours'    => round((float) $sessions->sum('hours'), 2),
            'route'    => [
                'name'       => 'grp.models.production.artefacts.rerate_as_development',
                'parameters' => [$artefact->production_id, $artefact->id],
            ],
        ];
    }
}
