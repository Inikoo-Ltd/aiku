<?php

/*
 * Author: Arya Permana <aryapermana02@gmail.com>
 * Created: Wed, 19 Jun 2024 09:24:40 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Billables\Rental\StoreRental;
use App\Actions\Fulfilment\PalletDelivery\ConfirmPalletDelivery;
use App\Actions\Fulfilment\PalletDelivery\StorePalletDelivery;
use App\Actions\Fulfilment\PalletReturn\StorePalletReturn;
use App\Actions\Fulfilment\RecurringBill\StoreRecurringBill;
use App\Actions\Fulfilment\RentalAgreement\PublishRentalAgreementPrices;
use App\Actions\Fulfilment\RentalAgreement\StoreRentalAgreement;
use App\Actions\Fulfilment\Space\StoreSpace;
use App\Actions\Fulfilment\StoredItem\StoreStoredItem;
use App\Actions\Fulfilment\StoredItemAudit\StoreStoredItemAudit;
use App\Actions\Retina\Fulfilment\Pallet\StoreRetinaPalletFromDelivery;
use App\Actions\Retina\Fulfilment\PalletReturn\UI\GetRetinaDispatchActions;
use App\Actions\Retina\SysAdmin\StoreRetinaWebUser;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\CRM\WebUser\StoreWebUser;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpage;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;
use App\Enums\Billables\Rental\RentalTypeEnum;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Fulfilment\Pallet\PalletTypeEnum;
use App\Enums\Fulfilment\PalletDelivery\PalletDeliveryStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementBillingCycleEnum;
use App\Enums\Fulfilment\RentalAgreement\RentalAgreementStateEnum;
use App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementCauseStateEnum;
use App\Enums\Fulfilment\RentalAgreementClause\RentalAgreementClauseTypeEnum;
use App\Enums\UI\Fulfilment\PalletDeliveriesTabsEnum;
use App\Enums\UI\Fulfilment\PalletDeliveryTabsEnum;
use App\Enums\UI\Fulfilment\StoredItemTabsEnum;
use App\Enums\Web\Webpage\WebpageStateEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Models\Web\Webpage;
use App\Models\Billables\Rental;
use App\Enums\Fulfilment\Pallet\PalletStatusEnum;
use App\Models\Fulfilment\Pallet;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletDelivery;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\RecurringBill;
use App\Models\Fulfilment\RentalAgreement;
use App\Models\Fulfilment\Space;
use App\Models\Fulfilment\StoredItem;
use App\Models\Fulfilment\StoredItemAudit;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Str;
use App\Models\CRM\Customer;
use App\Models\CRM\WebUser;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses()->group('ui');

beforeAll(function () {
    loadDB();
});
beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->warehouse    = createWarehouse();
    $this->fulfilment   = createFulfilment($this->organisation);
    $this->website      = createWebsite($this->fulfilment->shop);
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }
    $this->customer = createCustomer($this->fulfilment->shop);
    $this->customer->update(['status' => CustomerStatusEnum::APPROVED]);

    $rentalAgreement = RentalAgreement::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->first();
    if (!$rentalAgreement) {
        data_set($storeData, 'billing_cycle', RentalAgreementBillingCycleEnum::MONTHLY);
        data_set($storeData, 'state', RentalAgreementStateEnum::ACTIVE);
        data_set($storeData, 'username', 'test');
        data_set($storeData, 'email', 'test@aiku.io');


        $rentalAgreement = StoreRentalAgreement::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData,
        );
    }
    $this->rentalAgreement = $rentalAgreement;

    $palletDelivery = PalletDelivery::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$palletDelivery) {
        data_set($storeData, 'warehouse_id', $this->warehouse->id);
        data_set($storeData, 'state', PalletDeliveryStateEnum::IN_PROCESS);

        $palletDelivery = StorePalletDelivery::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->palletDelivery = $palletDelivery;

    $pallet = Pallet::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$pallet) {
        data_set($storeData, 'type', PalletTypeEnum::PALLET);
        data_set($storeData, 'customer_reference', 'ref');
        data_set($storeData, 'notes', 'ref notes');

        $pallet = StoreRetinaPalletFromDelivery::make()->action(
            $this->palletDelivery,
            $storeData
        );
    }

    $this->pallet = $pallet;

    ConfirmPalletDelivery::make()->action($this->palletDelivery);

    $this->pallet->refresh();

    $palletReturn = PalletReturn::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$palletReturn) {
        data_set($storeData, 'warehouse_id', $this->warehouse->id);
        data_set($storeData, 'state', PalletReturnStateEnum::IN_PROCESS);

        $palletReturn = StorePalletReturn::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->palletReturn = $palletReturn;

    $storedItem = StoredItem::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$storedItem) {
        data_set($storeData, 'reference', 'stored-item-ref');

        $storedItem = StoreStoredItem::make()->action(
            $this->customer->fulfilmentCustomer,
            $storeData
        );
    }

    $this->storedItem = $storedItem;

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

    $recurringBill = RecurringBill::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$recurringBill) {
        data_set($storeData, 'start_date', now());

        $recurringBill = StoreRecurringBill::make()->action(
            $this->rentalAgreement,
            $storeData
        );
    }

    $this->recurringBill = $recurringBill;

    $rental = Rental::first();
    if (!$rental) {
        $rental = StoreRental::make()->action(
            $this->fulfilment->shop,
            [
                'code'  => 'rent-code',
                'name'  => 'rent name',
                'price' => 10,
                'unit'  => RentalUnitEnum::DAY->value,
                'type'  => RentalTypeEnum::SPACE
            ]
        );
    }

    $this->rental = $rental;

    $space = Space::where('fulfilment_customer_id', $this->customer->fulfilmentCustomer->id)->oldest('id')->first();
    if (!$space) {
        $space = StoreSpace::make()->action(
            $this->customer->fulfilmentCustomer,
            [
                'reference'       => 'space-ref',
                'exclude_weekend' => true,
                'start_at'        => now(),
                'rental_id'       => $this->rental->id
            ]
        );
    }

    $this->space = $space;

    $this->webUser = createWebUser($this->customer);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Retina')]
    );

    DetectWebsiteFromDomain::mock()
        ->shouldReceive('handle')
        ->with('localhost')
        ->andReturn($this->website);
});

test('show log in', function () {
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.login.show'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Auth/RetinaLogin');
    });
});

test('show redirect if not logged in', function () {
    $response = $this->get(route('retina.dashboard.show'));
    $response->assertRedirect('app/login');
});

test('an already logged in web user opening login goes back to the webpage they came from', function () {
    $webpage = Webpage::where('website_id', $this->website->id)
        ->where('state', WebpageStateEnum::LIVE)
        ->firstOrFail();

    actingAs($this->webUser, 'retina');

    $this->get(route('retina.login.show', ['ref' => $webpage->id]))
        ->assertRedirect(ShowIrisWebpage::make()->getEnvironmentUrl($webpage->canonical_url));
});

test('an already logged in web user opening login with a path on the website goes to that path', function () {
    actingAs($this->webUser, 'retina');

    $this->get(route('retina.login.show', ['ref' => '/app/dropshipping/sale-channels/create?shop=acme']))
        ->assertRedirect('/app/dropshipping/sale-channels/create?shop=acme');
});

test('an already logged in web user opening login with an unknown or off site ref goes to the dashboard', function () {
    actingAs($this->webUser, 'retina');

    foreach ([999999999, 'https://evil.example', '//evil.example', '/\\evil.example', "/\t/evil.example", 'app/dashboard'] as $ref) {
        $this->get(route('retina.login.show', ['ref' => $ref]))->assertRedirect('/app/dashboard');
    }
    $this->get(route('retina.login.show'))->assertRedirect('/app/dashboard');
});

test('show dashboard', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.dashboard.show'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Dashboard/RetinaFulfilmentDashboard');
    });
});

test('the dashboard shows the customer their agreed prices as they are billed', function () {
    $asset  = $this->rental->asset;
    $clause = fn (float $percentageOff, RentalAgreementCauseStateEnum $state = RentalAgreementCauseStateEnum::ACTIVE) => $this->rentalAgreement->clauses()->create([
        'group_id'               => $this->rentalAgreement->group_id,
        'organisation_id'        => $this->rentalAgreement->organisation_id,
        'fulfilment_id'          => $this->rentalAgreement->fulfilment_id,
        'fulfilment_customer_id' => $this->rentalAgreement->fulfilment_customer_id,
        'type'                   => RentalAgreementClauseTypeEnum::RENTAL,
        'state'                  => $state,
        'asset_id'               => $asset->id,
        'percentage_off'         => $percentageOff,
    ]);
    $agreedPrices = function () use ($asset) {
        actingAs($this->webUser->fresh(), 'retina');
        $page = $this->get(route('retina.dashboard.show'))->assertOk()->viewData('page');

        return collect(data_get($page, 'props.data.rental_agreement.agreed_prices'))->where('code', $asset->code)->values();
    };

    $asset->update(['price' => 0.2, 'unit' => 'day']);
    $this->rental->update(['price' => 0.35]);
    $clause(50);
    $clause(10);
    $clause(80, RentalAgreementCauseStateEnum::REMOVED);

    expect($agreedPrices())->toBeEmpty();

    PublishRentalAgreementPrices::run($this->rentalAgreement, true);

    expect($agreedPrices())->toHaveCount(1)
        ->and($agreedPrices()->first())->toMatchArray(['name' => $asset->name, 'unit' => 'day', 'list_price' => 0.35, 'agreed_price' => 0.315]);

    $clause(100);

    expect($agreedPrices())->toBeEmpty();
});

test('show storage dashboard', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.dashboard'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Storage/RetinaStorageDashboard')
            ->has('rental_agreement')
            ->missing('discounts');
    });
});

test('show profile', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.profile.show'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('EditModel')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'retina.models.profile.update')
            );
    });
});

test('create rental agreement for 4th customer', function () {
    $rentalAgreement = StoreRentalAgreement::make()->action(
        $this->webUser->customer->fulfilmentCustomer,
        [
            'billing_cycle' => RentalAgreementBillingCycleEnum::MONTHLY,
            'state'         => RentalAgreementStateEnum::ACTIVE,
            'username'      => 'test',
            'email'         => 'hello@aiku.io',
        ]
    );

    expect($rentalAgreement)->toBeInstanceOf(RentalAgreement::class);
});

test('index pallets', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallets.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallets')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('index pallets sub nav storing', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallets.storing_pallets.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallets')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('index pallets sub nav returned', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallets.returned_pallets.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallets')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('index pallets sub nav in process', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallets.in_process_pallets.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallets')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('index pallets sub nav incidents', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallets.incidents_pallets.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallets')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('show pallet', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.pallets.show', [$this->pallet->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPallet')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->pallet->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet navigation stays inside its status bucket', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');

    $fulfilmentCustomer = $this->webUser->customer->fulfilmentCustomer;

    $storing = Pallet::where('fulfilment_customer_id', $fulfilmentCustomer->id)
        ->whereNotNull('slug')
        ->take(3)
        ->get();

    expect($storing)->not->toBeEmpty();

    Pallet::whereIn('id', $storing->pluck('id'))->update(['status' => PalletStatusEnum::STORING]);

    $other = Pallet::where('fulfilment_customer_id', $fulfilmentCustomer->id)
        ->whereNotIn('id', $storing->pluck('id'))
        ->whereNotNull('slug')
        ->first();

    if ($other) {
        $other->update(['status' => PalletStatusEnum::RETURNED]);
    }

    $storingSlugs = Pallet::whereIn('id', $storing->pluck('id'))->pluck('slug')->all();

    foreach ($storing as $pallet) {
        $response = $this->get(route('retina.fulfilment.storage.pallets.show', [$pallet->slug]).'?bucket=storing');

        $response->assertInertia(function (AssertableInertia $page) use ($storingSlugs, $other) {
            $navigation = $page->toArray()['props']['navigation'];

            foreach (['previous', 'next'] as $direction) {
                if ($navigation[$direction]) {
                    expect($navigation[$direction]['label'])->toBeIn($storingSlugs);

                    if ($other) {
                        expect($navigation[$direction]['label'])->not->toBe($other->slug);
                    }
                }
            }
        });
    }
});

test('edit pallet', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.pallets.edit', [$this->pallet->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has(
                'formData.args.updateRoute',
                fn (AssertableInertia $page) => $page
                    ->where('name', 'retina.models.pallet.update')
                    ->etc()
            );
    });
});

test('index pallet deliveries', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDeliveries')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('index pallet deliveries (tabs upload)', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.index', [
        'tab' => PalletDeliveriesTabsEnum::UPLOADS->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDeliveries')
            ->has('title')
            ->has('pageHead')
            ->has(PalletDeliveriesTabsEnum::UPLOADS->value);
    });
});

test('show pallet delivery (pallet tab)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.show', [$this->palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->slug)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet delivery (attachments tab)', function () {
    actingAs($this->webUser, 'retina');

    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.show', [
        $this->palletDelivery->slug,
        'tab' => PalletDeliveryTabsEnum::ATTACHMENTS->value
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->slug)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet delivery state in process', function () {
    actingAs($this->webUser, 'retina');

    $palletDelivery = $this->palletDelivery;

    if ($palletDelivery->state != PalletDeliveryStateEnum::IN_PROCESS) {
        $palletDelivery->update(['state' => PalletDeliveryStateEnum::IN_PROCESS]);
    }

    $palletDelivery->fulfilmentCustomer->rentalAgreement->update([
        'pallets_limit' => 10,
    ]);

    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.show', [$this->palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->slug)
                    ->etc()
            )
            ->has('tabs');
    });

    $palletDelivery->update(['state' => PalletDeliveryStateEnum::CONFIRMED]);
    $palletDelivery->fulfilmentCustomer->rentalAgreement->update([
        'pallets_limit' => null,
    ]);
});

test('show pallet delivery state booked in or booking in', function () {
    actingAs($this->webUser, 'retina');

    $palletDelivery = $this->palletDelivery;

    if ($palletDelivery->state != PalletDeliveryStateEnum::BOOKED_IN || $palletDelivery->state != PalletDeliveryStateEnum::BOOKING_IN) {
        $palletDelivery->update(['state' => PalletDeliveryStateEnum::BOOKED_IN]);
    }

    $response = $this->get(route('retina.fulfilment.storage.pallet_deliveries.show', [$this->palletDelivery->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletDelivery->slug)
                    ->etc()
            )
            ->has('tabs');
    });

    $palletDelivery->update(['state' => PalletDeliveryStateEnum::CONFIRMED]);
});

test('show pallet delivery (services tab)', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get('/app/fulfilment/storage/pallet-deliveries/'.$this->palletDelivery->slug.'?tab=services');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet delivery (physical goods tab)', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get('/app/fulfilment/storage/pallet-deliveries/'.$this->palletDelivery->slug.'?tab=physical_goods');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletDelivery')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show sysadmin dashboard', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.fulfilment.dashboard'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('SysAdmin/RetinaSysAdminDashboard');
    });
});

test('index pallet returns', function () {
    actingAs($this->webUser, 'retina');
    $this->withoutExceptionHandling();
    $response = $this->get(route('retina.fulfilment.storage.pallet_returns.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturns')
            ->has('title')
            ->has('pageHead')
            ->has('data');
    });
});

test('show pallet return (pallet tab)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.pallet_returns.show', [$this->palletReturn->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturn')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->where('pageHead.actions.0.type', 'button')
            ->where('pageHead.actions.0.key', 'upload')
            ->where('upload_pallet.upload_spreadsheet.required_fields', ['reference'])
            ->has('tabs');
    });
});

test('a return with SKOs opens on its SKO page with the upload button and its window', function () {
    $this->palletReturn->update(['type' => \App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum::STORED_ITEM]);
    actingAs($this->webUser, 'retina');

    $storedItemsRoute = route('retina.fulfilment.storage.pallet_returns.with-stored-items.show', [$this->palletReturn->slug]);
    $this->get(route('retina.fulfilment.storage.pallet_returns.show', [$this->palletReturn->slug]))->assertRedirect($storedItemsRoute);
    $response = $this->get($storedItemsRoute);

    $this->palletReturn->update(['type' => \App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum::PALLET]);

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Storage/RetinaPalletReturn')
        ->where('pageHead.actions.0.type', 'button')
        ->where('pageHead.afterTitle.label', "(Customer's SKOs)")
        ->where('pageHead.actions.0.key', 'upload')
        ->where('upload_pallet.upload_spreadsheet.required_fields', ['reference', 'quantity'])
        ->where('upload_pallet.upload_spreadsheet.route.upload.name', 'retina.models.pallet-return.pallet-return-item.upload'));
});

test('a file is refused once the return was submitted, also when it was submitted while the file waited', function () {
    actingAs($this->webUser, 'retina');
    \Illuminate\Support\Facades\Storage::fake('local');

    $state = $this->palletReturn->state;
    $file  = \Illuminate\Http\UploadedFile::fake()->createWithContent('pallets.csv', "reference\nany-pallet\n");
    $upload = \App\Actions\Helpers\Upload\StoreUpload::make()->fromFile($this->palletReturn->organisation, $file, [
        'model'       => 'PalletReturnItem',
        'parent_type' => 'PalletReturn',
        'parent_id'   => $this->palletReturn->id,
        'customer_id' => $this->palletReturn->fulfilmentCustomer->customer_id,
    ]);
    $upload->update(['web_user_id' => $this->webUser->id]);
    $import = new \App\Imports\Fulfilment\PalletReturnItemImport($this->palletReturn, $upload);
    $record = $upload->records()->create(['values' => ['reference' => 'any-pallet'], 'row_number' => 2]);

    \App\Models\Fulfilment\PalletReturn::whereKey($this->palletReturn->id)->update(['state' => \App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum::SUBMITTED]);

    $response = $this->postJson(route('retina.models.pallet-return.pallet-return-item.upload', [$this->palletReturn->id]), ['file' => $file]);
    $import->storeModel(collect(['reference' => 'any-pallet']), $record);

    \App\Models\Fulfilment\PalletReturn::whereKey($this->palletReturn->id)->update(['state' => $state]);

    $message = 'This order was already submitted and can no longer be changed here.';
    $response->assertStatus(422)->assertJsonPath('message', $message);
    expect($record->refresh()->errors)->toBe([$message]);
});

test('show pallet return (stored item tab)', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get('/app/fulfilment/storage/pallet-returns/'.$this->palletReturn->slug.'?tab=stored_items');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturn')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet return (services tab)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get('/app/fulfilment/storage/pallet-returns/'.$this->palletReturn->slug.'?tab=services');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturn')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('show pallet return (physical goods tab)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get('/app/fulfilment/storage/pallet-returns/'.$this->palletReturn->slug.'?tab=physical_goods');
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturn')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('tabs');
    });
});

test('index web users', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.web-users.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/RetinaWebUsers')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Users')
                    ->etc()
            )
            ->has('labels')
            ->has('data');
    });
});

test('create web user', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.web-users.create'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('CreateModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Create User')
                    ->etc()
            )
            ->has('formData');
    });
});

test('edit sysadmin settings', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.settings.edit'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Account settings')
                    ->etc()
            )
            ->has('formData');
    });
});

test('index stored items', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItems')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'SKOs')
                    ->etc()
            )
            ->has('data');
    });
});

test('index stored item audits', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items_audits.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItemsAudits')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'stored item audits')
                    ->etc()
            )
            ->has('data');
    });
});

test('show stored item audit', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items_audits.show', [
        $this->storedItemAudit->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItemsAudit')
            ->has('title')
            ->has('breadcrumbs')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', "SKOs audit")
                    ->etc()
            )
            ->has('pallets')
            ->has('data');
    });
});

test('show dropshipping dashboard', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.dropshipping.customer_sales_channels.create'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Dropshipping/DropshippingCreateChannel');
    });
});

test('index pricing (goods)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.pricing.goods'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Pricing/RetinaGoods')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Goods')
                    ->etc()
            )
            ->has('data');
    });
});

test('index pricing (services)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.pricing.services'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Pricing/RetinaServices')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Services')
                    ->etc()
            )
            ->has('data');
    });
});

test('index pricing (rentals)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.pricing.rentals'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Pricing/RetinaRentals')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Rentals')
                    ->etc()
            )
            ->has('data');
    });
});

test('index spaces', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.spaces.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Space/RetinaSpaces')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Spaces')
                    ->etc()
            )
            ->has('data');
    });
});

test('show space', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.spaces.show', [$this->space->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Space/RetinaSpace')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->space->reference)
                    ->etc()
            )
            ->has('tabs')
            ->has('showcase');
    });
});

test('show billing dashboard', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.billing.dashboard'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Billing/RetinaBillingDashboard');
    });
});

test('index invoices', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.billing.invoices.index'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Billing/RetinaInvoices')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Invoices')
                    ->etc()
            )
            ->has('data');
    });
});

test('invoices are filtered and exported by date', function (string $routePrefix) {
    actingAs($this->webUser, 'retina');
    $storeInvoice = fn (string $reference, string $date) => \App\Actions\Accounting\Invoice\StoreInvoice::make()->action(
        $this->customer,
        array_merge(\App\Models\Accounting\Invoice::factory()->definition(), ['reference' => $reference, 'date' => $date])
    );
    $suffix  = Str::random(6);
    $inside  = $storeInvoice("in-$suffix", '2001-03-31 18:00:00');
    $earlier  = $storeInvoice("in2-$suffix", '2001-03-01 00:00:00');
    $storeInvoice("out-$suffix", '2001-04-01 00:00:00');
    $otherCustomer = StoreCustomer::make()->action($this->customer->shop, Customer::factory()->definition());
    createInvoiceFor($otherCustomer, $this->customer->shop, '2001-03-15 12:00:00', 10);
    $dates = ['startDate' => '2001-03-01', 'endDate' => '2001-03-31'];

    $unfinished = $storeInvoice("in1-$suffix", '2001-03-10 12:00:00');
    $nextInvoice = fn () => $this->get(route("$routePrefix.show", $inside->slug))->assertOk()->viewData('page')['props']['navigation']['next']['label'] ?? null;
    $this->get(route("$routePrefix.index", $dates))->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 3));
    expect($nextInvoice())->toBe($unfinished->reference);
    $unfinished->updateQuietly(['in_process' => true]);
    expect($nextInvoice())->toBe($earlier->reference);

    $directLinks = [
        "$routePrefix.show",
        'retina.dropshipping.invoices.show',
        'retina.ecom.invoices.pdf',
        'retina.fulfilment.billing.invoices.download',
        'retina.fulfilment.billing.invoices.invoice-transactions.export',
    ];
    foreach ($directLinks as $directLink) {
        $parameters = ['type' => 'csv'];
        $this->get(route($directLink, ['invoice' => $inside->slug, ...$parameters]))->assertOk();
        $this->get(route($directLink, ['invoice' => $unfinished->slug, ...$parameters]))->assertForbidden();
    }

    $this->get(route('retina.dropshipping.invoices.index', $dates))->assertInertia(fn (AssertableInertia $page) => $page->has('data.data', 2));
    $this->get(route("$routePrefix.index", $dates))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Billing/RetinaInvoices')
            ->has('data.data', 2)
            ->where('data.data.0.reference', $inside->reference)
            ->where('data.data.1.reference', $earlier->reference)
    );

    $printed = [];
    \Illuminate\Support\Facades\Event::listen('composing: invoices.templates.pdf.invoice', function ($view) use (&$printed) {
        $printed[] = $view->getData()['invoice']->reference;
    });
    $response = $this->get(route("$routePrefix.export", $dates))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($printed)->toBe([$earlier->reference, $inside->reference])
        ->and($response->getContent())->toStartWith('%PDF');

    $printedForDropshipping = [];
    \Illuminate\Support\Facades\Event::listen('composing: invoices.templates.pdf.dropshipping_invoice', function ($view) use (&$printedForDropshipping) {
        $printedForDropshipping[] = $view->getData()['invoice']->reference;
    });
    $this->get(route('retina.dropshipping.invoices.export', $dates))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($printedForDropshipping)->toEqualCanonicalizing([$earlier->reference, $inside->reference]);

    $this->get(route("$routePrefix.export", ['startDate' => '1999-01-01', 'endDate' => '1999-01-02']))->assertNotFound();
    $this->getJson(route("$routePrefix.export", ['startDate' => 'nonsense', 'endDate' => '2001-03-31']))->assertUnprocessable();

    foreach (range(1, 99) as $ignored) {
        createInvoiceFor($this->customer, $this->customer->shop, '2001-03-20 12:00:00', 10);
    }
    $this->get(route("$routePrefix.export", $dates))->assertUnprocessable();

    foreach (range(1, 400) as $ignored) {
        createInvoiceFor($this->customer, $this->customer->shop, '2001-03-20 12:00:00', 10);
    }
    $this->get(route('retina.dropshipping.invoices.index', $dates))->assertInertia(fn (AssertableInertia $page) => $page->where('exportMax', 500));
    $this->get(route('retina.dropshipping.invoices.export', $dates))->assertUnprocessable();

    \App\Models\Accounting\Invoice::whereIn('customer_id', [$this->customer->id, $otherCustomer->id])->whereYear('date', 2001)->forceDelete();
})->with(['retina.fulfilment.billing.invoices', 'retina.ecom.invoices']);

test('show next bill', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.billing.next_recurring_bill'));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Billing/RetinaRecurringBill')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->etc()
            )
            ->has('currency')
            ->has('box_stats')
            ->has('tabs');
    });
});


test('show pallet return with stored item', function () {
    $this->withoutExceptionHandling();
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.storage.pallet_returns.with-stored-items.show', [
        $this->palletReturn->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaPalletReturn')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->palletReturn->reference)
                    ->etc()
            )
            ->has('box_stats')
            ->has('notes_data')
            ->has('tabs');
    });
});

test('show stored item', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.show', [
        $this->storedItem->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItem')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has('showcase')
            ->has('tabs');
    });
});

test('show stored item (tab pallets)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.show', [
        $this->storedItem->slug,
        'tab' => StoredItemTabsEnum::PALLETS->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItem')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has(StoredItemTabsEnum::PALLETS->value)
            ->has('tabs');
    });
});

test('show stored item (tab audits)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.show', [
        $this->storedItem->slug,
        'tab' => StoredItemTabsEnum::AUDITS->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItem')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has(StoredItemTabsEnum::AUDITS->value)
            ->has('tabs');
    });
});

test('show stored item (tab movements)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.show', [
        $this->storedItem->slug,
        'tab' => StoredItemTabsEnum::MOVEMENTS->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItem')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has(StoredItemTabsEnum::MOVEMENTS->value)
            ->has('tabs');
    });
});

test('show stored item (tab history)', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.fulfilment.itemised_storage.stored_items.show', [
        $this->storedItem->slug,
        'tab' => StoredItemTabsEnum::HISTORY->value
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Storage/RetinaStoredItem')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->storedItem->slug)
                    ->etc()
            )
            ->has(StoredItemTabsEnum::HISTORY->value)
            ->has('tabs');
    });
});

test('show web user', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.web-users.show', [
        $this->webUser->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('SysAdmin/RetinaWebUser')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $this->webUser->username)
                    ->etc()
            )
            ->has('data');
    });
});

test('edit web user', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->get(route('retina.sysadmin.web-users.edit', [
        $this->webUser->slug
    ]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('EditModel')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', 'Edit web user')
                    ->etc()
            )
            ->has('formData');
    });
});

test('root web user can update own customer', function () {
    actingAs($this->webUser, 'retina');
    $response = $this->patch(route('retina.models.customer.update', $this->customer->id), [
        'contact_name' => 'Updated Contact Name',
    ]);
    $response->assertRedirect();
    expect($this->customer->refresh()->contact_name)->toBe('Updated Contact Name');
});

test('registration and the customer area refuse an email that is not one valid address', function (string $email) {
    $this->post(route('retina.register_from_standalone.store'), ['email' => $email])->assertSessionHasErrors('email');

    actingAs($this->webUser, 'retina');
    $emailBefore = $this->customer->email;
    $this->patch(route('retina.models.customer.update', $this->customer->id), ['email' => $email])->assertSessionHasErrors('email');
    $this->patch(route('retina.models.profile.update'), ['email' => $email])->assertSessionHasErrors('email');

    expect($this->customer->refresh()->email)->toBe($emailBefore);
})->with(['a@acme.test / b@acme.test', 'a @acme.test', 'a@acme']);

test('the customer area saves a valid email', function () {
    actingAs($this->webUser, 'retina');
    $this->patch(route('retina.models.customer.update', $this->customer->id), ['email' => 'anna.b+bills@mail.acme.co.uk'])->assertSessionHasNoErrors();

    expect($this->customer->refresh()->email)->toBe('anna.b+bills@mail.acme.co.uk');
});

test('web user cannot update another customer', function () {
    actingAs($this->webUser, 'retina');
    $otherCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action(
        $this->fulfilment->shop,
        \App\Models\CRM\Customer::factory()->definition()
    );
    $originalContactName = $otherCustomer->contact_name;
    $response = $this->patch(route('retina.models.customer.update', $otherCustomer->id), [
        'contact_name' => 'Should Not Update',
    ]);
    $response->assertForbidden();
    expect($otherCustomer->refresh()->contact_name)->toBe($originalContactName);
});

test('retina lists the pallets of the customer own pallet return and refuses the pallet return of another customer', function () {
    actingAs($this->webUser, 'retina');
    $otherCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action(
        $this->fulfilment->shop,
        \App\Models\CRM\Customer::factory()->definition()
    );
    $otherPalletReturn = StorePalletReturn::make()->action($otherCustomer->fulfilmentCustomer, [
        'warehouse_id' => $this->warehouse->id,
        'state'        => PalletReturnStateEnum::IN_PROCESS,
    ]);

    $this->getJson(route('retina.json.pallet-return.pallets.index', $otherPalletReturn->slug))->assertForbidden();
    $this->getJson(route('retina.json.pallet-return.pallets.index', $this->palletReturn->slug))->assertOk();
});

test('retina fulfilment writes refuse the pallet return, pallet delivery and stored item of another customer and let the owner through', function () {
    \Illuminate\Support\Facades\Queue::fake();
    actingAs($this->webUser, 'retina');

    $otherFulfilmentCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action(
        $this->fulfilment->shop,
        \App\Models\CRM\Customer::factory()->definition()
    )->fulfilmentCustomer;

    $other = [
        'palletReturn'   => StorePalletReturn::make()->action($otherFulfilmentCustomer, ['warehouse_id' => $this->warehouse->id, 'state' => PalletReturnStateEnum::IN_PROCESS]),
        'palletDelivery' => StorePalletDelivery::make()->action($otherFulfilmentCustomer, ['warehouse_id' => $this->warehouse->id, 'state' => PalletDeliveryStateEnum::IN_PROCESS]),
        'storedItem'     => StoreStoredItem::make()->action($otherFulfilmentCustomer, ['reference' => 'other-stored-item']),
    ];
    $own = [
        'palletReturn'   => $this->palletReturn,
        'palletDelivery' => $this->palletDelivery,
        'storedItem'     => $this->storedItem,
    ];

    $writes = [
        ['post', 'retina.models.pallet-return.attachment.attach', 'palletReturn'],
        ['post', 'retina.models.pallet-return.transaction.store', 'palletReturn'],
        ['post', 'retina.models.pallet-return.pallet-return-item.upload', 'palletReturn'],
        ['patch', 'retina.models.pallet-return.address.switch', 'palletReturn'],
        ['post', 'retina.fulfilment.dropshipping.customer_sales_channels.shipment.store_tiktok', 'palletReturn'],
        ['post', 'retina.models.pallet-delivery.attachment.attach', 'palletDelivery'],
        ['post', 'retina.models.pallet-delivery.transaction.store', 'palletDelivery'],
        ['patch', 'retina.models.stored-items.update', 'storedItem'],
    ];

    foreach ($writes as [$verb, $routeName, $parameter]) {
        $route = app('router')->getRoutes()->getByName($routeName);
        $key   = fn (array $models) => $models[$parameter]->getAttribute($route->bindingFieldFor($parameter) ?? $models[$parameter]->getRouteKeyName());

        expect($this->json($verb, route($routeName, $key($other)))->status())->toBe(403, $routeName.' with the record of another customer')
            ->and($this->json($verb, route($routeName, $key($own)))->status())->not->toBe(403, $routeName.' with the customer own record');
    }
});

test('retina fulfilment read routes refuse the pallets, spaces, stored items and exports of another customer and let the owner through', function () {
    actingAs($this->webUser, 'retina');

    $otherFulfilmentCustomer = \App\Actions\CRM\Customer\StoreCustomer::make()->action(
        $this->fulfilment->shop,
        \App\Models\CRM\Customer::factory()->definition()
    )->fulfilmentCustomer;
    $otherPalletDelivery = StorePalletDelivery::make()->action($otherFulfilmentCustomer, ['warehouse_id' => $this->warehouse->id, 'state' => PalletDeliveryStateEnum::IN_PROCESS]);

    $other = [
        'fulfilmentCustomer' => $otherFulfilmentCustomer,
        'palletDelivery'     => $otherPalletDelivery,
        'pallet'             => StoreRetinaPalletFromDelivery::make()->action($otherPalletDelivery, ['type' => PalletTypeEnum::PALLET, 'customer_reference' => 'other-ref', 'notes' => 'other notes']),
        'storedItem'         => StoreStoredItem::make()->action($otherFulfilmentCustomer, ['reference' => 'other-read-item']),
    ];
    $own = [
        'fulfilmentCustomer' => $this->customer->fulfilmentCustomer,
        'palletDelivery'     => $this->palletDelivery,
        'pallet'             => $this->pallet,
        'storedItem'         => $this->storedItem,
    ];

    foreach ([$own['pallet'], $other['pallet']] as $pallet) {
        $pallet->slug ?: $pallet->update(['slug' => 'read-pallet-'.$pallet->id]);
    }

    foreach ([
        'retina.fulfilment.itemised_storage.stored-items.pdf.export'                  => 'fulfilmentCustomer',
        'retina.fulfilment.storage.pallet_returns.pallets.uploads.templates'          => 'fulfilmentCustomer',
        'retina.fulfilment.storage.pallet_returns.stored-items.uploads.templates'     => 'fulfilmentCustomer',
        'retina.fulfilment.itemised_storage.stored_items.show'                        => 'storedItem',
        'retina.fulfilment.storage.pallets.show'                                      => 'pallet',
        'retina.fulfilment.storage.pallets.edit'                                      => 'pallet',
        'retina.models.pallet-delivery.pdf'                                           => 'palletDelivery',
    ] as $routeName => $parameter) {
        $route = app('router')->getRoutes()->getByName($routeName);
        $key   = fn (array $models) => $models[$parameter]->getAttribute($route->bindingFieldFor($parameter) ?? $models[$parameter]->getRouteKeyName());

        expect($this->get(route($routeName, $key($other)))->getStatusCode())->toBe(403, $routeName.' with the record of another customer')
            ->and($this->get(route($routeName, $key($own)))->getStatusCode())->not->toBe(403, $routeName.' with the customer own record');
    }
});

test('logging in flags the browser so the storefront can paint logged in before the first hit lands', function () {
    $this->webUser->update(['password' => \Illuminate\Support\Facades\Hash::make('test')]);

    $response = $this->post(route('retina.login.store'), [
        'username' => $this->webUser->username,
        'password' => 'test',
    ]);

    $response->assertSuccessful();

    $authCookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'iris_vua');

    expect($authCookie)->not->toBeNull()
        ->and($authCookie->isHttpOnly())->toBeFalse()
        ->and($authCookie->getExpiresTime())->toBeLessThanOrEqual(now()->addMinutes(config('session.lifetime') + 1)->timestamp);
});

test('logging in with remember me keeps the storefront flag as long as the remember me cookie', function () {
    $this->webUser->update(['password' => \Illuminate\Support\Facades\Hash::make('test')]);

    $response = $this->post(route('retina.login.store'), [
        'username' => $this->webUser->username,
        'password' => 'test',
        'remember' => true,
    ]);

    $response->assertSuccessful();

    $authCookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'iris_vua');

    expect($authCookie)->not->toBeNull()
        ->and($authCookie->getExpiresTime())->toBeGreaterThan(now()->addDays(399)->timestamp);
});

test('resetting the password signs out every remembered device and remembers this one', function () {
    $this->webUser->updateQuietly(['remember_token' => 'remembered-on-another-device']);
    $token = Str::random(26);
    $reset = \App\Models\CRM\WebUserPasswordReset::create([
        'website_id'  => $this->website->id,
        'web_user_id' => $this->webUser->id,
        'token'       => \Illuminate\Support\Facades\Hash::make($token),
    ]);

    $response = $this->patch(route('retina.reset-password.update'), [
        'token'                      => $token,
        'web_user_password_reset_id' => $reset->id,
        'password'                   => 'new-password',
    ]);

    $response->assertRedirect(route('retina.dashboard.show'));
    expect($this->webUser->fresh()->remember_token)->not->toBe('remembered-on-another-device')
        ->and(collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_retina_')))->not->toBeNull();
});

test('a reset password link with a mangled id redirects to the error page instead of failing', function () {
    auth('retina')->logout();

    $this->get(route('retina.reset-password.show', ['id' => '7346~~', 'token' => Str::random(26)]))
        ->assertRedirect();
});

test('only the main user manages the customer web users, and the main user can not be disabled or deleted', function () {
    $this->webUser->updateQuietly(['is_root' => true, 'status' => true]);
    $mainUser = $this->webUser;

    $staffUser = StoreRetinaWebUser::make()->action($this->customer, [
        'username' => 'staff-'.Str::lower(Str::random(6)),
        'email'    => Str::random(8).'@example.com',
        'password' => 'secret',
    ]);

    $otherCustomer = StoreCustomer::make()->action($this->fulfilment->shop, Customer::factory()->definition());
    $otherWebUser  = StoreWebUser::make()->action($otherCustomer, [
        'username' => 'other-'.Str::lower(Str::random(6)),
        'email'    => Str::random(8).'@example.com',
        'password' => 'secret',
    ]);

    actingAs($staffUser, 'retina');
    $this->patch(route('retina.models.web-users.update', $mainUser->id), ['contact_name' => 'Hijacked'])->assertForbidden();
    $this->delete(route('retina.models.web-users.delete', $mainUser->id))->assertForbidden();
    expect($mainUser->fresh()->contact_name)->not->toBe('Hijacked');

    actingAs($mainUser, 'retina');
    $this->get(route('retina.sysadmin.web-users.show', $otherWebUser->slug))->assertForbidden();
    $this->get(route('retina.sysadmin.web-users.edit', $otherWebUser->slug))->assertForbidden();
    $this->patch(route('retina.models.web-users.update', $otherWebUser->id), ['status' => false])->assertForbidden();
    expect($otherWebUser->fresh()->status)->toBeTrue();

    $this->get(route('retina.sysadmin.web-users.edit', $mainUser->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('EditModel')->count('formData.blueprint', 1));
    $this->get(route('retina.sysadmin.web-users.edit', $staffUser->slug))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('EditModel')->count('formData.blueprint', 2));

    $this->patch(route('retina.models.web-users.update', $staffUser->id), ['status' => false])->assertSessionHasNoErrors();
    expect($staffUser->fresh()->status)->toBeFalse();

    $this->patch(route('retina.models.web-users.update', $mainUser->id), ['status' => false])->assertSessionHasErrors('status');
    expect($mainUser->fresh()->status)->toBeTrue();

    $this->delete(route('retina.models.web-users.delete', $mainUser->id))->assertSessionHasErrors('web_user');
    expect(WebUser::find($mainUser->id))->not->toBeNull();

    $retinaSessionKey = 'login_retina_'.sha1(SessionGuard::class);
    $fromStorefront   = ['Referer' => 'http://localhost/app'];

    auth()->forgetGuards();
    $this->withSession([$retinaSessionKey => $mainUser->id])->get(route('retina.dashboard.show'))->assertOk();

    auth()->forgetGuards();
    $this->withSession([$retinaSessionKey => $mainUser->id])->getJson(route('retina.api.profile'), $fromStorefront)->assertOk();

    auth()->forgetGuards();
    $this->withSession([$retinaSessionKey => $staffUser->id])->get(route('retina.dashboard.show'))->assertRedirect(route('retina.login.show'));

    auth()->forgetGuards();
    $this->withSession([$retinaSessionKey => $staffUser->id])->getJson(route('retina.api.profile'), $fromStorefront)->assertUnauthorized();

    auth()->forgetGuards();
    actingAs($mainUser, 'retina');
    $this->delete(route('retina.models.web-users.delete', $staffUser->id))->assertRedirect(route('retina.sysadmin.web-users.index'));
    expect(WebUser::withTrashed()->find($staffUser->id))->toBeNull();
});

test('portal orders list shows the SKOs, the dispatch date and the tracking of each order', function () {
    actingAs($this->webUser, 'retina');

    $response = $this->get(route('retina.fulfilment.storage.pallet_returns.index'));

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('Storage/RetinaPalletReturns')
            ->has('data.data.0.unique_stored_item_count')
            ->has('data.data.0.dispatched_at')
            ->has('data.data.0.tracking')
            ->has('data.data.0.is_collection');
    });
});

test('portal refuses to submit an order with nothing on it', function () {
    actingAs($this->webUser, 'retina');

    $emptyReturn = StorePalletReturn::make()->action($this->customer->fulfilmentCustomer, [
        'warehouse_id' => $this->warehouse->id,
        'state'        => PalletReturnStateEnum::IN_PROCESS,
    ]);
    expect($emptyReturn->items()->exists())->toBeFalse();

    $this->post(route('retina.models.pallet-return.submit', $emptyReturn->id))
        ->assertSessionHasErrors('message');

    expect($emptyReturn->refresh()->state)->toBe(PalletReturnStateEnum::IN_PROCESS);
});

test('one send items button picks the dispatch the customer can use', function () {
    $customerWith = fn (int $pallets, int $palletsWithItems) => (new FulfilmentCustomer())->forceFill([
        'number_pallets_status_storing'                  => $pallets,
        'number_pallets_with_stored_items_state_storing' => $palletsWithItems,
    ]);
    $summary = fn (array $actions) => collect($actions)->map(fn ($action) => [$action['label'], $action['route']['name'], $action['disabled'] ?? false])->all();

    expect($summary(GetRetinaDispatchActions::run($customerWith(3, 2), false)))->toBe([
        ['Send items', 'retina.models.pallet-return-stored-items.store', false],
        ['Return whole pallets', 'retina.models.pallet-return.store', false],
    ])
        ->and($summary(GetRetinaDispatchActions::run($customerWith(3, 0), false)))->toBe([
            ['Send items', 'retina.models.pallet-return.store', false],
        ])
        ->and(GetRetinaDispatchActions::run($customerWith(0, 0), false))->toBe([])
        ->and($summary(GetRetinaDispatchActions::run($customerWith(0, 0), true)))->toBe([
            ['Send items', 'retina.models.pallet-return-stored-items.store', true],
        ]);
});

test('a fulfilment customer downloads the PDF list of the stored items, and the single stored item label still prints', function () {
    actingAs($this->webUser, 'retina');

    $fulfilmentCustomer = $this->customer->fulfilmentCustomer;
    $storedItem         = StoreStoredItem::make()->action($fulfilmentCustomer, ['reference' => 'pdf-list-item'])->refresh();
    $this->pallet->storedItems()->syncWithoutDetaching([$storedItem->id => ['quantity' => 7]]);

    $listData = null;
    \Illuminate\Support\Facades\View::composer('pickings.templates.pdf.stored-items', function ($view) use (&$listData) {
        $listData = $view->getData();
    });

    $response = $this->get(route('retina.fulfilment.itemised_storage.stored-items.pdf.export', ['fulfilmentCustomer' => $fulfilmentCustomer->id, 'type' => 'pdf']));

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF')
        ->and($listData['stored_items']->pluck('id')->sort()->values()->all())
        ->toBe(StoredItem::where('fulfilment_customer_id', $fulfilmentCustomer->id)->orderBy('id')->pluck('id')->all())
        ->and(preg_replace('/\s+/', ' ', view('pickings.templates.pdf.stored-items', $listData)->render()))
        ->toStartWith('<!DOCTYPE html>')
        ->toContain('pdf-list-item')
        ->toContain($this->pallet->reference.' | 7.00 Qty')
        ->toContain($storedItem->state->labelGenerated());

    $label = \App\Actions\Fulfilment\StoredItem\PdfStoredItem::make()->handle($storedItem);

    expect($label->getStatusCode())->toBe(200)
        ->and($label->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($label->getContent())->toStartWith('%PDF');
});

test('the storage dashboard is not found for a customer without a fulfilment customer', function () {
    $customer = StoreCustomer::make()->action($this->fulfilment->shop, Customer::factory()->definition());
    $webUser  = StoreWebUser::make()->action($customer, [
        'username' => 'no-fulfilment-customer',
        'password' => 'test',
    ]);
    $customer->fulfilmentCustomer->delete();

    actingAs($webUser->fresh(), 'retina');

    $this->get(route('retina.fulfilment.storage.dashboard'))->assertNotFound();
});
