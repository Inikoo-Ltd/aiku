<?php

use App\Actions\Ordering\Order\CalculateOrderShipping;
use App\Models\Billables\ShippingZone;
use App\Models\Ordering\Order;

function makeShippingCalculator(): CalculateOrderShipping
{
    return CalculateOrderShipping::make();
}

function makeZone(array $price = [], ?array $shippersPrice = null): ShippingZone
{
    $zone                 = new ShippingZone();
    $zone->price          = $price;
    $zone->shippers_price = $shippersPrice;

    return $zone;
}

it('uses the zone default price when no per-shipper pricing is set', function () {
    $zone = makeZone(['type' => 'Step Order Items Net Amount', 'steps' => []]);

    expect(makeShippingCalculator()->getZonePriceDataForShipper($zone, null))
        ->toBe(['type' => 'Step Order Items Net Amount', 'steps' => []]);
});

it('uses the selected shipper price entry', function () {
    $dhl  = ['shipper_id' => 1, 'type' => 'Step Order Items Net Amount', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 9.95]]];
    $dpd  = ['shipper_id' => 2, 'type' => 'Step Order Estimated Weight', 'steps' => [['from' => 0, 'to' => 'INF', 'price' => 6.50]]];
    $zone = makeZone([], [$dhl, $dpd]);

    expect(makeShippingCalculator()->getZonePriceDataForShipper($zone, 2))->toBe($dpd);
});

it('falls back to the first shipper entry when none is selected or the selection is unknown', function () {
    $dhl  = ['shipper_id' => 1, 'type' => 'Step Order Items Net Amount', 'steps' => []];
    $dpd  = ['shipper_id' => 2, 'type' => 'TBC'];
    $zone = makeZone([], [$dhl, $dpd]);

    $calculator = makeShippingCalculator();

    expect($calculator->getZonePriceDataForShipper($zone, null))->toBe($dhl)
        ->and($calculator->getZonePriceDataForShipper($zone, 999))->toBe($dhl);
});

it('prices by items net amount steps', function () {
    $order               = new Order();
    $order->goods_amount = 100;

    $priceData = [
        'type'  => 'Step Order Items Net Amount',
        'steps' => [
            ['from' => 0, 'to' => 250, 'price' => 9.95],
            ['from' => 250, 'to' => 'INF', 'price' => 0],
        ]
    ];

    expect(makeShippingCalculator()->getShippingAmountFromPriceData($order, $priceData))->toBe(9.95);
});

it('prices by estimated weight steps in kilograms', function () {
    $order                   = new Order();
    $order->estimated_weight = 7000;

    $priceData = [
        'type'  => 'Step Order Estimated Weight',
        'steps' => [
            ['from' => 0, 'to' => 5, 'price' => 6.50],
            ['from' => 5, 'to' => 'INF', 'price' => 12],
        ]
    ];

    expect(makeShippingCalculator()->getShippingAmountFromPriceData($order, $priceData))->toEqual(12);
});

it('returns TBC for to-be-confirmed pricing', function () {
    expect(makeShippingCalculator()->getShippingAmountFromPriceData(new Order(), ['type' => 'TBC']))->toBe('TBC');
});

it('matches UK zone postcodes whatever their case and spacing, without catching mainland postcodes typed without a space', function () {
    $highlands = new ShippingZone(['slug' => 'z1', 'name' => 'Zone 1', 'territories' => [[
        'country_code'          => 'GB',
        'included_postal_codes' => '/^((JE|GG|BT|IM|KW|HS|ZE|IV)\d+)|AB(37|38)|AB[4-5][0-9]|FK(17|18|19|20|21)|PA[2-8][0-9]|PH((15|16|17|18|19)|[2-5][0-9])|KA(27|28)|PO[3-4][0-9]|TR(21|22|23|24|25)\s.{3}$/',
    ]]]);

    foreach (['Ab53 5yg', 'ze2 9dt', 'bt1 1jq', ' Hs2  0ex ', 'iv169xj', 'TR21 0AB'] as $postalCode) {
        expect(CalculateOrderShipping::zoneCoversAddress($highlands, 'GB', $postalCode))->toBeTrue($postalCode);
    }
    foreach (['PA26PA', 'PA87HX', 'po49dj', 'PH15AB', 'FK17AB', 'KA27AB', 'SW1A 1AA'] as $postalCode) {
        expect(CalculateOrderShipping::zoneCoversAddress($highlands, 'GB', $postalCode))->toBeFalse($postalCode);
    }

    expect(CalculateOrderShipping::normalisePostalCode('ES', ' 07001 '))->toBe('07001')
        ->and(CalculateOrderShipping::normalisePostalCode('GB', null))->toBe('');
});

it('returns TBC when the estimated weight is above the last step', function () {
    $order                   = new Order();
    $order->estimated_weight = 50000;

    $priceData = [
        'type'  => 'Step Order Estimated Weight',
        'steps' => [
            ['from' => 0, 'to' => 5, 'price' => 6.50],
            ['from' => 5, 'to' => 30, 'price' => 12],
        ]
    ];

    expect(makeShippingCalculator()->getShippingAmountFromPriceData($order, $priceData))->toBe('TBC');
});

describe('HELP-5167 cancelled order summary', function () {
    $summary = fn () => [
        [['label' => 'Items', 'price_total' => '0.00']],
        [['label' => 'Charges', 'price_total' => '0.00'], ['label' => 'Shipping', 'price_total' => '2.79', 'is_tbc' => false]],
        [['label' => 'Net', 'price_total' => '2.79'], ['label' => 'Tax', 'price_total' => '0.56']],
        [['label' => 'Total', 'price_total' => '3.35']],
        'currency' => 'GBP',
    ];

    $order = function (\App\Enums\Ordering\Order\OrderStateEnum $state, string $goods): Order {
        $order               = new Order();
        $order->state        = $state;
        $order->goods_amount = $goods;

        return $order;
    };

    it('shows nothing charged on a cancelled order with no items left', function () use ($summary, $order) {
        $cleared = \App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary::run($order(\App\Enums\Ordering\Order\OrderStateEnum::CANCELLED, '0.00'), $summary());

        expect(collect($cleared)->filter(fn ($group) => is_array($group))->flatten(1)->pluck('price_total')->unique()->all())->toBe([0])
            ->and($cleared[0][0]['label'])->toBe('Items')
            ->and($cleared['currency'])->toBe('GBP');
    });

    it('keeps the amounts of a cancelled order that still has items, and of a live order', function () use ($summary, $order) {
        expect(\App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary::run($order(\App\Enums\Ordering\Order\OrderStateEnum::CANCELLED, '60.47'), $summary()))->toBe($summary())
            ->and(\App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary::run($order(\App\Enums\Ordering\Order\OrderStateEnum::PICKED, '0.00'), $summary()))->toBe($summary());

        $servicesOnly                  = $order(\App\Enums\Ordering\Order\OrderStateEnum::CANCELLED, '0.00');
        $servicesOnly->services_amount = '9287.08';
        $keptDeposit                   = $order(\App\Enums\Ordering\Order\OrderStateEnum::CANCELLED, '0.00');
        $keptDeposit->payment_amount   = '20.00';

        expect(\App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary::run($servicesOnly, $summary()))->toBe($summary())
            ->and(\App\Actions\Ordering\Order\UI\ClearCancelledOrderSummary::run($keptDeposit, $summary()))->toBe($summary());
    });
});
