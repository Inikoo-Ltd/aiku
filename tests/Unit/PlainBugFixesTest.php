<?php

use App\Actions\Catalogue\Product\UI\ShowProduct;
use App\Actions\Helpers\TaxNumber\ValidateGBTaxNumber;
use App\Actions\Inventory\OrgStock\UI\ShowOrgStock;
use App\Actions\Masters\MasterAsset\UI\ShowMasterProduct;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterDepartment;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterFamily;
use App\Actions\Masters\MasterProductCategory\UI\ShowMasterSubDepartment;
use App\Enums\Helpers\TaxNumber\TaxNumberStatusEnum;
use App\Enums\Helpers\TaxNumber\TaxNumberValidationTypeEnum;
use App\Enums\Production\Production\ProductionStateEnum;
use App\Models\Catalogue\Product;
use App\Models\Helpers\TaxNumber;
use App\Models\Inventory\OrgStock;
use App\Models\Masters\MasterAsset;
use App\Models\Masters\MasterProductCategory;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;

test('previous and next links show the code of a neighbour that has no name', function (string $pageClass, string $modelClass) {
    $label = fn (?string $name) => (new ReflectionMethod($pageClass, 'getNavigationLabel'))
        ->invoke(new $pageClass(), (new $modelClass())->forceFill(['code' => 'ABC', 'name' => $name]));

    expect($label(null))->toBe('ABC')
        ->and($label('Blue candle'))->toBe('Blue candle');
})->with([
    'product'               => [ShowProduct::class, Product::class],
    'org stock'             => [ShowOrgStock::class, OrgStock::class],
    'master product'        => [ShowMasterProduct::class, MasterAsset::class],
    'master department'     => [ShowMasterDepartment::class, MasterProductCategory::class],
    'master sub department' => [ShowMasterSubDepartment::class, MasterProductCategory::class],
    'master family'         => [ShowMasterFamily::class, MasterProductCategory::class],
]);

test('validating a tax number that has no owner records no audit and does not fail', function () {
    Event::fake([AuditCustom::class]);

    $taxNumber = (new TaxNumber())->forceFill([
        'number'       => '123456789',
        'country_code' => 'GB',
        'status'       => TaxNumberStatusEnum::VALID,
    ]);

    ValidateGBTaxNumber::make()->deployTaxValidationCustomAudit($taxNumber->replicate(), $taxNumber, TaxNumberValidationTypeEnum::BASIC);

    Event::assertNotDispatched(AuditCustom::class);
});

test('production states have readable labels', function (string $state, string $label) {
    expect(ProductionStateEnum::label($state))->toBe($label);
})->with([
    ['in_process', 'In Process'],
    ['open', 'Open'],
    ['closing_down', 'Closing Down'],
    ['closed', 'Closed'],
    ['something_else', 'something_else'],
]);

test('a production that is closing down has its own icon and not the default one', function () {
    expect(ProductionStateEnum::stateIcon('closing_down'))->toBe([
        'tooltip' => 'Closing Down',
        'icon'    => 'fal fa-do-not-enter',
        'class'   => 'text-gray-300',
    ]);
});
