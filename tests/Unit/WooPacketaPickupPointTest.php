<?php

use App\Actions\Dispatching\Shipment\ApiCalls\FindPacketaPickupPoint;
use App\Actions\Dropshipping\WooCommerce\Orders\StoreOrderFromWooCommerce;
use Illuminate\Support\Facades\Cache;

test('the Packeta point the buyer chose in the Packeta WooCommerce plugin is kept on the order, another carrier point is not, PRE-199', function (array $packeta, ?array $expectedPoint) {
    config(['cache.default' => 'array']);
    Cache::put(FindPacketaPickupPoint::CACHE_KEY, ['6265' => ['id' => '6265', 'type' => 'branch', 'name' => 'Szentendre, Vasúti villasor 5', 'street' => 'Vasúti villasor 5', 'city' => 'Szentendre', 'zip' => '2000', 'country' => 'hu', 'max_weight' => 15.0, 'search_name' => 'szentendre vasuti villasor 5', 'search_street' => 'vasuti villasor 5', 'search_city' => 'szentendre']]);

    $wooOrderData = [
        'shipping'       => ['country' => 'HU'],
        'shipping_lines' => [['id' => 8, 'method_id' => 'packeta_method_'.$packeta['carrier_id'], 'packeta' => [...$packeta, 'packet_id' => null]]],
    ];

    expect(StoreOrderFromWooCommerce::make()->digestWooPacketaPickupPoint($wooOrderData))->toBe($expectedPoint);
})->with([
    'z-point in the packeta list'     => [['point_id' => '6265', 'carrier_id' => 'zpointhu', 'point_name' => 'Szentendre, Vasúti villasor 5', 'carrier_number' => null], ['id' => '6265', 'type' => 'branch', 'name' => 'Szentendre, Vasúti villasor 5', 'street' => 'Vasúti villasor 5', 'city' => 'Szentendre', 'zip' => '2000', 'country' => 'hu', 'max_weight' => 15.0]],
    'z-point missing from the list'   => [['point_id' => '14049', 'carrier_id' => 'zpointhu', 'point_name' => 'Kiskőrös, József Attila 37.', 'carrier_number' => null], ['id' => '14049', 'name' => 'Kiskőrös, József Attila 37.', 'country' => 'hu', 'max_weight' => null]],
    'point of another carrier'        => [['point_id' => '1234', 'carrier_id' => '4159', 'point_name' => 'Foxpost Budapest', 'carrier_number' => 'FOX1234'], null],
    'packeta home delivery'           => [['point_id' => null, 'carrier_id' => '106', 'point_name' => null, 'carrier_number' => null], null],
]);
