<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-03 10:36
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * The agent takes back a new quantity it asked for and the organisation has not answered yet: the line is left as if
 * nothing was asked. What was asked, by whom and who withdrew it stays in the line's history.
 */
class CancelPurchaseOrderTransactionQuantityChange extends OrgAction
{
    private PurchaseOrderTransaction $purchaseOrderTransaction;

    public static function isAgentEditor(?PurchaseOrder $purchaseOrder, ?User $user): bool
    {
        $agentOrganisationId = $purchaseOrder?->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null && $user !== null && $user->authTo("procurement.$agentOrganisationId.edit");
    }

    /**
     * Writes the withdrawn request in the line's history, which the purchase order's History tab lists too.
     *
     * @param  array<string, mixed>  $asked
     */
    public static function auditWithdrawal(PurchaseOrderTransaction $purchaseOrderTransaction, string $event, array $asked, ?int $askedById, mixed $askedAt): void
    {
        $withdrawnBy = auth()->user();

        $purchaseOrderTransaction->auditEvent     = $event;
        $purchaseOrderTransaction->isCustomEvent  = true;
        $purchaseOrderTransaction->auditCustomOld = [
            ...$asked,
            'asked_by' => $askedById ? User::find($askedById)?->contact_name : null,
            'asked_at' => $askedAt?->toIso8601String(),
        ];
        $purchaseOrderTransaction->auditCustomNew = [
            'withdrawn_by' => $withdrawnBy?->contact_name,
            'withdrawn_at' => now()->toIso8601String(),
        ];
        Event::dispatch(new AuditCustom($purchaseOrderTransaction));
        $purchaseOrderTransaction->isCustomEvent  = false;
        $purchaseOrderTransaction->auditCustomOld = $purchaseOrderTransaction->auditCustomNew = [];
    }

    public function handle(PurchaseOrderTransaction $purchaseOrderTransaction): PurchaseOrderTransaction
    {
        return DB::transaction(function () use ($purchaseOrderTransaction) {
            PurchaseOrder::whereKey($purchaseOrderTransaction->purchase_order_id)->lockForUpdate()->first();
            $purchaseOrderTransaction = $purchaseOrderTransaction->refresh();

            if ($purchaseOrderTransaction->quantity_query_state !== PurchaseOrderTransactionQuantityQueryStateEnum::PENDING) {
                throw ValidationException::withMessages(['quantity_query' => __('There is no new quantity waiting for an answer on this line')]);
            }

            self::auditWithdrawal(
                $purchaseOrderTransaction,
                'quantity_request_withdrawn',
                [
                    'asked_quantity'    => $purchaseOrderTransaction->quantity_query_quantity,
                    'previous_quantity' => $purchaseOrderTransaction->quantity_query_previous_quantity,
                    'note'              => $purchaseOrderTransaction->quantity_query_note,
                ],
                $purchaseOrderTransaction->quantity_queried_by_id,
                $purchaseOrderTransaction->quantity_queried_at,
            );

            $purchaseOrderTransaction->update([
                'quantity_query_state'             => null,
                'quantity_query_quantity'          => null,
                'quantity_query_previous_quantity' => null,
                'quantity_query_note'              => null,
                'quantity_queried_by_id'           => null,
                'quantity_queried_at'              => null,
                'quantity_query_answered_at'       => null,
            ]);

            return $purchaseOrderTransaction;
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return self::isAgentEditor($this->purchaseOrderTransaction->purchaseOrder, $request->user());
    }

    public function action(PurchaseOrderTransaction $purchaseOrderTransaction): PurchaseOrderTransaction
    {
        $this->asAction                 = true;
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, []);

        return $this->handle($purchaseOrderTransaction);
    }

    public function asController(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, ActionRequest $request): RedirectResponse
    {
        abort_unless($purchaseOrderTransaction->purchase_order_id === $purchaseOrder->id, 404);
        $this->purchaseOrderTransaction = $purchaseOrderTransaction;
        $this->initialisation($purchaseOrderTransaction->organisation, $request);

        $this->handle($purchaseOrderTransaction);

        return back();
    }
}
