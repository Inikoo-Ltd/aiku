<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\Accounting\InvoiceTransaction;

use App\Actions\Dispatching\CrossDispatch\GetCrossDispatchExchange;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Accounting\InvoiceTransactionHasOrgStock;
use App\Models\Inventory\OrgStock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

class SyncInvoiceTransactionOrgStockBridges extends SyncInvoiceTransactionBridges implements ShouldBeUnique
{
    use AsAction;

    public string $jobQueue = 'sales_slave';

    public function getJobUniqueId(int $invoiceTransactionId): string
    {
        return (string) $invoiceTransactionId;
    }

    /** @var Collection<int, OrgStock> the dispatching company's SKOs of the line, by stock id; empty for a line shipped from home */
    private Collection $dispatchedOrgStocks;

    /**
     * INI-484. A line shipped from another company's warehouse is a sale of that company's SKO, the one that moved, with
     * its organisation amount in that company's currency. Whatever an earlier run wrote to the other side goes, so the
     * sale is never on both SKOs, also when the note was cancelled since.
     */
    public function handle(int $invoiceTransactionId): void
    {
        $lines = $this->linesOfOtherCompanies($invoiceTransactionId);

        $this->dispatchedOrgStocks = OrgStock::withTrashed()
            ->whereIn('id', $lines->where('state', '!=', DeliveryNoteStateEnum::CANCELLED->value)->pluck('org_stock_id'))
            ->whereNotNull('stock_id')
            ->get()
            ->keyBy('stock_id');

        $this->syncBridges($invoiceTransactionId);

        if ($lines->isNotEmpty()) {
            InvoiceTransactionHasOrgStock::where('invoice_transaction_id', $invoiceTransactionId)
                ->whereIn('org_stock_id', DB::table('org_stocks')
                    ->whereIn('stock_id', $this->dispatchedOrgStocks->keys())
                    ->orWhereIn('id', $lines->pluck('org_stock_id'))
                    ->select('id'))
                ->whereNotIn('org_stock_id', $this->dispatchedOrgStocks->pluck('id'))
                ->delete();
        }
    }

    /** @return Collection<int, object{org_stock_id: int, state: string}> */
    private function linesOfOtherCompanies(int $invoiceTransactionId): Collection
    {
        return DB::table('invoice_transactions')
            ->join('delivery_note_items', 'delivery_note_items.transaction_id', 'invoice_transactions.transaction_id')
            ->join('delivery_notes', 'delivery_notes.id', 'delivery_note_items.delivery_note_id')
            ->where('invoice_transactions.id', $invoiceTransactionId)
            ->whereColumn('delivery_notes.organisation_id', '!=', 'invoice_transactions.organisation_id')
            ->where('delivery_notes.type', DeliveryNoteTypeEnum::ORDER->value)
            ->get(['delivery_note_items.org_stock_id', 'delivery_notes.state']);
    }

    protected function resolveBridgeTarget(OrgStock $orgStock): ?object
    {
        return $this->dispatchedOrgStocks->get($orgStock->stock_id, $orgStock);
    }

    private function orgNetAmount(InvoiceTransaction $invoiceTransaction, OrgStock $orgStock): float
    {
        $orgNetAmount = (float) $invoiceTransaction->org_net_amount;
        if ($orgStock->organisation_id === $invoiceTransaction->organisation_id) {
            return $orgNetAmount;
        }

        return $orgNetAmount * GetCrossDispatchExchange::run($invoiceTransaction->organisation->currency, $orgStock->organisation->currency, $invoiceTransaction->date);
    }

    protected function upsertBridge(InvoiceTransaction $invoiceTransaction, OrgStock $orgStock, object $bridgeTarget, float $factor): void
    {
        if (!$bridgeTarget instanceof OrgStock) {
            return;
        }

        InvoiceTransactionHasOrgStock::updateOrCreate(
            [
                'invoice_transaction_id' => $invoiceTransaction->id,
                'org_stock_id'           => $bridgeTarget->id,
            ],
            [
                'org_stock_family_id' => $bridgeTarget->org_stock_family_id,
                'net_amount'          => $invoiceTransaction->net_amount * $factor,
                'org_net_amount'      => $this->orgNetAmount($invoiceTransaction, $bridgeTarget) * $factor,
                'grp_net_amount'      => $invoiceTransaction->grp_net_amount * $factor,
            ]
        );
    }
}
