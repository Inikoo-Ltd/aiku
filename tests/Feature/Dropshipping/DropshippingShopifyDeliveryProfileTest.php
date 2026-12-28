<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Fri, 30 Oct 2026 12:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Billables\ShippingZone\StoreShippingZone;
use App\Actions\Billables\ShippingZoneSchema\StoreShippingZoneSchema;
use App\Actions\Catalogue\Shop\StoreShop;
use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dropshipping\CustomerSalesChannel\CloseCustomerSalesChannel;
use App\Actions\Dropshipping\CustomerSalesChannel\UpdateCustomerSalesChannel;
use App\Actions\Dropshipping\Portfolio\StorePortfolio;
use App\Actions\Dropshipping\Shopify\CheckShopifyChannel;
use App\Actions\Dropshipping\Shopify\FulfilmentService\SyncShopifyDeliveryProfile;
use App\Actions\Dropshipping\ShopifyUser\StoreShopifyUser;
use App\Actions\Retina\Dropshipping\Client\FetchRetinaCustomerClientFromShopify;
use App\Enums\Catalogue\Shop\ShopStateEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Models\Catalogue\Shop;
use App\Models\CRM\Customer;
use Gnikyt\BasicShopifyAPI\Options;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ShopifyFake;

beforeAll(function () {
    loadDB();
});

afterEach(function () {
    expect(ShopifyFake::$stray)->toBe([]);
});

beforeEach(function () {
    $this->organisation = createOrganisation();

    $shop = Shop::where('type', ShopTypeEnum::DROPSHIPPING)->first();
    if (!$shop) {
        $shop = StoreShop::make()->action($this->organisation, [...Shop::factory()->definition(), 'type' => ShopTypeEnum::DROPSHIPPING]);
    }
    $this->shop = UpdateShop::make()->action($shop, ['state' => ShopStateEnum::OPEN]);

    [, $this->product] = createProduct($this->shop);
});

function deliveryProfileChannel($test): array
{
    $customer    = StoreCustomer::make()->action($test->shop, [...Customer::factory()->definition(), 'email' => Str::lower(Str::random(12)).'@shopify-test.com']);
    $shopifyUser = StoreShopifyUser::make()->handle($customer, ['name' => 'delivery-profile-'.Str::lower(Str::random(6))]);
    $shopifyUser->update([
        'shopify_location_id' => 'gid://shopify/Location/1001',
        'data'                => [...($shopifyUser->data ?? []), 'shop' => ['currencyCode' => $test->shop->currency->code]],
    ]);
    $channel = $shopifyUser->customerSalesChannel;

    $schema = StoreShippingZoneSchema::make()->action($test->shop, ['name' => 'Profile shipping '.Str::random(4)]);
    $zone   = StoreShippingZone::make()->action($schema, [
        'code'        => 'PZ1',
        'name'        => 'Zone 1',
        'status'      => true,
        'territories' => [['country_code' => 'GB']],
        'price'       => ['type' => 'Step Order Estimated Weight', 'steps' => [['from' => 0, 'to' => 2, 'price' => 2.99], ['from' => 2, 'to' => 'INF', 'price' => 5.99]]],
        'position'    => 1,
        'is_failover' => false,
    ]);
    $channel->shop->setRelation('currentShippingZoneSchema', $schema);

    $portfolio = StorePortfolio::make()->action($channel, $test->product, []);
    $portfolio->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/7001']);

    return [$channel, $shopifyUser, $zone, $portfolio];
}

function appDeliveryProfile(array $variantIds, ?string $name, ?string $id = 'gid://shopify/DeliveryProfile/900', ?array $locationGroupZones = null): array
{
    return ShopifyFake::graphql(['deliveryProfile' => $id ? [
        'id'                    => $id,
        'name'                  => $name,
        'profileLocationGroups' => [[
            'locationGroup'      => ['id' => 'gid://shopify/DeliveryLocationGroup/40'],
            'locationGroupZones' => ['nodes' => $locationGroupZones ?? [['zone' => ['id' => 'gid://shopify/DeliveryZone/50']]]],
        ]],
        'profileItems'          => [
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
            'nodes'    => [['variants' => ['nodes' => array_map(fn (string $variantId) => ['id' => $variantId], $variantIds)]]],
        ],
    ] : null]);
}

test('the app creates its own delivery profile with the aiku location, our rates and the channel variants', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);

    ShopifyFake::fake([
        'shopFeatures'             => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'appDeliveryProfileByName' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [['id' => 'gid://shopify/DeliveryProfile/1', 'name' => 'General profile']]]]),
        'deliveryProfileCreate'    => ShopifyFake::graphql(['deliveryProfileCreate' => ['profile' => ['id' => 'gid://shopify/DeliveryProfile/900'], 'userErrors' => []]]),
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);
    $profile = ShopifyFake::calls('deliveryProfileCreate')[0]['variables']['profile'];

    expect($status)->toBeTrue()
        ->and($message)->toBe('Created the delivery profile with 1 zone(s) and 1 variant(s)')
        ->and($profile['name'])->toBe('AW Connect shipping ('.$channel->slug.')')
        ->and($profile['locationGroupsToCreate'][0]['locations'])->toBe(['gid://shopify/Location/1001'])
        ->and($profile['locationGroupsToCreate'][0]['zonesToCreate'][0]['countries'])->toBe([['code' => 'GB', 'includeAllProvinces' => true]])
        ->and($profile['locationGroupsToCreate'][0]['zonesToCreate'][0]['methodDefinitionsToCreate'])->toHaveCount(2)
        ->and($profile['variantsToAssociate'])->toBe(['gid://shopify/ProductVariant/7001'])
        ->and($shopifyUser->refresh()->data['delivery_profile']['id'])->toBe('gid://shopify/DeliveryProfile/900')
        ->and(ShopifyFake::calls('deliveryProfileUpdate'))->toBe([]);
});

test('a profile we created but whose id was lost is found by its name and synced, not created again', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $name = 'AW Connect shipping ('.$channel->slug.')';

    ShopifyFake::fake([
        'shopFeatures'             => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'appDeliveryProfileByName' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [['id' => 'gid://shopify/DeliveryProfile/1', 'name' => 'General profile'], ['id' => 'gid://shopify/DeliveryProfile/900', 'name' => $name]]]]),
        'getAppDeliveryProfile'    => appDeliveryProfile([], $name),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);

    expect($status)->toBeTrue()
        ->and($message)->toBe('Rates replaced, added 1 and removed 0 variant(s)')
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([])
        ->and(ShopifyFake::calls('getAppDeliveryProfile')[0]['variables']['id'])->toBe('gid://shopify/DeliveryProfile/900')
        ->and($shopifyUser->refresh()->data['delivery_profile']['id'])->toBe('gid://shopify/DeliveryProfile/900');
});

test('the app profile follows the linked variants and our rates, and is created again when the merchant deleted it', function () {
    [$channel, $shopifyUser, $zone, $portfolio] = deliveryProfileChannel($this);

    ShopifyFake::fake([
        'shopFeatures'             => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'appDeliveryProfileByName' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => []]]),
        'deliveryProfileCreate'    => ShopifyFake::graphql(['deliveryProfileCreate' => ['profile' => ['id' => 'gid://shopify/DeliveryProfile/900'], 'userErrors' => []]]),
    ]);
    SyncShopifyDeliveryProfile::run($channel);

    $portfolio->update(['platform_product_variant_id' => 'gid://shopify/ProductVariant/7003']);
    ShopifyFake::fake([
        'getAppDeliveryProfile'    => appDeliveryProfile(['gid://shopify/ProductVariant/7001', 'gid://shopify/ProductVariant/7002'], 'AW Connect shipping ('.$channel->slug.')'),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);
    $updates = array_column(ShopifyFake::calls('appDeliveryProfileUpdate'), 'variables');

    expect($status)->toBeTrue()
        ->and($message)->toBe('added 1 and removed 2 variant(s)')
        ->and($updates)->toBe([
            ['id' => 'gid://shopify/DeliveryProfile/900', 'profile' => ['variantsToAssociate' => ['gid://shopify/ProductVariant/7003']]],
            ['id' => 'gid://shopify/DeliveryProfile/900', 'profile' => ['variantsToDissociate' => ['gid://shopify/ProductVariant/7001', 'gid://shopify/ProductVariant/7002']]],
        ]);

    $zone->update(['price' => ['type' => 'Step Order Estimated Weight', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 3.49]]]]);
    $channel->shop->currentShippingZoneSchema->unsetRelation('shippingZones');
    ShopifyFake::fake([
        'getAppDeliveryProfile'    => appDeliveryProfile(['gid://shopify/ProductVariant/7003'], 'AW Connect shipping'),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);
    $update = ShopifyFake::calls('appDeliveryProfileUpdate')[0]['variables']['profile'];

    expect($status)->toBeTrue()
        ->and($message)->toBe('Renamed, Rates replaced, added 0 and removed 0 variant(s)')
        ->and($update['name'])->toBe('AW Connect shipping ('.$channel->slug.')')
        ->and($update['zonesToDelete'])->toBe(['gid://shopify/DeliveryZone/50'])
        ->and($update['locationGroupsToUpdate'][0]['id'])->toBe('gid://shopify/DeliveryLocationGroup/40')
        ->and($update['locationGroupsToUpdate'][0]['zonesToCreate'][0]['methodDefinitionsToCreate'])->toHaveCount(1);

    ShopifyFake::fake([
        'shopFeatures'          => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'getAppDeliveryProfile' => appDeliveryProfile([], null, null),
    ]);
    [$status, $message] = SyncShopifyDeliveryProfile::run($channel, true);

    expect($status)->toBeTrue()
        ->and($message)->toBe('Would create the delivery profile with 1 zone(s) and 1 variant(s)')
        ->and($shopifyUser->refresh()->data['delivery_profile']['id'])->toBe('gid://shopify/DeliveryProfile/900');
});

test('a channel without a current shipping zone schema or a location is refused', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    ShopifyFake::fake(['shopFeatures' => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]])]);

    $channel->shop->setRelation('currentShippingZoneSchema', null);
    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([false, 'The shop has no current shipping zone schema']);

    $shopifyUser->update(['shopify_location_id' => null]);
    $channel->setRelation('user', $shopifyUser);
    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([false, 'No Shopify location on this channel']);
});

test('the frequent run only picks channels with a portfolio changed since they were last checked, failed or not', function () {
    [$channel, $shopifyUser, , $portfolio] = deliveryProfileChannel($this);
    $channel->update(['platform_status' => true]);
    $run = function () use ($channel): string {
        Artisan::call('shopify:sync-delivery-profile', ['customerSalesChannel' => $channel->slug, '--changed' => true]);

        return Artisan::output();
    };

    ShopifyFake::fake([
        'getAppDeliveryProfile'    => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], 'AW Connect shipping ('.$channel->slug.')', 'gid://shopify/DeliveryProfile/1'),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    expect($run())->toContain($channel->slug)
        ->and($shopifyUser->refresh()->data['delivery_profile']['checked_at'] ?? null)->not->toBeNull()
        ->and($run())->not->toContain($channel->slug);

    $portfolio->forceFill(['updated_at' => now()->addMinute()])->save();

    expect($run())->toContain($channel->slug);
});

test('an app profile the merchant deleted on a store still on shipping profiles is forgotten, not created again (PRE-226)', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900']]]);
    $replies = [
        'getAppDeliveryProfile'            => appDeliveryProfile([], null, null),
        'merchantDeliveryProfileLocations' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [[
            'id'                    => 'gid://shopify/DeliveryProfile/1',
            'default'               => true,
            'profileLocationGroups' => [['locationGroup' => ['id' => 'gid://shopify/DeliveryLocationGroup/g1', 'locations' => ['nodes' => [['id' => 'gid://shopify/Location/1001', 'name' => 'aiku']]]]]],
        ]]]]),
    ];

    ShopifyFake::fake([...$replies, 'shopFeatures' => ShopifyFake::graphql([], [['message' => 'Throttled']])]);
    expect(SyncShopifyDeliveryProfile::run($channel->fresh()->setRelation('shop', $channel->shop)))->toBe([false, 'Could not read whether the store is on market-driven shipping, left as it is'])
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([])
        ->and($shopifyUser->fresh()->data['delivery_profile']['id'])->toBe('gid://shopify/DeliveryProfile/900');

    ShopifyFake::fake($replies);
    [$status, $message] = SyncShopifyDeliveryProfile::run($channel->fresh()->setRelation('shop', $channel->shop));
    expect($status)->toBeTrue()
        ->and($message)->toContain('The merchant had already deleted the delivery profile')
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([])
        ->and(ShopifyFake::calls('appDeliveryProfileUpdate'))->toBe([])
        ->and($shopifyUser->fresh()->data)->not->toHaveKey('delivery_profile');
});

test('a store on shipping profiles that already ships from the aiku location is left alone until it moves to market-driven shipping', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $merchantProfiles = ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [[
        'profileLocationGroups' => [['locationGroup' => ['locations' => ['nodes' => [['id' => 'gid://shopify/Location/5'], ['id' => 'gid://shopify/Location/1001']]]]]],
    ]]]]);

    ShopifyFake::fake(['merchantDeliveryProfileLocations' => $merchantProfiles]);

    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([true, 'On shipping profiles that already ship from the aiku- location, left alone'])
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([])
        ->and(ShopifyFake::calls('deliveryProfileUpdate'))->toBe([])
        ->and(ShopifyFake::calls('merchantDeliveryProfileLocations')[0]['url'])->not->toContain('2026-07')
        ->and($shopifyUser->refresh()->data['delivery_profile']['id'] ?? null)->toBeNull();

    ShopifyFake::fake([
        'shopFeatures'                     => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'appDeliveryProfileByName'         => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => []]]),
        'merchantDeliveryProfileLocations' => $merchantProfiles,
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);

    expect($status)->toBeTrue()
        ->and($message)->toStartWith('Created the delivery profile')
        ->and(ShopifyFake::calls('merchantDeliveryProfileLocations'))->toBe([])
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toHaveCount(1);
});

test('a store on shipping profiles without the aiku location, as on a new install, keeps the merchant rates: the location joins the default profile', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $group = fn (string $groupId, array $locations) => ['locationGroup' => ['id' => "gid://shopify/DeliveryLocationGroup/$groupId", 'locations' => ['nodes' => array_map(fn (array $location) => ['id' => 'gid://shopify/Location/'.$location[0], 'name' => $location[1]], $locations)]]];
    $profiles = [
        ['id' => 'gid://shopify/DeliveryProfile/2', 'default' => false, 'profileLocationGroups' => [$group('g2', [['5', 'Shop']])]],
        ['id' => 'gid://shopify/DeliveryProfile/1', 'default' => true, 'profileLocationGroups' => [$group('g1', [['5', 'Shop']])]],
    ];

    expect(SyncShopifyDeliveryProfile::merchantGroupsToJoin([[...$profiles[0], 'profileLocationGroups' => [$group('g2', [['5', 'Shop'], ['1000', 'aiku-dse (sho-old)']])]], $profiles[1]], 'gid://shopify/Location/1001'))
        ->toBe([['profileId' => 'gid://shopify/DeliveryProfile/2', 'groupId' => 'gid://shopify/DeliveryLocationGroup/g2']])
        ->and(SyncShopifyDeliveryProfile::merchantGroupsToJoin($profiles, 'gid://shopify/Location/5'))->toBeNull()
        ->and(SyncShopifyDeliveryProfile::merchantGroupsToJoin([$profiles[0]], 'gid://shopify/Location/1001'))->toBe([]);

    ShopifyFake::fake([
        'merchantDeliveryProfileLocations' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => $profiles]]),
        'appDeliveryProfileUpdate'         => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([true, "Added the aiku- location to 1 of the merchant's shipping profile group(s)"])
        ->and(array_column(ShopifyFake::calls('appDeliveryProfileUpdate'), 'variables'))->toBe([[
            'id'      => 'gid://shopify/DeliveryProfile/1',
            'profile' => ['locationGroupsToUpdate' => [['id' => 'gid://shopify/DeliveryLocationGroup/g1', 'locationsToAdd' => ['gid://shopify/Location/1001']]]],
        ]])
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([])
        ->and($shopifyUser->refresh()->data['delivery_profile']['id'] ?? null)->toBeNull();

    ShopifyFake::fake([
        'merchantDeliveryProfileLocations' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [$profiles[0]]]]),
    ]);

    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([false, 'On shipping profiles, with no default profile to add the aiku- location to'])
        ->and(ShopifyFake::calls('deliveryProfileCreate'))->toBe([]);
});

test('closing a channel removes the app profile, which gives its variants back to the merchant', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900']]]);

    ShopifyFake::fake([
        'webhookSubscriptions'     => ShopifyFake::graphql(['webhookSubscriptions' => ['edges' => []]]),
        'getAppDeliveryProfile'    => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], 'AW Connect shipping ('.$channel->slug.')'),
        'appDeliveryProfileRemove' => ShopifyFake::graphql(['deliveryProfileRemove' => ['userErrors' => []]]),
    ]);

    CloseCustomerSalesChannel::make()->handle($channel);

    expect(ShopifyFake::calls('appDeliveryProfileRemove')[0]['variables'])->toBe(['id' => 'gid://shopify/DeliveryProfile/900'])
        ->and($shopifyUser->fresh()->data)->not->toHaveKey('delivery_profile')
        ->and($shopifyUser->fresh()->trashed())->toBeTrue();
});

test('a store on shipping profiles that was given the app profile gets the merchant rates back, the location joining every group of their default profile first', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900']]]);
    $group = fn (string $groupId, array $locationIds) => ['locationGroup' => ['id' => "gid://shopify/DeliveryLocationGroup/$groupId", 'locations' => ['nodes' => array_map(fn (string $id) => ['id' => "gid://shopify/Location/$id", 'name' => 'Location '.$id], $locationIds)]]];
    $merchantProfiles = ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [
        ['id' => 'gid://shopify/DeliveryProfile/900', 'default' => false, 'profileLocationGroups' => [$group('40', ['1001'])]],
        ['id' => 'gid://shopify/DeliveryProfile/2', 'default' => false, 'profileLocationGroups' => [$group('g2', ['5', '1001'])]],
        ['id' => 'gid://shopify/DeliveryProfile/1', 'default' => true, 'profileLocationGroups' => [$group('g1', ['5']), $group('g1b', ['6'])]],
    ]]]);
    $replies = [
        'merchantDeliveryProfileLocations' => $merchantProfiles,
        'appDeliveryProfileUpdate'         => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
        'getAppDeliveryProfile'            => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], 'AW Connect shipping ('.$channel->slug.')'),
        'appDeliveryProfileRemove'         => ShopifyFake::graphql(['deliveryProfileRemove' => ['userErrors' => []]]),
    ];
    $run = function (bool $dryRun = false) use ($channel): array {
        $exitCode = Artisan::call('repair:shopify_merchant_shipping_rates', ['customerSalesChannels' => [$channel->slug], '--dry-run' => $dryRun]);

        return [$exitCode, Artisan::output()];
    };

    ShopifyFake::fake($replies);
    [$exitCode, $output] = $run(true);
    expect($exitCode)->toBe(0)
        ->and($output)->toContain("Would add the aiku- location to 2 of the merchant's shipping profile group(s); would move 1 variant(s) back and remove the app profile")
        ->and(ShopifyFake::calls('appDeliveryProfileUpdate'))->toBe([])
        ->and(ShopifyFake::calls('appDeliveryProfileRemove'))->toBe([]);

    ShopifyFake::fake($replies);
    [$exitCode, $output] = $run();
    expect($exitCode)->toBe(0)
        ->and($output)->toContain('moved 1 variant(s) back; Removed the delivery profile')
        ->and(array_column(ShopifyFake::calls('appDeliveryProfileUpdate'), 'variables'))->toBe([
            ['id' => 'gid://shopify/DeliveryProfile/1', 'profile' => ['locationGroupsToUpdate' => [['id' => 'gid://shopify/DeliveryLocationGroup/g1', 'locationsToAdd' => ['gid://shopify/Location/1001']]]]],
            ['id' => 'gid://shopify/DeliveryProfile/1', 'profile' => ['locationGroupsToUpdate' => [['id' => 'gid://shopify/DeliveryLocationGroup/g1b', 'locationsToAdd' => ['gid://shopify/Location/1001']]]]],
            ['id' => 'gid://shopify/DeliveryProfile/900', 'profile' => ['variantsToDissociate' => ['gid://shopify/ProductVariant/7001']]],
        ])
        ->and(ShopifyFake::calls('appDeliveryProfileRemove')[0]['variables'])->toBe(['id' => 'gid://shopify/DeliveryProfile/900'])
        ->and($shopifyUser->fresh()->data)->not->toHaveKey('delivery_profile');

    $shopifyUser->refresh()->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900']]]);

    ShopifyFake::fake(['shopFeatures' => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]])]);
    expect(SyncShopifyDeliveryProfile::make()->restoreMerchantRates($shopifyUser->fresh()))->toBe([true, 'On market-driven shipping, the app profile stays']);

    ShopifyFake::fake(['shopFeatures' => ShopifyFake::graphql([], [['message' => 'Throttled']])]);
    expect(SyncShopifyDeliveryProfile::make()->restoreMerchantRates($shopifyUser->fresh()))->toBe([false, 'Could not read whether the store is on market-driven shipping, left as it is'])
        ->and(ShopifyFake::calls('appDeliveryProfileRemove'))->toBe([])
        ->and($shopifyUser->fresh()->data['delivery_profile']['id'])->toBe('gid://shopify/DeliveryProfile/900');
});

test('a store on shipping profiles whose app profile id was lost gets the merchant rates back, the profile found by its name', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $name    = 'AW Connect shipping ('.$channel->slug.')';
    $group   = fn (string $groupId, string $locationId) => ['locationGroup' => ['id' => "gid://shopify/DeliveryLocationGroup/$groupId", 'locations' => ['nodes' => [['id' => "gid://shopify/Location/$locationId", 'name' => 'Location '.$locationId]]]]];
    $replies = [
        'appDeliveryProfileByName'         => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [['id' => 'gid://shopify/DeliveryProfile/1', 'name' => 'General profile'], ['id' => 'gid://shopify/DeliveryProfile/900', 'name' => $name]]]]),
        'merchantDeliveryProfileLocations' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [
            ['id' => 'gid://shopify/DeliveryProfile/900', 'default' => false, 'profileLocationGroups' => [$group('40', '1001')]],
            ['id' => 'gid://shopify/DeliveryProfile/1', 'default' => true, 'profileLocationGroups' => [$group('g1', '5')]],
        ]]]),
        'appDeliveryProfileUpdate'         => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
        'getAppDeliveryProfile'            => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], $name),
        'appDeliveryProfileRemove'         => ShopifyFake::graphql(['deliveryProfileRemove' => ['userErrors' => []]]),
    ];

    ShopifyFake::fake($replies);
    expect(SyncShopifyDeliveryProfile::make()->restoreMerchantRates($shopifyUser->fresh(), true))
        ->toBe([true, "Would add the aiku- location to 1 of the merchant's shipping profile group(s); would move 1 variant(s) back and remove the app profile"])
        ->and($shopifyUser->fresh()->data['delivery_profile']['id'] ?? null)->toBeNull();

    ShopifyFake::fake($replies);
    [$status, $message] = SyncShopifyDeliveryProfile::make()->restoreMerchantRates($shopifyUser->fresh());

    expect($status)->toBeTrue()
        ->and($message)->toContain('moved 1 variant(s) back; Removed the delivery profile')
        ->and(ShopifyFake::calls('appDeliveryProfileRemove')[0]['variables'])->toBe(['id' => 'gid://shopify/DeliveryProfile/900'])
        ->and($shopifyUser->fresh()->data)->not->toHaveKey('delivery_profile');

    ShopifyFake::fake(['appDeliveryProfileByName' => ShopifyFake::graphql(['deliveryProfiles' => ['nodes' => [['id' => 'gid://shopify/DeliveryProfile/1', 'name' => 'General profile']]]])]);
    expect(SyncShopifyDeliveryProfile::make()->restoreMerchantRates($shopifyUser->fresh()))->toBe([true, 'No delivery profile']);
});

test('checking the channel refreshes the shop data and keeps the app delivery profile it created', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900', 'rates_fingerprint' => 'abc']]]);

    ShopifyFake::fake([
        'shop' => ShopifyFake::graphql(['shop' => ['id' => 'gid://shopify/Shop/100', 'name' => 'Noa', 'currencyCode' => 'EUR', 'fulfillmentServices' => []]]),
    ]);

    CheckShopifyChannel::run($channel);
    $data = $shopifyUser->refresh()->data;

    expect($data['shop']['currencyCode'])->toBe('EUR')
        ->and($data['delivery_profile'])->toBe(['id' => 'gid://shopify/DeliveryProfile/900', 'rates_fingerprint' => 'abc']);
});

test('a store that does not answer is reported as a failure and the run goes on to the next one', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $channel->update(['platform_status' => true]);

    ShopifyFake::fake([
        'shopFeatures'             => ShopifyFake::graphql(['shop' => ['features' => ['marketDrivenShipping' => true]]]),
        'appDeliveryProfileByName' => fn () => throw new RuntimeException('cURL error 28: Operation timed out after 10002 milliseconds'),
    ]);

    $exitCode = Artisan::call('shopify:sync-delivery-profile', ['customerSalesChannel' => $channel->slug]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('FAIL '.$channel->slug)
        ->and($shopifyUser->refresh()->data['delivery_profile']['checked_at'] ?? null)->not->toBeNull();
});

test('a store whose token lacks the shipping scope is marked for the retina notice, and the mark goes once Shopify answers again (INI-190)', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $channel->update(['platform_status' => true]);
    $run = function () use ($channel): string {
        Artisan::call('shopify:sync-delivery-profile', ['customerSalesChannel' => $channel->slug]);

        return Artisan::output();
    };

    ShopifyFake::fake(['merchantDeliveryProfileLocations' => ShopifyFake::graphql([], [['message' => 'Access denied for deliveryProfiles field.', 'extensions' => ['code' => 'ACCESS_DENIED']]])]);

    expect($run())->toContain('FAIL '.$channel->slug)
        ->and($shopifyUser->refresh()->data['delivery_profile']['missing_shipping_scope'])->toBeTrue();

    ShopifyFake::fake([]);

    expect($run())->toContain($channel->slug)
        ->and($shopifyUser->refresh()->data['delivery_profile']['missing_shipping_scope'])->toBeFalse();
});

test('the Shopify client is built with a 60 s timeout and no library retries', function () {
    $api = call_user_func(config('shopify-app.api_init'), new Options());

    expect(Arr::only($api->getClient()->getConfig(), ['timeout', 'connect_timeout', 'max_retry_attempts']))
        ->toEqual(['timeout' => 60.0, 'connect_timeout' => 10.0, 'max_retry_attempts' => 0]);
});

test('fetching customers from Shopify waits and retries a throttled answer', function () {
    [, $shopifyUser] = deliveryProfileChannel($this);

    ShopifyFake::fake([
        'GET customers.json' => Http::sequence()->push([], 429, ['Retry-After' => '1'])->push(['customers' => []]),
    ]);

    FetchRetinaCustomerClientFromShopify::make()->handle($shopifyUser);

    expect(ShopifyFake::calls('GET customers.json'))->toHaveCount(2);
});

test('rates the merchant turned off in a zone stay off when our rates are replaced', function () {
    [$channel, $shopifyUser, $zone] = deliveryProfileChannel($this);
    $name = 'AW Connect shipping ('.$channel->slug.')';
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900', 'rates_fingerprint' => 'old']]]);
    StoreShippingZone::make()->action($zone->schema, [
        'code'        => 'PZ2',
        'name'        => 'Zone 2',
        'status'      => true,
        'territories' => [['country_code' => 'SE']],
        'price'       => ['type' => 'Step Order Estimated Weight', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 9.99]]],
        'position'    => 2,
        'is_failover' => false,
    ]);

    ShopifyFake::fake([
        'getAppDeliveryProfile'    => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], $name, locationGroupZones: [
            ['zone' => ['id' => 'gid://shopify/DeliveryZone/50', 'name' => 'Zone 1'], 'methodDefinitions' => ['nodes' => [['active' => false], ['active' => false]]]],
            ['zone' => ['id' => 'gid://shopify/DeliveryZone/51', 'name' => 'Zone 2'], 'methodDefinitions' => ['nodes' => [['active' => true]]]],
        ]),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);

    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);
    $zonesCreated = collect(ShopifyFake::calls('appDeliveryProfileUpdate')[0]['variables']['profile']['locationGroupsToUpdate'][0]['zonesToCreate'])->keyBy('name');

    expect($status)->toBeTrue()
        ->and($message)->toBe('Rates replaced, added 0 and removed 0 variant(s)')
        ->and(array_column($zonesCreated['Zone 1']['methodDefinitionsToCreate'], 'active'))->toBe([false, false])
        ->and(array_column($zonesCreated['Zone 2']['methodDefinitionsToCreate'], 'active'))->toBe([true]);
});

test('a channel using its own shipping rates gets our rates off, and switching it back turns them all on again', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $name = 'AW Connect shipping ('.$channel->slug.')';
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900', 'rates_fingerprint' => 'old']]]);

    Queue::fake();
    UpdateCustomerSalesChannel::make()->action($channel, ['own_shipping_rates' => true]);
    SyncShopifyDeliveryProfile::assertPushed();
    expect(Arr::get($channel->fresh()->settings, 'shopify.own_shipping_rates'))->toBeTrue();

    $profileWithZone1 = fn (bool $active) => appDeliveryProfile(['gid://shopify/ProductVariant/7001'], $name, locationGroupZones: [
        ['zone' => ['id' => 'gid://shopify/DeliveryZone/50', 'name' => 'Zone 1'], 'methodDefinitions' => ['nodes' => [['active' => $active], ['active' => $active]]]],
    ]);
    $zone1Active = fn () => array_column(collect(ShopifyFake::calls('appDeliveryProfileUpdate'))->last()['variables']['profile']['locationGroupsToUpdate'][0]['zonesToCreate'][0]['methodDefinitionsToCreate'], 'active');

    ShopifyFake::fake([
        'getAppDeliveryProfile'    => $profileWithZone1(true),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);
    [$status] = SyncShopifyDeliveryProfile::run($channel);
    expect($status)->toBeTrue()
        ->and($zone1Active())->toBe([false, false])
        ->and($shopifyUser->refresh()->data['delivery_profile']['own_shipping_rates'])->toBeTrue();

    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => [...$shopifyUser->data['delivery_profile'], 'rates_fingerprint' => 'our prices before a change']]]);
    ShopifyFake::fake(['getAppDeliveryProfile' => $profileWithZone1(true)]);
    expect(SyncShopifyDeliveryProfile::run($channel))->toBe([true, 'added 0 and removed 0 variant(s)'])
        ->and(ShopifyFake::calls('appDeliveryProfileUpdate'))->toBe([])
        ->and($shopifyUser->refresh()->data['delivery_profile']['own_shipping_rates'])->toBeTrue();

    UpdateCustomerSalesChannel::make()->action($channel, ['own_shipping_rates' => false]);
    ShopifyFake::fake([
        'getAppDeliveryProfile'    => $profileWithZone1(false),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);
    [$status, $message] = SyncShopifyDeliveryProfile::run($channel);
    expect($status)->toBeTrue()
        ->and($message)->toBe('Rates replaced, added 0 and removed 0 variant(s)')
        ->and($zone1Active())->toBe([true, true])
        ->and($shopifyUser->refresh()->data['delivery_profile']['own_shipping_rates'])->toBeFalse();
});

test('rates written before a variant move fails are remembered, so switching own shipping rates back off still turns them on', function () {
    [$channel, $shopifyUser] = deliveryProfileChannel($this);
    $name = 'AW Connect shipping ('.$channel->slug.')';
    $shopifyUser->update(['data' => [...$shopifyUser->data, 'delivery_profile' => ['id' => 'gid://shopify/DeliveryProfile/900', 'rates_fingerprint' => 'old']]]);
    $channel->update(['settings' => [...($channel->settings ?? []), 'shopify' => ['own_shipping_rates' => true]]]);

    $profileWithZone1 = fn (bool $active) => appDeliveryProfile([], $name, locationGroupZones: [
        ['zone' => ['id' => 'gid://shopify/DeliveryZone/50', 'name' => 'Zone 1'], 'methodDefinitions' => ['nodes' => [['active' => $active], ['active' => $active]]]],
    ]);
    $updates = fn () => collect(ShopifyFake::calls('appDeliveryProfileUpdate'))->pluck('variables.profile');

    ShopifyFake::fake([
        'getAppDeliveryProfile'    => $profileWithZone1(true),
        'appDeliveryProfileUpdate' => fn (array $variables) => isset($variables['profile']['variantsToAssociate'])
            ? ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => [['field' => 'variants', 'message' => 'Throttled']]]])
            : ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);
    [$status] = SyncShopifyDeliveryProfile::run($channel);
    expect($status)->toBeFalse()
        ->and(array_column($updates()->first()['locationGroupsToUpdate'][0]['zonesToCreate'][0]['methodDefinitionsToCreate'], 'active'))->toBe([false, false])
        ->and($shopifyUser->refresh()->data['delivery_profile']['own_shipping_rates'])->toBeTrue();

    $channel->update(['settings' => [...$channel->settings, 'shopify' => ['own_shipping_rates' => false]]]);
    ShopifyFake::fake([
        'getAppDeliveryProfile'    => $profileWithZone1(false),
        'appDeliveryProfileUpdate' => ShopifyFake::graphql(['deliveryProfileUpdate' => ['userErrors' => []]]),
    ]);
    SyncShopifyDeliveryProfile::run($channel);

    expect(array_column($updates()->first()['locationGroupsToUpdate'][0]['zonesToCreate'][0]['methodDefinitionsToCreate'], 'active'))->toBe([true, true]);
});

test('the frequent run picks the same channels as comparing every portfolio with the last check of its store', function () {
    $portfolioUpdatedAt = now()->startOfSecond()->subDay();
    $scenario           = function (?array $deliveryProfile) use ($portfolioUpdatedAt): array {
        [$channel, $shopifyUser, , $portfolio] = deliveryProfileChannel($this);
        $channel->update(['platform_status' => true]);
        $data = Arr::except($shopifyUser->refresh()->data, 'delivery_profile');
        $shopifyUser->update([
            'shopify_location_id' => null,
            'data'                => $deliveryProfile === null ? $data : [...$data, 'delivery_profile' => $deliveryProfile],
        ]);
        DB::table('portfolios')->where('id', $portfolio->id)->update(['updated_at' => $portfolioUpdatedAt]);

        return [$channel, $shopifyUser];
    };

    [$neverChecked]                    = $scenario(null);
    [$profileNeverChecked]             = $scenario(['id' => 'gid://shopify/DeliveryProfile/900']);
    [$checkedAtNull]                   = $scenario(['checked_at' => null]);
    [$checkedAfterChange]              = $scenario(['checked_at' => $portfolioUpdatedAt->copy()->addMinute()->toIso8601String()]);
    [$checkedAtTheChange]              = $scenario(['checked_at' => $portfolioUpdatedAt->toIso8601String()]);
    [$checkedBeforeChange]             = $scenario(['checked_at' => $portfolioUpdatedAt->copy()->subMinute()->toIso8601String()]);
    [$checkedBeforeChangeElsewhere]    = $scenario(['checked_at' => $portfolioUpdatedAt->copy()->subMinute()->setTimezone('Asia/Makassar')->toIso8601String()]);
    [$withoutPortfolios]               = $scenario(null);
    [$withoutStoreId]                  = $scenario(null);
    [$withMissingStore]                = $scenario(null);
    [$withDeletedStore, $deletedStore] = $scenario(null);

    DB::table('portfolios')->where('customer_sales_channel_id', $withoutPortfolios->id)->update(['customer_sales_channel_id' => null]);
    DB::table('customer_sales_channels')->where('id', $withoutStoreId->id)->update(['platform_user_id' => null]);
    DB::table('customer_sales_channels')->where('id', $withMissingStore->id)->update(['platform_user_id' => DB::table('shopify_users')->max('id') + 1000]);
    DB::table('shopify_users')->where('id', $deletedStore->id)->update(['deleted_at' => now()]);

    $channels = collect([
        $neverChecked, $profileNeverChecked, $checkedAtNull, $checkedAfterChange, $checkedAtTheChange, $checkedBeforeChange,
        $checkedBeforeChangeElsewhere, $withoutPortfolios, $withoutStoreId, $withMissingStore, $withDeletedStore,
    ]);

    $pickedBefore = DB::table('customer_sales_channels')->whereIn('id', $channels->pluck('id'))->whereRaw(<<<'SQL'
        exists (
            select 1
            from portfolios
            join shopify_users on shopify_users.id = customer_sales_channels.platform_user_id
            where portfolios.customer_sales_channel_id = customer_sales_channels.id
              and portfolios.updated_at > coalesce((shopify_users.data->'delivery_profile'->>'checked_at')::timestamptz, '-infinity'::timestamptz)
        )
        SQL)->orderBy('id')->pluck('id')->all();

    $picked = $channels->filter(function ($channel): bool {
        Artisan::call('shopify:sync-delivery-profile', ['customerSalesChannel' => $channel->slug, '--changed' => true, '--dry-run' => true]);

        return str_contains(Artisan::output(), $channel->slug);
    })->pluck('id')->sort()->values()->all();

    expect($picked)->toBe($pickedBefore)
        ->and($picked)->toBe([$neverChecked->id, $profileNeverChecked->id, $checkedAtNull->id, $checkedBeforeChange->id, $checkedBeforeChangeElsewhere->id, $withDeletedStore->id]);
});
