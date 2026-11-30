<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 30 Nov 2026 Mijas, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithProcurementEditAuthorisation;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

/**
 * The buyer accepts, or keeps the old price of, several of the order's lines at once, each answered as
 * AnswerPurchaseOrderTransactionPriceChange does: all of them or none. Selling prices are never changed here.
 */
class AnswerPurchaseOrderPriceRequests extends OrgAction
{
    use WithProcurementEditAuthorisation;

    /**
     * @param array{answer: string, transactions: array<int, array{id: int, unit_cost: float|string}>, update_supplier_cost?: bool} $modelData
     *
     * @return Collection<int, PurchaseOrderTransaction>
     */
    public function handle(PurchaseOrder $purchaseOrder, array $modelData): Collection
    {
        $seenUnitCosts = collect($modelData['transactions'])->pluck('unit_cost', 'id');

        return DB::transaction(function () use ($purchaseOrder, $modelData, $seenUnitCosts) {
            PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->first();
            $purchaseOrder->refresh();
            $purchaseOrder->purchaseOrderTransactions()->whereKey($seenUnitCosts->keys())->orderBy('id')->lockForUpdate()->get();
            $transactions = GetPurchaseOrderPriceRequests::waiting($purchaseOrder)->whereIn('id', $seenUnitCosts->keys())->values();

            $this->checkAnswerable($transactions, $seenUnitCosts, $modelData['answer']);

            return $transactions->map(fn (PurchaseOrderTransaction $transaction) => AnswerPurchaseOrderTransactionPriceChange::make()->action($transaction, [
                'answer'               => $modelData['answer'],
                'update_supplier_cost' => ($modelData['update_supplier_cost'] ?? false) && AnswerPurchaseOrderTransactionPriceChange::canRepriceOpenOrders($transaction),
            ]));
        });
    }

    /**
     * @param Collection<int, PurchaseOrderTransaction> $transactions
     * @param Collection<int, float|string>             $seenUnitCosts the asked price the buyer saw, by line
     */
    private function checkAnswerable(Collection $transactions, Collection $seenUnitCosts, string $answer): void
    {
        $hasChanged = $transactions->contains(fn (PurchaseOrderTransaction $transaction) => abs((float) $transaction->price_query_unit_cost - (float) $seenUnitCosts[$transaction->id]) >= 0.000001);
        if ($hasChanged || $transactions->count() !== $seenUnitCosts->count()) {
            throw ValidationException::withMessages(['transactions' => __('Some of these prices were changed or already answered. Close this window and open it again')]);
        }

        if ($answer === PurchaseOrderTransactionPriceQueryStateEnum::REJECTED->value) {
            return;
        }

        $shipped = $transactions->reject(fn (PurchaseOrderTransaction $transaction) => AskPurchaseOrderTransactionPriceChange::isAskable($transaction));
        if ($shipped->isNotEmpty()) {
            throw ValidationException::withMessages(['transactions' => __('The goods are shipped, the price can only be kept: :codes', [
                'codes' => $shipped->map(fn (PurchaseOrderTransaction $transaction) => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code)->implode(', '),
            ])]);
        }
    }

    public function afterValidator(Validator $validator, ActionRequest $request): void
    {
        if (!$this->asAction && $request->boolean('update_supplier_cost') && !$request->user()?->authTo('supply-chain.edit')) {
            $validator->errors()->add('update_supplier_cost', __('You do not have permission to change supplier prices'));
        }
    }

    public function rules(): array
    {
        return [
            'answer'                   => ['required', Rule::in([
                PurchaseOrderTransactionPriceQueryStateEnum::ACCEPTED->value,
                PurchaseOrderTransactionPriceQueryStateEnum::REJECTED->value,
            ])],
            'transactions'             => ['required', 'array', 'min:1', 'max:500'],
            'transactions.*.id'        => ['required', 'integer', 'distinct'],
            'transactions.*.unit_cost' => ['required', 'numeric'],
            'update_supplier_cost'     => ['sometimes', 'boolean'],
        ];
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): RedirectResponse
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        $transactions = $this->handle($purchaseOrder, $this->validatedData);

        $transactions->groupBy('price_queried_by_id')->each(
            fn (Collection $asked) => AnswerPurchaseOrderTransactionPriceChange::notifyAgentUserOfAnswers($purchaseOrder, $asked->values(), $asked->first()->priceQueriedBy, $request->user())
        );

        return back();
    }
}
