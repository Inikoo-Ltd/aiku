<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-01 16:30
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Maintenance\GoodsIn;

use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Models\GoodsIn\StockDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Links the items of a placed stock delivery fetched from Aurora to their purchase order lines, so the delivery page
 * names the order of each item. An item and its line share the same Aurora transaction as source_id. Every item must
 * match one line of an order of the delivery, with the same SKO, supplier product and units, or nothing is linked.
 */
class RepairStockDeliveryItemPurchaseOrderLines
{
    use AsAction;

    public const string LINKED_AT_KEY = 'purchase_order_line_repaired_at';

    public string $commandSignature = 'repair:stock_delivery_item_purchase_order_lines
        {stockDelivery : Slug of the stock delivery}
        {--fix : Link the items, otherwise dry run}';

    public string $commandDescription = 'Link the items of a placed Aurora stock delivery to their purchase order lines';

    public function handle(StockDelivery $stockDelivery): int
    {
        return DB::transaction(function () use ($stockDelivery) {
            $stockDelivery = StockDelivery::whereKey($stockDelivery->id)->lockForUpdate()->firstOrFail();
            DB::table('stock_delivery_items')->where('stock_delivery_id', $stockDelivery->id)->orderBy('id')->lockForUpdate()->pluck('id');

            $matches = $this->matches($stockDelivery);
            $this->ensureLinkable($stockDelivery, $matches);

            $linkedAt = now()->toIso8601String();
            $matches->each(fn (object $match) => DB::table('stock_delivery_items')
                ->where('id', $match->stock_delivery_item_id)
                ->update([
                    'data' => DB::raw("coalesce(data, '{}'::jsonb) || jsonb_build_object('purchase_order_transaction_id', ".(int) $match->purchase_order_transaction_id.", '".self::LINKED_AT_KEY."', '$linkedAt')"),
                ]));

            return $matches->count();
        });
    }

    /**
     * @return Collection<int, object{stock_delivery_item_id: int, code: string, unit_quantity: string, purchase_order_transaction_id: ?int, purchase_order_reference: ?string}>
     */
    private function matches(StockDelivery $stockDelivery): Collection
    {
        $lines = DB::table('purchase_order_transactions')
            ->join('purchase_orders', 'purchase_orders.id', 'purchase_order_transactions.purchase_order_id')
            ->join('purchase_order_stock_delivery', 'purchase_order_stock_delivery.purchase_order_id', 'purchase_orders.id')
            ->where('purchase_order_stock_delivery.stock_delivery_id', $stockDelivery->id)
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('purchase_order_transactions.deleted_at')
            ->select([
                'purchase_order_transactions.id',
                'purchase_order_transactions.source_id',
                'purchase_order_transactions.org_stock_id',
                'purchase_order_transactions.supplier_product_id',
                'purchase_order_transactions.quantity_ordered',
                'purchase_orders.reference',
            ]);

        return DB::table('stock_delivery_items')
            ->join('org_stocks', 'org_stocks.id', 'stock_delivery_items.org_stock_id')
            ->leftJoinSub($lines, 'lines', fn ($join) => $join
                ->on('lines.source_id', 'stock_delivery_items.source_id')
                ->on('lines.org_stock_id', 'stock_delivery_items.org_stock_id')
                ->on('lines.supplier_product_id', 'stock_delivery_items.supplier_product_id')
                ->on('lines.quantity_ordered', 'stock_delivery_items.unit_quantity'))
            ->where('stock_delivery_items.stock_delivery_id', $stockDelivery->id)
            ->whereNull('stock_delivery_items.deleted_at')
            ->whereRaw("stock_delivery_items.data->>'purchase_order_transaction_id' is null")
            ->orderBy('org_stocks.code')
            ->orderBy('stock_delivery_items.id')
            ->get([
                'stock_delivery_items.id as stock_delivery_item_id',
                'org_stocks.code',
                'stock_delivery_items.unit_quantity',
                'lines.id as purchase_order_transaction_id',
                'lines.reference as purchase_order_reference',
            ]);
    }

    private function ensureLinkable(StockDelivery $stockDelivery, Collection $matches): void
    {
        if ($stockDelivery->state !== StockDeliveryStateEnum::PLACED) {
            $this->fail("$stockDelivery->reference is {$stockDelivery->state->value}, only a placed delivery can be linked");
        }

        if ($matches->isEmpty()) {
            $this->fail("Every item of $stockDelivery->reference already has its purchase order line");
        }

        $unmatched = $matches->whereNull('purchase_order_transaction_id');
        if ($unmatched->isNotEmpty()) {
            $this->fail("No purchase order line matches: {$unmatched->pluck('code')->implode(', ')}");
        }

        $lineIds = $matches->pluck('purchase_order_transaction_id');
        if ($lineIds->duplicates()->isNotEmpty() || $matches->pluck('stock_delivery_item_id')->duplicates()->isNotEmpty()) {
            $this->fail('An item matches several purchase order lines, or several items match the same line');
        }

        if (DB::table('stock_delivery_items')->whereNull('deleted_at')->whereIn(DB::raw("(data->>'purchase_order_transaction_id')::bigint"), $lineIds)->exists()) {
            $this->fail('A purchase order line is already linked to another delivery item');
        }

        if (DB::table('agent_warehouse_stocks')->whereIn('purchase_order_transaction_id', $lineIds)->exists()) {
            $this->fail('A purchase order line has stock at the agent warehouse, linking would change what the agent holds');
        }

        if (DB::table('agent_invoices')->where('stock_delivery_id', $stockDelivery->id)->exists()) {
            $this->fail("$stockDelivery->reference has an agent invoice, linking could change its agent fee");
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['stock_delivery' => $message]);
    }

    public function asCommand(Command $command): int
    {
        $stockDelivery = StockDelivery::where('slug', $command->argument('stockDelivery'))->first();
        if (!$stockDelivery) {
            $command->error('Stock delivery not found');

            return 1;
        }

        try {
            $matches = $this->matches($stockDelivery);
            $command->table(
                ['Code', 'Units', 'Purchase order'],
                $matches->map(fn (object $match) => [$match->code, (float) $match->unit_quantity, $match->purchase_order_reference ?? 'no match'])->all()
            );
            $this->ensureLinkable($stockDelivery, $matches);

            if (!$command->option('fix')) {
                $command->info("Dry run: {$matches->count()} items of $stockDelivery->reference would be linked. Run again with --fix to link them.");

                return 0;
            }

            $linked = $this->handle($stockDelivery);
        } catch (ValidationException $exception) {
            collect($exception->errors())->flatten()->each(fn (string $message) => $command->error($message));

            return 1;
        }

        $command->info("Linked $linked items of $stockDelivery->reference");

        return 0;
    }
}
