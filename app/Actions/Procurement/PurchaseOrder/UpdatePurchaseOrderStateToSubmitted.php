<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 17 Apr 2023 10:48:24 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Actions\Procurement\SupplierAgreedTerm\CheckAgainstAgreedTerms;
use App\Actions\Procurement\SupplierAgreedTerm\UI\GetPurchaseOrderAgreement;
use App\Actions\SupplyChain\PackingSpec\GetPurchaseOrderPackingSpecGaps;
use App\Actions\OrgAction;
use App\Actions\Procurement\OrgAgent\SendAgentDraftsToAgent;
use App\Actions\Procurement\OrgAgent\ShareAgentPurchaseOrderMainNumber;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateTransactions;
use App\Actions\Procurement\PurchaseOrder\Traits\HasPurchaseOrderHydrators;
use App\Actions\Traits\Hydrators\WithLeadTimeMeasurement;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Events\BroadcastAgentIncomingPurchaseOrdersChanged;
use App\Http\Resources\Procurement\PurchaseOrderResource;
use App\Models\Procurement\PurchaseOrder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class UpdatePurchaseOrderStateToSubmitted extends OrgAction
{
    use WithProcurementEditAuthorisation;
    use WithActionUpdate;
    use AsAction;
    use HasPurchaseOrderHydrators;
    use WithLeadTimeMeasurement;

    private PurchaseOrder $purchaseOrder;

    private ?string $submittedFromSlug = null;

    /** @var array{by: string, at: string, reason: string, organisations: array<int, string>}|null */
    private ?array $sentWithoutWaiting = null;

    public function afterValidator(Validator $validator): void
    {
        if ($this->purchaseOrder->state !== PurchaseOrderStateEnum::IN_PROCESS) {
            $validator->errors()->add('state', __('Purchase order can only be submitted if it is in process'));
        }

        if ($this->purchaseOrder->purchaseOrderTransactions()
            ->where('state', PurchaseOrderTransactionStateEnum::IN_PROCESS)
            ->doesntExist()) {
            $validator->errors()->add('transactions', __('Purchase order must have at least one item to be submitted'));
        }

        if (!$this->asAction && !$this->get('submit_without_waiting_reason') && $waiting = SendAgentDraftsToAgent::organisationsNotReady($this->purchaseOrder)) {
            $validator->errors()->add('others_not_ready', __(':organisations are also ordering from this supplier and have not said they are ready. Submit it from POs to submit.', ['organisations' => implode(', ', $waiting)]));
        }

        if (!$this->asAction && !$this->get('critical_notes_acknowledged') && GetPurchaseOrderAgreement::make()->hasCriticalNotes($this->purchaseOrder)) {
            $validator->errors()->add('critical_notes', __('This order has critical notes. Read them and tick that you have before submitting.'));
        }

        if (!$this->asAction && CheckAgainstAgreedTerms::hasUnaccepted(CheckAgainstAgreedTerms::make()->purchaseOrder($this->purchaseOrder))) {
            $validator->errors()->add('agreed_terms', __('This order differs from what was agreed with the supplier. Accept each difference with a reason before submitting.'));
        }

        $packingSpecGaps = GetPurchaseOrderPackingSpecGaps::run($this->purchaseOrder);
        if ($packingSpecGaps && $packingSpecGaps['blocking']) {
            $validator->errors()->add('packing_specs', GetPurchaseOrderPackingSpecGaps::make()->blockingMessage($packingSpecGaps));
        }

        if (SendPartnerPurchaseOrderToSeller::appliesTo($this->purchaseOrder)) {
            foreach (SendPartnerPurchaseOrderToSeller::make()->problems($this->purchaseOrder) as $problem) {
                $validator->errors()->add('purchase_order', $problem);
            }
        }
    }

    public function handle(PurchaseOrder $purchaseOrder, ?string $sendVia = null): PurchaseOrder
    {
        $purchaseOrder = DB::transaction(fn () => $this->submit($purchaseOrder, $sendVia));

        if ($agentOrganisation = $purchaseOrder->agent?->organisation) {
            BroadcastAgentIncomingPurchaseOrdersChanged::dispatch($agentOrganisation->id, [
                'purchase_order_id' => $purchaseOrder->id,
                'reference'         => $purchaseOrder->reference,
                'client'            => $purchaseOrder->organisation->name,
                'amount'            => (float) $purchaseOrder->cost_total,
                'currency'          => $purchaseOrder->currency->code,
                'url'               => route('grp.org.agent.purchase_orders.show', [$agentOrganisation->slug, $purchaseOrder->slug]),
            ]);
        }

        if (SendPartnerPurchaseOrderToSeller::appliesTo($purchaseOrder)) {
            SendPartnerPurchaseOrderToSeller::dispatch($purchaseOrder);
        }

        return $purchaseOrder;
    }

    private function submit(PurchaseOrder $purchaseOrder, ?string $sendVia): PurchaseOrder
    {
        if ($this->submittedFromSlug !== null) {
            PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            $purchaseOrder->refresh();

            if ($purchaseOrder->state !== PurchaseOrderStateEnum::IN_PROCESS) {
                throw ValidationException::withMessages(['state' => __('Purchase order can only be submitted if it is in process')]);
            }

            ShareAgentPurchaseOrderMainNumber::run(collect([$purchaseOrder]), request()->user());
        }

        $purchaseOrder->purchaseOrderTransactions()
            ->where('state', PurchaseOrderTransactionStateEnum::IN_PROCESS)
            ->update([
                'state'                        => PurchaseOrderTransactionStateEnum::SUBMITTED,
                'historic_supplier_product_id' => DB::raw('coalesce((select current_historic_supplier_product_id from supplier_products where supplier_products.id = purchase_order_transactions.supplier_product_id), historic_supplier_product_id)'),
            ]);

        $updateData = [
            'state'        => PurchaseOrderStateEnum::SUBMITTED,
            'submitted_at' => now(),
        ];

        $data = $purchaseOrder->data ?? [];

        if ($this->sentWithoutWaiting && $this->sentWithoutWaiting['organisations']) {
            $data['sent_without_waiting'] = $this->sentWithoutWaiting;
        }

        if (blank(Arr::get($data, 'delivery_address')) && $deliveryAddress = ResolvePurchaseOrderDeliveryAddress::run($purchaseOrder->organisation)) {
            $data['delivery_address'] = $deliveryAddress;
        }

        if ($data !== ($purchaseOrder->data ?? [])) {
            $updateData['data'] = $data;
        }

        if ($purchaseOrder->estimated_delivery_days === null) {
            $deliveryDays = $this->estimateDeliveryDays($purchaseOrder);

            if ($deliveryDays !== null) {
                $updateData['estimated_delivery_days'] = $deliveryDays;
                $updateData['estimated_received_at']   = $updateData['submitted_at']->clone()->addDays($deliveryDays);
            }
        }

        $purchaseOrder = $this->update($purchaseOrder, $updateData);

        PurchaseOrderHydrateTransactions::dispatch($purchaseOrder)->afterCommit();

        $this->purchaseOrderHydrate($purchaseOrder);

        if (SendPartnerPurchaseOrderToSeller::appliesTo($purchaseOrder)) {
            return $purchaseOrder;
        }

        if ($sendVia && in_array($sendVia, array_column(SendPurchaseOrderToSupplier::channels($purchaseOrder), 'channel'), true)) {
            SendPurchaseOrderToSupplier::dispatch($purchaseOrder, $sendVia);
        }

        return $purchaseOrder;
    }

    /**
     * How long this organisation's last orders from the same supplier took to be received (12 months, or
     * the last 3). Lead times differ by organisation (Royal Metal: about 4 weeks to the UK, 5 months to
     * Spain), so the supplier products' measurement, taken over every organisation, is the fallback, and
     * then the median line, not the slowest: the lines travel together, and the slowest of 60 product
     * figures is the noisiest of them, not when the order arrives.
     */
    public function estimateDeliveryDays(PurchaseOrder $purchaseOrder): ?int
    {
        return $this->measureSupplierLeadTime($purchaseOrder)['measured_lead_time_days'] ?? $this->medianProductDeliveryDays($purchaseOrder);
    }

    /**
     * @return array{measured_lead_time_days: int|null, lead_time_samples: int}
     */
    public function measureSupplierLeadTime(PurchaseOrder $purchaseOrder): array
    {
        if (!$purchaseOrder->supplier_id) {
            return ['measured_lead_time_days' => null, 'lead_time_samples' => 0];
        }

        return $this->measureLeadTimeOfOrders(
            fn (QueryBuilder $query) => $query
                ->where('purchase_orders.organisation_id', $purchaseOrder->organisation_id)
                ->where('purchase_orders.supplier_id', $purchaseOrder->supplier_id)
                ->where('purchase_orders.id', '!=', $purchaseOrder->id)
        );
    }

    public function medianProductDeliveryDays(PurchaseOrder $purchaseOrder): ?int
    {
        $medianDays = $purchaseOrder->purchaseOrderTransactions()
            ->whereIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            ->join('supplier_products', 'supplier_products.id', 'purchase_order_transactions.supplier_product_id')
            ->selectRaw("percentile_cont(0.5) within group (order by coalesce(supplier_products.measured_lead_time_days, supplier_products.estimated_lead_time_days, case when supplier_products.data->>'delivery_time' ~ '^[0-9]+$' then (supplier_products.data->>'delivery_time')::int end)) as delivery_days")
            ->value('delivery_days');

        return $medianDays === null ? null : max(1, (int) round((float) $medianDays));
    }

    public function rules(): array
    {
        return [
            'send_via' => ['sometimes', 'nullable', 'string', 'in:email,whatsapp'],
            'critical_notes_acknowledged' => ['sometimes', 'boolean'],
            'submit_without_waiting_reason' => ['sometimes', 'nullable', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        $this->purchaseOrder = $purchaseOrder;
        $this->initialisation($purchaseOrder->organisation, $request);

        if ($reason = Arr::get($this->validatedData, 'submit_without_waiting_reason')) {
            $this->sentWithoutWaiting = [
                'by'            => $request->user()->contact_name ?? $request->user()->username,
                'at'            => now()->toIso8601String(),
                'reason'        => $reason,
                'organisations' => SendAgentDraftsToAgent::organisationsNotReady($purchaseOrder),
            ];
        }

        $this->submittedFromSlug = $purchaseOrder->slug;

        return $this->handle($purchaseOrder, Arr::get($this->validatedData, 'send_via'));
    }

    public function action(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        $this->asAction      = true;
        $this->purchaseOrder = $purchaseOrder;
        $this->initialisation($purchaseOrder->organisation, []);

        return $this->handle($purchaseOrder);
    }

    /**
     * The order's page address holds its slug, which changes when it takes a shared main number.
     */
    public function htmlResponse(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if ($this->submittedFromSlug && $this->submittedFromSlug !== $purchaseOrder->slug) {
            return Redirect::to(preg_replace('#/'.preg_quote($this->submittedFromSlug, '#').'(?=[/?\#]|$)#', '/'.$purchaseOrder->slug, url()->previous()));
        }

        return Redirect::back();
    }

    public function jsonResponse(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return new PurchaseOrderResource($purchaseOrder);
    }
}
