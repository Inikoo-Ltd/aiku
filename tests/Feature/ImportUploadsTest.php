<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

namespace Tests\Feature;

use App\Actions\CRM\Customer\ImportCustomers;
use App\Actions\CRM\Prospect\ImportShopProspects;
use App\Imports\CRM\ProspectImport;
use App\Imports\Dropshipping\CustomerSalesChannelPortfoliosImport;
use App\Actions\Dropshipping\CustomerSalesChannel\StoreCustomerSalesChannel;
use App\Actions\Dropshipping\Portfolio\ImportBulkPortfolios;
use App\Actions\Helpers\Upload\ImportUpload;
use App\Actions\Helpers\Upload\StoreUpload;
use App\Actions\HumanResources\Employee\ImportEmployees;
use App\Actions\Production\Artefact\ImportArtefact;
use App\Actions\Production\Production\StoreProduction;
use App\Actions\Production\RawMaterial\ImportRawMaterial;
use App\Actions\SysAdmin\Guest\ImportGuests;
use App\Enums\Helpers\Import\UploadRecordStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Http\Resources\Helpers\UploadProgressResource;
use App\Models\Helpers\Upload;
use App\Models\HumanResources\JobPosition;
use App\Models\Production\Production;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    list(
        $this->organisation,
        $this->user,
        $this->shop
    ) = createShop();

    $this->group = $this->organisation->group;
    setPermissionsTeamId($this->group->id);
    actingAs($this->user);

    $production = Production::first();
    if (!$production) {
        $production = StoreProduction::make()->action(
            $this->organisation,
            ['code' => 'IMPPROD', 'name' => 'Import Production']
        );
    }
    $this->production = $production;
});

function csvUpload(string $name, array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'import').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    return new UploadedFile($path, $name, 'text/csv', null, true);
}

test('import raw materials from file', function () {
    Storage::fake('local');

    $file = csvUpload('raw-materials.csv', [
        ['type', 'state', 'code', 'description', 'unit', 'unit_cost'],
        ['consumable', 'orphan', 'IMPRM1', 'Imported raw material', 'unit', '3.5'],
    ]);

    $upload = ImportRawMaterial::make()->handle($this->production, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->filename)->not->toBeNull()
        ->and($upload->original_filename)->toBe('raw-materials.csv')
        ->and($upload->group_id)->toBe($this->group->id)
        ->and($upload->organisation_id)->toBe($this->organisation->id)
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);
});

test('import artefacts from file', function () {
    Storage::fake('local');

    $file = csvUpload('artefacts.csv', [
        ['code', 'name'],
        ['IMPART1', 'Imported artefact'],
    ]);

    $upload = ImportArtefact::make()->handle($this->production, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->filename)->not->toBeNull()
        ->and($upload->original_filename)->toBe('artefacts.csv')
        ->and($upload->organisation_id)->toBe($this->organisation->id)
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);
});

test('import customers from file', function () {
    Storage::fake('local');

    $file = csvUpload('customers.csv', [
        ['shop', 'name', 'company', 'email', 'phone'],
        [$this->shop->slug, 'Imported Customer', 'Imported Co', 'imported.customer@example.com', ''],
    ]);

    $upload = ImportCustomers::make()->handle($this->group, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->filename)->not->toBeNull()
        ->and($upload->original_filename)->toBe('customers.csv')
        ->and($upload->group_id)->toBe($this->group->id)
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);
});

test('import prospects finds each column by its header, whatever the order, spacing or dashes', function () {
    Storage::fake('local');

    $file = csvUpload('prospects.csv', [
        ['Phone Number', 'E-Mail', 'Company', 'Full Name'],
        ['+44 7700 900111', 'header.match@example.com', 'Header Match Ltd', 'Hanna Header'],
        ['', 'no.name@example.com', 'Nameless Co', ''],
        ['', '', '', ''],
    ]);

    $upload = ImportShopProspects::make()->handle($this->shop, $file);
    $prospect = $this->shop->prospects()->where('email', 'header.match@example.com')->first();

    expect($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(1)
        ->and($prospect->contact_name)->toBe('Hanna Header')
        ->and($prospect->company_name)->toBe('Header Match Ltd')
        ->and($prospect->phone)->not->toBeNull()
        ->and(ProspectImport::normaliseHeader(' Contact-Name '))->toBe('contact_name');

    $updates = csvUpload('prospects-update.csv', [
        ['Email Address', 'Contact Name', 'ID Prospect Key'],
        ['header.match@example.com', 'Hanna Renamed', (string) $prospect->id],
        ['brand.new@example.com', 'Nora New', 'new'],
        ['ghost@example.com', 'Gus Ghost', '999999999'],
    ]);

    $upload = ImportShopProspects::make()->handle($this->shop, $updates);

    expect($upload->number_success)->toBe(2)
        ->and($upload->number_fails)->toBe(1)
        ->and($prospect->refresh()->contact_name)->toBe('Hanna Renamed')
        ->and($this->shop->prospects()->where('email', 'brand.new@example.com')->exists())->toBeTrue()
        ->and($this->shop->prospects()->where('email', 'ghost@example.com')->exists())->toBeFalse();
});

test('import prospects counts only filled rows and reports why rows failed', function () {
    Storage::fake('local');

    $file = csvUpload('prospects-reasons.csv', [
        ['Contact Name', 'Email'],
        ['Rita Reason', 'rita.reason@example.com'],
        ['Rita Again', 'rita.reason@example.com'],
        ['Bad Email', 'not-an-email'],
        ['', ''],
        ['', ''],
        ['', ''],
    ]);

    $upload = ImportShopProspects::make()->handle($this->shop, $file);

    $progress = UploadProgressResource::make($upload->refresh(), $this->user)->getArray();

    expect($upload->number_rows)->toBe(3)
        ->and($progress['total'])->toBe(3)
        ->and($progress['done'])->toBe(3)
        ->and($progress['fail_reasons'])->toHaveCount(2)
        ->and($progress['report_route'])->toBe([
            'name'       => 'grp.org.shops.show.crm.prospects.index',
            'parameters' => [
                'organisation' => $this->organisation->slug,
                'shop'         => $this->shop->slug,
                'tab'          => 'uploads',
            ],
        ])
        ->and($progress['show_route']['name'])->toBe('grp.helpers.uploads.records.show')
        ->and(collect($progress['fail_reasons'])->firstWhere('message', 'The email has already been taken.'))
        ->toBe(['message' => 'The email has already been taken.', 'count' => 1, 'rows' => [3]])
        ->and(collect($progress['fail_reasons'])->firstWhere('message', 'The email must be a valid email address.')['rows'])
        ->toBe([4]);
});

test('prospects uploads tab reports each upload with who uploaded it, and its rows load by status', function () {
    Storage::fake('local');

    $file = csvUpload('prospects-report.csv', [
        ['Contact Name', 'Email'],
        ['Ursula Upload', 'ursula.upload@example.com'],
        ['Ursula Twice', 'ursula.upload@example.com'],
    ]);

    $upload = ImportShopProspects::make()->handle($this->shop, $file);
    $upload->update(['user_id' => $this->user->id]);

    get(route('grp.org.shops.show.crm.prospects.index', [$this->organisation->slug, $this->shop->slug, 'tab' => 'uploads']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabs.navigation.uploads.icon', 'fal fa-upload')
            ->where('tabs.navigation.uploads.icon_badge', 'fal fa-clock')
            ->where('uploads.data.0.id', $upload->id)
            ->where('uploads.data.0.uploaded_by', $this->user->contact_name ?: $this->user->username)
            ->where('uploads.data.0.number_success', 1)
            ->where('uploads.data.0.fail_reasons.0.message', 'The email has already been taken.')
            ->where('uploads.data.0.fail_reasons.0.rows', [3]));

    getJson(route('grp.helpers.uploads.records.index', ['upload' => $upload->id, 'status' => 'failed']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.row_number', 3)
        ->assertJsonPath('data.0.values.email', 'ursula.upload@example.com')
        ->assertJsonPath('data.0.values.contact_name', 'Ursula Twice');
});

test('import employees from file', function () {
    Storage::fake('local');

    $position = JobPosition::where('organisation_id', $this->organisation->id)->firstOrFail();

    $file = csvUpload('employees.csv', [
        ['worker_number', 'alias', 'name', 'job_title', 'type', 'employment_type', 'work_email', 'starting_date', 'positions'],
        ['IMPEMP1', 'impe', 'Imported Employee', 'Tester', 'employee', 'full-time', 'imported.employee@example.com', '01-Jan-25', $position->slug],
    ]);

    $upload = ImportEmployees::make()->handle($this->organisation, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->filename)->not->toBeNull()
        ->and($upload->original_filename)->toBe('employees.csv')
        ->and($upload->organisation_id)->toBe($this->organisation->id)
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);
});

test('import guests from file', function () {
    Storage::fake('local');

    $position = JobPosition::where('group_id', $this->group->id)->where('scope', 'group')->firstOrFail();

    $file = csvUpload('guests.csv', [
        ['type', 'username', 'password', 'name', 'email', 'positions'],
        ['contractor', 'imported-guest', 'secret-password', 'Imported Guest', 'imported.guest@example.com', $position->slug],
    ]);

    $upload = ImportGuests::make()->handle($this->group, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->filename)->not->toBeNull()
        ->and($upload->original_filename)->toBe('guests.csv')
        ->and($upload->group_id)->toBe($this->group->id)
        ->and($upload->number_rows)->toBe(1)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(0);
});

test('import portfolios in customer sales channel from file, unknown sku fails its own row only', function () {
    Storage::fake('local');

    $customer = createCustomer($this->shop);

    list(, $product) = createProduct($this->shop);

    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->firstOrFail();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $customer,
        $platform,
        ['reference' => 'test_portfolio_import_reference']
    );

    $file = csvUpload('portfolios.csv', [
        ['Sku', 'Title'],
        [$product->code, $product->name],
        ['SKU-DOES-NOT-EXIST', 'Typo made by the client'],
    ]);

    $upload = ImportBulkPortfolios::make()->handle($customerSalesChannel, $file);

    expect($upload)->toBeInstanceOf(Upload::class)
        ->and($upload->original_filename)->toBe('portfolios.csv')
        ->and($upload->organisation_id)->toBe($this->organisation->id)
        ->and($upload->number_rows)->toBe(2)
        ->and($upload->number_success)->toBe(1)
        ->and($upload->number_fails)->toBe(1)
        ->and($customerSalesChannel->portfolios()->count())->toBe(1)
        ->and($customerSalesChannel->portfolios()->first()->item_id)->toBe($product->id)
        ->and(UploadProgressResource::make($upload, $this->user)->getArray()['report_route'])->toBeNull()
        ->and($upload->records()->where('status', UploadRecordStatusEnum::FAILED)->first()->errors)
        ->toContain('SKU not found in this shop.');
});

test('import portfolios from a file without a sku column fails its rows instead of the whole import', function () {
    Storage::fake('local');

    $customer = createCustomer($this->shop);

    list(, $product) = createProduct($this->shop);

    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->firstOrFail();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $customer,
        $platform,
        ['reference' => 'test_portfolio_import_no_sku_column']
    );

    $file = csvUpload('portfolios.csv', [
        ['Product code', 'Title'],
        [$product->code, $product->name],
    ]);

    $upload = ImportBulkPortfolios::make()->handle($customerSalesChannel, $file);

    expect($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(1)
        ->and($customerSalesChannel->portfolios()->count())->toBe(0)
        ->and($upload->records()->where('status', UploadRecordStatusEnum::FAILED)->first()->errors)
        ->toContain('The row does not contain a valid sku.');
});

test('import portfolios reports a sku belonging to another shop instead of a null error', function () {
    Storage::fake('local');

    $customer = createCustomer($this->shop);

    $otherShop = createOwnShop('portfolio-import-foreign-shop')[2];
    list(, $foreignProduct) = createProduct($otherShop);

    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->firstOrFail();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $customer,
        $platform,
        ['reference' => 'test_foreign_sku_reference']
    );

    $file = csvUpload('foreign-portfolios.csv', [
        ['Sku', 'Title'],
        [$foreignProduct->code, $foreignProduct->name],
    ]);

    $upload = ImportBulkPortfolios::make()->handle($customerSalesChannel, $file);

    $record = $upload->records()->where('status', UploadRecordStatusEnum::FAILED)->first();

    expect($upload->number_success)->toBe(0)
        ->and($upload->number_fails)->toBe(1)
        ->and($customerSalesChannel->portfolios()->count())->toBe(0)
        ->and($record->errors)->toContain('SKU not found in this shop.');
});

test('bulk import portfolios route is authorised for a crm user', function () {
    Storage::fake('local');

    $customer = createCustomer($this->shop);

    list(, $product) = createProduct($this->shop);

    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->firstOrFail();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        $customer,
        $platform,
        ['reference' => 'test_portfolio_import_route_reference']
    );

    $file = csvUpload('portfolios-route.csv', [
        ['Sku', 'Title'],
        [$product->code, $product->name],
    ]);

    $response = actingAs($this->user)->post(
        route('grp.models.customer_sales_channel.portfolios.bulk_import', $customerSalesChannel->id),
        ['file' => $file]
    );

    $response->assertStatus(201);
    expect($customerSalesChannel->portfolios()->count())->toBe(1);
});

test('upload records and file open only for the uploader or an org admin, and the uploads tab links only for them, INI-076', function () {
    Storage::fake('local');

    $file = csvUpload('prospects-permissions.csv', [
        ['Contact Name', 'Email'],
        ['Petra Permission', 'petra.permission@example.com'],
    ]);

    $upload = ImportShopProspects::make()->handle($this->shop, $file);
    $upload->update(['user_id' => $this->user->id]);

    $showUrl     = route('grp.helpers.uploads.records.show', $upload->id);
    $recordsUrl  = route('grp.helpers.uploads.records.index', $upload->id);
    $downloadUrl = route('grp.helpers.uploads.records.download', $upload->id);
    $uploadsTab  = route('grp.org.shops.show.crm.prospects.index', [$this->organisation->slug, $this->shop->slug, 'tab' => 'uploads']);

    $colleague = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($colleague, ["crm.{$this->shop->id}.prospects.view"]);
    get($showUrl)->assertForbidden();
    getJson($recordsUrl)->assertForbidden();
    get($downloadUrl)->assertForbidden();
    get($uploadsTab)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('uploads.data.0.id', $upload->id)
        ->where('uploads.data.0.records_route', null)
        ->where('uploads.data.0.download_route', null));

    actingAsUserWithOnlyPermissions($colleague, ["crm.{$this->shop->id}.prospects.view", "org-admin.{$this->organisation->id}"]);
    get($showUrl)->assertOk();
    getJson($recordsUrl)->assertOk();
    get($uploadsTab)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('uploads.data.0.records_route.name', 'grp.helpers.uploads.records.index'));

    actingAs($this->user);
    getJson($recordsUrl)->assertOk()->assertJsonPath('data.0.values.email', 'petra.permission@example.com');
});

test('fetching faire and wix products needs products edit of the shop, and the fetch button shows only to product editors, INI-076', function () {
    \Illuminate\Support\Facades\Queue::fake();

    $engine = $this->shop->engine;
    $this->shop->updateQuietly(['engine' => \App\Enums\Catalogue\Shop\ShopEngineEnum::FAIRE]);

    $productsUrl = route('grp.org.shops.show.catalogue.products.all_products.index', [$this->organisation->slug, $this->shop->slug]);
    $fetchUrls   = [
        route('grp.org.shops.show.catalogue.products.all_products.faire_products.index', [$this->organisation->slug, $this->shop->slug]),
        route('grp.org.shops.show.catalogue.products.all_products.wix_products.index', [$this->organisation->slug, $this->shop->slug]),
    ];

    $user = \App\Models\SysAdmin\User::factory()->create(['group_id' => $this->group->id, 'status' => true]);

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.view"]);
    foreach ($fetchUrls as $url) {
        get($url)->assertForbidden();
    }
    get($productsUrl)->assertInertia(fn (AssertableInertia $page) => $page->where('pageHead.actions', [[]]));

    actingAsUserWithOnlyPermissions($user, ["products.{$this->shop->id}.view", "products.{$this->shop->id}.edit"]);
    foreach ($fetchUrls as $url) {
        get($url)->assertSuccessful();
    }
    get($productsUrl)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('pageHead.actions.0.route.name', 'grp.org.shops.show.catalogue.products.all_products.faire_products.index'));

    $this->shop->updateQuietly(['engine' => $engine]);
});

test('a queued import writes its row errors in the language of whoever uploaded the file', function () {
    $platform = $this->group->platforms()->where('type', PlatformTypeEnum::MANUAL)->firstOrFail();

    $customerSalesChannel = StoreCustomerSalesChannel::make()->action(
        createCustomer($this->shop),
        $platform,
        ['reference' => 'test_portfolio_import_language']
    );

    $file = csvUpload('portfolios.csv', [
        ['Sku', 'Title'],
        ['SKU-DOES-NOT-EXIST', 'Typo made by the client'],
        ['', 'Code left empty by the client'],
    ]);
    $upload = StoreUpload::make()->fromFile($this->shop, $file, [
        'model'       => 'Portfolio',
        'customer_id' => $customerSalesChannel->customer_id,
        'parent_type' => $customerSalesChannel->getMorphClass(),
        'parent_id'   => $customerSalesChannel->id,
    ]);

    $path = Storage::disk('local')->putFileAs('tmp/uploads', $file, 'portfolio-import-language.csv');

    app()->setLocale('fr');
    $queuedJob = serialize(ImportUpload::makeJob($path, new CustomerSalesChannelPortfoliosImport($customerSalesChannel, $upload)));

    app()->setLocale('en');
    unserialize($queuedJob)->handle();

    expect($upload->records()->where('status', UploadRecordStatusEnum::FAILED)->pluck('errors')->flatten()->all())
        ->toEqualCanonicalizing(['SKU introuvable dans cette boutique.', 'La ligne ne contient pas de SKU valide.'])
        ->and(app()->getLocale())->toBe('en');
});
