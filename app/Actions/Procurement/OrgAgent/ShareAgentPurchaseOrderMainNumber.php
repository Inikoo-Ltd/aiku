<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 30 Dec 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\OrgAgent;

use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderReference;
use App\Actions\Procurement\WithProcurementSerialReferences;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Drafts submitted together to an agent take one main number per organisation, followed by the code of
 * their supplier (AWIndo-274-UK-HS, AWIndo-274-UK-WDI), when the organisation switched it on for that agent
 * (INI-802). Only a reference still as aiku numbered it changes: a name the buyer typed is kept.
 */
class ShareAgentPurchaseOrderMainNumber
{
    use AsAction;
    use WithProcurementSerialReferences;

    private const int RECENT_ORDERS = 200;

    /**
     * @param  Collection<int, PurchaseOrder>  $drafts  of any organisation of the group
     * @param  string|null  $mainNumber  a recent main number of $mainNumberOrganisationId its drafts join, instead of a new one
     */
    public function handle(Collection $drafts, ?User $user = null, ?string $mainNumber = null, ?int $mainNumberOrganisationId = null): void
    {
        DB::transaction(function () use ($drafts, $user, $mainNumber, $mainNumberOrganisationId) {
            foreach ($drafts->groupBy('organisation_id')->sortKeys() as $organisationId => $organisationDrafts) {
                $orgAgent = $organisationDrafts->first()->orgAgentOfOrder();
                if (!$orgAgent?->sharesPurchaseOrderMainNumber()) {
                    continue;
                }

                $numbered = $organisationDrafts->filter(fn (PurchaseOrder $draft) => $draft->isAgentOrder()
                    && empty($draft->data['previous_references'])
                    && $this->isAutomaticPurchaseOrderReference($orgAgent, $draft->reference));
                if ($numbered->isEmpty()) {
                    continue;
                }

                OrgAgent::whereKey($orgAgent->id)->lockForUpdate()->first();

                $main = $mainNumber !== null && $organisationId === $mainNumberOrganisationId
                    ? $mainNumber
                    : $this->newPurchaseOrderMainNumber($orgAgent);

                foreach ($numbered as $draft) {
                    UpdatePurchaseOrderReference::make()->handle($draft, $this->freeReference($orgAgent, $main, $draft), $user);
                }
            }
        });
    }

    /**
     * The main numbers of the last orders sent to the agent, latest first, which a supplier submitted later can join.
     *
     * @return array<int, string>
     */
    public function recentMainNumbers(OrgAgent $orgAgent, int $limit = 3): array
    {
        if (!$orgAgent->sharesPurchaseOrderMainNumber()) {
            return [];
        }

        return $orgAgent->purchaseOrders()
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_ORDERS)
            ->pluck('reference')
            ->map(fn (string $reference) => $this->mainNumberOfPurchaseOrderReference($orgAgent, $reference))
            ->filter()
            ->unique()
            ->take($limit)
            ->values()
            ->all();
    }

    private function freeReference(OrgAgent $orgAgent, string $main, PurchaseOrder $draft): string
    {
        $stem      = $main.'-'.$this->referenceSafe($draft->parent->supplier->code);
        $reference = $stem;
        $copy      = 1;

        while ($this->purchaseOrderReferenceIsTaken($orgAgent, $reference, $draft)) {
            $copy++;
            $reference = $stem.'-'.$copy;
        }

        return $reference;
    }

    private function purchaseOrderReferenceIsTaken(OrgAgent $orgAgent, string $reference, PurchaseOrder $draft): bool
    {
        return PurchaseOrder::withTrashed()
            ->where('organisation_id', $orgAgent->organisation_id)
            ->where('id', '!=', $draft->id)
            ->whereRaw("translate(lower(reference), '_ ', '--') = ?", [strtr(mb_strtolower($reference), '_ ', '--')])
            ->exists();
    }
}
