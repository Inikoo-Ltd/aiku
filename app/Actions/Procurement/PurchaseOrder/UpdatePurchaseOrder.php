<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 17 Apr 2023 10:48:24 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder;

use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\Traits\HasPurchaseOrderHydrators;
use App\Actions\Procurement\WithNoStrictProcurementOrderRules;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStageEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Http\Resources\Procurement\PurchaseOrderResource;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use App\Rules\IUnique;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdatePurchaseOrder extends OrgAction
{
    use WithProcurementEditAuthorisation;
    use WithActionUpdate;
    use WithNoStrictRules;
    use WithNoStrictProcurementOrderRules;
    use HasPurchaseOrderHydrators;

    private PurchaseOrder $purchaseOrder;

    private bool $actingAsAgent = false;

    private bool $canWriteAgentNotes = false;

    /**
     * An agent order's clean handover is judged by management, never by the agent or the buyer.
     */
    public const array MANAGEMENT_ONLY_FIELDS = [
        'approved_ready_at',
        'handed_over_at',
        'qc_passed_at',
        'compliance_complete_at',
        'chs_excluded',
        'chs_exclusion_reason',
    ];

    /**
     * What decides whether the order passed clean hand over, and so the agent fee on its goods.
     */
    private const array CLEAN_HANDOVER_FIELDS = [
        'handed_over_at',
        'approved_ready_at',
        'proposed_ready_at',
        'chs_excluded',
    ];

    public const array AGENT_FIELDS = [
        'agent_reference',
        'description',
        'agent_notes',
        'agent_notes_for_supplier',
        'proposed_ready_at',
        'deposit_amount',
        'estimated_production_date',
        'estimated_receiving_date',
    ];

    private const DATA_FIELDS = [
        'delivery_type',
        'parcel_reference',
        'shipping_agent',
        'shipping_note',
        'incoterm',
        'port_of_export',
        'port_of_import',
        'delivery_address',
        'payment_terms',
        'terms_and_conditions',
        'estimated_production_date',
        'estimated_receiving_date',
    ];

    public function handle(PurchaseOrder $purchaseOrder, array $modelData): PurchaseOrder
    {
        if (array_key_exists('description', $modelData)) {
            $modelData['description'] = filled($modelData['description']) ? trim($modelData['description']) : null;
        }

        if (array_key_exists('estimated_receiving_date', $modelData)) {
            $modelData['estimated_receiving_date'] = $modelData['estimated_receiving_date'] ?: null;
            $modelData['estimated_received_at']    = $modelData['estimated_receiving_date'];
        }

        if (array_key_exists('delivery_address', $modelData)) {
            $modelData['delivery_address'] = $this->deliveryAddress($purchaseOrder, $modelData['delivery_address']);
        }

        foreach (self::DATA_FIELDS as $field) {
            if (array_key_exists($field, $modelData)) {
                $modelData['data'][$field] = Arr::pull($modelData, $field);
            }
        }

        if (array_key_exists('deposit_amount', $modelData)) {
            $isDepositNotRequired = $modelData['deposit_amount'] !== null && (float) $modelData['deposit_amount'] == 0;
            $wasDepositNotRequired = Arr::get($purchaseOrder->data, 'deposit_not_required_at') !== null;
            $modelData['data']['deposit_not_required_at'] = $isDepositNotRequired
                ? (Arr::get($purchaseOrder->data, 'deposit_not_required_at') ?? now()->toIso8601String())
                : null;
            $modelData['data']['deposit_not_required_by'] = match (true) {
                !$isDepositNotRequired => null,
                $wasDepositNotRequired => Arr::get($purchaseOrder->data, 'deposit_not_required_by'),
                default                => 'buyer',
            };
        }

        if (Arr::has($modelData, 'reference') && $modelData['reference'] !== $purchaseOrder->reference) {
            $user = request()->user();

            $modelData['data']['previous_references'] = UpdatePurchaseOrderReference::previousReferencesWith($purchaseOrder, $purchaseOrder->reference, $user instanceof User ? $user : null);
        }

        if ($this->keepsStateReached($purchaseOrder, $modelData)) {
            unset($modelData['state']);
        }

        $purchaseOrder = $this->update($purchaseOrder, $modelData, ['data']);

        if ($this->isDepositWaived($purchaseOrder, $modelData) && MarkPurchaseOrderStage::confirmsOrder($purchaseOrder, now()) && !$purchaseOrder->isWaitingForLineAnswers()) {
            $purchaseOrder = UpdatePurchaseOrderStateToConfirmed::make()->action($purchaseOrder);
        }

        if ($purchaseOrder->wasChanged(['state', 'delivery_state'])) {
            $this->purchaseOrderHydrate($purchaseOrder);
        }

        if ($purchaseOrder->isAgentOrder() && $purchaseOrder->wasChanged(self::CLEAN_HANDOVER_FIELDS)) {
            SyncAgentInvoiceChargesFromLedger::refreshAgentFeeOfPurchaseOrders([$purchaseOrder->id]);
        }

        return $purchaseOrder;
    }

    /**
     * An emptied address puts a draft back on the organisation's address. A submitted order already went out with an
     * address, so it takes the organisation's current one instead of following later changes.
     */
    private function deliveryAddress(PurchaseOrder $purchaseOrder, ?string $deliveryAddress): ?string
    {
        $deliveryAddress = filled($deliveryAddress) ? trim($deliveryAddress) : null;

        if ($deliveryAddress !== null || $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS) {
            return $deliveryAddress;
        }

        return ResolvePurchaseOrderDeliveryAddress::run($purchaseOrder->organisation);
    }

    /**
     * A fetch or a repair that only knows an order as agreed leaves the state of an order already past it alone.
     */
    private function keepsStateReached(PurchaseOrder $purchaseOrder, array $modelData): bool
    {
        $state = Arr::get($modelData, 'state');
        $state = $state instanceof PurchaseOrderStateEnum ? $state : PurchaseOrderStateEnum::tryFrom((string) $state);

        return $state === PurchaseOrderStateEnum::CONFIRMED && $purchaseOrder->state->isAgreed();
    }

    /**
     * "No deposit needed" means the supplier starts without one: the terms are agreed, as when a deposit is paid. It
     * agrees them when sent again on an order already set to no deposit.
     */
    private function isDepositWaived(PurchaseOrder $purchaseOrder, array $modelData): bool
    {
        return array_key_exists('deposit_amount', $modelData) && $modelData['deposit_amount'] !== null
            && (float) $modelData['deposit_amount'] == 0 && $purchaseOrder->deposit_amount !== null;
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $agentOrganisationId = $this->purchaseOrder->isAgentOrder() ? $this->purchaseOrder->agent?->organisation_id : null;
        $this->canWriteAgentNotes = $agentOrganisationId && $request->user()->authTo("procurement.$agentOrganisationId.edit");

        if ($request->user()->authTo("procurement.{$this->organisation->id}.edit")) {
            return true;
        }

        if ($this->canWriteAgentNotes) {
            $this->actingAsAgent = true;

            return true;
        }

        return false;
    }

    public function rules(): array
    {
        $rules = [
            'reference'       => [
                'sometimes',
                'required',
                $this->strict ? 'alpha_dash:ascii' : 'string',
            ],
            'description'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes'                => ['sometimes', 'nullable', 'string', 'max:5000'],
            'agent_notes'          => ['sometimes', 'nullable', 'string', 'max:5000'],
            'agent_notes_for_supplier' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'supplier_notes'       => ['sometimes', 'nullable', 'string', 'max:5000'],
            'delivery_type'        => ['sometimes', 'nullable', 'string', 'in:parcel,container'],
            'parcel_reference'     => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_agent'       => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_note'        => ['sometimes', 'nullable', 'string', 'max:2000'],
            'incoterm'             => ['sometimes', 'nullable', 'string'],
            'port_of_export'       => ['sometimes', 'nullable', 'string'],
            'port_of_import'       => ['sometimes', 'nullable', 'string'],
            'delivery_address'     => ['sometimes', 'nullable', 'string'],
            'payment_terms'        => ['sometimes', 'nullable', 'string'],
            'terms_and_conditions' => ['sometimes', 'nullable', 'string'],
            'estimated_production_date' => ['sometimes', 'nullable', 'date'],
            'estimated_receiving_date'  => ['sometimes', 'nullable', 'date'],
            'estimated_delivery_days'   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'deposit_amount'            => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'deposit_paid_at'           => ['sometimes', 'nullable', 'date'],
            'balance_paid_at'           => ['sometimes', 'nullable', 'date'],
            'sample_approved_at'        => ['sometimes', 'nullable', 'date'],
            'produced_at'               => ['sometimes', 'nullable', 'date'],
            'production_started_at'     => ['sometimes', 'nullable', 'date'],
            'qc_passed_at'              => ['sometimes', 'nullable', 'date'],
            'handed_over_at'            => ['sometimes', 'nullable', 'date'],
            'buyer_id'                  => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'proposed_ready_at'         => ['sometimes', 'nullable', 'date'],
            'agent_reference'           => ['sometimes', 'nullable', 'string', 'max:64'],
            'approved_ready_at'         => ['sometimes', 'nullable', 'date'],
            'compliance_complete_at'    => ['sometimes', 'nullable', 'date'],
            'chs_excluded'              => ['sometimes', 'boolean'],
            'chs_exclusion_reason'      => ['sometimes', 'nullable', 'string'],
            'sample_required'           => ['sometimes', 'boolean'],
            'sample_override_reason'    => ['sometimes', 'nullable', 'string', 'max:500'],
        ];

        if (!$this->asAction) {
            $rules = Arr::except($rules, [...array_keys(PurchaseOrderStageEnum::MARKABLE_FIELDS), 'deposit_paid_at', 'balance_paid_at', 'supplier_notes']);
        }

        if ($this->actingAsAgent) {
            return Arr::only($rules, self::AGENT_FIELDS);
        }

        if (!$this->asAction && !$this->canWriteAgentNotes) {
            $rules = Arr::except($rules, ['agent_notes', 'agent_notes_for_supplier']);
        }

        if (!$this->asAction && $this->purchaseOrder->isAgentOrder() && request()->user()->authorisedShopOrganisations()->doesntExist()) {
            $rules = Arr::except($rules, self::MANAGEMENT_ONLY_FIELDS);
        }

        if ($this->strict) {
            $rules['reference'][] = new IUnique(
                table: 'purchase_orders',
                extraConditions: [
                    [
                        'column' => 'organisation_id',
                        'value'  => $this->organisation->id,
                    ],
                    [
                        'column'   => 'id',
                        'operator' => '!=',
                        'value'    => $this->purchaseOrder->id
                    ]
                ]
            );
        }



        if (!$this->strict) {
            $rules['state']          = ['sometimes', Rule::enum(PurchaseOrderStateEnum::class)];
            $rules['delivery_state'] = ['sometimes', Rule::enum(PurchaseOrderDeliveryStateEnum::class)];
            $rules['cost_items']     = ['sometimes', 'numeric'];
            $rules['cost_total']     = ['sometimes', 'numeric'];

            $rules = $this->noStrictUpdateRules($rules);
            $rules = $this->noStrictProcurementOrderRules($rules);
            $rules = $this->noStrictPurchaseOrderDatesRules($rules);

        }

        return $rules;
    }

    /**
     * Where the goods go can change until they are handed over to the carrier.
     */
    public static function isDeliveryAddressChangeable(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->state->isLive()
            && !in_array($purchaseOrder->state, [PurchaseOrderStateEnum::HANDED_OVER, PurchaseOrderStateEnum::ARRIVED], true);
    }

    public function afterValidator(Validator $validator): void
    {
        if ($this->strict && array_key_exists('delivery_address', $validator->getData()) && !self::isDeliveryAddressChangeable($this->purchaseOrder)) {
            $validator->errors()->add('delivery_address', __('The delivery address can no longer change: the goods were handed over'));
        }
    }

    public function action(PurchaseOrder $purchaseOrder, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): PurchaseOrder
    {
        if (!$audit) {
            PurchaseOrder::disableAuditing();
        }
        $this->asAction      = true;
        $this->strict        = $strict;
        $this->purchaseOrder = $purchaseOrder;
        $this->hydratorsDelay = $hydratorsDelay;

        $this->initialisation($purchaseOrder->organisation, $modelData);

        return $this->handle($purchaseOrder, $this->validatedData);
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        $this->purchaseOrder = $purchaseOrder;

        $this->initialisation($purchaseOrder->organisation, $request);

        return $this->handle($purchaseOrder, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    public function jsonResponse(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return new PurchaseOrderResource($purchaseOrder);
    }
}
