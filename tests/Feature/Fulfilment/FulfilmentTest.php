<?php

/*
 * Author: Raul Perusquia
 * Created: Tue, 26 Nov 2024 20:48:28 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Models\Helpers\Media;
use Illuminate\Support\Facades\Process;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Smalot\PdfParser\Parser;
use App\Actions\Accounting\Invoice\PayInvoice;
use App\Actions\Accounting\Invoice\RefundClaimToBalance;
use App\Actions\Accounting\Invoice\StoreRefund;
use App\Actions\Accounting\Invoice\UI\FinaliseRefund;
use App\Actions\Accounting\InvoiceTransaction\StoreRefundInvoiceTransaction;
use App\Actions\Accounting\Payment\RefundPaymentByApi;
use App\Actions\Accounting\Payment\RefundPaymentManual;
use App\Actions\Accounting\Payment\RefundPaymentToBalance;
use App\Actions\Accounting\StandaloneFulfilmentInvoice\CompleteStandaloneFulfilmentInvoice;
use App\Actions\Accounting\StandaloneFulfilmentInvoice\StoreStandaloneFulfilmentInvoice;
use App\Actions\Accounting\StandaloneFulfilmentInvoiceTransaction\DeleteStandaloneFulfilmentInvoiceTransaction;
use App\Actions\Accounting\StandaloneFulfilmentInvoiceTransaction\StoreStandaloneFulfilmentInvoiceTransaction;
use App\Actions\Accounting\StandaloneFulfilmentInvoiceTransaction\UpdateStandaloneFulfilmentInvoiceTransaction;
use App\Actions\Billables\Rental\StoreRental;
use App\Actions\Billables\Rental\UpdateRental;
use App\Actions\Billables\Service\StoreService;
use App\Actions\Fulfilment\PalletReturn\SetPalletReturnAutoServices;
use App\Actions\Fulfilment\PalletReturn\SetStoredItemReturnAutoServices;
use App\Actions\Billables\Service\UpdateService;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Comms\OrgPostRoom\StoreOrgPostRoom;
use App\Actions\Comms\Outbox\StoreOutbox;
use App\Actions\CRM\Customer\ApproveCustomer;
use App\Actions\CRM\Customer\RejectCustomer;
use App\Actions\CRM\Customer\DeleteCustomer;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Fulfilment\Fulfilment\UpdateFulfilment;
use App\Actions\Fulfilment\FulfilmentCustomer\FetchNewWebhookFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\Hydrators\FulfilmentCustomerHydrateStatus;
use App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentCustomer\UpdateFulfilmentCustomer;
use App\Actions\Fulfilment\FulfilmentTransaction\DeleteFulfilmentTransaction;
use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Actions\Fulfilment\Pallet\AttachPalletToReturn;
use App\Actions\Fulfilment\Pallet\AttachPalletsToReturn;
use App\Actions\Fulfilment\Pallet\BookInPallet;
use App\Actions\Fulfilment\Pallet\DeletePallet;
use App\Actions\Fulfilment\Pallet\DeletePalletInDelivery;
use App\Actions\Fulfilment\Pallet\ImportPalletReturnItem;
use App\Actions\Fulfilment\Pallet\ReturnPalletToCustomer;
use App\Actions\Fulfilment\Pallet\SetPalletAsDamaged;
use App\Actions\Fulfilment\Pallet\SetPalletAsLost;
use App\Actions\Fulfilment\Pallet\SetPalletAsNotReceived;
use App\Actions\Fulfilment\Pallet\SetPalletRental;
use App\Actions\Fulfilment\Pallet\StoreMultiplePalletsFromDelivery;
use App\Actions\Fulfilment\Pallet\StorePallet;
use App\Actions\Fulfilment\Pallet\StorePalletCreatedInPalletDelivery;
use App\Actions\Fulfilment\Pallet\UndoBookedInPallet;
use App\Actions\Fulfilment\Pallet\UndoNotReceivedPallet;
use App\Actions\Fulfilment\PalletDelivery\UI\IndexServiceInPalletDelivery;
use App\Http\Resources\Dispatching\ShippingPalletReturnResource;
use App\Http\Resources\Fulfilment\FulfilmentTransactionsResource;
use App\Actions\Fulfilment\Pallet\UpdatePallet;
use App\Actions\Fulfilment\PalletDelivery\ConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ImportPalletsInPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\ImportPalletsInPalletDeliveryWithStoredItems;
use App\Actions\Fulfilment\PalletDelivery\Notifications\SendPalletDeliveryNotification;
use App\Actions\Fulfilment\PalletDelivery\Pdf\PdfPalletDelivery;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturn;
use App\Actions\Fulfilment\PalletDelivery\ReceivePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SetPalletDeliveryAsBookedIn;
use App\Actions\Fulfilment\PalletDelivery\StartBookingPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\StorePalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\SubmitAndConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\UpdatePalletDelivery;
use App\Actions\Fulfilment\PalletReturn\CancelPalletReturn;
use App\Actions\Fulfilment\PalletReturn\ConfirmPalletReturn;
use App\Actions\Fulfilment\PalletReturn\DispatchPalletReturn;
use App\Actions\Fulfilment\PalletReturn\Notifications\SendPalletReturnNotification;
use App\Actions\Fulfilment\PalletReturn\PickedPalletReturn;
use App\Actions\Fulfilment\PickingSession\StoreFulfilmentPickingSession;
use App\Enums\Dispatching\PickingSession\PickingSessionStateEnum;
use App\Actions\Fulfilment\PalletReturn\PickedPalletReturnWithStoredItems;
use App\Actions\Fulfilment\PalletReturn\PickingPalletReturn;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Actions\Fulfilment\PalletReturn\SubmitAndConfirmPalletReturn;
use App\Actions\Comms\Mailbox\ProcessInboundEmail;
use App\Models\Chat\ChatMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\Shopify\Fulfilment\Callback\SplitShopifyFulfillmentRequest;
use App\Actions\Dropshipping\Shopify\Order\StoreFulfilmentOrderFromShopify;
use App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser;
use App\Actions\Fulfilment\PalletReturn\ConfirmAiOrderEmailReturnsWaitingForStock;
use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnFromAiOrderEmail;
use App\Actions\Fulfilment\StoredItem\SetStoredItemQuantityFromPalletStoreItems;
use App\Enums\CRM\Livechat\ChatEventTypeEnum;
use App\Enums\CRM\Livechat\ClaudeRoutineJobEnum;
use App\Actions\Chat\ClaudeRoutine\HasClaudeRoutineWork;
use App\Mcp\Tools\FulfilmentOrderEmailTool;
use App\Mcp\Servers\AikuServer;
use App\Models\Fulfilment\AiOrderEmail;
use App\Actions\Helpers\Media\SaveModelAttachment;
use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnFromOrderEmail;
use App\Actions\Fulfilment\PalletReturn\ImportOrderEmailOverCancelledReturns;
use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnsFromPickNotice;
use App\Actions\Fulfilment\PalletReturn\UpdatePalletReturn;
use App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemInPalletReturnWithStoredItem;
use App\Actions\Fulfilment\PalletReturnItem\SetNotPickedPallet;
use App\Actions\Fulfilment\PalletReturnItem\UndoPickingPalletFromReturn;
use App\Actions\Fulfilment\RecurringBill\ConsolidateRecurringBill;
use App\Actions\Fulfilment\RecurringBill\HydrateRecurringBill;
use App\Actions\Fulfilment\RecurringBill\StoreRecurringBill;
use App\Actions\Fulfilment\RecurringBillTransaction\CalculateRecurringBillTransactionDiscountPercentage;
use App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement;
use App\Actions\Fulfilment\RentalAgreement\UpdateRentalAgreement;
use App\Actions\Fulfilment\Space\StoreSpace;
use App\Actions\Fulfilment\Space\UpdateSpace;
use App\Actions\Fulfilment\StoredItem\AttachStoredItemManual;
use App\Models\Billables\ModelHasLeaflet;
use App\Enums\Dispatching\DeliveryNoteLeaflet\DeliveryNoteLeafletStateEnum;
use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Actions\Fulfilment\PalletReturnLeaflet\PrintPalletReturnLeafletInBrowser;
use App\Actions\Fulfilment\PalletReturn\UI\GetRetinaPalletReturnActions;
use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Actions\Fulfilment\StoredItem\AttachStoredItemToReturn;
use App\Actions\Fulfilment\StoredItem\DeleteStoredItem;
use App\Actions\Fulfilment\StoredItem\StoreStoredItem;
use App\Actions\Fulfilment\StoredItem\UI\GetStoredItemShowcase;
use App\Actions\Fulfilment\StoredItem\UI\IndexPalletStoredItems;
use App\Actions\Fulfilment\StoredItem\UI\IndexStoredItemsInReturn;
use App\Actions\Fulfilment\StoredItem\SyncStoredItemToPallet;
use App\Actions\Fulfilment\StoredItemAudit\CompleteStoredItemAudit;
use App\Actions\Fulfilment\StoredItemAudit\StoreStoredItemAudit;
use App\Actions\Fulfilment\StoredItemAudit\StoreStoredItemAuditFromPallet;
use App\Actions\Fulfilment\StoredItemAudit\UpdateStoredItemAudit;
use App\Actions\Fulfilment\StoredItemAuditDelta\DeleteStoredItemAuditDelta;
use App\Actions\Fulfilment\StoredItemAuditDelta\StoreStoredItemAuditDelta;
use App\Actions\Fulfilment\StoredItemAuditDelta\UpdateStoredItemAuditDelta;
use App\Actions\Inventory\Location\StoreLocation;
use App\Actions\Inventory\Location\UpdateLocation;
use App\Actions\SysAdmin\User\StoreUser;
use App\Actions\Traits\WithGetRecurringBillEndDate;
use App\Actions\Web\Website\StoreWebsite;
use App\Enums\Accounting\CreditTransaction\CreditTransactionTypeEnum;
use App\Enums\Accounting\Invoice\InvoicePayStatusEnum;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Accounting\Payment\PaymentStateEnum;
use App\Enums\Accounting\Payment\PaymentStatusEnum;
use App\Enums\Accounting\Payment\PaymentTypeEnum;
use App\Enums\Billables\Rental\RentalTypeEnum;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Enums\Billables\Service\ServiceStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Comms\Outbox\OutboxCodeEnum;
use App\Enums\Comms\Outbox\OutboxStateEnum;
use App\Enums\Comms\Outbox\OutboxTypeEnum;
use App\Enums\Comms\PostRoom\PostRoomCodeEnum;
use App\Enums\CRM\Customer\CustomerRejectReasonEnum;
use App\Enums\CRM\Customer\CustomerStateEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Fulfilment\FulfilmentTransaction\FulfilmentTransactionTypeEnum;
use App\Enums\Fulfilment\Pallet\PalletStateEnum;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Enums\Fulfilment\Pallet\PalletTypeEnum;
use App\Enums\Fulfilment\PalletDelivery\PalletDeliveryStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnItemStateEnum;
use App\Enums\Fulfilment\PalletStoredItem\PalletStoredItemStateEnum;
use App\Actions\Retina\Fulfilment\StoredItem\AttachRetinaStoredItemToReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\StoreRetinaStoredItemsToReturn;
use App\Actions\Retina\Fulfilment\PalletReturn\UploadRetinaFulfilmentOrders;
use App\Actions\Retina\Fulfilment\StoredItem\SetRetinaStoredItemQuantityInReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Enums\Fulfilment\RecurringBill\RecurringBillStatusEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum;
use App\Enums\Fulfilment\FulfilmentCustomer\FulfilmentCustomerStatusEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum;
use App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum;
use App\Enums\Fulfilment\StoredItemAudit\StoredItemAuditStateEnum;
use App\Enums\Fulfilment\StoredItemAuditDelta\StoredItemAuditDeltaStateEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Accounting\CreditTransaction;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceTransaction;
use App\Models\Accounting\Payment;
use App\Models\Billables\Rental;
use App\Models\Billables\Service;
use App\Models\Catalogue\Asset;
use App\Models\Catalogue\Shop;
use App\Models\Comms\EmailArchiveMessage;
use App\Models\Comms\Outbox;
use App\Models\Comms\PostRoom;
use App\Models\CRM\Customer;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\FulfilmentTransaction;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\PalletDelivery;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Support\Facades\DB;
use App\Actions\Fulfilment\Pallet\ExportPalletsInCustomer;
use App\Enums\UI\Fulfilment\FulfilmentCustomerPalletsTabsEnum;
use App\Exports\Pallets\PalletsInCustomerExport;
use App\Http\Resources\Fulfilment\PalletReturnItemsWithStoredItemsResource;
use App\Http\Resources\Fulfilment\PalletStoredItemsResource;
use App\Models\Fulfilment\PalletReturnItem;
use App\Models\Fulfilment\PalletStoredItem;
use App\Models\Fulfilment\RecurringBill;
use App\Models\Fulfilment\RecurringBillTransaction;
use App\Models\Fulfilment\RentalAgreement;
use App\Models\Fulfilment\RentalAgreementClause;
use App\Models\Fulfilment\RentalAgreementStats;
use App\Models\Fulfilment\Space;
use App\Models\Fulfilment\StoredItem;
use App\Models\Fulfilment\StoredItemMovement;
use App\Models\Fulfilment\StoredItemAudit;
use App\Models\Fulfilment\StoredItemAuditDelta;
use App\Models\Helpers\Address;
use App\Models\Helpers\Upload;
use App\Models\Inventory\Location;
use App\Enums\SysAdmin\Authorisation\FulfilmentPermissionsEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\SysAdmin\Authorisation\WarehousePermissionsEnum;
use App\Models\SysAdmin\Permission;
use App\Models\SysAdmin\Role;
use App\Models\SysAdmin\User;
use App\Models\Web\Website;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Exceptions\Fulfilment\PalletReturnStockShortException;
use App\Actions\Fulfilment\PalletReturn\DetachPalletFromReturn;
use App\Actions\Fulfilment\Pallet\PickWholePalletInPalletReturn;
use App\Actions\Fulfilment\PalletReturn\IndexPalletsInReturnPalletWholePallets;
use App\Http\Resources\Fulfilment\PalletReturnItemsUIResource;
use App\Actions\Fulfilment\PalletReturn\PrintPalletReturnDocuments;
use App\Actions\Fulfilment\PalletReturn\SubmitPalletReturn;
use App\Actions\Fulfilment\PalletReturn\AttachPalletReturnAttachment;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturnParcelDocuments;
use App\Actions\Fulfilment\PalletReturn\Pdf\PdfPalletReturnShippingLabel;
use App\Actions\Fulfilment\PalletReturn\UI\GetPalletReturnActions;
use App\Actions\Fulfilment\PalletReturn\UI\GetPalletReturnBoxStats;
use App\Actions\Fulfilment\PalletReturn\UI\IndexPalletReturns;
use App\Http\Resources\Fulfilment\PalletReturnsResource;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnCourierEnum;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation            = createOrganisation();
    $this->adminGuest              = createAdminGuest($this->organisation->group);
    $this->warehouse               = createWarehouse();
    $this->getRecurringBillEndDate = new class () {
        use WithGetRecurringBillEndDate;
    };

    $location = $this->warehouse->locations()->first();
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

    $user = User::first();
    if (!$user) {
        StoreUser::run(
            $this->adminGuest,
            [
                'username' => 'test',
                'password' => '12345678',
                'status'   => true
            ]
        );
    }
    $this->user = $user;

    $this->adminGuest->refresh();
    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->adminGuest->getUser());
});

test('create fulfilment shop', function () {
    setPermissionsTeamId($this->organisation->group_id);
    $organisation = $this->organisation;
    $storeData    = Shop::factory()->definition();
    data_set($storeData, 'type', ShopTypeEnum::FULFILMENT->value);
    data_set($storeData, 'warehouses', [$this->warehouse->id]);
    $shop = StoreShop::make()->action($this->organisation, $storeData);
    $organisation->refresh();

    $shopRoles             = Role::where('scope_type', 'Shop')->where('scope_id', $shop->id)->get();
    $shopPermissions       = Permission::where('scope_type', 'Shop')->where('scope_id', $shop->id)->get();
    $fulfilmentRoles       = Role::where('scope_type', 'Fulfilment')->where('scope_id', $shop->fulfilment->id)->get();
    $fulfilmentPermissions = Permission::where('scope_type', 'Fulfilment')->where('scope_id', $shop->fulfilment->id)->get();
    $warehouseRoles        = Role::where('scope_type', 'Warehouse')->where('scope_id', $this->warehouse->id)->get();
    $warehousePermissions  = Permission::where('scope_type', 'Warehouse')->where('scope_id', $this->warehouse->id)->get();

    expect($shop)->toBeInstanceOf(Shop::class)
        ->and($shop->fulfilment)->toBeInstanceOf(Fulfilment::class)
        ->and($organisation->catalogueStats->number_shops)->toBe(1)
        ->and($organisation->catalogueStats->number_shops_type_b2b)->toBe(0)
        ->and($organisation->catalogueStats->number_shops_type_fulfilment)->toBe(1)
        ->and($shopRoles)->toBeEmpty()
        ->and($shopPermissions)->toBeEmpty()
        ->and($fulfilmentRoles->pluck('name')->all())->toEqualCanonicalizing(RolesEnum::getRolesWithScope($shop->fulfilment))
        ->and($fulfilmentPermissions->pluck('name')->all())->toEqualCanonicalizing(FulfilmentPermissionsEnum::getAllValues($shop->fulfilment))
        ->and($warehouseRoles->pluck('name')->all())->toEqualCanonicalizing(RolesEnum::getRolesWithScope($this->warehouse))
        ->and($warehousePermissions->pluck('name')->all())->toEqualCanonicalizing(WarehousePermissionsEnum::getAllValues($this->warehouse));

    $user = $this->adminGuest->getUser();
    $user->refresh();

    expect($user->hasAllRoles(["fulfilment-shop-supervisor-{$shop->fulfilment->id}"]))->toBeTrue()
        ->and($user->hasAllRoles(["shop-admin-$shop->id"]))->toBeFalse()
        ->and($shop->fulfilment->number_warehouses)->toBe(1);


    return $shop->fulfilment;
});

test('create marketing outbox', function (Fulfilment $fulfilment) {
    $postRoom = PostRoom::where('code', PostRoomCodeEnum::MARKETING_NOTIFICATION)->first();

    $orgPostRoom = StoreOrgPostRoom::make()->action($postRoom, $this->organisation, []);

    $shop = $fulfilment->shop;

    $marketingOutbox = StoreOutbox::make()->action($orgPostRoom, $shop, [
        'code'  => OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER,
        'type'  => OutboxTypeEnum::CUSTOMER_NOTIFICATION,
        'state' => OutboxStateEnum::ACTIVE,
        'name'  => 'invoice outbox'
    ]);

    expect($marketingOutbox)->toBeInstanceOf(Outbox::class);

    return $marketingOutbox;
})->depends('create fulfilment shop');

// case reject customer
test('create fulfilment second customer (pending approval)', function (Fulfilment $fulfilment) {
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::IN_PROCESS,
            'status'          => CustomerStatusEnum::PENDING_APPROVAL,
            'contact_name'    => 'Contact B',
            'company_name'    => 'Company B',
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),
        ]
    );

    expect($fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($fulfilmentCustomer->customer)->toBeInstanceOf(Customer::class)
        ->and($fulfilmentCustomer->customer->status)->toBe(CustomerStatusEnum::PENDING_APPROVAL)
        ->and($fulfilmentCustomer->customer->state)->toBe(CustomerStateEnum::IN_PROCESS)
        ->and($fulfilmentCustomer->customer->is_fulfilment)->toBeTrue()
        ->and($fulfilment->shop->crmStats->number_customers_status_pending_approval)->toBe(1);

    return $fulfilmentCustomer;
})->depends('create fulfilment shop');

test('reject fulfilment customer', function (FulfilmentCustomer $fulfilmentCustomer) {
    $customer = RejectCustomer::make()->action($fulfilmentCustomer->customer, [
        'rejected_reason' => CustomerRejectReasonEnum::SPAM->value,
    ]);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->status)->toBe(CustomerStatusEnum::REJECTED)
        ->and($customer->is_fulfilment)->toBeTrue()
        ->and($customer->shop->crmStats->number_customers_status_rejected)->toBe(1);

    $fulfilmentCustomer->forceDelete();
})->depends('create fulfilment second customer (pending approval)');


test('update fulfilment settings (weekly cut off day)', function (Fulfilment $fulfilment) {
    $fulfilment = UpdateFulfilment::make()->action(
        $fulfilment,
        [
            'weekly_cut_off_day' => "Tuesday"
        ]
    );

    expect($fulfilment->settings['rental_agreement_cut_off']['weekly']['day'])->toBe('Tuesday');

    return $fulfilment;
})->depends('create fulfilment shop');

test('update fulfilment settings (monthly cut off day)', function (Fulfilment $fulfilment) {
    $fulfilment = UpdateFulfilment::make()->action(
        $fulfilment,
        [
            'monthly_cut_off' => [
                'date'       => 9,
                'isWeekdays' => false
            ]
        ]
    );

    expect($fulfilment->settings['rental_agreement_cut_off']['monthly']['day'])->toBe(9)
        ->and($fulfilment->settings['rental_agreement_cut_off']['monthly']['is_weekdays'])->toBeFalse();

    return $fulfilment;
})->depends('create fulfilment shop');

test('get end date recurring bill (monthly)', function () {
    $current = Carbon::now(); // store the current time once

    $endDate = $this->getRecurringBillEndDate->getEndDate(
        $current,
        [
            'type' => 'monthly',
            'day'  => 9,
        ]
    );

    expect($endDate)->toBeInstanceOf(Carbon::class);

    $expected = $current->copy()->day(9);
    if ($current->gte($expected)) {
        $expected = $expected->addMonth();
    }

    expect($endDate->toDateString())->toEqual($expected->toDateString());

    return $endDate;
});

test('get end date recurring bill (weekly)', function () {
    $startDate = Carbon::create(2025, 10, 20); // 20 is Monday
    $endDate   = $this->getRecurringBillEndDate->getEndDate(
        $startDate,
        [
            'type' => 'weekly',
            'day'  => 'Monday',
        ]
    );

    expect($endDate)->toBeInstanceOf(Carbon::class)
        ->toEqual(Carbon::create(2025, 10, 27));

    $startDate = Carbon::create(2025, 11, 21); // 21 is Friday
    $endDate   = $this->getRecurringBillEndDate->getEndDate(
        $startDate,
        [
            'type' => 'weekly',
            'day'  => 'Tuesday',
        ]
    );

    expect($endDate)->toBeInstanceOf(Carbon::class)
        ->toEqual(Carbon::create(2025, 11, 25));

    return $endDate;
});

test('create services in fulfilment shop', function (Fulfilment $fulfilment) {
    $service1 = StoreService::make()->action(
        $fulfilment->shop,
        [
            'price'                    => 100,
            'unit'                     => 'job',
            'code'                     => 'Ser-01',
            'name'                     => 'Service 1',
            'is_auto_assign'           => true,
            'auto_assign_trigger'      => 'PalletDelivery',
            'auto_assign_subject'      => 'Pallet',
            'auto_assign_subject_type' => 'box',
            'auto_assign_status'       => true,
            'state'                    => ServiceStateEnum::ACTIVE
        ]
    );
    $service2 = StoreService::make()->action(
        $fulfilment->shop,
        [
            'price'                    => 111,
            'unit'                     => 'job',
            'code'                     => 'Ser-02',
            'name'                     => 'Service 2',
            'is_auto_assign'           => true,
            'auto_assign_trigger'      => 'PalletDelivery',
            'auto_assign_subject'      => 'Pallet',
            'auto_assign_subject_type' => 'pallet',
            'auto_assign_status'       => true,
            'state'                    => ServiceStateEnum::ACTIVE
        ]
    );
    StoreService::make()->action(
        $fulfilment->shop,
        [
            'price'                    => 111,
            'unit'                     => 'job',
            'code'                     => 'Ser-03',
            'name'                     => 'Service 3',
            'is_auto_assign'           => true,
            'auto_assign_trigger'      => 'PalletReturn',
            'auto_assign_subject'      => 'Pallet',
            'auto_assign_subject_type' => 'pallet',
            'auto_assign_status'       => true,
            'state'                    => ServiceStateEnum::ACTIVE
        ]
    );


    expect($service1)->toBeInstanceOf(Service::class)
        ->and($service1->asset)->toBeInstanceOf(Asset::class)
        ->and($service2->organisation->catalogueStats->number_assets_type_service)->toBe(3)
        ->and($service2->organisation->catalogueStats->number_assets)->toBe(4)
        ->and($service2->shop->stats->number_services)->toBe(3)
        ->and($service2->shop->stats->number_services_state_active)->toBe(3)
        ->and($service2->shop->stats->number_assets)->toBe(4)
        ->and($service2->asset->stats->number_historic_assets)->toBe(1);

    return $service1;
})->depends('create fulfilment shop');

test('create rental product to fulfilment shop', function (Fulfilment $fulfilment) {
    $rental = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price' => 100,
            'unit'  => RentalUnitEnum::WEEK->value,
            'code'  => 'R00001',
            'name'  => 'Rental Asset A',

        ]
    );

    $rental->refresh();


    expect($rental)->toBeInstanceOf(Rental::class)
        ->and($rental->asset)->toBeInstanceOf(Asset::class)
        ->and($rental->organisation->catalogueStats->number_assets)->toBe(5)
        ->and($rental->organisation->catalogueStats->number_assets_type_rental)->toBe(1)
        ->and($rental->shop->stats->number_assets)->toBe(5)
        ->and($rental->asset->stats->number_historic_assets)->toBe(1);

    return $rental;
})->depends('create fulfilment shop');

test('create auto assign rental product to fulfilment shop', function (Fulfilment $fulfilment) {
    $palletRental   = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price'                  => 100,
            'unit'                   => RentalUnitEnum::WEEK->value,
            'code'                   => 'R00002',
            'name'                   => 'Rental Asset B',
            'auto_assign_asset'      => 'Pallet',
            'auto_assign_asset_type' => PalletTypeEnum::PALLET->value
        ]
    );
    $oversizeRental = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price'                  => 100,
            'unit'                   => RentalUnitEnum::WEEK->value,
            'code'                   => 'R00003',
            'name'                   => 'Rental Asset C',
            'auto_assign_asset'      => 'Pallet',
            'auto_assign_asset_type' => PalletTypeEnum::OVERSIZE->value
        ]
    );
    $boxRental      = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price'                  => 100,
            'unit'                   => RentalUnitEnum::WEEK->value,
            'code'                   => 'R00004',
            'name'                   => 'Rental Asset D',
            'auto_assign_asset'      => 'Pallet',
            'auto_assign_asset_type' => PalletTypeEnum::BOX->value
        ]
    );

    $palletRental->refresh();
    $oversizeRental->refresh();
    $boxRental->refresh();


    expect($palletRental)->toBeInstanceOf(Rental::class)
        ->and($palletRental->asset)->toBeInstanceOf(Asset::class)
        ->and($palletRental->organisation->catalogueStats->number_assets)->toBe(8)
        ->and($palletRental->organisation->catalogueStats->number_assets_type_rental)->toBe(4)
        ->and($palletRental->shop->stats->number_assets)->toBe(8)
        ->and($palletRental->asset->stats->number_historic_assets)->toBe(1);

    return $palletRental;
})->depends('create fulfilment shop');


test('update rental', function (Rental $rental) {
    $rentalData = [
        'name'        => 'Updated Rental Name',
        'description' => 'Updated Rental Description',
        'rrp'         => 99.99
    ];
    $rental     = UpdateRental::make()->action(rental: $rental, modelData: $rentalData);


    $rental->refresh();


    expect($rental->asset->name)->toBe('Updated Rental Name')
        ->and($rental->asset->stats->number_historic_assets)->toBe(2)
        ->and($rental->asset->stats->number_historic_assets)->toBe(2);

    return $rental;
})->depends('create rental product to fulfilment shop');


test('create second rental product to fulfilment shop', function (Fulfilment $fulfilment) {
    $rental = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price' => 200,
            'unit'  => RentalUnitEnum::WEEK->value,
            'code'  => 'R00002_bis',
            'name'  => 'Rental Asset B',
        ]
    );

    expect($rental)->toBeInstanceOf(Rental::class)
        ->and($rental->asset)->toBeInstanceOf(Asset::class);

    return $rental;
})->depends('create fulfilment shop');

test('assign auto assign asset to rental', function (Rental $rental) {
    $rental->update([
        'auto_assign_asset'      => 'Pallet',
        'auto_assign_asset_type' => PalletTypeEnum::PALLET->value,
    ]);

    expect($rental->auto_assign_asset)->toBe('Pallet')
        ->and($rental->auto_assign_asset_type)->toBe(PalletTypeEnum::PALLET->value);

    return $rental;
})->depends('create rental product to fulfilment shop');

test('create fulfilment website', function (Fulfilment $fulfilment) {
    $website = StoreWebsite::make()->action(
        $fulfilment->shop,
        Website::factory()->definition(),
    );

    expect($website)->toBeInstanceOf(Website::class)
        ->and($website->state)->toBe(WebsiteStateEnum::IN_PROCESS);

    return $website;
})->depends('create fulfilment shop');


test('create fulfilment customer from customer', function (Fulfilment $fulfilment) {
    $customerData = Customer::factory()->definition();

    $customer = StoreCustomer::make()->action(
        $fulfilment->shop,
        $customerData
    );

    UpdateFulfilmentCustomer::make()->action(
        $customer->fulfilmentCustomer,
        [
            'pallets_storage' => true,
            'items_storage'   => true,
        ]
    );

    $fulfilment->refresh();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($customer->status)->toBe(CustomerStatusEnum::PENDING_APPROVAL)
        ->and($customer->is_fulfilment)->toBeTrue()
        ->and($customer->fulfilmentCustomer->pallets_storage)->toBeTrue()
        ->and($customer->fulfilmentCustomer->items_storage)->toBeTrue()
        ->and($customer->fulfilmentCustomer->dropshipping)->toBeFalse()
        ->and($customer->fulfilmentCustomer->number_pallets)->toBe(0)
        ->and($customer->fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($fulfilment->stats->number_customers_interest_items_storage)->toBe(1)
        ->and($fulfilment->stats->number_customers_interest_pallets_storage)->toBe(1)
        ->and($fulfilment->shop->crmStats->number_customers_status_pending_approval)->tobe(1)
        ->and($fulfilment->stats->number_customers_interest_dropshipping)->toBe(0);

    return $customer->fulfilmentCustomer;
})->depends('create fulfilment shop');

test('create 4th fulfilment customer', function (Fulfilment $fulfilment) {
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::ACTIVE,
            'status'          => CustomerStatusEnum::APPROVED,
            'contact_name'    => 'Jacqueline',
            'company_name'    => 'ghost.o',
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),
        ]
    );

    UpdateFulfilmentCustomer::make()->action(
        $fulfilmentCustomer,
        [
            'pallets_storage' => true,
            'items_storage'   => true,
        ]
    );

    $fulfilment->refresh();


    expect($fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($fulfilmentCustomer->customer)->toBeInstanceOf(Customer::class)
        ->and($fulfilmentCustomer->customer->status)->toBe(CustomerStatusEnum::APPROVED)
        ->and($fulfilmentCustomer->customer->state)->toBe(CustomerStateEnum::ACTIVE)
        ->and($fulfilmentCustomer->customer->is_fulfilment)->toBeTrue()
        ->and($fulfilmentCustomer->pallets_storage)->toBeTrue()
        ->and($fulfilmentCustomer->items_storage)->toBeTrue()
        ->and($fulfilmentCustomer->dropshipping)->toBeTrue()
        ->and($fulfilmentCustomer->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($fulfilment->shop->crmStats->number_customers)->toBe(3)
        ->and($fulfilment->stats->number_customers_interest_items_storage)->toBe(2)
        ->and($fulfilment->stats->number_customers_interest_pallets_storage)->toBe(2)
        ->and($fulfilment->stats->number_customers_interest_dropshipping)->toBe(1);

    return $fulfilmentCustomer;
})->depends('create fulfilment shop');

test('create 5th fulfilment customer', function (Fulfilment $fulfilment) {
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::ACTIVE,
            'status'          => CustomerStatusEnum::APPROVED,
            'contact_name'    => 'John',
            'company_name'    => 'john.o',
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),

        ]
    );

    UpdateFulfilmentCustomer::make()->action(
        $fulfilmentCustomer,
        [
            'pallets_storage' => true,
            'items_storage'   => true,
        ]
    );

    $fulfilment->refresh();

    expect($fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($fulfilmentCustomer->customer)->toBeInstanceOf(Customer::class)
        ->and($fulfilmentCustomer->customer->status)->toBe(CustomerStatusEnum::APPROVED)
        ->and($fulfilmentCustomer->customer->state)->toBe(CustomerStateEnum::ACTIVE)
        ->and($fulfilmentCustomer->customer->is_fulfilment)->toBeTrue()
        ->and($fulfilmentCustomer->pallets_storage)->toBeTrue()
        ->and($fulfilmentCustomer->items_storage)->toBeTrue()
        ->and($fulfilmentCustomer->dropshipping)->toBeTrue()
        ->and($fulfilmentCustomer->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($fulfilment->shop->crmStats->number_customers)->toBe(4)
        ->and($fulfilment->stats->number_customers_interest_items_storage)->toBe(3)
        ->and($fulfilment->stats->number_customers_interest_pallets_storage)->toBe(3)
        ->and($fulfilment->stats->number_customers_interest_dropshipping)->toBe(2);

    return $fulfilmentCustomer;
})->depends('create fulfilment shop');

test('create rental agreement for 4th customer', function (FulfilmentCustomer $fulfilmentCustomer) {
    $rentalAgreement = StoreRentalAgreement::make()->action(
        $fulfilmentCustomer,
        [
            'state'         => RentalAgreementStateEnum::ACTIVE,
            'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
            'pallets_limit' => null,
            'username'      => 'test',
            'email'         => 'test@testmail.com',
            'clauses'       => [
                'rentals' => [
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 10,
                    ],
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 20,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($fulfilmentCustomer->rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($rentalAgreement->state)->toBe(RentalAgreementStateEnum::ACTIVE)
        ->and($rentalAgreement->stats)->toBeInstanceOf(RentalAgreementStats::class)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->clauses->last()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(1);

    return $rentalAgreement;
})->depends('create 4th fulfilment customer');

test('update rental agreement', function (RentalAgreement $rentalAgreement) {
    $clausePercentages = fn (): array => $rentalAgreement->clauses()->orderBy('id')->pluck('percentage_off', 'asset_id')->map(fn ($percentageOff) => (float) $percentageOff)->all();
    $agreedBefore      = $clausePercentages();
    expect($agreedBefore)->toHaveCount(2);

    UpdateRentalAgreement::make()->action(
        $rentalAgreement,
        [
            'billing_cycle' => RentalAgreementBillingCycleEnum::WEEKLY,
            'pallets_limit' => 10,
            'state'         => RentalAgreementStateEnum::ACTIVE,
            'update_all'    => false,
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement->billing_cycle)->toBe(RentalAgreementBillingCycleEnum::WEEKLY)
        ->and($rentalAgreement->pallets_limit)->toBe(10)
        ->and($rentalAgreement->state)->toBe(RentalAgreementStateEnum::ACTIVE)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(2)
        ->and($clausePercentages())->toEqual($agreedBefore);

    DB::beginTransaction();
    try {
        [$firstAssetId, $secondAssetId] = array_keys($agreedBefore);
        $serviceAssetId = $rentalAgreement->fulfilmentCustomer->fulfilment->shop->services()->first()->asset_id;
        $saveClauses    = fn (array $clauses) => UpdateRentalAgreement::make()->action($rentalAgreement, ['clauses' => $clauses]);

        $saveClauses([
            'rentals'  => [
                ['asset_id' => $firstAssetId, 'percentage_off' => 15],
                ['asset_id' => $secondAssetId, 'percentage_off' => 0],
            ],
            'services' => [
                ['asset_id' => $serviceAssetId, 'percentage_off' => 25],
            ],
        ]);
        expect($clausePercentages())->toEqual([$firstAssetId => 15.0, $serviceAssetId => 25.0]);

        $saveClauses(['rentals' => [['asset_id' => $firstAssetId, 'percentage_off' => 0]], 'services' => [['asset_id' => $serviceAssetId, 'percentage_off' => 0]]]);
        expect($clausePercentages())->toBe([]);

        $saveClauses(['rentals' => [['asset_id' => $firstAssetId, 'percentage_off' => 15]]]);
        expect($clausePercentages())->toEqual([$firstAssetId => 15.0]);

        $saveClauses([]);
        expect($clausePercentages())->toBe([]);
    } finally {
        DB::rollBack();
    }
    $rentalAgreement->refresh();

    return $rentalAgreement;
})->depends('create rental agreement for 4th customer');

test('update rental agreement cause', function (RentalAgreement $rentalAgreement) {
    $rentalAgreement = UpdateRentalAgreement::make()->action(
        $rentalAgreement,
        [
            'update_all' => false,
            'clauses'    => [
                'rentals' => [
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 30,
                    ],
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 50,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->percentage_off)->toEqualWithDelta(30, .001)
        ->and($rentalAgreement->clauses->last()->percentage_off)->toEqualWithDelta(50, .001)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(3);


    return $rentalAgreement;
})->depends('create rental agreement for 4th customer');

test('customer keeps one rental agreement and the newest clause wins', function (RentalAgreement $rentalAgreement) {
    $fulfilmentCustomer = $rentalAgreement->fulfilmentCustomer;
    $assetId            = $fulfilmentCustomer->fulfilment->rentals->first()->asset_id;

    $again = StoreRentalAgreement::make()->action($fulfilmentCustomer, [
        'state'         => RentalAgreementStateEnum::ACTIVE,
        'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
        'pallets_limit' => null,
    ]);

    $olderClause = $rentalAgreement->clauses()->where('asset_id', $assetId)->first()->replicate();
    $olderClause->percentage_off = 5;
    $olderClause->id             = RentalAgreementClause::withTrashed()->min('id') - 1;
    $olderClause->save();

    expect($again->id)->toBe($rentalAgreement->id)
        ->and(RentalAgreement::where('fulfilment_customer_id', $fulfilmentCustomer->id)->count())->toBe(1)
        ->and((float) $fulfilmentCustomer->rentalAgreementClauses()->where('asset_id', $assetId)->first()->percentage_off)->toEqualWithDelta(30, .001);

    $olderClause->forceDelete();
})->depends('update rental agreement cause');

test('create second rental agreement for 5th customer', function (FulfilmentCustomer $fulfilmentCustomer) {
    $rentalAgreement = StoreRentalAgreement::make()->action(
        $fulfilmentCustomer,
        [
            'state'         => RentalAgreementStateEnum::DRAFT,
            'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
            'pallets_limit' => null,
            'username'      => 'test-a',
            'email'         => 'test-bis@testmail.com',
            'clauses'       => [
                'rentals' => [
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 10,
                    ],
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 20,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($fulfilmentCustomer->rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($rentalAgreement->state)->toBe(RentalAgreementStateEnum::DRAFT)
        ->and($rentalAgreement->stats)->toBeInstanceOf(RentalAgreementStats::class)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->clauses->last()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(1);

    return $rentalAgreement;
})->depends('create 5th fulfilment customer');

test('update second rental agreement cause', function (RentalAgreement $rentalAgreement) {
    $rentalAgreement = UpdateRentalAgreement::make()->action(
        $rentalAgreement,
        [
            'update_all' => false,
            'clauses'    => [
                'rentals' => [
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 30,
                    ],
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 50,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->percentage_off)->toEqualWithDelta(30, .001)
        ->and($rentalAgreement->clauses->last()->percentage_off)->toEqualWithDelta(50, .001)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(2);

    DB::beginTransaction();
    try {
        $draftClauseIds = $rentalAgreement->clauses()->orderBy('id')->pluck('id')->all();
        expect($rentalAgreement->clauses()->where('state', RentalAgreementCauseStateEnum::DRAFT)->count())->toBe(2);

        UpdateRentalAgreement::make()->action($rentalAgreement, ['state' => RentalAgreementStateEnum::ACTIVE]);

        expect($rentalAgreement->clauses()->where('state', RentalAgreementCauseStateEnum::ACTIVE)->orderBy('id')->pluck('id')->all())->toBe($draftClauseIds);
    } finally {
        DB::rollBack();
    }
    $rentalAgreement->refresh();

    return $rentalAgreement;
})->depends('create second rental agreement for 5th customer');

test('create space', function (FulfilmentCustomer $fulfilmentCustomer) {
    $fulfilment = $fulfilmentCustomer->fulfilment;
    $rental     = StoreRental::make()->action(
        $fulfilment->shop,
        [
            'price' => 100,
            'unit'  => RentalUnitEnum::WEEK->value,
            'code'  => 'R00020',
            'name'  => 'Rental Asset Z',
            'type'  => RentalTypeEnum::SPACE
        ]
    );
    $space      = StoreSpace::make()->action(
        $fulfilmentCustomer,
        [
            'reference'       => 'Ref1',
            'exclude_weekend' => true,
            'start_at'        => now(),
            'rental_id'       => $rental->id
        ]
    );

    expect($space)->toBeInstanceOf(Space::class);

    return $space;
})->depends('create 5th fulfilment customer');

test('update space', function (Space $space) {
    $space = UpdateSpace::make()->action(
        $space,
        [
            'exclude_weekend' => false,
        ]
    );

    expect($space)->toBeInstanceOf(Space::class)
        ->and($space->exclude_weekend)->toBeFalse();
})->depends('create space');

test('Fetch new webhook fulfilment customer', function (FulfilmentCustomer $fulfilmentCustomer) {
    $webhook = FetchNewWebhookFulfilmentCustomer::make()->action(
        $this->organisation,
        $fulfilmentCustomer->fulfilment,
        $fulfilmentCustomer,
        []
    );

    expect($webhook)->toHaveKey('webhook_access_key')
        ->and($webhook['webhook_access_key'])->toBeString()
        ->and(strlen($webhook['webhook_access_key']))->toBe(64);
    /** @var FulfilmentCustomer $updatedFulfilmentCustomer */
    $updatedFulfilmentCustomer = FulfilmentCustomer::find($fulfilmentCustomer->id);
    expect($updatedFulfilmentCustomer->webhook_access_key)->toBe($webhook['webhook_access_key']);

    return $webhook;
})->depends('create 4th fulfilment customer');


test('create pallet delivery', function ($fulfilmentCustomer) {
    expect($fulfilmentCustomer->currentRecurringBill)->toBeNull();


    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS)
        ->and($palletDelivery->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_pallet_deliveries)->toBe(1)
        ->and($fulfilmentCustomer->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->currentRecurringBill)->toBeNull();

    return $palletDelivery;
})->depends('create 4th fulfilment customer');

test('create second pallet delivery', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS)
        ->and($palletDelivery->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_pallet_deliveries)->toBe(1)
        ->and($fulfilmentCustomer->number_pallets)->toBe(0);

    return $palletDelivery;
})->depends('create 5th fulfilment customer');

test('update pallet delivery notes', function (PalletDelivery $palletDelivery) {
    UpdatePalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_notes' => 'Note A',
            'public_notes'   => 'Note B',
            'internal_notes' => 'Note C',

        ]
    );

    expect($palletDelivery->customer_notes)->toBe('Note A')
        ->and($palletDelivery->public_notes)->toBe('Note B')
        ->and($palletDelivery->internal_notes)->toBe('Note C')
        ->and($palletDelivery->transactions()->count())->toBe(0);


    UpdatePalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_notes' => '',

        ]
    );
    expect($palletDelivery->customer_notes)->toBe('');

    return $palletDelivery;
})->depends('create pallet delivery');

test('a pallet upload without column names fails its rows instead of making blank pallets', function (PalletDelivery $palletDelivery) {
    $upload = Upload::create([
        'group_id'          => $palletDelivery->group_id,
        'organisation_id'   => $palletDelivery->organisation_id,
        'model'             => 'Pallet',
        'parent_type'       => $palletDelivery->getMorphClass(),
        'parent_id'         => $palletDelivery->id,
        'original_filename' => 'roster.xlsx',
        'filename'          => 'roster.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import       = new \App\Imports\Fulfilment\PalletImport($palletDelivery, $upload);
    $row          = collect(['pp01' => 'PP02', 'pallet' => 'PALLET']);
    $uploadRecord = $import->createUploadRecord($row, 2);
    $palletsBefore = $palletDelivery->pallets()->count();

    $import->storeModel($row, $uploadRecord);

    expect($uploadRecord->refresh()->status)->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::FAILED->value)
        ->and($palletDelivery->pallets()->count())->toBe($palletsBefore);
})->depends('create pallet delivery');

test('add pallet and delete it', function (PalletDelivery $palletDelivery) {
    $palletDelivery->refresh();
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'C00001_will_be_deleted',
            'type'               => PalletTypeEnum::BOX->value,
            'notes'              => 'note A',
        ]
    );
    $palletDelivery->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::BOX)
        ->and($pallet->notes)->toBe('note A')
        ->and($pallet->source_id)->toBeNull()
        ->and($pallet->customer_reference)->toBeString()
        ->and($pallet->received_at)->toBeNull()
        ->and($pallet->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(1)
        ->and($pallet->fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->transactions()->count())->toBe(1);
    $palletDelivery->refresh();


    DeletePallet::make()->action($pallet, []);
    expect($palletDelivery->transactions()->count())->toBe(0);
})->depends('create pallet delivery');

test('add pallet to pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'C00001',
            'type'               => PalletTypeEnum::BOX->value,
            'notes'              => 'note A',
        ]
    );

    $palletDelivery->refresh();

    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::BOX)
        ->and($pallet->notes)->toBe('note A')
        ->and($pallet->source_id)->toBeNull()
        ->and($pallet->customer_reference)->toBeString()
        ->and($pallet->received_at)->toBeNull()
        ->and($pallet->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(1)
        ->and($pallet->fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->transactions()->count())->toBe(1);


    return $pallet;
})->depends('create pallet delivery');

test('add pallet to second pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'C00002',
            'type'               => PalletTypeEnum::BOX->value,
            'notes'              => 'note A',
        ]
    );

    $palletDelivery->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::BOX)
        ->and($pallet->notes)->toBe('note A')
        ->and($pallet->source_id)->toBeNull()
        ->and($pallet->customer_reference)->toBeString()
        ->and($pallet->received_at)->toBeNull()
        ->and($pallet->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(1)
        ->and($pallet->fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1);


    return $palletDelivery;
})->depends('create second pallet delivery');


test('add multiple pallets to pallet delivery', function (PalletDelivery $palletDelivery) {
    StoreMultiplePalletsFromDelivery::make()->action(
        $palletDelivery,
        [
            'warehouse_id'   => $this->warehouse->id,
            'number_pallets' => 3,
            'type'           => PalletTypeEnum::PALLET->value,
        ]
    );

    $palletDelivery->refresh();

    expect($palletDelivery->stats->number_pallets)->toBe(4)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0);

    return $palletDelivery;
})->depends('create pallet delivery');

test('remove a pallet from pallet delivery', function (PalletDelivery $palletDelivery) {
    DeletePalletInDelivery::make()->action(
        $palletDelivery->pallets->last()
    );

    $palletDelivery->refresh();

    expect($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(2)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_services)->toBe(2)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0);


    return $palletDelivery;
})->depends('add multiple pallets to pallet delivery');

test('remove a service from pallet delivery', function (PalletDelivery $palletDelivery) {
    /** @var FulfilmentTransaction $serviceTransaction */
    $serviceTransaction = $palletDelivery->transactions()->where('type', FulfilmentTransactionTypeEnum::SERVICE)->first();

    DeleteFulfilmentTransaction::make()->action(
        $serviceTransaction
    );


    $palletDelivery->refresh();
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    expect($fulfilmentCustomer->currentRecurringBill)->toBeNull()
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(2)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0);


    return $palletDelivery;
})->depends('remove a pallet from pallet delivery');

test('confirm pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ConfirmPalletDelivery::make()->action($palletDelivery);

    $pallet = $palletDelivery->pallets->first();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    expect($fulfilmentCustomer->currentRecurringBill)->toBeNull()
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::CONFIRMED)
        ->and($palletDelivery->confirmed_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0)
        ->and($pallet->state)->toBe(PalletStateEnum::CONFIRMED)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('add multiple pallets to pallet delivery');

test('confirm second pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ConfirmPalletDelivery::make()->action($palletDelivery);

    $pallet = $palletDelivery->pallets->first();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::CONFIRMED)
        ->and($palletDelivery->confirmed_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0)
        ->and($pallet->state)->toBe(PalletStateEnum::CONFIRMED)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('add pallet to second pallet delivery');

test('receive pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);
    $palletDelivery->refresh();

    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();


    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($fulfilmentCustomer->currentRecurringBill)->toBeInstanceOf(RecurringBill::class)
        ->and($fulfilmentCustomer->currentRecurringBill->stats->number_transactions_type_pallets)->toBe(3)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::RECEIVED)
        ->and($palletDelivery->received_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletNotInRentalCount)->toBe(0);

    return $palletDelivery;
})->depends('confirm pallet delivery');

test('receive second pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();

    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::RECEIVED)
        ->and($palletDelivery->received_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletNotInRentalCount)->toBe(0);

    return $palletDelivery;
})->depends('confirm second pallet delivery');

test('start booking-in pallet delivery', function (PalletDelivery $palletDelivery) {
    $palletDelivery = StartBookingPalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($fulfilmentCustomer->currentRecurringBill->stats->number_transactions_type_pallets)->toBe(3)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN)
        ->and($palletDelivery->booking_in_at)->toBeInstanceOf(Carbon::class);


    return $palletDelivery;
})->depends('receive pallet delivery');

test('start booking-in second pallet delivery', function (PalletDelivery $palletDelivery) {
    $palletDelivery = StartBookingPalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN)
        ->and($palletDelivery->booking_in_at)->toBeInstanceOf(Carbon::class);

    return $palletDelivery;
})->depends('receive second pallet delivery');

test('set location of first pallet in the pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    /** @var Location $location */
    $location = $this->warehouse->locations()->first();

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    expect($fulfilmentCustomer->currentRecurringBill->stats->number_transactions_type_pallets)->toBe(3)
        ->and($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id)
        ->and($pallet->received_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->set_as_not_received_at)->toBeNull()
        ->and($pallet->state)->toBe(PalletStateEnum::BOOKED_IN)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);


    return $palletDelivery;
})->depends('start booking-in pallet delivery');

test('set location of only pallet in the second pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    /** @var Location $location */
    $location = $this->warehouse->locations()->first();

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    expect($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id)
        ->and($pallet->received_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->set_as_not_received_at)->toBeNull()
        ->and($pallet->state)->toBe(PalletStateEnum::BOOKED_IN)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('start booking-in second pallet delivery');

test('book in 1st pallet', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    /** @var Location $location */
    $location = $this->warehouse->locations->skip(1)->first();

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    expect($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id);

    return $palletDelivery;
})->depends('set location of first pallet in the pallet delivery');

test('undo booked in', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();

    UndoBookedInPallet::make()->action($pallet);
    $pallet->refresh();

    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->state)->toBe(PalletStateEnum::RECEIVED);

    return $pallet;
})->depends('book in 1st pallet');

test('book in 1st pallet again', function (Pallet $pallet) {
    /** @var Location $location */
    $location = $this->warehouse->locations->skip(1)->first();
    expect($location->stats->number_pallets)->toBe(0);
    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    expect($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id);
})->depends('undo booked in');

test('set rental to first pallet in the pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    $rental = $palletDelivery->fulfilment->rentals->last();
    expect($rental)->toBeInstanceOf(Rental::class);

    SetPalletRental::make()->action($pallet, ['rental_id' => $rental->id]);
    $pallet->refresh();
    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    expect($fulfilmentCustomer->currentRecurringBill->stats->number_transactions_type_pallets)->toBe(3)
        ->and($pallet->rental)->toBeInstanceOf(Rental::class)
        ->and($palletNotInRentalCount)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(3);


    return $palletDelivery;
})->depends('set location of first pallet in the pallet delivery');

test('set rental to only pallet in the second pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    $rental = $palletDelivery->fulfilment->rentals->last();
    expect($rental)->toBeInstanceOf(Rental::class);

    SetPalletRental::make()->action($pallet, ['rental_id' => $rental->id]);
    $pallet->refresh();
    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();

    expect($pallet->rental)->toBeInstanceOf(Rental::class)
        ->and($palletNotInRentalCount)->toBe(0);


    return $palletDelivery;
})->depends('set location of only pallet in the second pallet delivery');

test('can create pallet delivery pdf', function (PalletDelivery $palletDelivery) {
    $pdf = PdfPalletDelivery::run($palletDelivery);
    expect($pdf->output())->toBeString();

    return $palletDelivery;
})->depends('set rental to first pallet in the pallet delivery');

test('set second pallet in the pallet delivery as not delivered 4th customer', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->skip(1)->first();

    SetPalletAsNotReceived::make()->action($pallet);
    $pallet->refresh();
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $recurringBill      = $fulfilmentCustomer->currentRecurringBill;
    $recurringBill->refresh();


    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(2)
        ->and($recurringBill->stats->number_transactions_type_services)->toBe(2)
        ->and($recurringBill->stats->number_transactions_type_products)->toBe(0)
        ->and($recurringBill->stats->number_transactions_type_stored_items)->toBe(0)
        ->and($pallet->state)->toBe(PalletStateEnum::NOT_RECEIVED)
        ->and($pallet->set_as_not_received_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->booked_in_at)->toBeNull()
        ->and($pallet->status)->toBe(PalletStatusEnum::NOT_RECEIVED);


    return $palletDelivery;
})->depends('set location of first pallet in the pallet delivery');

test('create pallet delivery that was not delivered by marking items 4th customer', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;


    $palletDelivery = StorePalletDelivery::make()->action($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    $pallet         = StorePalletCreatedInPalletDelivery::make()->action($palletDelivery, []);
    $palletDelivery = ConfirmPalletDelivery::make()->action($palletDelivery);
    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);

    $recurringBill = $fulfilmentCustomer->currentRecurringBill;
    $recurringBill->refresh();

    expect($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::RECEIVED)
        ->and($recurringBill->stats->number_transactions)->toBe(6)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(3)
        ->and($recurringBill->stats->number_transactions_type_services)->toBe(3)
        ->and($recurringBill->stats->number_transactions_type_products)->toBe(0)
        ->and($recurringBill->stats->number_transactions_type_stored_items)->toBe(0);


    SetPalletAsNotReceived::make()->action($pallet, true);
    $palletDelivery->refresh();
    $recurringBill->refresh();

    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(2)
        ->and($recurringBill->stats->number_transactions_type_services)->toBe(2)
        ->and($recurringBill->stats->number_transactions_type_products)->toBe(0)
        ->and($recurringBill->stats->number_transactions_type_stored_items)->toBe(0)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::NOT_RECEIVED);


    return $palletDelivery;
})->depends('set second pallet in the pallet delivery as not delivered 4th customer');


test('set location of third pallet in the pallet delivery 4th customer', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $recurringBill      = $fulfilmentCustomer->currentRecurringBill;
    expect($recurringBill->stats->number_transactions)->toBe(4);

    $pallet = $palletDelivery->pallets->last();
    /** @var Location $location */
    $location = $this->warehouse->locations->last();
    expect($location->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    $location->refresh();

    $palletStateBookedInCount    = $palletDelivery->pallets()->where('state', PalletStateEnum::BOOKED_IN)->count();
    $palletStateNotReceivedCount = $palletDelivery->pallets()->where('state', PalletStateEnum::NOT_RECEIVED)->count();
    $palletStateReceivedCount    = $palletDelivery->pallets()->where('state', PalletStateEnum::RECEIVED)->count();
    $palletReceivedCount         = $palletStateReceivedCount + $palletStateNotReceivedCount + $palletStateBookedInCount;
    $palletNotInRentalCount      = $palletDelivery->pallets()
        ->where('state', '!=', PalletStateEnum::NOT_RECEIVED)->whereNull('rental_id')->count();

    $palletDelivery->refresh();
    $recurringBill->refresh();


    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($pallet->location)->toBeInstanceOf(Location::class)
        ->and($palletReceivedCount)->toBe(3)
        ->and($palletStateNotReceivedCount)->toBe(1)
        ->and($palletNotInRentalCount)->toBe(0)
        ->and($pallet->location->id)->toBe($location->id)
        ->and($pallet->state)->toBe(PalletStateEnum::BOOKED_IN)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING)
        ->and($location->stats->number_pallets)->toBe(2)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    return $palletDelivery;
})->depends('set second pallet in the pallet delivery as not delivered 4th customer');


test('set pallet delivery as booked in', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $recurringBill      = $fulfilmentCustomer->currentRecurringBill;

    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(2)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    $palletDelivery = SetPalletDeliveryAsBookedIn::make()->action($palletDelivery);
    $palletDelivery->refresh();

    $fulfilmentCustomer->refresh();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKED_IN)
        ->and($palletDelivery->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills)->toBe(1)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills_status_current)->toBe(1)
        ->and($fulfilmentCustomer->currentRecurringBill)->toBeInstanceOf(RecurringBill::class);

    $recurringBill->refresh();

    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(2)
        ->and($recurringBill->stats->number_transactions_type_stored_items)->toBe(0);


    return $palletDelivery;
})->depends('set location of third pallet in the pallet delivery 4th customer');

test('set second pallet delivery as booked in', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    $palletDelivery = SetPalletDeliveryAsBookedIn::make()->action($palletDelivery);
    $palletDelivery->refresh();
    $fulfilmentCustomer->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKED_IN)
        ->and($palletDelivery->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_with_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_stored_items)->toBe(0)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->group->fulfilmentStats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->organisation->fulfilmentStats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills)->toBe(2)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->fulfilment->stats->number_recurring_bills_status_current)->toBe(2)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills)->toBe(1)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills_status_former)->toBe(0)
        ->and($palletDelivery->fulfilmentCustomer->number_recurring_bills_status_current)->toBe(1)
        ->and($fulfilmentCustomer->currentRecurringBill)->toBeInstanceOf(RecurringBill::class);

    $recurringBill = $fulfilmentCustomer->currentRecurringBill;
    expect($recurringBill->stats->number_transactions)->toBe(4)
        ->and($recurringBill->stats->number_transactions_type_pallets)->toBe(1)
        ->and($recurringBill->stats->number_transactions_type_stored_items)->toBe(0);

    $firstPallet = $palletDelivery->pallets->first();

    expect($firstPallet->state)->toBe(PalletStateEnum::STORING);


    return $palletDelivery;
})->depends('set rental to only pallet in the second pallet delivery');

test('recurring bill next cycle', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $rentalAgreement    = $fulfilmentCustomer->rentalAgreement;

    $currentBill = $fulfilmentCustomer->currentRecurringBill;
    $nextCycle   = StoreRecurringBill::make()->action(
        $rentalAgreement,
        [
            'start_date' => $currentBill->end_date
        ]
    );
    expect($nextCycle)->toBeInstanceOf(RecurringBill::class)
        ->and($nextCycle->start_date)->not()->toBe($currentBill->start_date);

    return $nextCycle;
})->depends('set pallet delivery as booked in');

test('second recurring bill next cycle', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $rentalAgreement    = $fulfilmentCustomer->rentalAgreement;

    $currentBill = $fulfilmentCustomer->currentRecurringBill;
    $nextCycle   = StoreRecurringBill::make()->action(
        $rentalAgreement,
        [
            'start_date' => $currentBill->end_date
        ]
    );

    expect($nextCycle)->toBeInstanceOf(RecurringBill::class)
        ->and($nextCycle->start_date)->not()->toBe($currentBill->start_date);


    return $nextCycle;
})->depends('set second pallet delivery as booked in');


test('create pallet return', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();


    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $palletReturn = StorePalletReturn::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );

    $fulfilmentCustomer->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($palletReturn->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->fulfilment->stats->number_pallet_returns)->toBe(1)
        ->and($fulfilmentCustomer->number_pallet_returns)->toBe(1)
        ->and($fulfilmentCustomer->number_pallet_returns_state_in_process)->toBe(1);

    return $palletReturn;
})->depends('set pallet delivery as booked in');

test('update pallet return', function (PalletReturn $palletReturn) {
    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $updatedPalletReturn = UpdatePalletReturn::make()->action(
        $palletReturn,
        [
            'customer_notes' => 'note',
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($updatedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($palletReturn->customer_notes)->toBe('note')
        ->and($palletReturn->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->fulfilment->stats->number_pallet_returns)->toBe(1)
        ->and($fulfilmentCustomer->number_pallet_returns)->toBe(1)
        ->and($fulfilmentCustomer->number_pallet_returns_state_in_process)->toBe(1);

    return $palletReturn;
})->depends('create pallet return');

test('store pallet to return', function (PalletReturn $palletReturn) {
    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $pallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge([
            'warehouse_id' => $this->warehouse->id,
        ], Pallet::factory()->definition())
    );


    $palletReturn = AttachPalletsToReturn::make()->action(
        $palletReturn,
        [
            'pallets' => [
                $pallet->id
            ],
        ]
    );
    $palletReturn->refresh();
    $fulfilmentCustomer->refresh();
    $firstPallet = $palletReturn->pallets->first();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->stats->number_pallets)->toBe(1)
        ->and($firstPallet)->toBeInstanceOf(Pallet::class)
        ->and($firstPallet->status)->toBe(PalletStatusEnum::RETURNING)
        ->and($firstPallet->state)->toBe(PalletStateEnum::REQUEST_RETURN_IN_PROCESS)
        ->and($firstPallet->pallet_return_id)->toBe($palletReturn->id);

    return $palletReturn;
})->depends('create pallet return');

test('a pallet ticked twice and a pallet unticked during submit do not break the return', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $palletReturn = StorePalletReturn::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );

    $keptPallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );
    $untickedPallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );

    AttachPalletToReturn::make()->action($palletReturn, $keptPallet);
    AttachPalletToReturn::make()->action($palletReturn, $keptPallet);
    AttachPalletToReturn::make()->action($palletReturn, $untickedPallet);

    expect(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $keptPallet->id)->count())->toBe(1);

    $palletReturn->refresh()->load('pallets');
    $palletReturn->pallets()->detach($untickedPallet->id);

    $submittedPalletReturn = SubmitPalletReturn::run($palletReturn, []);

    $keptItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $keptPallet->id)->sole();

    expect($submittedPalletReturn->refresh()->state)->toBe(PalletReturnStateEnum::SUBMITTED)
        ->and($keptItem->state)->toBe(PalletReturnItemStateEnum::SUBMITTED)
        ->and((float) $keptItem->quantity_ordered)->toBe(1.0)
        ->and(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $untickedPallet->id)->exists())->toBeFalse();
})->depends('set pallet delivery as booked in');

test('pallets on a submitted return can no longer be ticked, unticked or selected all', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $palletReturn = StorePalletReturn::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );

    $returnedPallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );
    $latePallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );

    AttachPalletToReturn::run($palletReturn, $returnedPallet, onlyWhileInProcess: true);

    expect($returnedPallet->refresh()->pallet_return_id)->toBe($palletReturn->id)
        ->and(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $returnedPallet->id)->exists())->toBeTrue();

    SubmitPalletReturn::run($palletReturn->refresh(), []);

    expect(fn () => AttachPalletToReturn::run($palletReturn, $latePallet, onlyWhileInProcess: true))->toThrow(ValidationException::class, 'This return is Submitted, its pallets can no longer be changed.')
        ->and(fn () => AttachPalletsToReturn::run($palletReturn, ['pallets' => [$returnedPallet->id, $latePallet->id]], onlyWhileInProcess: true))->toThrow(ValidationException::class)
        ->and(fn () => DetachPalletFromReturn::run($palletReturn, $returnedPallet, onlyWhileInProcess: true))->toThrow(ValidationException::class)
        ->and(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $latePallet->id)->exists())->toBeFalse()
        ->and($latePallet->refresh()->pallet_return_id)->toBeNull()
        ->and($returnedPallet->refresh()->pallet_return_id)->toBe($palletReturn->id)
        ->and(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $returnedPallet->id)->value('state'))->toBe(PalletReturnItemStateEnum::SUBMITTED);
})->depends('set pallet delivery as booked in');

test('a picked whole pallet shows the quantities picked from it, not the zero left on it', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $palletReturn = StorePalletReturn::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );

    $pallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );

    $storedItem = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'picked-qty-'.$pallet->id]);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => 7]]]);

    AttachPalletToReturn::make()->action($palletReturn, $pallet);
    $palletReturn = PickingPalletReturn::make()->action(SubmitAndConfirmPalletReturn::make()->action($palletReturn->refresh()));

    $palletReturnItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $pallet->id)->sole();
    PickWholePalletInPalletReturn::make()->action($palletReturnItem, []);

    $row = IndexPalletsInReturnPalletWholePallets::run($palletReturn->refresh())->getCollection()->firstWhere('pallet_id', $pallet->id);
    $resource = PalletReturnItemsUIResource::make($row)->toArray(request());

    expect((float) $pallet->storedItems()->sole()->pivot->quantity)->toBe(0.0)
        ->and($resource['stored_items']->firstWhere('reference', $storedItem->reference)['quantity'])->toBe(7)
        ->and($resource['stored_items_quantity'])->toBe(7);
})->depends('set pallet delivery as booked in');

test('an unfinished audit on a pallet does not count when the whole pallet is returned', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $pallet = StorePallet::make()->action(
        $fulfilmentCustomer,
        array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition())
    );
    $storedItem = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'open-audit-'.$pallet->id]);

    $setUpAudit = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
    StoreStoredItemAuditDelta::make()->action($setUpAudit, [
        'pallet_id'        => $pallet->id,
        'stored_item_id'   => $storedItem->id,
        'audited_quantity' => 96,
        'user_id'          => $this->user->id
    ]);
    CompleteStoredItemAudit::make()->action($setUpAudit->refresh(), []);

    $this->travel(2)->minutes();
    $openAudit = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
    StoreStoredItemAuditDelta::make()->action($openAudit, [
        'pallet_id'        => $pallet->id,
        'stored_item_id'   => $storedItem->id,
        'audited_quantity' => 0,
        'user_id'          => $this->user->id
    ]);

    $this->travel(2)->minutes();
    $palletReturn = StorePalletReturn::make()->action($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachPalletToReturn::make()->action($palletReturn, $pallet->refresh());
    $palletReturn = PickingPalletReturn::make()->action(SubmitAndConfirmPalletReturn::make()->action($palletReturn->refresh()));

    PickWholePalletInPalletReturn::make()->action(
        PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_id', $pallet->id)->sole(),
        []
    );

    expect((float) PalletStoredItem::where('pallet_id', $pallet->id)->where('stored_item_id', $storedItem->id)->sole()->quantity)->toBe(0.0)
        ->and((float) $storedItem->refresh()->total_quantity)->toBe(0.0)
        ->and(StoredItemAuditDelta::where('stored_item_audit_id', $openAudit->id)->exists())->toBeFalse();

    CompleteStoredItemAudit::make()->action($openAudit->refresh(), []);

    expect((float) PalletStoredItem::where('pallet_id', $pallet->id)->where('stored_item_id', $storedItem->id)->sole()->quantity)->toBe(0.0)
        ->and((float) $storedItem->refresh()->total_quantity)->toBe(0.0);

    $this->travelBack();
})->depends('set pallet delivery as booked in');

test('Update pallet reference', function (PalletReturn $palletReturn) {
    /** @var Pallet $pallet */
    $pallet = $palletReturn->fulfilmentCustomer
        ->pallets()
        ->whereNotIn('pallets.id', $palletReturn->pallets()->pluck('pallets.id'))
        ->first();

    $newReference = 'GHO-p0006';

    $pallet = UpdatePallet::make()->action(
        $pallet,
        [
            'reference' => 'GHO-p0006',
            'state'     => PalletStateEnum::STORING,
            'status'    => PalletStatusEnum::STORING
        ]
    );
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->reference)->toBe($newReference);
})->depends('store pallet to return');

test('import pallets in return (xlsx)  whole pallets ', function (PalletReturn $palletReturn) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/returnPalletItems.xlsx');
    $file     = new UploadedFile($filePath, 'returnPalletItems.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);
    $palletReturn->refresh();
    expect($palletReturn->pallets()->count())->toBe(1)
        ->and($palletReturn->stats->number_pallets)->toBe(1);


    $upload = ImportPalletReturnItem::run($palletReturn, $file);
    $palletReturn->refresh();


    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->pallets()->count())->toBe(2)
        ->and($palletReturn->stats->number_pallets)->toBe(2)
        ->and($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->model)->toBe('PalletReturnItem')
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);

    return $palletReturn;
})->depends('store pallet to return'); // Kirin Redo this test

test('import pallets in return (xlsx) again', function (PalletReturn $palletReturn) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/returnPalletItems.xlsx');
    $file     = new UploadedFile($filePath, 'returnPalletItems.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);
    $palletReturn->refresh();
    expect($palletReturn->pallets()->count())->toBe(2)
        ->and($palletReturn->stats->number_pallets)->toBe(2);

    $upload = ImportPalletReturnItem::run($palletReturn, $file);
    $palletReturn->refresh();

    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->pallets()->count())->toBe(2)
        ->and($palletReturn->stats->number_pallets)->toBe(2)
        ->and($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->model)->toBe('PalletReturnItem')
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(1);

    return $palletReturn;
})->depends('import pallets in return (xlsx)  whole pallets ');

test('import pallets in return (xlsx) invalid pallet reference', function (PalletReturn $palletReturn) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletReturnInvalid.xlsx');
    $file     = new UploadedFile($filePath, 'PalletReturnInvalid.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);
    $palletReturn->refresh();
    expect($palletReturn->pallets()->count())->toBe(2)
        ->and($palletReturn->stats->number_pallets)->toBe(2);

    $upload = ImportPalletReturnItem::run($palletReturn, $file);
    $palletReturn->refresh();

    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->pallets()->count())->toBe(2)
        ->and($palletReturn->stats->number_pallets)->toBe(2)
        ->and($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->model)->toBe('PalletReturnItem')
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(1);

    return $palletReturn;
})->depends('import pallets in return (xlsx)  whole pallets ');

test('update rental agreement clause again', function (PalletReturn $palletReturn) {
    $rentalAgreement        = $palletReturn->fulfilmentCustomer->rentalAgreement;
    $service                = $palletReturn->services()->first();
    $updatedRentalAgreement = UpdateRentalAgreement::make()->action(
        $rentalAgreement,
        [
            'update_all' => true,
            'clauses'    => [
                'rentals'  => [
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 30,
                    ],
                    [
                        'asset_id'       => $rentalAgreement->fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 50,
                    ],
                ],
                'services' => [
                    [
                        'asset_id'       => $service->asset_id,
                        'percentage_off' => 10,
                    ],
                ]
            ]
        ]
    );
    $updatedRentalAgreement->refresh();
    $palletReturn->refresh();
    expect($updatedRentalAgreement->stats->number_rental_agreement_clauses)->toBe(3)
        ->and($updatedRentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($updatedRentalAgreement->stats->number_rental_agreement_clauses_type_service)->toBe(1)
        ->and($palletReturn->gross_amount)->not->tobe($palletReturn->net_amount);

    return $rentalAgreement;
})->depends('import pallets in return (xlsx)  whole pallets ');

test('submit pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $submittedPalletReturn = SubmitAndConfirmPalletReturn::make()->action($palletReturn);

    $fulfilmentCustomer->refresh();
    $firstPallet = $submittedPalletReturn->pallets->first();
    expect($submittedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($submittedPalletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($firstPallet)->toBeInstanceOf(Pallet::class)
        ->and($firstPallet->status)->toBe(PalletStatusEnum::RETURNING);

    return $submittedPalletReturn;
})->depends('store pallet to return');


test('picking pallet to return', function (PalletReturn $submittedPalletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $submittedPalletReturn->fulfilmentCustomer;


    $pickingPalletReturn = PickingPalletReturn::make()->action(
        $submittedPalletReturn,
    );
    $fulfilmentCustomer->refresh();
    $firstPallet = $pickingPalletReturn->pallets->first();
    expect($pickingPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($firstPallet)->toBeInstanceOf(Pallet::class)
        ->and($firstPallet->status)->toBe(PalletStatusEnum::RETURNING)
        ->and($firstPallet->state)->toBe(PalletStateEnum::PICKING);

    return $pickingPalletReturn;
})->depends('submit pallet return');

test('pick whole pallet in return by scanning its reference', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $pallet = $palletReturn->pallets->firstWhere('reference', '!=', null);

    $scan = fn (string $barcode) => \App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemByScan::make()
        ->handle($palletReturn->refresh(), $this->user, ['barcode' => $barcode]);

    $picked = $scan($pallet->reference);
    expect($picked['status'])->toBe('picked')
        ->and($picked['item']['type'])->toBe('Pallet')
        ->and($picked['item']['quantity_to_pick'])->toBe(0.0)
        ->and($pallet->refresh()->state)->toBe(PalletStateEnum::PICKED);

    $pickedAgain = $scan($pallet->reference);
    expect($pickedAgain['status'])->toBe('already_picked');

    return $palletReturn;
})->depends('picking pallet to return');

test('picked pallet to return', function (PalletReturn $pickingPalletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $pickingPalletReturn->fulfilmentCustomer;


    $packer = User::first();

    $pickedPalletReturn = PickedPalletReturn::make()->action(
        $pickingPalletReturn,
        $packer,
    );
    $fulfilmentCustomer->refresh();
    expect($pickedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($pickedPalletReturn->state)->toBe(PalletReturnStateEnum::PICKED)
        ->and($pickedPalletReturn->packer_user_id)->toBe($packer->id);


    return $pickedPalletReturn;
})->depends('picking pallet to return');

test('cancel pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $canceledPalletReturn = CancelPalletReturn::make()->action(
        $fulfilmentCustomer,
        $palletReturn
    );
    $fulfilmentCustomer->refresh();
    expect($canceledPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($canceledPalletReturn->state)->toBe(PalletReturnStateEnum::CANCEL);

    return $canceledPalletReturn;
})->depends('create pallet return');

test('confirm pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $confirmedPalletReturn = ConfirmPalletReturn::make()->action(
        $palletReturn
    );
    $fulfilmentCustomer->refresh();
    expect($confirmedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($confirmedPalletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED);

    return $confirmedPalletReturn;
})->depends('create pallet return');

test('dispatch pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();
    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;


    $dispatchedPalletReturn = DispatchPalletReturn::make()->action(
        $palletReturn
    );
    $fulfilmentCustomer->refresh();
    expect($dispatchedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($dispatchedPalletReturn->state)->toBe(PalletReturnStateEnum::DISPATCHED);

    return $dispatchedPalletReturn;
})->depends('create pallet return');

test('can create dispatched pallet return pdf', function (PalletReturn $palletReturn) {
    expect($palletReturn->pallets()->whereNull('location_id')->exists())->toBeTrue()
        ->and(PdfPalletReturn::run($palletReturn)->getContent())->toStartWith('%PDF');
})->depends('dispatch pallet return');

test('pallet return pdf shows the return customer reference beside the title, HELP-4184', function (PalletReturn $palletReturn) {
    $originalCustomerReference = $palletReturn->customer_reference;
    $renderReturnPdf           = fn () => view('pickings.templates.pdf.return', [
        'filename'                 => 'pallet-return.pdf',
        'return'                   => $palletReturn,
        'customer'                 => $palletReturn->fulfilmentCustomer->customer,
        'shop'                     => $palletReturn->fulfilment->shop,
        'organisation'             => $palletReturn->organisation,
        'pallets'                  => $palletReturn->pallets()->with(['location', 'storedItems'])->get()->keyBy('id'),
        'stored_items_pallet_data' => collect(),
    ])->render();

    try {
        $palletReturn->update(['customer_reference' => 'HELP-4184 Job Ref']);
        expect($renderReturnPdf())->toContain('Customer&#039;s Reference')->toContain('HELP-4184 Job Ref')
            ->and(PdfPalletReturn::run($palletReturn)->getContent())->toStartWith('%PDF');

        $palletReturn->update(['customer_reference' => null]);
        expect($renderReturnPdf())->not->toContain('Customer&#039;s Reference</div>');
    } finally {
        $palletReturn->update(['customer_reference' => $originalCustomerReference]);
    }
})->depends('dispatch pallet return');

test('pallet return services and documents need a fulfilment permission on the record, INI-076', function (PalletReturn $palletReturn) {
    $unguarded = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'grp.models.') && is_string($route->getAction('uses')))
        ->map(fn ($route) => \Illuminate\Support\Str::before($route->getAction('uses'), '@'))
        ->filter(fn (string $action) => (str_starts_with($action, 'App\\Actions\\Fulfilment\\') || str_starts_with($action, 'App\\Actions\\Billables\\') || str_starts_with($action, 'App\\Actions\\Accounting\\StandaloneFulfilment')) && !method_exists($action, 'authorize'))
        ->unique()->values()->all();
    expect($unguarded)->toBe([]);

    $fulfilment = $palletReturn->fulfilment;
    $user       = $this->adminGuest->getUser();

    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
        $this->post(route('grp.models.pallet-return.transaction.store', $palletReturn->id), [])->assertForbidden();
        $pallet = $palletReturn->pallets()->firstOrFail();
        $this->post(route('grp.models.pallet-return.pallet.attach', [$palletReturn, $pallet]))->assertForbidden();
        $this->delete(route('grp.models.pallet-return.pallet.detach', [$palletReturn, $pallet]))->assertForbidden();
        $this->post(route('grp.models.fulfilment_customer_space.store', $palletReturn->fulfilmentCustomer), [])->assertForbidden();
        $this->post(route('grp.models.pallet-return.pallet.store', $palletReturn), [])->assertForbidden();
        $this->post(route('grp.models.fulfilment-customer.stored-items.bulk_edit.import', $palletReturn->fulfilmentCustomer), [])->assertForbidden();
        $this->post(route('grp.models.pallet-delivery.pallet.upload', $palletReturn->fulfilmentCustomer->palletDeliveries()->firstOrFail()), [])->assertForbidden();
        expect($palletReturn->pallets()->whereKey($pallet->id)->exists())->toBeTrue();
        $this->get(route('grp.models.pallet-return.pdf', $palletReturn->id))->assertOk();

        actingAsUserWithOnlyPermissions($user, ["group-reports"]);
        $this->get(route('grp.models.pallet-return.pdf', $palletReturn->id))->assertForbidden();
        $this->get(route('grp.models.pallet-return.pallet_picking.pdf', $palletReturn->id))->assertForbidden();

        actingAsUserWithOnlyPermissions($user, ["fulfilment.$palletReturn->warehouse_id.view"]);
        $this->get(route('grp.models.pallet-return.pdf', $palletReturn->id))->assertOk();
        $this->post(route('grp.models.pallet-return.transaction.store', $palletReturn->id), [])->assertForbidden();

        actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.edit"]);
        expect($this->post(route('grp.models.pallet-return.transaction.store', $palletReturn->id), [])->status())->not->toBe(403);
        expect($this->post(route('grp.models.fulfilment_customer_space.store', $palletReturn->fulfilmentCustomer), [])->status())->not->toBe(403);
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
    }
})->depends('dispatch pallet return');

test('create pallet no delivery', function (Fulfilment $fulfilment) {
    $customer = StoreCustomer::make()->action(
        $fulfilment->shop,
        Customer::factory()->definition(),
    );


    $pallet = StorePallet::make()->action(
        $customer->fulfilmentCustomer,
        array_merge([
            'warehouse_id' => $this->warehouse->id,
        ], Pallet::factory()->definition())
    );


    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::PALLET)
        ->and($pallet->notes)->toBe('')
        ->and($pallet->source_id)->toBeNull()
        ->and($pallet->customer_reference)->toBeString()
        ->and($pallet->received_at)->toBeNull()
        ->and($pallet->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(1)
        ->and($pallet->fulfilmentCustomer->number_stored_items)->toBe(0);

    return $pallet;
})->depends('create fulfilment shop');

test('update pallet', function (Pallet $pallet) {
    $updatedPallet = UpdatePallet::make()->action(
        $pallet,
        [
            'state'  => PalletStateEnum::DAMAGED,
            'status' => PalletStatusEnum::INCIDENT,
            'notes'  => 'sorry'
        ]
    );


    expect($updatedPallet)->toBeInstanceOf(Pallet::class)
        ->and($updatedPallet->state)->toBe(PalletStateEnum::DAMAGED)
        ->and($updatedPallet->status)->toBe(PalletStatusEnum::INCIDENT)
        ->and($updatedPallet->notes)->toBe('sorry');

    return $updatedPallet;
})->depends('create pallet no delivery');

test('can not delete delete pallet that is already received', function (Pallet $pallet) {
    $pallet->refresh();
    $palletDelivery = $pallet->palletDelivery;
    DeletePallet::make()->action(
        $pallet,
        []
    );


    $palletDeleted = !Pallet::find($pallet->id);
    $palletDelivery->refresh();

    expect($palletDeleted)->toBeTrue()
        ->and($palletDelivery->stats->number_services)->toBe(0);

    return 'OK';
})->depends('add pallet to pallet delivery')->throws(Exception::class);

test('Return pallet to customer', function (Pallet $pallet) {
    $returnedPallet = ReturnPalletToCustomer::make()->action(
        $pallet,
    );

    expect($returnedPallet)->toBeInstanceOf(Pallet::class)
        ->and($returnedPallet->state)->toBe(PalletStateEnum::DISPATCHED)
        ->and($returnedPallet->status)->toBe(PalletStatusEnum::RETURNED);

    return $returnedPallet;
})->depends('create pallet no delivery');

test('Set pallet as damaged', function (Pallet $pallet) {
    $damagedPallet = SetPalletAsDamaged::make()->action(
        $pallet,
        [
            'message'     => 'pallet damaged',
            'reporter_id' => $this->user->id
        ]
    );

    expect($damagedPallet)->toBeInstanceOf(Pallet::class)
        ->and($damagedPallet->state)->toBe(PalletStateEnum::DAMAGED)
        ->and($damagedPallet->status)->toBe(PalletStatusEnum::INCIDENT);

    return $damagedPallet;
})->depends('create pallet no delivery');

test('Set pallet as lost', function (Pallet $pallet) {
    $user = $this->user;
    $this->actingAs($user);
    $lostPallet = SetPalletAsLost::make()->action(
        $pallet,
        [
            'message'     => 'ehe',
            'reporter_id' => $this->user->id
        ]
    );

    expect($lostPallet)->toBeInstanceOf(Pallet::class)
        ->and($lostPallet->state)->toBe(PalletStateEnum::LOST)
        ->and($lostPallet->status)->toBe(PalletStatusEnum::INCIDENT);

    return $lostPallet;
})->depends('create pallet no delivery');

test('create third pallet delivery (stored item test)', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS)
        ->and($palletDelivery->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_pallet_deliveries)->toBe(2)
        ->and($fulfilmentCustomer->number_pallets)->toBe(1);

    return $palletDelivery;
})->depends('create 5th fulfilment customer');

test('add pallet to third pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'pallet_A123',
            'type'               => PalletTypeEnum::PALLET->value,
        ]
    );

    $palletDelivery->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::PALLET)
        ->and($pallet->source_id)->toBeNull()
        ->and($pallet->customer_reference)->toBeString()
        ->and($pallet->received_at)->toBeNull()
        ->and($pallet->fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(2)
        ->and($pallet->fulfilmentCustomer->number_stored_items)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1);


    return $pallet;
})->depends('create third pallet delivery (stored item test)');

test('create stored item', function ($fulfilmentCustomer) {
    $storedItem = StoreStoredItem::make()->action(
        $fulfilmentCustomer,
        [
            'reference' => 'Test',
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($storedItem)->toBeInstanceOf(StoredItem::class)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(1);

    return $storedItem;
})->depends('create 5th fulfilment customer');

test('create stored item and attach to pallet', function (Pallet $pallet) {
    $storedItem = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'Blab',
        ]
    );

    SyncStoredItemToPallet::make()->action(
        $pallet,
        [
            'stored_item_ids' => [
                $storedItem->id => [
                    'quantity' => 1
                ]
            ]
        ]
    );

    $pallet->refresh();
    expect($storedItem)->toBeInstanceOf(StoredItem::class)
        ->and($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->storedItems()->count())->toBe(1);

    return $storedItem;
})->depends('add pallet to third pallet delivery');

test('create stored item, attach to pallet and delete', function (Pallet $pallet) {
    $storedItem = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'stored_item_A',
        ]
    );

    SyncStoredItemToPallet::make()->action(
        $pallet,
        [
            'stored_item_ids' => [
                $storedItem->id => [
                    'quantity' => 1
                ]
            ]
        ]
    );

    DeleteStoredItem::make()->action($storedItem, []);

    $pallet->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->storedItems()->count())->toBe(0)
        ->and(StoredItem::find($storedItem->id))->toBeNull();

    return $pallet;
})->depends('add pallet to third pallet delivery');

test('create fourth pallet delivery (pallet import test)', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS)
        ->and($palletDelivery->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_pallet_deliveries)->toBe(3)
        ->and($fulfilmentCustomer->number_pallets)->toBe(2);

    return $palletDelivery;
})->depends('create 5th fulfilment customer');

test('import pallet (xlsx)', function (PalletDelivery $palletDelivery) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletsOnlyTest.xlsx');
    $file     = new UploadedFile($filePath, 'PalletsOnlyTest.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);

    expect($palletDelivery->stats->number_pallets)->toBe(0);

    $upload = ImportPalletsInPalletDelivery::run($palletDelivery, $file, [
        'with_stored_item' => false
    ]);
    $palletDelivery->refresh();
    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->number_rows)->toBe(3)
        ->and($upload->number_success)->toBe(3)
        ->and($upload->number_fails)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);


    return $palletDelivery;
})->depends('create fourth pallet delivery (pallet import test)');

test('import pallet (xlsx) duplicate', function (PalletDelivery $palletDelivery) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletsOnlyTest.xlsx');
    $file     = new UploadedFile($filePath, 'PalletsOnlyTest.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);

    expect($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);

    $upload = ImportPalletsInPalletDelivery::run($palletDelivery, $file, [
        'with_stored_item' => false
    ]);
    $palletDelivery->refresh();
    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->number_rows)->toBe(3)
        ->and($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(3)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);


    return $palletDelivery;
})->depends('import pallet (xlsx)');

test('import pallet (xlsx) invalid types', function (PalletDelivery $palletDelivery) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletsOnlyTestInvalidType.xlsx');
    $file     = new UploadedFile($filePath, 'PalletsOnlyTestInvalidType.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);

    expect($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);

    $upload = ImportPalletsInPalletDelivery::run($palletDelivery, $file, [
        'with_stored_item' => false
    ]);
    $palletDelivery->refresh();
    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->number_rows)->toBe(3)
        ->and($upload->number_success)->toBe(3)
        ->and($upload->number_fails)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(6)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(4)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);


    return $palletDelivery;
})->depends('import pallet (xlsx) duplicate');

test('create third fulfilment customer', function (Fulfilment $fulfilment) {
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::ACTIVE,
            'status'          => CustomerStatusEnum::APPROVED,
            'contact_name'    => 'John Dow',
            'company_name'    => 'Acme',
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),

        ]
    );

    UpdateFulfilmentCustomer::make()->action(
        $fulfilmentCustomer,
        [
            'pallets_storage' => true,
            'items_storage'   => true,
        ]
    );

    $fulfilment->refresh();

    expect($fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($fulfilmentCustomer->customer)->toBeInstanceOf(Customer::class)
        ->and($fulfilmentCustomer->customer->status)->toBe(CustomerStatusEnum::APPROVED)
        ->and($fulfilmentCustomer->customer->state)->toBe(CustomerStateEnum::ACTIVE)
        ->and($fulfilmentCustomer->customer->is_fulfilment)->toBeTrue()
        ->and($fulfilmentCustomer->pallets_storage)->toBeTrue()
        ->and($fulfilmentCustomer->items_storage)->toBeTrue()
        ->and($fulfilmentCustomer->dropshipping)->toBeTrue();

    return $fulfilmentCustomer;
})->depends('create fulfilment shop');

test('create third rental agreement', function (FulfilmentCustomer $fulfilmentCustomer) {
    $rentalAgreement = StoreRentalAgreement::make()->action(
        $fulfilmentCustomer,
        [
            'state'         => RentalAgreementStateEnum::ACTIVE,
            'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
            'pallets_limit' => null,
            'username'      => 'test-b',
            'email'         => 'test-bus@testmail.com',
            'clauses'       => [
                'rentals' => [
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->first()->asset_id,
                        'percentage_off' => 10,
                    ],
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 20,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    expect($rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($fulfilmentCustomer->rentalAgreement)->toBeInstanceOf(RentalAgreement::class)
        ->and($rentalAgreement->state)->toBe(RentalAgreementStateEnum::ACTIVE)
        ->and($rentalAgreement->stats)->toBeInstanceOf(RentalAgreementStats::class)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->clauses->last()->asset)->toBeInstanceOf(Asset::class)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(1);

    return $rentalAgreement;
})->depends('create third fulfilment customer');

test('create fifth pallet delivery (stored item import test)', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS);

    return $palletDelivery;
})->depends('create third fulfilment customer');

test('add pallet to fifth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'A1234',
            'type'               => PalletTypeEnum::PALLET->value,
        ]
    );

    $palletDelivery->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::PALLET)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1);


    return $pallet;
})->depends('create fifth pallet delivery (stored item import test)');

test('create 2 stored item and attach to pallet (5th delivery)', function (Pallet $pallet) {
    $storedItem       = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'Blab',
        ]
    );
    $secondStoredItem = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'Blob',
        ]
    );

    SyncStoredItemToPallet::make()->action(
        $pallet,
        [
            'stored_item_ids' => [
                $storedItem->id       => [
                    'quantity' => 8
                ],
                $secondStoredItem->id => [
                    'quantity' => 10
                ]
            ]
        ]
    );

    $pallet->refresh();

    expect($storedItem)->toBeInstanceOf(StoredItem::class)
        ->and($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->storedItems()->count())->toBe(2);

    return $pallet;
})->depends('add pallet to fifth pallet delivery');

test('submit and confirm fifth pallet delivery', function (Pallet $pallet) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = SubmitAndConfirmPalletDelivery::make()->action($pallet->palletDelivery);

    $pallet = $palletDelivery->pallets->first();

    $palletDelivery->refresh();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::CONFIRMED)
        ->and($palletDelivery->confirmed_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($pallet->storedItems()->count())->toBe(2)
        ->and($pallet->state)->toBe(PalletStateEnum::CONFIRMED)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('create 2 stored item and attach to pallet (5th delivery)');

test('receive fifth pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::RECEIVED)
        ->and($palletDelivery->received_at)->toBeInstanceOf(Carbon::class);

    return $palletDelivery;
})->depends('submit and confirm fifth pallet delivery');

test('start booking-in fifth pallet delivery', function (PalletDelivery $palletDelivery) {
    $palletDelivery = StartBookingPalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN)
        ->and($palletDelivery->booking_in_at)->toBeInstanceOf(Carbon::class);

    return $palletDelivery;
})->depends('receive fifth pallet delivery');

test('set location of only pallet in the fifth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    /** @var Location $location */
    $location = $this->warehouse->locations()->first();

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    expect($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id)
        ->and($pallet->received_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->set_as_not_received_at)->toBeNull()
        ->and($pallet->state)->toBe(PalletStateEnum::BOOKED_IN)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('start booking-in fifth pallet delivery');

test('set rental to only pallet in the fifth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    $rental = $palletDelivery->fulfilment->rentals->last();
    expect($rental)->toBeInstanceOf(Rental::class);

    SetPalletRental::make()->action($pallet, ['rental_id' => $rental->id]);
    $pallet->refresh();
    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();

    expect($pallet->rental)->toBeInstanceOf(Rental::class)
        ->and($palletNotInRentalCount)->toBe(0);


    return $palletDelivery;
})->depends('set location of only pallet in the fifth pallet delivery');

test('set fifth pallet delivery as booked in', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    $palletDelivery = SetPalletDeliveryAsBookedIn::make()->action($palletDelivery);
    $palletDelivery->refresh();
    $fulfilmentCustomer->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKED_IN)
        ->and($palletDelivery->booked_in_at)->toBeInstanceOf(Carbon::class);

    $firstPallet = $palletDelivery->pallets->first();

    expect($firstPallet->state)->toBe(PalletStateEnum::STORING);

    return $palletDelivery;
})->depends('set rental to only pallet in the fifth pallet delivery');

test('create second pallet return', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($palletReturn->stats->number_pallets)->toBe(0)
        ->and($palletReturn->type)->toBe(PalletReturnTypeEnum::STORED_ITEM)
        ->and($fulfilmentCustomer->fulfilment->stats->number_pallet_returns)->toBe(6)
        ->and($fulfilmentCustomer->number_pallet_returns)->toBe(1)
        ->and($fulfilmentCustomer->number_pallet_returns_state_in_process)->toBe(1);

    return $palletReturn;
})->depends('set fifth pallet delivery as booked in');

test('attach stored item second pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $storedItem       = $fulfilmentCustomer->storedItems()->first();
    $palletStoredItem = $storedItem->palletStoredItems()->first();

    AttachStoredItemToReturn::make()->action(
        $palletReturn,
        $palletStoredItem,
        [
            'quantity_ordered' => 2,
        ]
    );

    $palletReturn->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->storedItems()->count())->toBe(1);

    return $palletReturn;
})->depends('create second pallet return');

test('attach stored item second pallet return with 0 quantity', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $storedItem       = $fulfilmentCustomer->storedItems()->first();
    $palletStoredItem = $storedItem->palletStoredItems()->first();

    AttachStoredItemToReturn::make()->action(
        $palletReturn,
        $palletStoredItem,
        [
            'quantity_ordered' => 0,
        ]
    );

    $palletReturn->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->storedItems()->count())->toBe(0);

    return $palletReturn;
})->depends('create second pallet return');

test('shop clerks set stored item quantities in a return, HELP-5081', function (PalletReturn $palletReturn) {
    $fulfilment       = $palletReturn->fulfilment;
    $palletStoredItem = $palletReturn->fulfilmentCustomer->storedItems()->first()->palletStoredItems()->first();
    $user             = $this->adminGuest->getUser();

    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
        $this->post(route('grp.models.pallet-return.stored_item.store', [$palletReturn, $palletStoredItem]), ['quantity_ordered' => 0])->assertForbidden();

        foreach (["fulfilment-shop.$fulfilment->id.edit", "fulfilment.$palletReturn->warehouse_id.edit"] as $permission) {
            actingAsUserWithOnlyPermissions($user, [$permission]);
            $this->post(route('grp.models.pallet-return.stored_item.store', [$palletReturn, $palletStoredItem]), ['quantity_ordered' => 0])->assertOk();
        }
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
    }
})->depends('create second pallet return');

test('attach stored item second pallet return again', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $storedItem       = $fulfilmentCustomer->storedItems()->first();
    $palletStoredItem = $storedItem->palletStoredItems()->first();

    AttachStoredItemToReturn::make()->action(
        $palletReturn,
        $palletStoredItem,
        [
            'quantity_ordered' => 4,
        ]
    );

    $palletReturn->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->storedItems()->count())->toBe(1);

    return $palletReturn;
})->depends('create second pallet return');

test('a stored item return charges full cartons with the carton service and the rest per piece, HELP-2126', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $shop               = $fulfilmentCustomer->fulfilment->shop;

    $pieceService = StoreService::make()->action($shop, [
        'price'                    => 0.40,
        'unit'                     => 'piece',
        'code'                     => 'PickPiece-2126',
        'name'                     => 'Pick per piece',
        'is_auto_assign'           => true,
        'auto_assign_trigger'      => 'PalletReturn',
        'auto_assign_subject'      => 'StoredItem',
        'auto_assign_status'       => true,
        'state'                    => ServiceStateEnum::ACTIVE
    ]);
    $cartonService = StoreService::make()->action($shop, [
        'price' => 0.70,
        'unit'  => 'carton',
        'code'  => 'PickCarton-2126',
        'name'  => 'Pick per carton',
        'state' => ServiceStateEnum::ACTIVE
    ]);
    $cartonService = UpdateService::make()->action($cartonService, ['auto_assign' => 'PalletReturn:StoredItem:carton']);

    $cans    = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'cans-2126']);
    $bottles = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'bottles-2126']);
    $spare   = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'spare-2126']);
    $cans->update(['units_per_carton' => 24]);

    $firstPallet  = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $secondPallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    SyncStoredItemToPallet::make()->action($firstPallet, ['stored_item_ids' => [$cans->id => ['quantity' => 24], $bottles->id => ['quantity' => 10], $spare->id => ['quantity' => 1]]]);
    SyncStoredItemToPallet::make()->action($secondPallet, ['stored_item_ids' => [$cans->id => ['quantity' => 26], $spare->id => ['quantity' => 1]]]);

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    $handCharge   = StoreFulfilmentTransaction::make()->action($palletReturn->refresh(), [
        'historic_asset_id' => $cartonService->asset->current_historic_asset_id,
        'quantity'          => 5,
    ]);
    foreach (PalletStoredItem::whereIn('pallet_id', [$firstPallet->id, $secondPallet->id])->where('stored_item_id', '!=', $spare->id)->get() as $palletStoredItem) {
        AttachStoredItemToReturn::make()->action($palletReturn, $palletStoredItem, ['quantity_ordered' => (int) $palletStoredItem->quantity]);
    }

    $chargedQuantity = fn (Service $service) => (int) $palletReturn->transactions()->where('asset_id', $service->asset_id)->where('is_auto_assign', true)->value('quantity');

    // 50 cans are 2 full cartons (24 + 26 across two pallets) and 2 cans; the 10 bottles have no carton size
    expect($chargedQuantity($cartonService))->toBe(2)
        ->and($chargedQuantity($pieceService))->toBe(12)
        ->and((int) $handCharge->refresh()->quantity)->toBe(5);

    $cans->update(['units_per_carton' => null]);
    SetStoredItemReturnAutoServices::run($palletReturn->refresh());

    expect($chargedQuantity($cartonService))->toBe(0)
        ->and(FulfilmentTransaction::find($handCharge->id)?->quantity)->toEqual(5);

    UpdateService::make()->action($cartonService, ['auto_assign' => 'none']);
    SetStoredItemReturnAutoServices::run($palletReturn->refresh());

    expect($chargedQuantity($pieceService))->toBe(60);

    UpdateService::make()->action($pieceService, ['auto_assign' => 'none']);
})->depends('set pallet delivery as booked in');

test('a stored item return charges a pallet it empties as a whole pallet and the rest as picks, HELP-5139', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $shop               = $fulfilmentCustomer->fulfilment->shop;

    $pieceService = StoreService::make()->action($shop, [
        'price'               => 0.40,
        'unit'                => 'piece',
        'code'                => 'PickPiece-5139',
        'name'                => 'Pick per piece',
        'is_auto_assign'      => true,
        'auto_assign_trigger' => 'PalletReturn',
        'auto_assign_subject' => 'StoredItem',
        'auto_assign_status'  => true,
        'state'               => ServiceStateEnum::ACTIVE
    ]);
    $palletService = StoreService::make()->action($shop, [
        'price'                    => 12,
        'unit'                     => 'pallet',
        'code'                     => 'ReturnPallet-5139',
        'name'                     => 'Whole pallet out',
        'is_auto_assign'           => true,
        'auto_assign_trigger'      => 'PalletReturn',
        'auto_assign_subject'      => 'Pallet',
        'auto_assign_subject_type' => 'pallet',
        'auto_assign_status'       => true,
        'state'                    => ServiceStateEnum::ACTIVE
    ]);

    $dates = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'dates-5139']);

    $fullPallet  = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    $splitPallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    foreach ([[$fullPallet, 30], [$splitPallet, 32]] as [$pallet, $quantity]) {
        $audit = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
        StoreStoredItemAuditDelta::make()->action($audit, [
            'pallet_id'        => $pallet->id,
            'stored_item_id'   => $dates->id,
            'audited_quantity' => $quantity,
            'user_id'          => $this->user->id
        ]);
        CompleteStoredItemAudit::make()->action($audit->refresh(), []);
    }

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    foreach ([$fullPallet, $splitPallet] as $pallet) {
        AttachStoredItemToReturn::make()->action($palletReturn, PalletStoredItem::where('pallet_id', $pallet->id)->firstOrFail(), ['quantity_ordered' => 30]);
    }

    $chargedQuantity = fn (Service $service) => (int) $palletReturn->transactions()->where('asset_id', $service->asset_id)->value('quantity');

    expect($chargedQuantity($palletService))->toBe(1)
        ->and($chargedQuantity($pieceService))->toBe(30);

    foreach (PalletReturnItem::where('pallet_return_id', $palletReturn->id)->get() as $palletReturnItem) {
        PickPalletReturnItemInPalletReturnWithStoredItem::make()->action($palletReturnItem, ['quantity_picked' => 30]);
    }

    expect($chargedQuantity($palletService))->toBe(1)
        ->and($chargedQuantity($pieceService))->toBe(30);

    $lastTwo = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($lastTwo, PalletStoredItem::where('pallet_id', $splitPallet->id)->firstOrFail(), ['quantity_ordered' => 2]);
    $this->travel(1)->minutes();
    PickPalletReturnItemInPalletReturnWithStoredItem::make()->action(PalletReturnItem::where('pallet_return_id', $lastTwo->id)->firstOrFail(), ['quantity_picked' => 2]);
    SetStoredItemReturnAutoServices::run($palletReturn->refresh(), true);

    expect($chargedQuantity($palletService))->toBe(1)
        ->and($chargedQuantity($pieceService))->toBe(30)
        ->and((int) $lastTwo->transactions()->where('asset_id', $palletService->asset_id)->value('quantity'))->toBe(1);

    $oversizePallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'oversize'], Pallet::factory()->definition()));
    $audit          = StoreStoredItemAuditFromPallet::make()->action($oversizePallet, []);
    StoreStoredItemAuditDelta::make()->action($audit, ['pallet_id' => $oversizePallet->id, 'stored_item_id' => $dates->id, 'audited_quantity' => 5, 'user_id' => $this->user->id]);
    CompleteStoredItemAudit::make()->action($audit->refresh(), []);

    $oversizeReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($oversizeReturn, PalletStoredItem::where('pallet_id', $oversizePallet->id)->firstOrFail(), ['quantity_ordered' => 5]);

    expect($oversizeReturn->transactions()->where('asset_id', $palletService->asset_id)->exists())->toBeFalse()
        ->and((int) $oversizeReturn->transactions()->where('asset_id', $pieceService->asset_id)->value('quantity'))->toBe(5);

    $pickingLocation   = Location::where('warehouse_id', $this->warehouse->id)->orderBy('id')->firstOrFail();
    UpdateLocation::make()->action($pickingLocation, ['is_fulfilment_picking' => true]);
    $pickingFacePallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    $pickingFacePallet->update(['location_id' => $pickingLocation->id]);
    $audit = StoreStoredItemAuditFromPallet::make()->action($pickingFacePallet, []);
    StoreStoredItemAuditDelta::make()->action($audit, ['pallet_id' => $pickingFacePallet->id, 'stored_item_id' => $dates->id, 'audited_quantity' => 3, 'user_id' => $this->user->id]);
    CompleteStoredItemAudit::make()->action($audit->refresh(), []);

    $pickingFaceReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($pickingFaceReturn, PalletStoredItem::where('pallet_id', $pickingFacePallet->id)->firstOrFail(), ['quantity_ordered' => 3]);

    expect($pickingFaceReturn->transactions()->where('asset_id', $palletService->asset_id)->exists())->toBeFalse()
        ->and((int) $pickingFaceReturn->transactions()->where('asset_id', $pieceService->asset_id)->value('quantity'))->toBe(3);
    UpdateLocation::make()->action($pickingLocation, ['is_fulfilment_picking' => false]);

    UpdateService::make()->action($pieceService, ['auto_assign' => 'none']);
    UpdateService::make()->action($palletService, ['auto_assign' => 'none']);
})->depends('set pallet delivery as booked in');

test('a return cancelled before anything is picked is not charged, INI-632', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer->refresh();
    $recurringBill      = $fulfilmentCustomer->currentRecurringBill;
    $service            = $fulfilmentCustomer->fulfilment->shop->services()->firstOrFail();
    $newChargedReturn   = function () use ($fulfilmentCustomer, $service): array {
        $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);

        return [$palletReturn, StoreFulfilmentTransaction::make()->action($palletReturn, ['historic_asset_id' => $service->asset->current_historic_asset_id, 'quantity' => 1])];
    };

    expect($recurringBill)->toBeInstanceOf(RecurringBill::class);

    [$unpicked, $charge] = $newChargedReturn();
    $billLineId          = $charge->recurringBillTransaction->id;
    CancelPalletReturn::make()->action($fulfilmentCustomer, $unpicked);

    expect($unpicked->refresh()->state)->toBe(PalletReturnStateEnum::CANCEL)
        ->and(FulfilmentTransaction::find($charge->id))->toBeNull()
        ->and(RecurringBillTransaction::find($billLineId))->toBeNull();

    [$invoiced, $invoicedCharge] = $newChargedReturn();
    $recurringBill->update(['status' => RecurringBillStatusEnum::FORMER]);
    CancelPalletReturn::make()->action($fulfilmentCustomer, $invoiced);
    $recurringBill->update(['status' => RecurringBillStatusEnum::CURRENT]);

    expect($invoiced->refresh()->state)->toBe(PalletReturnStateEnum::CANCEL)
        ->and(FulfilmentTransaction::find($invoicedCharge->id))->not->toBeNull();
})->depends('set pallet delivery as booked in');

test('two fulfilment customers can use the same customer reference, one customer cannot use it twice, INI-632', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $otherCustomer      = FulfilmentCustomer::where('fulfilment_id', $fulfilmentCustomer->fulfilment_id)->whereKeyNot($fulfilmentCustomer->id)->firstOrFail();
    $newReturn          = fn () => StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);

    $othersReturn = $newReturn()->replicate()->fill(['fulfilment_customer_id' => $otherCustomer->id, 'reference' => 'INI632-OTHER', 'slug' => 'ini632-other', 'ulid' => (string) \Illuminate\Support\Str::ulid(), 'customer_reference' => '632 smith']);
    $othersReturn->save();

    expect(UpdatePalletReturn::make()->action($newReturn(), ['customer_reference' => '632 smith'])->customer_reference)->toBe('632 smith')
        ->and(fn () => UpdatePalletReturn::make()->action($newReturn(), ['customer_reference' => '632 smith']))->toThrow(ValidationException::class);

    $othersReturn->forceDelete();
})->depends('set pallet delivery as booked in');

test('marking a return as picked leaves out what was set as not picked, and cancelling it afterwards keeps its charges, INI-632', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    $audit              = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
    StoreStoredItemAuditDelta::make()->action($audit, [
        'pallet_id'        => $pallet->id,
        'stored_item_id'   => StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail()->id,
        'audited_quantity' => 5,
        'user_id'          => $this->user->id,
    ]);
    CompleteStoredItemAudit::make()->action($audit->refresh(), []);
    $palletStoredItem = PalletStoredItem::where('pallet_id', $pallet->id)->firstOrFail();

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($palletReturn, $palletStoredItem, ['quantity_ordered' => 3]);
    SubmitAndConfirmPalletReturn::make()->action($palletReturn);
    $palletReturn = PickingPalletReturn::make()->action($palletReturn->refresh());

    $palletReturnItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->where('pallet_stored_item_id', $palletStoredItem->id)->firstOrFail();
    $palletReturnItem->update(['quantity_not_picked' => 1, 'state' => PalletReturnItemStateEnum::PICKING]);

    $charge = StoreFulfilmentTransaction::make()->action($palletReturn, [
        'historic_asset_id' => $fulfilmentCustomer->fulfilment->shop->services()->firstOrFail()->asset->current_historic_asset_id,
        'quantity'          => 1,
    ]);

    PickedPalletReturnWithStoredItems::make()->handle($palletReturn->refresh());

    expect((float) $palletReturnItem->refresh()->quantity_picked)->toBe(2.0)
        ->and((float) StoredItemMovement::where('pallet_return_item_id', $palletReturnItem->id)->sum('quantity'))->toBe(-2.0)
        ->and((float) $palletStoredItem->refresh()->quantity)->toBe(3.0);

    CancelPalletReturn::make()->action($fulfilmentCustomer, $palletReturn->refresh());

    expect($palletReturn->refresh()->state)->toBe(PalletReturnStateEnum::CANCEL)
        ->and(FulfilmentTransaction::find($charge->id))->not->toBeNull()
        ->and((float) $palletStoredItem->refresh()->quantity)->toBe(5.0);
})->depends('set pallet delivery as booked in');

test('a pallet line is marked as emptied only when its last unit is picked, INI-632', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    $audit              = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
    StoreStoredItemAuditDelta::make()->action($audit, [
        'pallet_id'        => $pallet->id,
        'stored_item_id'   => StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail()->id,
        'audited_quantity' => 3,
        'user_id'          => $this->user->id,
    ]);
    CompleteStoredItemAudit::make()->action($audit->refresh(), []);
    $palletStoredItem = PalletStoredItem::where('pallet_id', $pallet->id)->firstOrFail();

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($palletReturn, $palletStoredItem, ['quantity_ordered' => 3]);
    $pick = fn (int $quantity) => PickPalletReturnItemInPalletReturnWithStoredItem::make()->action(PalletReturnItem::where('pallet_return_id', $palletReturn->id)->firstOrFail(), ['quantity_picked' => $quantity]);

    $pick(1);
    $pick(2);

    expect((float) $palletStoredItem->refresh()->quantity)->toBe(1.0)
        ->and($palletStoredItem->state)->not->toBe(PalletStoredItemStateEnum::RETURNED);

    $pick(3);

    expect((float) $palletStoredItem->refresh()->quantity)->toBe(0.0)
        ->and($palletStoredItem->state)->toBe(PalletStoredItemStateEnum::RETURNED);
})->depends('set pallet delivery as booked in');

test('a pick sent twice takes the stock once, a lower total changes nothing, and undo or not picked on an SKO line keeps stock right, INI-697', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id, 'type' => 'pallet'], Pallet::factory()->definition()));
    $audit              = StoreStoredItemAuditFromPallet::make()->action($pallet, []);
    StoreStoredItemAuditDelta::make()->action($audit, [
        'pallet_id'        => $pallet->id,
        'stored_item_id'   => StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail()->id,
        'audited_quantity' => 5,
        'user_id'          => $this->user->id,
    ]);
    CompleteStoredItemAudit::make()->action($audit->refresh(), []);
    $palletStoredItem = PalletStoredItem::where('pallet_id', $pallet->id)->firstOrFail();

    $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AttachStoredItemToReturn::make()->action($palletReturn, $palletStoredItem, ['quantity_ordered' => 3]);

    $line          = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->firstOrFail();
    $staleLine     = PalletReturnItem::findOrFail($line->id);
    $stockTaken    = fn () => (float) -StoredItemMovement::where('pallet_return_item_id', $line->id)->sum('quantity');
    $stockInPallet = fn () => (float) $palletStoredItem->refresh()->quantity;

    PickPalletReturnItemInPalletReturnWithStoredItem::make()->action($line, ['quantity_picked' => 2]);
    PickPalletReturnItemInPalletReturnWithStoredItem::make()->action($staleLine, ['quantity_picked' => 2]);

    expect($stockTaken())->toBe(2.0)
        ->and($stockInPallet())->toBe(3.0);

    PickPalletReturnItemInPalletReturnWithStoredItem::make()->action($line->fresh(), ['quantity_picked' => 1]);

    expect((float) $line->refresh()->quantity_picked)->toBe(2.0)
        ->and($stockTaken())->toBe(2.0);

    SetNotPickedPallet::run($line->fresh());

    expect((float) $line->refresh()->quantity_picked)->toBe(2.0)
        ->and((float) $line->quantity_not_picked)->toBe(1.0)
        ->and($stockInPallet())->toBe(3.0);

    UndoPickingPalletFromReturn::run($line->fresh());

    expect((float) $line->refresh()->quantity_picked)->toBe(0.0)
        ->and($stockTaken())->toBe(0.0)
        ->and($stockInPallet())->toBe(5.0);
})->depends('set pallet delivery as booked in');

test('a return or a pallet only takes pallets and SKOs of its own customer, INI-632', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $otherCustomer      = FulfilmentCustomer::where('fulfilment_id', $fulfilmentCustomer->fulfilment_id)->whereKeyNot($fulfilmentCustomer->id)->firstOrFail();
    $ownPallet          = Pallet::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail();

    $othersPallet = $ownPallet->replicate()->fill(['fulfilment_customer_id' => $otherCustomer->id, 'reference' => 'INI632-OTHER', 'slug' => 'ini632-other-pallet', 'customer_reference' => 'INI632-OTHER', 'pallet_return_id' => null]);
    $othersPallet->save();
    $othersStoredItem = StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail()->replicate()->fill(['fulfilment_customer_id' => $otherCustomer->id, 'reference' => 'INI632-OTHER', 'slug' => 'ini632-other-sko', 'barcode' => null]);
    $othersStoredItem->save();

    $palletReturn = StorePalletReturn::make()->action($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);

    expect(fn () => AttachPalletsToReturn::run($palletReturn, ['pallets' => [$othersPallet->id]]))->toThrow(ValidationException::class)
        ->and($othersPallet->refresh()->pallet_return_id)->toBeNull()
        ->and($othersPallet->status)->toBe($ownPallet->status)
        ->and(fn () => SyncStoredItemToPallet::run($ownPallet, ['stored_item_ids' => [$othersStoredItem->id => ['quantity' => 1]]]))->toThrow(ValidationException::class)
        ->and(PalletStoredItem::where('pallet_id', $ownPallet->id)->where('stored_item_id', $othersStoredItem->id)->exists())->toBeFalse();

    $othersPallet->forceDelete();
    $othersStoredItem->forceDelete();
})->depends('set pallet delivery as booked in');

test('a pick notice email becomes one stored item collection return per order', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data ?? [], ['pick_notice' => [
        'senders' => ['sales@garden-machinery.test'],
        'aliases' => ['TG46SE-2' => 'TG46SE-PN'],
    ]])]);

    $pallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $stock  = [];
    foreach (['TG46SE-PN', 'KT400-3PRO-PN', 'KT560-PRO-PN', 'DCT38H-PN'] as $reference) {
        $stock[StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => $reference])->id] = ['quantity' => 5];
    }
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => $stock]);

    $html = str_replace(['KT400-3 PRO', 'KT560-PRO'], ['KT400-3 PRO-PN', 'KT560-PRO-PN'], file_get_contents(base_path('tests/fixtures/pick-notice.html')));

    expect(ImportPalletReturnsFromPickNotice::fulfilmentCustomerForSender($fulfilmentCustomer->fulfilment->shop, 'Sales@Garden-Machinery.test')->id)->toBe($fulfilmentCustomer->id)
        ->and(ImportPalletReturnsFromPickNotice::fulfilmentCustomerForSender($fulfilmentCustomer->fulfilment->shop, 'someone@else.test'))->toBeNull()
        ->and(ImportPalletReturnsFromPickNotice::parse(str_replace('3 orders to pick', '4 orders to pick', $html)))->toBeNull()
        ->and(ImportPalletReturnsFromPickNotice::parse('<p>Hello, can you call me?</p>'))->toBeNull();

    expect(ImportPalletReturnsFromPickNotice::isPickNoticeSubject('Sheffield Pick Notice - 3 Orders'))->toBeTrue()
        ->and(ImportPalletReturnsFromPickNotice::isPickNoticeSubject('Re: Sheffield Pick Notice - 3 Orders'))->toBeFalse()
        ->and(ImportPalletReturnsFromPickNotice::isPickNoticeSubject('Fwd: Sheffield Pick Notice - 3 Orders'))->toBeFalse();

    $shop     = $fulfilmentCustomer->fulfilment->shop;
    $settings = $shop->settings ?? [];
    $settings['gmail'] = ['email' => 'info@fulfilment.test', 'refresh_token' => Crypt::encryptString('rt'), 'history_id' => '1'];
    $shop->update(['settings' => $settings]);

    Http::fake([
        'oauth2.googleapis.com/token'                           => Http::response(['access_token' => 'at']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/pn1*'  => Http::response([
            'id'       => 'pn1',
            'threadId' => 'tpn1',
            'labelIds' => ['INBOX'],
            'payload'  => [
                'mimeType' => 'text/html',
                'headers'  => [
                    ['name' => 'From', 'value' => 'Sales (Garden Machinery) <sales@garden-machinery.test>'],
                    ['name' => 'Subject', 'value' => 'Sheffield Pick Notice - 3 Orders'],
                ],
                'body'     => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')],
            ],
        ]),
        'gmail.googleapis.com/gmail/v1/users/me/labels'         => Http::response(['labels' => [['id' => 'LPN', 'name' => 'aiku/pick-notices']]]),
        'gmail.googleapis.com/*'                                => Http::response([]),
    ]);

    expect(ProcessInboundEmail::run($shop, 'pn1'))->toBeNull()
        ->and(ChatMessage::where('metadata->gmail_message_id', 'pn1')->exists())->toBeFalse();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'messages/pn1/modify') && in_array('LPN', $request['addLabelIds'] ?? [], true));

    $returns = $fulfilmentCustomer->palletReturns()->where('data->pick_notice->gmail_message_id', 'pn1')->orderBy('id')->get()->all();

    expect($returns)->toHaveCount(3)
        ->and(collect($returns)->pluck('customer_reference')->all())->toBe(['90960 Gardener HU15 2BF', '90976 Mower PE25 2LQ', '90998 Hedge ML9 3DG'])
        ->and(collect($returns)->every(fn (PalletReturn $palletReturn) => $palletReturn->is_collection && $palletReturn->type === PalletReturnTypeEnum::STORED_ITEM))->toBeTrue()
        ->and($returns[0]->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($returns[0]->storedItems()->pluck('reference')->sort()->values()->all())->toBe(['KT400-3PRO-PN', 'TG46SE-PN'])
        ->and((float) PalletReturnItem::where('pallet_return_id', $returns[0]->id)->whereHas('storedItem', fn ($query) => $query->where('reference', 'KT400-3PRO-PN'))->sum('quantity_ordered'))->toBe(2.0)
        ->and($returns[1]->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($returns[2]->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($returns[2]->internal_notes)->toContain('XX999');

    expect(ImportPalletReturnsFromPickNotice::run($fulfilmentCustomer, $html, 'gmail-pick-1'))->toBe([]);

    $returns[1]->delete();
    expect(ImportPalletReturnsFromPickNotice::run($fulfilmentCustomer, $html, 'gmail-pick-2'))->toBe([]);

    $row      = fn (string $code, int $quantity) => "<tr><td>$code</td><td>Mower</td><td>$quantity</td></tr>";
    $twice    = '<div>1 order to pick</div><h2>Pick Notice - ORD632</h2><p>Customer Name:<br>A Twice</p><p>Delivery Address:<br>1 Road<br>AB1 2CD</p><h3>Items</h3><table><tr><th>Product Code</th><th>Description</th><th>Qty</th></tr>'.$row('TG46SE-PN', 1).$row('TG46SE-2', 2).'</table>';
    $listed   = str_replace('1 order to pick', '2 orders to pick', $twice);
    $block    = substr($twice, strpos($twice, '<h2>'));
    expect(ImportPalletReturnsFromPickNotice::parse($listed.$block))->toHaveCount(1)
        ->and(ImportPalletReturnsFromPickNotice::parse($listed.str_replace('TG46SE-PN', 'OTHER', $block)))->toBeNull();

    $imported = ImportPalletReturnsFromPickNotice::run($fulfilmentCustomer, $twice, 'gmail-pick-3');
    expect($imported)->toHaveCount(1)
        ->and((float) PalletReturnItem::where('pallet_return_id', $imported[0]->id)->sum('quantity_ordered'))->toBe(3.0);

    StoreService::make()->action($fulfilmentCustomer->fulfilment->shop, ['price' => 30, 'unit' => 'job', 'code' => 'Build-5161', 'name' => 'Building Charge', 'state' => ServiceStateEnum::ACTIVE]);
    StoreService::make()->action($fulfilmentCustomer->fulfilment->shop, ['price' => 3.85, 'unit' => 'job', 'code' => 'Mower-5161', 'name' => 'Large Mower Picking Fee', 'state' => ServiceStateEnum::ACTIVE]);
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data, ['pick_notice' => array_merge($fulfilmentCustomer->data['pick_notice'], [
        'services' => ['PRE DELIVERY INSPECTION' => ['service' => ['Build-5161', 'Mower-5161'], 'reference' => 'BUILD']],
    ])])]);
    $build    = str_replace(['ORD632', 'A Twice'], ['ORD5161', 'A Jones'], substr($twice, 0, strpos($twice, '<tr><td>'))).$row('SPECTRUM DCT38H-PN LAWN TRACTOR 38" / 96CM', 1).$row('PRE DELIVERY INSPECTION', 1).'</table>';
    $imported = ImportPalletReturnsFromPickNotice::run($fulfilmentCustomer, $build, 'gmail-pick-5161');
    expect($imported)->toHaveCount(1)
        ->and($imported[0]->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($imported[0]->customer_reference)->toBe('ORD5161 Jones AB1 2CD BUILD')
        ->and($imported[0]->storedItems()->pluck('reference')->all())->toBe(['DCT38H-PN'])
        ->and($imported[0]->transactions()->whereHas('asset', fn ($query) => $query->whereIn('code', ['Build-5161', 'Mower-5161']))->count())->toBe(2)
        ->and(ImportPalletReturnsFromPickNotice::run($fulfilmentCustomer, str_replace(['ORD5161', $row('SPECTRUM DCT38H-PN LAWN TRACTOR 38" / 96CM', 1)], ['ORD5162', ''], $build), 'gmail-pick-5162')[0]->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and(ImportPalletReturnsFromPickNotice::storedItemForCode('DRIVE BELT FOR DCT38H-PN', ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer)))->toBeNull()
        ->and(ImportPalletReturnsFromPickNotice::storedItemForCode('TG46SE-PN KT560-PRO-PN MOWER', ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer)))->toBeNull();
})->depends('set pallet delivery as booked in');

test('an order email with a PO, a send line and an items table becomes a return delivered to the address in it, and anything unclear stays in the inbox', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data ?? [], ['order_email' => ['senders' => ['orders@pet-brand.test']]])]);

    $pallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $stock = [];
    foreach (['HELP5051-SPRAY', 'HELP5051-BALM', 'HELP5051-EAN', '5105051'] as $reference) {
        $stock[StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => $reference])->id] = ['quantity' => 10];
    }
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => $stock]);

    $row  = fn (string $code, int $quantity) => "<tr><td><p><span>$code</span></p></td><td>000099-awf-12</td><td>PB-12 Detangle Spray</td><td>HELP5051-EAN</td><td><p><span>$quantity</span></p></td><td>3305900000</td></tr>";
    $mail = fn (string $sentence, array $rows, int $total) => '<div><p><span>Hi Nick,</span></p><p><span>'.$sentence.'</span></p><p><span>Ada Testperson,</span></p><p><span>1 Test Street,</span></p><p><span>Testtown</span></p><p><span>TE1 1ST</span></p><p><span>United Kingdom</span></p><p><span>+44 7000 000001</span></p><p><span>orders-5051@example.test</span></p>'
        .'<table><tr><td rowspan="2"><b>`</b></td><td rowspan="2">AWF Code</td><td rowspan="2">Customer Ref Code &amp; Product Name</td><td>EAN / BAR CODES</td><td rowspan="2"><b>PCS ORDERED</b></td><td rowspan="2">Commodity Code</td></tr><tr><td>Product EAN / Barcode</td></tr>'
        .implode('', $rows)."<tr><td colspan=\"4\"><b>TOTAL PCS</b></td><td>$total</td><td></td></tr></table><p>Thanks very much</p></div>";

    $html  = $mail('Please can you send 3 items to Ada Testperson as per the attached order:', [$row('HELP5051-SPRAY', 2), $row('HELP5051-BALM', 1)], 3);
    $codes = array_keys(ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer));

    expect(ImportPalletReturnFromOrderEmail::parse('Brand 447 Shopify, PO 5051, please pick / dispatch', $html, $codes))->toMatchArray([
        'order'              => '5051',
        'customer_reference' => '5051 testperson',
        'items'              => [['code' => 'HELP5051-SPRAY', 'quantity' => 2.0], ['code' => 'HELP5051-BALM', 'quantity' => 1.0]],
    ])
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand 447 Shopify, PO 5051, please pick / dispatch', $html, $codes)['delivery'])->toBe([
            'address'      => ['address_line_1' => '1 Test Street', 'address_line_2' => null, 'locality' => 'Testtown', 'postal_code' => 'TE1 1ST', 'country_code' => 'GB'],
            'contact_name' => 'Ada Testperson',
            'phone'        => '+447000000001',
            'email'        => 'orders-5051@example.test',
        ])
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand 447 Shopify, PO 5051, please pick / dispatch', str_replace('<p><span>Testtown</span></p>', '', $html), $codes))->not->toHaveKey('delivery')
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('Please send 1 x shampoo', [$row('HELP5051-BALM', 1)], 1).'<p>to Bo Example – PO attached</p>', $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('Please send 1 x shampoo to Bo Example – PO attached', [$row('HELP5051-BALM', 1)], 1), $codes)['customer_reference'])->toBe('5052 example')
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('Please send 1 x item to Bo Example- PO attached', [$row('HELP5051-BALM', 1)], 1), $codes)['customer_reference'])->toBe('5052 example')
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('Please send 1 x item to Bo Example -PO attached', [$row('HELP5051-BALM', 1)], 1), $codes)['customer_reference'])->toBe('5052 example')
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('Please send 1 x item to Bo Smith-Example', [$row('HELP5051-BALM', 1)], 1), $codes)['customer_reference'])->toBe('5052 smith-example')
        ->and(ImportPalletReturnFromOrderEmail::parse('Shopify PO 5052 - please pick', $mail('send 1 x item</span></p><p><span>to Bo Smith-Example , PO attached</span></p><p><span>Bo Smith Example</span></p><p><span>2 Test Street</span></p><p><span>Testtown</span></p><p><span>TE1 1ST', [$row('HELP5051-BALM', 1)], 1), $codes))->toMatchArray(['customer_reference' => '5052 smith-example', 'delivery' => ['address' => ['address_line_1' => '2 Test Street', 'address_line_2' => null, 'locality' => 'Testtown', 'postal_code' => 'TE1 1ST', 'country_code' => 'GB'], 'contact_name' => 'Bo Smith Example', 'phone' => null, 'email' => null]])
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand 455 Shopify, PO 5054, please pick / dispatch', $mail('Please can you send 1 item to Doug Example as per the attached order:', [$row('5105051', 1)], 1), $codes)['items'])->toBe([['code' => '5105051', 'quantity' => 1.0]])
        ->and(ImportPalletReturnFromOrderEmail::parse('RE: Brand Shopify, PO 5051, please pick', $html, $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand retailer order, please pick', $html, $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand Shopify, PO 5051', $mail('Please can you send 3 items to Ada Testperson as per the attached order:', [$row('HELP5051-SPRAY', 2), $row('UNKNOWN-1', 1)], 3), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand Shopify, PO 5051', $mail('Please can you send 4 items to Ada Testperson as per the attached order:', [$row('HELP5051-SPRAY', 2), $row('HELP5051-BALM', 1)], 3), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::fulfilmentCustomerForSender($fulfilmentCustomer->fulfilment->shop, 'Orders@Pet-Brand.test')->id)->toBe($fulfilmentCustomer->id);

    $retailer = fn (string $count, bool $withTotal) => '<div><p>Hi Nick , James - This is a large order - '.$count.' (2 variants)</p><ul><li>The Tins require extra wrapping</li></ul><p>PO Attached - PO71379</p><p>Please deliver to</p><p>Pet Shop DOG Bourton on the water (PO71379)</p><p>High Street</p><p>Bourton-on-the-Water</p><p>GL54 2AN</p><p>United Kingdom</p><p>Tel no: 01451 000000</p>'
        .'<table><tr><td rowspan="2"><b>`</b></td><td rowspan="2">AWF Code</td><td rowspan="2">Customer Ref Code &amp; Product Name</td><td>EAN / BAR CODES</td><td rowspan="2"><b>PCS ORDERED</b></td><td rowspan="2">Commodity Code</td></tr><tr><td>Product EAN / Barcode</td></tr>'
        .$row('HELP5051-SPRAY', 6).$row('5105051', 3).($withTotal ? '<tr><td colspan="4"><b>TOTAL PCS</b></td><td>9</td><td></td></tr>' : '').'</table></div>';
    $retailerSubject = 'Brand, Pet Shop (DOG) Retailer Bourton-on-the-Water PO 71379 - please pick/dispatch';

    expect(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('9 units', false), $codes))->toMatchArray([
        'order'              => '71379',
        'customer_reference' => '71379 Pet Shop DOG Bourton on the water',
        'items'              => [['code' => 'HELP5051-SPRAY', 'quantity' => 6.0], ['code' => '5105051', 'quantity' => 3.0]],
    ])
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('9 units', false), $codes)['customer_notes'])->toContain('extra wrapping')->toContain('GL54 2AN')
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('9 units', false), $codes)['delivery'])->toMatchArray(['contact_name' => 'Pet Shop DOG Bourton on the water', 'phone' => '01451000000', 'email' => null])
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('a few units', true), $codes)['order'])->toBe('71379')
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('10 units', false), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, $retailer('a few units', false), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, str_replace('Please deliver to', 'Thanks', $retailer('9 units', true)), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, str_replace('(PO71379)', '(PO71380)', $retailer('9 units', true)), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, str_replace('(2 variants)', '(3 variants)', $retailer('9 units', true)), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, str_replace('<p>Please deliver to</p>', '<p>Please deliver to the address below</p>', $retailer('9 units', true)), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse($retailerSubject, str_replace('<p>PO Attached', '<p>Please send 9 items as per the order</p><p>PO Attached', $retailer('9 units', true)), $codes))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::parse('Brand Shopify, PO 5051', str_replace('<tr><td colspan="4"><b>TOTAL PCS</b></td><td>3</td><td></td></tr>', '', $html), $codes))->toBeNull()
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('Bourton-on-the-Water PO 71379'))->toContain('71379')
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('PO71233'))->toContain('71233')
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('433513 Speck CA12 5RZ'))->toBe(['433513'])
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('mellor 1894'))->toContain('1894')
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('M&R#1410'))->toContain('1410')
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('1699Claire Sims'))->toContain('1699')
        ->and(ImportPalletReturnsFromPickNotice::orderNumbers('ORD1003380 PO7 7LJ'))->not->toContain('7');

    $shop     = $fulfilmentCustomer->fulfilment->shop;
    $settings = $shop->settings ?? [];
    $settings['gmail'] = ['email' => 'info@fulfilment.test', 'refresh_token' => Crypt::encryptString('rt'), 'history_id' => '1'];
    $shop->update(['settings' => $settings]);

    Http::fake([
        'oauth2.googleapis.com/token'                          => Http::response(['access_token' => 'at']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/oe1*' => Http::response([
            'id'       => 'oe1',
            'threadId' => 'toe1',
            'labelIds' => ['INBOX'],
            'payload'  => [
                'mimeType' => 'text/html',
                'headers'  => [
                    ['name' => 'From', 'value' => 'Andy <orders@pet-brand.test>'],
                    ['name' => 'Subject', 'value' => 'Brand 447 Shopify, PO 5051, please pick / dispatch'],
                ],
                'body'     => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')],
            ],
        ]),
        'gmail.googleapis.com/gmail/v1/users/me/labels'        => Http::response(['labels' => [['id' => 'LOE', 'name' => 'aiku/email-orders']]]),
        'gmail.googleapis.com/*'                               => Http::response([]),
    ]);

    expect(ProcessInboundEmail::run($shop, 'oe1'))->toBeNull()
        ->and(ChatMessage::where('metadata->gmail_message_id', 'oe1')->exists())->toBeFalse();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'messages/oe1/modify') && in_array('LOE', $request['addLabelIds'] ?? [], true));

    $palletReturn = $fulfilmentCustomer->palletReturns()->where('data->order_email->gmail_message_id', 'oe1')->sole();
    expect($palletReturn->customer_reference)->toBe('5051 testperson')
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($palletReturn->is_collection)->toBeFalse()
        ->and($palletReturn->deliveryAddress->only(['address_line_1', 'locality', 'postal_code', 'country_code']))->toBe(['address_line_1' => '1 Test Street', 'locality' => 'Testtown', 'postal_code' => 'TE1 1ST', 'country_code' => 'GB'])
        ->and(ShippingPalletReturnResource::make($palletReturn)->resolve())->toMatchArray(['to_contact_name' => 'Ada Testperson', 'to_phone' => '+447000000001', 'to_email' => 'orders-5051@example.test'])
        ->and(ShippingPalletReturnResource::make($palletReturn->replicate()->fill(['data' => []]))->resolve()['to_email'])->toBe($fulfilmentCustomer->customer->email)
        ->and(ShippingPalletReturnResource::make($palletReturn->replicate()->fill(['data' => UpdatePalletReturn::withRecipient([], ['company_name' => 'Javelin', 'contact_name' => 'Kate Testperson', 'email' => 'kate@example.test', 'phone' => ' '])]))->resolve())
        ->toMatchArray(['to_company_name' => 'Javelin', 'to_contact_name' => 'Kate Testperson', 'to_first_name' => 'Kate', 'to_last_name' => 'Testperson', 'to_email' => 'kate@example.test', 'to_phone' => ''])
        ->and(ShippingPalletReturnResource::make($palletReturn->replicate()->fill(['data' => []]))->resolve()['to_phone'])->toBe($fulfilmentCustomer->customer->phone)
        ->and(UpdatePalletReturn::withRecipient(['destination' => ['company_name' => 'Javelin', 'contact_name' => 'Kate Testperson', 'first_name' => 'Kate', 'last_name' => 'Testperson']], ['contact_name' => '']))->toBe(['destination' => ['company_name' => 'Javelin']])
        ->and($palletReturn->customer_notes)->toContain('1 Test Street');

    // HELP-5310: the courier email the customer chose stands in for a missing recipient email, never for one given
    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['courier_email' => ' Courier-5310@Example.test ']);
    $fulfilmentCustomer->refresh();
    $palletReturn->setRelation('fulfilmentCustomer', $fulfilmentCustomer);
    expect($fulfilmentCustomer->data['courier_email'])->toBe('courier-5310@example.test')
        ->and(ShippingPalletReturnResource::make($palletReturn->replicate()->fill(['data' => []])->setRelation('fulfilmentCustomer', $fulfilmentCustomer))->resolve()['to_email'])->toBe('courier-5310@example.test')
        ->and(ShippingPalletReturnResource::make($palletReturn)->resolve()['to_email'])->toBe('orders-5051@example.test');
    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['courier_email' => '']);

    expect((float) $palletReturn->items()->sum('quantity_ordered'))->toBe(3.0)
        ->and(ImportPalletReturnFromOrderEmail::run($fulfilmentCustomer, 'Brand 447 Shopify, PO 5051, please pick / dispatch', $html, 'oe2'))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, $this->adminGuest->getUser()))->toBeNull();

    EmailArchiveMessage::create(['group_id' => $shop->group_id, 'organisation_id' => $shop->organisation_id, 'shop_id' => $shop->id, 'gmail_message_id' => 'oe1', 'gmail_thread_id' => 'toe1', 'is_outbound' => false, 'from_address' => 'orders@pet-brand.test', 'subject' => 'Brand 447 Shopify, PO 5051', 'text' => 'Please send 3 items to Ada Testperson', 'sent_at' => now()]);
    expect(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, $this->adminGuest->getUser())['email'])->toMatchArray(['from' => 'orders@pet-brand.test', 'subject' => 'Brand 447 Shopify, PO 5051', 'text' => 'Please send 3 items to Ada Testperson'])
        ->and((new PalletReturnsResource(PalletReturn::select('pallet_returns.*', DB::raw(IndexPalletReturns::FROM_ORDER_EMAIL))->find($palletReturn->id)))->resolve()['from_order_email'])->toBeTrue()
        ->and((new PalletReturnsResource(PalletReturn::select('pallet_returns.*', DB::raw(IndexPalletReturns::FROM_ORDER_EMAIL))->where('id', '!=', $palletReturn->id)->whereNull('data->order_email')->whereNull('data->ai_order_email')->first()))->resolve()['from_order_email'])->toBeFalse();
})->depends('set pallet delivery as booked in');

test('an order email whose PO is only on cancelled returns waits in the inbox with a button that makes it anyway, once', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data ?? [], ['order_email' => ['senders' => ['orders@pet-brand.test']]])]);

    $pallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5187-SPRAY'])->id => ['quantity' => 10]]]);

    $html = '<div><p>Hi Nick,</p><p>Please can you send 2 items to Ada Cancelled as per the attached order:</p>'
        .'<table><tr><td>AWF Code</td><td>Customer Ref Code &amp; Product Name</td><td><b>PCS ORDERED</b></td></tr>'
        .'<tr><td>HELP5187-SPRAY</td><td>PB-12 Detangle Spray</td><td>2</td></tr><tr><td colspan="2"><b>TOTAL PCS</b></td><td>2</td></tr></table></div>';
    $subject = 'Brand 447 Shopify, PO 5187, please pick / dispatch';

    $first = ImportPalletReturnFromOrderEmail::run($fulfilmentCustomer, $subject, $html, 'oc1')[0];
    expect(ImportPalletReturnFromOrderEmail::onCancelledReturns($fulfilmentCustomer, $subject, $html))->toBeNull();
    $first->update(['state' => PalletReturnStateEnum::CANCEL]);

    expect(ImportPalletReturnFromOrderEmail::run($fulfilmentCustomer, $subject, $html, 'oc2'))->toBeNull()
        ->and(ImportPalletReturnFromOrderEmail::onCancelledReturns($fulfilmentCustomer, $subject, $html))->toBe(['fulfilment_customer_id' => $fulfilmentCustomer->id, 'order' => '5187', 'cancelled_returns' => [$first->reference]]);

    $shop     = $fulfilmentCustomer->fulfilment->shop;
    $settings = $shop->settings ?? [];
    $settings['gmail'] = ['email' => 'info@fulfilment.test', 'refresh_token' => Crypt::encryptString('rt'), 'history_id' => '1'];
    $shop->update(['settings' => $settings]);

    $gmail = fn (string $id) => Http::response([
        'id'       => $id,
        'threadId' => "t$id",
        'labelIds' => ['INBOX'],
        'payload'  => [
            'mimeType' => 'text/html',
            'headers'  => [['name' => 'From', 'value' => 'Andy <orders@pet-brand.test>'], ['name' => 'Subject', 'value' => $subject]],
            'body'     => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')],
        ],
    ]);
    Http::fake([
        'oauth2.googleapis.com/token'                          => Http::response(['access_token' => 'at']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/oc3*' => $gmail('oc3'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/oc4*' => $gmail('oc4'),
        'gmail.googleapis.com/gmail/v1/users/me/labels'        => Http::response(['labels' => [['id' => 'LIM', 'name' => 'aiku/imported'], ['id' => 'LUN', 'name' => 'aiku/unmatched']]]),
        'gmail.googleapis.com/*'                               => Http::response([]),
    ]);

    $message = ProcessInboundEmail::run($shop, 'oc3');
    $resent  = ProcessInboundEmail::run($shop, 'oc4');
    expect($message->metadata['order_email_on_cancelled_returns'])->toBe(['fulfilment_customer_id' => $fulfilmentCustomer->id, 'order' => '5187', 'cancelled_returns' => [$first->reference]]);

    $user         = $this->adminGuest->getUser();
    $palletReturn = ImportOrderEmailOverCancelledReturns::run($message, $user);

    expect($palletReturn->id)->not->toBe($first->id)
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($palletReturn->customer_reference)->toBe('5187 cancelled 2')
        ->and($palletReturn->data['order_email'])->toMatchArray(['gmail_message_id' => 'oc3', 'over_cancelled_returns' => ['returns' => [$first->reference], 'user_id' => $user->id]])
        ->and($message->refresh()->metadata['order_email_on_cancelled_returns']['pallet_return'])->toBe($palletReturn->reference)
        ->and(fn () => ImportOrderEmailOverCancelledReturns::run($message, $user))->toThrow(ValidationException::class)
        ->and(fn () => ImportOrderEmailOverCancelledReturns::run($resent, $user))->toThrow(ValidationException::class, 'not cancelled');
})->depends('set pallet delivery as booked in');

test('a batch email becomes one confirmed delivery per order with its own pages, its list cancels what nobody has picked, and anything unclear goes to a person', function (PalletDelivery $palletDelivery) {
    if (!Process::run(['which', 'gs'])->successful()) {
        $this->markTestSkipped('Ghostscript is not installed');
    }

    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $shop               = $fulfilmentCustomer->fulfilment->shop;
    $data               = $fulfilmentCustomer->data ?? [];
    $settings           = $shop->settings ?? [];
    $settings['gmail']  = ['email' => 'info@fulfilment.test', 'refresh_token' => Crypt::encryptString('rt'), 'history_id' => '1'];
    $shop->update(['settings' => $settings]);

    $pallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [
        StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'Slippers blue 5373'])->id => ['quantity' => 20],
        StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => '5373169'])->id           => ['quantity' => 20],
    ]]);

    $pdf = function (array $pages): string {
        $mpdf = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        foreach ($pages as $lines) {
            $mpdf->AddPage();
            foreach ($lines as $line) {
                $mpdf->WriteHTML("<div>$line</div>");
            }
        }

        return $mpdf->Output('', 'S');
    };
    $slippers = ['Papuče', '5373/MOD2 / Modrá, 38-39', '2 ks'];
    $patches  = ['Náplasti', '5373169', '1ks'];
    $page     = fn (string $title, string $order, array $lines) => [
        "$title č. 1", 'ODBERATEĽ', "Ada Testerová $order", 'Skúšobná 1', '90845 Gbely', 'Slovensko', 'DÁTUM VYSTAVENIA', '21.12.2026',
        'ČÍSLO OBJEDNÁVKY', $order, 'POLOŽKA MNOŽSTVO MJ', ...$lines, 'Doprava zdarma', 'DOPRAVA_ZDARMA', 'Kuriér', 'GLS – test', '1ks', 'Podpis a pečiatka:',
    ];
    $files = fn (array $orders, array $labelled) => [
        ['notes.pdf', $pdf(array_map(fn (string $order) => $page('DODACÍ LIST', $order, $orders[$order]), array_map(strval(...), array_keys($orders))))],
        ['invoices.pdf', $pdf(array_map(fn (string $order) => $page('FAKTÚRA', $order, $orders[$order]), array_map(strval(...), array_keys($orders))))],
        ['labels.pdf', $pdf(array_map(fn (string $order) => ['+421222000000', 'príjemca:', 'Ada +421911000000', "Objednávka $order"], $labelled))],
    ];

    $encode = fn (string $text) => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    $email  = fn (string $id, string $from, string $subject, string $body, array $files, string $signature = 'pass') => Http::response([
        'id'       => $id,
        'threadId' => "t$id",
        'labelIds' => [$id === 'ob1' ? 'SPAM' : 'INBOX'],
        'payload'  => [
            'mimeType' => 'multipart/mixed',
            'headers'  => [
                ['name' => 'From', 'value' => $from],
                ['name' => 'Subject', 'value' => $subject],
                ['name' => 'Authentication-Results', 'value' => "mx.google.com; dkim=$signature header.i=@batches.test header.s=mail header.b=Ab+1; spf=pass smtp.mailfrom=$from"],
            ],
            'parts'    => [
                ['mimeType' => 'text/plain', 'body' => ['data' => $encode($body)]],
                ...array_map(fn (array $file) => ['mimeType' => 'application/octet-stream', 'filename' => $file[0], 'body' => ['size' => strlen($file[1]), 'data' => $encode($file[1])]], $files),
            ],
        ],
    ]);
    $batch = fn (string $id, int $announced, array $files, string $signature = 'pass') => $email($id, 'admin@batches.test', "Objednávka BATCH-$id pre sklad", "Dopravca: GLS – test\n\nZakaznik: Dávka $announced objednávok", $files, $signature);

    $spreadsheet = new Spreadsheet();
    $spreadsheet->getActiveSheet()->fromArray([['', 'Objednávky na storno'], ['', 'Počet objednávok', '=COUNTA(B4:B7)'], ['', 'Číslo objednávky'], ['', '9053730001'], ['', '9053730002'], ['', '9053730003'], ['', '9053730009']]);
    $spreadsheetPath = tempnam(sys_get_temp_dir(), 'storno');
    (new Xlsx($spreadsheet))->save($spreadsheetPath);

    $good = $files(['9053730001' => [...$slippers, ...$patches], '9053730002' => $patches], ['9053730002', '9053730001', '9053730002']);
    Http::fake([
        'oauth2.googleapis.com/token'                           => Http::response(['access_token' => 'at']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob1*'  => $batch('ob1', 2, $good),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob2*'  => $batch('ob2', 3, $files(['9053730002' => $patches, '9053730003' => ['Nové', 'NEW-5373', '1ks'], '9053730004' => ['Papuče', '5373/MOD2 2ks', ...$patches]], ['9053730002', '9053730003', '9053730004'])),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob3*'  => $batch('ob3', 2, $files(['9053730005' => $patches], ['9053730005'])),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob4*'  => $batch('ob4', 1, $files(['9053730005' => $patches], ['9053730006'])),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob5*'  => $batch('ob5', 1, $files(['9053730005' => $patches], ['9053730005']), 'fail'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob6*'  => $email('ob6', 'petra@batches.test', 'Storno', 'Prosím storno', [['storno.xlsx', file_get_contents($spreadsheetPath)]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob8*'  => $email('ob8', 'petra@batches.test', 'Storno', 'Prosím storno', [['storno.xlsx', file_get_contents($spreadsheetPath)]], 'fail'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob9*'  => $batch('ob9', 1, $files(['9053730009' => $patches], ['9053730009'])),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ob7*'  => $batch('ob7', 2, $good),
        'gmail.googleapis.com/gmail/v1/users/me/labels'         => Http::response(['labels' => [['id' => 'LOE', 'name' => 'aiku/email-orders'], ['id' => 'LUN', 'name' => 'aiku/unmatched'], ['id' => 'LIM', 'name' => 'aiku/imported']]]),
        'gmail.googleapis.com/*'                                => Http::response([]),
    ]);
    $returns = fn () => $fulfilmentCustomer->palletReturns()->where('data->order_email->order', 'like', '905373%')->get()->keyBy(fn (PalletReturn $palletReturn) => $palletReturn->data['order_email']['order']);
    $note    = fn (string $id) => ProcessInboundEmail::run($shop, $id)?->chatSession->chatEvents()->where('event_type', ChatEventTypeEnum::INTERNAL_NOTE)->latest('id')->first()?->payload['text'];

    $fulfilmentCustomer->update(['data' => array_merge($data, ['order_email' => ['senders' => ['admin@batches.test']]])]);
    expect($note('ob7'))->toBeNull()
        ->and($returns())->toBeEmpty();

    $fulfilmentCustomer->update(['data' => array_merge($data, [
        'order_batch' => ['senders' => ['admin@batches.test'], 'cancel_senders' => ['petra@batches.test']],
        'pick_notice' => ['aliases' => ['5373/MOD2' => 'Slippers blue 5373']],
    ])]);

    expect(ProcessInboundEmail::run($shop, 'ob1'))->toBeNull()
        ->and(ChatMessage::where('metadata->gmail_message_id', 'ob1')->exists())->toBeFalse()
        ->and($returns())->toHaveCount(2);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'messages/ob1/modify') && in_array('LOE', $request['addLabelIds'] ?? [], true));

    $first = $returns()['9053730001'];
    $texts = fn (PalletReturn $palletReturn) => $palletReturn->attachments->mapWithKeys(fn (Media $media) => [$media->pivot->scope => (new Parser())->parseContent(Storage::disk($media->disk)->get($media->getPathRelativeToRoot()))]);
    expect($returns()->every(fn (PalletReturn $palletReturn) => $palletReturn->state === PalletReturnStateEnum::CONFIRMED && $palletReturn->customer_courier === PalletReturnCourierEnum::GLS && !$palletReturn->is_collection))->toBeTrue()
        ->and($first->items->mapWithKeys(fn (PalletReturnItem $item) => [$item->storedItem->reference => (float) $item->quantity_ordered])->sortKeys()->all())->toBe(['5373169' => 1.0, 'Slippers blue 5373' => 2.0])
        ->and($first->deliveryAddress->only(['address_line_1', 'locality', 'postal_code', 'country_code']))->toBe(['address_line_1' => 'Skúšobná 1', 'locality' => 'Gbely', 'postal_code' => '908 45', 'country_code' => 'SK'])
        ->and($first->data['destination'])->toMatchArray(['contact_name' => 'Ada Testerová 9053730001', 'phone' => '+421911000000']);
    foreach ($returns() as $order => $palletReturn) {
        $other = $order == '9053730001' ? '9053730002' : '9053730001';
        expect($texts($palletReturn)->keys()->sort()->values()->all())->toBe(['Delivery note', 'Invoice', 'Shipping label'])
            ->and($texts($palletReturn)->every(fn ($document) => str_contains($document->getText(), (string) $order) && !str_contains($document->getText(), $other)))->toBeTrue()
            ->and($texts($palletReturn)['Shipping label']->getPages())->toHaveCount($order == '9053730002' ? 2 : 1);
    }

    Cache::forget(ProcessInboundEmail::claimKey('ob1'));
    expect(ProcessInboundEmail::run($shop, 'ob1'))->toBeNull()
        ->and($returns())->toHaveCount(2);

    $settings['gmail']['blocked_senders'] = ['admin@batches.test', 'petra@batches.test'];
    $shop->update(['settings' => $settings]);

    expect($note('ob2'))->toContain('0 of 3 orders')->toContain("9053730002: already on {$returns()['9053730002']->reference} (confirmed)")->toContain('NEW-5373')->toContain('9053730004: its address or its lines could not be read')
        ->and($returns()['9053730003']->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($note('ob3'))->toContain('announces 2 orders and there are 1')
        ->and($note('ob4'))->toContain('could not be matched to one order')
        ->and($note('ob5'))->toContain('could not confirm who sent it')
        ->and($returns()->keys()->map(strval(...))->sort()->values()->all())->toBe(['9053730001', '9053730002', '9053730003']);

    StoreFulfilmentPickingSession::make()->handle($this->warehouse, ['pallet_returns' => [$returns()['9053730002']->id], 'user_id' => $this->adminGuest->getUser()->id]);
    $returns()['9053730003']->update(['state' => PalletReturnStateEnum::PICKING]);
    expect($note('ob8'))->toContain('was not read')
        ->and($returns()['9053730001']->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($note('ob6'))->toContain('1 of the 4 orders')->toContain('9053730002: '.$returns()['9053730002']->reference.' is in a picking session')->toContain('9053730003: '.$returns()['9053730003']->reference.' is already picking')->toContain('9053730009: not among')
        ->and($returns()['9053730001']->state)->toBe(PalletReturnStateEnum::CANCEL)
        ->and($returns()['9053730002']->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($note('ob9'))->toContain('9053730009: the customer had already cancelled it')
        ->and($returns()->has('9053730009'))->toBeFalse();

    unlink($spreadsheetPath);
})->depends('set pallet delivery as booked in');

test('a free text order email is read by AI into one return per email with its labels, and anything unclear stays in the inbox', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();
    config(['services.openrouter.api_key' => 'test-key']);

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data ?? [], ['ai_order_email' => ['senders' => ['orders@hair-oil.test'], 'products' => ['HELP5051-BATANA' => ['batana'], 'HELP5051-CAPS' => ['capsule']]]])]);

    $pallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $batana = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5051-BATANA', 'name' => 'Batana Hair']);
    $caps   = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5051-CAPS', 'name' => 'Shilajit capsules']);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [$batana->id => ['quantity' => 4], $caps->id => ['quantity' => 2]]]);
    $batana->refresh()->update(['state' => StoredItemStateEnum::ACTIVE]);
    $caps->refresh()->update(['state' => StoredItemStateEnum::ACTIVE]);

    $offered = ImportPalletReturnFromAiOrderEmail::offeredStoredItems($fulfilmentCustomer);
    $words   = ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered);
    $answer  = fn (array $changes = []) => array_merge(['kind' => 'consumer_order', 'is_certain' => true, 'stored_item_id' => $batana->id, 'groups' => [['consumers' => 2, 'units_each' => 1]], 'reason' => 'ok'], $changes);
    $groups  = fn (array ...$pairs) => ['groups' => array_map(fn (array $pair) => ['consumers' => $pair[0], 'units_each' => $pair[1]], $pairs)];
    $check   = fn (array $answer, string $subject, string $body, int $pdfs) => ImportPalletReturnFromAiOrderEmail::check($answer, $subject, $body, $pdfs, $offered, $words);
    $body    = "Hi Dear,\n Please ship 1x Batana to all these 2 customers.";
    $subject = '2 x Batana orders Ship';
    $mixed   = "Dear Nick\n\n2x Batana Oil for 1 customer, and 1x Batana Oil each for the other 2\ncustomers.\n\nRegards";
    $gummies = "I am sharing labels for 26 customer orders from that stock:\n   - 24x via DPD\n   - 1x via Royal Mail Collection\n   - 1x via Evri Collection\n\nPlease note: For 25 customers, please send 1x each as mentioned on the\nlabel. For 1 customer, please send 2x.";
    $fba     = "Please proceed with the following instructions:\n\n*Total: 10 Cartons (each contains 72 Units)*\n\n1.* 8 Cartons - WITHOUT Barcode:*\nPack these 8 cartons WITHOUT attaching a barcode sticker.\n\n2. *2 Cartons - WITH Barcode:*\nApply 1 barcode sticker on each unit\n\nAfter packing, send it directly to Amazon FBA via DPD.";
    $carton  = fn (array $changes = []) => array_merge(['kind' => 'carton_shipment', 'is_certain' => true, 'stored_item_id' => $batana->id, 'cartons' => 10, 'units_per_carton' => 72, 'reason' => 'ok'], $changes);

    expect($check($answer(), $subject, $body, 2))->toMatchArray(['kind' => 'consumer_order', 'customer_reference' => '2 individual orders', 'stored_item_id' => $batana->id, 'quantity' => 2.0])
        ->and($check($answer(), $subject, $body, 3))->toBeNull()
        ->and($check($answer(['is_certain' => false]), $subject, $body, 2))->toBeNull()
        ->and($check($answer(['kind' => 'other']), $subject, $body, 2))->toBeNull()
        ->and($check($answer($groups([2, 3])), $subject, $body, 2))->toBeNull()
        ->and($check($answer(['groups' => [['consumers' => 2, 'units_each' => '1']]]), $subject, $body, 2))->toBeNull()
        ->and($check($answer(['stored_item_id' => 999999]), $subject, $body, 2))->toBeNull()
        ->and($check($answer(['stored_item_id' => (string) $batana->id]), $subject, $body, 2))->toBeNull()
        ->and($check($answer($groups([2, 2])), $subject, $body, 2))->toBeNull()
        ->and($check($answer(), 'Batana orders', "Please ship Batana to these customers.\nCall 01234 567 1 or 2", 2))->toBeNull()
        ->and($check($answer(), $subject, 'Please ship 1x Batana and 1x capsules to all these 2 customers.', 2))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::check($answer(), $subject, $body, 2, $offered, [$batana->id => []]))->toBeNull()
        ->and($check($answer($groups([1, 1])), '1 x Batana order', 'Ship 2x Batana to this customer', 1))->toBeNull()
        ->and($check($answer(), $subject, 'Ship x 1,000 Batana to these 2 customers', 2))->toBeNull()
        ->and($check($answer(['stored_item_id' => $caps->id] + $groups([1, 3])), 'FBM Single Customer Capsules Order', 'Need to dispatch 3x shilajit capsules to this customer', 1))->toMatchArray(['customer_reference' => '1 individual order', 'quantity' => 3.0])
        ->and($check($answer($groups([1, 2], [2, 1])), 'Urgent FBM Three Customers batana Orders', $mixed, 3))->toMatchArray(['customer_reference' => '3 individual orders', 'quantity' => 4.0])
        ->and($check($answer($groups([1, 1], [2, 2])), 'Urgent FBM Three Customers batana Orders', $mixed, 3))->toBeNull()
        ->and($check($answer($groups([3, 1])), '3 x Batana orders', 'Ship 2x Batana to 1 customer and 1x to the other 2 customers', 3))->toBeNull()
        ->and($check($answer($groups([25, 1], [1, 2])), 'Please Ship 26x Batana Orders', $gummies, 26)['quantity'])->toBe(27.0)
        ->and($check($answer($groups([25, 2], [1, 1])), 'Please Ship 26x Batana Orders', $gummies, 26))->toBeNull()
        ->and($check($carton(), 'Urgent: New Requirement for France FBA', "Batana Oil.\n$fba", 0))->toMatchArray(['kind' => 'carton_shipment', 'customer_reference' => 'Amazon 10 cartons', 'quantity' => 720.0, 'units_per_carton' => 72])
        ->and($check($carton(['cartons' => 8]), 'France FBA', "Batana Oil.\n$fba", 0))->toBeNull()
        ->and($check($carton(['units_per_carton' => 70]), 'France FBA', "Batana Oil.\n$fba", 0))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::offeredStoredItems($fulfilmentCustomer->replicate()->fill(['data' => ['ai_order_email' => ['senders' => []]]])))->toBe([]);

    $change     = fn (int $from, int $to, string $counts = 'cartons') => ['kind' => 'change', 'is_certain' => true, 'change' => ['from' => $from, 'to' => $to, 'counts' => $counts], 'needs_reply' => false];
    $changeText = 'Instead of 8, please prepare 7 and send 7 cartons without barcode to FBA';
    $cartonData = ['quantity' => 720.0, 'units_per_carton' => 72, 'original_text' => $fba, 'changes' => []];
    expect(ImportPalletReturnFromAiOrderEmail::checkChange($change(8, 7), $changeText, $cartonData))->toBe(648.0)
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(8, 9), $changeText, $cartonData))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(8, 7), $changeText, array_merge($cartonData, ['units_per_carton' => null])))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange(array_merge($change(8, 7), ['needs_reply' => 'no']), $changeText, $cartonData))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(9, 7), 'Instead of 9, please prepare 7 cartons', $cartonData))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(1, 2, 'units'), 'Send 2x instead of 1x', $cartonData))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(8, 7), $changeText, array_merge($cartonData, ['changes' => ['earlier' => ['from_count' => 8, 'needs_reply' => false]]])))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::checkChange($change(8, 7), 'Instead of 8, prepare 7 cartons without barcode and 3 cartons with barcode', $cartonData))->toBeNull()
        ->and($check($carton(['cartons' => 12]), 'France FBA', "Batana Oil.\n12 cartons (each 6 units), 8 cartons without barcode", 0))->toBeNull();

    $mail = fn (array $headers, string $thread = 'm1') => ['id' => 'm1', 'threadId' => $thread, 'payload' => ['headers' => [['name' => 'From', 'value' => 'Shop <shop.orders@gmail.com>'], ...$headers]]];
    $pass = ['name' => 'Authentication-Results', 'value' => 'mx.google.com; dkim=pass header.i=@gmail.com header.s=20230601 header.b=abc; spf=pass (google.com: domain of shop.orders@gmail.com designates 209.85.220.41 as permitted sender) smtp.mailfrom=shop.orders@gmail.com; dmarc=pass (p=NONE sp=QUARANTINE dis=NONE) header.from=gmail.com'];
    expect(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([$pass])))->toBeTrue()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => $pass['value'].';       dara=neutral header.i=@aw-fulfilment.co.uk']])))->toBeTrue()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'mx.google.com; spf=pass smtp.mailfrom="x;dmarc=pass (p=NONE) header.from=gmail.com;dara=neutral header.i=@evil.test"@evil.test']])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isFirstInThread($mail([$pass])))->toBeTrue()
        ->and(ImportPalletReturnFromAiOrderEmail::isFirstInThread($mail([$pass], 'other-thread')))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isFirstInThread($mail([$pass, ['name' => 'In-Reply-To', 'value' => '<x@mail>']])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'mx.google.com; spf=softfail; dmarc=fail']])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'evil.test; dmarc=pass'], $pass])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'mx.google.com; spf=pass (google.com: domain of dmarc=pass@evil.test designates 1.2.3.4 as permitted sender) smtp.mailfrom=dmarc=pass@evil.test; dmarc=fail (p=NONE) header.from=gmail.com']])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'mx.google.com; spf=pass smtp.mailfrom="x;dmarc=pass (p=NONE) header.from=gmail.com"@evil.test']])))->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::isAuthenticated($mail([['name' => 'Authentication-Results', 'value' => 'mx.google.com; dkim=pass; spf=pass; dmarc=pass (p=NONE) header.from=evil.test']])))->toBeFalse();

    $shop     = $fulfilmentCustomer->fulfilment->shop;
    $settings = $shop->settings ?? [];
    $settings['gmail'] = ['email' => 'info@fulfilment.test', 'refresh_token' => Crypt::encryptString('rt'), 'history_id' => '1'];
    $shop->update(['settings' => $settings]);

    $encode  = fn (string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    $file    = fn (string $name, string $content) => ['filename' => $name, 'mimeType' => str_ends_with($name, '.pdf') ? 'application/pdf' : 'application/octet-stream', 'headers' => [], 'body' => ['size' => strlen($content), 'data' => $encode($content)]];
    $message = fn (string $id, string $subject, string $text, array $files = [], string $thread = '', string $dmarc = 'pass') => Http::response([
        'id'       => $id,
        'threadId'     => $thread ?: $id,
        'labelIds'     => ['INBOX'],
        'internalDate' => '1765219588000',
        'payload'      => [
            'mimeType' => 'multipart/mixed',
            'headers'  => [
                ['name' => 'From', 'value' => 'Hair Oil Amazon <orders@hair-oil.test>'],
                ['name' => 'Subject', 'value' => $subject],
                ...($thread ? [['name' => 'In-Reply-To', 'value' => "<$thread@mail>"]] : []),
                ['name' => 'Authentication-Results', 'value' => "mx.google.com; dkim=pass header.i=@hair-oil.test; spf=pass; dmarc=$dmarc (p=NONE) header.from=hair-oil.test; dara=neutral header.i=@aw-fulfilment.test"],
            ],
            'parts'    => [['mimeType' => 'text/plain', 'headers' => [], 'body' => ['data' => $encode($text)]], ...array_map(fn (array $pair) => $file(...$pair), $files)],
        ],
    ]);
    $capsText   = 'Need to dispatch 3x shilajit capsules to this customer';
    $replyText  = "Dear Nick\n\n$changeText.\n\nOn Thu, 27 Nov 2026 at 10:44, Wiofeey wrote:\n> 8 Cartons";

    $tradeText  = "Hi Team\n\nPlease can we send the following:\nOrange Gator Gripz Large x 3 cases\nOrange Gator Gripz Extra Large x 5 cases\nto the following address:\nMills Ltd\nUnit 2\nUxbridge, Hillingdon UB8 2GU\n\nI attach the delivery note. Please let me know the delivery date so I can let the customer know\n\nThanks\nSaiqa\nT: 02082260131";
    $gasketText = "Hi Nick,\n\nCould you please send 5 CARTONS OF RISLONE HEAD GASKET FIX (4111) TO AMAZON.\n\nATTACHED IS AMAZON LABEL AND 20 BAR CODES.\n\nCOULD YOU PLEASE APPLY THE ATTACHED BAR CODES - 1 PER BOTTLE.\n\nThanks.\n\nIlyas Mulla (Mr)\n\nSent: Tuesday, August 25, 2026 at 1:20 PM\n\nFrom: \"AW Fulfilment\" <info@fulfilment.test>\n\nSubject: Re: URGENT AMAZON ORDER TO SEND OUT - 4111\n\nYes, will do. 8 cartons left";
    Http::fake([
        'oauth2.googleapis.com/token'                          => Http::response(['access_token' => 'at']),
        'gmail.googleapis.com/gmail/v1/users/me/messages/er1*' => $message('er1', 'AMAZON ORDER TO SEND OUT - 4111', $gasketText, [['september-amazon.pdf', '%PDF amazon september'], ['september-barcodes.pdf', '%PDF barcodes september']], 'old-4111-thread'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/er2*' => $message('er2', 'AMAZON ORDER TO SEND OUT - 4111', $gasketText, [['october-amazon.pdf', '%PDF amazon october'], ['october-barcodes.pdf', '%PDF barcodes october']], 'old-4111-thread'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/er3*' => $message('er3', 'AMAZON ORDER TO SEND OUT - 4111', $gasketText, [['november-amazon.pdf', '%PDF amazon november'], ['november-barcodes.pdf', '%PDF barcodes november']], 'old-4111-thread'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/er4*' => $message('er4', 'AMAZON ORDER TO SEND OUT - 4111', $gasketText, [['december-amazon.pdf', '%PDF amazon december'], ['december-barcodes.pdf', '%PDF barcodes december']], 'old-4111-thread'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/er5*' => $message('er5', 'AMAZON ORDER TO SEND OUT - 4111', $gasketText, [['january-amazon.pdf', '%PDF amazon january'], ['january-barcodes.pdf', '%PDF barcodes january']], 'old-4111-thread'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai1*' => $message('ai1', $subject, $body, [['label-one.pdf', '%PDF label one'], ['label-two.pdf', '%PDF label two']]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai2*' => $message('ai2', $subject, $body, [['a.pdf', '%PDF same'], ['b.pdf', '%PDF same']]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai4*' => $message('ai4', 'FBM Single Customer Capsules Order', $capsText, [['caps.pdf', '%PDF caps label']]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai5*' => $message('ai5', 'Urgent: New Requirement for France FBA', "Batana Oil.\n$fba", [['cartons.pdf', '%PDF carton labels'], ['packing.xlsx', 'packing list']]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai6*' => $message('ai6', 'Re: Urgent: New Requirement for France FBA', $replyText, [], 'ai5'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai8*' => $message('ai8', 'Re: Urgent: New Requirement for France FBA', $replyText, [], 'ai5'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai3*' => $message('ai3', 'Order', 'Please ship our order'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai7*' => Http::response('', 500),
        'gmail.googleapis.com/gmail/v1/users/me/messages/ai9*' => $message('ai9', $subject, $body, [['label-nine.pdf', '%PDF label nine']], '', 'fail'),
        'gmail.googleapis.com/gmail/v1/users/me/messages/td1*' => $message('td1', 'Mills Ltd order', $tradeText, [['delivery-note-6041.pdf', '%PDF delivery note 6041']]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/td2*' => $message('td2', 'PML Order', "Please send:\nOrange Gator Gripz Large x 20 cases\nto the following address:\nP M L Ltd, Romford RM4 1AA", [['delivery-note-6042.pdf', '%PDF delivery note 6042']]),
        'gmail.googleapis.com/gmail/v1/users/me/labels'        => Http::response(['labels' => [['id' => 'LAO', 'name' => 'aiku/aura-orders'], ['id' => 'LAI', 'name' => 'aiku/email-orders'], ['id' => 'LIM', 'name' => 'aiku/imported'], ['id' => 'LUN', 'name' => 'aiku/unmatched'], ['id' => 'LFI', 'name' => 'aiku/filtered']]]),
        'gmail.googleapis.com/*'                               => Http::response([]),
    ]);

    $held = function (string $id) use ($shop) {
        expect(ProcessInboundEmail::run($shop, $id))->toBeNull()
            ->and(ChatMessage::where('metadata->gmail_message_id', $id)->exists())->toBeFalse();

        return AiOrderEmail::where('gmail_message_id', $id)->sole();
    };
    $user = $this->adminGuest->getUser();

    $first = $held('ai1');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'messages/ai1/modify') && in_array('LAO', $request['addLabelIds'] ?? [], true));
    expect($first->state)->toBe(AiOrderEmail::STATE_WAITING)
        ->and($first->is_first_in_thread)->toBeTrue()
        ->and($first->files)->toHaveCount(2)
        ->and(HasClaudeRoutineWork::run($shop->group, ClaudeRoutineJobEnum::FULFILMENT_ORDER_EMAILS))->toBeTrue();

    Cache::forget(ProcessInboundEmail::claimKey('ai1'));
    expect(ProcessInboundEmail::run($shop, 'ai1'))->toBeNull()
        ->and(ChatMessage::where('metadata->gmail_message_id', 'ai1')->exists())->toBeFalse();

    AikuServer::actingAs($user)->tool(FulfilmentOrderEmailTool::class, ['email' => $first->id] + $answer(['cartons' => '10']))->assertHasErrors();
    expect($first->refresh()->state)->toBe(AiOrderEmail::STATE_WAITING);

    AikuServer::actingAs($user)->tool(FulfilmentOrderEmailTool::class, [])->assertOk()
        ->assertSee(['"email":'.$first->id, 'all these 2 customers', 'label-one.pdf', 'label-two.pdf', 'HELP5051-BATANA', 'HELP5051-CAPS']);

    AikuServer::actingAs($user)->tool(FulfilmentOrderEmailTool::class, ['email' => $first->id] + $answer())->assertOk();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'messages/ai1/modify') && in_array('LAI', $request['addLabelIds'] ?? [], true));

    $palletReturn = $fulfilmentCustomer->palletReturns()->where('data->ai_order_email->gmail_message_id', 'ai1')->sole();
    expect($first->refresh()->state)->toBe(AiOrderEmail::STATE_CREATED)
        ->and($first->pallet_return_id)->toBe($palletReturn->id)
        ->and($palletReturn->customer_reference)->toBe('2 individual orders aih')
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($palletReturn->is_collection)->toBeTrue()
        ->and($palletReturn->customer_notes)->toContain('all these 2 customers')
        ->and((float) $palletReturn->items()->sum('quantity_ordered'))->toBe(2.0)
        ->and($palletReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value)->count())->toBe(2)
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($palletReturn, $user)['email'])->toMatchArray(['from' => 'Hair Oil Amazon <orders@hair-oil.test>', 'subject' => $subject])
        ->and(ImportPalletReturnFromAiOrderEmail::run($first, $answer()))->toMatchArray(['state' => AiOrderEmail::STATE_CREATED])
        ->and($fulfilmentCustomer->palletReturns()->where('data->ai_order_email->gmail_message_id', 'ai1')->count())->toBe(1)
        ->and(ImportPalletReturnFromAiOrderEmail::make()->read($fulfilmentCustomer, 'Re: '.$subject, $body, 2, $answer()))->toBeNull();

    $duplicate = $held('ai2');
    expect(ImportPalletReturnFromAiOrderEmail::run($duplicate, $answer()))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED])
        ->and($duplicate->refresh()->reason)->toContain('resend')
        ->and(ChatMessage::where('metadata->gmail_message_id', 'ai2')->exists())->toBeTrue()
        ->and(ChatMessage::where('metadata->gmail_message_id', 'ai2')->first()->chatSession->chatEvents()->where('event_type', ChatEventTypeEnum::INTERNAL_NOTE->value)->get()->pluck('payload.text')->implode(' '))->toContain('Aura left this order email for you');

    $capsEmail = $held('ai4');
    ImportPalletReturnFromAiOrderEmail::run($capsEmail, $answer(['stored_item_id' => $caps->id] + $groups([1, 3])));
    $waiting = $capsEmail->refresh()->palletReturn;
    expect($waiting->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($waiting->items()->count())->toBe(0)
        ->and($waiting->data['ai_order_email']['waiting_for_stock'])->toBeTrue()
        ->and($waiting->internal_notes)->toContain('Waiting for stock')
        ->and($waiting->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::OTHER->value)->count())->toBe(1)
        ->and(ConfirmAiOrderEmailReturnsWaitingForStock::make()->confirm($waiting))->toBeFalse()
        ->and($waiting->refresh()->state)->toBe(PalletReturnStateEnum::IN_PROCESS);

    $morePallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $morePallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    SyncStoredItemToPallet::make()->action($morePallet, ['stored_item_ids' => [$caps->id => ['quantity' => 5], $batana->id => ['quantity' => 720]]]);
    SaveModelAttachment::make()->action($waiting, ['path' => tap(tempnam(sys_get_temp_dir(), 'note'), fn ($path) => file_put_contents($path, 'staff note')), 'originalName' => 'note.txt', 'scope' => PalletReturnAttachmentScopeEnum::OTHER->value, 'caption' => 'note', 'extension' => 'txt']);

    expect(ConfirmAiOrderEmailReturnsWaitingForStock::run())->toBe(1)
        ->and($waiting->refresh()->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and((float) $waiting->items()->sum('quantity_ordered'))->toBe(3.0)
        ->and($waiting->data['ai_order_email']['waiting_for_stock'])->toBeFalse()
        ->and($waiting->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value)->count())->toBe(1)
        ->and($waiting->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::OTHER->value)->count())->toBe(1);

    $kindsBefore = $fulfilmentCustomer->data;
    $fulfilmentCustomer->update(['data' => array_merge($kindsBefore, ['ai_order_email' => array_merge($kindsBefore['ai_order_email'], ['kinds' => ['consumer_order']])])]);
    $notTheirKind = AiOrderEmail::create(['group_id' => $shop->group_id, 'shop_id' => $shop->id, 'fulfilment_customer_id' => $fulfilmentCustomer->id, 'gmail_message_id' => 'ai-kind', 'gmail_thread_id' => 'ai-kind', 'is_first_in_thread' => true, 'body' => 'Please send 10 cartons of batana to Amazon', 'files' => [], 'state' => AiOrderEmail::STATE_WAITING]);
    expect(ImportPalletReturnFromAiOrderEmail::orderKinds($fulfilmentCustomer))->toBe(['consumer_order'])
        ->and(ImportPalletReturnFromAiOrderEmail::run($notTheirKind, $carton()))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED])
        ->and($notTheirKind->refresh()->reason)->toContain('does not send by email')
        ->and($notTheirKind->pallet_return_id)->toBeNull();
    $fulfilmentCustomer->update(['data' => $kindsBefore]);
    $withKinds = fn (mixed $kinds) => ImportPalletReturnFromAiOrderEmail::orderKinds($fulfilmentCustomer->replicate()->fill(['data' => ['ai_order_email' => ['kinds' => $kinds]]]));
    expect(ImportPalletReturnFromAiOrderEmail::orderKinds($fulfilmentCustomer->refresh()))->toBe(ImportPalletReturnFromAiOrderEmail::DEFAULT_ORDER_KINDS)
        ->and($withKinds([]))->toBe([])
        ->and($withKinds('consumer_order'))->toBe([])
        ->and($withKinds(['Consumer_Order', 'carton_shipment']))->toBe(['carton_shipment']);

    $fbaEmail  = $held('ai5');
    ImportPalletReturnFromAiOrderEmail::run($fbaEmail, $carton());
    $fbaReturn = $fbaEmail->refresh()->palletReturn;
    expect($fbaEmail->state)->toBe(AiOrderEmail::STATE_CREATED)
        ->and($fbaReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($fbaReturn->customer_reference)->toStartWith('Amazon 10 cartons')
        ->and((float) $fbaReturn->items()->sum('quantity_ordered'))->toBe(720.0)
        ->and($fbaReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::OTHER->value)->count())->toBe(2);

    $reply = $held('ai6');
    expect($reply->is_first_in_thread)->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::run($reply, $change(8, 7)))->toMatchArray(['state' => AiOrderEmail::STATE_CHANGED])
        ->and((float) $fbaReturn->refresh()->items()->sum('quantity_ordered'))->toBe(648.0)
        ->and($fbaReturn->data['ai_order_email']['quantity'])->toEqual(648)
        ->and($fbaReturn->internal_notes)->toContain('8 to 7 cartons')
        ->and(ImportPalletReturnFromAiOrderEmail::auraSection($fbaReturn, $user)['changes'][0])->toMatchArray(['from_count' => 8, 'to_count' => 7, 'needs_reply' => false])
        ->and(ImportPalletReturnFromAiOrderEmail::run($held('ai8'), $change(8, 7)))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED])
        ->and((float) $fbaReturn->refresh()->items()->sum('quantity_ordered'))->toBe(648.0);

    expect(ProcessInboundEmail::run($shop, 'ai9'))->toBeInstanceOf(ChatMessage::class)
        ->and(AiOrderEmail::where('gmail_message_id', 'ai9')->exists())->toBeFalse();

    $unreachable = AiOrderEmail::create(['group_id' => $shop->group_id, 'shop_id' => $shop->id, 'fulfilment_customer_id' => $fulfilmentCustomer->id, 'gmail_message_id' => 'ai7', 'gmail_thread_id' => 'ai7', 'is_first_in_thread' => true, 'body' => 'Please ship 1x Batana', 'files' => [], 'state' => AiOrderEmail::STATE_WAITING]);
    expect(fn () => ImportPalletReturnFromAiOrderEmail::run($unreachable, $answer()))->toThrow(Exception::class)
        ->and($unreachable->refresh()->state)->toBe(AiOrderEmail::STATE_WAITING);
    $unreachable->update(['state' => AiOrderEmail::STATE_RELEASED]);

    $stale = AiOrderEmail::create(['group_id' => $shop->group_id, 'shop_id' => $shop->id, 'fulfilment_customer_id' => $fulfilmentCustomer->id, 'gmail_message_id' => 'ai3', 'gmail_thread_id' => 'ai3', 'is_first_in_thread' => true, 'body' => 'Please ship our order', 'files' => [], 'state' => AiOrderEmail::STATE_WAITING]);
    $stale->forceFill(['created_at' => now()->subMinutes(ConfirmAiOrderEmailReturnsWaitingForStock::READ_WITHIN_MINUTES + 5)])->save();
    ConfirmAiOrderEmailReturnsWaitingForStock::run();
    expect($stale->refresh()->state)->toBe(AiOrderEmail::STATE_RELEASED)
        ->and($stale->reason)->toContain('within an hour')
        ->and(ChatMessage::where('metadata->gmail_message_id', 'ai3')->exists())->toBeTrue()
        ->and(HasClaudeRoutineWork::run($shop->group, ClaudeRoutineJobEnum::FULFILMENT_ORDER_EMAILS))->toBeFalse();

    $gasket = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5051-GASKET', 'name' => 'head gasket fix']);
    SyncStoredItemToPallet::make()->action($morePallet, ['stored_item_ids' => [$caps->id => ['quantity' => 5], $batana->id => ['quantity' => 720], $gasket->id => ['quantity' => 12]]]);
    $gasket->refresh()->update(['state' => StoredItemStateEnum::ACTIVE]);
    SetStoredItemQuantityFromPalletStoreItems::run($gasket);
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data, ['ai_order_email' => array_merge($fulfilmentCustomer->data['ai_order_email'], ['products' => [
        'HELP5051-BATANA' => ['batana'],
        'HELP5051-CAPS'   => ['capsule'],
        'HELP5051-GASKET' => ['words' => ['head gasket fix'], 'counted_in' => 'cartons'],
    ]])])]);

    $gasketAnswer = ['kind' => 'carton_shipment', 'is_certain' => true, 'stored_item_id' => $gasket->id, 'cartons' => 5, 'reason' => 'ok'];
    $offered      = ImportPalletReturnFromAiOrderEmail::offeredStoredItems($fulfilmentCustomer->refresh());
    expect(ImportPalletReturnFromAiOrderEmail::withoutQuotedText($gasketText))->not->toContain('8 cartons left')->toContain('5 CARTONS')
        ->and(ImportPalletReturnFromAiOrderEmail::countedInCartons($fulfilmentCustomer, $offered)[$gasket->id])->toBeTrue()
        ->and(ImportPalletReturnFromAiOrderEmail::check($gasketAnswer, 'AMAZON ORDER TO SEND OUT - 4111', ImportPalletReturnFromAiOrderEmail::withoutQuotedText($gasketText), 2, $offered, ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered), ImportPalletReturnFromAiOrderEmail::countedInCartons($fulfilmentCustomer, $offered)))->toMatchArray(['quantity' => 5.0, 'units_per_carton' => 1])
        ->and(ImportPalletReturnFromAiOrderEmail::check($gasketAnswer, 'AMAZON ORDER TO SEND OUT - 4111', ImportPalletReturnFromAiOrderEmail::withoutQuotedText($gasketText), 2, $offered, ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered)))->toBeNull();

    $replyOrder = fn (string $id) => AiOrderEmail::create(['group_id' => $shop->group_id, 'shop_id' => $shop->id, 'fulfilment_customer_id' => $fulfilmentCustomer->id, 'gmail_message_id' => $id, 'gmail_thread_id' => 'old-4111-thread', 'is_first_in_thread' => false, 'subject' => 'AMAZON ORDER TO SEND OUT - 4111', 'body' => $gasketText, 'files' => [], 'state' => AiOrderEmail::STATE_WAITING]);
    $september = $replyOrder('er1');
    $october   = $replyOrder('er2');
    expect(ImportPalletReturnFromAiOrderEmail::run($september, $gasketAnswer))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED])
        ->and($september->refresh()->reason)->toContain('wrote again')
        ->and(ImportPalletReturnFromAiOrderEmail::run($october, $gasketAnswer))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED]);
    AiOrderEmail::whereIn('id', [$september->id, $october->id])->update(['created_at' => now()->subDays(8)]);

    $november = $replyOrder('er3');
    expect(ImportPalletReturnFromAiOrderEmail::run($november, array_merge($gasketAnswer, ['needs_reply' => true])))->toMatchArray(['state' => AiOrderEmail::STATE_CREATED])
        ->and((float) $november->refresh()->palletReturn->items()->sum('quantity_ordered'))->toBe(5.0)
        ->and($november->palletReturn->customer_notes)->not->toContain('8 cartons left')
        ->and($november->reason)->toContain('also asks something')
        ->and(ChatMessage::where('metadata->gmail_message_id', 'er3')->exists())->toBeTrue();

    $december = $replyOrder('er4');
    expect(ImportPalletReturnFromAiOrderEmail::run($december, $gasketAnswer))->toMatchArray(['state' => AiOrderEmail::STATE_RELEASED])
        ->and($december->refresh()->reason)->toContain('still open');
    $december->update(['created_at' => now()->subDays(8)]);

    $november->palletReturn->update(['state' => PalletReturnStateEnum::DISPATCHED]);
    $january = $replyOrder('er5');
    $january->update(['subject' => 'Re: AMAZON ORDER TO SEND OUT - 4111']);
    expect(ImportPalletReturnFromAiOrderEmail::run($january, $gasketAnswer))->toMatchArray(['state' => AiOrderEmail::STATE_CREATED])
        ->and($january->refresh()->pallet_return_id)->not->toBe($november->pallet_return_id)
        ->and(ChatMessage::where('metadata->gmail_message_id', 'er5')->exists())->toBeFalse()
        ->and(ImportPalletReturnFromAiOrderEmail::check($gasketAnswer, null, "Please send 5 cartons of head gasket fix, 6 units only", 2, $offered, ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered), ImportPalletReturnFromAiOrderEmail::countedInCartons($fulfilmentCustomer, $offered)))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::withoutQuotedText("Hi,\nsend 5 cartons\n\n*From:* AW <a@b>\n*Sent:* Monday\n*To:* x\nold 8 cartons"))->toBe("Hi,\nsend 5 cartons")
        ->and(ImportPalletReturnFromAiOrderEmail::withoutQuotedText("Hallo,\n3 cartons\n\nVon: AW\nGesendet: Montag\nAn: x\nalt 9 cartons"))->toBe("Hallo,\n3 cartons")
        ->and(ImportPalletReturnFromAiOrderEmail::withoutQuotedText("Date: asap please\nAlso 3 cartons of Y\nThanks"))->toContain('3 cartons of Y')
        ->and(ImportPalletReturnFromAiOrderEmail::withoutQuotedText("Product: gasket\nQuantity: 5 cartons\nTo: Amazon FBA UK\nDate: 12 Dec\nAlso 2 cartons of Y"))->toContain('2 cartons of Y')
        ->and(ImportPalletReturnFromAiOrderEmail::withoutQuotedText("Danke\n\nAm Di., 25. Aug. 2026 um 13:20 Uhr schrieb AW <a@b>:\n5 cartons"))->toBe('Danke')
        ->and(ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer->replicate()->fill(['data' => ['ai_order_email' => ['products' => ['HELP5051-GASKET' => ['counted_in' => 'cartons']]]]]), [$gasket->id => $gasket])[$gasket->id])->toBe([]);

    $digitsReturn = $november->palletReturn;
    $digitsReturn->update(['data' => array_merge($digitsReturn->data, ['ai_order_email' => array_merge($digitsReturn->data['ai_order_email'], ['changes' => ['1934567890123456' => ['from_count' => 5, 'to_count' => 4, 'needs_reply' => false]]])])]);
    expect(ImportPalletReturnFromAiOrderEmail::returnChangedBy('1934567890123456')?->id)->toBe($digitsReturn->id)
        ->and(ImportPalletReturnFromAiOrderEmail::returnChangedBy('1934567890123457'))->toBeNull();

    $returnsBefore = $fulfilmentCustomer->palletReturns()->count();
    post(route('grp.models.fulfilment-customer.pallet-return-stored-items.store', [$fulfilmentCustomer->id]), [])->assertSessionHasErrors('manual_reason');
    post(route('grp.models.fulfilment-customer.pallet-return-stored-items.store', [$fulfilmentCustomer->id]), ['manual_reason' => 'short'])->assertSessionHasErrors('manual_reason');
    expect($fulfilmentCustomer->palletReturns()->count())->toBe($returnsBefore)
        ->and(ImportPalletReturnFromAiOrderEmail::manualReturnConfirmation($fulfilmentCustomer)['field'])->toBe('manual_reason')
        ->and(ImportPalletReturnFromAiOrderEmail::manualReturnConfirmation($fulfilmentCustomer->fulfilment))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::isSwitchedOn($fulfilmentCustomer->replicate()->fill(['data' => ['order_email' => ['senders' => ['orders@example.com']]]])))->toBeTrue()
        ->and(ImportPalletReturnFromAiOrderEmail::isSwitchedOn($fulfilmentCustomer->replicate()->fill(['data' => []])))->toBeFalse();

    post(route('grp.models.fulfilment-customer.pallet-return-stored-items.store', [$fulfilmentCustomer->id]), ['manual_reason' => 'The customer phoned this order in'])->assertSessionHasNoErrors();
    $byHand = $fulfilmentCustomer->palletReturns()->latest('id')->first();
    expect($fulfilmentCustomer->palletReturns()->count())->toBe($returnsBefore + 1)
        ->and($byHand->internal_notes)->toContain('The customer phoned this order in')
        ->and($byHand->data['manual_reason']['reason'])->toBe('The customer phoned this order in');

    $tradePallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $tradePallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $large = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'TG-ORG-L', 'name' => 'Orange Gator Gripz Large']);
    $extra = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'TG-ORG-XL', 'name' => 'Orange Gator Gripz XL']);
    SyncStoredItemToPallet::make()->action($tradePallet, ['stored_item_ids' => [$large->id => ['quantity' => 100], $extra->id => ['quantity' => 100]]]);
    $large->refresh()->update(['state' => StoredItemStateEnum::ACTIVE]);
    $extra->refresh()->update(['state' => StoredItemStateEnum::ACTIVE]);
    $aiOrderEmail = $fulfilmentCustomer->refresh()->data['ai_order_email'];
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data, ['ai_order_email' => array_merge($aiOrderEmail, [
        'products' => $aiOrderEmail['products'] + [
            'TG-ORG-L'  => ['words' => ['orange gator gripz large', 'gator gripz orange large'], 'units_per_case' => 10],
            'TG-ORG-XL' => ['words' => ['orange gator gripz xl', 'orange gator gripz extra large'], 'units_per_case' => 10],
        ],
    ])])]);

    $offered    = ImportPalletReturnFromAiOrderEmail::offeredStoredItems($fulfilmentCustomer);
    $tradeCheck = fn (array $lines, string $text, array $changes = [], ?array $perCase = null) => ImportPalletReturnFromAiOrderEmail::check(array_merge(['kind' => 'trade_delivery', 'is_certain' => true, 'lines' => array_map(fn (int $id, int $cases) => ['stored_item_id' => $id, 'cases' => $cases], array_keys($lines), $lines), 'reason' => 'ok'], $changes), 'Mills Ltd order', $text, 1, $offered, ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered), [], $perCase ?? ImportPalletReturnFromAiOrderEmail::unitsPerCase($fulfilmentCustomer, $offered));
    $twoPlaces  = "Please send:\nOrange Gator Gripz Large x 6 cases\nto the following address:\nHamza Khan, HP13 6AQ\nPlease can you also send:\nOrange Gator Gripz XL x 1 case\nto the following address:\nBlackstone Motors, NW10 6RA";
    expect($tradeCheck([$large->id => 3, $extra->id => 5], $tradeText))->toMatchArray(['kind' => 'trade_delivery', 'quantity' => 80.0, 'customer_reference' => 'Mills Ltd order', 'lines' => [['stored_item_id' => $large->id, 'quantity' => 30.0], ['stored_item_id' => $extra->id, 'quantity' => 50.0]]])
        ->and($tradeCheck([$large->id => 3, $extra->id => 4], $tradeText))->toBeNull()
        ->and($tradeCheck([$large->id => 3], $tradeText))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], $tradeText, ['is_certain' => false]))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], $tradeText, [], [$large->id => 10, $extra->id => null]))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], str_replace('to the following address:', 'to us:', $tradeText)))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], str_replace('Thanks', 'Can we please send 20 CDUs complete sets?', $tradeText)))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], str_replace('Large x 3 cases', 'Large x 3', $tradeText)))->toBeNull()
        ->and($tradeCheck([$large->id => 6, $extra->id => 1], $twoPlaces))->toBeNull()
        ->and($tradeCheck([$large->id => 5], "Please send:\nBlack Gator Gripz Large x 5 cases\nto the following address:\nEurocell, DE55 2DT"))->toBeNull()
        ->and($tradeCheck([$large->id => 60], "Please send:\n60 cases of Orange gator Gripz Large (1 pallet)\nto the following address:\nP M L Ltd, 158 Ongar Road, RM4 1AA\nT: 01708-688-222"))->toMatchArray(['quantity' => 600.0]);
    $withExtra = fn (string $goods, string $where = 'Orange Gator Gripz Extra Large x 5 cases') => str_replace($where, $where."\n".$goods, $tradeText);
    foreach (['Boa Lite - 5 pairs', 'Boa Lite: 5 cartons', '2 pallets of Boa Lite', 'Boa Lite 5', 'Boa Lite ×5', "Boa Lite x\u{00A0}5", 'Boa Lite x five cases'] as $goods) {
        expect($tradeCheck([$large->id => 3, $extra->id => 5], $withExtra($goods)))->toBeNull();
    }
    foreach (['Orange Gator Gripz Large x 3 cases + 2 boxes Boa Lite', 'Orange Gator Gripz Large and Boa Lite x 3 cases', 'Orange Gator Gripz Large x 2 x 3 cases'] as $line) {
        expect($tradeCheck([$large->id => 3, $extra->id => 5], str_replace('Orange Gator Gripz Large x 3 cases', $line, $tradeText)))->toBeNull();
    }
    expect($tradeCheck([$large->id => 3, $extra->id => 5], $withExtra("Also deliver to our Leeds branch:\n2 cases of Boa Lite", 'Uxbridge, Hillingdon UB8 2GU')))->toBeNull()
        ->and($tradeCheck([$large->id => 3, $extra->id => 5], $withExtra('Orange Gator Gripz Large x 1 case', 'Uxbridge, Hillingdon UB8 2GU')))->toBeNull()
        ->and(ImportPalletReturnFromAiOrderEmail::check(['kind' => 'trade_delivery', 'is_certain' => true, 'lines' => [['stored_item_id' => $large->id, 'cases' => 3], ['stored_item_id' => $extra->id, 'cases' => 5]]], 'Order 10522', $tradeText, 1, $offered, ImportPalletReturnFromAiOrderEmail::productKeywords($fulfilmentCustomer, $offered), [], ImportPalletReturnFromAiOrderEmail::unitsPerCase($fulfilmentCustomer, $offered))['customer_reference'])->toBe('Order');

    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data, ['ai_order_email' => array_merge($fulfilmentCustomer->data['ai_order_email'], ['kinds' => ['consumer_order', 'carton_shipment']])])]);
    $notTrade = $held('td1');
    expect(ImportPalletReturnFromAiOrderEmail::run($notTrade, ['kind' => 'trade_delivery', 'is_certain' => true, 'lines' => [['stored_item_id' => $large->id, 'cases' => 3], ['stored_item_id' => $extra->id, 'cases' => 5]], 'needs_reply' => true, 'reason' => 'ok'])['state'])->toBe(AiOrderEmail::STATE_RELEASED)
        ->and($notTrade->refresh()->reason)->toContain('trade delivery');
    $notTrade->delete();
    ChatMessage::where('metadata->gmail_message_id', 'td1')->delete();

    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data, ['ai_order_email' => array_merge($fulfilmentCustomer->data['ai_order_email'], ['kinds' => ['trade_delivery']])])]);
    Cache::forget(ProcessInboundEmail::claimKey('td1'));
    $trade = $held('td1');
    AikuServer::actingAs($user)->tool(FulfilmentOrderEmailTool::class, [])->assertOk()->assertSee(['"units_per_case":10', 'trade_delivery']);
    AikuServer::actingAs($user)->tool(FulfilmentOrderEmailTool::class, ['email' => $trade->id, 'kind' => 'trade_delivery', 'is_certain' => true, 'lines' => [['stored_item_id' => $large->id, 'cases' => 3], ['stored_item_id' => $extra->id, 'cases' => 5]], 'needs_reply' => false, 'reason' => 'Two products in cases to Mills Ltd'])->assertOk();
    $tradeReturn = $trade->refresh()->palletReturn;
    expect($trade->state)->toBe(AiOrderEmail::STATE_CREATED)
        ->and($tradeReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($tradeReturn->items()->where('stored_item_id', $large->id)->sum('quantity_ordered'))->toEqual(30)
        ->and($tradeReturn->items()->where('stored_item_id', $extra->id)->sum('quantity_ordered'))->toEqual(50)
        ->and($tradeReturn->customer_reference)->toStartWith('Mills Ltd order ')
        ->and($tradeReturn->data['ai_order_email']['kind'])->toBe('trade_delivery')
        ->and($tradeReturn->data['ai_order_email']['waiting_for_stock'])->toBeFalse()
        ->and($tradeReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::OTHER->value)->count())->toBe(1)
        ->and($trade->reason)->toContain('book the delivery')
        ->and(ChatMessage::where('metadata->gmail_message_id', 'td1')->exists())->toBeTrue();

    $short = $held('td2');
    ImportPalletReturnFromAiOrderEmail::run($short, ['kind' => 'trade_delivery', 'is_certain' => true, 'lines' => [['stored_item_id' => $large->id, 'cases' => 20]], 'needs_reply' => false, 'reason' => 'ok']);
    expect($short->refresh()->state)->toBe(AiOrderEmail::STATE_CREATED)
        ->and($short->reason)->toContain('draft')
        ->and($short->palletReturn->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($short->palletReturn->data['ai_order_email']['waiting_for_stock'])->toBeFalse()
        ->and((float) $short->palletReturn->items()->sum('quantity_ordered'))->toBe(0.0)
        ->and($short->palletReturn->internal_notes)->toContain('TG-ORG-L 200')
        ->and(ChatMessage::where('metadata->gmail_message_id', 'td2')->exists())->toBeTrue();
})->depends('set pallet delivery as booked in');

test('a portal upload of orders is checked line by line and only orders without problems are created', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $stock = [];
    foreach (['HELP5052-CAP', 'HELP5052-HAT'] as $reference) {
        $stock[StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => $reference])->id] = ['quantity' => 5];
    }
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => $stock]);

    $csv  = "order,sku,quantity,name,address,postcode,notes\n"
        ."U5052,help5052-cap,2,Jo Example,1 Example Street,EX1 1AA,Gift wrap\n"
        ."U5052,HELP5052-HAT,1,,,,\n"
        ."U5053,NOT-OURS,1,Al Other,2 Other Road,OT2 2BB,\n"
        ."U5054,HELP5052-HAT,9,Max Many,3 Many Lane,MA3 3CC,\n";
    $file = fn () => UploadedFile::fake()->createWithContent('orders.csv', $csv);

    $before  = $fulfilmentCustomer->palletReturns()->count();
    $preview = UploadRetinaFulfilmentOrders::make()->action($fulfilmentCustomer, $file(), false);

    expect(collect($preview['orders'])->pluck('order')->all())->toBe(['U5052', 'U5053', 'U5054'])
        ->and($preview['orders'][0]['problems'])->toBe([])
        ->and($preview['orders'][0]['items'])->toHaveCount(2)
        ->and($preview['orders'][1]['problems'][0])->toContain('NOT-OURS')
        ->and($preview['orders'][2]['problems'][0])->toContain('Not enough HELP5052-HAT')
        ->and($preview['created'])->toBe([])
        ->and($fulfilmentCustomer->palletReturns()->count())->toBe($before);

    $result       = UploadRetinaFulfilmentOrders::make()->action($fulfilmentCustomer, $file(), true);
    $palletReturn = $fulfilmentCustomer->palletReturns()->where('customer_reference', 'U5052 example')->sole();

    expect($result['created'])->toBe([$palletReturn->reference])
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($palletReturn->customer_notes)->toContain('EX1 1AA')
        ->and((float) $palletReturn->items()->sum('quantity_ordered'))->toBe(3.0)
        ->and($fulfilmentCustomer->palletReturns()->count())->toBe($before + 1)
        ->and($result['orders'][0]['created'])->toBe($palletReturn->reference)
        ->and($result['orders'][1]['created'])->toBeNull()
        ->and(UploadRetinaFulfilmentOrders::make()->action($fulfilmentCustomer, $file(), true)['orders'][0]['problems'])->toBe(["Already in your orders: $palletReturn->reference"]);
})->depends('set pallet delivery as booked in');

test('a portal upload recognises an order already entered however it is written, and creates the other orders of the file', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $storedItem = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5052-BAG']);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => 6]]]);

    $upload = function (array $lines, bool $confirm = true) use ($fulfilmentCustomer) {
        $csv = "order,sku,quantity,name\n".implode("\n", array_map(fn (array $line) => "$line[0],HELP5052-BAG,$line[1],$line[2]", $lines))."\n";

        return UploadRetinaFulfilmentOrders::make()->action($fulfilmentCustomer, UploadedFile::fake()->createWithContent('orders.csv', $csv), $confirm);
    };
    $already = fn (string $reference) => ["Already in your orders: $reference"];
    $before  = $fulfilmentCustomer->palletReturns()->count();

    $first = $upload([['PO 905201', 3, 'Jo Example']])['created'][0];

    expect($upload([['PO 905201', 3, 'Jo Example']], false)['orders'][0]['problems'])->toBe($already($first))
        ->and($upload([['po  905201', 1, 'Jo Example-Smith']])['orders'][0]['problems'])->toBe($already($first))
        ->and($fulfilmentCustomer->palletReturns()->count())->toBe($before + 1);

    $mixed = $upload([['PO 905202', 1, 'Al Other'], ['PO 905201', 3, 'Jo Example'], ['PO 905203', 9, 'Max Many'], ['PO 905204', 2, 'Di Last']]);

    expect(array_map(fn (array $order) => $order['created'] !== null, $mixed['orders']))->toBe([true, false, false, true])
        ->and($mixed['created'])->toHaveCount(2)
        ->and($mixed['orders'][1]['problems'])->toBe($already($first))
        ->and($mixed['orders'][2]['problems'])->toBe(['Not enough HELP5052-BAG in stock for this order'])
        ->and($fulfilmentCustomer->palletReturns()->count())->toBe($before + 3);

    $byHand = $fulfilmentCustomer->palletReturns()->where('reference', $first)->sole();
    UpdatePalletReturn::make()->action($byHand, ['customer_reference' => 'Claire 905209']);

    expect($upload([['905209', 1, 'Claire Sims']], false)['orders'][0]['problems'])->toBe($already($first))
        ->and($upload([['PO 905201', 1, 'Jo Example']], false)['orders'][0]['problems'])->toBe($already($first));
})->depends('set pallet delivery as booked in');

test('a portal upload says which order failed and still creates the ones after it', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);
    $storedItem = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'HELP5052-TIE']);
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => 5]]]);

    $csv    = "order,sku,quantity,name\n905301,HELP5052-TIE,1,Jo Smith\n905301 smith,HELP5052-TIE,1,\n905302,HELP5052-TIE,1,Al Other\n";
    $before = $fulfilmentCustomer->palletReturns()->count();
    $result = UploadRetinaFulfilmentOrders::make()->action($fulfilmentCustomer, UploadedFile::fake()->createWithContent('orders.csv', $csv), true);

    expect(array_map(fn (array $order) => $order['created'] !== null, $result['orders']))->toBe([true, false, true])
        ->and($result['orders'][1]['problems'])->toHaveCount(1)
        ->and($result['created'])->toHaveCount(2)
        ->and($fulfilmentCustomer->palletReturns()->count())->toBe($before + 2);
})->depends('set pallet delivery as booked in');

test('staff switch orders by email on and off for a fulfilment customer from its edit page', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $fulfilmentCustomer->update(['data' => array_merge($fulfilmentCustomer->data ?? [], ['pick_notice' => ['senders' => ['old@notices.test'], 'aliases' => ['A-2' => 'A']]])]);

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['order_email_senders' => 'Orders@Brand.test, second@brand.test', 'pick_notice_senders' => 'notices@brand.test']);
    $fulfilmentCustomer->refresh();

    expect(Arr::get($fulfilmentCustomer->data, 'order_email.senders'))->toBe(['orders@brand.test', 'second@brand.test'])
        ->and(Arr::get($fulfilmentCustomer->data, 'pick_notice.senders'))->toBe(['notices@brand.test'])
        ->and(Arr::get($fulfilmentCustomer->data, 'pick_notice.aliases'))->toBe(['A-2' => 'A'])
        ->and(ImportPalletReturnFromOrderEmail::fulfilmentCustomerForSender($fulfilmentCustomer->fulfilment->shop, 'second@brand.test')->id)->toBe($fulfilmentCustomer->id)
        ->and(fn () => UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['order_email_senders' => 'not an email']))->toThrow(ValidationException::class);

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer->refresh(), ['order_email_senders' => '']);
    expect(ImportPalletReturnFromOrderEmail::fulfilmentCustomerForSender($fulfilmentCustomer->fulfilment->shop, 'second@brand.test'))->toBeNull()
        ->and(Arr::get($fulfilmentCustomer->refresh()->data, 'pick_notice.senders'))->toBe(['notices@brand.test']);
})->depends('set pallet delivery as booked in');

test('staff set and clear the customer own royal mail click and drop account one field at a time, the key kept encrypted and never sent with the customer', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['click_and_drop_service_code' => 'tpn24']);
    expect($fulfilmentCustomer->refresh()->clickAndDropAccount())->toBeNull();

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['click_and_drop_api_key' => ' cd-key ']);
    $fulfilmentCustomer->refresh();

    expect($fulfilmentCustomer->clickAndDropAccount())->toBe(['api_key' => 'cd-key', 'service_code' => 'TPN24', 'shipping_account_name' => null])
        ->and(json_encode($fulfilmentCustomer->data))->not->toContain('cd-key')->not->toContain('api_key')
        ->and($fulfilmentCustomer->toArray())->not->toHaveKey('click_and_drop_api_key')
        ->and($fulfilmentCustomer->getRawOriginal('click_and_drop_api_key'))->not->toContain('cd-key');

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['click_and_drop_api_key' => '', 'click_and_drop_shipping_account_name' => 'Main']);
    expect($fulfilmentCustomer->refresh()->clickAndDropAccount())->toBe(['api_key' => 'cd-key', 'service_code' => 'TPN24', 'shipping_account_name' => 'Main']);

    UpdateFulfilmentCustomer::make()->action($fulfilmentCustomer, ['click_and_drop_service_code' => '']);
    expect($fulfilmentCustomer->refresh()->clickAndDropAccount())->toBeNull()
        ->and($fulfilmentCustomer->getRawOriginal('click_and_drop_api_key'))->toBeNull();
})->depends('set pallet delivery as booked in');

test('a pick notice is read whatever the form of its order numbers, and one without orders is not mail for a person', function () {
    $html = str_replace(['#90960', '#90976'], ['433318', 'ORD1003261'], file_get_contents(base_path('tests/fixtures/pick-notice.html')));

    expect(array_column(ImportPalletReturnsFromPickNotice::parse($html), 'order'))->toBe(['433318', 'ORD1003261', '90998'])
        ->and(ImportPalletReturnsFromPickNotice::parse('<h1>Sheffield Pick Notice</h1><p>No orders currently require picking</p>'))->toBe([])
        ->and(ImportPalletReturnsFromPickNotice::parse('<p>No orders currently require picking</p><p>2 orders to pick</p>'))->toBeNull();
});

test('a fulfilment Shopify order takes the size ordered, and waits for a person when the size is not linked to one SKU', function (PalletDelivery $palletDelivery) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $shopifyUser        = StoreShopifyUser::make()->handle($fulfilmentCustomer->customer, ['name' => 'ini-632-gloves'])->refresh();
    $pallet             = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pallet->update(['state' => PalletStateEnum::STORING, 'status' => PalletStatusEnum::STORING]);

    $stock = [];
    foreach (['M' => 1, 'XL' => 2] as $size => $variant) {
        $storedItem             = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => "INI632-$size"]);
        $stock[$storedItem->id] = ['quantity' => 20];
        StorePortfolio::make()->action($shopifyUser->customerSalesChannel, $storedItem, [])->update([
            'platform_product_id'         => 'gid://shopify/Product/632',
            'platform_product_variant_id' => "gid://shopify/ProductVariant/632$variant",
        ]);
    }
    SyncStoredItemToPallet::make()->action($pallet, ['stored_item_ids' => $stock]);

    $import = function (string $orderId, string $variantId, string $productId = 'gid://shopify/Product/632', array $extra = []) use ($shopifyUser): ?PalletReturn {
        StoreFulfilmentOrderFromShopify::run($shopifyUser, [
            'id'               => $orderId,
            'created_at'       => now()->toIso8601String(),
            'customer'         => ['id' => 'gid://shopify/Customer/632', 'firstName' => 'Ada', 'lastName' => 'Glove', 'email' => 'ada@example.test'],
            'shipping_address' => ['address1' => '1 Road', 'city' => 'London', 'zip' => 'N1 1AA', 'countryCode' => 'GB'],
            'line_items'       => array_map(fn (int $quantity) => ['sku' => 'GLOVE', 'quantity' => $quantity, 'product_id' => $productId, 'product_variant_id' => $variantId], [3, 2]),
            ...$extra,
        ]);

        return PalletReturn::where('platform_order_id', $orderId)->first();
    };

    StorePortfolio::make()->action($shopifyUser->customerSalesChannel, StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'INI632-UNLINKED']), [])->update(['platform_product_id' => 'gid://shopify/Product/632']);

    $extraLarge = $import('gid://shopify/FulfillmentOrder/6321', 'gid://shopify/ProductVariant/6322');
    $unknown    = $import('gid://shopify/FulfillmentOrder/6322', 'gid://shopify/ProductVariant/6329');

    expect($extraLarge->storedItems()->pluck('reference')->all())->toBe(['INI632-XL'])
        ->and($extraLarge->state)->toBe(PalletReturnStateEnum::CONFIRMED)
        ->and($unknown->storedItems()->count())->toBe(0)
        ->and($unknown->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($unknown->internal_notes)->toContain('GLOVE x 3')
        ->and((float) PalletReturnItem::where('pallet_return_id', $extraLarge->id)->sum('quantity_ordered'))->toBe(5.0);

    $unlinked = $import('gid://shopify/FulfillmentOrder/6323', 'gid://shopify/ProductVariant/1', 'gid://shopify/Product/633');
    expect($unlinked->state)->toBe(PalletReturnStateEnum::IN_PROCESS)
        ->and($unlinked->internal_notes)->toContain('GLOVE x 2')
        ->and($import('gid://shopify/FulfillmentOrder/6324', 'gid://shopify/ProductVariant/1', 'gid://shopify/Product/633', ['declined_reason' => 'no']))->toBeNull()
        ->and($import('gid://shopify/FulfillmentOrder/6325', 'gid://shopify/ProductVariant/6322', extra: ['declined_reason' => 'no']))->toBeNull();

    expect($import('gid://shopify/FulfillmentOrder/6327', '')->storedItems()->count())->toBe(0);

    $unknown->delete();
    expect($import('gid://shopify/FulfillmentOrder/6322', 'gid://shopify/ProductVariant/6329'))->toBeNull();

    $medium = $shopifyUser->customerSalesChannel->portfolios()->where('platform_product_variant_id', 'gid://shopify/ProductVariant/6321')->firstOrFail();
    $medium->update(['sku' => 'INI632-S']);
    $split  = fn () => SplitShopifyFulfillmentRequest::run($shopifyUser->refresh(), [
        'id'          => 'gid://shopify/FulfillmentOrder/6326',
        'destination' => ['countryCode' => 'GB'],
        'lineItems'   => ['edges' => [['node' => [
            'id'                => 'gid://shopify/FulfillmentOrderLineItem/1',
            'sku'               => 'INI632-S',
            'remainingQuantity' => 1,
            'lineItem'          => ['product' => ['id' => 'gid://shopify/Product/632'], 'variant' => ['id' => 'gid://shopify/ProductVariant/6329']],
        ]]]],
    ]);

    expect($shopifyUser->customer->is_fulfilment)->toBeTrue()
        ->and($split())->not->toHaveKey('error')
        ->and($medium->refresh()->platform_product_variant_id)->toBe('gid://shopify/ProductVariant/6321');
})->depends('set pallet delivery as booked in');

test('stored item reserved by an open return cannot be over-allocated to another return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $reservedItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail();
    $palletStoredItem = $reservedItem->palletStoredItem;
    $quantityInPallet = (float) $palletStoredItem->quantity;
    $quantityReserved = (float) $reservedItem->quantity_ordered;
    $quantityFree     = $quantityInPallet - $quantityReserved;

    expect($quantityReserved)->toBeGreaterThan(0)
        ->and($quantityFree)->toBeGreaterThan(0);

    $otherPalletReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );

    expect($palletStoredItem->getQuantityReservedInOtherReturns($otherPalletReturn->id))->toBe($quantityReserved)
        ->and($palletStoredItem->getQuantityReservedInOtherReturns($palletReturn->id))->toBe(0.0)
        ->and($palletStoredItem->getMaxQuantityForReturn($otherPalletReturn))->toBe($quantityFree)
        ->and($palletStoredItem->getMaxQuantityForReturn($palletReturn))->toBe($quantityInPallet)
        ->and(fn () => AttachStoredItemToReturn::make()->action($otherPalletReturn, $palletStoredItem, ['quantity_ordered' => $quantityInPallet]))->toThrow(ValidationException::class);

    $route = (new \Illuminate\Routing\Route(['GET'], 'x', []))->name('grp.org.fulfilments.show.crm.customers.show.pallet_returns.with_stored_items.show');
    request()->setRouteResolver(fn () => $route);

    $palletStoredItemRow = collect(
        PalletReturnItemsWithStoredItemsResource::collection(
            IndexStoredItemsInReturn::run($otherPalletReturn, 'stored_items')
        )->toArray(request())
    )->flatMap(fn (array $storedItemRow) => $storedItemRow['pallet_stored_items'])->firstWhere('id', $palletStoredItem->id);

    expect($palletStoredItemRow['quantity_in_pallet'])->toBe((int) $quantityInPallet)
        ->and($palletStoredItemRow['available_quantity'])->toBe((int) $quantityFree)
        ->and($palletStoredItemRow['max_quantity'])->toBe((int) $quantityFree)
        ->and($palletStoredItemRow['reserved_quantity'])->toBe((int) $quantityReserved)
        ->and($palletStoredItemRow['reserved_in_other_returns'])->toHaveCount(1)
        ->and($palletStoredItemRow['reserved_in_other_returns'][0]['reference'])->toBe($palletReturn->reference)
        ->and($palletStoredItemRow['reserved_in_other_returns'][0]['quantity'])->toBe((int) $quantityReserved);

    $storedItemInPalletRow = collect(
        PalletStoredItemsResource::collection(
            IndexPalletStoredItems::run($palletStoredItem->pallet, 'stored_items')
        )->toArray(request())
    )->firstWhere('stored_item_reference', $palletStoredItem->storedItem->reference);

    expect($storedItemInPalletRow['stored_item_slug'])->toBe($palletStoredItem->storedItem->slug)
        ->and($storedItemInPalletRow['quantity_in_pallet'])->toBe((int) $quantityInPallet)
        ->and($storedItemInPalletRow['reserved_quantity'])->toBe((int) $quantityReserved)
        ->and($storedItemInPalletRow['available_quantity'])->toBe((int) $quantityFree)
        ->and($storedItemInPalletRow['reserved_in_other_returns'][0]['reference'])->toBe($palletReturn->reference);

    $palletInShowcase = collect(GetStoredItemShowcase::run($palletStoredItem->storedItem)['pallets'])
        ->firstWhere('id', $palletStoredItem->pallet_id);

    expect($palletInShowcase['quantity'])->toBe((int) $quantityInPallet)
        ->and($palletInShowcase['reserved_quantity'])->toBe((int) $quantityReserved)
        ->and($palletInShowcase['available_quantity'])->toBe((int) $quantityFree)
        ->and($palletInShowcase['reserved_in_other_returns'][0]['reference'])->toBe($palletReturn->reference);

    AttachStoredItemToReturn::make()->action($otherPalletReturn, $palletStoredItem, ['quantity_ordered' => $quantityFree]);

    $otherItem = PalletReturnItem::where('pallet_return_id', $otherPalletReturn->id)
        ->where('pallet_stored_item_id', $palletStoredItem->id)
        ->firstOrFail();

    expect((float) $otherItem->quantity_ordered)->toBe($quantityFree)
        ->and($palletStoredItem->getMaxQuantityForReturn($palletReturn))->toBe($quantityReserved)
        ->and(fn () => AttachStoredItemToReturn::make()->action($palletReturn, $palletStoredItem, ['quantity_ordered' => $quantityReserved + 1]))->toThrow(ValidationException::class);

    $otherPalletReturn->items()->delete();
    $otherPalletReturn->delete();

    expect($palletStoredItem->getMaxQuantityForReturn($palletReturn))->toBe($quantityInPallet);

    return $palletReturn;
})->depends('create second pallet return');

test('portal customer sets one quantity per SKO, only stored pallets are picked, and only staff change a submitted order', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $storedItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->storedItem;

    $otherPalletReturn = StorePalletReturn::make()->actionWithStoredItems($palletReturn->fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    $free              = AllocateStoredItemToReturn::freeQuantity($otherPalletReturn, $storedItem);

    $storedPallet = $storedItem->palletStoredItems()->where('quantity', '>', 0)->whereHas('pallet', fn ($query) => $query->where('state', PalletStateEnum::STORING))->firstOrFail()->pallet;
    $freeInPallet = $storedItem->palletStoredItems()->where('pallet_id', $storedPallet->id)->sole()->getMaxQuantityForReturn($otherPalletReturn);
    Pallet::whereKey($storedPallet->id)->update(['state' => PalletStateEnum::IN_PROCESS]);
    expect(AllocateStoredItemToReturn::freeQuantity($otherPalletReturn, $storedItem))->toBe($free - $freeInPallet);
    Pallet::whereKey($storedPallet->id)->update(['state' => PalletStateEnum::STORING]);

    expect($free)->toBeGreaterThan(0);

    SetRetinaStoredItemQuantityInReturn::make()->action($otherPalletReturn, $storedItem, ['quantity_ordered' => (int) $free]);

    $items = PalletReturnItem::where('pallet_return_id', $otherPalletReturn->id)->where('stored_item_id', $storedItem->id)->get();
    expect((float) $items->sum('quantity_ordered'))->toBe((float) (int) $free)
        ->and($items->every(fn (PalletReturnItem $item) => $item->pallet->state === PalletStateEnum::STORING))->toBeTrue()
        ->and(fn () => SetRetinaStoredItemQuantityInReturn::make()->action($otherPalletReturn, $storedItem, ['quantity_ordered' => (int) $free + 1]))->toThrow(ValidationException::class);

    SetRetinaStoredItemQuantityInReturn::make()->action($otherPalletReturn, $storedItem, ['quantity_ordered' => 0]);
    expect(PalletReturnItem::where('pallet_return_id', $otherPalletReturn->id)->sum('quantity_ordered'))->toEqual(0);

    $otherPalletReturn->update(['state' => PalletReturnStateEnum::SUBMITTED]);
    $otherPalletReturn->refresh();
    $storedPalletStoredItem = $storedItem->palletStoredItems()->where('pallet_id', $storedPallet->id)->sole();
    expect(fn () => AttachRetinaStoredItemToReturn::make()->action($otherPalletReturn, $storedPalletStoredItem, ['quantity_ordered' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => StoreRetinaStoredItemsToReturn::make()->action($otherPalletReturn, ['stored_items' => [$storedItem->id => ['quantity' => 1]]]))->toThrow(ValidationException::class);

    SetRetinaStoredItemQuantityInReturn::make()->action($otherPalletReturn, $storedItem, ['quantity_ordered' => 1]);
    expect((float) PalletReturnItem::where('pallet_return_id', $otherPalletReturn->id)->sum('quantity_ordered'))->toBe(1.0)
        ->and(IndexStoredItemsInReturn::canAddLinesAfterSubmit($otherPalletReturn))->toBeTrue();

    $this->post(route('grp.models.pallet-return.stored_item.store', [$otherPalletReturn->id, $storedPalletStoredItem->id]), ['quantity_ordered' => 2])->assertSessionHasNoErrors();
    $audit = $otherPalletReturn->audits()->where('event', 'stored_item_quantity_changed')->latest('id')->firstOrFail();
    expect((float) PalletReturnItem::where('pallet_return_id', $otherPalletReturn->id)->where('pallet_stored_item_id', $storedPalletStoredItem->id)->value('quantity_ordered'))->toBe(2.0)
        ->and($audit->new_values['quantity'])->toEqual(2)
        ->and($otherPalletReturn->fulfilmentCustomer->notifications()->get()->contains(fn ($notification) => $notification->data['title'] === 'Order '.$otherPalletReturn->reference.' changed'))->toBeTrue();

    $otherPalletReturn->update(['state' => PalletReturnStateEnum::PICKING]);
    expect(fn () => SetRetinaStoredItemQuantityInReturn::make()->action($otherPalletReturn->refresh(), $storedItem, ['quantity_ordered' => 1]))->toThrow(ValidationException::class)
        ->and(collect(GetRetinaPalletReturnActions::run($otherPalletReturn))->pluck('route.name')->all())->not->toContain('retina.models.pallet-return.cancel');

    $otherPalletReturn->items()->delete();
    $otherPalletReturn->delete();

    return $palletReturn;
})->depends('stored item reserved by an open return cannot be over-allocated to another return');

test('fulfilment orders take stock from pallets in fulfilment picking locations first, then the pallet with the least stock', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $storedItem         = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'pick-face-5153']);
    [$bulkLocation, $pickingLocation] = Location::where('warehouse_id', $this->warehouse->id)->orderBy('id')->limit(2)->get()->all();

    $bulkPallet    = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    $pickingPallet = StorePallet::make()->action($fulfilmentCustomer, array_merge(['warehouse_id' => $this->warehouse->id], Pallet::factory()->definition()));
    SyncStoredItemToPallet::make()->action($bulkPallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => 5]]]);
    SyncStoredItemToPallet::make()->action($pickingPallet, ['stored_item_ids' => [$storedItem->id => ['quantity' => 500]]]);
    Pallet::whereKey($bulkPallet->id)->update(['state' => PalletStateEnum::STORING, 'location_id' => $bulkLocation->id]);
    Pallet::whereKey($pickingPallet->id)->update(['state' => PalletStateEnum::STORING, 'location_id' => $pickingLocation->id]);

    $quantityFrom = fn (PalletReturn $return, Pallet $pallet) => (float) PalletReturnItem::where('pallet_return_id', $return->id)->where('pallet_id', $pallet->id)->sum('quantity_ordered');

    $return = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    AllocateStoredItemToReturn::run($return, $storedItem, 3);
    expect($quantityFrom($return, $bulkPallet))->toBe(3.0)
        ->and($quantityFrom($return, $pickingPallet))->toBe(0.0);
    $return->items()->delete();

    $upload = Upload::create([
        'group_id'          => $return->group_id,
        'organisation_id'   => $return->organisation_id,
        'model'             => 'PalletReturnItem',
        'parent_type'       => $return->getMorphClass(),
        'parent_id'         => $return->id,
        'original_filename' => 'skos.xlsx',
        'filename'          => 'skos.xlsx',
        'filesize'          => 0,
        'number_rows'       => 0,
        'number_success'    => 0,
        'number_fails'      => 0,
    ]);
    $import    = new \App\Imports\Fulfilment\PalletReturnItemImport($return, $upload);
    $importRow = function (array $values) use ($import) {
        $row          = collect($values);
        $uploadRecord = $import->createUploadRecord($row, 2);
        $import->storeModel($row, $uploadRecord);

        return $uploadRecord->refresh()->status;
    };

    expect($importRow(['reference' => 'pick-face-5153', 'quantity' => 1]))->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::COMPLETE->value)
        ->and($quantityFrom($return, $bulkPallet))->toBe(1.0)
        ->and($quantityFrom($return, $pickingPallet))->toBe(0.0)
        ->and($importRow(['reference' => 'pick-face-5153', 'quantity' => 506]))->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::FAILED->value)
        ->and($importRow(['reference' => 'no-such-sko-5264', 'quantity' => 1]))->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::FAILED->value)
        ->and($quantityFrom($return, $bulkPallet))->toBe(1.0)
        ->and($importRow(['reference' => 'pick-face-5153', 'quantity' => null]))->toBe(\App\Enums\Helpers\Import\UploadRecordStatusEnum::COMPLETE->value)
        ->and($quantityFrom($return, $bulkPallet))->toBe(1.0);
    $return->items()->delete();

    $template = new \App\Exports\StoredItem\PalletReturnPalletStoredItemExport($fulfilmentCustomer);
    expect($template->headings())->toBe(['Reference', 'Stock', 'Quantity'])
        ->and($template->map($storedItem->refresh()))->toBe([$storedItem->reference, $storedItem->total_quantity, null]);

    UpdateLocation::make()->action($pickingLocation, ['is_fulfilment_picking' => true]);

    AllocateStoredItemToReturn::run($return, $storedItem, 3);
    expect($quantityFrom($return, $pickingPallet))->toBe(3.0)
        ->and($quantityFrom($return, $bulkPallet))->toBe(0.0);
    $return->items()->delete();

    AllocateStoredItemToReturn::run($return, $storedItem, 503);
    expect($quantityFrom($return, $pickingPallet))->toBe(500.0)
        ->and($quantityFrom($return, $bulkPallet))->toBe(3.0);

    $return->items()->delete();
    $return->delete();
    UpdateLocation::make()->action($pickingLocation, ['is_fulfilment_picking' => false]);
    Pallet::whereIn('id', [$bulkPallet->id, $pickingPallet->id])->update(['state' => PalletStateEnum::IN_PROCESS]);
})->depends('set pallet delivery as booked in');

test('customer pallets export lists the SKO reference, follows the tab and can give one row per SKO', function (PalletReturn $palletReturn) {
    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;
    $palletStoredItem   = PalletStoredItem::whereHas('pallet', fn ($query) => $query
        ->where('fulfilment_customer_id', $fulfilmentCustomer->id)
        ->where('status', PalletStatusEnum::STORING))
        ->where('quantity', '>', 0)
        ->firstOrFail();
    $storedItem = $palletStoredItem->storedItem;
    $storedItem->update(['name' => 'Export Name '.$storedItem->id]);
    $quantity = (int) $palletStoredItem->quantity;

    $storingTab = FulfilmentCustomerPalletsTabsEnum::STORING->value;

    $perPallet     = new PalletsInCustomerExport($fulfilmentCustomer, $storingTab);
    $storingPallets = $perPallet->query()->get();
    $palletRow     = $perPallet->map($storingPallets->firstWhere('id', $palletStoredItem->pallet_id));

    expect($storingPallets->pluck('status')->unique()->all())->each->toBeIn([PalletStatusEnum::STORING, PalletStatusEnum::RETURNING])
        ->and($palletRow)->toHaveCount(count($perPallet->headings()))
        ->and($palletRow[1])->toBe($palletStoredItem->pallet->reference)
        ->and($palletRow[4])->toContain($storedItem->reference.' - '.$storedItem->name.' ('.$quantity.')');

    $perStoredItem = new PalletsInCustomerExport($fulfilmentCustomer, $storingTab, true);
    $storedItemRows = collect($perStoredItem->map($perStoredItem->query()->get()->firstWhere('id', $palletStoredItem->pallet_id)));
    $storedItemRow  = $storedItemRows->firstWhere(4, $storedItem->reference);

    expect($storedItemRows)->toHaveCount($palletStoredItem->pallet->storedItems()->count())
        ->and($storedItemRow)->toHaveCount(count($perStoredItem->headings()))
        ->and($storedItemRow[1])->toBe($palletStoredItem->pallet->reference)
        ->and($storedItemRow[5])->toBe($storedItem->name)
        ->and($storedItemRow[6])->toBe((string) $quantity);

    $emptyPallet = new Pallet(['reference' => 'EMPTY', 'customer_reference' => 'EMPTY-REF', 'type' => PalletTypeEnum::PALLET]);
    $emptyPallet->setRelation('storedItems', collect());

    expect($perStoredItem->map($emptyPallet))->toBe([['pallet', 'EMPTY', 'EMPTY-REF', '', '', '', '']])
        ->and(ExportPalletsInCustomer::make()->filenamePrefix($storingTab, true))->toBe('customer-sko-storing')
        ->and(ExportPalletsInCustomer::make()->filenamePrefix($storingTab, false))->toBe('customer-pallets-storing');
})->depends('create second pallet return');

test('a stored item return short of stock cannot be submitted', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $palletStoredItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->palletStoredItem;
    $storedItem = $palletStoredItem->storedItem;

    $shortPalletReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $quantityFree = $palletStoredItem->getMaxQuantityForReturn($shortPalletReturn);

    expect($quantityFree)->toBeGreaterThan(0);

    AttachStoredItemToReturn::make()->action($shortPalletReturn, $palletStoredItem, ['quantity_ordered' => $quantityFree]);
    $shortItem = PalletReturnItem::where('pallet_return_id', $shortPalletReturn->id)
        ->where('pallet_stored_item_id', $palletStoredItem->id)
        ->firstOrFail();
    $shortItem->update(['quantity_ordered' => $quantityFree + 2]);

    $stockShort = null;
    try {
        SubmitAndConfirmPalletReturn::make()->action($shortPalletReturn->refresh());
    } catch (PalletReturnStockShortException $exception) {
        $stockShort = $exception;
    }

    expect($stockShort)->toBeInstanceOf(PalletReturnStockShortException::class)
        ->and($stockShort->lines)->toBe([
            [
                'stored_item_id'     => $storedItem->id,
                'portfolio_id'       => $storedItem->portfolio?->id,
                'reference'          => $storedItem->reference,
                'quantity_ordered'   => $quantityFree + 2,
                'quantity_available' => $quantityFree,
                'reason'             => PalletReturnStockShortException::REASON_SHORT,
            ],
        ])
        ->and($stockShort->errors())->toHaveKeys(['message', 'lines.'.$storedItem->reference])
        ->and($shortPalletReturn->refresh()->state)->toBe(PalletReturnStateEnum::IN_PROCESS);

    $apiResponse = $stockShort->render(Request::create('/', 'PATCH', server: ['HTTP_ACCEPT' => 'application/json']));

    expect($apiResponse->getStatusCode())->toBe(422)
        ->and($apiResponse->getData(true)['message'])->toBe('1 line is short of stock.')
        ->and($apiResponse->getData(true)['errors']['message'])->toBe(['1 line is short of stock.'])
        ->and($apiResponse->getData(true)['lines'][0]['reason'])->toBe(PalletReturnStockShortException::REASON_SHORT)
        ->and($stockShort->render(Request::create('/', 'POST')))->toBeNull();

    $originalState = $storedItem->state;
    $storedItem->update(['state' => StoredItemStateEnum::DISCONTINUED]);

    try {
        SubmitPalletReturn::run($shortPalletReturn, []);
    } catch (PalletReturnStockShortException $exception) {
        $stockShort = $exception;
    }

    expect($stockShort->lines[0]['reason'])->toBe(PalletReturnStockShortException::REASON_DISCONTINUED);

    $storedItem->update(['state' => $originalState]);
    $shortItem->update(['quantity_ordered' => $quantityFree]);

    $submittedPalletReturn = SubmitPalletReturn::run($shortPalletReturn->refresh(), []);

    expect($submittedPalletReturn->refresh()->state)->toBe(PalletReturnStateEnum::SUBMITTED)
        ->and(fn () => SubmitPalletReturn::run($submittedPalletReturn, []))->toThrow(ValidationException::class, 'This return is Submitted and cannot be submitted.');

    $shortPalletReturn->items()->delete();
    $shortPalletReturn->delete();
})->depends('create second pallet return');

test('customer documents of a return print in one click and its own shipping label needs a courier', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $palletStoredItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->palletStoredItem;

    $documentsReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    AttachStoredItemToReturn::make()->action($documentsReturn, $palletStoredItem, ['quantity_ordered' => 1]);

    $pdf = function (string $name, int $pages = 1): UploadedFile {
        $mpdf = new \Mpdf\Mpdf(['tempDir' => sys_get_temp_dir()]);
        for ($page = 1; $page <= $pages; $page++) {
            if ($page > 1) {
                $mpdf->AddPage();
            }
            $mpdf->WriteHTML($name.' page '.$page.' '.uniqid());
        }

        return UploadedFile::fake()->createWithContent($name, $mpdf->Output('', 'S'));
    };
    $pageCount = fn (string $content): int => (new \setasign\Fpdi\PdfReader\PdfReader(new \setasign\Fpdi\PdfParser\PdfParser(\setasign\Fpdi\PdfParser\StreamReader::createByString($content))))->getPageCount();
    $printKeys = fn (): array => collect(GetPalletReturnActions::run($documentsReturn->refresh(), true))->pluck('key')->intersect(['print-documents', 'print-shipping-label'])->values()->all();

    AttachPalletReturnAttachment::run($documentsReturn, $pdf('first-label.pdf'), PalletReturnAttachmentScopeEnum::SHIPPING_LABEL);
    AttachPalletReturnAttachment::run($documentsReturn, $pdf('label.pdf'), PalletReturnAttachmentScopeEnum::SHIPPING_LABEL);
    AttachPalletReturnAttachment::run($documentsReturn, $pdf('invoice.pdf', 2), PalletReturnAttachmentScopeEnum::INVOICE);
    AttachStoredItemManual::run($palletStoredItem->storedItem, $pdf('manual.pdf'));
    AttachPalletReturnAttachment::run($documentsReturn, $pdf('notes.pdf'), PalletReturnAttachmentScopeEnum::OTHER);

    $labels = $documentsReturn->attachments()->wherePivot('scope', PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value)->get();

    expect($labels)->toHaveCount(1)
        ->and($labels->first()->name)->toBe('label.pdf')
        ->and($printKeys())->toBe([])
        ->and(fn () => SubmitPalletReturn::run($documentsReturn->refresh(), []))->toThrow(ValidationException::class, 'Choose the courier ('.implode(', ', PalletReturnCourierEnum::labels()).') for the shipping label attached to this return.')
        ->and($documentsReturn->refresh()->state)->toBe(PalletReturnStateEnum::IN_PROCESS);

    $customer   = $documentsReturn->fulfilmentCustomer->customer;
    $insertFile = $pdf('thank-you.pdf');
    $insert     = ModelHasLeaflet::create([
        'group_id'        => $customer->group_id,
        'organisation_id' => $customer->organisation_id,
        'shop_id'         => $customer->shop_id,
        'model_type'      => 'Customer',
        'model_id'        => $customer->id,
        'type'            => LeafletTypeEnum::THANK_YOU_CARD,
        'name'            => 'Thank you card',
        'media_id'        => StoreMediaFromFile::run($customer, [
            'path'         => $insertFile->getPathname(),
            'originalName' => $insertFile->getClientOriginalName(),
            'extension'    => 'pdf',
            'checksum'     => md5_file($insertFile->getPathname()),
        ], 'leaflets', 'leaflet')->id,
        'state'           => LeafletStateEnum::ACTIVE,
    ]);

    UpdatePalletReturn::make()->action($documentsReturn, ['customer_courier' => PalletReturnCourierEnum::ROYAL_MAIL->value]);
    SubmitPalletReturn::run($documentsReturn->refresh(), []);

    $returnInsert = $documentsReturn->leaflets()->sole();

    expect($returnInsert->model_has_leaflet_id)->toBe($insert->id)
        ->and($returnInsert->media_id)->toBe($insert->media_id)
        ->and($returnInsert->state)->toBe(DeliveryNoteLeafletStateEnum::PENDING_PRINT)
        ->and(fn () => DispatchPalletReturn::make()->action($documentsReturn->refresh()))->toThrow(ValidationException::class, 'Print the customer inserts of this return before dispatching it.');

    $insertPdf = PrintPalletReturnLeafletInBrowser::make()->handle($returnInsert);

    expect($insertPdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($returnInsert->refresh()->state)->toBe(DeliveryNoteLeafletStateEnum::PRINTED)
        ->and($documentsReturn->hasUnprintedLeaflets())->toBeFalse()
        ->and(GetPalletReturnBoxStats::run($documentsReturn, $documentsReturn->fulfilmentCustomer)['leaflets']['items'][0]['state'])->toBe('printed');

    $customerShipping = GetPalletReturnBoxStats::run($documentsReturn->refresh(), $documentsReturn->fulfilmentCustomer)['customer_shipping'];

    expect($documentsReturn->state)->toBe(PalletReturnStateEnum::SUBMITTED)
        ->and($documentsReturn->customer_courier)->toBe(PalletReturnCourierEnum::ROYAL_MAIL)
        ->and($customerShipping['courier_label'])->toBe('Royal Mail')
        ->and($customerShipping['shipping_label']['name'])->toBe('label.pdf')
        ->and($printKeys())->toBe(['print-documents', 'print-shipping-label']);

    $documentsReturn->update(['customer_courier' => null]);

    expect(fn () => AttachPalletReturnAttachment::run($documentsReturn->refresh(), $pdf('late-label.pdf'), PalletReturnAttachmentScopeEnum::SHIPPING_LABEL))
        ->toThrow(ValidationException::class, 'This return was submitted without a courier ('.implode(', ', PalletReturnCourierEnum::labels()).'), so a shipping label cannot be attached to it.');

    $documentsReturn->update(['customer_courier' => PalletReturnCourierEnum::ROYAL_MAIL]);

    $documentsPdf = PdfPalletReturnParcelDocuments::run($documentsReturn);
    $labelPdf     = PdfPalletReturnShippingLabel::run($documentsReturn);

    expect($documentsPdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pageCount($documentsPdf->getContent()))->toBe(3)
        ->and($pageCount($labelPdf->getContent()))->toBe(1);

    expect(PalletReturnAttachmentScopeEnum::tryFrom('Manual'))->toBeNull()
        ->and($palletStoredItem->storedItem->attachments()->wherePivot('scope', StoredItemAttachmentScopeEnum::MANUAL->value)->count())->toBe(1);

    $user                  = \App\Models\SysAdmin\User::where('group_id', $documentsReturn->group_id)->firstOrFail();
    $originalUserSettings  = $user->settings;
    $originalGroupSettings = $user->group->settings;
    $user->update(['settings' => array_merge($originalUserSettings ?? [], ['preferred_printer_id' => 9101, 'preferred_leaflet_printer_id' => 9102])]);

    $printJobs = [];
    $printer   = PrintPalletReturnDocuments::partialMock();
    $printer->shouldAllowMockingProtectedMethods();
    $printer->shouldReceive('leafletPaperOption')->andReturn([]);
    $printer->shouldReceive('printPdf')->andReturnUsing(function (string $title, int $printId) use (&$printJobs) {
        $printJobs[] = [$title, $printId];

        return Mockery::mock(\Rawilk\Printing\Api\PrintNode\Resources\PrintJob::class);
    });

    $user->group->update(['settings' => array_replace_recursive($originalGroupSettings ?? [], ['printnode' => ['print_by_printnode' => false]])]);

    expect(fn () => PrintPalletReturnDocuments::make()->handle($documentsReturn->refresh(), $user->refresh()))->toThrow(ValidationException::class, 'Print by Printnode is not enabled for your group!');

    $user->group->update(['settings' => array_replace_recursive($originalGroupSettings ?? [], ['printnode' => ['print_by_printnode' => true]])]);

    expect(GetPalletReturnBoxStats::run($documentsReturn, $documentsReturn->fulfilmentCustomer)['print_all_route']['name'])->toBe('grp.models.pallet-return.print.all')
        ->and(PrintPalletReturnDocuments::make()->handle($documentsReturn->refresh(), $user->refresh()))->toBe(3)
        ->and($printJobs)->toBe([
            ['Shipping label '.$documentsReturn->reference, 9101],
            ['Documents '.$documentsReturn->reference, 9101],
            ['Thank you card', 9102],
        ]);

    $user->update(['settings' => $originalUserSettings]);
    $user->group->update(['settings' => $originalGroupSettings]);

    $palletStoredItem->storedItem->attachments()->detach();
    $documentsReturn->leaflets()->delete();
    $insert->forceDelete();
    $documentsReturn->attachments()->detach();
    $documentsReturn->items()->delete();
    $documentsReturn->delete();
})->depends('create second pallet return');

test('submit second pallet return', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $palletReturn->fulfilmentCustomer;

    $submittedPalletReturn = SubmitAndConfirmPalletReturn::make()->action($palletReturn);

    $fulfilmentCustomer->refresh();
    expect($submittedPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($submittedPalletReturn->state)->toBe(PalletReturnStateEnum::CONFIRMED);

    return $submittedPalletReturn;
})->depends('create second pallet return');


test('picking second pallet to return', function (PalletReturn $submittedPalletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $fulfilmentCustomer = $submittedPalletReturn->fulfilmentCustomer;


    $pickingPalletReturn = PickingPalletReturn::make()->action(
        $submittedPalletReturn,
    );
    $fulfilmentCustomer->refresh();
    expect($pickingPalletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($pickingPalletReturn->state)->toBe(PalletReturnStateEnum::PICKING);

    return $pickingPalletReturn;
})->depends('submit second pallet return');

test('pick stored item in return by scanning its reference', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $palletReturnItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->first();
    $reference        = $palletReturnItem->storedItem->reference;

    $scan = fn (string $barcode) => \App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemByScan::make()
        ->handle($palletReturn->refresh(), $this->user, ['barcode' => $barcode]);

    $missed = $scan('NOT-A-REFERENCE');
    expect($missed['status'])->toBe('not_found');

    $picked = $scan($reference);
    expect($picked['status'])->toBe('picked')
        ->and($picked['item']['reference'])->toBe($reference)
        ->and($picked['item']['quantity_picked'])->toBe(1.0)
        ->and((float) $palletReturnItem->refresh()->quantity_picked)->toBe(1.0);

    $pickedAgain = $scan($reference);
    expect($pickedAgain['status'])->toBe('picked')
        ->and((float) $palletReturnItem->refresh()->quantity_picked)->toBe(2.0);

    $palletReturnItem->storedItem->update(['barcode' => '5051234567890']);

    $pickedByEan = $scan('5051234567890');
    expect($pickedByEan['status'])->toBe('picked')
        ->and((float) $palletReturnItem->refresh()->quantity_picked)->toBe(3.0);

    return $palletReturn;
})->depends('picking second pallet to return');

test('pick pallet return item', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $palletReturnItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)->first();

    $palletReturnItem = PickPalletReturnItemInPalletReturnWithStoredItem::make()->action(
        $palletReturnItem,
        [
            'quantity_picked' => 4
        ],
    );

    $palletReturn->refresh();
    expect($palletReturn)->toBeInstanceOf(PalletReturn::class)
        ->and($palletReturn->state)->toBe(PalletReturnStateEnum::PICKING)
        ->and($palletReturnItem)->toBeInstanceOf(PalletReturnItem::class)
        ->and($palletReturnItem->quantity_picked)->toBe(4.0)
        ->and($palletReturnItem->state)->toBe(PalletReturnItemStateEnum::PICKED);

    return $palletReturn;
})->depends('picking second pallet to return');

test('set stored item return as picked from the web updates stats and notifies', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()->andReturn();

    $palletStoredItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->palletStoredItem;

    $storedItemReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    AttachStoredItemToReturn::make()->action($storedItemReturn, $palletStoredItem, ['quantity_ordered' => 1]);
    SubmitAndConfirmPalletReturn::make()->action($storedItemReturn);
    $pickingSession = StoreFulfilmentPickingSession::make()->handle($this->warehouse, [
        'pallet_returns' => [$storedItemReturn->id],
        'user_id'        => $this->user->id,
    ]);
    $storedItemReturn = PickingPalletReturn::make()->action($storedItemReturn->refresh());

    $fulfilmentCustomer = $storedItemReturn->fulfilmentCustomer;
    $pickedBefore       = $fulfilmentCustomer->refresh()->number_pallet_returns_state_picked;

    SendPalletReturnNotification::clearFake();
    SendPalletReturnNotification::shouldRun()->once();

    $storedItemReturn = PickedPalletReturn::make()->action($storedItemReturn->refresh(), $this->user);

    expect($storedItemReturn->refresh()->state)->toBe(PalletReturnStateEnum::PICKED)
        ->and($storedItemReturn->picked_at)->not->toBeNull()
        ->and($storedItemReturn->packer_user_id)->toBe($this->user->id)
        ->and($fulfilmentCustomer->refresh()->number_pallet_returns_state_picked)->toBe($pickedBefore + 1)
        ->and($pickingSession->refresh()->state)->toBe(PickingSessionStateEnum::PACKING_FINISHED);
})->depends('pick pallet return item');

test('fulfilment picking session page shows its pallet returns', function (PalletReturn $palletReturn) {
    $palletStoredItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->palletStoredItem;

    $storedItemReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    AttachStoredItemToReturn::make()->action($storedItemReturn, $palletStoredItem, ['quantity_ordered' => 1]);
    SubmitAndConfirmPalletReturn::make()->action($storedItemReturn);
    $pickingSession = StoreFulfilmentPickingSession::make()->handle($this->warehouse, [
        'pallet_returns' => [$storedItemReturn->id],
        'user_id'        => $this->user->id,
    ]);

    get(route('grp.org.warehouses.show.dispatching.picking_sessions.fulfilment.show', [
        $this->organisation->slug,
        $this->warehouse->slug,
        $pickingSession->slug,
    ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('dispatchableReturns', 1)
            ->where('dispatchableReturns.0.reference', $storedItemReturn->reference));

    CancelPalletReturn::make()->action($storedItemReturn->fulfilmentCustomer, $storedItemReturn->refresh());
})->depends('pick pallet return item');

test('picking a stored item never takes the pallet below zero', function (PalletReturn $palletReturn) {
    SendPalletReturnNotification::shouldRun()
        ->andReturn();

    $palletStoredItem = PalletReturnItem::where('pallet_return_id', $palletReturn->id)
        ->whereNotNull('pallet_stored_item_id')
        ->firstOrFail()
        ->palletStoredItem;
    $quantityInPallet = (float) $palletStoredItem->quantity;

    expect($quantityInPallet)->toBeGreaterThan(0);

    $overBookedReturn = StorePalletReturn::make()->actionWithStoredItems(
        $palletReturn->fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    AttachStoredItemToReturn::make()->action($overBookedReturn, $palletStoredItem, ['quantity_ordered' => $quantityInPallet]);
    SubmitAndConfirmPalletReturn::make()->action($overBookedReturn);
    $overBookedReturn = PickingPalletReturn::make()->action($overBookedReturn->refresh());

    $overBookedItem = PalletReturnItem::where('pallet_return_id', $overBookedReturn->id)
        ->where('pallet_stored_item_id', $palletStoredItem->id)
        ->firstOrFail();
    $overBookedItem->update([
        'quantity_ordered' => $quantityInPallet + 2,
        'state'            => PalletReturnItemStateEnum::PICKING,
    ]);

    expect(fn () => PickedPalletReturnWithStoredItems::make()->handle($overBookedReturn->refresh()))->toThrow(ValidationException::class)
        ->and($overBookedReturn->refresh()->state)->toBe(PalletReturnStateEnum::PICKING)
        ->and((float) $palletStoredItem->refresh()->quantity)->toBe($quantityInPallet);

    $overBookedItem = PickPalletReturnItemInPalletReturnWithStoredItem::make()->action(
        $overBookedItem->refresh(),
        [
            'quantity_picked' => $quantityInPallet + 2,
        ],
    );

    expect((float) $overBookedItem->refresh()->quantity_picked)->toBe($quantityInPallet)
        ->and((float) $palletStoredItem->refresh()->quantity)->toBe(0.0);

    $scanOutcome = \App\Actions\Fulfilment\PalletReturnItem\PickPalletReturnItemByScan::make()
        ->handle($overBookedReturn->refresh(), $this->user, ['barcode' => $overBookedItem->storedItem->reference]);

    expect($scanOutcome['status'])->toBe('no_stock')
        ->and((float) $overBookedItem->refresh()->quantity_picked)->toBe($quantityInPallet)
        ->and((float) $palletStoredItem->refresh()->quantity)->toBe(0.0);
})->depends('pick pallet return item');

test('hydrate fulfilment command', function () {
    $this->artisan('hydrate:fulfilments '.$this->organisation->slug)->assertExitCode(0);
});

test('hydrate fulfilment customer command', function () {
    $this->artisan('hydrate:fulfilment_customers '.$this->organisation->slug)->assertExitCode(0);
});

test('hydrate pallet delivery command', function () {
    $this->artisan('hydrate:pallet_deliveries  '.$this->organisation->slug)->assertExitCode(0);
});

test('hydrate rental agreements command', function () {
    $this->artisan('hydrate:rental_agreements  '.$this->organisation->slug)->assertExitCode(0);
});

test('hydrate recurring bills command', function () {
    $this->artisan('hydrate:recurring_bills '.$this->organisation->slug)->assertExitCode(0);
});

test('hydrate recurring bill', function () {
    $recurringBill = RecurringBill::first();
    HydrateRecurringBill::run($recurringBill);

    expect($recurringBill)->toBeInstanceOf(RecurringBill::class);
});


test('create sixth pallet delivery (consolidation test)', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();
    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS);

    return $palletDelivery;
})->depends('create third fulfilment customer');

test('add pallet to sixth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = StorePalletCreatedInPalletDelivery::make()->action(
        $palletDelivery,
        [
            'customer_reference' => 'RefA',
            'type'               => PalletTypeEnum::PALLET->value,
        ]
    );

    $palletDelivery->refresh();
    expect($pallet)->toBeInstanceOf(Pallet::class)
        ->and($palletDelivery->stats->number_services)->toBe(1)
        ->and($pallet->state)->toBe(PalletStateEnum::IN_PROCESS)
        ->and($pallet->status)->toBe(PalletStatusEnum::IN_PROCESS)
        ->and($pallet->type)->toBe(PalletTypeEnum::PALLET)
        ->and($pallet->fulfilmentCustomer->number_pallets)->toBe(2)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1);


    return $pallet;
})->depends('create sixth pallet delivery (consolidation test)');

test('create 2 stored item and attach to pallet (6th delivery)', function (Pallet $pallet) {
    $storedItem       = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'Bao',
        ]
    );
    $secondStoredItem = StoreStoredItem::make()->action(
        $pallet->fulfilmentCustomer,
        [
            'reference' => 'Boa',
        ]
    );

    SyncStoredItemToPallet::make()->action(
        $pallet,
        [
            'stored_item_ids' => [
                $storedItem->id       => [
                    'quantity' => 8
                ],
                $secondStoredItem->id => [
                    'quantity' => 10
                ]
            ]
        ]
    );

    $pallet->refresh();

    expect($storedItem)->toBeInstanceOf(StoredItem::class)
        ->and($pallet)->toBeInstanceOf(Pallet::class)
        ->and($pallet->storedItems()->count())->toBe(2);

    return $pallet;
})->depends('add pallet to sixth pallet delivery');

test('submit and confirm sixth pallet delivery', function (Pallet $pallet) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = SubmitAndConfirmPalletDelivery::make()->action($pallet->palletDelivery);

    $pallet = $palletDelivery->pallets->first();

    $palletDelivery->refresh();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::CONFIRMED)
        ->and($palletDelivery->confirmed_at)->toBeInstanceOf(Carbon::class)
        ->and($palletDelivery->stats->number_pallets)->toBe(1)
        ->and($pallet->storedItems()->count())->toBe(2)
        ->and($pallet->state)->toBe(PalletStateEnum::CONFIRMED)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('create 2 stored item and attach to pallet (6th delivery)');

test('receive sixth pallet delivery', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $palletDelivery = ReceivePalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::RECEIVED)
        ->and($palletDelivery->received_at)->toBeInstanceOf(Carbon::class);

    return $palletDelivery;
})->depends('submit and confirm sixth pallet delivery');

test('start booking-in sixth pallet delivery', function (PalletDelivery $palletDelivery) {
    $palletDelivery = StartBookingPalletDelivery::make()->action($palletDelivery);

    $palletDelivery->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN)
        ->and($palletDelivery->booking_in_at)->toBeInstanceOf(Carbon::class);

    return $palletDelivery;
})->depends('receive sixth pallet delivery');

test('set location of only pallet in the sixth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    /** @var Location $location */
    $location = $this->warehouse->locations()->first();

    BookInPallet::make()->action($pallet, ['location_id' => $location->id]);
    $pallet->refresh();
    expect($pallet->location)->toBeInstanceOf(Location::class)
        ->and($pallet->location->id)->toBe($location->id)
        ->and($pallet->received_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->booked_in_at)->toBeInstanceOf(Carbon::class)
        ->and($pallet->set_as_not_received_at)->toBeNull()
        ->and($pallet->state)->toBe(PalletStateEnum::BOOKED_IN)
        ->and($pallet->status)->toBe(PalletStatusEnum::RECEIVING);

    return $palletDelivery;
})->depends('start booking-in sixth pallet delivery');

test('set rental to only pallet in the sixth pallet delivery', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets->first();
    $rental = $palletDelivery->fulfilment->rentals->last();
    expect($rental)->toBeInstanceOf(Rental::class);

    SetPalletRental::make()->action($pallet, ['rental_id' => $rental->id]);
    $pallet->refresh();
    $palletNotInRentalCount = $palletDelivery->pallets()->whereNull('rental_id')->count();

    expect($pallet->rental)->toBeInstanceOf(Rental::class)
        ->and($palletNotInRentalCount)->toBe(0);


    return $palletDelivery;
})->depends('set location of only pallet in the sixth pallet delivery');

test('set sixth pallet delivery as booked in', function (PalletDelivery $palletDelivery) {
    SendPalletDeliveryNotification::shouldRun()->andReturn();

    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKING_IN);

    $palletDelivery = SetPalletDeliveryAsBookedIn::make()->action($palletDelivery);
    $palletDelivery->refresh();
    $fulfilmentCustomer->refresh();


    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::BOOKED_IN)
        ->and($palletDelivery->booked_in_at)->toBeInstanceOf(Carbon::class);

    $firstPallet = $palletDelivery->pallets->first();

    expect($firstPallet->state)->toBe(PalletStateEnum::STORING);

    return $palletDelivery->fulfilmentCustomer;
})->depends('set rental to only pallet in the sixth pallet delivery');

test('check current recurring bill', function ($fulfilmentCustomer) {
    $recurringBill = $fulfilmentCustomer->currentRecurringBill;
    expect($recurringBill)->toBeInstanceOf(RecurringBill::class)
        ->and($recurringBill->transactions()->count())->toBe(4);

    return $fulfilmentCustomer;
})->depends('set sixth pallet delivery as booked in');

test('consolidate recurring bill', function ($fulfilmentCustomer) {
    $recurringBill = $fulfilmentCustomer->currentRecurringBill;

    ConsolidateRecurringBill::make()->action($recurringBill);

    $recurringBill->refresh();
    $fulfilmentCustomer->refresh();

    $newRecurringBill = $fulfilmentCustomer->currentRecurringBill;

    expect($newRecurringBill)->not->toBe($recurringBill)
        ->and($newRecurringBill)->toBeInstanceOf(RecurringBill::class)
        ->and($newRecurringBill->status)->toBe(RecurringBillStatusEnum::CURRENT)
        ->and($newRecurringBill->transactions()->count())->toBe(2)
        ->and($recurringBill->status)->toBe(RecurringBillStatusEnum::FORMER)
        ->and($recurringBill->invoices)->not->toBeNull()
        ->and($recurringBill->invoices)->toBeInstanceOf(Invoice::class)
        ->and($fulfilmentCustomer->recurringBills()->count())->toBe(2);

    return $fulfilmentCustomer;
})->depends('check current recurring bill');

test('consolidating stale duplicate current bill does not clear pointer nor spawn extra bill', function ($fulfilmentCustomer) {
    $fulfilmentCustomer->refresh();
    $currentRecurringBill = $fulfilmentCustomer->currentRecurringBill;

    $staleBill = $fulfilmentCustomer->recurringBills()
        ->where('id', '!=', $currentRecurringBill->id)
        ->first();
    $staleBill->update(['status' => RecurringBillStatusEnum::CURRENT]);

    ConsolidateRecurringBill::make()->action($staleBill);

    $fulfilmentCustomer->refresh();
    $staleBill->refresh();

    expect($staleBill->status)->toBe(RecurringBillStatusEnum::FORMER)
        ->and($fulfilmentCustomer->current_recurring_bill_id)->toBe($currentRecurringBill->id)
        ->and($fulfilmentCustomer->recurringBills()->where('status', RecurringBillStatusEnum::CURRENT)->count())->toBe(1);

    return $fulfilmentCustomer;
})->depends('consolidate recurring bill');

test('update third rental agreement cause', function ($fulfilmentCustomer) {
    $recurringBillTransaction = $fulfilmentCustomer->currentRecurringBill->transactions->first();

    $rentalAgreement = UpdateRentalAgreement::make()->action(
        $fulfilmentCustomer->rentalAgreement,
        [
            'update_all' => true,
            'clauses'    => [
                'rentals' => [
                    [
                        'asset_id'       => $recurringBillTransaction->asset_id,
                        'percentage_off' => 50,
                    ],
                    [
                        'asset_id'       => $fulfilmentCustomer->fulfilment->rentals->last()->asset_id,
                        'percentage_off' => 30,
                    ],
                ]
            ]
        ]
    );
    $rentalAgreement->refresh();
    $fulfilmentCustomer->refresh();
    $fulfilmentCustomer->currentRecurringBill->refresh();
    $recurringBillTransaction->refresh();

    expect($rentalAgreement->stats->number_rental_agreement_clauses)->toBe(2)
        ->and($rentalAgreement->stats->number_rental_agreement_clauses_type_rental)->toBe(2)
        ->and($rentalAgreement->clauses->first()->percentage_off)->toEqualWithDelta(50, .001)
        ->and($rentalAgreement->clauses->last()->percentage_off)->toEqualWithDelta(30, .001)
        ->and($rentalAgreement->stats->number_rental_agreement_snapshots)->toBe(2)
        ->and($recurringBillTransaction->clause)->not->toBeNull();

    return $fulfilmentCustomer;
})->depends('consolidate recurring bill');

test('pay invoice (full)', function ($fulfilmentCustomer) {
    $oldRecurringBill = $fulfilmentCustomer->recurringBills()->oldest('id')->first();
    $invoice          = $oldRecurringBill->invoices;

    $paymentAccountShop = $invoice->shop->paymentAccountShops()->first();
    $paymentAccount     = $paymentAccountShop->paymentAccount;
    $payment            = PayInvoice::make()->action($invoice, $paymentAccount, [
        'amount' => $invoice->total_amount,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value
    ]);
    $invoice->refresh();

    expect($invoice->total_amount)->tobe($invoice->payment_amount)
        ->and($payment)->toBeInstanceOf(Payment::class)
        ->and($payment->status)->toBe(PaymentStatusEnum::SUCCESS)
        ->and($payment->state)->toBe(PaymentStateEnum::COMPLETED)
        ->and($invoice->customer->balance)->toBe("-402.00");

    return $fulfilmentCustomer;
})->depends('update third rental agreement cause');

test('consolidate 2nd recurring bill', function ($fulfilmentCustomer) {
    $recurringBill = $fulfilmentCustomer->currentRecurringBill;
    ConsolidateRecurringBill::make()->action($recurringBill);

    $recurringBill->refresh();
    $fulfilmentCustomer->refresh();

    $newRecurringBill = $fulfilmentCustomer->currentRecurringBill;

    expect($newRecurringBill)->not->toBe($recurringBill)
        ->and($newRecurringBill)->toBeInstanceOf(RecurringBill::class)
        ->and($newRecurringBill->status)->toBe(RecurringBillStatusEnum::CURRENT)
        ->and($newRecurringBill->transactions()->count())->toBe(2)
        ->and($recurringBill->status)->toBe(RecurringBillStatusEnum::FORMER)
        ->and($recurringBill->invoices)->not->toBeNull()
        ->and($recurringBill->invoices)->toBeInstanceOf(Invoice::class)
        ->and($fulfilmentCustomer->recurringBills()->count())->toBe(3);

    return $recurringBill->invoices;
})->depends('pay invoice (full)');

test('pay invoice (half)', function ($invoice) {
    $paymentAccountShop = $invoice->shop->paymentAccountShops()->first();
    $paymentAccount     = $paymentAccountShop->paymentAccount;

    $payment = PayInvoice::make()->action($invoice, $paymentAccount, [
        'amount' => 70,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value
    ]);
    $invoice->refresh();

    expect($invoice->total_amount)->not->tobe($invoice->payment_amount)
        ->and($payment)->toBeInstanceOf(Payment::class)
        ->and($payment->status)->toBe(PaymentStatusEnum::SUCCESS)
        ->and($payment->state)->toBe(PaymentStateEnum::COMPLETED);

    return $invoice;
})->depends('consolidate 2nd recurring bill');

test('pay invoice (other half)', function ($invoice) {
    $paymentAccountShop = $invoice->shop->paymentAccountShops()->first();
    $paymentAccount     = $paymentAccountShop->paymentAccount;
    $fulfilmentCustomer = $invoice->customer->fulfilmentCustomer;
    $payment            = PayInvoice::make()->action($invoice, $paymentAccount, [
        'amount' => 70,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value
    ]);
    $invoice->refresh();

    expect($invoice->total_amount)->toBe($invoice->payment_amount)
        ->and($payment)->toBeInstanceOf(Payment::class)
        ->and($payment->status)->toBe(PaymentStatusEnum::SUCCESS)
        ->and($payment->state)->toBe(PaymentStateEnum::COMPLETED);

    return $fulfilmentCustomer;
})->depends('pay invoice (half)');

test('consolidate 3rd recurring bill', function ($fulfilmentCustomer) {
    $recurringBill = $fulfilmentCustomer->currentRecurringBill;

    ConsolidateRecurringBill::make()->action($recurringBill);

    $recurringBill->refresh();
    $fulfilmentCustomer->refresh();
    $newRecurringBill = $fulfilmentCustomer->currentRecurringBill;

    expect($newRecurringBill)->not->toBe($recurringBill)
        ->and($newRecurringBill)->toBeInstanceOf(RecurringBill::class)
        ->and($newRecurringBill->status)->toBe(RecurringBillStatusEnum::CURRENT)
        ->and($newRecurringBill->transactions()->count())->toBe(2)
        ->and($recurringBill->status)->toBe(RecurringBillStatusEnum::FORMER)
        ->and($recurringBill->invoices)->not->toBeNull()
        ->and($recurringBill->invoices)->toBeInstanceOf(Invoice::class)
        ->and($fulfilmentCustomer->recurringBills()->count())->toBe(4);

    return $recurringBill->invoices;
})->depends('pay invoice (other half)');

test('pay invoice (exceed)', function ($invoice) {
    $customer = $invoice->customer;
    expect($invoice->total_amount)->toBe("140.00")
        ->and($invoice->payment_amount)->toBe("0.00")
        ->and($customer->balance)->toBe("-542.00");


    $paymentAccountShop = $invoice->shop->paymentAccountShops()->first();
    $paymentAccount     = $paymentAccountShop->paymentAccount;
    $fulfilmentCustomer = $invoice->customer->fulfilmentCustomer;
    $payment            = PayInvoice::make()->action($invoice, $paymentAccount, [
        'amount' => 200,
        'status' => PaymentStatusEnum::SUCCESS->value,
        'state'  => PaymentStateEnum::COMPLETED->value
    ]);
    $customer->refresh();
    $invoice->refresh();


    expect($payment)->toBeInstanceOf(Payment::class)
        ->and($payment->status)->toBe(PaymentStatusEnum::SUCCESS)
        ->and($payment->state)->toBe(PaymentStateEnum::COMPLETED)
        ->and($customer->creditTransactions)->not->toBeNull()
        ->and($customer->balance)->toBe("-742.00");

    return $fulfilmentCustomer;
})->depends('consolidate 3rd recurring bill');

test('recurring bill keeps the agreed discount to the hundredth of a percent', function ($fulfilmentCustomer) {
    $transaction = $fulfilmentCustomer->currentRecurringBill->transactions()->whereNotNull('rental_agreement_clause_id')->first();
    $clause      = RentalAgreementClause::find($transaction->rental_agreement_clause_id);
    $agreed      = $clause->percentage_off;

    $clause->update(['percentage_off' => 45.45]);
    $transaction = CalculateRecurringBillTransactionDiscountPercentage::make()->action($transaction);
    $transaction->refresh();

    expect((float) $transaction->discount_percentage)->toEqualWithDelta(0.4545, .000001);

    $clause->update(['percentage_off' => $agreed]);
    CalculateRecurringBillTransactionDiscountPercentage::make()->action($transaction);
})->depends('pay invoice (exceed)');

test('a current bill picks up a discount changed in the agreement before it is invoiced', function ($fulfilmentCustomer) {
    $recurringBill = $fulfilmentCustomer->currentRecurringBill;
    $transaction   = $recurringBill->transactions()->whereNotNull('rental_agreement_clause_id')->first();
    $clause        = RentalAgreementClause::find($transaction->rental_agreement_clause_id);
    $agreed        = $clause->percentage_off;

    $clause->update(['percentage_off' => 50]);

    \App\Actions\Fulfilment\RecurringBill\CalculateRecurringBillTemporalAggregates::make()->action($recurringBill);
    $transaction->refresh();

    expect((float) $transaction->discount_percentage)->toEqualWithDelta(0.5, .000001)
        ->and((float) $transaction->net_amount)->toEqualWithDelta((float) $transaction->gross_amount * 0.5, .01)
        ->and((float) $recurringBill->refresh()->net_amount)->toEqualWithDelta((float) $recurringBill->transactions()->sum('net_amount'), .01);

    $transaction->update(['net_amount' => 1.23]);
    \App\Actions\Fulfilment\RecurringBill\RecalculateRecurringBillDiscounts::run($recurringBill);
    expect((float) $transaction->refresh()->net_amount)->toBe(1.23);

    $clause->update(['percentage_off' => $agreed]);
    \App\Actions\Fulfilment\RecurringBill\RecalculateRecurringBillDiscounts::run($recurringBill);
})->depends('pay invoice (exceed)');

test('a return open when its bill is invoiced keeps the invoiced charge and puts later charges on the current bill, INI-696', function ($fulfilmentCustomer) {
    $fulfilmentCustomer->refresh();
    $invoicedBill = $fulfilmentCustomer->currentRecurringBill;
    $services     = $fulfilmentCustomer->fulfilment->shop->services();
    $autoService  = (clone $services)->where('is_auto_assign', true)->where('auto_assign_trigger', 'PalletReturn')->where('auto_assign_subject', 'Pallet')->firstOrFail();
    $otherService = (clone $services)->where('is_auto_assign', false)->firstOrFail();

    $palletReturn = StorePalletReturn::make()->action($fulfilmentCustomer, ['warehouse_id' => $this->warehouse->id]);
    $charge       = StoreFulfilmentTransaction::make()->action($palletReturn, [
        'is_auto_assign'    => true,
        'historic_asset_id' => $autoService->asset->current_historic_asset_id,
        'quantity'          => 1,
    ]);

    ConsolidateRecurringBill::make()->action($invoicedBill);
    $currentBill = $fulfilmentCustomer->refresh()->currentRecurringBill;
    $invoicedNet = $invoicedBill->refresh()->net_amount;

    expect($currentBill->id)->not->toBe($invoicedBill->id)
        ->and($charge->recurringBillTransaction->recurring_bill_id)->toBe($invoicedBill->id);

    SetPalletReturnAutoServices::run($palletReturn->refresh());

    expect(FulfilmentTransaction::find($charge->id))->not->toBeNull()
        ->and(RecurringBillTransaction::where('fulfilment_transaction_id', $charge->id)->value('recurring_bill_id'))->toBe($invoicedBill->id)
        ->and($invoicedBill->refresh()->net_amount)->toBe($invoicedNet);

    $laterCharge = StoreFulfilmentTransaction::make()->action($palletReturn->refresh(), [
        'historic_asset_id' => $otherService->asset->current_historic_asset_id,
        'quantity'          => 1,
    ]);

    expect($palletReturn->refresh()->recurring_bill_id)->toBe($currentBill->id)
        ->and($laterCharge->recurringBillTransaction?->recurring_bill_id)->toBe($currentBill->id);
})->depends('pay invoice (exceed)');

test('create seventh pallet delivery (pallet with stored items import test)', function ($fulfilmentCustomer) {
    SendPalletDeliveryNotification::shouldRun()
        ->andReturn();

    $palletDelivery = StorePalletDelivery::make()->action(
        $fulfilmentCustomer,
        [
            'warehouse_id' => $this->warehouse->id,
        ]
    );
    $fulfilmentCustomer->refresh();

    expect($palletDelivery)->toBeInstanceOf(PalletDelivery::class)
        ->and($palletDelivery->state)->toBe(PalletDeliveryStateEnum::IN_PROCESS)
        ->and($palletDelivery->stats->number_pallets)->toBe(0);

    return $palletDelivery;
})->depends('create 5th fulfilment customer');

test('import pallet with stored items (xlsx)', function (PalletDelivery $palletDelivery) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletStoredItemsTest.xlsx');
    $file     = new UploadedFile($filePath, 'PalletStoredItemsTest.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($palletDelivery->stats->number_pallets)->toBe(0)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(2);

    $upload = ImportPalletsInPalletDeliveryWithStoredItems::run($palletDelivery, $file, [
    ]);

    $palletDelivery->refresh();
    $fulfilmentCustomer->refresh();

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->number_rows)->toBe(5)
        ->and($upload->number_success)->toBe(3)
        ->and($upload->number_fails)->toBe(0)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(5);


    return $palletDelivery;
})->depends('create seventh pallet delivery (pallet with stored items import test)');

test('import pallet with stored items (xlsx) duplicate', function (PalletDelivery $palletDelivery) {
    Storage::fake('local');

    $tmpPath = 'tmp/uploads/';

    $filePath = base_path('tests/fixtures/PalletStoredItemsTest.xlsx');
    $file     = new UploadedFile($filePath, 'PalletStoredItemsTest.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    Storage::fake('local')->put($tmpPath, $file);
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    expect($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($fulfilmentCustomer->number_stored_items)->toBe(5);

    $upload = ImportPalletsInPalletDeliveryWithStoredItems::run($palletDelivery, $file, [
    ]);

    $palletDelivery->refresh();


    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->number_rows)->toBe(5)
        ->and($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(5)
        ->and($palletDelivery->stats->number_pallets)->toBe(3)
        ->and($palletDelivery->stats->number_pallets_type_pallet)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_box)->toBe(1)
        ->and($palletDelivery->stats->number_pallets_type_oversize)->toBe(1);

    return $palletDelivery;
})->depends('import pallet with stored items (xlsx)');

test('import pallet with stored items finds the SKU when the cell has a trailing space', function (PalletDelivery $palletDelivery) {
    $fulfilmentCustomer = $palletDelivery->fulfilmentCustomer;
    $storedItem         = $fulfilmentCustomer->storedItems()->firstOrFail();
    $before             = $fulfilmentCustomer->storedItems()->count();

    $csv = tempnam(sys_get_temp_dir(), 'pallet').'.csv';
    file_put_contents($csv, "pallet_type,pallet_customer_reference,pallet_notes,sku_reference,sku_quantity,sku_name\npallet,TRIM-PALLET-1,,\"{$storedItem->reference} \",5,\"{$storedItem->reference} \"\n");

    $upload = ImportPalletsInPalletDeliveryWithStoredItems::run($palletDelivery, new UploadedFile($csv, 'pallets.csv', 'text/csv', null, true), []);

    $pallet = $palletDelivery->pallets()->where('customer_reference', 'TRIM-PALLET-1')->firstOrFail();

    expect($upload->number_success)->toBe(1)
        ->and($fulfilmentCustomer->storedItems()->count())->toBe($before)
        ->and($pallet->storedItems()->pluck('stored_items.id')->all())->toBe([$storedItem->id]);
})->depends('import pallet with stored items (xlsx) duplicate');

test('hydrate pallet return command', function () {
    $this->artisan('hydrate:pallet_returns  '.$this->organisation->slug)->assertExitCode(0);
});

test('update current recurring bills', function () {
    $this->artisan('current_recurring_bills:update_temporal_aggregates')->assertExitCode(0);
});

test('create stored item audit', function (FulfilmentCustomer $fulfilmentCustomer) {
    $storedItemAudit = StoreStoredItemAudit::make()->action($fulfilmentCustomer, [
    ]);

    $fulfilmentCustomer->refresh();
    expect($storedItemAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($fulfilmentCustomer->number_stored_item_audits)->toBe(1);

    return $storedItemAudit;
})->depends('create third fulfilment customer');

test('update stored item audit', function (StoredItemAudit $storedItemAudit) {
    $storedItemAudit = UpdateStoredItemAudit::make()->action($storedItemAudit, [
        'public_notes' => 'Public notes',
    ]);

    expect($storedItemAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($storedItemAudit->public_notes)->toBe('Public notes');

    return $storedItemAudit;
})->depends('create stored item audit');

test('fulfilment customer pallets and audit stored items json answer fulfilment staff only, INI-076', function (StoredItemAudit $storedItemAudit) {
    $fulfilmentCustomer = $storedItemAudit->fulfilmentCustomer;
    $fulfilment         = $fulfilmentCustomer->fulfilment;
    $routes             = [
        route('grp.json.fulfilment-customer.storing-pallets.index', $fulfilmentCustomer),
        route('grp.json.fulfilment-customer.audit.stored-items.index', [$fulfilmentCustomer, $storedItemAudit]),
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ['goods.view']);
    foreach ($routes as $url) {
        $this->getJson($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
    foreach ($routes as $url) {
        $this->getJson($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["fulfilment.$storedItemAudit->warehouse_id.view"]);
    $this->getJson($routes[1])->assertOk();

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
    $otherCustomer = FulfilmentCustomer::where('id', '!=', $fulfilmentCustomer->id)->where('fulfilment_id', $fulfilment->id)->first();
    if ($otherCustomer) {
        $this->getJson(route('grp.json.fulfilment-customer.audit.stored-items.index', [$otherCustomer, $storedItemAudit]))->assertNotFound();
    }
})->depends('update stored item audit');

test('fulfilment customer exports, labels, sales channels and the SKO create page answer fulfilment staff of the customer, INI-076', function (StoredItemAudit $storedItemAudit) {
    $fulfilmentCustomer = $storedItemAudit->fulfilmentCustomer;
    $fulfilment         = $fulfilmentCustomer->fulfilment;
    $org                = $fulfilment->organisation;
    $params             = [$org->slug, $fulfilment->slug, $fulfilmentCustomer->slug];
    $pallet             = Pallet::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail();
    $storedItem         = StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->firstOrFail();

    $viewRoutes = [
        route('grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.index', $params),
        route('grp.org.fulfilments.show.crm.customers.show.pallets.index.export', [...$params, 'type' => 'csv']),
        route('grp.org.fulfilments.show.crm.customers.show.stored-items.export', [...$params, 'type' => 'csv']),
        route('grp.org.fulfilments.show.crm.customers.show.pallet_returns.pallets.export', [...$params, 'type' => 'csv']),
        route('grp.org.fulfilments.show.crm.customers.show.pallet_returns.pallets.stored-items.export', [...$params, 'type' => 'csv']),
        route('grp.org.fulfilments.show.crm.customers.show.pallets.export', [...$params, $pallet->slug, 'type' => 'pdf']),
        route('grp.org.fulfilments.show.crm.customers.show.stored-items.export_label', [...$params, $storedItem->slug]),
    ];
    $createRoute = route('grp.org.fulfilments.show.crm.customers.show.stored-items.create', $params);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $org->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.$org->id.view"]);
    foreach ([...$viewRoutes, $createRoute] as $url) {
        $this->get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
    foreach ($viewRoutes as $url) {
        $this->get($url)->assertOk();
    }
    $this->get($createRoute)->assertForbidden();

    $otherCustomer = FulfilmentCustomer::where('id', '!=', $fulfilmentCustomer->id)->where('fulfilment_id', $fulfilment->id)->first();
    if ($otherCustomer) {
        $this->get(route('grp.org.fulfilments.show.crm.customers.show.pallets.export', [$org->slug, $fulfilment->slug, $otherCustomer->slug, $pallet->slug, 'type' => 'pdf']))->assertNotFound();
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$org->id.view"]);
    $this->get($viewRoutes[0])->assertOk();

    $palletDelivery = PalletDelivery::where('fulfilment_id', $fulfilment->id)->firstOrFail();
    $deliveryExport = route('grp.org.fulfilments.show.operations.pallet-deliveries.export', [$org->slug, $fulfilment->slug, $palletDelivery->slug, 'type' => 'csv']);
    $this->get($deliveryExport)->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view", "fulfilment-shop.$fulfilment->id.edit"]);
    $this->get($createRoute)->assertOk();
    $this->get($deliveryExport)->assertOk();
})->depends('update stored item audit');

test('create stored item audit delta', function (StoredItemAudit $storedItemAudit) {
    $fulfilmentCustomer = $storedItemAudit->fulfilmentCustomer;
    $palletStoredItems  = PalletStoredItem::whereHas('pallet', function ($query) use ($fulfilmentCustomer) {
        $query->where('fulfilment_customer_id', $fulfilmentCustomer->id);
    })->get();

    /** @var PalletStoredItem $palletStoredItem */

    $palletStoredItem = $palletStoredItems->first();

    $storedItemAuditDelta = StoreStoredItemAuditDelta::make()->action($storedItemAudit, [
        'pallet_id'        => $palletStoredItem->pallet_id,
        'stored_item_id'   => $palletStoredItem->stored_item_id,
        'audited_quantity' => 15,
        'user_id'          => $this->user->id
    ]);

    $storedItemAudit->refresh();

    expect($storedItemAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($storedItemAudit->number_audited_stored_items)->toBe(1)
        ->and($storedItemAuditDelta)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and((int)$storedItemAuditDelta->audited_quantity)->toBe(15);

    return $storedItemAuditDelta;
})->depends('update stored item audit');

test('update stored item audit delta', function (StoredItemAuditDelta $storedItemAuditDelta) {
    $storedItemAuditDelta = UpdateStoredItemAuditDelta::make()->action($storedItemAuditDelta, [
        'audited_quantity' => 17,
        'user_id'          => $this->user->id
    ]);

    $storedItemAuditDelta->refresh();

    expect($storedItemAuditDelta)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and(intval($storedItemAuditDelta->audited_quantity))->toBe(17);

    return $storedItemAuditDelta;
})->depends('create stored item audit delta');

test('delete stored item audit delta', function (StoredItemAuditDelta $storedItemAuditDelta) {
    $storedItemAudit = $storedItemAuditDelta->storedItemAudit;

    DeleteStoredItemAuditDelta::make()->action($storedItemAuditDelta, []);

    $storedItemAudit->refresh();

    expect($storedItemAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($storedItemAudit->number_audited_stored_items)->toBe(0);

    return $storedItemAudit;
})->depends('update stored item audit delta');

test('complete stored item audit', function (StoredItemAudit $storedItemAudit) {
    $fulfilmentCustomer = $storedItemAudit->fulfilmentCustomer;
    $palletStoredItems  = PalletStoredItem::whereHas('pallet', function ($query) use ($fulfilmentCustomer) {
        $query->where('fulfilment_customer_id', $fulfilmentCustomer->id);
    })->get();

    /** @var PalletStoredItem $palletStoredItem */

    $palletStoredItem = $palletStoredItems->first();

    $storedItem = StoreStoredItem::make()->action(
        $fulfilmentCustomer,
        [
            'reference' => 'referenceA',
            'name'      => 'Jeff'
        ]
    );

    $storedItemAuditDelta = StoreStoredItemAuditDelta::make()->action($storedItemAudit, [
        'pallet_id'        => $palletStoredItem->pallet_id,
        'stored_item_id'   => $palletStoredItem->stored_item_id,
        'audited_quantity' => 15,
        'user_id'          => $this->user->id
    ]);

    $storedItemAuditDelta2 = StoreStoredItemAuditDelta::make()->action($storedItemAudit, [
        'pallet_id'        => $palletStoredItem->pallet_id,
        'stored_item_id'   => $storedItem->id,
        'audited_quantity' => 10,
        'user_id'          => $this->user->id
    ]);

    $storedItemAudit->refresh();

    expect($storedItemAuditDelta)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and($storedItemAuditDelta->state)->toBe(StoredItemAuditDeltaStateEnum::IN_PROCESS)
        ->and($storedItemAuditDelta2)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and($storedItemAuditDelta2->state)->toBe(StoredItemAuditDeltaStateEnum::IN_PROCESS);

    $storedItemAudit = CompleteStoredItemAudit::make()->action($storedItemAudit, []);

    $storedItemAudit->refresh();

    /** @var StoredItemAuditDelta $delta */
    $delta = $storedItemAudit->deltas()->first();
    /** @var StoredItemAuditDelta $delta2 */
    $delta2 = $storedItemAudit->deltas()->skip(1)->first();

    expect($storedItemAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($storedItemAudit->state)->toBe(StoredItemAuditStateEnum::COMPLETED)
        ->and($delta)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and($delta->state)->toBe(StoredItemAuditDeltaStateEnum::COMPLETED)
        ->and($delta2)->toBeInstanceOf(StoredItemAuditDelta::class)
        ->and($delta2->state)->toBe(StoredItemAuditDeltaStateEnum::COMPLETED);

    return $storedItemAudit;
})->depends('delete stored item audit delta');

test('store standalone invoice', function () {
    $fulfilmentCustomer = FulfilmentCustomer::first();

    $invoice = StoreStandaloneFulfilmentInvoice::make()->action($fulfilmentCustomer, []);

    expect($invoice)->toBeInstanceOf(Invoice::class);

    return $invoice;
});

test('store standalone invoice transaction', function (Invoice $invoice) {
    /** @var Service $service */
    $service            = Service::first();
    $invoiceTransaction = StoreStandaloneFulfilmentInvoiceTransaction::make()->action($invoice, $service->historicAsset, [
        'quantity' => 10
    ]);
    $invoice->refresh();
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->in_process)->toBeTrue()
        ->and($invoiceTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($invoiceTransaction->in_process)->toBeTrue()
        ->and(intval($invoiceTransaction->quantity))->toBe(10);

    return $invoiceTransaction;
})->depends('store standalone invoice');

test('update standalone invoice transaction', function (InvoiceTransaction $invoiceTransaction) {
    $invoiceTransaction = UpdateStandaloneFulfilmentInvoiceTransaction::make()->action($invoiceTransaction, [
        'quantity' => 100
    ]);
    $invoiceTransaction->refresh();

    expect($invoiceTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($invoiceTransaction->in_process)->toBeTrue()
        ->and(intval($invoiceTransaction->quantity))->toBe(100);

    return $invoiceTransaction;
})->depends('store standalone invoice transaction');

test('delete standalone invoice transaction', function (InvoiceTransaction $invoiceTransaction) {
    $invoice = $invoiceTransaction->invoice;
    expect($invoice->invoiceTransactions()->count())->toBe(1);

    DeleteStandaloneFulfilmentInvoiceTransaction::make()->action($invoiceTransaction);
    $invoice->refresh();

    expect($invoice->invoiceTransactions()->count())->toBe(0);

    return $invoice;
})->depends('update standalone invoice transaction');

test('complete standalone invoice', function (Invoice $invoice) {
    $service            = Service::first();
    $invoiceTransaction = StoreStandaloneFulfilmentInvoiceTransaction::make()->action($invoice, $service->historicAsset, [
        'quantity' => 1000
    ]);
    $invoice->refresh();
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->in_process)->toBeTrue()
        ->and($invoiceTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($invoiceTransaction->in_process)->toBeTrue()
        ->and(intval($invoiceTransaction->quantity))->toBe(1000);

    $invoice = CompleteStandaloneFulfilmentInvoice::make()->action($invoice);

    $invoice->refresh();
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->in_process)->toBeFalse();

    return $invoice;
})->depends('delete standalone invoice transaction');

test('the new invoice email waits for the invoice to be finished and carries it as a PDF, HELP-5086', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $fulfilmentCustomer = FulfilmentCustomer::oldest('id')->first();
    $fulfilmentCustomer->customer->update(['email' => $fulfilmentCustomer->customer->email ?: 'help5086@example.com']);
    $invoice = StoreStandaloneFulfilmentInvoice::make()->action($fulfilmentCustomer, []);
    StoreStandaloneFulfilmentInvoiceTransaction::make()->action($invoice, Service::first()->historicAsset, ['quantity' => 2]);

    \App\Actions\Comms\Email\SendInvoiceToFulfilmentCustomerEmail::assertNotPushed();

    $invoice = CompleteStandaloneFulfilmentInvoice::make()->action($invoice->refresh());

    CompleteStandaloneFulfilmentInvoice::make()->action($invoice->refresh());

    \App\Actions\Comms\Email\SendInvoiceToFulfilmentCustomerEmail::assertPushed(1);

    $outbox          = $invoice->shop->outboxes()->where('code', OutboxCodeEnum::SEND_INVOICE_TO_CUSTOMER)->firstOrFail();
    $dispatchedEmail = (new \App\Models\Comms\DispatchedEmail())->setRelation('outbox', $outbox);
    $attachments     = null;

    \App\Actions\Comms\Email\SendInvoiceToFulfilmentCustomerEmail::partialMock()
        ->shouldReceive('getEmailBody')->andReturn(['<p>Hi</p>', $dispatchedEmail])
        ->shouldReceive('sendEmailWithMergeTags')->andReturnUsing(function (...$arguments) use (&$attachments, $dispatchedEmail) {
            $attachments = $arguments[12];

            return $dispatchedEmail;
        });

    \App\Actions\Comms\Email\SendInvoiceToFulfilmentCustomerEmail::make()->handle($invoice);

    expect($attachments)->toHaveCount(1)
        ->and($attachments[0]['filename'])->toBe($invoice->slug.'.pdf')
        ->and(substr($attachments[0]['content'], 0, 5))->toBe('%PDF-');
});

// partial refund
test('create partial refund', function () {
    $invoice = Invoice::where('pay_status', InvoicePayStatusEnum::PAID)->first();
    $refund  = StoreRefund::make()->action($invoice, []);

    expect($refund)->toBeInstanceOf(Invoice::class)
        ->and($refund->in_process)->toBeTrue()
        ->and($refund->original_invoice_id)->toBe($invoice->id)
        ->and($refund->type)->toBe(InvoiceTypeEnum::REFUND);

    return [$invoice, $refund];
});

test('store partial refund transaction', function (array $data) {
    [$invoice, $refund] = $data;
    $invoiceTransaction = $invoice->invoiceTransactions()->first();
    $refundTransaction  = StoreRefundInvoiceTransaction::make()->action($refund, $invoiceTransaction, [
        'net_amount' => $invoiceTransaction->net_amount / 2,
    ]);

    $refund->refresh();

    expect($refund)->toBeInstanceOf(Invoice::class)
        ->and($refund->in_process)->toBeTrue()
        ->and($refundTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($refundTransaction->in_process)->toBeTrue()
        ->and(floatval($refundTransaction->net_amount))->toBe(($invoiceTransaction->net_amount / 2) * -1);

    return $refundTransaction;
})->depends('create partial refund');

test('finalise refund', function (array $data, InvoiceTransaction $refundTransaction) {
    [$invoice, $refund] = $data;

    FinaliseRefund::make()->action($refund, []);

    $refund->refresh();
    $invoice->refresh();

    $refundTransaction->refresh();

    expect($refund)->toBeInstanceOf(Invoice::class)
        ->and($refund->in_process)->toBeFalse()
        ->and($refundTransaction)->toBeInstanceOf(InvoiceTransaction::class)
        ->and($refundTransaction->in_process)->toBeFalse();

    return [$invoice, $refund];
})->depends('create partial refund', 'store partial refund transaction');


// refund to credit balance
test('refund to credit balance', function (array $data) {
    /** @var Invoice $invoice */
    /** @var Invoice $refund */
    [$invoice, $refund] = $data;

    $refundTotal = abs((float) $refund->total_amount);
    $halfAmount  = round($refundTotal / 2, 2);
    $balance     = (float) $refund->customer->balance;
    $payment     = RefundClaimToBalance::paymentToRefundFrom($invoice, $refundTotal);

    RefundPaymentToBalance::make()->handle($payment, ['amount' => $halfAmount, 'invoice_id' => $refund->id]);
    expect($refund->refresh()->pay_status)->not->toBe(InvoicePayStatusEnum::PAID);

    RefundPaymentToBalance::make()->handle($payment->refresh(), ['amount' => round($refundTotal - $halfAmount, 2), 'invoice_id' => $refund->id]);

    $refund->refresh();
    $refundPayment = $refund->payments->first();
    $credit        = CreditTransaction::where('payment_id', $refundPayment->id)->first();

    expect($refund->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and($refund->payments->count())->toBe(2)
        ->and(round($refund->payments->sum('amount'), 2))->toBe(round((float) $refund->total_amount, 2))
        ->and($refundPayment->payment_account_id)->toBe($invoice->shop->getPaymentAccountTypeAccount()->id)
        ->and($refundPayment->type)->toBe(PaymentTypeEnum::REFUND)
        ->and($refundPayment->status)->toBe(PaymentStatusEnum::SUCCESS)
        ->and($refundPayment->state)->toBe(PaymentStateEnum::COMPLETED)
        ->and($refundPayment->original_payment_id)->toBe($payment->id)
        ->and($credit->type)->toBe(CreditTransactionTypeEnum::PAY_RETURN)
        ->and(round((float) $refund->customer->refresh()->balance - $balance, 2))->toBe(round($refundTotal, 2));

    return [$payment, $refund];
})->depends('finalise refund');

test('a paid refund can not be paid again to balance or by a manual refund', function (array $data) {
    /** @var Payment $payment */
    /** @var Invoice $refund */
    [$payment, $refund] = $data;
    $totalRefund = (float) $payment->refresh()->total_refund;

    expect(fn () => RefundPaymentToBalance::make()->handle($payment, ['amount' => 0.01, 'invoice_id' => $refund->id]))->toThrow(ValidationException::class)
        ->and(fn () => RefundPaymentManual::make()->handle($payment, ['amount' => 0.01, 'reference' => 'manual-0.01', 'invoice_id' => $refund->id]))->toThrow(ValidationException::class)
        ->and($refund->refresh()->payments->count())->toBe(2)
        ->and((float) $payment->refresh()->total_refund)->toBe($totalRefund);
})->depends('refund to credit balance');

test('a refund paid by hand in parts is paid up to what it owes, not beyond', function (array $data) {
    /** @var Payment $payment */
    [$payment] = $data;
    $invoice = $payment->invoices()->where('type', InvoiceTypeEnum::INVOICE)->first();

    $refund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($refund, $invoice->invoiceTransactions()->first(), ['net_amount' => round($invoice->invoiceTransactions()->first()->net_amount * 0.1, 2)]);
    $refund      = FinaliseRefund::make()->action($refund->refresh(), [])->refresh();
    $refundTotal = abs((float) $refund->total_amount);
    $firstPart   = round($refundTotal / 3, 2);

    RefundPaymentManual::make()->handle($payment->refresh(), ['amount' => $firstPart, 'reference' => 'manual-part-1', 'invoice_id' => $refund->id]);
    expect($refund->refresh()->pay_status)->not->toBe(InvoicePayStatusEnum::PAID)
        ->and(round(abs((float) $refund->payment_amount), 2))->toBe($firstPart)
        ->and(fn () => RefundPaymentManual::make()->handle($payment->refresh(), ['amount' => round($refundTotal - $firstPart + 0.01, 2), 'reference' => 'manual-over', 'invoice_id' => $refund->id]))->toThrow(ValidationException::class, 'left to pay on this refund');

    RefundPaymentManual::make()->handle($payment->refresh(), ['amount' => round($refundTotal - $firstPart, 2), 'reference' => 'manual-part-2', 'invoice_id' => $refund->id]);
    expect($refund->refresh()->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and(round(abs((float) $refund->payment_amount), 2))->toBe(round($refundTotal, 2));
})->depends('refund to credit balance');

test('a refund paid back by Checkout.com API is recorded once, retried with the same key and undone when declined', function (array $data) {
    /** @var Payment $payment */
    [$payment] = $data;
    $invoice = $payment->invoices()->where('type', InvoiceTypeEnum::INVOICE)->first();

    $refund = StoreRefund::make()->action($invoice, []);
    StoreRefundInvoiceTransaction::make()->action($refund, $invoice->invoiceTransactions()->first(), ['net_amount' => round($invoice->invoiceTransactions()->first()->net_amount * 0.05, 2)]);
    expect(fn () => RefundPaymentByApi::make()->handle($payment, ['amount' => 0.01, 'invoice_id' => $refund->id]))->toThrow(ValidationException::class, 'refund invoice');
    $refund      = FinaliseRefund::make()->action($refund->refresh(), [])->refresh();
    $refundTotal = round(abs((float) $refund->total_amount), 2);
    $totalRefund = (float) $payment->refresh()->total_refund;

    expect(fn () => RefundPaymentByApi::make()->handle($payment, ['amount' => $refundTotal]))->toThrow(ValidationException::class, 'refund invoice')
        ->and(fn () => RefundPaymentByApi::make()->handle($payment, ['amount' => 0.004, 'invoice_id' => $refund->id]))->toThrow(ValidationException::class, 'at least 0.01');

    $keys = [];
    RefundPaymentByApi::partialMock()->shouldReceive('refundAtCheckout')->twice()
        ->andReturnUsing(function ($payment, $amount, $invoice, $key) use (&$keys) {
            $keys[] = $key;
            throw ValidationException::withMessages(['amount' => 'Checkout.com refused the refund: refund_amount_exceeds_balance']);
        });
    expect(fn () => RefundPaymentByApi::make()->handle($payment, ['amount' => $refundTotal, 'invoice_id' => $refund->id]))->toThrow(ValidationException::class, 'refund_amount_exceeds_balance')
        ->and(fn () => RefundPaymentByApi::make()->handle($payment->refresh(), ['amount' => $refundTotal, 'invoice_id' => $refund->id]))->toThrow(ValidationException::class)
        ->and($keys)->toHaveCount(2)
        ->and($keys[0])->toBe($keys[1])
        ->and($keys[0])->toBe(RefundPaymentByApi::idempotencyKey($payment, $refundTotal))
        ->and((float) $payment->refresh()->total_refund)->toBe($totalRefund)
        ->and($refund->refresh()->payments->count())->toBe(0);

    RefundPaymentByApi::partialMock()->shouldReceive('refundAtCheckout')->once()->andReturn('act_refund_test');
    $refundPayment = RefundPaymentByApi::make()->handle($payment->refresh(), ['amount' => $refundTotal, 'invoice_id' => $refund->id]);

    expect($refundPayment->reference)->toBe('act_refund_test')
        ->and($refundPayment->type)->toBe(PaymentTypeEnum::REFUND)
        ->and($refundPayment->payment_account_id)->toBe($payment->payment_account_id)
        ->and($refundPayment->original_payment_id)->toBe($payment->id)
        ->and(round((float) $refundPayment->amount, 2))->toBe(-$refundTotal)
        ->and(round((float) $payment->refresh()->total_refund - $totalRefund, 2))->toBe($refundTotal)
        ->and($refund->refresh()->pay_status)->toBe(InvoicePayStatusEnum::PAID)
        ->and(RefundPaymentByApi::idempotencyKey($payment, $refundTotal))->not->toBe($keys[0]);

    $undone = RefundPaymentByApi::undoDeclinedRefund('act_refund_test');
    expect($undone->id)->toBe($refundPayment->id)
        ->and($undone->refresh()->status)->toBe(PaymentStatusEnum::FAIL)
        ->and($undone->state)->toBe(PaymentStateEnum::DECLINED)
        ->and(round((float) $payment->refresh()->total_refund, 2))->toBe(round($totalRefund, 2))
        ->and($refund->refresh()->pay_status)->not->toBe(InvoicePayStatusEnum::PAID)
        ->and(RefundPaymentByApi::undoDeclinedRefund('act_refund_test'))->toBeNull()
        ->and(round((float) $payment->refresh()->total_refund, 2))->toBe(round($totalRefund, 2));
})->depends('refund to credit balance');

test('the Checkout.com refund call sends the payment id, minor units and key, and reads its answers', function () {
    $paymentAccountShop = new \App\Models\Accounting\PaymentAccountShop();

    $payment = new Payment(['reference' => 'pay_test123']);
    $payment->setRelation('paymentAccount', new \App\Models\Accounting\PaymentAccount(['type' => 'checkout']));
    $payment->setRelation('paymentAccountShop', $paymentAccountShop);
    $refundInvoice = 'RF-API-1';

    $accepted = \Mockery::mock(\Checkout\Payments\PaymentsClient::class);
    $accepted->shouldReceive('refundPayment')->once()
        ->withArgs(fn ($id, $request, $key) => $id === 'pay_test123' && $request->amount === 1999 && $request->reference === 'RF-API-1' && $key === 'key-1')
        ->andReturn(['action_id' => 'act_ok']);

    $refused                = new \Checkout\CheckoutApiException('422');
    $refused->http_metadata = new \Checkout\HttpMetadata('Unprocessable', 422, [], '1.1');
    $refused->error_details = ['error_codes' => ['refund_amount_exceeds_balance']];
    $refusing               = \Mockery::mock(\Checkout\Payments\PaymentsClient::class);
    $refusing->shouldReceive('refundPayment')->andThrow($refused);

    $silent = \Mockery::mock(\Checkout\Payments\PaymentsClient::class);
    $silent->shouldReceive('refundPayment')->andThrow(new \Checkout\CheckoutApiException('timeout'));

    $noActionId = \Mockery::mock(\Checkout\Payments\PaymentsClient::class);
    $noActionId->shouldReceive('refundPayment')->andReturn([]);

    RefundPaymentByApi::partialMock()->shouldReceive('checkoutPaymentsClient')->andReturn($accepted, $refusing, $silent, $noActionId);
    $action = RefundPaymentByApi::make();

    expect($action->refundAtCheckout($payment, 19.99, $refundInvoice, 'key-1'))->toBe('act_ok')
        ->and(fn () => $action->refundAtCheckout($payment, 1, $refundInvoice, 'k'))->toThrow(ValidationException::class, 'refused the refund: refund_amount_exceeds_balance')
        ->and(fn () => $action->refundAtCheckout($payment, 1, $refundInvoice, 'k'))->toThrow(ValidationException::class, 'No answer from Checkout.com')
        ->and(fn () => $action->refundAtCheckout($payment, 1, $refundInvoice, 'k'))->toThrow(ValidationException::class, 'without a reference');

    $notCheckout = new Payment(['reference' => 'aurora-123']);
    $notCheckout->setRelation('paymentAccount', new \App\Models\Accounting\PaymentAccount(['type' => 'checkout']));
    expect(fn () => RefundPaymentByApi::make()->refundAtCheckout($notCheckout, 1, $refundInvoice, 'k'))->toThrow(ValidationException::class, 'Only Checkout.com payments')
        ->and(RefundPaymentByApi::canRefundByApi('checkout', 'pay_abc'))->toBeTrue()
        ->and(RefundPaymentByApi::canRefundByApi('bank', 'pay_abc'))->toBeFalse();
});

test('store audit for pallet 6th customer', function () {
    $fulfilmentCustomer = FulfilmentCustomer::find(6);
    $pallet             = Pallet::where('state', PalletStateEnum::STORING)->where('fulfilment_customer_id', $fulfilmentCustomer->id)->first();
    $palletAudit        = StoreStoredItemAuditFromPallet::make()->action($pallet, []);

    expect($palletAudit)->toBeInstanceOf(StoredItemAudit::class)
        ->and($palletAudit->fulfilment_customer_id)->toBe($fulfilmentCustomer->id)
        ->and($palletAudit->state)->toBe(StoredItemAuditStateEnum::IN_PROCESS);
});

test('inventory  hydrator', function () {
    $this->artisan('hydrate -s ful')->assertExitCode(0);
});


// case approve customer
test('create fulfilment customer (pending approval)', function (Fulfilment $fulfilment) {
    $fulfilment->fulfilmentCustomers()->delete();
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::IN_PROCESS,
            'status'          => CustomerStatusEnum::PENDING_APPROVAL,
            'contact_name'    => 'Contact A',
            'company_name'    => 'Company A',
            'interest'        => ['pallets_storage', 'items_storage', 'dropshipping'],
            'contact_address' => Address::factory()->definition(),
        ]
    );

    expect($fulfilmentCustomer)->toBeInstanceOf(FulfilmentCustomer::class)
        ->and($fulfilmentCustomer->customer)->toBeInstanceOf(Customer::class)
        ->and($fulfilmentCustomer->customer->status)->toBe(CustomerStatusEnum::PENDING_APPROVAL)
        ->and($fulfilmentCustomer->customer->state)->toBe(CustomerStateEnum::IN_PROCESS)
        ->and($fulfilmentCustomer->customer->is_fulfilment)->toBeTrue()
        ->and($fulfilment->shop->crmStats->number_customers_status_pending_approval)->toBe(3);

    return $fulfilmentCustomer;
})->depends('create fulfilment shop');

test('approve fulfilment customer', function (FulfilmentCustomer $fulfilmentCustomer) {
    $customer = ApproveCustomer::make()->action($fulfilmentCustomer->customer, []);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->status)->toBe(CustomerStatusEnum::APPROVED)
        ->and($customer->is_fulfilment)->toBeTrue()
        ->and($customer->shop->crmStats->number_customers_status_approved)->toBe(4);
})->depends('create fulfilment customer (pending approval)');

test('fulfilment rentals index uses time series aggregation', function () {
    request()->setRouteResolver(fn () => new \Illuminate\Routing\Route('GET', 'test', []));
    $fulfilment = createFulfilment($this->organisation);

    expect(\App\Actions\Fulfilment\UI\Catalogue\Rentals\IndexFulfilmentRentals::make()->handle($fulfilment)->total())->toBeGreaterThanOrEqual(0);
});

test('deleting a customer cascades to its fulfilment customer and hydrator skips it', function () {
    $fulfilment         = createFulfilment($this->organisation);
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::IN_PROCESS,
            'status'          => CustomerStatusEnum::PENDING_APPROVAL,
            'contact_name'    => 'Contact Deleted',
            'company_name'    => 'Company Deleted',
            'interest'        => ['pallets_storage'],
            'contact_address' => Address::factory()->definition(),
        ]
    );

    DeleteCustomer::make()->handle($fulfilmentCustomer->customer, [], true);

    $trashed = FulfilmentCustomer::withTrashed()->find($fulfilmentCustomer->id);

    expect($trashed->trashed())->toBeTrue()
        ->and($trashed->customer)->toBeNull();

    FulfilmentCustomerHydrateStatus::run($trashed);

    expect($trashed->fresh()->status)->toBe($fulfilmentCustomer->status);
});

test('fulfilment customer status follows invoicing recency', function () {
    $fulfilment         = createFulfilment($this->organisation);
    $fulfilmentCustomer = StoreFulfilmentCustomer::make()->action(
        $fulfilment,
        [
            'state'           => CustomerStateEnum::IN_PROCESS,
            'status'          => CustomerStatusEnum::PENDING_APPROVAL,
            'contact_name'    => 'Contact Recency',
            'company_name'    => 'Company Recency',
            'interest'        => ['pallets_storage'],
            'contact_address' => Address::factory()->definition(),
        ]
    );

    StoreRentalAgreement::make()->action(
        $fulfilmentCustomer,
        [
            'state'         => RentalAgreementStateEnum::ACTIVE,
            'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
            'pallets_limit' => null,
            'username'      => 'recency',
            'email'         => 'recency@testmail.com',
            'clauses'       => [],
        ]
    );

    $fulfilmentCustomer->update([
        'number_pallets_status_storing'         => 0,
        'number_pallets_status_returning'       => 0,
        'number_pallets_status_receiving'       => 0,
        'number_recurring_bills_status_current' => 0,
    ]);

    $statusWhenLastInvoicedMonthsAgo = function (int $months) use ($fulfilmentCustomer) {
        $fulfilmentCustomer->customer->update(['last_invoiced_at' => now()->subMonths($months)]);
        FulfilmentCustomerHydrateStatus::run($fulfilmentCustomer->fresh());

        return $fulfilmentCustomer->fresh()->status;
    };

    expect($statusWhenLastInvoicedMonthsAgo(1))->toBe(FulfilmentCustomerStatusEnum::ACTIVE)
        ->and($statusWhenLastInvoicedMonthsAgo(4))->toBe(FulfilmentCustomerStatusEnum::INACTIVE)
        ->and($statusWhenLastInvoicedMonthsAgo(7))->toBe(FulfilmentCustomerStatusEnum::LOST);

    $fulfilmentCustomer->customer->update(['last_invoiced_at' => null]);
    $fulfilmentCustomer->rentalAgreement->update(['created_at' => now()->subMonths(2)]);
    FulfilmentCustomerHydrateStatus::run($fulfilmentCustomer->fresh());
    expect($fulfilmentCustomer->fresh()->status)->toBe(FulfilmentCustomerStatusEnum::ACTIVE);

    $fulfilmentCustomer->rentalAgreement->update(['created_at' => now()->subMonths(7)]);
    FulfilmentCustomerHydrateStatus::run($fulfilmentCustomer->fresh());
    expect($fulfilmentCustomer->fresh()->status)->toBe(FulfilmentCustomerStatusEnum::UNACCOMPLISHED);
});

test('stored item audits are worked on by the fulfilment staff of their warehouse, INI-076', function () {
    $storedItemAudit = StoredItemAudit::whereNotNull('warehouse_id')->latest('id')->firstOrFail();
    $user            = $this->adminGuest->getUser();

    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();

    try {
        actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$storedItemAudit->fulfilment_id.edit"]);
        $this->patch(route('grp.models.stored_item_audit.update', $storedItemAudit->id), ['public_notes' => 'without warehouse'])->assertForbidden();
        $this->post(route('grp.models.stored_item_audit.stored_item_audit_delta.store', $storedItemAudit->id), [])->assertForbidden();

        actingAsUserWithOnlyPermissions($user, ["fulfilment.$storedItemAudit->warehouse_id.edit"]);
        expect($this->patch(route('grp.models.stored_item_audit.update', $storedItemAudit->id), ['public_notes' => 'checked in the warehouse'])->status())->toBeLessThan(400)
            ->and($storedItemAudit->refresh()->public_notes)->toBe('checked in the warehouse');
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
        \App\Actions\SysAdmin\User\SetUserAuthorisedModels::run($user);
    }
});

test('fulfilment supervisors json refuses staff without the fulfilment shop rule', function () {
    $fulfilment = createFulfilment($this->organisation);
    list(, , $shop) = createShop();

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.$shop->id.view"]);
    $this->getJson(route('grp.json.fulfilment.supervisors.index', $fulfilment))->assertForbidden();

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
    $this->getJson(route('grp.json.fulfilment.supervisors.index', $fulfilment))->assertOk();
});

test('fulfilment rentals, accounting and post room pages answer fulfilment or accounting staff, INI-076', function () {
    $fulfilment = createFulfilment($this->organisation);
    $org        = $this->organisation;
    $routes     = [
        route('grp.org.fulfilments.show.catalogue.rentals.index', [$org->slug, $fulfilment->slug]),
        route('grp.org.fulfilments.show.operations.invoices.deleted_invoices.index', [$org->slug, $fulfilment->slug]),
        route('grp.org.fulfilments.show.operations.accounting.accounts.index', [$org->slug, $fulfilment->slug]),
    ];
    $postRooms = route('grp.org.fulfilments.show.operations.comms.post-rooms.index', [$org->slug, $fulfilment->slug]);

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $org->group_id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["human-resources.$org->id.view"]);
    foreach ([...$routes, $postRooms] as $url) {
        $this->get($url)->assertForbidden();
    }

    actingAsUserWithOnlyPermissions($user, ["fulfilment-shop.$fulfilment->id.view"]);
    foreach ([...$routes, $postRooms] as $url) {
        $this->get($url)->assertOk();
    }

    actingAsUserWithOnlyPermissions($user, ["accounting.$org->id.view"]);
    foreach ($routes as $url) {
        $this->get($url)->assertOk();
    }
});

test('a pallet delivery keeps the warehouse it is given, INI-292', function (FulfilmentCustomer $fulfilmentCustomer) {
    $numberDeliveries = $fulfilmentCustomer->palletDeliveries()->count();

    expect(fn () => StorePalletDelivery::make()->action($fulfilmentCustomer, ['warehouse_id' => 32000]))
        ->toThrow(ValidationException::class)
        ->and($fulfilmentCustomer->palletDeliveries()->count())->toBe($numberDeliveries);
})->depends('create 4th fulfilment customer');

test('pallet delivery services show the service unit label, INI-292', function (PalletDelivery $palletDelivery) {
    request()->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', 'test', []))->name('test'));
    $services = FulfilmentTransactionsResource::collection(IndexServiceInPalletDelivery::run($palletDelivery))->resolve();

    expect($services)->not->toBeEmpty()
        ->and(collect($services)->pluck('unit_label')->unique()->values()->all())->toBe([__('service')]);
})->depends('set rental to first pallet in the pallet delivery');

test('undo not received pallet as an action checks the pallet it is given, INI-292', function (PalletDelivery $palletDelivery) {
    $pallet = $palletDelivery->pallets()->first();

    expect($palletDelivery->state)->toBe(PalletDeliveryStateEnum::NOT_RECEIVED)
        ->and(fn () => UndoNotReceivedPallet::make()->action($pallet))->toThrow(ValidationException::class);
})->depends('create pallet delivery that was not delivered by marking items 4th customer');

test('customer forms take one valid email address and refuse lists, spaces and addresses without a domain', function () {
    $fulfilment = createFulfilment($this->organisation);
    $customer   = StoreCustomer::make()->action($fulfilment->shop, Customer::factory()->definition());
    $address    = fn (string $email) => [
        'email' => $email, 'company_name' => 'Acme', 'contact_name' => 'Anna', 'interest' => ['pallets_storage'], 'contact_address' => Address::factory()->definition(),
    ];
    $forms = [
        'new fulfilment customer'  => fn (string $email) => \App\Actions\Fulfilment\FulfilmentCustomer\StoreFulfilmentCustomer::make()->action($fulfilment, $address($email))->customer,
        'edit fulfilment customer' => fn (string $email) => UpdateFulfilmentCustomer::make()->action($customer->fulfilmentCustomer, ['email' => $email])->customer->refresh(),
        'edit customer'            => fn (string $email) => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer, ['email' => $email]),
    ];

    foreach ($forms as $form => $save) {
        foreach (['a@acme.test b@acme.test', 'a@acme.test / b@acme.test', 'a @acme.test', 'a@acme', 'a@acmé.test'] as $refused) {
            expect(fn () => $save($refused))->toThrow(\Illuminate\Validation\ValidationException::class, null, "$form: $refused");
        }

        $accepted = "o'neil.a+".\Illuminate\Support\Str::slug($form).'@mail.acme.co.uk';
        expect($save($accepted)->email)->toBe($accepted);
    }
});
