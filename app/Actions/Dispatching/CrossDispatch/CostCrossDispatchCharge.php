<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 28 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Actions\Procurement\OrgPartner\GetPartnerLandedCost;
use App\Actions\Traits\AsUniqueUntilProcessingAction;
use App\Enums\Dispatching\CrossDispatch\CrossDispatchChargeStateEnum;
use App\Enums\Dispatching\Picking\PickingTypeEnum;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\DeliveryNoteItem;
use App\Models\Dispatching\Shipment;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nightwatch\Facades\Nightwatch;

class CostCrossDispatchCharge implements ShouldBeUniqueUntilProcessing
{
    use AsUniqueUntilProcessingAction;

    public string $commandSignature = 'cross-dispatch:cost-charges';

    public string $commandDescription = 'Cost the open charges between companies whose goods could not be costed yet';

    public string $jobQueue = 'default';

    public int $jobUniqueFor = 600;

    public const int MOVEMENT_WAIT_HOURS = 24;

    public function getJobUniqueId(CrossDispatchCharge $charge): string
    {
        return (string) $charge->id;
    }

    /**
     * INI-484. Prices an open charge in the dispatching company's currency, from the terms written at dispatch.
     * Goods: each line at what its picks took off the shelf (the pick movements' value, FIFO), or at the
     * dispatching company's landed cost when a pick's movement has no value; a line with neither leaves the goods
     * uncosted. A pick whose movement is still queued is waited for: the costing comes back later, and after
     * MOVEMENT_WAIT_HOURS the line takes the landed cost. Parcels from the note's packing list (its shipments when it
     * has none), the fee per parcel of the terms, and the shipping typed on every shipment. HELP-5316: warehouses do
     * not type it, so without it the shipping is the cheapest rate of the dispatching company's cards for the packed
     * weight, priced as the shipping limit prices it, or none with source missing when no card has a rate. Costed once the goods are; a reversed charge is
     * left alone, and a costed one only gets a shipping it lacks, as long as it is not invoiced.
     */
    public function handle(CrossDispatchCharge $charge): void
    {
        DB::transaction(function () use ($charge) {
            $charge = CrossDispatchCharge::lockForUpdate()->find($charge->id);
            if (!$charge || $charge->state !== CrossDispatchChargeStateEnum::OPEN) {
                return;
            }

            $deliveryNote = $charge->deliveryNote;
            if (!$deliveryNote) {
                return;
            }

            $shipments = $deliveryNote->shipments()->get();
            if ($charge->costed_at) {
                if ($charge->shipping_amount === null && !$charge->invoice_id) {
                    $charge->update($this->shipping($deliveryNote, $shipments, $charge->dispatched_at->toDateString()));
                }

                return;
            }

            $waitsForMovements = $charge->dispatched_at->gt(now()->subHours(self::MOVEMENT_WAIT_HOURS));
            $items             = $deliveryNote->deliveryNoteItems()->where('quantity_dispatched', '>', 0)->get();
            $landedCosts       = GetPartnerLandedCost::make()->handle($items->pluck('org_stock_id')->unique()->values()->all());
            $lines             = $items->map(fn (DeliveryNoteItem $item) => $this->line($item, $landedCosts, $waitsForMovements))->values()->all();

            $numberParcels = count($deliveryNote->parcels ?? []) ?: ((int) $shipments->sum('number_parcels') ?: 1);
            $goodsCosted   = collect($lines)->every(fn (array $line) => $line['amount'] !== null);

            if (collect($lines)->contains('cost_source', 'waiting_for_stock_movement')) {
                self::dispatch($charge)->delay(now()->addMinutes(15))->afterCommit();
            }

            $charge->update([
                'lines'                => $lines,
                'number_parcels'       => $numberParcels,
                'dispatch_fee'         => round((float) ($charge->terms['dispatch_fee_per_parcel'] ?? 0) * $numberParcels, 2),
                ...$this->shipping($deliveryNote, $shipments, $charge->dispatched_at->toDateString()),
                'goods_amount'         => $goodsCosted ? round(collect($lines)->sum('amount'), 2) : null,
                'costed_at'            => $goodsCosted ? now() : null,
            ]);

            if ($goodsCosted) {
                StoreCrossDispatchCredit::make()->forCharge($charge);
            }
        });
    }

    /**
     * @param  Collection<int, Shipment>  $shipments
     * @return array{shipping_amount: float|null, shipping_cost_source: string}
     */
    private function shipping(DeliveryNote $deliveryNote, Collection $shipments, string $date): array
    {
        if ($shipments->isNotEmpty() && $shipments->every(fn (Shipment $shipment) => $shipment->cost !== null)) {
            return ['shipping_amount' => round((float) $shipments->sum('cost'), 2), 'shipping_cost_source' => 'typed'];
        }

        // shortcut: cheapest card rate for the packed weight, not the carrier used; price from carrier invoice lines once the UK ones are read
        $address  = $deliveryNote->deliveryAddress;
        $weightKg = (float) collect(DeliveryNote::parcelsWithCarrierWeights($deliveryNote->parcels, $deliveryNote->estimated_weight))->sum('weight');
        $amount   = ResolveCrossDispatch::make()->cheapestShipping($deliveryNote->organisation, $address?->country_code, $address?->postal_code, $weightKg, $date);

        return ['shipping_amount' => $amount === null ? null : round($amount, 2), 'shipping_cost_source' => $amount === null ? 'missing' : 'rate_card'];
    }

    /**
     * @param  array<int, float>  $landedCosts
     * @return array{delivery_note_item_id: int, org_stock_id: int, quantity: float, unit_cost: float|null, amount: float|null, cost_source: string}
     */
    private function line(DeliveryNoteItem $item, array $landedCosts, bool $waitsForMovements): array
    {
        $quantity = (float) $item->quantity_dispatched;
        $picks    = $item->pickings()->where('type', PickingTypeEnum::PICK)->where('quantity', '>', 0)->get(['id', 'org_stock_movement_id']);
        $moved    = DB::table('org_stock_movements')
            ->whereIn('id', $picks->pluck('org_stock_movement_id')->filter()->unique()->all())
            ->selectRaw('coalesce(sum(abs(quantity)), 0) as quantity, coalesce(sum(abs(org_amount)), 0) as amount, bool_or(coalesce(org_amount, 0) = 0) as has_unvalued')
            ->first();

        $unitCost = null;
        $source   = 'missing';
        $movementsQueued = $picks->contains(fn ($pick) => !$pick->org_stock_movement_id);
        if ($movementsQueued && $waitsForMovements) {
            $source = 'waiting_for_stock_movement';
        } elseif ($picks->isNotEmpty() && !$movementsQueued && !$moved->has_unvalued && $moved->quantity > 0) {
            $unitCost = round($moved->amount / $moved->quantity, 4);
            $source   = 'picked_stock';
        } elseif (($landedCosts[$item->org_stock_id] ?? 0) > 0) {
            $unitCost = round((float) $landedCosts[$item->org_stock_id], 4);
            $source   = 'landed_cost';
        }

        return [
            'delivery_note_item_id' => $item->id,
            'org_stock_id'          => $item->org_stock_id,
            'quantity'              => $quantity,
            'unit_cost'             => $unitCost,
            'amount'                => $unitCost === null ? null : round($unitCost * $quantity, 2),
            'cost_source'           => $source,
        ];
    }

    /**
     * Every night, also for the costed charges still without shipping, so a rate card loaded later fills them.
     * A charge that cannot be costed is reported and left for the next run, it does not stop the others.
     */
    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $charges = CrossDispatchCharge::where('state', CrossDispatchChargeStateEnum::OPEN)->whereNull('invoice_id')
            ->where(fn ($query) => $query->whereNull('costed_at')->orWhereNull('shipping_amount'))->orderBy('id')->get();
        $charges->each(fn (CrossDispatchCharge $charge) => rescue(fn () => $this->handle($charge)));
        $uncosted = $charges->whereNull('costed_at');
        $costed   = CrossDispatchCharge::whereIn('id', $uncosted->pluck('id'))->whereNotNull('costed_at')->count();
        $command->info("Costed $costed of {$uncosted->count()} open charges waiting for a cost.");

        return 0;
    }
}
