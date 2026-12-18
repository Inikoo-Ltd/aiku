<?php

use App\Actions\Dispatching\Shipment\ApiCalls\CallApiDpdSkShipping;
use App\Models\Dispatching\Shipper;

it('sends DPD SK the address text that does not fit in the street', function (string $line1, ?string $line2, string $street, string $streetDetail) {
    $params = (new ReflectionMethod(CallApiDpdSkShipping::class, 'prepareShipmentParams'))->invoke(
        new CallApiDpdSkShipping(),
        new Shipper(),
        [
            'reference'       => 'DN-1234',
            'shipping_notes'  => '',
            'to_contact_name' => 'Jan Novak',
            'to_phone'        => '+421900000000',
            'to_address'      => ['address_line_1' => $line1, 'address_line_2' => $line2, 'postal_code' => '81101', 'country_code' => 'SK'],
        ],
        []
    );

    expect($params['params']['shipment']['addressRecipient'])->toMatchArray(['street' => $street, 'streetDetail' => $streetDetail])
        ->and(json_encode($params))->toBeString();
})->with([
    'both lines fit'                  => ['Hlavna 1', 'Floor 2', 'Hlavna 1', 'Floor 2'],
    'exactly 35 characters'           => [str_repeat('a', 35), null, str_repeat('a', 35), ''],
    'long first line'                 => ['Example Garden Street, Building 12 Sector 3', null, 'Example Garden Street, Building 12', 'Sector 3'],
    'long second line'                => ['Hlavna 1', 'warehouse at the back, ring the green bell', 'Hlavna 1 warehouse at the back,', 'ring the green bell'],
    'no space after the comma'        => ['Example Garden Street 12,Sampletown,Region,12345', '', 'Example Garden Street 12,', 'Sampletown,Region,12345'],
    'same long line twice'            => ['Example Garden Street, Building 12 Sector 3', 'Example Garden Street, Building 12 Sector 3', 'Example Garden Street, Building 12', 'Sector 3'],
    'cyrillic'                        => ['София, Примерен булевард 100, Магазин Пример', null, 'София, Примерен булевард 100,', 'Магазин Пример'],
    'one word longer than the field'  => [str_repeat('ž', 40), null, str_repeat('ž', 35), str_repeat('ž', 5)],
    'too long keeps the second line'  => ['Example Business Park, crossing of First and Second Road', 'Real Street 1323/28', 'Example Business Park, crossing of', 'Real Street 1323/28'],
    'too long without a second line'  => [str_repeat('abcd ', 20), null, trim(str_repeat('abcd ', 7)), trim(str_repeat('abcd ', 7))],
]);
