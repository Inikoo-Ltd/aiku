<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Goods\StockHasSupplierProduct;

use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Lists the master SKOs with more than one supplier that can still be ordered from and no single preferred one in the
 * group, with a best guess for each: the supplier the organisations already prefer (most organisations, then most
 * recent order), else the one ordered from most recently, else the first linked. It writes nothing: procurement
 * reviews the list and sets each preferred supplier itself.
 */
class ListPreferredSupplierGuesses
{
    use AsAction;

    public string $commandSignature = 'goods:preferred_supplier_guesses {path? : CSV file to write, default storage/app/preferred-supplier-guesses.csv}';

    /**
     * @return Collection<int, array{sko: string, suppliers: string, guess: string, reason: string, keep_their_own: string}>
     */
    public function handle(): Collection
    {
        $links = DB::table('stock_has_supplier_products as link')
            ->join('stocks', 'stocks.id', 'link.stock_id')
            ->join('supplier_products as sp', 'sp.id', 'link.supplier_product_id')
            ->join('suppliers', 'suppliers.id', 'sp.supplier_id')
            ->whereIn('stocks.state', ['active', 'in_process'])
            ->whereIn('sp.state', [SupplierProductStateEnum::ACTIVE->value, SupplierProductStateEnum::IN_PROCESS->value])
            ->where('sp.is_available', true)
            ->whereNull('sp.deleted_at')
            ->where('suppliers.status', true)
            ->orderBy('link.id')
            ->get(['link.stock_id', 'link.supplier_product_id', 'link.priority', 'stocks.code as stock_code', 'suppliers.code as supplier_code'])
            ->groupBy('stock_id')
            ->filter(fn (Collection $stockLinks) => $stockLinks->count() > 1 && $stockLinks->where('priority', '>', 0)->count() !== 1);

        $stockIds = $links->keys()->all();

        $lastOrdered = DB::table('purchase_order_transactions')
            ->whereIn('stock_id', $stockIds)
            ->where('state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED->value)
            ->groupBy('stock_id', 'supplier_product_id')
            ->selectRaw('stock_id, supplier_product_id, max(created_at) as last_ordered_at')
            ->get()
            ->groupBy('stock_id');

        $orgLinks = DB::table('org_stock_has_org_supplier_products as link')
            ->join('org_stocks', 'org_stocks.id', 'link.org_stock_id')
            ->join('org_supplier_products as osp', 'osp.id', 'link.org_supplier_product_id')
            ->join('organisations', 'organisations.id', 'org_stocks.organisation_id')
            ->whereIn('org_stocks.stock_id', $stockIds)
            ->where('link.status', true)
            ->get(['org_stocks.id as org_stock_id', 'org_stocks.stock_id', 'organisations.code as organisation_code', 'link.local_priority', 'osp.supplier_product_id'])
            ->groupBy('org_stock_id');

        $orgPreferred = $orgLinks
            ->map(function (Collection $orgLinks) {
                $top = $orgLinks->max('local_priority');
                $preferred = $orgLinks->where('local_priority', $top);

                return $top > 0 && $preferred->count() === 1 ? $preferred->first() : null;
            })
            ->filter()
            ->groupBy('stock_id');

        return $links->map(function (Collection $stockLinks, int $stockId) use ($lastOrdered, $orgPreferred, $orgLinks) {
            $candidates  = $stockLinks->pluck('supplier_product_id');
            $orderedAt   = ($lastOrdered->get($stockId) ?? collect())->whereIn('supplier_product_id', $candidates)->pluck('last_ordered_at', 'supplier_product_id');
            $preferences = ($orgPreferred->get($stockId) ?? collect())->whereIn('supplier_product_id', $candidates);
            $votes       = $preferences->countBy('supplier_product_id');

            [$guess, $reason] = match (true) {
                $votes->count() === 1 => [$votes->keys()->first(), 'every organisation that chose prefers it'],
                $votes->isNotEmpty()  => [
                    $votes->keys()->sortByDesc(fn ($id) => [$votes[$id], $orderedAt[$id] ?? ''])->first(),
                    'most organisations prefer it',
                ],
                $orderedAt->isNotEmpty() => [$orderedAt->sortDesc()->keys()->first(), 'ordered from most recently'],
                default                  => [$candidates->first(), 'linked first, never ordered'],
            };

            $codes = $stockLinks->pluck('supplier_code', 'supplier_product_id');

            return [
                'sko'            => $stockLinks->first()->stock_code,
                'suppliers'      => $stockLinks->pluck('supplier_code')->implode(', '),
                'guess'          => $codes[$guess],
                'reason'         => $reason,
                'keep_their_own' => $preferences->where('supplier_product_id', '!=', $guess)
                    ->filter(fn ($preference) => $orgLinks->get($preference->org_stock_id)->contains('supplier_product_id', $guess))
                    ->map(fn ($preference) => $preference->organisation_code.': '.$codes[$preference->supplier_product_id])
                    ->sort()->implode(', '),
            ];
        })->sortBy('sko')->values();
    }

    public function asCommand(Command $command): int
    {
        $path = $command->argument('path') ?: storage_path('app/preferred-supplier-guesses.csv');
        $rows = $this->handle();

        $file = fopen($path, 'w');
        fputcsv($file, ['SKO', 'Suppliers', 'Preferred guess', 'Why', 'Organisations preferring another today']);
        $rows->each(fn (array $row) => fputcsv($file, array_values($row)));
        fclose($file);

        $command->info($rows->count()." master SKOs without a single preferred supplier, written to $path");

        return 0;
    }
}
