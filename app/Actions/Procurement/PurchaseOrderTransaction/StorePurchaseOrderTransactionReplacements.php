<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-07 11:54
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Traits\Authorisations\WithPurchaseOrderAgentEditAuthorisation;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * INI-615. Several lines of one order replaced at once, each with its own units and paid or free, all on the same
 * <reference>-replacement order. All or nothing: one refused line leaves every line unreplaced. With submit, the
 * replacement order is submitted in the same transaction, so an order that cannot be submitted keeps nothing.
 */
class StorePurchaseOrderTransactionReplacements extends OrgAction
{
    use WithPurchaseOrderAgentEditAuthorisation;

    /**
     * @param  array<int, array{purchase_order_transaction_id: int, quantity: float|int|string, is_free: bool}>  $lines
     * @return array<int, PurchaseOrderTransaction>
     */
    public function handle(PurchaseOrder $purchaseOrder, array $lines, ?User $user = null, bool $submit = false): array
    {
        return DB::transaction(function () use ($purchaseOrder, $lines, $user, $submit) {
            PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();

            $originalLines = PurchaseOrderTransaction::query()
                ->where('purchase_order_id', $purchaseOrder->id)
                ->whereIn('id', array_column($lines, 'purchase_order_transaction_id'))
                ->get()
                ->keyBy('id');

            $replacements = [];
            foreach (array_values($lines) as $index => $line) {
                $originalLine = $originalLines->get((int) $line['purchase_order_transaction_id']);
                if (!$originalLine) {
                    throw ValidationException::withMessages(["lines.$index.quantity" => __('This line is not on :reference', ['reference' => $purchaseOrder->reference])]);
                }

                try {
                    $replacements[] = StorePurchaseOrderTransactionReplacement::make()->handle($originalLine, (float) $line['quantity'], (bool) $line['is_free'], $user);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(["lines.$index.quantity" => collect($exception->errors())->flatten()->first()]);
                }
            }

            if ($submit && $replacements) {
                $this->submitReplacementOrder($replacements[0]->purchaseOrder()->firstOrFail());
            }

            return $replacements;
        });
    }

    private function submitReplacementOrder(PurchaseOrder $replacementOrder): void
    {
        try {
            UpdatePurchaseOrderStateToSubmitted::make()->action($replacementOrder);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'submit' => __(':reference cannot be submitted, nothing was replaced: :reason', [
                    'reference' => $replacementOrder->reference,
                    'reason'    => collect($exception->errors())->flatten()->first(),
                ]),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'lines'                                => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_transaction_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity'                     => ['required', 'numeric', 'gt:0'],
            'lines.*.is_free'                      => ['required', 'boolean'],
            'submit'                               => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array<string, mixed>  $modelData
     * @return array<int, PurchaseOrderTransaction>
     */
    public function action(PurchaseOrder $purchaseOrder, array $modelData, ?User $user = null): array
    {
        $this->asAction = true;
        $this->initialisation($purchaseOrder->organisation, $modelData);

        return $this->handle($purchaseOrder, $this->validatedData['lines'], $user, (bool) ($this->validatedData['submit'] ?? false));
    }

    public function asController(PurchaseOrder $purchaseOrder, ActionRequest $request): RedirectResponse
    {
        $this->initialisation($purchaseOrder->organisation, $request);

        $this->handle($purchaseOrder, $this->validatedData['lines'], $request->user(), (bool) ($this->validatedData['submit'] ?? false));

        return back();
    }
}
