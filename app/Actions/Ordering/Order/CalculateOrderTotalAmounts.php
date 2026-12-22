<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 05 Jul 2024 00:03:50 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Actions\OrgAction;
use App\Actions\Traits\WithLineTaxCategories;
use App\Enums\Ordering\Order\OrderChargesEngineEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Events\RetinaBasketChangedEvent;
use App\Models\Ordering\Order;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Arr;

class CalculateOrderTotalAmounts extends OrgAction implements ShouldBeUnique
{
    use WithLineTaxCategories;

    public string $jobQueue = 'urgent';
    public int $jobUniqueFor = 120;

    public function getJobUniqueId(Order $order, $calculateShipping = true, $calculateDiscounts = true, bool $collectionChanged = false, $forceRecalculate = false, bool $onlyIfInBasket = false): string
    {
        return $order->id.'_'.
            ($calculateShipping ? '1' : '0').
            ($calculateDiscounts ? '1' : '0').
            ($collectionChanged ? '1' : '0').
            ($forceRecalculate ? '1' : '0').
            ($onlyIfInBasket ? '1' : '0');
    }

    /**
     * Returns true when this pass ran CalculateOrderShipping, and with it the hanging charge, for
     * a basket or submitted order. The discount pass recalculates the totals with shipping on, so
     * when it reports it has already done both on the same lines the outer pass does not repeat
     * them: a second run found the same zone, amount and charge, but rewrote both lines and
     * recalculated the totals twice more. The discount pass does not report it for shops with
     * scoped shipping offers: a family or department scope reads categories_data, which a stored
     * shipping or charge line refreshes between the two runs, so those shops keep both runs.
     */
    public function handle(Order $order, $calculateShipping = true, $calculateDiscounts = true, bool $collectionChanged = false, $forceRecalculate = false, bool $onlyIfInBasket = false): bool
    {
        /**
         * Bulk callers list the baskets of a shop and then queue one job each, with a delay of up
         * to two hours to spread the load. An order the customer submits inside that window would
         * otherwise be recalculated after the fact - and with forceRecalculate it also reruns the
         * discounts. They pass true so the order is rechecked at execution time; every other caller
         * keeps the previous behaviour, including the legitimate ones that act on submitted orders.
         */
        if ($onlyIfInBasket && $order->refresh()->state !== OrderStateEnum::CREATING) {
            return false;
        }

        $recalculatedShippingAndCharges = false;

        $this->applyLineTaxCategories($order);

        $sumsByModelType = $order->transactions()->toBase()
            ->selectRaw('model_type, sum(net_amount) as net_amount, sum(gross_amount) as gross_amount, sum(estimated_weight) as estimated_weight, count(*) filter (where quantity_ordered > 0 or quantity_bonus > 0) as number_transactions')
            ->whereIn('model_type', ['Product', 'Charge', 'Packaging', 'Leaflet', 'Service', 'ShippingZone'])
            ->groupBy('model_type')
            ->get()
            ->keyBy('model_type');

        $itemsNet               = $sumsByModelType->get('Product')?->net_amount ?: 0;
        $itemsGross             = $sumsByModelType->get('Product')?->gross_amount ?: 0;
        $numberItemTransactions = (int)($sumsByModelType->get('Product')?->number_transactions ?? 0);
        $chargesAmount          = $sumsByModelType->get('Charge')?->net_amount ?: 0;
        $packagingAmount        = $sumsByModelType->get('Packaging')?->net_amount ?: 0;
        $leafletAmount          = $sumsByModelType->get('Leaflet')?->net_amount ?: 0;
        $servicesAmount         = $sumsByModelType->get('Service')?->net_amount ?: 0;
        $estimatedWeight        = $sumsByModelType->get('Product')?->estimated_weight ?: 0;

        if ($order->collection_address_id) {
            $shippingAmount = 0;
        } else {
            $shippingAmount = $sumsByModelType->get('ShippingZone')?->net_amount ?: 0;
        }

        $taxBreakdown = $this->getOrderTaxBreakdown($order);

        $netAmount   = round(array_sum(array_column($taxBreakdown, 'net_amount')), 2);
        $taxAmount   = $order->getMarketplaceTaxAmount($netAmount, (float)$itemsNet - (float)$order->amount_off) ?? round(array_sum(array_column($taxBreakdown, 'tax_amount')), 2);
        $totalAmount = $netAmount + $taxAmount;
        $grpNet      = $netAmount * $order->grp_exchange;
        $orgNet      = $netAmount * $order->org_exchange;

        data_set($modelData, 'net_amount', $netAmount);
        data_set($modelData, 'total_amount', $totalAmount);
        data_set($modelData, 'tax_amount', $taxAmount);
        data_set($modelData, 'goods_amount', $itemsNet);
        data_set($modelData, 'grp_net_amount', $grpNet);
        data_set($modelData, 'org_net_amount', $orgNet);
        data_set($modelData, 'gross_amount', $itemsGross);
        data_set($modelData, 'shipping_amount', $shippingAmount);
        data_set($modelData, 'charges_amount', $chargesAmount);
        data_set($modelData, 'packaging_amount', $packagingAmount);
        data_set($modelData, 'leaflet_amount', $leafletAmount);
        data_set($modelData, 'services_amount', $servicesAmount);
        data_set($modelData, 'estimated_weight', $estimatedWeight);
        data_set($modelData, 'number_item_transactions', $numberItemTransactions);


        $previousTotalAmount = $order->total_amount;
        $order->update($modelData);
        $order->stats->update(
            [
                'number_item_transactions' => $numberItemTransactions
            ]
        );


        $changes = $order->getChanges();


        if ($order->state == OrderStateEnum::CREATING && Arr::has($changes, 'total_amount')) {
            if ($order->customer_client_id) {
                $order->customerClient()->update([
                    'amount_in_basket' => $order->total_amount,
                ]);
            } else {
                $order->customer()->update([
                    'amount_in_basket' => $order->total_amount,
                ]);
            }
        }

        if ($order->state == OrderStateEnum::CREATING && $previousTotalAmount != $order->total_amount) {
            broadcast(new RetinaBasketChangedEvent($order->customer_id, $order->id));
        }

        if (in_array($order->state, [
            OrderStateEnum::CREATING,
            OrderStateEnum::SUBMITTED,

        ])) {
            $calculateCharges = false;
            if ((Arr::hasAny($changes, ['goods_amount', 'number_item_transactions']) && $calculateDiscounts) || $forceRecalculate) { //todo remove true when all orders are updated with number_item_transactions
                $calculateOrderDiscounts = CalculateOrderDiscounts::make();
                $calculateOrderDiscounts->handle($order);
                $recalculatedShippingAndCharges = $calculateOrderDiscounts->recalculatedShippingAndCharges;
                $calculateCharges = true;
            }

            if (!$recalculatedShippingAndCharges) {
                if ($calculateShipping && Arr::hasAny($changes, ['goods_amount', 'estimated_weight']) || $collectionChanged || $forceRecalculate) {
                    CalculateOrderShipping::run($order);
                    $recalculatedShippingAndCharges = true;
                    $calculateCharges = true;
                }

                if ($calculateCharges && $order->charges_engine != OrderChargesEngineEnum::MANUAL) {
                    CalculateOrderHangingCharges::run($order);
                }
            }

            if ($collectionChanged) {
                CalculateCollectionCharges::run($order);
            }
        }


        if (in_array($order->state, [
            OrderStateEnum::IN_WAREHOUSE,
            OrderStateEnum::HANDLING,
            OrderStateEnum::HANDLING_BLOCKED,
            OrderStateEnum::PICKED,
            OrderStateEnum::PACKING,
            OrderStateEnum::PACKED,
        ])) {
            if ($collectionChanged || $forceRecalculate) {
                CalculateOrderShipping::run($order);
            }


            if ($collectionChanged) {
                CalculateCollectionCharges::run($order);
            }
        }

        if (in_array($order->state, [
            OrderStateEnum::SUBMITTED,
            OrderStateEnum::IN_WAREHOUSE,
            OrderStateEnum::HANDLING,
            OrderStateEnum::HANDLING_BLOCKED,
            OrderStateEnum::PICKED,
            OrderStateEnum::PACKING,
            OrderStateEnum::PACKED,
        ])) {
            UpdateOrderPaymentsStatus::run($order);
        }

        return $recalculatedShippingAndCharges;
    }

    public string $commandSignature = 'order:totals {order} {--ignoreCalculateDiscounts}';

    public function asCommand(Command $command): int
    {
        $exitCode = 0;
        $order    = Order::where('slug', $command->argument('order'))->firstOrFail();

        $ignoreCalculateDiscounts = !(bool)$command->option('ignoreCalculateDiscounts');

        if ($order) {
            $this->handle($order, calculateDiscounts: $ignoreCalculateDiscounts);
            $command->line("Order $order->reference totals calculated. 🧮");
        } else {
            $command->error("Model not found");
            $exitCode = 1;
        }

        return $exitCode;
    }


}
