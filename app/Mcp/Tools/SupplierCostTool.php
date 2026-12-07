<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Mcp\Tools;

use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\UpdatePurchaseOrderTransaction;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SysAdmin\McpChange\McpChangeTypeEnum;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use App\Models\SysAdmin\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

/**
 * A supplier's new prices, set the way a buyer sets them on the purchase order page: a draft or submitted line takes the
 * new unit cost, a line of an agent order already agreed is changed as an accepted price change until it is shipped, and
 * the supplier product cost follows (needs Supply Chain edit, as the "update supplier cost" box does). Gated by
 * can_use_mcp_procurement, and each line by procurement edit in its buying organisation.
 */
#[Description('Changes the cost of a supplier\'s products (per unit, in the supplier\'s currency) and the unit cost of the lines of open purchase orders of every organisation that buy them, when a supplier or agent sends new prices. items are supplier product codes of one supplier with their new cost. Without confirm it previews: each product\'s cost now and new, and every open purchase order line it would reprice (order, organisation, state, units, unit cost now and new, change in the line amount) with the total change, plus lines it cannot change and why (shipped, a price question from the agent waiting for an answer, no procurement edit permission in that organisation). update_supplier_cost=false leaves the supplier product cost as it is and changes only the order lines; purchase_orders limits the lines to those order references. Draft and submitted lines take the new cost; lines of agent orders already agreed (confirmed, in production, in the agent\'s warehouse) are changed as an accepted price change until they are shipped. Show the preview and call again with confirm=true only after the user confirmed in their own words, passing their request text. Logged in AI changes and revertable. Only for users enrolled for procurement.')]
class SupplierCostTool extends Tool
{
    use WithMcpPermissions;
    use WithMcpChangeLog;

    public function handle(Request $request): Response
    {
        $request->validate([
            'supplier'             => ['required', 'string'],
            'items'                => ['required', 'array', 'min:1', 'max:100'],
            'items.*.code'         => ['required', 'string'],
            'items.*.cost'         => ['required', 'numeric', 'gt:0'],
            'update_supplier_cost' => ['sometimes', 'boolean'],
            'purchase_orders'      => ['sometimes', 'array', 'max:50'],
            'purchase_orders.*'    => ['string'],
            'confirm'              => ['sometimes', 'boolean'],
            'request_text'         => ['required_if:confirm,true', 'nullable', 'string', 'max:4000'],
        ]);

        $user = $request->user();
        if (!$user?->can_use_mcp_procurement) {
            return Response::error('Changing supplier costs is not enabled for this user. Do not retry; an administrator enrols it on the user\'s edit page.');
        }

        $updateSupplierCost = $request->boolean('update_supplier_cost', true);
        if ($updateSupplierCost && !$user->authTo('supply-chain.edit')) {
            return Response::error('Changing a supplier product cost needs Supply Chain edit permission. Call again with update_supplier_cost=false to change only the purchase order lines. Nothing was changed.');
        }

        $supplierCode = strtolower(trim((string) $request->string('supplier')));
        $suppliers    = Supplier::where('group_id', $user->group_id)
            ->where(fn ($query) => $query->whereRaw('lower(code) = ?', [$supplierCode])->orWhereRaw('lower(slug) = ?', [$supplierCode]))
            ->get();
        if ($suppliers->count() !== 1) {
            return Response::error($suppliers->isEmpty()
                ? "'{$request->string('supplier')}' is not a supplier. Nothing was changed."
                : "Several suppliers have the code '{$request->string('supplier')}': pass one of their slugs (".$suppliers->pluck('slug')->implode(', ').'). Nothing was changed.');
        }
        $supplier = $suppliers->first();

        $costs            = collect($request->get('items'))->mapWithKeys(fn (array $item) => [strtolower(trim($item['code'])) => round((float) $item['cost'], 4)]);
        $supplierProducts = SupplierProduct::where('supplier_id', $supplier->id)
            ->whereIn(DB::raw('lower(code)'), $costs->keys()->all())
            ->with('currency')
            ->orderBy('code')
            ->get();
        $missing = $costs->keys()->diff($supplierProducts->map(fn (SupplierProduct $supplierProduct) => strtolower($supplierProduct->code)))->values();
        if ($missing->isNotEmpty()) {
            return Response::error('Not products of '.$supplier->code.': '.$missing->implode(', ').'. Nothing was changed.');
        }

        $orderReferences = collect($request->get('purchase_orders', []))->map(fn ($reference) => strtolower(trim($reference)))->filter()->values();
        $plans           = $supplierProducts->map(fn (SupplierProduct $supplierProduct) => $this->plan($supplierProduct, $costs[strtolower($supplierProduct->code)], $orderReferences, $user));

        $preview = $this->preview($supplier, $plans, $updateSupplierCost);

        if (!$request->boolean('confirm')) {
            return Response::json($preview);
        }

        $changedLines = $plans->flatMap(fn (array $plan) => $plan['lines']);
        $toUpdate     = $updateSupplierCost ? $plans->filter(fn (array $plan) => $plan['cost_changes']) : collect();
        if ($changedLines->isEmpty() && $toUpdate->isEmpty()) {
            return Response::json(array_merge($preview, ['saved' => false, 'message' => 'Nothing to change.']));
        }

        try {
            $this->recordChange(
                $request,
                McpChangeTypeEnum::SUPPLIER_COSTS,
                'Costs of '.$supplier->code.': '.$plans->map(fn (array $plan) => $plan['supplier_product']->code.' '.$plan['new_cost'])->implode(', '),
                [
                    'supplier_product_ids'            => $toUpdate->map(fn (array $plan) => $plan['supplier_product']->id)->values()->all(),
                    'purchase_order_transaction_ids'  => $changedLines->map(fn (array $line) => $line['transaction']->id)->values()->all(),
                ],
                fn () => DB::transaction(function () use ($plans, $toUpdate, $user) {
                    foreach ($plans as $plan) {
                        foreach ($plan['lines'] as $line) {
                            self::reprice($line['transaction'], $plan['new_cost'], $user);
                        }
                    }
                    foreach ($toUpdate as $plan) {
                        UpdateSupplierProduct::make()->action($plan['supplier_product'], ['cost' => $plan['new_cost']]);
                    }
                })
            );
        } catch (ValidationException $exception) {
            return Response::error(implode(' ', $exception->validator->errors()->all()).' Nothing was changed.');
        }

        return Response::json(array_merge($preview, ['saved' => true, 'change_log_id' => $this->mcpChange?->id]));
    }

    public static function reprice(PurchaseOrderTransaction $transaction, float $unitCost, User $user): void
    {
        $transaction->refresh();

        if (AskPurchaseOrderTransactionPriceChange::isAskable($transaction)) {
            AskPurchaseOrderTransactionPriceChange::make()->handle($transaction, ['unit_cost' => $unitCost, 'note' => __('Supplier price change')], $user, appliesAtOnce: true);

            return;
        }

        if (!self::isDraftLine($transaction)) {
            throw ValidationException::withMessages(['unit_cost' => __('A line of :order can no longer have its price changed (shipped, cancelled or closed)', ['order' => $transaction->purchaseOrder->reference])]);
        }

        UpdatePurchaseOrderTransaction::make()->action($transaction, ['unit_cost' => $unitCost]);
    }

    public static function isDraftLine(PurchaseOrderTransaction $transaction): bool
    {
        return in_array($transaction->purchaseOrder->state, [PurchaseOrderStateEnum::IN_PROCESS, PurchaseOrderStateEnum::SUBMITTED], true)
            && in_array($transaction->state, [PurchaseOrderTransactionStateEnum::IN_PROCESS, PurchaseOrderTransactionStateEnum::SUBMITTED], true);
    }

    /**
     * @param Collection<int, string> $orderReferences
     * @return array{supplier_product: SupplierProduct, new_cost: float, cost_changes: bool, lines: Collection<int, array>, skipped: Collection<int, array>}
     */
    private function plan(SupplierProduct $supplierProduct, float $newCost, Collection $orderReferences, User $user): array
    {
        $transactions = PurchaseOrderTransaction::query()
            ->where('supplier_product_id', $supplierProduct->id)
            ->where('is_free_replacement', false)
            ->whereIn('state', [PurchaseOrderTransactionStateEnum::IN_PROCESS, PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('state', [PurchaseOrderStateEnum::IN_PROCESS, ...PurchaseOrderStateEnum::open()])
                ->when($orderReferences->isNotEmpty(), fn ($query) => $query->whereIn(DB::raw('lower(reference)'), $orderReferences->all())))
            ->where(fn ($query) => $query->where('currency_id', $supplierProduct->currency_id)
                ->orWhere(fn ($query) => $query->whereNull('currency_id')->whereHas('purchaseOrder', fn ($query) => $query->where('currency_id', $supplierProduct->currency_id))))
            ->with(['purchaseOrder.organisation', 'purchaseOrder.agent'])
            ->orderBy('purchase_order_id')
            ->get()
            ->filter(fn (PurchaseOrderTransaction $transaction) => round((float) $transaction->unit_cost, 6) !== round($newCost, 6));

        $lines   = collect();
        $skipped = collect();
        foreach ($transactions as $transaction) {
            $reason = match (true) {
                !$user->authTo("procurement.{$transaction->organisation_id}.edit") => 'no procurement edit permission in '.$transaction->purchaseOrder->organisation->code,
                $transaction->price_query_state === PurchaseOrderTransactionPriceQueryStateEnum::PENDING => 'the agent asked for a new price on this line: answer it on the purchase order',
                !self::isDraftLine($transaction) && !AskPurchaseOrderTransactionPriceChange::isAskable($transaction) => 'already shipped, or no longer open to price changes',
                default => null,
            };

            ($reason ? $skipped : $lines)->push(['transaction' => $transaction, 'reason' => $reason]);
        }

        return [
            'supplier_product' => $supplierProduct,
            'new_cost'         => $newCost,
            'cost_changes'     => round((float) $supplierProduct->cost, 4) !== $newCost,
            'lines'            => $lines,
            'skipped'          => $skipped,
        ];
    }

    /**
     * @param Collection<int, array> $plans
     */
    private function preview(Supplier $supplier, Collection $plans, bool $updateSupplierCost): array
    {
        $describe = fn (array $line, float $newCost) => [
            'purchase_order' => $line['transaction']->purchaseOrder->reference,
            'organisation'   => $line['transaction']->purchaseOrder->organisation->code,
            'order_state'    => $line['transaction']->purchaseOrder->state->value,
            'units'          => (float) $line['transaction']->quantity_ordered,
            'unit_cost'      => (float) $line['transaction']->unit_cost,
            'new_unit_cost'  => $newCost,
            'amount_change'  => round(((float) $newCost - (float) $line['transaction']->unit_cost) * (float) $line['transaction']->quantity_ordered, 2),
        ];

        $products = $plans->map(fn (array $plan) => [
            'code'                 => $plan['supplier_product']->code,
            'currency'             => $plan['supplier_product']->currency?->code,
            'cost'                 => (float) $plan['supplier_product']->cost,
            'new_cost'             => $plan['new_cost'],
            'supplier_cost_change' => $updateSupplierCost && $plan['cost_changes'],
            'lines'                => $plan['lines']->map(fn (array $line) => $describe($line, $plan['new_cost']))->values()->all(),
            'lines_not_changed'    => $plan['skipped']->map(fn (array $line) => array_merge($describe($line, $plan['new_cost']), ['reason' => $line['reason']]))->values()->all(),
        ])->values();

        return [
            'supplier'               => $supplier->code,
            'update_supplier_cost'   => $updateSupplierCost,
            'products'               => $products->all(),
            'lines_changed'          => $products->sum(fn (array $product) => count($product['lines'])),
            'total_amount_change'    => round($products->sum(fn (array $product) => collect($product['lines'])->sum('amount_change')), 2),
        ];
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'supplier'             => $schema->string()->description('Supplier code (or slug when several suppliers share the code), not the agent')->required(),
            'items'                => $schema->array()->items($schema->object([
                'code' => $schema->string()->description('Supplier product code')->required(),
                'cost' => $schema->number()->description('New cost of one unit, in the supplier\'s currency')->required(),
            ]))->description('Up to 100 supplier products with their new cost')->required(),
            'update_supplier_cost' => $schema->boolean()->description('Default true: the supplier product cost changes too. false changes only the purchase order lines'),
            'purchase_orders'      => $schema->array()->items($schema->string())->description('Only reprice lines on these purchase order references; default every open order'),
            'confirm'              => $schema->boolean()->description('true saves, only after the user confirmed the preview in their own words'),
            'request_text'         => $schema->string()->description('The user\'s request, verbatim; required with confirm'),
        ];
    }
}
