<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Sep 2026 10:00:00 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace Tests\Unit;

use App\Actions\Dropshipping\Allegro\Product\ProposeAllegroProduct;
use App\Actions\Dropshipping\Allegro\Product\StoreProductToAllegro;
use App\Actions\Dropshipping\Allegro\Product\UploadProductImageToAllegro;
use App\Actions\Dropshipping\Allegro\User\ProcessShippingRates;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\ProductCategory;
use App\Models\Dropshipping\AllegroUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\Portfolio;
use App\Models\Helpers\Media;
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

test('a description reaches Allegro with only the tags it takes, each where it takes them', function (string $description, string $expected) {
    expect((new AllegroUser())->sanitizeAllegroDescription($description))->toBe($expected);
})->with([
    'bold inside a list' => [
        '<p>Use with a <a href="https://x.test"><span style="color: red"><strong>burner</strong></span></a>.</p><p><br></p><ul style="padding: 0"><li style="text-align: justify;">Burn time: <strong>20 minutes.</strong> </li><li><p>Hand made &amp; <em>slow</em></p></li></ul>',
        '<p>Use with a <b>burner</b>.</p><ul><li>Burn time: 20 minutes.</li><li>Hand made &amp; slow</li></ul>',
    ],
    'line break with a style' => ['<p>First.<br style="color: red">Second.</p>', '<p>First. Second.</p>'],
    'paragraph with a style'  => ['<p style="text-align: left;">Serene</p>', '<p>Serene</p>'],
    'loose text and headings' => ['Loose <strong>bold</strong><h3>Set <b>Includes</b>:</h3><ol><li>1x Teapot</li></ol>tail', '<p>Loose <b>bold</b></p><h2>Set Includes:</h2><ol><li>1x Teapot</li></ol><p>tail</p>'],
    'nested bold'             => ['<p><strong>Benefits of <strong>Dhoop</strong>:</strong><strong>&nbsp;</strong></p>', '<p><b>Benefits of Dhoop:</b></p>'],
    'nested list'             => ['<ul><li>Box<ul><li>Lid</li><li>Base</li></ul></li></ul>', '<ul><li>Box Lid Base</li></ul>'],
    'list inside bold'        => ['<strong><ul><li>5 < 6 &lt;b&gt;</li></ul></strong>', '<ul><li>5 &lt; 6 &lt;b&gt;</li></ul>'],
    'table'                   => ['<table><tbody><tr><td>Size</td><td>4cm</td></tr></tbody></table>', '<p>Size 4cm</p>'],
    'escaped closing tag'     => ['<p>Made in <em>India</em><\/p><p>Pine<\/p>', '<p>Made in India</p><p>Pine</p>'],
    'nothing to say'          => ['<p><br></p><p>&nbsp;</p>', '<p>No description available</p>'],
]);

test('a proposal carries at most 16 images, a name without no-break spaces and a 13 digit EAN', function () {
    $product = Mockery::mock(Product::class)->makePartial();
    $product->fill(['code' => 'HHS-01', 'barcode' => '05055796585908']);
    $product->setRelation('family', null);
    $product->shouldReceive('orderedImages')->andReturn(new Collection(array_fill(0, 18, new Media())));
    UploadProductImageToAllegro::shouldRun()->times(16)->andReturn(['location' => 'https://x.test/i.jpg']);

    $portfolio   = allegroTestPortfolio($product, ['customer_product_name' => "Bamboo Socks\u{00A0}- Lucky Cats\u{00A0}", 'customer_description' => 'Socks']);
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('proposeProduct')->once()->andReturnUsing(fn (array $productData) => $productData);

    $proposal = ProposeAllegroProduct::run($allegroUser, $portfolio, ['category_id' => '99', 'parameters' => ['parameters' => [
        ['id' => '225693', 'name' => 'EAN (GTIN)', 'type' => 'string', 'required' => true],
    ]]]);

    expect($proposal['images'])->toHaveCount(16)
        ->and($proposal['name'])->toBe('Bamboo Socks - Lucky Cats')
        ->and($proposal['parameters'])->toBe([['id' => '225693', 'values' => ['5055796585908']]]);
});

test('required volume, length/height and series are filled from what the product says, and stay unfilled otherwise', function () {
    $categoryParameters = [
        ['id' => '1', 'name' => 'Volume', 'type' => 'float', 'required' => true, 'unit' => 'l', 'restrictions' => ['precision' => 2]],
        ['id' => '2', 'name' => 'Capacity (ml)', 'type' => 'integer', 'required' => true, 'unit' => 'ml'],
        ['id' => '3', 'name' => 'Volume', 'type' => 'float', 'required' => true, 'unit' => 'cl', 'restrictions' => ['precision' => 1]],
        ['id' => '4', 'name' => 'Length/height', 'type' => 'float', 'required' => true, 'unit' => 'cm', 'restrictions' => ['precision' => 1]],
        ['id' => '5', 'name' => 'Series', 'type' => 'string', 'required' => true],
        ['id' => '6', 'name' => 'Volume', 'type' => 'dictionary', 'required' => true, 'dictionary' => [['id' => '6_1', 'value' => '500 ml'], ['id' => '6_2', 'value' => '1000 ml']]],
    ];

    $teapot = allegroTestProduct(['name' => 'Glass Infuser Teapot - 850ml', 'marketing_dimensions' => ['l' => 0.05, 'w' => 0.05, 'h' => 0.3]]);
    $teapot->setRelation('family', new ProductCategory(['name' => 'Glass Teapots']));

    $parasol = allegroTestProduct(['name' => 'Parasol - 40cm', 'marketing_dimensions' => ['l' => 0.68, 'w' => 0.4, 'h' => 0]]);
    $parasol->setRelation('family', null);

    $teapotParameters = proposeAllegroProductWithParameters($teapot, $categoryParameters);

    expect(Arr::pluck($teapotParameters, 'values', 'id'))->toBe([
        '1' => ['0.85'], '2' => ['850'], '4' => ['30'], '5' => ['Glass Teapots'], '6' => null,
    ])->and(Arr::last($teapotParameters)['valuesIds'])->toBe(['6_1'])
        ->and(Arr::pluck(proposeAllegroProductWithParameters($parasol, $categoryParameters), 'values', 'id'))->toBe([
            '2' => ['10'], '4' => ['68'], '6' => null,
        ]);
});

test('the category is asked for with the next name when Allegro has none for the sub-department', function () {
    $allegroUser = Mockery::mock(AllegroUser::class)->makePartial();
    $allegroUser->shouldReceive('getRecommendedCategory')->with('Collectables & Statues')->andReturn(['matchingCategories' => []]);
    $allegroUser->shouldReceive('getRecommendedCategory')->with('Mini Sitting Buddha')->andReturn(['matchingCategories' => [['id' => '77']]]);

    $storeProductToAllegro = new StoreProductToAllegro();

    expect($storeProductToAllegro->recommendedCategoryId($allegroUser, ['Collectables & Statues', 'Mini Sitting Buddha', 'Mini Sitting Buddha', null]))->toBe('77')
        ->and(fn () => $storeProductToAllegro->recommendedCategoryId($allegroUser, [null, 'Collectables & Statues']))
        ->toThrow(\Exception::class, 'Allegro has no matching category for "Collectables & Statues".');

    $allegroUser->shouldReceive('getRecommendedCategory')->with('Resins')->andReturn(['message' => 'Too many requests']);

    expect(fn () => $storeProductToAllegro->recommendedCategoryId($allegroUser, ['Resins', 'Mini Sitting Buddha']))
        ->toThrow(\Exception::class, 'Too many requests');
});

test('a catalogue product named with our product code is ours, and one named with a sibling code is not', function () {
    $storeProductToAllegro = new StoreProductToAllegro();
    $catalogueProduct      = ['name' => 'Set AgnesOrganic ACWM-03/sztuka', 'parameters' => []];
    $ourNames              = ['Box of 8 Wax Melts - Fell Berry'];

    expect($storeProductToAllegro->catalogueProductIsOurs($catalogueProduct, 'ACWM-03', $ourNames))->toBeTrue()
        ->and($storeProductToAllegro->catalogueProductIsOurs($catalogueProduct, 'ACWM-03DS', $ourNames))->toBeTrue()
        ->and($storeProductToAllegro->catalogueProductIsOurs($catalogueProduct, 'ACWM-02', $ourNames))->toBeFalse()
        ->and($storeProductToAllegro->catalogueProductIsOurs(['name' => 'Set ACWM-031'], 'ACWM-03', $ourNames))->toBeFalse()
        ->and($storeProductToAllegro->catalogueProductIsOurs(['name' => 'Ceramic Scented Burner Ancient Wisdom 20 cm'], 'AATOM-43', ['Futuristic Ribbed Aroma Diffuser']))->toBeFalse();
});
