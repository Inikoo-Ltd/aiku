<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 23 Oct 2026 Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateDeliveryState;
use App\Actions\Procurement\PurchaseOrder\NotifyBuyerOfAgentStageChange;
use App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderStages;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Procurement\AgentWarehouseStock;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The agent asks the buying organisation to change the quantity ordered on a line, before or after confirming the
 * order, as long as none of the line is shipped yet; once shipped it can still be lowered to the units in containers,
 * when the supplier ships less than ordered (HELP-5318). On an order straight to a supplier there is no agent: the buyer
 * changes the quantity to what the supplier confirmed and it applies at once, keeping the old quantity on the line.
 * It applies at once too for someone who also edits the buying organisation's procurement: they would only answer
 * their own request.
 */
class AskPurchaseOrderTransactionQuantityChange extends OrgAction
{
    use WithActionUpdate;

    private PurchaseOrderTransaction $purchaseOrderTransaction;

    public static function isChangedByBuyer(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->parent_type === 'OrgSupplier' && $purchaseOrder->agent_id === null;
    }

    public static function isBuyerEditing(PurchaseOrder $purchaseOrder, ?User $user): bool
    {
        return $user !== null && $user->authTo("procurement.$purchaseOrder->organisation_id.edit");
    }

    public static function appliesAtOnce(PurchaseOrder $purchaseOrder, ?User $user): bool
    {
        return self::isChangedByBuyer($purchaseOrder) || self::isBuyerEditing($purchaseOrder, $user);
    }

    public static function isQuantityChangeable(PurchaseOrderTransaction $purchaseOrderTransaction): bool
    {
        return in_array($purchaseOrderTransaction->purchaseOrder->state, PurchaseOrderStateEnum::open())
            && in_array($purchaseOrderTransaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            && (!self::isShipped($purchaseOrderTransaction)
                || (float) $purchaseOrderTransaction->quantity_ordered - self::unitsInContainers($purchaseOrderTransaction) > StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE);
    }

    /**
     * Shipped once any of its units is in a container dispatched or further along, as the Shipped stage reads it.
     */
    public static function isShipped(PurchaseOrderTransaction $purchaseOrderTransaction): bool
    {
        return PurchaseOrderTransaction::query()
            ->whereKey($purchaseOrderTransaction->id)
            ->whereExists(fn (Builder $items) => StoreStockDeliveryFromPurchaseOrder::liveDeliveryItemsOfTransaction($items)
                ->join('stock_deliveries', 'stock_deliveries.id', 'stock_delivery_items.stock_delivery_id')
                ->whereIn('stock_deliveries.state', GetPurchaseOrderStages::SHIPPED_STATES))
            ->exists();
    }

    /**
     * Units of the line already put in a container not shipped yet: the quantity can not go below them.
     */
    public static function unitsInContainers(PurchaseOrderTransaction $purchaseOrderTransaction): float
    {
        return (float) PurchaseOrderTransaction::query()
            ->whereKey($purchaseOrderTransaction->id)
            ->selectSub(StoreStockDeliveryFromPurchaseOrder::quantityOnDelivery(), 'units_in_containers')
            ->value('units_in_containers');
    }

    /**
     * Units the agent booked in for the line, as the pull caps them: goods that exist can not be ordered away.
     */
    public static function receivedAtAgent(PurchaseOrderTransaction $purchaseOrderTransaction): float
    {
        return (float) AgentWarehouseStock::where('purchase_order_transaction_id', $purchaseOrderTransaction->id)
            ->where('quantity', '>', 0)
            ->sum('quantity');
    }

    public static function addQuantityErrors(Validator $validator, PurchaseOrderTransaction $purchaseOrderTransaction, float $quantity, string $key): void
    {
        if (!self::isQuantityChangeable($purchaseOrderTransaction)) {
            $validator->errors()->add($key, __('The quantity can only be changed until the line is shipped'));

            return;
        }

        if ($quantity > (float) $purchaseOrderTransaction->quantity_ordered && self::isShipped($purchaseOrderTransaction)) {
            $validator->errors()->add($key, __('The line is shipped, its quantity can only be lowered'));

            return;
        }

        $unitsInContainers = self::unitsInContainers($purchaseOrderTransaction);
        if ($quantity < $unitsInContainers) {
            $validator->errors()->add($key, __(':units units of this line are already in a container, take them out first to order fewer', [
                'units' => trimDecimalZeros($unitsInContainers),
            ]));

            return;
        }

        $receivedAtAgent = self::receivedAtAgent($purchaseOrderTransaction);
        if ($quantity < $receivedAtAgent) {
            $validator->errors()->add($key, __('The agent already received :units units of this line, it can not order fewer', [
                'units' => trimDecimalZeros($receivedAtAgent),
            ]));
        }
    }

    /**
     * Zero is what the supplier can not make: the line is cancelled with the note as its reason, even once production
     * started, since nobody is making it.
     */
    public static function applyQuantity(PurchaseOrderTransaction $purchaseOrderTransaction, float $quantity, ?string $note): PurchaseOrderTransaction
    {
        if ($quantity == 0) {
            return CancelPurchaseOrderTransaction::make()->action($purchaseOrderTransaction, evenInProduction: true, reason: $note);
        }

        return UpdatePurchaseOrderTransaction::make()->action($purchaseOrderTransaction, [
            'quantity_ordered' => $quantity,
        ]);
    }

    public function handle(PurchaseOrderTransaction $purchaseOrderTransaction, array $modelData, ?User $user = null): PurchaseOrderTransaction
    {
        if (self::appliesAtOnce($purchaseOrderTransaction->purchaseOrder, $user)) {
            return $this->changeByBuyer($purchaseOrderTransaction, $modelData, $user);
        }

        return $this->update($purchaseOrderTransaction, [
            'quantity_query_state'             => PurchaseOrderTransactionQuantityQueryStateEnum::PENDING,
            'quantity_query_quantity'          => round((float) $modelData['quantity_ordered'], 3),
            'quantity_query_previous_quantity' => $purchaseOrderTransaction->quantity_ordered,
            'quantity_query_note'              => $modelData['note'] ?? null,
            'quantity_queried_by_id'           => $user?->id,
            'quantity_queried_at'              => now(),
            'quantity_query_answered_at'       => null,
        ]);
    }

    /**
     * The order is locked as containers lock it when they take its items, and the quantity checked again against the
     * line as it is now.
     */
    private function changeByBuyer(PurchaseOrderTransaction $purchaseOrderTransaction, array $modelData, ?User $user): PurchaseOrderTransaction
    {
        return DB::transaction(function () use ($purchaseOrderTransaction, $modelData, $user) {
            PurchaseOrder::whereKey($purchaseOrderTransaction->purchase_order_id)->lockForUpdate()->first();
            $purchaseOrderTransaction = $purchaseOrderTransaction->refresh();
            $quantity                 = round((float) $modelData['quantity_ordered'], 3);

            $validator = ValidatorFacade::make([], []);
            self::addQuantityErrors($validator, $purchaseOrderTransaction, $quantity, 'quantity_ordered');
            if ($validator->errors()->isNotEmpty()) {
                throw new ValidationException($validator);
            }

            $previousQuantity         = $purchaseOrderTransaction->quantity_ordered;
            $purchaseOrderTransaction = self::applyQuantity($purchaseOrderTransaction, $quantity, $modelData['note'] ?? null);
            PurchaseOrderHydrateDeliveryState::run($purchaseOrderTransaction->purchaseOrder);
            $changedAt                = now();

            return $this->update($purchaseOrderTransaction, [
                'quantity_query_state'             => PurchaseOrderTransactionQuantityQueryStateEnum::ACCEPTED,
                'quantity_query_quantity'          => $quantity,
                'quantity_query_previous_quantity' => $previousQuantity,
                'quantity_query_note'              => $modelData['note'] ?? null,
                'quantity_queried_by_id'           => $user?->id,
                'quantity_queried_at'              => $changedAt,
                'quantity_query_answered_at'       => $changedAt,
            ]);
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        $purchaseOrder = $this->purchaseOrderTransaction->purchaseOrder;
        if (self::isBuyerEditing($purchaseOrder, $request->user())) {
            return true;
        }

        $agentOrganisationId = $purchaseOrder->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null && $request->user()->authTo("procurement.$agentOrganisationId.edit");
    }

    public function afterValidator(Validator $validator): void
    {
        if ($validator->errors()->has('quantity_ordered')) {
            return;
        }

        self::addQuantityErrors($validator, $this->purchaseOrderTransaction, (float) $this->get('quantity_ordered'), 'quantity_ordered');
    }

    public function rules(): array
    {
        return [
            'quantity_ordered' => ['required', 'numeric', 'gte:0'],
            'note'             => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function action(PurchaseOrderTransaction $purchaseOrderTransaction, array $modelData, ?User $user = null): PurchaseOrderTransaction
    {
        $this->asAction                 = true;
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, $modelData);

        return $this->handle($purchaseOrderTransaction, $this->validatedData, $user);
    }

    public function asController(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, ActionRequest $request): RedirectResponse
    {
        abort_unless($purchaseOrderTransaction->purchase_order_id === $purchaseOrder->id, 404);
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, $request);

        $pendingAsker = $purchaseOrderTransaction->quantity_query_state === PurchaseOrderTransactionQuantityQueryStateEnum::PENDING ? $purchaseOrderTransaction->quantityQueriedBy : null;

        $purchaseOrderTransaction = $this->handle($purchaseOrderTransaction, $this->validatedData, $request->user());

        if (self::isChangedByBuyer($purchaseOrder)) {
            return back();
        }

        if (self::isBuyerEditing($purchaseOrder, $request->user())) {
            AnswerPurchaseOrderTransactionQuantityChange::notifyAgentUser($purchaseOrder, $purchaseOrderTransaction, $pendingAsker, $request->user());

            return back();
        }

        NotifyBuyerOfAgentStageChange::run($purchaseOrder, $request->user(), fn () => __('the agent asks to order :new units of :code, was :old', [
            'code' => $purchaseOrderTransaction->supplierProduct?->code ?? $purchaseOrderTransaction->orgStock?->code,
            'new'  => trimDecimalZeros($purchaseOrderTransaction->quantity_query_quantity),
            'old'  => trimDecimalZeros($purchaseOrderTransaction->quantity_query_previous_quantity),
        ]));

        return back();
    }
}
