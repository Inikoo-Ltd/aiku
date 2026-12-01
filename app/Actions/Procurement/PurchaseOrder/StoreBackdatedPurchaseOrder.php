<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-01 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateTransactions;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\Organisation;
use App\Models\SysAdmin\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class StoreBackdatedPurchaseOrder
{
    use AsAction;

    private const float COST_TOLERANCE = 0.00001;

    public string $commandSignature = 'procurement:store-backdated-purchase-order
        {organisation : Slug of the buying organisation}
        {supplier : Code of the supplier}
        {reference : Reference of the new purchase order}
        {--submitted-at= : Date the order was really submitted, YYYY-MM-DD}
        {--line=* : Product, units and expected unit cost in the supplier currency, as CODE:UNITS:UNIT_COST}
        {--reason= : Why the order is backdated, kept in its history}
        {--buyer= : Username of the buyer, none when empty}
        {--fix : Create the purchase order, otherwise dry run}';

    public string $commandDescription = 'Create a submitted purchase order with a past submitted date';

    /**
     * @param  Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>  $lines
     */
    public function handle(OrgSupplier $orgSupplier, string $reference, Carbon $submittedAt, Collection $lines, string $reason, ?User $buyer = null): PurchaseOrder
    {
        return DB::transaction(function () use ($orgSupplier, $reference, $submittedAt, $lines, $reason, $buyer) {
            OrgSupplier::whereKey($orgSupplier->id)->lockForUpdate()->first();
            $this->ensureReferenceIsFree($orgSupplier, $reference);

            $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, [
                'reference'   => $reference,
                'date'        => $submittedAt->toDateString(),
                'currency_id' => $orgSupplier->supplier->currency_id,
                'buyer_id'    => $buyer?->id,
            ], strict: false);

            $storeTransaction          = StorePurchaseOrderTransaction::make();
            $storeTransaction->batched = true;
            $lines->each(function (array $line) use ($storeTransaction, $purchaseOrder) {
                $transaction = $storeTransaction->addOrgSupplierProduct(
                    $purchaseOrder,
                    $line['org_supplier_product'],
                    ['quantity_ordered' => $line['units']]
                );
                $this->ensureTransactionCost($transaction, $purchaseOrder, $line);
            });

            CalculatePurchaseOrderTotalAmounts::run($purchaseOrder);
            PurchaseOrderHydrateTransactions::run($purchaseOrder);

            $purchaseOrder = UpdatePurchaseOrderStateToSubmitted::make()->action($purchaseOrder->refresh());

            $recordedSubmittedAt = $purchaseOrder->submitted_at->toDateString();
            $purchaseOrder->update(['submitted_at' => $submittedAt]);
            MarkPurchaseOrderStage::auditOverride($purchaseOrder, 'submitted_at', $recordedSubmittedAt, $submittedAt->toDateString(), $reason);

            return $purchaseOrder->refresh();
        });
    }

    /**
     * @param  array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}  $line
     */
    private function ensureTransactionCost(PurchaseOrderTransaction $transaction, PurchaseOrder $purchaseOrder, array $line): void
    {
        $code = $line['org_supplier_product']->supplierProduct->code;

        if ((int) $transaction->currency_id !== (int) $purchaseOrder->currency_id) {
            $this->fail("$code is priced in another currency than the purchase order");
        }

        $this->ensureCost($code, (float) $transaction->unit_cost, $line['unit_cost']);
    }

    private function ensureCost(string $code, float $cost, float $expectedCost): void
    {
        if (abs($cost - $expectedCost) > self::COST_TOLERANCE) {
            $this->fail("$code costs $cost in aiku, not $expectedCost");
        }
    }

    private function ensureReferenceIsFree(OrgSupplier $orgSupplier, string $reference): void
    {
        $isTaken = PurchaseOrder::withTrashed()
            ->where('organisation_id', $orgSupplier->organisation_id)
            ->whereRaw('lower(reference) = ?', [mb_strtolower($reference)])
            ->exists();

        if ($isTaken) {
            $this->fail("Purchase order $reference already exists");
        }
    }

    /**
     * @param  list<string>  $lineOptions
     * @return Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>
     */
    private function resolveLines(OrgSupplier $orgSupplier, array $lineOptions): Collection
    {
        if ($lineOptions === []) {
            $this->fail('Add at least one --line=CODE:UNITS:UNIT_COST');
        }

        $lines = collect($lineOptions)->map(function (string $lineOption) use ($orgSupplier) {
            if (!preg_match('/^(.+):(\d+(?:\.\d{1,3})?):(\d+(?:\.\d{1,4})?)$/', $lineOption, $matches) || (float) $matches[2] <= 0 || (float) $matches[3] <= 0) {
                $this->fail("$lineOption is not CODE:UNITS:UNIT_COST");
            }

            $units              = (float) $matches[2];
            $unitCost           = (float) $matches[3];
            $orgSupplierProduct = $this->resolveOrgSupplierProduct($orgSupplier, $matches[1]);
            $supplierProduct    = $orgSupplierProduct->supplierProduct;

            if ($supplierProduct->currency_id !== $orgSupplier->supplier->currency_id) {
                $this->fail("$supplierProduct->code is priced in another currency than its supplier");
            }
            $this->ensureCost($supplierProduct->code, (float) $supplierProduct->cost, $unitCost);

            return [
                'org_supplier_product' => $orgSupplierProduct,
                'units'                => $units,
                'unit_cost'            => $unitCost,
            ];
        });

        if ($lines->pluck('org_supplier_product.id')->duplicates()->isNotEmpty()) {
            $this->fail('The same product is on more than one --line');
        }

        return $lines->values();
    }

    private function resolveOrgSupplierProduct(OrgSupplier $orgSupplier, string $code): OrgSupplierProduct
    {
        $orgSupplierProducts = $orgSupplier->orgSupplierProducts()
            ->whereHas('supplierProduct', fn ($query) => $query->whereRaw('lower(code) = ?', [mb_strtolower($code)]))
            ->with('supplierProduct')
            ->get();

        if ($orgSupplierProducts->count() !== 1) {
            $this->fail("{$orgSupplierProducts->count()} products of {$orgSupplier->supplier->code} have the code $code, expected one");
        }

        return $orgSupplierProducts->first();
    }

    private function resolveOrgSupplier(string $organisationSlug, string $supplierCode): OrgSupplier
    {
        $organisation = Organisation::where('slug', $organisationSlug)->first();
        if (!$organisation) {
            $this->fail("Organisation $organisationSlug not found");
        }

        $orgSuppliers = OrgSupplier::where('organisation_id', $organisation->id)
            ->whereHas('supplier', fn ($query) => $query->whereRaw('lower(code) = ?', [mb_strtolower($supplierCode)]))
            ->with('supplier')
            ->get();

        if ($orgSuppliers->count() !== 1) {
            $this->fail("{$orgSuppliers->count()} suppliers of $organisationSlug have the code $supplierCode, expected one");
        }

        return $orgSuppliers->first();
    }

    private function resolveSubmittedAt(?string $date): Carbon
    {
        if (!$date || !Carbon::hasFormat($date, 'Y-m-d')) {
            $this->fail('--submitted-at must be a date, YYYY-MM-DD');
        }

        $submittedAt = Carbon::createFromFormat('!Y-m-d', $date);
        if ($submittedAt->toDateString() !== $date || $submittedAt->isFuture()) {
            $this->fail('--submitted-at must be a real date, not in the future');
        }

        return $submittedAt;
    }

    private function resolveBuyer(?string $username): ?User
    {
        if (!$username) {
            return null;
        }

        return User::where('username', $username)->first() ?? $this->fail("User $username not found");
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['purchase_order' => $message]);
    }

    public function asCommand(Command $command): int
    {
        $reference = trim((string) $command->argument('reference'));
        $reason    = trim((string) $command->option('reason'));

        try {
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $reference)) {
                $this->fail('The reference can only have letters, numbers, dashes and underscores');
            }
            if ($reason === '') {
                $this->fail('--reason is required');
            }

            $submittedAt = $this->resolveSubmittedAt($command->option('submitted-at'));
            $buyer       = $this->resolveBuyer($command->option('buyer'));
            $orgSupplier = $this->resolveOrgSupplier($command->argument('organisation'), $command->argument('supplier'));
            $this->ensureReferenceIsFree($orgSupplier, $reference);
            $lines = $this->resolveLines($orgSupplier, $command->option('line'));

            $this->showPreview($command, $orgSupplier, $reference, $submittedAt, $lines);

            if (!$command->option('fix')) {
                $command->info('Dry run: nothing was written. Run again with --fix to create the purchase order.');

                return 0;
            }

            $purchaseOrder = $this->handle($orgSupplier, $reference, $submittedAt, $lines, $reason, $buyer);
        } catch (ValidationException $exception) {
            collect($exception->errors())->flatten()->each(fn (string $message) => $command->error($message));

            return 1;
        }

        $command->info("Created $purchaseOrder->reference (id $purchaseOrder->id, slug $purchaseOrder->slug), {$purchaseOrder->state->value}, submitted {$purchaseOrder->submitted_at->toDateString()}, total $purchaseOrder->cost_total");

        return 0;
    }

    /**
     * @param  Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>  $lines
     */
    private function showPreview(Command $command, OrgSupplier $orgSupplier, string $reference, Carbon $submittedAt, Collection $lines): void
    {
        $command->line("$reference: {$orgSupplier->organisation->slug} buys from {$orgSupplier->supplier->code} ({$orgSupplier->supplier->name}), submitted {$submittedAt->toDateString()}");

        $command->table(
            ['Code', 'Units', 'Unit cost', 'Cost'],
            $lines->map(fn (array $line) => [
                $line['org_supplier_product']->supplierProduct->code,
                $line['units'],
                $line['unit_cost'],
                round($line['units'] * $line['unit_cost'], 2),
            ])->all()
        );
        $command->line('Total: '.$lines->sum(fn (array $line) => round($line['units'] * $line['unit_cost'], 2))." {$orgSupplier->supplier->currency->code}");
    }
}
