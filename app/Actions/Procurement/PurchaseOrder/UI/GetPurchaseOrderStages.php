<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 15 Oct 2026 09:00:00 Central European Summer Time, Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrder\UI;

use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\Procurement\AgentGoodsReceipt\StoreAgentGoodsReceipt;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentProductsInProduction;
use App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\AgentGoodsReceipt\AgentGoodsReceiptStateEnum;
use App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStageEnum as Stage;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\Procurement\AgentGoodsReceipt;
use App\Models\Procurement\AgentGoodsReceiptItem;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\User;
use App\Actions\SupplyChain\UI\ShowSupplyChainPurchaseOrderJourney;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Where a purchase order stands in its stages. A delivery stage counts as reached only when every live
 * delivery of the order reached it, dated by the last of them, so the order shows its slowest delivery.
 * In warehouse is reached when the first goods reach the agent warehouse; it is checked and packed once every
 * line is received in full and all of it is checked, or packed. It shows only on orders through an agent that
 * receives goods in its own warehouse, and, as nobody records it by hand, marking a later stage never asks for it.
 * Handed over (Clean Hand Over) means the order is ready to be put on a shipment. It is done when the agent marked it,
 * when every Ready to Roll check is done (RecordPurchaseOrderHandedOverWhenReady records it), when a delivery is
 * dispatched (noting the checks it went without) and, for an agent that sends goods on the next container (cho_mode),
 * when every line is received in full and packed in the agent warehouse, or every item is in a container, so that
 * mode does not offer the mark: agents read it as the supplier handing the goods to them (HELP-4292). A date already
 * marked can still be cleared.
 * On an order through an agent, Ready is also reached once every line is in a container, packed first or not: the QC
 * mark is then optional. With the agent warehouse, production done is filled by the goods receipts, so it shows under
 * In warehouse and is never marked by hand.
 * A deposit not required is never asked for, but it is not reached either until a later stage is: a sent order without
 * one stays at Submitted rather than looking as if its deposit was paid (HELP-4315). A deposit owed and passed by a
 * later stage without a payment shows as unpaid, never as done.
 */
class GetPurchaseOrderStages
{
    use AsObject;

    private const array WAREHOUSE_COLUMNS = ['warehouse_arrived_at', 'warehouse_checked_at', 'warehouse_packed_at'];

    private array $warehouseDates = [];

    private array $usesAgentWarehouse = [];

    private array $allOnContainersAt = [];

    public const array SHIPPED_STATES = [
        StockDeliveryStateEnum::DISPATCHED,
        StockDeliveryStateEnum::RECEIVED,
        StockDeliveryStateEnum::CHECKED,
        StockDeliveryStateEnum::BOOKING_IN,
        StockDeliveryStateEnum::BOOKED_IN,
        StockDeliveryStateEnum::PLACED,
    ];

    private const array RECEIVED_STATES = [
        StockDeliveryStateEnum::RECEIVED,
        StockDeliveryStateEnum::CHECKED,
        StockDeliveryStateEnum::BOOKING_IN,
        StockDeliveryStateEnum::BOOKED_IN,
        StockDeliveryStateEnum::PLACED,
    ];

    /**
     * @return array<string, array{recorded: bool, reached: bool, date: ?Carbon, user_id: ?int, deliveries: ?array{reached: int, total: int}}>
     */
    public function handle(PurchaseOrder $purchaseOrder): array
    {
        $deliveries = $this->liveDeliveries($purchaseOrder);

        $stages = [];
        foreach ($this->stagesOf($purchaseOrder) as $stage) {
            $stages[$stage->value] = match (true) {
                $stage->isDeliveryStage()     => $this->deliveryStage($purchaseOrder, $stage, $deliveries),
                $stage === Stage::IN_WAREHOUSE => [
                    'recorded'   => $this->warehouseDates($purchaseOrder)['warehouse_arrived_at'] !== null || $purchaseOrder->stageSkip('in_warehouse') !== null,
                    'date'       => $this->warehouseDates($purchaseOrder)['warehouse_arrived_at'],
                    'user_id'    => null,
                    'deliveries' => null,
                ],
                $stage === Stage::READY && $purchaseOrder->qc_passed_at === null && $this->allOnContainersAt($purchaseOrder) !== null => [
                    'recorded'   => true,
                    'date'       => $this->allOnContainersAt($purchaseOrder),
                    'user_id'    => null,
                    'deliveries' => null,
                ],
                $stage === Stage::HANDED_OVER => $this->handedOverStage($purchaseOrder, $deliveries),
                default => [
                    'recorded'   => $purchaseOrder->{$stage->column()} !== null
                        || ($stage === Stage::READY && $purchaseOrder->stageSkip('qc') !== null)
                        || ($stage === Stage::SUBMITTED && $purchaseOrder->state !== PurchaseOrderStateEnum::IN_PROCESS)
                        || ($stage === Stage::DEPOSIT_PAID && $this->depositNotRequired($purchaseOrder)),
                    'date'       => $purchaseOrder->{$stage->column()},
                    'user_id'    => $purchaseOrder->stageMarkUserId($stage->column()),
                    'deliveries' => null,
                ],
            };
        }

        $laterReached = false;
        foreach (array_reverse(array_keys($stages)) as $key) {
            $laterReached            = $laterReached || ($stages[$key]['recorded'] && !($key === Stage::DEPOSIT_PAID->value && $this->depositNotRequired($purchaseOrder)));
            $stages[$key]['reached'] = $laterReached;
        }

        return $stages;
    }

    /**
     * When the goods were handed over against the Clean Hand Over date expected for them: the buyer's approved ready
     * date, or else the plan the PO journey board draws. Null until the goods are handed over or while no date is expected.
     *
     * @return array{handed_over_at: Carbon, expected_at: Carbon, days_late: int}|null
     */
    public function handOverTiming(PurchaseOrder $purchaseOrder): ?array
    {
        $handedOver = $this->handedOverStage($purchaseOrder, $this->liveDeliveries($purchaseOrder));
        if (!$handedOver['recorded'] || !$handedOver['date']) {
            return null;
        }

        $expectedAt = $purchaseOrder->approved_ready_at ?? ($this->expectedDates($purchaseOrder)[Stage::HANDED_OVER->value]['planned'] ?? null);
        if (!$expectedAt) {
            return null;
        }

        $handedOverAt = Carbon::parse($handedOver['date'])->startOfDay();
        $expectedAt   = Carbon::parse($expectedAt)->startOfDay();

        return [
            'handed_over_at' => $handedOverAt,
            'expected_at'    => $expectedAt,
            'days_late'      => max(0, (int) $expectedAt->diffInDays($handedOverAt, false)),
        ];
    }

    /**
     * @return array{recorded: bool, date: ?Carbon, user_id: ?int, deliveries: null}
     */
    private function handedOverStage(PurchaseOrder $purchaseOrder, Collection $deliveries): array
    {
        $dispatched   = $deliveries->filter(fn (StockDelivery $delivery) => in_array($delivery->state, self::SHIPPED_STATES));
        $isDispatched = $deliveries->isEmpty()
            ? in_array(StockDeliveryStateEnum::tryFrom((string) $purchaseOrder->delivery_state?->value), self::SHIPPED_STATES)
            : $dispatched->isNotEmpty();
        $dispatchedAt = $dispatched->pluck('dispatched_at')->filter()->min()
            ?? ($purchaseOrder->isAgentOrder() ? null : $dispatched->pluck('received_at')->filter()->min());
        $sendsOnNextContainer = $purchaseOrder->choMode() === 'next_container';
        $onContainers         = $sendsOnNextContainer ? $this->allOnContainersAt($purchaseOrder) : null;
        $packedAt             = $sendsOnNextContainer ? $this->warehouseDates($purchaseOrder)['warehouse_packed_at'] : null;

        $date = $onContainers || $packedAt
            ? collect([$purchaseOrder->handed_over_at, $onContainers, $packedAt, $dispatchedAt])->filter()->min()
            : ($purchaseOrder->handed_over_at ?? $dispatchedAt);

        return [
            'recorded'   => $purchaseOrder->handed_over_at !== null || $isDispatched || $onContainers !== null || $packedAt !== null,
            'date'       => $date,
            'user_id'    => $purchaseOrder->stageMarkUserId('handed_over_at'),
            'deliveries' => null,
        ];
    }

    /**
     * What marking this date passes over without it being recorded: earlier stages, and the stage's gate. Clean Hand
     * Over does not ask for the earlier stages: agents record it whether or not the buyer recorded the deposit or QC.
     *
     * @return string[]
     */
    public function skippedBy(PurchaseOrder $purchaseOrder, string $field, array $stages): array
    {
        $stage   = Stage::ofField($field);
        $skipped = [];

        if ($field === $stage->column() && $stage !== Stage::HANDED_OVER) {
            foreach (Stage::cases() as $earlier) {
                if ($earlier->position() >= $stage->position()) {
                    break;
                }
                if ($earlier !== Stage::IN_WAREHOUSE && isset($stages[$earlier->value]) && !$stages[$earlier->value]['recorded']) {
                    $skipped[] = Stage::labels()[$earlier->value];
                }
            }
        }

        foreach (Stage::FIELD_GATES[$field] ?? [] as $gate) {
            if ($gate instanceof PurchaseOrderAttachmentScopeEnum) {
                if (!$this->evidenceCount($purchaseOrder, $gate)) {
                    $skipped[] = PurchaseOrderAttachmentScopeEnum::labels()[$gate->value];
                }
            } elseif ($purchaseOrder->{$gate} === null && !($gate === 'sample_approved_at' && $purchaseOrder->stageSkip('sample'))) {
                $skipped[] = Stage::fieldLabels()[$gate];
            }
        }

        if ($field === 'handed_over_at' && $purchaseOrder->isWaitingForSample()) {
            $skipped[] = Stage::fieldLabels()['sample_approved_at'];
        }

        if ($field === 'qc_passed_at') {
            array_push($skipped, ...GetPurchaseOrderCompliance::make()->missingSupplierOnly($purchaseOrder));
        }

        if ($field === 'compliance_complete_at') {
            array_push($skipped, ...GetPurchaseOrderCompliance::make()->missingRequired($purchaseOrder));
        }

        return $skipped;
    }

    /**
     * No deposit is owed when the buyer set it to none, or, on an order straight to a supplier, when none was set.
     */
    public function depositNotRequired(PurchaseOrder $purchaseOrder): bool
    {
        if ($purchaseOrder->deposit_paid_at !== null) {
            return false;
        }

        return $purchaseOrder->deposit_amount === null
            ? !$purchaseOrder->isAgentOrder()
            : (float) $purchaseOrder->deposit_amount == 0;
    }

    /**
     * The buyer marked No deposit needed (or set the deposit to none) and nothing was paid: the money box says so
     * rather than showing a paid amount of zero (HELP-5235).
     */
    public function depositMarkedNotRequired(PurchaseOrder $purchaseOrder): bool
    {
        return $this->depositNotRequired($purchaseOrder) && !$this->depositChoicePending($purchaseOrder);
    }

    /**
     * The date the Expected CHO date dialog opens on: the date the supplier proposed, else, on an order straight to a
     * supplier, the production time set on the supplier counted from the day the terms were agreed (today while they are
     * not) or from the sample approval when one is required, else the PO journey plan (HELP-5235).
     *
     * @return array{suggested: ?string, suggested_note: ?string}
     */
    private function suggestedHandOver(PurchaseOrder $purchaseOrder, array $expected): array
    {
        if ($purchaseOrder->proposed_ready_at) {
            return ['suggested' => $purchaseOrder->proposed_ready_at, 'suggested_note' => __('The date the supplier proposed.')];
        }

        $waitsForSample = $purchaseOrder->sample_required && $purchaseOrder->sample_approved_at === null;
        $supplier       = $purchaseOrder->supplier_id && !$purchaseOrder->isAgentOrder() && !$waitsForSample ? DB::table('suppliers')->where('id', $purchaseOrder->supplier_id)->first(['name', 'data']) : null;
        $productionDays = $supplier ? (int) Arr::get(json_decode((string) $supplier->data, true) ?: [], 'production_waiting_time') : 0;
        if ($productionDays > 0) {
            $from           = Carbon::parse(collect([$purchaseOrder->confirmed_at, $purchaseOrder->sample_approved_at])->filter()->max() ?? now());
            $fromSample     = $purchaseOrder->sample_approved_at !== null && $from->eq($purchaseOrder->sample_approved_at);

            return [
                'suggested'      => $from->copy()->startOfDay()->addDays($productionDays)->toDateString(),
                'suggested_note' => match (true) {
                    $fromSample => __(':days days production time set on :supplier, counted from the sample approval.', ['days' => $productionDays, 'supplier' => $supplier->name]),
                    $purchaseOrder->confirmed_at !== null => __(':days days production time set on :supplier, counted from when the terms were agreed.', ['days' => $productionDays, 'supplier' => $supplier->name]),
                    default => __(':days days production time set on :supplier, counted from today.', ['days' => $productionDays, 'supplier' => $supplier->name]),
                },
            ];
        }

        $planned = $expected[Stage::HANDED_OVER->value] ?? null;

        return ['suggested' => $planned['date'] ?? null, 'suggested_note' => $planned['note'] ?? null];
    }

    /**
     * A submitted order straight to a supplier with no deposit set still waits for the terms to be agreed, so its
     * deposit stage is not shown as not required until someone marks No deposit needed.
     */
    private function depositChoicePending(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->state === PurchaseOrderStateEnum::SUBMITTED
            && $purchaseOrder->deposit_amount === null
            && $purchaseOrder->deposit_paid_at === null;
    }

    /**
     * The stage the order is at: the one after the furthest stage reached or skipped. A submitted order is at
     * Agreement until the terms are agreed, whatever was recorded after it.
     */
    public function openStage(PurchaseOrder $purchaseOrder, array $stages): ?Stage
    {
        if ($purchaseOrder->state === PurchaseOrderStateEnum::SUBMITTED) {
            return Stage::DEPOSIT_PAID;
        }

        $open = null;
        foreach (array_reverse($this->stagesOf($purchaseOrder)) as $stage) {
            if (($stages[$stage->value]['reached'] ?? false) || in_array($stage, [Stage::SUBMITTED, Stage::DEPOSIT_PAID])) {
                return $open;
            }
            $open = $stage;
        }

        return $open;
    }

    /**
     * Why a person can not record or skip this stage yet, null when they can. Stages go strictly in order: only the
     * stage the order is at, and those before it, take marks and skips. Automatic paths (imports, payments,
     * containers) never ask.
     */
    public function blockedReason(PurchaseOrder $purchaseOrder, Stage $stage, array $stages): ?string
    {
        $open = $this->openStage($purchaseOrder, $stages);
        if ($open === null || $stage->position() <= $open->position()) {
            return null;
        }

        return $open === Stage::DEPOSIT_PAID && $purchaseOrder->state === PurchaseOrderStateEnum::SUBMITTED
            ? __('Agree the terms first: pay the deposit or mark No deposit needed')
            : __('Finish :stage first', ['stage' => Stage::labels()[$open->value]]);
    }

    /**
     * Whether what a skip stands in for is already recorded, so there is nothing to skip.
     */
    public function isSkipRecorded(PurchaseOrder $purchaseOrder, string $key, array $stages): bool
    {
        if ($purchaseOrder->stageSkip($key) !== null) {
            return false;
        }

        return match ($key) {
            'sample'       => $purchaseOrder->sample_approved_at !== null,
            'in_warehouse' => (bool) ($stages['in_warehouse']['recorded'] ?? false),
            'qc'           => (bool) ($stages['ready']['recorded'] ?? false),
            'compliance'   => true,
            'handed_over'  => (bool) ($stages['handed_over']['recorded'] ?? false),
            default        => false,
        };
    }

    /**
     * The documents uploaded at a stage. The shipping quote of an order whose shipping the buyer books is uploaded at
     * Clean Hand Over, and only the buyer sees it.
     *
     * @return list<PurchaseOrderAttachmentScopeEnum>
     */
    public function stageEvidence(PurchaseOrder $purchaseOrder, Stage $stage, bool $buyerView = true): array
    {
        if ($stage === Stage::HANDED_OVER && $buyerView && $purchaseOrder->buyerBooksShipping()) {
            return [PurchaseOrderAttachmentScopeEnum::SHIPPING_QUOTE];
        }

        return $stage->evidence();
    }

    public function evidenceCount(PurchaseOrder $purchaseOrder, PurchaseOrderAttachmentScopeEnum $scope): int
    {
        return $purchaseOrder->attachments()->wherePivot('scope', $scope->value)->count();
    }

    /**
     * @param string[] $markableFields
     */
    /**
     * @param string[] $markableFields
     * @param string[] $skippableKeys
     */
    public function forUi(PurchaseOrder $purchaseOrder, array $markableFields, array $skippableKeys = [], bool $buyerView = true): array
    {
        $stages     = $this->handle($purchaseOrder);
        $deliveries = $this->liveDeliveries($purchaseOrder);
        $fieldLabels = Stage::fieldLabels();

        $steps = [];
        foreach ($this->stagesOf($purchaseOrder) as $stage) {
            foreach ($this->stepsOf($purchaseOrder, $stage) as $column) {
                $steps[$stage->value][] = $this->step($purchaseOrder, $deliveries, $column);
            }
        }

        $userIds = collect($stages)->pluck('user_id')
            ->merge(collect($steps)->flatten(1)->pluck('user_id'))
            ->filter()->unique();
        $names = $userIds->isEmpty() ? collect() : User::whereIn('id', $userIds)->get(['id', 'contact_name', 'username'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->contact_name ?: $user->username]);

        $skipUserIds = collect($purchaseOrder->data['stage_skips'] ?? [])->pluck('user_id')->filter()->unique();
        $skipNames   = $skipUserIds->isEmpty() ? collect() : User::whereIn('id', $skipUserIds)->get(['id', 'contact_name', 'username'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->contact_name ?: $user->username]);

        $agentTexts = $purchaseOrder->isAgentOrder() && $purchaseOrder->agent ? $purchaseOrder->agent->poJourney()['stages'] : [];
        $current  = collect($stages)->filter(fn (array $stage) => $stage['reached'])->keys()->last();
        $expected = $this->expectedDates($purchaseOrder);
        $today    = now()->startOfDay();

        return collect($this->stagesOf($purchaseOrder))->values()->map(fn (Stage $stage, int $index) => [
            'key'         => $stage->value,
            'number'      => $index + 1,
            'phase'       => match (true) {
                $stage === Stage::SUBMITTED => 'procurement',
                in_array($stage, [Stage::ARRIVED, Stage::RECEIVED]) => 'delivery',
                $purchaseOrder->isAgentOrder() => 'agent',
                default => 'supplier',
            },
            'label'       => $agentTexts[$stage->value]['label'] ?? Stage::labels()[$stage->value],
            'description' => $agentTexts[$stage->value]['description'] ?? Stage::descriptions()[$stage->value],
            'caption'     => Stage::captions()[$stage->value] ?? null,
            'reached'     => $stages[$stage->value]['reached'],
            'current'     => $stage->value === $current,
            'date'        => $stages[$stage->value]['date']
                ?? ($stage === Stage::DEPOSIT_PAID && $this->depositNotRequired($purchaseOrder) ? Arr::get($purchaseOrder->data, 'deposit_not_required_at') : null),
            'by'          => $names->get($stages[$stage->value]['user_id']),
            'expected'    => $expected[$stage->value]['date'] ?? null,
            'expected_note' => $expected[$stage->value]['note'] ?? null,
            'planned'     => $expected[$stage->value]['planned'] ?? null,
            'planned_note' => $expected[$stage->value]['planned_note'] ?? null,
            'days_late'   => !$stages[$stage->value]['reached'] && isset($expected[$stage->value]) && Carbon::parse($expected[$stage->value]['date'])->lt($today)
                ? (int) Carbon::parse($expected[$stage->value]['date'])->diffInDays($today)
                : 0,
            'deliveries'  => $stages[$stage->value]['deliveries'],
            'received_lines' => $stage === Stage::IN_WAREHOUSE && $this->usesAgentWarehouse($purchaseOrder) ? $this->receivedLineCounts($purchaseOrder) : null,
            'note'        => match (true) {
                $stage === Stage::SUBMITTED && (bool) $purchaseOrder->agent_reference => __('Agent\'s number: :number', ['number' => $purchaseOrder->agent_reference]),
                $stage === Stage::DEPOSIT_PAID && ($paidByAgent = $this->paidByAgentNote($purchaseOrder)) !== null => $paidByAgent,
                $stage === Stage::READY && $purchaseOrder->qc_passed_at === null && $this->allOnContainersAt($purchaseOrder) !== null => __('Every item is in a container, QC not recorded'),
                $stage === Stage::HANDED_OVER && RecordPurchaseOrderHandedOverWhenReady::wasRecordedAutomatically($purchaseOrder) => __('Recorded when every Ready to Roll check was done'),
                $stage === Stage::HANDED_OVER && $purchaseOrder->handed_over_at === null && $stages[$stage->value]['recorded'] => match (true) {
                    $purchaseOrder->choMode() !== 'next_container'    => $this->dispatchedWithoutHandOverNote($purchaseOrder, $deliveries),
                    $this->allOnContainersAt($purchaseOrder) !== null => __('Every item is in a container'),
                    default                                           => __('Received in full and packed in the agent warehouse'),
                },
                default => null,
            },
            'checks'      => $stage === Stage::READY ? $this->readyChecks($purchaseOrder) : null,
            'not_required' => $stage === Stage::DEPOSIT_PAID && $this->depositNotRequired($purchaseOrder) && !$this->depositChoicePending($purchaseOrder),
            'unpaid'       => $stage === Stage::DEPOSIT_PAID && $stages[$stage->value]['reached'] && $purchaseOrder->deposit_paid_at === null && !$this->depositNotRequired($purchaseOrder),
            'deposit_request' => $stage === Stage::DEPOSIT_PAID ? $this->pendingSupplierDepositRequest($purchaseOrder) : null,
            'steps'       => collect($steps[$stage->value] ?? [])->map(fn (array $step) => [
                'key'   => $step['key'],
                'label' => $step['label'],
                'date'  => $step['date'],
                'by'    => $names->get($step['user_id']),
                'note'  => $this->stepNote($step, $steps[$stage->value] ?? []),
                'expected' => $step['key'] === 'approved_ready_at' && $step['date'] === null ? ($expected[Stage::HANDED_OVER->value]['date'] ?? null) : null,
                'expected_note' => $step['key'] === 'approved_ready_at' && $step['date'] === null ? ($expected[Stage::HANDED_OVER->value]['note'] ?? null) : null,
                'days_to_cho' => $step['key'] === 'approved_ready_at' ? $this->daysToHandOver($step['date'] ?? ($expected[Stage::HANDED_OVER->value]['date'] ?? null), $stages, $today) : null,
            ])->all(),
            'evidence'    => collect($this->stageEvidence($purchaseOrder, $stage, $buyerView))->map(fn (PurchaseOrderAttachmentScopeEnum $scope) => [
                'scope' => $scope->value,
                'label' => PurchaseOrderAttachmentScopeEnum::labels()[$scope->value],
                'count' => $this->evidenceCount($purchaseOrder, $scope),
            ])->all(),
            'marks'       => collect(Stage::MARKABLE_FIELDS)
                ->filter(
                    fn (Stage $fieldStage, string $field) => $fieldStage === $stage && in_array($field, $markableFields)
                        && !($field === 'produced_at' && $this->usesAgentWarehouse($purchaseOrder))
                        && !($field === 'handed_over_at' && $this->hidesHandedOver($purchaseOrder))
                )
                ->keys()
                ->map(fn (string $field) => [
                    'field'   => $field,
                    'label'   => $fieldLabels[$field],
                    'date'    => $purchaseOrder->{$field},
                    'blocked' => $purchaseOrder->{$field} === null ? $this->blockedReason($purchaseOrder, $stage, $stages) : null,
                    'skipped' => $this->skippedBy($purchaseOrder, $field, $stages),
                    'planned' => in_array($field, Stage::PLANNED_FIELDS),
                    ...($field === 'approved_ready_at' ? $this->suggestedHandOver($purchaseOrder, $expected) : ['suggested' => null]),
                ])->values()->all(),
            'skips'       => collect(Stage::SKIPS)
                ->filter(fn (Stage $skipStage, string $key) => $skipStage === $stage && in_array($key, $skippableKeys)
                    && !($key === 'handed_over' && $this->hidesHandedOver($purchaseOrder))
                    && !$this->isSkipRecorded($purchaseOrder, $key, $stages))
                ->keys()
                ->map(fn (string $key) => [
                    'key'         => $key,
                    'label'       => Stage::skipLabels()[$key],
                    'description' => Stage::skipDescriptions()[$key],
                    'skipped'     => ($skip = $purchaseOrder->stageSkip($key)) ? [
                        'at'     => $skip['at'],
                        'by'     => $skipNames->get($skip['user_id']),
                        'reason' => $skip['reason'],
                    ] : null,
                    'blocked'     => $this->blockedReason($purchaseOrder, $stage, $stages),
                ])->values()->all(),
        ])->all();
    }

    /**
     * The deposit the supplier asked for from its portal, while it is still not paid.
     *
     * @return array{percentage: int|float, amount: float, currency_code: string|null, requested_at: string|null}|null
     */
    private function pendingSupplierDepositRequest(PurchaseOrder $purchaseOrder): ?array
    {
        $request = Arr::get($purchaseOrder->data ?? [], 'supplier_deposit_request');
        if (!$request || $purchaseOrder->deposit_paid_at !== null || $purchaseOrder->isDepositPaid()) {
            return null;
        }

        return [
            'percentage'    => $request['percentage'],
            'amount'        => (float) $request['amount'],
            'currency_code' => $purchaseOrder->currency?->code,
            'requested_at'  => $request['requested_at'] ?? null,
        ];
    }

    /**
     * On an agent order the agent pays the supplier from its ledger: what it paid against the goods value.
     */
    private function paidByAgentNote(PurchaseOrder $purchaseOrder): ?string
    {
        if (!$purchaseOrder->isAgentOrder()) {
            return null;
        }

        $paid = round((float) DB::table('agent_payments')
            ->where('purchase_order_id', $purchaseOrder->id)
            ->whereIn('type', AgentPaymentTypeEnum::supplierPaymentValues())
            ->whereNull('deleted_at')
            ->whereNotNull('date')
            ->sum('amount'), 2);

        if ($paid <= 0) {
            return null;
        }

        $goods       = round((float) $purchaseOrder->cost_items, 2);
        $replacement = ['paid' => number_format($paid, 2), 'goods' => number_format($goods, 2), 'currency' => $purchaseOrder->currency->code];

        return $goods > 0 && $paid >= $goods
            ? __('Paid by the agent: :currency :paid of :goods, paid in full', $replacement)
            : __('Paid by the agent: :currency :paid of :goods, part paid', $replacement);
    }

    /**
     * Days left until the Clean Hand Over date, negative once it has gone by; null when the order was handed over or has no date for it.
     */
    private function daysToHandOver(Carbon|string|null $handOverDate, array $stages, Carbon $today): ?int
    {
        if (!$handOverDate || ($stages[Stage::HANDED_OVER->value]['reached'] ?? false)) {
            return null;
        }

        return (int) $today->diffInDays(Carbon::parse($handOverDate)->startOfDay(), false);
    }

    /**
     * Each stage's expected date, from the plan the PO journey board draws for the order: the agent's or
     * supplier's lead time stretched over the stages, and the expected CHO date for QC and Clean Hand Over. The board works the
     * shipping date back from the arrival estimate, so a stage is never expected before the one ahead of it.
     * Each date carries a note saying where it came from, so a buyer can tell a plan from a promise.
     *
     * @return array<string, array{date: string, note: string, planned?: string, planned_note?: string}>
     */
    public function expectedDates(PurchaseOrder $purchaseOrder): array
    {
        $ribbon = ShowSupplyChainPurchaseOrderJourney::make()->ribbons($purchaseOrder->group, $purchaseOrder->id)->first();
        if (!$ribbon) {
            return [];
        }

        $segments      = collect($ribbon['segments'])->keyBy('key');
        $expected      = [];
        $previous      = null;
        $arrivalSource = null;
        $arrival       = function () use (&$arrivalSource, $purchaseOrder, $ribbon): string {
            return $arrivalSource ??= $this->estimatedArrivalSource($purchaseOrder, $ribbon);
        };

        foreach (Stage::cases() as $stage) {
            $segment = $segments->get($stage->value);
            $date    = $segment ? ($segment['done_at'] ?: $segment['planned_at']) : null;
            if (!$date) {
                continue;
            }

            if ($previous && $previous['date'] > $date) {
                $expected[$stage->value] = [
                    'date'         => $previous['date'],
                    'note'         => __('The plan puts it before :stage, so it takes that stage\'s date.', ['stage' => Stage::labels()[$previous['stage']]]),
                    'planned'      => max($segment['planned_at'], $previous['date']),
                    'planned_note' => $this->expectedNote($segment['planned_from'], $ribbon, $arrival),
                ];
                continue;
            }

            $expected[$stage->value] = [
                'date'         => $date,
                'note'         => $segment['done_at'] ? __('The date the PO journey board recorded for this stage.') : $this->expectedNote($segment['planned_from'], $ribbon, $arrival),
                'planned'      => $segment['planned_at'],
                'planned_note' => $this->expectedNote($segment['planned_from'], $ribbon, $arrival),
            ];
            $previous = ['stage' => $stage->value, 'date' => $date];
        }

        return $expected;
    }

    /**
     * @param array{basis: ?string, days: int, after: ?string} $plannedFrom
     * @param callable(): string $arrivalSource
     */
    private function expectedNote(array $plannedFrom, array $ribbon, callable $arrivalSource): string
    {
        $replacements = [
            'days'  => $plannedFrom['days'],
            'stage' => $plannedFrom['after'] ? (Stage::labels()[$plannedFrom['after']] ?? $plannedFrom['after']) : __('the order was created'),
        ];

        return match ($plannedFrom['basis']) {
            'lead_time'            => __(':days days after :stage: this stage\'s share of the :lead-day lead time set on :parent.', [...$replacements, 'lead' => $ribbon['lead_time'], 'parent' => $ribbon['parent_name']]),
            'stage_days'           => __(':days days after :stage, as set in the journey stage days of :parent.', [...$replacements, 'parent' => $ribbon['parent_name']]),
            'production_time'      => __(':days days after :stage, the production time set on :supplier.', [...$replacements, 'supplier' => $ribbon['supplier_name'] ?? $ribbon['parent_name']]),
            'approved_ready'       => __('The expected CHO date.'),
            'estimated_production' => __('The estimated production date given for this order.'),
            'arrival_estimate'     => $arrivalSource(),
            'before_arrival'       => __(':days days before the estimated arrival of :reference on :arrival.', [...$replacements, 'reference' => $ribbon['reference'], 'arrival' => $this->formatNoteDate($this->estimatedArrival($ribbon))]).' '.$arrivalSource(),
            default                => __(':days days after :stage, the standard length of this stage.', $replacements),
        };
    }

    private function estimatedArrival(array $ribbon): ?string
    {
        return collect($ribbon['segments'])->firstWhere('key', Stage::RECEIVED->value)['planned_at'] ?? null;
    }

    /**
     * Where the estimated arrival comes from: the order's estimated delivery days counted from its submission, or the
     * estimated arrival set on its stock delivery (HELP-5235).
     */
    private function estimatedArrivalSource(PurchaseOrder $purchaseOrder, array $ribbon): string
    {
        $arrival = $this->estimatedArrival($ribbon);

        if ($arrival && $purchaseOrder->submitted_at && $purchaseOrder->estimated_delivery_days !== null && $purchaseOrder->estimated_received_at?->toDateString() === $arrival) {
            return trim(__(':reference was submitted on :submitted with an estimated delivery time of :days days, so :reference should arrive on :arrival.', [
                'reference' => $purchaseOrder->reference,
                'arrival'   => $this->formatNoteDate($arrival),
                'submitted' => $this->formatNoteDate($purchaseOrder->submitted_at->toDateString()),
                'days'      => $purchaseOrder->estimated_delivery_days,
            ]).' '.$this->estimatedDeliveryDaysSource($purchaseOrder, $ribbon));
        }

        return $arrival
            ? __(':reference should arrive on :arrival, the estimated arrival set on the stock delivery of :reference.', ['reference' => $purchaseOrder->reference, 'arrival' => $this->formatNoteDate($arrival)])
            : __('The estimated arrival date of the delivery, or of the order while it has no delivery.');
    }

    /**
     * Why the order's estimated delivery time is what it is, told only when it still matches how it was worked out at
     * submission: the median lead time of earlier orders from the supplier, else the median lead time of its products.
     */
    private function estimatedDeliveryDaysSource(PurchaseOrder $purchaseOrder, array $ribbon): string
    {
        $estimator = UpdatePurchaseOrderStateToSubmitted::make();
        $measured  = $estimator->measureSupplierLeadTime($purchaseOrder);

        if ($measured['measured_lead_time_days'] !== null) {
            return $measured['measured_lead_time_days'] === $purchaseOrder->estimated_delivery_days
                ? __(':days days is the median time the last :count orders from :supplier took from submission to receipt.', [
                    'days'     => $purchaseOrder->estimated_delivery_days,
                    'count'    => $measured['lead_time_samples'],
                    'supplier' => $ribbon['parent_name'],
                ])
                : '';
        }

        return $estimator->medianProductDeliveryDays($purchaseOrder) === $purchaseOrder->estimated_delivery_days
            ? __(':days days is the median lead time of the products on :reference.', ['days' => $purchaseOrder->estimated_delivery_days, 'reference' => $purchaseOrder->reference])
            : '';
    }

    private function formatNoteDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->isoFormat('D MMM YYYY') : '-';
    }

    /**
     * How long the goods took from placed in stock to online on the website.
     */
    private function stepNote(array $step, array $stageSteps): ?string
    {
        if ($step['key'] === 'dispatched_at' && isset($step['count']) && $step['count']['reached'] < $step['count']['total']) {
            return __(':reached of :total dispatched', $step['count']);
        }

        $placedAt = collect($stageSteps)->firstWhere('key', 'placed_at')['date'] ?? null;
        if ($step['key'] !== 'online_at' || !$step['date'] || !$placedAt) {
            return null;
        }

        $days = (int) Carbon::parse($placedAt)->startOfDay()->diffInDays(Carbon::parse($step['date'])->startOfDay());

        return trans_choice(':count day after placed|:count days after placed', $days, ['count' => $days]);
    }

    /**
     * @return Stage[]
     */
    private function stagesOf(PurchaseOrder $purchaseOrder): array
    {
        return array_values(array_filter(Stage::cases(), fn (Stage $stage) => $stage !== Stage::IN_WAREHOUSE || $this->usesAgentWarehouse($purchaseOrder)));
    }

    /**
     * Every agent order goes through the agent warehouse, except one created before the agent's
     * goods_receipts_required_from by an agent that never recorded a goods receipt: it keeps the stages it had.
     */
    public function usesAgentWarehouse(PurchaseOrder $purchaseOrder): bool
    {
        if (!$purchaseOrder->isAgentOrder()) {
            return false;
        }

        $requiredFrom = Arr::get($purchaseOrder->agent?->settings ?? [], 'goods_receipts_required_from');

        return $this->usesAgentWarehouse[$purchaseOrder->id] ??= !$requiredFrom
            || $purchaseOrder->created_at >= Carbon::parse($requiredFrom)
            || AgentGoodsReceipt::where('agent_id', $purchaseOrder->agent_id)->where('state', AgentGoodsReceiptStateEnum::RECEIVED)->exists();
    }

    /**
     * Clean Hand Over not recorded but passed because goods were dispatched: which deliveries took them, and which
     * Ready to Roll checks were still missing.
     */
    private function dispatchedWithoutHandOverNote(PurchaseOrder $purchaseOrder, Collection $deliveries): string
    {
        $references = $deliveries
            ->filter(fn (StockDelivery $delivery) => in_array($delivery->state, self::SHIPPED_STATES))
            ->pluck('reference')
            ->implode(', ');
        $missing = collect($this->readyChecks($purchaseOrder) ?? [])
            ->reject(fn (array $check) => $check['done'] || !$check['required'])
            ->pluck('label')
            ->implode(', ');

        return match (true) {
            $references !== '' && $missing !== '' => __('Not marked: dispatched in :deliveries without :checks', ['deliveries' => $references, 'checks' => $missing]),
            $references !== ''                    => __('Not marked: dispatched in :deliveries', ['deliveries' => $references]),
            $missing !== ''                       => __('Not marked: dispatched without :checks', ['checks' => $missing]),
            default                               => __('Not marked: the goods were dispatched'),
        };
    }

    private function hidesHandedOver(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->handed_over_at === null && $purchaseOrder->choMode() === 'next_container';
    }

    /**
     * The checks the agent shows for Ready to Roll: done or not, with the date when done. Packing is the warehouse
     * packing for an agent warehouse, otherwise the production done date. With an agent warehouse QC is also done once
     * every item received is checked, when nobody recorded the QC itself.
     *
     * A QC check a person skipped counts as done, dated by the skip. Compliance is done only once completed and shows
     * as skipped until then; it is not required, as not every item needs it, so it never holds anything up.
     *
     * @return array<int, array{key: string, label: string, done: bool, date: ?Carbon, skipped: bool, required: bool, note?: string}>|null
     */
    public function readyChecks(PurchaseOrder $purchaseOrder): ?array
    {
        if (!$purchaseOrder->isAgentOrder() || !$purchaseOrder->agent) {
            return null;
        }

        $labels = Stage::readyCheckLabels();

        return collect($purchaseOrder->agent->poJourney()['ready_checks'])->map(function (string $key) use ($purchaseOrder, $labels) {
            $date = match (true) {
                $key === 'packing' && $this->usesAgentWarehouse($purchaseOrder) => $this->warehouseDates($purchaseOrder)['warehouse_packed_at'],
                $key === 'qc' && $this->usesAgentWarehouse($purchaseOrder)      => $purchaseOrder->qc_passed_at ?? $this->warehouseDates($purchaseOrder)['warehouse_checked_at'],
                default                                                         => $purchaseOrder->{Stage::READY_CHECK_FIELDS[$key]},
            };

            if ($key === 'compliance') {
                return [
                    'key'      => $key,
                    'label'    => $labels[$key],
                    'done'     => $date !== null,
                    'date'     => $date,
                    'skipped'  => $date === null,
                    'required' => false,
                ];
            }

            if ($key === 'balance' && $date === null && $this->hasNothingToPay($purchaseOrder)) {
                return [
                    'key'      => $key,
                    'label'    => $labels[$key],
                    'done'     => true,
                    'date'     => null,
                    'skipped'  => false,
                    'required' => true,
                    'note'     => __('Nothing to pay: the goods on this order cost nothing'),
                ];
            }

            $skip = $key === 'qc' && $date === null ? $purchaseOrder->stageSkip($key) : null;

            return [
                'key'      => $key,
                'label'    => $labels[$key],
                'done'     => $date !== null || $skip !== null,
                'date'     => $date ?? ($skip ? Carbon::parse($skip['at']) : null),
                'skipped'  => $skip !== null,
                'required' => true,
            ];
        })->all();
    }

    /**
     * An order whose goods cost nothing, such as one of free replacements only, has no balance to pay.
     */
    public function hasNothingToPay(PurchaseOrder $purchaseOrder): bool
    {
        return round((float) $purchaseOrder->cost_items, 2) <= 0;
    }

    /**
     * @return string[]
     */
    private function stepsOf(PurchaseOrder $purchaseOrder, Stage $stage): array
    {
        if (!$this->usesAgentWarehouse($purchaseOrder)) {
            return $stage->steps();
        }

        return match ($stage) {
            Stage::IN_WAREHOUSE => ['warehouse_arrived_at', 'produced_at', 'warehouse_checked_at', 'warehouse_packed_at'],
            Stage::READY        => array_values(array_diff($stage->steps(), ['produced_at'])),
            default             => $stage->steps(),
        };
    }

    /**
     * @return array{warehouse_arrived_at: ?Carbon, warehouse_checked_at: ?Carbon, warehouse_packed_at: ?Carbon}
     */
    /**
     * How much of the order the agent warehouse has accepted, by quantity and by lines received in full, so a stage
     * reached by a first receipt still shows what is missing.
     *
     * @return array{received: int, total: int, quantity_received: float, quantity_ordered: float}|null
     */
    private function receivedLineCounts(PurchaseOrder $purchaseOrder): ?array
    {
        $lines = $purchaseOrder->purchaseOrderTransactions()
            ->leftJoinSub(IndexAgentProductsInProduction::receivedLines(), 'received_lines', 'received_lines.purchase_order_transaction_id', 'purchase_order_transactions.id')
            ->whereNotNull('purchase_order_transactions.supplier_product_id')
            ->whereIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where purchase_order_transactions.quantity_ordered <= coalesce(received_lines.quantity_accepted, 0)) as received')
            ->selectRaw('sum(least(coalesce(received_lines.quantity_accepted, 0), purchase_order_transactions.quantity_ordered)) as quantity_received')
            ->selectRaw('sum(purchase_order_transactions.quantity_ordered) as quantity_ordered')
            ->first();

        if (!$lines || (int) $lines->total === 0) {
            return null;
        }

        return [
            'received'          => (int) $lines->received,
            'total'             => (int) $lines->total,
            'quantity_received' => (float) $lines->quantity_received,
            'quantity_ordered'  => (float) $lines->quantity_ordered,
        ];
    }

    private function warehouseDates(PurchaseOrder $purchaseOrder): array
    {
        return $this->warehouseDates[$purchaseOrder->id] ??= $this->computeWarehouseDates($purchaseOrder);
    }

    /**
     * Packed has no date of its own: the warehouse stock's last change is when it was packed, as a check can not
     * change it afterwards.
     */
    private function computeWarehouseDates(PurchaseOrder $purchaseOrder): array
    {
        $items = AgentGoodsReceiptItem::where('purchase_order_id', $purchaseOrder->id)
            ->whereHas('agentGoodsReceipt', fn ($query) => $query->where('state', AgentGoodsReceiptStateEnum::RECEIVED))
            ->with(['agentGoodsReceipt:id,received_at', 'agentWarehouseStock:id,state,quantity,updated_at'])
            ->get();

        $dates = array_fill_keys(self::WAREHOUSE_COLUMNS, null);
        if ($items->isEmpty()) {
            return $dates;
        }

        $dates['warehouse_arrived_at'] = Carbon::parse($items->min(fn (AgentGoodsReceiptItem $item) => $item->agentGoodsReceipt->received_at));
        if (!StoreAgentGoodsReceipt::make()->isReceivedInFull($purchaseOrder)) {
            return $dates;
        }

        if ($items->every(fn (AgentGoodsReceiptItem $item) => $item->checked_at !== null)) {
            $dates['warehouse_checked_at'] = $items->max('checked_at');
        }

        $stocks = $items->pluck('agentWarehouseStock')->filter(fn ($stock) => $stock && (float) $stock->quantity > 0);
        if ($stocks->isNotEmpty() && $stocks->every(fn ($stock) => $stock->state !== AgentWarehouseStockStateEnum::RECEIVED)) {
            $dates['warehouse_packed_at'] = $stocks->max('updated_at');
        }

        return $dates;
    }

    /**
     * When the last line of an order through an agent was fully put in a container, or null while any line still
     * waits for one. Cancelled lines and lines never sent do not count.
     */
    public function allOnContainersAt(PurchaseOrder $purchaseOrder): ?Carbon
    {
        if (array_key_exists($purchaseOrder->id, $this->allOnContainersAt)) {
            return $this->allOnContainersAt[$purchaseOrder->id];
        }

        if (!$purchaseOrder->isAgentOrder()) {
            return $this->allOnContainersAt[$purchaseOrder->id] = null;
        }

        $lastOnDelivery = StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction(DB::query())
            ->selectRaw('max(stock_delivery_items.created_at)');

        $lines = StoreStockDeliveryFromPurchaseOrder::withQuantityAwaitingDelivery(
            $purchaseOrder->purchaseOrderTransactions()
                ->whereNotNull('supplier_product_id')
                ->whereIn('state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED, PurchaseOrderTransactionStateEnum::SETTLED])
        )->selectSub($lastOnDelivery, 'last_on_delivery_at')->get();

        $allOnContainers = $lines->isNotEmpty()
            && $lines->every(fn ($line) => (float) $line->quantity_awaiting_delivery - (float) $line->quantity_kept_at_agent <= StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE);

        return $this->allOnContainersAt[$purchaseOrder->id] = $allOnContainers
            ? Carbon::parse($lines->max('last_on_delivery_at'))
            : null;
    }

    private function liveDeliveries(PurchaseOrder $purchaseOrder): Collection
    {
        return $purchaseOrder->stockDeliveries()
            ->whereNotIn('stock_deliveries.state', [StockDeliveryStateEnum::CANCELLED, StockDeliveryStateEnum::NOT_RECEIVED])
            ->get();
    }

    /**
     * Without a live delivery the order's own delivery state stands, as on the PO journey board, and its settled
     * date is the best date known for the goods arriving.
     */
    private function deliveryStage(PurchaseOrder $purchaseOrder, Stage $stage, Collection $deliveries): array
    {
        if ($deliveries->isEmpty()) {
            $state   = StockDeliveryStateEnum::tryFrom((string) $purchaseOrder->delivery_state?->value);
            $reached = ($state && in_array($state, self::RECEIVED_STATES)) || $purchaseOrder->closedAsOld() !== null;

            return [
                'recorded'   => $reached,
                'date'       => $reached && $stage === Stage::RECEIVED ? $purchaseOrder->settled_at : null,
                'user_id'    => null,
                'deliveries' => ['reached' => 0, 'total' => 0],
            ];
        }

        $reached = $deliveries->filter(fn (StockDelivery $delivery) => $this->deliveryReached($delivery, $stage));
        $all     = $reached->count() === $deliveries->count();

        return [
            'recorded'   => $all,
            'date'       => $all ? $reached->pluck($stage->column())->filter()->max() : null,
            'user_id'    => $all && $deliveries->count() === 1 ? $deliveries->first()->stageMarkUserId($stage->column()) : null,
            'deliveries' => ['reached' => $reached->count(), 'total' => $deliveries->count()],
        ];
    }

    private function deliveryReached(StockDelivery $delivery, Stage $stage): bool
    {
        return match ($stage) {
            Stage::ARRIVED  => $delivery->arrived_at !== null || in_array($delivery->state, self::RECEIVED_STATES),
            Stage::RECEIVED => in_array($delivery->state, self::RECEIVED_STATES),
            default         => false,
        };
    }

    private function step(PurchaseOrder $purchaseOrder, Collection $deliveries, string $column): array
    {
        $step = ['key' => $column, 'label' => Stage::fieldLabels()[$column], 'date' => null, 'user_id' => null];

        if (in_array($column, self::WAREHOUSE_COLUMNS)) {
            return [...$step, 'date' => $this->warehouseDates($purchaseOrder)[$column]];
        }

        if (in_array($column, [...$purchaseOrder->stageMarkColumns(), 'online_at'])) {
            return [...$step, 'date' => $purchaseOrder->{$column}, 'user_id' => $purchaseOrder->stageMarkUserId($column)];
        }

        $dates = $deliveries->pluck($column);
        if ($column === 'dispatched_at' && $deliveries->count() > 1) {
            $step['count'] = ['reached' => $dates->filter()->count(), 'total' => $deliveries->count()];
        }
        if ($dates->isEmpty() || $dates->contains(null)) {
            return $step;
        }

        return [
            ...$step,
            'date'    => $dates->max(),
            'user_id' => $deliveries->count() === 1 ? $deliveries->first()->stageMarkUserId($column) : null,
        ];
    }
}
