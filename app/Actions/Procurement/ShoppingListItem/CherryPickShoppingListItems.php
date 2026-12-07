<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 10 Aug 2026 Malaga, Spain
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Procurement\ShoppingListItem;

use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderTransactionQuantity;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Actions\Procurement\OrgSupplierProducts\ResolveOrgStockForSupplierProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\ShoppingListItem;
use App\Models\SupplyChain\Agent;
use App\Models\SysAdmin\Organisation;
use Lorisleiva\Actions\ActionRequest;

class CherryPickShoppingListItems extends OrgAction
{
    use WithAgentOrganisation;

    private Agent $agent;

    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if ($request->user()->authTo('supply-chain.edit')) {
            return true;
        }

        return $request->user()->authTo("procurement.{$this->agent->organisation_id}.edit");
    }

    public function handle(Agent $agent, array $lines): array
    {
        $supplierIds = $agent->suppliers()->pluck('id');

        $ids = collect($lines)->pluck('id');
        $items = ShoppingListItem::query()
            ->whereIn('id', $ids)
            ->where('state', ShoppingListItemStateEnum::OPEN)
            ->whereIn('supplier_id', $supplierIds)
            ->get()
            ->keyBy('id');

        $purchaseOrders = [];
        $skipped = [];
        $picked = 0;

        foreach ($lines as $line) {
            /** @var ShoppingListItem|null $item */
            $item = $items->get($line['id']);
            if (!$item) {
                $skipped[] = ['id' => $line['id'], 'reason' => 'not found, not open, or not under this agent'];
                continue;
            }

            $pivot = OrgStockHasOrgSupplierProduct::where('org_supplier_product_id', $item->org_supplier_product_id)
                ->where('status', true)
                ->orderByDesc('local_priority')
                ->first();

            $orgStock = $pivot?->orgStock ?? ResolveOrgStockForSupplierProduct::run($item->organisation, $item->supplierProduct);

            if (!$orgStock) {
                $skipped[] = ['id' => $item->id, 'reason' => 'org stock could not be resolved'];
                continue;
            }

            $orgSupplier = OrgSupplier::where('organisation_id', $item->organisation_id)
                ->where('supplier_id', $item->supplier_id)
                ->whereNotNull('org_agent_id')
                ->first();

            if (!$orgSupplier) {
                $skipped[] = ['id' => $item->id, 'reason' => 'this organisation does not buy from this supplier through the agent'];
                continue;
            }

            $purchaseOrder = $purchaseOrders[$orgSupplier->id]
                ?? $orgSupplier->purchaseOrders()->where('state', PurchaseOrderStateEnum::IN_PROCESS)->notReplacement()->oldest('id')->first()
                ?? StorePurchaseOrder::make()->action($orgSupplier, []);

            $purchaseOrders[$orgSupplier->id] = $purchaseOrder;

            $quantityRequested = (float) ($line['quantity_units'] ?? $item->quantity_units);
            $quantityPicked    = min($quantityRequested, (float) $item->quantity_units);
            $remainder         = (float) $item->quantity_units - $quantityPicked;

            $historicSupplierProduct = $item->supplierProduct->historicSupplierProduct;

            $existingLine = $purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $item->supplier_product_id)->where('is_replacement', false)->oldest('id')->first();

            $purchaseOrderTransaction = $existingLine
                ? UpdatePurchaseOrderTransactionQuantity::make()->action($existingLine, ['quantity_ordered' => (float) $existingLine->quantity_ordered + $quantityPicked])
                : StorePurchaseOrderTransaction::make()->action(
                    $purchaseOrder,
                    $historicSupplierProduct,
                    $orgStock,
                    ['quantity_ordered' => $quantityPicked]
                );

            if ($remainder > 0) {
                ShoppingListItem::create([
                    ...$item->only([
                        'group_id',
                        'organisation_id',
                        'org_supplier_product_id',
                        'supplier_product_id',
                        'supplier_id',
                        'agent_id',
                        'units_per_pack_snapshot',
                        'units_per_carton_snapshot',
                        'priority',
                        'needed_by',
                        'notes',
                        'added_by_user_id',
                    ]),
                    'parent_id'      => $item->id,
                    'quantity_units' => $remainder,
                    'state'          => ShoppingListItemStateEnum::OPEN,
                    'created_at'     => $item->created_at,
                ]);
            }

            $item->update([
                'quantity_units'                 => $quantityPicked,
                'state'                           => ShoppingListItemStateEnum::ORDERED,
                'purchase_order_transaction_id'  => $purchaseOrderTransaction->id,
            ]);

            $picked++;
        }

        return [
            'purchase_orders'                => array_values($purchaseOrders),
            'picked'                         => $picked,
            'skipped'                        => $skipped,
        ];
    }

    public function asController(Agent $agent, ActionRequest $request): array
    {
        $this->agent = $agent;
        $this->initialisation($agent->organisation, $request);

        return $this->handle($agent, $request->input('lines', []));
    }

    public function inOrganisation(Organisation $organisation, ActionRequest $request): RedirectResponse
    {
        $agent = $this->getOrganisationAgent($organisation);
        abort_unless($agent, 404);

        $this->agent = $agent;
        $this->initialisation($organisation, $request);

        $result = $this->handle($agent, $request->input('lines', []));

        return Redirect::back()->with('notification', [
            'status'  => $result['skipped'] === [] ? 'success' : 'warning',
            'title'   => __('Purchase orders'),
            'message' => __(':picked lines picked, :skipped skipped', ['picked' => $result['picked'], 'skipped' => count($result['skipped'])]),
        ]);
    }

    public function action(Agent $agent, array $lines): array
    {
        $this->asAction = true;
        $this->agent = $agent;
        $this->initialisation($agent->organisation, []);

        return $this->handle($agent, $lines);
    }
}
