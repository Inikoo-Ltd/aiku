<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-01 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrder\Traits;

use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait WithPurchaseOrderLineOptions
{
    private const float COST_TOLERANCE = 0.00001;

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

    /**
     * @param  list<string>  $lineOptions
     * @param  bool  $acceptsOtherCosts  Accept a unit cost that is not the supplier product's cost, 0 for free goods
     * @param  bool  $checksAvailability  Refuse products the supplier does not offer now
     * @return Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>
     */
    private function resolveLines(OrgSupplier $orgSupplier, array $lineOptions, bool $acceptsOtherCosts = false, bool $checksAvailability = true): Collection
    {
        $storeTransaction                     = StorePurchaseOrderTransaction::make();
        $storeTransaction->checksAvailability = $checksAvailability;

        if ($lineOptions === []) {
            $this->fail('Add at least one --line=CODE:UNITS:UNIT_COST');
        }

        $lines = collect($lineOptions)->map(function (string $lineOption) use ($orgSupplier, $acceptsOtherCosts, $storeTransaction) {
            if (!preg_match('/^(.+):(\d+(?:\.\d{1,3})?):(\d+(?:\.\d{1,4})?)$/', $lineOption, $matches) || (float) $matches[2] <= 0) {
                $this->fail("$lineOption is not CODE:UNITS:UNIT_COST");
            }
            if (!$acceptsOtherCosts && (float) $matches[3] <= 0) {
                $this->fail("$lineOption needs a unit cost above 0");
            }

            $units              = (float) $matches[2];
            $unitCost           = (float) $matches[3];
            $orgSupplierProduct = $this->resolveOrgSupplierProduct($orgSupplier, $matches[1]);
            $supplierProduct    = $orgSupplierProduct->supplierProduct;
            $storeTransaction->ensureCanBeOrdered($orgSupplier->organisation, $orgSupplierProduct);

            if ($supplierProduct->currency_id !== $orgSupplier->supplier->currency_id) {
                $this->fail("$supplierProduct->code is priced in another currency than its supplier");
            }
            if (!$acceptsOtherCosts) {
                $this->ensureCost($supplierProduct->code, (float) $supplierProduct->cost, $unitCost);
            }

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

    /**
     * @param  Collection<int, array{org_supplier_product: OrgSupplierProduct, units: float, unit_cost: float}>  $lines
     */
    private function showLines(Command $command, OrgSupplier $orgSupplier, Collection $lines): void
    {
        $command->table(
            ['Code', 'Units', 'Unit cost', 'Cost', 'Unit cost in aiku now'],
            $lines->map(fn (array $line) => [
                $line['org_supplier_product']->supplierProduct->code,
                $line['units'],
                $line['unit_cost'],
                round($line['units'] * $line['unit_cost'], 2),
                (float) $line['org_supplier_product']->supplierProduct->cost,
            ])->all()
        );
        $command->line('Total: '.$lines->sum(fn (array $line) => round($line['units'] * $line['unit_cost'], 2))." {$orgSupplier->supplier->currency->code}");
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['purchase_order' => $message]);
    }
}
