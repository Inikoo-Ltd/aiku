<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 27 Jan 2024 12:57:17 Malaysia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Dispatching\DeliveryNote\Hydrators\DeliveryNoteHydrateShipments;
use App\Actions\Dispatching\DeliveryNote\StoreDeliveryNote;
use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDpdGbShipping;
use App\Actions\Dispatching\Shipment\StoreShipment;
use App\Actions\Dispatching\Shipper\StoreShipper;
use App\Actions\Dispatching\Shipper\UpdateShipper;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\CRM\Customer;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Shipment;
use App\Models\Dispatching\Shipper;
use App\Models\Helpers\Address;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

require_once __DIR__.'/../Support/DispatchingHelpers.php';
require_once __DIR__.'/../Support/MobileApiHelpers.php';

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    setUpDispatchingTest($this);
});

test('dpd gb label pdf keeps one page per parcel and drops the blank page dpd puts after each label', function () {
    $html = '<body style="margin:0">'.str_repeat('<div style="height:175mm;page-break-after:always">label</div>', 3).'</body>';

    $pdf = (new CallApiDpdGbShipping())->labelPdf($html, 3);

    expect(preg_match_all('/\/Type\s*\/Page[^s]/', $pdf))->toBe(3)
        ->and(preg_match('/\/Length 0>>/', $pdf))->toBe(0);
})->skip(fn () => !is_dir(base_path('node_modules/puppeteer')) && !is_dir(trim((string) shell_exec('npm root -g')).'/puppeteer'), 'puppeteer is not installed');

test('dpd gb login reads the credentials by name whatever their order', function () {
    config(['app.sandbox.shipper_dpd_gb_token' => '{"account":"462302","password":"p","username":"u"}']);
    Http::fake(['api.dpd.co.uk/*' => Http::response(['data' => ['geoSession' => 'session']])]);

    $headers = (new CallApiDpdGbShipping())->getHeaders(new Shipper());

    expect($headers['GeoSession'])->toBe('session')
        ->and($headers['GeoClient'])->toBe('account/462302');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('u:p'))
        && $request->hasHeader('GeoClient', 'account/462302'));
});

it('can render the shippers index page', function () {
    StoreShipper::make()->action($this->organisation, ['code' => 'ABC', 'name' => 'ABC Shipping', 'trade_as' => 'abc']);

    get(route('grp.org.warehouses.show.dispatching.shippers.current.index', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shippers')
                ->has('data.data', 1)
        );
});

it('can render the inactive shippers index page', function () {
    $inactiveShipper = StoreShipper::make()->action(
        $this->organisation,
        [
            'code'     => fake()->lexify(),
            'name'     => fake()->name,
            'email'    => fake()->email,
            'trade_as' => fake()->company,
        ]
    );

    $inactiveShipper = UpdateShipper::make()->action($inactiveShipper, [
        'status' => false
    ]);

    expect($inactiveShipper)->toBeInstanceOf(Shipper::class)->and($inactiveShipper->status)->toBeFalse();

    get(route('grp.org.warehouses.show.dispatching.shippers.inactive.index', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shippers')
                ->has('data.data', 1)
                ->where('data.data.0.name', $inactiveShipper->name)
        );
});

it('can render the create shipper page', function () {
    get(route('grp.org.warehouses.show.dispatching.shippers.create', [
        'organisation' => $this->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('CreateModel')
                ->has('formData.blueprint')
        );
});

it('can render the show shipper page', function () {
    $shipper = Shipper::first();

    get(route('grp.org.warehouses.show.dispatching.shippers.show', [
        'organisation' => $shipper->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
        'shipper'      => $shipper->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Org/Dispatching/Shipper')
                ->where('pageHead.title', $shipper->name)
        );
});

it('can render the edit shipper page', function () {
    $shipper = Shipper::first();
    get(route('grp.org.warehouses.show.dispatching.shippers.edit', [
        'organisation' => $shipper->organisation->slug,
        'warehouse'    => $this->warehouse->slug,
        'shipper'      => $shipper->slug,
    ]))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('EditModel')
                ->where('formData.blueprint.0.fields.name.value', $shipper->name)
        );
});

it('can get shipper showcase data', function () {
    $shipper  = Shipper::first();
    $showcase = \App\Actions\Dispatching\Shipper\UI\GetShipperShowcase::run($shipper);

    expect($showcase)->toBeArray()
        ->toHaveKey('shipper')
        ->and($showcase['shipper']['name'])->toBe($shipper->name);
});

it('hydrates delivery note tracking number from shipments', function () {
    $createShopResult = createShop();
    $organisation     = $createShopResult[0];
    $shop             = $createShopResult[2];
    $warehouse        = createWarehouse();
    $customer         = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $product          = createProduct($shop)[1];
    $order            = createOrder($customer, $product);

    $arrayData = [
        'reference'        => 'A123456',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    $deliveryNote = StoreDeliveryNote::make()->action($order, $arrayData);

    $shipper = Shipper::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'code'            => 'SHP1',
        'name'            => 'Shipper 1',
    ]);

    $shipment1 = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'shipper_id'      => $shipper->id,
        'tracking'        => 'TRK123',
    ]);

    $shipment2 = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'shipper_id'      => $shipper->id,
        'tracking'        => 'TRK456',
    ]);

    $deliveryNote->shipments()->attach($shipment1, ['model_type' => $deliveryNote->getMorphClass()]);
    $deliveryNote->shipments()->attach($shipment2, ['model_type' => $deliveryNote->getMorphClass()]);

    // Create a shipment with 'na' tracking (should be ignored)
    $shipmentNA = Shipment::create([
        'organisation_id' => $organisation->id,
        'group_id'        => $organisation->group_id,
        'shop_id'         => $shop->id,
        'tracking'        => 'na',
    ]);
    $deliveryNote->shipments()->attach($shipmentNA, ['model_type' => $deliveryNote->getMorphClass()]);

    DeliveryNoteHydrateShipments::run($deliveryNote->id);

    $deliveryNote->refresh();

    expect($deliveryNote->tracking_number)->toBe('TRK123, TRK456')->and($deliveryNote->shipping_data)->toBeArray()->toHaveCount(2);
});

it('uses the live delivery note, not the cancelled one, for the dispatch email tracking, HELP-3994', function () {
    $shop      = createShop()[2];
    $warehouse = createWarehouse();
    $order     = createOrder(StoreCustomer::make()->action($shop, Customer::factory()->definition()), createProduct($shop)[1]);

    $deliveryNoteData = fn (string $reference, DeliveryNoteStateEnum $state) => [
        'reference'        => $reference,
        'state'            => $state,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    StoreDeliveryNote::make()->action($order, $deliveryNoteData('B123456-CANCELLED', DeliveryNoteStateEnum::CANCELLED));
    $liveDeliveryNote = StoreDeliveryNote::make()->action($order, $deliveryNoteData('B123456', DeliveryNoteStateEnum::DISPATCHED));

    expect($order->refresh()->currentDeliveryNote()->id)->toBe($liveDeliveryNote->id);
});

it('nullifies delivery note tracking number when no shipments exist', function () {
    $createShopResult = createShop();
    $shop             = $createShopResult[2];
    $warehouse        = createWarehouse();
    $customer         = StoreCustomer::make()->action($shop, Customer::factory()->definition());
    $product          = createProduct($shop)[1];
    $order            = createOrder($customer, $product);

    $arrayData = [
        'reference'        => 'A123457',
        'state'            => DeliveryNoteStateEnum::UNASSIGNED,
        'email'            => 'test@email.com',
        'phone'            => '+62081353890000',
        'date'             => date('Y-m-d'),
        'delivery_address' => new Address(Address::factory()->definition()),
        'warehouse_id'     => $warehouse->id
    ];

    $deliveryNote = StoreDeliveryNote::make()->action($order, $arrayData);
    $deliveryNote->update(['tracking_number' => 'OLD_TRK']);

    DeliveryNoteHydrateShipments::run($deliveryNote->id);

    $deliveryNote->refresh();

    expect($deliveryNote->tracking_number)->toBeNull();
});

test('packeta refuses a cash on delivery delivery note', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);

    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(Address::factory()->definition())]);
    $deliveryNote->update(['is_cash_on_delivery' => true]);
    $deliveryNote->orders->first()->update(['total_amount' => 100, 'payment_amount' => 0]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $shipper = StoreShipper::make()->action($this->organisation, [
        'code'        => 'PKT'.Str::random(4),
        'name'        => 'Packeta',
        'trade_as'    => 'pkt',
        'api_shipper' => 'packeta-sk',
    ]);

    $response = \App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::run($deliveryNote->refresh(), $shipper);
    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('does not collect cash on delivery');
});

function fakePacketaSoapClient(bool $hasExternalCarrier): \SoapClient
{
    return new class ($hasExternalCarrier) extends \SoapClient {
        public array $calls = [];

        public array $packetAttributes = [];

        public function __construct(private readonly bool $hasExternalCarrier)
        {
        }

        public function createPacket(string $apiPassword, array $packetAttributes): object
        {
            $this->packetAttributes = $packetAttributes;

            return (object)['id' => '2442041790', 'barcode' => 'Z2442041790', 'barcodeText' => 'Z 244 2041 790'];
        }

        public function packetCourierNumber(string $apiPassword, string $packetId): string
        {
            $this->calls[] = 'packetCourierNumber';
            if (!$this->hasExternalCarrier) {
                throw new \SoapFault('Server', 'Not supported', null, (object)['NotSupportedFault' => (object)[]]);
            }

            return 'VEN123';
        }

        public function packetCourierLabelPdf(string $apiPassword, string $packetId, string $courierNumber): string
        {
            $this->calls[] = 'packetCourierLabelPdf:'.$courierNumber;

            return 'carrier-label';
        }

        public function packetLabelPdf(string $apiPassword, string $packetId, string $format, int $offset): string
        {
            $this->calls[] = 'packetLabelPdf';

            return 'packeta-label';
        }
    };
}

test('packeta prints the carrier label when another carrier delivers the packet', function (bool $hasExternalCarrier, string $expectedLabel, array $expectedCalls, ?string $expectedCourierNumber) {
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient($hasExternalCarrier);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    [$label, $courierNumber] = $action->getLabelAndCourierNumber('2816776610', new \App\Models\Dispatching\Shipper());

    expect(base64_decode($label))->toBe($expectedLabel)
        ->and($courierNumber)->toBe($expectedCourierNumber)
        ->and($client->calls)->toBe($expectedCalls);
})->with([
    'external carrier (Venipak, InPost)' => [true, 'carrier-label', ['packetCourierNumber', 'packetCourierLabelPdf:VEN123'], 'VEN123'],
    'packeta own network'                => [false, 'packeta-label', ['packetCourierNumber', 'packetLabelPdf'], null],
]);

test('packeta sends a Polish parcel locker delivery to the InPost locker the customer chose', function (string $addressLine1, ?string $shippingNotes, ?string $customerNotes = null) {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $poland = \App\Models\Helpers\Country::where('code', 'PL')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => $addressLine1,
        'address_line_2' => 'Toruńska 30',
        'locality'       => 'Bydgoszcz',
        'postal_code'    => '85-023',
        'country_id'     => $poland->id,
        'country_code'   => 'PL',
    ]))]);
    $deliveryNote->update(['is_cash_on_delivery' => false, 'parcels' => [['weight' => 1.6, 'dimensions' => [35, 30, 15]]], 'shipping_notes' => $shippingNotes, 'customer_notes' => $customerNotes]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(true);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::PL_INPOST_PACZKOMATY_BOX)
        ->and($client->packetAttributes['carrierPickupPoint'])->toBe('BYD21N')
        ->and($client->packetAttributes['size'])->toBe(['length' => 350, 'width' => 300, 'height' => 150])
        ->and(mb_strlen((string) $client->packetAttributes['note']))->toBeLessThanOrEqual(128)
        ->and(base64_decode($response['modelData']['label']))->toBe('carrier-label')
        ->and($response['modelData']['api_response']['courierNumber'])->toBe('VEN123')
        ->and($response['modelData']['api_response']['courierCarrierId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::PL_INPOST_PACZKOMATY_BOX)
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe('BYD21N');
})->with([
    'locker in the address'       => ['Parcel Locker Paczkomat InPost BYD21N', null],
    'locker in the shipping note' => ['Elzanowo 10B', "'Send as InPost:{BYD21N}'"],
    'locker in the customer note' => ['Elzanowo 10B', str_repeat('please dispatch as soon as possible ', 10), 'Paczkomat InPost BYD21N'],
    'bare code as customer note'  => ['Elzanowo 10B', null, ' byd21n '],
]);

function cyprusPacketaDeliveryNote(object $testCase, array $address, array $noteAttributes = []): DeliveryNote
{
    [$deliveryNote] = handlingDeliveryNoteWithPicking($testCase);
    $cyprus         = \App\Models\Helpers\Country::where('code', 'CY')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => '27 Iracleous street',
        'address_line_2' => null,
        'locality'       => 'Strovolos',
        'postal_code'    => '2040',
        'country_id'     => $cyprus->id,
        'country_code'   => 'CY',
    ], $address))]);
    $deliveryNote->update(array_merge([
        'is_cash_on_delivery' => false,
        'phone'               => '+35799123456',
        'parcels'             => [['weight' => 1.5, 'dimensions' => [30, 20, 10]]],
        'shipping_notes'      => null,
        'customer_notes'      => null,
    ], $noteAttributes));

    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Facades\Http::fake(['*/point.json*' => \Illuminate\Support\Facades\Http::response(['carriers' => [['id' => 35369, 'points' => [
        ['code' => 6007, 'coordinates' => ['latitude' => '34.934765', 'longitude' => '33.639125'], 'zip' => '6059', 'displayFrontend' => 1],
        ['code' => '1101', 'coordinates' => ['latitude' => '35.140000', 'longitude' => '33.340000'], 'zip' => '2040', 'displayFrontend' => 1],
        ['code' => '1102', 'coordinates' => ['latitude' => '35.140100', 'longitude' => '33.340100'], 'zip' => '2041', 'displayFrontend' => 0],
    ]]]])]);
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);

    return $deliveryNote->refresh();
}

test('packeta sends a Cyprus delivery to the BoxNow locker nearest the address', function (?array $coordinates, array $address, array $noteAttributes, string $expectedLocker) {
    $deliveryNote = cyprusPacketaDeliveryNote($this, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(true);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('geocodeAddress')->andReturn($coordinates);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::CY_BOX_NOW_BOX)
        ->and($client->packetAttributes['carrierPickupPoint'])->toBe($expectedLocker)
        ->and($client->packetAttributes)->not->toHaveKey('size')
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe($expectedLocker);
})->with([
    'geocoded, closed locker skipped'   => [['latitude' => 35.1401, 'longitude' => 33.3401], [], [], '1101'],
    'geocoded in Larnaca'               => [['latitude' => 34.93, 'longitude' => 33.63], [], [], '6007'],
    'not geocoded, same postcode'       => [null, [], [], '1101'],
    'locker written in shipping notes'  => [['latitude' => 35.14, 'longitude' => 33.34], [], ['shipping_notes' => 'please send to BoxNow 6007'], '6007'],
]);

test('packeta refuses a Cyprus BoxNow delivery it cannot book', function (?array $coordinates, array $address, array $noteAttributes, string $expectedMessage) {
    $deliveryNote = cyprusPacketaDeliveryNote($this, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(true);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('geocodeAddress')->andReturn($coordinates);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain($expectedMessage)
        ->and($client->packetAttributes)->toBe([]);
})->with([
    'over 7 kg'                   => [['latitude' => 35.14, 'longitude' => 33.34], [], ['parcels' => [['weight' => 7.5, 'dimensions' => [30, 20, 10]]]], 'No address ID found for country code CY'],
    'no phone'                    => [['latitude' => 35.14, 'longitude' => 33.34], [], ['phone' => null], 'recipient phone number'],
    'too far from any locker'     => [['latitude' => 51.5, 'longitude' => -0.1], [], [], 'No BoxNow locker found'],
    'not geocoded, no postcode'   => [null, ['postal_code' => 'BF1 2AT'], [], 'No BoxNow locker found'],
    'only the country centre'     => [['latitude' => 35.14, 'longitude' => 33.34, 'matched_layer' => 'country_level'], ['postal_code' => '8310'], [], 'No BoxNow locker found'],
]);

test('packeta refuses a pick-up point it cannot book instead of booking home delivery', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $poland = \App\Models\Helpers\Country::where('code', 'PL')->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_1' => 'PickUp Point Orlen Paczka BB-323760-D4-05',
        'address_line_2' => 'Toruńska 30',
        'locality'       => 'Bydgoszcz',
        'postal_code'    => '85-023',
        'country_id'     => $poland->id,
        'country_code'   => 'PL',
    ]))]);
    $deliveryNote->update(['is_cash_on_delivery' => false, 'parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10]]], 'shipping_notes' => null, 'customer_notes' => null]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(true);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('Book it manually')
        ->and($client->packetAttributes)->toBe([]);
});

test('gls refuses a delivery that asks for a sameday easybox instead of booking home delivery', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->update(['shipping_notes' => 'Sameday Easy BOX ID: 71 - easybox Grand Crangasi', 'customer_notes' => null]);

    $response = \App\Actions\Dispatching\Shipment\ApiCalls\CallApiGlsSkShipping::make()->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('Book it with Packeta or manually');
});

function fakePacketaPickupPointFeeds(array $boxes, array $branches): void
{
    $filler = array_map(fn (int $id) => ['id' => (string) (900000 + $id), 'name' => "Z-BOX Filler $id", 'street' => "Filler $id", 'city' => 'Filler', 'zip' => '000 00', 'country' => 'hu', 'maxWeight' => '15'], range(1, 10000));
    \Illuminate\Support\Facades\Http::fake([
        'pickup-point.api.packeta.com/v5/*/box/json*'    => \Illuminate\Support\Facades\Http::response([...$boxes, ...$filler]),
        'pickup-point.api.packeta.com/v5/*/branch/json*' => \Illuminate\Support\Facades\Http::response($branches),
    ]);
}

function packetaPickupPointDeliveryNote(object $testCase, string $countryCode, array $address, array $noteAttributes = []): DeliveryNote
{
    [$deliveryNote] = handlingDeliveryNoteWithPicking($testCase);
    $country        = \App\Models\Helpers\Country::where('code', $countryCode)->firstOrFail();
    \App\Actions\Dispatching\DeliveryNote\StoreDeliveryNoteAddress::make()->action($deliveryNote, ['address' => new Address(array_merge(Address::factory()->definition(), [
        'address_line_2' => null,
        'country_id'     => $country->id,
        'country_code'   => $countryCode,
    ], $address))]);
    $deliveryNote->update(array_merge([
        'is_cash_on_delivery' => false,
        'parcels'             => [['weight' => 1.2, 'dimensions' => [30, 20, 10]]],
        'shipping_notes'      => null,
        'customer_notes'      => null,
    ], $noteAttributes));

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);
    fakePacketaPickupPointFeeds([
        ['id' => '34611', 'name' => 'Z-BOX Bratislava, Budatínska 24', 'street' => 'Budatínska 24', 'city' => 'Bratislava', 'zip' => '851 06', 'country' => 'sk', 'maxWeight' => '15'],
        ['id' => '31693', 'name' => 'Z-BOX Banská Bystrica, Hronské predmestie 12', 'street' => 'Hronské predmestie 12', 'city' => 'Banská Bystrica', 'zip' => '974 01', 'country' => 'sk', 'maxWeight' => '15'],
        ['id' => '38321', 'name' => 'Z-BOX Zlín, Vejvanovská 1394', 'street' => 'Vejvanovská 1394', 'city' => 'Zlín', 'zip' => '760 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '35338', 'name' => 'Z-BOX Mladá Boleslav, Jana Palacha 1297', 'street' => 'Jana Palacha 1297', 'city' => 'Mladá Boleslav', 'zip' => '293 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '50001', 'name' => 'Z-BOX Tábor, Husova 1 (Lidl)', 'street' => 'Husova 1', 'city' => 'Tábor', 'zip' => '390 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '50002', 'name' => 'Z-BOX Tábor, Husova 1 (Billa)', 'street' => 'Husova 1', 'city' => 'Tábor', 'zip' => '390 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '60002', 'name' => 'Z-BOX Banská Bystrica, Malá 1', 'street' => 'Malá 1', 'city' => 'Banská Bystrica', 'zip' => '974 01', 'country' => 'sk', 'maxWeight' => '5'],
        ['id' => '60001', 'name' => 'Z-BOX Kolín, Malá 3', 'street' => 'Malá 3', 'city' => 'Kolín', 'zip' => '280 02', 'country' => 'cz', 'maxWeight' => '5'],
    ], [
        ['id' => '155', 'name' => 'Praha 5, Plzeňská 10', 'street' => 'Plzeňská 10', 'city' => 'Praha', 'zip' => '150 00', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '14137', 'name' => 'Chrast, U Pošty 395', 'street' => 'U Pošty 395', 'city' => 'Chrast', 'zip' => '538 51', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '39124', 'name' => 'Mladá Boleslav, Jana Palacha 1297 (pasáž Trio, Traficon 121)', 'street' => 'Jana Palacha 1297', 'city' => 'Mladá Boleslav', 'zip' => '293 01', 'country' => 'cz', 'maxWeight' => '15'],
        ['id' => '7943', 'name' => 'Cífer, Námestie Andreja Hlinku 33', 'street' => 'Námestie Andreja Hlinku 33', 'city' => 'Cífer', 'zip' => '919 43', 'country' => 'sk', 'maxWeight' => '15'],
    ]);
    \App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->refresh(new \App\Models\Dispatching\Shipper());

    return $deliveryNote->refresh();
}

test('packeta sends the delivery to the Packeta point or Z-BOX written in the notes or the address', function (string $countryCode, array $address, array $noteAttributes, int $expectedPoint) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(false);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe($expectedPoint)
        ->and($client->packetAttributes)->not->toHaveKey('carrierPickupPoint')
        ->and($response['modelData']['delivery_type'])->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT)
        ->and($response['modelData']['pickup_point_code'])->toBe((string) $expectedPoint);
})->with([
    'number in brackets'         => ['SK', ['address_line_1' => 'Hronské predmestie 12', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01'], ['shipping_notes' => 'Banská Bystrica [31693], Hronské predmestie 12 - Z-BOX'], 31693],
    'shopify packeta app note'   => ['CZ', ['address_line_1' => 'Vejvanovska 517', 'locality' => 'Zlin', 'postal_code' => '760 01'], ['customer_notes' => 'Výdejní místo Zásilkovny: Z-BOX Zlín, Vejvanovská 1394 (ID: 38321)'], 38321],
    'number in the address'      => ['SK', ['address_line_1' => 'PACKETA ID 7943/ NALE TABAK, Námestie Andreja Hlinku 33', 'locality' => 'Cífer', 'postal_code' => '919 43'], [], 7943],
    'point name and street only' => ['CZ', ['address_line_1' => 'Budovatelská 726', 'locality' => 'Chrast', 'postal_code' => '538 51'], ['shipping_notes' => 'Zásilkovna – Chrast, U Pošty 395'], 14137],
    'full name picks the z-box'  => ['CZ', ['address_line_1' => 'Semice 156', 'locality' => 'Semice', 'postal_code' => '294 21'], ['shipping_notes' => 'Z-BOX Mladá Boleslav, Jana Palacha 1297'], 35338],
    'number alone from staff'    => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => ' Z-BOX 50002 ', 'customer_notes' => 'Z-BOX Tábor, Husova 1'], 50002],
    'shopify pickup point id'    => ['CZ', ['address_line_1' => 'Pavlovská 15', 'locality' => 'Brno', 'postal_code' => '623 00'], ['shipping_notes' => "PickupPointId\n38321"], 38321],
]);

test('packeta refuses a Packeta point it cannot be sure of or that cannot take the parcel', function (string $countryCode, array $address, array $noteAttributes, bool $listLoaded, string $expectedMessage) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    if (!$listLoaded) {
        \Illuminate\Support\Facades\Cache::forget(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY);
    }
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain($expectedMessage)
        ->and($client->packetAttributes)->toBe([]);
})->with([
    'two z-boxes fit the note' => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Z-BOX Tábor, Husova 1'], true, 'more than one Packeta pickup point: 50001'],
    'too heavy for the z-box'  => ['CZ', ['address_line_1' => 'Velká 1', 'locality' => 'Kolín', 'postal_code' => '280 02'], ['shipping_notes' => 'Z-BOX Kolín, Malá 3', 'parcels' => [['weight' => 8, 'dimensions' => [30, 20, 10]]]], true, 'takes at most 5 kg'],
    'point not in the list'    => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Z-BOX Tábor, Nádražní 9'], true, 'cannot find in the Packeta list'],
    'postcode is not a point'  => ['CZ', ['address_line_1' => 'Vltavská 3', 'locality' => 'Praha', 'postal_code' => '155 00'], ['shipping_notes' => 'Z-BOX, 155 00 Praha 5'], true, 'cannot find in the Packeta list'],
    'staff number of another country' => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => 'Z-BOX 38321'], true, 'cannot find in the Packeta list'],
    'pickup point id of another country' => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => "PickupPointId\n38321"], true, 'cannot find in the Packeta list'],
    'point list not loaded'    => ['SK', ['address_line_1' => 'Hronské predmestie 12', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01'], ['shipping_notes' => 'Banská Bystrica [31693] - Z-BOX'], false, 'not loaded yet'],
]);

test('packeta books home delivery when the notes only name Packeta', function (string $countryCode, array $address, array $noteAttributes) {
    $deliveryNote = packetaPickupPointDeliveryNote($this, $countryCode, $address, $noteAttributes);
    $client       = fakePacketaSoapClient(false);
    $action       = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote, new \App\Models\Dispatching\Shipper());

    expect($response['status'])->toBe('success')
        ->and($client->packetAttributes['addressId'])->toBe($action->getAddressIdByCountryCode($countryCode, 1.2))
        ->and($response['modelData'])->not->toHaveKey('pickup_point_code');
})->with([
    'home address is also a point'   => ['CZ', ['address_line_1' => 'Jana Palacha 1297', 'locality' => 'Mladá Boleslav', 'postal_code' => '293 01'], ['shipping_notes' => 'poslat přes Packeta na adresu']],
    'order number next to packeta'   => ['SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Bratislava', 'postal_code' => '811 01'], ['shipping_notes' => 'poslať cez Packeta, order ID 34611']],
    'zasilkovna home delivery'       => ['CZ', ['address_line_1' => 'Husova 8', 'locality' => 'Tábor', 'postal_code' => '390 01'], ['shipping_notes' => 'Doprava: Zásilkovna – doručení na adresu']],
]);

test('the Packeta point list is kept when Packeta sends too few points', function () {
    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test', 'api_key' => 'key'])]);
    \Illuminate\Support\Facades\Cache::put(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY, ['1' => ['id' => '1']]);
    \Illuminate\Support\Facades\Http::fake(['pickup-point.api.packeta.com/*' => \Illuminate\Support\Facades\Http::response([['id' => '2', 'name' => 'Z-BOX X', 'street' => 'X 1', 'city' => 'X', 'country' => 'cz']])]);

    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->refresh(new \App\Models\Dispatching\Shipper()))->toThrow(\RuntimeException::class)
        ->and(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->getPoints())->toBe(['1' => ['id' => '1']]);
});

/**
 * @return array{0: DeliveryNote, 1: \App\Models\Ordering\Order, 2: Shipper, 3: \App\Models\Catalogue\PreferredShipping}
 */
function packetaChoiceOrder(object $testCase, string $pointShipperCode = 'packeta'): array
{
    $deliveryNote = packetaPickupPointDeliveryNote($testCase, 'SK', ['address_line_1' => 'Hlavná 5', 'locality' => 'Banská Bystrica', 'postal_code' => '974 01']);
    $packeta      = Shipper::where('organisation_id', $deliveryNote->organisation_id)->where('api_shipper', 'packeta-sk')->where('status', true)->first()
        ?? StoreShipper::make()->action($testCase->organisation, ['code' => 'PKT'.Str::random(4), 'name' => 'Packeta', 'trade_as' => 'pkt', 'api_shipper' => 'packeta-sk']);
    $ruleShipper  = $pointShipperCode === 'packeta' ? $packeta : StoreShipper::make()->action($testCase->organisation, ['code' => 'DPD'.Str::random(4), 'name' => 'DPD', 'trade_as' => 'dpd']);
    $rule         = \App\Models\Catalogue\PreferredShipping::create([
        'group_id'        => $deliveryNote->group_id,
        'organisation_id' => $deliveryNote->organisation_id,
        'shop_id'         => $deliveryNote->shop_id,
        'shipper_id'      => $ruleShipper->id,
        'trade_scope'     => StoreShipment::make()->tradeScopeForShopType($deliveryNote->shop->type),
        'important'       => true,
    ]);
    $order = $deliveryNote->orders->first();
    $order->forceFill(['delivery_address_id' => $deliveryNote->address_id, 'estimated_weight' => 1000, 'is_shipper_locked' => false, 'data' => ['basket_log' => [['e' => 'add']]]])->saveQuietly();

    return [$deliveryNote, $order->refresh(), $packeta, $rule];
}

test('a Packeta point chosen at checkout locks Packeta and the parcel is booked to it', function () {
    [$deliveryNote, $order, $packeta, $rule] = packetaChoiceOrder($this);
    $choice                                   = \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::make();

    expect($choice->getBasketOption($order))->toMatchArray(['api_key' => 'key', 'country' => 'sk', 'selected' => null, 'error' => null]);

    $order = $choice->handle($order, '31693');
    expect($order->data['packeta_pickup_point'])->toMatchArray(['id' => '31693', 'name' => 'Z-BOX Banská Bystrica, Hronské predmestie 12', 'country' => 'sk'])
        ->and($order->data['basket_log'])->toBe([['e' => 'add']])
        ->and(\App\Actions\Dispatching\Shipment\GetShipmentDeliveryType::make()->resolve($order->data, 'SK', ['Hlavná 5', null], []))
        ->toBe(['delivery_type' => \App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT, 'pickup_point_code' => '31693']);

    $directive = StoreShipment::make()->getShipperDirective($deliveryNote->refresh());
    expect($directive['locked_shipper_id'])->toBe($packeta->id)
        ->and($directive['locked_by'])->toBe('customer')
        ->and($directive['locked_scope'])->toContain('31693');

    foreach ([null => 31693, 'Z-BOX 34611' => 34611] as $staffNote => $expectedPoint) {
        $deliveryNote->update(['shipping_notes' => $staffNote ?: null]);
        $client = fakePacketaSoapClient(false);
        $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
        $action->shouldReceive('soapClient')->andReturn($client);

        $response = $action->handle($deliveryNote->refresh(), $packeta);
        expect($response['status'])->toBe('success')
            ->and($client->packetAttributes['addressId'])->toBe($expectedPoint)
            ->and($response['modelData']['pickup_point_code'])->toBe((string) $expectedPoint);
    }

    expect($choice->handle($order, null)->data)->not->toHaveKey('packeta_pickup_point');
    $rule->delete();
});

test('a Packeta point chosen at checkout is refused when it cannot take the order', function (string $pointShipperCode, string $pointId, int $estimatedWeight, string $expectedMessage) {
    [, $order, , $rule] = packetaChoiceOrder($this, $pointShipperCode);
    $order->forceFill(['estimated_weight' => $estimatedWeight])->saveQuietly();

    expect(fn () => \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::run($order->refresh(), $pointId))
        ->toThrow(\Illuminate\Validation\ValidationException::class, $expectedMessage)
        ->and($order->refresh()->data)->not->toHaveKey('packeta_pickup_point');
    $rule->delete();
})->with([
    'unknown point'               => ['packeta', '99999', 1000, 'was not found'],
    'point in another country'    => ['packeta', '38321', 1000, 'not in the country of the delivery address'],
    'too heavy for the point'     => ['packeta', '60002', 6000, 'takes parcels up to 5 kg'],
    'order goes with another courier' => ['dpd', '31693', 1000, 'not available for this order'],
]);

test('a chosen Packeta point that Packeta no longer lists is refused at booking and the countries rebuild from the list', function () {
    [$deliveryNote, $order, $packeta, $rule] = packetaChoiceOrder($this);
    $order->forceFill(['data' => ['packeta_pickup_point' => ['id' => '77777', 'name' => 'Z-BOX Zvolen, Námestie 1', 'country' => 'sk', 'max_weight' => 15.0]]])->saveQuietly();
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);

    $response = $action->handle($deliveryNote->refresh(), $packeta);
    expect($response['status'])->toBe('fail')
        ->and($response['errorData']['message'])->toContain('no longer lists')
        ->and($client->packetAttributes)->toBe([]);

    \Illuminate\Support\Facades\Cache::forget(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::CACHE_KEY.'-countries');
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint::make()->getCountries())->toContain('sk', 'cz', 'hu');
    $rule->delete();
});

test('the basket blocks checkout when the chosen Packeta point no longer fits the order', function () {
    [, $order, , $rule] = packetaChoiceOrder($this);
    $order              = \App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::run($order, '31693');
    $order->forceFill(['estimated_weight' => 20000])->saveQuietly();

    expect(\App\Actions\Ordering\Order\UpdateOrderPacketaPickupPoint::make()->getBasketOption($order->refresh())['error'])->toContain('takes parcels up to 15 kg');
    $rule->delete();
});

test('packeta sends the customer email when the delivery note has none', function (?string $noteEmail, string $expectedEmail) {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->customer->update(['email' => 'dropshipper@example.com']);
    $deliveryNote->update(['email' => $noteEmail, 'is_cash_on_delivery' => false, 'parcels' => [['weight' => 1, 'dimensions' => [10, 10, 10]]]]);

    config(['app.sandbox.shipper_packeta_access_token' => json_encode(['api_password' => 'test'])]);
    $client = fakePacketaSoapClient(false);
    $action = \Mockery::mock(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::class)->makePartial();
    $action->shouldReceive('soapClient')->andReturn($client);
    $action->shouldReceive('getAddressIdByCountryCode')->andReturn(1);

    $action->handle($deliveryNote->refresh(), new \App\Models\Dispatching\Shipper());

    expect($client->packetAttributes['email'])->toBe($expectedEmail);
})->with([
    'client without email' => [null, 'dropshipper@example.com'],
    'client with email'    => ['client@example.com', 'client@example.com'],
]);

test('packeta reads the InPost parcel locker code from a Polish address', function (string $countryCode, float $weight, array $lines, ?string $expected, array $notes = []) {
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiPacketaShipping::make()->getParcelLockerCode($countryCode, $weight, $lines, $notes))->toBe($expected);
})->with([
    'bare code as note'         => ['PL', 1, [null, 'Rataja 17A', null], 'OLS10BAPP', [null, 'OLS10BAPP']],
    'bare code as address line' => ['PL', 1, ['ABC12', 'Rataja 17A', null], null],
    'bare code among other text' => ['PL', 1, [null, 'Rataja 17A', null], null, ['code OLS10BAPP thanks']],
    'bare code other country'   => ['EE', 1, [null, 'Rataja 17A', null], null, ['OLS10BAPP']],
    'bare paczkopunkt code'     => ['PL', 1, [null, 'Rataja 17A', null], null, ['POP-KRA405']],
    'bare carrier name'         => ['PL', 1, [null, 'Rataja 17A', null], null, ['DHL24']],
    'bare order reference'      => ['PL', 1, [null, 'Rataja 17A', null], null, ['ABC123']],
    'address locker beats note' => ['PL', 1, [null, 'Paczkomat WAW01M', null], 'WAW01M', ['KRA22N']],
    'locker in line 1'          => ['PL', 1.6, [null, 'Parcel Locker Paczkomat InPost BYD21N', 'Toruńska 30'], 'BYD21N'],
    'locker in company'         => ['PL', 1, ['Paczkomat SWD02N', 'Dworcowa 7', null], 'SWD02N'],
    'locker in braces'          => ['PL', 1, [null, 'Elzanowo 10B', null, "'Send as InPost:{VEL01M}'"], 'VEL01M'],
    'four letter locker'        => ['PL', 1, [null, 'Parcel Locker Paczkomaty InPost KRZK01M', 'Główna b/n'], 'KRZK01M'],
    'four letter in braces'     => ['PL', 1, [null, 'Stara Wieś 10A', null, "'Send as InPost:{GOMQ01BAPP}'"], 'GOMQ01BAPP'],
    'locker with long suffix'   => ['PL', 1, ['InPost XIU01BAPP', 'Paczkomat XIU01BAPP', ''], 'XIU01BAPP'],
    'locker word misspelt'      => ['PL', 1, [null, 'Paczlkomat InPost POZ98M', 'Kargowska 7'], 'POZ98M'],
    'paczkopunkt not a locker'  => ['PL', 1, [null, 'Józefitów 21', null, "'Send as InPost:{POP-KRA405}'"], null],
    'zabka pick up point'       => ['PL', 1, [null, 'Pick Up Point Sklep Żabka 802666', 'Moniuszki 126'], null],
    'home address'              => ['PL', 1, [null, 'ul. Dąbrowskiego 14', null], null],
    'locker word without code'  => ['PL', 1, [null, 'Paczkomat przy Biedronce', null], null],
    'too heavy for a locker'    => ['PL', 15, [null, 'Paczkomat BYD21N', null], null],
    'other country'             => ['EE', 1, [null, 'Parcel locker ABC12D', null], null],
]);

test('delete shipment action', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'DS'.Str::random(4), 'name' => 'Ds', 'trade_as' => 'ds']);
    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'T'.Str::random(4)]);

    \App\Actions\Dispatching\Shipment\DeleteShipment::run($shipment);

    expect(Shipment::find($shipment->id))->toBeNull()
        ->and($deliveryNote->shipments()->count())->toBe(0);
});

test('a shipment records whether it goes home or to a pickup point', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'DT'.Str::random(4), 'name' => 'Dt', 'trade_as' => 'dt']);

    $homeShipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'H'.Str::random(6)]);
    \App\Actions\Dispatching\Shipment\DeleteShipment::run($homeShipment);

    $deliveryNote->orders->first()->update(['data' => ['ebay_order' => ['fulfillmentStartInstructions' => [['fulfillmentInstructionsType' => 'PREPARE_FOR_PICKUP']]]]]);
    $pickupShipment = StoreShipment::make()->action($deliveryNote->refresh(), $shipper, ['tracking' => 'P'.Str::random(6)]);

    expect($homeShipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::HOME)
        ->and($pickupShipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::PICKUP_POINT);
});

test('repair fills the delivery type of shipments made before it was recorded', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $deliveryNote->shop->update(['type' => \App\Enums\Catalogue\Shop\ShopTypeEnum::DROPSHIPPING]);
    $shipper  = StoreShipper::make()->action($this->organisation, ['code' => 'DR'.Str::random(4), 'name' => 'Dr', 'trade_as' => 'dr']);
    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'R'.Str::random(6)]);
    $shipment->update(['delivery_type' => null]);

    \App\Actions\Dispatching\Shipment\RepairShipmentDeliveryType::run(true);
    expect($shipment->refresh()->delivery_type)->toBeNull();

    \App\Actions\Dispatching\Shipment\RepairShipmentDeliveryType::run();
    expect($shipment->refresh()->delivery_type)->toBe(\App\Enums\Dispatching\Shipment\ShipmentDeliveryTypeEnum::HOME);
});

test('carrier api apc-gb success', function () {
    Config::set('app.sandbox.shipper_apc_token', 'test-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => '2026111304810790209288',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => [
                        'NumberOfPieces' => 2,
                        'Items'          => ['Item' => [['TrackingNumber' => '2026111304810790209288001'], ['TrackingNumber' => '2026111304810790209288002']]],
                    ],
                ],
            ],
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'apc-gb');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class)
        ->and($shipment->tracking)->toBe('2026111304810790209288')
        ->and($shipment->trackings)->toBe(['2026111304810790209288'])
        ->and($shipment->number_parcels)->toBe(2);
});

test('carrier api apc-gb answering without JSON fails the booking with a message', function () {
    Config::set('app.sandbox.shipper_apc_token', 'test-token');
    \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 200)]);

    $result = \App\Actions\Dispatching\Shipment\ApiCalls\CallApiApcGbShipping::run(deliveryNoteForShipping($this), apiShipper($this, 'apc-gb'));

    expect($result['status'])->toBe('fail')
        ->and($result['errorData']['message'])->toBe('shipping request failed');
});

test('each apc-gb shipper books with its own account login in production', function () {
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => 'WB1',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => ['NumberOfPieces' => 1],
                ],
            ],
        ], 200),
    ]);

    $awShipper = apiShipper($this, 'apc-gb');
    $awShipper->update(['settings' => ['access_token' => 'aw-token']]);
    $fulfilmentShipper = apiShipper($this, 'apc-gb');
    $fulfilmentShipper->update(['settings' => ['access_token' => 'fulfilment-token']]);

    app()->detectEnvironment(fn () => 'production');
    try {
        StoreShipment::make()->action(deliveryNoteForShipping($this), $awShipper->refresh(), []);
        StoreShipment::make()->action(deliveryNoteForShipping($this), $fulfilmentShipper->refresh(), []);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    $tokensSent = \Illuminate\Support\Facades\Http::recorded()
        ->filter(fn ($pair) => $pair[0]->method() === 'POST')
        ->map(fn ($pair) => $pair[0]->header('remote-user')[0])
        ->values()
        ->all();

    expect($tokensSent)->toBe(['Basic aw-token', 'Basic fulfilment-token']);
});

test('a shipper kept for fulfilment shops is not offered to, nor books for, other shops, HELP-5195', function () {
    $fulfilmentOnly = apiShipper($this, 'apc-gb');
    UpdateShipper::make()->action($fulfilmentOnly, ['shop_types' => ['fulfilment']]);
    $everyShop = apiShipper($this, 'apc-gb');

    $deliveryNote = deliveryNoteForShipping($this);
    expect($deliveryNote->shop->type)->not->toBe(\App\Enums\Catalogue\Shop\ShopTypeEnum::FULFILMENT)
        ->and($fulfilmentOnly->refresh()->settings['shop_types'])->toBe(['fulfilment'])
        ->and(Shipper::servingShopType($deliveryNote->shop->type)->pluck('id')->all())->toContain($everyShop->id)->not->toContain($fulfilmentOnly->id)
        ->and(Shipper::servingShopType(\App\Enums\Catalogue\Shop\ShopTypeEnum::FULFILMENT)->pluck('id')->all())->toContain($everyShop->id, $fulfilmentOnly->id)
        ->and(fn () => StoreShipment::make()->action($deliveryNote, $fulfilmentOnly, []))->toThrow(\Illuminate\Validation\ValidationException::class, 'is not used for');

    UpdateShipper::make()->action($fulfilmentOnly, ['shop_types' => []]);
    expect($fulfilmentOnly->refresh()->servesShopType($deliveryNote->shop->type))->toBeTrue();
});

test('an apc-gb shipper with safe place on asks APC to leave every parcel in a safe place, HELP-5275', function () {
    Config::set('app.sandbox.shipper_apc_token', 'test-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'Orders' => [
                'Messages' => ['Code' => 'SUCCESS'],
                'Order'    => [
                    'OrderNumber'     => 'APC123',
                    'WayBill'         => 'WB1',
                    'Label'           => ['Content' => base64_encode('label')],
                    'ShipmentDetails' => ['NumberOfPieces' => 1],
                ],
            ],
        ], 200),
    ]);

    $safePlaceShipper = apiShipper($this, 'apc-gb');
    UpdateShipper::make()->action($safePlaceShipper, ['shop_types' => ['fulfilment'], 'safe_place' => true]);
    $plainShipper = apiShipper($this, 'apc-gb');

    expect($safePlaceShipper->refresh()->settings)->toMatchArray(['shop_types' => ['fulfilment'], 'safe_place' => true])
        ->and($plainShipper->allowsSafePlace())->toBeFalse();

    $safePlaceShipper->update(['settings' => ['safe_place' => true]]);
    StoreShipment::make()->action(deliveryNoteForShipping($this), $safePlaceShipper->refresh(), []);
    StoreShipment::make()->action(deliveryNoteForShipping($this), $plainShipper, []);

    $deliveriesSent = \Illuminate\Support\Facades\Http::recorded()
        ->filter(fn ($pair) => $pair[0]->method() === 'POST')
        ->map(fn ($pair) => $pair[0]->data()['Orders']['Order']['Delivery'])
        ->values();

    expect($deliveriesSent[0]['Safeplace'])->toBe('Allowed')
        ->and($deliveriesSent[1])->not->toHaveKey('Safeplace');

    UpdateShipper::make()->action($safePlaceShipper, ['safe_place' => false]);
    expect($safePlaceShipper->refresh()->allowsSafePlace())->toBeFalse();
});

function royalMailShipperForTest($ctx): \App\Models\Dispatching\Shipper
{
    Config::set('app.sandbox.shipper_royal_mail_token', 'test-token');
    $shipper = apiShipper($ctx, 'royal-mail-gb');
    $shipper->update(['settings' => ['service_code' => 'TPN24']]);

    return $shipper->refresh();
}

function royalMailDeliveryNoteForTest($ctx): DeliveryNote
{
    $deliveryNote = deliveryNoteForShipping($ctx);
    $deliveryNote->deliveryAddress?->update(['country_code' => 'GB', 'country_id' => \App\Models\Helpers\Country::where('code', 'GB')->value('id')]);

    return $deliveryNote->refresh();
}

test('carrier api royal-mail-gb creates the click and drop order, prints its label and keeps the package tracking', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders/987/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200, ['Content-Type' => 'application/pdf']),
        'api.parcel.royalmail.com/api/v1/orders/987'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 987, 'trackingNumber' => 'RM123456785GB', 'packages' => [['packageNumber' => 1, 'trackingNumber' => 'RM123456785GB']]]], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['successCount' => 1, 'errorsCount' => 0, 'createdOrders' => [['orderIdentifier' => 987, 'createdOn' => now()->toIso8601String()]], 'failedOrders' => []], 200),
    ]);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect($shipment->tracking)->toBe('RM123456785GB')
        ->and($shipment->trackings)->toBe(['RM123456785GB'])
        ->and(base64_decode($shipment->label))->toBe('%PDF-1.4 label');

    \Illuminate\Support\Facades\Http::assertSentCount(4);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/orders/987/label?documentType=postageLabel&includeReturnsLabel=false'));
    \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($deliveryNote) {
        return $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['items'][0]['orderReference'] === $deliveryNote->reference.' #d'.$deliveryNote->id
            && $request['items'][0]['postageDetails']['serviceCode'] === 'TPN24'
            && $request['items'][0]['packages'][0] === ['weightInGrams' => 2000, 'packageFormatIdentifier' => 'parcel', 'dimensions' => ['depthInMms' => 100, 'widthInMms' => 200, 'heightInMms' => 300]];
    });
});

test('carrier api royal-mail-gb deletes an unprinted click and drop order left for the note and creates it afresh', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $reference    = $deliveryNote->reference.' #d'.$deliveryNote->id;

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 444, 'orderReference' => $reference]], 200),
        'api.parcel.royalmail.com/api/v1/orders/444'        => \Illuminate\Support\Facades\Http::response(['deletedOrders' => [['orderIdentifier' => 444]]], 200),
        'api.parcel.royalmail.com/api/v1/orders/445/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200),
        'api.parcel.royalmail.com/api/v1/orders/445'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 445, 'trackingNumber' => 'RM1GB']], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 445]], 'failedOrders' => []], 200),
    ]);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect($shipment->tracking)->toBe('RM1GB');
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/444'));
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/445'));
});

test('carrier api royal-mail-gb refuses when a label for the note was already printed in click and drop, and never deletes it', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*' => \Illuminate\Support\Facades\Http::response([
            ['orderIdentifier' => 443, 'orderReference' => 'someone else'],
            ['orderIdentifier' => 444, 'orderReference' => $deliveryNote->reference.' #d'.$deliveryNote->id, 'printedOn' => now()->toIso8601String()],
        ], 200),
    ]);

    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'label already exists for this in click & drop (order 444)');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => in_array($request->method(), ['DELETE', 'POST']));
});

test('carrier api royal-mail-gb never deletes the click and drop order of a shipment the note still has, even when royal mail shows it unprinted', function () {
    $shipper      = royalMailShipperForTest($this);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $reference    = $deliveryNote->reference.' #d'.$deliveryNote->id;

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'       => \Illuminate\Support\Facades\Http::sequence()->push([], 404)->push([['orderIdentifier' => 446, 'orderReference' => $reference]], 200),
        'api.parcel.royalmail.com/api/v1/orders/446/label*' => \Illuminate\Support\Facades\Http::response('%PDF-1.4 label', 200),
        'api.parcel.royalmail.com/api/v1/orders/446'        => \Illuminate\Support\Facades\Http::response([['orderIdentifier' => 446, 'trackingNumber' => 'RM2GB']], 200),
        'api.parcel.royalmail.com/api/v1/orders'            => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 446]], 'failedOrders' => []], 200),
    ]);

    StoreShipment::make()->action($deliveryNote, $shipper, []);

    expect(fn () => StoreShipment::make()->action($deliveryNote->refresh(), $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'royal mail label already exists for this in click & drop (order 446)');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
});

test('carrier api royal-mail-gb refuses before calling royal mail', function (array $settings, array $parcels, string $countryCode, string $message) {
    $shipper = royalMailShipperForTest($this);
    $shipper->update(['settings' => $settings]);
    $deliveryNote = royalMailDeliveryNoteForTest($this);
    $deliveryNote->update(['parcels' => $parcels]);
    $deliveryNote->deliveryAddress?->update(['country_code' => $countryCode]);
    \Illuminate\Support\Facades\Http::fake();

    try {
        StoreShipment::make()->action($deliveryNote->refresh(), $shipper->refresh(), []);
        $this->fail('Royal Mail shipment was not refused');
    } catch (\Illuminate\Validation\ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['message'])
            ->and($e->errors()['message'])->toHaveCount(1)
            ->and($e->errors()['message'][0])->toContain($message);
    }
    \Illuminate\Support\Facades\Http::assertNothingSent();
})->with([
    'no service code' => [[], [['weight' => 2]], 'GB', 'service code is not set'],
    'no parcels'      => [['service_code' => 'TPN24'], [], 'GB', 'add the parcels'],
    'over 30 kg'      => [['service_code' => 'TPN24'], [['weight' => 31]], 'GB', 'up to 30 kg'],
    'outside the uk'  => [['service_code' => 'TPN24'], [['weight' => 2]], 'FR', 'uk addresses only'],
]);

test('carrier api royal-mail-gb shows the errors of an order royal mail rejects', function () {
    $shipper = royalMailShipperForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*' => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders'      => \Illuminate\Support\Facades\Http::response(['successCount' => 0, 'errorsCount' => 1, 'createdOrders' => [], 'failedOrders' => [['errors' => [['errorCode' => 1, 'errorMessage' => 'Postcode is invalid']]]]], 200),
    ]);

    expect(fn () => StoreShipment::make()->action(royalMailDeliveryNoteForTest($this), $shipper, []))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'postcode is invalid');
});

test('carrier api royal-mail-gb deletes the click and drop order when the label or its tracking does not come back', function (string $labelUrlResponse, bool $labelThrows, bool $orderInfoFails) {
    $shipper = royalMailShipperForTest($this);

    \Illuminate\Support\Facades\Http::fake([
        'api.parcel.royalmail.com/api/v1/orders/%22*'      => \Illuminate\Support\Facades\Http::response([], 404),
        'api.parcel.royalmail.com/api/v1/orders/55/label*' => $labelThrows
            ? fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out')
            : \Illuminate\Support\Facades\Http::response($labelUrlResponse, $labelUrlResponse === '' ? 403 : 200),
        'api.parcel.royalmail.com/api/v1/orders/55'        => fn ($request) => $request->method() === 'DELETE'
            ? \Illuminate\Support\Facades\Http::response(['deletedOrders' => [['orderIdentifier' => 55]]], 200)
            : \Illuminate\Support\Facades\Http::response([], $orderInfoFails ? 500 : 200),
        'api.parcel.royalmail.com/api/v1/orders'           => \Illuminate\Support\Facades\Http::response(['createdOrders' => [['orderIdentifier' => 55]], 'failedOrders' => []], 200),
    ]);

    $deliveryNote = royalMailDeliveryNoteForTest($this);
    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))->toThrow(\Illuminate\Validation\ValidationException::class)
        ->and($deliveryNote->shipments()->count())->toBe(0);

    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/orders/55'));
})->with([
    'not an oba account'    => ['', false, false],
    'label times out'       => ['', true, false],
    'tracking lookup fails' => ['%PDF-1.4 label', false, true],
]);

test('carrier api dpd-sk success', function () {
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'result' => ['result' => [[
                'success' => true,
                'mpsid'   => 'TRACK1234567890',
                'label'   => 'https://label.example/x.pdf',
            ]]],
        ], 200),
    ]);

    $shipper = apiShipper($this, 'dpd-sk');
    $shipper->update(['settings' => ['apiKey' => 'k', 'username' => 'u']]);
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper->refresh(), []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api itd success', function () {
    Config::set('app.sandbox.shipper_itd_token', 'itd-token');
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'data' => [
                'status'         => 'COMPLETE',
                'combinedPdfUrl' => 'https://itd.example/label.pdf',
                'shipments'      => [
                    ['packages' => [
                        ['trackingCode' => 'ITD1', 'trackingUrl' => 'https://t/1', 'labelUrl' => 'https://l/1'],
                    ]],
                ],
            ],
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'itd');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api dpd-gb success', function () {
    Config::set('app.sandbox.shipper_dpd_gb_token', json_encode(['user', 'pass', '1234']));
    \Illuminate\Support\Facades\Http::fake([
        '*' => \Illuminate\Support\Facades\Http::response([
            'data'  => [
                'geoSession'        => 'geo-session',
                'shipmentId'        => 'SHIP1',
                'consignmentDetail' => [
                    ['consignmentNumber' => 'DPDGB1'],
                ],
                'services'          => [],
                'label'             => base64_encode('label'),
            ],
            'error' => null,
        ], 200),
    ]);

    $shipper      = apiShipper($this, 'dpd-gb');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class);
});

test('carrier api ctt-es success', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*' => \Illuminate\Support\Facades\Http::response([
            'shipping_data' => ['shipping_code' => 'CTT1', 'label' => base64_encode('l')],
        ], 201),
    ]);

    $shipper      = apiShipper($this, 'ctt-es');
    $deliveryNote = deliveryNoteForShipping($this);

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment)->toBeInstanceOf(Shipment::class)
        ->and($shipment->tracking_urls)->toBe(['https://www.cttexpress.com/localizador-de-envios/?sc=CTT1']);

    $shipment->update(['tracking_urls' => []]);
    $shipment = $shipment->fresh();
    expect($shipment->getRawOriginal('tracking_urls'))->toBe('[]')
        ->and(\App\Http\Resources\Dispatching\RetinaShipmentsResource::make($shipment)->resolve()['formatted_tracking_urls'])
        ->toBe([['url' => 'https://www.cttexpress.com/localizador-de-envios/?sc=CTT1', 'tracking' => 'CTT1']]);

    $shipper->update(['api_shipper' => null]);
    expect($shipment->fresh()->tracking_urls)->toBe([]);
    $shipper->update(['api_shipper' => 'ctt-es']);

    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/manifest/v2.0/shippings')
        && $request['shipping_type_code'] === (in_array($request['recipient_country_code'], ['ES', 'PT'], true) ? 'C24' : 'CIES'));
});

test('ctt-es books spain and portugal as CTT 24h and every other country as CTT Internacional Economy', function (?string $countryCode, string $shippingTypeCode) {
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\CallApiCttEsShipping::make()->getShippingTypeCode($countryCode))->toBe($shippingTypeCode);
})->with([
    ['ES', 'C24'],
    ['PT', 'C24'],
    ['FR', 'CIES'],
    ['DE', 'CIES'],
    ['IT', 'CIES'],
]);

test('carrier api vigo books the pallet and stores the url-decoded pdf label, cancelling the booking when no label comes back', function (bool $labelComes) {
    Config::set('app.sandbox.shipper_vigo_token', json_encode(['api_key' => 'k', 'service' => 'ND', 'unit_code' => 'K', 'item_type' => 'FULL']));
    $pdf = '%PDF-1.4 pallet label xx'.chr(0xFB).chr(0xEF).chr(0xBE);
    \Illuminate\Support\Facades\Http::fake([
        'api-uat.vigocloud.com/api/v1/consignments/0015551234567/labels*' => \Illuminate\Support\Facades\Http::response($labelComes
            ? ['Success' => true, 'TrackingCode' => '0015551234567', 'Errors' => [], 'Document' => base64_encode($pdf)]
            : ['Success' => false, 'Errors' => [['Type' => 'DESIGN', 'Description' => 'There is no label design configured']], 'Document' => null], $labelComes ? 200 : 400),
        'api-uat.vigocloud.com/api/v1/consignments/0015551234567*'        => \Illuminate\Support\Facades\Http::response(['Success' => true], 200),
        'api-uat.vigocloud.com/api/v1/consignments*'                      => \Illuminate\Support\Facades\Http::response(['Success' => true, 'TrackingCode' => '0015551234567', 'ConsignmentNumber' => 'A123456', 'Warnings' => []], 200),
    ]);

    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = apiShipper($this, 'vigo');

    if (!$labelComes) {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'There is no label design configured')
            ->and($deliveryNote->shipments()->count())->toBe(0);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), '/consignments/0015551234567?code=k'));

        return;
    }

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment->tracking)->toBe('0015551234567')
        ->and(base64_decode($shipment->label))->toBe($pdf)
        ->and($shipment->number_parcels)->toBe(1);
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request['GoodsDefinition']['Items'][0] === ['ItemType' => 'FULL', 'Quantity' => 1]
        && $request['ServiceDefinition']['Service'] === 'ND');
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
})->with(['label comes back' => [true], 'no label design' => [false]]);

test('carrier api dx books the consignment with a session key and stores its pdf label, deleting the booking when no label comes back', function (string $case) {
    Config::set('app.sandbox.shipper_dx_token', json_encode(['account' => 'ACC1', 'depot' => 'XX', 'password' => 'p', 'service' => 'ON']));
    $pdf = '%PDF-1.4 dx label';
    \Illuminate\Support\Facades\Http::fake([
        'uat.dxfreight.co.uk/*/GetSessionKey'     => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'SessionKey' => 'e28acbfb-cc99-495f-a8d1-c1050b125d43'], 200),
        'uat.dxfreight.co.uk/*/AddConsignment'    => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => 'Success', 'ConsignmentNumber' => 'L2861391', 'RoutingStream' => 'F', 'TrackingNumbers' => [['TrackingNumber' => 'L28613910001']]], 200),
        'uat.dxfreight.co.uk/*/GetLabels'         => match ($case) {
            'label comes back' => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => null, 'label' => base64_encode($pdf)], 200),
            'label times out'  => fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'),
            default            => \Illuminate\Support\Facades\Http::response(['Status' => 2, 'StatusMessage' => 'No labels found', 'label' => null], 200),
        },
        'uat.dxfreight.co.uk/*/DeleteConsignment' => \Illuminate\Support\Facades\Http::response(['Status' => 0, 'StatusMessage' => 'Consignment Deleted'], 200),
    ]);

    $deliveryNote = royalMailDeliveryNoteForTest($this);
    if ($case === 'abroad') {
        $deliveryNote->deliveryAddress->update(['country_code' => 'FR', 'country_id' => \App\Models\Helpers\Country::where('code', 'FR')->value('id')]);
    }
    $deliveryNote->update(['phone' => '+44 7000 000000']);
    $shipper = apiShipper($this, 'dx');

    if ($case === 'abroad') {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'DX only delivers within Great Britain');
        \Illuminate\Support\Facades\Http::assertNothingSent();

        return;
    }

    if ($case !== 'label comes back') {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, []))
            ->toThrow(\Illuminate\Validation\ValidationException::class, $case === 'no label' ? 'No labels found' : 'the booking was cancelled')
            ->and($deliveryNote->shipments()->count())->toBe(0);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/DeleteConsignment') && $request['ConsignmentNumber'] === 'L2861391');

        return;
    }

    $shipment = StoreShipment::make()->action($deliveryNote, $shipper, []);
    expect($shipment->tracking)->toBe('L2861391')
        ->and(base64_decode($shipment->label))->toBe($pdf);
    \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/AddConsignment')
        && $request->header('AuthHeader')[0] === '<AuthHeader><SessionKey>e28acbfb-cc99-495f-a8d1-c1050b125d43</SessionKey></AuthHeader>'
        && $request['DXAccountNumber'] === 'ACC1'
        && $request['ServiceCode'] === 'ON'
        && $request['DeliveryPhoneNumber'] === '447000000000'
        && $request['Contents'][0]['ContentDescription'] === 'CartonKG'
        && preg_match('/^[a-zA-Z0-9.\-\\\\\/@ _\'&,()]*$/', $request['DeliveryName']) === 1);
    \Illuminate\Support\Facades\Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/DeleteConsignment'));
})->with(['label comes back', 'no label', 'label times out', 'abroad']);

test('carrier api failure branches', function () {
    Config::set('app.sandbox.shipper_apc_token', 'x');
    Config::set('app.sandbox.shipper_itd_token', 'x');
    Config::set('app.sandbox.shipper_dpd_gb_token', json_encode(['u', 'p', 'a']));

    $carriers = [
        'apc-gb' => ['Orders' => ['Messages' => ['Code' => 'FAIL'], 'Order' => ['Messages' => ['ErrorFields' => ['ErrorField' => [['FieldName' => 'Delivery PostalCode', 'ErrorMessage' => 'bad']]]]]]],
        'dpd-sk' => ['error' => ['message' => 'Invalid ZIP code'], 'result' => ['result' => [['success' => false, 'messages' => ['bad']]]]],
        'itd'    => ['data' => ['status' => 'FAILED'], 'errors' => ['data' => [['errors' => ['consignment' => [], 'packages' => []]]]]],
        'dpd-gb' => ['data' => ['geoSession' => 'g'], 'error' => ['errorMessage' => 'bad']],
    ];

    $outcomes = [];
    foreach ($carriers as $api => $response) {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response($response, 200)]);
        $shipper = apiShipper($this, $api);
        if ($api === 'dpd-sk') {
            $shipper->update(['settings' => ['apiKey' => 'k', 'username' => 'u']]);
        }
        $deliveryNote = deliveryNoteForShipping($this);
        try {
            $shipment          = StoreShipment::make()->action($deliveryNote, $shipper->refresh(), []);
            $outcomes[$api]    = $shipment->tracking;
        } catch (\Throwable $e) {
            $outcomes[$api] = 'rejected';
        }
    }

    // Every carrier's failure branch ran to a definite outcome, and none produced a real tracking number.
    expect($outcomes)->toHaveKeys(['apc-gb', 'dpd-sk', 'itd', 'dpd-gb']);
    foreach ($outcomes as $tracking) {
        expect((string) $tracking)->not->toMatch('/^(TRK|ITD|DPD|APC|CTT)/');
    }
});

test('a second label cannot be created for a delivery note while one is in progress (HELP-1766)', function () {
    [$deliveryNote] = handlingDeliveryNoteWithPicking($this);
    $shipper = StoreShipper::make()->action($this->organisation, ['code' => 'SH'.Str::random(4), 'name' => 'Sh', 'trade_as' => 'sh']);

    $lock = \Illuminate\Support\Facades\Cache::lock('store_shipment_DeliveryNote_'.$deliveryNote->id, 120);
    $lock->get();

    expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    $lock->release();

    StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => 'TRK'.Str::random(4)]);
    expect($deliveryNote->refresh()->shipments()->count())->toBe(1);
});

test('web add shipment refuses a shipper id beyond the shippers id range (INI-292)', function () {
    $deliveryNote = deliveryNoteForShipping($this);

    post(route('grp.models.delivery_note.shipment.store', $deliveryNote->id), ['shipper_id' => 40000])
        ->assertSessionHasErrors('shipper_id');
});

test('ctt-es tracking asks each parcel and marks the shipment delivered only when every parcel is "Entregado"', function () {
    $this->freezeSecond();
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Cache::flush();
    $history = fn (string $description, string $date) => \Illuminate\Support\Facades\Http::response(['data' => ['shipping_history' => ['events' => [
        ['code' => '0000', 'description' => 'Manifestado', 'type' => 'STATUS', 'event_date' => '2026-12-01T09:00:00.000+00:00'],
        ['code' => '9999', 'description' => $description, 'type' => 'STATUS', 'event_date' => $date],
    ]]]], 200);
    $parcelTwo = 'En reparto';
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token'                        => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*/item-history-api/history/CTT9001*'  => fn () => $history('Entregado', now()->subHours(3)->toIso8601String()),
        '*/item-history-api/history/CTT9002*'  => function () use (&$parcelTwo, $history) {
            return $history($parcelTwo, now()->subHours(2)->toIso8601String());
        },
        '*/item-history-api/history/CTT8*'     => fn () => $history('No entregado', now()->subHour()->toIso8601String()),
        '*/item-history-api/history/CTT7*'     => \Illuminate\Support\Facades\Http::response(['error' => 'forbidden'], 403),
        '*' => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT9', 'label' => base64_encode('l')]], 201),
    ]);

    $shipment = StoreShipment::make()->action(deliveryNoteForShipping($this), apiShipper($this, 'ctt-es'), []);
    $shipment->update(['tracking' => 'CTT9', 'trackings' => ['CTT9'], 'number_parcels' => 2]);

    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->toBeNull()
        ->and($shipment->carrier_status)->toBe('Entregado, En reparto')
        ->and($shipment->tracked_at)->not->toBeNull();

    $parcelTwo = 'Entregado';
    $shipment  = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at->timestamp)->toBe(now()->subHours(2)->timestamp)
        ->and($shipment->carrier_status)->toBe('Entregado');

    $shipment->update(['tracking' => 'CTT8', 'trackings' => ['CTT8'], 'number_parcels' => 1, 'delivered_at' => null]);
    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->toBeNull()
        ->and($shipment->carrier_status)->toBe('No entregado');

    $shipment->update(['tracking' => 'CTT7', 'trackings' => ['CTT7']]);
    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh()))
        ->toThrow(\RuntimeException::class, 'CTT Spain tracking refused: HTTP 403');
});

test('ctt-es tracking waits out too many requests and asks again, and stops only when CTT keeps refusing', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Cache::flush();
    \Illuminate\Support\Sleep::fake();
    $delivered = \Illuminate\Support\Facades\Http::response(['data' => ['shipping_history' => ['events' => [
        ['code' => '2310', 'description' => 'Entregado', 'type' => 'STATUS', 'event_date' => now()->subHour()->toIso8601String()],
    ]]]], 200);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token'                       => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*/item-history-api/history/CTT6*'    => \Illuminate\Support\Facades\Http::sequence()
            ->push(['error' => 'too many'], 429, ['Retry-After' => '5'])
            ->push(['error' => 'too many'], 429)
            ->pushResponse($delivered),
        '*/item-history-api/history/CTT5*'    => \Illuminate\Support\Facades\Http::response(['error' => 'too many'], 429),
        '*' => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT6', 'label' => base64_encode('l')]], 201),
    ]);

    $shipment = StoreShipment::make()->action(deliveryNoteForShipping($this), apiShipper($this, 'ctt-es'), []);
    $shipment->update(['tracking' => 'CTT6', 'trackings' => ['CTT6'], 'number_parcels' => 1]);

    $shipment = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh());
    expect($shipment->delivered_at)->not->toBeNull()
        ->and($shipment->carrier_status)->toBe('Entregado');
    \Illuminate\Support\Sleep::assertSequence([
        \Illuminate\Support\Sleep::for(5)->seconds(),
        \Illuminate\Support\Sleep::for(30)->seconds(),
    ]);

    $shipment->update(['tracking' => 'CTT5', 'trackings' => ['CTT5'], 'delivered_at' => null]);
    expect(fn () => \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::run($shipment->fresh()))
        ->toThrow(\RuntimeException::class, 'CTT Spain tracking refused: HTTP 429');
    \Illuminate\Support\Sleep::assertSleptTimes(2 + \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipment::RATE_LIMIT_RETRIES);
});

test('ctt-es tracking asks about last week\'s shipments first, never asked before longest ago asked, so a run cut short is carried on by the next', function () {
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*'             => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT4', 'label' => base64_encode('l')]], 201),
    ]);
    $shipper = apiShipper($this, 'ctt-es');
    $shipper->update(['settings' => array_merge($shipper->settings ?? [], ['client_id' => 'cid'])]);
    $ship    = fn (array $data) => tap(StoreShipment::make()->action(deliveryNoteForShipping($this), $shipper, []))->update($data);

    $old              = $ship(['created_at' => now()->subDays(10), 'tracked_at' => null]);
    $recentAskedLong  = $ship(['created_at' => now()->subDays(3), 'tracked_at' => now()->subHours(5)]);
    $recentNeverAsked = $ship(['created_at' => now()->subDays(2), 'tracked_at' => null]);
    $recentAskedNow   = $ship(['created_at' => now()->subDays(1), 'tracked_at' => now()->subMinutes(10)]);
    $newestNeverAsked = $ship(['created_at' => now()->subHour(), 'tracked_at' => null]);
    $delivered        = $ship(['created_at' => now()->subHour(), 'delivered_at' => now()]);

    $mine = [$old->id, $recentAskedLong->id, $recentNeverAsked->id, $recentAskedNow->id, $newestNeverAsked->id, $delivered->id];
    expect(\App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipments::make()->queue()->intersect($mine)->values()->all())
        ->toBe([$newestNeverAsked->id, $recentNeverAsked->id, $recentAskedLong->id, $recentAskedNow->id, $old->id]);
});

test('a ctt-es run ended by the hourly request limit is reported only when ctt answered nothing, any other refusal always', function (int $status, int $answered, int $reports) {
    $checked = $answered;
    Config::set('app.sandbox.shipper_ctt_token', [
        'client_id'          => 'cid',
        'client_secret'      => 'secret',
        'grant_type'         => 'client_credentials',
        'scope'              => 'all',
        'client_center_code' => 'CC',
    ]);
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Http::fake([
        '*oauth2/token'           => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
        '*/item-history-api/*'    => function () use (&$answered, $status) {
            return \Illuminate\Support\Facades\Http::response([], $answered-- > 0 ? 200 : $status);
        },
        '*'                       => \Illuminate\Support\Facades\Http::response(['shipping_data' => ['shipping_code' => 'CTT8', 'label' => base64_encode('l')]], 201),
    ]);
    $shipper = apiShipper($this, 'ctt-es');
    $shipper->update(['settings' => array_merge($shipper->settings ?? [], ['client_id' => 'cid', 'client_secret' => 'secret', 'grant_type' => 'client_credentials', 'scope' => 'all', 'client_center_code' => 'CC'])]);
    foreach (range(1, 2) as $number) {
        StoreShipment::make()->action(deliveryNoteForShipping($this), $shipper, [])->update(['number_parcels' => 1, 'tracked_at' => null]);
    }

    \Sentry\Laravel\Facade::spy();
    app()->detectEnvironment(fn () => 'production');

    try {
        $stats = \App\Actions\Dispatching\Shipment\ApiCalls\TrackCttEsShipments::make()->handle();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect($stats['checked'])->toBe($checked);
    $reports ? \Sentry\Laravel\Facade::shouldHaveReceived('captureMessage')->once() : \Sentry\Laravel\Facade::shouldNotHaveReceived('captureMessage');
})->with([
    'limit after one answer'  => [429, 1, 0],
    'limit at once'           => [429, 0, 1],
    'refused after an answer' => [403, 1, 1],
]);

function dispatchedNoteWithTracking($ctx, string $tracking): DeliveryNote
{
    [$deliveryNote] = finalisedDeliveryNote($ctx);
    $deliveryNote->shipments->first()->update(['tracking' => $tracking, 'trackings' => [$tracking]]);

    return \App\Actions\Dispatching\DeliveryNote\UpdateState\DispatchDeliveryNote::make()->action($deliveryNote->refresh());
}

test('staff cannot type a filler as the tracking number of a manual shipper, HELP-5383', function (string $filler) {
    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'FT'.Str::random(4), 'name' => 'Pallets', 'trade_as' => 'pallets']);
    request()->setUserResolver(fn () => $this->adminGuest->getUser());

    try {
        expect(fn () => StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => $filler]))
            ->toThrow(\Illuminate\Validation\ValidationException::class, 'enter the real tracking number')
            ->and($deliveryNote->shipments()->count())->toBe(0);
    } finally {
        request()->setUserResolver(fn () => null);
    }
})->with(['0', '00', '1', 'n/a', '.', '111111', 'jjjj', 'DHL', '0000 0000', '1234', '123456', 'None', '']);

test('staff can say the number follows or describe our own transport, HELP-5383', function (string $tracking) {
    $deliveryNote = deliveryNoteForShipping($this);
    $shipper      = StoreShipper::make()->action($this->organisation, ['code' => 'FO'.Str::random(4), 'name' => 'Pallets', 'trade_as' => 'pallets']);
    request()->setUserResolver(fn () => $this->adminGuest->getUser());

    try {
        expect(StoreShipment::make()->action($deliveryNote, $shipper, ['tracking' => $tracking])->tracking)->toBe($tracking);
    } finally {
        request()->setUserResolver(fn () => null);
    }
})->with(['Number to follow', 'SK Trailer', '1550 3948 5504 20Z']);

test('the carrier and tracking of a dispatched note are corrected in place and emailed to the customer once, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, '1');
    $shipment     = $deliveryNote->shipments->first();
    $shipment->update(['cost' => 12.5]);
    $carrier      = StoreShipper::make()->action($this->organisation, ['code' => 'RC'.Str::random(4), 'name' => 'Real Carrier', 'trade_as' => 'Real']);
    $order        = $deliveryNote->orders->first();
    $correct      = fn (array $data) => $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), $data);

    actingAs($this->adminGuest->getUser());
    Queue::fake();

    $correct(['shipper_id' => $carrier->id, 'tracking' => '0'])->assertUnprocessable()->assertJsonValidationErrors('tracking_number');
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();

    $correct(['shipper_id' => $carrier->id, 'tracking' => ' NL-778812 '])->assertSuccessful();
    $correct(['shipper_id' => $carrier->id, 'tracking' => 'NL-778812'])->assertSuccessful();

    $shipment->refresh();
    expect($shipment->tracking)->toBe('NL-778812')
        ->and($shipment->trackings)->toBe(['NL-778812'])
        ->and($shipment->shipper_id)->toBe($carrier->id)
        ->and($shipment->trade_as)->toBe('Real')
        ->and((float) $shipment->cost)->toBe(12.5)
        ->and($deliveryNote->refresh()->tracking_number)->toBe('NL-778812')
        ->and($deliveryNote->state)->toBe(DeliveryNoteStateEnum::DISPATCHED)
        ->and($order->refresh()->tracking_number)->toBe('NL-778812');

    $audit = $deliveryNote->audits()->where('event', 'tracking_corrected')->sole();
    expect($audit->old_values['tracking'])->toBe('1')
        ->and($audit->new_values)->toMatchArray(['shipper' => 'Real Carrier', 'tracking' => 'NL-778812']);

    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertPushed(1);
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToSubscribers::assertNotPushed();
});

test('a number to follow is shown to the customer in their language and without a tracking link, HELP-5383', function () {
    $shipment = dispatchedNoteWithTracking($this, \App\Models\Dispatching\Shipment::NUMBER_TO_FOLLOW)->shipments->first();
    $shipment->shipper->update(['tracking_url' => 'https://carrier.example.com']);
    $locale = app()->getLocale();
    app()->setLocale('de');

    try {
        expect(\App\Http\Resources\Dispatching\RetinaShipmentsResource::make($shipment->load('shipper'))->resolve())
            ->toMatchArray(['tracking' => 'Nummer folgt', 'trackings' => ['Nummer folgt'], 'shipper_url' => null]);
    } finally {
        app()->setLocale($locale);
    }
});

test('correcting a replacement emails the replacement notice, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, '1');
    $deliveryNote->updateQuietly(['type' => \App\Enums\Dispatching\DeliveryNote\DeliveryNoteTypeEnum::REPLACEMENT]);
    $shipment = $deliveryNote->shipments->first();

    actingAs($this->adminGuest->getUser());
    Queue::fake();
    $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), ['shipper_id' => $shipment->shipper_id, 'tracking' => 'NL-778813'])->assertSuccessful();

    \App\Actions\Comms\Email\SendDispatchedReplacementOrderEmailToCustomer::assertPushed(1);
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();
});

test('tracking is not corrected before dispatch, on a carrier label, or by someone who cannot ship the note, HELP-5383', function () {
    $deliveryNote = dispatchedNoteWithTracking($this, 'TRK9001');
    $shipment     = $deliveryNote->shipments->first();
    $user         = $this->adminGuest->getUser();
    $correct      = fn () => $this->patchJson(route('grp.models.shipment.tracking.correct', $shipment->id), ['shipper_id' => $shipment->shipper_id, 'tracking' => 'TRK9002']);

    actingAs($user);
    Queue::fake();

    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::FINALISED]);
    $correct()->assertUnprocessable();
    $deliveryNote->updateQuietly(['state' => DeliveryNoteStateEnum::DISPATCHED]);

    $shipment->update(['combined_label_url' => 'https://example.com/label.pdf']);
    $correct()->assertUnprocessable();
    $shipment->update(['combined_label_url' => null]);

    $originalRoles = $user->roles->pluck('name')->toArray();
    actingAsUserWithRoles($user, []);
    $correct()->assertForbidden();
    actingAsUserWithRoles($user, $originalRoles);

    expect($shipment->refresh()->tracking)->toBe('TRK9001');
    \App\Actions\Comms\Email\SendDispatchedOrderEmailToCustomer::assertNotPushed();
});

function pairedTintaComputer($ctx, int $printNodePrinterId): array
{
    [$station, $code] = \App\Actions\Dispatching\Tinta\IssueTintaPairingCode::run($ctx->group, 'Bench '.Str::random(8));
    auth()->forgetGuards();

    $token = $ctx->postJson(route('grp.api.tinta.pair'), ['code' => strtolower($code), 'computer_name' => 'TABLE01'])->assertOk()->json('token');

    $ctx->withToken($token)->putJson(route('grp.api.tinta.printers.sync'), ['printers' => [
        ['name' => 'Xprinter XP-410B', 'is_default' => true, 'papers' => [['name' => 'A6 105 x 148 mm', 'width' => 1050, 'height' => 1480]]],
        ['name' => 'Microsoft Print to PDF'],
    ]])->assertOk()->assertJsonPath('printers.1.is_enabled', false);

    $printer = $station->printers()->where('name', 'Xprinter XP-410B')->firstOrFail();
    \App\Actions\Dispatching\Tinta\LinkTintaPrinter::run($printer, $printNodePrinterId, true);

    return [$station->refresh(), $printer->refresh(), $token, $code];
}

function printNodeTraitUser(): object
{
    $group = group();
    $group->update(['settings' => array_replace_recursive($group->settings ?? [], ['printnode' => ['apikey' => 'test-key']])]);

    return new class () {
        use \App\Actions\Traits\WithPrintNode;
    };
}

function printWithPrintNodeTrait(int $printNodePrinterId, string $title): \Rawilk\Printing\Api\PrintNode\Resources\PrintJob
{
    return printNodeTraitUser()->printPdf($title, $printNodePrinterId, base64_encode('%PDF-1.4 '.$title), ['paper' => 'A6 105 x 148 mm']);
}

test('a computer pairs with Tinta once with its code and its token opens only the Tinta calls, INI-806', function () {
    [$station, $printer, $token, $code] = pairedTintaComputer($this, random_int(100000, 999999999));

    expect($station->computer_name)->toBe('TABLE01')
        ->and($station->token_hash)->toBe(hash('sha256', $token))
        ->and($station->pairing_code_hash)->toBeNull()
        ->and($station->isOnline())->toBeTrue()
        ->and($printer->papers)->toBe(['A6 105 x 148 mm' => [1050, 1480]])
        ->and($station->toArray())->not->toHaveKeys(['token_hash', 'pairing_code_hash']);

    $this->postJson(route('grp.api.tinta.pair'), ['code' => $code])->assertUnprocessable();

    $this->flushHeaders()->postJson(route('grp.api.tinta.jobs.claim'))->assertUnauthorized();
    $this->withToken('not-a-token')->postJson(route('grp.api.tinta.jobs.claim'))->assertUnauthorized();
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertExactJson(['jobs' => []]);
    $this->withToken($token)->getJson(route('grp.api.profile'))->assertUnauthorized();
    $this->withToken($token)->getJson(route('grp.api.shops.index'))->assertUnauthorized();

    $this->withToken($token)->putJson(route('grp.api.tinta.printers.sync'), ['printers' => [['name' => 'Microsoft Print to PDF']]])->assertOk();
    expect($printer->refresh()->is_connected)->toBeFalse()
        ->and($printer->printnode_printer_id)->not->toBeNull()
        ->and(\App\Models\Dispatching\TintaPrinter::takingOverFrom($printer->printnode_printer_id))->toBeNull();

    \App\Actions\Dispatching\Tinta\IssueTintaPairingCode::run($this->group, $station->name);
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertUnauthorized();
});

test('a print for a printer switched over to a station comes out there once and never from PrintNode too, INI-806', function () {
    Queue::fake();
    $printNodePrinterId = random_int(100000, 999999999);
    [$station, $printer, $token] = pairedTintaComputer($this, $printNodePrinterId);

    $answer = printWithPrintNodeTrait($printNodePrinterId, 'Label one');
    $job    = $printer->jobs()->sole();

    expect($answer->id)->toBe($job->id)
        ->and($answer->source)->toBe('tinta')
        ->and($job->state)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobStateEnum::QUEUED)
        ->and($job->printnode_printer_id)->toBe($printNodePrinterId);
    \App\Actions\Dispatching\Tinta\FallBackTintaJob::assertPushed(1);

    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()
        ->assertJsonCount(1, 'jobs')
        ->assertJsonPath('jobs.0.id', $job->id)
        ->assertJsonPath('jobs.0.printer', 'Xprinter XP-410B')
        ->assertJsonPath('jobs.0.options.paper', 'A6 105 x 148 mm')
        ->assertJsonPath('jobs.0.pdf_base64', base64_encode('%PDF-1.4 Label one'));
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertExactJson(['jobs' => []]);

    $fallBack = \App\Actions\Dispatching\Tinta\FallBackTintaJob::partialMock();
    $fallBack->shouldAllowMockingProtectedMethods();
    $fallBack->shouldNotReceive('sendToPrintNode');
    expect(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($job->id))->toBeFalse();

    [, , $otherToken] = pairedTintaComputer($this, random_int(100000, 999999999));
    $this->withToken($otherToken)->postJson(route('grp.api.tinta.jobs.finish', $job->id), ['printed' => true])->assertNotFound();

    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.finish', $job->id), ['printed' => true])->assertOk()->assertJsonPath('state', 'done');
    expect($job->refresh()->pdf_base64)->toBeNull()
        ->and($job->finished_at)->not->toBeNull();

    $station->update(['last_seen_at' => now()->subMinute()]);
    expect(\App\Models\Dispatching\TintaPrinter::takingOverFrom($printNodePrinterId))->toBeNull();
    $station->update(['last_seen_at' => now()]);
    \App\Actions\Dispatching\Tinta\LinkTintaPrinter::run($printer, null, false);
    expect(\App\Models\Dispatching\TintaPrinter::takingOverFrom($printNodePrinterId))->toBeNull()
        ->and($printer->refresh()->printnode_printer_id)->toBe($printNodePrinterId);
});

test('a print the station does not take, or says it could not print, goes to PrintNode once, INI-806', function () {
    Queue::fake();
    $printNodePrinterId = random_int(100000, 999999999);
    [, $printer, $token] = pairedTintaComputer($this, $printNodePrinterId);

    $sent     = [];
    $fallBack = \App\Actions\Dispatching\Tinta\FallBackTintaJob::partialMock();
    $fallBack->shouldAllowMockingProtectedMethods();
    $fallBack->shouldReceive('sendToPrintNode')->andReturnUsing(function (string $title, int $printId, string $pdfBase64, array $options) use (&$sent) {
        $sent[] = [$title, $printId, $pdfBase64, $options];

        return \Mockery::mock(\Rawilk\Printing\Api\PrintNode\Resources\PrintJob::class);
    });

    printWithPrintNodeTrait($printNodePrinterId, 'Label not taken');
    $notTaken = $printer->jobs()->sole();

    expect(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($notTaken->id))->toBeTrue()
        ->and(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($notTaken->id))->toBeFalse()
        ->and($sent)->toBe([['Label not taken', $printNodePrinterId, base64_encode('%PDF-1.4 Label not taken'), ['paper' => 'A6 105 x 148 mm']]])
        ->and($notTaken->refresh()->state)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobStateEnum::FELL_BACK)
        ->and($notTaken->pdf_base64)->toBeNull();
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertExactJson(['jobs' => []]);

    printWithPrintNodeTrait($printNodePrinterId, 'Label refused');
    $refused = $printer->jobs()->where('title', 'Label refused')->sole();
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertJsonPath('jobs.0.id', $refused->id);
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.finish', $refused->id), ['printed' => false, 'error' => 'The printer is out of paper'])->assertOk()->assertJsonPath('state', 'failed');
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.finish', $refused->id), ['printed' => true])->assertOk()->assertJsonPath('state', 'failed');

    expect(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($refused->id))->toBeFalse()
        ->and(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($refused->id, 'failed'))->toBeTrue()
        ->and(count($sent))->toBe(2)
        ->and($sent[1][0])->toBe('Label refused')
        ->and($refused->refresh()->state)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobStateEnum::FELL_BACK)
        ->and($refused->error)->toBe('The printer is out of paper')
        ->and($refused->pdf_base64)->toBeNull();

    printWithPrintNodeTrait($printNodePrinterId, 'Label lost with the station');
    $lost = $printer->jobs()->where('title', 'Label lost with the station')->sole();
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertJsonPath('jobs.0.id', $lost->id);
    $lost->update(['claimed_at' => now()->subMinutes(\App\Models\Dispatching\TintaComputer::FORGET_CLAIMED_AFTER_MINUTES + 1)]);
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->assertExactJson(['jobs' => []]);

    expect($lost->refresh()->state)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobStateEnum::FAILED)
        ->and($lost->pdf_base64)->toBeNull()
        ->and(count($sent))->toBe(2);
});

test('a printer that is not switched over prints through PrintNode as before, and a label behind a link reaches the station as a PDF, INI-806', function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'api.printnode.com/printjobs'      => Http::response('4242', 200, ['Content-Type' => 'application/json']),
        'api.printnode.com/printjobs/4242' => Http::response([['id' => 4242, 'state' => 'new', 'title' => 'From PrintNode']]),
        'labels.example.test/gone.pdf'     => Http::response('', 404),
        'labels.example.test/*'            => Http::response('%PDF-1.4 label behind a link'),
    ]);

    $plainPrinterId = random_int(100000, 999999999);
    $jobsBefore     = \App\Models\Dispatching\TintaJob::count();
    $plain          = printWithPrintNodeTrait($plainPrinterId, 'Plain label');

    expect($plain->id)->toBe(4242)
        ->and(\App\Models\Dispatching\TintaJob::count())->toBe($jobsBefore);
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/printjobs')
        && $request['printerId'] === $plainPrinterId
        && $request['contentType'] === 'pdf_base64'
        && $request['options'] === ['paper' => 'A6 105 x 148 mm']);
    \App\Actions\Dispatching\Tinta\FallBackTintaJob::assertNotPushed();

    $switchedPrinterId = random_int(100000, 999999999);
    [, $printer]       = pairedTintaComputer($this, $switchedPrinterId);

    $behindLink = printNodeTraitUser()->printPdfFromPdfUri('Label behind a link', $switchedPrinterId, 'https://labels.example.test/label.pdf');
    $job        = $printer->jobs()->sole();

    expect($behindLink->source)->toBe('tinta')
        ->and($behindLink->state)->toBe('queued')
        ->and($job->pdf_base64)->toBe(base64_encode('%PDF-1.4 label behind a link'));

    $unreadable = printNodeTraitUser()->printPdfFromPdfUri('Label that cannot be read', $switchedPrinterId, 'https://labels.example.test/gone.pdf');

    expect($unreadable->id)->toBe(4242)
        ->and($printer->jobs()->count())->toBe(1);
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/printjobs')
        && $request['printerId'] === $switchedPrinterId
        && $request['contentType'] === 'pdf_uri');
});

test('a label that comes as a web page reaches the station as a PDF, INI-806', function () {
    Queue::fake();
    $printNodePrinterId = random_int(100000, 999999999);
    [, $printer]        = pairedTintaComputer($this, $printNodePrinterId);

    $answer = printNodeTraitUser()->printRawBase64('Web page label', $printNodePrinterId, base64_encode('<p>label</p>'));

    expect($answer->source)->toBe('tinta')
        ->and(base64_decode($printer->jobs()->sole()->pdf_base64))->toStartWith('%PDF');
})->skip(fn () => !is_dir(base_path('node_modules/puppeteer')) && !is_dir(trim((string) shell_exec('npm root -g')).'/puppeteer'), 'puppeteer is not installed');

function knowPrintNodePrinters(array $printers): void
{
    \Illuminate\Support\Facades\Cache::put(\App\Actions\Dispatching\Printer\ListPrintNodePrinters::cacheKey(), array_map(fn (array $printer) => [
        'id'        => $printer[0],
        'name'      => $printer[1],
        'computer'  => $printer[2],
        'is_online' => $printer[3] ?? true,
    ], $printers), 60);
}

function connectComputer($ctx, array $issued, string $computerName, array $printerNames = ['Xprinter XP-410B', 'Microsoft Print to PDF']): \App\Models\Dispatching\TintaComputer
{
    $station = \App\Models\Dispatching\TintaComputer::findOrFail($issued['id']);
    [, $token] = \App\Actions\Dispatching\Tinta\PairTintaComputer::run($issued['code'], $computerName, 'windows');
    \App\Actions\Dispatching\Tinta\SyncTintaPrinters::run($station, array_map(fn (string $name) => ['name' => $name, 'papers' => [['name' => 'Label', 'width' => 1000, 'height' => 1500]]], $printerNames));

    return $station->refresh();
}

function addWarehouseComputer($ctx, string $computerName): \App\Models\Dispatching\TintaComputer
{
    $issued = $ctx->postJson(route('grp.models.warehouse.tinta.store', $ctx->warehouse->id), ['name' => 'Bench '.Str::random(8)])->assertCreated()->json();

    return connectComputer($ctx, $issued, $computerName);
}

function otherOfficeWorker($ctx): \App\Models\SysAdmin\User
{
    $user = createMobileAppUser($ctx->group);
    \Illuminate\Support\Facades\DB::table('user_has_authorised_models')->where('user_id', $user->id)->delete();

    return $user->refresh();
}

test('a warehouse adds a computer with a code, switches its printer over and sees how it does, INI-806', function () {
    Queue::fake();
    $computer      = 'TABLE'.random_int(1000, 9999);
    $printNodeId   = random_int(100000, 999999999);
    $otherPrinter  = random_int(100000, 999999999);
    knowPrintNodePrinters([[$printNodeId, 'Xprinter XP-410B', $computer], [$otherPrinter, 'Zebra ZD220', 'TABLE77']]);

    $this->postJson(route('grp.models.warehouse.tinta.store', $this->warehouse->id), ['name' => ' '])->assertUnprocessable()->assertJsonValidationErrors('name');
    $issued = $this->postJson(route('grp.models.warehouse.tinta.store', $this->warehouse->id), ['name' => 'Returns '.Str::random(6)])->assertCreated()->json();
    $this->postJson(route('grp.models.warehouse.tinta.store', $this->warehouse->id), ['name' => $issued['name']])->assertUnprocessable();

    $this->getJson(route('grp.json.tinta.connection', $issued['id']))->assertOk()->assertJsonPath('is_connected', false)->assertJsonMissingPath('code');

    $dashed  = substr($issued['code'], 0, 4).'-'.substr($issued['code'], 4);
    $station = connectComputer($this, ['id' => $issued['id'], 'code' => strtolower($dashed)], $computer);
    expect($station->warehouse_id)->toBe($this->warehouse->id)
        ->and($station->organisation_id)->toBe($this->warehouse->organisation_id);

    $printerId = $this->getJson(route('grp.json.tinta.connection', $station->id))->assertOk()
        ->assertJsonPath('is_connected', true)
        ->assertJsonPath('computer', "$computer, Windows")
        ->assertJsonCount(1, 'printers')
        ->assertJsonPath('printers.0.printnode_printer_id', $printNodeId)
        ->json('printers.0.id');

    $printerOnPage = function () use ($printerId) {
        $computers = get(route('grp.org.warehouses.show.dispatching.tinta.index', [$this->organisation->slug, $this->warehouse->slug]))->assertOk()->inertiaProps('computers');

        return [collect($computers['stations'])->flatMap(fn (array $station) => $station['printers'])->firstWhere('id', $printerId), $computers];
    };

    expect($printerOnPage()[0])->toMatchArray(['state_text' => 'Not set up', 'through' => 'printnode', 'last_print' => 'Never']);

    $update = route('grp.models.tinta.printer.update', $printerId);
    $this->patchJson($update, ['is_enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('is_enabled');
    $this->patchJson($update, ['paper' => 'No such paper'])->assertUnprocessable();
    $this->patchJson($update, ['printnode_printer_id' => $printNodeId])->assertOk();
    expect($printerOnPage()[0]['state_text'])->toBe('PrintNode prints it');
    $this->patchJson($update, ['is_enabled' => true, 'paper' => 'Label', 'shrink_to_fit' => false])->assertOk();
    expect($printerOnPage()[0]['state_text'])->toBe('Just switched, not tested yet');

    $printer = \App\Models\Dispatching\TintaPrinter::findOrFail($printerId);
    $this->postJson(route('grp.models.tinta.printer.test', $printerId))->assertOk();
    $testJob = $printer->jobs()->sole();
    expect($testJob->kind)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobKindEnum::TEST_LABEL)
        ->and(base64_decode($testJob->pdf_base64))->toStartWith('%PDF')
        ->and(\App\Actions\Dispatching\Tinta\FallBackTintaJob::run($testJob->id))->toBeFalse()
        ->and($testJob->refresh()->state)->toBe(\App\Enums\Dispatching\TintaJob\TintaJobStateEnum::FAILED)
        ->and($testJob->outcome()['text'])->toBe('Did not print: not taken in 8 seconds');

    $this->patchJson($update, ['test_worked' => false])->assertOk();
    [$row, $computers] = $printerOnPage();
    expect($row['state_text'])->toBe('The test label did not come out')
        ->and(collect($computers['attention'])->pluck('printer_id'))->toContain($printerId);
    $this->patchJson($update, ['test_worked' => true])->assertOk();
    expect($printerOnPage()[0]['state_text'])->toBe('Working');

    $done    = \App\Enums\Dispatching\TintaJob\TintaJobStateEnum::DONE;
    $fellOff = \App\Enums\Dispatching\TintaJob\TintaJobStateEnum::FELL_BACK;
    foreach ([$done, $done, $fellOff, $fellOff, $fellOff] as $state) {
        printWithPrintNodeTrait($printNodeId, 'Label');
        $printer->jobs()->orderByDesc('id')->first()->update(['state' => $state, 'finished_at' => now()]);
    }
    [$row, $computers] = $printerOnPage();
    expect($row['state_text'])->toBe('3 of the last 5 went through PrintNode')
        ->and($row['advice'])->toContain($computer)
        ->and($row['counts'])->toBe(['sent' => 2, 'printnode' => 3, 'no_answer' => 1])
        ->and(collect($computers['attention'])->firstWhere('printer_id', $printerId)['text'])->toBe("$station->name: the Xprinter XP-410B keeps going through PrintNode");

    $second = addWarehouseComputer($this, 'TABLE88')->printers()->where('name', 'Xprinter XP-410B')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $second->id), ['printnode_printer_id' => $printNodeId])->assertUnprocessable()->assertJsonValidationErrors('printnode_printer_id');

    $station->update(['last_seen_at' => now()->subMinutes(25)]);
    [$row, $computers] = $printerOnPage();
    expect($row['state_text'])->toBe('Unknown, the computer is offline')
        ->and(collect($computers['attention'])->pluck('text')->all())->toContain("$station->name: the computer has been offline for 25 minutes");
    $this->postJson(route('grp.models.tinta.printer.test', $printerId))->assertUnprocessable()->assertJsonPath('errors.test.0', "$computer is not answering. Check that it is switched on.");
});

test('a new code stops the old computer at once and the new one takes over its printer, INI-806', function () {
    Queue::fake();
    $printNodeId = random_int(100000, 999999999);
    knowPrintNodePrinters([[$printNodeId, 'Xprinter XP-410B', 'TABLE01']]);
    $station = addWarehouseComputer($this, 'TABLE01');
    $old     = $station->printers()->where('name', 'Xprinter XP-410B')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $old->id), ['printnode_printer_id' => $printNodeId, 'is_enabled' => true])->assertOk();

    $issued = $this->postJson(route('grp.models.tinta.code', $station->id))->assertOk()->json();
    expect(\App\Models\Dispatching\TintaPrinter::takingOverFrom($printNodeId))->toBeNull()
        ->and($station->refresh()->isPaired())->toBeFalse();

    connectComputer($this, $issued, 'TABLE09', ['Zebra ZD230']);
    $new = $station->printers()->where('name', 'Zebra ZD230')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $new->id), ['printnode_printer_id' => $printNodeId, 'is_enabled' => true])->assertOk();

    expect(\App\Models\Dispatching\TintaPrinter::takingOverFrom($printNodeId)?->id)->toBe($new->id)
        ->and($old->refresh()->printnode_printer_id)->toBeNull();
});

test('the prints page says what became of every print without the words of the machines, INI-806', function () {
    Queue::fake();
    $printNodeId = random_int(100000, 999999999);
    knowPrintNodePrinters([[$printNodeId, 'Xprinter XP-410B', 'TABLE01']]);
    $station = addWarehouseComputer($this, 'TABLE01');
    $printer = $station->printers()->where('name', 'Xprinter XP-410B')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $printer->id), ['printnode_printer_id' => $printNodeId, 'is_enabled' => true])->assertOk();

    $states = \App\Enums\Dispatching\TintaJob\TintaJobStateEnum::class;
    $cases  = [
        'Taken by '.$station->name                             => ['state' => $states::CLAIMED, 'claimed_at' => now()],
        'Sent to the printer'                                  => ['state' => $states::DONE],
        'Sent through PrintNode: not taken in 8 seconds'       => ['state' => $states::FELL_BACK],
        'Sent through PrintNode: the station could not print'  => ['state' => $states::FELL_BACK, 'claimed_at' => now(), 'error' => 'SQLSTATE secret'],
        'No answer, check the printer'                         => ['state' => $states::FAILED, 'finished_at' => now(), 'claimed_at' => now(), 'error' => \App\Models\Dispatching\TintaJob::NO_ANSWER],
        'Did not print: PrintNode failed too'                  => ['state' => $states::FELL_BACK, 'printnode_failed' => true, 'error' => 'SQLSTATE secret'],
    ];
    foreach ($cases as $changes) {
        \App\Actions\Dispatching\Tinta\QueueTintaJob::run($printer, 'Label', 'pdf', [], \App\Enums\Dispatching\TintaJob\TintaJobKindEnum::SHIPMENT_LABEL, auth()->id())->update($changes);
    }

    $page = fn (array $query = []) => get(route('grp.org.warehouses.show.dispatching.tinta.index', [$this->organisation->slug, $this->warehouse->slug, 'tab' => 'prints', 'printer' => $printer->id, ...$query]))->assertOk();
    $rows = $page()->assertDontSee('SQLSTATE')->inertiaProps('prints.rows');

    expect(array_reverse(array_column(array_column($rows, 'outcome'), 'text')))->toBe(array_keys($cases))
        ->and($rows[0]['what'])->toBe('Shipment label')
        ->and($rows[0]['computer'])->toBe($station->name)
        ->and($rows[0]['asked_by'])->not->toBe('')
        ->and($page(['problems' => 1])->inertiaProps('prints.rows'))->toHaveCount(4)
        ->and($page(['period' => 'yesterday'])->inertiaProps('prints.rows'))->toBe([]);
});

test('an office worker adds their own computer and keeps it to themselves or shares it with their organisation, INI-806', function () {
    Queue::fake();
    $computer    = 'OFFICE'.random_int(1000, 9999);
    $printNodeId = random_int(100000, 999999999);
    $benchId     = random_int(100000, 999999999);
    knowPrintNodePrinters([[$printNodeId, 'Office laser', $computer], [$benchId, 'Xprinter XP-410B', 'TABLE01'], [5, 'OneNote', $computer]]);

    $owner  = createMobileAppUser($this->group);
    $owner->authorisedOrganisations()->syncWithoutDetaching([$this->organisation->id => ['org_id' => $this->organisation->id]]);
    $reader = otherOfficeWorker($this);

    actingAs($owner);
    $issued  = $this->postJson(route('grp.models.tinta.store'), ['name' => 'My desk'])->assertCreated()->json();
    $station = connectComputer($this, $issued, $computer, ['Office laser', 'Xprinter XP-410B']);
    $laser   = $station->printers()->where('name', 'Office laser')->sole();
    $foreign = $station->printers()->where('name', 'Xprinter XP-410B')->sole();
    expect($station->user_id)->toBe($owner->id)->and($station->organisation_id)->toBe($this->organisation->id);

    $this->patchJson(route('grp.models.tinta.printer.update', $foreign->id), ['is_enabled' => true, 'printnode_printer_id' => $benchId])->assertUnprocessable();
    $this->patchJson(route('grp.models.tinta.printer.update', $laser->id), ['is_enabled' => true])->assertOk();
    expect($laser->refresh()->printnode_printer_id)->toBe($printNodeId);

    $this->getJson(route('grp.json.tinta.mine'))->assertOk()->assertJsonCount(1, 'stations')->assertJsonPath('stations.0.printers.0.through', 'station');
    $options = collect($this->getJson(route('grp.profile.printers'))->assertOk()->json());
    expect($options->first())->toMatchArray(['value' => $printNodeId, 'label' => "Office laser, $computer", 'group' => "My computer, $computer", 'through' => 'station', 'is_online' => true, 'is_virtual' => false])
        ->and($options->firstWhere('value', 5))->toMatchArray(['is_virtual' => true, 'group' => "My computer, $computer", 'through' => 'printnode']);

    actingAs($reader);
    expect(collect($this->getJson(route('grp.profile.printers'))->assertOk()->json())->pluck('value'))->not->toContain($printNodeId)->toContain($benchId);
    $this->patchJson(route('grp.models.profile.update'), ['preferred_printer' => $printNodeId])->assertUnprocessable();
    $this->patchJson(route('grp.models.tinta.printer.update', $laser->id), ['is_enabled' => false])->assertForbidden();
    $this->patchJson(route('grp.models.tinta.update', $station->id), ['is_shared' => true])->assertForbidden();
    $this->postJson(route('grp.models.tinta.code', $station->id))->assertForbidden();
    $this->getJson(route('grp.json.tinta.connection', $station->id))->assertForbidden();
    $this->postJson(route('grp.models.warehouse.tinta.store', $this->warehouse->id), ['name' => 'Not mine'])->assertForbidden();

    actingAs($owner);
    $this->patchJson(route('grp.models.tinta.update', $station->id), ['is_shared' => true])->assertOk();
    $reader->authorisedOrganisations()->syncWithoutDetaching([$this->organisation->id => ['org_id' => $this->organisation->id]]);

    actingAs($reader->refresh());
    expect(collect($this->getJson(route('grp.profile.printers'))->assertOk()->json())->firstWhere('value', $printNodeId)['group'])->toBe('Shared by '.$owner->chatName().", $computer");
});

test('a label comes out at the bench it is packed on, and at the own printer while the bench has none, INI-806', function () {
    Queue::fake();
    Http::preventStrayRequests();
    Http::fake(['api.printnode.com/printers/*' => Http::response([], 404)]);
    printNodeTraitUser();
    $group = group();
    $group->update(['settings' => array_replace_recursive($group->settings, ['printnode' => ['print_by_printnode' => true]])]);

    $benchPrinterId = random_int(100000, 999999999);
    $ownPrinterId   = random_int(100000, 999999999);
    knowPrintNodePrinters([[$benchPrinterId, 'Xprinter XP-410B', 'TABLE01'], [$ownPrinterId, 'Xprinter XP-410B', 'TABLE02']]);

    $benchPrinter = addWarehouseComputer($this, 'TABLE01')->printers()->where('name', 'Xprinter XP-410B')->sole();
    $ownPrinter   = addWarehouseComputer($this, 'TABLE02')->printers()->where('name', 'Xprinter XP-410B')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $benchPrinter->id), ['printnode_printer_id' => $benchPrinterId, 'is_enabled' => true])->assertOk();
    $this->patchJson(route('grp.models.tinta.printer.update', $ownPrinter->id), ['printnode_printer_id' => $ownPrinterId, 'is_enabled' => true])->assertOk();

    $user = $this->adminGuest->getUser();
    $user->update(['settings' => array_merge($user->settings, ['preferred_printer_id' => $ownPrinterId])]);
    actingAs($user->refresh());

    $deliveryNote = makeDeliveryNote($this);
    $shipment     = StoreShipment::make()->action($deliveryNote, StoreShipper::make()->action($this->organisation, ['code' => 'S'.Str::random(6), 'name' => 'Van', 'trade_as' => 'van']), ['tracking' => 'T'.Str::random(8), 'reference' => 'R'.Str::random(6)]);
    $shipment->update(['label' => base64_encode('%PDF-1.4 label'), 'label_type' => \App\Enums\Dispatching\Shipment\ShipmentLabelTypeEnum::PDF]);

    $bench = \App\Actions\Dispatching\PackingBench\StorePackingBench::make()->action($this->warehouse, ['code' => 'B'.random_int(1000, 9999)]);
    $deliveryNote->update(['packing_bench_id' => $bench->id]);
    $print = route('grp.models.printing.shipment.label', $shipment->id);

    $this->postJson($print)->assertOk()->assertJsonPath('source', 'tinta');
    expect($ownPrinter->jobs()->count())->toBe(1);

    $this->patchJson(route('grp.models.warehouse.packing_benches.update', [$this->warehouse->id, $bench->id]), ['label_printer_id' => 123])->assertUnprocessable();
    $this->patch(route('grp.models.warehouse.packing_benches.update', [$this->warehouse->id, $bench->id]), ['label_printer_id' => $benchPrinterId])->assertSessionHasNoErrors();
    expect($bench->refresh()->label_printer_name)->toBe('Xprinter XP-410B, TABLE01');

    $jobId = $this->postJson($print)->assertOk()->json('id');
    expect($benchPrinter->jobs()->sole()->id)->toBe($jobId)->and($ownPrinter->jobs()->count())->toBe(1);

    $this->postJson($print, ['packing_bench' => 0])->assertOk();
    expect($ownPrinter->jobs()->count())->toBe(2);
    $this->postJson($print, ['packing_bench' => 999999999])->assertUnprocessable();
    Http::assertNothingSent();

    $this->getJson(route('grp.json.tinta.jobs.outcome', $jobId))->assertOk()->assertExactJson(['is_final' => false, 'message' => null]);
    \App\Models\Dispatching\TintaJob::whereKey($jobId)->update(['state' => 'fell_back', 'printnode_failed' => true, 'error' => 'PrintNode: secret']);
    $this->getJson(route('grp.json.tinta.jobs.outcome', $jobId))->assertOk()->assertExactJson(['is_final' => true, 'message' => 'TABLE01 is not answering, and PrintNode could not print it either.']);

    $this->getJson(route('grp.json.warehouse.packing_bench_printers', $this->warehouse->id))->assertOk()->assertJsonPath((string) $bench->id, 'online');
    get(route('grp.org.warehouses.show.dispatching.packing_benches.edit', [$this->organisation->slug, $this->warehouse->slug, $bench->slug]))->assertOk();
    expect(get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$this->organisation->slug, $this->warehouse->slug, $deliveryNote->refresh()->slug]))->assertOk()->inertiaProps('box_stats.print_benches.current'))->toBe($bench->id);

    $benchPrinter->station->update(['last_seen_at' => now()->subHour()]);
    $this->postJson($print)->assertUnprocessable()->assertJsonPath('errors.messages.0', "The printer of bench $bench->code could not be found. Choose another place to print.");

    $bench->update(['label_printer_id' => null]);
    actingAs(otherOfficeWorker($this));
    $this->getJson(route('grp.json.tinta.jobs.outcome', $jobId))->assertForbidden();
});

test('Tinta does not exist outside a local aiku, and prints go on as if it was never there, INI-806', function (string $environment) {
    $printNodeId = random_int(100000, 999999999);
    $ownId       = random_int(100000, 999999999);
    knowPrintNodePrinters([[$printNodeId, 'Xprinter XP-410B', 'TABLE01'], [$ownId, 'Office laser', 'OFFICE1']]);
    \Illuminate\Support\Facades\Storage::fake('local')->put('tinta/Tinta_0.1.0_x64-setup.exe', 'installer');

    $computer = addWarehouseComputer($this, 'TABLE01');
    $printer  = $computer->printers()->where('name', 'Xprinter XP-410B')->sole();
    $this->patchJson(route('grp.models.tinta.printer.update', $printer->id), ['printnode_printer_id' => $printNodeId, 'is_enabled' => true])->assertOk();
    $bench        = \App\Actions\Dispatching\PackingBench\StorePackingBench::make()->action($this->warehouse, ['code' => 'B'.random_int(1000, 9999), 'label_printer_id' => $printNodeId])->refresh();
    $deliveryNote = makeDeliveryNote($this);
    $deliveryNote->update(['packing_bench_id' => $bench->id]);

    $user = $this->adminGuest->getUser();
    $user->update(['settings' => array_merge($user->settings, ['preferred_printer_id' => $ownId, 'preferred_document_printer_id' => $printNodeId])]);
    actingAs($user->refresh());

    $chosen = new class () {
        use \App\Actions\Dispatching\Printer\WithChosenPrinter;

        public function all(\App\Models\SysAdmin\User $user, \App\Models\Dispatching\PackingBench $bench): array
        {
            return [$this->labelPrinterId($user, $bench), $this->leafletPrinterId($user, $bench), $this->documentPrinterId($user)];
        }
    };
    $takesOver   = fn () => \App\Models\Dispatching\TintaPrinter::takingOverFrom($printNodeId) !== null;
    $fields      = fn () => collect(get(route('grp.profile.edit'))->assertOk()->inertiaProps('formData.blueprint'))->flatMap(fn (array $section) => $section['fields'])->keys();
    $printBench  = fn () => get(route('grp.org.warehouses.show.dispatching.delivery_notes.show', [$this->organisation->slug, $this->warehouse->slug, $deliveryNote->refresh()->slug]))->assertOk()->inertiaProps('box_stats.print_benches');
    $menu        = fn () => json_encode(\App\Actions\UI\Grp\Layout\GetWarehouseNavigation::run($this->warehouse, $user));
    $stationPage = route('grp.org.warehouses.show.dispatching.tinta.index', [$this->organisation->slug, $this->warehouse->slug]);

    expect($takesOver())->toBeTrue()
        ->and($chosen->all($user, $bench))->toBe([$printNodeId, $printNodeId, $printNodeId])
        ->and($fields())->toContain('my_computers', 'preferred_document_printer')
        ->and($printBench()['current'])->toBe($bench->id)
        ->and($menu())->toContain('dispatching.tinta.index');
    get($stationPage)->assertOk();

    app()->detectEnvironment(fn () => $environment);

    expect($takesOver())->toBeFalse()
        ->and($chosen->all($user, $bench))->toBe([$ownId, $ownId, $ownId])
        ->and($fields())->toContain('preferred_printer', 'preferred_leaflet_printer')->not->toContain('my_computers')->not->toContain('preferred_document_printer')
        ->and($printBench())->toBeNull()
        ->and($menu())->not->toContain('dispatching.tinta.index')
        ->and(collect($this->getJson(route('grp.profile.printers'))->assertOk()->json())->firstWhere('value', $printNodeId)['through'])->toBe('printnode')
        ->and(\App\Actions\Dispatching\PackingBench\UI\EditPackingBench::printerFields($bench))->toBe([]);

    get($stationPage)->assertNotFound();
    $this->getJson(route('grp.json.tinta.mine'))->assertNotFound();
    $this->get(route('grp.profile.tinta.download', 'windows'))->assertNotFound();
    $this->postJson(route('grp.api.tinta.pair'), ['code' => 'AAAA2222'])->assertNotFound();
    $this->withToken('any')->postJson(route('grp.api.tinta.jobs.claim'))->assertNotFound();
    $this->artisan('tinta:code', ['name' => 'Bench'])->assertFailed();
    $this->artisan('tinta:link', ['printer' => $printer->id])->assertFailed();
})->with(['production', 'staging']);

test('every Tinta route is behind the local only guard, INI-806', function () {
    $routes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => preg_match('/packing_bench_printers|tinta/', (string) $route->getName()) === 1);

    expect($routes->count())->toBeGreaterThanOrEqual(20);
    $routes->each(fn ($route) => expect($route->gatherMiddleware())->toContain(\App\Http\Middleware\EnsureTintaIsAvailable::class));
});

test('the newest Tinta installer of each system is offered in the personal settings, INI-806', function () {
    $disk      = \Illuminate\Support\Facades\Storage::fake('local');
    $downloads = fn () => collect(get(route('grp.profile.edit'))->assertOk()->inertiaProps('formData.blueprint'))->flatMap(fn (array $section) => $section['fields'])['my_computers']['downloads'];

    expect($downloads())->toBe([]);
    $this->get(route('grp.profile.tinta.download', 'windows'))->assertNotFound();

    $disk->put('tinta/Tinta_0.1.0_x64-setup.exe', 'old');
    $disk->put('tinta/Tinta_0.2.0_x64-setup.exe', 'newer');
    $disk->put('tinta/Tinta_0.2.0_aarch64.dmg', 'mac');
    $disk->put('tinta/notes.txt', 'no installer');
    touch($disk->path('tinta/Tinta_0.1.0_x64-setup.exe'), now()->subDay()->timestamp);

    expect(array_column($downloads(), 'size', 'platform'))->toBe(['windows' => 5, 'macos-arm' => 3]);
    $this->get(route('grp.profile.tinta.download', 'windows'))->assertOk()->assertDownload('Tinta_0.2.0_x64-setup.exe');
    $this->get(route('grp.profile.tinta.download', 'linux'))->assertNotFound();
    $this->get(route('grp.profile.tinta.download', 'notes'))->assertNotFound();
});

test('Tinta reads its own station, cancels a print, asks for a test label and disconnects, INI-806', function () {
    \Illuminate\Support\Facades\Queue::fake();
    [$station, $printer, $token] = pairedTintaComputer($this, random_int(100000, 999999999));
    [, $otherPrinter, $otherToken] = pairedTintaComputer($this, random_int(100000, 999999999));

    $queue = fn (string $title) => \App\Actions\Dispatching\Tinta\QueueTintaJob::run($printer, $title, base64_encode('%PDF-1.4 secret'), ['paper' => 'A6 105 x 148 mm'], \App\Enums\Dispatching\TintaJob\TintaJobKindEnum::SHIPMENT_LABEL, $this->user->id);
    $show  = fn (string $query = '') => $this->withToken($token)->getJson(route('grp.api.tinta.show').$query);
    $prints = fn () => collect($show()->assertOk()->json('prints'))->keyBy('title');

    $queue('First');
    $queue('Second');
    $shown = $show()->assertOk();

    expect($shown->json('name'))->toBe($station->name)
        ->and($shown->json('printers'))->toBe([['id' => $printer->id, 'name' => 'Xprinter XP-410B', 'paper' => $printer->paper, 'through' => 'station']])
        ->and($shown->content())->not->toContain('pdf_base64')->not->toContain(base64_encode('%PDF-1.4 secret'))
        ->and($prints()['First'])->toMatchArray(['kind' => 'shipment_label', 'printer' => 'Xprinter XP-410B', 'paper' => 'A6 105 x 148 mm', 'asked_by' => $this->user->chatName(), 'state' => 'queued', 'is_cancelled' => false, 'problem' => null]);
    $show('?days=31')->assertUnprocessable();

    $firstId  = $prints()['First']['id'];
    $secondId = $prints()['Second']['id'];
    $this->withToken($otherToken)->postJson(route('grp.api.tinta.jobs.cancel', $firstId))->assertNotFound();
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.cancel', $firstId))->assertOk()->assertJson(['cancelled' => true]);
    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.cancel', $firstId))->assertOk()->assertJson(['cancelled' => false]);

    $claimed = $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->json('jobs');
    expect(array_column($claimed, 'id'))->toBe([$secondId])
        ->and($prints()['First'])->toMatchArray(['state' => 'failed', 'is_cancelled' => true])
        ->and(\App\Models\Dispatching\TintaJob::find($firstId)->pdf_base64)->toBeNull();

    $this->withToken($token)->postJson(route('grp.api.tinta.jobs.finish', $secondId), ['printed' => false, 'error' => 'out_of_paper'])->assertOk();
    expect($prints()['Second'])->toMatchArray(['state' => 'failed', 'problem' => 'out_of_paper', 'is_cancelled' => false]);
    \App\Models\Dispatching\TintaJob::whereKey($secondId)->update(['error' => 'SQLSTATE[08006] at 10.0.0.1']);
    expect($prints()['Second']['problem'])->toBeNull();

    $this->withToken($token)->postJson(route('grp.api.tinta.printers.test', $otherPrinter->id))->assertNotFound();
    $this->withToken($token)->postJson(route('grp.api.tinta.printers.test', $printer->id))->assertOk();
    $label = $this->withToken($token)->postJson(route('grp.api.tinta.jobs.claim'))->assertOk()->json('jobs.0');
    expect(base64_decode($label['pdf_base64']))->toStartWith('%PDF')
        ->and($prints()[$label['title']]['kind'])->toBe('test_label');

    $this->withToken($token)->deleteJson(route('grp.api.tinta.disconnect'))->assertOk();
    $show()->assertUnauthorized();
    expect($station->refresh()->isOnline())->toBeFalse()
        ->and($printer->refresh()->is_enabled)->toBeTrue();
});
