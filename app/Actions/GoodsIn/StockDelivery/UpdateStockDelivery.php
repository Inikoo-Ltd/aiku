<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 09 May 2023 14:50:49 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\OrgAction;
use App\Actions\Procurement\WithNoStrictProcurementOrderRules;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryTypeEnum;
use App\Enums\Procurement\OrgAgent\OrgAgentOrderContainerEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Rules\IUnique;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdateStockDelivery extends OrgAction
{
    use WithActionUpdate;
    use WithNoStrictProcurementOrderRules;
    use WithNoStrictRules;
    use HasStockDeliveryHydrators;

    private StockDelivery $stockDelivery;

    private const DATA_FIELDS = [
        'delivery_type',
        'container_size',
        'hide_cbm',
        'invoice_number',
        'invoice_date',
        'estimated_dispatched_date',
        'estimated_receiving_date',
        'incoterm',
        'port_of_export',
        'port_of_import',
        'delivery_address',
        'shipper_reference',
        'tracking_number',
        'container_number',
        'shipping_agent',
        'shipping_quote',
        'shipping_note',
    ];

    /**
     * What the agent of a shipment enters before it ships: its name, how it ships, container size, references,
     * shipping agent and dates, whether its documents show the CBM, its incoterm and its ports. The delivery address
     * stays with the buyer. Its own name for the shipment (agent_reference) can be changed at any time.
     */
    public const array AGENT_FIELDS = [
        'incoterm',
        'port_of_export',
        'port_of_import',
        'reference',
        'agent_reference',
        'delivery_type',
        'container_size',
        'hide_cbm',
        'shipper_reference',
        'tracking_number',
        'container_number',
        'shipping_agent',
        'estimated_dispatched_date',
        'estimated_receiving_date',
    ];

    public function handle(StockDelivery $stockDelivery, array $modelData): StockDelivery
    {
        foreach (self::DATA_FIELDS as $field) {
            if (array_key_exists($field, $modelData)) {
                $modelData['data'][$field] = Arr::pull($modelData, $field);
            }
        }

        if (Arr::has($modelData, 'data.delivery_type') && Arr::get($modelData, 'data.delivery_type') !== StockDeliveryTypeEnum::CONTAINER->value
            && Arr::get($stockDelivery->data, 'container_size') !== null) {
            $modelData['data']['container_size'] = null;
        }

        $stockDelivery = $this->update($stockDelivery, $modelData, ['data']);

        if ($stockDelivery->wasChanged('org_exchange')) {
            $this->applyOrgExchangeToItems($stockDelivery);
        }

        if ($stockDelivery->wasChanged('state')) {
            $this->runStockDeliveryHydrators($stockDelivery);
        }

        return $stockDelivery;
    }

    private function applyOrgExchangeToItems(StockDelivery $stockDelivery): void
    {
        $orgExchange = (float) $stockDelivery->org_exchange;

        $stockDelivery->items()->update([
            'org_exchange'     => $orgExchange,
            'org_net_amount'   => DB::raw("net_amount * $orgExchange"),
            'org_gross_amount' => DB::raw("gross_amount * $orgExchange"),
        ]);

        if ($stockDelivery->costs()->exists()) {
            EvaluateStockDeliveryCosting::run($stockDelivery);
        }

        if (!Arr::has($stockDelivery->data, 'costing_reopened')) {
            RepriceStockDeliveryOrgStockMovements::run($stockDelivery);
        }
    }

    private function shipsInFullContainer(): bool
    {
        $deliveryType = $this->has('delivery_type') ? $this->get('delivery_type') : Arr::get($this->stockDelivery->data, 'delivery_type');

        return StockDeliveryTypeEnum::tryFrom((string) $deliveryType) === StockDeliveryTypeEnum::CONTAINER;
    }

    public function rules(): array
    {
        $rules = [
            'reference'                 => [
                'sometimes',
                'required',
                $this->strict ? 'alpha_dash:ascii' : 'string',
            ],
            'agent_reference'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'delivery_type'             => ['sometimes', $this->strict ? 'required' : 'nullable', Rule::enum(StockDeliveryTypeEnum::class)->only(StockDeliveryTypeEnum::stockDeliveryCases())],
            'container_size'            => [
                'sometimes',
                Rule::requiredIf(fn () => $this->strict && $this->shipsInFullContainer()),
                'nullable',
                Rule::enum(OrgAgentOrderContainerEnum::class),
            ],
            'hide_cbm'                  => ['sometimes', 'boolean'],
            'invoice_number'            => ['sometimes', 'nullable', 'string'],
            'invoice_date'              => ['sometimes', 'nullable', 'date'],
            'estimated_dispatched_date' => ['sometimes', 'nullable', 'date'],
            'estimated_receiving_date'  => ['sometimes', 'nullable', 'date'],
            'incoterm'                  => ['sometimes', 'nullable', 'string'],
            'port_of_export'            => ['sometimes', 'nullable', 'string'],
            'port_of_import'            => ['sometimes', 'nullable', 'string'],
            'delivery_address'          => ['sometimes', 'nullable', 'string'],
            'shipper_reference'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_number'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'container_number'          => ['sometimes', 'nullable', 'string', 'max:64'],
            'shipping_agent'            => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_quote'            => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999'],
            'shipping_note'             => ['sometimes', 'nullable', 'string', 'max:2000'],
            'org_exchange'              => ['sometimes', 'numeric', 'gt:0'],
        ];

        if ($this->strict) {
            $rules['reference'][] = new IUnique(
                table: 'stock_deliveries',
                extraConditions: [
                    [
                        'column' => 'organisation_id',
                        'value'  => $this->organisation->id
                    ],
                    [
                        'column'   => 'id',
                        'operator' => '!=',
                        'value'    => $this->stockDelivery->id
                    ]
                ]
            );
        }

        if (!$this->strict) {
            $rules['state'] = ['sometimes', Rule::enum(StockDeliveryStateEnum::class)];

            $rules = $this->noStrictUpdateRules($rules);
            $rules = $this->noStrictProcurementOrderRules($rules);
            $rules = $this->noStrictStockDeliveryRules($rules);
        }

        return $rules;
    }

    public function afterValidator(Validator $validator): void
    {
        $agentReference = $this->get('agent_reference');
        if ($agentReference && $this->stockDelivery->agent_id
            && StoreAgentStockDelivery::agentReferenceIsUsed($this->stockDelivery->agent_id, $this->stockDelivery->organisation_id, $agentReference, $this->stockDelivery->id)) {
            $validator->errors()->add('agent_reference', __('This name is already used by another of your shipments for :organisation', ['organisation' => $this->stockDelivery->organisation->name]));
        }
    }

    /**
     * Accounts cost stock deliveries, so they may change the invoice rate, and nothing else of the delivery.
     */
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($request->user()->authTo("procurement.{$this->organisation->id}.edit")) {
            return true;
        }

        $keys = array_keys($request->except(['_method', '_token']));
        if ($this->stockDelivery->agent && $keys && !array_diff($keys, self::AGENT_FIELDS)
            && $request->user()->authTo("procurement.{$this->stockDelivery->agent->organisation_id}.edit")) {
            return true;
        }

        return $keys === ['org_exchange']
            && $request->user()->authTo([
                "accounting.{$this->organisation->id}.edit",
                "org-supervisor.{$this->organisation->id}.accounting",
            ]);
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): StockDelivery
    {
        if ($stockDelivery->isManagedByPartner()) {
            throw ValidationException::withMessages(['state' => __('This delivery is managed by the partner until you receive it')]);
        }

        if ($request->has('org_exchange')) {
            if ($stockDelivery->is_costed) {
                throw ValidationException::withMessages(['org_exchange' => __('This stock delivery is costed, an accounting manager can change it with Update costing')]);
            }
            if (Arr::has($stockDelivery->data, 'costing_reopened') && !$stockDelivery->canUpdateCosting($request->user())) {
                throw ValidationException::withMessages(['org_exchange' => __('Only an accounting manager, or the person they asked, can change the costing while it is being updated')]);
            }
        }

        if ($request->has('reference') && !$stockDelivery->isStaged() && !$request->user()->authTo("procurement.{$stockDelivery->organisation_id}.edit")) {
            throw ValidationException::withMessages(['reference' => __('The name of a container can only be changed before it is dispatched')]);
        }

        if ($request->has('delivery_type') && !$stockDelivery->isStaged() && !$request->user()->authTo("procurement.{$stockDelivery->organisation_id}.edit")) {
            throw ValidationException::withMessages(['delivery_type' => __('How a shipment ships can only be changed before it is dispatched')]);
        }

        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery, $this->validatedData);
    }

    public function action(StockDelivery $stockDelivery, array $modelData, int $hydratorsDelay = 0, bool $strict = true, bool $audit = true): StockDelivery
    {
        $this->strict = $strict;
        if (!$audit) {
            StockDelivery::disableAuditing();
        }
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->stockDelivery  = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $modelData);

        return $this->handle($stockDelivery, $this->validatedData);
    }
}
