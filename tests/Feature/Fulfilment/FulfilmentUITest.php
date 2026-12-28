<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 26 Nov 2024 20:58:56 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\StandaloneFulfilmentInvoice\StoreStandaloneFulfilmentInvoice;
use App\Actions\Billables\Rental\StoreRental;
use App\Actions\Accounting\InvoiceTransaction\StoreInvoiceTransaction;
use App\Actions\Billables\Service\StoreService;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Comms\OrgPostRoom\StoreOrgPostRoom;
use App\Actions\Comms\Outbox\StoreOutbox;
use App\Actions\Fulfilment\Pallet\AttachPalletToReturn;
use App\Actions\Fulfilment\Pallet\BookInPallet;
use App\Actions\Fulfilment\Pallet\StorePallet;
use App\Actions\Fulfilment\Pallet\StorePalletCreatedInPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\Notifications\SendPalletDeliveryNotification;
use App\Actions\Fulfilment\PalletDelivery\ReceivePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SetPalletDeliveryAsBookedIn;
use App\Actions\Fulfilment\PalletDelivery\StartBookingPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\StorePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SubmitAndConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnFromAiOrderEmail;
use App\Actions\Fulfilment\PalletReturn\DispatchPalletReturn;
use App\Actions\Fulfilment\PalletReturn\Notifications\SendPalletReturnNotification;
use App\Actions\Fulfilment\PalletReturn\PickedPalletReturn;
use App\Actions\Fulfilment\PalletReturn\PickingPalletReturn;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Actions\Fulfilment\PalletReturn\SubmitAndConfirmPalletReturn;
use App\Actions\Fulfilment\RecurringBill\ConsolidateRecurringBill;
use App\Actions\Fulfilment\RecurringBill\StoreRecurringBill;
use App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement;
use App\Actions\Fulfilment\Space\StoreSpace;
use App\Actions\Fulfilment\StoredItem\StoreStoredItem;
use App\Actions\Fulfilment\StoredItemAudit\StoreStoredItemAudit;
use App\Actions\Fulfilment\StoredItemAudit\StoreStoredItemAuditFromPallet;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Billables\Rental\RentalStateEnum;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Actions\Fulfilment\Fulfilment\UI\GetFulfilmentCharges;
use App\Enums\Billables\Service\ServiceChargeGroupEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Comms\Outbox\OutboxTypeEnum;
use App\Enums\Comms\PostRoom\PostRoomCodeEnum;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\Pallet\PalletTypeEnum;
use App\Enums\Fulfilment\PalletDelivery\PalletDeliveryStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum;
use App\Enums\Fulfilment\StoredItemAudit\StoredItemAuditStateEnum;
use App\Enums\UI\Accounting\InvoicesInFulfilmentCustomerTabsEnum;
use App\Enums\UI\Fulfilment\FulfilmentAssetsTabsEnum;
use App\Enums\UI\Fulfilment\FulfilmentsTabsEnum;
use App\Enums\UI\Fulfilment\PhysicalGoodsTabsEnum;
use App\Enums\UI\Fulfilment\RentalsTabsEnum;
use App\Enums\UI\Fulfilment\ServicesTabsEnum;
use App\Models\Accounting\Invoice;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Billables\Rental;
use App\Models\Billables\Service;
use App\Models\Catalogue\Shop;
use App\Models\Comms\Outbox;
use App\Models\Comms\PostRoom;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\FulfilmentTransaction;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\PalletDelivery;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\RecurringBill;
use App\Models\Fulfilment\RentalAgreement;
use App\Models\Fulfilment\StoredItem;
use App\Models\Fulfilment\StoredItemAudit;
use App\Models\Inventory\Location;
use App\Models\Catalogue\HistoricAsset;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patch;

uses()->group('ui');


beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $this->organisation = createOrganisation();
    $this->adminGuest   = createAdminGuest($this->organisation->group);
    $this->warehouse    = createWarehouse();
    $this->fulfilment   = createFulfilment($this->organisation);
    $location           = $this->warehouse->locations()->first();
    if (!$location) {
        StoreLocation::run(
            $this->warehouse,
            Location::factory()->definition()
        );
        StoreLocation::run(
            $this->warehouse,
            Location::factory()->definition()
        );
    }

    $shop = Shop::first();
    if (!$shop) {
        $storeData = Shop::factory()->definition();
        data_set($storeData, 'type', ShopTypeEnum::FULFILMENT);
        data_set($storeData, 'warehouses', [$this->warehouse->id]);

        $shop = StoreShop::make()->action(
            $this->organisation,
            $storeData
        );
    }
    $this->shop = $shop;

    $this->shop = UpdateShop::make()->action($this->shop, ['state' => ShopStateEnum::OPEN]);

    list(
        $this->tradeUnit,
        $this->product
    ) = createProduct($this->shop);

    $this->website = createWebsite($this->shop);

    $this->customer = createCustomer($this->shop);

    $postRoom = PostRoom::where('code', PostRoomCodeEnum::MARKETING_NOTIFICATION)->first();

    $orgPostRoom = StoreOrgPostRoom::make()->action($postRoom, $this->organisation, []);

    $marketingOutbox = Outbox::where('shop_id', $this->shop->id)->where('type', OutboxTypeEnum::CUSTOMER_NOTIFICATION)->first();

    if (!$marketingOutbox) {
        StoreOutbox::make()->action($orgPostRoom, $this->shop, [
            'code'  => OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER,
            'type'  => OutboxTypeEnum::CUSTOMER_NOTIFICATION,
            'state' => OutboxStateEnum::ACTIVE,
            'name'  => 'invoice outbox'
        ]);
    }


    $pallet = Pallet::first();
    if (!$pallet) {
        $storeData = Pallet::factory()->definition();
        data_set($storeData, 'state', PalletStateEnum::SUBMITTED);
        data_set($storeData, 'warehouse_id', $this->warehouse->id);


        $pallet = StorePallet::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->pallet = $pallet;

    $palletDelivery = PalletDelivery::first();
    if (!$palletDelivery) {
        data_set($storeData, 'warehouse_id', $this->warehouse->id);
        data_set($storeData, 'state', PalletDeliveryStateEnum::IN_PROCESS);

        $palletDelivery = StorePalletDelivery::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->palletDelivery = $palletDelivery;

    $palletReturn = PalletReturn::first();
    if (!$palletReturn) {
        data_set($storeData, 'warehouse_id', $this->warehouse->id);
        data_set($storeData, 'state', PalletReturnStateEnum::IN_PROCESS);

        $palletReturn = StorePalletReturn::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->palletReturn = $palletReturn;

    $storedItemReturn = PalletReturn::where('type', PalletReturnTypeEnum::STORED_ITEM)->first();
    if (!$storedItemReturn) {
        data_set($storeData, 'warehouse_id', $this->warehouse->id);
        data_set($storeData, 'state', PalletReturnStateEnum::IN_PROCESS);

        $storedItemReturn = StorePalletReturn::make()->actionWithStoredItems(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->storedItemReturn = $storedItemReturn;

    $rental = Rental::first();
    if (!$rental) {
        data_set($storeData, 'code', 'TEST');
        data_set($storeData, 'state', RentalStateEnum::ACTIVE);
        data_set($storeData, 'name', 'test');
        data_set($storeData, 'price', 100);
        data_set($storeData, 'unit', RentalUnitEnum::DAY->value);

        $rental = StoreRental::make()->action(
            $this->shop,
            $storeData
        );
    }

    $this->rental = $rental;

    $service = Service::first();
    if (!$service) {
        data_set($storeData, 'code', 'TEST');
        data_set($storeData, 'state', ServiceStateEnum::ACTIVE);
        data_set($storeData, 'name', 'test');
        data_set($storeData, 'price', 100);
        data_set($storeData, 'unit', RentalUnitEnum::DAY->value);

        $service = StoreService::make()->action(
            $this->shop,
            $storeData
        );
    }

    $this->service = $service;

    $storedItem = StoredItem::first();
    if (!$storedItem) {
        data_set($storeData, 'reference', 'stored-item-ref');

        $storedItem = StoreStoredItem::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->storedItem = $storedItem;

    $rentalAgreement = RentalAgreement::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->first();
    if (!$rentalAgreement) {
        data_set($storeData, 'billing_cycle', RentalAgreementBillingCycleEnum::MONTHLY);
        data_set($storeData, 'state', RentalAgreementStateEnum::ACTIVE);
        data_set($storeData, 'username', 'test');
        data_set($storeData, 'email', 'test@aiku.io');


        $rentalAgreement = StoreRentalAgreement::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }
    $this->rentalAgreement = $rentalAgreement;

    $recurringBill = RecurringBill::first();
    if (!$recurringBill) {
        data_set($storeData, 'start_date', now());

        $recurringBill = StoreRecurringBill::make()->action(
            $this->rentalAgreement,
            $storeData
        );
    }
    $this->recurringBill = $recurringBill;

    $invoice = Invoice::where("type", InvoiceTypeEnum::INVOICE->value)->first();
    if (!$invoice) {
        $invoice = ConsolidateRecurringBill::make()->action($recurringBill);
    }

    $this->invoice = $invoice;

    $refund = Invoice::where("type", InvoiceTypeEnum::REFUND->value)->first();
    if (!$refund) {
        $refund = StoreRefund::make()->action($invoice, []);
    }
    $this->refund = $refund;


    $space = $this->customer->fulfilmentCustomer->spaces()->first();
    if (!$space) {
        $space = StoreSpace::run(
            $this->customer->fulfilmentCustomer,
            [
                'reference'       => 'test',
                'exclude_weekend' => false,
                'start_at'        => now(),
                'end_at'          => now()->addDays(10),
                'rental_id'       => $this->rental->id
            ]
        );
    }

    $this->space = $space;

    $storedItemAudit = StoredItemAudit::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->first();
    if (!$storedItemAudit) {
        $storedItemAudit = StoreStoredItemAudit::make()->action(
            $this->customer->fulfilmentCustomer,
            [
                'warehouse_id' => $this->warehouse->id,
            ]
        );
    }
    $this->storedItemAudit = $storedItemAudit;

    $this->artisan('group:seed_aiku_scoped_sections')->assertExitCode(0);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->adminGuest->getUser());
});

test('UI list of fulfilment shops', function () {
    $response = get(route('grp.org.fulfilments.index', $this->organisation->slug));
    expect(FulfilmentsTabsEnum::FULFILMENT_SHOPS->value)->toBe('fulfilments');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Fulfilments')
            ->has('title')->has('tabs')->has(FulfilmentsTabsEnum::FULFILMENT_SHOPS->value.'.data')
            ->has('breadcrumbs', 2);
    });
});

test('UI create fulfilment', function () {
    $response = get(route('grp.org.fulfilments.create', $this->organisation->slug));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 3);
    });
});

test('UI edit fulfilment', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.settings.edit', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 3)
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.fulfilment.update')
                    ->where('parameters', [$this->fulfilment->id])
            )
            ->has('breadcrumbs', 3);
    });

    $mailbox = collect($response->viewData('page')['props']['formData']['blueprint'])->firstWhere('label', 'Gmail inbox');
    expect($mailbox['fields'])->toHaveKey('mailbox')
        ->and($mailbox['fields'])->not->toHaveKey('mailbox_sender_name')
        ->and($mailbox['fields']['mailbox']['value']['connect_url'])->toContain('from=fulfilment')
        ->and($mailbox['fields']['mailbox']['value']['can_connect'])->toBeTrue();

    $googleUrl = \App\Actions\Comms\Mailbox\ConnectShopMailbox::make()->handle($this->fulfilment->shop, 1, null, 'fulfilment')->getTargetUrl();
    parse_str(parse_url($googleUrl, PHP_URL_QUERY), $query);
    expect(json_decode(\Illuminate\Support\Facades\Crypt::decryptString($query['state']), true)['return'])
        ->toStartWith(route('grp.org.fulfilments.show.settings.edit', [$this->organisation->slug, $this->fulfilment->slug]));
});

test('a fulfilment supervisor sees the Gmail inbox but only an admin can connect it', function () {
    $supervisor = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->organisation->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []])->getUser();
    actingAsUserWithRoles($supervisor, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName('fulfilment-shop-supervisor', $this->fulfilment)]);

    $response = get(route('grp.org.fulfilments.show.settings.edit', [$this->organisation->slug, $this->fulfilment->slug]))->assertOk();
    $mailbox  = collect($response->viewData('page')['props']['formData']['blueprint'])->firstWhere('label', 'Gmail inbox');
    expect($mailbox['fields']['mailbox']['value']['can_connect'])->toBeFalse();

    get(route('grp.org.shops.show.settings.mailbox.connect', [$this->organisation->slug, $this->fulfilment->shop->slug]))->assertForbidden();
});

test('UI show fulfilment shop', function () {
    $fulfilment = $this->shop->fulfilment;
    $response   = get(
        route(
            'grp.org.fulfilments.show.operations.dashboard',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Fulfilment')
            ->has('title')->has('tabs')
            ->has('breadcrumbs', 2);
    });
});


test('the fulfilment history tab lists changes to its settings and to its shop', function () {
    $fulfilment = $this->shop->fulfilment;
    \App\Actions\Fulfilment\Fulfilment\UpdateFulfilment::make()->action($fulfilment, ['weekly_cut_off_day' => 'Tuesday']);
    \App\Actions\Catalogue\Shop\UpdateShop::make()->action($fulfilment->shop, ['name' => 'Renamed for its history']);

    $response = get(route('grp.org.fulfilments.show.operations.dashboard', [$this->organisation->slug, $fulfilment->slug, 'tab' => 'history']))->assertOk();
    $history  = collect($response->viewData('page')['props']['history']['data']);

    expect($history->pluck('auditable_type')->unique()->sort()->values()->all())->toBe(['Fulfilment', 'Shop']);
});

test('UI show fulfilment shop customers list', function () {
    $fulfilment = $this->shop->fulfilment;

    $response = get(
        route(
            'grp.org.fulfilments.show.crm.customers.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomers')
            ->has('title')
            ->has('breadcrumbs', 3);
    });
});

test('UI show fulfilment shop customers pending approval list', function () {
    $fulfilment = $this->shop->fulfilment;

    $response = get(
        route(
            'grp.org.fulfilments.show.crm.customers.pending_approval.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomers')
            ->has('title')
            ->has('breadcrumbs', 3);
    });
});

test('UI show fulfilment shop customers reject list', function () {
    $fulfilment = $this->shop->fulfilment;

    $response = get(
        route(
            'grp.org.fulfilments.show.crm.customers.rejected.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomers')
            ->has('title')
            ->has('breadcrumbs', 3);
    });
});


// Indexes

test('UI Index fulfilment assets', function () {
    $response = $this->get(route('grp.org.fulfilments.show.catalogue.index', [$this->organisation->slug, $this->fulfilment->slug]));

    expect(FulfilmentAssetsTabsEnum::DASHBOARD->value)->toBe('dashboard');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Products')
            ->has('title')
            ->has('tabs')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index fulfilment physical goods', function () {
    $response = $this->get(route('grp.org.fulfilments.show.catalogue.physical_goods.index', [$this->organisation->slug, $this->fulfilment->slug]));

    expect(PhysicalGoodsTabsEnum::PHYSICAL_GOODS->value)->toBe('physical_goods');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PhysicalGoods')
            ->has('title')
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

test('UI Index fulfilment rentals', function () {
    $response = $this->get(route('grp.org.fulfilments.show.catalogue.rentals.index', [$this->organisation->slug, $this->fulfilment->slug]));

    expect(RentalsTabsEnum::RENTALS->value)->toBe('rentals');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Rentals')
            ->has('title')
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

test('UI Index fulfilment services', function () {
    $response = $this->get(route('grp.org.fulfilments.show.catalogue.services.index', [$this->organisation->slug, $this->fulfilment->slug]));

    expect(ServicesTabsEnum::SERVICES->value)->toBe('services');

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Services')
            ->has('title')
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

// Fulfilment Customer

test('UI create fulfilment customer', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.create', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomer')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('the mailbox archive keeps the mails of a fulfilment customer\'s order senders', function () {
    $fulfilmentCustomer = $this->customer->fulfilmentCustomer;
    $sender             = 'orders.'.Str::lower(Str::random(6)).'@example.com';
    $originalData       = $fulfilmentCustomer->data;
    $fulfilmentCustomer->update(['data' => array_merge($originalData ?? [], ['order_email' => ['senders' => [$sender]]])]);
    $raw = [
        'id'           => 'fulfilment-sender-'.$sender,
        'threadId'     => 'th-fulfilment-sender',
        'labelIds'     => ['INBOX'],
        'internalDate' => '1780000000000',
        'payload'      => [
            'mimeType' => 'text/plain',
            'headers'  => [['name' => 'From', 'value' => "Orders <$sender>"], ['name' => 'To', 'value' => 'info@fulfilment.test'], ['name' => 'Subject', 'value' => 'Orders today']],
            'body'     => ['data' => rtrim(strtr(base64_encode('Please send the attached orders'), '+/', '-_'), '=')],
        ],
    ];

    $archived = \App\Actions\Comms\Mailbox\ArchiveShopMailbox::make()->archive($this->shop, 'info@fulfilment.test', $raw);

    expect($archived?->customer_id)->toBe($this->customer->id);

    \Illuminate\Support\Facades\Cache::forget('mailbox-archive-top-addresses:'.$this->shop->id);
    expect(\App\Actions\Comms\Mailbox\ArchiveShopMailbox::topAddresses($this->shop))->toContain($sender, mb_strtolower($this->customer->email));
    \Illuminate\Support\Facades\Cache::forget('mailbox-archive-top-addresses:'.$this->shop->id);

    $enquirer = 'enquiry.'.Str::lower(Str::random(6)).'@example.com';
    $enquiry  = \App\Actions\Comms\Mailbox\ArchiveShopMailbox::make()->archive($this->shop, 'info@fulfilment.test', array_replace_recursive($raw, [
        'id'      => 'fulfilment-enquiry-'.$enquirer,
        'payload' => ['headers' => [0 => ['name' => 'From', 'value' => "Prospect <$enquirer>"], 2 => ['name' => 'Subject', 'value' => 'Warehouse space for 20 pallets']]],
    ]));
    expect($enquiry?->customer_id)->toBeNull()
        ->and($enquiry?->counterpart_address)->toBe($enquirer);

    $enquiry->delete();
    $archived->delete();
    $fulfilmentCustomer->update(['data' => $originalData]);
});

test('UI show fulfilment customer communications tab', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug, 'tab' => 'communications']));
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Org/Fulfilment/FulfilmentCustomer')
        ->has('tabs.navigation.communications')
        ->has('communications.threads'));
});

test('UI show fulfilment customer web users', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.web_users.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/WebUsers')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->etc()
            );
    });
});

test('UI show fulfilment customer web users (tab requests)', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.web_users.index', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        'tab' => 'requests'
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Shop/CRM/WebUsers')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->etc()
            );
    });
});

test('UI show fulfilment customer (agreed prices tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/customers/'.$this->customer->fulfilmentCustomer->slug.'?tab=agreed_prices');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomer')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->etc()
            );
    });
});

test('UI show fulfilment customer (tab balance)', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        'tab' => 'balance'
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/FulfilmentCustomer')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->etc()
            )
            ->has('tabs')
            ->has('balance');
    });
});


test('UI edit fulfilment customer', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 8)
            ->where('formData.blueprint.4.fields.click_and_drop_api_key.value', '')
            ->where('formData.blueprint.4.fields.click_and_drop_api_key.use_generate_password', false)
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.fulfilment-customer.update')
                    ->where('parameters', [$this->customer->fulfilmentCustomer->id])
            )
            ->has('breadcrumbs', 3);
    });
});

test('UI index fulfilment invoices all', function () {
    $fulfilment = $this->shop->fulfilment;
    $response   = get(
        route(
            'grp.org.fulfilments.show.operations.invoices.all.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('data')
            ->has('pageHead')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            );
    });
});

test('UI show invoice (in Operation)', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.operations.invoices.show', [$this->organisation->slug, $this->fulfilment->slug, $this->invoice->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoice')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->invoice->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('order_summary')
            ->has('invoiceExportOptions')
            ->has('tabs');
    });
});

test('UI show fulfilment invoice via org accounting route', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.accounting.invoices.show', [$this->organisation->slug, $this->invoice->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoice')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->invoice->reference)
                    ->etc()
            );
    });
});

test('UI show invoice (in Fulfilment Customer)', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.show', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug, $this->invoice->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoice')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->invoice->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('order_summary')
            ->has('invoiceExportOptions')
            ->has('tabs');
    });
});

test('UI index fulfilment invoices unpaid', function () {
    $fulfilment = $this->shop->fulfilment;
    $response   = get(
        route(
            'grp.org.fulfilments.show.operations.invoices.unpaid_invoices.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('data')
            ->has('pageHead')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            );
    });
});

test('UI index fulfilment invoices paid', function () {
    $fulfilment = $this->shop->fulfilment;
    $response   = get(
        route(
            'grp.org.fulfilments.show.operations.invoices.paid_invoices.index',
            [
                $this->organisation->slug,
                $fulfilment->slug
            ]
        )
    );
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('data')
            ->has('pageHead')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->has('subNavigation')
                    ->etc()
            );
    });
});

test('UI show fulfilment customer space sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.spaces.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Spaces')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer create space', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.spaces.create', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New space')
                    ->etc()
            )
            ->has('formData')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer edit space', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.spaces.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug, $this->space->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Edit space')
                    ->etc()
            )
            ->has('formData')
            ->has('breadcrumbs', 5);
    });
});

test('UI show fulfilment customer space', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.spaces.show', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug, $this->space->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Space')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->space->reference)
                    ->etc()
            )
            ->has('tabs')
            ->has('showcase')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer edit invoice', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug, $this->invoice->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Edit invoice')
                    ->etc()
            )
            ->has('formData')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer refund', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.show.refunds.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->slug,
        $this->invoice->slug,
        $this->refund->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Refund')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->refund->reference)
                    ->etc()
            )
            ->has('tabs')
            ->has('order_summary')
            ->has('box_stats')
            ->has('invoice_refund')
            ->has('breadcrumbs', 5);
        if (!$this->refund->in_process) {
            $page->has('exportPdfRoute');
        } else {
            $page->missing('exportPdfRoute');
        }
    });
});

test('UI show fulfilment customer stored item', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.create', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'New SKO')
                    ->etc()
            )
            ->has('formData')
            ->has('breadcrumbs', 5);
    });
});

test('UI index refund', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.operations.invoices.refunds.index', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Refunds')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Refunds')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 3);
    });
});

test('UI show fulfilment customer pallet sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallets.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletsInCustomer')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer delivery sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallet_deliveries.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDeliveries')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer pallet return sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallet_returns.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturns')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer recurring bills sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.recurring_bills.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/RecurringBills')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data')
            ->has('breadcrumbs', 4);
    });
});

test('UI show fulfilment customer invoice sub navigation', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 4);
        if (!app()->environment('production')) {
            $page->has('tabs');
        } else {
            $page->has('data');
        }
    });
});

test('UI show fulfilment customer invoice sub navigation (tab in process)', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.index', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->slug,
        'tab' => InvoicesInFulfilmentCustomerTabsEnum::IN_PROCESS->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Accounting/Invoices')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->customer->name)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 4);
        if (!app()->environment('production')) {
            $page->has(InvoicesInFulfilmentCustomerTabsEnum::IN_PROCESS->value);
            $page->has('tabs');
        } else {
            $page->has('data');
        }
    });
});

test('UI show standalone invoice fulfilment customer', function () {
    $standaloneInvoice = StoreStandaloneFulfilmentInvoice::make()->action($this->customer->fulfilmentCustomer, []);

    $response = get(route('grp.org.fulfilments.show.crm.customers.show.invoices.in-process.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->slug,
        $standaloneInvoice->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) use ($standaloneInvoice) {
        $page
            ->component('Org/Accounting/InvoiceManual')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $standaloneInvoice->reference)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('tabs')
            ->has('order_summary')
            ->has('exportPdfRoute')
            ->has('box_stats')
            ->has('invoice')
            ->has('breadcrumbs', 4);
    });
});


test('UI show recurring bills in fulfilment customer', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.recurring_bills.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->slug,
        $this->recurringBill->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/RecurringBill')
            ->has('title')
            ->has('navigation')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->recurringBill->slug)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 4);
    });
});

// Pallets

test('UI Index pallets', function () {
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallets.current.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index damaged pallets', function () {
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallets.damaged.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Damaged pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index lost pallets', function () {
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallets.lost.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Lost pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index returned pallets', function () {
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallets.returned.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Returned pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show pallet', function () {
    $response = get(route('grp.org.fulfilments.show.operations.pallets.current.show', [$this->organisation->slug, $this->fulfilment->slug, $this->pallet->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallet')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->pallet->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show pallet in fulfilment customer', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallets.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $this->pallet->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallet')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->pallet->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show pallet (Stored Items Tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/pallets/'.$this->pallet->slug.'?tab=stored_items');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallet')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->pallet->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit pallet', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.operations.pallets.current.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->pallet->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 3)
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.pallet.update')
                    ->where('parameters', [$this->pallet->id])
            )
            ->has('breadcrumbs', 3);
    });
});

test('UI Index damaged pallets in warehouse', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(
        route(
            'grp.org.warehouses.show.inventory.pallets.damaged.index',
            [
                $this->organisation->slug,
                $this->warehouse->slug
            ]
        )
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Damaged pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index returned pallets in warehouse', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.warehouses.show.inventory.pallets.returned.index', [$this->organisation->slug, $this->warehouse->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Returned pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index pallets in warehouse', function () {
    $response = $this->get(route('grp.org.warehouses.show.inventory.pallets.current.index', [$this->organisation->slug, $this->warehouse->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Warehouse/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Pallets in warehouse')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI Index lost pallets in warehouse', function () {
    $response = $this->get(route('grp.org.warehouses.show.inventory.pallets.lost.index', [$this->organisation->slug, $this->warehouse->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Pallets')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Lost pallets')
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('data');
    });
});

// Pallet Delivery

test('UI Index pallet deliveries', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallet-deliveries.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDeliveries')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Fulfilment deliveries')
                    ->has('subNavigation')
                    ->has('actions')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show pallet delivery', function () {
    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit pallet delivery', function () {
    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Edit Pallet Delivery')
                    ->etc()
            )
            ->has('formData');
    });
});

test('UI show pallet delivery (Services Tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/deliveries/'.$this->palletDelivery->slug.'?tab=services');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show pallet delivery (Physical goods Tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/deliveries/'.$this->palletDelivery->slug.'?tab=physical_goods');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});


test('UI show pallet delivery (confirmed)', function () {
    $palletDelivery = $this->palletDelivery;

    StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'type'               => PalletTypeEnum::PALLET,
            'customer_reference' => 'A001BB'
        ]
    );

    $palletDelivery = SubmitAndConfirmPalletDelivery::make()->action($palletDelivery);
    $palletDelivery->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.show', [$this->organisation->slug, $this->fulfilment->slug, $palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('data')
            ->has('tabs');
    });

    return $palletDelivery;
});

test('UI show pallet delivery (received)', function (PalletDelivery $palletDelivery) {
    StoreRental::make()->action(
        $palletDelivery->fulfilment->shop,
        [
            'price'                  => 100,
            'unit'                   => RentalUnitEnum::WEEK->value,
            'code'                   => 'R00002',
            'name'                   => 'Rental Asset B',
            'auto_assign_asset'      => 'Pallet',
            'auto_assign_asset_type' => PalletTypeEnum::PALLET->value
        ]
    );

    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);
    $palletDelivery->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.show', [$this->organisation->slug, $this->fulfilment->slug, $palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('data')
            ->has('tabs');
    });

    return $palletDelivery;
})->depends('UI show pallet delivery (confirmed)');

test('UI show pallet delivery (booking in)', function (PalletDelivery $palletDelivery) {
    $palletDelivery = StartBookingPalletDelivery::make()->action($palletDelivery);
    $palletDelivery->refresh();
    $location = $this->warehouse->locations()->first();

    foreach ($palletDelivery->pallets as $pallet) {
        BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    }

    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.show', [$this->organisation->slug, $this->fulfilment->slug, $palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('data')
            ->has('tabs');
    });

    return $palletDelivery;
})->depends('UI show pallet delivery (received)');

test('UI show pallet delivery (booked in)', function (PalletDelivery $palletDelivery) {
    $palletDelivery = SetPalletDeliveryAsBookedIn::make()->action($palletDelivery);
    $palletDelivery->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-deliveries.show', [$this->organisation->slug, $this->fulfilment->slug, $palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletDelivery')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('data')
            ->has('tabs');
    });

    return $palletDelivery;
})->depends('UI show pallet delivery (booking in)');

// Pallet Return

test('pallet returns list shows the total of each return and sorts by it', function () {
    $this->withoutExceptionHandling();
    $originalTotal = $this->palletReturn->total_amount;
    $this->palletReturn->updateQuietly(['total_amount' => 98765.43]);

    $response = $this->get(route('grp.org.fulfilments.show.operations.pallet-returns.index', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        'returns_sort' => '-total_amount'
    ]));

    $this->palletReturn->updateQuietly(['total_amount' => $originalTotal]);

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->where('returns.data.0.id', $this->palletReturn->id)
            ->where('returns.data.0.total_amount', fn ($total) => (float) $total === 98765.43)
            ->where('returns.data.0.currency_code', $this->palletReturn->currency->code)
            ->where('queryBuilderProps.returns.columns', fn ($columns) => collect($columns)->contains(fn ($column) => $column['key'] === 'total_amount' && $column['type'] === 'currency' && $column['sortable']));
    });
});

test('UI Index pallet returns', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('grp.org.fulfilments.show.operations.pallet-returns.index', [$this->organisation->slug, $this->fulfilment->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturns')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Returns')
                    ->has('subNavigation')
                    ->has('actions')
                    ->etc()
            )
            ->has('data');
    });
});

test('UI show pallet return', function () {
    $response = get(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs')
            ->missing('address_management.addresses.options.countriesAddressData')
            ->missing('box_stats.fulfilment_customer.address.options.countriesAddressData')
            ->missing('box_stats.fulfilment_customer.address.address_customer.options.countriesAddressData');
    });
});

test('UI json countries address data', function () {
    $response = getJson(route('grp.json.countries_address_data'));
    $response->assertStatus(200);

    $country = collect($response->json())->first();
    expect($country)->toHaveKeys(['label', 'code', 'fields']);
});

test('UI json get pallet return whole pallet', function () {
    $this->withoutExceptionHandling();
    $response = getJson(route('grp.json.pallet-return.pallets.index', [
        $this->palletReturn->slug
    ]));
    $response->assertStatus(200)
        ->assertJsonStructure([
            'data',
        ]);
});

test('UI show pallet return (physical goods tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/returns/'.$this->palletReturn->slug.'?tab=physical_goods');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show pallet return (services tab)', function () {
    $response = get('http://app.aiku.test/org/'.$this->organisation->slug.'/fulfilments/'.$this->fulfilment->slug.'/returns/'.$this->palletReturn->slug.'?tab=services');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI show pallet return (confirmed)', function () {
    $palletReturn       = $this->palletReturn;
    $fulfilmentCustomer = $this->customer->fulfilmentCustomer;
    $pallet             = $fulfilmentCustomer->pallets()->where('status', PalletStatusEnum::STORING)->first();
    AttachPalletToReturn::make()->action(
        $palletReturn,
        $pallet,
    );

    $palletReturn = SubmitAndConfirmPalletReturn::make()->action($palletReturn);
    $palletReturn->refresh();
    $response = get(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });

    return $palletReturn;
});

test('UI show pallet return (picking)', function (PalletReturn $palletReturn) {
    $palletReturn = PickingPalletReturn::make()->action($palletReturn);
    $palletReturn->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });

    return $palletReturn;
})->depends('UI show pallet return (confirmed)');

test('UI show pallet return (picked)', function (PalletReturn $palletReturn) {
    $palletReturn = PickedPalletReturn::make()->action($palletReturn);
    $palletReturn->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });

    return $palletReturn;
})->depends('UI show pallet return (picking)');

test('UI show pallet return (dispatched)', function (PalletReturn $palletReturn) {
    $palletReturn = DispatchPalletReturn::make()->action($palletReturn);
    $palletReturn->refresh();

    $response = get(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });

    return $palletReturn;
})->depends('UI show pallet return (picked)');


test('UI show pallet return with stored items', function () {

    $response = get(route('grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.pallet-returns.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->storedItemReturn->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletReturn')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has('interest')
            ->has('updateRoute')
            ->has('deleteServiceRoute')
            ->has('deletePhysicalGoodRoute')
            ->has('routeStorePallet')
            ->has('attachmentRoutes')
            ->has('data')
            ->has('box_stats')
            ->has('notes_data')
            ->has('stored_items_count')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItemReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

// Rental

test('UI show rental', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.rentals.show', [$this->organisation->slug, $this->fulfilment->slug, $this->rental->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Rental')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->rental->code)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit rental', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.rentals.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->rental->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 6)
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.rentals.update')
                    ->where('parameters', [
                        'rental' => $this->rental->id
                    ])
            )
            ->has('breadcrumbs', 4);
    });
});

test('UI create rental', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.catalogue.rentals.create', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 5);
    });
});

// Rental Agreement

test('UI create rental agreement', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.rental-agreement.create', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 4)
            ->where('formData.blueprint', fn ($blueprint) => data_get($blueprint, '0.fields.clauses.currency.code') === $this->fulfilment->shop->currency->code);
    });
});

test('UI edit rental agreement', function () {
    $this->withoutExceptionHandling();
    $fulfilmentCustomer = FulfilmentCustomer::find($this->rentalAgreement->fulfilment_customer_id);
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.rental-agreement.edit', [
        $fulfilmentCustomer->organisation->slug,
        $fulfilmentCustomer->fulfilment->slug,
        $fulfilmentCustomer->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 4)
            ->where('formData.blueprint.0.fields.agreed_prices_published.value', false)
            ->where('formData.blueprint.0.fields.clauses.currency.code', $this->rentalAgreement->fulfilment->shop->currency->code)
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.rental-agreement.update')
                    ->where('parameters', ['rentalAgreement' => $this->rentalAgreement->id])
            )
            ->has('breadcrumbs', 4);
    });
});

test('publishing the prices of a rental agreement changes neither its prices nor its last updated date', function () {
    $clause = $this->rentalAgreement->clauses()->create([
        'group_id'               => $this->rentalAgreement->group_id,
        'organisation_id'        => $this->rentalAgreement->organisation_id,
        'fulfilment_id'          => $this->rentalAgreement->fulfilment_id,
        'fulfilment_customer_id' => $this->rentalAgreement->fulfilment_customer_id,
        'type'                   => \App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementClauseTypeEnum::SERVICE,
        'state'                  => \App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum::ACTIVE,
        'asset_id'               => $this->service->asset_id,
        'percentage_off'         => 10,
    ]);
    $this->rentalAgreement->updateQuietly(['updated_at' => '2026-01-01 10:00:00']);
    $publish = fn (bool $published) => $this->patch(route('grp.models.rental-agreement.publish-prices', $this->rentalAgreement->id), ['agreed_prices_published' => $published])->assertRedirect();

    $publish(true);
    $rentalAgreement = $this->rentalAgreement->fresh();
    expect($rentalAgreement->hasPublishedPrices())->toBeTrue()
        ->and($rentalAgreement->updated_at->toDateString())->toBe('2026-01-01')
        ->and($clause->fresh()->state)->toBe(\App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum::ACTIVE);

    $publish(false);
    expect($this->rentalAgreement->fresh()->hasPublishedPrices())->toBeFalse();
});

test('agreed prices tab shows the price after the discount in the currency of the shop', function () {
    $this->rentalAgreement->clauses()->updateOrCreate(
        ['asset_id' => $this->service->asset_id],
        [
            'group_id'               => $this->rentalAgreement->group_id,
            'organisation_id'        => $this->rentalAgreement->organisation_id,
            'fulfilment_id'          => $this->rentalAgreement->fulfilment_id,
            'fulfilment_customer_id' => $this->rentalAgreement->fulfilment_customer_id,
            'type'                   => \App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementClauseTypeEnum::SERVICE,
            'state'                  => \App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum::ACTIVE,
            'percentage_off'         => 10,
        ]
    );
    $this->service->asset->updateQuietly(['price' => 100]);

    get(route('grp.org.fulfilments.show.crm.customers.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->rentalAgreement->fulfilmentCustomer->slug,
        'tab' => 'agreed_prices',
    ]))->assertInertia(function (AssertableInertia $page) {
        $row = collect($page->toArray()['props']['agreed_prices']['data'])->firstWhere('asset_code', $this->service->asset->code);

        expect((float) $row['agreed_price'])->toBe(90.0)
            ->and($row['currency_code'])->toBe($this->fulfilment->shop->currency->code);
    });
});

// Service

test('UI show service', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.services.show', [$this->organisation->slug, $this->fulfilment->slug, $this->service->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/Service')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->service->code)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit service', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.services.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->service->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('formData.blueprint.0.fields', 10)
            ->where('formData.blueprint.0.fields.auto_assign.value', 'none')
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.fulfilment.services.update')
                    ->where('parameters', [
                        'service' => $this->service->id
                    ])
            )
            ->has('breadcrumbs', 4);
    });
});

test('UI fulfilment charges tab splits invoice lines into charge groups', function () {
    $invoice    = $this->invoice;
    $shop       = $invoice->shop;
    $fulfilment = $shop->fulfilment;
    $suffix     = strtoupper(Str::random(6));

    $recharge = StoreService::make()->action($shop, [
        'code'         => 'RCH-'.$suffix,
        'name'         => 'Delivery recharge',
        'price'        => 10,
        'unit'         => 'job',
        'charge_group' => ServiceChargeGroupEnum::RECHARGE->value,
    ]);
    $ungrouped = StoreService::make()->action($shop, [
        'code'  => 'UNG-'.$suffix,
        'name'  => 'Service with no group',
        'price' => 10,
        'unit'  => 'job',
    ]);

    $before = GetFulfilmentCharges::run($fulfilment)['months'][0]['amounts'];
    StoreInvoiceTransaction::make()->action($invoice, HistoricAsset::find($recharge->current_historic_asset_id), [
        'date'            => now($shop->timezoneName())->startOfMonth()->subDays(3),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 42.5,
        'net_amount'      => 42.5,
    ]);
    $after = GetFulfilmentCharges::run($fulfilment)['months'][0]['amounts'];

    expect(round($after['recharge'] - $before['recharge'], 2))->toBe(42.5)
        ->and(round($after['total'] - $before['total'], 2))->toBe(42.5)
        ->and($after['fulfilment'])->toEqual($before['fulfilment']);

    $lastMonth             = GetFulfilmentCharges::run($fulfilment)['months'][0]['month'];
    $customerRow           = fn () => collect(GetFulfilmentCharges::run($fulfilment, $lastMonth)['customers'])->firstWhere('id', $invoice->customer_id);
    $customerLastYearBefore = $customerRow()['last_year']['recharge'] ?? 0;
    $yearRow                = fn () => collect(GetFulfilmentCharges::run($fulfilment)['customers'])->firstWhere('id', $invoice->customer_id);
    $yearLastYearBefore     = $yearRow()['last_year']['recharge'] ?? 0;
    StoreInvoiceTransaction::make()->action($invoice, HistoricAsset::find($recharge->current_historic_asset_id), [
        'date'            => now($shop->timezoneName())->startOfMonth()->subDays(3)->subYear(),
        'tax_category_id' => $invoice->tax_category_id,
        'quantity'        => 1,
        'gross_amount'    => 17.25,
        'net_amount'      => 17.25,
    ]);
    expect(round($customerRow()['last_year']['recharge'] - $customerLastYearBefore, 2))->toBe(17.25)
        ->and(round($yearRow()['last_year']['recharge'] - $yearLastYearBefore, 2))->toBe(17.25)
        ->and($customerRow()['amounts']['recharge'])->toBeGreaterThanOrEqual(42.5);

    get(route('grp.org.fulfilments.show.operations.dashboard', [$fulfilment->organisation->slug, $fulfilment->slug, 'tab' => 'charges']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Fulfilment/Fulfilment')
            ->has('charges.groups', 6)
            ->has('charges.months', 12)
            ->where('charges.ungrouped_services', fn ($services) => collect($services)->contains('code', 'UNG-'.$suffix)));

    patch(route('grp.models.fulfilment.services.update', $ungrouped->id), ['charge_group' => 'not_a_group'])
        ->assertSessionHasErrors('charge_group');

    patch(route('grp.models.fulfilment.services.update', $ungrouped->id), ['charge_group' => ServiceChargeGroupEnum::MATERIALS->value])
        ->assertSessionHasNoErrors();

    expect($ungrouped->refresh()->charge_group)->toBe(ServiceChargeGroupEnum::MATERIALS)
        ->and(collect(GetFulfilmentCharges::run($fulfilment)['ungrouped_services'])->contains('code', 'UNG-'.$suffix))->toBeFalse();
});

test('UI create service', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.services.create', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 5);
    });
});

// Physical Goods

test('UI show physical goods', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.physical_goods.show', [$this->organisation->slug, $this->fulfilment->slug, $this->product->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PhysicalGood')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->product->code)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit physical goods', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.catalogue.physical_goods.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->product->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('pageHead')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.product.update')
                    ->where('parameters', $this->product->id) //wrong route
            )
            ->has('breadcrumbs', 4);
    });
});

test('UI create physical goods', function () {
    $response = get(route('grp.org.fulfilments.show.catalogue.physical_goods.create', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')->has('formData')->has('pageHead')->has('breadcrumbs', 5);
    });
});


test('UI Index stored items', function () {
    $response = $this->get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.index', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/StoredItems')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->has('subNavigation')
                    ->etc()
            );
    });
});

test('UI Index stored items hides discontinued by default', function () {
    $this->storedItem->update(['state' => StoredItemStateEnum::DISCONTINUED]);
    $routeParameters = [$this->organisation->slug, $this->fulfilment->slug, $this->storedItem->fulfilmentCustomer->slug];

    $this->get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.index', $routeParameters))
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('queryBuilderProps.stored_items.elementGroups.state.elements.discontinued.1', fn ($count) => $count >= 1)
                ->where('stored_items.data', fn ($storedItems) => collect($storedItems)->doesntContain('id', $this->storedItem->id))
        );

    $this->get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.index', [...$routeParameters, 'stored_items_elements' => ['state' => 'discontinued']]))
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('stored_items.data', fn ($storedItems) => collect($storedItems)->contains('id', $this->storedItem->id))
        );

    $this->storedItem->update(['state' => StoredItemStateEnum::ACTIVE]);
});

test('UI Index stored items filters by stock', function () {
    $originalQuantity = $this->storedItem->total_quantity;
    $this->storedItem->update(['total_quantity' => 0]);
    $routeParameters = [$this->organisation->slug, $this->fulfilment->slug, $this->storedItem->fulfilmentCustomer->slug];

    $this->get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.index', [...$routeParameters, 'stored_items_elements' => ['stock' => 'with_stock']]))
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('queryBuilderProps.stored_items.elementGroups.stock.elements.no_stock.1', fn ($count) => $count >= 1)
                ->where('stored_items.data', fn ($storedItems) => collect($storedItems)->doesntContain('id', $this->storedItem->id))
        );

    $this->get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.index', [...$routeParameters, 'stored_items_elements' => ['stock' => 'no_stock']]))
        ->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('stored_items.data', fn ($storedItems) => collect($storedItems)->contains('id', $this->storedItem->id))
        );

    $this->storedItem->update(['total_quantity' => $originalQuantity]);
});

test('UI show stored item', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.show', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug, $this->storedItem->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/StoredItem')
            ->has('title')
            ->has('breadcrumbs', 4)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('UI edit stored item', function () {
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.stored-items.edit', [$this->organisation->slug, $this->fulfilment->slug, $this->customer->fulfilmentCustomer->slug, $this->storedItem->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has('pageHead')
            ->has('formData.blueprint.0.fields.units_per_carton')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'grp.models.stored-items.update')
                    ->where('parameters', $this->storedItem->id) //wrong route
            )
            ->has('breadcrumbs', 4);
    });
});

test('UI Index Recurring Bills', function () {
    $response = get(route('grp.org.fulfilments.show.operations.recurring_bills.index', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/RecurringBills')
            ->has('title')
            ->has('pageHead')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Recurring bills')
                    ->has('subNavigation')
                    ->etc()
            );
    });
});

test('UI recurring bills month-end check counts the dispatched orders on each next bill', function () {
    $bill = RecurringBill::where('fulfilment_id', $this->fulfilment->id)->where('status', RecurringBillStatusEnum::CURRENT)->firstOrFail();

    $dispatched = PalletReturn::where('recurring_bill_id', $bill->id)->where('state', PalletReturnStateEnum::DISPATCHED)->pluck('id');
    $notCharged = $dispatched->reject(
        fn ($id) => FulfilmentTransaction::where('parent_type', 'PalletReturn')->where('parent_id', $id)->where('net_amount', '>', 0)->exists()
    )->count();

    $response = get(route('grp.org.fulfilments.show.operations.recurring_bills.month_end_check.index', [$this->organisation->slug, $this->fulfilment->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($bill, $dispatched, $notCharged) {
        $page
            ->component('Org/Fulfilment/RecurringBills')
            ->where('pageHead.title', 'Month-end check')
            ->has('breadcrumbs', 3)
            ->where('data.data', function ($rows) use ($bill, $dispatched, $notCharged) {
                $row = collect($rows)->firstWhere('id', $bill->id);

                return $row
                    && $row['orders_dispatched'] === $dispatched->count()
                    && $row['orders_not_charged'] === $notCharged
                    && round((float) $row['storage_amount'] + (float) $row['services_amount'], 2) === round((float) $bill->transactions()->sum('net_amount'), 2);
            });
    });
});

test('UI show Recurring Bill', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.operations.recurring_bills.show', [$this->organisation->slug, $this->fulfilment->slug, $this->recurringBill->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/RecurringBill')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->recurringBill->slug)
                    ->etc()
            )
            ->has('timeline_rb')
            ->has('consolidateRoute')
            ->has('status_rb')
            ->has('box_stats')
            ->has('tabs');
    });
});

test('UI show Recurring Bill in operation (current)', function () {
    $this->withoutExceptionHandling();
    $recurringBill = RecurringBill::where("status", RecurringBillStatusEnum::CURRENT)->first();
    $response      = get(route('grp.org.fulfilments.show.operations.recurring_bills.current.show', [$this->organisation->slug, $this->fulfilment->slug, $recurringBill->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($recurringBill) {
        $page
            ->component('Org/Fulfilment/RecurringBill')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $recurringBill->slug)
                    ->etc()
            )
            ->has('timeline_rb')
            ->has('consolidateRoute')
            ->has('status_rb')
            ->has('box_stats')
            ->has('tabs');
    });
});

test('UI show Recurring Bill navigation stays inside its status bucket', function () {
    $this->withoutExceptionHandling();

    $current = RecurringBill::where('fulfilment_id', $this->fulfilment->id)
        ->where('status', RecurringBillStatusEnum::CURRENT)
        ->orderBy('reference')
        ->get();

    $former = RecurringBill::where('fulfilment_id', $this->fulfilment->id)
        ->where('status', RecurringBillStatusEnum::FORMER)
        ->get();

    expect($current)->not->toBeEmpty();

    $currentReferences = $current->pluck('reference')->all();
    $formerReferences  = $former->pluck('reference')->all();

    foreach ($current as $recurringBill) {
        $response = get(route('grp.org.fulfilments.show.operations.recurring_bills.current.show', [
            $this->organisation->slug,
            $this->fulfilment->slug,
            $recurringBill->slug
        ]));

        $response->assertInertia(function (AssertableInertia $page) use ($currentReferences, $formerReferences) {
            $navigation = $page->toArray()['props']['navigation'];

            foreach (['previous', 'next'] as $direction) {
                if ($navigation[$direction]) {
                    expect($navigation[$direction]['label'])
                        ->toBeIn($currentReferences)
                        ->not->toBeIn($formerReferences);
                }
            }
        });
    }
});

test('UI show Recurring Bill in operation (former)', function () {
    $this->withoutExceptionHandling();
    $recurringBill = RecurringBill::where("status", RecurringBillStatusEnum::FORMER)->first();
    $response      = get(route('grp.org.fulfilments.show.operations.recurring_bills.former.show', [$this->organisation->slug, $this->fulfilment->slug, $recurringBill->slug]));
    $response->assertInertia(function (AssertableInertia $page) use ($recurringBill) {
        $page
            ->component('Org/Fulfilment/RecurringBill')
            ->has('title')
            ->has('breadcrumbs', 3)
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $recurringBill->slug)
                    ->etc()
            )
            ->has('timeline_rb')
            ->has('consolidateRoute')
            ->has('status_rb')
            ->has('box_stats')
            ->has('tabs');
    });
});


test('UI get section route fulfilment catalogue index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.show.catalogue.index', [
        'organisation' => $this->organisation->slug,
        'fulfilment'   => $this->fulfilment->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::FULFILMENT_CATALOGUE->value)
        ->and($sectionScope->model_slug)->toBe($this->fulfilment->slug);
});

test('UI get section route fulfilment operations dashboard', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.show.operations.dashboard', [
        'organisation' => $this->organisation->slug,
        'fulfilment'   => $this->fulfilment->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::FULFILMENT_OPERATION->value)
        ->and($sectionScope->model_slug)->toBe($this->fulfilment->slug);
});

test('UI get section route fulfilment web index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.show.web.websites.index', [
        'organisation' => $this->organisation->slug,
        'fulfilment'   => $this->fulfilment->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::FULFILMENT_WEBSITE->value)
        ->and($sectionScope->model_slug)->toBe($this->fulfilment->slug);
});

test('UI get section route fulfilment crm index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.show.crm.customers.index', [
        'organisation' => $this->organisation->slug,
        'fulfilment'   => $this->fulfilment->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::FULFILMENT_CRM->value)
        ->and($sectionScope->model_slug)->toBe($this->fulfilment->slug);
});

test('UI get section route fulfilment settings edit', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.show.settings.edit', [
        'organisation' => $this->organisation->slug,
        'fulfilment'   => $this->fulfilment->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::FULFILMENT_SETTINGS->value)
        ->and($sectionScope->model_slug)->toBe($this->fulfilment->slug);
});

test('UI get section route org fulfilments index', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.fulfilments.index', [
        'organisation' => $this->organisation->slug,
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::ORG_FULFILMENT->value)
        ->and($sectionScope->model_slug)->toBe($this->organisation->slug);
});


// ui stored item audit
test('UI show stored item audit', function () {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.stored-item-audits.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $this->storedItemAudit->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/StoredItemAudit')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', "Customer's SKOs audit")
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 4);
    });
});

test('UI create stored item audit for pallet (first time)', function () {
    $rental = Rental::where('auto_assign_asset', 'Pallet')->first();
    $pallet = StorePallet::make()->action($this->customer->fulfilmentCustomer, [
        'customer_reference' => 'audit-pallet',
        'state'              => PalletStateEnum::STORING,
        'status'             => PalletStatusEnum::STORING,
        'type'               => PalletTypeEnum::PALLET,
        'warehouse_id'       => $this->warehouse->id,
        'location_id'        => $this->warehouse->locations()->first()->id,
        'rental_id'          => $rental->id
    ]);

    $this->withoutExceptionHandling();

    $storedItemAudit = StoredItemAudit::where('scope_id', $pallet->id)
        ->where('scope_type', 'Pallet')
        ->where('state', StoredItemAuditStateEnum::IN_PROCESS)
        ->first();

    expect($storedItemAudit)->toBeNull();

    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item-audits.create', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $pallet->slug,
    ]), []);

    $storedItemAudit = StoredItemAudit::where('scope_id', $pallet->id)
        ->where('scope_type', 'Pallet')
        ->where('state', StoredItemAuditStateEnum::IN_PROCESS)
        ->first();

    expect($storedItemAudit)->not()->toBeNull();

    $response->assertRedirect(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item-audits.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $pallet->slug,
        $storedItemAudit->slug,
    ]));

    return $storedItemAudit;
});

test('UI create stored item audit for pallet (already created)', function (StoredItemAudit $storedItemAudit) {
    /** @var Pallet $pallet */
    $pallet = $storedItemAudit->scope;

    $this->withoutExceptionHandling();

    $storedItemAudit = StoredItemAudit::where('scope_id', $pallet->id)
        ->where('scope_type', 'Pallet')
        ->where('state', StoredItemAuditStateEnum::IN_PROCESS)
        ->first();

    expect($storedItemAudit)->not->toBeNull();

    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item-audits.create', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $pallet->slug,
    ]), []);

    $response->assertRedirect(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item-audits.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $pallet->slug,
        $storedItemAudit->slug,
    ]));

    return $storedItemAudit;
})->depends('UI create stored item audit for pallet (first time)');

// ui stored item audit
test('UI show stored item audit for pallet', function () {
    $pallet      = Pallet::where('state', PalletStateEnum::STORING)->where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->first();
    $palletAudit = StoreStoredItemAuditFromPallet::make()->action($pallet, []);

    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item-audits.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $pallet->slug,
        $palletAudit->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Fulfilment/PalletAudit')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', "Audit")
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('breadcrumbs', 5);
    });
});


test('UI json index pallets in stored item', function () {
    $this->withoutExceptionHandling();
    $response = getJson(route('grp.org.fulfilments.show.crm.customers.show.pallets.stored-item.index', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->customer->fulfilmentCustomer->slug,
        $this->storedItem->slug
    ]));
    $response->assertStatus(200)
        ->assertJsonStructure([
            'data',
        ]);
});

// Refund
test('UI create refund', function () {
    $this->withoutExceptionHandling();
    $response = $this->post(route('grp.models.refund.create', [$this->invoice->id]), [
        'referral_route' => [
            'name'       => 'grp.org.fulfilments.show.operations.invoices.show',
            'parameters' => [
                'organisation' => $this->organisation->slug,
                'fulfilment'   => $this->fulfilment->slug,
                'invoice'      => $this->invoice->slug
            ]
        ]
    ]);

    /** @var Invoice $invoice */
    $invoice = $this->invoice;
    $invoice->refresh();

    $refund = $invoice->refunds->last();
    $response->assertRedirect(route('grp.org.fulfilments.show.operations.invoices.show.refunds.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->invoice->slug,
        $refund->slug
    ]));


    return $refund;
});


test('UI show refund', function (Invoice $refund) {
    $this->withoutExceptionHandling();
    $response = get(route('grp.org.fulfilments.show.operations.invoices.show.refunds.show', [
        $this->organisation->slug,
        $this->fulfilment->slug,
        $this->invoice->slug,
        $refund->slug
    ]));


    $response->assertInertia(function (AssertableInertia $page) use ($refund) {
        $page
            ->component('Org/Accounting/Refund')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $refund->reference)
                    ->has('subNavigation')
                    ->etc()
            )
            ->has('order_summary')
            ->has('box_stats')
            ->has('breadcrumbs', 4);
    });
})->depends('UI create refund');

test('a pallet only offers Move to people who can edit its warehouse locations or fulfilment, and the move is refused for others', function () {
    $pallet = $this->pallet->fresh();
    expect($pallet->warehouse_id)->not->toBeNull();

    $admin   = $this->adminGuest->getUser();
    $viewer  = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->organisation->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []])->getUser();
    $canMove = function (?\App\Models\SysAdmin\User $user) use ($pallet) {
        $request = \Illuminate\Http\Request::create('/');
        $request->setUserResolver(fn () => $user);

        return \App\Http\Resources\Fulfilment\PalletsResource::canMoveIn($request, $pallet->warehouse_id);
    };

    expect($canMove($admin))->toBeTrue()
        ->and($canMove($viewer))->toBeFalse()
        ->and($canMove(null))->toBeFalse();

    $locationBefore = $pallet->location_id;
    $statusBefore   = $pallet->status;
    $pallet->updateQuietly(['status' => PalletStatusEnum::STORING]);
    $target = $this->warehouse->locations()->when($locationBefore, fn ($query) => $query->where('id', '!=', $locationBefore))->first();
    $targetBefore = $target->only(['status', 'allow_fulfilment']);
    $target->updateQuietly(['status' => \App\Enums\Inventory\Location\LocationStatusEnum::OPERATIONAL, 'allow_fulfilment' => true]);
    actingAs($viewer);
    patch(route('grp.models.warehouse.pallets.location.update', [$pallet->warehouse_id, $pallet->id]), ['location_id' => $target->id])->assertForbidden();
    expect($pallet->fresh()->location_id)->toBe($locationBefore);

    setPermissionsTeamId($viewer->group_id);
    $viewer->syncRoles([\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName('fulfilment-warehouse-worker', $this->warehouse)]);
    \Illuminate\Support\Facades\Cache::tags('auth-user:'.$viewer->id)->flush();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $viewer->refresh();

    expect($viewer->authTo("locations.$pallet->warehouse_id.edit"))->toBeFalse()
        ->and($canMove($viewer))->toBeTrue();

    actingAs($viewer);
    patch(route('grp.models.warehouse.pallets.location.update', [$pallet->warehouse_id, $pallet->id]), ['location_id' => $target->id])->assertRedirect()->assertSessionHasNoErrors();
    expect($pallet->fresh()->location_id)->toBe($target->id);

    $pallet->updateQuietly(['location_id' => $locationBefore, 'status' => $statusBefore]);
    $target->updateQuietly($targetBefore);
});

test('a stored item shows where a pallet without a location was last picked from, linking to its movements', function () {
    $pallet        = $this->pallet->fresh();
    $storedItem    = $this->storedItem->fresh();
    $location      = $this->warehouse->locations()->first();
    $savedLocation = $pallet->location_id;
    expect($location)->not->toBeNull();

    $pallet->storedItems()->syncWithoutDetaching([$storedItem->id => ['quantity' => 5]]);
    $pallet->updateQuietly(['location_id' => null]);
    $movement = \App\Models\Fulfilment\StoredItemMovement::create([
        'stored_item_id' => $storedItem->id,
        'pallet_id'      => $pallet->id,
        'location_id'    => $location->id,
        'type'           => \App\Enums\Fulfilment\StoredItemMovement\StoredItemMovementTypeEnum::PICKED->value,
        'quantity'       => -5,
        'moved_at'       => now(),
    ]);

    try {
        $row = collect(\App\Actions\Fulfilment\StoredItem\UI\GetStoredItemShowcase::run($storedItem->fresh())['pallets'])->firstWhere('id', $pallet->id);
        expect($row['last_picked_from']['code'])->toBe($location->code);

        $pallet->updateQuietly(['location_id' => $location->id]);
        $row = collect(\App\Actions\Fulfilment\StoredItem\UI\GetStoredItemShowcase::run($storedItem->fresh())['pallets'])->firstWhere('id', $pallet->id);
        expect($row['last_picked_from'])->toBeNull();
    } finally {
        $movement->delete();
        $pallet->updateQuietly(['location_id' => $savedLocation]);
    }
});

test('a whole pallet return opened on a stored item return page goes to its whole pallet page', function () {
    $wholePalletReturn = StorePalletReturn::make()->action(
        $this->customer->fulfilmentCustomer,
        ['warehouse_id' => $this->warehouse->id]
    );

    expect($wholePalletReturn->type)->toBe(PalletReturnTypeEnum::PALLET);

    get(route('grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $wholePalletReturn->slug]))
        ->assertRedirect(route('grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $wholePalletReturn->slug]));

    get(route('grp.org.fulfilments.show.operations.pallet-return-with-stored-items.show', [$this->organisation->slug, $this->fulfilment->slug, $wholePalletReturn->slug]))
        ->assertRedirect(route('grp.org.fulfilments.show.operations.pallet-returns.show', [$this->organisation->slug, $this->fulfilment->slug, $wholePalletReturn->slug]));
});

test('the email Aura made a return from shows on its page for customer service, not for the warehouse', function () {
    $palletReturn = $this->storedItemReturn->fresh();
    $palletReturn->data = array_merge($palletReturn->data ?? [], ['ai_order_email' => [
        'kind'    => 'consumer_order',
        'email'   => ['from' => 'Shop <orders@shop.test>', 'received_at' => now()->toIso8601String(), 'subject' => '2 x Batana orders Ship', 'text' => 'Please ship 1x Batana to all these 2 customers.'],
        'changes' => [],
    ]]);

    $userWith = function (string $role, $scope) {
        $user = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action($this->organisation->group, [...\App\Models\SysAdmin\Guest::factory()->definition(), 'positions' => []])->getUser();
        setPermissionsTeamId($user->group_id);
        $user->syncRoles([\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName($role, $scope)]);
        \Illuminate\Support\Facades\Cache::tags('auth-user:'.$user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->refresh();
    };

    expect(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, $userWith('fulfilment-shop-clerk', $this->fulfilment))['email']['subject'])->toBe('2 x Batana orders Ship')
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, $userWith('fulfilment-warehouse-worker', $this->warehouse)))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, null))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($this->storedItemReturn->fresh(), $userWith('fulfilment-shop-clerk', $this->fulfilment)))->toBeNull();
});

test('the inventory dashboard counts fulfilment picking locations where an item ran out while other locations still hold it', function () {
    actingAs($this->adminGuest->getUser());
    $flaggedBefore = $this->warehouse->locations()->where('is_fulfilment_picking', true)->pluck('id');
    Location::whereIn('id', $flaggedBefore)->update(['is_fulfilment_picking' => false]);

    $dashboardRoute = route('grp.org.warehouses.show.inventory.dashboard', [$this->organisation->slug, $this->warehouse->slug]);
    $gauge          = fn () => collect(get($dashboardRoute)->assertOk()->viewData('page')['props']['actionGauges'])->firstWhere('key', 'fulfilment_to_replenish');

    $pickingLocation = StoreLocation::run($this->warehouse, Location::factory()->definition());
    $bulkLocation    = StoreLocation::run($this->warehouse, Location::factory()->definition());
    $storedItem      = $this->storedItem->fresh();
    $newPallet       = function (Location $location, int $quantity) use ($storedItem): Pallet {
        $pallet = StorePallet::make()->action($this->customer->fulfilmentCustomer, array_merge(Pallet::factory()->definition(), ['warehouse_id' => $this->warehouse->id]));
        $pallet->updateQuietly(['state' => PalletStateEnum::STORING, 'location_id' => $location->id]);
        $pallet->storedItems()->syncWithoutDetaching([$storedItem->id => ['quantity' => $quantity]]);

        return $pallet;
    };

    try {
        expect($gauge())->toBeNull();

        $pickingLocation->update(['is_fulfilment_picking' => true]);
        expect($gauge())->toMatchArray(['value' => 0, 'total' => 0]);

        $pickingPallet = $newPallet($pickingLocation, 0);
        $bulkPallet    = $newPallet($bulkLocation, 7);
        expect($gauge())->toMatchArray(['value' => 1, 'total' => 1, 'percentage' => 100.0]);

        get(route('grp.org.warehouses.show.infrastructure.locations.fulfilment_to_replenish', [$this->organisation->slug, $this->warehouse->slug]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$pickingLocation->id]));

        $bulkLocation->update(['is_fulfilment_picking' => true]);
        expect($gauge())->toMatchArray(['value' => 0, 'total' => 2]);
        $bulkLocation->update(['is_fulfilment_picking' => false]);

        $bulkPallet->storedItems()->updateExistingPivot($storedItem->id, ['quantity' => 0]);
        expect($gauge())->toMatchArray(['value' => 0, 'total' => 1]);

        $bulkPallet->storedItems()->updateExistingPivot($storedItem->id, ['quantity' => 7]);
        $pickingPallet->storedItems()->updateExistingPivot($storedItem->id, ['quantity' => 3]);
        expect($gauge())->toMatchArray(['value' => 0, 'total' => 1]);
    } finally {
        $pickingLocation->update(['is_fulfilment_picking' => false]);
        Location::whereIn('id', $flaggedBefore)->update(['is_fulfilment_picking' => true]);
    }
});

test('fulfilment staff see and edit the clients of their own customers and of nobody else', function () {
    rollBackDatabaseAfter($this);

    $fulfilmentCustomer = $this->customer->fulfilmentCustomer;
    $fulfilment         = $fulfilmentCustomer->fulfilment;
    $manualPlatform     = \App\Models\Dropshipping\Platform::where('type', \App\Enums\Ordering\Platform\PlatformTypeEnum::MANUAL)->firstOrFail();
    $otherCustomer      = \App\Actions\CRM\Customer\StoreCustomer::make()->action($fulfilment->shop, \App\Models\CRM\Customer::factory()->definition());

    $storeChannelWithClients = function (\App\Models\CRM\Customer $customer, int $numberClients) use ($manualPlatform) {
        $channel = \App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel::make()->action($customer, $manualPlatform, []);

        return [
            $channel,
            collect(range(1, $numberClients))->map(fn () => \App\Actions\Dropshipping\CustomerClient\StoreCustomerClient::make()->action(
                $channel,
                \App\Models\Dropshipping\CustomerClient::factory()->definition()
            ))->sortBy('ulid')->values()
        ];
    };

    [$customerSalesChannel, [$customerClient, $nextClient]] = $storeChannelWithClients($this->customer, 2);
    [$otherChannel, [$otherClient]]                         = $storeChannelWithClients($otherCustomer, 1);

    $customerRoute = 'grp.org.fulfilments.show.crm.customers.show';
    $routeName     = "$customerRoute.customer_sales_channels.show.customer_clients";
    $parameters    = [
        'organisation'         => $fulfilment->organisation->slug,
        'fulfilment'           => $fulfilment->slug,
        'fulfilmentCustomer'   => $fulfilmentCustomer->slug,
        'customerSalesChannel' => $customerSalesChannel->slug,
    ];
    $clientUrl = fn (string $page, \App\Models\Dropshipping\CustomerClient $client) => route("$routeName.$page", [...$parameters, 'customerClient' => $client->ulid]);
    $updateUrl = route('grp.models.customer_client.update', $customerClient->id);

    $actingAsStaffWithRole = function (\App\Enums\SysAdmin\Authorisation\RolesEnum $role) use ($fulfilment): void {
        $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $fulfilment->group_id, 'status' => true]);
        setPermissionsTeamId($fulfilment->group_id);
        $user->assignRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName($role->value, $fulfilment));
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user->refresh());
        actingAs($user->refresh());
    };
    $actionRoutes = fn ($actions) => collect($actions)->filter()->pluck('route.name')->all();

    $actingAsStaffWithRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::FULFILMENT_SHOP_VIEWER);
    $this->get(route("$routeName.index", $parameters))->assertOk();
    $this->get(route("$customerRoute.customer_clients.index", \Illuminate\Support\Arr::except($parameters, 'customerSalesChannel')))->assertOk();
    $this->get($clientUrl('show', $customerClient))->assertInertia(
        fn (AssertableInertia $page) => $page->where('pageHead.actions', fn ($actions) => $actionRoutes($actions) === [])->etc()
    );
    $this->get($clientUrl('edit', $customerClient))->assertForbidden();
    $this->patch($updateUrl, ['contact_name' => 'Refused'])->assertForbidden();

    $actingAsStaffWithRole(\App\Enums\SysAdmin\Authorisation\RolesEnum::FULFILMENT_SHOP_CLERK);
    $this->get(route("$routeName.index", $parameters))->assertInertia(
        fn (AssertableInertia $page) => $page->where('pageHead.actions', [])->has('data.data', 2)->etc()
    );
    $this->get($clientUrl('show', $customerClient))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('pageHead.actions', fn ($actions) => $actionRoutes($actions) === ["$routeName.edit"])
            ->where('navigation.previous', null)
            ->where('navigation.next.route.parameters.customerClient', (string) $nextClient->ulid)
            ->etc()
    );
    $this->get($clientUrl('show', $nextClient))->assertInertia(fn (AssertableInertia $page) => $page->where('navigation.next', null)->etc());
    $this->get($clientUrl('edit', $customerClient))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('EditModel')
            ->where('formData.args.updateRoute.name', 'grp.models.customer_client.update')
            ->where('formData.args.updateRoute.parameters.customerClient', $customerClient->id)
            ->where('pageHead.actions.0.route.name', "$routeName.show")
            ->where('breadcrumbs', fn ($breadcrumbs) => count($breadcrumbs) > 1)
            ->etc()
    );
    $this->patch($updateUrl, ['contact_name' => 'New contact'])->assertSessionHasNoErrors();
    expect($customerClient->refresh()->contact_name)->toBe('New contact');

    $this->get($clientUrl('show', $otherClient))->assertNotFound();
    $this->get($clientUrl('edit', $otherClient))->assertNotFound();
    $this->get(route("$routeName.index", [...$parameters, 'customerSalesChannel' => $otherChannel->slug]))->assertNotFound();
    $this->get(route("$customerRoute.customer_clients.show", [...\Illuminate\Support\Arr::except($parameters, 'customerSalesChannel'), 'customerClient' => $otherClient->ulid]))->assertNotFound();
});
