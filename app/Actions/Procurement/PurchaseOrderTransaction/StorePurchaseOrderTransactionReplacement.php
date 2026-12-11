<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:40
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Actions\Procurement\PurchaseOrderTransaction;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\MarkPurchaseOrderStage;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderReference;
use App\Actions\Traits\Authorisations\WithPurchaseOrderAgentEditAuthorisation;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

/**
 * INI-615. Units of a PO line that arrived damaged are made again by the supplier on a PO of their own,
 * <original reference>-replacement, paid or free. A line never gets more replacement units than were checked on
 * delivery, less the replacements already active.
 */
class StorePurchaseOrderTransactionReplacement extends OrgAction
{
    use WithPurchaseOrderAgentEditAuthorisation;

    public const string REFERENCE_SUFFIX = '-replacement';

    public const array CHECKED_DELIVERY_STATES = [
        StockDeliveryStateEnum::CHECKED,
        StockDeliveryStateEnum::BOOKING_IN,
        StockDeliveryStateEnum::BOOKED_IN,
        StockDeliveryStateEnum::PLACED,
    ];

    public function handle(PurchaseOrderTransaction $originalLine, float $quantity, bool $isFree, ?User $user = null): PurchaseOrderTransaction
    {
        return DB::transaction(function () use ($originalLine, $quantity, $isFree, $user) {
            $originalPurchaseOrder = PurchaseOrder::whereKey($originalLine->purchase_order_id)->lockForUpdate()->firstOrFail();
            $originalLine          = PurchaseOrderTransaction::whereKey($originalLine->id)->lockForUpdate()->firstOrFail();

            if ($refusal = self::refusal($originalLine)) {
                throw ValidationException::withMessages(['quantity' => $refusal]);
            }

            $maxQuantity = self::maxQuantity($originalLine);
            if ($quantity <= 0 || $quantity > $maxQuantity) {
                throw ValidationException::withMessages(['quantity' => __('Up to :max units of this line can be replaced', ['max' => self::formatQuantity($maxQuantity)])]);
            }

            /** @var OrgSupplier $orgSupplier */
            $orgSupplier        = $originalPurchaseOrder->parent;
            $orgSupplierProduct = $this->orgSupplierProductOf($originalLine);
            $orgStock           = StorePurchaseOrderTransaction::make()->ensureCanBeOrdered($originalPurchaseOrder->organisation, $orgSupplierProduct);
            $supplierProduct    = $orgSupplierProduct->supplierProduct;

            $replacementPurchaseOrder = self::draftReplacementPurchaseOrder($orgSupplier, $originalPurchaseOrder, lock: true)
                ?? $this->newReplacementPurchaseOrder($orgSupplier, $originalPurchaseOrder, $user);

            $unitCost = $isFree ? 0.0 : (float) $supplierProduct->cost;

            $replacementLine = StorePurchaseOrderTransaction::make()->handle(
                $replacementPurchaseOrder,
                $supplierProduct->historicSupplierProduct,
                $orgStock,
                [
                    'quantity_ordered'                             => $quantity,
                    'unit_cost'                                    => $unitCost,
                    'net_amount'                                   => round($unitCost * $quantity, 2),
                    'currency_id'                                  => $supplierProduct->currency_id,
                    'org_supplier_product_id'                      => $orgSupplierProduct->id,
                    'is_replacement'                               => true,
                    'is_free_replacement'                          => $isFree,
                    'replacement_of_purchase_order_transaction_id' => $originalLine->id,
                ]
            );

            MarkPurchaseOrderStage::audit($originalPurchaseOrder, 'replacement_ordered', [], [
                'purchase_order_transaction_id' => $originalLine->id,
                'code'                          => $supplierProduct->code,
                'quantity'                      => $quantity,
                'is_free'                       => $isFree,
                'replacement_purchase_order'    => $replacementPurchaseOrder->reference,
                'by'                            => $user?->id,
            ]);

            return $replacementLine;
        });
    }

    /**
     * Why the line cannot take a replacement, or null when it can.
     */
    public static function refusal(PurchaseOrderTransaction $line): ?string
    {
        $purchaseOrder = $line->purchaseOrder;

        if ($purchaseOrder->parent_type !== 'OrgSupplier') {
            return __('Only supplier purchase orders take replacements');
        }

        if (in_array($line->state, [PurchaseOrderTransactionStateEnum::CANCELLED, PurchaseOrderTransactionStateEnum::NOT_RECEIVED], true)) {
            return __('This line was not received');
        }

        if (self::checkedQuantity($line) <= 0) {
            return __('Replacements can be ordered once the goods of this line were checked on delivery');
        }

        if (self::maxQuantity($line) <= 0) {
            return __('Every checked unit of this line already has a replacement');
        }

        return null;
    }

    public static function checkedQuantity(PurchaseOrderTransaction $line): float
    {
        return (float) PurchaseOrderTransaction::query()
            ->whereKey($line->id)
            ->selectSub(self::checkedQuantitySql(), 'checked_quantity')
            ->value('checked_quantity');
    }

    public static function maxQuantity(PurchaseOrderTransaction $line, ?int $exceptReplacementLineId = null): float
    {
        $replaced = (float) PurchaseOrderTransaction::query()
            ->where('replacement_of_purchase_order_transaction_id', $line->id)
            ->whereNull('deleted_at')
            ->where('state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED)
            ->when($exceptReplacementLineId, fn ($query) => $query->whereKeyNot($exceptReplacementLineId))
            ->sum('quantity_ordered');

        return max(0, round(self::checkedQuantity($line) - $replaced, 3));
    }

    /**
     * The units of a line checked on deliveries from Checked to Placed, as a select correlated to purchase_order_transactions.
     */
    public static function checkedQuantitySql(): Builder
    {
        return DB::query()
            ->from('stock_delivery_items')
            ->join('stock_deliveries', 'stock_deliveries.id', '=', 'stock_delivery_items.stock_delivery_id')
            ->whereRaw("(stock_delivery_items.data->>'purchase_order_transaction_id')::bigint = purchase_order_transactions.id")
            ->whereIn('stock_deliveries.state', array_map(fn (StockDeliveryStateEnum $state) => $state->value, self::CHECKED_DELIVERY_STATES))
            ->whereNotIn('stock_delivery_items.state', [StockDeliveryItemStateEnum::CANCELLED->value, StockDeliveryItemStateEnum::NOT_RECEIVED->value])
            ->selectRaw('coalesce(sum(stock_delivery_items.unit_quantity_checked), 0)');
    }

    /**
     * The units of a line's active replacements, as a select correlated to purchase_order_transactions.
     */
    public static function replacedQuantitySql(): Builder
    {
        return DB::query()
            ->from('purchase_order_transactions as replacement_lines')
            ->whereColumn('replacement_lines.replacement_of_purchase_order_transaction_id', 'purchase_order_transactions.id')
            ->whereNull('replacement_lines.deleted_at')
            ->where('replacement_lines.state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED->value)
            ->selectRaw('coalesce(sum(replacement_lines.quantity_ordered), 0)');
    }

    /**
     * A replacement line taking a new quantity, or coming back from cancelled, stays within what its original line can replace.
     *
     * @throws ValidationException
     */
    public static function ensureWithinLimit(PurchaseOrderTransaction $replacementLine, float $quantity): void
    {
        if (!$replacementLine->is_replacement || !$replacementLine->replacement_of_purchase_order_transaction_id) {
            return;
        }

        $originalLine = PurchaseOrderTransaction::whereKey($replacementLine->replacement_of_purchase_order_transaction_id)->lockForUpdate()->first();
        if (!$originalLine) {
            return;
        }

        $maxQuantity = self::maxQuantity($originalLine, exceptReplacementLineId: $replacementLine->id);
        if ($quantity > $maxQuantity) {
            throw ValidationException::withMessages(['quantity_ordered' => __('Up to :max units of this line can be replaced', ['max' => self::formatQuantity($maxQuantity)])]);
        }
    }

    public static function replacementReferenceOf(PurchaseOrder $originalPurchaseOrder): string
    {
        return $originalPurchaseOrder->reference.self::REFERENCE_SUFFIX;
    }

    /**
     * The reference of the order the next replacement of this order goes on: its draft replacement order,
     * or the first free -replacement reference once the earlier ones were submitted.
     */
    public static function nextReplacementReferenceOf(PurchaseOrder $originalPurchaseOrder): string
    {
        $orgSupplier = $originalPurchaseOrder->parent;

        if ($orgSupplier instanceof OrgSupplier && $draft = self::draftReplacementPurchaseOrder($orgSupplier, $originalPurchaseOrder)) {
            return $draft->reference;
        }

        return self::freeReplacementReference($originalPurchaseOrder);
    }

    private static function draftReplacementPurchaseOrder(OrgSupplier $orgSupplier, PurchaseOrder $originalPurchaseOrder, bool $lock = false): ?PurchaseOrder
    {
        $reference = mb_strtolower(self::replacementReferenceOf($originalPurchaseOrder));

        return PurchaseOrder::query()
            ->where('organisation_id', $originalPurchaseOrder->organisation_id)
            ->where('parent_type', 'OrgSupplier')
            ->where('parent_id', $orgSupplier->id)
            ->where('state', PurchaseOrderStateEnum::IN_PROCESS)
            ->where('replacement_of_purchase_order_id', $originalPurchaseOrder->id)
            ->where(fn ($query) => $query
                ->whereRaw('lower(reference) = ?', [$reference])
                ->orWhereRaw('lower(reference) ~ ?', ['^'.preg_quote($reference).'-[0-9]+$']))
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function newReplacementPurchaseOrder(OrgSupplier $orgSupplier, PurchaseOrder $originalPurchaseOrder, ?User $user): PurchaseOrder
    {
        $replacementPurchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, [
            'reference'   => self::freeReplacementReference($originalPurchaseOrder),
            'buyer_id'    => $user?->id ?? $originalPurchaseOrder->buyer_id,
            'currency_id' => $originalPurchaseOrder->currency_id,
        ], strict: false);

        $replacementPurchaseOrder->update(['replacement_of_purchase_order_id' => $originalPurchaseOrder->id]);

        return $replacementPurchaseOrder;
    }

    private static function freeReplacementReference(PurchaseOrder $originalPurchaseOrder): string
    {
        $base      = self::replacementReferenceOf($originalPurchaseOrder);
        $reference = $base;
        $number    = 1;

        while (UpdatePurchaseOrderReference::conflictingPurchaseOrder($originalPurchaseOrder, $reference)) {
            $number++;
            $reference = $base.'-'.$number;
        }

        return $reference;
    }

    private function orgSupplierProductOf(PurchaseOrderTransaction $originalLine): OrgSupplierProduct
    {
        $orgSupplierProduct = $originalLine->orgSupplierProduct
            ?? OrgSupplierProduct::query()
                ->where('organisation_id', $originalLine->organisation_id)
                ->where('supplier_product_id', $originalLine->supplier_product_id)
                ->first();

        if (!$orgSupplierProduct) {
            throw ValidationException::withMessages(['quantity' => __('This line has no supplier product to order again')]);
        }

        return $orgSupplierProduct;
    }

    private static function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'gt:0'],
            'is_free'  => ['required', 'boolean'],
        ];
    }

    public function action(PurchaseOrderTransaction $originalLine, array $modelData, ?User $user = null): PurchaseOrderTransaction
    {
        $this->asAction = true;
        $this->initialisation($originalLine->organisation, $modelData);

        return $this->handle($originalLine, (float) $this->validatedData['quantity'], (bool) $this->validatedData['is_free'], $user);
    }

    public function asController(PurchaseOrder $purchaseOrder, PurchaseOrderTransaction $purchaseOrderTransaction, ActionRequest $request): RedirectResponse
    {
        abort_unless($purchaseOrderTransaction->purchase_order_id === $purchaseOrder->id, 404);
        $this->initialisation($purchaseOrder->organisation, $request);

        $this->handle($purchaseOrderTransaction, (float) $this->validatedData['quantity'], (bool) $this->validatedData['is_free'], $request->user());

        return back();
    }
}
