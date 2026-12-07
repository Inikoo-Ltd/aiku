<?php

namespace App\Actions\GoodsIn\StockDelivery;

use App\Actions\GoodsIn\StockDelivery\Traits\HasStockDeliveryHydrators;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateDeliveryState;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Actions\SupplyChain\AgentInvoice\DeleteAgentInvoice;
use App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum;
use App\Models\GoodsIn\StockDelivery;
use App\Models\SupplyChain\AgentInvoice;
use App\Models\SupplyChain\AgentPayment;
use App\Models\SysAdmin\Organisation;
use App\Models\Procurement\PurchaseOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use OwenIt\Auditing\Events\AuditCustom;

class DeleteStockDelivery extends OrgAction
{
    use AsAction;
    use HasStockDeliveryHydrators;

    private StockDelivery $stockDelivery;

    private ?Organisation $agentOrganisation = null;

    private const DELETABLE_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
    ];

    private const AGENT_DELIVERABLE_STATES = [
        StockDeliveryStateEnum::IN_PROCESS,
        StockDeliveryStateEnum::CONFIRMED,
        StockDeliveryStateEnum::READY_TO_SHIP,
        StockDeliveryStateEnum::DISPATCHED,
    ];

    public const RESPONSIBILITY_PHRASE = 'I accept responsibility';

    public const MIN_REASON_LENGTH = 5;

    public static function isAgentDelivery(StockDelivery $stockDelivery): bool
    {
        return $stockDelivery->parent_type === 'OrgAgent';
    }

    /**
     * A container still in process has not moved yet, so its reason is enough without the typed phrase.
     */
    public static function needsResponsibility(StockDelivery $stockDelivery): bool
    {
        return self::isAgentDelivery($stockDelivery) && $stockDelivery->state !== StockDeliveryStateEnum::IN_PROCESS;
    }

    public static function acceptsResponsibility(?string $typed): bool
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $typed), " .\t\n")) === mb_strtolower(self::RESPONSIBILITY_PHRASE);
    }

    /**
     * Why an agent's container can not be deleted, or null when it can: only before it is received, since receiving
     * settles its purchase orders, and never while money, costs or claims are recorded against it. The agent deletes
     * its invoice first; the client organisation's procurement deletes it with the container, under the same checks
     * as DeleteAgentInvoice.
     */
    public static function agentDeliveryRefusal(StockDelivery $stockDelivery, bool $deletesAgentInvoice = false): ?string
    {
        if (!in_array($stockDelivery->state, self::AGENT_DELIVERABLE_STATES, true) || $stockDelivery->items()->where('unit_quantity_placed', '>', 0)->exists()) {
            return __(':reference is already received, unreceive it before deleting it', ['reference' => $stockDelivery->reference]);
        }

        $agentInvoice = self::agentInvoiceInProcess($stockDelivery);
        if ($agentInvoice && !$deletesAgentInvoice) {
            return __(':reference has the invoice :invoice, the agent has to delete the invoice first', ['reference' => $stockDelivery->reference, 'invoice' => $agentInvoice->reference]);
        }

        if ($agentInvoice && $invoiceRefusal = DeleteAgentInvoice::refusal($agentInvoice)) {
            return __(':reference has the invoice :invoice, which can not be deleted: :refusal', ['reference' => $stockDelivery->reference, 'invoice' => $agentInvoice->reference, 'refusal' => $invoiceRefusal]);
        }

        return self::recordsRefusal($stockDelivery, $agentInvoice);
    }

    public static function agentInvoiceInProcess(StockDelivery $stockDelivery): ?AgentInvoice
    {
        if ($stockDelivery->state !== StockDeliveryStateEnum::IN_PROCESS) {
            return null;
        }

        return $stockDelivery->agentInvoice()->where('source', StockDeliveryInvoiceSourceEnum::AGENT)->first();
    }

    /**
     * Money, costs and claims recorded against a delivery, whatever its state, that a delete would leave behind. The
     * automatic agent fee of an invoice deleted with the container goes with it, so it is not counted.
     */
    public static function recordsRefusal(StockDelivery $stockDelivery, ?AgentInvoice $deletedAgentInvoice = null): ?string
    {
        $automaticFeeIds = $deletedAgentInvoice ? DeleteAgentInvoice::automaticFees($deletedAgentInvoice)->modelKeys() : [];
        $hasLedgerLines  = $stockDelivery->agentLedgerEntries()->whereNotIn('id', $automaticFeeIds)->exists();

        return match (true) {
            $hasLedgerLines                                                                                => __(':reference has lines in the agent ledger, remove them first: :lines', ['reference' => $stockDelivery->reference, 'lines' => self::agentLedgerLines($stockDelivery, $automaticFeeIds)]),
            $stockDelivery->supplierPayments()->exists()                                                   => __(':reference has payments or deposits, remove them first', ['reference' => $stockDelivery->reference]),
            $stockDelivery->claims()->exists()                                                             => __(':reference has claims, remove them first', ['reference' => $stockDelivery->reference]),
            $stockDelivery->costs()->whereNotNull('amount')->where('amount', '!=', 0)->exists(),
            $stockDelivery->serviceInvoices()->exists()                                                    => __(':reference has costs or service invoices, remove them first', ['reference' => $stockDelivery->reference]),
            default                                                                                        => null,
        };
    }

    /**
     * @param  array<int, int>  $exceptIds
     */
    private static function agentLedgerLines(StockDelivery $stockDelivery, array $exceptIds = []): string
    {
        $typeLabels = AgentPaymentTypeEnum::labels();

        return $stockDelivery->agentLedgerEntries()
            ->whereNotIn('id', $exceptIds)
            ->orderBy('id')
            ->get()
            ->map(fn (AgentPayment $line) => $typeLabels[$line->type->value].($line->reference ? " ($line->reference)" : ''))
            ->unique()
            ->implode(', ');
    }

    /**
     * The organisation's procurement staff, or the agent's staff for the agent's own containers.
     */
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction || $request->user()->authTo("procurement.{$this->organisation->id}.edit")) {
            return true;
        }

        $agentOrganisation = self::isAgentDelivery($this->stockDelivery) ? $this->stockDelivery->agent?->organisation : null;
        if ($agentOrganisation && $request->user()->authTo("procurement.$agentOrganisation->id.edit")) {
            $this->agentOrganisation = $agentOrganisation;

            return true;
        }

        return false;
    }

    public function rules(): array
    {
        return [
            'responsibility' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reason'         => ['sometimes', 'nullable', 'string', 'max:1000'],
            'from_agent'     => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Keeps why it was deleted on the row and in its history.
     */
    public static function recordDeletion(StockDelivery|PurchaseOrder $model, string $reason): void
    {
        $model->update(['data' => [...($model->data ?? []), 'deletion' => ['reason' => $reason, 'user_id' => auth()->id(), 'deleted_at' => now()->toIso8601String()]]]);

        $model->auditEvent     = 'deleted';
        $model->isCustomEvent  = true;
        $model->auditCustomOld = [];
        $model->auditCustomNew = ['deletion_reason' => $reason];
        Event::dispatch(new AuditCustom($model));
        $model->isCustomEvent = false;
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->asAction && $this->stockDelivery->isManagedByPartner()) {
            $validator->errors()->add('state', __('This delivery is managed by the partner until you receive it'));
        }

        if (self::isAgentDelivery($this->stockDelivery)) {
            if ($refusal = self::agentDeliveryRefusal($this->stockDelivery, $this->deletesAgentInvoice())) {
                $validator->errors()->add('state', $refusal);
            }
            if ($this->agentOrganisation && $this->stockDelivery->state !== StockDeliveryStateEnum::IN_PROCESS) {
                $validator->errors()->add('state', __('The agent can delete a container only while it is in process'));
            }
            if (!$this->asAction && self::needsResponsibility($this->stockDelivery) && !self::acceptsResponsibility($this->get('responsibility'))) {
                $validator->errors()->add('responsibility', __('Type ":phrase" to delete it', ['phrase' => self::RESPONSIBILITY_PHRASE]));
            }
            if (!$this->asAction && mb_strlen(trim((string) $this->get('reason'))) < self::MIN_REASON_LENGTH) {
                $validator->errors()->add('reason', __('Say why you are deleting it'));
            }

            return;
        }

        if (!in_array($this->stockDelivery->state, self::DELETABLE_STATES, true)) {
            $validator->errors()->add('state', __('You can not delete this stock delivery with state :state', ['state' => $this->stockDelivery->state->value]));
        }
    }

    /**
     * Only a person with procurement edit on the client organisation; the agent's staff delete their invoice first.
     */
    private function deletesAgentInvoice(): bool
    {
        return !$this->asAction && !$this->agentOrganisation;
    }

    public function handle(StockDelivery $stockDelivery, ?string $reason = null, bool $deletesAgentInvoice = false): ?PurchaseOrder
    {
        $purchaseOrders        = $stockDelivery->purchaseOrders()->get();
        $redirectPurchaseOrder = $purchaseOrders->first();

        DB::transaction(function () use ($stockDelivery, $reason, $deletesAgentInvoice) {
            $agentInvoice = $deletesAgentInvoice ? self::agentInvoiceInProcess($stockDelivery) : null;
            if ($agentInvoice) {
                DeleteAgentInvoice::make()->handle($agentInvoice, (string) $reason);
                $stockDelivery->refresh();
            }

            if ($reason) {
                self::recordDeletion($stockDelivery, $reason);
            }

            $stockDelivery->items()->delete();
            $stockDelivery->purchaseOrders()->detach();
            $stockDelivery->delete();
        });

        foreach ($purchaseOrders as $purchaseOrder) {
            PurchaseOrderHydrateDeliveryState::run($purchaseOrder);
        }

        $this->runStockDeliveryHydrators($stockDelivery);

        return $redirectPurchaseOrder;
    }

    public function asController(StockDelivery $stockDelivery, ActionRequest $request): ?PurchaseOrder
    {
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, $request);

        return $this->handle($stockDelivery, trim((string) $this->get('reason')) ?: null, $this->deletesAgentInvoice());
    }

    public function action(StockDelivery $stockDelivery, ?string $reason = null): ?PurchaseOrder
    {
        $this->asAction      = true;
        $this->stockDelivery = $stockDelivery;
        $this->initialisation($stockDelivery->organisation, []);

        return $this->handle($stockDelivery, $reason);
    }

    public function htmlResponse(?PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $isContainer       = self::isAgentDelivery($this->stockDelivery);
        $agentOrganisation = $this->agentOrganisation
            ?? ($isContainer && $this->get('from_agent') ? $this->stockDelivery->agent?->organisation : null);

        if ($agentOrganisation) {
            return redirect()->route('grp.org.agent.stock_deliveries.index', ['organisation' => $agentOrganisation->slug]);
        }

        if ($isContainer || !$purchaseOrder) {
            return redirect()->route('grp.org.procurement.stock_deliveries.index', ['organisation' => $this->stockDelivery->organisation->slug]);
        }

        return redirect()->route('grp.org.procurement.purchase_orders.show', [
            'organisation'  => $purchaseOrder->organisation->slug,
            'purchaseOrder' => $purchaseOrder->slug,
        ]);
    }
}
