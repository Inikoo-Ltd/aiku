<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-01 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateTransactions;
use App\Actions\Procurement\PurchaseOrder\Traits\HasPurchaseOrderHydrators;
use App\Actions\Procurement\PurchaseOrder\Traits\WithPurchaseOrderLineOptions;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderStages;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Adds products that were left out of a supplier order already submitted or agreed. The lines take the order's state,
 * and its total and stage are worked out again, so an order handed over steps back until the new lines are received
 * and packed too.
 */
class AddItemsToOpenPurchaseOrder
{
    use AsAction;
    use HasPurchaseOrderHydrators;
    use WithPurchaseOrderLineOptions;

    public string $commandSignature = 'procurement:add-items-to-open-purchase-order
        {organisation : Slug of the buying organisation}
        {purchaseOrder : Slug of the purchase order}
        {--line=* : Product, units and expected unit cost in the supplier currency, as CODE:UNITS:UNIT_COST}
        {--reason= : Why the items are added now, kept in the history of the order}
        {--fix : Add the items, otherwise dry run}';

    public string $commandDescription = 'Add missing items to a supplier purchase order that is already submitted or agreed';

    /**
     * @param  Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>  $lines
     */
    public function handle(PurchaseOrder $purchaseOrder, Collection $lines, string $reason): PurchaseOrder
    {
        $purchaseOrder = DB::transaction(function () use ($purchaseOrder, $lines, $reason) {
            $purchaseOrder = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            $this->ensureTakesItems($purchaseOrder);

            $storeTransaction          = StorePurchaseOrderTransaction::make();
            $storeTransaction->batched = true;
            $lines->each(function (array $line) use ($storeTransaction, $purchaseOrder) {
                $transaction = $storeTransaction->addOrgSupplierProduct(
                    $purchaseOrder,
                    $line['org_supplier_product'],
                    [
                        'quantity_ordered' => $line['units'],
                        'state'            => $purchaseOrder->state->transactionState(),
                    ],
                    $this->statesTakingItems()
                );
                $this->ensureTransactionCost($transaction, $purchaseOrder, $line);
            });

            MarkPurchaseOrderStage::audit($purchaseOrder, 'items_added', [], [
                'items'  => $lines->map(fn (array $line) => "{$line['org_supplier_product']->supplierProduct->code} x {$line['units']}")->implode(', '),
                'reason' => $reason,
            ]);

            CalculatePurchaseOrderTotalAmounts::run($purchaseOrder);
            PurchaseOrderHydrateTransactions::run($purchaseOrder->refresh());

            return RecordPurchaseOrderHandedOverWhenReady::run($purchaseOrder);
        });

        $this->purchaseOrderHydrate($purchaseOrder);

        return $purchaseOrder->refresh();
    }

    /**
     * @return array<int, PurchaseOrderStateEnum>
     */
    private function statesTakingItems(): array
    {
        return array_values(array_filter(
            PurchaseOrderStateEnum::open(),
            fn (PurchaseOrderStateEnum $state) => $state !== PurchaseOrderStateEnum::ARRIVED
        ));
    }

    private function ensureTakesItems(PurchaseOrder $purchaseOrder): void
    {
        if (!in_array($purchaseOrder->state, $this->statesTakingItems(), true)) {
            $this->fail("$purchaseOrder->reference is {$purchaseOrder->state->value} and can not take items with this command");
        }

        if (!$purchaseOrder->parent instanceof OrgSupplier) {
            $this->fail("$purchaseOrder->reference is not an order to one supplier");
        }

        if ($purchaseOrder->stockDeliveries()->whereIn('stock_deliveries.state', GetPurchaseOrderStages::SHIPPED_STATES)->exists()) {
            $this->fail("$purchaseOrder->reference is already on a dispatched delivery");
        }

        if ($purchaseOrder->balance_paid_at !== null || $purchaseOrder->isDepositPaid()) {
            $this->fail("$purchaseOrder->reference already has a payment, adding items would change what is left to pay");
        }
    }

    private function resolvePurchaseOrder(string $organisationSlug, string $slug): PurchaseOrder
    {
        return PurchaseOrder::where('slug', $slug)
            ->whereHas('organisation', fn ($query) => $query->where('slug', $organisationSlug))
            ->first() ?? $this->fail("Purchase order $slug not found in $organisationSlug");
    }

    /**
     * @param  Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>  $lines
     */
    private function ensureNotOnOrder(PurchaseOrder $purchaseOrder, Collection $lines): void
    {
        $orderedIds = $purchaseOrder->purchaseOrderTransactions()->where('is_replacement', false)->pluck('org_supplier_product_id');
        $duplicates = $lines->pluck('org_supplier_product')
            ->whereIn('id', $orderedIds)
            ->map(fn (OrgSupplierProduct $orgSupplierProduct) => $orgSupplierProduct->supplierProduct->code);

        if ($duplicates->isNotEmpty()) {
            $this->fail("Already on $purchaseOrder->reference: {$duplicates->implode(', ')}");
        }
    }

    public function asCommand(Command $command): int
    {
        $reason = trim((string) $command->option('reason'));

        try {
            if ($reason === '') {
                $this->fail('--reason is required');
            }

            $purchaseOrder = $this->resolvePurchaseOrder($command->argument('organisation'), $command->argument('purchaseOrder'));
            $this->ensureTakesItems($purchaseOrder);
            $lines = $this->resolveLines($purchaseOrder->parent, $command->option('line'));
            $this->ensureNotOnOrder($purchaseOrder, $lines);

            $command->line("$purchaseOrder->reference: {$purchaseOrder->organisation->slug} buys from $purchaseOrder->parent_code, {$purchaseOrder->state->value}, total now $purchaseOrder->cost_total {$purchaseOrder->currency->code}");
            $this->showLines($command, $purchaseOrder->parent, $lines);

            if (!$command->option('fix')) {
                $command->info('Dry run: nothing was written. Run again with --fix to add the items.');

                return 0;
            }

            $purchaseOrder = $this->handle($purchaseOrder, $lines, $reason);
        } catch (ValidationException $exception) {
            collect($exception->errors())->flatten()->each(fn (string $message) => $command->error($message));

            return 1;
        }

        $command->info("Added {$lines->count()} items to $purchaseOrder->reference, now {$purchaseOrder->state->value}, total $purchaseOrder->cost_total {$purchaseOrder->currency->code}");

        return 0;
    }
}
