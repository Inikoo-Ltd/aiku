<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Sep 2026 10:00:00 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace Tests\Unit;

use App\Actions\Dropshipping\Allegro\Product\ProposeAllegroProduct;
use App\Actions\Dropshipping\Allegro\Product\StoreProductToAllegro;
use App\Actions\Dropshipping\Allegro\User\ProcessShippingRates;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use App\Actions\Dropshipping\Allegro\Product\CheckAllegroPortfolio;
use App\Actions\Dropshipping\Portfolio\UpdatePortfolio;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Queue;
use Lorisleiva\Actions\Decorators\JobDecorator;
use App\Actions\Dropshipping\Allegro\Product\UpdateInventoryAllegro;
use App\Actions\Dropshipping\Portfolio\Logs\StorePlatformPortfolioLog;
use App\Actions\Dropshipping\Portfolio\Logs\UpdatePlatformPortfolioLog;
use App\Models\Dropshipping\PlatformPortfolioLogs;
use App\Enums\Ordering\PlatformLogs\PlatformPortfolioLogsStatusEnum;
use Mockery;

function allegroTestProduct(array $attributes): Product
{
    $product = Mockery::mock(Product::class)->makePartial();
    $product->fill($attributes);
    $product->shouldReceive('orderedImages')->andReturn(new Collection());

    return $product;
}

function allegroTestPortfolio(Product $product, array $attributes): Portfolio
{
    $customerSalesChannel = Mockery::mock(CustomerSalesChannel::class)->makePartial();
    $customerSalesChannel->shouldReceive('productTextsLocale')->andReturnNull();

    $portfolio = new Portfolio($attributes);
    $portfolio->setRelation('item', $product);
    $portfolio->setRelation('customerSalesChannel', $customerSalesChannel);

    return $portfolio;
}

test('a product proposal sends the shipping weight and real dimensions in the units of each Allegro parameter', function () {
    $product = allegroTestProduct([
        'code'                 => 'jcg-05',
        'gross_weight'         => 1371,
        'marketing_weight'     => 430,
        'marketing_dimensions' => ['l' => 0.26, 'w' => 0.32, 'h' => 0.125, 'type' => 'rectangular', 'units' => 'cm'],
    ]);
    $product->setRelation('family', null);

    $portfolio = allegroTestPortfolio($product, ['customer_product_name' => 'Jasmine Candle', 'customer_description' => 'Candle']);

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('proposeProduct')->once()->andReturnUsing(fn (array $productData) => $productData);

    $categoryParameters = ['parameters' => [
        ['id' => '1', 'name' => 'Waga produktu z opakowaniem jednostkowym', 'type' => 'float', 'required' => true, 'unit' => 'kg', 'restrictions' => ['precision' => 3]],
        ['id' => '2', 'name' => 'Szerokość produktu', 'type' => 'integer', 'required' => true, 'unit' => 'cm', 'restrictions' => []],
        ['id' => '3', 'name' => 'Wysokość produktu', 'type' => 'float', 'required' => true, 'unit' => 'mm', 'restrictions' => ['precision' => 1]],
        ['id' => '4', 'name' => 'Długość produktu', 'type' => 'float', 'required' => true, 'unit' => 'cm', 'restrictions' => ['precision' => 2]],
        ['id' => '5', 'name' => 'Waga netto', 'type' => 'float', 'required' => false, 'unit' => 'g', 'restrictions' => []],
    ]];

    $proposal = ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '99', 'parameters' => $categoryParameters]);

    expect(Arr::pluck($proposal['parameters'], 'values', 'id'))->toBe([
        '1' => ['1.371'],
        '2' => ['32'],
        '3' => ['125'],
        '4' => ['26'],
    ]);
});

test('a German description reaches Allegro with its umlauts, ß and dashes intact', function () {
    $product = allegroTestProduct(['code' => 'WCS-14']);
    $product->setRelation('family', null);

    $portfolio = allegroTestPortfolio($product, [
        'customer_product_name' => 'Dubai Schlagsahne Seife - Smaragdtrüffel 120g',
        'customer_description'  => '<p><strong>luxuriöse Textur, auffälliges Aussehen</strong> – Größe & Duft<br>Schön grün</p>',
    ]);

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('proposeProduct')->once()->andReturnUsing(fn (array $productData) => $productData);

    $proposal = ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '99']);

    expect($proposal['description']['sections'][0]['items'][0]['content'])
        ->toBe('<p><b>luxuriöse Textur, auffälliges Aussehen</b> – Größe &amp; Duft Schön grün</p>')
        ->and($proposal['name'])->toBe('Dubai Schlagsahne Seife - Smaragdtrüffel 120g');
});

function proposeAllegroProductWithParameters(Product $product, array $parameters): array
{
    $portfolio = allegroTestPortfolio($product, ['customer_product_name' => 'Wall Lamp', 'customer_description' => 'Lamp']);

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('proposeProduct')->once()->andReturnUsing(fn (array $productData) => $productData);

    return ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '99', 'parameters' => ['parameters' => $parameters]])['parameters'];
}

test('a dictionary parameter with no product value picks the ambiguous value with a "Not specified" custom value', function () {
    $product = allegroTestProduct(['code' => 'NWaveL-01']);
    $product->setRelation('family', new ProductCategory(['name' => 'Wave Lamps']));

    $parameters = proposeAllegroProductWithParameters($product, [
        [
            'id'         => '10',
            'name'       => 'Thread type',
            'type'       => 'dictionary',
            'required'   => true,
            'dictionary' => [['id' => '10_1', 'value' => 'E27'], ['id' => '10_2', 'value' => 'E14'], ['id' => '10_99', 'value' => 'other']],
            'options'    => ['ambiguousValueId' => '10_99', 'customValuesEnabled' => true],
        ],
    ]);

    expect($parameters)->toBe([['id' => '10', 'valuesIds' => ['10_99'], 'values' => ['Not specified']]]);
});

test('a dictionary parameter that takes no custom value never picks the ambiguous value', function () {
    $product = allegroTestProduct(['code' => 'NWaveL-01']);
    $product->setRelation('family', null);

    $parameters = proposeAllegroProductWithParameters($product, [
        [
            'id'         => '11',
            'name'       => 'Bulb threads',
            'type'       => 'dictionary',
            'required'   => true,
            'dictionary' => [['id' => '11_99', 'value' => 'other'], ['id' => '11_1', 'value' => 'E27']],
            'options'    => ['ambiguousValueId' => '11_99', 'customValuesEnabled' => false],
        ],
    ]);

    expect($parameters)->toBe([['id' => '11', 'valuesIds' => ['11_1']]]);
});

test('a product value that matches the ambiguous value is still sent as its custom value', function () {
    $product = allegroTestProduct(['code' => 'NWaveL-01']);
    $product->setRelation('family', new ProductCategory(['name' => 'Other']));

    $parameters = proposeAllegroProductWithParameters($product, [
        [
            'id'         => '12',
            'name'       => 'Typ',
            'type'       => 'dictionary',
            'required'   => true,
            'dictionary' => [['id' => '12_1', 'value' => 'Desk lamp'], ['id' => '12_99', 'value' => 'other']],
            'options'    => ['ambiguousValueId' => '12_99', 'customValuesEnabled' => true],
        ],
    ]);

    expect($parameters)->toBe([['id' => '12', 'valuesIds' => ['12_99'], 'values' => ['Other']]]);
});

test('a custom value on a dictionary parameter is sent only with the ambiguous value', function () {
    $product = allegroTestProduct(['code' => 'NWaveL-01']);
    $product->setRelation('family', new ProductCategory(['name' => 'Wave Lamps']));

    $parameters = proposeAllegroProductWithParameters($product, [
        [
            'id'         => '20',
            'name'       => 'Typ',
            'type'       => 'dictionary',
            'required'   => true,
            'dictionary' => [['id' => '20_1', 'value' => 'Desk lamp'], ['id' => '20_99', 'value' => 'inny']],
            'options'    => ['ambiguousValueId' => '20_99', 'customValuesEnabled' => true],
        ],
        [
            'id'         => '21',
            'name'       => 'Rodzaj',
            'type'       => 'dictionary',
            'required'   => true,
            'dictionary' => [['id' => '21_1', 'value' => 'Wave Lamps'], ['id' => '21_99', 'value' => 'inny']],
            'options'    => ['ambiguousValueId' => '21_99', 'customValuesEnabled' => true],
        ],
    ]);

    expect($parameters)->toBe([
        ['id' => '20', 'valuesIds' => ['20_99'], 'values' => ['Wave Lamps']],
        ['id' => '21', 'valuesIds' => ['21_1']],
    ]);
});

test('required parameters are matched to the most specific product attribute', function () {
    $product = allegroTestProduct(['code' => 'NWaveL-01', 'tariff_code' => '94052040']);
    $product->setRelation('family', null);

    $parameters = proposeAllegroProductWithParameters($product, [
        ['id' => '30', 'name' => 'Customs tariff code', 'type' => 'string', 'required' => true],
        ['id' => '31', 'name' => 'Manufacturer code', 'type' => 'string', 'required' => true],
    ]);

    expect(Arr::pluck($parameters, 'values', 'id'))->toBe([
        '30' => ['94052040'],
        '31' => ['NWaveL-01'],
    ]);
});

test('a portfolio already live on Allegro is not uploaded again, so no duplicate offer is created', function () {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldNotReceive('createOffer', 'proposeProduct', 'getCategoryParameters');

    $customerSalesChannel = new CustomerSalesChannel();
    $customerSalesChannel->setRelation('user', $allegroUser);

    $portfolio = new Portfolio(['platform_product_id' => '19077641116', 'platform_status' => true]);
    $portfolio->setRelation('customerSalesChannel', $customerSalesChannel);

    expect(StoreProductToAllegro::run($portfolio))->toBe($portfolio);
});

test('a private Allegro seller refused a company-only delivery method gets our price list on the next usable method', function () {
    $prepaidToPoland = fn (string $id, ?string $dispatchCountry) => [
        'id'                       => $id,
        'paymentPolicy'            => 'IN_ADVANCE',
        'destinationCountry'       => 'PL',
        'dispatchCountry'          => $dispatchCountry,
        'marketplaces'             => ['allegro-pl'],
        'shippingRatesConstraints' => ['allowed' => true, 'firstItemRate' => ['currency' => 'PLN']],
    ];

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->setRelation('customerSalesChannel', (new CustomerSalesChannel())->forceFill(['slug' => 'cdeu-004423-allegro']));
    $allegroUser->shouldReceive('getDeliveryMethods')->andReturn(['deliveryMethods' => [
        ['paymentPolicy' => 'CASH_ON_DELIVERY'] + $prepaidToPoland('cash-on-delivery', 'SK'),
        $prepaidToPoland('inpost', null),
        $prepaidToPoland('dpd-company-only', 'SK'),
        $prepaidToPoland('poczta-polska', 'SK'),
    ]]);

    $triedMethods = [];
    $allegroUser->shouldReceive('createShippingRates')->andReturnUsing(function (array $data) use (&$triedMethods) {
        $methodId      = $data['rates'][0]['deliveryMethod']['id'];
        $triedMethods[] = $methodId;

        return $methodId === 'dpd-company-only'
            ? ['message' => 'Allegro DPD Courier Poland delivery option is available only for companies.']
            : ['id' => 'rates-1'];
    });

    $result = ProcessShippingRates::make()->handle($allegroUser, 'allegro-pl');

    expect($result)->toBe(['id' => 'rates-1'])
        ->and($triedMethods)->toBe(['dpd-company-only', 'poczta-polska']);
});

test('an upload links only to the Allegro catalogue product that carries our barcode, not the first search result', function () {
    $storeProductToAllegro = new StoreProductToAllegro();

    $otherProduct = ['id' => 'other', 'parameters' => [['id' => '225693', 'name' => 'EAN (GTIN)', 'values' => ['5901234123457']]]];
    $ourProduct   = ['id' => 'ours', 'parameters' => [['id' => '225693', 'name' => 'EAN (GTIN)', 'values' => ['05056368347337']]]];
    $flaggedGtin  = ['id' => 'flagged', 'parameters' => [['id' => '1', 'name' => 'Kód', 'values' => ['5056368347337'], 'options' => ['isGTIN' => true]]]];

    expect($storeProductToAllegro->catalogueProductWithBarcode([$otherProduct, $ourProduct], '5056368347337')['id'])->toBe('ours')
        ->and($storeProductToAllegro->catalogueProductWithBarcode([$otherProduct], '5056368347337'))->toBeNull()
        ->and($storeProductToAllegro->catalogueProductWithBarcode([['id' => 'no-parameters']], '5056368347337'))->toBeNull()
        ->and($storeProductToAllegro->catalogueProductHasBarcode($flaggedGtin, '5056368347337'))->toBeTrue()
        ->and($storeProductToAllegro->catalogueProductHasBarcode(['parameters' => [['name' => 'Model', 'values' => ['5056368347337']]]], '5056368347337'))->toBeFalse();
});

test('an upload is not listed under a catalogue product that carries our barcode but is another product', function () {
    $storeProductToAllegro = new StoreProductToAllegro();

    $helsinki = [
        'name'       => 'Ultrasonic USB Humidifier - Helsinki',
        'parameters' => [
            ['name' => 'EAN (GTIN)', 'values' => ['5056368347337']],
            ['name' => 'Manufacturer code', 'values' => ['AATOM-21']],
        ],
    ];
    $ourNames = ['Double (switchable) Essential Oil Waterless Nebulizer', 'Double (switchable) Essential Oil Waterless Nebulizer- USB to C'];

    expect($storeProductToAllegro->catalogueProductIsOurs($helsinki, 'AATOM-37', $ourNames))->toBeFalse()
        ->and($storeProductToAllegro->catalogueProductIsOurs(['name' => 'Waterless Nebulizer USB-C', 'parameters' => []], 'AATOM-37', $ourNames))->toBeTrue()
        ->and($storeProductToAllegro->catalogueProductIsOurs(['name' => 'Nebulizator bezwodny', 'parameters' => [['name' => 'Kod producenta', 'values' => ['aatom-37']]]], 'AATOM-37', $ourNames))->toBeTrue();
});

function allegroCheckedPortfolio(array $attributes, AllegroUser $allegroUser): array
{
    $portfolio = new Portfolio(array_merge(['platform_product_id' => '19118876760', 'platform_status' => true, 'exist_in_platform' => true], $attributes));
    $customerSalesChannel = new CustomerSalesChannel();
    $customerSalesChannel->setRelation('user', $allegroUser);
    $portfolio->setRelation('customerSalesChannel', $customerSalesChannel);

    $updates = new \ArrayObject();
    UpdatePortfolio::mock()
        ->shouldReceive('handle')
        ->andReturnUsing(function (Portfolio $portfolio, array $modelData) use ($updates) {
            $updates->append($modelData);

            return $portfolio;
        });

    return [$portfolio, $updates];
}

function allegroOfferResponse(int $status, array $body = []): Response
{
    return new Response(new Psr7Response($status, [], json_encode($body)));
}

test('an Allegro offer is live only when Allegro says its publication is ACTIVE, and otherwise the portfolio says why', function (array $offer, bool $live, ?string $reason) {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('getOfferResponse')->with('19118876760')->andReturn(allegroOfferResponse(200, $offer));

    [$portfolio, $updates] = allegroCheckedPortfolio([], $allegroUser);

    CheckAllegroPortfolio::run($portfolio);

    expect($updates)->toHaveCount(1)
        ->and($updates[0]['platform_status'])->toBe($live)
        ->and($updates[0]['exist_in_platform'])->toBeTrue()
        ->and($updates[0]['data']['allegro_publication']['status'])->toBe($offer['publication']['status'])
        ->and(Arr::get($updates[0], 'errors_response.message'))->toBe($reason);
})->with([
    'active'                => [['publication' => ['status' => 'ACTIVE']], true, null],
    'inactive with errors'  => [['publication' => ['status' => 'INACTIVE'], 'validation' => ['errors' => [['userMessage' => 'Missing return policy.']]]], false, 'Allegro did not activate this offer: Missing return policy.'],
    'inactive, no reason'   => [['publication' => ['status' => 'INACTIVE']], false, 'This offer is on Allegro but not active, and Allegro gave no reason.'],
    'ended for empty stock' => [['publication' => ['status' => 'ENDED', 'endedBy' => 'EMPTY_STOCK']], false, 'Allegro ended this offer because it ran out of stock. It is activated again when we have stock.'],
]);

test('an Allegro offer that is gone is marked missing, and an Allegro outage leaves the portfolio as it was', function () {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('getOfferResponse')->andReturn(allegroOfferResponse(404), allegroOfferResponse(503));

    [$portfolio, $updates] = allegroCheckedPortfolio([], $allegroUser);

    CheckAllegroPortfolio::run($portfolio);
    expect($updates)->toHaveCount(1)
        ->and($updates[0]['exist_in_platform'])->toBeFalse()
        ->and($updates[0]['platform_status'])->toBeFalse();

    CheckAllegroPortfolio::run($portfolio);
    expect($updates)->toHaveCount(1);
});

test('uploading a product whose Allegro offer still exists activates that offer instead of creating a second one', function () {
    Queue::fake();

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldNotReceive('createOffer');
    $allegroUser->shouldReceive('publishOffers')->once()->withArgs(fn ($commandId, $offerIds) => $offerIds === ['19118876760'])->andReturn([]);

    [$portfolio, $updates] = allegroCheckedPortfolio(['platform_status' => false], $allegroUser);

    StoreProductToAllegro::run($portfolio);

    expect($updates)->toHaveCount(1)
        ->and($updates[0]['data']['allegro_publication']['status'])->toBe('ACTIVATING')
        ->and($updates[0]['errors_response'])->toBe(['message' => CheckAllegroPortfolio::ACTIVATING_MESSAGE]);
    Queue::assertPushed(JobDecorator::class);
});

function allegroStockPush(array $offerAfterPatch, AllegroUser $allegroUser): \ArrayObject
{
    Queue::fake();
    StorePlatformPortfolioLog::mock()->shouldReceive('handle')->andReturn(new PlatformPortfolioLogs());
    UpdatePlatformPortfolioLog::mock()->shouldReceive('handle');

    $product = allegroTestProduct(['available_quantity' => 12]);
    $product->shouldReceive('isSellableThroughSalesChannels')->andReturn(true);

    $allegroUser->shouldReceive('updateOffer')->once()->andReturn($offerAfterPatch);

    $customerSalesChannel = Mockery::mock(CustomerSalesChannel::class)->makePartial();
    $customerSalesChannel->shouldReceive('update')->andReturnTrue();
    $customerSalesChannel->setRelation('user', $allegroUser);

    $portfolio = Mockery::mock(Portfolio::class)->makePartial();
    $portfolio->shouldReceive('update')->andReturnTrue();
    $portfolio->platform_product_id = '19118876760';
    $portfolio->setRelation('item', $product);
    $portfolio->setRelation('customerSalesChannel', $customerSalesChannel);

    $updates = new \ArrayObject();
    UpdatePortfolio::mock()->shouldReceive('handle')->andReturnUsing(function (Portfolio $portfolio, array $modelData) use ($updates) {
        $updates->append($modelData);

        return $portfolio;
    });

    UpdateInventoryAllegro::run($portfolio);

    return $updates;
}

test('a stock push with stock reactivates an offer Allegro ended for empty stock', function () {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('publishOffers')->once()->andReturn([]);

    $updates = allegroStockPush(['publication' => ['status' => 'ENDED', 'endedBy' => 'EMPTY_STOCK']], $allegroUser);

    expect($updates[0]['platform_status'])->toBeFalse()
        ->and($updates[1]['data']['allegro_publication']['status'])->toBe('ACTIVATING');
});

test('a stock push never reactivates an offer the seller ended', function () {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldNotReceive('publishOffers');

    $updates = allegroStockPush(['publication' => ['status' => 'ENDED', 'endedBy' => 'USER']], $allegroUser);

    expect($updates)->toHaveCount(1)
        ->and($updates[0]['errors_response']['message'])->toBe('This offer was ended on Allegro.');
});

test('a successful upload log that records the catalogue product carries no failure hint', function () {
    $answer = json_encode(['offer_id' => '1', 'catalogue_product' => ['id' => 'x', 'name' => 'Nebulizer']]);
    $hintFor = fn (PlatformPortfolioLogsStatusEnum $status) => \App\Http\Resources\Dropshipping\PlatformPortfolioLogsResource::make(
        (new PlatformPortfolioLogs())->forceFill(['status' => $status, 'response' => $answer])
    )->toArray(\Illuminate\Http\Request::create('/'))['response_hint'];

    expect($hintFor(PlatformPortfolioLogsStatusEnum::OK))->toBeNull()
        ->and($hintFor(PlatformPortfolioLogsStatusEnum::FAIL))->not->toBeNull();
});

test('the pack size fills the required number of pieces parameters, and other counts stay unfilled', function () {
    $product = allegroTestProduct(['code' => 'AATOM-11', 'units' => 6]);
    $product->setRelation('family', null);

    $parameters = proposeAllegroProductWithParameters($product, [
        ['id' => '40', 'name' => 'Number of pieces in the package', 'type' => 'integer', 'required' => true],
        ['id' => '41', 'name' => 'Number of items', 'type' => 'integer', 'required' => false, 'requiredForProduct' => true],
        ['id' => '42', 'name' => 'Number of shelves', 'type' => 'integer', 'required' => true],
    ]);

    expect(Arr::pluck($parameters, 'values', 'id'))->toBe([
        '40' => ['6'],
        '41' => ['6'],
    ]);
});

test('an offer under an existing catalogue product sends the required parameters that product lacks, each where it belongs', function () {
    $product = allegroTestProduct(['code' => 'AATOM-11', 'units' => 1]);
    $product->setRelation('family', new ProductCategory(['name' => 'Diffuser']));

    $portfolio = allegroTestPortfolio($product, ['customer_product_name' => 'Diffuser', 'customer_description' => 'Diffuser']);

    $categoryParameters = ['parameters' => [
        ['id' => '50', 'name' => 'Kind', 'type' => 'dictionary', 'required' => true, 'dictionary' => [['id' => '50_1', 'value' => 'Diffuser'], ['id' => '50_2', 'value' => 'Humidifier']]],
        ['id' => '51', 'name' => 'Number of pieces in the package', 'type' => 'integer', 'required' => true],
        ['id' => '52', 'name' => 'Condition', 'type' => 'string', 'required' => true, 'options' => ['describesProduct' => false]],
        ['id' => '53', 'name' => 'Line', 'type' => 'dictionary', 'required' => true, 'dictionary' => [['id' => '53_1', 'value' => 'Classic', 'dependsOnValueIds' => ['60_1']], ['id' => '53_2', 'value' => 'Pro', 'dependsOnValueIds' => ['60_2']]]],
    ]];

    $catalogueProduct = ['id' => 'ours', 'parameters' => [
        ['id' => '51', 'name' => 'Number of pieces in the package', 'values' => ['1']],
        ['id' => '60', 'name' => 'Series', 'valuesIds' => ['60_2']],
    ]];

    expect((new StoreProductToAllegro())->missingOfferParameters($portfolio, $categoryParameters, $catalogueProduct))->toBe([
        'product' => [['id' => '50', 'valuesIds' => ['50_1']], ['id' => '53', 'valuesIds' => ['53_2']]],
        'offer'   => [['id' => '52', 'values' => ['NEW']]],
    ]);
});

test('an Allegro offer is declared in the channel product language, and its safety text and empty description follow it whatever the session locale', function () {
    app()->setLocale('pl');

    $storeProductToAllegro = new StoreProductToAllegro();

    expect($storeProductToAllegro->getAllegroOfferLanguage('allegro-pl'))->toBe('en-US')
        ->and($storeProductToAllegro->getAllegroOfferLanguage('allegro-pl', 'pl'))->toBe('pl-PL')
        ->and($storeProductToAllegro->getAllegroOfferLanguage('allegro-cz', 'cs'))->toBe('cs-CZ')
        ->and($storeProductToAllegro->getAllegroOfferLanguage('allegro-pl', 'de'))->toBe('en-US')
        ->and($storeProductToAllegro->getAllegroOfferLanguage('allegro-hu', 'pl'))->toBe('hu-HU')
        ->and(__('This product is safe for use.', [], $storeProductToAllegro->allegroOfferTextLocale('en-US')))->toBe('This product is safe for use.')
        ->and(__('This product is safe for use.', [], $storeProductToAllegro->allegroOfferTextLocale('pl-PL')))->toBe('Ten produkt jest bezpieczny w użyciu.')
        ->and(__('This product is safe for use.', [], $storeProductToAllegro->allegroOfferTextLocale('hu-HU')))->toBe('This product is safe for use.');

    $product = allegroTestProduct(['code' => 'tea-01']);
    $product->setRelation('family', null);
    $portfolio = allegroTestPortfolio($product, ['customer_product_name' => 'Black Tea', 'customer_description' => null]);

    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('proposeProduct')->andReturnUsing(fn (array $productData) => $productData);

    $englishProposal = ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '1', 'parameters' => ['parameters' => []], 'language' => 'en-US']);
    $polishProposal  = ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '1', 'parameters' => ['parameters' => []], 'language' => 'pl-PL']);

    expect($englishProposal['description']['sections'][0]['items'][0]['content'])->toBe('<p>No description available</p>')
        ->and($polishProposal['language'])->toBe('pl-PL')
        ->and($polishProposal['description']['sections'][0]['items'][0]['content'])->toBe('<p>Brak opisu</p>');
});

test('Allegro order city is stored as the address locality', function () {
    $address = \App\Actions\Dropshipping\Allegro\Order\StoreAllegroOrder::make()->digestAllegroAddress([
        'delivery' => ['address' => ['street' => 'Ul. Prosta 1', 'zipCode' => '47-320', 'city' => 'Gogolin', 'countryCode' => 'PL']],
    ]);

    expect($address->locality)->toBe('Gogolin')
        ->and($address->administrative_area)->toBeNull()
        ->and($address->country_code)->toBe('PL');
});
