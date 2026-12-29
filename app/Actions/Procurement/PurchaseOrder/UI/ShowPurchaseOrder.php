<?php

/*
 * Author: Jonathan Lopez Sanchez <jonathan@ancientwisdom.biz>
 * Created: Wed, 15 Mar 2023 13:52:57 Central European Standard Time, Malaga, Spain
 * Copyright (c) 2023, Inikoo LTD
 */

namespace App\Actions\Procurement\PurchaseOrder\UI;

use App\Actions\Procurement\PurchaseOrder\PdfPackingInstructions;
use App\Actions\SupplyChain\PackingSpec\GetPurchaseOrderPackingSpecGaps;
use App\Events\BroadcastPurchaseOrderLastEdited;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\Procurement\SupplierAgreedTerm\UI\GetAgreement;
use App\Actions\Procurement\SupplierAgreedTerm\CheckAgainstAgreedTerms;
use App\Actions\Procurement\SupplierAgreedTerm\UI\GetPurchaseOrderAgreement;
use App\Actions\Traits\Authorisations\WithProcurementAuthorisation;
use App\Actions\Helpers\History\UI\IndexHistory;
use App\Actions\Helpers\Media\UI\IndexAttachments;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderPaymentMethodEnum;
use App\Http\Resources\Helpers\Attachment\AttachmentsResource;
use App\Http\Resources\Procurement\PurchaseOrderComplianceDocumentsResource;
use App\Actions\Procurement\ProcurementNote\UI\IndexProcurementNotes;
use App\Http\Resources\Procurement\ProcurementNoteResource;
use App\Actions\OrgAction;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateFromCancelled;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\CurrencyExchange\GetHistoricCurrencyExchange;
use App\Actions\Procurement\PurchaseOrder\PdfPurchaseOrder;
use App\Actions\Procurement\OrgAgent\GetAgentStockCoverBuckets;
use App\Actions\Procurement\OrgAgent\UI\IndexAgentCoverBucketItems;
use App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum;
use App\Actions\Procurement\OrgAgent\UI\ShowOrgAgent;
use App\Actions\Procurement\OrgPartner\UI\ShowOrgPartner;
use App\Actions\Procurement\OrgSupplier\UI\ShowOrgSupplier;
use App\Actions\Procurement\PurchaseOrder\ConfirmPurchaseOrderPayment;
use App\Actions\Procurement\PurchaseOrder\NotifyPurchaseOrderBalanceDue;
use App\Actions\Procurement\PurchaseOrder\RemindPurchaseOrderBalancePayment;
use App\Actions\Procurement\PurchaseOrder\RemovePurchaseOrderAttachment;
use App\Actions\Procurement\PurchaseOrder\ResolvePurchaseOrderDeliveryAddress;
use App\Actions\Procurement\PurchaseOrder\Traits\WithPurchaseOrderWeightAndVolume;
use App\Actions\Procurement\PurchaseOrder\ChangePurchaseOrderSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\GetPurchaseOrderPriceRequests;
use App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionToSupplier;
use App\Actions\Procurement\PurchaseOrderTransaction\SplitPurchaseOrderTransactionsToBabyPurchaseOrder;
use App\Actions\Procurement\PurchaseOrderTransaction\UI\IndexPurchaseOrderTransactions;
use App\Actions\Procurement\UI\ShowProcurementDashboard;
use App\Actions\Procurement\WithAgentOrganisation;
use App\Actions\SupplyChain\DepositRequest\GetAgentMoneyRequestLines;
use App\Actions\SupplyChain\Agent\UI\GetAgentCleanHandoverScore;
use App\Actions\SupplyChain\AgentInvoice\SyncAgentInvoiceChargesFromLedger;
use App\Actions\SupplyChain\AgentPayment\DeleteAgentPayment;
use App\Models\SupplyChain\AgentPayment;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStageEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\UI\Procurement\PurchaseOrderTabsEnum;
use App\Actions\Procurement\PurchaseOrder\SendPurchaseOrderToSupplier;
use App\Actions\Procurement\PurchaseOrder\SendPartnerPurchaseOrderToSeller;
use App\Actions\Ordering\Order\UI\IndexDispatchedEmailsInOrder;
use App\Http\Resources\Ordering\DispatchedEmailsInOrderResource;
use App\Http\Resources\History\HistoryResource;
use App\Http\Resources\Procurement\OrgSupplierResource;
use App\Http\Resources\Procurement\PurchaseOrderOrgSupplierProductsResource;
use App\Http\Resources\Procurement\PurchaseOrderResource;
use App\Http\Resources\Procurement\PurchaseOrderTransactionResource;
use App\Actions\GoodsIn\StockDelivery\UI\ShowStockDelivery;
use App\Models\GoodsIn\StockDelivery;
use App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderReference;
use App\Models\SysAdmin\User;
use App\Models\Helpers\Currency;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\PurchaseOrder;
use App\Models\Procurement\PurchaseOrderDepositPayment;
use App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid;
use App\Actions\Procurement\AgentGoodsReceipt\UI\GetPurchaseOrderGoodsReceipts;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SysAdmin\Organisation;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Ordering\Order;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentAccess;
use App\Actions\Goods\ProductDevelopment\UI\GetRelatedProductDevelopments;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowPurchaseOrder extends OrgAction
{
    use WithProcurementAuthorisation;
    use WithPurchaseOrderWeightAndVolume;
    use WithAgentOrganisation;

    private const array AGENT_ACTION_KEYS = ['edit_estimated_delivery_date', 'cancel_purchase_order', 'undo_cancel_purchase_order', 'pull_from_other_order', 'change_supplier'];

    private bool $agentCanEdit = false;

    public function handle(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        return $purchaseOrder;
    }

    public function asController(Organisation $organisation, PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        $this->initialisation($organisation, $request)->withTab(PurchaseOrderTabsEnum::values(), $this->defaultTab($purchaseOrder));
        $this->authorizeProcurementRecord($purchaseOrder);
        $this->agentCanEdit = $this->agentEditsOwnOrder($purchaseOrder, $request->user());

        return $this->handle($purchaseOrder);
    }

    public function inOrgSupplier(Organisation $organisation, OrgSupplier $orgSupplier, PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        $this->initialisation($organisation, $request)->withTab(PurchaseOrderTabsEnum::values(), $this->defaultTab($purchaseOrder));
        $this->authorizeProcurementRecord($purchaseOrder);

        return $this->handle($purchaseOrder);
    }

    public function inOrgAgent(Organisation $organisation, OrgAgent $orgAgent, PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        abort_unless(
            $purchaseOrder->agent_id !== null
            && $purchaseOrder->agent_id === $orgAgent->agent_id
            && $purchaseOrder->organisation_id === $orgAgent->organisation_id,
            404
        );
        $this->initialisation($organisation, $request)->withTab(PurchaseOrderTabsEnum::values(), $this->defaultTab($purchaseOrder));
        $this->authorizeProcurementRecord($purchaseOrder);

        return $this->handle($purchaseOrder);
    }

    public function inOrgPartner(Organisation $organisation, OrgPartner $orgPartner, PurchaseOrder $purchaseOrder, ActionRequest $request): PurchaseOrder
    {
        $this->initialisation($organisation, $request)->withTab(PurchaseOrderTabsEnum::values(), $this->defaultTab($purchaseOrder));
        $this->authorizeProcurementRecord($purchaseOrder);

        return $this->handle($purchaseOrder);
    }

    private function defaultTab(PurchaseOrder $purchaseOrder): string
    {
        $isEmptyOpenOrder = $purchaseOrder->state == PurchaseOrderStateEnum::IN_PROCESS
            && $purchaseOrder->parent instanceof OrgSupplier
            && !$purchaseOrder->purchaseOrderTransactions()->exists();

        return $isEmptyOpenOrder ? PurchaseOrderTabsEnum::PRODUCTS->value : PurchaseOrderTabsEnum::ITEMS->value;
    }

    public function htmlResponse(PurchaseOrder $purchaseOrder, ActionRequest $request): Response
    {
        $this->validateAttributes();

        $showProductsTab = $purchaseOrder->state == PurchaseOrderStateEnum::IN_PROCESS
            && $purchaseOrder->parent instanceof OrgSupplier
            && !$purchaseOrder->isReplacementOrder();
        $hiddenAttachmentScopes = $purchaseOrder->organisation_id === $this->organisation->id ? [] : PurchaseOrderAttachmentScopeEnum::hiddenFromAgent();
        $uploadExcel = $this->canEdit && $this->acceptsSpreadsheet($purchaseOrder);
        $draftOrgAgent = $this->draftOrgAgent($purchaseOrder);
        $products = fn () => match (true) {
            !$showProductsTab        => null,
            $draftOrgAgent !== null => JsonResource::collection(IndexAgentCoverBucketItems::make()->onSupplier($draftOrgAgent, $purchaseOrder->supplier_id, PurchaseOrderTabsEnum::PRODUCTS->value, $purchaseOrder->id))
                ->additional(['ordering' => IndexAgentCoverBucketItems::make()->orderingFilters($draftOrgAgent, $purchaseOrder->supplier_id, $purchaseOrder->organisation->currency->code, PurchaseOrderTabsEnum::PRODUCTS->value, $purchaseOrder->id)]),
            default                  => PurchaseOrderOrgSupplierProductsResource::collection(IndexPurchaseOrderOrgSupplierProducts::run($purchaseOrder->parent, $purchaseOrder, PurchaseOrderTabsEnum::PRODUCTS->value))
                ->additional(['ordering' => IndexPurchaseOrderOrgSupplierProducts::make()->orderingFilters($purchaseOrder->parent, $purchaseOrder, PurchaseOrderTabsEnum::PRODUCTS->value)]),
        };
        $items = fn () => $draftOrgAgent
            ? JsonResource::collection(IndexAgentCoverBucketItems::make()->onSupplierDrafts($draftOrgAgent, $purchaseOrder->supplier_id, PurchaseOrderTabsEnum::ITEMS->value, $purchaseOrder->id))
                ->additional(['this_order_only' => $request->boolean(PurchaseOrderTabsEnum::ITEMS->value.'_filter.this_order')])
            : PurchaseOrderTransactionResource::collection(IndexPurchaseOrderTransactions::run($purchaseOrder, PurchaseOrderTabsEnum::ITEMS->value));

        $orderer = [];
        $productListRoute = [];
        $weightAndVolume = $this->getPurchaseOrderWeightAndVolume($purchaseOrder);
        $deliveryStats = $this->getDeliveryStats($purchaseOrder);
        $numberOfItems = $purchaseOrder->purchaseOrderTransactions()->count();
        $hasItems = $numberOfItems > 0;
        $defaultDeliveryAddress = ResolvePurchaseOrderDeliveryAddress::run($purchaseOrder->organisation);
        $deliveryAddress        = ResolvePurchaseOrderDeliveryAddress::run(
            $purchaseOrder->organisation,
            Arr::get($purchaseOrder->data, 'delivery_address')
        );

        if ($purchaseOrder->parent instanceof OrgPartner) {
            $orderer = ['name' => $purchaseOrder->parent->partner->name, 'type' => 'Partner'];
            $productListRoute = [
                'method'     => 'get',
                'name'       => 'grp.json.org-partner.purchase-order-org-stocks',
                'parameters' => [
                    'orgPartner'    => $purchaseOrder->parent->id,
                    'purchaseOrder' => $purchaseOrder->slug,
                ],
            ];
        } elseif ($purchaseOrder->parent instanceof OrgSupplier) {
            $orderer = OrgSupplierResource::make($purchaseOrder->parent)->toArray($request);
            if ($purchaseOrder->isAgentOrder() && $orgAgent = $purchaseOrder->orgAgentOfOrder()) {
                $orderer['via_agent'] = [
                    'name' => $orgAgent->agent->name,
                    'slug' => $orgAgent->slug,
                ];
            }
            $productListRoute = [
                'method'     => 'get',
                'name'       => 'grp.json.org-supplier.org-supplier-products',
                'parameters' => [
                    'orgSupplier' => $purchaseOrder->parent->slug,
                    'purchaseOrder' => $purchaseOrder->slug,
                ],
            ];
        }

        return Inertia::render(
            'Procurement/PurchaseOrder',
            [
                'title'       => '(' . $purchaseOrder->reference . ') ' . __('Purchase Order'),
                'breadcrumbs' => $this->getBreadcrumbs($purchaseOrder, $request->route()->getName(), $request->route()->originalParameters()),
                'navigation'  => [
                    'previous' => $this->getPrevious($purchaseOrder, $request),
                    'next'     => $this->getNext($purchaseOrder, $request),
                ],
                'pageHead'    => [
                    'title' => $purchaseOrder->reference,
                    'icon'  => [
                        'icon'  => ['fal', 'clipboard-list'],
                        'title' => __('Purchase Order'),
                    ],
                    'afterTitle' => [
                        'label' => PurchaseOrderStateEnum::labels()[$purchaseOrder->state->value],
                    ],
                    'actions' => $this->arrangePageHeadActions([
                        $this->canEdit || $this->agentCanEdit ? [
                            'type'  => 'button',
                            'style' => 'edit',
                            'key'   => 'edit',
                            'label' => __('Edit'),
                            'route' => [
                                'name'       => 'grp.org.procurement.purchase_orders.edit',
                                'parameters' => [$this->organisation->slug, $purchaseOrder->slug],
                            ],
                        ] : false,
                        [
                            'type'   => 'button',
                            'style'  => 'tertiary',
                            'label'  => 'PDF',
                            'target' => '_blank',
                            'icon'   => 'fal fa-file-pdf',
                            'key'    => 'pdf',
                            'route'  => [
                                'name'       => 'grp.org.procurement.purchase_orders.pdf',
                                'parameters' => ['organisation' => $this->organisation->slug, 'purchaseOrder' => $purchaseOrder->slug, 'filename' => PdfPurchaseOrder::make()->filename($purchaseOrder)],
                            ],
                            'options' => [
                                [
                                    'value'      => 'with_images',
                                    'label'      => __('Product images'),
                                    'is_checked' => false,
                                ],
                            ],
                        ],
                        in_array($purchaseOrder->parent_type, ['OrgAgent', 'OrgSupplier']) ? [
                            'type'    => 'button',
                            'style'   => 'tertiary',
                            'label'   => __('Packing instructions'),
                            'tooltip' => __('One page per product for the packers. Print a single product from the box icon next to its code.'),
                            'target'  => '_blank',
                            'icon'    => 'fal fa-file-pdf',
                            'key'     => 'packing_instructions',
                            'route'   => [
                                'name'       => 'grp.org.procurement.purchase_orders.packing_instructions',
                                'parameters' => ['organisation' => $this->organisation->slug, 'purchaseOrder' => $purchaseOrder->slug, 'filename' => PdfPackingInstructions::make()->filename($purchaseOrder)],
                            ],
                        ] : false,
                        in_array($purchaseOrder->parent_type, ['OrgAgent', 'OrgSupplier']) ? [
                            'type'         => 'button',
                            'style'        => 'tertiary',
                            'label'        => __('Labels'),
                            'tooltip'      => __('One PDF with a label per carton, SKO or unit of every line, for the supplier. The link works for 7 days without an account, so it can go in the email.'),
                            'target'       => '_blank',
                            'icon'         => 'fal fa-tags',
                            'key'          => 'labels',
                            'optionsTitle' => __('Labels to include'),
                            'route'        => [
                                'name'       => 'grp.org.procurement.purchase_orders.labels',
                                'parameters' => ['organisation' => $this->organisation->slug, 'purchaseOrder' => $purchaseOrder->slug],
                            ],
                            'options'      => [
                                ['value' => 'carton', 'label' => __('Carton labels'), 'is_checked' => true],
                                ['value' => 'sko', 'label' => __('SKO labels'), 'is_checked' => false],
                                ['value' => 'unit', 'label' => __('Unit labels'), 'is_checked' => false],
                                ['value' => 'unique', 'label' => __('Unique only (one per product)'), 'is_checked' => false, 'separated' => true],
                            ],
                        ] : false,
                        ...($uploadExcel ? [] : [$this->downloadExcelAction($purchaseOrder)]),
                        ...($this->emailToSupplierAction($purchaseOrder) ?? []),
                        ...match (true) {
                            $this->agentCanEdit => $this->getAgentActions($purchaseOrder),
                            $this->canEdit      => $this->getActions($purchaseOrder, $showProductsTab),
                            default             => [],
                        },
                    ]),
                ],
                'rename_reference'         => UpdatePurchaseOrderReference::canRename($purchaseOrder, $request->user()) && UpdatePurchaseOrderReference::isRenameable($purchaseOrder) ? [
                    'availability_route' => [
                        'name'       => 'grp.json.purchase_order.reference_availability',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                            ...($this->isAgentViewingOwnOrder($purchaseOrder) ? ['as_agent' => 1] : []),
                        ],
                    ],
                    'update_route'       => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.reference.update',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                ] : null,
                'upload_excel'             => $uploadExcel ? $this->uploadExcel($purchaseOrder) : null,
                'submit_problems'          => Inertia::optional(fn () => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS && SendPartnerPurchaseOrderToSeller::appliesTo($purchaseOrder)
                    ? SendPartnerPurchaseOrderToSeller::make()->submitProblems($purchaseOrder, $request->user())
                    : []),
                'data'                     => PurchaseOrderResource::make($purchaseOrder),
                'last_edit'                => BroadcastPurchaseOrderLastEdited::lastEdit($purchaseOrder),
                'timelines'                => $this->getTimeline($purchaseOrder),
                'stock_delivery_timelines' => $this->getStockDeliveryTimelines($purchaseOrder),
                'stages'                   => $this->getStages($purchaseOrder),
                'po_description'           => [
                    'value'    => $purchaseOrder->description,
                    'can_edit' => ($this->canEdit && $purchaseOrder->organisation_id === $this->organisation->id) || $this->agentCanEdit,
                ],
                'ready_checks'             => fn () => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS ? null : GetPurchaseOrderReadyChecks::run($purchaseOrder, $this->agentCanEdit),
                'stage_containers'         => fn () => $purchaseOrder->state === PurchaseOrderStateEnum::IN_PROCESS ? null : GetPurchaseOrderContainers::run($purchaseOrder, $this->organisation, $request),
                'baby_split'               => $this->agentCanEdit && SplitPurchaseOrderTransactionsToBabyPurchaseOrder::isSplittableOrder($purchaseOrder) ? ['purchase_order_id' => $purchaseOrder->id] : null,
                'agent_receiving'          => fn () => $this->isAgentViewingOwnOrder($purchaseOrder) ? GetPurchaseOrderGoodsReceipts::run($purchaseOrder, $this->agentCanEdit) : null,
                'open_agent_deliveries'    => $purchaseOrder->state->isAgreed()
                    ? StoreStockDeliveryFromPurchaseOrder::openAgentDeliveries($purchaseOrder)
                        ->map(fn (StockDelivery $stockDelivery) => [
                            'id'                     => $stockDelivery->id,
                            'reference'              => $stockDelivery->reference,
                            'date'                   => $stockDelivery->date,
                            'number_purchase_orders' => $stockDelivery->number_purchase_orders,
                        ])->values()
                    : [],
                'order_notes'              => $this->getOrderNotes($purchaseOrder, $request),
                'agent_money'              => $agentMoney = ConfirmPurchaseOrderPayment::acceptsPayments($purchaseOrder) ? $this->getAgentMoney($purchaseOrder) : null,
                'payments'                 => !$agentMoney && ConfirmPurchaseOrderPayment::acceptsPayments($purchaseOrder) ? $this->getPayments($purchaseOrder, $request) : null,
                'delivery_items'            => $purchaseOrder->state->isAgreed()
                    ? $purchaseOrder->purchaseOrderTransactions()
                        ->where('state', PurchaseOrderTransactionStateEnum::CONFIRMED)
                        ->with(['supplierProduct:id,code,name,image_id', 'supplierProduct.image', 'orgStock:id,code,name', 'orgStock.tradeUnits.image'])
                        ->get(['id', 'supplier_product_id', 'org_stock_id', 'quantity_ordered'])
                        ->map(function (PurchaseOrderTransaction $transaction) {
                            $tradeUnit  = $transaction->orgStock?->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);
                            $imageOwner = $tradeUnit ?? ($transaction->supplierProduct?->image_id ? $transaction->supplierProduct : null);

                            return [
                                'id'               => $transaction->id,
                                'code'             => $transaction->supplierProduct?->code ?? $transaction->orgStock?->code,
                                'name'             => $transaction->supplierProduct?->name ?? $transaction->orgStock?->name,
                                'quantity_ordered' => $transaction->quantity_ordered,
                                'image_thumbnail'  => $imageOwner?->imageSources(80, 80),
                                'image_full'       => $imageOwner?->image?->fullResolutionUrls(),
                            ];
                        })->values()
                    : [],
                'tabs'        => [
                    'current'    => $this->tab,
                    'navigation' => array_replace_recursive(
                        PurchaseOrderTabsEnum::navigationExcept(array_filter([
                            $showProductsTab ? null : PurchaseOrderTabsEnum::PRODUCTS,
                            $purchaseOrder->parent_type === 'OrgPartner' ? PurchaseOrderTabsEnum::COMPLIANCE : null,
                        ])),
                        [PurchaseOrderTabsEnum::ITEMS->value => ['number' => $numberOfItems]]
                    ),
                ],
                'routes'      => [
                    'updatePurchaseOrderRoute' => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.update',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                    'products_list' => $purchaseOrder->organisation_id === $this->organisation->id ? $productListRoute : [],
                ],
                'box_stats'   => [
                    'first_block'   => [
                        'orderer'  => $orderer,
                        'delivery' => [
                            'type'             => Arr::get($purchaseOrder->data, 'delivery_type'),
                            'incoterm'         => Arr::get($purchaseOrder->data, 'incoterm'),
                            'port_of_export'   => Arr::get($purchaseOrder->data, 'port_of_export'),
                            'port_of_import'   => Arr::get($purchaseOrder->data, 'port_of_import'),
                            'delivery_address' => $deliveryAddress,
                            'is_own_warehouse' => $purchaseOrder->organisation_id === $this->organisation->id
                                && $deliveryAddress === $defaultDeliveryAddress,
                            'default_delivery_address' => $defaultDeliveryAddress,
                            'follows_default'          => blank(Arr::get($purchaseOrder->data, 'delivery_address')),
                            'update_route'             => $this->canChangeDeliveryAddress($purchaseOrder, $request) ? [
                                'method'     => 'patch',
                                'name'       => 'grp.models.purchase-order.update',
                                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                            ] : null,
                        ],
                        'seller_order' => $this->sellerOrder($purchaseOrder, $request),
                        'clean_handover' => $purchaseOrder->isAgentOrder() ? [
                            'approved_ready_at'      => $purchaseOrder->approved_ready_at,
                            'compliance_complete_at' => $purchaseOrder->compliance_complete_at,
                            'chs_excluded'           => $purchaseOrder->chs_excluded,
                            'chs_exclusion_reason'   => $purchaseOrder->chs_exclusion_reason,
                        ] : null,
                    ],
                    'second_block'     => [
                        'state'                    => PurchaseOrderStateEnum::labels()[$purchaseOrder->state->value],
                        'delivery_state'           => PurchaseOrderDeliveryStateEnum::stateIcon()[$purchaseOrder->delivery_state->value],
                        'total_items'              => $numberOfItems,
                        'total_delivery_items'     => $deliveryStats['total_delivery_items'],
                        'total_placed_items'       => $deliveryStats['total_placed_items'],
                        'is_delivery_items_active' => $deliveryStats['is_delivery_items_active'],
                        'is_placed_items_active'   => $deliveryStats['is_placed_items_active'],
                        'shipped_lines'            => $deliveryStats['shipped_lines'],
                        'weight'                   => $hasItems ? Arr::get($weightAndVolume, 'gross_weight') : 0,
                        'volume'                   => $hasItems ? Arr::get($weightAndVolume, 'volume') : 0,
                        'is_weight_partial'        => $hasItems && Arr::get($weightAndVolume, 'is_weight_partial'),
                        'is_volume_partial'        => $hasItems && Arr::get($weightAndVolume, 'is_volume_partial'),
                        'total_skos'               => $hasItems ? Arr::get($weightAndVolume, 'skos') : 0,
                        'total_units'              => $hasItems ? Arr::get($weightAndVolume, 'units') : 0,
                        'production_time'          => null, // Todo: not sure in which states this should appear, so far only known when the purchase order is cancelled
                        'delivery_time'            => null, // Todo: not sure in which states this should appear, so far only known when the purchase order is cancelled
                    ],
                    'third_block' => [
                        'currency'     => $purchaseOrder->currency?->code,
                        'org_currency' => $purchaseOrder->organisation?->currency?->code,
                        'org_exchange' => $purchaseOrder->org_exchange,
                        'items'        => $purchaseOrder->cost_items,
                        'total'        => $purchaseOrder->cost_total,
                        'org_items'    => $purchaseOrder->purchaseOrderTransactions()->sum('org_net_amount'),
                        'estimated_expenses' => $this->estimatedExpenses($purchaseOrder, agentLinesOnly: $this->isAgentViewingOwnOrder($purchaseOrder)),
                        'expenses_by_agent'  => $purchaseOrder->agent_id !== null,
                    ],
                ],

                PurchaseOrderTabsEnum::ITEMS->value => $this->tab == PurchaseOrderTabsEnum::ITEMS->value ? $items : Inertia::optional($items),

                'agent_ordering' => $draftOrgAgent ? [
                    'orgAgent'     => [
                        'id'       => $draftOrgAgent->id,
                        'slug'     => $draftOrgAgent->slug,
                        'currency' => $purchaseOrder->organisation->currency->code,
                    ],
                    'addRoute'     => [
                        'name'       => 'grp.org.procurement.org_agents.show.shopping.drafts.line',
                        'parameters' => [$purchaseOrder->organisation->slug, $draftOrgAgent->slug],
                    ],
                    'bucketLabels' => collect(GetAgentStockCoverBuckets::BUCKETS)->map(fn (array $meta) => ['label' => __($meta['label']), 'tone' => $meta['tone']])->all(),
                ] : null,

                PurchaseOrderTabsEnum::PRODUCTS->value => $showProductsTab && $this->tab == PurchaseOrderTabsEnum::PRODUCTS->value ? $products : Inertia::optional($products),

                'showcase' => GetPurchaseOrderData::run($purchaseOrder),

                'agreement' => GetPurchaseOrderAgreement::run($purchaseOrder, $purchaseOrder->organisation_id !== $this->organisation->id),
                'productDevelopments' => (new ProductDevelopmentAccess())->canSeeAny($request->user())
                    ? GetRelatedProductDevelopments::make()->forPurchaseOrder($purchaseOrder, $request->user())
                    : [],

                'sampleRequirement' => $purchaseOrder->parent_type === 'OrgSupplier'
                    ? $this->getSampleChoice($purchaseOrder, $this->canEdit && $purchaseOrder->organisation_id === $this->organisation->id)
                    : null,

                'packing_spec_gaps' => GetPurchaseOrderPackingSpecGaps::run($purchaseOrder, $this->organisation),

                'agreed_term_differences' => $purchaseOrder->organisation_id === $this->organisation->id ? CheckAgainstAgreedTerms::make()->forPage($purchaseOrder) : null,

                PurchaseOrderTabsEnum::NOTES->value => $this->tab == PurchaseOrderTabsEnum::NOTES->value ?
                    fn () => ProcurementNoteResource::collection(IndexProcurementNotes::run($purchaseOrder, PurchaseOrderTabsEnum::NOTES->value, forAgent: $purchaseOrder->organisation_id !== $this->organisation->id))
                    : Inertia::optional(fn () => ProcurementNoteResource::collection(IndexProcurementNotes::run($purchaseOrder, PurchaseOrderTabsEnum::NOTES->value, forAgent: $purchaseOrder->organisation_id !== $this->organisation->id))),

                'note_form' => GetAgreement::make()->noteForm($request->user(), $purchaseOrder->group, $purchaseOrder->organisation_id !== $this->organisation->id, $purchaseOrder->organisation_id),

                'note_store_route' => [
                    'name'       => 'grp.models.purchase-order.note.store',
                    'parameters' => [$purchaseOrder->id],
                ],

                PurchaseOrderTabsEnum::COMPLIANCE->value => $this->tab == PurchaseOrderTabsEnum::COMPLIANCE->value ?
                    fn () => PurchaseOrderComplianceDocumentsResource::collection(IndexPurchaseOrderComplianceDocuments::run($purchaseOrder, PurchaseOrderTabsEnum::COMPLIANCE->value))
                    : Inertia::optional(fn () => PurchaseOrderComplianceDocumentsResource::collection(IndexPurchaseOrderComplianceDocuments::run($purchaseOrder, PurchaseOrderTabsEnum::COMPLIANCE->value))),
                'compliance_summary' => $this->tab == PurchaseOrderTabsEnum::COMPLIANCE->value
                    ? fn () => $this->getComplianceSummary($purchaseOrder)
                    : Inertia::optional(fn () => $this->getComplianceSummary($purchaseOrder)),
                'compliance_checklist' => Inertia::optional(fn () => $this->getComplianceChecklist($purchaseOrder)),

                PurchaseOrderTabsEnum::ATTACHMENTS->value => $this->tab == PurchaseOrderTabsEnum::ATTACHMENTS->value ?
                    fn () => AttachmentsResource::collection(IndexAttachments::run($purchaseOrder, exceptScopes: $hiddenAttachmentScopes))
                    : Inertia::optional(fn () => AttachmentsResource::collection(IndexAttachments::run($purchaseOrder, exceptScopes: $hiddenAttachmentScopes))),

                'attachmentRoutes' => [
                    'attachRoute' => [
                        'name'       => 'grp.models.purchase-order.attachment.attach',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                    'detachRoute' => [
                        'method'     => 'delete',
                        'name'       => 'grp.models.purchase-order.attachment.detach',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                ],
                'price_requests' => fn () => $this->priceRequests($purchaseOrder, $request->user()),

                'removable_attachment_ids' => fn () => RemovePurchaseOrderAttachment::make()->removableMediaIds($purchaseOrder, $request->user()),

                'attachmentScopes' => PurchaseOrderAttachmentScopeEnum::options((bool) $hiddenAttachmentScopes),
                'supplier_proformas' => in_array($purchaseOrder->parent_type, ['OrgAgent', 'OrgSupplier']) ? $this->supplierProformas($purchaseOrder) : null,

                PurchaseOrderTabsEnum::DISPATCHED_EMAILS->value => $this->tab == PurchaseOrderTabsEnum::DISPATCHED_EMAILS->value ?
                    fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $purchaseOrder, prefix: PurchaseOrderTabsEnum::DISPATCHED_EMAILS->value))
                    : Inertia::optional(fn () => DispatchedEmailsInOrderResource::collection(IndexDispatchedEmailsInOrder::run(parent: $purchaseOrder, prefix: PurchaseOrderTabsEnum::DISPATCHED_EMAILS->value))),

                PurchaseOrderTabsEnum::HISTORY->value => $this->tab == PurchaseOrderTabsEnum::HISTORY->value ?
                    fn () => HistoryResource::collection(IndexHistory::run($purchaseOrder, PurchaseOrderTabsEnum::HISTORY->value, auditScope: $this->historyAuditScope($purchaseOrder), exceptAttachmentTypes: $hiddenAttachmentScopes))
                    : Inertia::optional(fn () => HistoryResource::collection(IndexHistory::run($purchaseOrder, PurchaseOrderTabsEnum::HISTORY->value, auditScope: $this->historyAuditScope($purchaseOrder), exceptAttachmentTypes: $hiddenAttachmentScopes))),
            ]
        )->table(
            $draftOrgAgent
                ? IndexAgentCoverBucketItems::make()->tableStructure(PurchaseOrderTabsEnum::ITEMS->value)
                : IndexPurchaseOrderTransactions::make()->tableStructure($purchaseOrder, prefix: PurchaseOrderTabsEnum::ITEMS->value)
        )
            ->table(
                $draftOrgAgent
                    ? IndexAgentCoverBucketItems::make()->tableStructure(PurchaseOrderTabsEnum::PRODUCTS->value)
                    : IndexPurchaseOrderOrgSupplierProducts::make()->tableStructure(prefix: PurchaseOrderTabsEnum::PRODUCTS->value)
            )
            ->table(IndexProcurementNotes::make()->tableStructure(prefix: PurchaseOrderTabsEnum::NOTES->value))
            ->table(IndexPurchaseOrderComplianceDocuments::make()->tableStructure(prefix: PurchaseOrderTabsEnum::COMPLIANCE->value))
            ->table(IndexAttachments::make()->tableStructure(prefix: PurchaseOrderTabsEnum::ATTACHMENTS->value))
            ->table(IndexDispatchedEmailsInOrder::make()->tableStructure(prefix: PurchaseOrderTabsEnum::DISPATCHED_EMAILS->value))
            ->table(IndexHistory::make()->tableStructure(prefix: PurchaseOrderTabsEnum::HISTORY->value, withRecordColumn: true));
    }

    /**
     * The buyer changes where the goods go until they are handed over to the carrier.
     */
    /**
     * Several new prices waiting on the order can be answered together by whoever edits the buying organisation's procurement.
     */
    private function priceRequests(PurchaseOrder $purchaseOrder, User $user): ?array
    {
        if ($this->isAgentViewingOwnOrder($purchaseOrder)
            || !in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true)
            || !$user->authTo("procurement.$purchaseOrder->organisation_id.edit")) {
            return null;
        }

        $count = GetPurchaseOrderPriceRequests::waitingQuery($purchaseOrder)->count();

        return $count < 2 ? null : [
            'count'       => $count,
            'indexRoute'  => [
                'name'       => 'grp.models.purchase-order.transaction.price_requests.index',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
            'answerRoute' => [
                'name'       => 'grp.models.purchase-order.transaction.price_requests.answer',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                'method'     => 'patch',
            ],
        ];
    }

    private function canChangeDeliveryAddress(PurchaseOrder $purchaseOrder, ActionRequest $request): bool
    {
        return UpdatePurchaseOrder::isDeliveryAddressChangeable($purchaseOrder)
            && $request->user()->authTo("procurement.$purchaseOrder->organisation_id.edit");
    }

    /**
     * @return array{note_list: list<array<string, mixed>>}
     */
    private function getOrderNotes(PurchaseOrder $purchaseOrder, ActionRequest $request): array
    {
        if ($this->isAgentViewingOwnOrder($purchaseOrder)) {
            return GetPurchaseOrderNotes::run($purchaseOrder, GetPurchaseOrderNotes::VIEWER_AGENT, $this->agentCanEdit);
        }

        return GetPurchaseOrderNotes::run($purchaseOrder, GetPurchaseOrderNotes::VIEWER_ORGANISATION, $request->user()->authTo("procurement.$purchaseOrder->organisation_id.edit"));
    }

    private function isAgentViewingOwnOrder(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->isAgentOrder()
            && $purchaseOrder->organisation_id !== $this->organisation->id
            && $this->getOrganisationAgent($this->organisation)?->id === $purchaseOrder->agent_id;
    }

    /**
     * A draft through an agent is built on the agent's Ordering page, so its items are shown as they are there.
     */
    private function draftOrgAgent(PurchaseOrder $purchaseOrder): ?OrgAgent
    {
        if ($purchaseOrder->state !== PurchaseOrderStateEnum::IN_PROCESS || $purchaseOrder->parent_type !== 'OrgSupplier' || !$purchaseOrder->agent_id || $purchaseOrder->isReplacementOrder()) {
            return null;
        }

        return OrgAgent::where('organisation_id', $purchaseOrder->organisation_id)->where('agent_id', $purchaseOrder->agent_id)->first();
    }

    public function jsonResponse(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return new PurchaseOrderResource($purchaseOrder);
    }

    /**
     * @return array<string, mixed>
     */
    private function downloadExcelAction(PurchaseOrder $purchaseOrder): array
    {
        return [
            'type'    => 'button',
            'style'   => 'tertiary',
            'label'   => 'Excel',
            'tooltip' => __('Download the products of this purchase order'),
            'target'  => '_blank',
            'icon'    => 'fal fa-download',
            'key'     => 'excel',
            'route'   => [
                'name'       => 'grp.org.procurement.purchase_orders.transactions.export',
                'parameters' => [$this->organisation->slug, $purchaseOrder->slug],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function acceptsSpreadsheet(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->state == PurchaseOrderStateEnum::IN_PROCESS
            && ($purchaseOrder->parent instanceof OrgSupplier || $purchaseOrder->parent instanceof OrgPartner);
    }

    private function uploadExcel(PurchaseOrder $purchaseOrder): array
    {
        return [
            'title'               => [
                'label'       => __('Upload products'),
                'information' => $purchaseOrder->parent_type === 'OrgPartner'
                    ? __('Columns: code (our SKO code) and quantity (in SKOs). SKOs already on the order get the new quantity.')
                    : __('Columns: code (the supplier product code) and quantity. Products already on the order get the new quantity.'),
            ],
            'progressDescription' => __('Adding products'),
            'preview_template'    => [
                'header' => ['code', 'quantity'],
                'rows'   => [
                    ['code' => 'Product-001', 'quantity' => '10'],
                ],
            ],
            'upload_spreadsheet'  => [
                'event'           => 'action-progress',
                'channel'         => 'grp.personal.'.request()->user()->id,
                'required_fields' => ['code', 'quantity'],
                'template'        => [
                    'label' => __('Download this order (.xlsx)'),
                ],
                'route'           => [
                    'upload'   => [
                        'name'       => 'grp.models.purchase-order.transaction.upload',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                    'history'  => [
                        'name'       => 'grp.json.purchase_order.transaction.recent_uploads',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                    'download' => [
                        'name'       => 'grp.org.procurement.purchase_orders.transactions.export',
                        'parameters' => [$this->organisation->slug, $purchaseOrder->slug],
                    ],
                ],
            ],
        ];
    }

    private function emailToSupplierAction(PurchaseOrder $purchaseOrder): ?array
    {
        $supplier = $purchaseOrder->parent instanceof OrgSupplier && !$purchaseOrder->isAgentOrder() ? $purchaseOrder->parent->supplier : null;

        if (!$supplier || !Arr::get($supplier->settings, 'po_by_email')) {
            return null;
        }

        $email   = Arr::get($supplier->settings, 'po_email') ?: $supplier->email;
        $subject = __('Purchase order :reference from :organisation', ['reference' => $purchaseOrder->reference, 'organisation' => $purchaseOrder->organisation->name]);
        $body    = __("Hello,\n\nPlease find attached our purchase order :reference.\n\nKind regards,\n:organisation", ['reference' => $purchaseOrder->reference, 'organisation' => $purchaseOrder->organisation->name]);

        return [
            [
                'type'    => 'button',
                'style'   => 'secondary',
                'label'   => __('Email to supplier'),
                'tooltip' => $email ? __('Opens your email with :email and downloads the PDF to attach', ['email' => $email]) : __('This supplier has no email address'),
                'icon'    => 'fal fa-envelope',
                'key'     => 'email_to_supplier',
                'mailto'  => $email ? 'mailto:'.$email.'?subject='.rawurlencode($subject).'&body='.rawurlencode($body) : null,
                'pdfUrl'  => route('grp.org.procurement.purchase_orders.pdf', [$this->organisation->slug, $purchaseOrder->slug, PdfPurchaseOrder::make()->filename($purchaseOrder)]),
            ]
        ];
    }

    public function getActions(PurchaseOrder $purchaseOrder, bool $showProductsTab): array
    {
        $actions = match ($purchaseOrder->state) {
            PurchaseOrderStateEnum::IN_PROCESS => [
                $showProductsTab || $purchaseOrder->parent instanceof OrgPartner ? [
                    'label'   => __('Add Product'),
                    'tooltip' => __('Add Product'),
                    'type'    => 'button',
                    'style'   => 'secondary',
                    'icon'    => 'fal fa-plus',
                    'key'     => 'add_product',
                    'route'   => [
                        'method'     => 'post',
                        'name'       => 'grp.models.purchase-order.transaction.store',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ] : [],
                $this->acceptsSpreadsheet($purchaseOrder) ? $this->downloadExcelAction($purchaseOrder) : [],
                $this->acceptsSpreadsheet($purchaseOrder) ? [
                    'label'   => __('Upload products'),
                    'tooltip' => __('Add products, or change their quantities, from a spreadsheet'),
                    'type'    => 'button',
                    'style'   => 'secondary',
                    'icon'    => 'fal fa-upload',
                    'key'     => 'upload_products',
                ] : [],
                [
                    'label'   => __('Submit'),
                    'tooltip' => __('Submit Purchase Order'),
                    'type'    => 'button',
                    'style'   => 'save',
                    'icon'    => 'fal fa-paper-plane',
                    'key'     => 'submit_purchase_order',
                    'disabled_reason' => $purchaseOrder->purchaseOrderTransactions()
                        ->where('state', PurchaseOrderTransactionStateEnum::IN_PROCESS)
                        ->exists() ? null : __('Add at least one product before submitting'),
                    'send_channels' => SendPartnerPurchaseOrderToSeller::appliesTo($purchaseOrder) ? [] : SendPurchaseOrderToSupplier::channels($purchaseOrder),
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.submit',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
                [
                    'label'   => __('Delete'),
                    'tooltip' => __('Delete Purchase Order'),
                    'type'    => 'button',
                    'style'   => 'delete',
                    'icon'    => 'fal fa-trash-alt',
                    'key'     => 'delete_purchase_order',
                    'route'   => [
                        'method'     => 'delete',
                        'name'       => 'grp.models.purchase-order.delete',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
            ],
            PurchaseOrderStateEnum::SUBMITTED => [
                [
                    'label'   => __('Delivery date'),
                    'tooltip' => __('Change estimated delivery date'),
                    'type'    => 'button',
                    'style'   => 'secondary',
                    'icon'    => 'fal fa-calendar-alt',
                    'key'     => 'edit_estimated_delivery_date',
                    'estimated_receiving_date' => $purchaseOrder->estimatedReceivingDate(),
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.update',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                ],
                [
                    'label'   => __('Undo Submit'),
                    'tooltip' => __('Revert Purchase Order to In Process'),
                    'type'    => 'button',
                    'style'   => 'delete',
                    'icon'    => 'fal fa-paper-plane',
                    'key'     => 'undo_submit_purchase_order',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.undo-submit',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
                [
                    'label'   => __('Cancel'),
                    'tooltip' => __('Cancel Purchase Order'),
                    'type'    => 'button',
                    'style'   => 'delete',
                    'icon'    => 'fal fa-ban',
                    'key'     => 'cancel_purchase_order',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.cancel',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
            ],
            PurchaseOrderStateEnum::CONFIRMED, PurchaseOrderStateEnum::IN_PRODUCTION, PurchaseOrderStateEnum::IN_WAREHOUSE,
            PurchaseOrderStateEnum::READY, PurchaseOrderStateEnum::HANDED_OVER, PurchaseOrderStateEnum::ARRIVED => [
                [
                    'label'   => __('Delivery date'),
                    'tooltip' => __('Change estimated delivery date'),
                    'type'    => 'button',
                    'style'   => 'secondary',
                    'icon'    => 'fal fa-calendar-alt',
                    'key'     => 'edit_estimated_delivery_date',
                    'estimated_receiving_date' => $purchaseOrder->estimatedReceivingDate(),
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.update',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                ],
                !StoreStockDeliveryFromPurchaseOrder::transactionsAwaitingDelivery($purchaseOrder)->exists() ? [] : [
                    'label'   => $this->hasActiveStockDelivery($purchaseOrder) ? __('Deliver remaining items') : __('New Delivery'),
                    'tooltip' => $this->hasActiveStockDelivery($purchaseOrder) ? __('Create a stock delivery with the items still to come') : __('Create Stock Delivery from this Purchase Order'),
                    'type'    => 'button',
                    'style'   => 'create',
                    'icon'    => 'fal fa-plus',
                    'key'     => 'new_stock_delivery',
                    'disabled_reason' => StoreStockDeliveryFromPurchaseOrder::partnerDeliveryBlockedReason($purchaseOrder) ?? StoreStockDeliveryFromPurchaseOrder::sampleBlockedReason($purchaseOrder),
                    'agent_note'      => $purchaseOrder->isAgentOrder() ? __('Containers are now made by the agent. Making one here is allowed for a short while only and will soon be removed: if this is not for an agent container you already agreed, leave it to the agent.') : null,
                    'route'   => [
                        'method'     => 'post',
                        'name'       => 'grp.models.purchase-order.stock-delivery.store',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                    ],
                ],
                $this->hasActiveStockDelivery($purchaseOrder) ? [] : [
                    'label'   => __('Undo Confirm'),
                    'tooltip' => __('Revert Purchase Order to Submitted'),
                    'type'    => 'button',
                    'style'   => 'delete',
                    'icon'    => 'fal fa-check-double',
                    'key'     => 'undo_confirm_purchase_order',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.undo-confirm',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
                $this->hasActiveStockDelivery($purchaseOrder) ? [] : [
                    'label'   => __('Cancel'),
                    'tooltip' => __('Cancel Purchase Order'),
                    'type'    => 'button',
                    'style'   => 'delete',
                    'icon'    => 'fal fa-ban',
                    'key'     => 'cancel_purchase_order',
                    'route'   => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.purchase-order.cancel',
                        'parameters' => [
                            'purchaseOrder' => $purchaseOrder->id,
                        ],
                    ],
                ],
            ],
            PurchaseOrderStateEnum::CANCELLED => [$this->undoCancelAction($purchaseOrder)],
            default => []
        };

        if (MovePurchaseOrderTransactionToSupplier::canPullInto($purchaseOrder)) {
            $actions[] = [
                'label'   => __('Add from another PO'),
                'tooltip' => __('Move all or part of items of another open order of the agent to this order'),
                'type'    => 'button',
                'style'   => 'secondary',
                'icon'    => 'fal fa-exchange',
                'key'     => 'pull_from_other_order',
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'grp.models.purchase-order.transaction.pull',
                    'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                ],
            ];
        }

        if (ChangePurchaseOrderSupplier::canChange($purchaseOrder)) {
            $actions[] = [
                'label'   => __('Change supplier'),
                'tooltip' => ChangePurchaseOrderSupplier::isSettledCorrection($purchaseOrder)
                    ? __('This order was raised under the wrong supplier of the agent: correct its supplier, quantities and costs stay as they are')
                    : __('The goods of this order are made by another supplier of the agent: move the whole order to that supplier'),
                'type'    => 'button',
                'style'   => 'secondary',
                'icon'    => 'fal fa-people-arrows',
                'key'     => 'change_supplier',
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'grp.models.purchase-order.change_supplier',
                    'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                ],
            ];
        }

        if ($this->datedByItsStockDeliveries($purchaseOrder)) {
            $actions = array_values(array_filter($actions, fn (array $action) => Arr::get($action, 'key') !== 'edit_estimated_delivery_date'));
        }

        return $actions;
    }

    private function arrangePageHeadActions(array $actions): array
    {
        $actions   = array_values(array_filter($actions));
        $isCancel  = fn (array $action) => Arr::get($action, 'key') === 'cancel_purchase_order';
        $isEdit    = fn (array $action) => Arr::get($action, 'style') === 'edit';
        $hasSubmit = collect($actions)->contains(fn (array $action) => Arr::get($action, 'key') === 'submit_purchase_order' && !Arr::get($action, 'disabled_reason'));

        return [
            ...array_filter($actions, $isCancel),
            ...array_filter($actions, fn (array $action) => !$isCancel($action) && ($hasSubmit || !$isEdit($action))),
            ...($hasSubmit ? [] : array_filter($actions, $isEdit)),
        ];
    }

    private function undoCancelAction(PurchaseOrder $purchaseOrder): array
    {
        $cancellation = UpdatePurchaseOrderStateFromCancelled::cancellation($purchaseOrder);
        $blocked      = UpdatePurchaseOrderStateFromCancelled::blockedReason($purchaseOrder, $cancellation);

        return [
            'label'           => __('Undo cancel'),
            'tooltip'         => __('Bring this purchase order back to the state it had before it was cancelled'),
            'type'            => 'button',
            'style'           => 'secondary',
            'icon'            => 'fal fa-undo',
            'key'             => 'undo_cancel_purchase_order',
            'disabled_reason' => $blocked,
            'restores_state'  => PurchaseOrderStateEnum::labels()[$cancellation['state']] ?? $cancellation['state'],
            'duplicates'      => $blocked ? [] : UpdatePurchaseOrderStateFromCancelled::duplicateOrders($purchaseOrder, $cancellation),
            'route'           => [
                'method'     => 'patch',
                'name'       => 'grp.models.purchase-order.undo-cancel',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
        ];
    }

    public function getAgentActions(PurchaseOrder $purchaseOrder): array
    {
        return array_values(array_filter(
            $this->getActions($purchaseOrder, false),
            fn (array $action) => in_array(Arr::get($action, 'key'), self::AGENT_ACTION_KEYS, true)
        ));
    }

    /**
     * Once an agent order's items are in stock deliveries, those deliveries carry the delivery dates.
     */
    private function datedByItsStockDeliveries(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->isAgentOrder() && $this->hasActiveStockDelivery($purchaseOrder);
    }

    private function canChangeCompliance(PurchaseOrder $purchaseOrder): bool
    {
        return ($this->canEdit && $purchaseOrder->organisation_id === $this->organisation->id) || $this->agentCanEdit;
    }

    public function getComplianceChecklist(PurchaseOrder $purchaseOrder): array
    {
        $canChange = $this->canChangeCompliance($purchaseOrder);

        return [
            'products'     => GetPurchaseOrderCompliance::make()->checklist($purchaseOrder),
            'upload_route' => $canChange ? [
                'name'       => 'grp.models.purchase-order.compliance.attach',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
            'check_route'  => $canChange ? [
                'name'       => 'grp.models.purchase-order.compliance.check',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
        ];
    }

    public function getComplianceSummary(PurchaseOrder $purchaseOrder): array
    {
        $compliance = GetPurchaseOrderCompliance::run($purchaseOrder);
        $canUpload  = $this->canChangeCompliance($purchaseOrder);

        return [
            'eta'          => $compliance['eta'],
            'deadline'     => $compliance['deadline'],
            'buffer_days'  => GetPurchaseOrderCompliance::bufferDays($purchaseOrder),
            'missing'      => $compliance['missing'],
            'overdue'      => $compliance['overdue'],
            'upload_route' => $canUpload ? [
                'name'       => 'grp.models.purchase-order.compliance.attach',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
        ];
    }

    /**
     * The stage tracker replaces the state timeline once a supplier or agent order is sent.
     */
    public function getStages(PurchaseOrder $purchaseOrder): ?array
    {
        if ($purchaseOrder->parent_type === 'OrgPartner' || in_array($purchaseOrder->state, [PurchaseOrderStateEnum::IN_PROCESS, PurchaseOrderStateEnum::CANCELLED, PurchaseOrderStateEnum::NOT_RECEIVED])) {
            return null;
        }

        $buyerCanEdit   = $this->canEdit && $purchaseOrder->organisation_id === $this->organisation->id;
        $markableFields = match (true) {
            $this->agentCanEdit => PurchaseOrderStageEnum::AGENT_MARKABLE_FIELDS,
            $buyerCanEdit       => array_keys(PurchaseOrderStageEnum::MARKABLE_FIELDS),
            default             => [],
        };
        $skippableKeys = match (true) {
            $this->agentCanEdit => PurchaseOrderStageEnum::AGENT_SKIPPABLE,
            $buyerCanEdit       => array_keys(PurchaseOrderStageEnum::SKIPS),
            default             => [],
        };

        return [
            'stages'       => GetPurchaseOrderStages::make()->forUi($purchaseOrder, $markableFields, $skippableKeys, $purchaseOrder->organisation_id === $this->organisation->id),
            'skip_route'   => $skippableKeys ? [
                'name'       => 'grp.models.purchase-order.skip_stage',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
            'route'        => [
                'name'       => 'grp.models.purchase-order.stage',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
            'upload_route' => $buyerCanEdit || $this->agentCanEdit ? [
                'name'       => 'grp.models.purchase-order.attachment.attach',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
            'deposit'      => $this->getDepositChoice($purchaseOrder, $buyerCanEdit),
            'deposit_request_reject_route' => ($buyerCanEdit || $this->agentCanEdit) && Arr::get($purchaseOrder->data ?? [], 'supplier_deposit_request') && !$purchaseOrder->isDepositPaid() ? [
                'name'       => 'grp.models.purchase-order.deposit_request.reject',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
            'sample'       => $this->getSampleChoice($purchaseOrder, $buyerCanEdit),
            'cho'          => $this->getCleanHandover($purchaseOrder),
            'shipping'     => $purchaseOrder->organisation_id === $this->organisation->id ? $this->getChoShipping($purchaseOrder, $buyerCanEdit) : null,
            'close_old'    => $this->getCloseOld($purchaseOrder),
            'view'         => 'full',
        ];
    }

    /**
     * The shipping the buyer books for an order (buyerBooksShipping), shown and entered at Clean Hand Over: the
     * shipping company, tracking, quote and note of each of its stock deliveries. Before the order has a delivery they
     * are kept on the order and copied onto its delivery when it is made; the quote amount is a freight cost, so it is
     * only entered on the delivery, and its document is uploaded on the stage.
     */
    private function getChoShipping(PurchaseOrder $purchaseOrder, bool $buyerCanEdit): ?array
    {
        if (!$purchaseOrder->buyerBooksShipping()) {
            return null;
        }

        $deliveries = $purchaseOrder->stockDeliveries()
            ->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::CANCELLED)
            ->orderBy('stock_deliveries.id')
            ->get()->map(fn (StockDelivery $stockDelivery) => [
                'key'             => 'stock-delivery-'.$stockDelivery->id,
                'reference'       => $stockDelivery->reference,
                'shipping_agent'  => Arr::get($stockDelivery->data, 'shipping_agent'),
                'tracking_number' => Arr::get($stockDelivery->data, 'tracking_number'),
                'shipping_quote'  => Arr::get($stockDelivery->data, 'shipping_quote'),
                'shipping_note'   => Arr::get($stockDelivery->data, 'shipping_note'),
                'tracking_field'  => 'tracking_number',
                'has_quote'       => true,
                'update_route'    => $buyerCanEdit ? [
                    'name'       => 'grp.models.stock-delivery.update',
                    'parameters' => ['stockDelivery' => $stockDelivery->id],
                ] : null,
            ]);

        if ($deliveries->isEmpty()) {
            $deliveries->push([
                'key'             => 'purchase-order-'.$purchaseOrder->id,
                'reference'       => null,
                'shipping_agent'  => Arr::get($purchaseOrder->data, 'shipping_agent'),
                'tracking_number' => Arr::get($purchaseOrder->data, 'parcel_reference'),
                'shipping_quote'  => null,
                'shipping_note'   => Arr::get($purchaseOrder->data, 'shipping_note'),
                'tracking_field'  => 'parcel_reference',
                'has_quote'       => false,
                'update_route'    => $buyerCanEdit ? [
                    'name'       => 'grp.models.purchase-order.update',
                    'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                ] : null,
            ]);
        }

        return [
            'currency_code' => $purchaseOrder->organisation->currency->code,
            'deliveries'    => $deliveries->all(),
        ];
    }

    /**
     * "Close Old PO" for an old agent order whose goods were delivered before it was in aiku: what was recorded, shown
     * to everyone, and the form and undo for the agent.
     */
    private function getCloseOld(PurchaseOrder $purchaseOrder): ?array
    {
        $close = $purchaseOrder->closedAsOld();

        if ($close) {
            $stockDelivery = $close['stock_delivery_id'] ? StockDelivery::find($close['stock_delivery_id']) : null;
            $user          = $close['user_id'] ? User::find($close['user_id']) : null;

            return [
                'close'      => [
                    'reason'         => $close['reason'],
                    'at'             => $close['at'],
                    'by'             => $user ? ($user->contact_name ?: $user->username) : null,
                    'stock_delivery' => $stockDelivery?->reference,
                ],
                'undo_route' => $this->agentCanEdit && $purchaseOrder->state === PurchaseOrderStateEnum::SETTLED ? [
                    'name'       => 'grp.models.purchase-order.undo_close_old',
                    'parameters' => ['purchaseOrder' => $purchaseOrder->id],
                ] : null,
            ];
        }

        if (!$this->agentCanEdit || CloseOldPurchaseOrder::blockedReason($purchaseOrder)) {
            return null;
        }

        return [
            'close'            => null,
            'route'            => [
                'name'       => 'grp.models.purchase-order.close_old',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
            'stock_deliveries' => CloseOldPurchaseOrder::linkableStockDeliveries($purchaseOrder)->get()
                ->map(fn (StockDelivery $stockDelivery) => [
                    'id'            => $stockDelivery->id,
                    'reference'     => $stockDelivery->reference,
                    'state'         => StockDeliveryStateEnum::labels()[$stockDelivery->state->value] ?? $stockDelivery->state->value,
                    'dispatched_at' => $stockDelivery->dispatched_at?->toDateString(),
                    'matching'      => (int) $stockDelivery->number_matching_items,
                ])->values()->all(),
        ];
    }

    /**
     * Whether an agent order made clean hand over, and the points the agent fee on its goods drops when it did not.
     *
     * @return array{passed: bool, misses: list<string>, penalty_percentage: float}|null
     */
    private function getCleanHandover(PurchaseOrder $purchaseOrder): ?array
    {
        if (!$purchaseOrder->isAgentOrder()) {
            return null;
        }

        $misses = GetAgentCleanHandoverScore::make()->cleanHandoverMisses($purchaseOrder);
        if ($misses === null) {
            return null;
        }

        return [
            'passed'             => $misses === [],
            'misses'             => $misses,
            'penalty_percentage' => SyncAgentInvoiceChargesFromLedger::choPenaltyPercentage($purchaseOrder->agent_id, $purchaseOrder->organisation_id),
        ];
    }

    /**
     * Whether the goods may ship before the sample is approved: the buyer sets it, and records why when they ship
     * without an approved sample. Agents see it but cannot change it.
     */
    private function getSampleChoice(PurchaseOrder $purchaseOrder, bool $buyerCanEdit): ?array
    {
        if (!$buyerCanEdit && !$purchaseOrder->sample_required) {
            return null;
        }

        return [
            'required'        => $purchaseOrder->sample_required,
            'approved'        => $purchaseOrder->sample_approved_at !== null,
            'override_reason' => $purchaseOrder->sample_override_reason,
            'skipped'         => $purchaseOrder->stageSkip('sample') !== null,
            'route'           => $buyerCanEdit ? [
                'name'       => 'grp.models.purchase-order.update',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ] : null,
        ];
    }

    /**
     * Some suppliers start production without a deposit: the buyer or the agent can say so on an agent order
     * while nothing is paid and no deposit amount is set, and take it back the same way. While the order is submitted
     * it is how the terms are agreed without a deposit, on any supplier order, even one already set to no deposit.
     */
    private function getDepositChoice(PurchaseOrder $purchaseOrder, bool $buyerCanEdit): ?array
    {
        $agrees = $purchaseOrder->state === PurchaseOrderStateEnum::SUBMITTED;

        if ((!$purchaseOrder->isAgentOrder() && !$agrees) || !($buyerCanEdit || $this->agentCanEdit)
            || $purchaseOrder->deposit_paid_at !== null
            || (float) $purchaseOrder->deposit_amount > 0
            || $purchaseOrder->depositPayments()->exists()) {
            return null;
        }

        return [
            'not_needed' => $purchaseOrder->deposit_amount !== null,
            'agrees'     => $agrees,
            'route'      => [
                'name'       => 'grp.models.purchase-order.update',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
        ];
    }

    public function getTimeline(PurchaseOrder $purchaseOrder): array
    {
        $state  = $purchaseOrder->state;
        $labels = PurchaseOrderStateEnum::labels();

        $timeline = [
            PurchaseOrderStateEnum::IN_PROCESS->value => [
                'label'     => $labels[PurchaseOrderStateEnum::IN_PROCESS->value],
                'tooltip'   => $labels[PurchaseOrderStateEnum::IN_PROCESS->value],
                'key'       => PurchaseOrderStateEnum::IN_PROCESS->value,
                'timestamp' => $purchaseOrder->startedAt(),
            ],
            PurchaseOrderStateEnum::SUBMITTED->value => [
                'label'     => $labels[PurchaseOrderStateEnum::SUBMITTED->value],
                'tooltip'   => $labels[PurchaseOrderStateEnum::SUBMITTED->value],
                'key'       => PurchaseOrderStateEnum::SUBMITTED->value,
                'timestamp' => $purchaseOrder->submitted_at,
            ],
            PurchaseOrderStateEnum::CONFIRMED->value => [
                'label'     => $labels[PurchaseOrderStateEnum::CONFIRMED->value],
                'tooltip'   => $labels[PurchaseOrderStateEnum::CONFIRMED->value],
                'key'       => PurchaseOrderStateEnum::CONFIRMED->value,
                'timestamp' => $purchaseOrder->confirmed_at,
            ],
        ];

        foreach ([PurchaseOrderStateEnum::SETTLED, PurchaseOrderStateEnum::CANCELLED, PurchaseOrderStateEnum::NOT_RECEIVED] as $terminalState) {
            if ($state === $terminalState) {
                if ($purchaseOrder->confirmed_at === null) {
                    unset($timeline[PurchaseOrderStateEnum::CONFIRMED->value]);
                }

                $timeline[$terminalState->value] = [
                    'label'     => $labels[$terminalState->value],
                    'tooltip'   => $labels[$terminalState->value],
                    'key'       => $terminalState->value,
                    'timestamp' => $purchaseOrder->{$terminalState->snake() . '_at'} ?: null,
                ];

                return $timeline;
            }
        }

        $deliveryProgression = [
            PurchaseOrderDeliveryStateEnum::IN_PROCESS->value,
            PurchaseOrderDeliveryStateEnum::CONFIRMED->value,
            PurchaseOrderDeliveryStateEnum::READY_TO_SHIP->value,
            PurchaseOrderDeliveryStateEnum::DISPATCHED->value,
            PurchaseOrderDeliveryStateEnum::RECEIVED->value,
            PurchaseOrderDeliveryStateEnum::CHECKED->value,
            PurchaseOrderDeliveryStateEnum::PLACED->value,
        ];

        $deliveryRank   = array_search($purchaseOrder->delivery_state->value, $deliveryProgression, true);
        $dispatchedRank = array_search(PurchaseOrderDeliveryStateEnum::DISPATCHED->value, $deliveryProgression, true);
        $receivedRank   = array_search(PurchaseOrderDeliveryStateEnum::RECEIVED->value, $deliveryProgression, true);

        $hasDispatched = $deliveryRank !== false && $deliveryRank >= $dispatchedRank;
        $hasReceived   = $deliveryRank !== false && $deliveryRank >= $receivedRank;

        if (!$hasDispatched) {
            // TODO: Default should come from the Supplier/Agent "Production waiting time (days)"
            // (no such field yet). While the purchase order is not confirmed, only a sub label should
            // show (e.g. "Estimated X days after confirmation"); once confirmed, the default timestamp
            // is calculated as confirmed_at + production waiting days.
            $estimatedProductionDate = Arr::get($purchaseOrder->data, 'estimated_production_date');

            $timeline['estimated_dispatch'] = [
                'label'     => __('Estimated dispatch'),
                'tooltip'   => $purchaseOrder->isAgentOrder()
                    ? __('Estimated date the supplier dispatches the goods to the agent')
                    : __('Estimated date the supplier dispatches the goods'),
                'key'       => 'estimated_dispatch',
                'icon'      => 'fal fa-truck',
                'sub_label' => $estimatedProductionDate ? null : __('No estimated production date'),
                'timestamp' => $estimatedProductionDate,
            ];
        }

        if (!$hasReceived && !$this->datedByItsStockDeliveries($purchaseOrder)) {
            // TODO: Default should come from the Supplier/Agent "Delivery time (days)" (no such field yet).
            // While the purchase order is not confirmed, only a sub label should show
            // (e.g. "Estimated 30 days after confirmation"); once confirmed, the default timestamp is
            // calculated as estimated dispatch + delivery days, and once dispatched it becomes the
            // stock delivery estimated received date.
            $estimatedReceivingDate = $purchaseOrder->estimatedReceivingDate();

            $timeline['estimated_delivery'] = [
                'label'     => __('Estimated delivery'),
                'tooltip'   => __('Estimated date the goods arrive at the delivery address'),
                'key'       => 'estimated_delivery',
                'sub_label' => $estimatedReceivingDate ? null : __('No estimated delivery date'),
                'timestamp' => $estimatedReceivingDate,
            ];
        }

        return $timeline;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * An agent order whose agent pays the factories from its ledger for that client is paid through the agent's money requests, not by paying the factory from here:
     * the goods value, what the agent asked for and what its ledger shows paid to the factory.
     *
     * @return array{currency_code: string, goods: float, requested: float, paid_to_suppliers: float, to_pay: float, route: array{name: string, parameters: array<string, mixed>, label: string}|null}|null
     */
    private function getAgentMoney(PurchaseOrder $purchaseOrder): ?array
    {
        if (!$purchaseOrder->isAgentOrder()) {
            return null;
        }

        if ($purchaseOrder->parent?->supplier?->paymentRoute()?->paidByBuyingCompany()
            && !$purchaseOrder->agentSupplierPayments()->exists()
            && !DB::table('deposit_request_items')->where('purchase_order_id', $purchaseOrder->id)->exists()) {
            return null;
        }

        $paysFactoriesFromLedger = DB::table('agent_payments')
            ->where('agent_id', $purchaseOrder->agent_id)
            ->where('organisation_id', $purchaseOrder->organisation_id)
            ->whereIn('type', AgentPaymentTypeEnum::supplierPaymentValues())
            ->whereNull('deleted_at')
            ->exists()
            || DB::table('deposit_request_items')->where('purchase_order_id', $purchaseOrder->id)->exists();

        if (!$paysFactoriesFromLedger) {
            return null;
        }

        $requestLines = DB::table('deposit_request_items')
            ->join('deposit_requests', 'deposit_requests.id', 'deposit_request_items.deposit_request_id')
            ->where('deposit_request_items.purchase_order_id', $purchaseOrder->id)
            ->whereNotIn('deposit_requests.state', [DepositRequestStateEnum::CANCELLED->value, DepositRequestStateEnum::REJECTED->value])
            ->orderBy('deposit_requests.requested_at')
            ->orderBy('deposit_request_items.id')
            ->get(['deposit_request_items.id', 'deposit_request_items.kind', 'deposit_request_items.amount', 'deposit_request_items.paid_at', 'deposit_requests.id as request_id', 'deposit_requests.reference', 'deposit_requests.state', 'deposit_requests.requested_at']);
        $supplierPayments = DB::table('agent_payments')
            ->leftJoin('media', 'media.id', 'agent_payments.media_id')
            ->where('agent_payments.purchase_order_id', $purchaseOrder->id)
            ->whereIn('agent_payments.type', AgentPaymentTypeEnum::supplierPaymentValues())
            ->whereNull('agent_payments.deleted_at')
            ->orderBy('agent_payments.date')
            ->orderBy('agent_payments.id')
            ->get(['agent_payments.id', 'agent_payments.type', 'agent_payments.date', 'agent_payments.amount', 'agent_payments.reference', 'media.ulid as receipt']);
        $removablePaymentIds = $this->agentCanEdit && $purchaseOrder->state->isOpen()
            ? AgentPayment::whereKey($supplierPayments->pluck('id'))->get()->filter(fn (AgentPayment $payment) => DeleteAgentPayment::canDelete($payment, request()->user()))->pluck('id')->all()
            : [];

        $goods     = round((float) $purchaseOrder->cost_items, 2);
        $requested = round((float) $requestLines->sum('amount'), 2);
        $received  = round((float) $requestLines->whereNotNull('paid_at')->sum('amount'), 2);
        $paid      = round((float) $supplierPayments->sum('amount'), 2);
        $held      = max(0, round($received - $paid, 2));
        $toPay     = max(0, round($goods - $paid, 2));
        $typeLabels  = AgentPaymentTypeEnum::labels();
        $stateLabels = DepositRequestStateEnum::labels();

        return [
            'currency_code'     => $purchaseOrder->currency->code,
            'goods'             => $goods,
            'requested'         => $requested,
            'received'          => $received,
            'paid_to_suppliers' => $paid,
            'held'              => $held,
            'to_pay'            => $toPay,
            'client_money_without_deposit' => $received > 0 && $supplierPayments->isEmpty() ? [
                'amount'      => $received,
                'received_at' => $requestLines->whereNotNull('paid_at')->min('paid_at'),
                'viewed_by_agent' => $this->isAgentViewingOwnOrder($purchaseOrder),
            ] : null,
            'requests'          => $requestLines->map(fn (object $line) => [
                'id'           => $line->id,
                'number'       => '#'.$line->request_id,
                'reference'    => $line->reference ?: '#'.$line->request_id,
                'kind'         => $line->kind,
                'amount'       => round((float) $line->amount, 2),
                'state'        => $line->state,
                'state_label'  => $stateLabels[$line->state] ?? $line->state,
                'requested_at' => $line->requested_at,
                'paid_at'      => $line->paid_at,
            ])->values()->all(),
            'supplier_payments' => $supplierPayments->map(fn (object $payment) => [
                'id'        => $payment->id,
                'date'      => $payment->date,
                'type'      => $typeLabels[$payment->type] ?? $payment->type,
                'amount'    => round((float) $payment->amount, 2),
                'reference' => $payment->reference,
                'receipt'   => $payment->receipt,
                'remove_route' => in_array($payment->id, $removablePaymentIds) ? [
                    'name'       => 'grp.models.agent_payment.delete',
                    'parameters' => ['agentPayment' => $payment->id],
                ] : null,
            ])->values()->all(),
            'route'             => $this->agentMoneyRoute($purchaseOrder),
            'requests_route'    => $this->agentMoneyRequestsRoute($purchaseOrder),
            'pay_form'          => $this->agentPaySupplierForm($purchaseOrder, $paid, $held, $toPay),
        ];
    }

    /**
     * @return array{name: string, parameters: array<string, mixed>}|null
     */
    private function agentMoneyRequestsRoute(PurchaseOrder $purchaseOrder): ?array
    {
        if (!$this->isAgentViewingOwnOrder($purchaseOrder) || !request()->user()?->authTo("accounting.{$this->organisation->id}.view")) {
            return null;
        }

        return [
            'name'       => 'grp.org.agent.accounting.deposit_requests.index',
            'parameters' => ['organisation' => $this->organisation->slug, 'filter' => ['global' => $purchaseOrder->reference]],
        ];
    }

    /**
     * The agent records what it paid the supplier for this order as a line of its ledger, with the receipt. It is
     * offered what it holds for the order, or what is still owed when it pays ahead of the client's money.
     */
    private function agentPaySupplierForm(PurchaseOrder $purchaseOrder, float $paid, float $held, float $toPay): ?array
    {
        if (!$this->agentCanEdit || $toPay <= 0) {
            return null;
        }

        $typeLabels = AgentPaymentTypeEnum::labels();
        $supplier   = $purchaseOrder->supplier_id ? DB::table('suppliers')->where('id', $purchaseOrder->supplier_id)->first(['full_name', 'advance_percentage']) : null;
        $depositPercentage = $supplier?->advance_percentage !== null ? (float) $supplier->advance_percentage : GetAgentMoneyRequestLines::DEFAULT_ADVANCE_PERCENTAGE;
        $depositLabel      = $typeLabels[AgentPaymentTypeEnum::SUPPLIER_DEPOSIT->value].' ('.rtrim(rtrim(number_format($depositPercentage, 2, '.', ''), '0'), '.').'%)';

        return [
            'store_route'       => [
                'name'       => 'grp.models.agent.ledger_entry.store',
                'parameters' => ['agent' => $purchaseOrder->agent_id],
            ],
            'organisation_id'   => $purchaseOrder->organisation_id,
            'purchase_order_id' => $purchaseOrder->id,
            'supplier_name'     => $supplier?->full_name,
            'types'             => collect([AgentPaymentTypeEnum::SUPPLIER_DEPOSIT, AgentPaymentTypeEnum::SUPPLIER_BALANCE, AgentPaymentTypeEnum::SUPPLIER_PAYMENT])
                ->map(fn (AgentPaymentTypeEnum $type) => ['value' => $type->value, 'label' => $type === AgentPaymentTypeEnum::SUPPLIER_DEPOSIT ? $depositLabel : $typeLabels[$type->value]])
                ->all(),
            'default_type'      => $paid > 0 ? AgentPaymentTypeEnum::SUPPLIER_BALANCE->value : AgentPaymentTypeEnum::SUPPLIER_DEPOSIT->value,
            'default_amount'    => $held > 0 ? min($held, $toPay) : $toPay,
        ];
    }

    /**
     * @return array{name: string, parameters: array<string, mixed>, label: string, tooltip?: string}|null
     */
    private function agentMoneyRoute(PurchaseOrder $purchaseOrder): ?array
    {
        if ($this->isAgentViewingOwnOrder($purchaseOrder)) {
            return request()->user()?->authTo("accounting.{$this->organisation->id}.edit") && in_array($purchaseOrder->state, PurchaseOrderStateEnum::open(), true) ? [
                'name'       => 'grp.org.agent.accounting.deposit_requests.create',
                'parameters' => ['organisation' => $this->organisation->slug, 'client' => $purchaseOrder->organisation->slug, 'purchase_orders' => [$purchaseOrder->id]],
                'label'      => __('Request money'),
                'tooltip'    => __('Request money from :client for this order', ['client' => $purchaseOrder->organisation->name]),
            ] : null;
        }

        $orgAgent = OrgAgent::where('organisation_id', $purchaseOrder->organisation_id)->where('agent_id', $purchaseOrder->agent_id)->first();

        return $orgAgent ? [
            'name'       => 'grp.org.procurement.org_agents.show',
            'parameters' => ['organisation' => $purchaseOrder->organisation->slug, 'orgAgent' => $orgAgent->slug, 'tab' => 'money'],
            'label'      => __('Money with the agent'),
        ] : null;
    }

    private function getPayments(PurchaseOrder $purchaseOrder, ActionRequest $request): array
    {
        $totalToPay = SyncPurchaseOrderDepositPaid::totalToPay($purchaseOrder);
        $paid       = SyncPurchaseOrderDepositPaid::paidAmount($purchaseOrder);

        return [
            'can_confirm'   => ConfirmPurchaseOrderPayment::canConfirm($purchaseOrder, $request->user()),
            'currency_code' => $purchaseOrder->currency?->code,
            'currencies'    => ConfirmPurchaseOrderPayment::paymentCurrencies($purchaseOrder)->map(fn (Currency $currency) => [
                'id'   => $currency->id,
                'code' => $currency->code,
                'name' => $currency->name,
                'rate' => $purchaseOrder->currency && !in_array($currency->id, [$purchaseOrder->currency_id, $purchaseOrder->organisation->currency_id], true) ? GetCurrencyExchange::run($currency, $purchaseOrder->currency) : null,
            ])->all(),
            'methods'       => PurchaseOrderPaymentMethodEnum::options(),
            'total'         => $totalToPay,
            'paid'          => $paid,
            'left'          => max(0, round($totalToPay - $paid, 2)),
            'deposit_not_required' => $paid == 0 && GetPurchaseOrderStages::make()->depositMarkedNotRequired($purchaseOrder),
            'default_deposit' => $paid > 0 || GetPurchaseOrderStages::make()->depositMarkedNotRequired($purchaseOrder) || ($defaultDepositPercentage = SyncPurchaseOrderDepositPaid::defaultDepositPercentage($purchaseOrder)) === null ? null : [
                'percentage' => $defaultDepositPercentage,
                'amount'     => SyncPurchaseOrderDepositPaid::defaultDeposit($purchaseOrder),
            ],
            'balance_awaits_qc' => ConfirmPurchaseOrderPayment::balanceAwaitsQc($purchaseOrder),
            'paid_at'       => $purchaseOrder->deposit_paid_at,
            'deposits'      => $purchaseOrder->depositPayments()
                ->with(['bankStatement:id,ulid,file_name', 'createdBy:id,contact_name,username', 'originalCurrency:id,code'])
                ->orderBy('date')
                ->orderBy('id')
                ->get()
                ->map(fn (PurchaseOrderDepositPayment $payment) => [
                    'id'             => $payment->id,
                    'date'           => $payment->date->toDateString(),
                    'amount'         => (float) $payment->amount,
                    'original_amount'        => $payment->original_amount !== null ? (float) $payment->original_amount : null,
                    'original_currency_code' => $payment->originalCurrency?->code,
                    'method'         => PurchaseOrderPaymentMethodEnum::labels()[$payment->method->value] ?? $payment->method->value,
                    'reference'      => $payment->reference,
                    'paid_by'        => $payment->createdBy?->contact_name ?: $payment->createdBy?->username,
                    'created_at'     => $payment->created_at,
                    'bank_statement' => $payment->bankStatement ? ['ulid' => $payment->bankStatement->ulid, 'caption' => $payment->bankStatement->file_name] : null,
                    'undo_route'     => [
                        'name'       => 'grp.models.purchase-order.payment.undo',
                        'parameters' => ['purchaseOrder' => $purchaseOrder->id, 'depositPayment' => $payment->id],
                    ],
                ])
                ->values(),
            'confirm_route' => [
                'name'       => 'grp.models.purchase-order.payment.confirm',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
            'balance_reminder' => $this->getBalanceReminder($purchaseOrder),
        ];
    }

    /**
     * The agent reminds the organisation to pay the balance and record it, when the organisation pays the supplier itself.
     */
    private function getBalanceReminder(PurchaseOrder $purchaseOrder): ?array
    {
        if (!$this->agentCanEdit || !RemindPurchaseOrderBalancePayment::canRemind($purchaseOrder)) {
            return null;
        }

        $reminder   = RemindPurchaseOrderBalancePayment::reminder($purchaseOrder);
        $remindedBy = $reminder['last_by'] ? User::find($reminder['last_by'], ['id', 'contact_name', 'username']) : null;

        return [
            'organisation'     => $purchaseOrder->organisation->name,
            'last_reminded_at' => $reminder['last_at'],
            'last_reminded_by' => $remindedBy?->contact_name ?: $remindedBy?->username,
            'number_reminders' => $reminder['count'],
            'next_reminder_at' => RemindPurchaseOrderBalancePayment::nextReminderAt($purchaseOrder)?->toIso8601String(),
            'recipients'       => NotifyPurchaseOrderBalanceDue::reminderEmailRecipients($purchaseOrder, request()->user()),
            'route'            => [
                'name'       => 'grp.models.purchase-order.balance_reminder.store',
                'parameters' => ['purchaseOrder' => $purchaseOrder->id],
            ],
        ];
    }

    private function hasActiveStockDelivery(PurchaseOrder $purchaseOrder): bool
    {
        return $purchaseOrder->stockDeliveries()
            ->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::CANCELLED)
            ->exists();
    }

    public function getDeliveryStats(PurchaseOrder $purchaseOrder): array
    {
        $hasStockDelivery = $this->hasActiveStockDelivery($purchaseOrder);

        return [
            'total_delivery_items'     => $hasStockDelivery ? (int) $purchaseOrder->stockDeliveries()->sum('number_stock_delivery_items_except_cancelled') : null,
            'total_placed_items'       => $hasStockDelivery ? (int) $purchaseOrder->stockDeliveries()->sum('number_stock_delivery_items_state_placed') : null,
            'is_delivery_items_active' => $hasStockDelivery,
            'is_placed_items_active'   => $purchaseOrder->stockDeliveries()->whereIn('stock_deliveries.state', [
                StockDeliveryStateEnum::RECEIVED,
                StockDeliveryStateEnum::CHECKED,
                StockDeliveryStateEnum::BOOKING_IN,
                StockDeliveryStateEnum::BOOKED_IN,
                StockDeliveryStateEnum::PLACED,
            ])->exists(),
            'shipped_lines'            => $hasStockDelivery ? $this->shippedLines($purchaseOrder) : null,
        ];
    }

    /**
     * How much of a purchase order that ships in parts is in a stock delivery: lines all in deliveries, lines with
     * some units in one and lines not in any. Null while every line is in a delivery or none is.
     *
     * @return array{shipped: int, part_shipped: int, not_shipped: int, total: int}|null
     */
    public function shippedLines(PurchaseOrder $purchaseOrder): ?array
    {
        $lines = StoreStockDeliveryFromPurchaseOrder::withQuantityAwaitingDelivery(
            $purchaseOrder->purchaseOrderTransactions()
                ->whereNotIn('purchase_order_transactions.state', [PurchaseOrderTransactionStateEnum::CANCELLED, PurchaseOrderTransactionStateEnum::NOT_RECEIVED])
                ->where('purchase_order_transactions.quantity_ordered', '>', 0)
        )->get();

        $tolerance   = StoreStockDeliveryFromPurchaseOrder::QUANTITY_TOLERANCE;
        $notShipped  = $lines->filter(fn ($line) => (float) $line->quantity_awaiting_delivery >= (float) $line->quantity_ordered - $tolerance)->count();
        $shipped     = $lines->filter(fn ($line) => (float) $line->quantity_awaiting_delivery - (float) $line->quantity_kept_at_agent <= $tolerance)->count();
        $partShipped = $lines->count() - $notShipped - $shipped;

        if ($partShipped === 0 && ($notShipped === 0 || $shipped === 0)) {
            return null;
        }

        return [
            'shipped'      => $shipped,
            'part_shipped' => $partShipped,
            'not_shipped'  => $notShipped,
            'total'        => $lines->count(),
        ];
    }

    public function getStockDeliveryTimelines(PurchaseOrder $purchaseOrder): array
    {
        return $purchaseOrder->stockDeliveries()
            ->where('stock_deliveries.state', '!=', StockDeliveryStateEnum::CANCELLED)
            ->orderBy('stock_deliveries.id')
            ->get()->map(fn (StockDelivery $stockDelivery) => [
            'reference'  => $stockDelivery->reference,
            'state'      => $stockDelivery->state->value,
            'state_icon' => StockDeliveryStateEnum::stateIcon()[$stockDelivery->state->value],
            'timeline'   => ShowStockDelivery::make()->getTimeline($stockDelivery, withPurchaseOrderStates: false),
            'route'      => [
                'name'       => 'grp.org.procurement.stock_deliveries.show',
                'parameters' => [
                    'organisation'  => $this->organisation->slug,
                    'stockDelivery' => $stockDelivery->slug,
                ],
            ],
        ])->all();
    }

    public function getPrevious(PurchaseOrder $purchaseOrder, ActionRequest $request): ?array
    {
        $previous = $this->siblingPurchaseOrders($purchaseOrder, $request)->where('reference', '<', $purchaseOrder->reference)->orderBy('reference', 'desc')->first();

        return $this->getNavigation($previous, $request->route()->getName());
    }

    public function getNext(PurchaseOrder $purchaseOrder, ActionRequest $request): ?array
    {
        $next = $this->siblingPurchaseOrders($purchaseOrder, $request)->where('reference', '>', $purchaseOrder->reference)->orderBy('reference')->first();

        return $this->getNavigation($next, $request->route()->getName());
    }

    private function siblingPurchaseOrders(PurchaseOrder $purchaseOrder, ActionRequest $request): Builder
    {
        $organisationAgent = $this->getOrganisationAgent($this->organisation);
        $query             = $organisationAgent
            ? PurchaseOrder::where('agent_id', $organisationAgent->id)
            : PurchaseOrder::where('organisation_id', $purchaseOrder->organisation_id);

        $routeName = $request->route()->getName();

        if ($routeName === 'grp.org.procurement.org_agents.show.purchase-orders.show') {
            $query->where('agent_id', $purchaseOrder->agent_id);
        } elseif ($routeName === 'grp.org.agent.incoming_purchase_orders.show') {
            GetAgentIncomingPurchaseOrdersCount::whereIncoming($query);
        } elseif ($routeName !== 'grp.org.procurement.purchase_orders.show') {
            $query->where('parent_type', $purchaseOrder->parent_type)->where('parent_id', $purchaseOrder->parent_id);
        }

        return $query;
    }

    public function getNavigation(?PurchaseOrder $purchaseOrder, string $routeName): ?array
    {
        if (!$purchaseOrder) {
            return null;
        }

        return match ($routeName) {
            'grp.org.procurement.purchase_orders.show', 'grp.org.agent.incoming_purchase_orders.show' => [
                'label' => $purchaseOrder->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'  => $this->organisation->slug,
                        'purchaseOrder' => $purchaseOrder->slug,
                    ],
                ],
            ],
            'grp.org.procurement.org_agents.show.purchase-orders.show' => [
                'label' => $purchaseOrder->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'  => $this->organisation->slug,
                        'orgAgent'      => $purchaseOrder->orgAgentOfOrder()?->slug,
                        'purchaseOrder' => $purchaseOrder->slug,
                    ],
                ],
            ],
            'grp.org.procurement.org_suppliers.show.purchase-orders.show' => [
                'label' => $purchaseOrder->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'  => $this->organisation->slug,
                        'orgSupplier'   => $purchaseOrder->parent->slug,
                        'purchaseOrder' => $purchaseOrder->slug,
                    ],
                ],
            ],
            'grp.org.procurement.org_partners.show.purchase-orders.show' => [
                'label' => $purchaseOrder->reference,
                'route' => [
                    'name'       => $routeName,
                    'parameters' => [
                        'organisation'  => $this->organisation->slug,
                        'orgPartner'    => $purchaseOrder->parent->id,
                        'purchaseOrder' => $purchaseOrder->slug,
                    ],
                ],
            ],
        };
    }

    /**
     * @return list<array{caption: string, media_ulid: string, media_id: int}>
     */
    private function supplierProformas(PurchaseOrder $purchaseOrder): array
    {
        return $purchaseOrder->attachments()
            ->wherePivot('scope', PurchaseOrderAttachmentScopeEnum::PROFORMA->value)
            ->orderBy('model_has_attachments.id')
            ->get()
            ->map(fn ($media) => [
                'caption'    => $media->pivot->caption ?: $media->file_name,
                'media_ulid' => $media->ulid,
                'media_id'   => $media->id,
            ])
            ->all();
    }

    public function getBreadcrumbs(PurchaseOrder $purchaseOrder, string $routeName, array $routeParameters, string $suffix = ''): array
    {
        $headCrumb = function (PurchaseOrder $purchaseOrder, array $routeParameters, string $suffix) {
            return [
                [
                    'type'           => 'modelWithIndex',
                    'modelWithIndex' => [
                        'index' => [
                            'route' => $routeParameters['index'],
                            'label' => __('Purchase Orders'),
                        ],
                        'model' => [
                            'route' => $routeParameters['model'],
                            'label' => $purchaseOrder->reference,
                        ],
                    ],
                    'suffix'         => $suffix,
                ],
            ];
        };

        return match ($routeName) {
            'grp.org.procurement.purchase_orders.show' => array_merge(
                ShowProcurementDashboard::make()->getBreadcrumbs($routeParameters),
                $headCrumb(
                    $purchaseOrder,
                    [
                        'index' => [
                            'name'       => 'grp.org.procurement.purchase_orders.index',
                            'parameters' => Arr::except($routeParameters, ['purchaseOrder']),
                        ],
                        'model' => [
                            'name'       => 'grp.org.procurement.purchase_orders.show',
                            'parameters' => $routeParameters,
                        ],
                    ],
                    $suffix
                )
            ),
            'grp.org.agent.incoming_purchase_orders.show' => array_merge(
                IndexPurchaseOrders::make()->getBreadcrumbs('grp.org.agent.incoming_purchase_orders.index', Arr::except($routeParameters, ['purchaseOrder'])),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'label' => $purchaseOrder->reference,
                            'route' => [
                                'name'       => 'grp.org.agent.incoming_purchase_orders.show',
                                'parameters' => $routeParameters,
                            ],
                        ],
                        'suffix' => $suffix,
                    ],
                ]
            ),
            'grp.org.procurement.org_agents.show.purchase-orders.show' => array_merge(
                ShowOrgAgent::make()->getBreadcrumbs($routeName, $routeParameters),
                $headCrumb(
                    $purchaseOrder,
                    [
                        'index' => [
                            'name'       => 'grp.org.procurement.org_agents.show.purchase-orders.index',
                            'parameters' => Arr::except($routeParameters, ['purchaseOrder']),
                        ],
                        'model' => [
                            'name'       => 'grp.org.procurement.org_agents.show.purchase-orders.show',
                            'parameters' => $routeParameters,
                        ],
                    ],
                    $suffix
                )
            ),
            'grp.org.procurement.org_suppliers.show.purchase-orders.show' => array_merge(
                ShowOrgSupplier::make()->getBreadcrumbs('grp.org.procurement.org_suppliers.show', $routeParameters),
                $headCrumb(
                    $purchaseOrder,
                    [
                        'index' => [
                            'name'       => 'grp.org.procurement.org_suppliers.show',
                            'parameters' => Arr::except($routeParameters, ['purchaseOrder']),
                        ],
                        'model' => [
                            'name'       => 'grp.org.procurement.org_suppliers.show.purchase-orders.show',
                            'parameters' => $routeParameters,
                        ],
                    ],
                    $suffix
                )
            ),
            'grp.org.procurement.org_partners.show.purchase-orders.show' => array_merge(
                ShowOrgPartner::make()->getBreadcrumbs($purchaseOrder->parent, $routeParameters),
                $headCrumb(
                    $purchaseOrder,
                    [
                        'index' => [
                            'name'       => 'grp.org.procurement.org_partners.show.purchase-orders.index',
                            'parameters' => Arr::except($routeParameters, ['purchaseOrder']),
                        ],
                        'model' => [
                            'name'       => 'grp.org.procurement.org_partners.show.purchase-orders.show',
                            'parameters' => $routeParameters,
                        ],
                    ],
                    $suffix
                )
            ),
            default => []
        };
    }

    /**
     * The order a sister company's purchase order became in their shop, linked when the user can see that shop's orders.
     *
     * @return array{reference: string, url: string|null}|null
     */
    private function sellerOrder(PurchaseOrder $purchaseOrder, ActionRequest $request): ?array
    {
        $order = Order::find(Arr::get($purchaseOrder->data, 'seller_order_id'));
        if (!$order) {
            return null;
        }

        return [
            'reference' => $order->reference,
            'url'       => $request->user()->authTo(["orders.$order->shop_id.view", "accounting.$order->organisation_id.view"])
                ? route('grp.org.shops.show.ordering.orders.show', [$order->organisation->slug, $order->shop->slug, $order->slug])
                : null,
        ];
    }


    /**
     * The unit expense of each line times the quantity ordered, a budgeting hint shown next to the real total. It is
     * not paid to the supplier: on an order through an agent it is the agent's expenses. A line takes the unit expense
     * the agent set on it (order currency), else the Group estimate of the supplier product (supplier currency).
     * Cancelled lines count nothing. The agent never sees the Group estimate, only the lines it set.
     */
    public function estimatedExpenses(PurchaseOrder $purchaseOrder, bool $agentLinesOnly = false): float
    {
        $agentExpenses = (float)$purchaseOrder->purchaseOrderTransactions()
            ->where('state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED)
            ->whereNotNull('agent_unit_expense')
            ->sum(DB::raw('quantity_ordered * agent_unit_expense'));

        if ($agentLinesOnly) {
            return $agentExpenses;
        }

        return $agentExpenses + (float)$purchaseOrder->purchaseOrderTransactions()
            ->where('purchase_order_transactions.state', '!=', PurchaseOrderTransactionStateEnum::CANCELLED)
            ->whereNull('purchase_order_transactions.agent_unit_expense')
            ->join('supplier_products', 'supplier_products.id', '=', 'purchase_order_transactions.supplier_product_id')
            ->whereRaw("supplier_products.data->>'unit_expense' ~ '^[0-9.]+$'")
            ->groupBy('supplier_products.currency_id')
            ->selectRaw("supplier_products.currency_id, sum(purchase_order_transactions.quantity_ordered * (supplier_products.data->>'unit_expense')::numeric) as expenses")
            ->get()
            ->sum(function ($row) use ($purchaseOrder): float {
                if ($row->currency_id === $purchaseOrder->currency_id) {
                    return (float)$row->expenses;
                }

                $supplierCurrency = Currency::find($row->currency_id);
                $rate             = GetHistoricCurrencyExchange::run($supplierCurrency, $purchaseOrder->currency, $purchaseOrder->date)
                    ?? GetCurrencyExchange::run($supplierCurrency, $purchaseOrder->currency);

                return (float)$row->expenses * (float)$rate;
            });
    }

    private function historyAuditScope(PurchaseOrder $purchaseOrder): array
    {
        return [
            [
                'type'   => $purchaseOrder->getMorphClass(),
                'labels' => [$purchaseOrder->id => $purchaseOrder->reference],
                'shops'  => null,
            ],
            [
                'type'   => 'PurchaseOrderTransaction',
                'labels' => $purchaseOrder->purchaseOrderTransactions()->with('orgStock:id,code')->get(['id', 'org_stock_id'])
                    ->mapWithKeys(fn ($transaction) => [$transaction->id => $transaction->orgStock?->code ?? '#'.$transaction->id])
                    ->union(collect($purchaseOrder->data['removed_transactions'] ?? [])->map(fn ($code) => __(':code (removed)', ['code' => $code])))
                    ->all(),
                'shops'  => null,
            ],
        ];
    }
}
