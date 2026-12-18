<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 17 Apr 2023 11:30:19 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Procurement;

use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UI\GetOrgStockBuyingSignals;
use App\Actions\Procurement\PurchaseOrderTransaction\AnswerPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionPriceChange;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionQuantityChange;
use App\Actions\Procurement\PurchaseOrderTransaction\KeepPurchaseOrderTransactionAtAgent;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoKeepPurchaseOrderTransactionAtAgent;
use App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionToSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\SetPurchaseOrderTransactionAgentUnitExpense;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransactionReplacement;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoCancelPurchaseOrderTransaction;
use App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionPriceQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionQuantityQueryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Actions\SupplyChain\SupplierSubmission\DecideSupplierSubmission;
use App\Actions\SupplyChain\SupplierSubmission\NotifyPurchasingOfSupplierCannotMake;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\Organisation;
use Carbon\CarbonInterface;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class PurchaseOrderTransactionResource extends JsonResource
{
    public function toArray($request): array
    {
        /** @var PurchaseOrderTransaction $transaction */
        $transaction = $this->resource;

        $supplierProduct = $transaction->supplierProduct;
        $orgStock        = $transaction->orgStock;
        $tradeUnit       = $orgStock?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
        $imageOwner      = $tradeUnit ?? ($supplierProduct?->image_id ? $supplierProduct : null);

        return [
            'id'                   => $transaction->id,
            'slug'                 => $supplierProduct?->slug,
            'org_supplier_product_slug' => $transaction->orgSupplierProduct?->slug,
            'code'                 => $supplierProduct?->code ?? $orgStock?->code,
            'name'                 => $supplierProduct?->name ?? $orgStock?->name,
            'supplier_name'        => $supplierProduct?->supplier?->full_name,
            'supplier_slug'        => $transaction->orgSupplierProduct?->orgSupplier?->slug,
            'org_stock_id'         => $transaction->org_stock_id,
            'cannot_make'          => ($cannotMakeReport = $supplierProduct?->openCannotMakeReport) ? [
                'summary' => NotifyPurchasingOfSupplierCannotMake::summary($cannotMakeReport),
                'url'     => $request->user() && DecideSupplierSubmission::canDecide($request->user(), $cannotMakeReport)
                    ? route('grp.supply-chain.supplier_submissions.show', $cannotMakeReport->id)
                    : null,
            ] : null,
            'org_stock_code'       => $orgStock?->code,
            'image_thumbnail'      => $imageOwner?->imageSources(160, 160),
            'image_preview'        => $imageOwner?->imageSources(480, 480),
            'image_full'           => $imageOwner?->image?->fullResolutionUrls(),
            'stock_in_locations'   => $orgStock?->quantity_in_locations === null ? null : trimDecimalZeros($orgStock->quantity_in_locations),
            'stock_available'      => $orgStock?->quantity_available === null ? null : trimDecimalZeros(max(0, $orgStock->quantity_available)),
            'quarterly_usage'      => $transaction->quarterly_usage ?? [],
            'discontinue_suggestions' => $transaction->discontinue_suggestions,
            'stock_cover'          => $transaction->buying_signals ?? GetOrgStockBuyingSignals::run($orgStock, $supplierProduct),
            'stock_deliveries'     => $transaction->stock_deliveries,
            'other_open_purchase_orders' => $transaction->other_open_purchase_orders ?? [],
            'partner_stock'        => $transaction->partner_stock?->stock === null ? null : (float) $transaction->partner_stock->stock,
            'partner_units_per_carton' => $transaction->partner_stock?->units_per_carton,
            'hub_name'             => $transaction->partner_stock?->hub_name,

            'unit_cost'            => $transaction->unit_cost ?? $supplierProduct?->cost,
            'supplier_unit_cost'   => $supplierProduct?->cost,
            'supplier_unit_cost_currency' => $supplierProduct?->currency?->code,
            'can_update_supplier_cost' => $supplierProduct !== null && $request->user()?->authTo('supply-chain.edit'),
            'units_per_pack'       => $orgStock?->packed_in ?: $supplierProduct?->units_per_pack,
            'units_per_carton'     => $supplierProduct ? $supplierProduct->units_per_carton : $orgStock?->packed_in,
            'supplier_unit'        => $supplierProduct?->supplier_unit?->value,
            'units_per_supplier_unit' => $supplierProduct?->supplier_unit ? $supplierProduct->unitsPerSupplierUnit() : null,
            'quantity_ordered'     => $transaction->quantity_ordered,
            'has_packing_instructions' => $supplierProduct !== null,
            'minimum_carton_order' => $supplierProduct?->minimum_carton_order ? (int) $supplierProduct->minimum_carton_order : null,

            'net_amount'           => $transaction->net_amount,
            'net_currency'         => $transaction->purchaseOrder ? $transaction->currencyCodeIn($transaction->purchaseOrder) : $transaction->currency?->code,
            'org_net_amount'       => $transaction->org_net_amount,
            'org_currency'         => $transaction->organisation?->currency?->code,
            'org_exchange'         => $transaction->org_exchange,

            'weight'               => $transaction->weight === null ? null : (float) $transaction->weight,
            'volume'               => $transaction->volume === null ? null : (float) $transaction->volume,

            'state'                => $transaction->state->value,
            'state_label'          => $transaction->state->labels()[$transaction->state->value],
            'state_icon'           => $transaction->state->stateIcon()[$transaction->state->value],
            'cancellation'         => $transaction->cancellation,

            'delivery_state'       => $transaction->delivery_state->value,
            'delivery_state_label' => PurchaseOrderTransactionDeliveryStateEnum::labels()[$transaction->delivery_state->value],
            'delivery_state_icon'  => PurchaseOrderTransactionDeliveryStateEnum::stateIcon()[$transaction->delivery_state->value],

            'updateRoute'          => [
                'name'       => 'grp.models.purchase-order.transaction.update',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ],
            'deleteRoute'          => [
                'name'       => 'grp.models.purchase-order.transaction.delete',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'delete',
            ],
            'price_query'          => $transaction->price_query_state ? [
                'state'              => $transaction->price_query_state->value,
                'label'              => $transaction->price_query_state->label(),
                'unit_cost'          => $transaction->price_query_unit_cost,
                'previous_unit_cost' => $transaction->price_query_previous_unit_cost,
                'note'               => $transaction->price_query_note,
                'asked_by'           => $transaction->priceQueriedBy?->contact_name ?: $transaction->priceQueriedBy?->username,
                'asked_at'           => $transaction->price_queried_at,
                'answered_at'        => $transaction->price_query_answered_at,
                'applied_at_once'    => $this->isAppliedAtOnce($transaction->price_queried_at, $transaction->price_query_answered_at),
            ] : null,
            'askPriceRoute'        => ($canAgentAsk = $this->canAgentAsk($transaction, $request)) ? [
                'name'       => 'grp.models.purchase-order.transaction.price_change.ask',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'post',
            ] : null,
            'answerPriceRoute'     => ($canAnswerPrice = $this->canOrganisationAnswer($transaction, $request, $transaction->price_query_state === PurchaseOrderTransactionPriceQueryStateEnum::PENDING)) ? [
                'name'       => 'grp.models.purchase-order.transaction.price_change.answer',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
            'cancelPriceRequestRoute' => $transaction->price_query_state === PurchaseOrderTransactionPriceQueryStateEnum::PENDING && $this->isAgentEditing($transaction, $request) ? [
                'name'       => 'grp.models.purchase-order.transaction.price_change.cancel',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'delete',
            ] : null,
            'price_change_applies_at_once' => $canAgentAsk && AskPurchaseOrderTransactionQuantityChange::isBuyerEditing($transaction->purchaseOrder, $request->user()),
            'price_query_siblings' => $canAnswerPrice ? $this->priceQuerySiblings($transaction) : [],
            'quantity_query'       => $transaction->quantity_query_state ? [
                'state'             => $transaction->quantity_query_state->value,
                'label'             => $transaction->quantity_query_state->label(),
                'quantity'          => $transaction->quantity_query_quantity,
                'previous_quantity' => $transaction->quantity_query_previous_quantity,
                'note'              => $transaction->quantity_query_note,
                'asked_by'          => $transaction->quantityQueriedBy?->contact_name ?: $transaction->quantityQueriedBy?->username,
                'asked_at'          => $transaction->quantity_queried_at,
                'answered_at'       => $transaction->quantity_query_answered_at,
                'applied_at_once'   => $this->isAppliedAtOnce($transaction->quantity_queried_at, $transaction->quantity_query_answered_at),
            ] : null,
            'quantity_changed_by_buyer' => $transaction->purchaseOrder !== null && AskPurchaseOrderTransactionQuantityChange::isChangedByBuyer($transaction->purchaseOrder),
            'quantity_change_applies_at_once' => ($canBuyerChangeQuantity = $this->canBuyerChangeQuantity($transaction, $request))
                || (($canAgentAskQuantity = $this->canAgentAskQuantity($transaction, $request)) && AskPurchaseOrderTransactionQuantityChange::isBuyerEditing($transaction->purchaseOrder, $request->user())),
            'askQuantityRoute'     => $canBuyerChangeQuantity || $canAgentAskQuantity ? [
                'name'       => 'grp.models.purchase-order.transaction.quantity_change.ask',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'post',
            ] : null,
            'cancelQuantityRequestRoute' => $transaction->quantity_query_state === PurchaseOrderTransactionQuantityQueryStateEnum::PENDING && $this->isAgentEditing($transaction, $request) ? [
                'name'       => 'grp.models.purchase-order.transaction.quantity_change.cancel',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'delete',
            ] : null,
            'answerQuantityRoute'  => $this->canOrganisationAnswerQuantity($transaction, $request) ? [
                'name'       => 'grp.models.purchase-order.transaction.quantity_change.answer',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
            'agent_unit_expense'   => $transaction->agent_unit_expense === null ? null : (float) $transaction->agent_unit_expense,
            'agentUnitExpenseRoute' => $this->isAgentEditing($transaction, $request) && SetPurchaseOrderTransactionAgentUnitExpense::isEditable($transaction) ? [
                'name'       => 'grp.models.purchase-order.transaction.agent_unit_expense',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
            'agent_warehouse'      => $this->agentWarehouse($transaction, $request),
            'moved_from'           => $transaction->move_trail ? $transaction->move_trail['from'] : Arr::get($transaction->data, 'moved_from'),
            'moved_to'             => $transaction->move_trail ? $transaction->move_trail['to'] : Arr::get($transaction->data, 'moved_to', []),
            'moveRoute'            => ($movableQuantity = $this->movableQuantity($transaction)) > 0 ? [
                'name'       => 'grp.models.purchase-order.transaction.move',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'post',
                'quantity'   => $movableQuantity,
            ] : null,
            'is_replacement'       => (bool) $transaction->is_replacement,
            'is_free_replacement'  => (bool) $transaction->is_free_replacement,
            'replacement_of'       => $this->decodedJson($transaction->getAttribute('replacement_of')),
            'replacements'         => $this->decodedJson($transaction->getAttribute('replacements')) ?? [],
            'replacementRoute'     => $this->replacementRoute($transaction, $request),
            'undoMove'             => $this->undoMove($transaction),
            'undoCancel'           => $this->undoCancel($transaction, $request),
            'cancelRoute'          => $this->isCancellable($transaction) ? [
                'name'            => 'grp.models.purchase-order.transaction.cancel',
                'parameters'      => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'          => 'patch',
                'reason_required' => !$request->user()?->authTo("procurement.$transaction->organisation_id.edit"),
            ] : null,
        ];
    }

    private function isAgentEditing(PurchaseOrderTransaction $transaction, $request): bool
    {
        $agentOrganisationId = $transaction->purchaseOrder?->isAgentOrder() ? $transaction->purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null
            && $this->viewingOrganisationId($request) === $agentOrganisationId
            && $request->user()?->authTo("procurement.$agentOrganisationId.edit");
    }

    /**
     * A change applied at once is asked and answered in the same moment; an answer to someone's request always comes later.
     */
    private function isAppliedAtOnce(?CarbonInterface $askedAt, ?CarbonInterface $answeredAt): bool
    {
        return $askedAt !== null && $answeredAt !== null && $askedAt->equalTo($answeredAt);
    }

    private function canAgentAsk(PurchaseOrderTransaction $transaction, $request): bool
    {
        if (!AskPurchaseOrderTransactionPriceChange::isAskable($transaction)) {
            return false;
        }

        $agentOrganisationId = $transaction->purchaseOrder->agent?->organisation_id;

        return $agentOrganisationId !== null
            && $this->viewingOrganisationId($request) === $agentOrganisationId
            && $request->user()?->authTo("procurement.$agentOrganisationId.edit");
    }

    /**
     * Unlike a price, a quantity can still be changed after the agent confirmed the order, until the line is shipped.
     */
    private function canAgentAskQuantity(PurchaseOrderTransaction $transaction, $request): bool
    {
        $purchaseOrder       = $transaction->purchaseOrder;
        $agentOrganisationId = $purchaseOrder?->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null
            && $this->viewingOrganisationId($request) === $agentOrganisationId
            && in_array($purchaseOrder->state, PurchaseOrderStateEnum::open())
            && in_array($transaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            && $request->user()?->authTo("procurement.$agentOrganisationId.edit")
            && !AskPurchaseOrderTransactionQuantityChange::isShipped($transaction);
    }

    private function canBuyerChangeQuantity(PurchaseOrderTransaction $transaction, $request): bool
    {
        $purchaseOrder = $transaction->purchaseOrder;

        return $purchaseOrder !== null
            && $this->viewingOrganisationId($request) === $purchaseOrder->organisation_id
            && $request->user()?->authTo("procurement.$purchaseOrder->organisation_id.edit")
            && AskPurchaseOrderTransactionQuantityChange::isQuantityChangeable($transaction);
    }

    private function canOrganisationAnswerQuantity(PurchaseOrderTransaction $transaction, $request): bool
    {
        return $transaction->quantity_query_state === PurchaseOrderTransactionQuantityQueryStateEnum::PENDING
            && in_array($transaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED])
            && in_array($transaction->purchaseOrder?->state, PurchaseOrderStateEnum::open())
            && $request->user()?->authTo("procurement.$transaction->organisation_id.edit");
    }

    private function priceQuerySiblings(PurchaseOrderTransaction $transaction): array
    {
        return AnswerPurchaseOrderTransactionPriceChange::pendingSiblings($transaction)
            ->map(fn (PurchaseOrderTransaction $sibling) => [
                'id'                  => $sibling->id,
                'purchase_order'      => $sibling->purchaseOrder->reference,
                'purchase_order_url'  => route('grp.org.procurement.purchase_orders.show', [$sibling->organisation->slug, $sibling->purchaseOrder->slug]),
                'net_currency'        => $sibling->currencyCodeIn($sibling->purchaseOrder),
                'unit_cost'           => $sibling->unit_cost,
                'new_unit_cost'       => $sibling->price_query_unit_cost,
                'previous_unit_cost'  => $sibling->price_query_previous_unit_cost,
                'note'                => $sibling->price_query_note,
                'asked_by'            => $sibling->priceQueriedBy?->contact_name ?: $sibling->priceQueriedBy?->username,
            ])
            ->all();
    }

    private function canOrganisationAnswer(PurchaseOrderTransaction $transaction, $request, bool $isQuestionPending): bool
    {
        return $isQuestionPending
            && in_array($transaction->state, [PurchaseOrderTransactionStateEnum::SUBMITTED, PurchaseOrderTransactionStateEnum::CONFIRMED], true)
            && in_array($transaction->purchaseOrder?->state, PurchaseOrderStateEnum::open(), true)
            && $request->user()?->authTo("procurement.$transaction->organisation_id.edit");
    }

    /**
     * What the agent holds of an agent order's line, with packing it for the agent viewing its own order and adding it
     * to a container for whoever may fill the containers.
     */
    public function agentWarehouse(PurchaseOrderTransaction $transaction, $request): ?array
    {
        if ($transaction->getAttribute('quantity_awaiting_delivery') === null) {
            return null;
        }

        $purchaseOrder       = $transaction->purchaseOrder;
        $agentOrganisationId = $purchaseOrder?->agent?->organisation_id;
        $user                = $request->user();

        $isAgentEditing = $agentOrganisationId !== null
            && $this->viewingOrganisationId($request) === $agentOrganisationId
            && $user?->authTo("procurement.$agentOrganisationId.edit");

        $packable = (float) $transaction->getAttribute('quantity_packable');
        $packed   = (float) $transaction->getAttribute('quantity_packed');
        $notOnContainers = max(0, (float) $transaction->getAttribute('quantity_awaiting_delivery'));
        $onContainers    = max(0, (float) $transaction->quantity_ordered - $notOnContainers);
        $kept            = (float) $transaction->quantity_kept_at_agent;
        $heldAtAgent     = min($kept, $notOnContainers);
        $awaiting        = max(0, round($notOnContainers - $kept, 3));

        $canEdit = (bool) $user?->authTo("procurement.$transaction->organisation_id.edit");

        $readyToShip = $purchaseOrder && StoreStockDeliveryFromPurchaseOrder::shipsFromAgentWarehouse($purchaseOrder)
            ? max(0, min($notOnContainers, (float) $transaction->getAttribute('quantity_received_at_agent_warehouse') - $onContainers))
            : $notOnContainers;
        if ($transaction->state === PurchaseOrderTransactionStateEnum::SETTLED) {
            $readyToShip = min($readyToShip, $heldAtAgent);
        }

        $isShippable = ($purchaseOrder?->state->isAgreed() && $transaction->state === PurchaseOrderTransactionStateEnum::CONFIRMED)
            || ($purchaseOrder?->state === PurchaseOrderStateEnum::SETTLED && $transaction->state === PurchaseOrderTransactionStateEnum::SETTLED && $heldAtAgent > StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE);

        $canAddToContainer = $isShippable
            && $readyToShip > StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE
            && ($isAgentEditing || $canEdit);

        $canKeep  = $purchaseOrder && KeepPurchaseOrderTransactionAtAgent::userCanKeep($purchaseOrder, $user);
        $keepable = $canKeep ? KeepPurchaseOrderTransactionAtAgent::keepableQuantity($transaction, $onContainers) : 0;

        return [
            'quantity_received'                => (float) $transaction->getAttribute('quantity_received_at_agent_warehouse'),
            'quantity_packable'                => $packable,
            'quantity_to_check'                => (float) $transaction->getAttribute('quantity_to_check'),
            'quantity_packed'                  => $packed,
            'quantity_awaiting_delivery'       => $awaiting,
            'quantity_not_on_containers'       => $notOnContainers,
            'quantity_ready_to_ship'           => $readyToShip,
            'quantity_packed_not_on_container' => max(0, round($packed - $onContainers, 3)),
            'keep_at_agent'                    => $keepable > 0 ? [
                'quantity'        => $keepable,
                'min_note_length' => KeepPurchaseOrderTransactionAtAgent::MIN_NOTE_LENGTH,
                'route'           => [
                    'name'       => 'grp.models.purchase-order.transaction.keep_at_agent',
                    'parameters' => ['purchaseOrder' => $transaction->purchase_order_id, 'purchaseOrderTransaction' => $transaction->id],
                    'method'     => 'post',
                ],
            ] : null,
            'kept_at_agent'                    => $heldAtAgent > StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE ? [
                'quantity'   => round($heldAtAgent, 3),
                'note'       => Arr::get(collect(Arr::get($transaction->data, 'kept_at_agent', []))->whereNull('undone_at')->last(), 'note'),
                'undo_route' => $canKeep && UndoKeepPurchaseOrderTransactionAtAgent::isUndoable($transaction) ? [
                    'name'       => 'grp.models.purchase-order.transaction.keep_at_agent.undo',
                    'parameters' => ['purchaseOrder' => $transaction->purchase_order_id, 'purchaseOrderTransaction' => $transaction->id],
                    'method'     => 'delete',
                ] : null,
            ] : null,
            'pack_route'                       => $isAgentEditing && $packable > 0 ? [
                'name'       => 'grp.models.purchase-order.transaction.pack',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
            'unpack_route'                     => $isAgentEditing && $packed > 0 ? [
                'name'       => 'grp.models.purchase-order.transaction.unpack',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'patch',
            ] : null,
            'containers_route'                 => $canAddToContainer ? [
                'name'       => 'grp.json.purchase_order.open_agent_containers',
                'parameters' => ['purchaseOrder' => $transaction->purchase_order_id],
            ] : null,
            'new_container_route'              => $canAddToContainer ? [
                'name'       => 'grp.models.purchase-order.new_container',
                'parameters' => ['purchaseOrder' => $transaction->purchase_order_id],
                'method'     => 'post',
            ] : null,
            'organisation_code'                => $transaction->organisation?->code,
            'is_qc_approved'                   => $purchaseOrder?->qc_passed_at !== null,
            'containers'                       => $this->containersOfLine($transaction, $request, $isAgentEditing || $canEdit),
        ];
    }

    /**
     * The containers holding units of the line, linked from the agent's or the buyer's side, and removable while in process.
     */
    private function containersOfLine(PurchaseOrderTransaction $transaction, $request, bool $canRemove): array
    {
        $viewingOrganisation = $this->viewingOrganisation($request);
        $isAgentViewing      = $viewingOrganisation instanceof Organisation && $viewingOrganisation->id !== $transaction->organisation_id;

        return collect(json_decode($transaction->getAttribute('agent_containers') ?? '[]', true))
            ->map(fn (array $container) => [
                'id'            => $container['id'],
                'reference'     => $container['reference'],
                'unit_quantity' => (float) $container['unit_quantity'],
                'cbm'           => $container['cbm'] === null ? null : round((float) $container['cbm'], 2),
                'show_route'    => $viewingOrganisation instanceof Organisation ? [
                    'name'       => $isAgentViewing ? 'grp.org.agent.stock_deliveries.show' : 'grp.org.procurement.stock_deliveries.show',
                    'parameters' => [$viewingOrganisation->slug, $container['slug']],
                ] : null,
                'remove_route'  => $canRemove && $container['state'] === StockDeliveryStateEnum::IN_PROCESS->value ? [
                    'name'       => 'grp.models.stock-delivery.purchase_order_items.remove',
                    'parameters' => ['stockDelivery' => $container['id'], 'purchaseOrderTransaction' => $transaction->id],
                    'method'     => 'delete',
                ] : null,
            ])
            ->values()
            ->all();
    }

    private function viewingOrganisationId($request): ?int
    {
        return $this->viewingOrganisation($request)?->id;
    }

    private function viewingOrganisation($request): ?Organisation
    {
        $route        = $request->route();
        $organisation = $route?->hasParameters() ? $route->parameter('organisation') : null;

        return $organisation instanceof Organisation ? $organisation : null;
    }

    /**
     * Only on a live line moved here from another supplier and not taken back yet; the reason is shown on the disabled button.
     *
     * @return array{route: array{name: string, parameters: array<string, int>, method: string}, blocked_reason: string|null}|null
     */
    private function undoMove(PurchaseOrderTransaction $transaction): ?array
    {
        $movedFrom = Arr::get($transaction->data, 'moved_from');

        if (!$movedFrom || Arr::get($movedFrom, 'undone_at') || $transaction->state === PurchaseOrderTransactionStateEnum::CANCELLED) {
            return null;
        }

        return [
            'route'          => [
                'name'       => 'grp.models.purchase-order.transaction.move.undo',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'post',
            ],
            'blocked_reason' => array_key_exists('undo_move_blocked_reason', $transaction->getAttributes())
                ? $transaction->getAttribute('undo_move_blocked_reason')
                : UndoMovePurchaseOrderTransaction::blockedReason($transaction),
        ];
    }

    private function undoCancel(PurchaseOrderTransaction $transaction, $request): ?array
    {
        $purchaseOrder = $transaction->purchaseOrder;

        if ($transaction->state !== PurchaseOrderTransactionStateEnum::CANCELLED
            || !$purchaseOrder
            || !in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)
            || UndoCancelPurchaseOrderTransaction::isCancelledByMove($transaction)) {
            return null;
        }

        $agentOrganisationId = $purchaseOrder->isAgentOrder() ? $purchaseOrder->agent?->organisation_id : null;
        $user                = $request->user();

        if (!$user?->authTo("procurement.$transaction->organisation_id.edit")
            && !($agentOrganisationId !== null && $user?->authTo("procurement.$agentOrganisationId.edit"))) {
            return null;
        }

        return [
            'route'          => [
                'name'       => 'grp.models.purchase-order.transaction.cancel.undo',
                'parameters' => [
                    'purchaseOrder'            => $transaction->purchase_order_id,
                    'purchaseOrderTransaction' => $transaction->id,
                ],
                'method'     => 'post',
            ],
            'blocked_reason' => UndoCancelPurchaseOrderTransaction::blockedReason($transaction),
        ];
    }

    private function movableQuantity(PurchaseOrderTransaction $transaction): float
    {
        return MovePurchaseOrderTransactionToSupplier::movableQuantity(
            $transaction,
            (float) $transaction->getAttribute('quantity_packable'),
            (bool) $transaction->getAttribute('is_on_locked_delivery')
        );
    }

    private function decodedJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        return is_string($value) ? json_decode($value, true) : null;
    }

    /**
     * INI-615. The buying organisation, or the agent of an order through an agent, orders a replacement from a supplier
     * order line whose goods were checked.
     *
     * @return array<string, mixed>|null
     */
    private function replacementRoute(PurchaseOrderTransaction $transaction, $request): ?array
    {
        $checkedQuantity = (float) $transaction->getAttribute('replacement_checked_quantity');

        if ($checkedQuantity <= 0
            || $transaction->purchaseOrder?->parent_type !== 'OrgSupplier'
            || in_array($transaction->state, [PurchaseOrderTransactionStateEnum::CANCELLED, PurchaseOrderTransactionStateEnum::NOT_RECEIVED], true)
            || !$this->canOrderReplacement($transaction, $request)) {
            return null;
        }

        $maxQuantity     = max(0, round($checkedQuantity - (float) $transaction->getAttribute('replacement_replaced_quantity'), 3));
        $supplierProduct = $transaction->supplierProduct;

        return [
            'name'             => 'grp.models.purchase-order.transaction.replacement',
            'parameters'       => [
                'purchaseOrder'            => $transaction->purchase_order_id,
                'purchaseOrderTransaction' => $transaction->id,
            ],
            'method'           => 'post',
            'checked_quantity' => $checkedQuantity,
            'max_quantity'     => $maxQuantity,
            'unit_cost'        => $supplierProduct?->cost === null ? null : (float) $supplierProduct->cost,
            'currency_code'    => $supplierProduct?->currency?->code,
            'purchase_order'   => StorePurchaseOrderTransactionReplacement::nextReplacementReferenceOf($transaction->purchaseOrder),
            'blocked_reason'   => $maxQuantity <= 0 ? __('Every checked unit of this line already has a replacement') : null,
        ];
    }

    private function canOrderReplacement(PurchaseOrderTransaction $transaction, $request): bool
    {
        $user = $request->user();
        if ($user?->authTo("procurement.$transaction->organisation_id.edit")) {
            return true;
        }

        $agentOrganisationId = $transaction->purchaseOrder?->isAgentOrder() ? $transaction->purchaseOrder->agent?->organisation_id : null;

        return $agentOrganisationId !== null && (bool) $user?->authTo("procurement.$agentOrganisationId.edit");
    }

    private function isCancellable(PurchaseOrderTransaction $transaction): bool
    {
        if ($transaction->purchaseOrder?->areLinesLockedByProduction()) {
            return false;
        }

        return match ($transaction->state) {
            PurchaseOrderTransactionStateEnum::SUBMITTED => true,
            PurchaseOrderTransactionStateEnum::CONFIRMED => !$transaction->is_on_delivery,
            default => false,
        };
    }
}
