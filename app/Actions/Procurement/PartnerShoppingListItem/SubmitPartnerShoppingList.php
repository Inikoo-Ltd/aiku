<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 6 Oct 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\PartnerShoppingListItem;

use App\Actions\OrgAction;
use App\Actions\Procurement\OrgPartner\Hydrators\OrgPartnerHydrateShoppingListItems;
use App\Actions\Procurement\PurchaseOrder\CalculatePurchaseOrderTotalAmounts;
use App\Actions\Procurement\PurchaseOrder\Hydrators\PurchaseOrderHydrateTransactions;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Events\BroadcastProductionQueuesChanged;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\PartnerShoppingListItem;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class SubmitPartnerShoppingList extends OrgAction
{
    private ?PurchaseOrder $purchaseOrder = null;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        return $request->user()->authTo("procurement.{$this->organisation->id}.edit");
    }

    /**
     * The drafts go to the seller's pool. A draft for an SKO the seller already has an untouched open
     * line for is added to that line, so the seller still sees one line per SKO.
     * A promoted draft is stamped with the submission time, so it queues from the moment it was sent.
     * With an item, only that draft is sent and the rest stay on the ongoing PO; with an order kind
     * (production or rescue), only the drafts of that kind are sent.
     * A hub that submits its basket as an order (ES since INI-641) has no pool: the drafts become one
     * purchase order instead, see submitAsPurchaseOrder.
     *
     * @throws ValidationException
     */
    public function handle(OrgPartner $orgPartner, ?PartnerShoppingListItem $onlyItem = null, ?string $orderKind = null): int
    {
        if ($orgPartner->partner->submitsBasketAsOrder()) {
            $drafts = PartnerShoppingListItem::query()
                ->where('org_partner_id', $orgPartner->id)
                ->where('state', ShoppingListItemStateEnum::DRAFT)
                ->when($onlyItem, fn ($query) => $query->whereKey($onlyItem->id))
                ->when($orderKind, fn ($query) => PartnerShoppingListItem::whereOrderKind($query, $orderKind))
                ->get();
            if ($drafts->isEmpty()) {
                throw ValidationException::withMessages(['submit' => __('There is nothing to submit')]);
            }

            $this->purchaseOrder = $this->submitAsPurchaseOrder($orgPartner, $drafts);

            return $drafts->count();
        }

        $submitted = DB::transaction(function () use ($orgPartner, $onlyItem, $orderKind) {
            OrgPartner::whereKey($orgPartner->id)->lockForUpdate()->first();

            $mergeTargets = PartnerShoppingListItem::query()
                ->where('org_partner_id', $orgPartner->id)
                ->where('state', ShoppingListItemStateEnum::OPEN)
                ->whereNull('job_order_id')
                ->whereNull('pre_picked_at')
                ->whereNull('preparing_at')
                ->orderBy('id')
                ->get()
                ->unique('org_stock_id')
                ->keyBy('org_stock_id');

            $merged = 0;

            if ($mergeTargets->isNotEmpty()) {
                $mergeableDrafts = PartnerShoppingListItem::query()
                    ->where('org_partner_id', $orgPartner->id)
                    ->where('state', ShoppingListItemStateEnum::DRAFT)
                    ->whereIn('org_stock_id', $mergeTargets->keys())
                    ->when($onlyItem, fn ($query) => $query->whereKey($onlyItem->id))
                    ->when($orderKind, fn ($query) => PartnerShoppingListItem::whereOrderKind($query, $orderKind))
                    ->get();

                foreach ($mergeableDrafts as $draft) {
                    $openLine = $mergeTargets->get($draft->org_stock_id);
                    $openLine->update(['quantity' => (float) $openLine->quantity + (float) $draft->quantity]);
                    $draft->delete();
                    $merged++;
                }
            }

            $promoted = PartnerShoppingListItem::query()
                ->where('org_partner_id', $orgPartner->id)
                ->where('state', ShoppingListItemStateEnum::DRAFT)
                ->when($onlyItem, fn ($query) => $query->whereKey($onlyItem->id))
                ->when($orderKind, fn ($query) => PartnerShoppingListItem::whereOrderKind($query, $orderKind))
                ->update(['state' => ShoppingListItemStateEnum::OPEN, 'created_at' => now(), 'updated_at' => now()]);

            if ($promoted > 0) {
                BroadcastProductionQueuesChanged::dispatch($orgPartner->partner_id);
            }

            return $merged + $promoted;
        });

        if ($submitted === 0) {
            throw ValidationException::withMessages(['submit' => __('There is nothing to submit')]);
        }

        OrgPartnerHydrateShoppingListItems::dispatch($orgPartner);

        return $submitted;
    }

    /**
     * The lines become one purchase order to the partner (quantities in units: SKOs x packed in), and
     * are deleted, so the purchase order line is what counts as coming. Submitting it makes one normal
     * order in the partner's shop through SendPartnerPurchaseOrderToSeller: picked at once, with what
     * the partner makes and has not got on its To Produce list. The lines are read again under the
     * partner lock, so a second submit of the same lines finds nothing. A submit refused here keeps
     * the lines; a send that fails later in the queue puts the purchase order back in process.
     *
     * @param  Collection<int, PartnerShoppingListItem>  $lines
     * @throws ValidationException
     */
    public function submitAsPurchaseOrder(OrgPartner $orgPartner, Collection $lines): PurchaseOrder
    {
        $purchaseOrder = DB::transaction(function () use ($orgPartner, $lines) {
            OrgPartner::whereKey($orgPartner->id)->lockForUpdate()->first();

            $lines = PartnerShoppingListItem::query()
                ->whereIn('id', $lines->pluck('id'))
                ->where('org_partner_id', $orgPartner->id)
                ->whereIn('state', [ShoppingListItemStateEnum::DRAFT, ShoppingListItemStateEnum::OPEN])
                ->with('orgStock')
                ->lockForUpdate()
                ->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['submit' => __('There is nothing to submit')]);
            }

            $purchaseOrder             = StorePurchaseOrder::make()->action($orgPartner, [], strict: false);
            $storeTransaction          = StorePurchaseOrderTransaction::make();
            $storeTransaction->batched = true;

            foreach ($lines->groupBy('org_stock_id') as $sameSko) {
                $orgStock = $sameSko->first()->orgStock;
                $storeTransaction->addPartnerOrgStock($purchaseOrder, $orgStock, [
                    'quantity_ordered' => (float) $sameSko->sum('quantity') * (float) ($orgStock->packed_in ?: 1),
                ]);
            }

            CalculatePurchaseOrderTotalAmounts::run($purchaseOrder);
            PurchaseOrderHydrateTransactions::run($purchaseOrder);
            PartnerShoppingListItem::whereIn('id', $lines->pluck('id'))->delete();

            return UpdatePurchaseOrderStateToSubmitted::make()->action($purchaseOrder->refresh());
        });

        OrgPartnerHydrateShoppingListItems::dispatch($orgPartner);

        return $purchaseOrder;
    }

    public function asController(Organisation $organisation, OrgPartner $orgPartner, ActionRequest $request): int
    {
        abort_unless($orgPartner->organisation_id === $organisation->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner, orderKind: $this->validatedData['order'] ?? null);
    }

    public function inItem(Organisation $organisation, OrgPartner $orgPartner, PartnerShoppingListItem $partnerShoppingListItem, ActionRequest $request): int
    {
        abort_unless($orgPartner->organisation_id === $organisation->id && $partnerShoppingListItem->org_partner_id === $orgPartner->id, 404);
        $this->initialisation($organisation, $request);

        return $this->handle($orgPartner, $partnerShoppingListItem);
    }

    public function rules(): array
    {
        return [
            'order' => ['sometimes', 'nullable', 'string', 'in:production,rescue'],
        ];
    }

    public function action(OrgPartner $orgPartner, ?PartnerShoppingListItem $onlyItem = null, ?string $orderKind = null): int
    {
        $this->asAction = true;
        $this->initialisation($orgPartner->organisation, []);

        return $this->handle($orgPartner, $onlyItem, $orderKind);
    }

    public function htmlResponse(int $submitted, ActionRequest $request): RedirectResponse
    {
        if ($this->purchaseOrder) {
            return Redirect::route('grp.org.procurement.org_partners.show.purchase-orders.show', [
                $this->purchaseOrder->organisation->slug,
                $this->purchaseOrder->parent_id,
                $this->purchaseOrder->slug,
            ]);
        }

        if ($request->route('partnerShoppingListItem')) {
            return Redirect::back();
        }

        return Redirect::route('grp.org.procurement.org_partners.show.shopping_list.sent', [
            $request->route('organisation')->slug,
            $request->route('orgPartner')->id,
        ]);
    }
}
