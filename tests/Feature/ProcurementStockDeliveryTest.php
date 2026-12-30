<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 08 May 2023 09:03:42 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Procurement\OrgSupplier\WithOrgSupplierSubNavigation;
use App\Actions\Goods\Stock\StoreStock;
use App\Enums\Goods\Stock\StockStateEnum;
use App\Actions\Goods\Stock\SyncStockTradeUnits;
use App\Models\Goods\TradeUnit;
use App\Actions\Goods\TradeUnit\StoreTradeUnit;
use App\Actions\Procurement\OrgSupplierProducts\UI\GetOrgSupplierProductShowcase;
use App\Actions\SupplyChain\Agent\UpdateAgentMonthlyBilling;
use App\Notifications\AgentMonthlyInvoiceIssuedNotification;
use App\Actions\SupplyChain\AgentInvoice\StoreAgentInvoice;
use App\Actions\SupplyChain\AgentInvoice\UpdateAgentInvoiceCharges;
use App\Models\SupplyChain\AgentMonthlyInvoice;
use App\Enums\SupplyChain\Agent\AgentSupplierPaymentRouteEnum;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentFeeBillingEnum;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyBillingModeEnum;
use App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum;
use App\Actions\SupplyChain\AgentMonthlyInvoice\MarkAgentMonthlyInvoicePaid;
use App\Actions\SupplyChain\AgentMonthlyInvoice\CalculateAgentCommission;
use App\Actions\SupplyChain\AgentMonthlyInvoice\IssueAgentMonthlyInvoice;
use App\Actions\SupplyChain\AgentMonthlyInvoice\IssueAgentsMonthlyInvoices;
use Carbon\CarbonImmutable;
use App\Actions\SupplyChain\AgentPayment\StoreAgentPayment;
use App\Models\SysAdmin\User;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Actions\GoodsIn\StockDelivery\UI\IndexStockDeliveries;
use App\Actions\GoodsIn\StockDelivery\StoreStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\ReopenStockDeliveryCosting;
use App\Actions\GoodsIn\StockDelivery\FinishStockDeliveryCosting;
use App\Actions\SupplyChain\StockDeliveryInvoice\StoreActualStockDeliveryInvoice;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\UpdatePurchaseOrdersCostedFromStockDelivery;
use App\Actions\GoodsIn\StockDelivery\Hydrators\StockDeliveriesHydrateCosts;
use App\Actions\GoodsIn\StockDelivery\DeleteStockDeliveryCost;
use App\Actions\GoodsIn\StockDelivery\RepairStockDeliveryCostings;
use App\Actions\GoodsIn\StockDelivery\GetStockDeliveriesCostingReminder;
use App\Actions\GoodsIn\StockDelivery\UI\ShowStockDelivery;
use App\Actions\GoodsIn\StockDelivery\AddPurchaseOrderItemsToStockDelivery;
use App\Actions\GoodsIn\StockDeliveryItem\ChangeStockDeliveryItemQuantity;
use App\Actions\Procurement\PurchaseOrderTransaction\AskPurchaseOrderTransactionQuantityChange;
use App\Actions\GoodsIn\StockDelivery\PdfStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryFromPurchaseOrder;
use App\Actions\GoodsIn\StockDelivery\UpdatePurchaseOrdersDeliveryStateFromStockDelivery;
use App\Actions\Procurement\PurchaseOrderTransaction\KeepPurchaseOrderTransactionAtAgent;
use App\Actions\Procurement\AgentWarehouseStock\UI\IndexAgentKeptAtAgent;
use App\Exports\GoodsIn\StockDeliveryItemsExport;
use App\Actions\GoodsIn\StockDelivery\DispatchStockDelivery;
use App\Actions\GoodsIn\StockDelivery\StoreAgentStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDelivery;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryStateToReceived;
use App\Actions\GoodsIn\StockDelivery\CloseStockDeliveryBookingIn;
use App\Actions\GoodsIn\StockDelivery\UpdateStockDeliveryStateFromGoodsIn;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemAsChecked;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemAsPlaced;
use App\Actions\GoodsIn\StockDeliveryItem\StoreStockDeliveryItem;
use App\Actions\GoodsIn\StockDeliveryItem\UI\IndexStockDeliveryItems;
use App\Models\Helpers\Audit;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemCheckedQuantity;
use App\Actions\GoodsIn\StockDeliveryItem\SetStockDeliveryItemRemainderNotReceived;
use App\Actions\GoodsIn\StockDeliveryItem\UpdateStateToConfirmedStockDeliveryItem;
use App\Actions\GoodsIn\StockDeliveryItem\UpdateStockDeliveryItem;
use App\Actions\GoodsIn\StockDeliveryItem\UpsertStockDeliveryItemPlaced;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\Warehouse\StoreWarehouse;
use App\Actions\Procurement\OrgAgent\StoreOrgAgent;
use App\Actions\Procurement\OrgPartner\StoreOrgPartner;
use App\Actions\Procurement\OrgSupplier\StoreOrgSupplier;
use App\Actions\Procurement\OrgSupplierProducts\StoreOrgSupplierProduct;
use App\Actions\Procurement\PurchaseOrder\StorePurchaseOrder;
use App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToSubmitted;
use App\Actions\Procurement\PurchaseOrderTransaction\StorePurchaseOrderTransaction;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\Engine;
use App\Actions\Procurement\ShoppingListItem\CherryPickShoppingListItems;
use App\Actions\Procurement\ShoppingListItem\DeleteShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\ProposeDismissShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\ResolveDismissShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\StoreShoppingListItem;
use App\Actions\Procurement\ShoppingListItem\UpdateShoppingListItem;
use App\Enums\Procurement\ShoppingListItem\ShoppingListItemStateEnum;
use App\Models\Goods\StockHasSupplierProduct;
use App\Models\Inventory\OrgStockHasOrgSupplierProduct;
use App\Models\Procurement\ShoppingListItem;
use App\Actions\SupplyChain\Agent\StoreAgent;
use App\Actions\SupplyChain\Supplier\StoreSupplier;
use App\Actions\SupplyChain\SupplierProduct\StoreSupplierProduct;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Actions\UI\Grp\Layout\GetOrganisationNavigation;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryCostTypeEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemDiscrepancyOutcomeEnum;
use App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum;
use App\Enums\Procurement\PurchaseOrder\PurchaseOrderDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionDeliveryStateEnum;
use App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use App\Enums\UI\Procurement\StockDeliveryTabsEnum;
use App\Actions\GoodsIn\StockDelivery\UI\GetStockDeliveryImportFile;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Goods\Stock;
use App\Models\GoodsIn\StockDelivery;
use App\Models\GoodsIn\StockDeliveryCost;
use App\Models\GoodsIn\StockDeliveryServiceInvoice;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryServiceInvoiceTypeEnum;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\UpdateStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\StoreStockDeliveryServiceInvoice;
use App\Actions\GoodsIn\StockDeliveryServiceInvoice\DeleteStockDeliveryServiceInvoice;
use App\Models\Helpers\Address;
use App\Models\Helpers\Currency;
use App\Models\Helpers\CurrencyExchange;
use App\Actions\Helpers\CurrencyExchange\FetchCurrencyExchange;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\CurrencyExchange\WarmCurrencyExchanges;
use App\Enums\Inventory\Location\LocationStatusEnum;
use App\Enums\Inventory\OrgStockMovement\OrgStockMovementTypeEnum;
use App\Models\Inventory\Location;
use App\Models\Inventory\LocationOrgStock;
use Illuminate\Support\Facades\Cache;
use App\Models\Inventory\OrgStock;
use App\Models\Inventory\Warehouse;
use App\Models\GoodsIn\StockDeliveryItem;
use App\Http\Resources\Procurement\StockDeliveryItemResource;
use App\Http\Resources\Procurement\StockDeliveryUnderOverDeliveredItemResource;
use App\Models\Procurement\OrgAgent;
use App\Models\Procurement\OrgPartner;
use App\Models\Procurement\OrgSupplier;
use App\Models\Procurement\OrgSupplierProduct;
use App\Models\SysAdmin\Organisation;
use App\Models\Procurement\PurchaseOrder;
use App\Models\SupplyChain\AgentPayment;
use App\Actions\SupplyChain\AgentPayment\StoreAgentLedgerEntry;
use App\Actions\SupplyChain\AgentInvoice\UI\GetAgentContainerInvoiceData;
use App\Enums\SupplyChain\AgentPayment\AgentPaymentTypeEnum;
use App\Actions\SupplyChain\AgentPayment\ImportAgentLedgerExcel;
use App\Actions\SupplyChain\AgentPayment\ImportIndoAgentLedgerCsv;
use App\Models\Procurement\PurchaseOrderTransaction;
use App\Models\SupplyChain\Agent;
use App\Models\SupplyChain\Supplier;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Illuminate\Support\Carbon;
use App\Models\Goods\StockFamily;
use App\Actions\Goods\StockFamily\StoreStockFamily;
use App\Actions\SupplyChain\SupplierStockFamily\GetProductionCalendarAdvice;
use App\Actions\Procurement\OrgSupplierProducts\NotifyPurchasingOfSupplierProductAvailability;
use App\Actions\SupplyChain\SupplierProduct\UpdateSupplierProduct;
use App\Notifications\SupplierProductAvailabilityChangedNotification;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/../Support/ProcurementHelpers.php';

beforeAll(function () {
    loadDB();
});


beforeEach(function () {
    $this->organisation      = createOrganisation();
    $this->otherOrganisation = createOrganisation();
    $this->group             = group();
    $this->adminGuest        = createAdminGuest($this->organisation->group);


    $this->stocks    = createStocks($this->group);
    $this->orgStocks = createOrgStocks($this->organisation, $this->stocks);

    $agent = Agent::orderBy('id')->first();
    if (!$agent) {
        $modelData = Agent::factory()->definition();
        $agent     = StoreAgent::make()->action(
            group: $this->group,
            modelData: $modelData
        );
    }
    keepAgentOnLegacyJourney($agent);
    $this->agent = $agent;

    $orgAgent = OrgAgent::orderBy('id')->first();
    if (!$orgAgent) {
        $orgAgent = StoreOrgAgent::make()->action(
            $this->organisation,
            $this->agent,
            []
        );
    }

    $this->orgAgent = $orgAgent;


    $supplier = Supplier::where('agent_id', $this->agent->id)->first();
    if (!$supplier) {
        $storeData = Supplier::factory()->definition();
        $supplier  = StoreSupplier::make()->action(
            $this->agent,
            $storeData
        );
    }

    $this->supplier = $supplier;

    $stock = Stock::orderBy('id')->first();
    if (!$stock) {
        $storeData = Stock::factory()->definition();
        $stock     = StoreStock::make()->action(
            $this->organisation->group,
            $storeData
        );
    }

    $this->stock = $stock;

    $supplierProduct = SupplierProduct::where('supplier_id', $this->supplier->id)->orderBy('id')->first();
    if (!$supplierProduct) {
        $storeData = SupplierProduct::factory()->definition();
        data_set($storeData, 'stock_id', $this->stock->id);
        $supplierProduct = StoreSupplierProduct::make()->action(
            $this->supplier,
            $storeData
        );
    }

    $this->supplierProduct = $supplierProduct;

    $orgSupplier = OrgSupplier::where('supplier_id', $this->supplier->id)->orderBy('id')->first();
    if (!$orgSupplier) {
        $orgSupplier = StoreOrgSupplier::make()->action(
            $this->organisation,
            $this->supplier,
        );
    }

    $this->orgSupplier = $orgSupplier;

    $orgSupplierProduct = OrgSupplierProduct::where('org_supplier_id', $this->orgSupplier->id)
        ->where('supplier_product_id', $this->supplierProduct->id)
        ->orderBy('id')
        ->first();
    if (!$orgSupplierProduct) {
        $orgSupplierProduct = StoreOrgSupplierProduct::make()->action(
            $this->orgSupplier,
            $this->supplierProduct
        );
    }

    $this->orgSupplierProduct = $orgSupplierProduct;

    $orgPartner = OrgPartner::first();
    if (!$orgPartner) {
        $orgPartner = StoreOrgPartner::make()->action(
            $this->organisation,
            $this->otherOrganisation,
        );
    }

    $orgPartner->partner->update(['is_manufacturing_hub' => true]);
    $this->orgPartner = $orgPartner;

    $stockDelivery = StockDelivery::orderBy('id')->first();
    if (!$stockDelivery) {
        $stockDelivery = StoreStockDelivery::make()->action(
            $this->orgSupplier,
            [
                'reference' => 12345,
                'date'      => date('Y-m-d')
            ]
        );
    }

    $this->stockDelivery = $stockDelivery;

    $purchaseOrder = PurchaseOrder::orderBy('id')->first();
    if (!$purchaseOrder) {
        $purchaseOrder = StorePurchaseOrder::make()->action(
            $this->orgSupplier,
            PurchaseOrder::factory()->definition()
        );
    }

    $this->purchaseOrder = $purchaseOrder;

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->adminGuest->getUser());
});

test('UI show procurement dashboard', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.procurement.dashboard', [$this->organisation->slug,]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/ProcurementDashboard')
            ->has('title')
            ->has('breadcrumbs', 2)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Procurement')
                    ->etc()
            )
            ->where('dashboardCards', fn ($cards) => collect($cards)->pluck('label')->intersect(['Agents', 'Suppliers', 'Supplier Products'])->isEmpty()
                && collect($cards)->pluck('label')->contains('Open purchase orders'))
            ->where('quickLinks', fn ($links) => collect($links)->pluck('route.name')->contains('grp.org.procurement.stock_deliveries.index'))
            ->missing('search_demand')
            ->missing('counterparties')
            ->loadDeferredProps(fn (AssertableInertia $page) => $page
                ->has('counterparties.currency')
                ->where('counterparties.cards', fn ($cards) => collect($cards)->contains(fn ($card) => $card['type'] === 'agent' && $card['name'] === $this->orgAgent->agent->name)));
    });
});

test('UI Index org suppliers', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_suppliers.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSuppliers')
            ->has('title')
            ->has('breadcrumbs', 3);
    });
});

test('procurement navigation keeps agents, free suppliers and purchase orders and drops the lists reached through them', function () {
    $navigation = GetOrganisationNavigation::run($this->adminGuest->getUser(), $this->organisation);

    expect(collect(data_get($navigation, 'procurement.topMenu.subSections'))->pluck('route.name'))
        ->toContain('grp.org.procurement.org_agents.index', 'grp.org.procurement.org_suppliers.index', 'grp.org.procurement.purchase_orders.index', 'grp.org.procurement.stock_deliveries.index')
        ->not->toContain(
            'grp.org.procurement.shopping_list.index',
            'grp.org.procurement.org_agent_suppliers.index',
            'grp.org.procurement.org_supplier_products.index'
        );
});

test('UI show org supplier', function () {
    $this->withoutExceptionHandling();
    $this->orgSupplier->stats()->update([
        'number_org_supplier_products'         => 98,
        'number_current_org_supplier_products' => 86,
        'number_purchase_orders'               => 232,
        'number_stock_deliveries'               => 237,
    ]);

    $response = get(route('grp.org.procurement.org_suppliers.show', [$this->organisation->slug, $this->orgSupplier->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSupplier')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->orgSupplier->supplier->name)
                    ->etc()
            )
            ->where('pageHead.subNavigation.1.number', WithOrgSupplierSubNavigation::numberActiveSupplierProducts([$this->orgSupplier->id]))
            ->where('pageHead.actions.0.label', __('Purchase Order'))
            ->where('pageHead.actions.0.route.name', 'grp.models.org-supplier.purchase-order.store')
            ->where('pageHead.actions.1.route.name', 'grp.org.procurement.org_suppliers.edit')
            ->where('pageHead.subNavigation.1.route.name', 'grp.org.procurement.org_suppliers.show.supplier_products.index')
            ->missing('showcase.stats')
            ->has('tabs');
    });
});

test('UI Index org agents', function () {
    $response = $this->get(route('grp.org.procurement.org_agents.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgAgents')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->where('agents', fn ($agents) => collect($agents)->contains(fn ($agent) => $agent['slug'] === $this->orgAgent->slug && is_array($agent['current']) && $agent['currency_code'] === $this->orgAgent->agent->organisation->currency->code))
            ->missing('cover')
            ->loadDeferredProps(fn (AssertableInertia $page) => $page->has('cover'));
    });
});

test('suspended agents leave the agents page for their own list and say so on their page', function () {
    $orgAgent = $this->orgAgent;
    $orgAgent->update(['status' => false]);

    $this->get(route('grp.org.procurement.org_agents.index', [$this->organisation->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agents', fn ($agents) => !collect($agents)->contains('slug', $orgAgent->slug))
            ->where('suspended_count', fn ($count) => $count >= 1));

    $this->get(route('grp.org.procurement.org_agents.suspended', [$this->organisation->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/SuspendedOrgAgents')
            ->where('data.data', fn ($rows) => collect($rows)->contains('slug', $orgAgent->slug)));

    $this->get(route('grp.org.procurement.org_agents.show', [$this->organisation->slug, $orgAgent->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('suspended_alert.title', __('Suspended agent')));

    $orgAgent->update(['status' => true]);

    $this->get(route('grp.org.procurement.org_agents.show', [$this->organisation->slug, $orgAgent->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('suspended_alert', null));
});

test('agent card sections stay open or closed per user', function () {
    $user = auth()->user();
    $user->update(['settings' => array_merge($user->settings ?? [], ['tickets_list_mine' => 'assigned'])]);
    $closed = $this->orgAgent->id.'cover';

    $this->patch(route('grp.models.profile.update'), [
        'agent_card_sections' => [$closed => false, $this->orgAgent->id.'stock_delivery' => true, 'nonsense' => true],
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->settings)
        ->toMatchArray(['tickets_list_mine' => 'assigned'])
        ->and($user->fresh()->settings['agent_card_sections'])->toBe([$closed => false, $this->orgAgent->id.'stock_delivery' => true]);

    $this->get(route('grp.org.procurement.org_agents.index', [$this->organisation->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('card_sections.'.$closed, false)->where('agents.0.organisation_slug', $this->organisation->slug));

    $this->patch(route('grp.models.profile.update'), [
        'overview_sections' => ['agent_agreement' => false, 'Bad Key!' => true],
    ])->assertSessionHasNoErrors();
    expect($user->fresh()->settings['overview_sections'])->toBe(['agent_agreement' => false]);

    $this->get(route('grp.org.procurement.org_agents.show', [$this->organisation->slug, $this->orgAgent->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overviewSections.agent_agreement', false)
            ->where('cardSections.'.$closed, false)
            ->where('showcase.agentCards.0.id', $this->orgAgent->id)
            ->has('showcase.contactCard'));
    $this->get(route('grp.org.procurement.org_agents.show', [$this->organisation->slug, $this->orgAgent->slug, 'tab' => 'details']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('details.contactCard'));
    $this->get(route('grp.supply-chain.agents.show', [$this->orgAgent->agent->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overviewSections.agent_agreement', false)
            ->where('showcase.agentCards', fn ($cards) => collect($cards)->contains('id', $this->orgAgent->id)));
});

test('UI show org agents', function () {
    $response = $this->get(route('grp.org.procurement.org_agents.show', [$this->organisation->slug, $this->orgAgent->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgAgent')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->where('pageHead.subNavigation.0.route.name', 'grp.org.procurement.org_agents.show')
            ->where('pageHead.subNavigation.1.route.name', 'grp.org.procurement.org_agents.show.shopping.dashboard')
            ->has('pageHead.subNavigation', 8)
            ->where('pageHead.meta', fn ($meta) => collect($meta)->pluck('route.name')->intersect(['grp.org.procurement.org_agents.show.suppliers.index', 'grp.org.procurement.org_agents.show.supplier_products.index'])->count() === 2)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->orgAgent->agent->organisation->name)
                    ->etc()
            )
            ->has('pageHead.actions', 1)
            ->where('pageHead.actions.0.style', 'edit')
            ->where('pageHead.actions.0.route.name', 'grp.org.procurement.org_agents.show.edit')
            ->has('tabs');
    });
});

test('UI index org supplier products', function () {
    $response = $this->get(route('grp.org.procurement.org_supplier_products.index', [$this->organisation->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSupplierProducts')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Supplier Products')
                    ->etc()
            )
            ->where('tabs.current', 'index')
            ->has('index');
    });
});

test('UI index supplier products in org supplier shows live state counts and history tab', function () {
    $this->withoutExceptionHandling();

    $supplier = StoreSupplier::make()->action(
        parent: $this->group,
        modelData: Supplier::factory()->definition(),
    );
    $orgSupplier = $supplier->orgSuppliers()
        ->where('organisation_id', $this->organisation->id)
        ->firstOrFail();

    foreach (SupplierProductStateEnum::cases() as $state) {
        $supplierProductData = SupplierProduct::factory()->definition();
        data_set($supplierProductData, 'stock_id', $this->stock->id);
        data_set($supplierProductData, 'state', $state);

        StoreSupplierProduct::make()->action($supplier, $supplierProductData);
    }

    $orgSupplier->stats()->update([
        'number_org_supplier_products'                     => 0,
        'number_org_supplier_products_state_active'        => 0,
        'number_org_supplier_products_state_discontinuing' => 0,
        'number_org_supplier_products_state_discontinued'  => 0,
    ]);

    $route = route('grp.org.procurement.org_suppliers.show.supplier_products.index', [
        $this->organisation->slug,
        $orgSupplier->slug,
    ]);

    $this->get($route)->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSupplierProducts')
            ->where('tabs.current', 'index')
            ->where('pageHead.actions.0.label', __('Purchase Order'))
            ->where('pageHead.actions.0.route.name', 'grp.models.org-supplier.purchase-order.store')
            ->where('tabs.navigation', fn ($navigation) => $navigation->keys()->all() === ['index', 'history'])
            ->where('queryBuilderProps.index.elementGroups.state.elements', [
                'active'        => [__('Active'), 1],
                'discontinuing' => [__('Discontinuing'), 1],
                'discontinued'  => [__('Discontinued'), 1],
            ])
            ->has('index.data', 1)
            ->has('index.data.0.internal_code')
            ->where('queryBuilderProps.index.columns', fn ($columns) => collect($columns)->pluck('key')->contains('internal_code'))
            ->etc();
    });

    $this->get($route.'?tab=history')->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSupplierProducts')
            ->where('tabs.current', 'history')
            ->has('history')
            ->has('queryBuilderProps.history')
            ->etc();
    });
});

test('UI index supplier products in org supplier flags products the supplier no longer has', function () {
    $supplier = StoreSupplier::make()->action(
        parent: $this->group,
        modelData: Supplier::factory()->definition(),
    );
    $orgSupplier = $supplier->orgSuppliers()
        ->where('organisation_id', $this->organisation->id)
        ->firstOrFail();

    $codes = [];
    foreach ([true, false] as $isAvailable) {
        $supplierProductData = SupplierProduct::factory()->definition();
        data_set($supplierProductData, 'stock_id', $this->stock->id);
        data_set($supplierProductData, 'state', SupplierProductStateEnum::ACTIVE);

        $supplierProduct = StoreSupplierProduct::make()->action($supplier, $supplierProductData);
        UpdateSupplierProduct::make()->action($supplierProduct, ['is_available' => $isAvailable]);
        $codes[$supplierProduct->code] = $isAvailable ? 'available' : 'unavailable';
    }

    $this->get(route('grp.org.procurement.org_suppliers.show.supplier_products.index', [$this->organisation->slug, $orgSupplier->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('index.data', 2)
            ->where('index.data', fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [$row['code'] => $row['availability_status']])->all() == $codes)
            ->etc());
});

test('a supplier of another organisation opens on none of the supplier pages behind our address', function () {
    $otherOrganisation = Organisation::where('group_id', $this->orgSupplier->group_id)->where('code', 'supown')->first()
        ?? App\Actions\SysAdmin\Organisation\StoreOrganisation::make()->action(
            $this->orgSupplier->group,
            array_merge(Organisation::factory()->definition(), ['code' => 'supown', 'type' => App\Enums\SysAdmin\Organisation\OrganisationTypeEnum::SHOP])
        );
    $orgAgentId = $this->orgSupplier->org_agent_id;
    $this->orgSupplier->updateQuietly(['org_agent_id' => null]);

    $pages = ['edit', 'purchase_orders.index', 'stock_deliveries.index', 'shopping_list.index', 'shopping.dashboard', 'shopping.items.index', 'shopping.drafts.index'];
    foreach ($pages as $page) {
        $name = $page === 'edit' ? 'grp.org.procurement.org_suppliers.edit' : 'grp.org.procurement.org_suppliers.show.'.$page;
        expect($this->get(route($name, [$this->organisation->slug, $this->orgSupplier->slug]))->status())->toBe(200, "$page ours")
            ->and($this->get(route($name, [$otherOrganisation->slug, $this->orgSupplier->slug]))->status())->toBe(404, "$page theirs");
    }

    $this->post(route('grp.org.procurement.org_suppliers.show.shopping.suggest', [$otherOrganisation->slug, $this->orgSupplier->slug]), ['budget' => 100])->assertNotFound();
    $this->delete(route('grp.org.procurement.org_suppliers.show.shopping.misplaced.destroy', [$otherOrganisation->slug, $this->orgSupplier->slug]), ['bucket' => 'ok'])->assertNotFound();

    $this->orgSupplier->updateQuietly(['org_agent_id' => $orgAgentId]);
});

test('UI index stock deliveries in org supplier shows purchase order action', function () {
    $this->get(route('grp.org.procurement.org_suppliers.show.stock_deliveries.index', [
        $this->organisation->slug,
        $this->orgSupplier->slug,
    ]))->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDeliveries')
            ->where('pageHead.actions.0.label', __('Purchase Order'))
            ->where('pageHead.actions.0.route.name', 'grp.models.org-supplier.purchase-order.store')
            ->etc();
    });
});

test('UI show org supplier product', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_supplier_products.show', [$this->organisation->slug, $this->orgSupplierProduct->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/OrgSupplierProduct')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->orgSupplierProduct->supplierProduct->code)
                    ->where('actions', fn ($actions) => collect($actions)->filter()->contains(
                        fn (array $action) => $action['route']['name'] === 'grp.supply-chain.supplier_products.edit'
                            && $action['route']['parameters']['supplierProduct'] === $this->orgSupplierProduct->supplierProduct->slug
                    ))
                    ->etc()
            )
            ->has('tabs');
    });

    $showcase = GetOrgSupplierProductShowcase::run($this->orgSupplierProduct);
    expect($showcase['composition'])->toBeArray();
});

test('UI purchase orders in org supplier product show product quantity and amount', function () {
    $purchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'Product table test PO']),
        strict: false,
    );
    $purchaseOrderTransaction = StorePurchaseOrderTransaction::make()->action(
        $purchaseOrder,
        $this->orgSupplierProduct->supplierProduct->historicSupplierProduct,
        $this->orgStocks[0],
        [
            'quantity_ordered' => 17.5,
            'net_amount'       => 246.75,
        ],
    );
    $secondPurchaseOrderTransaction = StorePurchaseOrderTransaction::make()->action(
        $purchaseOrder,
        $this->orgSupplierProduct->supplierProduct->historicSupplierProduct,
        $this->orgStocks[0],
        [
            'quantity_ordered' => 2.5,
            'net_amount'       => 53.25,
        ],
    );

    $this->get(route('grp.org.procurement.org_supplier_products.show', [
        $this->organisation->slug,
        $this->orgSupplierProduct->slug,
        'tab' => 'purchase_orders',
    ]))->assertInertia(function (AssertableInertia $page) use ($purchaseOrder, $purchaseOrderTransaction, $secondPurchaseOrderTransaction) {
        $page
            ->component('Procurement/OrgSupplierProduct')
            ->where('queryBuilderProps.purchase_orders.columns', function ($columns) {
                $columnsByKey = $columns->keyBy('key');

                return $columnsByKey->has('reference')
                    && $columnsByKey->has('quantity_ordered')
                    && $columnsByKey->has('org_net_amount')
                    && ! $columnsByKey->has('number_current_purchase_order_transactions')
                    && ! $columnsByKey->has('org_total_cost');
            })
            ->where('purchase_orders.data', function ($rows) use ($purchaseOrder, $purchaseOrderTransaction, $secondPurchaseOrderTransaction) {
                $row = $rows->firstWhere('slug', $purchaseOrder->slug);

                return $row
                    && $row['reference'] === $purchaseOrder->reference
                    && (float) $row['quantity_ordered'] === (float) $purchaseOrderTransaction->quantity_ordered + (float) $secondPurchaseOrderTransaction->quantity_ordered
                    && (float) $row['org_net_amount'] === (float) $purchaseOrderTransaction->org_net_amount + (float) $secondPurchaseOrderTransaction->org_net_amount;
            })
            ->etc();
    });
});

test('UI edit org supplier product', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_supplier_products.edit', [$this->organisation->slug, $this->orgSupplierProduct->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->orgSupplierProduct->supplierProduct->code)
                    ->etc()
            )
            ->has('formData.args.updateRoute')
            ->where('formData.blueprint.0.fields.state.value', $this->orgSupplierProduct->fresh()->state)
            ->has('formData.blueprint.0.fields.state.options', 3);
    });
});

test('UI Index purchase orders', function () {
    $response = $this->get(route('grp.org.procurement.purchase_orders.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/PurchaseOrders')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('queryBuilderProps.default.elementGroups.attention.elements.unconfirmed_over_7_days')
            ->has('queryBuilderProps.default.elementGroups.attention.elements.unconfirmed_over_30_days')
            ->has('queryBuilderProps.default.elementGroups.attention.elements.past_expected_date');
    });

    [$orgSupplier] = createAgentOrgSupplierWithProduct($this);
    $overdue       = StorePurchaseOrder::make()->action($orgSupplier, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'Overdue attention PO']), strict: false);
    $overdue->forceFill([
        'agent_id'              => $this->agent->id,
        'date'                  => now()->addYear(),
        'state'                 => PurchaseOrderStateEnum::SUBMITTED,
        'submitted_at'          => now()->subDays(10),
        'estimated_received_at' => now()->subDay(),
    ])->saveQuietly();
    $draft = StorePurchaseOrder::make()->action($orgSupplier, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'Client draft PO']), strict: false);
    $draft->forceFill(['agent_id' => $this->agent->id, 'date' => now()->addYear()])->saveQuietly();

    $references = fn ($rows) => collect($rows)->pluck('reference');

    $this->get(route('grp.org.procurement.purchase_orders.index', [
        $this->organisation->slug,
        'elements' => ['attention' => 'unconfirmed_over_7_days,unconfirmed_over_30_days,past_expected_date'],
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Procurement/PurchaseOrders')
        ->where('data.data', fn ($rows) => $references($rows)->contains('Overdue attention PO')
            && !$references($rows)->contains('Client draft PO')
            && collect($rows)->every(fn ($row) => in_array($row['state'], ['submitted', 'confirmed'], true))));

    $this->get(route('grp.org.agent.purchase_orders.index', [$this->agent->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/PurchaseOrders')
            ->where('data.data', fn ($rows) => $references($rows)->contains('Overdue attention PO')
                && !$references($rows)->contains('Client draft PO')));
});

test('UI index purchase orders for supplier shows supplier-specific columns and row details', function () {
    $purchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'Supplier table test PO']),
        strict: false,
    );
    $this->orgSupplier->stats()->update([
        'number_purchase_orders_state_in_process'   => 11,
        'number_purchase_orders_state_submitted'    => 12,
        'number_purchase_orders_state_confirmed'    => 13,
        'number_purchase_orders_state_settled'      => 14,
        'number_purchase_orders_state_cancelled'    => 15,
        'number_purchase_orders_state_not_received' => 16,
    ]);

    $this->get(route('grp.org.procurement.org_suppliers.show.purchase_orders.index', [
        $this->organisation->slug,
        $this->orgSupplier->slug,
    ]))->assertInertia(function (AssertableInertia $page) use ($purchaseOrder) {
        $page
            ->component('Procurement/PurchaseOrders')
            ->where('queryBuilderProps.default.columns', function ($columns) {
                $columnsByKey = $columns->keyBy('key');

                return !$columnsByKey->has('parent_name')
                    && $columnsByKey->has('number_current_purchase_order_transactions')
                    && $columnsByKey->get('date')['align'] === 'right';
            })
            ->where('queryBuilderProps.default.elementGroups.state.elements', [
                'in_process'   => [__('In process'), 11],
                'submitted'    => [__('Submitted'), 12],
                'confirmed'    => [__('Agreed'), 13],
                'in_production' => [__('Making It Happen'), 0],
                'in_warehouse' => [__('In warehouse'), 0],
                'ready'        => [__('Ready to Roll'), 0],
                'handed_over'  => [__('Clean Hand Over'), 0],
                'arrived'      => [__('Homeward Bound'), 0],
                'settled'      => [__('Counted & Costed'), 14],
                'cancelled'    => [__('Cancelled'), 15],
                'not_received' => [__('Not Received'), 16],
            ])
            ->where('pageHead.actions.0.label', __('Purchase Order'))
            ->where('pageHead.actions.0.route.name', 'grp.models.org-supplier.purchase-order.store')
            ->where('data.data', function ($rows) use ($purchaseOrder) {
                $row = $rows->firstWhere('slug', $purchaseOrder->slug);

                return $row
                    && $row['state_label'] === PurchaseOrderStateEnum::labels()[$purchaseOrder->state->value]
                    && $row['number_current_purchase_order_transactions'] === $purchaseOrder->number_current_purchase_order_transactions;
            })
            ->etc();
    });
});

test('purchase orders search matches a reference from the middle and the supplier name', function () {
    $purchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'Equinox00162']),
        strict: false,
    );

    foreach (['00162', $purchaseOrder->parent_name] as $search) {
        $this->get(route('grp.org.procurement.purchase_orders.index', [
            $this->organisation->slug,
            'filter[global]' => $search,
        ]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => $rows->firstWhere('slug', $purchaseOrder->slug) !== null)
            ->etc());
    }
});

test('stock deliveries search matches a reference from the middle, the supplier name and the shipper reference', function () {
    $stockDelivery = $this->stockDelivery;
    $stockDelivery->update(['reference' => 'Equinox00161']);
    UpdateStockDelivery::make()->action($stockDelivery, ['shipper_reference' => 'JAK270062 (AWINDO-44 - SURABAYA)']);

    foreach (['00161', $stockDelivery->parent_name, 'JAK270062', '270062', 'awindo-44', 'surabaya'] as $search) {
        $this->get(route('grp.org.procurement.stock_deliveries.index', [
            $this->organisation->slug,
            'filter[global]' => $search,
        ]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => $rows->firstWhere('slug', $stockDelivery->slug) !== null)
            ->etc());
    }
});

test('stock deliveries list shows and searches the supplier company name', function () {
    $stockDelivery = StoreStockDelivery::make()->action($this->orgSupplier, [
        'reference' => 'CompanyName'.uniqid(),
        'date'      => date('Y-m-d'),
    ], strict: false);
    $this->orgSupplier->supplier->update(['company_name' => 'Quillmore Trading Ltd']);

    $this->get(route('grp.org.procurement.stock_deliveries.index', [
        $this->organisation->slug,
        'filter[global]' => 'Quillmore',
    ]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('data.data', fn ($rows) => $rows->firstWhere('slug', $stockDelivery->slug)['parent_name'] === 'Quillmore Trading Ltd')
        ->etc());
});

test('UI show purchase order', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $this->purchaseOrder->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/PurchaseOrder')
            ->where('data.data.is_partner', $this->purchaseOrder->parent_type === 'OrgPartner')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->purchaseOrder->reference)
                    ->etc()
            )
            ->has('tabs')
            ->has('box_stats')
            ->has('timelines')
            ->has('data');
    });
});

test('new purchase orders use the default warehouse address and show empty physical totals without warnings', function () {
    $address = Address::factory()->create([
        'group_id'       => $this->group->id,
        'address_line_1' => 'Default warehouse',
        'address_line_2' => 'One Example Road',
        'locality'       => 'Sheffield',
        'postal_code'    => 'S1 1AA',
    ]);

    $warehouse = $this->organisation->warehouses()->oldest('id')->first();

    if ($warehouse) {
        $warehouse->update(['address_id' => $address->id]);
    } else {
        Warehouse::factory()->create([
            'group_id'        => $this->group->id,
            'organisation_id' => $this->organisation->id,
            'address_id'      => $address->id,
        ]);
    }

    $purchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), [
            'reference' => 'PO-DEFAULT-WAREHOUSE-'.PurchaseOrder::max('id'),
            'data'      => [],
        ]),
        strict: false
    );

    expect(Arr::get($purchaseOrder->data, 'delivery_address'))->toBeNull();

    $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $purchaseOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/PurchaseOrder')
            ->where('box_stats.first_block.delivery.delivery_address', $address->formatted_address)
            ->where('box_stats.second_block.total_items', 0)
            ->where('box_stats.second_block.weight', 0)
            ->where('box_stats.second_block.volume', 0)
            ->where('box_stats.second_block.is_weight_partial', false)
            ->where('box_stats.second_block.is_volume_partial', false)
            ->missing('tabs.navigation.showcase')
            ->has('showcase.blueprint')
            ->etc());
});

test('an address without a country formats its lines instead of failing', function () {
    $address = new Address(['address_line_1' => '1 Example Road', 'locality' => 'Trnava', 'postal_code' => '917 01']);

    expect($address->formatted_address)->toBe("1 Example Road\nTrnava\n917 01")
        ->and($address->getHtml())->toBe("1 Example Road<br />\nTrnava<br />\n917 01")
        ->and((new Address())->formatted_address)->toBe('');
});

test('purchase order submit availability follows its submittable items', function () {
    $purchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), [
            'reference' => 'PO-SUBMIT-GUARD-'.PurchaseOrder::max('id'),
        ]),
        strict: false
    );

    try {
        UpdatePurchaseOrderStateToSubmitted::make()->action($purchaseOrder);
        $this->fail('An empty purchase order was submitted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('transactions');
    }

    expect($purchaseOrder->fresh()->state)->toBe(PurchaseOrderStateEnum::IN_PROCESS);

    $assertSubmitAction = function (PurchaseOrder $order, bool $expected): void {
        $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $order->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pageHead.actions', fn ($actions) => collect($actions)->contains(
                    fn ($action) => Arr::get($action, 'key') === 'submit_purchase_order'
                        && blank(Arr::get($action, 'disabled_reason')) === $expected
                ))
                ->etc());
    };

    $assertSubmitAction($purchaseOrder, false);

    $transaction = StorePurchaseOrderTransaction::make()->action(
        $purchaseOrder,
        $this->orgSupplierProduct->supplierProduct->historicSupplierProduct,
        $this->orgStocks[0],
        PurchaseOrderTransaction::factory()->definition()
    );

    $assertSubmitAction($purchaseOrder, true);

    $submittedPurchaseOrder = UpdatePurchaseOrderStateToSubmitted::make()->action($purchaseOrder);

    expect($submittedPurchaseOrder->state)->toBe(PurchaseOrderStateEnum::SUBMITTED)
        ->and($transaction->fresh()->state)->toBe(PurchaseOrderTransactionStateEnum::SUBMITTED);

    $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $submittedPurchaseOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.actions', fn ($actions) => !collect($actions)->contains(fn ($action) => Arr::get($action, 'key') === 'confirm_purchase_order')
                && collect($actions)->contains(fn ($action) => Arr::get($action, 'key') === 'undo_submit_purchase_order'
                    && Arr::get($action, 'route.name') === 'grp.models.purchase-order.undo-submit'))
            ->etc());

    $confirmRoute = route('grp.models.purchase-order.confirm', [
        'purchaseOrder' => $submittedPurchaseOrder->id,
    ]);

    $this->patchJson($confirmRoute, [
        'estimated_receiving_date' => 'not-a-date',
    ])->assertUnprocessable()->assertJsonValidationErrors('estimated_receiving_date');

    expect($submittedPurchaseOrder->fresh()->state)->toBe(PurchaseOrderStateEnum::SUBMITTED);

    $estimatedReceivingDate = now()->addWeeks(3)->toDateString();

    $this->patchJson($confirmRoute, [
        'estimated_receiving_date' => $estimatedReceivingDate,
    ])->assertSuccessful();

    expect($submittedPurchaseOrder->fresh()->state)->toBe(PurchaseOrderStateEnum::CONFIRMED)
        ->and(Arr::get($submittedPurchaseOrder->fresh()->data, 'estimated_receiving_date'))->toBe($estimatedReceivingDate);

    $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $submittedPurchaseOrder->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('delivery_items', 1)
            ->where('pageHead.actions', fn ($actions) => collect($actions)->contains(
                fn ($action) => Arr::get($action, 'key') === 'edit_estimated_delivery_date'
                    && Arr::get($action, 'estimated_receiving_date') === $estimatedReceivingDate
            ) && collect($actions)->contains(
                fn ($action) => Arr::get($action, 'key') === 'new_stock_delivery'
            ))
            ->etc());

    $changedEstimatedReceivingDate = now()->addWeeks(5)->toDateString();

    $this->patchJson(route('grp.models.purchase-order.update', [
        'purchaseOrder' => $submittedPurchaseOrder->id,
    ]), [
        'estimated_receiving_date' => $changedEstimatedReceivingDate,
    ])->assertSuccessful();

    expect(Arr::get($submittedPurchaseOrder->fresh()->data, 'estimated_receiving_date'))
        ->toBe($changedEstimatedReceivingDate);

    $cancelledPurchaseOrder = StorePurchaseOrder::make()->action(
        $this->orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), [
            'reference' => 'PO-CANCELLED-SUBMIT-GUARD-'.PurchaseOrder::max('id'),
        ]),
        strict: false
    );

    $cancelledTransaction = StorePurchaseOrderTransaction::make()->action(
        $cancelledPurchaseOrder,
        $this->orgSupplierProduct->supplierProduct->historicSupplierProduct,
        $this->orgStocks[0],
        PurchaseOrderTransaction::factory()->definition()
    );

    $cancelledTransaction->update(['state' => PurchaseOrderTransactionStateEnum::CANCELLED]);

    $assertSubmitAction($cancelledPurchaseOrder, false);

    expect(fn () => UpdatePurchaseOrderStateToSubmitted::make()->action($cancelledPurchaseOrder))
        ->toThrow(ValidationException::class);
});
test('without a live exchange rate the latest stored one is used, never a rate of 1', function () {
    $pound = Currency::where('code', 'GBP')->firstOrFail();
    $euro  = Currency::where('code', 'EUR')->firstOrFail();
    Cache::forget('current-currency-exchange:GBP-EUR');
    FetchCurrencyExchange::shouldRun()->andThrow(new Exception('provider down'));

    CurrencyExchange::updateOrCreate(['currency_id' => $euro->id, 'date' => '2001-01-02'], ['exchange' => 1.1]);
    CurrencyExchange::updateOrCreate(['currency_id' => $euro->id, 'date' => '2001-01-03'], ['exchange' => 1.2]);

    expect(GetCurrencyExchange::run($pound, $euro))->toBe(CurrencyExchange::where('currency_id', $euro->id)->latest('date')->value('exchange') / 1.0)
        ->and(GetCurrencyExchange::run($pound, $euro))->not->toBe(1.0);

    Cache::forget('current-currency-exchange:GBP-EUR');
});

test('a currency pair once asked for is kept warm, so pages stop waiting for the provider', function () {
    $pound = Currency::where('code', 'GBP')->firstOrFail();
    $euro  = Currency::where('code', 'EUR')->firstOrFail();
    Cache::forget('current-currency-exchange:GBP-EUR');
    FetchCurrencyExchange::shouldRun()->times(2)->andReturn(['status' => 'success', 'exchange' => 1.15, 'source' => 'CB'], ['status' => 'success', 'exchange' => 1.17, 'source' => 'CB']);

    expect(GetCurrencyExchange::run($pound, $euro))->toBe(1.15)
        ->and(Cache::get(WarmCurrencyExchanges::PAIRS_KEY))->toContain('GBP-EUR');

    Cache::forever(WarmCurrencyExchanges::PAIRS_KEY, ['GBP-EUR']);

    expect(WarmCurrencyExchanges::run())->toBe(['GBP-EUR' => 1.17])
        ->and(GetCurrencyExchange::run($pound, $euro))->toBe(1.17);

    Cache::forget('current-currency-exchange:GBP-EUR');
    Cache::forget(WarmCurrencyExchanges::PAIRS_KEY);
});
test('UI get section route index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.procurement.dashboard', [
        'organisation' => $this->organisation->slug
    ]);
    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->organisation_id)->toBe($this->organisation->id)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_PROCUREMENT->value)
        ->and($sectionScope->model_slug)->toBe($this->organisation->slug);
});

test('UI Index stock deliveries', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.stock_deliveries.index', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDeliveries')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Stock Deliveries')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index stock deliveries shows the expected received date', function () {
    $stockDelivery = StoreStockDelivery::make()->action(
        $this->orgAgent,
        [
            'reference'   => 'EXPECTED-DATE-1',
            'date'        => date('Y-m-d'),
            'currency_id' => $this->organisation->currency_id,
        ],
        strict: false,
    );
    UpdateStockDelivery::make()->action($stockDelivery, ['estimated_receiving_date' => '2026-10-15']);

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.stock_deliveries.index', [$this->organisation->slug]).'?sort=estimated_receiving_date');

    $data = $response->viewData('page')['props']['data'];
    $row  = collect($data['data'] ?? $data)->firstWhere('id', $stockDelivery->id);
    expect($row['estimated_receiving_date'])->toBe('2026-10-15')
        ->and($row['parent_type'])->toBe('OrgAgent')
        ->and($row['parent_route_key'])->toBe($this->orgAgent->slug);
});

test('UI Index stock deliveries counts the items that have never been in stock', function () {
    $stockDelivery = StoreStockDelivery::make()->action(
        $this->orgAgent,
        [
            'reference'   => 'NEW-ITEMS-1',
            'date'        => date('Y-m-d'),
            'currency_id' => $this->organisation->currency_id,
        ],
        strict: false,
    );
    [$newOrgStock, $stockedOrgStock, $cancelledNewOrgStock] = OrgStock::where('organisation_id', $this->organisation->id)->limit(3)->get();
    $newOrgStock->update(['has_been_in_warehouse' => false]);
    $stockedOrgStock->update(['has_been_in_warehouse' => true]);
    $cancelledNewOrgStock->update(['has_been_in_warehouse' => false]);
    StoreStockDeliveryItem::make()->action($stockDelivery, null, $newOrgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::DISPATCHED], strict: false);
    StoreStockDeliveryItem::make()->action($stockDelivery, null, $stockedOrgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::DISPATCHED], strict: false);
    StoreStockDeliveryItem::make()->action($stockDelivery, null, $cancelledNewOrgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::CANCELLED], strict: false);

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.stock_deliveries.index', [$this->organisation->slug]).'?filter[global]=NEW-ITEMS-1');

    $data = $response->viewData('page')['props']['data'];
    $row  = collect($data['data'] ?? $data)->firstWhere('id', $stockDelivery->id);
    expect($row['number_new_org_stocks'])->toBe(1);

    $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('box_stats.second_block.total_new_org_stocks', 1)->etc());

    $isNewByOrgStock = collect(IndexStockDeliveryItems::run($stockDelivery)->items())
        ->mapWithKeys(fn (StockDeliveryItem $item) => [$item->org_stock_id => StockDeliveryItemResource::make($item)->toArray(request())['is_new_org_stock']]);
    expect($isNewByOrgStock[$newOrgStock->id])->toBeTrue()
        ->and($isNewByOrgStock[$stockedOrgStock->id])->toBeFalse();
});

test('UI Index org agent stock deliveries shows deliveries with empty between filter', function () {
    $agentStockDelivery = StoreStockDelivery::make()->action(
        $this->orgAgent,
        [
            'reference'   => 'AGENT-DELIVERY-1',
            'date'        => date('Y-m-d'),
            'currency_id' => $this->organisation->currency_id,
        ],
        strict: false,
    );

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_agents.show.stock-deliveries.index', [$this->organisation->slug, $this->orgAgent->slug]).'?between[date]=');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDeliveries')
            ->has('data');
    });

    $data        = $response->viewData('page')['props']['data'];
    $deliveryIds = collect($data['data'] ?? $data)->pluck('id');
    expect($deliveryIds->contains($agentStockDelivery->id))->toBeTrue();

    expect($this->orgAgent->stats->refresh()->number_stock_deliveries)->toBeGreaterThanOrEqual(1);
});

test('UI Index org agent stock deliveries shows container columns and state counts', function () {
    StoreStockDelivery::make()->action(
        $this->orgAgent,
        [
            'reference'   => 'AGENT-DELIVERY-2',
            'date'        => date('Y-m-d'),
            'currency_id' => $this->organisation->currency_id,
        ],
        strict: false,
    );

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_agents.show.stock-deliveries.index', [$this->organisation->slug, $this->orgAgent->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDeliveries')
            ->has('data');
    });

    $data  = $response->viewData('page')['props']['data'];
    $items = collect($data['data'] ?? $data);
    expect($items->first())->toHaveKeys(['items', 'cbm', 'gross_weight', 'amount', 'state_label']);

    $reflection      = new ReflectionMethod(IndexStockDeliveries::class, 'getElementGroups');
    $reflection->setAccessible(true);
    $indexAction      = IndexStockDeliveries::make();
    $parentReflection = new ReflectionProperty(IndexStockDeliveries::class, 'parent');
    $parentReflection->setAccessible(true);
    $parentReflection->setValue($indexAction, $this->orgAgent);

    $stateElements = $reflection->invoke($indexAction)['state']['elements'];
    expect(collect($stateElements)->pluck(1)->sum())->toBeGreaterThanOrEqual(1);
});

test('stock delivery tab counts follow the other selected filters, so In process matches the supplier list (HELP-4086)', function () {
    $this->withoutVite();
    $warehouse = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    allowGoodsInOn($warehouse, $this->adminGuest->getUser());

    $expectedCount = fn (string $column, string $value, string $otherColumn, string $otherValue) => StockDelivery::where('organisation_id', $this->organisation->id)
        ->where($column, $value)->where($otherColumn, $otherValue)->count();

    $elements = $this->get(route('grp.org.warehouses.show.incoming.stock_deliveries.index', [$this->organisation->slug, $warehouse->slug]).'?elements[source]=OrgSupplier&elements[state]=in_process')
        ->assertOk()
        ->viewData('page')['props']['queryBuilderProps']['default']['elementGroups'];

    expect($elements['state']['elements']['in_process'][1])->toBe($expectedCount('state', 'in_process', 'parent_type', 'OrgSupplier'))
        ->and($elements['state']['elements']['dispatched'][1])->toBe($expectedCount('state', 'dispatched', 'parent_type', 'OrgSupplier'))
        ->and($elements['source']['elements']['OrgAgent'][1])->toBe($expectedCount('parent_type', 'OrgAgent', 'state', 'in_process'));
});

test('UI create stock delivery', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.procurement.stock_deliveries.create', [$this->organisation->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has('formData')
            ->has('pageHead')
            ->has('breadcrumbs', 4);
    });
});

test('UI show stock delivery', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $this->stockDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->stockDelivery->reference)
                    ->etc()
            )
            ->has(
                'tabs',
                fn (AssertableInertia $page) => $page
                    ->where('current', StockDeliveryTabsEnum::ITEMS->value)
                    ->etc()
            )
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value)
            ->has('queryBuilderProps.items.columns', 7)
            ->where('queryBuilderProps.items.columns.0.key', 'code')
            ->where('queryBuilderProps.items.columns.3.key', 'volume')
            ->where('queryBuilderProps.items.columns.4.key', 'unit_price')
            ->has(
                'queryBuilderProps.items.columns.6',
                fn (AssertableInertia $page) => $page
                    ->where('key', 'actions')
                    ->where('align', 'right')
                    ->etc()
            );
    });
});

test('UI show stock delivery pending and done item tabs', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PENDING-DONE-TABS', [10, 10]);
    $items         = $stockDelivery->items()->orderBy('id')->get();

    UpdateStateToConfirmedStockDeliveryItem::make()->action($items[0]);

    $warehouse      = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    allowGoodsInOn($warehouse, $this->adminGuest->getUser());
    $procurementUrl = route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]);
    $goodsInUrl     = route('grp.org.warehouses.show.incoming.stock_deliveries.show', [$this->organisation->slug, $warehouse->slug, $stockDelivery->slug]);

    $this->withoutExceptionHandling();
    $this->withoutVite();

    $this->get($procurementUrl)->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDelivery')
            ->has('costing.checklist')
            ->where('tabs.current', StockDeliveryTabsEnum::ITEMS->value)
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::ITEMS->value)
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::PENDING_ITEMS->value)
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::DONE_ITEMS->value);
    });

    $this->get($procurementUrl.'?tab='.StockDeliveryTabsEnum::PENDING_ITEMS->value)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tabs.current', StockDeliveryTabsEnum::ITEMS->value));

    $this->get($goodsInUrl)->assertInertia(function (AssertableInertia $page) use ($stockDelivery) {
        $page
            ->component('Procurement/StockDelivery')
            ->where('tabs.current', StockDeliveryTabsEnum::PENDING_ITEMS->value)
            ->where('pageHead.edit', false)
            ->where('costing', null)
            ->where('invoice_costing', [])
            ->where('invoice_differences', null)
            ->where('service_invoices', null)
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::PENDING_ITEMS->value)
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::DONE_ITEMS->value)
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::ITEMS->value)
            ->missing('tabs.navigation.showcase')
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value)
            ->has(StockDeliveryTabsEnum::PENDING_ITEMS->value.'.data', 2);
    });

    $items[0]->update(['unit_quantity_checked' => $items[0]->unit_quantity + 2, 'checked_at' => now()]);
    $this->get($goodsInUrl.'?pending_items_elements[quantity]=over,under')->assertInertia(function (AssertableInertia $page) use ($items) {
        $page
            ->where('queryBuilderProps.'.StockDeliveryTabsEnum::PENDING_ITEMS->value.'.elementGroups.quantity.elements.over.1', 1)
            ->where('queryBuilderProps.'.StockDeliveryTabsEnum::PENDING_ITEMS->value.'.elementGroups.quantity.elements.not_checked.1', 1)
            ->has(StockDeliveryTabsEnum::PENDING_ITEMS->value.'.data', 1)
            ->where(StockDeliveryTabsEnum::PENDING_ITEMS->value.'.data.0.id', $items[0]->id);
    });

    $pendingState = $items[0]->state;
    $items[0]->update(['state' => StockDeliveryItemStateEnum::PLACED]);
    $this->get($goodsInUrl.'?pending_items_elements[quantity]=over')->assertInertia(function (AssertableInertia $page) {
        $page
            ->where('queryBuilderProps.'.StockDeliveryTabsEnum::PENDING_ITEMS->value.'.elementGroups.quantity.elements.over.1', 0)
            ->has(StockDeliveryTabsEnum::PENDING_ITEMS->value.'.data', 0);
    });
    $items[0]->update(['state' => $pendingState]);

    $goodsInClerk = User::factory()->create(['group_id' => $warehouse->group_id]);
    $goodsInClerk->assignRole(RolesEnum::getRoleName(RolesEnum::GOODS_IN_CLERK->value, $warehouse));
    $this->actingAs($goodsInClerk)->get($goodsInUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('costing', null));
    $this->actingAs($this->adminGuest->getUser());

    $this->withExceptionHandling();
    $this->get($goodsInUrl.'?tab='.StockDeliveryTabsEnum::ITEMS->value)->assertNotFound();
    $this->withoutExceptionHandling();

    $doneResponse = $this->get($goodsInUrl.'?tab='.StockDeliveryTabsEnum::DONE_ITEMS->value);
    $doneResponse->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDelivery')
            ->has(StockDeliveryTabsEnum::DONE_ITEMS->value.'.data', 0);
    });
});

test('UI stock delivery items offer a search over every warehouse location', function () {
    $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    $stockDelivery = createStockDeliveryWithItems($this, 'SEARCH-ANY-LOCATION', [10]);

    $this->withoutExceptionHandling();
    $this->withoutVite();
    $response = $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]).'?tab='.StockDeliveryTabsEnum::ITEMS->value);

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDelivery')
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.searchLocationsRoute.name', 'grp.org.warehouses.show.infrastructure.locations.index.excluded_in_org_stock');
    });
});

test('UI stock delivery items tab does not query per row', function () {
    $this->withoutExceptionHandling();
    $this->withoutVite();

    $countQueries = function (StockDelivery $stockDelivery): int {
        $url = route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]).'?tab='.StockDeliveryTabsEnum::ITEMS->value;
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $oneItem    = $countQueries(createStockDeliveryWithItems($this, 'NO-N-PLUS-ONE-1', [10]));
    $threeItems = $countQueries(createStockDeliveryWithItems($this, 'NO-N-PLUS-ONE-3', [10, 10, 10]));

    expect($threeItems - $oneItem)->toBeLessThan(2);
});

test('UI stock delivery items without a supplier product sort by the SKO code', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'SORT-BY-SKO-CODE', [10, 10]);
    $stockDelivery->items()->update(['supplier_product_id' => null]);
    $skoCodes = $stockDelivery->items()->with('orgStock')->get()->pluck('orgStock.code')->sort()->values();

    $this->withoutExceptionHandling();
    $this->withoutVite();
    $url = route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]).'?tab='.StockDeliveryTabsEnum::ITEMS->value;

    $this->get($url.'&items_sort=code')->assertInertia(
        fn (AssertableInertia $page) => $page->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.code', $skoCodes->first())
    );
    $this->get($url.'&items_sort=-code')->assertInertia(
        fn (AssertableInertia $page) => $page->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.code', $skoCodes->last())
    );
});

test('UI placed stock delivery costing tab shows every item on one page', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'COSTING-ONE-PAGE', [10, 10]);
    $stockDelivery->update(['state' => StockDeliveryStateEnum::PLACED]);

    $this->withoutExceptionHandling();
    $this->withoutVite();
    $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]).'?tab='.StockDeliveryTabsEnum::ITEMS->value)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.meta.per_page', config('ui.table.max_records_per_page'))
            ->has(StockDeliveryTabsEnum::ITEMS->value.'.data.0.updateCostRoute')
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.unit_quantity', fn ($unitQuantity) => (float) $unitQuantity === 10.0)
            ->has(StockDeliveryTabsEnum::ITEMS->value.'.data.0.cost_per_sko_org'));
});

test('goods in workers book in stock deliveries and only goods in supervisors unmark them as received', function () {
    $warehouse = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    setPermissionsTeamId($warehouse->group_id);
    \App\Actions\Inventory\Warehouse\SeedWarehousePermissions::run($warehouse);

    $stockDelivery     = createStockDeliveryWithItems($this, 'GOODS-IN-BOOK-IN', [10]);
    $stockDeliveryItem = $stockDelivery->items()->firstOrFail();
    $this->withoutVite();

    $worker = User::factory()->create(['group_id' => $warehouse->group_id]);
    $worker->assignRole(RolesEnum::getRoleName(RolesEnum::GOODS_IN_CLERK->value, $warehouse));
    $supervisor = User::factory()->create(['group_id' => $warehouse->group_id]);
    $supervisor->assignRole(RolesEnum::getRoleName(RolesEnum::GOODS_IN_SUPERVISOR->value, $warehouse));

    $showRoute   = route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]);
    $actionKeys  = fn (User $user) => $this->actingAs($user)->get($showRoute)->assertOk()->viewData('page')['props']['pageHead']['actions'];
    $keys        = fn (array $actions) => collect($actions)->pluck('key')->filter()->values()->all();

    $this->actingAs($worker)
        ->get(route('grp.org.warehouses.show.incoming.stock_deliveries.index', [$this->organisation->slug, $warehouse->slug]))
        ->assertOk();

    expect($keys($actionKeys($worker)))->toBe(['receive_stock_delivery', 'documents']);

    $documentRouteParameters = [$this->organisation->slug, $stockDelivery->slug];
    $this->actingAs($worker)->get(route('grp.org.procurement.stock_deliveries.pdf', $documentRouteParameters))->assertOk();
    $this->actingAs($worker)->get(route('grp.org.procurement.stock_deliveries.csv', $documentRouteParameters))->assertOk();
    $this->actingAs(User::factory()->create(['group_id' => $warehouse->group_id]))->get(route('grp.org.procurement.stock_deliveries.pdf', $documentRouteParameters))->assertForbidden();

    $this->actingAs($worker)->patch(route('grp.models.stock-delivery.receive', $stockDelivery->id), ['reason' => 'Invoice not sent yet'])->assertRedirect();
    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::RECEIVED)
        ->and($keys($actionKeys($worker)))->toBe(['book_in_link', 'documents'])
        ->and($keys($actionKeys($supervisor)))->toBe(['book_in_link', 'unreceive_stock_delivery', 'documents']);

    $this->actingAs($worker)->patch(route('grp.models.stock-delivery.unreceive', $stockDelivery->id))->assertForbidden();
    $this->actingAs($supervisor)->patch(route('grp.models.stock-delivery.unreceive', $stockDelivery->id))->assertRedirect();
    expect($stockDelivery->refresh()->state)->not->toBe(StockDeliveryStateEnum::RECEIVED);

    $this->actingAs($worker)->patch(route('grp.models.stock-delivery.receive', $stockDelivery->id), ['reason' => 'Invoice not sent yet'])->assertRedirect();
    $checkResponse = $this->actingAs($worker)->patch(route('grp.models.stock-delivery-item.set-checked', $stockDeliveryItem->id), ['unit_quantity_checked' => 10]);
    expect($checkResponse->status())->not->toBe(403)
        ->and($stockDeliveryItem->refresh()->state)->toBe(StockDeliveryItemStateEnum::CHECKED);

    actingAs($this->adminGuest->getUser());
});

test('payments to an agent carry their method and bank statement, and the agent staff record theirs and pay deposits too (HELP-3872)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-PAY-'.Str::random(6), [10]);
    $stockDelivery->updateQuietly(['agent_id' => $this->agent->id]);
    $statement  = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name.' '.Str::random(12));
    $storeRoute = route('grp.models.stock-delivery.agent_payment.store', $stockDelivery->id);

    $this->post($storeRoute, ['date' => date('Y-m-d'), 'amount' => 80, 'method' => 'bank_transfer'])->assertSessionHasErrors('bank_statement');
    $this->post($storeRoute, ['date' => date('Y-m-d'), 'amount' => 80, 'bank_statement' => $statement('a.pdf')])->assertSessionHasErrors('method');
    $this->post($storeRoute, ['date' => date('Y-m-d'), 'amount' => 80, 'method' => 'bank_transfer', 'reference' => 'TT-80', 'bank_statement' => $statement('a.pdf')])
        ->assertRedirect()->assertSessionHasNoErrors();

    $organisationPayment = $stockDelivery->agentPayments()->latest('id')->firstOrFail();
    expect($organisationPayment->method->value)->toBe('bank_transfer')
        ->and($organisationPayment->media_id)->not->toBeNull()
        ->and($stockDelivery->attachments()->wherePivot('scope', 'Bank statement')->count())->toBe(1);

    setPermissionsTeamId($this->group->id);
    $agentClerk = agentPaymentsClerk($this->agent->organisation);
    expect($agentClerk->authTo("procurement.{$this->organisation->id}.edit"))->toBeFalse();
    actingAs($agentClerk);

    $this->post($storeRoute, ['date' => date('Y-m-d'), 'amount' => 20, 'method' => 'cash'])->assertRedirect()->assertSessionHasNoErrors();
    $agentPayment = $stockDelivery->agentPayments()->latest('id')->firstOrFail();
    expect($agentPayment->created_by)->toBe($agentClerk->id);

    $panel = \App\Actions\SupplyChain\AgentInvoice\UI\GetAgentContainerInvoiceData::run($this->agent->organisation, $stockDelivery->refresh());
    $rows  = collect($panel['payments'])->keyBy('id');
    expect($panel['payment_store_route'])->not->toBeNull()
        ->and($rows[$organisationPayment->id]['method'])->toBe('Bank transfer')
        ->and($rows[$organisationPayment->id]['bank_statement'])->not->toBeNull()
        ->and($rows[$organisationPayment->id]['delete_route'])->toBeNull()
        ->and($rows[$agentPayment->id]['delete_route'])->not->toBeNull();

    $this->delete(route('grp.models.agent_payment.delete', $organisationPayment->id))->assertForbidden();
    $this->delete(route('grp.models.agent_payment.delete', $agentPayment->id))->assertRedirect();
    expect($stockDelivery->agentPayments()->pluck('id')->all())->toBe([$organisationPayment->id]);

    [$orgSupplier] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = StorePurchaseOrder::make()->action(
        $orgSupplier,
        array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'AGENT-DEP-'.uniqid()]),
        strict: false
    );
    $purchaseOrder->update(['state' => PurchaseOrderStateEnum::SUBMITTED, 'cost_items' => 500, 'cost_total' => 500]);
    expect($purchaseOrder->isAgentOrder())->toBeTrue();

    $this->post(route('grp.models.purchase-order.payment.confirm', $purchaseOrder->id), ['amount' => 500, 'paid_at' => date('Y-m-d'), 'method' => 'bank_transfer', 'bank_statement' => $statement('dep.pdf')])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($purchaseOrder->refresh()->deposit_paid_by_id)->toBe($agentClerk->id);

    actingAs($this->adminGuest->getUser());
});

test('the agent keeps each client\'s money in a ledger: transfers in, supplier payments and expenses out, and the wallet balance worked out from them (HELP-4097)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-LEDGER-'.Str::random(6), [10]);
    $stockDelivery->updateQuietly(['agent_id' => $this->agent->id]);
    [$orgSupplier] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'AGENT-LEDGER-'.uniqid()]), strict: false);
    $purchaseOrder->update(['state' => PurchaseOrderStateEnum::SUBMITTED]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentPaymentsClerk($this->agent->organisation));

    $ledger     = route('grp.org.agent.accounting.ledger.index', $this->agent->organisation->slug);
    $walletOf   = fn () => collect($this->get($ledger)->assertOk()->viewData('page')['props']['wallets'])
        ->first(fn (array $wallet) => $wallet['organisation_id'] === $this->organisation->id && $wallet['currency_code'] === $this->agent->organisation->currency->code)
        ?? ['received' => 0, 'paid' => 0, 'balance' => 0];
    $before     = $walletOf();
    $storeRoute = route('grp.models.agent.ledger_entry.store', $this->agent->id);
    $entry      = ['organisation_id' => $this->organisation->id, 'date' => date('Y-m-d')];

    $this->post($storeRoute, $entry + ['type' => 'transfer_received', 'amount' => 10000, 'original_amount' => 1300, 'reference' => 'TT-LEDGER'])->assertSessionHasNoErrors();
    $this->post($storeRoute, $entry + ['type' => 'supplier_deposit', 'amount' => 3000])->assertSessionHasErrors('purchase_order_id');
    $receipt    = fn () => \Illuminate\Http\UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf');
    $this->post($storeRoute, $entry + ['type' => 'supplier_deposit', 'amount' => 3000, 'purchase_order_id' => $purchaseOrder->id, 'receipt' => $receipt()])->assertSessionHasNoErrors();
    $this->post($storeRoute, $entry + ['type' => 'packaging', 'amount' => 500, 'stock_delivery_id' => $stockDelivery->id, 'notes' => 'Hang tags', 'receipt' => $receipt()])->assertSessionHasNoErrors();
    $this->post($storeRoute, ['organisation_id' => $this->agent->organisation_id, 'date' => date('Y-m-d'), 'type' => 'packaging', 'amount' => 1])->assertSessionHasErrors('organisation_id');
    $this->post($storeRoute, $entry + ['type' => 'packaging', 'amount' => 5, 'org_stock_id' => $this->orgStocks[1]->id])->assertSessionHasErrors('org_stock_id');
    $this->post($storeRoute, $entry + ['type' => 'inspection', 'amount' => 40, 'reference' => 'INSP-'.Str::random(6), 'receipt' => $receipt()])->assertSessionHasNoErrors();
    $inspection = AgentPayment::where('agent_id', $this->agent->id)->where('type', AgentPaymentTypeEnum::INSPECTION)->latest('id')->firstOrFail();

    $transfer = AgentPayment::where('agent_id', $this->agent->id)->where('reference', 'TT-LEDGER')->latest('id')->firstOrFail();
    $deposit  = AgentPayment::where('purchase_order_id', $purchaseOrder->id)->firstOrFail();
    expect((float) $transfer->original_amount)->toBe(1300.0)
        ->and($transfer->original_currency_id)->toBe($this->organisation->currency_id)
        ->and($transfer->currency_id)->toBe($this->agent->organisation->currency_id)
        ->and($deposit->supplier_id)->toBe($purchaseOrder->supplier_id)
        ->and($stockDelivery->agentPayments()->count())->toBe(0)
        ->and($stockDelivery->agentLedgerEntries()->count())->toBe(1);

    $after = $walletOf();
    expect($after['received'] - $before['received'])->toEqual(10000)
        ->and($after['paid'] - $before['paid'])->toEqual(3540)
        ->and($after['balance'] - $before['balance'])->toEqual(6460);

    $unallocated = collect($this->get($ledger.'?elements[unallocated]=unallocated&filter[global]='.$inspection->reference)->viewData('page')['props']['data']['data']);
    expect($unallocated->pluck('id')->all())->toBe([$inspection->id]);

    $this->get($ledger.'?filter[global]=TT-LEDGER')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Procurement/AgentLedger')
        ->where('data.data.0.money_in', fn ($amount) => (float) $amount === 10000.0)
        ->where('data.data.0.delete_route.name', 'grp.models.agent_payment.delete'));

    actingAs($this->adminGuest->getUser());
});

test('an agent\'s Excel balance sheet comes into the ledger as opening lines plus one line per row, with the rows to review flagged, only when applied, and can be imported again while untouched (HELP-4097, INI-234)', function () {
    $orgAgent      = createFreshOrgAgent($this);
    $agent         = $orgAgent->agent;
    $orderNumber   = (string) random_int(100000, 999999);
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, []);
    StorePurchaseOrderTransaction::make()->action($purchaseOrder, $orgSupplierProduct->supplierProduct->historicSupplierProduct, $this->orgStocks[0], array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 3]));
    $purchaseOrder->update(['agent_order_reference' => "LEDGER-$orderNumber", 'date' => '2026-01-20']);
    $newOrderNumber   = (string) random_int(100000, 999999);
    [$newOrgSupplier, $newOrgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $newPurchaseOrder = StorePurchaseOrder::make()->action($newOrgSupplier, []);
    StorePurchaseOrderTransaction::make()->action($newPurchaseOrder, $newOrgSupplierProduct->supplierProduct->historicSupplierProduct, $this->orgStocks[1], array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 2]));
    $newPurchaseOrder->update(['reference' => "LEDGER-$newOrderNumber"]);
    $containerNumber = random_int(100000, 999999);
    $mainContainer   = createStockDeliveryWithItems($this, 'LEDGER-MAIN-'.Str::random(6), [10, 4]);
    $mainContainer->updateQuietly(['agent_id' => $agent->id, 'reference' => "AWChina-{$containerNumber}_UK (40HC)", 'number_stock_delivery_items' => 2]);
    $extraContainer = createStockDeliveryWithItems($this, 'LEDGER-EXTRA-'.Str::random(6), [1]);
    $extraContainer->updateQuietly(['agent_id' => $agent->id, 'reference' => "AWChina-$containerNumber-FGDB", 'number_stock_delivery_items' => 1]);
    $datedOrderNumber = (string) random_int(100000, 999999);
    [$datedOrgSupplier, $datedOrgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $datedPurchaseOrder = StorePurchaseOrder::make()->action($datedOrgSupplier, []);
    StorePurchaseOrderTransaction::make()->action($datedPurchaseOrder, $datedOrgSupplierProduct->supplierProduct->historicSupplierProduct, $this->orgStocks[2], array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 1]));
    $datedPurchaseOrder->update(['reference' => "LEDGER-$datedOrderNumber (21.08.2026)"]);

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $balance     = $spreadsheet->getActiveSheet()->setTitle('Balance');
    $balance->setCellValue('D4', 3360);
    $balance->fromArray([
        [null, 1000, null, 'Notes / Exchange rate', null, null, null, null, null, null],
        ['2025-12-05', null, 400, 'payment to shop', null, null, null, null, 'OLD', '12'],
        ['2026-02-01', 5000, null, 'Notes / Exchange rate', null, null, null, 'TT-5000', null, null],
        ['2026-02-03', null, 1200, 'payment to shop', null, null, null, null, $this->orgStocks[0]->code, $orderNumber],
        ['2026-02-04', null, 300, 'payment to shop', null, null, null, null, 'ZZZ-NONE', $orderNumber],
        [null, null, 200, 'Hang tags', 1, 200, null, null, null, null],
        ['2026-02-05', null, 100, 'inland charge -999999', null, null, 100, null, null, null],
        ['2026-02-06', null, 50, 'Taxi to the factory', null, null, 50, null, null, null],
        ['2026-02-07', null, 70, 'payment to shop', null, null, null, null, $this->orgStocks[0]->code, '777'],
        ['2026-02-08', null, 30, 'payment to shop', null, null, null, null, $this->orgStocks[1]->code, $newOrderNumber],
        ['2026-02-09', null, 80, 'Electricity charges', null, 80, null, null, null, null],
        ['2026-02-09', null, 60, 'Inspection report', null, 60, null, null, null, null],
        ['2026-02-09', null, 40, 'Mould for the logo', null, null, 40, null, null, null],
        ['2026-02-10', null, 75, "CONTAINER LOADING-$containerNumber", null, null, 75, null, null, null],
        ['2099-01-01', null, 20, 'AWPSP CAR', null, 20, null, null, null, null],
        ['2026-02-11', null, 15, 'payment to shop', null, null, null, null, $this->orgStocks[2]->code, $datedOrderNumber],
    ], null, 'A7');
    $fund = $spreadsheet->createSheet()->setTitle('AW Fund');
    $fund->fromArray([['2026-01-30', 650, 'EURO', null, null, 5000]], null, 'A5');
    $path = tempnam(sys_get_temp_dir(), 'ledger').'.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

    $import = fn (bool $apply, bool $replace = false) => ImportAgentLedgerExcel::make()->handle($agent, $this->organisation, $path, Carbon::parse('2026-01-01'), 'LEDGER-#', $apply, $replace);

    $dryRun = $import(false);
    expect(AgentPayment::where('agent_id', $agent->id)->count())->toBe(0)
        ->and($dryRun['rows'])->toBe(16)
        ->and($dryRun['opening'])->toBe(['received' => 1000.0, 'paid' => 400.0])
        ->and($dryRun['balance'])->toBe(3360.0)
        ->and($dryRun['excel_balance'])->toBe(3360.0);

    $import(true);
    $manual = StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $this->organisation->id, 'date' => date('Y-m-d'), 'type' => 'other_expense', 'amount' => 5, 'notes' => 'Kept on re-import']);
    $import(true, true);
    $ledgerLines = fn () => AgentPayment::where('agent_id', $agent->id)->where('organisation_id', $this->organisation->id)->where('data->source', ImportAgentLedgerExcel::SOURCE)->get()
        ->keyBy(fn (AgentPayment $line) => $line->data['row'] ?? ($line->type->isMoneyIn() ? 'opening_in' : 'opening_out'));
    $lines = $ledgerLines();

    expect($lines)->toHaveCount(16)
        ->and(AgentPayment::whereKey($manual->id)->exists())->toBeTrue()
        ->and(AgentPayment::onlyTrashed()->where('agent_id', $agent->id)->whereNotNull('data->replaced_at')->count())->toBe(16)
        ->and($lines[22]->purchase_order_id)->toBe($datedPurchaseOrder->id)
        ->and($lines[22]->data)->not->toHaveKey('linked_by')
        ->and((float) $lines['opening_in']->amount)->toBe(1000.0)
        ->and($lines['opening_in']->date->toDateString())->toBe('2025-12-31')
        ->and((float) $lines[9]->original_amount)->toBe(650.0)
        ->and($lines[10]->type)->toBe(AgentPaymentTypeEnum::SUPPLIER_PAYMENT)
        ->and($lines[10]->purchase_order_id)->toBe($purchaseOrder->id)
        ->and($lines[10]->needs_review)->toBeFalse()
        ->and($lines[11]->review_reason)->toBe('Not tied to one order')
        ->and($lines[12]->type)->toBe(AgentPaymentTypeEnum::PACKAGING)
        ->and($lines[12]->review_reason)->toBe(ImportAgentLedgerExcel::DATE_NOT_SET)
        ->and($lines[12]->date)->toBeNull()
        ->and($lines[21]->date)->toBeNull()
        ->and($lines[21]->needs_review)->toBeTrue()
        ->and($lines[17]->type)->toBe(AgentPaymentTypeEnum::OTHER_EXPENSE)
        ->and($lines[17]->needs_review)->toBeFalse()
        ->and($lines[18]->type)->toBe(AgentPaymentTypeEnum::INSPECTION)
        ->and($lines[19]->type)->toBe(AgentPaymentTypeEnum::MOULD_OR_LOGO)
        ->and($lines[20]->stock_delivery_id)->toBe($mainContainer->id)
        ->and($lines[20]->data['container_candidates'])->toBe(2)
        ->and($lines[13]->type)->toBe(AgentPaymentTypeEnum::INLAND_CHARGE)
        ->and($lines[14]->review_reason)->toBe('Expense type unclear')
        ->and($lines[15]->purchase_order_id)->toBe($purchaseOrder->id)
        ->and($lines[15]->data['linked_by'])->toBe('code')
        ->and($lines[15]->needs_review)->toBeFalse()
        ->and($lines[16]->purchase_order_id)->toBe($newPurchaseOrder->id)
        ->and($lines[16]->needs_review)->toBeFalse()
        ->and(fn () => $import(true))->toThrow(Exception::class);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-lg-'.Str::lower(Str::random(6))));
    $this->travel(2)->seconds();

    $this->get(route('grp.org.agent.accounting.ledger.index', [$agent->organisation->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data.0.date', null)->where('data.data.1.date', null));
    $this->get(route('grp.org.agent.accounting.dashboard', [$agent->organisation->slug]))->assertOk();
    $this->get(route('grp.org.agent.accounting.deposit_requests.create', [$agent->organisation->slug, 'client' => $this->organisation->slug]))->assertOk();

    $undated = route('grp.models.agent_payment.update', $lines[12]->id);
    $this->patch($undated, ['type' => 'packaging', 'stock_delivery_id' => $mainContainer->id])->assertSessionHasNoErrors();
    expect($lines[12]->refresh()->date)->toBeNull()
        ->and($lines[12]->needs_review)->toBeTrue()
        ->and($lines[12]->stock_delivery_id)->toBe($mainContainer->id);
    $this->patch($undated, ['date' => '2026-02-04', 'type' => 'packaging', 'stock_delivery_id' => $mainContainer->id])->assertSessionHasNoErrors();
    expect($lines[12]->refresh()->date->toDateString())->toBe('2026-02-04')
        ->and($lines[12]->needs_review)->toBeFalse();
    $this->patch(route('grp.models.agent_payment.update', $lines[13]->id), ['type' => 'inland_charge'])->assertSessionHasErrors('date');

    $update = route('grp.models.agent_payment.update', $lines[11]->id);
    $this->patch($update, ['date' => '2026-02-04', 'type' => 'transfer_received'])->assertSessionHasErrors('type');
    $this->patch($update, ['date' => '2026-02-04', 'type' => 'supplier_payment'])->assertSessionHasNoErrors();
    expect($lines[11]->refresh()->needs_review)->toBeFalse();
    $this->patch($update, ['date' => '2026-02-04', 'type' => 'supplier_payment', 'purchase_order_id' => $purchaseOrder->id])->assertSessionHasNoErrors();

    expect($lines[11]->refresh()->needs_review)->toBeFalse()
        ->and($lines[11]->supplier_id)->toBe($purchaseOrder->supplier_id)
        ->and((float) $lines[11]->amount)->toBe(300.0);

    $this->get(route('grp.org.agent.accounting.ledger.index', [$agent->organisation->slug, 'elements' => ['review' => 'needs_review']]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 2));

    expect(fn () => $import(true, true))->toThrow(Exception::class, 'edited')
        ->and($ledgerLines())->toHaveCount(16);

    actingAs($this->adminGuest->getUser());
});

test('a sheet row is flagged as already recorded by hand on the row nearest in date, and one line by hand answers for one row only', function () {
    $agent  = createFreshOrgAgent($this)->agent;
    $byHand = fn (string $date, int $amount) => StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $this->organisation->id, 'date' => $date, 'type' => 'other_expense', 'amount' => $amount]);

    $salary       = $byHand('2026-11-20', 4800000);
    $firstRent    = $byHand('2026-10-20', 700000);
    $secondRent   = $byHand('2026-11-20', 700000);
    $paidLine     = $byHand('2026-12-18', 90000);
    $unpaidLine   = $byHand('2026-12-18', 65000);

    $csv = function (array $rows): string {
        $path   = tempnam(sys_get_temp_dir(), 'indo');
        $handle = fopen($path, 'w');
        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }
        fclose($handle);

        return $path;
    };
    $expense = fn (string $date, string $description, int $amount, bool $paid = true) => ['', $date, '', 'BONDHAN', $description, $amount, $paid ? $amount : '', '', $paid ? $date : '', 'A'];

    $detail = $csv([
        ...array_fill(0, 5, ['-']),
        ['Ref No.', 'Date', '', 'Name', 'Detail'],
        ['-'],
        $expense('20/10/26', 'OCTOBER SALARY', 4800000),
        $expense('20/11/26', 'NOVEMBER SALARY', 4800000),
        $expense('05/11/26', 'RENT BETWEEN THE TWO', 700000),
        $expense('21/10/26', 'OCTOBER RENT', 700000),
        $expense('20/11/26', 'NOVEMBER RENT', 700000),
        $expense('18/12/26', 'NOT PAID YET', 90000, false),
        $expense('17/12/26', 'PAID', 90000),
        $expense('18/12/26', 'NOT PAID YET BUT RECORDED', 65000, false),
    ]);
    $fund = $csv([...array_fill(0, 4, ['-']), ['Ref No.', 'Transfer', '', '', 'Total received Rp']]);

    $this->travelTo(Carbon::parse('2026-12-23'));
    $result = ImportIndoAgentLedgerCsv::make()->handle($agent, $this->organisation, $detail, $fund, Carbon::parse('2026-07-01'));
    $this->travelBack();

    $lines = collect($result['lines']);

    expect($lines)->toHaveCount(8)
        ->and($lines->last()['date'])->toBeNull()
        ->and($lines->mapWithKeys(fn (array $line) => [$line['data']['description'] => $line['data']['same_as_line'] ?? null])->all())->toBe([
            'OCTOBER SALARY'       => null,
            'NOVEMBER SALARY'      => $salary->id,
            'RENT BETWEEN THE TWO' => null,
            'OCTOBER RENT'         => $firstRent->id,
            'NOVEMBER RENT'        => $secondRent->id,
            'NOT PAID YET'         => null,
            'PAID'                 => $paidLine->id,
            'NOT PAID YET BUT RECORDED' => $unpaidLine->id,
        ])
        ->and($lines->pluck('review_reason')->all())->toBe([
            null,
            ImportIndoAgentLedgerCsv::MAYBE_RECORDED_BY_HAND,
            null,
            ImportIndoAgentLedgerCsv::MAYBE_RECORDED_BY_HAND,
            ImportIndoAgentLedgerCsv::MAYBE_RECORDED_BY_HAND,
            ImportIndoAgentLedgerCsv::NOT_PAID_YET,
            ImportIndoAgentLedgerCsv::MAYBE_RECORDED_BY_HAND,
            ImportIndoAgentLedgerCsv::MAYBE_RECORDED_BY_HAND,
        ]);
});

test('an agent invoices a container from its lines, its charges are the ledger lines of the container with its agent fee, it takes off what was paid in advance and can not dispatch it without the invoice', function () {
    $orgAgent      = createFreshOrgAgent($this);
    $agent         = $orgAgent->agent;
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-INV-'.Str::random(6), [10, 4]);
    $stockDelivery->updateQuietly(['agent_id' => $agent->id]);
    $agent->organisation->update(['currency_id' => $stockDelivery->currency_id]);
    $orgAgent->update(['agent_fee_percentage' => 5]);
    [$first, $second] = $stockDelivery->items()->orderBy('id')->get()->all();
    $first->updateQuietly(['net_amount' => 100]);
    $second->updateQuietly(['net_amount' => 40]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-inv-'.Str::lower(Str::random(6))));
    $this->patch(route('grp.models.stock-delivery.dispatch', $stockDelivery->id))->assertSessionHasErrors('invoice');

    $invoice = StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh());
    $fee     = AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->sole();

    expect($invoice->number_lines)->toBe(2)
        ->and((float) $invoice->goods_amount)->toBe(140.0)
        ->and($invoice->lines[0]['unit_price'])->toEqual(10)
        ->and($stockDelivery->refresh()->data['invoice_number'])->toBe($invoice->reference)
        ->and((float) $fee->amount)->toBe(7.0)
        ->and($invoice->charges)->toHaveCount(1)
        ->and((float) $invoice->total_amount)->toBe(147.0);

    $ledgerLine = fn (array $data) => StoreAgentLedgerEntry::make()->action($agent, $data + ['organisation_id' => $stockDelivery->organisation_id, 'date' => date('Y-m-d'), 'stock_delivery_id' => $stockDelivery->id]);
    $ledgerLine(['type' => 'other_expense', 'amount' => 12.5, 'notes' => 'Commission']);
    $packaging = $ledgerLine(['type' => 'packaging', 'amount' => 3, 'org_stock_id' => $first->org_stock_id]);

    $invoice = $invoice->refresh();
    expect($invoice->charges)->toHaveCount(3)
        ->and(collect($invoice->charges)->firstWhere('ledger_id', $packaging->id))->toMatchArray(['type' => 'packing_charge', 'amount' => 3.0, 'org_stock_id' => $first->org_stock_id])
        ->and((float) $invoice->total_amount)->toBe(162.5);

    StoreAgentPayment::make()->handle($stockDelivery, ['date' => now()->toDateString(), 'amount' => 50, 'reference' => 'TT-1']);

    $again = StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh());

    expect($again->id)->toBe($invoice->id)
        ->and($again->number)->toBe($invoice->number)
        ->and(AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->count())->toBe(1)
        ->and((float) $again->total_amount)->toBe(162.5)
        ->and($again->paidAmount())->toBe(50.0)
        ->and($again->balanceDue())->toBe(112.5);

    $summary = ShowStockDelivery::make()->getInvoiceSummary($stockDelivery->refresh());

    expect($summary)->toMatchArray(['kind' => 'agent', 'source' => 'agent', 'reference' => $again->reference, 'goods' => 140.0, 'charges' => 22.5, 'total' => 162.5, 'paid' => 50.0, 'balance_due' => 112.5])
        ->and($summary['org_currency'])->toBe($stockDelivery->organisation->currency->code);

    \App\Actions\SupplyChain\AgentPayment\DeleteAgentPayment::make()->handle($packaging);
    expect((float) $again->refresh()->total_amount)->toBe(159.5);

    $again->update(['source' => \App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum::ACTUAL]);
    $typedFromPaper = $ledgerLine(['type' => 'other_expense', 'amount' => 4]);
    expect((float) $again->refresh()->total_amount)->toBe(159.5);
    \App\Actions\SupplyChain\AgentPayment\DeleteAgentPayment::make()->handle($typedFromPaper);
    $again->update(['source' => \App\Enums\SupplyChain\StockDeliveryInvoice\StockDeliveryInvoiceSourceEnum::AGENT]);

    $second->updateQuietly(['unit_quantity' => 5]);
    $this->patch(route('grp.models.stock-delivery.dispatch', $stockDelivery->id))->assertSessionHasErrors('invoice');
    $second->updateQuietly(['unit_quantity' => 4]);

    $this->patch(route('grp.models.stock-delivery.dispatch', $stockDelivery->id))->assertSessionHasErrors('reason');
    $this->patch(route('grp.models.stock-delivery.dispatch', $stockDelivery->id), ['reason' => 'Packing list comes with the goods'])->assertSessionHasNoErrors();

    expect(fn () => StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh()))->toThrow(ValidationException::class);

    $chargeTypes = collect(GetAgentContainerInvoiceData::run($agent->organisation, $stockDelivery->refresh())['charge_form']['types'])->pluck('value');
    expect($chargeTypes)->toContain('container_supplies')->not->toContain('agent_fee')->not->toContain('transfer_received')->not->toContain('supplier_payment');

    $addCharge = fn () => $this->post(route('grp.models.agent.ledger_entry.store', $agent->id), [
        'organisation_id'   => $stockDelivery->organisation_id,
        'stock_delivery_id' => $stockDelivery->id,
        'type'              => 'container_supplies',
        'date'              => date('Y-m-d'),
        'amount'            => 1812.4,
        'notes'             => 'Super Dry, dehumidifier packs, rope',
        'receipt'           => \Illuminate\Http\UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf'),
    ]);
    $addCharge()->assertSessionHasNoErrors();

    $again->refresh();
    expect((float) $again->total_amount)->toBe(1971.9)
        ->and(collect($again->charges)->last())->toMatchArray(['type' => 'packing_charge', 'amount' => 1812.4, 'org_stock_id' => null])
        ->and(\App\Actions\SupplyChain\AgentInvoice\ApproveAgentInvoiceCharges::isApproved($again))->toBeFalse();

    $handFee = $ledgerLine(['type' => 'agent_fee', 'amount' => 9, 'notes' => 'Container value fee from the balance sheet']);
    $again->refresh();
    expect(AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->pluck('id')->all())->toBe([$handFee->id])
        ->and(AgentPayment::onlyTrashed()->whereKey($fee->id)->exists())->toBeTrue()
        ->and((float) $again->total_amount)->toBe(1973.9);

    $stockDelivery->updateQuietly(['is_costed' => true]);
    expect(GetAgentContainerInvoiceData::run($agent->organisation, $stockDelivery->refresh())['charge_form'])->toBeNull();
    $addCharge()->assertSessionHasErrors('stock_delivery_id');
});

test('the agent sees the commission charged on its container invoices in one month or a range of months (INI-721)', function () {
    $orgAgent = createFreshOrgAgent($this);
    $agent    = $orgAgent->agent;
    $orgAgent->update(['agent_fee_percentage' => 5]);

    $invoiceContainer = function (string $code, float $goods, string $date) use ($agent) {
        $stockDelivery = createStockDeliveryWithItems($this, $code.'-'.Str::random(6), [10]);
        $stockDelivery->updateQuietly(['agent_id' => $agent->id]);
        $agent->organisation->update(['currency_id' => $stockDelivery->currency_id]);
        $stockDelivery->items()->firstOrFail()->updateQuietly(['net_amount' => $goods]);
        $invoice = StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh());
        $invoice->updateQuietly(['date' => $date]);

        return $invoice;
    };

    $october  = $invoiceContainer('COMM-OCT', 100, '2026-10-15');
    $december = $invoiceContainer('COMM-DEC', 200, '2026-12-05');
    StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $october->organisation_id, 'date' => '2026-10-15', 'stock_delivery_id' => $october->stock_delivery_id, 'type' => 'other_expense', 'amount' => 4, 'notes' => 'Forklift']);

    expect(UpdateAgentInvoiceCharges::isCommissionCharge('Agent fee · 5% of the goods'))->toBeTrue()
        ->and(UpdateAgentInvoiceCharges::isCommissionCharge('Agency fee'))->toBeTrue()
        ->and(UpdateAgentInvoiceCharges::isCommissionCharge('Commission'))->toBeTrue()
        ->and(UpdateAgentInvoiceCharges::isCommissionCharge('Other expense · Forklift'))->toBeFalse()
        ->and(collect($october->refresh()->charges))->toHaveCount(2);

    $agentOrganisation = $agent->organisation;
    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agentOrganisation, 'agt-ic-'.Str::lower(Str::random(6))));
    $page = fn (array $query) => $this->get(route('grp.org.agent.accounting.invoice_commission.index', [$agentOrganisation->slug, ...$query]))->assertOk();

    $page(['from' => '2026-10'])
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Procurement/AgentInvoiceCommission')
            ->where('from', '2026-10')
            ->where('to', '2026-10')
            ->has('invoices', 1)
            ->where('invoices.0.reference', $october->reference)
            ->where('invoices.0.goods_amount', 100)
            ->where('invoices.0.commission_amount', 5)
            ->where('invoices.0.percentage', 5)
            ->has('invoices.0.charges', 1)
            ->has('totals', 1)
            ->where('totals.0.commission_amount', 5));

    $page(['from' => '2026-12', 'to' => '2026-10'])
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('from', '2026-10')
            ->where('to', '2026-12')
            ->where('invoices', fn ($rows) => collect($rows)->pluck('reference')->all() === [$october->reference, $december->reference])
            ->where('totals.0.invoices', 2)
            ->where('totals.0.goods_amount', 300)
            ->where('totals.0.commission_amount', 15)
            ->where('totals.0.percentage', 5));

    $page(['from' => '2026-11'])->assertInertia(fn (AssertableInertia $page) => $page->has('invoices', 0)->has('totals', 0));

    $page(['from' => 'not-a-month'])->assertInertia(fn (AssertableInertia $page) => $page->where('from', now()->format('Y-m'))->where('to', now()->format('Y-m')));

    $this->get(route('grp.org.agent.accounting.invoices.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('layout.navigation.org', fn ($navigation) => str_contains(json_encode($navigation), 'grp.org.agent.accounting.invoice_commission.index')));
});

test('an agent billed monthly invoices its commission at each supplier or organisation fee with a subtotal per partner, and its retainer, never on its containers (INI-208, HELP-5162)', function () {
    $this->withoutVite();
    $orgAgent = createFreshOrgAgent($this);
    $agent    = $orgAgent->agent;
    [$orgSupplier, $orgSupplierProduct]       = createAgentOrgSupplierWithProduct($this, $orgAgent);
    [$ownOrgSupplier, $ownOrgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $ownOrgSupplier->supplier->update(['agent_fee_percentage' => 0]);

    $dispatchOn = function (PurchaseOrder $purchaseOrder, string $date) {
        $container = createStockDeliveryWithItems($this, 'COMM-'.Str::random(6), [1]);
        placeDeliveryUnderAgentOrder($container, $purchaseOrder);
        $container->updateQuietly(['dispatched_at' => $date]);

        return $container;
    };

    $handedOver = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $handedOver->updateQuietly(['handed_over_at' => '2026-09-25 09:00:00']);
    $dispatchOn($handedOver, '2026-10-03 09:00:00');
    $handedOver->purchaseOrderTransactions()->update(['unit_cost' => null, 'net_amount' => 500, 'agent_unit_expense' => 7]);

    $inContainer = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 1, 4);
    $inContainer->purchaseOrderTransactions()->update(['unit_cost' => 25, 'net_amount' => 100]);
    $stockDelivery = createStockDeliveryWithItems($this, 'COMM-'.Str::random(6), [1]);
    placeDeliveryUnderAgentOrder($stockDelivery, $inContainer);
    $stockDelivery->updateQuietly(['dispatched_at' => '2026-10-20 00:00:00']);

    $handedOverNextMonth = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 1);
    $handedOverNextMonth->updateQuietly(['handed_over_at' => '2026-11-01 00:00:00']);
    $nextMonthContainer = createStockDeliveryWithItems($this, 'COMM-'.Str::random(6), [1]);
    placeDeliveryUnderAgentOrder($nextMonthContainer, $handedOverNextMonth);
    $nextMonthContainer->updateQuietly(['dispatched_at' => '2026-11-01 00:00:00']);

    createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 3);
    createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5)->updateQuietly(['handed_over_at' => '2026-10-15 00:00:00']);
    createConfirmedAgentOrder($this, $ownOrgSupplier, $ownOrgSupplierProduct, 0, 3)->updateQuietly(['handed_over_at' => '2026-10-10 00:00:00']);

    $commission = CalculateAgentCommission::handle($agent, CarbonImmutable::parse('2026-10-01'));
    $group      = $commission['suppliers'][0];

    expect($commission['suppliers'])->toHaveCount(1)
        ->and(collect($group['purchase_orders'])->pluck('reference')->all())->toBe([$handedOver->reference, $inContainer->reference])
        ->and(collect($group['purchase_orders'])->pluck('shipped_at')->all())->toBe(['2026-10-03', '2026-10-20'])
        ->and(collect($group['purchase_orders'])->pluck('percentage')->all())->toBe([2.0, 2.0])
        ->and($group['products'])->toBe(600.0)
        ->and($group['commission'])->toBe(12.0)
        ->and($commission['partners'])->toBe([['organisation_code' => $this->organisation->code, 'organisation' => $this->organisation->name, 'currency_code' => $group['currency_code'], 'products' => 600.0, 'commission' => 12.0]])
        ->and($commission['totals'])->toBe([['currency_code' => $group['currency_code'], 'products' => 600.0, 'commission' => 12.0]]);

    $orgAgent->update(['agent_fee_percentage' => 3]);
    expect(CalculateAgentCommission::handle($agent, CarbonImmutable::parse('2026-10-01'))['partners'][0]['commission'])->toBe(18.0);
    $orgAgent->update(['agent_fee_percentage' => null]);

    $agentOrganisation = $agent->organisation;
    setPermissionsTeamId($this->group->id);
    $agentAdmin = agentOrganisationAdmin($agentOrganisation, 'agt-comm-'.Str::lower(Str::random(6)));
    actingAs($agentAdmin);
    $this->get(route('grp.org.agent.accounting.commission.index', $agentOrganisation->slug))->assertNotFound();
    $this->patch(route('grp.models.agent.monthly_billing.update', $agent->id), ['monthly_retainer_amount' => 300])->assertForbidden();

    actingAs($this->adminGuest->getUser());
    $this->patch(route('grp.models.agent.monthly_billing.update', $agent->id), ['monthly_billing_organisation_id' => $agentOrganisation->id])->assertSessionHasErrors('monthly_billing_organisation_id');
    $this->patch(route('grp.models.agent.monthly_billing.update', $agent->id), ['agent_fee_monthly' => true, 'monthly_billing_mode' => AgentMonthlyBillingModeEnum::ONE_ORGANISATION->value, 'monthly_billing_organisation_id' => $orgAgent->organisation_id])->assertSessionHasNoErrors();
    $this->patch(route('grp.models.agent.monthly_billing.update', $agent->id), ['charges_retainer' => true, 'monthly_retainer_amount' => 0])->assertSessionHasErrors('monthly_retainer_amount');
    $this->patch(route('grp.models.agent.monthly_billing.update', $agent->id), ['monthly_billing_currency_id' => $handedOver->currency_id, 'charges_retainer' => true, 'monthly_retainer_amount' => 300])->assertSessionHasNoErrors();
    expect($agent->refresh()->chargesAgentFeeMonthly())->toBeTrue();
    actingAs($agentAdmin);
    $this->get(route('grp.org.agent.settings.edit', $agentOrganisation->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('formData.blueprint', fn ($sections) => collect($sections)->contains(fn ($section) => (float) ($section['fields']['recurring_invoicing']['value']['monthly_retainer_amount'] ?? 0) === 300.0 && $section['fields']['recurring_invoicing']['readonly'] === true)));

    $allTime = CalculateAgentCommission::handle($agent, CarbonImmutable::parse('2026-11-01'));
    expect($allTime['totals'][0]['commission'])->toEqual(14)
        ->and($allTime['partners'])->toHaveCount(1)
        ->and($allTime['left_out'])->toBe([]);

    $feeContainer = createStockDeliveryWithItems($this, 'FEE-PAID-'.Str::random(6), [1]);
    $feeContainer->purchaseOrders()->attach($handedOver->id);
    $feeLine = AgentPayment::create(['group_id' => $agent->group_id, 'agent_id' => $agent->id, 'organisation_id' => $handedOver->organisation_id, 'stock_delivery_id' => $feeContainer->id, 'type' => AgentPaymentTypeEnum::AGENT_FEE, 'date' => now()->toDateString(), 'amount' => 1, 'currency_id' => $handedOver->currency_id]);
    $withoutCharged = CalculateAgentCommission::handle($agent, CarbonImmutable::parse('2026-10-01'));
    expect($withoutCharged['left_out'])->toBe([$handedOver->reference])
        ->and($withoutCharged['totals'][0]['commission'])->toBeLessThan(12.0);
    $feeLine->forceDelete();
    $feeContainer->purchaseOrders()->detach($handedOver->id);
    $this->get(route('grp.org.agent.accounting.commission.index', $agentOrganisation->slug))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Procurement/AgentCommission')->has('data.data', 0));
    $this->get(route('grp.org.agent.accounting.dashboard', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('data.monthly_invoices.latest', 0)->where('data.monthly_invoices.next_issue_on', null));

    expect(fn () => IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::now()))->toThrow(ValidationException::class);
    $agent->update(['monthly_invoice_day' => 20]);
    $payer = $this->adminGuest->getUser();
    $orgAgent->update(['settings' => [...($orgAgent->settings ?? []), 'money_requests' => ['payer_user_ids' => [$payer->id]]]]);
    Notification::fake();
    expect(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2026-11-19')))->toBe([])
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2026-11-20')))->toBe(['INV-'.strtoupper($agent->code).'-2026-11'])
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2026-10-20')))->toHaveCount(1)
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2026-11-20')))->toBe([]);

    $combinedNovember = AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', 'combined')->whereDate('month', '2026-11-01')->sole();
    expect((float) $combinedNovember->amount)->toBe(312.0)
        ->and($combinedNovember->data['notified'])->toBe([$payer->contact_name ?: $payer->username]);
    Notification::assertSentTo($payer, AgentMonthlyInvoiceIssuedNotification::class, fn (AgentMonthlyInvoiceIssuedNotification $notification) => $notification->invoice->is($combinedNovember) && str_starts_with($notification->pdf, '%PDF'));
    expect($handedOver->refresh()->agent_monthly_invoice_id)->toBe($combinedNovember->id)
        ->and($inContainer->refresh()->agent_monthly_invoice_id)->toBe($combinedNovember->id)
        ->and(fn () => IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::parse('2026-10-01')))->toThrow(ValidationException::class)
        ->and(fn () => IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::RETAINER, CarbonImmutable::parse('2026-11-01')))->toThrow(ValidationException::class);

    $handedOverLate = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $dispatchOn($handedOverLate, '2026-10-28 09:00:00');
    $handedOverLate->purchaseOrderTransactions()->update(['unit_cost' => null, 'net_amount' => 600]);
    $commissionInvoice = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::parse('2026-10-01'))->sole();
    $retainerInvoice   = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::RETAINER, CarbonImmutable::parse('2026-09-01'))->sole();
    expect((float) $commissionInvoice->amount)->toBe(12.0)
        ->and($commissionInvoice->organisation_id)->toBe($orgAgent->organisation_id)
        ->and($commissionInvoice->data['commission']['partners'][0]['commission'])->toEqual(12)
        ->and($handedOverLate->refresh()->agent_monthly_invoice_id)->toBe($commissionInvoice->id)
        ->and((float) $retainerInvoice->amount)->toBe(300.0);

    $handedOver->purchaseOrderTransactions()->update(['net_amount' => 1500]);
    foreach ([$commissionInvoice, $retainerInvoice, $combinedNovember] as $invoice) {
        $this->get(route('grp.org.agent.accounting.monthly_invoices.pdf', [$agentOrganisation->slug, $invoice->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    expect((float) $commissionInvoice->refresh()->amount)->toBe(12.0);
    $this->get(route('grp.org.agent.accounting.commission.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 4)->where('data.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['reference'] === $commissionInvoice->reference && $row['pay_url'] === null && $row['amount'] == 12)));
    $this->get(route('grp.org.agent.accounting.commission.index', [$agentOrganisation->slug, 'elements' => ['type' => 'commission']]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 1));
    $this->get(route('grp.org.agent.accounting.dashboard', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('data.monthly_invoices.latest', 3)->where('data.monthly_invoices.unpaid.0.count', 4)->whereNot('data.monthly_invoices.next_issue_on', null));

    actingAs($payer);
    $this->get(route('grp.org.procurement.org_agents.show', [$orgAgent->organisation->slug, $orgAgent->slug, 'tab' => 'money']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('money.monthly_invoices.data', 4)->where('money.monthly_invoices.data', fn ($rows) => collect($rows)->every(fn ($row) => $row['pay_url'] !== null && str_contains($row['pdf_url'], '/procurement/agents/') || str_contains($row['pdf_url'], '/agent-accounting/'))));
    $this->get(route('grp.org.procurement.org_agents.show.monthly_invoices.pdf', [$orgAgent->organisation->slug, $orgAgent->slug, $combinedNovember->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    actingAs($agentAdmin);

    expect(MarkAgentMonthlyInvoicePaid::canPay($commissionInvoice, auth()->user()))->toBeFalse();
    $this->post(route('grp.models.agent_monthly_invoice.paid', $commissionInvoice->id), ['paid_at' => now()->toDateString()])->assertForbidden();

    $this->get(route('grp.org.agent.accounting.ledger.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('monthly_invoices.unpaid.0.count', 4));

    MarkAgentMonthlyInvoicePaid::make()->handle($commissionInvoice, ['paid_at' => now()->toDateString()]);

    $dispatchedToday = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $dispatchedToday->purchaseOrderTransactions()->update(['unit_cost' => null, 'net_amount' => 1000]);
    $dispatchOn($dispatchedToday, now()->subMinute()->toDateTimeString());
    $this->get(route('grp.org.agent.accounting.commission.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('commission_now.amount', 22)->whereNot('commission_now.store_route', null));
    $this->post(route('grp.models.agent.commission_invoice.store', $agent->id))->assertSessionHasNoErrors();
    $invoicedNow = AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', 'commission')->whereDate('month', now()->startOfMonth())->sole();
    expect((float) $invoicedNow->amount)->toBe(22.0)
        ->and($handedOverNextMonth->refresh()->agent_monthly_invoice_id)->toBe($invoicedNow->id)
        ->and($invoicedNow->reference)->toBe('COM-'.strtoupper($agent->code).'-'.now()->format('Y-m'))
        ->and($dispatchedToday->refresh()->agent_monthly_invoice_id)->toBe($invoicedNow->id);
    $this->post(route('grp.models.agent.commission_invoice.store', $agent->id))->assertSessionHasErrors('commission');
    expect(fn () => IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::parse('2026-10-01')))->toThrow(ValidationException::class);

    $container = createStockDeliveryWithItems($this, 'COMM-FEE-'.Str::random(6), [10]);
    $container->updateQuietly(['agent_id' => $agent->id]);
    $agentOrganisation->update(['currency_id' => $container->currency_id]);
    $container->items()->update(['net_amount' => 100]);
    $containerInvoice = StoreAgentInvoice::make()->handle($agent->refresh(), $container->refresh());
    expect(AgentPayment::where('stock_delivery_id', $container->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->exists())->toBeFalse()
        ->and((float) $containerInvoice->total_amount)->toBe((float) $containerInvoice->goods_amount);

    expect(fn () => StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $orgAgent->organisation_id, 'date' => date('Y-m-d'), 'type' => AgentPaymentTypeEnum::AGENT_FEE->value, 'amount' => 5]))->toThrow(ValidationException::class)
        ->and(fn () => UpdateAgentInvoiceCharges::make()->handle($containerInvoice, ['charges' => [['description' => 'Agent commission 2%', 'amount' => 5]]]))->toThrow(ValidationException::class)
        ->and((float) UpdateAgentInvoiceCharges::make()->handle($containerInvoice, ['charges' => [['description' => 'Freight to port', 'amount' => 5]]])->charges_amount)->toBe(5.0)
        ->and(ImportAgentLedgerExcel::flagMonthlyFee($agent, ['type' => AgentPaymentTypeEnum::AGENT_FEE, 'date' => now()->toDateString(), 'review_reason' => null]))->toBe(['type' => AgentPaymentTypeEnum::AGENT_FEE, 'date' => now()->toDateString(), 'review_reason' => ImportAgentLedgerExcel::FEE_BILLED_MONTHLY])
        ->and(ImportAgentLedgerExcel::flagMonthlyFee($agent, ['type' => AgentPaymentTypeEnum::AGENT_FEE, 'date' => '2020-01-01', 'review_reason' => null])['review_reason'])->toBeNull();
    $earlierFee = AgentPayment::create(['group_id' => $agent->group_id, 'agent_id' => $agent->id, 'organisation_id' => $orgAgent->organisation_id, 'stock_delivery_id' => $nextMonthContainer->id, 'type' => AgentPaymentTypeEnum::AGENT_FEE, 'date' => '2026-10-05', 'amount' => 1, 'currency_id' => $handedOver->currency_id]);
    $this->patch(route('grp.models.agent_payment.update', $earlierFee->id), ['type' => AgentPaymentTypeEnum::AGENT_FEE->value, 'date' => '2026-10-05', 'amount' => 1, 'stock_delivery_id' => $container->id])->assertSessionHasErrors('type');
    $earlierFee->forceDelete();

    UpdateAgentMonthlyBilling::make()->action($agent, ['monthly_billing_mode' => AgentMonthlyBillingModeEnum::EACH_ORGANISATION->value]);
    expect($agent->refresh()->billsEachOrganisation())->toBeTrue()
        ->and($agent->chargesAgentFeeMonthly())->toBeTrue();
    $code              = strtoupper($orgAgent->organisation->code);
    $dispatchOn(createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 1), '2026-11-15 00:00:00');
    $commissionPerOrg  = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::COMMISSION, CarbonImmutable::parse('2026-11-01'));
    $retainerPerOrg    = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::RETAINER, CarbonImmutable::parse('2027-01-01'));
    expect($commissionPerOrg->pluck('reference')->all())->toBe(['COM-'.strtoupper($agent->code).'-2026-11-'.$code])
        ->and($commissionPerOrg->first()->organisation_id)->toBe($orgAgent->organisation_id)
        ->and($retainerPerOrg)->toHaveCount(1)
        ->and((float) $retainerPerOrg->first()->amount)->toBe(300.0)
        ->and($retainerPerOrg->first()->data['retainer']['share'])->toEqual(1)
        ->and(AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', 'commission')->whereDate('month', '2026-11-01')->count())->toBe(1);
    $this->get(route('grp.org.agent.accounting.monthly_invoices.pdf', [$agentOrganisation->slug, $retainerPerOrg->first()->id]))->assertOk();

    $combined = IssueAgentMonthlyInvoice::make()->handle($agent->refresh(), AgentMonthlyInvoiceTypeEnum::COMBINED, CarbonImmutable::parse('2026-12-01'));
    expect($agent->mergesMonthlyInvoices())->toBeTrue()
        ->and($combined->pluck('reference')->all())->toBe(['INV-'.strtoupper($agent->code).'-2026-12-'.$code])
        ->and((float) $combined->first()->amount)->toBe(round($combined->first()->data['commission_amount'] + 300, 2))
        ->and($combined->first()->data['commission_month'])->toBe('2026-11-01');
    $this->get(route('grp.org.agent.accounting.monthly_invoices.pdf', [$agentOrganisation->slug, $combined->first()->id]))->assertOk();

    UpdateAgentMonthlyBilling::make()->action($agent, ['agent_fee_monthly' => false, 'charges_retainer' => false]);
    expect($agent->refresh()->agent_fee_billing)->toBe(AgentFeeBillingEnum::CONTAINER)
        ->and($agent->issuesMonthlyInvoices())->toBeFalse()
        ->and($agent->chargesAgentFeeMonthly())->toBeFalse();
    UpdateAgentMonthlyBilling::make()->action($agent, ['charges_retainer' => true]);
    expect($agent->refresh()->chargesAgentFeeMonthly())->toBeFalse()
        ->and($agent->mergesMonthlyInvoices())->toBeFalse()
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2027-02-24')))->toBe(['RET-'.strtoupper($agent->code).'-2027-02-'.$code])
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2027-02-25')))->toBe([]);

    $dispatchOn(createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 2), '2026-08-10 00:00:00');
    UpdateAgentMonthlyBilling::make()->action($agent, ['agent_fee_monthly' => true]);
    expect($agent->refresh()->mergesMonthlyInvoices())->toBeTrue()
        ->and(IssueAgentsMonthlyInvoices::make()->handle(CarbonImmutable::parse('2026-09-26')))->toBe(['COM-'.strtoupper($agent->code).'-2026-08-'.$code])
        ->and(AgentMonthlyInvoice::where('agent_id', $agent->id)->where('type', 'combined')->whereDate('month', '2026-09-01')->exists())->toBeFalse();

    actingAs($this->adminGuest->getUser());
});

test('a buyer marks an agent container as dispatched as a fallback, once the invoice is made or entered (HELP-3947, HELP-4284)', function () {
    $this->withoutVite();
    $agent         = createFreshOrgAgent($this)->agent;
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-PAPER-'.Str::random(6), [10]);
    $stockDelivery->updateQuietly(['agent_id' => $agent->id]);
    $showPage = fn () => $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]));
    $dispatch = fn () => $this->patch(route('grp.models.stock-delivery.dispatch', $stockDelivery->id), ['reason' => 'Packing list comes with the goods']);
    $buyer    = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    actingAsUserWithOnlyPermissions($buyer, ["procurement.{$this->organisation->id}.view", "procurement.{$this->organisation->id}.edit"]);

    $showPage()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('box_stats.invoice_entry.is_agent', true)
        ->where('pageHead.actions', fn ($actions) => str_contains(json_encode($actions), 'dispatch_stock_delivery')));
    $dispatch()->assertSessionHasErrors('invoice');

    $this->post(route('grp.models.stock-delivery.invoice.store', $stockDelivery->id), [
        'reference'    => 'AW CHINA-143',
        'date'         => '2026-09-30',
        'goods_amount' => 340511.24,
        'charges'      => [],
        'attachments'  => [\Illuminate\Http\UploadedFile::fake()->create('INR INVOICE.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')],
    ])->assertSessionHasNoErrors();

    $dispatch()->assertSessionHasNoErrors();

    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::DISPATCHED)
        ->and($stockDelivery->is_costed)->toBeFalse();
    actingAs($this->adminGuest->getUser());
});

test('an agent opens a shipment that goes as a full container, LCL, by air or as a parcel, and its pages call them shipments (HELP-4292)', function () {
    $this->withoutVite();
    $orgAgent     = createFreshOrgAgent($this);
    $agent        = $orgAgent->agent;
    $billOfLading = \App\Enums\Procurement\PurchaseOrder\PurchaseOrderAttachmentScopeEnum::labels()['Bill of lading'];

    $byAir = StoreAgentStockDelivery::make()->action($agent, $orgAgent, ['delivery_type' => 'air', 'container_size' => '20ft']);
    $full  = StoreAgentStockDelivery::make()->action($agent, $orgAgent, []);

    expect($byAir->data['delivery_type'])->toBe('air')
        ->and($byAir->data)->not->toHaveKey('container_size')
        ->and($full->data['delivery_type'])->toBe('container')
        ->and($full->data['container_size'])->toBe('40ft')
        ->and(DispatchStockDelivery::missingEvidence($byAir))->not->toContain($billOfLading);

    $shared = UpdateStockDelivery::make()->action($full, ['delivery_type' => 'lcl']);
    expect($shared->refresh()->data['delivery_type'])->toBe('lcl')
        ->and($shared->data['container_size'] ?? null)->toBeNull()
        ->and(DispatchStockDelivery::missingEvidence($shared))->toContain($billOfLading);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-ship-'.Str::lower(Str::random(6))));

    $this->get(route('grp.org.agent.stock_deliveries.create', $agent->organisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('title', __('New shipment'))
            ->where('formData.blueprint.0.fields.delivery_type.options', fn ($options) => collect($options)->pluck('value')->all() === ['container', 'lcl', 'air', 'parcel'])
            ->where('formData.blueprint.0.fields.container_size.showIf', ['field' => 'delivery_type', 'value' => 'container']));

    $this->get(route('grp.org.agent.stock_deliveries.current', $agent->organisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.title', __('Current shipments')));

    expect(collect(\App\Actions\UI\Grp\Layout\GetOrganisationsLayout::run(auth()->user(), $agent->organisation)['agent_orders']['topMenu']['subSections'])->pluck('route.name'))->toContain('grp.org.agent.stock_deliveries.index');

    $this->get(route('grp.org.agent.stock_deliveries.show', [$agent->organisation->slug, $byAir->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.model', __('Shipment'))
            ->where('box_stats.first_block.delivery.type_label', __('Air freight')));

    $this->patch(route('grp.models.stock-delivery.update', $byAir->id), ['delivery_type' => 'parcel'])->assertSessionHasNoErrors();
    $byAir->updateQuietly(['state' => StockDeliveryStateEnum::DISPATCHED]);
    $this->patch(route('grp.models.stock-delivery.update', $byAir->id), ['delivery_type' => 'air'])->assertSessionHasErrors('delivery_type');
    expect($byAir->refresh()->data['delivery_type'])->toBe('parcel');
});

test('stock delivery counts under and over delivered items', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'UNDER-OVER', [10, 10, 10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);
    $items         = $stockDelivery->items()->orderBy('id')->get();

    $under   = SetStockDeliveryItemCheckedQuantity::make()->action($items[0], ['unit_quantity_checked' => 8]);
    $over    = SetStockDeliveryItemCheckedQuantity::make()->action($items[1], ['unit_quantity_checked' => 12]);
    $missing = SetStockDeliveryItemCheckedQuantity::make()->action($items[2], ['unit_quantity_checked' => 0]);

    expect((float) $under->unit_quantity_checked)->toBe(8.0)
        ->and((float) $over->unit_quantity_checked)->toBe(12.0)
        ->and($under->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
        ->and($over->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
        ->and($missing->state)->toBe(StockDeliveryItemStateEnum::NOT_RECEIVED)
        ->and($missing->not_received_at)->not->toBeNull();

    $stockDelivery->refresh();

    expect($stockDelivery->number_stock_delivery_items_under_delivered)->toBe(2)
        ->and($stockDelivery->number_stock_delivery_items_over_delivered)->toBe(1);
});

test('under delivered stock delivery item is placed and books in the delivery once the rest is not received', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'UNDER-PLACED', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = $stockDelivery->items()->first();
    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDeliveryItem, ['unit_quantity_checked' => 8]);

    expect($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
        ->and($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::CHECKED);

    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 8, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id]);

    expect((float) $stockDeliveryItem->unit_quantity_placed)->toBe(8.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
        ->and($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

    $stockDeliveryItem = SetStockDeliveryItemRemainderNotReceived::make()->action($stockDeliveryItem);

    expect($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::PLACED)
        ->and($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKED_IN)
        ->and($stockDelivery->fresh()->booked_in_at)->not->toBeNull();
});

test('the warehouse puts away a delivery without costs, procurement is told once and reminded daily with a reason after 5 working days', function () {
    Notification::fake();
    $user = $this->adminGuest->getUser();
    Cache::forget(GetStockDeliveriesCostingReminder::cacheKey($user));

    $stockDelivery = createStockDeliveryWithItems($this, 'NO-COSTS-PUT-AWAY', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    expect($stockDelivery->fresh()->costsMissing())->toBe(['Agent or supplier invoice', 'Shipping', 'Duty']);

    $this->patch(route('grp.models.stock-delivery-item.place', $stockDeliveryItem->id), ['quantity' => 4, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id])
        ->assertSessionHasNoErrors();
    $this->patch(route('grp.models.stock-delivery-item.place', $stockDeliveryItem->id), ['quantity' => 6, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id])
        ->assertSessionHasNoErrors();

    $stockDelivery->refresh();
    expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::BOOKED_IN)
        ->and($stockDelivery->audits()->where('event', 'booked_in_without_costs')->count())->toBe(1)
        ->and($stockDelivery->costsMissing())->toBe(['Agent or supplier invoice', 'Shipping', 'Duty'])
        ->and(StockDelivery::whereKey($stockDelivery->id)->withCostsMissing()->exists())->toBeTrue();

    Notification::assertNotSentTo($user, \App\Notifications\StockDeliveryBookedInWithoutCostsNotification::class);
    expect(GetStockDeliveriesCostingReminder::make()->deliveries($user))->toBe([]);
    $user->assignRole("procurement-clerk-{$this->organisation->id}");
    actingAs($user);

    $reminder = GetStockDeliveriesCostingReminder::run($user);
    $listed   = collect($reminder['deliveries'])->firstWhere('id', $stockDelivery->id);
    expect($listed['needs_reason'])->toBeFalse();

    $stockDelivery->update(['booking_in_at' => null, 'booked_in_at' => now()->subWeekdays(6)]);
    $listed = collect(GetStockDeliveriesCostingReminder::make()->deliveries($user))->firstWhere('id', $stockDelivery->id);
    expect($listed['days'])->toBe(6)
        ->and($listed['needs_reason'])->toBeTrue();

    $acknowledge = fn (array $reasons) => $this->post(route('grp.models.costing_reminder.acknowledge'), ['reasons' => $reasons]);
    $acknowledge([])->assertSessionHasErrors("reasons.$stockDelivery->id");
    expect(GetStockDeliveriesCostingReminder::run($user))->not->toBeNull();
    $this->withoutVite()->get(route('grp.clocking_employees.index'))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('costing_reminder', null));

    $reasons     = collect(GetStockDeliveriesCostingReminder::make()->deliveries($user))->where('needs_reason', true)->mapWithKeys(fn (array $delivery) => [$delivery['id'] => 'Forwarder has not sent the bill'])->all();
    $acknowledge = fn (array $reasons, array $remindOn = []) => $this->post(route('grp.models.costing_reminder.acknowledge'), ['reasons' => $reasons, 'remind_on' => $remindOn]);
    $acknowledge($reasons, [$stockDelivery->id => now()->addMonth()->addDay()->toDateString()])->assertSessionHasErrors("remind_on.$stockDelivery->id");
    $acknowledge($reasons, [$stockDelivery->id => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();

    $audit = $stockDelivery->audits()->where('event', 'costing_late_reason')->latest('id')->first();
    expect($audit->new_values['reason'])->toBe('Forwarder has not sent the bill')
        ->and($audit->new_values['remind_on'])->toBe(now()->addDays(10)->toDateString())
        ->and(GetStockDeliveriesCostingReminder::run($user))->toBeNull()
        ->and(collect(GetStockDeliveriesCostingReminder::make()->deliveries($user))->pluck('id'))->not->toContain($stockDelivery->id);

    $this->travel(10)->days();
    expect(collect(GetStockDeliveriesCostingReminder::make()->deliveries($user))->pluck('id'))->toContain($stockDelivery->id);
    $this->travelBack();

    \Illuminate\Support\Facades\Queue::fake();
    $stockDeliveryItem = $stockDeliveryItem->fresh();
    $stockDelivery     = \App\Actions\GoodsIn\StockDelivery\StartStockDeliveryCosting::make()->action($stockDelivery->fresh());
    \App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::AGENT_INVOICE->value, 'amount' => $stockDeliveryItem->net_amount, 'received_at' => now()]);
    \App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::SHIPPING->value, 'amount' => 50, 'received_at' => now()]);
    \App\Actions\GoodsIn\StockDelivery\StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'is_na' => true]);

    expect($stockDelivery->fresh()->is_costed)->toBeTrue()
        ->and($stockDelivery->fresh()->costsMissing())->toBe([]);
    \App\Actions\Inventory\OrgStock\Stock\RebuildOrgStockHistoriesSince::assertPushed();
});

test('the costing reminder goes to the person set for the organisation, and only stand-ins can say it is not their task', function () {
    $responsible = userWithJobPosition($this, 'buy', 'cost-resp-'.Str::lower(Str::random(6)));
    $clerk       = userWithJobPosition($this, 'buy', 'cost-clerk-'.Str::lower(Str::random(6)));

    $stockDelivery = createStockDeliveryWithItems($this, 'COST-REMINDER-TO', [10]);
    $stockDelivery->update(['state' => StockDeliveryStateEnum::BOOKED_IN, 'booked_in_at' => now()->subWeekdays(6)]);

    $listed = fn (User $user) => collect(GetStockDeliveriesCostingReminder::make()->deliveries($user->fresh()))->firstWhere('id', $stockDelivery->id);
    $set    = function (?int $userId) {
        actingAs($this->adminGuest->getUser());

        return $this->patch(route('grp.org.procurement.settings.update', [$this->organisation->slug]), ['costing_reminder_user_id' => $userId]);
    };
    $notMyTask = function (User $user) {
        actingAs($user->fresh());
        $this->post(route('grp.models.costing_reminder.acknowledge'), ['not_my_task' => true])->assertSessionHasNoErrors();
    };

    $set($responsible->id)->assertSessionHasNoErrors();
    expect($listed($responsible)['can_dismiss'])->toBeFalse()
        ->and($listed($clerk))->toBeNull();

    $notMyTask($responsible);
    expect($listed($responsible))->not->toBeNull()
        ->and(GetStockDeliveriesCostingReminder::run($responsible->fresh()))->not->toBeNull();

    $reasonsBefore = $stockDelivery->audits()->where('event', 'costing_late_reason')->count();
    $this->post(route('grp.models.costing_reminder.acknowledge'), ['reasons' => [$stockDelivery->id => 'abcd']])->assertSessionHasErrors("reasons.$stockDelivery->id");

    $responsible->update(['status' => false]);
    expect($listed($clerk)['can_dismiss'])->toBeTrue();
    $responsible->update(['status' => true]);

    $set(null)->assertSessionHasNoErrors();
    expect($listed($clerk)['can_dismiss'])->toBeTrue();

    $notMyTask($clerk);
    expect($listed($clerk))->toBeNull()
        ->and(GetStockDeliveriesCostingReminder::run($clerk->fresh()))->toBeNull()
        ->and($stockDelivery->audits()->where('event', 'costing_late_reason')->count())->toBe($reasonsBefore)
        ->and(data_get($stockDelivery->fresh()->data, 'costing_reminder_snoozed_until'))->toBeNull();

    $this->travel(1)->days();
    expect($listed($clerk))->not->toBeNull();
    $this->travelBack();

    $outsider = userWithJobPosition($this, 'hr-c', 'cost-out-'.Str::lower(Str::random(6)));
    $set($outsider->id)->assertSessionHasErrors('costing_reminder_user_id');
});

test('stock delivery item confirmation sets confirmed_at real column', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'CONFIRM-TS', [10]);

    expect($stockDelivery->confirmed_at)->toBeNull();

    UpdateStateToConfirmedStockDeliveryItem::make()->action($stockDelivery->items()->first());

    $stockDelivery = $stockDelivery->fresh();

    expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::CONFIRMED)
        ->and($stockDelivery->confirmed_at)->not->toBeNull()
        ->and($stockDelivery->data)->not->toHaveKey('confirmed_at');
});

test('UI show stock delivery under over delivered items tab', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'UNDER-OVER-TAB', [10]);
    $stockDelivery->items()->first()->update(['net_amount' => 50]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 8]);

    expect($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::CHECKED);

    $warehouse      = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    allowGoodsInOn($warehouse, $this->adminGuest->getUser());
    $procurementUrl = route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]);
    $goodsInUrl     = route('grp.org.warehouses.show.incoming.stock_deliveries.show', [$this->organisation->slug, $warehouse->slug, $stockDelivery->slug]);

    $this->withoutExceptionHandling();

    $this->get($procurementUrl)->assertInertia(fn (AssertableInertia $page) => $page->missing('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value));

    $this->get($goodsInUrl.'?tab='.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value)->assertInertia(function (AssertableInertia $page) {
        $page
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value)
            ->where(StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value.'.read_only', true)
            ->has(StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value.'.data', 1);
    });

    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 8, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id]);
    SetStockDeliveryItemRemainderNotReceived::make()->action($stockDeliveryItem);

    expect($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKED_IN);

    $response = $this->get($procurementUrl.'?tab='.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value);

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Procurement/StockDelivery')
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value)
            ->where(StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value.'.read_only', false)
            ->has(
                StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value.'.data',
                1,
                fn (AssertableInertia $page) => $page
                    ->where('difference_units', -2)
                    ->where('difference_percentage', -20)
                    ->where('difference_skos', -0.2)
                    ->where('difference_amount', -10)
                    ->has('currency_code')
                    ->etc()
            );
    });
});

test('UI stock delivery partial reload refreshes item state filters and tabs', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PARTIAL-RELOAD', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $url = route('grp.org.procurement.stock_deliveries.show', [
        $this->organisation->slug,
        $stockDelivery->slug,
    ]);

    $this->withoutExceptionHandling();

    $this->get($url)->assertInertia(function (AssertableInertia $page) {
        $page
            ->missing('queryBuilderProps.items.elementGroups.state')
            ->has('tabs.navigation', 9)
            ->has('tabs.navigation.'.StockDeliveryTabsEnum::CHECKLIST->value)
            ->missing('tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value);
    });

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 10, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id]);

    expect($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKED_IN);

    $response = $this->get($url, [
        'X-Inertia'                   => 'true',
        'X-Inertia-Version'           => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Procurement/StockDelivery',
        'X-Inertia-Partial-Data'      => implode(',', [StockDeliveryTabsEnum::ITEMS->value, 'tabs', 'queryBuilderProps']),
    ]);

    $response->assertOk()
        ->assertJsonMissingPath('props.queryBuilderProps.items.elementGroups.state')
        ->assertJsonCount(11, 'props.tabs.navigation')
        ->assertJsonPath('props.tabs.navigation.'.StockDeliveryTabsEnum::FEEDBACK->value.'.title', StockDeliveryTabsEnum::FEEDBACK->blueprint()['title'])
        ->assertJsonPath(
            'props.tabs.navigation.'.StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->value.'.title',
            StockDeliveryTabsEnum::UNDER_OVER_DELIVERED->blueprint()['title']
        );
});

test('stock delivery item can not be placed beyond the checked quantity', function () {
    $stockDelivery     = createStockDeliveryWithItems($this, 'OVER-PLACED', [10]);
    $stockDelivery     = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery     = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);
    $stockDeliveryItem = $stockDelivery->items()->first();
    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDeliveryItem, ['unit_quantity_checked' => 8]);

    UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 9, 'location_org_stock_id' => createLocationOrgStockFor($this, $stockDeliveryItem)->id]);
})->throws(ValidationException::class);

test('stock delivery item checks all the delivered quantity', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'CHECK-ALL', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemAsChecked::make()->action($stockDelivery->items()->first());

    expect((float) $stockDeliveryItem->unit_quantity_checked)->toBe(10.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
        ->and($stockDeliveryItem->checked_at)->not->toBeNull()
        ->and($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::CHECKED);
});

test('stock delivery item places all the remaining checked quantity in one location', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-ALL', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    $locationOrgStock  = createLocationOrgStockFor($this, $stockDeliveryItem);

    $stockDeliveryItem = SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem, [
        'location_org_stock_id' => $locationOrgStock->id,
    ]);

    $sowing = $stockDeliveryItem->sowings()->first();

    expect((float) $stockDeliveryItem->unit_quantity_placed)->toBe(10.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::PLACED)
        ->and($stockDeliveryItem->sowings()->count())->toBe(1)
        ->and($sowing->location_id)->toBe($locationOrgStock->location_id)
        ->and((float) $sowing->quantity)->toBe(10.0)
        ->and($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKED_IN);
});

test('placed stock delivery item can have more checked and booked in while the delivery is booking in', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'BOOK-MORE', [10, 5]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->orderBy('id')->skip(1)->first(), ['unit_quantity_checked' => 5]);
    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->orderBy('id')->first(), ['unit_quantity_checked' => 10]);
    $locationOrgStock  = createLocationOrgStockFor($this, $stockDeliveryItem);
    $stockDeliveryItem = SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem, ['location_org_stock_id' => $locationOrgStock->id]);

    expect($stockDelivery->fresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

    $resource = StockDeliveryItemResource::make($stockDeliveryItem)->toArray(request());
    expect($resource['checkedRoute'])->not->toBeNull()
        ->and(collect($resource['locations'])->pluck('location_code'))->toContain($locationOrgStock->location->code);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDeliveryItem, ['unit_quantity_checked' => 12]);
    expect($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::CHECKED);

    $stockDeliveryItem = SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem, ['location_org_stock_id' => $locationOrgStock->id]);
    expect((float) $stockDeliveryItem->unit_quantity_placed)->toBe(12.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::PLACED);
});

test('stock delivery item is booked in to a location the org stock did not have and gets associated to it', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-NEW-LOCATION', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    $warehouse         = Warehouse::where('organisation_id', $this->organisation->id)->first() ?? StoreWarehouse::make()->action($this->organisation, Warehouse::factory()->definition());
    $location          = StoreLocation::make()->action($warehouse, Location::factory()->definition());

    expect(LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->where('location_id', $location->id)->exists())->toBeFalse();

    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 4, 'location_id' => $location->id]);
    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 6, 'location_id' => $location->id]);

    $locationOrgStock = LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->where('location_id', $location->id)->first();

    expect($locationOrgStock)->not->toBeNull()
        ->and((float) $locationOrgStock->quantity)->toBe(10.0)
        ->and($stockDeliveryItem->sowings()->where('location_id', $location->id)->count())->toBe(2)
        ->and((float) $stockDeliveryItem->unit_quantity_placed)->toBe(10.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::PLACED);
});

test('stock delivery item booked in with set as picking location flags that location as the picking location', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-SET-PICKING', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    $warehouse         = Warehouse::where('organisation_id', $this->organisation->id)->first() ?? StoreWarehouse::make()->action($this->organisation, Warehouse::factory()->definition());
    $location          = StoreLocation::make()->action($warehouse, Location::factory()->definition());

    LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->update([
        'default_wholesale_picking_location'    => false,
        'default_dropshipping_picking_location' => false,
    ]);

    expect((new StockDeliveryItemResource($stockDeliveryItem))->resolve()['has_picking_location'])->toBeFalse();

    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, [
        'quantity'                => 4,
        'location_id'             => $location->id,
        'set_as_picking_location' => true,
    ]);

    $locationOrgStock = LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->where('location_id', $location->id)->first();

    $firstByCode = StoreLocation::make()->action($warehouse, array_merge(Location::factory()->definition(), ['code' => '0-first-by-code']));
    \App\Actions\Inventory\LocationOrgStock\StoreLocationOrgStock::make()->action($stockDeliveryItem->orgStock, $firstByCode, []);

    $resource = (new StockDeliveryItemResource($stockDeliveryItem->fresh()))->resolve();

    expect($locationOrgStock->default_wholesale_picking_location)->toBeTrue()
        ->and($locationOrgStock->default_dropshipping_picking_location)->toBeTrue()
        ->and($resource['has_picking_location'])->toBeTrue()
        ->and($resource['locations']->first()->location_id)->toBe($location->id);
});

test('stock delivery item is checked and placed in SKOs while its quantities stay in units', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-IN-SKOS', [72]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = $stockDelivery->items()->first();
    $packedIn          = $stockDeliveryItem->orgStock->packed_in;
    $stockDeliveryItem->orgStock->update(['packed_in' => 6]);
    $stockDeliveryItem = $stockDeliveryItem->fresh();

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDeliveryItem, ['sko_quantity_checked' => 12]);
    expect((float) $stockDeliveryItem->unit_quantity_checked)->toBe(72.0);

    $locationOrgStock  = createLocationOrgStockFor($this, $stockDeliveryItem);
    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 4, 'location_org_stock_id' => $locationOrgStock->id]);

    expect((float) $locationOrgStock->fresh()->quantity)->toBe(4.0)
        ->and((float) $stockDeliveryItem->unit_quantity_placed)->toBe(24.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::CHECKED);

    $stockDeliveryItem = SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem, ['location_org_stock_id' => $locationOrgStock->id]);

    expect((float) $locationOrgStock->fresh()->quantity)->toBe(12.0)
        ->and((float) $stockDeliveryItem->unit_quantity_placed)->toBe(72.0)
        ->and($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::PLACED);

    $stockDeliveryItem->orgStock->update(['packed_in' => $packedIn]);
});

test('stock delivery item that did not arrive is checked as zero SKOs', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'CHECK-ZERO-SKOS', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['sko_quantity_checked' => 0]);

    expect($stockDeliveryItem->state)->toBe(StockDeliveryItemStateEnum::NOT_RECEIVED);
});

test('stock delivery items are placed only in a working location that holds stock, in a warehouse the user books in, and a new location link records who made it', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-GUARDS', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);
    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);

    $warehouse      = Warehouse::where('organisation_id', $this->organisation->id)->oldest('id')->first() ?? StoreWarehouse::make()->action($this->organisation, Warehouse::factory()->definition());
    $otherWarehouse = StoreWarehouse::make()->action($this->organisation, Warehouse::factory()->definition());
    $broken         = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $noStock        = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $working        = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $elsewhere      = StoreLocation::make()->action($otherWarehouse, Location::factory()->definition());
    $broken->update(['status' => LocationStatusEnum::BROKEN]);
    $noStock->update(['allow_stocks' => false]);

    foreach ([$broken, $noStock] as $location) {
        expect(fn () => UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem->refresh(), ['quantity' => 1, 'location_id' => $location->id]))->toThrow(ValidationException::class);
    }
    expect(fn () => SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem->refresh(), ['location_id' => $broken->id]))->toThrow(ValidationException::class)
        ->and(LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->whereIn('location_id', [$broken->id, $noStock->id])->exists())->toBeFalse();

    $clerk = User::factory()->create(['group_id' => $this->group->id, 'status' => true]);
    $clerk->stats()->create();
    allowGoodsInOn($warehouse, $clerk);

    expect(UpsertStockDeliveryItemPlaced::locationRefusal($stockDeliveryItem, null, $elsewhere->id, $clerk->refresh()))->toBe(['location_id', __('You can not book in stock in the warehouse of that location.')])
        ->and(UpsertStockDeliveryItemPlaced::locationRefusal($stockDeliveryItem, null, $working->id, $clerk))->toBeNull();

    $user = $this->adminGuest->getUser();
    allowGoodsInOn($warehouse, $user);
    actingAs($user->refresh());

    $this->patchJson(route('grp.models.stock-delivery-item.place', $stockDeliveryItem->id), ['quantity' => 2, 'location_id' => $working->id])->assertOk();

    $associate = DB::table('org_stock_movements')
        ->where('org_stock_id', $stockDeliveryItem->org_stock_id)
        ->where('location_id', $working->id)
        ->where('type', OrgStockMovementTypeEnum::ASSOCIATE->value)
        ->first();

    expect($associate)->not->toBeNull()
        ->and($associate->user_id)->toBe($user->id)
        ->and((float) $stockDeliveryItem->refresh()->unit_quantity_placed)->toBeGreaterThan(0.0);
});

test('stock delivery item can not be placed without a location', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACE-ALL-NO-LOCATION', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    SetStockDeliveryItemAsPlaced::make()->action($stockDeliveryItem, []);
})->throws(ValidationException::class);

test('UI show stock delivery items exposes the placement and sowings data', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'PLACEMENT-UI', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    $locationOrgStock  = createLocationOrgStockFor($this, $stockDeliveryItem);

    UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, [
        'quantity'              => 4,
        'location_org_stock_id' => $locationOrgStock->id,
    ]);

    allowGoodsInOn($locationOrgStock->warehouse, $this->adminGuest->getUser());

    $this->withoutExceptionHandling();
    $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('queryBuilderProps.items.columns.2.key', 'quantity')
            ->where('queryBuilderProps.items.columns.3.key', 'checked_quantity')
            ->where('queryBuilderProps.items.columns.4.key', 'placed_quantity')
            ->where('pageHead.actions', fn ($actions) => collect($actions)->contains('key', 'book_in_link')));

    $response = $this->get(route('grp.org.warehouses.show.incoming.stock_deliveries.show', [
        $this->organisation->slug,
        $locationOrgStock->warehouse->slug,
        $stockDelivery->slug,
    ]));

    $response->assertInertia(function (AssertableInertia $page) use ($locationOrgStock) {
        $page
            ->component('Procurement/StockDelivery')
            ->where('queryBuilderProps.pending_items.columns.4.key', 'sowings')
            ->where('queryBuilderProps.pending_items.columns.5.key', 'checked_unit')
            ->where('queryBuilderProps.pending_items.columns.6.key', 'placement')
            ->has(
                StockDeliveryTabsEnum::PENDING_ITEMS->value.'.data',
                1,
                fn (AssertableInertia $page) => $page
                    ->where('placement_remaining', 6)
                    ->where('has_available_qty', true)
                    ->where('is_editable', true)
                    ->where('placeAllRoute.name', 'grp.models.stock-delivery-item.place-all')
                    ->where('checkAllRoute.name', 'grp.models.stock-delivery-item.set-all-checked')
                    ->where('warehouse_slug', $locationOrgStock->warehouse->slug)
                    ->has('locations.0.warehouse_slug')
                    ->has('sowings.0.undo_sowing_route')
                    ->where('sowings.0.quantity', 4)
                    ->where('sowings.0.location_code', $locationOrgStock->location->code)
                    ->etc()
            );
    });
});

test('UI edit org supplier relationship (not owned)', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_suppliers.edit', [$this->organisation->slug, $this->orgSupplier->slug]));

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('EditModel')
        ->where('formData.args.updateRoute.name', 'grp.models.supplier.update')
        ->where('formData.blueprint', function ($blueprint) {
            $fields = collect($blueprint)->flatMap(fn ($section) => $section['fields'] ?? []);

            return $fields['status']['updateRoute']['name'] === 'grp.models.org_supplier.update'
                && $fields['purchase_order_reference_format']['updateRoute']['name'] === 'grp.models.org_supplier.update'
                && $fields->has('purchase_order_last_number');
        }));
});

test('UI create org supplier picker page', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.procurement.org_suppliers.create', [$this->organisation->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Procurement/CreateOrgSupplier')
            ->has('title')
            ->has('data')
            ->where('pageHead.title', 'Add suppliers');
    });
});

test('adopt a free supplier into the organisation', function () {
    $foreignAgent   = StoreAgent::make()->action($this->group, Agent::factory()->definition());
    $foreignSupplier = StoreSupplier::make()->action($foreignAgent, Supplier::factory()->definition());

    expect(OrgSupplier::where('organisation_id', $this->organisation->id)->where('supplier_id', $foreignSupplier->id)->exists())->toBeFalse();

    $this->withoutExceptionHandling();
    $this->post(route('grp.models.org.org_supplier.store', [$this->organisation->id, $foreignSupplier->id]))
        ->assertSessionHasNoErrors();

    $orgSupplier = OrgSupplier::where('organisation_id', $this->organisation->id)
        ->where('supplier_id', $foreignSupplier->id)
        ->first();

    expect($orgSupplier)->not->toBeNull();
});

test('a supplier without an agent is switched off and on from its edit page', function () {
    $supplier    = StoreSupplier::make()->action($this->group, Supplier::factory()->definition());
    $orgSupplier = OrgSupplier::where('organisation_id', $this->organisation->id)->where('supplier_id', $supplier->id)->first()
        ?? StoreOrgSupplier::make()->action($this->organisation, $supplier);
    $orgSupplier->update(['status' => false]);

    $blueprint = $this->get(route('grp.org.procurement.org_suppliers.edit', [$this->organisation->slug, $orgSupplier->slug]))
        ->viewData('page')['props']['formData']['blueprint'];
    $statusField = collect($blueprint)->pluck('fields.status')->filter()->first();

    expect($statusField['value'])->toBeFalse()
        ->and($statusField['updateRoute'])->toBe(['name' => 'grp.models.org_supplier.update', 'parameters' => $orgSupplier->id]);

    $this->patch(route('grp.models.org_supplier.update', $orgSupplier->id), ['status' => true])->assertSessionHasNoErrors();

    expect($orgSupplier->refresh()->status)->toBeTrue();
});

test('agent organisation manages its own supplier identity', function () {
    $ownAgent = StoreAgent::make()->action($this->group, Agent::factory()->definition());

    StoreOrgAgent::make()->action($ownAgent->organisation, $ownAgent, []);

    $ownSupplier = StoreSupplier::make()->action($ownAgent, Supplier::factory()->definition());

    $orgSupplier = OrgSupplier::where('organisation_id', $ownAgent->organisation_id)
        ->where('supplier_id', $ownSupplier->id)
        ->firstOrFail();

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.agent.org_suppliers.edit', [$ownAgent->organisation->slug, $orgSupplier->supplier->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has(
                'formData',
                fn (AssertableInertia $page) => $page
                    ->where('args.updateRoute.name', 'grp.models.supplier.update')
                    ->has('blueprint.0.fields.code')
                    ->etc()
            );
    });

    $this->patch(route('grp.models.supplier.update', $ownSupplier->id), [
        'company_name' => 'Renamed Own Supplier',
    ])->assertSessionHasNoErrors();

    expect($ownSupplier->fresh()->company_name)->toBe('Renamed Own Supplier');
});

test('current supplier sku cost distrusts implausible supplier cost and falls back to sku_value', function () {
    $stockHasSupplierProduct = StockHasSupplierProduct::firstOrCreate(
        ['stock_id' => $this->stock->id, 'supplier_product_id' => $this->supplierProduct->id],
        ['available' => true]
    );
    OrgStockHasOrgSupplierProduct::firstOrCreate(
        ['org_stock_id' => $this->orgStocks[0]->id, 'org_supplier_product_id' => $this->orgSupplierProduct->id],
        ['stock_has_supplier_product_id' => $stockHasSupplierProduct->id, 'status' => true, 'local_priority' => 0]
    );
    OrgStockHasOrgSupplierProduct::where('org_stock_id', $this->orgStocks[0]->id)
        ->update(['status' => DB::raw('org_supplier_product_id = '.$this->orgSupplierProduct->id)]);
    $this->supplierProduct->updateQuietly(['is_available' => true]);
    $this->orgSupplierProduct->updateQuietly(['is_available' => true]);

    $orgStock = $this->orgStocks[0]->fresh();
    $orgStock->updateQuietly(['sku_value' => 4, 'packed_in' => 1]);

    $exchange = \App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange::run(
        $this->supplierProduct->currency,
        $orgStock->organisation->currency
    );

    $this->supplierProduct->updateQuietly(['cost' => 5 / $exchange, 'extra_costs' => 0]);
    \App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost::run($orgStock);
    expect((float) $orgStock->fresh()->current_supplier_sku_cost)->toEqualWithDelta(5.0, 0.01);

    $this->supplierProduct->updateQuietly(['cost' => 237 / $exchange]);
    \App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost::run($orgStock->fresh());
    expect((float) $orgStock->fresh()->current_supplier_sku_cost)->toEqualWithDelta(4.0, 0.001);
});

test('current supplier sku cost skips a preferred supplier product that is no longer available', function () {
    $tradeUnit = StoreTradeUnit::make()->action($this->group, TradeUnit::factory()->definition());
    $stock     = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]));
    SyncStockTradeUnits::run($stock, [$tradeUnit->id => ['quantity' => 1]]);
    $orgStock = createOrgStocks($this->organisation, [$stock])[0];
    $orgStock->updateQuietly(['sku_value' => 1, 'packed_in' => 1]);

    $exchange = \App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange::run(
        $this->orgSupplier->supplier->currency,
        $orgStock->organisation->currency
    );

    $link = function (string $code, float $cost, int $priority) use ($tradeUnit, $stock, $orgStock, $exchange) {
        $supplierProduct = StoreSupplierProduct::make()->action($this->orgSupplier->supplier, [
            'code'             => $code,
            'name'             => $code,
            'cost'             => $cost / $exchange,
            'trade_units'      => [$tradeUnit->id],
            'units_per_pack'   => 1,
            'units_per_carton' => 10
        ]);
        $supplierProduct->updateQuietly(['extra_costs' => 0]);
        $orgSupplierProduct = OrgSupplierProduct::where('org_supplier_id', $this->orgSupplier->id)
            ->where('supplier_product_id', $supplierProduct->id)->first()
            ?? StoreOrgSupplierProduct::make()->action($this->orgSupplier, $supplierProduct);
        $stockHasSupplierProduct = StockHasSupplierProduct::firstOrCreate(
            ['stock_id' => $stock->id, 'supplier_product_id' => $supplierProduct->id],
            ['available' => true]
        );
        OrgStockHasOrgSupplierProduct::updateOrCreate(
            ['org_stock_id' => $orgStock->id, 'org_supplier_product_id' => $orgSupplierProduct->id],
            ['stock_has_supplier_product_id' => $stockHasSupplierProduct->id, 'status' => true, 'local_priority' => $priority]
        );

        return $supplierProduct;
    };

    $oldPreferred = $link('ini-060-old', 0.5, 10);
    $link('ini-060-current', 1.2, 0);

    \App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost::run($orgStock->fresh());
    expect((float) $orgStock->fresh()->current_supplier_sku_cost)->toEqualWithDelta(0.5, 0.01);

    $oldPreferred->updateQuietly(['is_available' => false]);
    \App\Actions\Inventory\OrgStock\Hydrators\OrgStockHydrateCurrentSupplierSkuCost::run($orgStock->fresh());
    expect((float) $orgStock->fresh()->current_supplier_sku_cost)->toEqualWithDelta(1.2, 0.01);
});

test('an agent sees and prints only the published labels of the SKOs it buys for us', function () {
    $this->orgSupplierProduct->updateQuietly(['org_agent_id' => $this->orgAgent->id, 'state' => 'active']);
    $stockHasSupplierProduct = StockHasSupplierProduct::firstOrCreate(
        ['stock_id' => $this->stock->id, 'supplier_product_id' => $this->supplierProduct->id],
        ['available' => true]
    );
    $orgStock = $this->orgStocks[0];
    OrgStockHasOrgSupplierProduct::updateOrCreate(
        ['org_stock_id' => $orgStock->id, 'org_supplier_product_id' => $this->orgSupplierProduct->id],
        ['stock_has_supplier_product_id' => $stockHasSupplierProduct->id, 'status' => true, 'local_priority' => 0]
    );

    $foreignStock    = StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => \App\Enums\Goods\Stock\StockStateEnum::ACTIVE]));
    $foreignOrgStock = \App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $foreignStock);

    $layout   = ['orientation' => 'portrait', 'columns' => 1, 'rows' => 1, 'page_margin' => 5, 'gap' => 0, 'fields' => [
        ['source' => 'batch_code', 'text' => 'EXAMPLE-1', 'x' => 0.1, 'y' => 0.1, 'font_size' => 8, 'color' => '#000000'],
        ['source' => 'expiry_date', 'text' => '01/01/2030', 'x' => 0.1, 'y' => 0.3, 'font_size' => 8, 'color' => '#000000'],
    ]];
    $newLabel = fn ($orgStock, string $name, string $state) => \App\Models\Production\ArtefactLabel::create([
        'group_id'        => $orgStock->group_id,
        'organisation_id' => $orgStock->organisation_id,
        'org_stock_id'    => $orgStock->id,
        'stock_id'        => $orgStock->stock_id,
        'name'            => $name,
        'layout'          => $layout,
        'state'           => $state,
    ]);
    $published = $newLabel($orgStock, 'Box', 'published');
    $newLabel($orgStock, 'Draft', 'raw');
    $foreign = $newLabel($foreignOrgStock, 'Not theirs', 'published');

    expect(\App\Actions\Procurement\AgentLabel\GetAgentOrgStocks::run($this->agent)->pluck('org_stocks.id')->all())
        ->toContain($orgStock->id)
        ->not->toContain($foreignOrgStock->id);

    $agentOrganisation = $this->agent->organisation;
    actingAs($this->adminGuest->getUser());

    get(route('grp.org.agent.agent_labels.index', $agentOrganisation->slug))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use ($orgStock, $published) {
            $page->component('Org/Procurement/AgentLabels')
                ->where('data.org_stocks', fn ($orgStocks) => collect($orgStocks)->pluck('id')->contains($orgStock->id)
                    && collect(collect($orgStocks)->firstWhere('id', $orgStock->id)['labels'])->pluck('id')->all() === [$published->id]
                    && collect($orgStocks)->firstWhere('id', $orgStock->id)['labels'][0]['run_sources'] === ['batch_code', 'expiry_date']);
        });

    get(route('grp.org.agent.agent_labels.pdf', [$agentOrganisation->slug, $orgStock->id, $published->id, 'batch_code' => 'B-7', 'expiry_date' => '2027-09-24']))
        ->assertOk();
    get(route('grp.org.agent.agent_labels.pdf', [$agentOrganisation->slug, $orgStock->id, $published->id, 'batch_code' => 'B-7']))
        ->assertStatus(422);
    get(route('grp.org.agent.agent_labels.pdf', [$agentOrganisation->slug, $foreignOrgStock->id, $foreign->id]))
        ->assertNotFound();
    get(route('grp.org.procurement.agent_labels.index', $this->organisation->slug))
        ->assertNotFound();
});

test('agent organisation creates a supplier under its own agent', function () {
    $ownAgent = StoreAgent::make()->action($this->group, Agent::factory()->definition());

    $this->withoutExceptionHandling();
    $this->get(route('grp.org.agent.org_suppliers.create_new', [$ownAgent->organisation->slug]))
        ->assertOk();

    $storeData = Supplier::factory()->definition();
    $this->post(route('grp.models.agent.supplier.store', $ownAgent->id), $storeData)
        ->assertSessionHasNoErrors();

    expect(Supplier::where('agent_id', $ownAgent->id)->where('code', $storeData['code'])->exists())->toBeTrue();
});

describe('shopping list', function () {
    beforeEach(function () {
        $stockHasSupplierProduct = StockHasSupplierProduct::firstOrCreate(
            ['stock_id' => $this->stock->id, 'supplier_product_id' => $this->supplierProduct->id],
            ['available' => true]
        );

        OrgStockHasOrgSupplierProduct::firstOrCreate(
            ['org_stock_id' => $this->orgStocks[0]->id, 'org_supplier_product_id' => $this->orgSupplierProduct->id],
            ['stock_has_supplier_product_id' => $stockHasSupplierProduct->id, 'status' => true, 'local_priority' => 0]
        );
    });

    test('store shopping list item denormalises and snapshots', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, [
            'quantity_units' => 100,
        ]);

        expect($item)->toBeInstanceOf(ShoppingListItem::class)
            ->and($item->group_id)->toBe($this->orgSupplierProduct->group_id)
            ->and($item->organisation_id)->toBe($this->orgSupplierProduct->organisation_id)
            ->and($item->org_supplier_product_id)->toBe($this->orgSupplierProduct->id)
            ->and($item->supplier_product_id)->toBe($this->supplierProduct->id)
            ->and($item->supplier_id)->toBe($this->supplierProduct->supplier_id)
            ->and($item->agent_id)->toBe($this->agent->id)
            ->and($item->units_per_pack_snapshot)->toBe($this->supplierProduct->units_per_pack)
            ->and($item->units_per_carton_snapshot)->toBe($this->supplierProduct->units_per_carton)
            ->and((float) $item->quantity_units)->toBe(100.0)
            ->and($item->state)->toBe(ShoppingListItemStateEnum::OPEN);

        return $item;
    });

    test('update shopping list item while open', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 50]);

        $item = UpdateShoppingListItem::make()->action($item, ['quantity_units' => 75, 'notes' => 'more please']);

        expect((float) $item->quantity_units)->toBe(75.0)
            ->and($item->notes)->toBe('more please');

        return $item;
    });

    test('propose dismiss requires a reason', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 10]);

        expect(fn () => ProposeDismissShoppingListItem::make()->action($item, []))
            ->toThrow(ValidationException::class);
    });

    test('propose dismiss, reinstate, propose again, accept', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 10]);

        $item = ProposeDismissShoppingListItem::make()->action($item, ['dismiss_reason' => 'not needed right now']);
        expect($item->state)->toBe(ShoppingListItemStateEnum::DISMISS_PROPOSED)
            ->and($item->dismiss_reason)->toBe('not needed right now');

        $item = ResolveDismissShoppingListItem::make()->action($item, false);
        expect($item->state)->toBe(ShoppingListItemStateEnum::OPEN)
            ->and($item->dismiss_reason)->toBeNull()
            ->and($item->dismiss_proposed_at)->toBeNull();

        $item = ProposeDismissShoppingListItem::make()->action($item, ['dismiss_reason' => 'still not needed']);
        $item = ResolveDismissShoppingListItem::make()->action($item, true);

        expect($item->state)->toBe(ShoppingListItemStateEnum::DISMISSED)
            ->and($item->resolved_at)->not->toBeNull();
    });

    test('delete shopping list item while open', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 10]);

        DeleteShoppingListItem::make()->action($item);

        expect(ShoppingListItem::find($item->id))->toBeNull();
    });

    test('shopping list item routes resolve the item behind the organisation segment', function () {
        $item         = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 10]);
        $organisation = $this->agent->organisation->slug;

        $this->patch(route('grp.org.agent.shopping_list.update', [$organisation, $item->id]), ['quantity_units' => 25])
            ->assertRedirect();
        expect((float) $item->fresh()->quantity_units)->toBe(25.0);

        $this->delete(route('grp.org.agent.shopping_list.destroy', [$organisation, $item->id]))
            ->assertRedirect();
        expect(ShoppingListItem::find($item->id))->toBeNull();
    });

    test('cherry pick full quantity_units creates or reuses purchase order and marks item ordered', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 60]);
        $quantityOrderedBefore = \App\Models\Procurement\PurchaseOrderTransaction::where('org_supplier_product_id', $this->orgSupplierProduct->id)->pluck('quantity_ordered', 'id');

        $result = CherryPickShoppingListItems::make()->action($this->agent, [
            ['id' => $item->id],
        ]);

        expect($result['picked'])->toBe(1)
            ->and($result['skipped'])->toBe([])
            ->and($result['purchase_orders'])->toHaveCount(1);

        $purchaseOrder = $result['purchase_orders'][0];
        $orgSupplier   = OrgSupplier::where('organisation_id', $this->orgSupplierProduct->organisation_id)
            ->where('supplier_id', $this->supplierProduct->supplier_id)
            ->whereNotNull('org_agent_id')
            ->firstOrFail();
        expect($purchaseOrder->parent_type)->toBe('OrgSupplier')
            ->and($purchaseOrder->parent_id)->toBe($orgSupplier->id);

        $item = $item->fresh();
        expect($item->state)->toBe(ShoppingListItemStateEnum::ORDERED)
            ->and($item->purchase_order_transaction_id)->not->toBeNull();

        $transaction = $item->purchase_order_transaction_id
            ? \App\Models\Procurement\PurchaseOrderTransaction::find($item->purchase_order_transaction_id)
            : null;
        expect($transaction)->not->toBeNull()
            ->and((float) $transaction->quantity_ordered - (float) ($quantityOrderedBefore[$transaction->id] ?? 0))->toBe(60.0);
    });

    test('cherry pick partial quantity_units splits the line and keeps parent created_at', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 100]);
        $originalCreatedAt = $item->created_at;

        $result = CherryPickShoppingListItems::make()->action($this->agent, [
            ['id' => $item->id, 'quantity_units' => 40],
        ]);

        expect($result['picked'])->toBe(1);

        $item = $item->fresh();
        expect($item->state)->toBe(ShoppingListItemStateEnum::ORDERED)
            ->and((float) $item->quantity_units)->toBe(40.0);

        $child = ShoppingListItem::where('parent_id', $item->id)->first();
        expect($child)->not->toBeNull()
            ->and((float) $child->quantity_units)->toBe(60.0)
            ->and($child->state)->toBe(ShoppingListItemStateEnum::OPEN)
            ->and($child->created_at->eq($originalCreatedAt))->toBeTrue();
    });

    test('shopping list index page renders', function () {
        $this->withoutExceptionHandling();
        $response = $this->get(route('grp.org.procurement.shopping_list.index', [$this->organisation->slug]));

        $response->assertInertia(function (AssertableInertia $page) {
            $page->component('Procurement/ShoppingListItems');
        });
    });

    test('cherry pick puts agent lines on the org supplier in process purchase order and reuses it', function () {
        $item1 = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 30]);
        $again = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 20]);

        expect($again->id)->toBe($item1->id)
            ->and((float) $again->quantity_units)->toBe(20.0)
            ->and(ShoppingListItem::where('org_supplier_product_id', $this->orgSupplierProduct->id)->where('state', ShoppingListItemStateEnum::OPEN)->count())->toBe(1);

        $result = CherryPickShoppingListItems::make()->action($this->agent, [
            ['id' => $item1->id],
        ]);

        expect($result['purchase_orders'])->toHaveCount(1)
            ->and($result)->not->toHaveKey('agent_supplier_purchase_orders');
        $purchaseOrder = $result['purchase_orders'][0];
        expect($purchaseOrder->state)->toBe(PurchaseOrderStateEnum::IN_PROCESS)
            ->and($purchaseOrder->parent_type)->toBe('OrgSupplier')
            ->and($purchaseOrder->supplier_id)->toBe($this->supplierProduct->supplier_id);

        $linesBefore = $purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $this->supplierProduct->id)->count();
        $item2       = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 15]);

        $result2 = CherryPickShoppingListItems::make()->action($this->agent, [
            ['id' => $item2->id],
        ]);

        expect($item2->id)->not->toBe($item1->id)
            ->and($result2['purchase_orders'])->toHaveCount(1)
            ->and($result2['purchase_orders'][0]->id)->toBe($purchaseOrder->id);

        $transaction1 = \App\Models\Procurement\PurchaseOrderTransaction::find($item1->fresh()->purchase_order_transaction_id);
        $transaction2 = \App\Models\Procurement\PurchaseOrderTransaction::find($item2->fresh()->purchase_order_transaction_id);
        expect($transaction1->purchase_order_id)->toBe($purchaseOrder->id)
            ->and($transaction2->id)->toBe($transaction1->id)
            ->and($purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $this->supplierProduct->id)->count())->toBe($linesBefore);

        $transaction1->replicate()->fill(['quantity_ordered' => 7])->save();

        $dryRun = collect(App\Actions\Procurement\PurchaseOrder\MergeDuplicateDraftPurchaseOrderLines::make()->handle(dryRun: true))->firstWhere('purchase_order', $purchaseOrder->reference);
        expect($dryRun['kept'])->toBe(7.0)
            ->and($purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $this->supplierProduct->id)->count())->toBe($linesBefore + 1);

        App\Actions\Procurement\PurchaseOrder\MergeDuplicateDraftPurchaseOrderLines::make()->handle();

        $joined = $purchaseOrder->purchaseOrderTransactions()->where('supplier_product_id', $this->supplierProduct->id)->get();
        expect($joined)->toHaveCount(1)
            ->and($joined->first()->id)->toBe($transaction1->id)
            ->and((float) $joined->first()->quantity_ordered)->toBe(7.0)
            ->and($item2->fresh()->purchase_order_transaction_id)->toBe($transaction1->id);
    });

    test('shopping list board exposes the open agent purchase orders for a supplier', function () {
        $item = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 30]);

        $result = CherryPickShoppingListItems::make()->action($this->agent, [
            ['id' => $item->id],
        ]);

        $secondItem = StoreShoppingListItem::make()->action($this->orgSupplierProduct, ['quantity_units' => 15]);

        $response = $this->get(route('grp.org.agent.shopping_list.board', [$this->agent->organisation->slug]));

        $response->assertInertia(function (AssertableInertia $page) use ($secondItem, $result) {
            $agents = $page->toArray()['props']['agents'];
            $supplier = collect($agents[0]['suppliers'])->firstWhere('supplier_id', $secondItem->supplier_id);
            expect($supplier)->not->toHaveKey('open_agent_supplier_purchase_order')
                ->and(collect($supplier['open_agent_purchase_orders'])->pluck('id')->all())->toContain($result['purchase_orders'][0]->id);
        });
    });

    test('shopping list board renders for group and agent organisation', function () {
        $this->withoutExceptionHandling();

        $this->get(route('grp.supply-chain.shopping_list.board'))
            ->assertInertia(function (AssertableInertia $page) {
                $page->component('SupplyChain/ShoppingListBoard');
            });

        $this->get(route('grp.org.agent.shopping_list.board', [$this->agent->organisation->slug]))
            ->assertInertia(function (AssertableInertia $page) {
                $page->component('Procurement/ShoppingListBoard');
            });
    });
});

describe('stock delivery costing checklist', function () {
    beforeEach(function () {
        $orgSupplier = $this->orgSupplier;
        $this->costingStockDelivery = StoreStockDelivery::make()->action($orgSupplier, [
            'reference' => 'COSTING-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
        ], strict: false);
    });

    test('storing cost rows syncs delivery costs and derives is_costed', function () {
        $stockDelivery = $this->costingStockDelivery;

        $agentInvoice = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'        => StockDeliveryCostTypeEnum::AGENT_INVOICE->value,
            'amount'      => 1000,
            'received_at' => now(),
        ]);
        $shipping = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'        => StockDeliveryCostTypeEnum::SHIPPING->value,
            'amount'      => 200,
            'received_at' => now(),
        ]);

        $stockDelivery->refresh();
        expect($agentInvoice)->toBeInstanceOf(StockDeliveryCost::class)
            ->and($stockDelivery->costs()->count())->toBe(2)
            ->and($stockDelivery->is_costed)->toBeFalse();

        $duty = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'  => StockDeliveryCostTypeEnum::DUTY->value,
            'is_na' => true,
        ]);

        $stockDelivery->refresh();
        expect($duty->is_na)->toBeTrue()
            ->and($stockDelivery->is_costed)->toBeTrue();

        UpdateStockDeliveryCost::make()->action($shipping, ['received_at' => null]);
        expect($stockDelivery->refresh()->is_costed)->toBeFalse();
    });

    test('costing a delivery leaves the amounts of its purchase orders as ordered and only tells them they are costed (INI-236)', function () {
        $stockDelivery  = $this->costingStockDelivery;
        $orgSupplier    = $this->orgSupplier;
        $costFields     = ['cost_items', 'cost_extra', 'cost_shipping', 'cost_duties', 'cost_tax', 'cost_total'];
        $purchaseOrders = collect([300, 700])->map(function (int $ordered) use ($orgSupplier, $stockDelivery) {
            $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'INI-236-'.uniqid()]), strict: false);
            $purchaseOrder->updateQuietly(['cost_items' => $ordered, 'cost_total' => $ordered]);
            $stockDelivery->purchaseOrders()->syncWithoutDetaching([$purchaseOrder->id]);

            return $purchaseOrder->refresh();
        });
        $asOrdered = $purchaseOrders->mapWithKeys(fn (PurchaseOrder $purchaseOrder) => [$purchaseOrder->id => $purchaseOrder->only($costFields)]);
        $current   = fn () => $purchaseOrders->mapWithKeys(fn (PurchaseOrder $purchaseOrder) => [$purchaseOrder->id => $purchaseOrder->refresh()->only($costFields)]);
        $costed    = fn () => $purchaseOrders->map(fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->refresh()->is_costed)->all();

        $stockDelivery->updateQuietly([
            'state'         => StockDeliveryStateEnum::PLACED,
            'placed_at'     => now(),
            'is_costed'     => true,
            'cost_items'    => 1000,
            'cost_shipping' => 200,
            'cost_extra'    => 50,
            'cost_total'    => 1250,
        ]);
        UpdatePurchaseOrdersCostedFromStockDelivery::run($stockDelivery->refresh());

        expect($costed())->toBe([true, true])
            ->and($current()->all())->toEqual($asOrdered->all());

        StockDeliveriesHydrateCosts::run($stockDelivery);

        expect($costed())->toBe([true, true])
            ->and($current()->all())->toEqual($asOrdered->all());

        $stockDelivery->updateQuietly(['is_costed' => false]);
        UpdatePurchaseOrdersCostedFromStockDelivery::run($stockDelivery);

        expect($costed())->toBe([false, false])
            ->and($current()->all())->toEqual($asOrdered->all());
    });

    test('the agent or supplier invoice waiting for its invoice takes an estimate that lets put-away through until the real invoice replaces it', function () {
        $stockDelivery = $this->costingStockDelivery;
        $stockDelivery->update(['created_at' => StockDelivery::COSTS_REQUIRED_FROM]);

        $invoice = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'                   => StockDeliveryCostTypeEnum::AGENT_INVOICE->value,
            'is_waiting_for_invoice' => true,
        ]);
        expect($stockDelivery->refresh()->costsMissing())->toContain('Agent or supplier invoice');

        $invoice = UpdateStockDeliveryCost::make()->action($invoice, ['amount' => 13320]);
        expect($invoice->is_estimate)->toBeTrue()
            ->and($invoice->is_waiting_for_invoice)->toBeTrue()
            ->and($invoice->received_at)->not->toBeNull()
            ->and($stockDelivery->refresh()->costsMissing())->not->toContain('Agent or supplier invoice');

        $invoice = UpdateStockDeliveryCost::make()->action($invoice, [
            'amount'                 => 6500,
            'received_at'            => today()->toDateString(),
            'is_waiting_for_invoice' => false,
        ]);
        expect($invoice->is_estimate)->toBeFalse()
            ->and($invoice->is_waiting_for_invoice)->toBeFalse()
            ->and((float) $invoice->amount)->toBe(6500.0);
    });

    test('costs in another currency are converted to the delivery currency', function () {
        $stockDelivery = $this->costingStockDelivery;
        $otherCurrency = Currency::whereNotIn('id', [$stockDelivery->currency_id, $stockDelivery->organisation->currency_id])->first();

        $shipping = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'        => StockDeliveryCostTypeEnum::SHIPPING->value,
            'amount'      => 100,
            'currency_id' => $otherCurrency->id,
            'exchange'    => 1.5,
        ]);

        expect($shipping->currency_id)->toBe($otherCurrency->id)
            ->and($shipping->amountInDeliveryCurrency())->toBe(150.0);

        $shipping = UpdateStockDeliveryCost::make()->action($shipping, ['currency_id' => $stockDelivery->currency_id]);

        expect($shipping->currency_id)->toBeNull()
            ->and($shipping->exchange)->toBeNull()
            ->and($shipping->amountInDeliveryCurrency())->toBe(100.0);
    });

    test('changing the invoice exchange rate reconverts the items to the organisation currency', function () {
        $stockDelivery = $this->costingStockDelivery;
        $orgStock      = OrgStock::where('organisation_id', $stockDelivery->organisation_id)->first();
        $item          = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::IN_PROCESS], strict: false);
        $item          = UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 40], strict: false);

        UpdateStockDelivery::make()->action($stockDelivery, ['org_exchange' => 2.5]);

        $item->refresh();
        expect((float) $stockDelivery->refresh()->org_exchange)->toBe(2.5)
            ->and((float) $item->org_exchange)->toBe(2.5)
            ->and((float) $item->org_net_amount)->toBe(100.0);
    });

    test('a cost in the organisation currency keeps its amount through the invoice exchange rate', function () {
        $stockDelivery = $this->costingStockDelivery;
        $stockDelivery->update([
            'currency_id'  => Currency::where('id', '!=', $stockDelivery->organisation->currency_id)->value('id'),
            'org_exchange' => 0.75,
        ]);
        $orgStock = OrgStock::where('organisation_id', $stockDelivery->organisation_id)->first();
        $item     = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::IN_PROCESS], strict: false);
        UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 40], strict: false);

        $shipping = StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'        => StockDeliveryCostTypeEnum::SHIPPING->value,
            'amount'      => 589.98,
            'currency_id' => $stockDelivery->organisation->currency_id,
            'exchange'    => 1.3,
        ]);

        expect(round($shipping->amountInDeliveryCurrency() * 0.75, 2))->toBe(589.98)
            ->and(round((float) $stockDelivery->items()->sum('cost_shipping'), 2))->toBe(786.64);

        UpdateStockDelivery::make()->action($stockDelivery, ['org_exchange' => 0.8]);

        expect(round($shipping->fresh()->amountInDeliveryCurrency() * 0.8, 2))->toBe(589.98)
            ->and(round((float) $stockDelivery->items()->sum('cost_shipping'), 2))->toBe(737.48);
    });

    test('non extra cost types are singletons', function () {
        $stockDelivery = $this->costingStockDelivery;

        StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'   => StockDeliveryCostTypeEnum::SHIPPING->value,
            'amount' => 100,
        ]);

        expect(fn () => StoreStockDeliveryCost::make()->action($stockDelivery, [
            'type'   => StockDeliveryCostTypeEnum::SHIPPING->value,
            'amount' => 50,
        ]))->toThrow(ValidationException::class);

        StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::EXTRA->value, 'label' => 'Fine', 'amount' => 10]);
        $secondExtra = StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::EXTRA->value, 'label' => 'Storage', 'amount' => 20]);

        expect($stockDelivery->costs()->where('type', 'extra')->count())->toBe(2);

        DeleteStockDeliveryCost::make()->action($secondExtra);
        expect($stockDelivery->costs()->where('type', 'extra')->count())->toBe(1);
    });

    test('repair creates checklist rows from legacy cost columns', function () {
        $stockDelivery = $this->costingStockDelivery;
        $stockDelivery->update([
            'placed_at'     => now(),
            'cost_items'    => 500,
            'cost_shipping' => 100,
            'cost_duties'   => 0,
            'is_costed'     => true,
        ]);

        RepairStockDeliveryCostings::make()->handle($stockDelivery->refresh());

        expect($stockDelivery->costs()->count())->toBe(3)
            ->and($stockDelivery->costs()->where('type', 'agent_invoice')->value('amount'))->toBe('500.00')
            ->and($stockDelivery->costs()->where('type', 'shipping')->first()->received_at)->not->toBeNull()
            ->and($stockDelivery->costs()->where('type', 'duty')->first()->is_na)->toBeTrue();
    });

    test('a partner delivery waits for goods in to close it, with the lines that differ from what was sent listed first (HELP-5298)', function () {
        [$fullStock, $shortStock] = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->limit(2)->get();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-CLOSE-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false);
        StoreStockDeliveryItem::make()->action($stockDelivery, null, $fullStock, [
            'unit_quantity'         => 10,
            'unit_quantity_checked' => 10,
            'unit_quantity_placed'  => 10,
            'state'                 => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);
        StoreStockDeliveryItem::make()->action($stockDelivery, null, $shortStock, [
            'unit_quantity'         => 20,
            'unit_quantity_checked' => 15,
            'unit_quantity_placed'  => 15,
            'state'                 => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);

        $warehouse = (new \App\Models\Inventory\Warehouse(['slug' => 'any']))->setRelation('organisation', $stockDelivery->organisation);
        $toClose   = fn () => \Illuminate\Support\Arr::get(\App\Actions\UI\Incoming\GetIncomingHubStockDeliveryWidget::run($warehouse, ['OrgPartner']), 'data._global.to_close.value');
        $toCloseBefore = $toClose();

        UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery->refresh());
        $stockDelivery->refresh();
        $exceptions = CloseStockDeliveryBookingIn::exceptions($stockDelivery);
        expect($toClose())->toBe($toCloseBefore + 1);

        expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::BOOKING_IN)
            ->and($stockDelivery->booked_in_at)->toBeNull()
            ->and(CloseStockDeliveryBookingIn::canBeClosed($stockDelivery))->toBeTrue()
            ->and($exceptions)->toHaveCount(1)
            ->and($exceptions[0]['code'])->toBe($shortStock->code)
            ->and($exceptions[0]['issue'])->toBe('Under delivered');

        $closeRoute = route('grp.models.stock-delivery.close-booking-in', $stockDelivery->id);
        $this->patch($closeRoute)->assertSessionHasErrors('acknowledge_exceptions');
        expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

        $this->patch($closeRoute, ['acknowledge_exceptions' => true])->assertSessionHasNoErrors();
        $stockDelivery->refresh();
        expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and($stockDelivery->booked_in_at)->not->toBeNull();

        $this->patch($closeRoute, ['acknowledge_exceptions' => true])->assertSessionHasErrors('state');
        expect($toClose())->toBe($toCloseBefore);
    });

    test('a partner delivery left waiting to be closed more than 2 days is closed automatically, with a note (HELP-5298)', function () {
        $orgStock = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->firstOrFail();
        $waiting  = fn (string $reference) => tap(StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => $reference.'-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false), function (StockDelivery $stockDelivery) use ($orgStock) {
            StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, [
                'unit_quantity'         => 10,
                'unit_quantity_checked' => 8,
                'unit_quantity_placed'  => 8,
                'state'                 => StockDeliveryItemStateEnum::PLACED,
            ], strict: false);
            UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery->refresh());
        });

        $old = $waiting('PARTNER-AUTO-CLOSE-OLD');
        $this->travel(3)->days();
        $recent = $waiting('PARTNER-AUTO-CLOSE-RECENT');

        expect($old->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN)
            ->and(\App\Actions\GoodsIn\StockDelivery\AutoCloseStockDeliveriesBookingIn::run())->toBeGreaterThanOrEqual(1)
            ->and($old->refresh()->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and(\App\Models\Procurement\ProcurementNote::where('subject_type', $old->getMorphClass())->where('subject_id', $old->id)->latest('id')->value('body'))->toContain('Closed automatically')
            ->and($recent->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

        $this->travelBack();
    });

    test('a partner truck lists the lines of the partner deliveries dispatched that day, and receives and closes them together (HELP-5298)', function () {
        $orgStock = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->firstOrFail();
        $date     = '2019-03-'.str_pad((string) rand(1, 27), 2, '0', STR_PAD_LEFT);
        $delivery = function (?string $dispatchedAt) use ($orgStock) {
            $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
                'reference'     => 'PARTNER-TRUCK-'.StockDelivery::count(),
                'date'          => date('Y-m-d'),
                'state'         => StockDeliveryStateEnum::DISPATCHED,
                'dispatched_at' => $dispatchedAt,
            ], strict: false);
            StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 10, 'state' => StockDeliveryItemStateEnum::DISPATCHED], strict: false);

            return $stockDelivery;
        };

        $morning   = $delivery("$date 08:00:00");
        $afternoon = $delivery("$date 15:00:00");
        $nextDay   = $delivery(\Illuminate\Support\Carbon::parse($date)->addDay()->toDateString().' 08:00:00');
        $undated   = $delivery(null);

        expect(\App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck::deliveries($this->orgPartner, $date)->pluck('id')->sort()->values()->all())->toBe([$morning->id, $afternoon->id])
            ->and(\App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck::truckOf($morning->refresh())['number_deliveries'])->toBe(2)
            ->and(\App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck::truckOf($nextDay->refresh()))->toBeNull()
            ->and(\App\Actions\GoodsIn\StockDelivery\UI\ShowPartnerTruck::truckOf($undated->refresh()))->toBeNull();

        $organisation = $this->orgPartner->organisation;
        $warehouse    = $organisation->warehouses()->oldest('id')->first() ?? \App\Actions\Inventory\Warehouse\StoreWarehouse::run($organisation, \App\Models\Inventory\Warehouse::factory()->definition());
        $this->get(route('grp.org.warehouses.show.incoming.partner_trucks.show', [$organisation->slug, $warehouse->slug, $this->orgPartner->id, $date]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Procurement/PartnerTruck')->has('deliveries', 2)->has('pending_items.data', 2));

        $this->patch(route('grp.models.partner-truck.receive', [$this->orgPartner->id, $date]))->assertSessionHasNoErrors();
        expect($morning->refresh()->state)->toBe(StockDeliveryStateEnum::RECEIVED)
            ->and($afternoon->refresh()->state)->toBe(StockDeliveryStateEnum::RECEIVED)
            ->and($nextDay->refresh()->state)->toBe(StockDeliveryStateEnum::DISPATCHED);

        foreach ([$morning, $afternoon] as $stockDelivery) {
            $stockDelivery->items()->update(['state' => StockDeliveryItemStateEnum::PLACED, 'unit_quantity_checked' => 8, 'unit_quantity_placed' => 8, 'checked_at' => now()]);
            UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery->refresh());
        }

        $closeRoute = route('grp.models.partner-truck.close', [$this->orgPartner->id, $date]);
        $this->patch($closeRoute, ['stock_delivery_ids' => [$morning->id]])->assertSessionHasErrors('acknowledge_exceptions');
        expect($morning->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

        $this->patch($closeRoute, ['stock_delivery_ids' => [$morning->id], 'acknowledge_exceptions' => true])->assertSessionHasNoErrors();
        expect($morning->refresh()->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and($afternoon->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);

        $this->patch($closeRoute, ['stock_delivery_ids' => [$morning->id, $afternoon->id], 'acknowledge_exceptions' => true])->assertSessionHasNoErrors();
        expect($afternoon->refresh()->state)->toBe(StockDeliveryStateEnum::PLACED);
    });

    test('partner delivery costs itself from its line values when booked in', function () {
        $orgStock      = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->first();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-COSTING-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false);
        $item = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, [
            'unit_quantity'        => 72,
            'unit_quantity_placed' => 72,
            'state'                => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);

        $item = UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 134.64], strict: false);

        expect((float) $item->net_amount)->toBe(134.64)
            ->and((float) $item->org_net_amount)->toEqualWithDelta(134.64 * ($item->org_exchange ?? 1), 0.01);

        UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery->refresh());
        CloseStockDeliveryBookingIn::make()->action($stockDelivery->refresh(), ['acknowledge_exceptions' => true]);

        $stockDelivery->refresh();
        expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and($stockDelivery->is_costed)->toBeTrue()
            ->and((float) $stockDelivery->cost_items)->toBe(134.64)
            ->and((float) $item->refresh()->cost_items)->toBe(134.64)
            ->and($item->is_costed)->toBeTrue();
    });

    test('a partner delivery takes the local duty of the receiving organisation on top of the partner prices (INI-399)', function () {
        $orgStock      = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->first();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-DUTY-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false);
        $item = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, [
            'unit_quantity'        => 10,
            'unit_quantity_placed' => 10,
            'state'                => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);
        $item = UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 200], strict: false);

        expect(fn () => StoreActualStockDeliveryInvoice::make()->handle($stockDelivery, ['reference' => 'GBi-TEST', 'date' => date('Y-m-d'), 'goods_amount' => 200, 'charges' => []]))
            ->toThrow(ValidationException::class);

        StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'amount' => 30, 'received_at' => date('Y-m-d')]);

        expect($stockDelivery->refresh()->is_costed)->toBeFalse()
            ->and($stockDelivery->costsMissing())->toBe([]);

        UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery);
        CloseStockDeliveryBookingIn::make()->action($stockDelivery->refresh(), ['acknowledge_exceptions' => true]);

        $stockDelivery->refresh();
        expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and($stockDelivery->is_costed)->toBeTrue()
            ->and((float) $item->refresh()->cost_items)->toBe(200.0)
            ->and((float) $item->cost_duties)->toBe(30.0)
            ->and($stockDelivery->isCostingReopenable())->toBeTrue();
    });

    test('a partner delivery costed before its duty was known takes it through Update costing (INI-399, GB592627)', function () {
        $orgStock      = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->first();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-REOPEN-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::RECEIVED,
        ], strict: false);
        $item = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, [
            'unit_quantity' => 10,
            'state'         => StockDeliveryItemStateEnum::RECEIVED,
        ], strict: false);
        UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 100], strict: false);
        $stockDelivery->update(['is_costed' => true]);

        $stockDelivery = ReopenStockDeliveryCosting::make()->action($stockDelivery->refresh(), ['reason' => 'Import duty paid at customs']);
        $duty          = StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'is_waiting_for_invoice' => true, 'invoice_expected_in_days' => 3]);

        expect($stockDelivery->refresh()->is_costed)->toBeFalse()
            ->and($stockDelivery->costsMissing())->toHaveCount(1)
            ->and(StockDelivery::whereKey($stockDelivery->id)->withCostsMissing()->exists())->toBeTrue();

        UpdateStockDeliveryCost::make()->action($duty->refresh(), ['amount' => 25, 'received_at' => date('Y-m-d'), 'is_waiting_for_invoice' => false]);
        expect($stockDelivery->refresh()->is_costed)->toBeFalse();

        $stockDelivery = FinishStockDeliveryCosting::make()->action($stockDelivery);

        expect($stockDelivery->is_costed)->toBeTrue()
            ->and(Arr::has($stockDelivery->data, 'costing_reopened'))->toBeFalse()
            ->and((float) $item->refresh()->cost_duties)->toBe(25.0)
            ->and($item->is_costed)->toBeTrue();
    });

    test('a delivery costed in Aurora with no aiku checklist rows reads as costed in Aurora (HELP-5221)', function () {
        $stockDelivery = StoreStockDelivery::make()->action($this->orgSupplier, [
            'reference' => 'AURORA-COSTED-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::PLACED,
        ], strict: false);
        $stockDelivery->updateQuietly(['source_id' => 'aurora-test:'.$stockDelivery->id, 'is_costed' => true]);

        expect($stockDelivery->refresh()->wasCostedInAurora())->toBeTrue();

        StoreStockDeliveryCost::make()->action($stockDelivery->refresh(), ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'is_na' => true]);
        expect($stockDelivery->refresh()->wasCostedInAurora())->toBeFalse();

        $stockDelivery->costs()->delete();
        $stockDelivery->updateQuietly(['source_id' => null]);
        expect($stockDelivery->refresh()->wasCostedInAurora())->toBeFalse();
        $stockDelivery->updateQuietly(['is_costed' => false]);
    });

    test('a partner delivery across a customs border needs its shipping and duty before it is costed (HELP-5221)', function () {
        $sendingOrganisation = Organisation::where('id', '!=', $this->organisation->id)->orderBy('id')->firstOrFail();
        $orgPartner          = OrgPartner::where('organisation_id', $this->organisation->id)->where('partner_id', $sendingOrganisation->id)->first()
            ?? StoreOrgPartner::make()->action($this->organisation, $sendingOrganisation);
        $receiving  = $orgPartner->organisation;
        $sending    = $orgPartner->partner;
        $countries        = [$receiving->country_id, $sending->country_id];
        $receiving->updateQuietly(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);
        $sending->updateQuietly(['country_id' => \App\Models\Helpers\Country::where('code', 'GB')->value('id')]);
        \Illuminate\Support\Once::flush();

        try {
            $orgStock      = OrgStock::where('organisation_id', $orgPartner->organisation_id)->first();
            $stockDelivery = StoreStockDelivery::make()->action($orgPartner, [
                'reference' => 'PARTNER-CUSTOMS-'.StockDelivery::count(),
                'date'      => date('Y-m-d'),
                'state'     => StockDeliveryStateEnum::CHECKED,
            ], strict: false);
            $item = StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, [
                'unit_quantity'        => 10,
                'unit_quantity_placed' => 10,
                'state'                => StockDeliveryItemStateEnum::PLACED,
            ], strict: false);
            UpdateStockDeliveryItem::make()->action($item, ['net_amount' => 200], strict: false);

            UpdateStockDeliveryStateFromGoodsIn::run($stockDelivery->refresh());
            CloseStockDeliveryBookingIn::make()->action($stockDelivery->refresh(), ['acknowledge_exceptions' => true]);
            $stockDelivery->refresh();

            expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::PLACED)
                ->and($stockDelivery->needsPartnerLandedCosts())->toBeTrue()
                ->and($stockDelivery->is_costed)->toBeFalse()
                ->and($stockDelivery->costsMissing())->toBe([__('Shipping'), __('Duty')])
                ->and(StockDelivery::whereKey($stockDelivery->id)->withCostsMissing()->exists())->toBeTrue();

            StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::SHIPPING->value, 'is_na' => true]);
            StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'amount' => 30, 'received_at' => date('Y-m-d')]);

            expect($stockDelivery->refresh()->is_costed)->toBeTrue()
                ->and($stockDelivery->costsMissing())->toBe([])
                ->and((float) $item->refresh()->cost_duties)->toBe(30.0);
        } finally {
            $receiving->updateQuietly(['country_id' => $countries[0]]);
            $sending->updateQuietly(['country_id' => $countries[1]]);
            \Illuminate\Support\Once::flush();
        }
    });

    test('a partner line marked not received by mistake can be checked after the delivery costed itself', function () {
        [$placedStock, $missingStock] = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->limit(2)->get();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-NOT-RECEIVED-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false);
        StoreStockDeliveryItem::make()->action($stockDelivery, null, $placedStock, [
            'unit_quantity'         => 10,
            'unit_quantity_checked' => 10,
            'unit_quantity_placed'  => 10,
            'state'                 => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);
        $missing = StoreStockDeliveryItem::make()->action($stockDelivery, null, $missingStock, [
            'unit_quantity' => 160,
            'state'         => StockDeliveryItemStateEnum::RECEIVED,
        ], strict: false);

        $missing = SetStockDeliveryItemCheckedQuantity::make()->action($missing, ['unit_quantity_checked' => 0]);
        CloseStockDeliveryBookingIn::make()->action($stockDelivery->refresh(), ['acknowledge_exceptions' => true]);

        expect($missing->state)->toBe(StockDeliveryItemStateEnum::NOT_RECEIVED)
            ->and($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::PLACED)
            ->and($stockDelivery->is_costed)->toBeTrue()
            ->and($missing->canBeReceivedAfterAll())->toBeTrue();

        $missing->update(['discrepancy_outcome' => StockDeliveryItemDiscrepancyOutcomeEnum::RECOUNT_REQUESTED]);

        expect((new StockDeliveryUnderOverDeliveredItemResource($missing))->toArray(request())['received_after_all_route'])->toBe([
            'name'       => 'grp.models.stock-delivery-item.set-all-checked',
            'parameters' => ['stockDeliveryItem' => $missing->id],
            'method'     => 'patch',
        ]);

        $missing = SetStockDeliveryItemAsChecked::make()->action($missing->refresh());

        $stockDelivery->refresh();
        expect($missing->discrepancy_outcome)->toBeNull()
            ->and((new StockDeliveryUnderOverDeliveredItemResource($missing))->toArray(request())['received_after_all_route'])->toBeNull()
            ->and($missing->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
            ->and((float) $missing->unit_quantity_checked)->toBe(160.0)
            ->and($stockDelivery->state)->toBe(StockDeliveryStateEnum::BOOKING_IN)
            ->and($stockDelivery->is_costed)->toBeFalse()
            ->and($stockDelivery->placed_at)->toBeNull()
            ->and($stockDelivery->booked_in_at)->toBeNull();
    });

    test('the other partner lines not received stay receivable after one is received after all', function () {
        [$placedStock, $firstStock, $secondStock] = OrgStock::where('organisation_id', $this->orgPartner->organisation_id)->limit(3)->get();
        $stockDelivery = StoreStockDelivery::make()->action($this->orgPartner, [
            'reference' => 'PARTNER-NOT-RECEIVED-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
            'state'     => StockDeliveryStateEnum::CHECKED,
        ], strict: false);
        StoreStockDeliveryItem::make()->action($stockDelivery, null, $placedStock, [
            'unit_quantity'         => 10,
            'unit_quantity_checked' => 10,
            'unit_quantity_placed'  => 10,
            'state'                 => StockDeliveryItemStateEnum::PLACED,
        ], strict: false);
        [$first, $second] = collect([$firstStock, $secondStock])
            ->map(fn (OrgStock $orgStock) => StoreStockDeliveryItem::make()->action($stockDelivery, null, $orgStock, ['unit_quantity' => 20, 'state' => StockDeliveryItemStateEnum::RECEIVED], strict: false))
            ->map(fn (StockDeliveryItem $item) => SetStockDeliveryItemCheckedQuantity::make()->action($item, ['unit_quantity_checked' => 0]))
            ->all();
        CloseStockDeliveryBookingIn::make()->action($stockDelivery->refresh(), ['acknowledge_exceptions' => true]);

        expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::PLACED);

        SetStockDeliveryItemAsChecked::make()->action($first);

        $second->refresh();
        expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN)
            ->and($second->canBeReceivedAfterAll())->toBeTrue()
            ->and((new StockDeliveryUnderOverDeliveredItemResource($second))->toArray(request())['received_after_all_route'])->not->toBeNull();

        $second = SetStockDeliveryItemAsChecked::make()->action($second);

        expect($second->state)->toBe(StockDeliveryItemStateEnum::CHECKED)
            ->and((float) $second->unit_quantity_checked)->toBe(20.0)
            ->and($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::BOOKING_IN);
    });
});

describe('stock delivery service invoices', function () {
    beforeEach(function () {
        $orgSupplier = $this->orgSupplier;
        $this->serviceInvoiceStockDeliveries = collect(['A', 'B'])->map(fn (string $suffix) => StoreStockDelivery::make()->action($orgSupplier, [
            'reference' => 'SVC-'.$suffix.'-'.StockDelivery::withTrashed()->max('id'),
            'date'      => date('Y-m-d'),
        ], strict: false));
        $this->serviceInvoiceOrganisation = $this->serviceInvoiceStockDeliveries->first()->organisation;
    });

    test('a freight bill split over two containers fills both shipping rows and completes costing once duty is in', function () {
        [$first, $second] = $this->serviceInvoiceStockDeliveries->all();
        $organisation     = $this->serviceInvoiceOrganisation;

        foreach ([$first, $second] as $stockDelivery) {
            StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::AGENT_INVOICE->value, 'amount' => 1000, 'received_at' => now()]);
        }

        StoreStockDeliveryServiceInvoice::make()->action($organisation, [
            'type'         => StockDeliveryServiceInvoiceTypeEnum::FREIGHT->value,
            'issuer'       => 'Sea Forwarder',
            'reference'    => 'SF-1',
            'date'         => '2026-10-01',
            'currency_id'  => $organisation->currency_id,
            'total_amount' => 300,
            'allocations'  => [
                ['stock_delivery_id' => $first->id, 'amount' => 100],
                ['stock_delivery_id' => $second->id, 'amount' => 200],
            ],
        ]);

        $firstShipping  = $first->costs()->where('type', StockDeliveryCostTypeEnum::SHIPPING)->sole();
        $secondShipping = $second->costs()->where('type', StockDeliveryCostTypeEnum::SHIPPING)->sole();

        expect((float) $firstShipping->amount)->toBe(100.0)
            ->and((float) $secondShipping->amount)->toBe(200.0)
            ->and($firstShipping->received_at)->not->toBeNull()
            ->and($firstShipping->from_service_invoices)->toBeTrue()
            ->and($firstShipping->label)->toBe('Sea Forwarder SF-1')
            ->and($first->refresh()->is_costed)->toBeFalse()
            ->and($second->refresh()->is_costed)->toBeFalse();

        $costsBeforeTax = StockDeliveryCost::whereIn('stock_delivery_id', [$first->id, $second->id])->count();
        StoreStockDeliveryServiceInvoice::make()->action($organisation, [
            'type'         => StockDeliveryServiceInvoiceTypeEnum::TAX->value,
            'issuer'       => 'Customs Broker',
            'date'         => '2026-10-02',
            'currency_id'  => $organisation->currency_id,
            'total_amount' => 500,
            'allocations'  => [['stock_delivery_id' => $first->id], ['stock_delivery_id' => $second->id]],
        ]);
        expect(StockDeliveryCost::whereIn('stock_delivery_id', [$first->id, $second->id])->count())->toBe($costsBeforeTax);

        $duty = StoreStockDeliveryServiceInvoice::make()->action($organisation, [
            'type'         => StockDeliveryServiceInvoiceTypeEnum::DUTY->value,
            'issuer'       => 'Customs Broker',
            'date'         => '2026-10-02',
            'currency_id'  => $organisation->currency_id,
            'total_amount' => 90.01,
            'allocations'  => [['stock_delivery_id' => $first->id], ['stock_delivery_id' => $second->id]],
        ]);

        $dutyRows = StockDeliveryCost::whereIn('stock_delivery_id', [$first->id, $second->id])->where('type', StockDeliveryCostTypeEnum::DUTY)->get();
        expect($dutyRows)->toHaveCount(2)
            ->and(round($dutyRows->sum(fn (StockDeliveryCost $cost) => (float) $cost->amount), 2))->toBe(90.01)
            ->and(round($duty->stockDeliveries->sum('pivot.amount'), 2))->toBe(90.01)
            ->and($first->refresh()->is_costed)->toBeTrue()
            ->and($second->refresh()->is_costed)->toBeTrue();

        $this->patch(route('grp.models.stock-delivery-cost.update', $firstShipping->id), ['amount' => 1])
            ->assertSessionHasErrors('type');
        expect((float) $firstShipping->refresh()->amount)->toBe(100.0);

        $this->get(route('grp.org.procurement.service_invoices.index', [$organisation->slug, 'search' => 'Sea Forwarder']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Org/Procurement/StockDeliveryServiceInvoices')
                ->where('data.data.0.issuer', 'Sea Forwarder')
                ->where('data.data.0.allocations.1.amount', 200));
    });

    test('service invoices of every type fill the row of their kind and deleting them puts those rows back to pending', function () {
        $stockDelivery = $this->serviceInvoiceStockDeliveries->first();
        $organisation  = $this->serviceInvoiceOrganisation;

        StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::SHIPPING->value, 'amount' => 50, 'received_at' => now()]);
        $handDuty = StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'amount' => 40, 'received_at' => now()]);

        $billData = fn (StockDeliveryServiceInvoiceTypeEnum $type, float $total) => [
            'type'         => $type->value,
            'issuer'       => 'Port Agent',
            'date'         => '2026-10-03',
            'currency_id'  => $organisation->currency_id,
            'total_amount' => $total,
            'allocations'  => [['stock_delivery_id' => $stockDelivery->id]],
        ];
        $freight  = StoreStockDeliveryServiceInvoice::make()->action($organisation, $billData(StockDeliveryServiceInvoiceTypeEnum::FREIGHT, 120));
        $haulage  = StoreStockDeliveryServiceInvoice::make()->action($organisation, $billData(StockDeliveryServiceInvoiceTypeEnum::LOCAL_TRANSPORT, 20));
        $handling = StoreStockDeliveryServiceInvoice::make()->action($organisation, $billData(StockDeliveryServiceInvoiceTypeEnum::PORT_CHARGES, 30));
        $levy     = StoreStockDeliveryServiceInvoice::make()->action($organisation, $billData(StockDeliveryServiceInvoiceTypeEnum::IMPORT_LEVY, 15));

        $shipping = $stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::SHIPPING)->sole();
        $extra    = $stockDelivery->costs()->where('stock_delivery_service_invoice_id', $handling->id)->sole();
        expect((float) $shipping->amount)->toBe(140.0)
            ->and((float) $handDuty->refresh()->amount)->toBe(15.0)
            ->and($handDuty->from_service_invoices)->toBeTrue()
            ->and($shipping->from_service_invoices)->toBeTrue()
            ->and($extra->type)->toBe(StockDeliveryCostTypeEnum::EXTRA)
            ->and((float) $extra->amount)->toBe(30.0);

        UpdateStockDeliveryServiceInvoice::make()->action($handling, ['total_amount' => 35]);
        UpdateStockDeliveryServiceInvoice::make()->action($handling->refresh(), ['reference' => 'PA-9']);
        expect((float) $extra->refresh()->amount)->toBe(35.0)
            ->and($extra->label)->toBe('Port Agent PA-9')
            ->and(array_column(StoreStockDeliveryServiceInvoice::largestRemainderSplit([1, 2, 3], [1 => 1, 2 => 1, 3 => 0], 0.05), 'amount'))->toBe([0.03, 0.02, 0.0]);

        DeleteStockDeliveryServiceInvoice::make()->action($freight);
        DeleteStockDeliveryServiceInvoice::make()->action($haulage);
        DeleteStockDeliveryServiceInvoice::make()->action($handling);
        DeleteStockDeliveryServiceInvoice::make()->action($levy);

        $shipping->refresh();
        expect($shipping->amount)->toBeNull()
            ->and($shipping->received_at)->toBeNull()
            ->and($shipping->from_service_invoices)->toBeFalse()
            ->and($stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::EXTRA)->exists())->toBeFalse()
            ->and($handDuty->refresh()->amount)->toBeNull()
            ->and(StockDeliveryServiceInvoice::withTrashed()->find($freight->id)->trashed())->toBeTrue();
    });
    test('the invoice of a checklist row is sent to the AI to be read, or kept on the row for an extra, without touching amounts (HELP-4329)', function () {
        \Illuminate\Support\Facades\Queue::fake();
        $stockDelivery = $this->serviceInvoiceStockDeliveries->first();
        $attach        = fn (array $data) => $this->post(route('grp.models.stock-delivery.cost.invoice.attach', $stockDelivery->id), $data);
        $pdf           = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name.' '.Str::random(12));
        $queuedReads   = fn (string $reader) => \Illuminate\Support\Facades\Queue::pushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof $reader)->count();
        $dutyBill      = '%PDF-1.4 duty-bill '.Str::random(12);

        $attach(['type' => StockDeliveryCostTypeEnum::DUTY->value, 'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('duty-bill.pdf', $dutyBill)]])->assertSessionHasNoErrors();
        $attach(['type' => StockDeliveryCostTypeEnum::DUTY->value, 'attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('duty-bill.pdf', $dutyBill)]])->assertSessionHasNoErrors();
        $attach(['type' => StockDeliveryCostTypeEnum::AGENT_INVOICE->value, 'attachments' => [$pdf('agent-invoice.pdf')]])->assertSessionHasNoErrors();
        $attach(['type' => StockDeliveryCostTypeEnum::AGENT_INVOICE->value, 'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('agent-invoice.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]])->assertSessionHasNoErrors();
        $attach(['type' => StockDeliveryCostTypeEnum::EXTRA->value, 'attachments' => [$pdf('extra.pdf')]])->assertSessionHasErrors('cost');

        $dutyBillMedia = $stockDelivery->attachments()->wherePivot('scope', 'Service invoice')->sole();
        expect($queuedReads(\App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryServiceInvoice::class))->toBe(1)
            ->and($queuedReads(\App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryInvoice::class))->toBe(2)
            ->and(\App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryInvoice::reading($stockDelivery, $dutyBillMedia)['state'])->toBe('reading')
            ->and($stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::DUTY)->exists())->toBeFalse();
        StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::DUTY->value]);

        $stockDelivery->created_at = '2026-10-01';
        expect($stockDelivery->costsMissing())->toBe([]);
        $stockDelivery->update(['created_at' => StockDelivery::COSTS_REQUIRED_FROM]);
        expect($stockDelivery->costsMissing())->toBe(['Agent or supplier invoice', 'Shipping', 'Duty'])
            ->and(StockDelivery::whereKey($stockDelivery->id)->withCostsMissing()->exists())->toBeTrue();

        $this->patch(route('grp.models.stock-delivery.receive', $stockDelivery->id))->assertSessionDoesntHaveErrors(['reason']);
        $stockDelivery->update(['created_at' => '2026-10-01']);

        $storeCost = fn (array $data) => $this->post(route('grp.models.stock-delivery.cost.store', $stockDelivery->id), ['type' => StockDeliveryCostTypeEnum::EXTRA->value] + $data);
        $storeCost(['label' => 'Anything'])->assertSessionHasErrors('category');
        $storeCost(['category' => StockDeliveryServiceInvoiceTypeEnum::FREIGHT->value])->assertSessionHasErrors('category');
        $storeCost(['category' => StockDeliveryServiceInvoiceTypeEnum::FINE->value])->assertSessionHasNoErrors();
        expect($stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::EXTRA)->sole()->category)->toBe(StockDeliveryServiceInvoiceTypeEnum::FINE);

        $duty = $stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::DUTY)->sole();

        expect($duty->amount)->toBeNull()
            ->and($duty->received_at)->toBeNull()
            ->and($duty->attachments()->count())->toBe(0)
            ->and($stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::AGENT_INVOICE)->exists())->toBeFalse()
            ->and($stockDelivery->attachments()->wherePivot('scope', 'Invoice')->count())->toBe(2)
            ->and($stockDelivery->refresh()->is_costed)->toBeFalse();

        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['is_waiting_for_invoice' => true])->assertSessionHasNoErrors();
        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['invoice_expected_in_days' => 3])->assertSessionHasNoErrors();
        expect($duty->refresh()->is_waiting_for_invoice)->toBeTrue()
            ->and($duty->invoice_expected_at->toDateString())->toBe(now()->addDays(3)->toDateString())
            ->and($duty->waitingLabel())->toBe('Invoice expected in 3 days')
            ->and($duty->is_estimate)->toBeFalse();

        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['amount' => 55])->assertSessionHasNoErrors();
        expect($duty->refresh()->is_estimate)->toBeTrue()
            ->and($duty->is_waiting_for_invoice)->toBeTrue()
            ->and($duty->received_at)->not->toBeNull();

        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['is_waiting_for_invoice' => false, 'amount' => 58])->assertSessionHasNoErrors();
        expect($duty->refresh()->is_estimate)->toBeFalse()
            ->and((float) $duty->amount)->toBe(58.0);
        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['is_waiting_for_invoice' => true, 'invoice_expected_in_days' => 3])->assertSessionHasNoErrors();

        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['label' => 'Broker says zero rated'])->assertSessionHasNoErrors();
        $this->patch(route('grp.models.stock-delivery-cost.update', $duty->id), ['is_na' => true])->assertSessionHasNoErrors();
        expect($duty->refresh()->is_waiting_for_invoice)->toBeFalse()
            ->and($duty->invoice_expected_at)->toBeNull()
            ->and($duty->is_na)->toBeTrue()
            ->and($stockDelivery->refresh()->is_costed)->toBeFalse();

        $this->get(route('grp.org.procurement.stock_deliveries.show', [$stockDelivery->organisation->slug, $stockDelivery->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('costing.checklist.0.type', 'agent_invoice')
                ->where('costing.checklist.0.attachments.0.name', fn (string $name) => str_contains($name, 'agent-invoice'))
                ->where('costing.checklist.2.uploadRoute.parameters.cost', $duty->id)
                ->where('costing.checklist.3.label', 'Fines')
                ->where('costing.checklist.2.category_label', 'Duty')
                ->where('costing.checklist.2.note', 'Broker says zero rated')
                ->where('costing.checklist.2.history', fn ($history) => collect($history)->contains(fn (array $entry) => collect($entry['changes'])->contains(fn (array $change) => $change['field'] === 'Note' && $change['new'] === 'Broker says zero rated')))
                ->etc());
    });
});

describe('supplier deposits', function () {
    beforeEach(function () {
        [$orgSupplier, $this->depositOrgSupplierProduct] = createAgentOrgSupplierWithProduct($this, createFreshOrgAgent($this));

        $this->depositPurchaseOrder = StorePurchaseOrder::make()->action(
            $orgSupplier,
            array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'ASPO-DEP-'.uniqid()]),
            strict: false
        );
    });

    test('accounting clerk gets view-only procurement access, and edit access only on supplier/agent payments and stock delivery costing (HELP-3437)', function () {
        $delivery = StoreStockDelivery::make()->action($this->orgSupplier, [
            'reference' => 'DEP-ACC-CLERK-'.StockDelivery::count(),
            'date'      => date('Y-m-d'),
        ], strict: false);
        placeDeliveryUnderAgentOrder($delivery, $this->depositPurchaseOrder);

        setPermissionsTeamId($this->group->id);

        $accountingClerk = procurementAccountingClerk($this->organisation);

        expect($accountingClerk->authTo("procurement.{$this->organisation->id}.view"))->toBeTrue()
            ->and($accountingClerk->authTo("procurement.{$this->organisation->id}.edit"))->toBeFalse();

        actingAs($accountingClerk);

        $this->get(route('grp.org.procurement.dashboard', [$this->organisation->slug]))
            ->assertOk();

        $this->patch(route('grp.models.purchase-order.update', $this->purchaseOrder->id), [
            'payment_terms' => '30 days',
        ])->assertForbidden();

        $this->withoutVite();
        $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $delivery->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('costing.can_edit', true)
                ->where('costing.can_edit_payments', true)
                ->missing('costing.deposits'));

        $this->patch(route('grp.models.stock-delivery.update', $delivery->id), ['org_exchange' => 0.75])->assertRedirect();
        expect((float) $delivery->refresh()->org_exchange)->toBe(0.75);

        $this->patch(route('grp.models.stock-delivery.update', $delivery->id), ['org_exchange' => 0.8, 'incoterm' => 'FOB'])->assertForbidden();

        actingAs($this->adminGuest->getUser());
    });

    test('deposits are paid on the purchase order until nothing is left of its total, each with its bank statement (HELP-3872)', function () {
        \App\Models\Procurement\PurchaseOrder::enableAuditing();
        $purchaseOrder = $this->depositPurchaseOrder;
        $statement     = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name.' '.Str::random(12));
        $confirmRoute  = route('grp.models.purchase-order.payment.confirm', $purchaseOrder->id);
        $payment       = fn (array $overrides = []) => array_merge(['amount' => 300, 'paid_at' => date('Y-m-d'), 'method' => 'bank_transfer', 'reference' => 'SWIFT-123', 'bank_statement' => $statement('deposit.pdf')], $overrides);

        $purchaseOrder->update(['state' => PurchaseOrderStateEnum::IN_PROCESS, 'cost_extra' => 100, 'cost_shipping' => 50, 'deposit_amount' => null, 'deposit_paid_at' => null]);
        StorePurchaseOrderTransaction::make()->action(
            $purchaseOrder,
            $this->depositOrgSupplierProduct->supplierProduct->historicSupplierProduct,
            $this->orgStocks[0],
            array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 10])
        );
        $purchaseOrder->refresh();
        $totalToPay = \App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid::totalToPay($purchaseOrder);
        expect($totalToPay)->toBe(round((float) $purchaseOrder->cost_items, 2))
            ->and($totalToPay)->toBeGreaterThan(400.0)
            ->and(round((float) $purchaseOrder->cost_total, 2))->toBe($totalToPay);

        $this->post($confirmRoute, $payment())->assertSessionHasErrors('paid_at');

        $purchaseOrder->update(['state' => PurchaseOrderStateEnum::SUBMITTED]);

        $this->post($confirmRoute, $payment(['bank_statement' => null]))->assertSessionHasErrors('bank_statement');
        $this->post($confirmRoute, $payment(['method' => null]))->assertSessionHasErrors('method');
        $this->post($confirmRoute, $payment(['amount' => $totalToPay + 1]))->assertSessionHasErrors('amount');
        expect($purchaseOrder->depositPayments()->count())->toBe(0);

        setPermissionsTeamId($this->group->id);
        $accountingClerk = procurementAccountingClerk($this->organisation);
        expect($accountingClerk->authTo("procurement.{$this->organisation->id}.edit"))->toBeFalse();
        actingAs($accountingClerk);

        $paidLastWeek = now()->subDays(5)->toDateString();
        $this->post($confirmRoute, $payment(['paid_at' => $paidLastWeek]))->assertSessionHasErrors('reason');
        $this->post($confirmRoute, $payment(['paid_at' => $paidLastWeek, 'reason' => 'Bank statement arrived late']))->assertRedirect()->assertSessionHasNoErrors();

        $purchaseOrder->refresh();
        expect($purchaseOrder->deposit_paid_at->toDateString())->toBe($paidLastWeek)
            ->and($purchaseOrder->deposit_paid_by_id)->toBe($accountingClerk->id)
            ->and($purchaseOrder->balance_paid_at)->toBeNull()
            ->and((float) $purchaseOrder->deposit_amount)->toBe(300.0)
            ->and(Audit::where('auditable_type', 'PurchaseOrder')->where('auditable_id', $purchaseOrder->id)->where('event', 'stage_override')->latest('id')->first()?->new_values['reason'])->toBe('Bank statement arrived late');

        $left = round($totalToPay - 300, 2);
        $this->post($confirmRoute, $payment(['amount' => $left + 1, 'bank_statement' => $statement('too-much.pdf')]))->assertSessionHasErrors('amount');
        $this->post($confirmRoute, $payment(['amount' => $left, 'bank_statement' => $statement('early.pdf')]))->assertSessionHasErrors('reason');

        \Illuminate\Support\Facades\Notification::fake();
        actingAs($this->adminGuest->getUser());
        $purchaseOrder->refresh()->updateQuietly(['production_started_at' => now()->subDays(10)]);
        $this->patch(route('grp.models.purchase-order.stage', $purchaseOrder->id), ['field' => 'qc_passed_at', 'date' => now($purchaseOrder->organisation->timezone?->name)->toDateString(), 'reason' => 'QC done at the supplier'])->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Notification::assertSentTo($accountingClerk, \App\Notifications\PurchaseOrderBalanceDueNotification::class);
        actingAs($accountingClerk);

        $this->post($confirmRoute, $payment(['amount' => $left, 'bank_statement' => $statement('second.pdf')]))->assertRedirect()->assertSessionHasNoErrors();

        $purchaseOrder->refresh();
        $deposits = $purchaseOrder->depositPayments()->orderBy('id')->get();
        expect($purchaseOrder->deposit_paid_at->toDateString())->toBe($paidLastWeek)
            ->and($purchaseOrder->balance_paid_at->toDateString())->toBe(date('Y-m-d'))
            ->and((float) $purchaseOrder->deposit_amount)->toBe($totalToPay)
            ->and($purchaseOrder->deposit_paid_by_id)->toBe($accountingClerk->id)
            ->and($deposits)->toHaveCount(2)
            ->and($deposits[0]->method->value)->toBe('bank_transfer')
            ->and($deposits[0]->media_id)->not->toBeNull()
            ->and($purchaseOrder->attachments()->wherePivot('scope', 'Bank statement')->wherePivot('sub_scope', 'deposit')->count())->toBe(2);

        $this->post($confirmRoute, $payment(['amount' => 10, 'bank_statement' => $statement('again.pdf')]))->assertSessionHasErrors('paid_at');

        actingAs($this->adminGuest->getUser());

        $this->withoutVite();
        $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $purchaseOrder->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('payments.can_confirm', true)
                ->where('payments.total', fn ($amount) => (float) $amount === $totalToPay)
                ->where('payments.paid', fn ($amount) => (float) $amount === $totalToPay)
                ->where('payments.left', fn ($amount) => (float) $amount === 0.0)
                ->where('payments.deposits.0.method', 'Bank transfer')
                ->where('payments.deposits.0.reference', 'SWIFT-123')
                ->where('payments.deposits.0.paid_by', $accountingClerk->contact_name)
                ->where('payments.deposits.0.bank_statement', fn ($statement) => $statement !== null)
                ->etc());

        $this->delete(route('grp.models.purchase-order.payment.undo', [$purchaseOrder->id, $deposits[1]->id]))->assertSessionHasErrors('reason');
        expect($purchaseOrder->depositPayments()->count())->toBe(2);

        $this->delete(route('grp.models.purchase-order.payment.undo', [$purchaseOrder->id, $deposits[1]->id]), ['reason' => 'Paid to the wrong account'])->assertRedirect()->assertSessionHasNoErrors();
        $undone = \App\Models\Procurement\PurchaseOrderDepositPayment::withTrashed()->findOrFail($deposits[1]->id);
        expect($undone->undo_reason)->toBe('Paid to the wrong account')
            ->and($undone->undone_by_id)->toBe(auth()->id())
            ->and(Audit::where('auditable_type', 'PurchaseOrder')->where('auditable_id', $purchaseOrder->id)->where('event', 'stage_override')->latest('id')->first()?->new_values['reason'])->toBe('Paid to the wrong account')
            ->and($purchaseOrder->refresh()->deposit_paid_at->toDateString())->toBe($paidLastWeek)
            ->and($purchaseOrder->balance_paid_at)->toBeNull()
            ->and($purchaseOrder->depositPayments()->count())->toBe(1)
            ->and((float) $purchaseOrder->deposit_amount)->toBe(300.0);
    });

    test('a payment sent in the organisation currency keeps what was sent beside what it counts for on the order (HELP-4668)', function () {
        $purchaseOrder = $this->depositPurchaseOrder;
        $statement     = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name.' '.Str::random(12));
        $confirmRoute  = route('grp.models.purchase-order.payment.confirm', $purchaseOrder->id);
        $payment       = fn (array $overrides = []) => array_merge(['amount' => 100, 'paid_at' => date('Y-m-d'), 'method' => 'bank_transfer', 'bank_statement' => $statement('sent.pdf')], $overrides);

        StorePurchaseOrderTransaction::make()->action(
            $purchaseOrder,
            $this->depositOrgSupplierProduct->supplierProduct->historicSupplierProduct,
            $this->orgStocks[0],
            array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 10])
        );
        $organisationCurrencyId = $this->organisation->currency_id;
        $orderCurrency          = Currency::where('id', '!=', $organisationCurrencyId)->orderBy('id')->firstOrFail();
        $unrelatedCurrency      = Currency::whereNotIn('id', [$organisationCurrencyId, $orderCurrency->id])->whereNotIn('code', ['USD', 'EUR'])->orderBy('id')->firstOrFail();
        $dollars                = Currency::where('code', 'USD')->firstOrFail();
        $expectedCurrencyIds    = collect([$orderCurrency->id, $organisationCurrencyId, $dollars->id, Currency::where('code', 'EUR')->firstOrFail()->id])->unique()->values()->all();
        $purchaseOrder->refresh()->updateQuietly(['state' => PurchaseOrderStateEnum::SUBMITTED, 'currency_id' => $orderCurrency->id, 'qc_passed_at' => now(), 'deposit_amount' => null, 'deposit_paid_at' => null]);
        $totalToPay = \App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid::totalToPay($purchaseOrder);
        expect($totalToPay)->toBeGreaterThan(200.0);

        $this->post($confirmRoute, $payment(['original_currency_id' => $unrelatedCurrency->id, 'original_amount' => 20]))->assertSessionHasErrors('original_currency_id');
        $this->post($confirmRoute, $payment(['original_currency_id' => $organisationCurrencyId]))->assertSessionHasErrors('original_amount');
        expect($purchaseOrder->depositPayments()->count())->toBe(0);

        $this->post($confirmRoute, $payment(['original_currency_id' => $orderCurrency->id, 'original_amount' => 20]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($confirmRoute, $payment(['amount' => $totalToPay - 100, 'original_currency_id' => $organisationCurrencyId, 'original_amount' => 12.345, 'bank_statement' => $statement('euros.pdf')]))->assertRedirect()->assertSessionHasNoErrors();

        $deposits = $purchaseOrder->depositPayments()->orderBy('id')->get();
        expect($deposits)->toHaveCount(2)
            ->and($deposits[0]->original_amount)->toBeNull()
            ->and($deposits[0]->original_currency_id)->toBeNull()
            ->and((float) $deposits[1]->amount)->toBe(round($totalToPay - 100, 2))
            ->and($deposits[1]->currency_id)->toBe($orderCurrency->id)
            ->and((float) $deposits[1]->original_amount)->toBe(12.35)
            ->and($deposits[1]->original_currency_id)->toBe($organisationCurrencyId)
            ->and(\App\Actions\Procurement\PurchaseOrder\SyncPurchaseOrderDepositPaid::leftToPay($purchaseOrder->refresh()))->toBe(0.0)
            ->and($purchaseOrder->balance_paid_at)->not->toBeNull();

        $this->withoutVite();
        $this->get(route('grp.org.procurement.purchase_orders.show', [$this->organisation->slug, $purchaseOrder->slug]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('payments.currencies', fn ($currencies) => collect($currencies)->pluck('id')->all() === $expectedCurrencyIds)
                ->where('payments.deposits.0.original_amount', null)
                ->where('payments.deposits.1.original_amount', fn ($amount) => (float) $amount === 12.35)
                ->where('payments.deposits.1.original_currency_code', $this->organisation->currency->code)
                ->etc());
    });
});

test('port arrival, customs release and a corrected received date follow the stage rules', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'CUSTOMS-STAGE-'.Str::random(6), [2]);
    $route         = route('grp.models.stock-delivery.customs.update', $stockDelivery->id);
    $today         = now()->toDateString();

    $this->patch($route, ['arrived_at' => $today, 'customs_released_at' => $today])->assertSessionHasNoErrors();
    $this->patch($route, ['arrived_at' => now()->subDays(5)->toDateString()])->assertSessionHasErrors('reason');
    $this->patch($route, ['arrived_at' => null])->assertSessionHasErrors('reason');
    $this->patch($route, ['received_at' => $today])->assertSessionHasErrors('received_at');

    $stockDelivery->updateQuietly(['state' => StockDeliveryStateEnum::RECEIVED, 'received_at' => now()->subDay()]);
    $this->patch($route, ['received_at' => now()->subDays(3)->toDateString()])->assertSessionHasErrors('reason');
    $this->patch($route, ['received_at' => now()->subDays(3)->toDateString(), 'reason' => 'Booked in a few days late'])->assertSessionHasNoErrors();

    expect($stockDelivery->refresh()->received_at->toDateString())->toBe(now()->subDays(3)->toDateString())
        ->and($stockDelivery->arrived_at->toDateString())->toBe($today)
        ->and(Audit::where('auditable_type', 'StockDelivery')->where('auditable_id', $stockDelivery->id)->where('event', 'stage_override')->latest('id')->first()?->new_values['reason'])->toBe('Booked in a few days late');
});

test('staff rename a stock delivery public id from its settings and the url keeps working', function () {
    $delivery = StoreStockDelivery::make()->action($this->orgSupplier, [
        'reference' => 'SD-RENAME-'.StockDelivery::count(),
        'date'      => date('Y-m-d'),
    ], strict: false);
    $other = StoreStockDelivery::make()->action($this->orgSupplier, [
        'reference' => 'SD-TAKEN-'.StockDelivery::count(),
        'date'      => date('Y-m-d'),
    ], strict: false);
    $slug = $delivery->slug;

    expect(\App\Actions\GoodsIn\StockDelivery\UI\GetStockDeliveryData::run($delivery)['blueprint'][0]['fields']['reference']['type'])->toBe('input');

    $this->patch(route('grp.models.stock-delivery.update', $delivery->id), ['reference' => 'MSKU1234567'])->assertRedirect();
    expect($delivery->refresh()->reference)->toBe('MSKU1234567')
        ->and($delivery->slug)->toBe($slug);

    $this->patch(route('grp.models.stock-delivery.update', $delivery->id), ['reference' => $other->reference])->assertSessionHasErrors('reference');
    $this->patch(route('grp.models.stock-delivery.update', $delivery->id), ['reference' => 'PO 12/34'])->assertSessionHasErrors('reference');
    expect($delivery->refresh()->reference)->toBe('MSKU1234567');
});

describe('org supplier sub pages navigation', function () {
    test('previous and next arrows keep the current sub page', function () {
        $first  = StoreSupplier::make()->action($this->group, array_merge(Supplier::factory()->definition(), ['code' => 'navaaa', 'name' => 'Nav AAA']));
        $second = StoreSupplier::make()->action($this->group, array_merge(Supplier::factory()->definition(), ['code' => 'navzzz', 'name' => 'Nav ZZZ']));

        $firstOrgSupplier  = $first->orgSuppliers()->where('organisation_id', $this->organisation->id)->first();
        $secondOrgSupplier = $second->orgSuppliers()->where('organisation_id', $this->organisation->id)->first();

        $routeNames = [
            'grp.org.procurement.org_suppliers.show.supplier_products.index',
            'grp.org.procurement.org_suppliers.show.purchase_orders.index',
            'grp.org.procurement.org_suppliers.show.stock_deliveries.index',
        ];

        foreach ($routeNames as $routeName) {
            $this->get(route($routeName, [$this->organisation->slug, $firstOrgSupplier->slug]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('navigation.next.route.name', $routeName)
                    ->where('navigation.next.route.parameters.orgSupplier', $secondOrgSupplier->slug)
                    ->etc());

            $this->get(route($routeName, [$this->organisation->slug, $secondOrgSupplier->slug]))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('navigation.previous.route.name', $routeName)
                    ->where('navigation.previous.route.parameters.orgSupplier', $firstOrgSupplier->slug)
                    ->etc());
        }
    });
});

test('agent organisation products list one row per supplier product with its data checklist and group currency cost', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);

    $otherOrganisation = Organisation::where('id', '!=', $this->organisation->id)->orderBy('id')->firstOrFail();
    $otherOrgSupplier  = $orgSupplier->replicate()
        ->fill(['organisation_id' => $otherOrganisation->id, 'slug' => $orgSupplier->slug.'-'.Str::lower(Str::random(6))]);
    $otherOrgSupplier->saveQuietly();
    $orgSupplierProduct->replicate()
        ->fill([
            'organisation_id' => $otherOrganisation->id,
            'org_supplier_id' => $otherOrgSupplier->id,
            'slug'            => $orgSupplierProduct->slug.'-'.Str::lower(Str::random(6)),
        ])
        ->saveQuietly();

    $code              = $orgSupplierProduct->supplierProduct->code;
    $agentOrganisation = $orgSupplier->orgAgent->agent->organisation;

    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.agent.org_supplier_products.index', [$agentOrganisation->slug, 'index_filter[global]' => $code]));

    $rows = collect($response->viewData('page')['props']['index']['data'])->where('code', $code);

    expect($rows)->toHaveCount(1)
        ->and($rows->first())->not->toHaveKeys(['organisations', 'family_code'])
        ->and($rows->first()['completeness_checks'])->toHaveKeys(['cbm', 'carton_dimensions', 'carton_weight', 'carton_net_weight', 'moq', 'lead_time', 'lead_time_confirmed'])
        ->and($rows->first()['group_currency_code'])->toBe($this->group->currency->code);
});

test('HELP-4019 an agent sees its product by our code with what to fix, and never the landed costs', function () {
    [, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation       = $orgSupplierProduct->orgAgent->agent->organisation;
    $orgSupplierProduct->supplierProduct->update(['cbm' => 0.5, 'minimum_carton_order' => 4, 'extra_costs' => 0.2]);
    StockHasSupplierProduct::firstOrCreate(['stock_id' => $this->stocks[0]->id, 'supplier_product_id' => $orgSupplierProduct->supplier_product_id]);

    $this->withoutExceptionHandling();
    $this->get(route('grp.org.agent.org_supplier_products.show', [$agentOrganisation->slug, $orgSupplierProduct->supplierProduct->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('pageHead.title', $this->stocks[0]->code)
            ->where('showcase.agent.internal_code', $this->stocks[0]->code)
            ->has('showcase.agent.checks', 9)
            ->where('showcase.agent.key.moq.units', 400)
            ->where('showcase.agent.key.moq.value', 40000)
            ->where('showcase.agent.containers.40ft', 116)
            ->missing('showcase.costs.extra_costs_percentage')
            ->missing('showcase.costs.delivered_unit_cost')
            ->missing('showcase.supplierProductInfo.unit_expense')
            ->etc());
});

test('HELP-4019 an agent saves carton size, packaging and availability on the product, and contacts on its supplier', function () {
    [, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation       = $orgSupplierProduct->orgAgent->agent->organisation;
    NotifyPurchasingOfSupplierProductAvailability::shouldRun()->once();

    $this->patch(route('grp.models.org.org_supplier_product.agent_details.update', [$agentOrganisation->id, $orgSupplierProduct->id]), [
        'carton_dimensions'   => ['l' => 50, 'w' => 40, 'h' => 30],
        'carton_weight'       => 12000,
        'carton_net_weight'   => 11000,
        'packaging_terms'     => ['retail_box' => 'us'],
        'availability_status' => 'unavailable',
        'unavailable_reason'  => 'factory_holiday',
        'available_from'      => '2027-02-20',
    ])->assertSessionHasNoErrors();

    $supplierProduct = $orgSupplierProduct->supplierProduct->refresh();
    expect((float) $supplierProduct->cbm)->toBe(0.06)
        ->and($supplierProduct->is_available)->toBeFalse()
        ->and($supplierProduct->packaging_terms)->toBe(['retail_box' => 'us']);

    $this->patch(route('grp.models.org.org_supplier_product.agent_details.update', [$agentOrganisation->id, $orgSupplierProduct->id]), [
        'availability_status' => 'limited',
    ])->assertSessionHasErrors('unavailable_reason');

    $this->patch(route('grp.models.org.org_supplier_product.supplier_contacts.update', [$agentOrganisation->id, $orgSupplierProduct->id]), [
        'wechat' => 'factory_wx_01',
    ])->assertSessionHasNoErrors();
    expect($supplierProduct->supplier->refresh()->wechat)->toBe('factory_wx_01');
});

test('HELP-5219 saving from the agent edit page goes back to the page, and no reply carries the record with its group or organisation settings', function () {
    [, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation       = $orgSupplierProduct->orgAgent->agent->organisation;
    $agentDetailsUrl         = route('grp.models.org.org_supplier_product.agent_details.update', [$agentOrganisation->id, $orgSupplierProduct->id]);
    $organisationUrl         = route('grp.models.org_supplier_product.update', [$orgSupplierProduct->id]);
    $editUrl                 = route('grp.org.agent.org_supplier_products.edit', [$agentOrganisation->slug, $orgSupplierProduct->supplierProduct->slug]);
    $inertiaHeaders          = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

    $this->from($editUrl)->patch($agentDetailsUrl, ['units_per_carton' => 24], $inertiaHeaders)->assertRedirect($editUrl);
    expect($orgSupplierProduct->supplierProduct->refresh()->units_per_carton)->toBe(24);

    $this->from($editUrl)->patch($organisationUrl, ['is_available' => true], $inertiaHeaders)->assertRedirect($editUrl);

    $this->patchJson($agentDetailsUrl, ['units_per_carton' => 36])
        ->assertOk()
        ->assertJsonPath('data.code', $orgSupplierProduct->supplierProduct->code)
        ->assertJsonMissingPath('data.group')
        ->assertJsonMissingPath('data.supplier')
        ->assertJsonMissingPath('data.cost')
        ->assertJsonMissingPath('group')
        ->assertJsonMissingPath('cost');

    $this->patchJson($organisationUrl, ['is_available' => true])
        ->assertOk()
        ->assertJsonPath('id', $orgSupplierProduct->id)
        ->assertJsonMissingPath('organisation');

    $this->patchJson(route('grp.models.org.org_supplier_product.carton_weights.update', [$agentOrganisation->id, $orgSupplierProduct->id]), ['carton_weight' => 12000, 'carton_net_weight' => 11000])
        ->assertOk()
        ->assertJsonMissingPath('data.cost')
        ->assertJsonMissingPath('cost');

    $this->patchJson(route('grp.models.org_supplier_product.minimum_carton_order.update', [$orgSupplierProduct->id]), ['minimum_carton_order' => 2])
        ->assertOk()
        ->assertJsonMissingPath('data.cost')
        ->assertJsonMissingPath('cost');

    $this->from($editUrl)->patch(route('grp.models.org.org_supplier_product.carton_weights.update', [$agentOrganisation->id, $orgSupplierProduct->id]), ['carton_weight' => 12000, 'carton_net_weight' => 11000])->assertRedirect($editUrl);
    $this->from($editUrl)->patch(route('grp.models.org_supplier_product.minimum_carton_order.update', [$orgSupplierProduct->id]), ['minimum_carton_order' => 3])->assertRedirect($editUrl);

    expect($this->group->toArray())->not->toHaveKey('settings')
        ->and($agentOrganisation->toArray())->not->toHaveKey('settings')
        ->and($this->group->settings)->toBeArray();
});

test('HELP-4019 purchasing leads of the buying organisations hear when a product availability changes', function () {
    [, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    Notification::fake();

    $lead = $this->adminGuest->getUser();
    setPermissionsTeamId($this->group->id);
    $lead->givePermissionTo(Permission::where('name', "org-supervisor.{$orgSupplierProduct->organisation_id}.procurement")->firstOrFail());

    $supplierProduct = UpdateSupplierProduct::make()->action($orgSupplierProduct->supplierProduct, ['availability_status' => 'unavailable', 'unavailable_reason' => 'quality']);

    expect(NotifyPurchasingOfSupplierProductAvailability::run($supplierProduct, null))->toBeGreaterThanOrEqual(1);
    Notification::assertSentTo($lead, SupplierProductAvailabilityChangedNotification::class);
});

test('HELP-4019 an agent products list opens on the data to fix, then by supplier with its families, then the products by our code', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation                  = $orgSupplierProduct->orgAgent->agent->organisation;
    $supplierProduct                    = $orgSupplierProduct->supplierProduct;
    StockHasSupplierProduct::firstOrCreate(['stock_id' => $this->stocks[0]->id, 'supplier_product_id' => $supplierProduct->id]);
    $supplierProduct->update(['cbm' => null, 'estimated_lead_time_days' => 30]);

    $this->withoutExceptionHandling();
    $this->get(route('grp.org.agent.org_supplier_products.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.current', 'dashboard')
            ->has('dashboard.fill_rates', 11)
            ->where('dashboard.kpis.total', fn ($total) => $total >= 1)
            ->where('dashboard.kpis.missing_cbm', fn ($missing) => $missing >= 1)
            ->etc());

    $response = $this->get(route('grp.org.agent.org_supplier_products.index', [$agentOrganisation->slug, 'tab' => 'suppliers', 'suppliers_filter[global]' => $orgSupplier->supplier->code]));
    $row      = collect($response->viewData('page')['props']['suppliers']['data'])->firstWhere('id', $supplierProduct->supplier_id);
    expect($row['number_products'])->toBe(1)
        ->and($row['number_missing_cbm'])->toBe(1)
        ->and($row['number_missing_lead_time'])->toBe(0)
        ->and($row['families'])->toHaveCount(1)
        ->and($row['bought_amount'])->toEqual(0)
        ->and($row['contacts_update_route']['name'])->toBe('grp.models.org.agent_supplier.contacts.update');

    $this->get(route('grp.org.agent.org_supplier_products.index', [$agentOrganisation->slug, 'tab' => 'suppliers', 'suppliers_sort' => '-bought_amount']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('suppliers.data', fn ($rows) => collect($rows)->pluck('bought_amount')->sliding(2)->every(fn ($pair) => $pair->first() >= $pair->last()))
            ->etc());

    $response = $this->get(route('grp.org.agent.org_supplier_products.index', [
        $agentOrganisation->slug,
        'tab'                     => 'index',
        'index_filter[supplier]'  => $supplierProduct->supplier_id,
        'index_filter[focus]'     => 'missing_cbm',
    ]));
    $rows = collect($response->viewData('page')['props']['index']['data']);
    expect($rows)->toHaveCount(1)
        ->and($rows->first()['internal_code'])->toBe($this->stocks[0]->code)
        ->and($rows->first()['lead_time_days'])->toBe(30);

    $response = $this->get(route('grp.org.agent.org_supplier_products.index', [
        $agentOrganisation->slug,
        'tab'                     => 'index',
        'index_filter[supplier]'  => $supplierProduct->supplier_id,
        'index_filter[focus]'     => 'missing_lead_time',
    ]));
    expect($response->viewData('page')['props']['index']['data'])->toBeEmpty();
});

test('HELP-4019 an agent fills in the contacts of its own suppliers only', function () {
    [$orgSupplier] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation = $orgSupplier->orgAgent->agent->organisation;

    $this->patch(route('grp.models.org.agent_supplier.contacts.update', [$agentOrganisation->id, $orgSupplier->supplier_id]), [
        'wechat' => 'agent_wx_02',
        'email'  => 'factory@example.com',
    ])->assertSessionHasNoErrors();

    expect($orgSupplier->supplier->refresh()->wechat)->toBe('agent_wx_02');

    $otherAgentOrgSupplier = createAgentOrgSupplierWithProduct($this, createFreshOrgAgent($this))[0];
    $this->patch(route('grp.models.org.agent_supplier.contacts.update', [$agentOrganisation->id, $otherAgentOrgSupplier->supplier_id]), [
        'wechat' => 'not_mine',
    ])->assertNotFound();
});

test('HELP-4019 production calendar advice: order before the factory stops, a good month, a month it can not produce', function () {
    $today = Carbon::parse('2026-10-15');

    expect(GetProductionCalendarAdvice::run([12 => 'cannot_produce'], 40, $today))
        ->toMatchArray(['status' => GetProductionCalendarAdvice::ORDER_BEFORE_STOP, 'arrives_on' => '2026-11-24'])
        ->and(GetProductionCalendarAdvice::run([10 => 'best_to_order'], null, $today)['status'])->toBe(GetProductionCalendarAdvice::GOOD_TIME)
        ->and(GetProductionCalendarAdvice::run([10 => 'cannot_produce', 3 => 'best_to_order'], 30, $today))
        ->toMatchArray(['status' => GetProductionCalendarAdvice::CANNOT_PRODUCE, 'arrives_on' => null])
        ->and(GetProductionCalendarAdvice::run([], 30, $today)['status'])->toBe(GetProductionCalendarAdvice::NOT_SET);
});

test('HELP-4019 an agent sets a family at its supplier, and the products and the order now panel follow it', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $agentOrganisation                  = $orgSupplier->orgAgent->agent->organisation;
    $supplierProduct                    = $orgSupplierProduct->supplierProduct;
    StockHasSupplierProduct::firstOrCreate(['stock_id' => $this->stocks[0]->id, 'supplier_product_id' => $supplierProduct->id]);
    $stockFamily = $this->stocks[0]->stockFamily ?? StoreStockFamily::make()->action($this->group, StockFamily::factory()->definition());
    $this->stocks[0]->update(['stock_family_id' => $stockFamily->id]);
    $supplierProduct->update(['minimum_carton_order' => null, 'estimated_lead_time_days' => null]);

    $this->patch(route('grp.models.org.agent_supplier.family.update', [$agentOrganisation->id, $orgSupplier->supplier_id, $stockFamily->id]), [
        'minimum_carton_order'     => 6,
        'estimated_lead_time_days' => 45,
        'production_calendar'      => [now()->month => 'best_to_order'],
        'packaging_terms'          => ['retail_box' => 'supplier'],
    ])->assertSessionHasNoErrors();

    $this->withoutExceptionHandling();
    $this->get(route('grp.org.agent.org_supplier_products.show', [$agentOrganisation->slug, $orgSupplierProduct->supplierProduct->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('showcase.agent.key.moq.cartons', 6)
            ->where('showcase.agent.key.moq.source', 'family')
            ->where('showcase.agent.key.lead_time.days', 45)
            ->where('showcase.agent.packaging.terms.retail_box.source', 'family')
            ->where('showcase.agent.production_calendar.advice.status', GetProductionCalendarAdvice::GOOD_TIME)
            ->etc());

    $this->get(route('grp.org.agent.org_supplier_products.index', $agentOrganisation->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('dashboard.order_now', fn ($rows) => collect($rows)->contains(fn ($row) => $row['supplier_id'] === $orgSupplier->supplier_id && $row['stock_family_id'] === $stockFamily->id))
            ->etc());
});

test('an agent fills a container with part of a line, packs a product inside another and downloads it as CSV and PDF with or without the CBM (HELP-4023)', function () {
    [$orgSupplierOne, $orgSupplierProductOne] = createAgentOrgSupplierWithProduct($this);
    [$orgSupplierTwo, $orgSupplierProductTwo] = createAgentOrgSupplierWithProduct($this);
    $orgSupplierProductOne->supplierProduct->update(['cbm' => 0.5]);
    $orgSupplierProductTwo->supplierProduct->update(['cbm' => 0.5]);

    $orderOne = createConfirmedAgentOrder($this, $orgSupplierOne, $orgSupplierProductOne, 0, 200);
    $orderTwo = createConfirmedAgentOrder($this, $orgSupplierTwo, $orgSupplierProductTwo, 1, 100);
    $lineOne  = $orderOne->purchaseOrderTransactions()->firstOrFail();
    $lineTwo  = $orderTwo->purchaseOrderTransactions()->firstOrFail();

    $container = StoreStockDeliveryFromPurchaseOrder::make()->action($orderOne->refresh(), [
        'purchase_order_transaction_ids' => [$lineOne->id],
        'unit_quantities'                => [$lineOne->id => 50],
    ]);
    AddPurchaseOrderItemsToStockDelivery::make()->action($container, [
        'items' => [['purchase_order_transaction_id' => $lineTwo->id, 'unit_quantity' => 100]],
    ]);

    $container->refresh();
    $inner = $container->items()->whereRaw("(data->>'purchase_order_transaction_id')::bigint = ?", [$lineOne->id])->firstOrFail();
    $outer = $container->items()->whereRaw("(data->>'purchase_order_transaction_id')::bigint = ?", [$lineTwo->id])->firstOrFail();
    $awaiting = AddPurchaseOrderItemsToStockDelivery::addableItems($container)->get()->keyBy('id');

    expect($container->number_stock_delivery_items)->toBe(2)
        ->and((float) $inner->unit_quantity)->toBe(50.0)
        ->and((float) $awaiting[$lineOne->id]->quantity_awaiting_delivery)->toBe(150.0)
        ->and($awaiting->has($lineTwo->id))->toBeFalse()
        ->and(ShowStockDelivery::make()->getStockDeliveryWeightAndVolume($container)['volume'])->toBe(0.75);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($this->orgAgent->agent->organisation, 'agt-ctr-'.Str::lower(Str::random(6))));

    $packedInside = fn (StockDeliveryItem $item, ?int $outerId) => $this->patchJson(route('grp.models.stock-delivery-item.packed-inside', $item->id), ['packed_inside_stock_delivery_item_id' => $outerId]);

    $this->patchJson(route('grp.models.stock-delivery-item.cbm-in-container', $outer->id), ['cbm_in_container' => 0.6])->assertOk();
    $packedInside($inner, $inner->id)->assertUnprocessable();
    $packedInside($inner, $outer->id)->assertOk();
    $packedInside($outer, $inner->id)->assertUnprocessable();

    $rows = PdfStockDelivery::rows($container)->keyBy('code');
    $innerCode = $orgSupplierProductOne->supplierProduct->code;
    $outerCode = $orgSupplierProductTwo->supplierProduct->code;

    expect(ShowStockDelivery::make()->getStockDeliveryWeightAndVolume($container)['volume'])->toBe(0.6)
        ->and($rows[$innerCode])->toMatchArray(['units' => 50.0, 'skos' => round(50 / $inner->unitsPerSko(), 2), 'cartons' => 0.5, 'cbm' => 0.0, 'packed_inside' => $outerCode])
        ->and($rows[$outerCode])->toMatchArray(['cbm' => 0.6, 'contains' => $innerCode])
        ->and((new StockDeliveryItemsExport($container))->headings())->toContain('cbm', 'packed_inside');

    $this->withoutVite();
    $agentPageActions = collect($this->get(route('grp.org.agent.stock_deliveries.show', [$this->orgAgent->agent->organisation->slug, $container->slug]))->assertOk()->viewData('page')['props']['pageHead']['actions']);
    expect($agentPageActions->pluck('key')->first())->toBe('delete_stock_delivery')
        ->and($agentPageActions->pluck('key')->all())->toContain('next_stock_delivery_shipping_state')->not->toContain('dispatch_stock_delivery', 'receive_stock_delivery')
        ->and(collect($agentPageActions->firstWhere('key', 'documents')['button'])->pluck('key')->all())->toBe(['csv', 'action']);

    $this->get(route('grp.org.agent.stock_deliveries.csv', [$this->orgAgent->agent->organisation->slug, $container->slug]))->assertOk();
    $this->get(route('grp.org.agent.stock_deliveries.pdf', [$this->orgAgent->agent->organisation->slug, $container->slug]))->assertOk();

    $this->patch(route('grp.models.stock-delivery.update', $container->id), ['hide_cbm' => true])->assertSessionHasNoErrors();

    expect((new StockDeliveryItemsExport($container->refresh()))->headings())->not->toContain('cbm')
        ->and(PdfStockDelivery::showsCbm($container))->toBeFalse();

    $packedInside($inner, null)->assertOk();

    expect(ShowStockDelivery::make()->getStockDeliveryWeightAndVolume($container)['volume'])->toBe(0.85);

    $setShippingState = fn (string $state, array $items) => $this->patchJson(route('grp.models.stock-delivery.items.shipping-state', $container->id), ['state' => $state, 'items' => $items]);

    $setShippingState('confirmed', [$inner->id])->assertOk();
    $setShippingState('confirmed', [$inner->id, $outer->id])->assertJsonValidationErrors('items.0');
    $setShippingState('received', [$outer->id])->assertJsonValidationErrors('state');
    expect($outer->refresh()->state)->toBe(StockDeliveryItemStateEnum::IN_PROCESS);
    $setShippingState('ready_to_ship', [$inner->id])->assertOk();
    expect($inner->refresh()->state)->toBe(StockDeliveryItemStateEnum::READY_TO_SHIP);

    $this->patchJson(route('grp.models.stock-delivery-item.confirm', $outer->id))->assertOk();
    $this->patchJson(route('grp.models.stock-delivery-item.ready-to-ship', $outer->id))->assertOk();
    expect($outer->refresh()->state)->toBe(StockDeliveryItemStateEnum::READY_TO_SHIP)
        ->and($container->refresh()->state)->toBe(StockDeliveryStateEnum::READY_TO_SHIP);

    actingAs($this->adminGuest->getUser());
});

test('a product shipped from two purchase orders is one row of its container, listing both orders, on the items tab, the PDF and the CSV (HELP-4290)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $orderOne = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 300);
    $orderTwo = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 100);
    $lineOne  = $orderOne->purchaseOrderTransactions()->firstOrFail();
    $lineTwo  = $orderTwo->purchaseOrderTransactions()->firstOrFail();

    $container = StoreStockDeliveryFromPurchaseOrder::make()->action($orderOne->refresh(), [
        'purchase_order_transaction_ids' => [$lineOne->id],
        'unit_quantities'                => [$lineOne->id => 300],
    ]);
    AddPurchaseOrderItemsToStockDelivery::make()->action($container, [
        'items' => [['purchase_order_transaction_id' => $lineTwo->id, 'unit_quantity' => 100]],
    ]);
    $container->refresh();
    $code = $orgSupplierProduct->supplierProduct->code;

    $rows = PdfStockDelivery::rows($container);
    expect($container->number_stock_delivery_items)->toBe(2)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['code' => $code, 'units' => 400.0, 'cartons' => 4.0])
        ->and((new StockDeliveryItemsExport($container))->array())->toHaveCount(1);

    $this->withoutVite();
    $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $container->slug]).'?tab='.StockDeliveryTabsEnum::ITEMS->value)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('box_stats.second_block.total_items', 1)
            ->has(StockDeliveryTabsEnum::ITEMS->value.'.data', 1)
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.code', $code)
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.unit_quantity', 400)
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.item_ids', $container->items()->orderBy('id')->pluck('id')->all())
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.confirm_item_ids', $container->items()->orderBy('id')->pluck('id')->all())
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.cbmInContainerRoute', null)
            ->where(StockDeliveryTabsEnum::ITEMS->value.'.data.0.purchase_orders', [
                ['id' => $container->items()->orderBy('id')->value('id'), 'purchase_order_reference' => $orderOne->reference, 'purchase_order_slug' => $orderOne->slug, 'unit_quantity' => '300.0000', 'is_removable' => true, 'is_replacement' => false, 'is_free_replacement' => false, 'replacement_of' => null],
                ['id' => $container->items()->orderByDesc('id')->value('id'), 'purchase_order_reference' => $orderTwo->reference, 'purchase_order_slug' => $orderTwo->slug, 'unit_quantity' => '100.0000', 'is_removable' => true, 'is_replacement' => false, 'is_free_replacement' => false, 'replacement_of' => null],
            ]));
});

test('the search bar on an agent organisation dashboard finds its suppliers by agent', function () {
    $agent   = createFreshOrgAgent($this)->agent;
    $filters = [];
    $engine  = Mockery::mock(Engine::class);
    $engine->shouldReceive('search')->andReturnUsing(function (ScoutBuilder $builder) use (&$filters) {
        $filters[class_basename($builder->model)] = array_column($builder->wheres, 'value', 'field');

        return ['hits' => []];
    });
    app(EngineManager::class)->extend('spy', fn () => $engine);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-srch-'.Str::lower(Str::random(6))));
    config(['scout.driver' => 'spy']);

    $response = get(route('grp.search.index', ['q' => 'yovan', 'route_src' => 'grp.org.dashboard.show', 'organisation' => $agent->organisation->slug]))->assertOk();

    expect($response->json('scope'))->toBe('procurement')
        ->and($response->json('results.agents'))->toBe([])
        ->and($filters['Supplier'])->toBe(['agent_id' => $agent->id])
        ->and($filters['SupplierProduct'])->toBe(['agent_id' => $agent->id]);

    actingAs($this->adminGuest->getUser());
    expect(get(route('grp.search.index', ['q' => 'yovan', 'route_src' => 'grp.org.dashboard.show', 'organisation' => $this->organisation->slug]))->assertOk()->json())->toBe([]);
});

test('import file details tick steps from aiku data, take marks that win over it and show what is outstanding before closing (HELP-4543)', function () {
    $this->withoutExceptionHandling();
    $this->withoutVite();
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4543', [10]);
    $stockDelivery->update(['data' => array_merge($stockDelivery->data ?? [], ['delivery_type' => 'parcel', 'incoterm' => 'EXW'])]);
    StoreStockDeliveryCost::make()->action($stockDelivery, ['type' => StockDeliveryCostTypeEnum::SHIPPING->value, 'amount' => 120, 'received_at' => now()]);

    $steps = fn (): \Illuminate\Support\Collection => collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->keyBy('key');

    expect($steps()->keys()->all())->toBe(GetStockDeliveryImportFile::STEPS)
        ->and($steps()['shipping_invoice'])->toMatchArray(['status' => 'done', 'is_auto' => true])
        ->and($steps()['bill_of_lading'])->toMatchArray(['status' => 'na', 'label' => __('Bill of lading / CMR / T1')])
        ->and($steps()['original_documents']['status'])->toBe('na')
        ->and($steps()['shipping_quotes']['status'])->toBe('pending');

    $url = route('grp.models.stock-delivery.import_file.update', ['stockDelivery' => $stockDelivery->id]);
    $this->patch($url, ['step' => 'shipping_invoice', 'status' => 'pending', 'date' => null])->assertRedirect();
    $this->patch($url, ['step' => 'duty_rates', 'status' => 'done', 'date' => '2026-11-04'])->assertRedirect();

    expect($steps()['shipping_invoice'])->toMatchArray(['status' => 'pending', 'is_auto' => false])
        ->and($steps()['duty_rates'])->toMatchArray(['status' => 'done', 'date' => '2026-11-04'])
        ->and($stockDelivery->audits()->where('event', 'import_file_mark')->count())->toBe(2);

    $this->patch($url, ['step' => 'shipping_invoice', 'status' => null])->assertRedirect();
    expect($steps()['shipping_invoice'])->toMatchArray(['status' => 'done', 'is_auto' => true]);

    $importFile = GetStockDeliveryImportFile::run($stockDelivery->refresh());
    expect($importFile['is_complete'])->toBeFalse()
        ->and($importFile['checks']['goods_received'])->toBeFalse()
        ->and($importFile['outstanding'])->toContain(__('Shipping quotes'))
        ->and($importFile['summary']['incoterm'])->toBe('EXW')
        ->and($importFile['summary']['mode'])->toBe('road');

    $this->get(route('grp.org.procurement.stock_deliveries.show', [$this->organisation->slug, $stockDelivery->slug]).'?tab='.StockDeliveryTabsEnum::IMPORT_FILE->value)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/StockDelivery')
            ->where(StockDeliveryTabsEnum::IMPORT_FILE->value.'.steps.12.key', 'duty_rates')
            ->where(StockDeliveryTabsEnum::IMPORT_FILE->value.'.can_edit', true)
            ->where(StockDeliveryTabsEnum::IMPORT_FILE->value.'.can_upload', true)
            ->where(StockDeliveryTabsEnum::IMPORT_FILE->value.'.steps.0.files', []));

    $attachUrl = route('grp.models.stock-delivery.attachment.attach', ['stockDelivery' => $stockDelivery->id]);
    $this->post($attachUrl, ['attachments' => [\Illuminate\Http\UploadedFile::fake()->create('deposit.pdf', 10, 'application/pdf')], 'scope' => $steps()['deposit']['scope']])->assertSuccessful();
    expect(collect($steps()['deposit']['files'])->pluck('caption')->all())->toBe(['deposit'])
        ->and($steps()['balance_payment']['files'])->toBe([])
        ->and($steps()['duty_paid']['files'])->toBe([]);

    $this->withExceptionHandling();
    $this->patch($url, ['step' => 'not_a_step', 'status' => 'done'])->assertSessionHasErrors('step');
});

test('import file details is where costs are booked: invoice, shipping and customs steps open the costing, where the invoice and shipping are uploaded, and the packing list is its own step (HELP-4761)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4761', [10]);
    $stockDelivery->update(['data' => array_merge($stockDelivery->data ?? [], ['import_file' => ['commercial_invoice' => ['status' => 'done', 'date' => '2026-11-10', 'user_id' => null, 'at' => null]]])]);

    $steps = collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->keyBy('key');

    expect($steps['commercial_invoice'])->toMatchArray(['costing' => 'invoice', 'upload_in_costing' => true])
        ->and($steps['shipping_invoice'])->toMatchArray(['costing' => 'landed', 'upload_in_costing' => true])
        ->and($steps['duty_invoice'])->toMatchArray(['costing' => 'landed', 'upload_in_costing' => false, 'scope' => PurchaseOrderAttachmentScopeEnum::CUSTOMS->value])
        ->and($steps['packing_list'])->toMatchArray(['costing' => null, 'scope' => PurchaseOrderAttachmentScopeEnum::PACKING_LIST->value, 'status' => 'done', 'date' => '2026-11-10'])
        ->and($steps['duty_paid'])->toMatchArray(['costing' => null, 'scope' => PurchaseOrderAttachmentScopeEnum::DUTY_PAYMENT->value]);
});

test('an invoice file alone or a balance marked paid on the orders is not read as an invoice or a payment booked on the delivery (HELP-4877)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4877', [10]);
    $purchaseOrder = StorePurchaseOrder::make()->action($stockDelivery->parent, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'HELP-4877-PO']), strict: false);
    $purchaseOrder->updateQuietly(['cost_items' => 1000, 'currency_id' => $stockDelivery->currency_id, 'balance_paid_at' => '2026-11-20']);
    $stockDelivery->purchaseOrders()->sync([$purchaseOrder->id]);
    $this->post(route('grp.models.stock-delivery.attachment.attach', ['stockDelivery' => $stockDelivery->id]), ['attachments' => [\Illuminate\Http\UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf')], 'scope' => PurchaseOrderAttachmentScopeEnum::INVOICE->value])->assertSuccessful();

    $steps = collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->keyBy('key');

    expect($steps['commercial_invoice'])->toMatchArray(['status' => 'done', 'source' => __('Invoice file attached, amounts not entered')])
        ->and($steps['balance_payment'])->toMatchArray(['status' => 'done', 'date' => '2026-11-20', 'source' => __('Balance marked paid on the purchase orders')])
        ->and($steps['balance_payment']['money'])->toMatchArray(['total_source' => 'orders', 'orders_total' => null, 'payments' => 0.0, 'left' => 1000.0]);
});

test('a file uploaded to the wrong import file step can be removed from the step (HELP-4760)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4760', [10]);
    $this->post(route('grp.models.stock-delivery.attachment.attach', ['stockDelivery' => $stockDelivery->id]), ['attachments' => [\Illuminate\Http\UploadedFile::fake()->create('wrong.pdf', 10, 'application/pdf')], 'scope' => PurchaseOrderAttachmentScopeEnum::DEPOSIT_PAYMENT->value])->assertSuccessful();

    $importFile = GetStockDeliveryImportFile::run($stockDelivery->refresh());
    $file       = collect($importFile['steps'])->firstWhere('key', 'deposit')['files'][0];

    expect($file['is_applied'])->toBeFalse();
    DB::table('model_has_attachments')->where('id', $file['id'])->update(['data' => json_encode(['invoice_reading' => ['applied_at' => now()->toIso8601String()]])]);
    expect(collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->firstWhere('key', 'deposit')['files'][0]['is_applied'])->toBeTrue();

    $remove = fn (array $data) => $this->delete(route($importFile['detach_route']['name'], [...$importFile['detach_route']['parameters'], 'attachment' => $file['media_id']]), $data);
    $remove(['reason' => 'Wrong step'])->assertSessionHasErrors('attachment');
    DB::table('model_has_attachments')->where('id', $file['id'])->update(['data' => '{}']);
    $remove([])->assertSessionHasErrors('reason');
    $remove(['reason' => 'Wrong step'])->assertSessionHasNoErrors();

    expect(collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->firstWhere('key', 'deposit')['files'])->toBe([]);
});

test('a costing invoice is removed only while the costing is open, by who can edit it, with a reason kept in the history (HELP-5024)', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $this->withExceptionHandling();
    $this->withoutVite();

    $stockDelivery = placedStockDeliveryWithTwoLines($this, 'REMOVE-INVOICE-5024');
    $orgAgent      = createFreshOrgAgent($this);
    $stockDelivery->updateQuietly(['agent_id' => $orgAgent->agent_id]);

    $suffix    = StockDelivery::count();
    $buyer     = userWithJobPosition($this, 'buy', 'rm-inv-buyer-'.$suffix);
    $agentUser = agentOrganisationAdmin($orgAgent->agent->organisation, 'rm-inv-agent-'.$suffix);
    $extra     = $stockDelivery->costs()->where('type', StockDeliveryCostTypeEnum::EXTRA)->sole();
    $content   = '%PDF-1.4 '.Str::random(20);
    $pdf       = fn (?string $content = null) => \Illuminate\Http\UploadedFile::fake()->createWithContent('invoice.pdf', $content ?? '%PDF-1.4 '.Str::random(20));
    $upload    = fn (array $data) => $this->post(route('grp.models.stock-delivery.cost.invoice.attach', $stockDelivery->id), $data)->assertSessionHasNoErrors();
    $attach    = fn (string $scope) => $this->post(route('grp.models.stock-delivery.attachment.attach', $stockDelivery->id), ['attachments' => [$pdf($content)], 'scope' => $scope])->assertSessionHasErrors('attachments');

    actingAs($buyer);
    $upload(['type' => StockDeliveryCostTypeEnum::AGENT_INVOICE->value, 'attachments' => [$pdf($content)]]);
    $upload(['type' => StockDeliveryCostTypeEnum::EXTRA->value, 'cost' => $extra->id, 'attachments' => [$pdf()]]);

    $invoice    = $stockDelivery->attachments()->wherePivot('scope', 'Invoice')->sole();
    $extraMedia = $extra->attachments()->sole();
    $scope      = fn () => $stockDelivery->attachments()->where('media.id', $invoice->id)->first()?->pivot->scope;
    $remove     = fn (array $data = ['reason' => 'Wrong invoice']) => $this->delete(route('grp.models.stock-delivery.attachment.detach', [$stockDelivery->id, $invoice->id]), $data);
    $removeCost = fn () => $this->delete(route('grp.models.stock-delivery-cost.attachment.remove', [$extra->id, $extraMedia->id]), ['reason' => 'Wrong invoice']);
    $relabel    = fn () => $this->patch(route('grp.models.stock-delivery.attachment.update', [$stockDelivery->id, $invoice->id]), ['scope' => 'Other']);

    $this->get(route('grp.org.procurement.stock_deliveries.show', [$stockDelivery->organisation->slug, $stockDelivery->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('costing.checklist.0.attachments.0.removeRoute.name', 'grp.models.stock-delivery.attachment.detach')
            ->where('invoice_costing.0.name', fn (string $name) => str_contains($name, 'invoice'))
            ->where('invoice_costing.0.removeRoute.parameters.attachment', $invoice->id)
            ->where('costing.checklist.3.attachments.0.removeRoute.name', 'grp.models.stock-delivery-cost.attachment.remove')
            ->etc());

    actingAs($agentUser);
    $remove()->assertForbidden();
    $removeCost()->assertForbidden();
    $relabel()->assertSessionHasNoErrors();
    expect($scope())->toBe('Other');
    $this->patch(route('grp.models.stock-delivery.attachment.update', [$stockDelivery->id, $invoice->id]), ['scope' => 'Invoice'])->assertSessionHasNoErrors();
    expect($scope())->toBe('Invoice');

    actingAs($buyer);
    $attach('Other');
    expect($scope())->toBe('Invoice');

    $this->post(route('grp.models.stock-delivery.cost.store', $stockDelivery->id), ['type' => StockDeliveryCostTypeEnum::DUTY->value, 'is_na' => true])->assertSessionHasNoErrors();
    expect($stockDelivery->refresh()->is_costed)->toBeTrue();

    foreach ([$buyer, $this->adminGuest->getUser()] as $user) {
        actingAs($user);
        $remove()->assertSessionHasErrors('attachment');
        $removeCost()->assertSessionHasErrors('attachment');
        $relabel()->assertSessionHasErrors('scope');
        $attach('Service invoice');
    }
    expect($scope())->toBe('Invoice')
        ->and($extra->attachments()->count())->toBe(1);

    actingAs($buyer);
    $this->patch(route('grp.models.stock-delivery.reopen-costing', $stockDelivery->id), ['reason' => 'Wrong invoice'])->assertSessionHasNoErrors();

    actingAs(userWithJobPosition($this, 'buy', 'rm-inv-other-'.$suffix));
    $remove()->assertForbidden();

    actingAs($buyer);
    $reading = \App\Actions\GoodsIn\StockDelivery\ReadStockDeliveryInvoice::class;
    $reading::storeReading($stockDelivery, $invoice, ['state' => 'read', 'applied_at' => now()->toIso8601String()]);
    $remove()->assertSessionHasErrors('attachment');
    $relabel()->assertSessionHasErrors('scope');
    $reading::storeReading($stockDelivery, $invoice, ['state' => 'read']);

    $costs = $stockDelivery->refresh()->only(['cost_items', 'cost_extra', 'cost_total']);
    $remove(['reason' => 'no'])->assertSessionHasErrors('reason');
    $remove()->assertSessionHasNoErrors();
    $removeCost()->assertSessionHasNoErrors();
    $remove()->assertNotFound();

    $audits = DB::table('audits')->where('auditable_type', 'StockDelivery')->where('auditable_id', $stockDelivery->id)->where('event', 'attachment_removed')->orderBy('id')->get();

    expect($scope())->toBeNull()
        ->and($extra->attachments()->count())->toBe(0)
        ->and(\App\Models\Helpers\Media::whereIn('id', [$invoice->id, $extraMedia->id])->count())->toBe(2)
        ->and($stockDelivery->refresh()->only(['cost_items', 'cost_extra', 'cost_total']))->toBe($costs)
        ->and($audits)->toHaveCount(2)
        ->and($audits[0]->user_id)->toBe($buyer->id)
        ->and(json_decode($audits[0]->new_values, true)['reason'])->toBe('Wrong invoice')
        ->and(json_decode($audits[0]->old_values, true))->toMatchArray(['type' => 'Invoice', 'media_id' => $invoice->id])
        ->and(json_decode($audits[1]->old_values, true)['cost_id'])->toBe($extra->id);

    actingAs($this->adminGuest->getUser());
});

test('import file deposit row shows each deposit sent as amount, % of its order and bank statement, and the balance row what is left to pay (HELP-4794)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4794', [10]);
    $order         = fn (string $reference, float $items) => tap(
        StorePurchaseOrder::make()->action($stockDelivery->parent, array_merge(PurchaseOrder::factory()->definition(), ['reference' => $reference]), strict: false),
        fn (PurchaseOrder $purchaseOrder) => $purchaseOrder->updateQuietly(['cost_items' => $items, 'currency_id' => $stockDelivery->currency_id])
    );
    $supplierOrder = $order('HELP-4794-A', 1000);
    $agentOrder    = $order('HELP-4794-B', 500);
    $stockDelivery->purchaseOrders()->sync([$supplierOrder->id, $agentOrder->id]);

    $this->post(route('grp.models.stock-delivery.attachment.attach', ['stockDelivery' => $stockDelivery->id]), ['attachments' => [\Illuminate\Http\UploadedFile::fake()->create('statement.pdf', 10, 'application/pdf')], 'scope' => PurchaseOrderAttachmentScopeEnum::DEPOSIT_PAYMENT->value])->assertSuccessful();
    $mediaId = collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->firstWhere('key', 'deposit')['files'][0]['media_id'];

    $supplierOrder->depositPayments()->create([
        'group_id'        => $supplierOrder->group_id,
        'organisation_id' => $supplierOrder->organisation_id,
        'currency_id'     => $supplierOrder->currency_id,
        'amount'          => 300,
        'date'            => '2026-11-01',
        'method'          => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderPaymentMethodEnum::BANK_TRANSFER,
        'media_id'        => $mediaId,
    ]);
    $moneyRequest = \App\Models\SupplyChain\DepositRequest::create([
        'group_id'        => $stockDelivery->group_id,
        'agent_id'        => $this->orgAgent->agent_id,
        'organisation_id' => $stockDelivery->organisation_id,
        'currency_id'     => $stockDelivery->currency_id,
        'state'           => \App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum::REQUESTED,
        'requested_at'    => '2026-11-02',
    ]);
    $advance = $moneyRequest->items()->create(['organisation_id' => $stockDelivery->organisation_id, 'kind' => \App\Enums\SupplyChain\DepositRequest\DepositRequestItemKindEnum::ADVANCE, 'purchase_order_id' => $agentOrder->id, 'amount' => 100]);

    $steps = fn () => collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->keyBy('key');

    $deposit = $steps()['deposit']['money'];
    expect($deposit['rows'])->toHaveCount(2)
        ->and($deposit['rows'][0])->toMatchArray(['purchase_order' => 'HELP-4794-A', 'amount' => 300.0, 'percent' => 30.0, 'is_paid' => true])
        ->and($deposit['rows'][0]['bank_statement'])->toBeString()
        ->and($deposit['rows'][1])->toMatchArray(['purchase_order' => 'HELP-4794-B', 'amount' => 100.0, 'percent' => 20.0, 'is_paid' => false, 'bank_statement' => null])
        ->and($deposit['total'])->toBe(300.0)
        ->and($steps()['balance_payment']['money'])->toMatchArray(['total' => 1500.0, 'total_source' => 'orders', 'deposits' => 300.0, 'payments' => 0.0, 'left' => 1200.0]);

    $advance->update(['paid_at' => now()]);
    expect($steps()['balance_payment']['money']['left'])->toBe(1100.0);

    $moneyRequest->update(['state' => \App\Enums\SupplyChain\DepositRequest\DepositRequestStateEnum::CANCELLED]);
    expect($steps()['deposit']['money']['rows'])->toHaveCount(1);

    $later = StoreStockDelivery::make()->action($stockDelivery->parent, ['reference' => 'IMPORT-FILE-4794-2', 'date' => date('Y-m-d')], strict: false);
    $later->purchaseOrders()->sync([$supplierOrder->id]);
    expect(collect(GetStockDeliveryImportFile::run($later->refresh())['steps'])->firstWhere('key', 'deposit')['money']['rows'])->toBe([]);
});

test('on an agent container the deposits sent for its orders come off the agent invoice balance, the same figure the import file shows (HELP-4794)', function () {
    $orgAgent      = createFreshOrgAgent($this);
    $agent         = $orgAgent->agent;
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-DEP-'.Str::random(6), [10]);
    $stockDelivery->updateQuietly(['agent_id' => $agent->id]);
    $agent->organisation->update(['currency_id' => $stockDelivery->currency_id]);
    $orgAgent->update(['agent_fee_percentage' => 0]);
    $stockDelivery->items()->sole()->updateQuietly(['net_amount' => 1000]);

    $purchaseOrder = StorePurchaseOrder::make()->action($stockDelivery->parent, array_merge(PurchaseOrder::factory()->definition(), ['reference' => 'AGENT-DEP-PO']), strict: false);
    $purchaseOrder->updateQuietly(['cost_items' => 1000, 'currency_id' => $stockDelivery->currency_id]);
    $stockDelivery->purchaseOrders()->sync([$purchaseOrder->id]);
    $purchaseOrder->depositPayments()->create([
        'group_id'        => $purchaseOrder->group_id,
        'organisation_id' => $purchaseOrder->organisation_id,
        'currency_id'     => $purchaseOrder->currency_id,
        'amount'          => 400,
        'date'            => '2026-11-01',
        'method'          => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderPaymentMethodEnum::BANK_TRANSFER,
    ]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-dep-'.Str::lower(Str::random(6))));
    $invoice = StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh());
    StoreAgentPayment::make()->handle($stockDelivery, ['date' => now()->toDateString(), 'amount' => 100, 'reference' => 'TT-4794']);
    actingAs($this->adminGuest->getUser());

    $invoice = $invoice->refresh();
    $balance = collect(GetStockDeliveryImportFile::run($stockDelivery->refresh())['steps'])->firstWhere('key', 'balance_payment')['money'];

    expect(collect($invoice->advancePayments())->firstWhere('reference', 'AGENT-DEP-PO'))->toMatchArray(['type' => 'deposit', 'amount' => 400.0])
        ->and($invoice->paidAmount())->toBe(500.0)
        ->and($invoice->balanceDue())->toBe(round((float) $invoice->total_amount - 500, 2))
        ->and($balance)->toMatchArray(['total_source' => 'invoice', 'orders_total' => 1000.0, 'deposits' => 400.0, 'payments' => 100.0, 'left' => $invoice->balanceDue()]);
});

test('the import file documents download as one ZIP or one printable PDF in checklist order (HELP-4795)', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'IMPORT-FILE-4795', [10]);
    $pdfBytes      = function (string $text): string {
        $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir().'/mpdf']);
        $mpdf->WriteHTML($text);

        return $mpdf->Output('', 'S');
    };
    $attach        = fn (string $name, string $content, PurchaseOrderAttachmentScopeEnum $scope) => $this->post(
        route('grp.models.stock-delivery.attachment.attach', ['stockDelivery' => $stockDelivery->id]),
        ['attachments' => [\Illuminate\Http\UploadedFile::fake()->createWithContent($name, $content)], 'scope' => $scope->value]
    )->assertSuccessful();
    $attach('payment.pdf', $pdfBytes('payment'), PurchaseOrderAttachmentScopeEnum::BANK_STATEMENT);
    $attach('packing.xlsx', 'not a pdf', PurchaseOrderAttachmentScopeEnum::PACKING_LIST);
    $attach('invoice.pdf', $pdfBytes('invoice'), PurchaseOrderAttachmentScopeEnum::INVOICE);

    $importFile = GetStockDeliveryImportFile::run($stockDelivery->refresh());
    expect($importFile['documents_count'])->toBe(3);
    $url = fn (string $format) => route($importFile['documents_route']['name'], [...$importFile['documents_route']['parameters'], 'format' => $format]);

    $zipPath = $this->get($url('zip'))->assertOk()->baseResponse->getFile()->getPathname();
    $zip     = new ZipArchive();
    $zip->open($zipPath);
    expect(collect(range(0, $zip->numFiles - 1))->map(fn (int $index) => $zip->getNameIndex($index))->all())
        ->toBe(['01 commercial-invoice - invoice.pdf', '02 packing-list - packing.xlsx', '03 balance-payment - payment.pdf']);
    $zip->close();

    $pdfResponse = $this->get($url('pdf'))->assertOk();
    $merged      = $pdfResponse->baseResponse->getFile()->getPathname();
    if (\Illuminate\Support\Facades\Process::run(['which', 'gs'])->successful()) {
        expect(file_get_contents($merged, length: 5))->toBe('%PDF-')
            ->and((new \Smalot\PdfParser\Parser())->parseFile($merged)->getPages())->toHaveCount(3);
    } else {
        expect($pdfResponse->headers->get('content-disposition'))->toContain('.zip');
    }
});

test('a container sheet PO matches a purchase order by its whole reference or its whole number, not by a digit inside it', function () {
    $isSame = fn (string $sheet, string $reference) => (new ReflectionMethod(\App\Actions\GoodsIn\StockDelivery\PreviewStockDeliveryItemsImport::class, 'isSamePurchaseOrder'))
        ->invoke(\App\Actions\GoodsIn\StockDelivery\PreviewStockDeliveryItemsImport::make(), $sheet, $reference);

    expect($isSame('AWIndo-059-UK', 'AWIndo-059-UK'))->toBeTrue()
        ->and($isSame('PO-059 ES', 'AWIndo-059-ES'))->toBeTrue()
        ->and($isSame('59', 'AWIndo-059-UK'))->toBeTrue()
        ->and($isSame('5', 'AWIndo-059-UK'))->toBeFalse()
        ->and($isSame('Indo', 'AWIndo-059-UK'))->toBeFalse()
        ->and($isSame('PO-060', 'AWIndo-059-UK'))->toBeFalse();
});

test('the shipment CBM of a purchase order counts its items as the container page does, an item not received included', function () {
    $orgAgent                       = createFreshOrgAgent($this);
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $purchaseOrder                  = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5);
    $stockDelivery                  = createStockDeliveryWithItems($this, 'CBM-'.Str::random(6), [5]);
    placeDeliveryUnderAgentOrder($stockDelivery, $purchaseOrder);
    $stockDelivery->items()->update(['state' => \App\Enums\GoodsIn\StockDeliveryItem\StockDeliveryItemStateEnum::NOT_RECEIVED->value, 'cbm_in_container' => 2]);

    $shipmentsQuery = (new ReflectionMethod(\App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrders::class, 'shipmentsQuery'))
        ->invoke(\App\Actions\Procurement\PurchaseOrder\UI\IndexPurchaseOrders::make());
    $shipments = json_decode(DB::table('purchase_orders')->where('id', $purchaseOrder->id)->selectSub($shipmentsQuery, 'shipments')->value('shipments'), true);
    $containerPage = \App\Actions\GoodsIn\StockDelivery\UI\ShowStockDelivery::make()->getStockDeliveryWeightAndVolume($stockDelivery->refresh());

    expect((float) collect($shipments)->firstWhere('reference', $stockDelivery->reference)['cbm'])->toEqual(2.0)
        ->and((float) $containerPage['volume'])->toEqual(2.0);
});

test('procurement is told about a delivery booked in without costs from a queue worker that has no permissions team set', function () {
    Notification::fake();
    $user = $this->adminGuest->getUser();
    setPermissionsTeamId($this->group->id);
    $user->assignRole("procurement-clerk-{$this->organisation->id}");
    $stockDelivery = createStockDeliveryWithItems($this, 'NO-COSTS-QUEUE', [10]);
    setPermissionsTeamId(null);

    expect(\App\Actions\GoodsIn\StockDelivery\ReportStockDeliveryBookedInWithoutCosts::run($stockDelivery, ['Shipping']))->toBeGreaterThan(0);
    Notification::assertSentTo($user, \App\Notifications\StockDeliveryBookedInWithoutCostsNotification::class);

    $user->removeRole("procurement-clerk-{$this->organisation->id}");
});

test('a container straight from a supplier takes its other agreed orders, never another supplier\'s (HELP-4725)', function () {
    [$orgSupplier, , $orgSupplierProduct]           = independentOrgSupplierFixture($this);
    [$otherOrgSupplier, $otherSupplierProduct, $otherOrgSupplierProduct] = independentOrgSupplierFixture($this);

    $firstOrder   = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 100);
    $secondOrder  = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 1, 50);
    $otherOrder   = createConfirmedAgentOrder($this, $otherOrgSupplier, $otherOrgSupplierProduct, 0, 30);

    $container = StoreStockDeliveryFromPurchaseOrder::make()->action($firstOrder->refresh());
    $addable   = \App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery::addablePurchaseOrders($container)->pluck('purchase_orders.id');

    expect($container->parent_type)->toBe('OrgSupplier')
        ->and(\App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery::acceptsPurchaseOrders($container))->toBeTrue()
        ->and($addable->contains($secondOrder->id))->toBeTrue()
        ->and($addable->contains($otherOrder->id))->toBeFalse()
        ->and(StoreStockDeliveryFromPurchaseOrder::openAgentDeliveries($secondOrder)->pluck('id')->all())->toContain($container->id)
        ->and(StoreStockDeliveryFromPurchaseOrder::openAgentDeliveries($otherOrder)->pluck('id')->all())->not->toContain($container->id);

    \App\Actions\GoodsIn\StockDelivery\AddPurchaseOrdersToStockDelivery::make()->action($container, ['purchase_order_ids' => [$secondOrder->id]]);

    expect($container->refresh()->purchaseOrders()->pluck('purchase_orders.id')->sort()->values()->all())->toBe(collect([$firstOrder->id, $secondOrder->id])->sort()->values()->all())
        ->and($container->number_purchase_orders)->toBe(2);

    $unmatched = (new ReflectionMethod(\App\Actions\GoodsIn\StockDelivery\PreviewStockDeliveryItemsImport::class, 'unmatched'))
        ->invoke(\App\Actions\GoodsIn\StockDelivery\PreviewStockDeliveryItemsImport::make(), $container, [$otherSupplierProduct->code]);

    expect($unmatched[mb_strtolower($otherSupplierProduct->code)]['lines'])->toBeEmpty();
});

test('booking goods into a location the SKO is not linked to links it as picking when the SKO has no picking location, as storing when it has one (INI-291)', function () {
    $this->stocks    = [StoreStock::make()->action($this->group, array_merge(Stock::factory()->definition(), ['state' => StockStateEnum::ACTIVE]))];
    $this->orgStocks = [\App\Actions\Inventory\OrgStock\StoreOrgStock::make()->action($this->organisation, $this->stocks[0])];
    $stockDelivery   = createStockDeliveryWithItems($this, 'PLACE-LINK-TYPE', [10]);
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery);
    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);

    $stockDeliveryItem = SetStockDeliveryItemCheckedQuantity::make()->action($stockDelivery->items()->first(), ['unit_quantity_checked' => 10]);
    $warehouse         = Warehouse::where('organisation_id', $this->organisation->id)->first() ?? StoreWarehouse::make()->action($this->organisation, Warehouse::factory()->definition());
    $firstLocation     = StoreLocation::make()->action($warehouse, Location::factory()->definition());
    $secondLocation    = StoreLocation::make()->action($warehouse, Location::factory()->definition());

    expect(LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->count())->toBe(0);

    $stockDeliveryItem = UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 4, 'location_id' => $firstLocation->id]);
    UpsertStockDeliveryItemPlaced::make()->action($stockDeliveryItem, ['quantity' => 6, 'location_id' => $secondLocation->id]);

    $linkType = fn (Location $location) => LocationOrgStock::where('org_stock_id', $stockDeliveryItem->org_stock_id)->where('location_id', $location->id)->first()->type;

    expect($linkType($firstLocation))->toBe(\App\Enums\Inventory\LocationStock\LocationStockTypeEnum::PICKING)
        ->and($linkType($secondLocation))->toBe(\App\Enums\Inventory\LocationStock\LocationStockTypeEnum::STORING);
});

test('Close Old PO takes only an order imported into aiku with no agent stage recorded (INI-376)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);

    $madeInAiku = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $imported   = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $imported->update(['source_id' => $imported->organisation_id.':w2'.$imported->id]);
    $staged = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $staged->update(['source_id' => $staged->organisation_id.':w2'.$staged->id, 'production_started_at' => now()]);

    expect(\App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::blockedReason($madeInAiku->refresh()))->not->toBeNull()
        ->and(\App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::blockedReason($staged->refresh()))->not->toBeNull()
        ->and(\App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::blockedReason($imported->refresh()))->toBeNull();

    expect(fn () => \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::make()->action($madeInAiku, ['reason' => 'old']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $closed = \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::make()->action($imported, ['reason' => 'old']);

    expect($closed->state)->toBe(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SETTLED)
        ->and($closed->chs_excluded)->toBeTrue()
        ->and($madeInAiku->refresh()->state)->toBe(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::CONFIRMED);
});

test('Close Old PO offers and accepts only received deliveries through the order\'s agent or from its supplier carrying its SKOs (INI-376)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);

    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $purchaseOrder->update(['source_id' => $purchaseOrder->organisation_id.':w2'.$purchaseOrder->id]);

    $otherSupplierDelivery = createStockDeliveryWithItems($this, 'W2-OTHER-'.Str::random(6), [5]);
    $agentDelivery         = createStockDeliveryWithItems($this, 'W2-AGENT-'.Str::random(6), [5]);
    $otherSupplierDelivery->update(['state' => \App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum::PLACED]);
    $agentDelivery->update(['state' => \App\Enums\GoodsIn\StockDelivery\StockDeliveryStateEnum::PLACED, 'agent_id' => $purchaseOrder->agent_id]);

    $offered = \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::linkableStockDeliveries($purchaseOrder->refresh())->pluck('id')->all();

    expect($offered)->toContain($agentDelivery->id)->not->toContain($otherSupplierDelivery->id);

    expect(fn () => \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::make()->action($purchaseOrder, ['reason' => 'old', 'stock_delivery_id' => $otherSupplierDelivery->id]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::make()->action($purchaseOrder->refresh(), ['reason' => 'old', 'stock_delivery_id' => $agentDelivery->id]);

    expect($purchaseOrder->refresh()->closedAsOld()['stock_delivery_id'])->toBe($agentDelivery->id);
});

test('an order with units ordered at a zero price is not empty and can not be deleted', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this, createFreshOrgAgent($this));

    $purchaseOrder = StorePurchaseOrder::make()->action($orgSupplier, \App\Models\Procurement\PurchaseOrder::factory()->definition());
    $line          = StorePurchaseOrderTransaction::make()->action(
        $purchaseOrder,
        $orgSupplierProduct->supplierProduct->historicSupplierProduct,
        $this->orgStocks[0],
        array_merge(\App\Models\Procurement\PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 5])
    );
    $line->updateQuietly(['net_amount' => 0, 'unit_cost' => 0]);

    expect(\App\Actions\Procurement\PurchaseOrder\DeleteEmptyPurchaseOrders::blockersOf([$purchaseOrder->id])[$purchaseOrder->id])->toContain('items')
        ->and(\App\Actions\Procurement\PurchaseOrder\DeleteEmptyPurchaseOrders::deletableIds($this->group, [$purchaseOrder->id]))->toBeEmpty();

    $line->updateQuietly(['quantity_ordered' => 0]);

    expect(\App\Actions\Procurement\PurchaseOrder\DeleteEmptyPurchaseOrders::deletableIds($this->group, [$purchaseOrder->id]))->toBe([$purchaseOrder->id]);
});

test('clean hand over is recorded on its own only on an agreed order not finished yet, never on a submitted or settled one', function () {
    $orgAgent             = createFreshOrgAgent($this);
    [$supplier, $product] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $checks               = array_values(array_diff($orgAgent->agent->poJourney()['ready_checks'], ['compliance']));
    $fields               = array_map(fn (string $key) => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStageEnum::READY_CHECK_FIELDS[$key], $checks);
    $record               = \App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady::make();

    $orders = [];
    foreach ([\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::CONFIRMED, \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED, \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SETTLED] as $state) {
        $order = createConfirmedAgentOrder($this, $supplier, $product, 0, 4)->refresh();
        $order->updateQuietly(['state' => $state, 'handed_over_at' => null, 'sample_approved_at' => now(), ...array_fill_keys($fields, now()->subDays(2))]);
        $orders[$state->value] = $record->handle($order);
    }

    expect($orders['confirmed']->handed_over_at)->not->toBeNull()
        ->and($orders['submitted']->refresh()->handed_over_at)->toBeNull()
        ->and($orders['settled']->refresh()->handed_over_at)->toBeNull();
});

test('changing the supplier of an agent order joins only an open order of the new supplier, never a draft', function () {
    $orgAgent                   = createFreshOrgAgent($this);
    [$oldSupplier, $oldProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    [$newSupplier, $newProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);

    $source = createConfirmedAgentOrder($this, $oldSupplier, $oldProduct, 0, 6)->refresh();
    $open   = createConfirmedAgentOrder($this, $newSupplier, $newProduct, 1, 4)->refresh();
    $draft  = StorePurchaseOrder::make()->action($newSupplier, array_merge(\App\Models\Procurement\PurchaseOrder::factory()->definition(), ['currency_id' => $source->currency_id]));

    $joinable = \App\Actions\Procurement\PurchaseOrder\ChangePurchaseOrderSupplier::purchaseOrdersToJoinQuery($source, [$newSupplier->id])->pluck('id')->all();

    expect($joinable)->toContain($open->id)->not->toContain($draft->id);

    expect(fn () => \App\Actions\Procurement\PurchaseOrder\ChangePurchaseOrderSupplier::make()->action($source, ['org_supplier_id' => $newSupplier->id, 'into_purchase_order_id' => $draft->id]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $into = \App\Actions\Procurement\PurchaseOrder\ChangePurchaseOrderSupplier::make()->action($source->refresh(), ['org_supplier_id' => $newSupplier->id, 'into_purchase_order_id' => $open->id]);

    expect($into->id)->toBe($open->id)
        ->and($into->purchaseOrderTransactions()->count())->toBe(2)
        ->and($source->refresh()->state)->toBe(\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::CANCELLED)
        ->and($draft->refresh()->purchaseOrderTransactions()->count())->toBe(0);
});

test('the undo move button of the items table reads why it is blocked from one batch of queries for every moved line', function () {
    $orgAgent                     = createFreshOrgAgent($this);
    [$fromSupplier, $fromProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    [$toSupplier, $toProduct]     = createAgentOrgSupplierWithProduct($this, $orgAgent);
    \App\Actions\Inventory\OrgStockHasOrgSupplierProduct\AttachOrgSupplierProductToOrgStock::make()->action($this->orgStocks[0], $toProduct);
    $order     = createConfirmedAgentOrder($this, $fromSupplier, $fromProduct, 0, 30)->refresh();
    $openOrder = createConfirmedAgentOrder($this, $toSupplier, $toProduct, 1, 5)->refresh();
    $line      = $order->purchaseOrderTransactions()->firstOrFail();

    $moved = \App\Actions\Procurement\PurchaseOrderTransaction\MovePurchaseOrderTransactionToSupplier::make()->action($line, ['org_supplier_id' => $toSupplier->id, 'quantity' => 10, 'reference' => $openOrder->reference])['moved'];
    $lines = fn () => $openOrder->purchaseOrderTransactions()->get();

    expect(\App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction::blockedReasons($lines()))
        ->toEqual([$openOrder->purchaseOrderTransactions()->where('id', '!=', $moved->id)->value('id') => 'This item was not moved from another order', $moved->id => null]);

    $order->update(['production_started_at' => now()]);

    \Illuminate\Support\Facades\DB::enableQueryLog();
    $reasons = \App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction::blockedReasons($lines());
    $queries = count(\Illuminate\Support\Facades\DB::getQueryLog());
    \Illuminate\Support\Facades\DB::disableQueryLog();

    $blocked = 'The supplier is already making '.$order->reference;
    $moved->refresh()->setAttribute('undo_move_blocked_reason', $reasons[$moved->id]);
    $resource = (new \App\Http\Resources\Procurement\PurchaseOrderTransactionResource($moved))->toArray(request());

    expect($reasons[$moved->id])->toBe($blocked)
        ->and(\App\Actions\Procurement\PurchaseOrderTransaction\UndoMovePurchaseOrderTransaction::blockedReason($moved->refresh()))->toBe($blocked)
        ->and($resource['undoMove']['blocked_reason'])->toBe($blocked)
        ->and($queries)->toBeLessThanOrEqual(7);
});

test('the repair of sheet rows duplicated by a goods receipt keeps packed sheet rows, keeps to the purchase order asked and refreshes the orders it changed', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $supplierProduct = $orgSupplierProduct->supplierProduct;
    $purchaseOrder   = StorePurchaseOrder::make()->action($orgSupplier, \App\Models\Procurement\PurchaseOrder::factory()->definition());
    $line            = StorePurchaseOrderTransaction::make()->action($purchaseOrder, $supplierProduct->historicSupplierProduct, $this->orgStocks[0], [...\App\Models\Procurement\PurchaseOrderTransaction::factory()->definition(), 'quantity_ordered' => 40]);
    $purchaseOrder->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED, 'submitted_at' => now(), 'sample_approved_at' => now()]);
    $line->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrderTransaction\PurchaseOrderTransactionStateEnum::SUBMITTED]);
    App\Actions\Procurement\AgentGoodsReceipt\StoreAgentGoodsReceipt::make()->action($this->agent, [
        'lines' => [['purchase_order_transaction_id' => $line->id, 'quantity' => 40]],
    ]);
    $sheetRow = fn (\App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum $state) => App\Models\Procurement\AgentWarehouseStock::create([
        'group_id'            => $this->agent->group_id,
        'agent_id'            => $this->agent->id,
        'organisation_id'     => $purchaseOrder->organisation_id,
        'supplier_product_id' => $supplierProduct->id,
        'purchase_order_id'   => $purchaseOrder->id,
        'state'               => $state,
        'quantity'            => 20,
    ]);
    $receivedRow = $sheetRow(\App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum::RECEIVED);
    $packedRow   = $sheetRow(\App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum::PACKED_FOR_NEXT_CONTAINER);
    $repair      = App\Actions\Procurement\AgentWarehouseStock\RepairAgentWarehouseStocksDuplicatedByGoodsReceipts::make();
    $backupsBefore = glob(storage_path('app/repairs/agent-warehouse-stocks-duplicated-by-goods-receipts/*.jsonl')) ?: [];

    expect($repair->handle(true, purchaseOrderId: $purchaseOrder->id + 100000))->toBeEmpty();

    $refreshed = [];
    $this->mock(\App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady::class)
        ->shouldReceive('forPurchaseOrderIds')
        ->once()
        ->andReturnUsing(function ($ids) use (&$refreshed) {
            $refreshed = collect($ids)->values()->all();
        });

    $results = collect($repair->handle(true, purchaseOrderId: $purchaseOrder->id));
    array_map('unlink', array_diff(glob(storage_path('app/repairs/agent-warehouse-stocks-duplicated-by-goods-receipts/*.jsonl')) ?: [], $backupsBefore));

    expect($results)->toHaveCount(1)
        ->and($results->first()['deleted_sheet_rows'])->toBe([$receivedRow->id])
        ->and($results->first()['kept_sheet_rows'])->toBe([$packedRow->id])
        ->and($receivedRow->fresh())->toBeNull()
        ->and($packedRow->fresh())->not->toBeNull()
        ->and($refreshed)->toBe([$purchaseOrder->id]);
});

test('packing part of a warehouse row is limited to the units the agent still holds, not the row quantity', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 6)->refresh();
    $line          = $purchaseOrder->purchaseOrderTransactions()->firstOrFail();
    $container     = StoreStockDeliveryFromPurchaseOrder::make()->action($purchaseOrder);

    $onContainer = (float) $container->items()->sum('unit_quantity');
    $row         = App\Models\Procurement\AgentWarehouseStock::create([
        'group_id'                      => $this->agent->group_id,
        'agent_id'                      => $purchaseOrder->agent_id,
        'organisation_id'               => $purchaseOrder->organisation_id,
        'supplier_product_id'           => $orgSupplierProduct->supplier_product_id,
        'purchase_order_id'             => $purchaseOrder->id,
        'purchase_order_transaction_id' => $line->id,
        'state'                         => App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum::RECEIVED,
        'quantity'                      => $onContainer + 5,
    ]);
    $held        = 5.0;
    $pack        = App\Actions\Procurement\AgentWarehouseStock\PackAgentWarehouseStock::make();

    expect($onContainer)->toBeGreaterThan(0.0)
        ->and(fn () => $pack->handle($row, $held + 1))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and((float) $row->refresh()->quantity)->toBe($onContainer + 5);

    $packed = $pack->handle($row, $held);

    expect((float) $packed->quantity)->toBe($held)
        ->and($packed->state)->toBe(App\Enums\Procurement\AgentWarehouseStock\AgentWarehouseStockStateEnum::PACKED_FOR_NEXT_CONTAINER)
        ->and((float) $row->refresh()->quantity)->toBe($onContainer);
});

test('the delivery address of a purchase order can change until the goods are handed over, not after', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5)->refresh();

    \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrder::make()->action($purchaseOrder, ['delivery_address' => 'W2 Dock 1']);
    expect($purchaseOrder->refresh()->data['delivery_address'])->toBe('W2 Dock 1');

    $purchaseOrder->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::HANDED_OVER]);

    expect(fn () => \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrder::make()->action($purchaseOrder->refresh(), ['delivery_address' => 'W2 Dock 2']))
        ->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($purchaseOrder->refresh()->data['delivery_address'])->toBe('W2 Dock 1');
});

test('renaming a purchase order follows the reference format, keeps the earlier reference and is refused once the order is finished', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5)->refresh();
    $before        = $purchaseOrder->reference;
    $rename        = fn (string $reference) => \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderReference::make()->action($purchaseOrder->refresh(), ['reference' => $reference], $this->adminGuest->getUser());

    expect(fn () => $rename('W2 has spaces'))->toThrow(\Illuminate\Validation\ValidationException::class);

    $rename('W2-'.$purchaseOrder->id);

    expect($purchaseOrder->refresh()->reference)->toBe('W2-'.$purchaseOrder->id)
        ->and($purchaseOrder->data['previous_references'][0]['reference'])->toBe($before)
        ->and($purchaseOrder->data['previous_references'][0]['by'])->toBe($this->adminGuest->getUser()->id);

    foreach ([\App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SETTLED, \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::CANCELLED, \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::NOT_RECEIVED] as $state) {
        $purchaseOrder->updateQuietly(['state' => $state]);
        expect(fn () => $rename('W2-again-'.$purchaseOrder->id))->toThrow(\Illuminate\Validation\ValidationException::class);
    }

    expect($purchaseOrder->refresh()->reference)->toBe('W2-'.$purchaseOrder->id);
});

test('lines cancelled with the whole order show who cancelled the order and when, as they have no audit of their own', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5)->refresh();
    $user          = $this->adminGuest->getUser();
    actingAs($user);

    \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToCancelled::make()->handle($purchaseOrder->refresh());
    $cancelledAt = $purchaseOrder->refresh()->data['cancellation']['at'];

    $this->withoutVite()
        ->get(route('grp.org.procurement.purchase_orders.show', [$purchaseOrder->organisation->slug, $purchaseOrder->slug]).'?tab=items')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('items.data.0.cancellation.by', $user->contact_name ?: $user->username)
            ->where('items.data.0.cancellation.at', $cancelledAt)
            ->etc());
});

test('an agent\'s recent orders drill down from the exact instant the count starts, and its date range keeps orders with no submitted date by their date', function () {
    $orgAgent             = createFreshOrgAgent($this);
    [$supplier, $product] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $agentOrganisation    = $orgAgent->agent->organisation;

    $recent   = createConfirmedAgentOrder($this, $supplier, $product, 0, 2)->refresh();
    $old      = createConfirmedAgentOrder($this, $supplier, $product, 0, 2)->refresh();
    $undated  = createConfirmedAgentOrder($this, $supplier, $product, 0, 2)->refresh();
    $recent->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED, 'submitted_at' => now()->subDays(2)]);
    $old->updateQuietly(['state' => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStateEnum::SUBMITTED, 'submitted_at' => now()->subDays(30), 'date' => now()->subDays(30)]);
    $undated->updateQuietly(['submitted_at' => null, 'date' => now()->subDays(3)]);

    $since    = now()->subDays(\App\Actions\Procurement\PurchaseOrder\UI\ShowAgentOrdersBacklog::RECENT_DAYS)->startOfDay();
    $drill    = (new ReflectionMethod(\App\Actions\Procurement\PurchaseOrder\UI\ShowAgentOrdersBacklog::class, 'recentDrillDown'))
        ->invoke(\App\Actions\Procurement\PurchaseOrder\UI\ShowAgentOrdersBacklog::make(), $agentOrganisation, null, $since);

    actingAs(agentOrganisationAdmin($agentOrganisation, 'w2-bl-'.Str::lower(Str::random(6))));

    $slugs = fn (string $routeName, array $query) => collect($this->withoutVite()->get(route($routeName, [$agentOrganisation->slug, ...$query]))
        ->assertOk()->viewData('page')['props']['data']['data'])->pluck('slug');

    $drilled = $slugs($drill['name'], $drill['parameters']['_query']);
    expect($drilled)->toContain($recent->slug)->not->toContain($old->slug);

    $inRange = $slugs('grp.org.agent.purchase_orders.index', ['between' => ['submitted_at' => now()->subDays(5)->format('Ymd').'-'.now()->format('Ymd')]]);
    expect($inRange)->toContain($recent->slug)->toContain($undated->slug)->not->toContain($old->slug);
});

test('checking many goods receipt lines refreshes the hand over of each order once, after every line is checked', function () {
    $orgAgent             = createFreshOrgAgent($this);
    [$supplier, $product] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $first                = createConfirmedAgentOrder($this, $supplier, $product, 0, 4)->refresh();
    $second               = createConfirmedAgentOrder($this, $supplier, $product, 1, 4)->refresh();
    $first->updateQuietly(['sample_approved_at' => now(), 'production_started_at' => now()]);
    $second->updateQuietly(['sample_approved_at' => now(), 'production_started_at' => now()]);

    $receipt = App\Actions\Procurement\AgentGoodsReceipt\StoreAgentGoodsReceipt::make()->action($orgAgent->agent, [
        'lines' => [
            ['purchase_order_transaction_id' => $first->purchaseOrderTransactions()->value('id'), 'quantity' => 4],
            ['purchase_order_transaction_id' => $second->purchaseOrderTransactions()->value('id'), 'quantity' => 4],
        ],
    ]);

    $calls = [];
    $this->mock(\App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady::class)
        ->shouldReceive('forPurchaseOrderIds')
        ->andReturnUsing(function ($ids) use (&$calls) {
            $calls[] = collect($ids)->unique()->sort()->values()->all();
        });

    $checked = App\Actions\Procurement\AgentGoodsReceipt\CheckAgentGoodsReceiptItems::make()->handle($orgAgent->agent->organisation, $receipt->items()->pluck('id')->all());

    expect($checked)->toBe(2)
        ->and($calls)->toBe([collect([$first->id, $second->id])->sort()->values()->all()])
        ->and($receipt->items()->whereNull('checked_at')->exists())->toBeFalse();
});

test('Close Old PO takes an order split in aiku from an order started before agent orders were followed here (INI-376)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);

    $splitFromOld = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $splitFromNew = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $oldSource    = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $oldSource->updateQuietly(['created_at' => \Illuminate\Support\Carbon::parse(\App\Models\Procurement\PurchaseOrder::AGENT_TRACKING_STARTED_AT)->subMonths(8)]);
    $splitFromOld->updateQuietly(['data' => [...($splitFromOld->data ?? []), 'split_from' => ['id' => $oldSource->id, 'reference' => $oldSource->reference]]]);
    $splitFromNew->updateQuietly(['data' => [...($splitFromNew->data ?? []), 'split_from' => ['id' => $splitFromOld->id, 'reference' => $splitFromOld->reference]]]);

    expect(\App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::blockedReason($splitFromOld->refresh()))->toBeNull()
        ->and(\App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::blockedReason($splitFromNew->refresh()))->not->toBeNull();

    expect(fn () => \App\Actions\Procurement\PurchaseOrder\CloseOldPurchaseOrder::make()->action($splitFromOld, ['reason' => 'old', 'stock_delivery_id' => 'abc']))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('the rename availability check refuses a reference the rename would refuse for its format', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $purchaseOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 5)->refresh();
    $availability  = \App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderReferenceAvailability::make();

    expect($availability->handle($purchaseOrder, 'W2 has spaces')['is_available'])->toBeFalse()
        ->and($availability->handle($purchaseOrder, 'W2 has spaces')['format_error'])->not->toBeNull()
        ->and($availability->handle($purchaseOrder, 'W2-ok-'.$purchaseOrder->id)['is_available'])->toBeTrue();
});

test('an order whose ready to roll checks were all done before it was agreed is handed over as soon as it is agreed', function () {
    $orgAgent             = createFreshOrgAgent($this);
    [$supplier, $product] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $checks               = array_values(array_diff($orgAgent->agent->poJourney()['ready_checks'], ['compliance']));
    $fields               = array_map(fn (string $key) => \App\Enums\Procurement\PurchaseOrder\PurchaseOrderStageEnum::READY_CHECK_FIELDS[$key], $checks);

    $order = StorePurchaseOrder::make()->action($supplier, \App\Models\Procurement\PurchaseOrder::factory()->definition());
    StorePurchaseOrderTransaction::make()->action($order, $product->supplierProduct->historicSupplierProduct, $this->orgStocks[0], array_merge(\App\Models\Procurement\PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 4]));
    $order = UpdatePurchaseOrderStateToSubmitted::make()->action($order->refresh())->refresh();
    $order->updateQuietly(['handed_over_at' => null, 'sample_approved_at' => now(), ...array_fill_keys($fields, now()->subDays(2))]);

    expect(\App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady::run($order)->handed_over_at)->toBeNull();

    $order = \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToConfirmed::make()->action($order->refresh());

    expect($order->refresh()->handed_over_at)->not->toBeNull()
        ->and(\App\Actions\Procurement\PurchaseOrder\RecordPurchaseOrderHandedOverWhenReady::wasRecordedAutomatically($order))->toBeTrue();
});

test('INI-525 the rest of an agent line kept at the agent lets the order settle with the container that took the rest, and still ships later without reopening it', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $order = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 400);
    $line  = $order->purchaseOrderTransactions()->firstOrFail();

    $keepRoute = fn () => route('grp.models.purchase-order.transaction.keep_at_agent', ['purchaseOrder' => $order->id, 'purchaseOrderTransaction' => $line->id]);
    $undoRoute = fn () => route('grp.models.purchase-order.transaction.keep_at_agent.undo', ['purchaseOrder' => $order->id, 'purchaseOrderTransaction' => $line->id]);

    $first = StoreStockDeliveryFromPurchaseOrder::make()->action($order->refresh(), [
        'purchase_order_transaction_ids' => [$line->id],
        'unit_quantities'                => [$line->id => 370],
    ]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($this->orgAgent->agent->organisation, 'agt-keep-hr-'.Str::lower(Str::random(6)), 'hr-c'));
    $this->postJson($keepRoute(), ['quantity' => 30, 'note' => 'Stays at agent'])->assertForbidden();

    actingAs(agentOrganisationAdmin($this->orgAgent->agent->organisation, 'agt-keep-'.Str::lower(Str::random(6))));

    expect(KeepPurchaseOrderTransactionAtAgent::keepableQuantity($line->refresh()))->toBe(30.0);

    $this->postJson($keepRoute(), ['quantity' => 30, 'note' => '  ok  '])->assertJsonValidationErrors('note');
    $this->postJson($keepRoute(), ['quantity' => 31, 'note' => 'Stays at agent'])->assertJsonValidationErrors('quantity');
    $this->postJson($keepRoute(), ['quantity' => 30, 'note' => 'Stays at agent'])->assertRedirect();
    $this->deleteJson($undoRoute())->assertRedirect();

    expect((float) $line->refresh()->quantity_kept_at_agent)->toBe(0.0)
        ->and(StoreStockDeliveryFromPurchaseOrder::transactionsAwaitingDelivery($order)->exists())->toBeTrue();

    $this->postJson($keepRoute(), ['quantity' => 30, 'note' => 'Stays at agent'])->assertRedirect();

    $shippable = StoreStockDeliveryFromPurchaseOrder::withQuantityReadyToShip(StoreStockDeliveryFromPurchaseOrder::whereShippable($order->purchaseOrderTransactions()), true)->firstOrFail();

    expect((float) $line->refresh()->quantity_kept_at_agent)->toBe(30.0)
        ->and($line->data['kept_at_agent'][1]['note'])->toBe('Stays at agent')
        ->and($line->data['kept_at_agent'][0]['undone_at'])->not->toBeNull()
        ->and(StoreStockDeliveryFromPurchaseOrder::transactionsAwaitingDelivery($order)->exists())->toBeFalse()
        ->and((float) $shippable->quantity_ready_to_ship)->toBe(30.0)
        ->and(IndexAgentKeptAtAgent::query($this->orgAgent->agent)->pluck('purchase_order_transactions.id')->all())->toBe([$line->id]);

    $first->items()->update(['state' => StockDeliveryItemStateEnum::DISPATCHED]);
    $first->update(['state' => StockDeliveryStateEnum::DISPATCHED]);
    UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($first->refresh());

    expect($line->refresh()->delivery_state)->toBe(PurchaseOrderTransactionDeliveryStateEnum::DISPATCHED)
        ->and($order->refresh()->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::DISPATCHED)
        ->and($order->state)->not->toBe(PurchaseOrderStateEnum::SETTLED);

    $first->items()->update(['state' => StockDeliveryItemStateEnum::RECEIVED]);
    $first->update(['state' => StockDeliveryStateEnum::RECEIVED]);
    UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($first->refresh());

    expect($order->refresh()->state)->toBe(PurchaseOrderStateEnum::SETTLED)
        ->and($line->refresh()->state)->toBe(PurchaseOrderTransactionStateEnum::SETTLED)
        ->and($order->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::RECEIVED);

    $this->deleteJson($undoRoute())->assertJsonValidationErrors('kept_at_agent');

    expect(fn () => StoreStockDeliveryFromPurchaseOrder::make()->action($order->refresh(), [
        'purchase_order_transaction_ids' => [$line->id],
        'unit_quantities'                => [$line->id => 31],
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $later = StoreStockDeliveryFromPurchaseOrder::make()->action($order->refresh(), [
        'purchase_order_transaction_ids' => [$line->id],
        'unit_quantities'                => [$line->id => 30],
    ]);
    UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($later->refresh());

    expect((float) $later->items()->sum('unit_quantity'))->toBe(30.0)
        ->and($order->refresh()->state)->toBe(PurchaseOrderStateEnum::SETTLED)
        ->and($line->refresh()->state)->toBe(PurchaseOrderTransactionStateEnum::SETTLED)
        ->and(IndexAgentKeptAtAgent::query($this->orgAgent->agent)->exists())->toBeFalse()
        ->and($order->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::RECEIVED);

    expect($later->items()->firstOrFail()->data['kept_at_agent_units'])->toEqual(30);

    $later->items()->update(['state' => StockDeliveryItemStateEnum::RECEIVED]);
    $later->update(['state' => StockDeliveryStateEnum::RECEIVED]);
    UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($later->refresh());

    expect($order->refresh()->state)->toBe(PurchaseOrderStateEnum::SETTLED);

    $first->items()->update(['state' => StockDeliveryItemStateEnum::DISPATCHED]);
    $first->update(['state' => StockDeliveryStateEnum::DISPATCHED]);
    UpdatePurchaseOrdersDeliveryStateFromStockDelivery::run($first->refresh());

    expect($line->refresh()->state)->toBe(PurchaseOrderTransactionStateEnum::CONFIRMED)
        ->and($order->refresh()->state)->not->toBe(PurchaseOrderStateEnum::SETTLED);

    actingAs($this->adminGuest->getUser());
});

test('INI-523 goods in receives a direct supplier parcel: a submitted order is agreed, only what arrived goes on one received delivery, the rest stays open, and only shipping documents follow', function () {
    [$orgSupplier, $supplierProduct, $orgSupplierProduct] = independentOrgSupplierFixture($this);
    $warehouse = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();
    $user      = $this->adminGuest->getUser();
    allowGoodsInOn($warehouse, $user);

    $agreed    = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 100);
    $submitted = StorePurchaseOrder::make()->action($orgSupplier, PurchaseOrder::factory()->definition());
    StorePurchaseOrderTransaction::make()->action(
        $submitted,
        $supplierProduct->historicSupplierProduct,
        $this->orgStocks[1],
        array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 40])
    );
    $submitted = UpdatePurchaseOrderStateToSubmitted::make()->action($submitted->refresh());

    foreach (['Packing list' => 'pl', 'Invoice' => 'inv'] as $scope => $name) {
        $file = UploadedFile::fake()->createWithContent("$name.pdf", '%PDF-1.4 '.$name.' '.Str::random(32));
        \App\Actions\Helpers\Media\SaveModelAttachment::make()->action($agreed, [
            'path'         => $file->getPathname(),
            'originalName' => "$name.pdf",
            'extension'    => 'pdf',
            'scope'        => $scope,
            'sub_scope'    => 'supplier_portal',
            'caption'      => "$name.pdf",
        ]);
    }

    $agreedLine    = $agreed->purchaseOrderTransactions()->sole();
    $submittedLine = $submitted->purchaseOrderTransactions()->sole();

    $options = \App\Actions\GoodsIn\StockDelivery\UI\GetSupplierParcelPurchaseOrders::make()->handle($this->organisation, $warehouse, $orgSupplier->id)['purchase_orders'];
    $listed  = collect($options)->keyBy('id');
    $agreedSkos = (float) $listed[$agreed->id]['lines'][0]['skos_awaiting'];

    expect(collect(\App\Actions\GoodsIn\StockDelivery\UI\GetSupplierParcelPurchaseOrders::make()->suppliers($this->organisation))->pluck('id'))->toContain($orgSupplier->id)
        ->and($listed[$submitted->id]['needs_agreeing'])->toBeTrue()
        ->and($listed[$agreed->id]['needs_agreeing'])->toBeFalse()
        ->and($agreedSkos * \App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::unitsPerSko($agreedLine))->toEqual(100.0)
        ->and(json_encode($options))->not->toContain('net_amount')
        ->and(fn () => \App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::make()->handle($this->organisation, $orgSupplier->id, [$agreedLine->id => 0], $user))
        ->toThrow(ValidationException::class);

    $packsOfThree = (new PurchaseOrderTransaction())->setRelation('orgStock', (new \App\Models\Inventory\OrgStock())->forceFill(['packed_in' => 3]));
    expect(\App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::units(6.667, $packsOfThree, 20))->toEqual(20.0)
        ->and(\App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::units(5, $packsOfThree, 20))->toEqual(15.0);

    $halfSkos      = $agreedSkos / 2;
    $submittedSkos = 40 / \App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::unitsPerSko($submittedLine);

    $stockDelivery = \App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::make()->handle(
        $this->organisation,
        $orgSupplier->id,
        [$agreedLine->id => $halfSkos, $submittedLine->id => $submittedSkos],
        $user
    );

    $submitted = $submitted->refresh();
    $stages    = \App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderStages::run($agreed->refresh());

    expect($stockDelivery->state)->toBe(StockDeliveryStateEnum::RECEIVED)
        ->and($stockDelivery->purchaseOrders()->pluck('purchase_orders.id')->sort()->values()->all())->toBe(collect([$agreed->id, $submitted->id])->sort()->values()->all())
        ->and((float) $stockDelivery->items()->whereRaw("(data->>'purchase_order_transaction_id')::bigint = ?", [$agreedLine->id])->sole()->unit_quantity)->toEqual(50.0)
        ->and($submitted->state)->not->toBe(PurchaseOrderStateEnum::SUBMITTED)
        ->and($submitted->data['agreed_on_receiving']['user_id'])->toBe($user->id)
        ->and($stockDelivery->attachments()->pluck('model_has_attachments.scope')->all())->toBe(['Packing list'])
        ->and($stages['handed_over']['recorded'])->toBeTrue()
        ->and($stages['handed_over']['date']?->toDateString())->toBe($stockDelivery->received_at->toDateString());

    $stillOpen = collect(\App\Actions\GoodsIn\StockDelivery\UI\GetSupplierParcelPurchaseOrders::make()->handle($this->organisation, $warehouse, $orgSupplier->id)['purchase_orders'])->keyBy('id');

    expect((float) $stillOpen[$agreed->id]['lines'][0]['skos_awaiting'])->toEqual($agreedSkos - $halfSkos)
        ->and($stillOpen->has($submitted->id))->toBeFalse();
});

test('INI-523 goods in can not receive a parcel against an agent order or another supplier\'s order, and only goods in staff open the parcel dialog', function () {
    [$orgSupplier] = independentOrgSupplierFixture($this);
    [$otherOrgSupplier, , $otherOrgSupplierProduct] = independentOrgSupplierFixture($this);
    $otherOrder = createConfirmedAgentOrder($this, $otherOrgSupplier, $otherOrgSupplierProduct, 0, 10);
    $warehouse  = $this->organisation->warehouses()->oldest('id')->first() ?? createWarehouse();

    expect(fn () => \App\Actions\GoodsIn\StockDelivery\ReceiveSupplierParcel::make()->handle($this->organisation, $orgSupplier->id, [$otherOrder->purchaseOrderTransactions()->value('id') => 1]))
        ->toThrow(ValidationException::class);

    $outsider = userWithOnlyPermissions($this->organisation, []);
    actingAs($outsider);
    $this->getJson(route('grp.org.warehouses.show.incoming.supplier_parcel.options', [$this->organisation->slug, $warehouse->slug]))->assertForbidden();

    $user = $this->adminGuest->getUser();
    allowGoodsInOn($warehouse, $user);
    actingAs($user);
    $this->getJson(route('grp.org.warehouses.show.incoming.supplier_parcel.options', [$this->organisation->slug, $warehouse->slug]))->assertOk()->assertJsonStructure(['suppliers']);
});

test('our procurement deletes an agent container in process with its agent invoice and fee, while the agent deletes its invoice first (INI-644)', function () {
    StockDelivery::enableAuditing();
    $orgAgent      = createFreshOrgAgent($this);
    $agent         = $orgAgent->agent;
    $stockDelivery = createStockDeliveryWithItems($this, 'AGENT-DEL-'.Str::random(6), [10]);
    $stockDelivery->updateQuietly(['agent_id' => $agent->id, 'parent_type' => 'OrgAgent', 'parent_id' => $orgAgent->id]);
    $agent->organisation->update(['currency_id' => $stockDelivery->currency_id]);
    $orgAgent->update(['agent_fee_percentage' => 5]);
    $stockDelivery->items()->firstOrFail()->updateQuietly(['net_amount' => 100]);

    $invoice = StoreAgentInvoice::make()->handle($agent, $stockDelivery->refresh());
    $fee     = AgentPayment::where('stock_delivery_id', $stockDelivery->id)->where('type', AgentPaymentTypeEnum::AGENT_FEE)->sole();
    $reason  = 'Made twice by mistake';
    $delete  = fn () => $this->delete(route('grp.models.stock-delivery.delete', $stockDelivery->id), ['reason' => $reason]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agent->organisation, 'agt-del-'.Str::lower(Str::random(6))));
    $delete()->assertSessionHasErrors(['state' => __(':reference has the invoice :invoice, the agent has to delete the invoice first', ['reference' => $stockDelivery->reference, 'invoice' => $invoice->reference])]);
    expect($stockDelivery->refresh()->trashed())->toBeFalse()
        ->and(\App\Models\SupplyChain\AgentInvoice::whereKey($invoice->id)->exists())->toBeTrue();

    $transfer = StoreAgentPayment::make()->handle($stockDelivery, ['date' => now()->toDateString(), 'amount' => 50, 'reference' => 'TT-DEL']);

    actingAs($this->adminGuest->getUser());
    $delete()->assertSessionHasErrors('state');
    expect($stockDelivery->refresh()->trashed())->toBeFalse();

    \App\Actions\SupplyChain\AgentPayment\DeleteAgentPayment::make()->handle($transfer);
    $delete()->assertSessionHasNoErrors();

    $deleted = StockDelivery::withTrashed()->findOrFail($stockDelivery->id);
    expect($deleted->trashed())->toBeTrue()
        ->and(\App\Models\SupplyChain\AgentInvoice::whereKey($invoice->id)->exists())->toBeFalse()
        ->and(AgentPayment::onlyTrashed()->whereKey($fee->id)->exists())->toBeTrue()
        ->and($deleted->audits()->where('event', 'agent_invoice_deleted')->sole()->new_values['reason'])->toBe($reason)
        ->and($deleted->audits()->where('event', 'deleted')->get()->pluck('new_values.deletion_reason')->filter()->sole())->toBe($reason);
});

test('a container line goes above its purchase order once someone confirms, once per container, that the agent loaded the units (HELP-5104)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $order = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 200);
    $line  = $order->purchaseOrderTransactions()->firstOrFail();

    $container = StoreStockDeliveryFromPurchaseOrder::make()->action($order->refresh(), [
        'purchase_order_transaction_ids' => [$line->id],
        'unit_quantities'                => [$line->id => 100],
    ]);
    $item      = $container->items()->firstOrFail();
    $unitPrice = (float) $item->net_amount / 100;

    ChangeStockDeliveryItemQuantity::make()->action($item, 150);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($this->orgAgent->agent->organisation, 'agt-over-'.Str::lower(Str::random(6))));
    $this->patchJson(route('grp.models.stock-delivery-item.change-quantity', $item->id), ['unit_quantity' => 250, 'confirm_over_purchase_order' => true])
        ->assertJsonValidationErrors('unit_quantity');
    actingAs($this->adminGuest->getUser());

    expect(fn () => ChangeStockDeliveryItemQuantity::make()->action($item->refresh(), 250))->toThrow(ValidationException::class)
        ->and((float) $item->refresh()->unit_quantity)->toBe(150.0);

    ChangeStockDeliveryItemQuantity::make()->action($item, 250, confirmOverPurchaseOrder: true, confirmedByUserId: $this->adminGuest->getUser()->id);
    $item->refresh();

    expect((float) $item->unit_quantity)->toBe(250.0)
        ->and((float) $item->net_amount)->toEqualWithDelta(250 * $unitPrice, 0.01)
        ->and((float) $line->refresh()->quantity_ordered)->toBe(200.0)
        ->and(ChangeStockDeliveryItemQuantity::overPurchaseOrderConfirmed($container->refresh()))->toBeTrue()
        ->and($container->data['over_purchase_order_confirmed_by_id'])->toBe($this->adminGuest->getUser()->id);

    ChangeStockDeliveryItemQuantity::make()->action($item, 300);

    expect((float) $item->refresh()->unit_quantity)->toBe(300.0);

    ChangeStockDeliveryItemQuantity::make()->action($item, 120);

    expect((float) $item->refresh()->unit_quantity)->toBe(120.0)
        ->and((float) $item->net_amount)->toEqualWithDelta(120 * $unitPrice, 0.01)
        ->and((float) AddPurchaseOrderItemsToStockDelivery::addableItems($container)->get()->keyBy('id')[$line->id]->quantity_awaiting_delivery)->toBe(80.0);
});

test('a container step carries its items forward and back with it', function () {
    $stockDelivery = createStockDeliveryWithItems($this, 'STEP-'.Str::random(6), [10, 5]);
    $step          = fn (string $direction) => $this->patch(route('grp.models.stock-delivery.shipping-state', $stockDelivery->id), ['direction' => $direction])->assertSessionHasNoErrors();
    $itemStates    = fn () => $stockDelivery->items()->pluck('state')->map(fn ($state) => $state->value)->unique()->values()->all();

    $step('next');
    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::CONFIRMED)->and($itemStates())->toBe(['confirmed']);

    $step('next');
    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::READY_TO_SHIP)->and($itemStates())->toBe(['ready_to_ship']);

    $step('previous');
    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::CONFIRMED)->and($itemStates())->toBe(['confirmed']);

    $step('previous');
    expect($stockDelivery->refresh()->state)->toBe(StockDeliveryStateEnum::IN_PROCESS)->and($itemStates())->toBe(['in_process'])
        ->and($stockDelivery->confirmed_at)->toBeNull();
});

test('who pays an agent supplier is a default on the agent and a route of its own on a supplier, set by agents admins only (HELP-5175)', function () {
    $this->withoutVite();
    $orgAgent = createFreshOrgAgent($this);
    $agent    = $orgAgent->agent;
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $supplier = $orgSupplier->supplier;
    $order    = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 1);

    $routeOnOrder = fn () => collect(\App\Actions\Procurement\PurchaseOrder\UI\GetPurchaseOrderData::run($order->fresh())['blueprint'])->pluck('fields')->collapse()->get('supplier_payment_route')['value'] ?? null;
    $setOnAgent    = fn (string $route) => $this->patch(route('grp.models.agent.supplier_payment_route.update', $agent->id), ['supplier_payment_route' => $route]);
    $setOnSupplier = fn (string $route) => $this->patch(route('grp.models.supplier.payment_route.update', $supplier->id), ['supplier_payment_route' => $route]);

    expect($supplier->fresh()->paymentRoute())->toBe(AgentSupplierPaymentRouteEnum::VIA_AGENT)
        ->and($routeOnOrder())->toBeNull();

    actingAs($this->adminGuest->getUser());
    $setOnAgent('agent_default')->assertSessionHasErrors('supplier_payment_route');
    $setOnAgent('direct')->assertSessionHasNoErrors();
    expect($supplier->fresh()->paymentRoute())->toBe(AgentSupplierPaymentRouteEnum::DIRECT)
        ->and($routeOnOrder())->toBe('Supplier paid direct by the buying company');
    expect(collect($this->get(route('grp.org.procurement.purchase_orders.show', [$order->organisation->slug, $order->slug]))->assertOk()->inertiaProps('showcase.blueprint'))->pluck('fields')->collapse()->get('supplier_payment_route')['value'])->toBe('Supplier paid direct by the buying company');
    expect(collect($this->get(route('grp.org.procurement.purchase_orders.edit', [$order->organisation->slug, $order->slug]))->assertOk()->inertiaProps('formData.blueprint'))->pluck('fields')->collapse()->has('supplier_payment_route'))->toBeFalse();

    $setOnSupplier('cash')->assertSessionHasErrors('supplier_payment_route');
    $setOnSupplier('via_shipping_company')->assertSessionHasNoErrors();
    expect($supplier->fresh()->paymentRoute())->toBe(AgentSupplierPaymentRouteEnum::VIA_SHIPPING_COMPANY);

    $setOnSupplier('agent_default')->assertSessionHasNoErrors();
    expect($supplier->fresh()->supplier_payment_route)->toBeNull()
        ->and($supplier->fresh()->paymentRoute())->toBe(AgentSupplierPaymentRouteEnum::DIRECT);

    $agentOrganisation = $agent->organisation;
    $fieldOf = fn (string $url) => collect($this->get($url)->assertOk()->inertiaProps('formData.blueprint'))->pluck('fields')->collapse()->get('supplier_payment_route');
    expect($fieldOf(route('grp.org.agent.settings.edit', $agentOrganisation->slug)))->toMatchArray(['value' => 'direct', 'readonly' => false])
        ->and($fieldOf(route('grp.org.agent.org_suppliers.edit', [$agentOrganisation->slug, $supplier->slug])))->toMatchArray(['value' => 'agent_default', 'readonly' => false]);

    setPermissionsTeamId($this->group->id);
    actingAs(agentOrganisationAdmin($agentOrganisation, 'agt-route-'.Str::lower(Str::random(6))));
    $setOnAgent('via_agent')->assertForbidden();
    $setOnSupplier('via_agent')->assertForbidden();
    expect($fieldOf(route('grp.org.agent.settings.edit', $agentOrganisation->slug))['readonly'])->toBeTrue();
});

test('an order whose supplier is paid direct or via the shipping company is left out of the agent money requests and gets the buyer payment box, unless the agent already paid or asked for it (HELP-5175)', function () {
    $this->withoutVite();
    $orgAgent = createFreshOrgAgent($this);
    $agent    = $orgAgent->agent;
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this, $orgAgent);
    $supplier = $orgSupplier->supplier;
    $order    = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 1);
    $client   = $order->organisation;
    $agent->organisation->update(['currency_id' => $order->currency_id]);
    $ledgerOrder = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 1);
    \App\Actions\SupplyChain\AgentPayment\StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $client->id, 'type' => 'supplier_deposit', 'date' => date('Y-m-d'), 'amount' => 5, 'purchase_order_id' => $ledgerOrder->id]);

    $line     = fn () => collect(\App\Actions\SupplyChain\DepositRequest\GetAgentMoneyRequestLines::run($agent->refresh(), $client)['orders'])->firstWhere('purchase_order_id', $order->id);
    $askFor   = fn (float $amount) => $this->post(route('grp.models.agent.money_request.store', $agent->id), ['organisation_id' => $client->id, 'lines' => [['kind' => 'advance', 'purchase_order_id' => $order->id, 'amount' => $amount]]]);
    $showPage = fn () => $this->get(route('grp.org.procurement.purchase_orders.show', [$client->slug, $order->slug]))->assertOk();

    $advance = $line()['advance_due'];
    expect($advance)->toBeGreaterThan(0);
    $showPage()->assertInertia(fn (AssertableInertia $page) => $page->where('payments', null)->whereNot('agent_money', null));

    foreach ([AgentSupplierPaymentRouteEnum::DIRECT, AgentSupplierPaymentRouteEnum::VIA_SHIPPING_COMPANY] as $routePaidByBuyingCompany) {
        $supplier->update(['supplier_payment_route' => $routePaidByBuyingCompany]);
        expect($line())->toBeNull();
        $askFor($advance)->assertSessionHasErrors();
        $showPage()->assertInertia(fn (AssertableInertia $page) => $page->where('agent_money', null)->where('payments.can_confirm', true));
    }

    \App\Actions\SupplyChain\AgentPayment\StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $client->id, 'type' => 'supplier_deposit', 'date' => date('Y-m-d'), 'amount' => 30, 'purchase_order_id' => $order->id]);
    expect($line())->toMatchArray(['advance_due' => 0.0, 'balance_due' => 30.0]);
    $showPage()->assertInertia(fn (AssertableInertia $page) => $page->where('payments', null)->where('agent_money.paid_to_suppliers', fn ($amount) => (float) $amount === 30.0));

    $supplier->update(['supplier_payment_route' => null]);
    $agent->update(['supplier_payment_route' => AgentSupplierPaymentRouteEnum::DIRECT]);
    expect($line())->toMatchArray(['advance_due' => 0.0, 'balance_due' => 30.0]);

    $agent->update(['supplier_payment_route' => AgentSupplierPaymentRouteEnum::VIA_AGENT]);
    expect($line()['advance_due'])->toBeGreaterThan(0);
});

test('a shipped purchase order line can be lowered to the units in containers, never raised (HELP-5318)', function () {
    [$orgSupplier, $orgSupplierProduct] = createAgentOrgSupplierWithProduct($this);
    $order = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 100);
    $line  = $order->purchaseOrderTransactions()->firstOrFail();

    $container = StoreStockDeliveryFromPurchaseOrder::make()->action($order->refresh(), [
        'purchase_order_transaction_ids' => [$line->id],
        'unit_quantities'                => [$line->id => 100],
    ]);
    ChangeStockDeliveryItemQuantity::make()->action($container->items()->firstOrFail(), 70);
    $container->updateQuietly(['state' => StockDeliveryStateEnum::DISPATCHED]);
    $buyer = $this->adminGuest->getUser();

    expect(AskPurchaseOrderTransactionQuantityChange::isQuantityChangeable($line->refresh()))->toBeTrue()
        ->and(fn () => AskPurchaseOrderTransactionQuantityChange::make()->action($line, ['quantity_ordered' => 120], $buyer))->toThrow(ValidationException::class)
        ->and(fn () => AskPurchaseOrderTransactionQuantityChange::make()->action($line->refresh(), ['quantity_ordered' => 60], $buyer))->toThrow(ValidationException::class);

    AskPurchaseOrderTransactionQuantityChange::make()->action($line->refresh(), ['quantity_ordered' => 70], $buyer);

    expect((float) $line->refresh()->quantity_ordered)->toBe(70.0)
        ->and(AskPurchaseOrderTransactionQuantityChange::isQuantityChangeable($line))->toBeFalse();
});

test('agent accounting opens for the agent manager and accounting staff, not for agent clerks or procurement viewers, who keep procurement (INI-779)', function () {
    $this->withoutVite();
    $orgAgent = createFreshOrgAgent($this);
    $agent    = $orgAgent->agent;
    UpdateAgentMonthlyBilling::make()->action($agent, ['agent_fee_monthly' => true, 'monthly_billing_mode' => AgentMonthlyBillingModeEnum::EACH_ORGANISATION->value, 'monthly_billing_currency_id' => $agent->organisation->currency_id, 'charges_retainer' => true, 'monthly_retainer_amount' => 300]);
    $organisation = $agent->refresh()->organisation;
    $order        = createConfirmedAgentOrder($this, ...[...createAgentOrgSupplierWithProduct($this, $orgAgent), 0, 5]);
    $invoice      = IssueAgentMonthlyInvoice::make()->handle($agent, AgentMonthlyInvoiceTypeEnum::RETAINER, CarbonImmutable::parse('2026-11-01'))->first();

    StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $orgAgent->organisation_id, 'type' => AgentPaymentTypeEnum::SUPPLIER_DEPOSIT->value, 'date' => now()->toDateString(), 'amount' => 1, 'purchase_order_id' => $order->id]);

    setPermissionsTeamId($this->group->id);
    $staff = fn (string ...$codes) => tap(
        agentOrganisationAdmin($organisation, 'agt-acc-'.Str::lower(Str::random(8)), $codes[0]),
        fn (User $user) => isset($codes[1]) ? $user->assignRole(RolesEnum::getRoleName($codes[1], $organisation)) : null
    );

    $accounting = 'grp.org.agent.accounting.';
    $pages      = [
        ...array_map(fn (string $name) => route($accounting.$name, $organisation->slug), ['dashboard', 'ledger.index', 'deposit_requests.index', 'invoices.index', 'invoice_commission.index', 'commission.index']),
        route($accounting.'monthly_invoices.pdf', [$organisation->slug, $invoice->id]),
    ];
    $createPage = route($accounting.'deposit_requests.create', $organisation->slug);
    $orderPage  = route('grp.org.agent.purchase_orders.show', [$organisation->slug, $order->slug]);
    $storeEntry = fn (array $data = []) => $this->post(route('grp.models.agent.ledger_entry.store', $agent->id), [
        'organisation_id' => $orgAgent->organisation_id,
        'date'            => now()->toDateString(),
        'type'            => AgentPaymentTypeEnum::OTHER_EXPENSE->value,
        'amount'          => 5,
        ...$data,
    ]);
    $menu = fn (User $user) => array_keys(\App\Actions\UI\Grp\Layout\GetAgentOrganisationNavigation::run($user, $organisation));

    foreach ([['agt-c'], ['buy-v']] as $codes) {
        actingAs($user = $staff(...$codes));
        foreach ([...$pages, $createPage] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('grp.models.agent.money_request.store', $agent->id))->assertForbidden();
        $this->post(route('grp.models.agent.commission_invoice.store', $agent->id))->assertForbidden();
        expect($menu($user))->not->toContain('agent_accounting')->toContain('agent_orders');
        $this->get($orderPage)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('agent_money.route', null)->where('agent_money.requests_route', null));
        $this->get(route('grp.org.agent.purchase_orders.index', $organisation->slug))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('selected_purchase_orders_money_request', null));
    }

    $agentMoneyTab = route('grp.org.agent.org_agents.show', [$organisation->slug, $orgAgent->slug, 'tab' => 'money']);
    $lineOf        = fn (array $data) => StoreAgentLedgerEntry::make()->action($agent, ['organisation_id' => $orgAgent->organisation_id, 'date' => now()->toDateString(), 'amount' => 2, ...$data]);

    actingAs($staff('agt-c'));
    $this->get($agentMoneyTab)->assertForbidden();
    $storeEntry()->assertForbidden();
    $storeEntry(['purchase_order_id' => $order->id, 'type' => AgentPaymentTypeEnum::TRANSFER_RECEIVED->value])->assertForbidden();
    $storeEntry(['purchase_order_id' => $order->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->delete(route('grp.models.agent_payment.delete', $lineOf(['type' => AgentPaymentTypeEnum::OTHER_EXPENSE->value])->id))->assertForbidden();
    $this->delete(route('grp.models.agent_payment.delete', $lineOf(['type' => AgentPaymentTypeEnum::SUPPLIER_BALANCE->value, 'purchase_order_id' => $order->id])->id), ['reason' => 'Entered twice by mistake'])->assertSessionHasNoErrors()->assertRedirect();

    foreach ([['agt-m'], ['agt-c', RolesEnum::ACCOUNTING_CLERK->value], ['acc-c'], ['org-admin']] as $codes) {
        actingAs($user = $staff(...$codes));
        foreach ([...$pages, $createPage] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get($pages[1])->assertInertia(fn (AssertableInertia $page) => $page->whereNot('form', null));
        $this->get($agentMoneyTab)->assertOk();
        $storeEntry()->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('grp.models.agent.money_request.store', $agent->id))->assertSessionHasErrors();
        expect($menu($user))->toContain('agent_accounting');
        $this->get($orderPage)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('agent_money.route.name', $accounting.'deposit_requests.create')->where('agent_money.requests_route.name', $accounting.'deposit_requests.index'));
    }

    actingAs($viewer = $staff('acc-v'));
    foreach ($pages as $url) {
        $this->get($url)->assertOk();
    }
    $this->get($createPage)->assertForbidden();
    $storeEntry()->assertForbidden();
    $this->get($pages[1])->assertInertia(fn (AssertableInertia $page) => $page->where('form', null));
    expect($menu($viewer))->toBe(['agent_accounting']);

    actingAs(userWithJobPosition($this, 'buy', 'buyer-'.Str::lower(Str::random(8))));
    $this->get(route('grp.org.procurement.org_agents.show.monthly_invoices.pdf', [$orgAgent->organisation->slug, $orgAgent->slug, $invoice->id]))->assertOk();

    actingAs($this->adminGuest->getUser());
});

test('the stock deliveries list opens in the warehouse of an agent organisation', function () {
    $agentOrganisation = createFreshOrgAgent($this)->agent->organisation;
    $warehouse         = $agentOrganisation->warehouses()->first() ?? StoreWarehouse::make()->action($agentOrganisation, Warehouse::factory()->definition());
    $routeName         = 'grp.org.warehouses.show.agent_incoming.stock_deliveries.index';

    $user = $this->adminGuest->getUser();
    allowGoodsInOn($warehouse, $user);
    actingAs($user->refresh());

    $this->get(route($routeName, [$agentOrganisation->slug, $warehouse->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Procurement/StockDeliveries')
            ->where('breadcrumbs', fn ($breadcrumbs) => data_get(collect($breadcrumbs)->last(), 'simple.route.name') === $routeName)
            ->etc());
});

test('INI-812 the on the way counters of a SKO and its family follow its purchase order, back to 0 once the goods are put away', function () {
    $orgStock       = createUnlinkedOrgStock($this);
    $stockFamily    = StoreStockFamily::make()->action($this->group, StockFamily::factory()->definition());
    $orgStockFamily = \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($this->organisation, $stockFamily, []);
    $orgStock->update(['org_stock_family_id' => $orgStockFamily->id]);
    $this->orgStocks = [$orgStock];

    [$orgSupplier, , $orgSupplierProduct] = independentOrgSupplierFixture($this);
    $purchaseOrder                        = createConfirmedAgentOrder($this, $orgSupplier, $orgSupplierProduct, 0, 10);
    $onTheWay                             = fn () => [(int) $orgStock->stats()->value('on_the_way_po_count'), (int) $orgStockFamily->stats()->value('on_the_way_po_count')];

    expect($onTheWay())->toBe([0, 0]);

    $stockDelivery = StoreStockDeliveryFromPurchaseOrder::make()->action($purchaseOrder->refresh());
    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery->refresh());

    expect($purchaseOrder->fresh()->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::DISPATCHED)
        ->and($onTheWay())->toBe([1, 1])
        ->and((float) $orgStock->stats()->value('on_the_way_po_value'))->toBe((float) $purchaseOrder->purchaseOrderTransactions()->sum('org_net_amount'));

    $stockDelivery = UpdateStockDeliveryStateToReceived::make()->action($stockDelivery);
    $item          = $stockDelivery->items()->first();
    $item          = SetStockDeliveryItemCheckedQuantity::make()->action($item, ['unit_quantity_checked' => $item->unit_quantity]);
    SetStockDeliveryItemAsPlaced::make()->action($item, ['location_org_stock_id' => createLocationOrgStockFor($this, $item)->id]);

    expect($item->fresh()->state)->toBe(StockDeliveryItemStateEnum::PLACED)
        ->and($onTheWay())->toBe([0, 0])
        ->and((float) $orgStock->stats()->value('on_the_way_po_value'))->toBe(0.0);
});

test('INI-813 a SKO dispatched on a part-shipped purchase order is on the way until its own line arrives', function () {
    $this->orgStocks = [createUnlinkedOrgStock($this), createUnlinkedOrgStock($this)];
    $stockFamily     = StoreStockFamily::make()->action($this->group, StockFamily::factory()->definition());
    $orgStockFamily  = \App\Actions\Inventory\OrgStockFamily\StoreOrgStockFamily::make()->action($this->organisation, $stockFamily, []);
    collect($this->orgStocks)->each->update(['org_stock_family_id' => $orgStockFamily->id]);

    [$orgSupplier, , $orgSupplierProduct] = independentOrgSupplierFixture($this);
    $purchaseOrder                        = StorePurchaseOrder::make()->action($orgSupplier, PurchaseOrder::factory()->definition());
    foreach ($this->orgStocks as $orgStock) {
        StorePurchaseOrderTransaction::make()->action($purchaseOrder, $orgSupplierProduct->supplierProduct->historicSupplierProduct, $orgStock, array_merge(PurchaseOrderTransaction::factory()->definition(), ['quantity_ordered' => 10]));
    }
    $purchaseOrder = UpdatePurchaseOrderStateToSubmitted::make()->action($purchaseOrder->refresh());
    $purchaseOrder = \App\Actions\Procurement\PurchaseOrder\UpdatePurchaseOrderStateToConfirmed::make()->action($purchaseOrder->refresh());
    $shippedLine   = $purchaseOrder->purchaseOrderTransactions()->where('org_stock_id', $this->orgStocks[0]->id)->first();
    $onTheWay      = fn () => [...array_map(fn (OrgStock $orgStock) => (int) $orgStock->stats()->value('on_the_way_po_count'), $this->orgStocks), (int) $orgStockFamily->stats()->value('on_the_way_po_count')];

    $stockDelivery = StoreStockDeliveryFromPurchaseOrder::make()->action($purchaseOrder->refresh(), ['purchase_order_transaction_ids' => [$shippedLine->id]]);
    expect($onTheWay())->toBe([0, 0, 0]);

    $stockDelivery = DispatchStockDelivery::make()->action($stockDelivery->refresh());
    expect($purchaseOrder->fresh()->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::IN_PROCESS)
        ->and($onTheWay())->toBe([1, 0, 1])
        ->and((float) $orgStockFamily->stats()->value('on_the_way_po_value'))->toBe((float) $shippedLine->fresh()->org_net_amount);

    \App\Actions\GoodsIn\StockDelivery\ReceiveStockDelivery::make()->action($stockDelivery->refresh());
    expect($purchaseOrder->fresh()->delivery_state)->toBe(PurchaseOrderDeliveryStateEnum::IN_PROCESS)
        ->and($onTheWay())->toBe([0, 0, 0]);
});
