<?php

/*
 * Created: Tue, 22 Sep 2026
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Accounting\Payment\StorePayment;
use App\Actions\Accounting\TopUp\StoreTopUp;
use App\Actions\CRM\Customer\StoreCustomer;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Ordering\Order\StoreOrder;
use App\Actions\Web\Website\LaunchWebsite;
use App\Actions\Web\Website\UI\DetectWebsiteFromDomain;
use App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum;
use App\Enums\CRM\Customer\CustomerStatusEnum;
use App\Enums\Web\Website\WebsiteStateEnum;
use App\Http\Middleware\SendNoBareRecords;
use App\Models\Accounting\Payment;
use App\Models\Accounting\TopUp;
use App\Models\CRM\Customer;
use App\Models\Ordering\Order;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

uses()->group('ui');

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->shop         = createShop()[2];
    $this->website      = createWebsite($this->shop);
    if ($this->website->state != WebsiteStateEnum::LIVE) {
        LaunchWebsite::make()->action($this->website);
    }

    $this->customer = createCustomer($this->shop);
    $this->customer->update(['status' => CustomerStatusEnum::APPROVED]);
    $this->webUser = createWebUser($this->customer);

    Config::set(
        'inertia.pages.paths',
        [resource_path('js/Pages/Retina')]
    );

    DetectWebsiteFromDomain::mock()
        ->shouldReceive('handle')
        ->with('localhost')
        ->andReturn($this->website);
});

test('an unknown order keeps a signed in customer inside retina', function () {
    actingAs($this->webUser, 'retina');
    app()->detectEnvironment(fn () => 'production');

    try {
        $response = $this->get('/app/orders/faq');
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect($response->headers->get('location'))->toBeNull();

    $response->assertStatus(404)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Errors/Error'));
});

function topUpFor(Customer $customer, string $reference): TopUp
{
    GetCurrencyExchange::shouldRun()->andReturn(1);

    $paymentAccount = $customer->shop->paymentAccountShops()->where('type', PaymentAccountTypeEnum::ACCOUNT)->first()->paymentAccount;
    $payment        = StorePayment::make()->action(customer: $customer, paymentAccount: $paymentAccount, modelData: Payment::factory()->definition());

    return StoreTopUp::make()->action($payment, ['amount' => 10, 'reference' => $reference]);
}

test('a customer can download their own top up receipt', function () {
    $topUp = topUpFor($this->customer, 'RTU-OWN');

    actingAs($this->webUser, 'retina');

    $response = $this->get(route('retina.top_up.single_top_up_pdf.export', $topUp->slug))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

test('a customer cannot download another customer top up receipt', function () {
    $otherCustomer = StoreCustomer::make()->action($this->shop, Customer::factory()->definition());
    $topUp         = topUpFor($otherCustomer, 'RTU-OTHER');

    actingAs($this->webUser, 'retina');

    $this->get(route('retina.top_up.single_top_up_pdf.export', $topUp->slug))
        ->assertNotFound();
});

test('a customer gets a record back without its relations, staff notes or margins, a form save goes back to the page, and a shaped reply is left as it is', function () {
    $basket = StoreOrder::make()->action($this->customer, Order::factory()->definition());
    DB::table('customers')->where('id', $this->customer->id)->update(['internal_notes' => 'STAFF NOTE', 'warehouse_internal_notes' => 'STAFF NOTE']);
    DB::table('orders')->where('id', $basket->id)->update(['internal_notes' => 'STAFF NOTE', 'private_warehouse_note' => 'STAFF NOTE']);

    actingAs($this->webUser, 'retina');

    $profile = $this->getJson('/app/profile')->assertOk();
    expect($profile->getContent())->not->toContain('STAFF NOTE')
        ->and($profile->json('id'))->toBe($this->webUser->id)
        ->and($profile->json())->not->toHaveKeys(['customer', 'data', 'password']);

    $settings = $this->patchJson('/app/models/settings', [])->assertOk();
    expect($settings->getContent())->not->toContain('STAFF NOTE')
        ->and($settings->json('id'))->toBe($this->customer->id)
        ->and($settings->json())->not->toHaveKeys(['shop', 'organisation', 'internal_notes', 'warehouse_internal_notes']);

    $order = $this->patchJson('/app/models/order/'.$basket->id, ['customer_notes' => 'Leave it with the neighbour'])->assertOk();
    expect($order->getContent())->not->toContain('STAFF NOTE')
        ->and($order->json('id'))->toBe($basket->id)
        ->and($order->json('customer_notes'))->toBe('Leave it with the neighbour')
        ->and($order->json())->not->toHaveKeys(['shop', 'customer', 'organisation', 'internal_notes', 'private_warehouse_note', 'margin', 'profit_amount', 'commission_amount', 'payment_data']);

    Route::patch('/app/bare-record-for-staff', fn () => Order::with('customer')->find($basket->id))->middleware(SendNoBareRecords::class.':'.SendNoBareRecords::STAFF);
    Route::post('/app/shaped-record', fn () => new class (Order::with('customer')->find($basket->id)) extends JsonResource {
        public function toArray($request): array
        {
            return ['id' => $this->id, 'internal_notes' => $this->internal_notes, 'customer' => ['id' => $this->customer->id]];
        }
    })->middleware(SendNoBareRecords::class);

    $this->from('/app/basket')->patch('/app/bare-record-for-staff', [], ['X-Inertia' => 'true'])->assertStatus(303)->assertRedirect('/app/basket');
    $this->patchJson('/app/bare-record-for-staff')->assertOk()->assertJsonPath('internal_notes', 'STAFF NOTE')->assertJsonPath('customer.id', $this->customer->id);
    $this->postJson('/app/shaped-record')->assertOk()->assertJsonPath('data.internal_notes', 'STAFF NOTE')->assertJsonPath('data.customer.id', $this->customer->id);
});

test('a sub-user refused a main user only page is told which login opens it', function () {
    $mainUsername = $this->customer->webUsers()->where('is_root', true)->value('username');
    $subUser      = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($this->customer, [
        'username' => 'sub-user-403',
        'email'    => 'sub-user-403@testmail.com',
        'password' => 'test',
        'is_root'  => false,
    ]);

    actingAs($subUser, 'retina');
    app()->detectEnvironment(fn () => 'production');

    try {
        $response = $this->get(route('retina.sysadmin.settings.edit'));
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    $response->assertForbidden()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Errors/Error')
            ->where('error.description', fn (string $description) => str_contains($description, $mainUsername) && str_contains($description, 'sub-user-403')));
});

test('a spanish sub-user refused a main user only page reads it in spanish with every main login named', function () {
    $mainUsername = $this->customer->webUsers()->where('is_root', true)->value('username');
    \App\Actions\CRM\WebUser\StoreWebUser::make()->action($this->customer, [
        'username' => 'second-main-403',
        'email'    => 'second-main-403@testmail.com',
        'password' => 'test',
        'is_root'  => true,
    ]);
    $subUser = \App\Actions\CRM\WebUser\StoreWebUser::make()->action($this->customer, [
        'username' => 'sub-user-403-es',
        'email'    => 'sub-user-403-es@testmail.com',
        'password' => 'test',
        'is_root'  => false,
    ]);
    $subUser->update(['language_id' => \App\Models\Helpers\Language::where('code', 'es')->value('id')]);

    actingAs($subUser, 'retina');
    app()->detectEnvironment(fn () => 'production');

    try {
        $responses = collect(['retina.sysadmin.settings.edit', 'retina.sysadmin.web-users.index'])->map(fn (string $routeName) => $this->get(route($routeName)));
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    $responses->each(fn ($response) => $response->assertForbidden()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Errors/Error')
            ->where('error.title', 'Solo para el usuario principal')
            ->where('error.description', fn (string $description) => str_contains($description, "$mainUsername / second-main-403") && str_contains($description, 'sub-user-403-es'))));
});
