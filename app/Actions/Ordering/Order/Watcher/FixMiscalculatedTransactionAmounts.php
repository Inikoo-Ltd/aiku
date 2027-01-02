<?php

/*
 * author Louis Perez
 * created on 08-06-2026-10h-29m
 * GitHub: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\Ordering\Order\Watcher;

use App\Actions\Ordering\Order\CalculateOrderDiscounts;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateCategoriesData;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Sentry;
use Sentry\State\Scope;

class FixMiscalculatedTransactionAmounts
{
    use AsAction;

    /**
     * @throws \Throwable
     */
    public function handle(Order $order, bool $repairAmount = false): Order
    {
        $transactions                       = $order->itemTransactions()
            ->select('transactions.*')
            ->addSelect(['current_price_version_id' => Product::withTrashed()->select('current_historic_asset_id')->whereColumn('products.id', 'transactions.model_id')])
            ->with('historicAsset')
            ->get();
        $miscalculatedTransactionsDebugData = [];

        $orderRepaired      = false;
        $linesNeedRepricing = false;
        /** @var Transaction $transaction */
        foreach ($transactions as $transaction) {
            $qtyOrdered          = $transaction->quantity_ordered;
            $unitPriceExpected   = $transaction->agreed_unit_price ?? $transaction->historicAsset->price;
            $grossAmountExpected = round($qtyOrdered * $unitPriceExpected, 2);
            $netAmountExpected   = $transaction->agreed_unit_price !== null
                ? $grossAmountExpected
                : $grossAmountExpected - discountAmountOffGross($grossAmountExpected, $transaction->current_discount_factor);

            $diffGross = abs($grossAmountExpected - $transaction->gross_amount);
            $diffNet   = abs($netAmountExpected - $transaction->net_amount);

            $onOldPriceVersion = $transaction->submitted_net_amount === null
                && $transaction->current_price_version_id !== null
                && $transaction->current_price_version_id !== $transaction->historic_asset_id;

            if ($transaction->agreed_unit_price === null && ($onOldPriceVersion || $diffGross > 0.016)) {
                $linesNeedRepricing = true;
            }

            /**
             * A line already sold has one right answer, the price it was sold at, so it is held
             * to the cent rather than to the tolerance below. The tolerance exists for baskets,
             * where a mismatch means a calculation went wrong; here it was wide enough to hide
             * every penny drift this watcher was meant to catch.
             */
            $soldPriceMoved = $transaction->submitted_net_amount !== null
                && (float)$transaction->submitted_discount_factor === (float)$transaction->current_discount_factor
                && (float)$transaction->quantity_ordered === (float)$transaction->submitted_quantity_ordered
                && (float)$transaction->quantity_picked === (float)$transaction->quantity_ordered
                && round((float)$transaction->net_amount - (float)$transaction->submitted_net_amount, 2) != 0;

            if ($soldPriceMoved || ($diffGross > 0.016) || ($diffNet > 0.016)) {
                data_set($miscalculatedTransactionsDebugData, $transaction->id, [
                    'transaction_id'          => $transaction->id,
                    'item_code'               => $transaction->historicAsset->code,
                    'historic_asset_id'       => $transaction->historicAsset->id,
                    'gross_amount'            => $transaction->gross_amount,
                    'net_amount'              => $transaction->net_amount,
                    'gross_amount_expected'   => $grossAmountExpected,
                    'net_amount_expected'     => $netAmountExpected,
                    'quantity_ordered'        => $qtyOrdered,
                    'historic_price'          => $transaction->historicAsset->price,
                    'agreed_unit_price'       => $transaction->agreed_unit_price,
                    'offer_data'              => $transaction->offers_data,
                    'current_discount_factor' => $transaction->current_discount_factor,
                    'diff_gross'              => $diffGross,
                    'diff_net'                => $diffNet,
                    'submitted_net_amount'    => $transaction->submitted_net_amount,
                    'sold_price_moved'        => $soldPriceMoved,
                ]);

                if ($repairAmount) {
                    $orderRepaired = true;
                }
            }
        }

        if (!empty($miscalculatedTransactionsDebugData)) {
            Sentry::withScope(function (Scope $scope) use ($miscalculatedTransactionsDebugData, $order) {
                $scope->setContext('miscalculated_items', $miscalculatedTransactionsDebugData);
                Sentry::captureMessage("Order $order->id: Pricing mismatch detected V5");
            });
        }

        $basketRepriced = $repairAmount && $linesNeedRepricing && $this->repriceBasketLines($order);

        if ($orderRepaired && !$basketRepriced) {
            CalculateOrderDiscounts::run($order);
            $order->refresh();
        }

        return $order;
    }

    /**
     * Baskets only, INI-821. Called only when a line read for the check is wrong, so viewing a basket
     * that is right takes no lock and runs no extra query.
     *
     * The discounts are worked out from the stored gross of the lines and of the order, so a wrong
     * line and then the order totals have to be put right before them. Each line amount is computed
     * from the line as it is when it is written, so a quantity changed meanwhile by another request
     * is never overwritten.
     *
     * A line still on an old price version is first moved to the product's current one: a basket from
     * the old system held pack prices on a version priced per piece. Lines of an order sent back to the
     * basket keep the version they were sold at, and agreed prices and marketplace orders are left alone.
     */
    private function repriceBasketLines(Order $order): bool
    {
        $pricedByMarketplace = $order->shop->type === ShopTypeEnum::EXTERNAL || $order->isFromOrderchamp() || $order->isFromAnkorstore() || $order->isFromZentrada();

        if ($order->state !== OrderStateEnum::CREATING || $pricedByMarketplace) {
            return false;
        }

        return DB::transaction(function () use ($order) {
            $state = DB::table('orders')->where('id', $order->id)->lockForUpdate()->value('state');
            if ($state !== OrderStateEnum::CREATING->value) {
                return false;
            }

            $movedLines = DB::update(
                "UPDATE transactions SET historic_asset_id = products.current_historic_asset_id, updated_at = ?
                FROM products
                WHERE transactions.order_id = ? AND transactions.model_type = 'Product' AND transactions.deleted_at IS NULL
                AND transactions.agreed_unit_price IS NULL AND transactions.submitted_net_amount IS NULL
                AND products.id = transactions.model_id AND products.current_historic_asset_id IS NOT NULL
                AND transactions.historic_asset_id IS DISTINCT FROM products.current_historic_asset_id",
                [now(), $order->id]
            );

            $gross         = 'round(transactions.quantity_ordered * historic_assets.price, 2)';
            $repricedLines = DB::update(
                "UPDATE transactions SET gross_amount = $gross, net_amount = $gross,
                org_net_amount = $gross * transactions.org_exchange, grp_net_amount = $gross * transactions.grp_exchange,
                current_discount_factor = 1, offers_data = '[]', updated_at = ?
                FROM historic_assets
                WHERE transactions.order_id = ? AND transactions.model_type = 'Product' AND transactions.deleted_at IS NULL
                AND transactions.agreed_unit_price IS NULL
                AND historic_assets.id = transactions.historic_asset_id AND historic_assets.price IS NOT NULL
                AND abs(transactions.gross_amount - $gross) > 0.016",
                [now(), $order->id]
            );

            if ($movedLines + $repricedLines === 0) {
                return false;
            }

            OrderHydrateCategoriesData::run($order);
            CalculateOrderTotalAmounts::make()->handle($order->refresh(), forceRecalculate: true);
            $order->refresh();

            return true;
        });
    }
}
