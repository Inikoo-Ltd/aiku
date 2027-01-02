<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 26 Nov 2024 21:37:12 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\External\Faire\UpdateFaireOrder;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateOffersData;
use App\Actions\Catalogue\Shop\Seeders\SeedShopOfferCampaigns;
use App\Actions\CRM\Customer\UpdateCustomer;
use App\Actions\CRM\Customer\UpdateCustomerLastInvoicedDate;
use App\Actions\Discounts\Offer\ActivateOffer;
use App\Actions\Discounts\Offer\ActivateScheduledOffers;
use App\Actions\Discounts\Offer\DeleteOffer;
use App\Actions\Discounts\Offer\FinishOffer;
use App\Actions\Discounts\Offer\GetOfferCalendarData;
use App\Actions\Discounts\Offer\HydrateOffers;
use App\Actions\Discounts\Offer\Hydrators\OfferTimeSeriesHydrateNumberRecords;
use App\Actions\Discounts\Offer\ProcessOfferTimeSeriesRecords;
use App\Actions\Discounts\Offer\Search\ReindexOfferSearch;
use App\Actions\Discounts\Offer\SetOfferAsPermanent;
use App\Actions\Discounts\Offer\StoreBuyXGetCheapestFree;
use App\Actions\Discounts\Offer\StoreCustomerOffers;
use App\Actions\Discounts\Offer\StoreDiscountShipping;
use App\Actions\Discounts\Offer\StoreFirstOrderBonus;
use App\Actions\Discounts\Offer\StoreGiftsOffers;
use App\Actions\Discounts\Offer\StoreOffer;
use App\Actions\Discounts\Offer\StoreProductCategoryDiscount;
use App\Actions\Discounts\Offer\StoreProductDiscount;
use App\Actions\Discounts\Offer\StoreProductStepDiscount;
use App\Actions\Discounts\Offer\StoreProductsStepDiscount;
use App\Actions\Discounts\Offer\StoreShopOffer;
use App\Actions\Discounts\Offer\StoreVoucherOffers;
use App\Actions\Discounts\Offer\SuspendOffer;
use App\Actions\Discounts\Offer\UpdateOffer;
use App\Actions\Discounts\Offer\UpdateOfferAllowanceSignature;
use App\Actions\Discounts\Offer\UpdateOfferStatusFromDates;
use App\Actions\Discounts\Offer\UpdateTriggerModelOffersData;
use App\Actions\Discounts\Offer\VolGr\FinishVolumeGrOfferFromMaster;
use App\Actions\Discounts\Offer\VolGr\StoreGrAmnesty;
use App\Actions\Discounts\Offer\VolGr\StoreVolGrGift;
use App\Actions\Discounts\Offer\VolGr\StoreVolumeGRDiscount;
use App\Actions\Discounts\Offer\VolGr\UpdateVolGrGift;
use App\Actions\Discounts\Offer\VolGr\UpdateVolumeGrOfferFromMaster;
use App\Actions\Discounts\OfferAllowance\Hydrators\OfferAllowanceHydrateInvoices;
use App\Actions\Discounts\OfferAllowance\Hydrators\OfferAllowanceHydrateOrders;
use App\Actions\Discounts\OfferAllowance\StoreOfferAllowance;
use App\Actions\Discounts\OfferAllowance\UpdateOfferAllowance;
use App\Actions\Discounts\OfferCampaign\HydrateOfferCampaigns;
use App\Actions\Discounts\OfferCampaign\ProcessOfferCampaignTimeSeriesRecords;
use App\Actions\Discounts\OfferCampaign\Search\ReindexOfferCampaignSearch;
use App\Actions\Discounts\OfferCampaign\StoreProductOffers;
use App\Actions\Billables\ShippingZone\StoreShippingZone;
use App\Actions\Ordering\Order\UpdateOrderDeliveryAddress;
use App\Models\Helpers\Country;
use App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema;
use App\Actions\Catalogue\Collection\AttachModelToCollection;
use App\Actions\Catalogue\Collection\StoreCollection;
use App\Actions\Catalogue\Product\StoreProduct;
use App\Actions\Catalogue\Product\UpdateProduct;
use App\Actions\Catalogue\Product\UpdateProductFamily;
use App\Actions\Catalogue\ProductCategory\StoreProductCategory;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Masters\MasterProductCategory\StoreMasterFamily;
use App\Actions\Ordering\Order\UpdateState\SubmitOrder;
use App\Actions\Masters\MasterShop\StoreMasterShop;
use App\Actions\Ordering\Order\AddVoucherToOrder;
use App\Actions\Ordering\Order\CalculateOrderDiscounts;
use App\Actions\Iris\Basket\GetBasketBonusStockPreview;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateCategoriesData;
use App\Actions\Ordering\Order\Hydrators\OrderHydrateTransactions;
use App\Actions\Ordering\Order\CalculateOrderShipping;
use App\Actions\Ordering\Order\CalculateOrderTotalAmounts;
use App\Actions\Ordering\Order\RemoveVoucherFromOrder;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Ordering\Order\UpdateState\SendOrderBackToBasket;
use App\Actions\Ordering\Order\Watcher\FixMiscalculatedTransactionAmounts;
use App\Actions\Ordering\Transaction\DeleteTransaction;
use App\Actions\Ordering\Transaction\StoreTransaction;
use App\Actions\Ordering\Transaction\SyncBasketLinesWithProductStock;
use App\Actions\Ordering\Transaction\UpdateTransaction;
use App\Actions\Ordering\Transaction\UpdateTransactionDiscretionaryDiscount;
use App\Actions\SysAdmin\GetSectionRoute;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Models\SysAdmin\User;
use App\Enums\Analytics\AikuSection\AikuSectionEnum;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Enums\Inventory\OrgStock\OrgStockStateEnum;
use App\Models\Inventory\OrgStock;
use App\Actions\Catalogue\Product\Json\GetDiscontinuingProductsInFamily;
use App\Enums\Catalogue\ProductCategory\ProductCategoryTypeEnum;
use App\Enums\Discounts\Offer\OfferDurationEnum;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Discounts\Offer\OfferTypeEnum;
use App\Enums\Discounts\OfferAllowance\OfferAllowanceStateEnum;
use App\Enums\Discounts\OfferAllowance\OfferAllowanceTargetTypeEnum;
use App\Enums\Discounts\OfferAllowance\OfferAllowanceType;
use App\Enums\Discounts\OfferCampaign\OfferCampaignTypeEnum;
use App\Enums\Helpers\TimeSeries\TimeSeriesFrequencyEnum;
use App\Enums\Ordering\Order\OrderShippingEngineEnum;
use App\Actions\Ordering\Order\SweepGoldRewardWindowBaskets;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Enums\Ordering\Transaction\TransactionStateEnum;
use App\Enums\Ordering\Transaction\TransactionStatusEnum;
use App\Models\Analytics\AikuScopedSection;
use App\Models\Catalogue\Collection;
use App\Models\CRM\Customer;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Discounts\Offer;
use App\Models\Discounts\OfferAllowance;
use App\Models\Discounts\OfferCampaign;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use Illuminate\Support\Arr;
use App\Jobs\BoundedUniqueJobDecorator;
use App\Actions\Ordering\Order\CleanFinishedVouchers;
use App\Actions\Accounting\InvoiceCategory\RedoInvoiceCategoryTimeSeries;
use Carbon\Carbon;
use App\Models\Helpers\Timezone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeAll(function () {
    loadDBWithShop();
});


beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    $this->group      = $this->organisation->group;
    $this->adminGuest = createAdminGuest($this->organisation->group);

    list(
        $this->tradeUnit,
        $this->product
    ) = createProduct($this->shop);

    $this->customer = createCustomer($this->shop);


    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Grp')]
    );
    actingAs($this->adminGuest->getUser());
});


test('seed offer campaigns', function () {
    $shop = $this->shop;
    SeedShopOfferCampaigns::run($shop);
    $this->artisan('shop:seed_offer_campaigns')->assertSuccessful();

    $this->group->refresh();
    $this->organisation->refresh();

    expect($this->group->discountsStats->number_offer_campaigns)->toBe(12)
        ->and($this->group->discountsStats->number_current_offer_campaigns)->toBe(11)
        ->and($this->group->discountsStats->number_offer_campaigns_offers_state_in_process)->toBe(12)
        ->and($this->organisation->discountsStats->number_offer_campaigns)->toBe(12)
        ->and($this->organisation->discountsStats->number_current_offer_campaigns)->toBe(11)
        ->and($this->organisation->discountsStats->number_offer_campaigns_offers_state_in_process)->toBe(12)
        ->and($shop->discountsStats->number_offer_campaigns)->toBe(12)
        ->and($shop->discountsStats->number_current_offer_campaigns)->toBe(11)
        ->and($shop->discountsStats->number_offer_campaigns_offers_state_in_process)->toBe(12);
});

test('create offer', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());
    $offerCampaign->refresh();
    $this->group->refresh();
    $this->organisation->refresh();

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offerCampaign->stats->number_offers)->toBe(1)
        ->and($this->group->discountsStats->number_offers)->toBe(2)
        ->and($this->organisation->discountsStats->number_offers)->toBe(2)
        ->and($offerCampaign->shop->discountsStats->number_offers)->toBe(2);

    return $offer;
});

test('an offer viewer sees offers and campaigns but cannot change them', function (Offer $offer) {
    $user          = $this->adminGuest->getUser();
    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, [\App\Enums\SysAdmin\Authorisation\RolesEnum::getRoleName(\App\Enums\SysAdmin\Authorisation\RolesEnum::CUSTOMER_SERVICE_VIEWER->value, $this->shop)]);

    $offerPage = get(route('grp.org.shops.show.discounts.campaigns.offer.show', [$this->organisation->slug, $this->shop->slug, $offer->offerCampaign->slug, $offer->slug]))->assertOk();
    expect($offerPage->viewData('page')['props']['pageHead']['actions'])->toBeEmpty();

    $campaignPage = get(route('grp.org.shops.show.discounts.campaigns.show', [$this->organisation->slug, $this->shop->slug, $offer->offerCampaign->slug]))->assertOk();
    expect($campaignPage->viewData('page')['props']['can_edit'])->toBeFalse();

    post(route('grp.models.shop_offer.store', ['shop' => $this->shop->id]), [])->assertForbidden();
    post(route('grp.models.offer.finish', ['offer' => $offer->id]))->assertForbidden();
    post(route('grp.models.offer.delete', ['offer' => $offer->id]))->assertForbidden();

    actingAsUserWithRoles($user, $originalRoles);
})->depends('create offer');

test('marketing staff of another shop read offers and campaigns but change nothing, and other staff do not', function (Offer $offer) {
    $user                = $this->adminGuest->getUser();
    $originalRoles       = $user->roles->pluck('name')->toArray();
    $originalPermissions = $user->getDirectPermissions()->pluck('name')->all();
    $parameters          = [$this->organisation->slug, $this->shop->slug];

    setPermissionsTeamId($user->group_id);
    $permissionClass = app(\Spatie\Permission\PermissionRegistrar::class)->getPermissionClass();
    if (!$permissionClass::where('name', 'marketing.999999999.view')->exists()) {
        $permissionClass::where('name', "marketing.{$this->shop->id}.view")->firstOrFail()->replicate()->fill(['name' => 'marketing.999999999.view'])->save();
    }

    $actingWithOnly = function (array $permissions) use ($user) {
        setPermissionsTeamId($user->group_id);
        $user->syncRoles([]);
        $user->syncPermissions($permissions);
        \Illuminate\Support\Facades\Cache::tags('auth-user:'.$user->id)->flush();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        actingAs($user->refresh());
    };

    try {
        $actingWithOnly(['marketing.999999999.view']);

        $offerPage = get(route('grp.org.shops.show.discounts.campaigns.offer.show', [...$parameters, $offer->offerCampaign->slug, $offer->slug]))->assertOk();
        expect($offerPage->viewData('page')['props']['pageHead']['actions'])->toBeEmpty();
        get(route('grp.org.shops.show.discounts.campaigns.show', [...$parameters, $offer->offerCampaign->slug]))->assertOk();
        get(route('grp.org.shops.show.discounts.campaigns.index', $parameters))->assertOk();
        get(route('grp.org.shops.show.discounts.offers.index', $parameters))->assertOk();
        post(route('grp.models.offer.delete', ['offer' => $offer->id]))->assertForbidden();

        $actingWithOnly(["orders.{$this->shop->id}.view"]);
        get(route('grp.org.shops.show.discounts.campaigns.offer.show', [...$parameters, $offer->offerCampaign->slug, $offer->slug]))->assertForbidden();
    } finally {
        setPermissionsTeamId($user->group_id);
        $user->syncPermissions($originalPermissions);
        actingAsUserWithRoles($user, $originalRoles);
    }
})->depends('create offer');

test('offer orders table has a state filter', function (Offer $offer) {
    $tableStructure = new \App\InertiaTable\InertiaTable(request());
    \App\Actions\Ordering\Order\UI\IndexOrders::make()->tableStructure(parent: $offer, prefix: 'orders', bucket: 'offer')($tableStructure);

    $elementGroups = (fn () => $this->elementGroups)->call($tableStructure);

    expect($elementGroups->has('state'))->toBeTrue();
})->depends('create offer');

test('offer showcase data', function (Offer $offer) {
    $showcase = \App\Actions\Discounts\Offer\UI\GetOfferShowcaseData::make()->forOffer($offer);

    expect($showcase['totals']['redemptions'])->toBe(0)
        ->and($showcase['totals']['return_on_discount'])->toEqual(0)
        ->and($showcase['first_used_at'])->toBeNull()
        ->and($showcase['benchmark']['offer_type'])->toBe($offer->type)
        ->and($showcase['trend'])->toBe([]);
})->depends('create offer');

test('update offer', function ($offer) {
    $offer = UpdateOffer::make()->action($offer, ['name' => 'New Name A']);
    expect($offer->name)->toBe('New Name A');
})->depends('create offer');

test('create offer allowance', function (Offer $offer) {
    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);

    $offerAllowance = StoreOfferAllowance::make()->action($offer, $allowanceData);
    $this->assertModelExists($offerAllowance);

    return $offerAllowance;
})->depends('create offer');

test('update offer allowance', function ($offerAllowance) {
    $offerAllowance = UpdateOfferAllowance::make()->action($offerAllowance, OfferAllowance::factory()->definition());
    $this->assertModelExists($offerAllowance);
})->depends('create offer allowance');

test('set offer as permanent', function (Offer $offer) {
    $offerAllowance = $offer->offerAllowances()->first();
    $offer->update([
        'duration' => OfferDurationEnum::INTERVAL,
        'end_at'   => now()->addDays(10),
        'state'    => OfferStateEnum::IN_PROCESS,
    ]);
    $offerAllowance->update([
        'duration' => OfferDurationEnum::INTERVAL,
        'end_at'   => now()->addDays(10),
        'state'    => OfferAllowanceStateEnum::IN_PROCESS,
    ]);

    $offer = SetOfferAsPermanent::run($offer);

    expect($offer->duration)->toBe(OfferDurationEnum::PERMANENT)
        ->and($offer->end_at)->toBeNull()
        ->and($offer->state)->toBe(OfferStateEnum::ACTIVE)
        ->and($offer->status)->toBeTrue();

    $offerAllowance->refresh();
    expect($offerAllowance->duration)->toBe(OfferDurationEnum::PERMANENT)
        ->and($offerAllowance->end_at)->toBeNull()
        ->and($offerAllowance->state)->toBe(OfferAllowanceStateEnum::ACTIVE)
        ->and($offerAllowance->status)->toBeTrue();
})->depends('create offer');

test('UI Index offer campaigns', function () {
    $response = get(route('grp.org.shops.show.discounts.campaigns.index', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Discounts/OfferCampaigns')
            ->has('title')
            ->has('pageHead')
            ->has('data')
            ->has('breadcrumbs', 3);
    });
});

test('UI show offer campaigns', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $response      = get(route('grp.org.shops.show.discounts.campaigns.show', [$this->organisation->slug, $this->shop->slug, $offerCampaign->slug]));

    $response->assertInertia(function (AssertableInertia $page) use ($offerCampaign) {
        $page
            ->component('Org/Discounts/OrderRecursionCampaign')
            ->has('title')
            ->has(
                'pageHead',
                fn (AssertableInertia $page) => $page
                    ->where('title', $offerCampaign->name)
                    ->etc()
            )
            ->has('tabs')
            ->has('navigation')
            ->has('breadcrumbs', 3);
    });
});

test('UI Index offers', function () {
    $this->withoutExceptionHandling();


    $response = get(route('grp.org.shops.show.discounts.offers.index', [
        $this->organisation->slug,
        $this->shop->slug
    ]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Discounts/Offers')
            ->has('title')
            ->has('pageHead')
            ->has('data')
            ->has('breadcrumbs', 3);
    });

    $rows = $response->viewData('page')['props']['data']['data'];
    expect($rows)->not->toBeEmpty()
        ->and(collect($rows)->every(fn ($row) => is_int($row['customers'])))->toBeTrue();
});

test('UI Offers Insights', function () {
    $response = get(route('grp.org.shops.show.discounts.insights', [$this->organisation->slug, $this->shop->slug]));

    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Discounts/OffersInsights')
            ->has('title')
            ->has('pageHead')
            ->has('filters')
            ->has('offers')
            ->has('breadcrumbs', 3);
    });
});

test('UI get section route offer dashboard', function () {
    $sectionScope = GetSectionRoute::make()->handle('grp.org.shops.show.discounts.offers.index', [
        'organisation' => $this->organisation->slug,
        'shop'         => $this->shop->slug
    ]);

    expect($sectionScope)->toBeInstanceOf(AikuScopedSection::class)
        ->and($sectionScope->code)->toBe(AikuSectionEnum::SHOP_OFFER->value)
        ->and($sectionScope->model_slug)->toBe($this->shop->slug);
});


test('offer campaigns hydrator', function () {
    $this->artisan('hydrate:offer_campaigns')->assertExitCode(0);
    HydrateOfferCampaigns::run(OfferCampaign::first());
});

test('offer hydrator', function () {
    $this->artisan('hydrate:offers')->assertExitCode(0);
    HydrateOffers::run(Offer::first());
});

test('Discounts hydrator', function () {
    $this->artisan('hydrate -s disc')->assertExitCode(0);
});

test('activate scheduled offers', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();

    $offer           = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());
    $offer->duration = OfferDurationEnum::PERMANENT;
    $offer->start_at = now()->subDay();
    $offer->state    = OfferStateEnum::IN_PROCESS;
    $offer->save();
    expect($offer->state)->toBe(OfferStateEnum::IN_PROCESS);

    $this->artisan('activate:scheduled_offers')->assertExitCode(0);

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::ACTIVE);

    ActivateScheduledOffers::run();
});

test('status always follows state', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $offer->update(['state' => OfferStateEnum::ACTIVE, 'status' => false]);
    expect($offer->status)->toBeTrue();

    $offer->update(['state' => OfferStateEnum::SUSPENDED, 'status' => true]);
    expect($offer->status)->toBeFalse();
});

test('an offer whose end date has passed is swept off, keeping its end date', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();

    $offerData = Offer::factory()->definition();
    data_set($offerData, 'start_at', now()->subDays(5)->toDateString());
    data_set($offerData, 'end_at', now()->addDay()->toDateString());

    $offer = StoreOffer::make()->action($offerCampaign, $offerData);
    $offer->refresh();
    expect($offer->status)->toBeTrue();

    $endAt = $offer->end_at;
    $this->travelTo(now()->addDays(3));

    $this->artisan('offer:update_status_from_dates')->assertExitCode(0);

    $offer->refresh();
    expect($offer->status)->toBeFalse()
        ->and($offer->state)->toBe(OfferStateEnum::FINISHED)
        ->and($offer->end_at->toDateTimeString())->toBe($endAt->toDateTimeString());
    $this->travelBack();
});

test('the sweep finishes an offer whose whole window passed while it sat in process', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $offer->update([
        'state'    => OfferStateEnum::IN_PROCESS,
        'status'   => false,
        'start_at' => now()->subMonth(),
        'end_at'   => now()->subWeek(),
    ]);

    $this->artisan('offer:update_status_from_dates')->assertExitCode(0);

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::FINISHED)
        ->and($offer->status)->toBeFalse();
});

test('the sweep never resurrects a finished offer', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $offer->update(['state' => OfferStateEnum::FINISHED, 'start_at' => now()->subDay(), 'end_at' => null]);

    UpdateOfferStatusFromDates::run($offer);

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::FINISHED)
        ->and($offer->status)->toBeFalse();
});

test('a permanent offer started in the past stays live through the sweep', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $offer->update([
        'duration' => OfferDurationEnum::PERMANENT,
        'state'    => OfferStateEnum::ACTIVE,
        'start_at' => now()->subMonth(),
        'end_at'   => null,
    ]);

    UpdateOfferStatusFromDates::run($offer);

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::ACTIVE)
        ->and($offer->status)->toBeTrue();
});

test('offer dates are the shop own midnight, not UTC midnight', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();
    $timezone      = $this->shop->timezoneName();

    $offerData = Offer::factory()->definition();
    data_set($offerData, 'start_at', '2026-09-06');
    data_set($offerData, 'end_at', '2026-09-08');

    $offer = StoreOffer::make()->action($offerCampaign, $offerData);
    $offer->refresh();

    expect($offer->start_at->toDateTimeString())
        ->toBe(Carbon::parse('2026-09-06', $timezone)->startOfDay()->utc()->toDateTimeString())
        ->and($offer->end_at->toDateTimeString())
        ->toBe(Carbon::parse('2026-09-08', $timezone)->endOfDay()->utc()->toDateTimeString())
        ->and($offer->start_at->setTimezone($timezone)->toDateString())->toBe('2026-09-06')
        ->and($offer->end_at->setTimezone($timezone)->toDateString())->toBe('2026-09-08');
});

test('an offer can end at an exact time of day in the shop timezone', function () {
    $originalTimezoneId = $this->shop->timezone_id;
    $this->shop->update(['timezone_id' => Timezone::where('name', 'Europe/Bratislava')->firstOrFail()->id]);

    try {
        $offerCampaign = $this->shop->offerCampaigns()->first();

        $offerData = Offer::factory()->definition();
        data_set($offerData, 'start_at', '2026-09-06');
        data_set($offerData, 'end_at', '2026-09-08 14:00');

        $offer = StoreOffer::make()->action($offerCampaign, $offerData);
        $offer->refresh();

        expect($offer->start_at->toDateTimeString())->toBe('2026-09-05 22:00:00')
            ->and($offer->end_at->toDateTimeString())->toBe('2026-09-08 12:00:00');

        $offer = UpdateOffer::make()->action($offer, ['end_at' => '2026-09-09 09:30']);

        expect($offer->refresh()->end_at->toDateTimeString())->toBe('2026-09-09 07:30:00');

        $offer = UpdateOffer::make()->action($offer, ['end_at' => '2026-09-10']);

        expect($offer->refresh()->end_at->toDateTimeString())->toBe('2026-09-10 21:59:59');
    } finally {
        $this->shop->update(['timezone_id' => $originalTimezoneId]);
    }
});

test('an offer created with a future start date is not live', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();

    $offerData = Offer::factory()->definition();
    data_set($offerData, 'start_at', now()->addDays(2)->toDateString());
    data_set($offerData, 'end_at', now()->addDays(5)->toDateString());

    $offer = StoreOffer::make()->action($offerCampaign, $offerData);
    $offer->refresh();

    expect($offer->status)->toBeFalse()
        ->and($offer->state)->toBe(OfferStateEnum::IN_PROCESS);

    $this->artisan('activate:scheduled_offers')->assertExitCode(0);
    $offer->refresh();
    expect($offer->status)->toBeFalse();

    $this->travelTo(now()->addDays(3));
    $this->artisan('activate:scheduled_offers')->assertExitCode(0);
    $offer->refresh();
    expect($offer->status)->toBeTrue()
        ->and($offer->state)->toBe(OfferStateEnum::ACTIVE);
    $this->travelBack();
});

test('finish offer', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);
    data_set($allowanceData, 'type', OfferAllowanceType::PERCENTAGE_OFF);
    StoreOfferAllowance::make()->action($offer, $allowanceData);

    $offer->update(['state' => OfferStateEnum::ACTIVE, 'status' => true]);

    $response = post(route('grp.models.offer.finish', $offer->id));
    $response->assertRedirect();

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::FINISHED)
        ->and($offer->status)->toBeFalse();

    // Running again should be a no-op
    FinishOffer::run($offer);
});

test('finishing a product percentage offer takes it off the product offers data', function () {
    $offer = StoreProductDiscount::make()->action(
        $this->product,
        [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 1,
            'percentage_off'             => 0.20,
            'duration'                   => 'interval',
            'start_at'                   => now(),
            'end_at'                     => now()->addDays(14)->toDateTimeString(),
        ]
    );

    expect(Arr::has($this->product->refresh()->offers_data, 'offers.'.$offer->id))->toBeTrue();

    FinishOffer::run($offer->refresh());

    $offersData = $this->product->refresh()->offers_data;
    expect(Arr::has($offersData, 'offers.'.$offer->id))->toBeFalse()
        ->and(Arr::get($offersData, 'best_percentage_off.offer_id'))->not->toBe($offer->id);
});

test('get offer calendar data', function () {
    SeedShopOfferCampaigns::run($this->shop);
    $offerCampaign = $this->shop->offerCampaigns()->first();

    $offer = StoreOffer::make()->action($offerCampaign, array_merge(Offer::factory()->definition(), [
        'duration' => OfferDurationEnum::INTERVAL,
        'start_at' => now()->subDay()->toDateTimeString(),
        'end_at'   => now()->addDays(10)->toDateTimeString(),
        'state'    => OfferStateEnum::ACTIVE,
        'status'   => true,
    ]));

    $data = GetOfferCalendarData::run($this->organisation, (int)now()->year);
    expect($data)->toBeArray()
        ->and($data)->toHaveKey('holidayRanges')
        ->and($data)->toHaveKey('pagination');

    $dataSearch = GetOfferCalendarData::run($this->organisation, (int)now()->year, null, (int)now()->month, 10, $this->shop->id, $offer->code);
    expect($dataSearch['pagination']['total'])->toBeGreaterThanOrEqual(0);
});

test('UI show offer calendar', function () {
    SeedShopOfferCampaigns::run($this->shop);

    $response = get(route('grp.org.offer.calendar', [$this->organisation->slug]));
    $response->assertInertia(function (AssertableInertia $page) {
        $page
            ->component('Org/Discounts/OfferCalendar')
            ->has('title')
            ->has('calendar');
    });
});

test('reindex offer search and offer campaign search', function () {
    $this->artisan('search:offers')->assertExitCode(0);
    $this->artisan('search:offer_campaigns')->assertExitCode(0);

    ReindexOfferSearch::make()->handle(Offer::first());
    ReindexOfferCampaignSearch::make()->handle(OfferCampaign::first());
});

test('process and redo offer time series', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    ProcessOfferTimeSeriesRecords::run($offer->id, TimeSeriesFrequencyEnum::DAILY, now()->subDays(5)->toDateString(), now()->toDateString());

    $timeSeries = $offer->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::DAILY->value)->first();
    expect($timeSeries)->not->toBeNull();

    OfferTimeSeriesHydrateNumberRecords::run($timeSeries->id);
    $timeSeries->refresh();
    expect($timeSeries->number_records)->toBeGreaterThanOrEqual(0);

    $offer->update(['state' => OfferStateEnum::ACTIVE]);
    $this->artisan('offers:redo_time_series', ['--from' => now()->subDays(5)->toDateString(), '--to' => now()->toDateString()])->assertExitCode(0);
});

test('process and redo offer campaign time series', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();

    ProcessOfferCampaignTimeSeriesRecords::run($offerCampaign->id, TimeSeriesFrequencyEnum::DAILY, now()->subDays(5)->toDateString(), now()->toDateString());

    $timeSeries = $offerCampaign->timeSeries()->where('frequency', TimeSeriesFrequencyEnum::DAILY->value)->first();
    expect($timeSeries)->not->toBeNull();

    $this->artisan('offer-campaigns:redo_time_series', ['--from' => now()->subDays(5)->toDateString(), '--to' => now()->toDateString()])->assertExitCode(0);
});

test('offer allowance hydrate invoices and orders', function (OfferAllowance $offerAllowance) {
    OfferAllowanceHydrateInvoices::run($offerAllowance);
    OfferAllowanceHydrateOrders::run($offerAllowance);

    $offerAllowance->stats->refresh();
    expect($offerAllowance->stats->number_invoices)->toBeGreaterThanOrEqual(0)
        ->and($offerAllowance->stats->number_orders)->toBeGreaterThanOrEqual(0);
})->depends('create offer allowance');

test('check voucher code existence', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOUCHERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }
    $offerCampaign = $shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOUCHERS)->first();

    $offer = StoreVoucherOffers::make()->handle($shop, [
        'voucher'            => 'TESTVOUCHER',
        'name'               => 'Test Voucher',
        'offer_amount'       => 0,
        'can_customer_reuse' => false,
        'start_at'           => now()->toDateTimeString(),
        'end_at'             => now()->addDays(10)->toDateTimeString(),
        'percentage_off'     => 10,
        'allowance_type'     => 'percentage_off',
        'target_type'        => 'shop',
        'target_id'          => $shop->id,
    ]);

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->voucher)->toBe('testvoucher');

    $response = $this->getJson(
        route('grp.org.shops.show.discounts.campaigns.check_voucher', [
            $this->organisation->slug,
            $shop->slug,
            $offerCampaign->slug
        ]).'?code=TESTVOUCHER'
    );

    $response->assertJson(['exists' => true]);
});

test('store customer offers', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CUSTOMER_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = StoreCustomerOffers::make()->handle($shop, [
        'customer_id'      => $this->customer->id,
        'min_order_amount' => 0,
        'percentage_off'   => 15,
        'duration'         => 'permanent',
        'start_at'         => now()->toDateTimeString(),
        'target_type'      => 'shop',
        'target_id'        => $shop->id,
    ]);

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->trigger_type)->toBe('Customer');
});

test('store shop offer', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::SHOP_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = StoreShopOffer::make()->handle($shop, [
        'type'                       => 'quantity',
        'duration'                   => 'permanent',
        'trigger_data_item_quantity' => 2,
        'start_at'                   => now()->toDateTimeString(),
        'percentage_off'             => 12,
    ]);

    $offer->refresh();
    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->type)->toBe('Shop Ordered');
});

test('store first order bonus', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::FIRST_ORDER)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = \App\Actions\Discounts\Offer\StoreFirstOrderBonus::make()->handle($shop, [
        'trigger_data_min_amount' => 50,
        'percentage_off'          => 0.1,
        'end_at'                  => null,
    ]);

    $offer->refresh();
    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->trigger_type)->toBe('Customer')
        ->and($offer->trigger_data)->toBe(['min_amount' => 50, 'order_number' => 1]);
});

test('store discount shipping', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::SHIPPING)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = StoreDiscountShipping::make()->handle($shop, [
        'min_order_amount' => 50,
        'start_at'         => now()->toDateTimeString(),
        'end_at'           => now()->addDays(10)->toDateTimeString(),
    ]);

    $offer->refresh();
    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->type)->toBe('Discount Shipping');
});

test('store gifts offers', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::GIFT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = StoreGiftsOffers::make()->handle($shop, [
        'name'             => 'Free Gift',
        'product_id'       => $this->product->id,
        'duration'         => 'permanent',
        'min_order_amount' => 50,
        'quantity'         => 1,
        'start_at'         => now()->toDateTimeString(),
    ]);

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->type)->toBe('Gift');

    return $offer;
});

test('a discounts clerk can open the gift offer edit page', function (Offer $offer) {
    $clerk = User::factory()->create(['group_id' => $this->organisation->group_id, 'status' => true]);
    setPermissionsTeamId($this->organisation->group_id);
    $clerk->assignRole(RolesEnum::getRoleName(RolesEnum::DISCOUNTS_CLERK->value, $this->shop));
    actingAs($clerk);

    $response = get(route('grp.org.shops.show.discounts.campaigns.gift.edit', [
        $this->organisation->slug,
        $this->shop->slug,
        $offer->offerCampaign->slug,
        $offer->slug,
    ]));
    $response->assertOk();
})->depends('store gifts offers');

test('store product offers no-op', function () {
    StoreProductOffers::make()->handle([]);
    expect(true)->toBeTrue();
});

test('store and update vol gr gift', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }
    $offerCampaign = $shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->first();

    $offer = StoreVolGrGift::make()->handle($offerCampaign, [
        'amount'   => 100,
        'products' => [
            ['id' => $this->product->id, 'default' => true],
        ],
    ]);

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->type)->toBe('VolGr Gift');

    $offer = UpdateVolGrGift::make()->handle($offer, [
        'amount'   => 200,
        'products' => [
            ['id' => $this->product->id, 'default' => true],
        ],
    ]);

    expect($offer)->toBeInstanceOf(Offer::class);

    $response = get(route('grp.org.shops.show.discounts.campaigns.create_vol_gr_gift', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
    ]));
    $response->assertOk();

    $response = get(route('grp.org.shops.show.discounts.campaigns.edit_vol_gr_gift', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
    ]));
    $response->assertOk();

    $response = get(route('grp.org.shops.show.discounts.campaigns.offer.edit_vol_gr_gift', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
        $offer->slug,
    ]));
    $response->assertOk();
});

test('store gr amnesty', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }
    $offerCampaign = $shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->first();

    $offer = StoreGrAmnesty::make()->handle($offerCampaign, [
        'start_at' => now()->toDateTimeString(),
        'end_at'   => now()->addDays(7)->toDateTimeString(),
    ]);

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->type)->toBe('GR Amnesty');

    $response = get(route('grp.org.shops.show.discounts.campaigns.create_gr_amnesty_offer', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
    ]));
    $response->assertOk();

    $response = get(route('grp.org.shops.show.discounts.campaigns.amnesty.show', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
        $offer->slug,
    ]));
    $response->assertOk();

    $response = get(route('grp.org.shops.show.discounts.campaigns.amnesty.edit', [
        $this->organisation->slug,
        $shop->slug,
        $offerCampaign->slug,
        $offer->slug,
    ]));
    $response->assertOk();
});

test('update trigger model offers data', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    UpdateTriggerModelOffersData::run($offer);

    $this->artisan('discounts:offer:update-trigger-model-offers-data', ['type' => 'offer', 'model' => $offer->slug])->assertExitCode(0);
    $this->artisan('discounts:offer:update-trigger-model-offers-data', ['type' => 'shop', 'model' => $shop->slug])->assertExitCode(0);
});

test('delete offer', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);

    StoreOfferAllowance::make()->action($offer, $allowanceData);

    DeleteOffer::make()->action($offer);

    $this->assertSoftDeleted($offer);
    $this->assertSoftDeleted($offer->offerAllowances()->withTrashed()->first());
    expect(Offer::withTrashed()->find($offer->id)->status)->toBeFalse()
        ->and($offer->offerAllowances()->withTrashed()->first()->status)->toBeFalse();
});

test('force delete offer', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);

    StoreOfferAllowance::make()->action($offer, $allowanceData);
    $offerAllowance = $offer->offerAllowances()->first();

    DeleteOffer::make()->action($offer, true);

    $this->assertModelMissing($offer);
    $this->assertModelMissing($offerAllowance);
});

test('create first order bonus', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::FIRST_ORDER)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $firstOrderCampaign = $shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::FIRST_ORDER)->first();
    foreach ($firstOrderCampaign->offers()->where('state', '!=', OfferStateEnum::FINISHED)->get() as $liveOffer) {
        DeleteOffer::make()->action($liveOffer, true);
    }

    $this->artisan('offer:create_first_order_bonus', [
        'shop'     => $shop->slug,
        'amount'   => 100,
        'discount' => 0.10
    ])->assertExitCode(0);

    $offer = \App\Models\Discounts\Offer::where('shop_id', $shop->id)
        ->where('type', 'Amount AND Order Number')
        ->latest()
        ->first();

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->trigger_data['min_amount'])->toBe(100)
        ->and($offer->offerAllowances->first()->data['percentage_off'])->toBe(0.10);
});

test('check amount and order number with empty trigger data', function () {
    $order = StoreOrder::make()->action($this->customer, []);

    $offerData = (object)['trigger_data' => '{}'];

    list($passAmount, $passOrderNumber, $metadata) = CalculateOrderDiscounts::make()->checkAmountAndOrderNumber($order, $offerData);

    expect($passAmount)->toBeTrue()
        ->and($passOrderNumber)->toBeFalse()
        ->and($metadata)->toBe([]);
});

test('update offer allowance signature', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();

    $offerData             = Offer::factory()->definition();
    $offerData['duration'] = OfferDurationEnum::PERMANENT;
    $offerData['start_at'] = now();


    $offer = StoreOffer::make()->action($offerCampaign, $offerData);
    UpdateOfferStatusFromDates::run($offer);


    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'type', OfferAllowanceType::PERCENTAGE_OFF);
    data_set($allowanceData, 'target_type', OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_ORDER);
    data_set($allowanceData, 'data.percentage_off', 10);


    $allowance1 = StoreOfferAllowance::make()->action($offer, $allowanceData);
    $allowance1->update(['state' => OfferAllowanceStateEnum::ACTIVE]);

    UpdateOfferAllowanceSignature::run($offer);
    $offer->refresh();

    $expectedSignature1 = 'all_products_in_order:percentage_off:10';
    expect($offer->allowance_signature)->toBe($expectedSignature1);

    // Add a second allowance
    $allowanceData2 = OfferAllowance::factory()->definition();
    data_set($allowanceData2, 'type', OfferAllowanceType::PERCENTAGE_OFF);
    data_set($allowanceData2, 'target_type', OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_PRODUCT_CATEGORY);
    data_set($allowanceData2, 'data.percentage_off', 20);

    $allowance2 = StoreOfferAllowance::make()->action($offer, $allowanceData2);
    $allowance2->update(['state' => OfferAllowanceStateEnum::ACTIVE]);

    UpdateOfferAllowanceSignature::run($offer);
    $offer->refresh();

    // Order depends on DB retrieval order (default ID asc).
    $expectedSignature2 = 'all_products_in_order:percentage_off:10|all_products_in_product_category:percentage_off:20';
    expect($offer->allowance_signature)->toBe($expectedSignature2);

    // Deactivate the first allowance
    $allowance1->update(['state' => OfferAllowanceStateEnum::SUSPENDED]);
    UpdateOfferAllowanceSignature::run($offer);
    $offer->refresh();

    $expectedSignature3 = 'all_products_in_product_category:percentage_off:20';
    expect($offer->allowance_signature)->toBe($expectedSignature3);

    // Test Command with ID
    $allowance1->update(['state' => OfferAllowanceStateEnum::ACTIVE]); // Re-enable
    $offer->update(['allowance_signature' => '']);

    $this->artisan('offer:update_allowance_signature', ['offer' => $offer->id])
        ->assertExitCode(0);

    $offer->refresh();
    expect($offer->allowance_signature)->toBe($expectedSignature2);

    // Test Command without ID (All offers)
    $offer->update(['allowance_signature' => '']);
    $this->artisan('offer:update_allowance_signature')
        ->assertExitCode(0);

    $offer->refresh();
    expect($offer->allowance_signature)->toBe($expectedSignature2);
});

test('force delete offer with soft deleted allowances', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();
    $offer         = StoreOffer::make()->action($offerCampaign, Offer::factory()->definition());

    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);

    StoreOfferAllowance::make()->action($offer, $allowanceData);

    /** @var OfferAllowance $offerAllowance */
    $offerAllowance = $offer->offerAllowances()->first();

    // Soft delete the allowance first
    $offerAllowance->delete();
    $this->assertSoftDeleted($offerAllowance);

    // Force to delete the offer
    DeleteOffer::make()->action($offer, true);

    // Check if the offer is gone
    $this->assertModelMissing($offer);
    // Check if the allowance is gone (force deleted)
    $this->assertModelMissing($offerAllowance);
});

test('create volume discount', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', \App\Enums\Discounts\OfferCampaign\OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $shop->organisation_id,
        'group_id'        => $shop->group_id,
        'code'            => 'TEST-CAT',
        'type'            => ProductCategoryTypeEnum::FAMILY->value
    ]);

    $this->artisan('offer:create_volume_gr_discount', [
        'family'        => $category->slug,
        'item_quantity' => 5,
        'days'          => 0,
        'discount'      => .20
    ])->assertExitCode(0);

    $offer = Offer::where('shop_id', $shop->id)
        ->where('trigger_type', 'ProductCategory')
        ->where('trigger_id', $category->id)
        ->first();

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->status)->toBeTrue()
        ->and($offer->offerAllowances->first()->status)->toBeTrue()
        ->and($offer->allowance_signature)->toBe('all_products_in_product_category:3:percentage_off:0.2')
        ->and($offer->trigger_data['item_quantity'])->toBe(5)
        ->and($offer->offerAllowances->first()->data['percentage_off'])->toBe(0.2);
});

test('create product category discount', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $shop->organisation_id,
        'group_id'        => $shop->group_id,
        'code'            => 'CAT-DISC',
        'type'            => ProductCategoryTypeEnum::FAMILY->value,
    ]);

    $this->artisan('offer:create_category_discount', [
        'category'      => $category->slug,
        'item_quantity' => 3,
        'discount'      => .15,
        'end_at'        => now()->addDays(7)->toDateTimeString(),
    ])->assertExitCode(0);

    $offer = Offer::where('shop_id', $shop->id)
        ->where('trigger_type', 'ProductCategory')
        ->where('trigger_id', $category->id)
        ->first();

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->status)->toBeTrue()
        ->and($offer->offerAllowances->first()->status)->toBeTrue()
        ->and($offer->duration)->toBe(OfferDurationEnum::INTERVAL)
        ->and($offer->trigger_data['item_quantity'])->toBe(3)
        ->and($offer->offerAllowances->first()->data['percentage_off'])->toBe(0.15);

    $offer2 = StoreProductCategoryDiscount::make()->action(
        $category,
        [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 2,
            'percentage_off'             => .25,
            'free_quantity'              => null,
            'free_product_id'            => null,
            'duration'                   => 'interval',
            'start_at'                   => now()->addDays(7)->toDateTimeString(),
            'end_at'                     => now()->addDays(14)->toDateTimeString(),
        ]
    );

    expect($offer2)->toBeInstanceOf(Offer::class)
        ->and($offer2->offerAllowances->count())->toBe(1);
});

test('moving a product to another family swaps the family offers in its offers data', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $createFamilyWithOffer = function (string $code) use ($shop): array {
        $family = ProductCategory::factory()->create([
            'shop_id'         => $shop->id,
            'organisation_id' => $shop->organisation_id,
            'group_id'        => $shop->group_id,
            'code'            => $code,
            'type'            => ProductCategoryTypeEnum::FAMILY->value,
        ]);

        $offer = StoreProductCategoryDiscount::make()->action(
            $family,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 2,
                'percentage_off'             => .15,
                'free_quantity'              => null,
                'free_product_id'            => null,
                'duration'                   => 'permanent',
                'start_at'                   => now()->toDateTimeString(),
            ]
        );

        return [$family, $offer->refresh()];
    };

    [$oldFamily, $oldFamilyOffer] = $createFamilyWithOffer('MOVE-OLD');
    [$newFamily, $newFamilyOffer] = $createFamilyWithOffer('MOVE-NEW');

    expect($oldFamilyOffer->status)->toBeTrue()
        ->and($newFamilyOffer->status)->toBeTrue();

    $product          = $this->product;
    $originalFamilyId = $product->family_id;

    UpdateProductFamily::make()->action($product, ['family_id' => $oldFamily->id]);
    expect(Arr::has($product->refresh()->offers_data, 'offers.'.$oldFamilyOffer->id))->toBeTrue();

    UpdateProductFamily::make()->action($product, ['family_id' => $newFamily->id]);
    $offersData = $product->refresh()->offers_data;
    expect(Arr::has($offersData, 'offers.'.$oldFamilyOffer->id))->toBeFalse()
        ->and(Arr::has($offersData, 'offers.'.$newFamilyOffer->id))->toBeTrue();

    UpdateProductFamily::make()->action($product, ['family_id' => $originalFamilyId]);
    expect(Arr::has($product->refresh()->offers_data, 'offers.'.$newFamilyOffer->id))->toBeFalse();
});

test('editing discount and trigger of a live offer rewrites allowance data, signature and trigger data', function () {
    $shop = $this->shop;
    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $shop->organisation_id,
        'group_id'        => $shop->group_id,
        'code'            => 'CAT-EDIT',
        'type'            => ProductCategoryTypeEnum::FAMILY->value,
    ]);

    $offer = StoreProductCategoryDiscount::make()->action($category, [
        'type'                       => 'quantity',
        'trigger_data_item_quantity' => 2,
        'percentage_off'             => .10,
        'duration'                   => 'interval',
        'start_at'                   => now()->toDateTimeString(),
        'end_at'                     => now()->addDays(7)->toDateTimeString(),
    ]);
    expect($offer->status)->toBeTrue();

    $offer = UpdateOffer::make()->action($offer, [
        'edit_offer_discount' => ['percentage_off' => 40],
        'edit_offer_trigger'  => ['trigger_item_quantity' => 5],
    ]);

    expect($offer->offerAllowances()->first()->data['percentage_off'])->toBe(0.4)
        ->and($offer->allowance_signature)->toContain('percentage_off:0.4')
        ->and($offer->trigger_data['item_quantity'])->toBe(5);
});

test('create volume gr discount', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $shop->organisation_id,
        'group_id'        => $shop->group_id,
        'code'            => 'VOL-GR',
        'type'            => ProductCategoryTypeEnum::FAMILY->value
    ]);

    $this->artisan('offer:create_volume_gr_discount', [
        'family'        => $category->slug,
        'item_quantity' => 5,
        'days'          => 30,
        'discount'      => .20,
        'end_at'        => now()->addDays(60)->toDateTimeString(),
    ])->assertExitCode(0);

    $offer = Offer::where('shop_id', $shop->id)
        ->where('trigger_type', 'ProductCategory')
        ->where('trigger_id', $category->id)
        ->first();

    expect($offer)->toBeInstanceOf(Offer::class)
        ->and($offer->status)->toBeTrue()
        ->and($offer->offerAllowances->first()->status)->toBeTrue()
        ->and($offer->duration)->toBe(OfferDurationEnum::INTERVAL)
        ->and($offer->trigger_data['item_quantity'])->toBe(5)
        ->and($offer->trigger_data['interval'])->toBe(30)
        ->and($offer->offerAllowances->first()->data['percentage_off'])->toBe(0.20);

    $offer2 = StoreVolumeGRDiscount::make()->action(
        $category,
        [
            'trigger_data_item_quantity' => 10,
            'percentage_off'             => .30,
            'interval'                   => 60,
        ]
    );

    expect($offer2)->toBeInstanceOf(Offer::class)
        ->and($offer2->offerAllowances->count())->toBe(1)
        ->and($offer2->duration)->toBe(OfferDurationEnum::PERMANENT)
        ->and($offer2->trigger_data['item_quantity'])->toBe(10)
        ->and($offer2->trigger_data['interval'])->toBe(60)
        ->and($offer2->offerAllowances->first()->data['percentage_off'])->toBe(0.30);
});

test('suspend permanent offer suspends offer and active allowances', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();

    $offerData = Offer::factory()->definition();
    $offer     = StoreOffer::make()->action($offerCampaign, $offerData);
    // set required flags directly to avoid validation enum rule
    $offer->duration = OfferDurationEnum::PERMANENT;
    $offer->state    = OfferStateEnum::ACTIVE;
    $offer->status   = true;
    $offer->save();

    $allowanceData = OfferAllowance::factory()->definition();
    data_set($allowanceData, 'trigger_type', 'Shop');
    data_set($allowanceData, 'trigger_id', $offer->shop->id);
    $allowance           = StoreOfferAllowance::make()->action($offer, $allowanceData);
    $allowance->duration = OfferDurationEnum::PERMANENT;
    $allowance->state    = OfferAllowanceStateEnum::ACTIVE;
    $allowance->status   = true;
    $allowance->save();

    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::ACTIVE)
        ->and($offer->status)->toBeTrue();

    $suspended = SuspendOffer::run($offer);

    $suspended->refresh();
    expect($suspended->state)->toBe(OfferStateEnum::SUSPENDED)
        ->and($suspended->status)->toBeFalse();

    $allowance = $suspended->offerAllowances()->first();
    expect($allowance->state)->toBe(OfferAllowanceStateEnum::SUSPENDED)
        ->and($allowance->status)->toBeFalse();
});

test('suspend permanent offer is safe to run twice', function () {
    $shop          = $this->shop;
    $offerCampaign = $shop->offerCampaigns()->first();

    $offerData       = Offer::factory()->definition();
    $offer           = StoreOffer::make()->action($offerCampaign, $offerData);
    $offer->duration = OfferDurationEnum::PERMANENT;
    $offer->state    = OfferStateEnum::ACTIVE;
    $offer->status   = true;
    $offer->save();

    SuspendOffer::run($offer);
    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::SUSPENDED);

    // Run again should remain suspended without error
    SuspendOffer::run($offer);
    $offer->refresh();
    expect($offer->state)->toBe(OfferStateEnum::SUSPENDED)
        ->and($offer->status)->toBeFalse();
});


test('delete all active offers', function () {
    foreach (Offer::where('status', true)->get() as $offer) {
        DeleteOffer::make()->action($offer, true);
    }
    foreach (Offer::where('state', OfferStateEnum::IN_PROCESS)->get() as $offer) {
        DeleteOffer::make()->action($offer, true);
    }
    expect(Offer::where('status', true)->count())->toBe(0);
});

test('UI show offer campaign for each campaign type', function () {
    SeedShopOfferCampaigns::run($this->shop);

    foreach ($this->shop->offerCampaigns()->get() as $offerCampaign) {
        $response = get(route('grp.org.shops.show.discounts.campaigns.show', [
            $this->organisation->slug,
            $this->shop->slug,
            $offerCampaign->slug
        ]));

        $response->assertOk();
    }
});

test('UI create offer', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();

    $response = get(
        route('grp.org.shops.show.discounts.offers.create', [
            $this->organisation->slug,
            $this->shop->slug,
        ]).'?offerCampaign='.$offerCampaign->slug
    );

    $response->assertInertia(function (AssertableInertia $page) {
        $page->component('CreateModel')
            ->has('title')
            ->has('formData');
    });
});

test('UI index customers, invoices and orders in offer campaign', function () {
    $offerCampaign = $this->shop->offerCampaigns()->first();

    foreach (
        [
            'grp.org.shops.show.discounts.campaigns.customers',
            'grp.org.shops.show.discounts.campaigns.totals.customers',
            'grp.org.shops.show.discounts.campaigns.invoices',
            'grp.org.shops.show.discounts.campaigns.totals.invoices',
            'grp.org.shops.show.discounts.campaigns.orders',
            'grp.org.shops.show.discounts.campaigns.totals.orders',
        ] as $routeName
    ) {
        $response = get(route($routeName, [
            $this->organisation->slug,
            $this->shop->slug,
            $offerCampaign->slug,
        ]));

        $response->assertOk();
    }
});

describe('calculate order discounts', function () {
    test('CalculateOrderDiscounts: Amount AND Order Number trigger applies discount', function () {
        $shop     = $this->shop;
        $customer = $this->customer;

        if (!$shop->offerCampaigns()->exists()) {
            SeedShopOfferCampaigns::run($shop);
        }


        $firstOrderBonusOffer =
            StoreFirstOrderBonus::make()->action(
                $shop,
                [
                    'trigger_data_min_amount' => 150.0,
                    'percentage_off'          => 0.10
                ]
            );

        expect($firstOrderBonusOffer)->toBeInstanceOf(Offer::class)
            ->and($firstOrderBonusOffer->status)->toBeTrue();


        $order = StoreOrder::make()->action($customer, []);

        expect($order)->toBeInstanceOf(Order::class);

        $product = $this->product;

        expect($product)->toBeInstanceOf(Product::class)
            ->and((float)$product->price)->toBe(100.0);

        $transactionData = [
            'quantity_ordered' => 1,
        ];
        $item            = $product->historicAsset;
        $transaction     = StoreTransaction::make()->action($order, $item, $transactionData);
        $order->refresh();
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(100.0);

        UpdateTransaction::run($transaction, [
            'quantity_ordered' => 2,
        ]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(180.0);
    });


    test('CalculateOrderDiscounts: Category Ordered trigger', function () {
        $order = Order::latest('id')->first();

        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(180.0);


        $product = $this->product;

        $categoryDiscount = StoreProductCategoryDiscount::make()->action(
            $product->family,
            [
                'trigger_data_item_quantity' => 1,
                'percentage_off'             => 0.60,
                'type'                       => 'quantity',
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        CalculateOrderDiscounts::run($order);

        expect($categoryDiscount)->toBeInstanceOf(Offer::class);
        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(80.0);
    });

    test('CalculateOrderDiscounts ignores a soft deleted offer even if its status flag is still on', function () {
        $order = Order::latest('id')->first();
        $offer = Offer::where('shop_id', $order->shop_id)->where('trigger_type', 'ProductCategory')
            ->where('trigger_id', $this->product->family->id)->where('status', true)->latest('id')->first();

        $offer->delete();
        expect($offer->refresh()->status)->toBeTrue();

        CalculateOrderDiscounts::run($order);

        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(180.0);

        $offer->restore();
        CalculateOrderDiscounts::run($order);
        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(80.0);
    });

    test('CalculateOrderDiscounts leaves an external shop order alone, Faire owns its pricing', function () {
        $order = Order::latest('id')->first();
        $originalType = $order->shop->type;

        $order->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::EXTERNAL]);
        $order->update(['amount_off' => 9.24]);

        CalculateOrderDiscounts::run($order->refresh());

        // Faire sent the discount; recalculating from Aiku's offers would zero it
        expect((float)$order->refresh()->amount_off)->toBe(9.24);

        $order->shop->update(['type' => $originalType]);
    });

    test('CalculateOrderDiscounts gives no shop offer to an intercompany order, a partner is not a customer to win', function () {
        $order = Order::latest('id')->first();

        $intercompany = \App\Models\Ordering\SalesChannel::where('group_id', $order->group_id)->where('code', 'intercompany')->first()
            ?? \App\Actions\Ordering\SalesChannel\StoreSalesChannel::make()->action($order->group, [
                'code' => 'intercompany',
                'name' => 'Intercompany',
                'type' => \App\Enums\Ordering\SalesChannel\SalesChannelTypeEnum::OTHER,
            ]);

        $order->update(['sales_channel_id' => $intercompany->id]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe((float)$transaction->gross_amount);

        expect(fn () => AddVoucherToOrder::run($order->refresh(), ['voucher' => 'ANYTHING']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $order->update(['sales_channel_id' => null]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction = DB::table('transactions')->where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(80.0);
    });

    test('Faire discount targets the invoice, never a credit note', function () {
        $order = Order::latest('id')->first();

        $refund = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($this->customer, \App\Models\Accounting\Invoice::factory()->definition());
        $refund->update(['order_id' => $order->id, 'type' => \App\Enums\Accounting\Invoice\InvoiceTypeEnum::REFUND]);

        $invoice = \App\Actions\Accounting\Invoice\StoreInvoice::make()->action($this->customer, \App\Models\Accounting\Invoice::factory()->definition());
        $invoice->update(['order_id' => $order->id, 'type' => \App\Enums\Accounting\Invoice\InvoiceTypeEnum::INVOICE]);

        // the refund is the older row, so an unordered first() would have picked it
        expect($refund->id)->toBeLessThan($invoice->id)
            ->and(UpdateFaireOrder::make()->getInvoiceToDiscount($order->refresh())->id)->toBe($invoice->id);
    });

    test('a dispatched Faire line missing from the invoice gets billed, a waiting one does not', function () {
        $order = Order::latest('id')->first();
        $invoice = \App\Models\Accounting\Invoice::where('order_id', $order->id)
            ->where('type', \App\Enums\Accounting\Invoice\InvoiceTypeEnum::INVOICE)->firstOrFail();

        $dispatched = $order->transactions()->where('model_type', 'Product')->first();
        $dispatched->update(['quantity_dispatched' => $dispatched->quantity_ordered]);
        $dispatched->invoiceTransaction?->delete();

        $billedBefore = $invoice->invoiceTransactions()->count();
        UpdateFaireOrder::make()->invoiceDispatchedLinesMissingFromInvoice($order->refresh(), $invoice);

        expect($invoice->invoiceTransactions()->count())->toBe($billedBefore + 1)
            ->and($dispatched->refresh()->invoiceTransaction)->not->toBeNull();

        // second pass adds nothing: only genuinely missing lines are billed
        UpdateFaireOrder::make()->invoiceDispatchedLinesMissingFromInvoice($order->refresh(), $invoice);
        expect($invoice->invoiceTransactions()->count())->toBe($billedBefore + 1);

        // a line still waiting stays off the invoice
        $waiting = $order->transactions()->where('model_type', 'Product')->where('id', '!=', $dispatched->id)->first();
        if ($waiting) {
            $waiting->update(['quantity_dispatched' => 0]);
            $waiting->invoiceTransaction?->delete();
            $countBefore = $invoice->invoiceTransactions()->count();
            UpdateFaireOrder::make()->invoiceDispatchedLinesMissingFromInvoice($order->refresh(), $invoice);
            expect($invoice->invoiceTransactions()->count())->toBe($countBefore);
        }
    });

    test('CalculateOrderDiscounts: Category Ordered trigger item quantity', function () {
        $product = $this->product;

        $categoryDiscount = StoreProductCategoryDiscount::make()->action(
            $product->family,
            [
                'trigger_data_item_quantity' => 5,
                'percentage_off'             => 0.30,
                'type'                       => 'quantity',
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        $categoryDiscount->refresh();

        expect($categoryDiscount)->toBeInstanceOf(Offer::class)
            ->and($categoryDiscount->status)->toBeTrue()
            ->and($categoryDiscount->trigger_type)->toBe('ProductCategory')
            ->and($categoryDiscount->type)->toBe('Category Quantity Ordered');

        $order = Order::latest('id')->first();

        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(80.0);

        UpdateTransaction::run($transaction, [
            'quantity_ordered' => 5,
        ]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(200.0);

        SuspendOffer::run($categoryDiscount);
    });

    test('CalculateOrderDiscounts: Vol/GR', function () {
        $product = $this->product;

        $VolGRDiscount = StoreVolumeGRDiscount::make()->action(
            $product->family,
            [
                'trigger_data_item_quantity' => 5,
                'percentage_off'             => 0.30,
                'interval'                   => 30,
            ]
        );

        expect($VolGRDiscount)->toBeInstanceOf(Offer::class)
            ->and($VolGRDiscount->status)->toBeTrue()
            ->and($VolGRDiscount->trigger_type)->toBe('ProductCategory')
            ->and($VolGRDiscount->type)->toBe('Category Quantity Ordered Order Interval');

        $order = Order::latest('id')->first();

        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(200.0);

        UpdateTransaction::run($transaction, [
            'quantity_ordered' => 4,
        ]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(160.0);

        $todayMinus5Days = now()->subDays(5);

        UpdateCustomerLastInvoicedDate::run($order->customer, $todayMinus5Days);

        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(160.0);
    });

    test('UpdateTransaction applies current discount factor to net amount before discounts are recalculated', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->current_discount_factor)->toBe(0.4);

        CalculateOrderTotalAmounts::mock()->shouldIgnoreMissing();

        UpdateTransaction::run($transaction, [
            'quantity_ordered' => 3,
        ]);

        $transaction->refresh();
        expect((float)$transaction->gross_amount)->toBe(300.0)
            ->and((float)$transaction->net_amount)->toBe(120.0);
    });

    test('the highest active offer percentage wins and is recorded consistently', function () {
        $order = Order::latest('id')->first();
        CalculateOrderDiscounts::run($order);
        $order->refresh();

        $transaction   = Transaction::where('order_id', $order->id)->first();
        $categoryOffer = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Ordered')->orderBy('id')->first();

        expect((float)$transaction->gross_amount)->toBe(300.0)
            ->and((float)$transaction->net_amount)->toBe(120.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.4, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($categoryOffer->id)
            ->and(Arr::get($transaction->offers_data, 'o.t'))->toBe('percentage');

        $pivots = DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)->get();
        expect($pivots)->toHaveCount(1)
            ->and($pivots->first()->offer_id)->toBe($categoryOffer->id)
            ->and((float)$pivots->first()->discounted_percentage)->toEqualWithDelta(0.6, 0.00001)
            ->and((float)$pivots->first()->discounted_amount)->toBe(180.0);
    });

    test('suspending the winning offer falls back to next best: Vol/GR interval sub-trigger', function () {
        $order         = Order::latest('id')->first();
        $transaction   = Transaction::where('order_id', $order->id)->first();
        $categoryOffer = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Ordered')->orderBy('id')->first();
        $volGrOffer    = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Quantity Ordered Order Interval')->first();

        DB::table('customers')->where('id', $order->customer_id)->update(['last_invoiced_at' => now()->subDays(5)]);
        Cache::flush();
        SuspendOffer::run($categoryOffer);
        CalculateOrderDiscounts::run($order);

        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(210.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.7, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($volGrOffer->id)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('i');
    });

    test('Vol/GR quantity sub-trigger and first order bonus application', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        $fobOffer    = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();
        $volGrOffer  = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Quantity Ordered Order Interval')->first();

        DB::table('customers')->where('id', $order->customer_id)->update(['last_invoiced_at' => now()->subDays(400)]);
        Cache::flush();
        CalculateOrderDiscounts::run($order);
        $order->refresh();
        $transaction->refresh();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.9, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($fobOffer->id)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('fob');

        $fobMeter = collect($order->offer_meters)->firstWhere('offer_id', $fobOffer->id);
        expect($fobMeter)->not->toBeNull()
            ->and($fobMeter['is_gift'])->toBeFalse()
            ->and($fobMeter['metadata']['target'])->toEqual(150);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 5]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(350.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.7, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($volGrOffer->id)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('q');
    });

    test('Vol/GR amnesty sub-trigger', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        $fobOffer    = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();
        $volGrOffer  = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Quantity Ordered Order Interval')->first();

        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('fob');

        $volGrCampaign = OfferCampaign::where('shop_id', $order->shop_id)->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->first();
        $amnestyOffer  = StoreGrAmnesty::run($volGrCampaign, [
            'start_at' => now()->subDay()->toDateString(),
            'end_at'   => now()->addDay()->toDateString(),
        ]);
        ShopHydrateOffersData::run($order->shop_id);
        CalculateOrderDiscounts::run($order);

        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(210.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($volGrOffer->id)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('a')
            ->and(Arr::get($transaction->offers_data, 'o.sto'))->toBe($amnestyOffer->id);

        SuspendOffer::run($amnestyOffer);
        SuspendOffer::run($volGrOffer);
        ShopHydrateOffersData::run($order->shop_id);
        Cache::flush();
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($fobOffer->id);
    });

    test('CalculateOrderDiscounts: buy X get cheapest free family offer', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $offer = StoreBuyXGetCheapestFree::make()->action(
            $this->product->family,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $offer->refresh();

        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue()
            ->and($offer->type)->toBe('Category For Every Quantity Ordered')
            ->and($offer->offerAllowances->first()->target_type)->toBe(OfferAllowanceTargetTypeEnum::CHEAPEST_PRODUCTS_IN_PRODUCT_CATEGORY)
            ->and($offer->offerAllowances->first()->type)->toBe(OfferAllowanceType::FREE_ITEMS);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(200.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($offer->id)
            ->and(Arr::get($transaction->offers_data, 'o.t'))->toBe('free_items')
            ->and(Arr::get($transaction->offers_data, 'o.nf'))->toBe(1)
            ->and((float)Arr::get($transaction->offers_data, 'o.f'))->toBe(100.0);

        $pivot = DB::table('transaction_has_offer_allowances')->where('transaction_id', $transaction->id)->where('offer_id', $offer->id)->first();
        expect($pivot)->not->toBeNull()
            ->and((int)$pivot->number_of_free_items)->toBe(1)
            ->and((float)$pivot->free_items_value)->toBe(100.0);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 2]);
        $transaction->refresh();
        $order->refresh();
        expect((float)$transaction->net_amount)->toBe(180.0)
            ->and(Arr::get($order->offer_meters, "$offer->allowance_signature.metadata.current"))->toBe(2)
            ->and(Arr::get($order->offer_meters, "$offer->allowance_signature.metadata.target"))->toBe(3);

        SuspendOffer::run($offer);
        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('CalculateOrderDiscounts: buy X get cheapest free product offer', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $offer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $offer->refresh();

        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue()
            ->and($offer->trigger_type)->toBe('Product')
            ->and($offer->type)->toBe('Product For Every Quantity Ordered')
            ->and($offer->offerAllowances->first()->target_type)->toBe(OfferAllowanceTargetTypeEnum::PRODUCT)
            ->and($offer->offerAllowances->first()->type)->toBe(OfferAllowanceType::FREE_ITEMS);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(200.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($offer->id)
            ->and(Arr::get($transaction->offers_data, 'o.nf'))->toBe(1)
            ->and((float)Arr::get($transaction->offers_data, 'o.f'))->toBe(100.0);

        SuspendOffer::run($offer);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('CalculateOrderDiscounts: product percentage discount quantity and amount triggers', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $offer = StoreProductDiscount::make()->action(
            $this->product,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 3,
                'percentage_off'             => 0.20,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $offer->refresh();

        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue()
            ->and($offer->trigger_type)->toBe('Product')
            ->and($offer->type)->toBe('Product Quantity Ordered')
            ->and($offer->offerAllowances->first()->target_type)->toBe(OfferAllowanceTargetTypeEnum::PRODUCT)
            ->and($offer->offerAllowances->first()->type)->toBe(OfferAllowanceType::PERCENTAGE_OFF);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($offer->id);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 2]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(180.0);

        SuspendOffer::run($offer);

        $amountOffer = StoreProductDiscount::make()->action(
            $this->product,
            [
                'type'                     => 'amount',
                'trigger_data_item_amount' => 250,
                'percentage_off'           => 0.20,
                'duration'                 => 'interval',
                'start_at'                 => now(),
                'end_at'                   => now()->addDays(14)->toDateTimeString(),
            ]
        );
        expect($amountOffer->refresh()->type)->toBe('Product Amount Ordered');

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(180.0);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($amountOffer->id);

        SuspendOffer::run($amountOffer);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('CalculateOrderDiscounts: product step discount', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $offer = StoreProductStepDiscount::make()->action(
            $this->product,
            [
                'steps'    => [
                    ['min_quantity' => 5, 'percentage_off' => 0.25],
                    ['min_quantity' => 1, 'percentage_off' => 0.15],
                ],
                'duration' => 'interval',
                'start_at' => now(),
                'end_at'   => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $offer->refresh();

        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue()
            ->and($offer->trigger_type)->toBe('Product')
            ->and($offer->type)->toBe('Product Quantity Ordered')
            ->and($offer->offerCampaign->type)->toBe(OfferCampaignTypeEnum::STEP_OFFERS)
            ->and($offer->code)->toBe('st-'.strtolower($this->product->code))
            ->and($offer->allowance_signature)->toBe('product:'.$this->product->id.':percentage_off:1-0.15,5-0.25')
            ->and(Arr::get($offer->offerAllowances->first()->data, 'steps.0.min_quantity'))->toBe(1);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(255.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($offer->id);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 5]);
        $transaction->refresh();
        expect((float)$transaction->gross_amount)->toBe(500.0)
            ->and((float)$transaction->net_amount)->toBe(375.0);

        SuspendOffer::run($offer);
        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('CalculateOrderDiscounts: special offer and step discount give the better one, never both', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $stepOffer = StoreProductStepDiscount::make()->action(
            $this->product,
            [
                'steps'    => [
                    ['min_quantity' => 1, 'percentage_off' => 0.10],
                    ['min_quantity' => 5, 'percentage_off' => 0.25],
                ],
                'duration' => 'interval',
                'start_at' => now(),
                'end_at'   => now()->addDays(14)->toDateTimeString(),
            ]
        );

        $specialOffer = StoreProductDiscount::make()->action(
            $this->product,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 1,
                'percentage_off'             => 0.20,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->gross_amount)->toBe(300.0)
            ->and((float)$transaction->net_amount)->toBe(240.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($specialOffer->id);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 5]);
        $transaction->refresh();
        expect((float)$transaction->gross_amount)->toBe(500.0)
            ->and((float)$transaction->net_amount)->toBe(375.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($stepOffer->id);

        SuspendOffer::run($specialOffer);
        SuspendOffer::run($stepOffer);
        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('SubmitOrder gift offers: buy X of product get different product free', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((int)$transaction->quantity_ordered)->toBe(3);

        $giftProductData = array_merge(
            Product::factory()->definition(),
            [
                'code'        => 'GIFT-PROD',
                'price'       => 50,
                'trade_units' => [
                    [
                        'id'       => $this->tradeUnit[0]->id ?? $this->tradeUnit->id,
                        'quantity' => 1
                    ]
                ],
            ]
        );
        $giftProduct     = StoreProduct::make()->action($this->product->family, $giftProductData);

        $offer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'free_product_id'            => $giftProduct->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $offer->refresh();

        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue()
            ->and($offer->type)->toBe('Gift')
            ->and($offer->trigger_type)->toBe('Product')
            ->and($offer->trigger_id)->toBe($this->product->id)
            ->and($offer->offerAllowances->first()->type)->toBe(OfferAllowanceType::GIFT);

        SubmitOrder::make()->processGiftOffers($order);

        $giftTransaction = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->first();
        expect($giftTransaction)->not->toBeNull()
            ->and((float)$giftTransaction->quantity_bonus)->toBe(1.0)
            ->and(Arr::get($giftTransaction->offers_data, 'o.o'))->toBe($offer->id);

        $giftTransaction->forceDelete();
        SuspendOffer::run($offer);
    });

    test('SubmitOrder: a gift from an offer that has since ended is dropped on re-submit', function () {
        $order       = Order::latest('id')->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();

        $offer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'free_product_id'            => $giftProduct->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        SubmitOrder::make()->processGiftOffers($order);

        $giftTransaction = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->first();
        expect($giftTransaction)->not->toBeNull();

        FinishOffer::make()->handle($offer->refresh(), false);

        SubmitOrder::make()->removeGiftsFromOffersNoLongerLive($order->refresh());

        expect($giftTransaction->fresh()->trashed())->toBeTrue();

        $giftTransaction->forceDelete();
    });

    test('SubmitOrder: adding a gift keeps the prices the customer paid when an offer started after checkout', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->where('model_id', $this->product->id)->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();
        $netPaid     = (float)$order->net_amount;

        expect((float)$transaction->net_amount)->toBe(270.0);

        $giftOffer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'free_product_id'            => $giftProduct->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        Queue::fake();
        $lateOffer = StoreProductDiscount::make()->action(
            $this->product,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 1,
                'percentage_off'             => 0.30,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        $submitOrder = SubmitOrder::make();
        $submitOrder->processGiftOffers($order->refresh());
        $submitOrder->recalculateTotalsKeepingPrices($order);

        $giftTransaction = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->first();

        expect($giftTransaction)->not->toBeNull()
            ->and((float)$transaction->refresh()->net_amount)->toBe(270.0)
            ->and((float)$order->refresh()->net_amount)->toBe($netPaid);

        $giftTransaction->forceDelete();
        SuspendOffer::run($giftOffer->refresh());
        SuspendOffer::run($lateOffer->refresh());
    });

    test('SubmitOrder: a gift for a product already bought in the basket is its own line and leaves the paid line alone', function () {
        $order       = Order::latest('id')->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();

        $paidTransaction = StoreTransaction::make()->action($order, $giftProduct->currentHistoricProduct, ['quantity_ordered' => 1]);

        $offer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'free_product_id'            => $giftProduct->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        SubmitOrder::make()->processGiftOffers($order->refresh());

        $paidTransaction->refresh();
        $giftTransaction = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->first();

        expect($paidTransaction->trashed())->toBeFalse()
            ->and($paidTransaction->is_gift)->toBeFalse()
            ->and((float)$paidTransaction->quantity_ordered)->toBe(1.0)
            ->and(Arr::get($paidTransaction->offers_data, 'o.t'))->not->toBe('gift')
            ->and($giftTransaction)->not->toBeNull()
            ->and($giftTransaction->id)->not->toBe($paidTransaction->id)
            ->and((float)$giftTransaction->quantity_bonus)->toBe(1.0);

        $giftTransaction->forceDelete();
        $paidTransaction->forceDelete();
        SuspendOffer::run($offer);
    });

    test('SubmitOrder: re-submitting an order sent back to the basket does not add the gift twice', function () {
        $order       = Order::latest('id')->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();

        $offer = StoreBuyXGetCheapestFree::make()->actionForProduct(
            $this->product,
            [
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 1,
                'free_product_id'            => $giftProduct->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );

        SubmitOrder::make()->processGiftOffers($order->refresh());
        SubmitOrder::make()->processGiftOffers($order->refresh());

        $giftTransactions = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->get();

        expect($giftTransactions)->toHaveCount(1);

        DeleteTransaction::make()->action($giftTransactions->first());
        SubmitOrder::make()->processGiftOffers($order->refresh());

        $giftTransactions = Transaction::withTrashed()->where('order_id', $order->id)->where('is_gift', true)->where('model_id', $giftProduct->id)->get();

        expect($giftTransactions->whereNull('deleted_at'))->toHaveCount(1);

        DB::table('transaction_has_offer_allowances')->whereIn('transaction_id', $giftTransactions->pluck('id'))->delete();
        $giftTransactions->each->forceDelete();
        SuspendOffer::run($offer);
    });

    test('SubmitOrder: a family BOGOF adds free units of each product bought, within stock, and works them out again at every submit', function () {
        $order          = Order::latest('id')->first();
        $productStock   = $this->product->only(['available_quantity', 'is_on_demand']);
        $this->product->update(['available_quantity' => 1000, 'is_on_demand' => false]);

        expect(fn () => StoreBuyXGetCheapestFree::make()->action(
            $this->product->family,
            ['trigger_data_item_quantity' => 1, 'free_quantity' => 1, 'duration' => 'permanent', 'start_at' => now()]
        ))->toThrow(ValidationException::class);

        $offer = StoreBuyXGetCheapestFree::make()->action(
            $this->product->family,
            [
                'trigger_data_item_quantity' => 1,
                'free_quantity'              => 1,
                'auto_add'                   => true,
                'duration'                   => 'permanent',
                'start_at'                   => now(),
            ]
        );

        $orderedQuantity = (int)Transaction::where('order_id', $order->id)->where('model_type', 'Product')->where('model_id', $this->product->id)->where('is_gift', false)->sum('quantity_ordered');
        expect($orderedQuantity)->toBeGreaterThan(0)
            ->and($offer->type)->toBe('Gift')
            ->and($offer->trigger_type)->toBe('ProductCategory')
            ->and($offer->trigger_id)->toBe($this->product->family_id)
            ->and(Arr::get($offer->offerAllowances()->first()->data, 'same_product'))->toBeTrue()
            ->and($offer->allowance_signature)->toEndWith('same@'.$this->product->family_id)
            ->and(collect(Arr::get($this->product->family->refresh()->offers_data, 'offers.'.$offer->id.'.allowances'))->pluck('label')->all())->toBe(['Buy 1 get 1 free']);

        $giftLines = collect(SubmitOrder::make()->getSameProductGiftLines($order, $this->product->family_id, 1, 1))
            ->mapWithKeys(fn (array $giftLine) => [$giftLine[0]->id => $giftLine[1]]);
        expect($giftLines->get($this->product->id))->toBe($orderedQuantity);

        $order->update(['offer_meters' => [$offer->allowance_signature => ['offer_id' => $offer->id, 'label' => $offer->name, 'is_gift' => true, 'metadata' => ['current' => $orderedQuantity, 'target' => 1]]]]);
        $preview = collect(GetBasketBonusStockPreview::run($order->refresh()))->firstWhere('offer_id', $offer->id);
        expect($preview['is_same_product'])->toBeTrue()
            ->and($preview['is_reached'])->toBeTrue()
            ->and(collect($preview['products'])->firstWhere('id', $this->product->id)['quantity'])->toBe($orderedQuantity);

        SubmitOrder::make()->processGiftOffers($order->refresh());
        SubmitOrder::make()->processGiftOffers($order->refresh());

        $giftTransactions = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $this->product->id)->get();
        expect($giftTransactions)->toHaveCount(1)
            ->and((float)$giftTransactions->first()->quantity_bonus)->toBe((float)$orderedQuantity)
            ->and((int)DB::table('transaction_has_offer_allowances')->where('transaction_id', $giftTransactions->first()->id)->value('number_of_free_items'))->toBe($orderedQuantity)
            ->and((float)Transaction::where('order_id', $order->id)->where('is_gift', false)->where('model_id', $this->product->id)->sum('quantity_ordered'))->toBe((float)$orderedQuantity);

        $this->product->update(['available_quantity' => $orderedQuantity + 1]);
        SubmitOrder::make()->processGiftOffers($order->refresh());

        $giftTransactions = Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $this->product->id)->get();
        expect($giftTransactions)->toHaveCount(1)
            ->and((float)$giftTransactions->first()->quantity_bonus)->toBe(1.0);

        SubmitOrder::make()->removeSameProductGiftLines($order->refresh());
        expect(Transaction::where('order_id', $order->id)->where('is_gift', true)->where('model_id', $this->product->id)->count())->toBe(0);

        $giftTransactions = Transaction::withTrashed()->where('order_id', $order->id)->where('is_gift', true)->where('model_id', $this->product->id)->get();
        DB::table('transaction_has_offer_allowances')->whereIn('transaction_id', $giftTransactions->pluck('id'))->delete();
        $giftTransactions->each->forceDelete();
        $this->product->update($productStock);
        SuspendOffer::run($offer);
    });

    test('SubmitOrder: buy X from a family gets its discontinued stock free and the offer ends when it is gone', function () {
        $order       = Order::latest('id')->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();
        $giftProduct->update(['state' => ProductStateEnum::DISCONTINUING, 'available_quantity' => 1]);

        $offer = StoreProductCategoryDiscount::make()->action(
            $this->product->family,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 3,
                'free_quantity'              => 2,
                'duration'                   => 'permanent',
                'start_at'                   => now(),
            ]
        );

        expect($offer->type)->toBe('Gift')
            ->and($offer->trigger_type)->toBe('ProductCategory')
            ->and($offer->status)->toBeTrue();

        SubmitOrder::make()->processGiftOffers($order->refresh());

        $giftTransactions = Transaction::where('order_id', $order->id)->where('is_gift', true)->get();

        expect($giftTransactions)->toHaveCount(1)
            ->and($giftTransactions->first()->model_id)->toBe($giftProduct->id)
            ->and((float)$giftTransactions->first()->quantity_bonus)->toBe(1.0)
            ->and($offer->refresh()->status)->toBeFalse();

        DB::table('transaction_has_offer_allowances')->whereIn('transaction_id', $giftTransactions->pluck('id'))->delete();
        $giftTransactions->each->forceDelete();
        $giftProduct->update(['state' => ProductStateEnum::ACTIVE]);
    });

    test('basket previews the discontinued stock a family offer will give, as a free line once the family quantity is reached', function () {
        $order       = Order::latest('id')->first();
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->firstOrFail();
        $giftProduct->update(['state' => ProductStateEnum::DISCONTINUING, 'available_quantity' => 5, 'is_for_sale' => true, 'exclusive_for_customer_id' => null, 'is_on_demand' => false]);
        $order->customer->update(['settings' => [...($order->customer->settings ?? []), 'is_gift_opted_out' => false]]);

        $familyId       = $this->product->family_id;
        $familyQuantity = (int)DB::table('transactions')
            ->join('products', 'products.id', '=', 'transactions.model_id')
            ->where('transactions.order_id', $order->id)
            ->where('transactions.model_type', 'Product')
            ->where('products.family_id', $familyId)
            ->whereNull('transactions.deleted_at')
            ->sum('transactions.quantity_ordered');
        expect($familyQuantity)->toBeGreaterThan(0);

        $offer = StoreProductCategoryDiscount::make()->action(
            $this->product->family,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => $familyQuantity,
                'free_quantity'              => 2,
                'duration'                   => 'permanent',
                'start_at'                   => now(),
                'accept_responsibility'      => 'I accept responsibility',
            ]
        );

        OrderHydrateCategoriesData::run($order->refresh());
        CalculateOrderDiscounts::run($order->refresh());
        $gift = collect(GetBasketBonusStockPreview::run($order->refresh()))->firstWhere('offer_id', $offer->id);

        expect($gift)->not->toBeNull()
            ->and($gift['is_reached'])->toBeTrue()
            ->and($gift['is_in_basket'])->toBeFalse()
            ->and($gift['quantity'])->toBe(2)
            ->and($gift['family_code'])->toBe($this->product->family->code)
            ->and(collect($gift['products'])->sum('quantity'))->toBe(2)
            ->and(collect($gift['products'])->pluck('id'))->toContain($giftProduct->id);

        $offer->update(['trigger_data' => ['item_quantity' => $familyQuantity + 1]]);
        CalculateOrderDiscounts::run($order->refresh());
        $gift = collect(GetBasketBonusStockPreview::run($order->refresh()))->firstWhere('offer_id', $offer->id);

        expect($gift['is_reached'])->toBeFalse()
            ->and($gift['current'])->toBe((float)$familyQuantity)
            ->and($gift['target'])->toBe((float)($familyQuantity + 1));

        FinishOffer::run($offer, false);
        CalculateOrderDiscounts::run($order->refresh());
        $giftProduct->update(['state' => ProductStateEnum::ACTIVE]);
    });

    test('discontinued stock offer giving as many as it asks for needs the staff to accept responsibility', function () {
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->firstOrFail();
        $giftProduct->update(['state' => ProductStateEnum::DISCONTINUING, 'available_quantity' => 5, 'is_for_sale' => true, 'exclusive_for_customer_id' => null, 'is_on_demand' => false]);
        $offerData = [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 1,
            'free_quantity'              => 2,
            'duration'                   => 'permanent',
            'start_at'                   => now(),
        ];

        expect(fn () => StoreProductCategoryDiscount::make()->action($giftProduct->family, $offerData))->toThrow(ValidationException::class)
            ->and(fn () => StoreProductCategoryDiscount::make()->action($giftProduct->family, [...$offerData, 'accept_responsibility' => 'yes']))->toThrow(ValidationException::class);

        $offer = StoreProductCategoryDiscount::make()->action($giftProduct->family, [...$offerData, 'accept_responsibility' => ' i accept RESPONSIBILITY ']);

        expect($offer->type)->toBe('Gift')
            ->and($offer->status)->toBeTrue();

        FinishOffer::run($offer, false);
        $giftProduct->update(['state' => ProductStateEnum::ACTIVE]);
    });

    test('discontinued stock offer: an active product whose SKOs are all discontinuing is a candidate, unless not for sale, exclusive or on demand', function () {
        $giftProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->firstOrFail();
        $giftProduct->update([
            'state'                     => ProductStateEnum::ACTIVE,
            'available_quantity'        => 5,
            'is_for_sale'               => true,
            'exclusive_for_customer_id' => null,
            'is_on_demand'              => false,
        ]);
        $orgStock = OrgStock::where('organisation_id', $this->shop->organisation_id)
            ->where('state', OrgStockStateEnum::ACTIVE)
            ->whereNotIn('id', $giftProduct->orgStocks()->pluck('org_stocks.id'))
            ->orderByDesc('id')
            ->firstOrFail();
        $giftProduct->orgStocks()->attach($orgStock->id, ['quantity' => 1]);
        $isCandidate = fn () => GetDiscontinuingProductsInFamily::run($giftProduct->family)->pluck('id')->contains($giftProduct->id);

        expect($isCandidate())->toBeFalse();

        $orgStock->update(['state' => OrgStockStateEnum::DISCONTINUING]);
        expect($isCandidate())->toBeTrue();

        $giftProduct->update(['is_for_sale' => false]);
        expect($isCandidate())->toBeFalse();
        $giftProduct->update(['is_for_sale' => true, 'exclusive_for_customer_id' => $this->customer->id]);
        expect($isCandidate())->toBeFalse();
        $giftProduct->update(['exclusive_for_customer_id' => null, 'is_on_demand' => true]);
        expect($isCandidate())->toBeFalse();

        $giftProduct->update(['is_on_demand' => false]);
        $orgStock->update(['state' => OrgStockStateEnum::ACTIVE]);
        $giftProduct->orgStocks()->detach($orgStock->id);
    });

    test('CalculateOrderDiscounts: mix and match cheapest free across different family products', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $cheapProduct = Product::where('shop_id', $this->shop->id)->where('code', 'GIFT-PROD')->first();
        expect($cheapProduct)->not->toBeNull()
            ->and($cheapProduct->family_id)->toBe($this->product->family_id);

        $cheapTransaction = StoreTransaction::make()->action(
            $order,
            $cheapProduct->currentHistoricProduct,
            ['quantity_ordered' => 1]
        );

        $offer = StoreBuyXGetCheapestFree::make()->action(
            $this->product->family,
            [
                'trigger_data_item_quantity' => 2,
                'free_quantity'              => 1,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        expect($offer)->toBeInstanceOf(Offer::class);

        CalculateOrderDiscounts::run($order->refresh());

        $transaction->refresh();
        $cheapTransaction->refresh();

        expect((float)$cheapTransaction->gross_amount)->toBe(50.0)
            ->and((float)$cheapTransaction->net_amount)->toBe(0.0)
            ->and(Arr::get($cheapTransaction->offers_data, 'o.nf'))->toBe(1)
            ->and((float)Arr::get($cheapTransaction->offers_data, 'o.f'))->toBe(50.0)
            ->and((float)$transaction->net_amount)->toBe(200.0)
            ->and(Arr::get($transaction->offers_data, 'o.nf'))->toBe(1)
            ->and((float)Arr::get($transaction->offers_data, 'o.f'))->toBe(100.0);

        SuspendOffer::run($offer);
        DeleteTransaction::run($cheapTransaction->refresh());
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('sub-department offers: percentage, quantity, amount, voucher and shipping scopes', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->orderBy('id')->first();

        $subDepartmentData = ProductCategory::factory()->definition();
        data_set($subDepartmentData, 'code', 'SDEP-T');
        data_set($subDepartmentData, 'type', ProductCategoryTypeEnum::SUB_DEPARTMENT->value);
        $subDepartment = StoreProductCategory::make()->action($department, $subDepartmentData);

        $subFamilyData = ProductCategory::factory()->definition();
        data_set($subFamilyData, 'code', 'SDEP-FAM');
        data_set($subFamilyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $subFamily = StoreProductCategory::make()->action($subDepartment, $subFamilyData);

        $subProductData = array_merge(
            Product::factory()->definition(),
            [
                'code'        => 'SDEP-PROD',
                'price'       => 60,
                'trade_units' => [
                    [
                        'id'       => $this->tradeUnit[0]->id ?? $this->tradeUnit->id,
                        'quantity' => 1
                    ]
                ],
            ]
        );
        $subProduct = StoreProduct::make()->action($subFamily, $subProductData);
        expect($subProduct->sub_department_id)->toBe($subDepartment->id);

        $subTransaction = StoreTransaction::make()->action($order, $subProduct->currentHistoricProduct, ['quantity_ordered' => 2]);
        $subTransaction->refresh();
        expect($subTransaction->sub_department_id)->toBe($subDepartment->id)
            ->and((float)$subTransaction->gross_amount)->toBe(120.0);

        $subDepartmentOffer = StoreProductCategoryDiscount::make()->action($subDepartment, [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 1,
            'percentage_off'             => 0.25,
            'duration'                   => 'permanent',
            'start_at'                   => now(),
        ]);
        expect($subDepartmentOffer->refresh()->type)->toBe('Subdepartment Ordered');

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        $subTransaction->refresh();
        expect((float)$subTransaction->net_amount)->toBe(90.0)
            ->and(Arr::get($subTransaction->offers_data, 'o.o'))->toBe($subDepartmentOffer->id)
            ->and((float)$transaction->net_amount)->toBe(270.0);

        $subDepartmentOffer->update(['type' => 'Subdepartment Quantity Ordered', 'trigger_data' => ['item_quantity' => 5]]);
        CalculateOrderDiscounts::run($order->refresh());
        $subTransaction->refresh();
        expect((float)$subTransaction->net_amount)->toBe(108.0);

        $subDepartmentOffer->update(['type' => 'Subdepartment Amount Ordered', 'trigger_data' => ['item_amount' => 100]]);
        CalculateOrderDiscounts::run($order->refresh());
        $subTransaction->refresh();
        expect((float)$subTransaction->net_amount)->toBe(90.0);

        SuspendOffer::run($subDepartmentOffer);

        $subDepartmentVoucher = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'SUBDEP30',
            'name'               => 'Sub-department voucher',
            'offer_amount'       => 100,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 30,
            'target_type'        => 'sub_department',
            'target_id'          => $subDepartment->id,
            'allowance_type'     => 'percentage_off',
        ]);
        AddVoucherToOrder::run($order, ['voucher' => 'SUBDEP30']);
        $transaction->refresh();
        $subTransaction->refresh();
        expect((float)$subTransaction->net_amount)->toBe(84.0)
            ->and(Arr::get($subTransaction->offers_data, 'o.o'))->toBe($subDepartmentVoucher->id)
            ->and((float)$transaction->net_amount)->toBe(270.0);
        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($subDepartmentVoucher);

        $shippingOffer = StoreDiscountShipping::make()->handle($this->shop, [
            'name'             => 'Sub-department shipping',
            'min_order_amount' => 100,
            'target_type'      => 'sub_department',
            'target_id'        => $subDepartment->id,
            'start_at'         => now()->toDateTimeString(),
            'end_at'           => now()->addDays(7)->toDateTimeString(),
        ]);
        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();
        expect(Arr::get(CalculateOrderShipping::make()->matchScopedShippingOffer($order->refresh(), $this->shop->offers_data), 'id'))->toBe($shippingOffer->id);
        SuspendOffer::run($shippingOffer);
        ShopHydrateOffersData::run($this->shop->id);

        SuspendOffer::run($subDepartmentOffer);
        DeleteTransaction::run($subTransaction->refresh());
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('department and product voucher targets', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->orderBy('id')->first();

        $departmentVoucher = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'DEP30',
            'name'               => 'Department voucher',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 30,
            'target_type'        => 'department',
            'target_id'          => $department->id,
            'allowance_type'     => 'percentage_off',
        ]);
        AddVoucherToOrder::run($order, ['voucher' => 'DEP30']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(210.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($departmentVoucher->id);
        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($departmentVoucher);

        $productVoucher = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'PROD50',
            'name'               => 'Product voucher',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 50,
            'target_type'        => 'product',
            'target_id'          => $this->product->id,
            'allowance_type'     => 'percentage_off',
        ]);
        AddVoucherToOrder::run($order, ['voucher' => 'PROD50']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(150.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($productVoucher->id);
        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($productVoucher);

        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('multiple competing offers on the same transaction: best discount wins', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((int)$transaction->quantity_ordered)->toBe(3);

        $familyOffer = StoreProductCategoryDiscount::make()->action($this->product->family, [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 1,
            'percentage_off'             => 0.20,
            'duration'                   => 'permanent',
            'start_at'                   => now(),
        ]);

        $stepOffer = StoreProductStepDiscount::make()->action($this->product, [
            'steps'    => [
                ['min_quantity' => 1, 'percentage_off' => 0.15],
                ['min_quantity' => 5, 'percentage_off' => 0.40],
            ],
            'duration' => 'permanent',
            'start_at' => now(),
        ]);

        $freeOffer = StoreBuyXGetCheapestFree::make()->actionForProduct($this->product, [
            'trigger_data_item_quantity' => 3,
            'free_quantity'              => 1,
            'duration'                   => 'permanent',
            'start_at'                   => now(),
        ]);

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(200.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($freeOffer->id);

        SuspendOffer::run($freeOffer);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($familyOffer->id);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 5]);
        $transaction->refresh();
        expect((float)$transaction->gross_amount)->toBe(500.0)
            ->and((float)$transaction->net_amount)->toBe(300.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($stepOffer->id);

        SuspendOffer::run($stepOffer);
        SuspendOffer::run($familyOffer);
        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('customer exclusive offers: amount threshold and any order', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        $customerOffer = StoreCustomerOffers::run($this->shop, [
            'customer_id'      => $order->customer_id,
            'min_order_amount' => 1000,
            'percentage_off'   => 15,
            'target_type'      => 'shop',
            'target_id'        => $this->shop->id,
            'duration'         => 'permanent',
            'start_at'         => now(),
        ]);
        expect($customerOffer->refresh()->type)->toBe('Customer Amount Ordered');

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $customerOffer->update(['trigger_data' => ['min_order_amount' => 250]]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(255.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.85, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($customerOffer->id);

        $customerOffer->update(['type' => 'Customer Any Order', 'trigger_data' => ['min_order_amount' => 0]]);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(255.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($customerOffer->id);

        SuspendOffer::run($customerOffer);
    });

    test('voucher offers apply only while attached to the order', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        $voucherOffer = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'SAVE20',
            'name'               => 'Save 20',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 20,
            'target_type'        => 'shop',
            'target_id'          => $this->shop->id,
            'allowance_type'     => 'percentage_off',
        ]);
        expect($voucherOffer)->toBeInstanceOf(Offer::class)
            ->and($voucherOffer->refresh()->type)->toBe('Voucher Any Order');

        AddVoucherToOrder::run($order, ['voucher' => 'SAVE20']);
        $order->refresh();
        $transaction->refresh();
        expect($order->offer_voucher_id)->toBe($voucherOffer->id)
            ->and((float)$transaction->net_amount)->toBe(240.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.8, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($voucherOffer->id);

        $voucherCustomers = function () use ($voucherOffer) {
            $rows = get(route('grp.org.shops.show.discounts.offers.index', [$this->organisation->slug, $this->shop->slug, 'sort' => '-id']))
                ->viewData('page')['props']['data']['data'];

            return collect($rows)->firstWhere('id', $voucherOffer->id)['customers'];
        };
        $originalState = $order->state;
        $order->updateQuietly(['state' => OrderStateEnum::CREATING]);
        expect($voucherCustomers())->toBe(0);
        $order->updateQuietly(['state' => OrderStateEnum::SUBMITTED]);
        expect($voucherCustomers())->toBe(1);
        $order->updateQuietly(['state' => $originalState]);

        RemoveVoucherFromOrder::run($order);
        $order->refresh();
        $transaction->refresh();
        expect($order->offer_voucher_id)->toBeNull()
            ->and((float)$transaction->net_amount)->toBe(270.0);

        $voucherOffer->update(['type' => 'Voucher Amount Ordered', 'trigger_data' => ['item_amount' => 1000]]);
        AddVoucherToOrder::run($order, ['voucher' => 'SAVE20']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $voucherOffer->update(['trigger_data' => ['item_amount' => 250]]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0);

        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($voucherOffer);
    });

    test('cross family discount: spend on one family discounts another family', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0);

        $department = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();

        $familyBData = ProductCategory::factory()->definition();
        data_set($familyBData, 'code', 'XFAM-B');
        data_set($familyBData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $familyB = StoreProductCategory::make()->action($department, $familyBData);

        $productBData = array_merge(
            Product::factory()->definition(),
            [
                'code'        => 'XFAM-PROD',
                'price'       => 40,
                'trade_units' => [
                    [
                        'id'       => $this->tradeUnit[0]->id ?? $this->tradeUnit->id,
                        'quantity' => 1
                    ]
                ],
            ]
        );
        $productB     = StoreProduct::make()->action($familyB, $productBData);
        $transactionB = StoreTransaction::make()->action($order, $productB->currentHistoricProduct, ['quantity_ordered' => 1]);

        $crossOffer = StoreProductCategoryDiscount::make()->action(
            $this->product->family,
            [
                'type'                       => 'quantity',
                'trigger_data_item_quantity' => 1,
                'percentage_off'             => 0.50,
                'target_product_category_id' => $familyB->id,
                'duration'                   => 'interval',
                'start_at'                   => now(),
                'end_at'                     => now()->addDays(14)->toDateTimeString(),
            ]
        );
        $crossOffer->refresh();

        $allowance = $crossOffer->offerAllowances->first();
        expect($crossOffer->trigger_id)->toBe($this->product->family_id)
            ->and($allowance->target_id)->toBe($familyB->id)
            ->and(Arr::get($allowance->data, 'category_id'))->toBe($familyB->id);

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        $transactionB->refresh();

        expect((float)$transactionB->gross_amount)->toBe(40.0)
            ->and((float)$transactionB->net_amount)->toBe(20.0)
            ->and(Arr::get($transactionB->offers_data, 'o.o'))->toBe($crossOffer->id)
            ->and((float)$transaction->net_amount)->toBe(270.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->not->toBe($crossOffer->id);

        SuspendOffer::run($crossOffer);
        DeleteTransaction::run($transactionB->refresh());
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('scoped vouchers: family target with scope minimum spend', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0);

        $voucherOffer = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'FAM20',
            'name'               => 'Family voucher',
            'offer_amount'       => 250,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 20,
            'target_type'        => 'family',
            'target_id'          => $this->product->family_id,
            'allowance_type'     => 'percentage_off',
        ]);
        $voucherOffer->refresh();

        $allowance = $voucherOffer->offerAllowances->first();
        expect($allowance->target_type)->toBe(OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_PRODUCT_CATEGORY)
            ->and(Arr::get($allowance->data, 'category_id'))->toBe($this->product->family_id)
            ->and((float)Arr::get($allowance->data, 'item_amount'))->toBe(250.0);

        AddVoucherToOrder::run($order, ['voucher' => 'FAM20']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($voucherOffer->id);

        $allowanceData                = $allowance->data;
        $allowanceData['item_amount'] = 5000;
        $allowance->update(['data' => $allowanceData]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($voucherOffer);
    });

    test('scoped vouchers: collection target', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        expect((float)$transaction->net_amount)->toBe(270.0);

        $collection = StoreCollection::make()->action($this->shop, [
            'code' => 'VCOL',
            'name' => 'Voucher Collection',
        ]);
        AttachModelToCollection::run($collection, $this->product);

        $voucherOffer = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'COL15',
            'name'               => 'Collection voucher',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 15,
            'target_type'        => 'collection',
            'target_id'          => $collection->id,
            'allowance_type'     => 'percentage_off',
        ]);
        $voucherOffer->refresh();

        expect($voucherOffer->offerAllowances->first()->target_type)->toBe(OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_COLLECTION)
            ->and(Arr::get($voucherOffer->offerAllowances->first()->data, 'collection_id'))->toBe($collection->id);

        AddVoucherToOrder::run($order, ['voucher' => 'COL15']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(255.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($voucherOffer->id);

        RemoveVoucherFromOrder::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        SuspendOffer::run($voucherOffer);
    });

    test('scoped discounted shipping offers', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $offer = StoreDiscountShipping::make()->handle($this->shop, [
            'name'             => 'Family free shipping',
            'min_order_amount' => 250,
            'target_type'      => 'family',
            'target_id'        => $this->product->family_id,
            'start_at'         => now()->toDateTimeString(),
            'end_at'           => now()->addDays(7)->toDateTimeString(),
        ]);
        expect($offer)->toBeInstanceOf(Offer::class)
            ->and(Arr::get($offer->trigger_data, 'target_type'))->toBe('family')
            ->and(Arr::get($offer->trigger_data, 'target_id'))->toBe($this->product->family_id);

        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();

        $scopedData = Arr::get($this->shop->offers_data, 'discounted_shipping_scoped');
        expect($scopedData)->toHaveKey($offer->id)
            ->and(Arr::get($this->shop->offers_data, 'discounted_shipping.id'))->not->toBe($offer->id);

        $order->refresh();
        $matched = CalculateOrderShipping::make()->matchScopedShippingOffer($order, $this->shop->offers_data);
        expect(Arr::get($matched, 'id'))->toBe($offer->id)
            ->and(Arr::get($matched, 'offer_allowance_id'))->not->toBeNull();

        $offer->update(['trigger_data' => ['min_order_amount' => 5000, 'target_type' => 'family', 'target_id' => $this->product->family_id]]);
        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();
        expect(CalculateOrderShipping::make()->matchScopedShippingOffer($order, $this->shop->offers_data))->toBeNull();

        $offer->update(['trigger_data' => ['min_order_amount' => 250, 'target_type' => 'product', 'target_id' => $this->product->id]]);
        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();
        expect(Arr::get(CalculateOrderShipping::make()->matchScopedShippingOffer($order, $this->shop->offers_data), 'id'))->toBe($offer->id);

        $collection = Collection::where('shop_id', $this->shop->id)->where('code', 'VCOL')->first();
        expect($collection)->not->toBeNull();
        $offer->update(['trigger_data' => ['min_order_amount' => 250, 'target_type' => 'collection', 'target_id' => $collection->id]]);
        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();
        expect(Arr::get(CalculateOrderShipping::make()->matchScopedShippingOffer($order, $this->shop->offers_data), 'id'))->toBe($offer->id);

        SuspendOffer::run($offer);
        ShopHydrateOffersData::run($this->shop->id);
        $this->shop->refresh();
        expect(Arr::get($this->shop->offers_data, 'discounted_shipping_scoped'))->toBe([]);
    });

    test('amount off vouchers: 30% cap validation, order totals and tax base', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((float)$order->refresh()->amount_off)->toBe(0.0);

        expect(fn () => StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'CASH40',
            'name'               => 'Too big amount off',
            'offer_amount'       => 100,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'amount_off'         => 40,
            'target_type'        => 'shop',
            'target_id'          => $this->shop->id,
            'allowance_type'     => 'amount_off',
        ]))->toThrow(ValidationException::class);

        expect(fn () => StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'CASH25',
            'name'               => 'No min purchase',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'amount_off'         => 25,
            'target_type'        => 'shop',
            'target_id'          => $this->shop->id,
            'allowance_type'     => 'amount_off',
        ]))->toThrow(ValidationException::class);

        $voucherOffer = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'CASH25',
            'name'               => '25 off',
            'offer_amount'       => 100,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'amount_off'         => 25,
            'target_type'        => 'shop',
            'target_id'          => $this->shop->id,
            'allowance_type'     => 'amount_off',
        ]);
        $voucherOffer->refresh();

        expect($voucherOffer->offerAllowances->first()->type)->toBe(OfferAllowanceType::AMOUNT_OFF)
            ->and((float)Arr::get($voucherOffer->offerAllowances->first()->data, 'amount_off'))->toBe(25.0);

        AddVoucherToOrder::run($order, ['voucher' => 'CASH25']);
        $order->refresh();
        $transaction->refresh();

        $taxRate = $order->taxCategory->rate;
        expect((float)$order->amount_off)->toBe(25.0)
            ->and((float)$transaction->net_amount)->toBe(270.0)
            ->and((float)$order->net_amount)->toBe(245.0)
            ->and((float)$order->tax_amount)->toEqualWithDelta(245.0 * $taxRate, 0.01)
            ->and((float)$order->total_amount)->toEqualWithDelta(245.0 * (1 + $taxRate), 0.01);

        RemoveVoucherFromOrder::run($order);
        $order->refresh();
        expect((float)$order->amount_off)->toBe(0.0)
            ->and((float)$order->net_amount)->toBe(270.0);

        SuspendOffer::run($voucherOffer);
    });

    test('CalculateOrderShipping end to end: zone schema, scoped discount and revert', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Normal shipping']);
        $zone   = StoreShippingZone::make()->action($schema, [
            'code'        => 'ZONE-ALL',
            'name'        => 'Whole world',
            'status'      => true,
            'price'       => [
                'type'  => 'Step Order Items Net Amount',
                'steps' => [
                    ['from' => 0, 'to' => 500, 'price' => 10],
                    ['from' => 500, 'to' => 'INF', 'price' => 0],
                ],
            ],
            'position'    => 1,
            'is_failover' => false,
        ]);

        $discountSchema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Discounted shipping']);
        $discountZone   = StoreShippingZone::make()->action($discountSchema, [
            'code'        => 'ZONE-FREE',
            'name'        => 'Whole world free',
            'status'      => true,
            'price'       => [
                'type'  => 'Step Order Items Net Amount',
                'steps' => [
                    ['from' => 0, 'to' => 'INF', 'price' => 0],
                ],
            ],
            'position'    => 1,
            'is_failover' => false,
        ]);

        $this->shop->update([
            'shipping_zone_schema_id'          => $schema->id,
            'discount_shipping_zone_schema_id' => $discountSchema->id,
        ]);

        $order->update(['shipping_engine' => OrderShippingEngineEnum::AUTO]);
        OrderHydrateTransactions::run($order);
        $order = $order->refresh();
        expect($order->stats->number_item_transactions)->toBeGreaterThan(0);
        CalculateOrderShipping::run($order);
        $shippingTransaction = $order->transactions()->where('model_type', 'ShippingZone')->first();
        $order->refresh();
        expect($shippingTransaction)->not->toBeNull()
            ->and((float)$shippingTransaction->net_amount)->toBe(10.0)
            ->and($order->shipping_zone_id)->toBe($zone->id)
            ->and($order->shipping_zone_schema_id)->toBe($schema->id)
            ->and((float)$order->shipping_amount)->toBe(10.0);

        $shippingOffer = StoreDiscountShipping::make()->handle($this->shop, [
            'code'             => 'sh-e2e-family',
            'name'             => 'Family shipping discount',
            'min_order_amount' => 250,
            'target_type'      => 'family',
            'target_id'        => $this->product->family_id,
            'start_at'         => now()->toDateTimeString(),
            'end_at'           => now()->addDays(7)->toDateTimeString(),
        ]);
        ShopHydrateOffersData::run($this->shop->id);

        $order = $order->fresh();
        CalculateOrderShipping::run($order);
        $shippingTransaction->refresh();
        $order->refresh();
        expect((float)$shippingTransaction->net_amount)->toBe(0.0)
            ->and($order->shipping_zone_id)->toBe($discountZone->id)
            ->and($order->discounted_shipping_offer_id)->toBe($shippingOffer->id);

        $pivot = DB::table('transaction_has_offer_allowances')
            ->where('transaction_id', $shippingTransaction->id)
            ->where('offer_id', $shippingOffer->id)
            ->first();
        expect($pivot)->not->toBeNull()
            ->and($pivot->offer_allowance_id)->not->toBeNull();

        $discountZone->update(['territories' => [['country_code' => 'ME', 'included_postal_codes' => null, 'excluded_postal_codes' => null]]]);
        $order = $order->fresh();
        CalculateOrderShipping::run($order);
        $shippingTransaction->refresh();
        $order->refresh();
        expect((float)$shippingTransaction->net_amount)->toBe(10.0)
            ->and($order->shipping_zone_id)->toBe($zone->id)
            ->and($order->discounted_shipping_offer_id)->toBeNull();
        $discountZone->update(['territories' => []]);

        SuspendOffer::run($shippingOffer);
        ShopHydrateOffersData::run($this->shop->id);

        $order = $order->fresh();
        CalculateOrderShipping::run($order);
        $shippingTransaction->refresh();
        $order->refresh();
        expect((float)$shippingTransaction->net_amount)->toBe(10.0)
            ->and($order->shipping_zone_id)->toBe($zone->id)
            ->and($order->discounted_shipping_offer_id)->toBeNull()
            ->and(
                DB::table('transaction_has_offer_allowances')
                    ->where('order_id', $order->id)
                    ->where('model_type', 'ShippingZone')
                    ->count()
            )->toBe(0);

        DB::table('transactions')->where('id', $shippingTransaction->id)->delete();
        $this->shop->update([
            'shipping_zone_schema_id'          => null,
            'discount_shipping_zone_schema_id' => null,
        ]);
        $order = $order->fresh();
        CalculateOrderTotalAmounts::run(order: $order, calculateShipping: false, calculateDiscounts: false);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);
    });

    test('changing the delivery country reprices the shipping', function () {
        $order = Order::latest('id')->first();
        expect($order->state)->toBe(OrderStateEnum::CREATING)
            ->and($order->stats->number_item_transactions)->toBeGreaterThan(0);
        $previousSchemaId = $this->shop->shipping_zone_schema_id;

        $schema = StoreShippingZoneSchema::make()->action($this->shop, ['name' => 'Country shipping']);
        $france = StoreShippingZone::make()->action($schema, [
            'code'        => 'ZONE-FR',
            'name'        => 'France',
            'status'      => true,
            'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 7]]],
            'territories' => [['country_code' => 'FR']],
            'position'    => 2,
            'is_failover' => false,
        ]);
        $restOfWorld = StoreShippingZone::make()->action($schema, [
            'code'        => 'ZONE-ROW',
            'name'        => 'Rest of the world',
            'status'      => true,
            'price'       => ['type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 15]]],
            'position'    => 1,
            'is_failover' => false,
        ]);
        $this->shop->update(['shipping_zone_schema_id' => $schema->id]);
        $order->update(['shipping_engine' => OrderShippingEngineEnum::AUTO]);

        $deliverTo = function (string $countryCode) use ($order): Order {
            $country = Country::where('code', $countryCode)->firstOrFail();

            return UpdateOrderDeliveryAddress::make()->action($order->fresh(), [
                'address' => [
                    'address_line_1' => '1 Test Street',
                    'locality'       => 'Testville',
                    'postal_code'    => '75001',
                    'country_code'   => $country->code,
                    'country_id'     => $country->id,
                ],
            ])->refresh();
        };

        $order = $deliverTo('MT');
        expect($order->shipping_zone_id)->toBe($restOfWorld->id)
            ->and((float)$order->shipping_amount)->toBe(15.0);

        $order = $deliverTo('FR');
        expect($order->shipping_zone_id)->toBe($france->id)
            ->and((float)$order->shipping_amount)->toBe(7.0);

        DB::table('transactions')->where('order_id', $order->id)->where('model_type', 'ShippingZone')->delete();
        $this->shop->update(['shipping_zone_schema_id' => $previousSchemaId]);
        $order->update(['shipping_zone_id' => null, 'shipping_zone_schema_id' => null]);
        CalculateOrderTotalAmounts::run(order: $order->fresh(), calculateShipping: false, calculateDiscounts: false);
    });

    test('shop wide offers: amount threshold and unconditional', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        $shopOffer = StoreShopOffer::run($this->shop, [
            'type'                     => 'amount',
            'trigger_data_item_amount' => 250,
            'percentage_off'           => 0.25,
            'duration'                 => 'permanent',
            'start_at'                 => now(),
        ]);
        expect($shopOffer->refresh()->type)->toBe('Shop Amount Ordered');

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(225.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.75, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($shopOffer->id);

        $shopOffer->update(['trigger_data' => ['item_amount' => 1000]]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $shopOffer->update(['type' => 'Shop Ordered']);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(225.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($shopOffer->id);

        SuspendOffer::run($shopOffer);
    });

    test('shop offer scoped to a collection', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        $nepalCollection = StoreCollection::make()->action($this->shop, ['code' => 'NEPAL', 'name' => 'Made in Nepal']);
        AttachModelToCollection::run($nepalCollection, $this->product);
        $emptyCollection = StoreCollection::make()->action($this->shop, ['code' => 'EMPTY', 'name' => 'Empty collection']);

        $shopOffer = StoreShopOffer::run($this->shop, [
            'type'           => 'quantity',
            'percentage_off' => 0.3,
            'duration'       => 'permanent',
            'start_at'       => now(),
            'collection_id'  => $nepalCollection->id,
        ]);
        $allowance = $shopOffer->refresh()->offerAllowances()->first();
        expect($shopOffer->code)->toBe('so-'.strtolower($this->shop->code).'-nepal')
            ->and($allowance->target_type)->toBe(OfferAllowanceTargetTypeEnum::ALL_PRODUCTS_IN_COLLECTION)
            ->and($allowance->target_id)->toBe($nepalCollection->id);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(210.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($shopOffer->id);

        UpdateTriggerModelOffersData::run($shopOffer);
        expect(Arr::get($this->product->refresh()->offers_data, 'best_percentage_off.percentage_off'))->toBe(0.3)
            ->and(Arr::get($this->product->offers_data, 'offers.'.$shopOffer->id.'.products_triggers_label'))->toContain('Made in Nepal')
            ->and(Arr::get($nepalCollection->refresh()->offers_data, 'number_offers'))->toBe(1);

        $allowance->update(['target_id' => $emptyCollection->id, 'data' => array_merge($allowance->data, ['collection_id' => $emptyCollection->id])]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $allowance->update(['target_id' => $nepalCollection->id]);
        SuspendOffer::run($shopOffer);
        expect(Arr::get($this->product->refresh()->offers_data, 'number_offers'))->toBe(0)
            ->and(Arr::get($nepalCollection->refresh()->offers_data, 'number_offers'))->toBe(0);
    });

    test('department offers: quantity, unconditional and amount thresholds', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        $department  = $this->shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();

        $departmentOffer = StoreProductCategoryDiscount::make()->action($department, [
            'type'                       => 'quantity',
            'trigger_data_item_quantity' => 4,
            'percentage_off'             => 0.35,
            'duration'                   => 'permanent',
            'start_at'                   => now(),
        ]);
        expect($departmentOffer->type)->toBe('Department Quantity Ordered');

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 4]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(260.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.65, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($departmentOffer->id);

        UpdateTransaction::run($transaction, ['quantity_ordered' => 3]);
        $departmentOffer->update(['type' => 'Department Ordered']);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(195.0);

        $departmentOffer->update(['type' => 'Department Amount Ordered', 'trigger_data' => ['item_amount' => 100]]);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(195.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($departmentOffer->id);

        SuspendOffer::run($departmentOffer);
    });

    test('category amount ordered threshold', function () {
        $order         = Order::latest('id')->first();
        $transaction   = Transaction::where('order_id', $order->id)->first();
        $categoryOffer = Offer::where('shop_id', $order->shop_id)->where('type', 'Category Ordered')->orderBy('id')->first();

        ActivateOffer::run($categoryOffer);
        $categoryOffer->update(['type' => 'Category Amount Ordered', 'trigger_data' => ['item_amount' => 100]]);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(120.0)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($categoryOffer->id);

        $categoryOffer->update(['trigger_data' => ['item_amount' => 5000]]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0);

        $categoryOffer->update(['type' => 'Category Ordered', 'trigger_data' => ['item_quantity' => 1]]);
        SuspendOffer::run($categoryOffer);
    });

    test('discretionary discounts interact with regular offers', function () {
        $order                  = Order::latest('id')->first();
        $transaction            = Transaction::where('order_id', $order->id)->first();
        $discretionaryAllowance = OfferAllowance::where('shop_id', $order->shop_id)->where('is_discretionary', true)->first();

        if (!$discretionaryAllowance) {
            $discretionaryCampaign = OfferCampaign::where('shop_id', $order->shop_id)->where('type', OfferCampaignTypeEnum::DISCRETIONARY)->first();
            $discretionaryOffer    = StoreOffer::make()->action(
                $discretionaryCampaign,
                [
                    'state'            => OfferStateEnum::ACTIVE,
                    'status'           => true,
                    'duration'         => OfferDurationEnum::PERMANENT,
                    'code'             => 'di2-'.$this->shop->slug,
                    'name'             => 'Discretionary Discount',
                    'type'             => 'Discretionary',
                    'start_at'         => now(),
                    'is_discretionary' => true,
                ],
                strict: false
            );

            StoreOfferAllowance::make()->action(
                $discretionaryOffer,
                [
                    'code'             => 'di2-'.$this->shop->slug,
                    'state'            => OfferAllowanceStateEnum::ACTIVE,
                    'start_at'         => now(),
                    'trigger_scope'    => 'NA',
                    'is_discretionary' => true,
                ],
                strict: false
            );

            $discretionaryAllowance = OfferAllowance::where('shop_id', $order->shop_id)->where('is_discretionary', true)->first();
        }

        expect($discretionaryAllowance)->not->toBeNull();

        UpdateTransactionDiscretionaryDiscount::run($transaction, [
            'discretionary_offer'       => 0.5,
            'discretionary_offer_label' => 'Manager special',
        ]);
        $order->refresh();
        $transaction->refresh();
        expect(Arr::get($order->discretionary_offers_data, "$transaction->id.percentage"))->toEqual(0.5)
            ->and((float)$transaction->net_amount)->toBe(150.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.5, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.l'))->toBe('Manager special')
            ->and(Arr::get($transaction->offers_data, 'o.oa'))->toBe($discretionaryAllowance->id);

        UpdateTransactionDiscretionaryDiscount::run($transaction, ['discretionary_offer' => 0.1]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and(Arr::get($transaction->offers_data, 'o.l'))->toBe('Manager special');

        UpdateTransactionDiscretionaryDiscount::run($transaction, ['discretionary_offer' => 0.05]);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(285.0)
            ->and(Arr::get($transaction->offers_data, 'o.l'))->toBe('Manager special');

        UpdateTransactionDiscretionaryDiscount::run($transaction, ['discretionary_offer' => 0.1914]);
        $order->refresh();
        $transaction->refresh();
        expect((float)$transaction->discretionary_offer)->toBe(0.1914)
            ->and((float)Arr::get($order->discretionary_offers_data, "$transaction->id.percentage"))->toBe(0.1914)
            ->and((float)$transaction->net_amount)->toBe(242.58);

        UpdateTransactionDiscretionaryDiscount::run($transaction, ['discretionary_offer' => 0]);
        $order->refresh();
        $transaction->refresh();
        expect($order->discretionary_offers_data)->toBe([])
            ->and((float)$transaction->net_amount)->toBe(270.0);
    });

    test('gift offers create meters without discounting', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        $giftOffer = StoreGiftsOffers::run($this->shop, [
            'name'             => 'Free mug',
            'product_id'       => $this->product->id,
            'duration'         => 'permanent',
            'min_order_amount' => 500,
            'quantity'         => 1,
            'start_at'         => now(),
        ]);

        CalculateOrderDiscounts::run($order);
        $order->refresh();
        $transaction->refresh();

        $giftMeter = collect($order->offer_meters)->firstWhere('offer_id', $giftOffer->id);
        expect($giftMeter)->not->toBeNull()
            ->and($giftMeter['is_gift'])->toBeTrue()
            ->and($giftMeter['metadata']['target'])->toEqual(500)
            ->and((float)$giftMeter['metadata']['current'])->toBe(300.0)
            ->and((float)$transaction->net_amount)->toBe(270.0);

        SuspendOffer::run($giftOffer);
    });

    test('cancelled orders are not recalculated and recalculation heals corrupted amounts', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();

        DB::table('transactions')->where('id', $transaction->id)->update(['net_amount' => 999]);
        $order->update(['state' => OrderStateEnum::CANCELLED]);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(999.0);

        $order->update(['state' => OrderStateEnum::CREATING]);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and(Arr::get($transaction->offers_data, 'o.st'))->toBe('fob');
    });

    test('submitted orders keep their submitted discount when current discount is worse', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        $fobOffer    = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();

        SuspendOffer::run($fobOffer);
        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(300.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(1.0, 0.00001)
            ->and($transaction->offers_data)->toBe([])
            ->and(DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)->count())->toBe(0);

        $fobAllowance        = DB::table('offer_allowances')->where('offer_id', $fobOffer->id)->first();
        $submittedOffersData = [
            'v' => 1,
            'o' => [
                'oc'  => $fobOffer->offer_campaign_id,
                'o'   => $fobOffer->id,
                'oa'  => $fobAllowance->id,
                't'   => 'percentage',
                'p'   => '20%',
                'l'   => $fobOffer->name,
                'st'  => 'fob',
                'sto' => null,
                'f'   => 0,
                'nf'  => 0,
            ],
        ];
        $transaction->update([
            'has_discount_when_submitted' => true,
            'submitted_discount_factor'   => 0.8,
            'submitted_offers_data'       => $submittedOffersData,
        ]);
        $order->update(['state' => OrderStateEnum::SUBMITTED]);

        CalculateOrderDiscounts::run($order);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.8, 0.00001)
            ->and($transaction->offers_data)->toEqual($submittedOffersData);

        $pivot = DB::table('transaction_has_offer_allowances')->where('transaction_id', $transaction->id)->first();
        expect($pivot)->not->toBeNull()
            ->and((float)$pivot->discounted_percentage)->toEqualWithDelta(0.2, 0.00001)
            ->and((float)$pivot->discounted_amount)->toBe(60.0)
            ->and($pivot->offer_id)->toBe($fobOffer->id);

        $order->update(['state' => OrderStateEnum::CREATING]);
        $transaction->update(['has_discount_when_submitted' => false, 'submitted_offers_data' => []]);
    });

    test('submitted orders keep their submitted discount when current discount is better', function () {
        $order       = Order::latest('id')->first();
        $transaction = Transaction::where('order_id', $order->id)->first();
        $fobOffer    = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();
        $fobAllowance = DB::table('offer_allowances')->where('offer_id', $fobOffer->id)->first();

        $submittedOffersData = [
            'v' => 1,
            'o' => [
                'oc'  => $fobOffer->offer_campaign_id,
                'o'   => $fobOffer->id,
                'oa'  => $fobAllowance->id,
                't'   => 'percentage',
                'p'   => '10%',
                'l'   => $fobOffer->name,
                'st'  => 'fob',
                'sto' => null,
                'f'   => 0,
                'nf'  => 0,
            ],
        ];

        /** Bought at 10% off, but re-priced at 20% while the order was being picked. */
        $transaction->update([
            'has_discount_when_submitted' => true,
            'submitted_discount_factor'   => 0.9,
            'submitted_offers_data'       => $submittedOffersData,
            'gross_amount'                => 300,
            'net_amount'                  => 240,
            'current_discount_factor'     => 0.8,
        ]);
        $order->update(['state' => OrderStateEnum::SUBMITTED, 'submitted_at' => now()]);

        CalculateOrderDiscounts::make()->regenerateSubmittedTransactionDiscounts($order);
        $transaction->refresh();

        /** Billed at the 10% they agreed to, not the 20% they would qualify for today. */
        expect((float)$transaction->net_amount)->toBe(270.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.9, 0.00001);

        $order->update(['state' => OrderStateEnum::CREATING]);
        $transaction->update(['has_discount_when_submitted' => false, 'submitted_offers_data' => []]);
        CalculateOrderDiscounts::run($order->refresh());
    });

    test('an attached voucher beats a lower submitted discount but never a higher one', function () {
        $order        = Order::latest('id')->first();
        $transaction  = Transaction::where('order_id', $order->id)->first();
        $fobOffer     = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();
        $fobAllowance = DB::table('offer_allowances')->where('offer_id', $fobOffer->id)->first();

        $voucherOffer = StoreVoucherOffers::make()->action($this->shop, [
            'voucher'            => 'LATE20',
            'name'               => 'Late 20',
            'offer_amount'       => 0,
            'can_customer_reuse' => true,
            'start_at'           => now()->subDay(),
            'end_at'             => now()->addDay(),
            'percentage_off'     => 20,
            'target_type'        => 'shop',
            'target_id'          => $this->shop->id,
            'allowance_type'     => 'percentage_off',
        ]);

        $submittedOffersData = [
            'v' => 1,
            'o' => [
                'oc'  => $fobOffer->offer_campaign_id,
                'o'   => $fobOffer->id,
                'oa'  => $fobAllowance->id,
                't'   => 'percentage',
                'p'   => '10%',
                'l'   => $fobOffer->name,
                'st'  => 'fob',
                'sto' => null,
                'f'   => 0,
                'nf'  => 0,
            ],
        ];
        $transaction->update([
            'has_discount_when_submitted' => true,
            'submitted_discount_factor'   => 0.9,
            'submitted_offers_data'       => $submittedOffersData,
            'gross_amount'                => 300,
            'net_amount'                  => 270,
            'current_discount_factor'     => 0.9,
        ]);
        $order->update(['state' => OrderStateEnum::SUBMITTED, 'submitted_at' => now()]);

        AddVoucherToOrder::run($order, ['voucher' => 'LATE20']);
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(240.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.8, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($voucherOffer->id);

        data_set($submittedOffersData, 'o.p', '30%');
        $transaction->update([
            'submitted_discount_factor' => 0.7,
            'submitted_offers_data'     => $submittedOffersData,
        ]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(210.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.7, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.o'))->toBe($fobOffer->id);

        RemoveVoucherFromOrder::run($order);
        SuspendOffer::run($voucherOffer);
        $order->update(['state' => OrderStateEnum::CREATING]);
        $transaction->update(['has_discount_when_submitted' => false, 'submitted_offers_data' => []]);
        CalculateOrderDiscounts::run($order->refresh());
    });

    test('discretionary discounts survive post-submission recalculation in both directions', function () {
        $order        = Order::latest('id')->first();
        $transaction  = Transaction::where('order_id', $order->id)->first();
        $fobOffer     = Offer::where('shop_id', $order->shop_id)->where('type', 'Amount AND Order Number')->first();
        $fobAllowance = DB::table('offer_allowances')->where('offer_id', $fobOffer->id)->first();

        $submittedOffersData = [
            'v' => 1,
            'o' => [
                'oc'  => $fobOffer->offer_campaign_id,
                'o'   => $fobOffer->id,
                'oa'  => $fobAllowance->id,
                't'   => 'percentage',
                'p'   => '10%',
                'l'   => $fobOffer->name,
                'st'  => 'fob',
                'sto' => null,
                'f'   => 0,
                'nf'  => 0,
            ],
        ];
        $transaction->update([
            'has_discount_when_submitted' => true,
            'submitted_discount_factor'   => 0.9,
            'submitted_offers_data'       => $submittedOffersData,
            'gross_amount'                => 300,
            'net_amount'                  => 270,
            'current_discount_factor'     => 0.9,
        ]);
        $order->update([
            'state'                     => OrderStateEnum::SUBMITTED,
            'submitted_at'              => now(),
            'discretionary_offers_data' => [(string)$transaction->id => ['label' => 'CS special', 'percentage' => '0.150']],
        ]);

        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(255.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.85, 0.00001)
            ->and(Arr::get($transaction->offers_data, 'o.l'))->toBe('CS special');

        $order->update(['discretionary_offers_data' => [(string)$transaction->id => ['label' => 'CS special', 'percentage' => '0.050']]]);
        CalculateOrderDiscounts::run($order->refresh());
        $transaction->refresh();
        expect((float)$transaction->net_amount)->toBe(285.0)
            ->and((float)$transaction->current_discount_factor)->toEqualWithDelta(0.95, 0.00001);

        $order->update(['state' => OrderStateEnum::CREATING, 'discretionary_offers_data' => []]);
        $transaction->update(['has_discount_when_submitted' => false, 'submitted_offers_data' => []]);
        CalculateOrderDiscounts::run($order->refresh());
    });

    test('post-submission recalculation honors offers valid at submission time', function () {
        $shop = $this->shop;
        if (!$shop->offerCampaigns()->exists()) {
            SeedShopOfferCampaigns::run($shop);
        }

        $department = $shop->productCategories()->where('type', ProductCategoryTypeEnum::DEPARTMENT)->first();
        $familyData = ProductCategory::factory()->definition();
        data_set($familyData, 'type', ProductCategoryTypeEnum::FAMILY->value);
        $family = StoreProductCategory::make()->action($department, $familyData);

        $tradeUnit = $this->product->tradeUnits()->first();

        $products = [];
        foreach ([1, 2] as $index) {
            $productData = array_merge(
                Product::factory()->definition(),
                [
                    'trade_units' => [
                        [
                            'id'       => $tradeUnit->id,
                            'quantity' => 1
                        ]
                    ],
                    'price'       => 100,
                ]
            );

            $product          = StoreProduct::make()->action($family, $productData);
            $products[$index] = UpdateProduct::make()->action($product, ['state' => ProductStateEnum::ACTIVE]);
        }

        $offer = StoreProductCategoryDiscount::make()->action(
            $family,
            [
                'trigger_data_item_quantity' => 1,
                'percentage_off'             => 0.25,
                'type'                       => 'quantity',
                'duration'                   => 'interval',
                'start_at'                   => now()->subDay(),
                'end_at'                     => now()->addDay()->toDateTimeString(),
            ]
        );
        expect($offer)->toBeInstanceOf(Offer::class)
            ->and($offer->status)->toBeTrue();

        $customer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
        $order    = StoreOrder::make()->action($customer, []);

        $submittedTransaction = StoreTransaction::make()->action($order, $products[1]->currentHistoricProduct, ['quantity_ordered' => 2]);
        $order->refresh();
        $submittedTransaction->refresh();
        expect((float)$submittedTransaction->net_amount)->toBe(150.0);

        SubmitOrder::make()->action($order);
        $order->refresh();
        $submittedTransaction->refresh();
        expect($order->state)->toBe(OrderStateEnum::SUBMITTED)
            ->and((float)$submittedTransaction->submitted_discount_factor)->toEqualWithDelta(0.75, 0.00001)
            ->and($submittedTransaction->has_discount_when_submitted)->toBeTrue();

        FinishOffer::run($offer->refresh());
        expect($offer->refresh()->status)->toBeFalse();

        $newTransaction = StoreTransaction::make()->action(
            order: $order,
            historicAsset: $products[2]->currentHistoricProduct,
            modelData: [
                'quantity_ordered' => 1,
                'state'            => TransactionStateEnum::HANDLING_BLOCKED,
                'status'           => TransactionStatusEnum::PROCESSING,
                'submitted_at'     => now(),
            ]
        );

        CalculateOrderDiscounts::run($order->refresh());
        $order->refresh();
        $submittedTransaction->refresh();
        $newTransaction->refresh();

        expect((float)$submittedTransaction->net_amount)->toBe(150.0)
            ->and((float)$submittedTransaction->current_discount_factor)->toEqualWithDelta(0.75, 0.00001)
            ->and((float)$newTransaction->net_amount)->toBe(75.0)
            ->and((float)$newTransaction->current_discount_factor)->toEqualWithDelta(0.75, 0.00001)
            ->and((float)$order->goods_amount)->toBe(225.0);
    });
});

test('finish and update volume gr offer from master', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $masterShop = StoreMasterShop::make()->action(group(), [
        'type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B,
        'code' => 'MSH-'.uniqid(),
        'name' => 'Test Master Shop',
    ]);
    $masterShop->update(['gold_reward_eligible' => true]);

    $masterProductCategory = StoreMasterFamily::make()->handle($masterShop, [
        'code' => 'MASTER-GR-'.uniqid(),
        'name' => 'Master GR Family',
    ]);
    $masterProductCategory->update([
        'gr_vol_discount_quantity'   => 4,
        'gr_vol_discount_percentage' => 25,
    ]);

    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'                    => $shop->id,
        'organisation_id'            => $shop->organisation_id,
        'group_id'                   => $shop->group_id,
        'code'                       => 'MASTER-GR',
        'type'                       => ProductCategoryTypeEnum::FAMILY->value,
        'follow_master_gr'           => true,
        'master_product_category_id' => $masterProductCategory->id,
    ]);

    $result = UpdateVolumeGrOfferFromMaster::run($masterProductCategory);
    expect($result['success'])->toBeTrue()
        ->and($result['updated_offers'])->toBe(1);

    $category->refresh();
    expect($category->has_gr_vol_discount)->toBeTrue();

    // Run again to cover the "offer already exists" branch
    $result = UpdateVolumeGrOfferFromMaster::run($masterProductCategory);
    expect($result['success'])->toBeTrue();

    FinishVolumeGrOfferFromMaster::run($masterProductCategory);

    $category->refresh();
    expect($category->has_gr_vol_discount)->toBeFalse();

    $offer = Offer::where('trigger_type', 'ProductCategory')->where('trigger_id', $category->id)
        ->where('type', OfferTypeEnum::CATEGORY_QUANTITY_ORDERED_ORDER_INTERVAL)->firstOrFail();
    expect($offer->end_at)->not->toBeNull();

    UpdateVolumeGrOfferFromMaster::run($masterProductCategory);
    UpdateOfferStatusFromDates::make()->handle($offer->refresh());

    $offer->refresh();
    expect($offer->end_at)->toBeNull()
        ->and($offer->state)->toBe(OfferStateEnum::ACTIVE)
        ->and($offer->status)->toBeTrue();
});

test('master volume gr offer from quantity 1 to 12 updates the same offer', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $masterShop = StoreMasterShop::make()->action(group(), [
        'type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::B2B,
        'code' => 'MSH-'.uniqid(),
        'name' => 'Test Master Shop',
    ]);
    $masterShop->update(['gold_reward_eligible' => true]);

    $masterProductCategory = StoreMasterFamily::make()->handle($masterShop, [
        'code' => 'MASTER-GR1-'.uniqid(),
        'name' => 'Master GR Family qty 1',
    ]);
    $masterProductCategory->update([
        'gr_vol_discount_quantity'   => 1,
        'gr_vol_discount_percentage' => 10,
    ]);

    /** @var ProductCategory $category */
    $category = ProductCategory::factory()->create([
        'shop_id'                    => $shop->id,
        'organisation_id'            => $shop->organisation_id,
        'group_id'                   => $shop->group_id,
        'code'                       => 'GR1-'.uniqid(),
        'type'                       => ProductCategoryTypeEnum::FAMILY->value,
        'follow_master_gr'           => true,
        'master_product_category_id' => $masterProductCategory->id,
    ]);

    UpdateVolumeGrOfferFromMaster::run($masterProductCategory);

    $masterProductCategory->update(['gr_vol_discount_quantity' => 12]);
    UpdateVolumeGrOfferFromMaster::run($masterProductCategory);

    $offers = Offer::where('trigger_type', 'ProductCategory')->where('trigger_id', $category->id)->get();

    expect($offers)->toHaveCount(1)
        ->and($offers->first()->type)->toBe(OfferTypeEnum::CATEGORY_QUANTITY_ORDERED_ORDER_INTERVAL->value)
        ->and($offers->first()->state)->toBe(OfferStateEnum::ACTIVE)
        ->and(data_get($offers->first()->trigger_data, 'item_quantity'))->toBe(12);
});

test('repair aurora submitted transaction snapshots', function () {
    $basketOrder       = StoreOrder::make()->action($this->customer, []);
    $basketTransaction = StoreTransaction::make()->action($basketOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 1]);
    $basketTransaction->update([
        'state'     => TransactionStateEnum::SUBMITTED,
        'source_id' => '1:12345',
    ]);

    $inFlightCustomer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $inFlightOrder       = StoreOrder::make()->action($inFlightCustomer, []);
    $inFlightTransaction = StoreTransaction::make()->action($inFlightOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 2]);
    SubmitOrder::make()->action($inFlightOrder);
    $inFlightTransaction->refresh();
    $inFlightTransaction->update([
        'submitted_at'                => null,
        'submitted_quantity_ordered'  => 0,
        'submitted_gross_amount'      => null,
        'submitted_net_amount'        => null,
        'submitted_discount_factor'   => 1,
        'submitted_offers_data'       => [],
        'has_discount_when_submitted' => false,
        'current_discount_factor'     => 0.75,
        'net_amount'                  => 150,
    ]);

    $raceVictimCustomer    = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $raceVictimOrder       = StoreOrder::make()->action($raceVictimCustomer, []);
    $raceVictimTransaction = StoreTransaction::make()->action($raceVictimOrder, $this->product->currentHistoricProduct, ['quantity_ordered' => 3]);
    SubmitOrder::make()->action($raceVictimOrder);
    $raceVictimTransaction->refresh();
    $raceVictimTransaction->update([
        'state'                       => TransactionStateEnum::CREATING,
        'source_id'                   => '1:12346',
        'submitted_at'                => null,
        'submitted_quantity_ordered'  => 0,
        'submitted_gross_amount'      => null,
        'submitted_net_amount'        => null,
        'submitted_discount_factor'   => 1,
        'submitted_offers_data'       => [],
        'has_discount_when_submitted' => false,
    ]);

    $this->artisan('repair:aurora_submitted_transaction_snapshots --dry_run')->assertSuccessful();
    $basketTransaction->refresh();
    expect($basketTransaction->state)->toBe(TransactionStateEnum::SUBMITTED->value);

    $this->artisan('repair:aurora_submitted_transaction_snapshots')->assertSuccessful();

    $basketTransaction->refresh();
    $inFlightTransaction->refresh();

    $raceVictimTransaction->refresh();
    expect($raceVictimTransaction->state)->toBe(TransactionStateEnum::SUBMITTED->value)
        ->and($raceVictimTransaction->status)->toBe(TransactionStatusEnum::PROCESSING->value)
        ->and($raceVictimTransaction->submitted_at)->not->toBeNull()
        ->and((float)$raceVictimTransaction->submitted_quantity_ordered)->toBe(3.0)
        ->and($basketTransaction->state)->toBe(TransactionStateEnum::CREATING->value)
        ->and($inFlightTransaction->submitted_at)->not->toBeNull()
        ->and((float)$inFlightTransaction->submitted_quantity_ordered)->toBe(2.0)
        ->and((float)$inFlightTransaction->submitted_net_amount)->toBe(150.0)
        ->and((float)$inFlightTransaction->submitted_discount_factor)->toEqualWithDelta(0.75, 0.00001)
        ->and($inFlightTransaction->has_discount_when_submitted)->toBeTrue();

    SubmitOrder::make()->action($basketOrder->refresh());
    $basketTransaction->refresh();
    expect($basketTransaction->submitted_at)->not->toBeNull()
        ->and((float)$basketTransaction->submitted_quantity_ordered)->toBe(1.0);
});

describe('gold reward window sweep', function () {
    test('SweepGoldRewardWindowBaskets queues only baskets that just aged out of the window', function () {
        Queue::fake();

        $shop = $this->shop;
        $shop->update([
            'is_aiku'     => true,
            'type'        => ShopTypeEnum::B2B,
            'offers_data' => ['gr' => ['active' => true, 'interval' => 30]],
        ]);

        $agedOutCustomer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
        $agedOutCustomer->update(['last_invoiced_at' => now()->subDays(30)]);
        $agedOutOrder = StoreOrder::make()->action($agedOutCustomer, []);

        $insideWindowCustomer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
        $insideWindowCustomer->update(['last_invoiced_at' => now()->subDays(10)]);
        StoreOrder::make()->action($insideWindowCustomer, []);

        $neverInvoicedCustomer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
        StoreOrder::make()->action($neverInvoicedCustomer, []);

        expect(SweepGoldRewardWindowBaskets::run($shop))->toBe(1)
            ->and($agedOutOrder->refresh()->state)->toBe(OrderStateEnum::CREATING);

        $shop->update(['offers_data' => ['gr' => ['active' => true, 'interval' => 30, 'amnesty_offer_id' => 99]]]);
        expect(SweepGoldRewardWindowBaskets::run($shop))->toBe(0);
    });

    test('manual gr_extended_until grants gold reward and its expiry is swept', function () {
        Queue::fake();

        $shop = $this->shop;
        $shop->update([
            'is_aiku'     => true,
            'type'        => ShopTypeEnum::B2B,
            'offers_data' => ['gr' => ['active' => true, 'interval' => 30]],
        ]);

        $customer = StoreCustomer::make()->action($shop, Customer::factory()->definition());
        $order    = StoreOrder::make()->action($customer, []);

        expect($customer->hasActiveGrExtension())->toBeFalse()
            ->and(CalculateOrderDiscounts::make()->getDaysSinceLastInvoiced($order))->toBe(10000);

        UpdateCustomer::make()->action($customer, ['gr_extended_until' => now()->addDays(7)->toDateString()]);
        $customer->refresh();

        expect($customer->hasActiveGrExtension())->toBeTrue()
            ->and(CalculateOrderDiscounts::make()->getDaysSinceLastInvoiced($order->refresh()))->toBe(0);

        $customer->update(['gr_extended_until' => now()->subDay()]);
        $customer->refresh();

        expect($customer->hasActiveGrExtension())->toBeFalse()
            ->and(SweepGoldRewardWindowBaskets::run($shop))->toBeGreaterThanOrEqual(1);
    });

    test('sweep command runs for a single shop', function () {
        Queue::fake();

        $this->shop->update([
            'is_aiku'     => true,
            'type'        => ShopTypeEnum::B2B,
            'offers_data' => ['gr' => ['active' => true, 'interval' => 30]],
        ]);

        $this->artisan('ordering:sweep-gold-reward-window-baskets '.$this->shop->slug)->assertSuccessful();
    });
});

describe('unique job lock bounds', function () {
    $countPushed = function (string $actionClass): int {
        return collect(Queue::pushedJobs())
            ->flatten(1)
            ->filter(fn ($pushed) => $pushed['job']->getAction() instanceof $actionClass)
            ->count();
    };

    test('a stale CalculateOrderDiscounts lock expires instead of swallowing every later dispatch', function () use ($countPushed) {
        Queue::fake();

        $order     = new Order();
        $order->id = 999999;

        CalculateOrderDiscounts::dispatch($order);
        CalculateOrderDiscounts::dispatch($order);
        expect($countPushed(CalculateOrderDiscounts::class))->toBe(1);

        $this->travel(CalculateOrderDiscounts::make()->jobUniqueFor + 1)->seconds();

        CalculateOrderDiscounts::dispatch($order);
        expect($countPushed(CalculateOrderDiscounts::class))->toBe(2);
    });

    test('a unique action declaring no jobUniqueFor gets a lock outliving its worker timeout', function () {
        $onDefaultQueue = CleanFinishedVouchers::makeJob();

        expect($onDefaultQueue)->toBeInstanceOf(BoundedUniqueJobDecorator::class)
            ->and($onDefaultQueue->uniqueFor)->toBe(3600 + BoundedUniqueJobDecorator::LOCK_MARGIN);

        $onLongQueue = RedoInvoiceCategoryTimeSeries::makeJob();

        expect($onLongQueue->uniqueFor)->toBe(7200 + BoundedUniqueJobDecorator::LOCK_MARGIN)
            ->and($onLongQueue->uniqueFor)->toBeGreaterThan(config('horizon.defaults.long-low-priority.timeout'));
    });
});

test('a line added to a submitted first order keeps the first order bonus (HELP-3157)', function () {
    $offer = Offer::where('shop_id', $this->shop->id)->where('type', 'Amount AND Order Number')->where('state', '!=', OfferStateEnum::FINISHED)->first()
        ?? StoreFirstOrderBonus::make()->action($this->shop, ['trigger_data_min_amount' => 150.0, 'percentage_off' => 0.10]);
    $offer->update(['state' => OfferStateEnum::ACTIVE, 'status' => true]);
    expect($offer->status)->toBeTrue();

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order    = StoreOrder::make()->action($customer, []);
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, ['quantity_ordered' => 2]);
    SubmitOrder::make()->action($order->refresh());

    $replacementData = array_merge(
        Product::factory()->definition(),
        [
            'code'        => 'FOB-SUB',
            'price'       => 100,
            'trade_units' => [
                [
                    'id'       => $this->tradeUnit[0]->id ?? $this->tradeUnit->id,
                    'quantity' => 1,
                ],
            ],
        ]
    );
    $replacement = StoreProduct::make()->action($this->product->family, $replacementData);

    $replacementTransaction = StoreTransaction::make()->action($order->refresh(), $replacement->currentHistoricProduct, ['quantity_ordered' => 1]);

    expect((float)$replacementTransaction->refresh()->net_amount)->toBe(90.0);
});

test('an order sent back to the basket and submitted again keeps one shop gift and one GR gift (HELP-3170)', function () {
    $shopGiftOffer = StoreGiftsOffers::make()->handle($this->shop, [
        'name'             => 'Resubmit Gift',
        'product_id'       => $this->product->id,
        'duration'         => 'permanent',
        'min_order_amount' => 50,
        'quantity'         => 1,
        'start_at'         => now()->toDateTimeString(),
    ]);

    $grGiftOffer = Offer::where('shop_id', $this->shop->id)->where('type', 'VolGr Gift')->first()
        ?? StoreVolGrGift::make()->handle(
            $this->shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::VOLUME_DISCOUNT)->first(),
            ['amount' => 100, 'products' => [['id' => $this->product->id, 'default' => true]]]
        );
    $grGiftOffer->update(['state' => OfferStateEnum::ACTIVE, 'status' => true, 'trigger_data' => ['min_amount' => 100]]);

    $offersData = $this->shop->refresh()->offers_data;
    data_set($offersData, 'gr.gifts_offer_id', $grGiftOffer->id);
    data_set($offersData, 'gr.gifts_products', [['id' => $this->product->id, 'default' => true]]);
    $this->shop->update(['offers_data' => $offersData]);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $customer->update(['gr_extended_until' => now()->addMonth()]);
    $order = StoreOrder::make()->action($customer, []);
    $paidTransaction = StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, ['quantity_ordered' => 10]);

    $order = SubmitOrder::make()->action($order->refresh());
    $order = SendOrderBackToBasket::make()->action($order->refresh());
    SubmitOrder::make()->action($order->refresh());

    $liveGiftsPerOffer = DB::table('transaction_has_offer_allowances as pivot')
        ->join('transactions', 'transactions.id', '=', 'pivot.transaction_id')
        ->where('pivot.order_id', $order->id)
        ->where('pivot.is_gift', true)
        ->whereNull('transactions.deleted_at')
        ->selectRaw('pivot.offer_id, count(*) as gifts, bool_and(transactions.is_gift) as all_on_gift_lines')
        ->groupBy('pivot.offer_id')
        ->get()
        ->keyBy('offer_id');

    expect($liveGiftsPerOffer->get($shopGiftOffer->id)?->gifts)->toBe(1)
        ->and($liveGiftsPerOffer->get($grGiftOffer->id)?->gifts)->toBe(1)
        ->and($liveGiftsPerOffer->every(fn ($row) => $row->gifts === 1 && $row->all_on_gift_lines))->toBeTrue()
        ->and((float)$paidTransaction->refresh()->quantity_ordered)->toBe(10.0)
        ->and($paidTransaction->is_gift)->toBeFalse();

    SuspendOffer::run($shopGiftOffer);
});

test('a voucher gift is added once however many times the order is submitted (HELP-3170)', function () {
    $voucherGiftOffer = StoreGiftsOffers::make()->handle($this->shop, [
        'name'             => 'Voucher Gift',
        'product_id'       => $this->product->id,
        'duration'         => 'permanent',
        'min_order_amount' => 50,
        'quantity'         => 1,
        'start_at'         => now()->toDateTimeString(),
    ]);
    $voucherGiftAllowance = $voucherGiftOffer->offerAllowances()->first();

    $offersData = $this->shop->refresh()->offers_data;
    data_set($offersData, 'gift_from_vouchers', [
        $voucherGiftOffer->id => [
            'id'                 => $voucherGiftOffer->id,
            'name'               => $voucherGiftOffer->name,
            'offer_campaign_id'  => $voucherGiftOffer->offer_campaign_id,
            'offer_allowance_id' => $voucherGiftAllowance->id,
            'min_amount'         => 50,
        ],
    ]);
    $this->shop->update(['offers_data' => $offersData]);

    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order    = StoreOrder::make()->action($customer, []);
    StoreTransaction::make()->action($order, $this->product->currentHistoricProduct, ['quantity_ordered' => 10]);
    $order->update(['offer_voucher_id' => $voucherGiftOffer->id]);

    SubmitOrder::make()->processVoucherGiftOffers($order->refresh());
    SubmitOrder::make()->processVoucherGiftOffers($order->refresh());

    $giftTransactions = Transaction::where('order_id', $order->id)->where('is_gift', true)->get();

    expect($giftTransactions)->toHaveCount(1)
        ->and((float)$giftTransactions->first()->quantity_bonus)->toBe(1.0)
        ->and(Arr::get($giftTransactions->first()->offers_data, 'o.o'))->toBe($voucherGiftOffer->id);

    SuspendOffer::run($voucherGiftOffer);
});

test('a line added by staff through the order page can never be flagged as a gift (HELP-3170)', function () {
    $customer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $order    = StoreOrder::make()->action($customer, []);

    $this->post(route('grp.models.order.transaction.store', [$order->id, $this->product->currentHistoricProduct->id]), [
        'quantity_ordered' => 2,
        'is_gift'          => true,
    ]);

    $transaction = Transaction::where('order_id', $order->id)->first();

    expect($transaction)->not->toBeNull()
        ->and($transaction->is_gift)->toBeFalse()
        ->and((float)$transaction->net_amount)->toBeGreaterThan(0);
});

test('store step discount for multiple products creates one offer per product', function () {
    if (!$this->shop->offerCampaigns()->exists()) {
        SeedShopOfferCampaigns::run($this->shop);
    }

    $products = collect(['STEP-MULTI-1', 'STEP-MULTI-2'])->map(fn (string $code) => StoreProduct::make()->action(
        $this->product->family,
        array_merge(
            Product::factory()->definition(),
            [
                'code'        => $code,
                'price'       => 50,
                'trade_units' => [
                    [
                        'id'       => $this->tradeUnit[0]->id ?? $this->tradeUnit->id,
                        'quantity' => 1
                    ]
                ],
            ]
        )
    ));

    $this->postJson(route('grp.models.products_step_discount.store', ['shop' => $this->shop->id]), [
        'product_ids' => $products->pluck('id')->all(),
        'name'        => 'Family step discount',
        'steps'       => [
            ['min_quantity' => 1, 'percentage_off' => 0.10, 'is_popular' => false],
            ['min_quantity' => 10, 'percentage_off' => 0.20, 'is_popular' => true],
        ],
        'duration'    => 'permanent',
        'start_at'    => now()->toDateString(),
    ])->assertOk()->assertJsonPath('number_offers', 2);

    $offers = Offer::where('trigger_type', 'Product')
        ->whereIn('trigger_id', $products->pluck('id'))
        ->get();

    expect($offers)->toHaveCount(2)
        ->and($offers->pluck('name')->unique()->all())->toBe(['Family step discount'])
        ->and($offers->every(fn (Offer $offer) => $offer->offerCampaign->type === OfferCampaignTypeEnum::STEP_OFFERS))->toBeTrue()
        ->and(Arr::get($offers->first()->offerAllowances->first()->data, 'steps.1.min_quantity'))->toBe(10)
        ->and(Arr::get($offers->first()->offerAllowances->first()->data, 'steps.1.is_popular'))->toBeTrue();

    expect(fn () => StoreProductsStepDiscount::make()->action($this->shop, [
        'product_ids' => [$products->first()->id],
        'steps'       => [['min_quantity' => 1, 'percentage_off' => 0.10]],
        'duration'    => 'permanent',
        'start_at'    => now(),
    ]))->toThrow(ValidationException::class, 'STEP-MULTI-1');

    $offers->each(fn (Offer $offer) => SuspendOffer::run($offer));

    $replacementOffers = StoreProductsStepDiscount::make()->action($this->shop, [
        'product_ids' => $products->pluck('id')->all(),
        'steps'       => [['min_quantity' => 5, 'percentage_off' => 0.05]],
        'duration'    => 'permanent',
        'start_at'    => now(),
    ]);

    expect($replacementOffers)->toHaveCount(2)
        ->and($replacementOffers->every(fn (Offer $offer) => $offer->state === OfferStateEnum::ACTIVE))->toBeTrue()
        ->and($offers->every(fn (Offer $offer) => $offer->refresh()->state === OfferStateEnum::FINISHED))->toBeTrue();

    $replacementOffers->each(fn (Offer $offer) => SuspendOffer::run($offer));
});

test('a combined category offer counts the spend across all its families together', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $familyInOrder = $this->product->family;
    /** @var ProductCategory $familyNotInOrder */
    $familyNotInOrder = ProductCategory::factory()->create([
        'shop_id'         => $shop->id,
        'organisation_id' => $shop->organisation_id,
        'group_id'        => $shop->group_id,
        'code'            => 'CAT-COMB',
        'type'            => ProductCategoryTypeEnum::FAMILY->value,
    ]);

    $storeCombinedOffer = fn (float $itemAmount) => Arr::first(StoreProductCategoryDiscount::make()->handleMultiple([
        'name'                     => 'Combined '.$itemAmount,
        'code'                     => 'comb-'.(int)$itemAmount,
        'type'                     => 'amount',
        'combine'                  => true,
        'product_category_ids'     => [$familyNotInOrder->id, $familyInOrder->id],
        'trigger_data_item_amount' => $itemAmount,
        'percentage_off'           => 0.95,
        'duration'                 => 'permanent',
        'start_at'                 => now()->subDay()->toDateTimeString(),
    ])['offers']);

    $orderSpend      = 2 * (float)$this->product->price;
    $reachedOffer    = $storeCombinedOffer($orderSpend);
    $notReachedOffer = $storeCombinedOffer($orderSpend + 1);

    expect($reachedOffer->trigger_id)->toBe($familyNotInOrder->id)
        ->and($reachedOffer->triggerCategoryIds())->toBe([$familyNotInOrder->id, $familyInOrder->id])
        ->and($reachedOffer->offerAllowances->first()->data['category_ids'])->toBe([$familyNotInOrder->id, $familyInOrder->id])
        ->and($reachedOffer->allowance_signature)->toEndWith('@'.$familyNotInOrder->id.','.$familyInOrder->id);

    $order = StoreOrder::make()->action($this->customer, []);
    StoreTransaction::make()->action($order, $this->product->historicAsset, ['quantity_ordered' => 2]);
    OrderHydrateCategoriesData::run($order->refresh());
    CalculateOrderDiscounts::run($order->refresh());

    $appliedOfferIds = DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)->pluck('offer_id');
    expect($appliedOfferIds)->toContain($reachedOffer->id)
        ->and($appliedOfferIds)->not->toContain($notReachedOffer->id);

    OrderHydrateCategoriesData::run($order->refresh());
    CalculateOrderDiscounts::run($order->refresh());

    expect(DB::table('transaction_has_offer_allowances')->where('order_id', $order->id)->pluck('offer_id'))->toContain($reachedOffer->id);

    $reachedOffer = UpdateOffer::make()->action($reachedOffer, [
        'edit_offer_trigger' => ['trigger_item_quantity' => 3],
    ]);
    expect($reachedOffer->triggerCategoryIds())->toBe([$familyNotInOrder->id, $familyInOrder->id]);

    SuspendOffer::run($reachedOffer);
    SuspendOffer::run($notReachedOffer);
});

test('a gold reward member invoiced less than a day ago still sees the gift selector (PRE-129)', function () {
    $shop               = $this->shop;
    $originalOffersData = $shop->offers_data;
    $offersData         = $originalOffersData ?? [];
    data_set($offersData, 'gr.interval', 30);
    data_set($offersData, 'gr.gifts_products', [['id' => $this->product->id, 'name' => $this->product->name]]);
    $shop->forceFill(['offers_data' => $offersData])->saveQuietly();

    $customer = $this->customer;
    $customer->forceFill(['last_invoiced_at' => now()->subHours(2)])->saveQuietly();
    Cache::forget("customer_last_invoiced_at_$customer->id");

    $order = StoreOrder::make()->action($customer, []);

    $basket = new class () {
        use \App\Actions\Traits\HasBasketDetails;

        public function grGifts(Order $order): array
        {
            return $this->getGrGifts($order);
        }
    };

    expect($basket->grGifts($order->fresh())['status'])->toBeTrue();

    Cache::forget("customer_last_invoiced_at_$customer->id");
    $order->delete();
    $shop->forceFill(['offers_data' => $originalOffersData])->saveQuietly();
});

test('two basket lines on one percentage offer are discounted once on their total (HELP-4953)', function () {
    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    $offer = Arr::first(StoreProductCategoryDiscount::make()->handleMultiple([
        'name'                     => 'Help 4953',
        'code'                     => 'h4953',
        'type'                     => 'amount',
        'product_category_ids'     => [$this->product->family->id],
        'trigger_data_item_amount' => 1,
        'percentage_off'           => 0.05,
        'duration'                 => 'permanent',
        'start_at'                 => now()->subDay()->toDateTimeString(),
    ])['offers']);

    $order = StoreOrder::make()->action($this->customer, []);
    $line  = StoreTransaction::make()->action($order, $this->product->historicAsset, ['quantity_ordered' => 5]);
    $split = $line->replicate();
    $split->save();
    foreach ([$line, $split] as $transaction) {
        $transaction->updateQuietly([
            'gross_amount'   => 17.45,
            'net_amount'     => 17.45,
            'org_exchange'   => 2,
            'grp_exchange'   => 0.5,
            'org_net_amount' => 34.90,
            'grp_net_amount' => 8.73,
        ]);
    }

    $expectCurrencyAmountsFollowNet = function ($lines) {
        foreach ($lines as $transaction) {
            expect((float)$transaction->org_net_amount)->toBe(round((float)$transaction->net_amount * 2, 2))
                ->and((float)$transaction->grp_net_amount)->toBe(round((float)$transaction->net_amount * 0.5, 2));
        }
    };

    OrderHydrateCategoriesData::run($order->refresh());
    CalculateOrderDiscounts::run($order->refresh());

    $lines = $order->transactions()->whereIn('id', [$line->id, $split->id])->get();
    $expectCurrencyAmountsFollowNet($lines);
    expect($lines->pluck('current_discount_factor')->map(fn ($factor) => (float)$factor)->unique()->all())->toBe([0.95])
        ->and(round($lines->sum('net_amount'), 2))->toBe(33.15)
        ->and(round(DB::table('transaction_has_offer_allowances')->whereIn('transaction_id', [$line->id, $split->id])->sum('discounted_amount'), 2))->toBe(1.75);

    SuspendOffer::run($offer);
    CalculateOrderDiscounts::run($order->refresh());

    $lines = $order->transactions()->whereIn('id', [$line->id, $split->id])->get();
    $expectCurrencyAmountsFollowNet($lines);
    expect(round($lines->sum('net_amount'), 2))->toBe(34.9);
});

test('a line changed while discounts are being worked out keeps its new amounts (INI-821)', function (Closure $changeLineMeanwhile, float $expectedQuantity) {
    rollBackDatabaseAfter($this);

    $shop = $this->shop;
    if (!$shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
        SeedShopOfferCampaigns::run($shop);
    }

    StoreProductCategoryDiscount::make()->handleMultiple([
        'name'                     => 'Ini 821',
        'code'                     => 'ini821',
        'type'                     => 'amount',
        'product_category_ids'     => [$this->product->family->id],
        'trigger_data_item_amount' => 1,
        'percentage_off'           => 0.15,
        'duration'                 => 'permanent',
        'start_at'                 => now()->subDay()->toDateTimeString(),
    ]);

    $order     = StoreOrder::make()->action($this->customer, []);
    $line      = StoreTransaction::make()->action($order, $this->product->historicAsset, ['quantity_ordered' => 1]);
    $unitPrice = (float)$line->historicAsset->price;

    $lineChanged = false;
    DB::listen(function ($query) use (&$lineChanged, $line, $changeLineMeanwhile) {
        if (!$lineChanged && str_contains($query->sql, 'from "transactions" as "t"') && str_contains($query->sql, '"quantity_bonus" >')) {
            $lineChanged = true;
            $changeLineMeanwhile($line);
        }
    });

    UpdateTransaction::make()->action($line->fresh(), ['quantity_ordered' => 14]);

    $line->refresh();
    $order->refresh();
    $expectedGross = round($expectedQuantity * $unitPrice, 2);

    expect($lineChanged)->toBeTrue()
        ->and((float)$line->quantity_ordered)->toBe($expectedQuantity)
        ->and((float)$line->gross_amount)->toBe($expectedGross)
        ->and((float)$line->net_amount)->toBe(round($expectedGross * 0.85, 2))
        ->and((float)$order->gross_amount)->toBe($expectedGross);
})->with([
    'the customer lowers the quantity' => [
        function (Transaction $line) {
            UpdateTransaction::make()->action($line->fresh(), ['quantity_ordered' => 9]);
        },
        9.0,
    ],
    'the product goes out of stock' => [
        function (Transaction $line) {
            $line->model->updateQuietly(['available_quantity' => 0]);
            SyncBasketLinesWithProductStock::run($line->model);
        },
        0.0,
    ],
]);

describe('the basket check puts wrong line amounts right (INI-821)', function () {
    beforeEach(function () {
        rollBackDatabaseAfter($this);

        if (!$this->shop->offerCampaigns()->where('type', OfferCampaignTypeEnum::CATEGORY_OFFERS)->exists()) {
            SeedShopOfferCampaigns::run($this->shop);
        }

        StoreProductCategoryDiscount::make()->handleMultiple([
            'name'                     => 'Ini 821 check',
            'code'                     => 'ini821check',
            'type'                     => 'amount',
            'product_category_ids'     => [$this->product->family->id],
            'trigger_data_item_amount' => 1,
            'percentage_off'           => 0.15,
            'duration'                 => 'permanent',
            'start_at'                 => now()->subDay()->toDateTimeString(),
        ]);

        $this->basket     = StoreOrder::make()->action($this->customer, []);
        $this->basketLine = StoreTransaction::make()->action($this->basket, $this->product->historicAsset, ['quantity_ordered' => 9]);
        $this->unitPrice  = (float)$this->basketLine->historicAsset->price;

        $this->moveLineToPiecePrice = function () {
            $piecePrice = $this->product->historicAsset->replicate(['slug']);
            $piecePrice->fill(['price' => round($this->unitPrice / 10, 2), 'units' => 1])->save();
            $this->basketLine->updateQuietly(['historic_asset_id' => $piecePrice->id]);

            return $piecePrice;
        };

        $this->expectLineAmounts = function (float $gross, float $net) {
            $line  = $this->basketLine->refresh();
            $order = $this->basket->refresh();
            expect((float)$line->gross_amount)->toBe(round($gross, 2))
                ->and((float)$line->net_amount)->toBe(round($net, 2))
                ->and((float)$line->org_net_amount)->toEqualWithDelta($net * (float)$line->org_exchange, 0.01)
                ->and((float)$line->grp_net_amount)->toEqualWithDelta($net * (float)$line->grp_exchange, 0.01)
                ->and((float)$order->gross_amount)->toBe(round($gross, 2))
                ->and((float)$order->goods_amount)->toBe(round($net, 2));
        };
    });

    test('a gross left from another quantity is worked out again, discount included', function () {
        $wrongGross = round(14 * $this->unitPrice, 2);
        $this->basketLine->updateQuietly(['gross_amount' => $wrongGross, 'net_amount' => round($wrongGross * 0.85, 2)]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        ($this->expectLineAmounts)(9 * $this->unitPrice, round(9 * $this->unitPrice * 0.85, 2));
    });

    test('a line with nothing ordered no longer carries a charge', function () {
        $this->basketLine->updateQuietly(['quantity_ordered' => 0, 'gross_amount' => 10, 'net_amount' => 9, 'current_discount_factor' => 0.9]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        ($this->expectLineAmounts)(0, 0);
    });

    test('a line on an old piece price keeps its pack price, and so does its next quantity', function () {
        ($this->moveLineToPiecePrice)();

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        expect($this->basketLine->refresh()->historic_asset_id)->toBe($this->product->current_historic_asset_id);
        ($this->expectLineAmounts)(9 * $this->unitPrice, round(9 * $this->unitPrice * 0.85, 2));

        UpdateTransaction::make()->action($this->basketLine, ['quantity_ordered' => 10]);
        ($this->expectLineAmounts)(10 * $this->unitPrice, round(10 * $this->unitPrice * 0.85, 2));
    });

    test('a line still charged at an old price version moves to the current price', function () {
        $piecePrice = ($this->moveLineToPiecePrice)();
        $gross      = round(9 * (float)$piecePrice->price, 2);
        $this->basketLine->updateQuietly(['gross_amount' => $gross, 'net_amount' => round($gross * 0.85, 2)]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        expect($this->basketLine->refresh()->historic_asset_id)->toBe($this->product->current_historic_asset_id);
        ($this->expectLineAmounts)(9 * $this->unitPrice, round(9 * $this->unitPrice * 0.85, 2));
    });

    test('a line of an order sent back to the basket is repaired at the price version it was sold at', function () {
        $piecePrice = ($this->moveLineToPiecePrice)();
        $this->basketLine->updateQuietly(['gross_amount' => 500, 'net_amount' => 500, 'submitted_net_amount' => 500]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        expect($this->basketLine->refresh()->historic_asset_id)->toBe($piecePrice->id)
            ->and((float)$this->basketLine->gross_amount)->toBe(round(9 * (float)$piecePrice->price, 2));
    });

    test('an offer on the order amount is judged on the repaired total', function () {
        StoreShopOffer::run($this->shop, [
            'type'                     => 'amount',
            'trigger_data_item_amount' => round(10 * $this->unitPrice),
            'percentage_off'           => 0.25,
            'duration'                 => 'permanent',
            'start_at'                 => now()->subDay(),
        ]);
        $wrongGross = round(14 * $this->unitPrice, 2);
        $this->basketLine->updateQuietly(['gross_amount' => $wrongGross, 'net_amount' => $wrongGross]);
        CalculateOrderTotalAmounts::run($this->basket->refresh(), forceRecalculate: true);
        expect((float)$this->basketLine->refresh()->net_amount)->toBe(round($wrongGross * 0.75, 2));

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        ($this->expectLineAmounts)(9 * $this->unitPrice, round(9 * $this->unitPrice * 0.85, 2));
    });

    test('an agreed price is kept while another line is repaired', function () {
        $agreed = $this->basketLine->replicate();
        $agreed->fill(['agreed_unit_price' => 7, 'gross_amount' => 63, 'net_amount' => 63])->save();
        $this->basketLine->updateQuietly(['gross_amount' => 500, 'net_amount' => 500]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        expect((float)$agreed->refresh()->gross_amount)->toBe(63.0)
            ->and((float)$agreed->net_amount)->toBe(63.0)
            ->and((float)$this->basketLine->refresh()->gross_amount)->toBe(round(9 * $this->unitPrice, 2));
    });

    test('a basket that is right is only read', function () {
        $order = $this->basket->refresh();
        $seen  = collect();
        DB::listen(fn ($query) => $seen->push(strtolower($query->sql)));

        FixMiscalculatedTransactionAmounts::run($order, true);

        expect($seen)->not->toBeEmpty()
            ->and($seen->filter(fn ($sql) => str_starts_with($sql, 'update') || str_contains($sql, 'for update'))->all())->toBe([]);
    });

    test('an order priced by a marketplace keeps the amounts it came with', function (array $data) {
        $this->basket->updateQuietly(['data' => $data]);
        $this->basketLine->updateQuietly(['gross_amount' => 123, 'net_amount' => 123]);

        FixMiscalculatedTransactionAmounts::run($this->basket->refresh(), true);

        expect((float)$this->basketLine->refresh()->gross_amount)->toBe(123.0);
    })->with([
        'Orderchamp' => [['orderchamp' => ['number' => 'OC1']]],
        'Ankorstore' => [['ankorstore' => ['id' => 'AN1']]],
        'Zentrada'   => [['zentrada' => ['transaction' => 'ZE1']]],
    ]);

    test('nothing is repriced once the order is placed', function () {
        $gross = (float)$this->basketLine->refresh()->gross_amount + 5;
        $this->basketLine->updateQuietly(['gross_amount' => $gross]);
        $openPage = $this->basket->fresh();
        DB::table('orders')->where('id', $this->basket->id)->update(['state' => OrderStateEnum::SUBMITTED->value]);

        FixMiscalculatedTransactionAmounts::run($openPage, true);

        expect((float)$this->basketLine->refresh()->gross_amount)->toBe($gross);
    });
});

test('a drifted line goes back to the net it was sold at, group rounding included (HELP-4953)', function () {
    $allowance = OfferAllowance::where('shop_id', $this->shop->id)->firstOrFail();
    $order     = StoreOrder::make()->action($this->customer, []);
    $line      = StoreTransaction::make()->action($order, $this->product->historicAsset, ['quantity_ordered' => 5]);
    $line->updateQuietly([
        'gross_amount'                => 17.45,
        'net_amount'                  => 15.71,
        'org_exchange'                => 2,
        'grp_exchange'                => 0.5,
        'org_net_amount'              => 31.42,
        'grp_net_amount'              => 7.86,
        'current_discount_factor'     => 0.9,
        'has_discount_when_submitted' => true,
        'submitted_offers_data'       => ['v' => 1, 'o' => ['oc' => $allowance->offer_campaign_id, 'o' => $allowance->offer_id, 'oa' => $allowance->id, 't' => 'percentage', 'p' => '5%']],
        'submitted_discount_factor'   => 0.95,
        'submitted_quantity_ordered'  => 5,
        'submitted_gross_amount'      => 17.45,
        'submitted_net_amount'        => 16.57,
    ]);

    CalculateOrderDiscounts::make()->regenerateSubmittedTransactionDiscounts($order->refresh());

    // alone it would be 17.45 less 0.87 = 16.58; it was sold at 16.57 as its share of a group
    expect((float)$line->refresh()->net_amount)->toBe(16.57)
        ->and((float)$line->org_net_amount)->toBe(33.14)
        ->and((float)$line->grp_net_amount)->toBe(8.29);
});

test('the offers list still opens when it holds a finished offer of a type we no longer make', function () {
    $offer = StoreOffer::make()->action(OfferCampaign::where('shop_id', $this->shop->id)->firstOrFail(), Offer::factory()->definition());
    $offer->updateQuietly(['type' => 'Category Ordered Order Interval']);

    $rows = get(route('grp.org.shops.show.discounts.offers.index', [$this->organisation->slug, $this->shop->slug, 'sort' => '-id']))
        ->assertOk()
        ->viewData('page')['props']['data']['data'];

    expect(collect($rows)->firstWhere('id', $offer->id))->toMatchArray(['type' => 'Category Ordered Order Interval', 'type_icon' => null]);
});
