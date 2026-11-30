<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-11-12 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithPurchaseOrderAgentOnlyAuthorisation;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * The supplier of an order through an agent can not make some products with it: the agent's staff split those units off
 * to a baby order, of the same supplier (AWindo-138-SK-AAG-2) or of another one of the agent (AWindo-138-SK-KEL). It is
 * a move (MovePurchaseOrderTransactionsToSupplier) that must leave something on the order. A new baby order keeps which
 * order it came from, and the sample and production start dates when asked; deposits stay on the order they were paid on.
 */
class SplitPurchaseOrderTransactionsToBabyPurchaseOrder extends OrgAction
{
    use WithPurchaseOrderAgentOnlyAuthorisation;

    public const string KIND = 'split';

    public const array COPIED_STAGE_FIELDS = [
        'sample_required',
        'sample_approved_at',
        'sample_override_reason',
        'production_started_at',
    ];

    /**
     * @param array{org_supplier_id: int, reference: string, copy_stages?: bool, lines: array<int, array{id: int, quantity: float|string, code?: string|null, name?: string|null, cost?: float|string|null, units_per_carton?: float|string|null}>} $modelData
     *
     * @return array<int, array{source: PurchaseOrderTransaction, moved: PurchaseOrderTransaction, is_new: bool, source_cancelled: bool, source_empty: bool, deposit_paid: bool}>
     */
    public function handle(PurchaseOrder $purchaseOrder, array $modelData, ?User $user = null): array
    {
        return DB::transaction(function () use ($purchaseOrder, $modelData, $user) {
            $sourcePurchaseOrder = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
            $this->ensureSplittable($sourcePurchaseOrder, collect($modelData['lines'])->pluck('quantity', 'id'));

            $results = MovePurchaseOrderTransactionsToSupplier::make()->handle(
                $sourcePurchaseOrder,
                Arr::only($modelData, ['org_supplier_id', 'reference', 'lines']),
                $user,
                self::KIND
            );

            if ($results[0]['is_new']) {
                $this->linkBabyPurchaseOrder(
                    $sourcePurchaseOrder,
                    PurchaseOrder::findOrFail($results[0]['moved']->purchase_order_id),
                    (bool) Arr::get($modelData, 'copy_stages'),
                    $user
                );
            }

            return $results;
        });
    }

    public static function isSplittableOrder(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->isAgentOrder() && $purchaseOrder->state->isOpen();
    }

    /**
     * @param Collection<int, float|string> $quantities
     */
    private function ensureSplittable(PurchaseOrder $purchaseOrder, Collection $quantities): void
    {
        if (!self::isSplittableOrder($purchaseOrder)) {
            throw ValidationException::withMessages(['lines' => __('Only open orders through an agent can be split')]);
        }

        $liveTransactions = $purchaseOrder->purchaseOrderTransactions()
            ->whereIn('state', [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            ->with(['supplierProduct:id,code', 'orgStock:id,code'])
            ->lockForUpdate()
            ->get();

        $errors = $liveTransactions
            ->filter(fn (PurchaseOrderTransaction $transaction) => $quantities->has($transaction->id) && $transaction->quantity_query_state === PurchaseOrderTransactionQuantityQueryStateEnum::PENDING)
            ->mapWithKeys(fn (PurchaseOrderTransaction $transaction) => ["lines.$transaction->id.quantity" => __('The buyer has not answered the quantity change of :code yet', [
                'code' => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
            ])]);

        if ($errors->isNotEmpty()) {
            throw ValidationException::withMessages($errors->all());
        }

        if ($liveTransactions->every(fn (PurchaseOrderTransaction $transaction) => round((float) $quantities->get($transaction->id, 0), 3) >= round((float) $transaction->quantity_ordered, 3))) {
            throw ValidationException::withMessages(['lines' => __('Every unit of this order would leave it: keep something on it, or move the items instead')]);
        }
    }

    private function linkBabyPurchaseOrder(PurchaseOrder $sourcePurchaseOrder, PurchaseOrder $babyPurchaseOrder, bool $copyStages, ?User $user): void
    {
        $data = array_merge($babyPurchaseOrder->data ?? [], ['split_from' => [
            'id'                => Arr::get($sourcePurchaseOrder->data, 'split_from.id', $sourcePurchaseOrder->id),
            'reference'         => Arr::get($sourcePurchaseOrder->data, 'split_from.reference', $sourcePurchaseOrder->reference),
            'purchase_order_id' => $sourcePurchaseOrder->id,
            'parent_reference'  => $sourcePurchaseOrder->reference,
            'kind'              => self::KIND,
            'by'                => $user?->id,
            'at'                => now()->toIso8601String(),
        ]]);

        if ($copyStages && $sampleSkip = $sourcePurchaseOrder->stageSkip('sample')) {
            Arr::set($data, 'stage_skips.sample', $sampleSkip);
        }

        $babyPurchaseOrder->update([
            'agent_order_reference' => $sourcePurchaseOrder->agent_order_reference,
            'data'                  => $data,
            ...($copyStages ? $sourcePurchaseOrder->only(self::COPIED_STAGE_FIELDS) : []),
        ]);
    }

    public function rules(): array
    {
        return [
            ...MovePurchaseOrderTransactionsToSupplier::make()->rules(),
            'reference'   => ['required', 'string', 'max:64'],
            'copy_stages' => ['sometimes', 'boolean'],
        ];
    }

    public function action(PurchaseOrder $purchaseOrder, array $modelData, ?User $user = null): array
    {
        $this->asAction = true;
        $this->initialisation($purchaseOrder->organisation, $modelData);

        return $this->handle($purchaseOrder, $this->validatedData, $user);
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): RedirectResponse
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        $results = $this->handle($purchaseOrder, $this->validatedData, $request->user());
        MovePurchaseOrderTransactionToSupplier::notifyBuyer($purchaseOrder, $request->user(), $results, isSplit: true);

        return back();
    }
}
