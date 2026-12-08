<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Dispatching\CrossDispatch;

use App\Enums\Dispatching\CrossDispatch\CrossDispatchChargeStateEnum;
use App\Models\Dispatching\CrossDispatchCharge;
use App\Models\Dispatching\CrossDispatchCredit;
use App\Models\Procurement\OrgPartner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCrossDispatchSettlement
{
    use AsObject;

    /**
     * INI-487. The start of the period now running for a direction, in the dispatching company's timezone, since that
     * company issues the invoice: everything dispatched before it belongs to a closed period.
     */
    public function periodEnd(OrgPartner $orgPartner, ?Carbon $now = null): Carbon
    {
        $now = ($now ?? now())->copy()->setTimezone($orgPartner->partner->timezone?->name ?? 'UTC');

        $start = match ($orgPartner->crossDispatchSettings()['settlement_period']) {
            'weekly'    => $now->startOfWeek(),
            'quarterly' => $now->startOfQuarter(),
            default     => $now->startOfMonth(),
        };

        return $start->utc();
    }

    /**
     * What the dispatching company can invoice the ordering company for up to a moment: open charges whose goods are
     * costed and credits for goods that came back, none invoiced yet, from any earlier period too. Charges still waiting
     * for a cost are listed apart and wait for the next invoice.
     *
     * @return array{until: Carbon, charges: Collection<int, CrossDispatchCharge>, credits: Collection<int, CrossDispatchCredit>, waiting_for_cost: Collection<int, CrossDispatchCharge>, total: float}
     */
    public function handle(OrgPartner $orgPartner, ?Carbon $until = null, bool $lock = false): array
    {
        $until ??= $this->periodEnd($orgPartner);

        $charges = $this->charges($orgPartner, $until)->whereNotNull('costed_at')
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->with(['order:id,reference', 'deliveryNote:id,reference'])
            ->orderBy('dispatched_at')->orderBy('id')
            ->get();

        $credits = CrossDispatchCredit::where('organisation_id', $orgPartner->partner_id)
            ->where('ordering_organisation_id', $orgPartner->organisation_id)
            ->whereNull('invoice_id')
            ->where('credited_at', '<', $until)
            ->whereHas('charge', fn (Builder $query) => $query->where('state', CrossDispatchChargeStateEnum::OPEN))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->with(['order:id,reference', 'deliveryNote:id,reference', 'returnDeliveryNote:id,reference'])
            ->orderBy('credited_at')->orderBy('id')
            ->get();

        return [
            'until'            => $until,
            'charges'          => $charges,
            'credits'          => $credits,
            'waiting_for_cost' => $this->charges($orgPartner, $until)->whereNull('costed_at')->orderBy('dispatched_at')->get(),
            'total'            => round($charges->sum(fn (CrossDispatchCharge $charge) => $charge->totalAmount()) - $credits->sum('goods_amount'), 2),
        ];
    }

    private function charges(OrgPartner $orgPartner, Carbon $until): Builder
    {
        return CrossDispatchCharge::where('organisation_id', $orgPartner->partner_id)
            ->where('ordering_organisation_id', $orgPartner->organisation_id)
            ->where('state', CrossDispatchChargeStateEnum::OPEN)
            ->whereNull('invoice_id')
            ->where('dispatched_at', '<', $until);
    }
}
