<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 22 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Accounting\EInvoice\BuildUblInvoice;
use App\Actions\Accounting\EInvoice\IsInvoiceInEInvoiceScope;
use App\Actions\Accounting\EInvoice\PollEInvoiceTransmissions;
use App\Actions\Accounting\EInvoice\SendEInvoice;
use App\Actions\Accounting\EInvoice\VerifyCustomerDic;
use App\Models\Accounting\Invoice;
use App\Models\Accounting\InvoiceEInvoiceTransmission;
use App\Models\SysAdmin\Guest;
use App\Notifications\EInvoiceProblemNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses()->group('base');

beforeAll(function () {
    loadDBWithShop();
});

beforeEach(function () {
    list($this->organisation, , $this->shop) = createShop();
    $this->customer = createCustomer($this->shop);

    createInvoiceFor($this->customer, $this->shop, now()->toDateString(), 100);
    $this->invoice = Invoice::where('customer_id', $this->customer->id)->latest('id')->firstOrFail();

    config([
        'services.softip.url'             => 'https://softip.test',
        'services.softip.api_key'         => 'secret-key-'.uniqid(),
        'services.softip.organization_id' => null,
    ]);
    Cache::flush();
    Http::preventStrayRequests();
    $GLOBALS['softipRoutes'] = [];
    Http::fake(function (Request $request) {
        foreach ($GLOBALS['softipRoutes'] as $pattern => $response) {
            if (str_contains($request->url(), $pattern)) {
                return is_callable($response) ? $response($request) : $response;
            }
        }

        return Http::response(['errors' => [['message' => 'unexpected '.$request->url()]]], 404);
    });
    Notification::fake();

    app()->instance(IsInvoiceInEInvoiceScope::class, new class () extends IsInvoiceInEInvoiceScope {
        public function handle(Invoice $invoice): bool
        {
            return true;
        }
    });
    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            return '<Invoice>'.$invoice->reference.'</Invoice>';
        }
    });

    setPermissionsTeamId($this->organisation->group_id);
    $this->accountsUser = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->organisation->group,
        array_merge(Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $this->accountsUser->givePermissionTo("accounting.{$this->organisation->id}.edit");
    $this->accountsUser->refresh();
});

function softipFake(array $routes): void
{
    $GLOBALS['softipRoutes'] = $routes;
}

test('a finalised invoice in scope is sent with the key, a single-use idempotency key, the file and the invoice tag, and the call is logged without the key', function () {
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9001', 'status' => 'NEW', 'checksum' => 'abc'])]);

    $transmission = SendEInvoice::make()->handle($this->invoice);

    expect($transmission->status)->toBe('NEW')
        ->and($transmission->transaction_id)->toBe('9001')
        ->and($transmission->checksum)->toBe('abc')
        ->and($transmission->xml)->toBe('<Invoice>'.$this->invoice->reference.'</Invoice>')
        ->and($transmission->tag)->toBe($this->invoice->uuid ?: 'aiku-invoice-'.$this->invoice->id)
        ->and($transmission->final_at)->toBeNull();

    Http::assertSent(function (Request $request) use ($transmission) {
        $parts = collect($request->data())->keyBy('name');

        return $request->hasHeader('X-API-KEY', config('services.softip.api_key'))
            && $request->hasHeader('Idempotency-Key', $transmission->idempotency_key)
            && $request->isMultipart()
            && $parts['File']['contents'] === $transmission->xml
            && $parts['Tag']['contents'] === $transmission->tag;
    });

    $logged = DB::table('e_invoice_api_calls')->where('path', '/api/v1/document/send')->latest('id')->first();
    expect($logged->response_status)->toBe(200)
        ->and($logged->request.$logged->response)->not->toContain(config('services.softip.api_key'))
        ->and(json_decode($logged->request, true)['idempotency_key'])->toBe($transmission->idempotency_key);

    expect(SendEInvoice::make()->handle($this->invoice->refresh()))->toBeNull()
        ->and($this->invoice->eInvoiceTransmissions()->count())->toBe(1);
});

test('an invoice the UBL builder refuses is kept as not sent, nothing goes to the provider and the accounts team is told once', function () {
    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            throw new RuntimeException('Buyer has no Slovak VAT number to address it on Peppol');
        }
    });
    softipFake([]);
    setPermissionsTeamId(null);

    $transmission = SendEInvoice::make()->handle($this->invoice);

    expect($transmission->status)->toBe(InvoiceEInvoiceTransmission::NOT_BUILT)
        ->and($transmission->errorMessage())->toContain('no Slovak VAT number')
        ->and($transmission->final_at)->not->toBeNull();
    Http::assertNothingSent();
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);

    expect(InvoiceEInvoiceTransmission::summaryFor($this->invoice))->toMatchArray(['status' => 'NOT_BUILT', 'tone' => 'danger', 'attempts' => 1]);
});

test('a refused document is INVALID and a new attempt after it gets a new idempotency key', function () {
    softipFake(['/api/v1/document/send' => Http::response(['errors' => [['message' => 'BR-CO-15 total mismatch']]], 400)]);

    $first = SendEInvoice::make()->handle($this->invoice);
    expect($first->status)->toBe('INVALID')->and($first->errorMessage())->toContain('BR-CO-15');
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);

    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9002', 'status' => 'NEW', 'checksum' => 'x'])]);
    $second = SendEInvoice::make()->handle($this->invoice->refresh());

    expect($second->transaction_id)->toBe('9002')
        ->and($second->idempotency_key)->not->toBe($first->idempotency_key);
});

test('a 409 after a lost answer recovers the transaction by the invoice tag, skipping transactions other attempts hold', function () {
    $tag = $this->invoice->uuid ?: 'aiku-invoice-'.$this->invoice->id;
    InvoiceEInvoiceTransmission::create([
        'organisation_id' => $this->organisation->id, 'invoice_id' => $this->invoice->id, 'provider' => 'softip',
        'idempotency_key' => (string)Str::uuid(), 'tag' => $tag, 'transaction_id' => '7000', 'status' => 'REJECTED', 'final_at' => now(), 'alerted_status' => 'REJECTED',
    ]);

    softipFake([
        '/api/v1/document/send'                => Http::response(['errors' => [['message' => 'Idempotency key already used']]], 409),
        '/api/v1/organization/logged-user'     => Http::response(['organizations' => [['id' => 55]], 'nextPageToken' => '']),
        '/api/v1/out-transaction/by-state/55'  => Http::response(['transactions' => [['id' => 7000, 'status' => 'REJECTED', 'tag' => $tag], ['id' => 7001, 'status' => 'SENT', 'tag' => $tag], ['id' => 7002, 'status' => 'SENT', 'tag' => 'another-invoice']], 'nextPageToken' => '']),
    ]);

    $transmission = SendEInvoice::make()->handle($this->invoice);

    expect($transmission->transaction_id)->toBe('7001')->and($transmission->status)->toBe('SENT');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'by-state/55') && str_contains($request->url(), 'tag='.urlencode($tag)));
});

test('a timeout keeps the row queued and polling resends it with the same key; delivery and refusal are polled, alerting once', function () {
    softipFake(['/api/v1/document/send' => Http::failedConnection('Operation timed out')]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    expect($transmission->status)->toBe(InvoiceEInvoiceTransmission::QUEUED)
        ->and($transmission->error['http_status'])->toBe(0)
        ->and($transmission->first_attempted_at)->not->toBeNull();
    Notification::assertNothingSent();

    $keys = [];
    softipFake([
        '/api/v1/document/send'        => function (Request $request) use (&$keys) {
            $keys[] = $request->header('Idempotency-Key')[0];

            return Http::response(['transactionId' => '8001', 'status' => 'NEW', 'checksum' => 'c']);
        },
        '/api/v1/out-transaction/8001' => Http::response(['id' => 8001, 'status' => 'REJECTED', 'events' => [['message' => 'Buyer refused']]]),
        '/api/v1/organization/logged-user' => Http::response(['organizations' => [['id' => 56]], 'nextPageToken' => '']),
        '/api/v1/out-transaction/by-state/56' => Http::response(['transactions' => [], 'nextPageToken' => '']),
    ]);

    PollEInvoiceTransmissions::make()->handle();
    expect($keys)->toBe([$transmission->idempotency_key])
        ->and($transmission->refresh()->transaction_id)->toBe('8001');

    PollEInvoiceTransmissions::make()->handle();
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->status)->toBe('REJECTED')->and($transmission->final_at)->not->toBeNull();
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
});

test('a failed delivery says why, and one to a customer not on Peppol tells staff what to do', function () {
    $failure = fn (int $id, string $reason) => ['id' => $id, 'outgoingTransactionEventType' => 'DOC_SEND_FAILED', 'additionalInfo' => $reason];
    $notOnPeppol = "Transmission failed: Identifier '0245:2120208079' is not registered in SML. The host 'x.peppol.org' does not exist";

    softipFake([
        '/api/v1/document/send'        => Http::response(['transactionId' => '8100', 'status' => 'NEW', 'checksum' => 'c']),
        '/api/v1/out-transaction/8100' => Http::response([
            'id'         => 8100,
            'status'     => 'FAILED',
            'receiverId' => '0245:2120208079',
            'events'     => [
                $failure(1, 'Transmission failed: timeout'),
                $failure(2, "$notOnPeppol | Caused by: $notOnPeppol"),
                ['id' => 3, 'outgoingTransactionEventType' => 'RETRY_EXHAUSTED'],
            ],
        ]),
    ]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    PollEInvoiceTransmissions::make()->handle();

    $transmission->refresh();
    expect($transmission->errorMessage())->toBe('The customer is not registered on Peppol yet (Peppol ID 0245:2120208079)');
    Notification::assertSentTo($this->accountsUser, EInvoiceProblemNotification::class, function (EInvoiceProblemNotification $notification) {
        $mail = $notification->toMail($this->accountsUser);

        return str_contains($mail->subject, 'the customer is not on Peppol yet')
            && str_contains(implode(' ', $mail->introLines), 'press Send again')
            && !str_contains(implode(' ', $mail->introLines), 'Provider status');
    });

    $transmission->error = ['message' => 'Provider status FAILED', 'payload' => ['events' => [$failure(1, $notOnPeppol), $failure(2, 'Transmission failed: timeout')]]];
    expect($transmission->isCustomerNotOnPeppol())->toBeFalse()
        ->and($transmission->errorMessage())->toBe('Transmission failed: timeout');

    $transmission->error = ['message' => 'Provider status FAILED', 'payload' => ['events' => []]];
    expect($transmission->errorMessage())->toBe('Provider status FAILED');
});

test('without the API key nothing is sent or alerted; the queued invoice goes out once the key is set', function () {
    config(['services.softip.api_key' => null]);
    softipFake([]);

    $transmission = SendEInvoice::make()->handle($this->invoice);
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->status)->toBe(InvoiceEInvoiceTransmission::QUEUED);
    Http::assertNothingSent();
    Notification::assertNothingSent();

    $transmission->forceFill(['created_at' => now()->subDays(10)])->save();
    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            return '<Invoice>edited while waiting</Invoice>';
        }
    });
    config(['services.softip.api_key' => 'now-set']);
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9100', 'status' => 'NEW', 'checksum' => 'd'])]);
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->xml)->toBe('<Invoice>edited while waiting</Invoice>')
        ->and($transmission->status)->toBe('NEW');
    Notification::assertNothingSent();

    softipFake(['/api/v1/out-transaction/9100' => Http::response(['id' => 9100, 'status' => 'DELIVERED'])]);
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->status)->toBe('DELIVERED')
        ->and(InvoiceEInvoiceTransmission::summaryFor($this->invoice))->toMatchArray(['tone' => 'success', 'transaction_id' => '9100']);
});

test('invoices out of scope are not sent and the job is queued only for organisations that e-invoice', function () {
    app()->forgetInstance(IsInvoiceInEInvoiceScope::class);
    softipFake([]);

    expect(SendEInvoice::make()->handle($this->invoice))->toBeNull();
    Http::assertNothingSent();

    Queue::fake();
    SendEInvoice::dispatchIfEnabled($this->invoice);
    Queue::assertNothingPushed();

    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);
    SendEInvoice::dispatchIfEnabled($this->invoice->refresh());
    Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, fn ($job) => $job->getAction() instanceof SendEInvoice);
});

test('a transmission still not final after three days is reported once as stuck', function () {
    softipFake([
        '/api/v1/document/send'        => Http::response(['transactionId' => '8500', 'status' => 'SENT_WITHOUT_RESPONSE', 'checksum' => 'c']),
        '/api/v1/out-transaction/8500' => Http::response(['id' => 8500, 'status' => 'SENT_WITHOUT_RESPONSE']),
    ]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    $transmission->forceFill(['created_at' => now()->subDays(4), 'accepted_at' => now()->subDays(4)])->save();

    PollEInvoiceTransmissions::make()->handle();
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->alerted_status)->toBe('STUCK')->and($transmission->final_at)->toBeNull();
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
});

test('a retry after a lost answer adopts the transaction found under the tag instead of sending again, since keys expire after 24 hours', function () {
    softipFake(['/api/v1/document/send' => Http::failedConnection()]);
    $transmission = SendEInvoice::make()->handle($this->invoice);

    $sends = 0;
    softipFake([
        '/api/v1/document/send'               => function () use (&$sends) {
            $sends++;

            return Http::response(['transactionId' => '9999', 'status' => 'NEW', 'checksum' => 'x']);
        },
        '/api/v1/organization/logged-user'    => Http::response(['organizations' => [['id' => 57]], 'nextPageToken' => '']),
        '/api/v1/out-transaction/by-state/57' => Http::response(['transactions' => [['id' => 8800, 'status' => 'SENT', 'tag' => $transmission->tag]], 'nextPageToken' => '']),
    ]);
    SendEInvoice::make()->transmit($transmission->refresh());

    expect($transmission->refresh()->transaction_id)->toBe('8800')
        ->and($transmission->status)->toBe('SENT')
        ->and($sends)->toBe(0);
});

test('an invoice SOFTIP accepted can no longer be changed or deleted, but one it refused as invalid can', function () {
    $this->invoice->update(['address_id' => $this->customer->address_id]);
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9101', 'status' => 'NEW', 'checksum' => 'abc'])]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    $invoice      = $this->invoice->fresh();

    \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice, ['footer' => 'Thank you']);
    expect($invoice->fresh()->footer)->toBe('Thank you');

    \App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice::run($invoice, ['net_amount' => $invoice->net_amount, 'reference' => $invoice->reference]);

    expect(fn () => \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice->fresh(), ['reference' => $invoice->reference.'-X']))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Accounting\Invoice\UpdateInvoiceDate::run($invoice->fresh(), ['date' => now()->subDay()]))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Accounting\Invoice\DeleteInvoice::run($invoice->fresh(), ['deleted_note' => 'test']))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and($invoice->fresh()->reference)->toBe($invoice->reference)
        ->and($invoice->fresh()->deleted_at)->toBeNull();

    $transmission->update(['status' => 'QUEUED', 'transaction_id' => null, 'first_attempted_at' => now()]);
    expect(\App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice::isSent($invoice))->toBeTrue()
        ->and(fn () => \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($invoice->fresh(), ['is_re' => !$invoice->is_re]))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $transmission->update(['status' => 'INVALID', 'transaction_id' => '9101']);
    expect(\App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice::isSent($invoice))->toBeFalse();
});

test('Slovak business customers without a Peppol ID or a validated VAT number are listed, and can give their DIČ in Retina', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);
    $this->invoice->update(['address_id' => $this->customer->address_id]);
    $this->invoice->refresh()->address->update(['country_code' => 'SK']);
    $this->invoice->update(['tax_number' => null, 'tax_number_valid' => null, 'identity_document_number' => '54018579']);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->update(['company_name' => 'Obchod s.r.o.', 'peppol_id' => null]);
    $originalCountryId = $this->organisation->country_id;
    $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);
    $customer = $this->customer->fresh();

    $listed = fn () => \App\Actions\Accounting\EInvoice\UI\IndexCustomersMissingPeppolId::make()->handle($this->organisation->fresh())->getCollection()->pluck('id');
    expect($listed())->toContain($customer->id)
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::needsPeppolDic($customer))->toBeTrue()
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::lacksDicForEInvoices($customer))->toBeTrue();

    \App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::make()->handle($customer, ['peppol_dic' => '2121551498']);

    expect($customer->fresh()->peppol_id)->toBe('0245:2121551498')
        ->and($listed())->not->toContain($customer->id)
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::lacksDicForEInvoices($customer->fresh()))->toBeFalse();

    expect(fn () => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['peppol_id' => '0245:2121551499']))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['peppol_dic' => '2121551499']))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['peppol_dic' => '2021 344 160']);
    expect($customer->fresh()->peppol_id)->toBe('0245:2021344160')
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::dicFor($customer->fresh()))->toBe('2021344160');

    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['peppol_dic' => '']);
    expect($customer->fresh()->peppol_id)->toBeNull();

    \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $customer->fresh(), modelData: ['number' => 'SK2021965990', 'country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')], strict: false);
    $customer->fresh()->taxNumber->update(['valid' => true]);
    $customer->update(['peppol_id' => '0245:2021344160']);
    expect(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::dicFor($customer->fresh()))->toBe('2021965990');

    $customer->fresh()->taxNumber->delete();
    $customer->update(['peppol_id' => '9930:DE123456789']);
    \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['peppol_dic' => '']);
    expect($customer->fresh()->peppol_id)->toBe('9930:DE123456789');
    $customer->update(['peppol_id' => null]);

    $this->organisation->update(['country_id' => $originalCountryId]);
});

test('a transaction listed under another tag is never adopted as this invoice\'s', function () {
    softipFake(['/api/v1/document/send' => Http::failedConnection()]);
    $transmission = SendEInvoice::make()->handle($this->invoice);

    softipFake([
        '/api/v1/document/send'               => Http::response(['transactionId' => '9998', 'status' => 'NEW', 'checksum' => 'x']),
        '/api/v1/organization/logged-user'    => Http::response(['organizations' => [['id' => 58]], 'nextPageToken' => '']),
        '/api/v1/out-transaction/by-state/58' => Http::response(['transactions' => [['id' => 8801, 'status' => 'DELIVERED', 'tag' => 'another-invoice']], 'nextPageToken' => '']),
    ]);
    SendEInvoice::make()->transmit($transmission->refresh());

    expect($transmission->refresh()->transaction_id)->toBe('9998');
});

test('a send the provider has not accepted an hour after it was queued is reported once the same day, even without the API key', function () {
    config(['services.softip.api_key' => null]);
    softipFake([]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    $transmission->forceFill(['created_at' => now()->subHours(2)])->save();

    PollEInvoiceTransmissions::make()->handle();
    PollEInvoiceTransmissions::make()->handle();

    expect($transmission->refresh()->status)->toBe(InvoiceEInvoiceTransmission::QUEUED)
        ->and($transmission->alerted_status)->toBe('UNSENT');
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
});

test('an unexpected error while writing the e-invoice is kept as not built and the accounts team is told', function () {
    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            throw new TypeError('unexpected');
        }
    });
    softipFake([]);

    $transmission = SendEInvoice::make()->handle($this->invoice);

    expect($transmission->status)->toBe(InvoiceEInvoiceTransmission::NOT_BUILT)
        ->and($transmission->errorMessage())->toContain('unexpected');
    Http::assertNothingSent();
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
});

test('staff send a refused e-invoice again from the invoice page once it is fixed', function () {
    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            throw new RuntimeException('Buyer has no Slovak VAT number');
        }
    });
    softipFake([]);
    SendEInvoice::make()->handle($this->invoice);
    $summary = InvoiceEInvoiceTransmission::summaryFor($this->invoice);
    expect($summary['send_route']['name'])->toBe('grp.models.invoice.e_invoice.send');

    app()->instance(BuildUblInvoice::class, new class () extends BuildUblInvoice {
        public function handle(Invoice $invoice): string
        {
            return '<Invoice>fixed</Invoice>';
        }
    });
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9200', 'status' => 'NEW', 'checksum' => 'e'])]);

    $this->actingAs($this->accountsUser)
        ->post(route($summary['send_route']['name'], $summary['send_route']['parameters']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(InvoiceEInvoiceTransmission::summaryFor($this->invoice))->toMatchArray(['status' => 'NEW', 'attempts' => 2, 'send_route' => null]);

    $this->actingAs($this->accountsUser)
        ->post(route($summary['send_route']['name'], $summary['send_route']['parameters']))
        ->assertSessionHasErrors('e_invoice');
});

test('a sent invoice cannot be deleted as in process, nor its lines or refund lines changed', function () {
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9300', 'status' => 'NEW', 'checksum' => 'f'])]);
    SendEInvoice::make()->handle($this->invoice);
    $invoice = $this->invoice->fresh();
    $line    = \App\Models\Accounting\InvoiceTransaction::forceCreate([
        'group_id' => $invoice->group_id, 'organisation_id' => $invoice->organisation_id, 'shop_id' => $invoice->shop_id,
        'customer_id' => $invoice->customer_id, 'invoice_id' => $invoice->id, 'tax_category_id' => $invoice->tax_category_id,
        'date' => $invoice->date, 'quantity' => 1, 'net_amount' => 100, 'gross_amount' => 100, 'in_process' => false,
    ]);

    expect(fn () => \App\Actions\Accounting\Invoice\DeleteInProcessInvoice::make()->action($invoice, ['deleted_note' => 'test']))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Accounting\InvoiceTransaction\DeleteInvoiceTransaction::run($line))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Accounting\InvoiceTransaction\UpdateInvoiceTransaction::run($line, ['net_amount' => 1]))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(fn () => \App\Actions\Accounting\InvoiceTransaction\StoreRefundInvoiceTransaction::make()->handle($invoice, $line, ['net_amount' => 1]))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and($invoice->fresh()->deleted_at)->toBeNull()
        ->and($line->fresh()->net_amount)->toBe($line->net_amount);

    \App\Actions\Accounting\InvoiceTransaction\UpdateInvoiceTransaction::run($line, ['data' => ['note' => 'ok']]);
});

test('changing one invoice\'s billing address leaves the address other invoices share untouched', function () {
    $shared = $this->customer->address;
    createInvoiceFor($this->customer, $this->shop, now()->toDateString(), 50);
    $other = Invoice::where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
    $this->invoice->update(['address_id' => $shared->id]);
    $other->update(['address_id' => $shared->id]);
    $before = $shared->only(['address_line_1', 'locality', 'postal_code']);

    \App\Actions\Accounting\Invoice\UpdateInvoice::make()->action($this->invoice->fresh(), [
        'invoice_billing_address' => array_merge(\Illuminate\Support\Arr::only($shared->toArray(), ['address_line_2', 'postal_code', 'locality', 'administrative_area', 'dependent_locality', 'sorting_code', 'country_id', 'country_code']), ['address_line_1' => 'Hlavná 99']),
    ]);

    expect($this->invoice->fresh()->address->address_line_1)->toBe('Hlavná 99')
        ->and($this->invoice->fresh()->address_id)->not->toBe($shared->id)
        ->and($other->fresh()->address_id)->toBe($shared->id)
        ->and($shared->fresh()->only(['address_line_1', 'locality', 'postal_code']))->toBe($before);
});

test('fulfilment invoices, completed standalone or consolidated from a recurring bill, are sent too', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);
    $isSendJob = fn ($job) => $job->getAction() instanceof SendEInvoice;

    Queue::fake();
    $recurringBill = new \App\Models\Fulfilment\RecurringBill();
    $recurringBill->setRelation('transactions', new \Illuminate\Database\Eloquent\Collection());
    \App\Actions\Accounting\Invoice\InvoiceRecurringBillTransactions::run($this->invoice->refresh(), $recurringBill);
    Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, $isSendJob);

    Queue::fake();
    createInvoiceFor($this->customer, $this->shop, now()->toDateString(), 20, inProcess: true);
    $standalone = Invoice::where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
    \App\Actions\Accounting\StandaloneFulfilmentInvoice\CompleteStandaloneFulfilmentInvoice::run($standalone);
    Queue::assertPushed(\Lorisleiva\Actions\Decorators\JobDecorator::class, $isSendJob);
});

test('the invoice page of a sent e-invoice has no Edit or Delete and shows the sent icon; a refused one keeps them', function () {
    config(['inertia.pages.paths' => [resource_path('js/Pages/Grp')]]);
    $this->withoutVite();
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9301', 'status' => 'NEW', 'checksum' => 'abc'])]);
    $transmission = SendEInvoice::make()->handle($this->invoice);
    $admin        = createAdminGuest($this->organisation->group)->getUser();
    $url          = route('grp.org.accounting.invoices.show', [$this->organisation->slug, $this->invoice->slug]);
    $labels       = fn ($page) => collect($page['props']['pageHead']['wrapped_actions'])->pluck('label')->all();

    $page = $this->actingAs($admin)->get($url)->assertOk()->viewData('page');
    expect($labels($page))->not->toContain('Delete')->not->toContain('Edit')
        ->and($page['props']['pageHead']['iconRight']['icon'])->toBe('fal fa-paper-plane')
        ->and($page['props']['can'])->toMatchArray(['editInvoiceDate' => false, 'editInvoiceAddress' => false, 'editTaxNumber' => false]);

    $transmission->update(['status' => 'INVALID']);
    $page = $this->actingAs($admin)->get($url)->assertOk()->viewData('page');
    expect($labels($page))->toContain('Delete')
        ->and($page['props']['pageHead']['iconRight'])->toBeNull();
});

test('SOFTIP answers a send with a message in status, as it did on the first real send, so the transmission is kept as NEW', function () {
    softipFake(['/api/v1/document/send' => Http::response([
        'transactionId' => 977,
        'status'        => 'Dokument bol úspešne prijatý na odoslanie. Kontrolný súčet súboru: ULLwVRpZ05E31R6T8z10t0lFHnwilaqVNDO5GGB3//I=',
        'checksum'      => 'ULLwVRpZ05E31R6T8z10t0lFHnwilaqVNDO5GGB3//I=',
    ])]);

    $transmission = SendEInvoice::make()->handle($this->invoice);

    expect($transmission->status)->toBe('NEW')
        ->and($transmission->transaction_id)->toBe('977')
        ->and($transmission->final_at)->toBeNull()
        ->and(\App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice::isSent($this->invoice))->toBeTrue();
});

test('the PDF says it was also sent as an e-invoice only when it is sent, or in scope and reachable on Peppol', function () {
    $scope = new IsInvoiceInEInvoiceScope();
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => []]])]);
    $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => 'SK2021344160', 'tax_number_valid' => true]);
    expect(BuildUblInvoice::buyerParticipantId($this->invoice->fresh()))->not->toBeNull()
        ->and($scope->goesAsEInvoice($this->invoice->fresh()))->toBeFalse();

    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => [$this->invoice->fresh()->address->country_code]]])]);
    $this->invoice->customer->update(['company_name' => 'flexity s.r.o.', 'peppol_id' => null]);
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeTrue();

    $this->invoice->update(['tax_number_valid' => false]);
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeFalse();

    $this->organisation->update(['settings' => array_merge($this->organisation->settings, ['e_invoicing' => ['countries' => []]])]);
    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9401', 'status' => 'NEW', 'checksum' => 'abc'])]);
    SendEInvoice::make()->handle($this->invoice->fresh());
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeTrue();
});

test('the PDF does not say it was also sent as an e-invoice while its latest attempt failed, and does again once it is sent again', function (string $problem) {
    $scope = new IsInvoiceInEInvoiceScope();
    $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => 'SK2021344160', 'tax_number_valid' => true]);
    $settings = $this->organisation->settings ?? [];
    $this->organisation->update(['settings' => array_merge($settings, ['e_invoicing' => ['countries' => [$this->invoice->fresh()->address->country_code]]])]);

    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9501', 'status' => 'NEW', 'checksum' => 'abc'])]);
    $failed = SendEInvoice::make()->handle($this->invoice->fresh());
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeTrue();

    $failed->update(['status' => $problem, 'final_at' => now()]);
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeFalse();
    if ($problem === 'FAILED') {
        expect(\App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice::isSent($this->invoice->fresh()))->toBeTrue();
    }

    softipFake(['/api/v1/document/send' => Http::response(['transactionId' => '9502', 'status' => 'NEW', 'checksum' => 'def'])]);
    $again = SendEInvoice::make()->handle($this->invoice->fresh());
    expect($again->id)->not->toBe($failed->id)
        ->and($scope->goesAsEInvoice($this->invoice->fresh()))->toBeTrue();

    $again->update(['status' => InvoiceEInvoiceTransmission::DELIVERED, 'final_at' => now()]);
    expect($scope->goesAsEInvoice($this->invoice->fresh()))->toBeTrue();

    $this->organisation->update(['settings' => array_merge($settings, ['e_invoicing' => ['countries' => []]])]);
})->with(InvoiceEInvoiceTransmission::PROBLEM_STATUSES);

test('nothing is e-invoiced before the organisation\'s start date, and from that day it is', function () {
    $scope = new IsInvoiceInEInvoiceScope();
    $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => 'SK2021344160', 'tax_number_valid' => true, 'date' => '2026-11-30 12:00:00']);
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation, [
        'e_invoice_countries' => [$this->invoice->fresh()->address->country_code],
        'e_invoice_starts_on' => '2026-12-01',
    ]);
    $organisation = $this->organisation->fresh();

    expect(Illuminate\Support\Arr::get($organisation->settings, 'e_invoicing.starts_on'))->toBe('2026-12-01')
        ->and($scope->handle($this->invoice->fresh()))->toBeFalse()
        ->and(IsInvoiceInEInvoiceScope::hasStarted($organisation, Illuminate\Support\Carbon::parse('2026-11-30 12:00:00')))->toBeFalse();

    $this->invoice->update(['date' => '2026-12-01 09:00:00']);
    expect($scope->handle($this->invoice->fresh()))->toBeTrue()
        ->and(IsInvoiceInEInvoiceScope::hasStarted($organisation, Illuminate\Support\Carbon::parse('2026-12-01 09:00:00')))->toBeTrue();

    $originalTimezoneId = $organisation->timezone_id;
    $organisation->update(['timezone_id' => \App\Models\Helpers\Timezone::where('name', 'Europe/Bratislava')->value('id') ?? $originalTimezoneId]);
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($organisation->fresh(), ['e_invoice_starts_on' => '2026-11-30T23:00:00.000Z']);
    expect(Illuminate\Support\Arr::get($organisation->fresh()->settings, 'e_invoicing.starts_on'))->toBe($organisation->fresh()->timezone?->name === 'Europe/Bratislava' ? '2026-12-01' : '2026-11-30');

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($organisation->fresh(), ['e_invoice_countries' => [], 'e_invoice_starts_on' => null]);
    $organisation->update(['timezone_id' => $originalTimezoneId]);
});

test('an invoice to an account carrying our own VAT number is never e-invoiced to ourselves', function () {
    $scope = new IsInvoiceInEInvoiceScope();
    $shop  = $this->invoice->shop;
    if (!$shop->taxNumber) {
        \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $shop, modelData: ['number' => '2120525440', 'country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')], strict: false);
    }
    $own = $shop->refresh()->taxNumber;
    $this->invoice->customer->update(['peppol_id' => null, 'company_name' => 'Ancient Wisdom s.r.o.']);
    $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => $own->country_code.$own->number, 'tax_number_valid' => true]);
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => [$this->invoice->fresh()->address->country_code]]])]);

    expect(BuildUblInvoice::participantId($own->country_code.$own->number))->not->toBeNull()
        ->and($scope->handle($this->invoice->fresh()))->toBeFalse()
        ->and($scope->goesAsEInvoice($this->invoice->fresh()))->toBeFalse();

    $this->invoice->update(['tax_number' => 'SK2021344160']);
    expect($scope->handle($this->invoice->fresh()))->toBeTrue();

    $this->organisation->update(['settings' => array_merge($this->organisation->fresh()->settings, ['e_invoicing' => ['countries' => []]])]);
});

test('a Slovak business customer\'s DIČ is checked against the Finančná správa register by IČO, and filled only when the registered name is theirs', function () {
    config(['services.financna_sprava.url' => 'https://register.test/api', 'services.financna_sprava.api_key' => 'register-key']);
    $originalCountryId = $this->organisation->country_id;
    $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->update(['company_name' => 'Príklad, s. r. o.', 'identity_document_number' => '50920600', 'peppol_id' => null]);
    $register = fn (array $rows) => softipFake(['/data/ds_dsrdp/search' => Http::response(['page' => 1, 'pages' => 1, 'itemsCount' => count($rows), 'itemsPerPage' => 1000, 'data' => $rows])]);
    $verify   = fn () => VerifyCustomerDic::make()->handle($this->customer->fresh());

    $register([['dic' => '2021344160', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.']]);
    expect($verify()['status'])->toBe(VerifyCustomerDic::FILLED)
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:2021344160')
        ->and($verify()['status'])->toBe(VerifyCustomerDic::MATCHED);
    Http::assertSent(fn (Request $request) => $request->hasHeader('key', 'register-key') && str_contains($request->url(), 'column=ico') && str_contains($request->url(), 'search=50920600'));

    $register([['dic' => '2021965990', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.']]);
    expect($verify())->toMatchArray(['status' => VerifyCustomerDic::MISMATCH, 'register_dic' => '2021965990'])
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:2021344160');

    $this->customer->fresh()->update(['peppol_id' => null]);
    $register([['dic' => '2021965990', 'ico' => '50920600', 'nazov_ds' => 'Celkom Iná Firma s.r.o.']]);
    expect($verify()['status'])->toBe(VerifyCustomerDic::NAME_DIFFERS)
        ->and($this->customer->fresh()->peppol_id)->toBeNull()
        ->and(Illuminate\Support\Arr::get($this->customer->fresh()->data, 'dic_verification.register_name'))->toBe('Celkom Iná Firma s.r.o.');

    $register([['dic' => '2021344160', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.']]);
    expect($verify()['status'])->toBe(VerifyCustomerDic::NOT_REFILLED)
        ->and($this->customer->fresh()->peppol_id)->toBeNull();

    \Illuminate\Support\Sleep::fake();
    $drops = 2;
    softipFake(['/data/ds_dsrdp/search' => function () use (&$drops) {
        return $drops-- > 0 ? throw new \Illuminate\Http\Client\ConnectionException('cURL error 56: Recv failure: Connection reset by peer') : Http::response(['message' => 'Search not found'], 404);
    }]);
    expect($verify()['status'])->toBe(VerifyCustomerDic::NOT_FOUND)
        ->and($drops)->toBe(-1);
    \Illuminate\Support\Sleep::assertSleptTimes(2);

    $this->customer->fresh()->update(['identity_document_number' => 'EA123456']);
    expect(VerifyCustomerDic::ico($this->customer->fresh()))->toBeNull()
        ->and($verify())->toBeNull();

    $this->customer->fresh()->update(['identity_document_number' => null]);
    expect($verify())->toBeNull();

    $this->organisation->update(['country_id' => $originalCountryId]);
});

test('a Slovak business customer without an IČO is checked by its VAT number in the list of VAT payers, which also gives its IČO', function () {
    config(['services.financna_sprava.url' => 'https://register.test/api', 'services.financna_sprava.api_key' => 'register-key']);
    $originalCountryId = $this->organisation->country_id;
    $slovakiaId        = \App\Models\Helpers\Country::where('code', 'SK')->value('id');
    $this->organisation->update(['country_id' => $slovakiaId]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->fresh()->update(['company_name' => 'Iris SH, s. r. o.', 'identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $this->customer->fresh(), modelData: ['number' => 'SK2020094637', 'country_id' => $slovakiaId], strict: false);
    softipFake(['/data/ds_dphs/search' => Http::response(['page' => 1, 'pages' => 1, 'itemsCount' => 1, 'itemsPerPage' => 1000, 'data' => [
        ['ic_dph' => 'SK2020094637', 'ico' => '36046205', 'nazov_ds' => 'IRIS SH, s.r.o.'],
    ]])]);

    expect(VerifyCustomerDic::lookupKey($this->customer->fresh()))->toBe(['ic_dph', 'SK2020094637']);

    $verification = VerifyCustomerDic::make()->handle($this->customer->fresh());

    expect($verification)->toMatchArray(['status' => VerifyCustomerDic::FILLED, 'register_dic' => '2020094637', 'ico' => '36046205', 'vat_number' => 'SK2020094637'])
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:2020094637')
        ->and($this->customer->fresh()->identity_document_number)->toBe('36046205');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/data/ds_dphs/search') && str_contains($request->url(), 'column=ic_dph'));

    $this->customer->fresh()->taxNumber?->delete();
    $this->customer->fresh()->update(['identity_document_number' => null, 'peppol_id' => null]);
    $this->organisation->update(['country_id' => $originalCountryId]);
});

test('a sole trader is registered under the person\'s name: its DIČ is filled when the contact name or the DIČ typed as its tax number is the registered one', function () {
    config(['services.financna_sprava.url' => 'https://register.test/api', 'services.financna_sprava.api_key' => 'register-key']);
    $originalCountryId = $this->organisation->country_id;
    $slovakiaId        = \App\Models\Helpers\Country::where('code', 'SK')->value('id');
    $this->organisation->update(['country_id' => $slovakiaId]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->fresh()->update(['company_name' => 'Jan Novak - J N Servis', 'contact_name' => 'Ján Novák', 'identity_document_number' => '41917430', 'peppol_id' => null, 'data' => []]);
    softipFake(['/data/ds_dsrdp/search' => Http::response(['page' => 1, 'pages' => 1, 'itemsCount' => 1, 'itemsPerPage' => 1000, 'data' => [
        ['dic' => '1075530467', 'ico' => '41917430', 'nazov_ds' => 'Ján Novák'],
    ]])]);

    expect(VerifyCustomerDic::make()->handle($this->customer->fresh())['status'])->toBe(VerifyCustomerDic::FILLED)
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:1075530467');

    $this->customer->fresh()->update(['company_name' => 'J N Servis', 'contact_name' => 'Someone Else', 'peppol_id' => null, 'data' => []]);
    expect(VerifyCustomerDic::make()->handle($this->customer->fresh())['status'])->toBe(VerifyCustomerDic::NAME_DIFFERS);

    \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $this->customer->fresh(), modelData: ['number' => '1075530467', 'country_id' => $slovakiaId], strict: false);
    $this->customer->fresh()->update(['data' => []]);
    expect(VerifyCustomerDic::make()->handle($this->customer->fresh())['status'])->toBe(VerifyCustomerDic::FILLED)
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:1075530467');

    $this->customer->fresh()->taxNumber?->delete();
    $this->customer->fresh()->update(['identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $this->organisation->update(['country_id' => $originalCountryId]);
});

test('the register name is theirs when it is the same name written differently, never when it is another person or company', function () {
    $same = [
        ['Ľudmila Maitnerová', 'Mgr. Ľudmila Maitnerová'],
        ['Daniela Galgóciová', 'Galgóciová Daniela jr.'],
        ['Lenka Mikulová', 'Ing. Lenka Mikulová, PhD.'],
        ['Anaja s. r. o.', 'Anaja sro'],
        ['Viera Bramušková', 'Viera Bramušková - MUŠKA'],
        ['Daniela Ivaničová', 'PRÍRODNÝ svet - Daniela Ivaničová'],
        ['Marián Mezej', 'Marián Mezej m.focus'],
        ['Mydláreň TAMARA, registrovaný sociálny podnik - integračný podnik', 'Mydláreň TAMARA, registrovaný sociálny podnik'],
        ['Občianske združenie Jelšovka', 'OZ Jelšovka'],
        ['AS Trade s.r.o.', 'ASTrade s.r.o.'],
        ['Ján Novák', 'Ján Novák st.'],
    ];
    $different = [
        ['Ancient Wisdom s. r. o.', 'Koncekova Martina'],
        ['Peter Vavro', 'Hatiar Jakub'],
        ['KM Zlatníctvo, spol. s r.o.', 'Helena Kasalová'],
        ['Martina Švendová', 'Martina Gabrišová'],
        ['Obchod', 'Obchod Plus'],
        ['Obchod Plus s.r.o.', 'Obchod Plus Trnava s.r.o.'],
        ['Daniela Pichová Lukáčová', 'Daniela Pichova'],
        ['Ján Novák st.', 'Ján Novák ml.'],
        ['Ján Novák', 'Autoservis Ján Novák s.r.o.'],
        ['Materská škola', 'Súkromná materská škola Slniečko'],
        ['HUMA, družstvo', 'HUMA Plus'],
        ['BC Trade s.r.o.', 'Trade s.r.o.'],
        ['Tran Van Ing', 'Tran Van'],
    ];

    foreach ($same as [$registered, $ours]) {
        expect(VerifyCustomerDic::sameName($registered, $ours))->toBeTrue("$ours is $registered");
    }
    foreach ($different as [$registered, $ours]) {
        expect(VerifyCustomerDic::sameName($registered, $ours))->toBeFalse("$ours is not $registered");
    }
});

test('the customer list meter counts a shop\'s Slovak business customers by DIČ status and filters by each part', function () {
    $shop = $this->customer->shop;
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => []]])]);
    expect(\App\Actions\Accounting\EInvoice\GetCustomersDicStatus::run($shop->fresh()))->toBeNull();

    $this->organisation->update(['settings' => array_merge($this->organisation->fresh()->settings, ['e_invoicing' => ['countries' => ['SK']]])]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->fresh()->update(['company_name' => 'Meter s.r.o.', 'identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $status = fn () => \App\Actions\Accounting\EInvoice\GetCustomersDicStatus::run($shop->fresh());
    $inPart = fn (string $part) => tap(\App\Models\CRM\Customer::query()->where('customers.shop_id', $shop->id), fn ($query) => \App\Actions\Accounting\EInvoice\GetCustomersDicStatus::applyFilter($query, $part))->pluck('customers.id');

    $before = $status()['counts'];
    expect($inPart('no_dic'))->toContain($this->customer->id);

    $this->customer->fresh()->update(['identity_document_number' => '50920600']);
    expect($status()['counts']['no_dic'])->toBe($before['no_dic'] - 1)
        ->and($inPart('unchecked'))->toContain($this->customer->id);

    $this->customer->fresh()->update(['data' => ['dic_verification' => ['status' => 'name_differs', 'checked_at' => now()->toIso8601String()]]]);
    expect($inPart('name_differs'))->toContain($this->customer->id)
        ->and($inPart('unchecked'))->not->toContain($this->customer->id);

    $this->customer->fresh()->update(['identity_document_number' => null, 'data' => []]);
    $this->organisation->update(['settings' => array_merge($this->organisation->fresh()->settings, ['e_invoicing' => ['countries' => []]])]);
});

test('a customer who says it buys as a private person is not asked for its DIČ again, not counted to chase and not e-invoiced', function () {
    $originalCountryId = $this->organisation->country_id;
    $this->organisation->update([
        'country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id'),
        'settings'   => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]]),
    ]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->fresh()->update(['company_name' => 'Môj obchod', 'identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => null, 'tax_number_valid' => null, 'identity_document_number' => null]);
    $scope   = new IsInvoiceInEInvoiceScope();
    $chasing = fn () => tap(\App\Models\CRM\Customer::query()->where('customers.shop_id', $this->customer->shop_id), fn ($query) => \App\Actions\Accounting\EInvoice\GetCustomersDicStatus::applyFilter($query, 'no_dic'))->pluck('customers.id');

    expect(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::lacksDicForEInvoices($this->customer->fresh()))->toBeTrue()
        ->and($chasing())->toContain($this->customer->id)
        ->and($scope->handle($this->invoice->fresh()))->toBeTrue();

    \App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::make()->handle($this->customer->fresh(), ['buys_as_private_person' => true]);
    $customer = $this->customer->fresh();

    expect(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::buysAsPrivatePerson($customer))->toBeTrue()
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::lacksDicForEInvoices($customer))->toBeFalse()
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::needsPeppolDic($customer))->toBeFalse()
        ->and($chasing())->not->toContain($customer->id)
        ->and($scope->handle($this->invoice->fresh()))->toBeFalse()
        ->and($customer->company_name)->toBe('Môj obchod');

    expect(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::showsDicField($customer))->toBeTrue();
    \App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::make()->handle($customer, ['peppol_dic' => '2021344160']);
    expect($customer->fresh()->peppol_id)->toBe('0245:2021344160')
        ->and(\App\Actions\Retina\SysAdmin\UpdateRetinaCustomer::needsPeppolDic($customer->fresh()))->toBeTrue()
        ->and($scope->handle($this->invoice->fresh()))->toBeTrue()
        ->and(\Illuminate\Support\Arr::get($customer->fresh()->data, 'buys_as_private_person'))->not->toBeNull();

    $customer->fresh()->update(['peppol_id' => null, 'data' => []]);
    $this->organisation->update(['country_id' => $originalCountryId, 'settings' => array_merge($this->organisation->fresh()->settings, ['e_invoicing' => ['countries' => []]])]);
});

test('the company details link fills in only missing IČO, DIČ and IČ DPH, and only with what the register has under the customer\'s own name', function () {
    config(['services.financna_sprava.url' => 'https://register.test/api', 'services.financna_sprava.api_key' => 'register-key']);
    $originalCountryId = $this->organisation->country_id;
    $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->update(['company_name' => 'Príklad, s. r. o.', 'identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $registerRows = fn (array $rows) => Http::response(['page' => 1, 'pages' => 1, 'itemsCount' => count($rows), 'itemsPerPage' => 1000, 'data' => $rows]);
    $ours         = ['dic' => '2021344160', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.'];
    softipFake(['/data/ds_dsrdp/search' => $registerRows([$ours]), '/data/ds_dphs/search' => $registerRows([['ic_dph' => 'SK2021344160', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.']])]);
    $save  = fn (array $input) => \App\Actions\Retina\CRM\UpdateRetinaCompanyDetails::make()->handle($this->customer->fresh(), $input, VerifyCustomerDic::make());
    $fails = function (array $input, string $field) use ($save) {
        try {
            $save($input);
        } catch (Illuminate\Validation\ValidationException $exception) {
            return array_keys($exception->errors()) === [$field];
        }

        return false;
    };

    expect($fails([], 'ico'))->toBeTrue()
        ->and($fails(['ico' => '123'], 'ico'))->toBeTrue()
        ->and($fails(['ico' => '50920600', 'dic' => '1234567890'], 'dic'))->toBeTrue()
        ->and($fails(['ico' => '50920600', 'dic' => '2021965990'], 'dic'))->toBeTrue()
        ->and($fails(['ico' => '50920600', 'vat_number' => 'SK2021965990'], 'vat_number'))->toBeTrue()
        ->and($this->customer->fresh()->identity_document_number)->toBeNull();

    softipFake(['/data/ds_dsrdp/search' => $registerRows([['dic' => '2021344160', 'ico' => '50920600', 'nazov_ds' => 'Celkom Iná Firma s.r.o.']])]);
    expect($fails(['ico' => '50920600'], 'dic'))->toBeTrue()
        ->and($save(['ico' => '50920600', 'dic' => '2021965990']))->toBeNull()
        ->and(request()->attributes->get('company_details_reason'))->toBe('ico_under_another_name')
        ->and(request()->attributes->get('company_details_registered')['name'])->toBe('Celkom Iná Firma s.r.o.');

    softipFake(['/data/ds_dsrdp/search' => Http::response(['message' => 'Search not found'], 404)]);
    expect($fails(['ico' => '50920600'], 'dic'))->toBeTrue()
        ->and($fails(['ico' => '50920600', 'dic' => '1234567890'], 'dic'))->toBeTrue()
        ->and($save(['ico' => '50920600', 'dic' => '2021344160']))->toBeNull()
        ->and(request()->attributes->get('company_details_reason'))->toBe('ico_not_in_register')
        ->and($this->customer->fresh()->only(['identity_document_number', 'peppol_id']))->toBe(['identity_document_number' => null, 'peppol_id' => null]);

    softipFake(['/data/ds_dsrdp/search' => $registerRows([$ours])]);
    $this->customer->fresh()->update(['contact_name' => 'Ján Novák']);
    softipFake(['/data/ds_dsrdp/search' => $registerRows([['dic' => '2021344160', 'ico' => '50920600', 'nazov_ds' => 'Ján Novák']])]);
    expect($save(['ico' => '50920600', 'dic' => '2021344160']))->toBeNull()
        ->and($this->customer->fresh()->peppol_id)->toBeNull();

    softipFake(['/data/ds_dsrdp/search' => $registerRows([$ours])]);
    request()->merge(['tax_number' => ['number' => 'SK2021965990', 'country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]]);
    expect($save(['ico' => '50 920 600']))->toBe(['identity_document_number' => '50920600', 'peppol_dic' => '2021344160'])
        ->and($this->customer->fresh()->identity_document_number)->toBe('50920600')
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:2021344160')
        ->and($this->customer->fresh()->taxNumber)->toBeNull();

    expect($fails(['ico' => '12345678', 'dic' => '2021965990'], 'ico'))->toBeTrue()
        ->and($this->customer->fresh()->identity_document_number)->toBe('50920600')
        ->and($this->customer->fresh()->peppol_id)->toBe('0245:2021344160');

    softipFake(['/data/ds_dsrdp/search' => $registerRows([$ours]), '/data/ds_dphs/search' => Http::response(['message' => 'Search not found'], 404)]);
    expect($fails(['vat_number' => 'SK2021344160'], 'vat_number'))->toBeTrue();

    softipFake(['/data/ds_dsrdp/search' => $registerRows([$ours]), '/data/ds_dphs/search' => $registerRows([['ic_dph' => 'SK2021344160', 'ico' => '50920600', 'nazov_ds' => 'PRIKLAD s.r.o.']])]);
    expect($save(['vat_number' => 'SK 2021344160']))->toBe(['vat_number' => 'SK2021344160'])
        ->and($this->customer->fresh()->taxNumber?->number)->toContain('2021344160');

    $this->customer->fresh()->taxNumber?->delete();

    $this->customer->fresh()->update(['identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $this->organisation->update(['country_id' => $originalCountryId]);
});

test('the company details request goes, from each shop, to the organisation\'s Slovak business customers the register has not confirmed, once until the resend days pass', function () {
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);
    $this->customer->address->update(['country_code' => 'SK']);
    $this->customer->taxNumber?->delete();
    $this->customer->shop->website ?? createWebsite($this->customer->shop);
    $this->customer->fresh()->update(['company_name' => 'Žiadosť s.r.o.', 'identity_document_number' => '50920600', 'peppol_id' => null, 'data' => [], 'email' => 'ziadost@example.com']);
    $recipients = fn () => \App\Actions\CRM\Customer\SendCompanyDetailsRequest::recipients($this->organisation->fresh(), 14)->pluck('customers.id');

    expect($recipients())->toContain($this->customer->id);

    $log = \App\Models\CRM\CustomerCompanyDetailsLog::create(['customer_id' => $this->customer->id, 'event' => 'email_sent', 'created_at' => now()->subDays(3)]);
    expect($recipients())->not->toContain($this->customer->id);

    $log->update(['event' => 'email_failed']);
    expect($recipients())->toContain($this->customer->id);

    $log->update(['event' => 'email_sent', 'created_at' => now()->subDays(20)]);
    expect($recipients())->toContain($this->customer->id);

    $pick = fn (?string $limit) => \App\Actions\CRM\Customer\SendCompanyDetailsRequest::pick(\App\Actions\CRM\Customer\SendCompanyDetailsRequest::recipients($this->organisation->fresh(), 14), $limit);
    expect($pick('0'))->toHaveCount(0)
        ->and($pick('1'))->toHaveCount(1)
        ->and($pick(null)->all())->toEqualCanonicalizing($recipients()->all());
    $log->delete();

    $this->customer->fresh()->update(['data' => ['dic_verification' => ['status' => 'matched']]]);
    expect($recipients())->not->toContain($this->customer->id);

    $this->customer->fresh()->update(['status' => \App\Enums\CRM\Customer\CustomerStatusEnum::PENDING_APPROVAL]);
    expect($recipients())->not->toContain($this->customer->id);

    $this->customer->fresh()->update(['data' => [], 'status' => \App\Enums\CRM\Customer\CustomerStatusEnum::APPROVED]);
    $url  = \App\Actions\Retina\CRM\ShowRetinaCompanyDetails::url($this->customer->fresh());
    $body = \App\Actions\CRM\Customer\SendCompanyDetailsRequest::make()->generateBodyHtml($this->customer->fresh());
    expect($url)->toContain('/app/company-details/'.$this->customer->id.'?expires=')->toContain('signature=')
        ->and($body)->toContain(e($url))->toContain('50920600')
        ->and(Illuminate\Support\Facades\URL::hasValidSignature(Illuminate\Http\Request::create(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY)), absolute: false))->toBeTrue()
        ->and(Illuminate\Support\Facades\URL::hasValidSignature(Illuminate\Http\Request::create(str_replace('/company-details/'.$this->customer->id, '/company-details/'.($this->customer->id + 1), parse_url($url, PHP_URL_PATH)).'?'.parse_url($url, PHP_URL_QUERY)), absolute: false))->toBeFalse();

    $this->customer->fresh()->update(['identity_document_number' => null]);
    $this->organisation->update(['settings' => array_merge($this->organisation->fresh()->settings, ['e_invoicing' => ['countries' => []]])]);
});

test('each company details email is recorded with the email it sent, once a day, and a failed one can be sent again', function () {
    $logs = fn () => \App\Models\CRM\CustomerCompanyDetailsLog::where('customer_id', $this->customer->id);
    $logs()->delete();
    $this->customer->shop->website ?? createWebsite($this->customer->shop);
    $this->customer->fresh()->update(['email' => 'ziadost@example.com']);
    /** @var \App\Models\Comms\Outbox $outbox */
    $outbox = $this->customer->shop->outboxes()->where('code', 'company_details_request')->first();
    $outbox->update(['state' => 'active']);
    $email = $outbox->emailOngoingRun->email;
    $snapshot = \App\Actions\Helpers\Snapshot\StoreEmailSnapshot::make()->action($email, ['builder' => 'blade', 'layout' => ['blade_template' => '<div>[Email Body]</div>'], 'state' => 'live', 'published_at' => now(), 'first_commit' => true, 'recyclable' => false], strict: false);
    $email->update(['live_snapshot_id' => $snapshot->id]);
    $send = fn (?string $sampleTo = null) => \App\Actions\CRM\Customer\SendCompanyDetailsRequest::make()->handle($this->customer->id, $sampleTo);

    $sample = $send('sample@example.com');
    expect($sample)->not->toBeNull()
        ->and($logs()->sole()->only(['event', 'dispatched_email_id']))->toBe(['event' => 'sample_sent', 'dispatched_email_id' => $sample->id]);

    $sent = $send();
    expect($sent)->not->toBeNull()
        ->and($logs()->latest('id')->first()->only(['event', 'dispatched_email_id']))->toBe(['event' => 'email_sent', 'dispatched_email_id' => $sent->id])
        ->and($send())->toBeNull()
        ->and($logs()->latest('id')->first()->only(['event', 'reason']))->toBe(['event' => 'email_skipped', 'reason' => 'already_sent']);

    $logs()->delete();
    \App\Actions\Comms\Ses\SendSesEmail::shouldRun()->once()->andReturnUsing(function (...$arguments) {
        $dispatchedEmail = $arguments['dispatchedEmail'] ?? $arguments[2];
        $dispatchedEmail->update(['state' => 'error']);

        return $dispatchedEmail;
    });
    $send();
    expect($logs()->sole()->only(['event', 'reason']))->toBe(['event' => 'email_failed', 'reason' => 'provider_error']);

    \App\Actions\Comms\Ses\SendSesEmail::clearFake();
    \App\Actions\Comms\Ses\SendSesEmail::shouldRun()->once()->andThrow(new RuntimeException('boom'));
    expect($send())->toBeNull()
        ->and($logs()->latest('id')->first()->only(['event', 'reason', 'data']))->toBe(['event' => 'email_failed', 'reason' => 'exception', 'data' => ['exception' => 'RuntimeException: boom']]);

    \App\Actions\Comms\Ses\SendSesEmail::clearFake();
    $logs()->delete();
});

test('every request to the company details link is recorded with how it ended, without its signature', function () {
    $logs = fn () => \App\Models\CRM\CustomerCompanyDetailsLog::where('customer_id', $this->customer->id);
    $logs()->delete();
    $visit = function (string $method, $response, array $attributes = [], array $input = [], $customer = null) use ($logs) {
        $request = Illuminate\Http\Request::create('/app/company-details/'.($customer ?? $this->customer->id).'?expires=9999999999&signature=secret-signature', $method, $input);
        $route   = (new Illuminate\Routing\Route([$method], 'app/company-details/{customer}', fn () => null))->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->attributes->add($attributes);
        (new \App\Http\Middleware\LogCompanyDetailsVisit())->terminate($request, $response);

        return $logs()->latest('id')->first();
    };

    expect($visit('GET', response('page'), ['company_details_outcome' => 'page_opened'])->event)->toBe('page_opened')
        ->and($visit('HEAD', response('page'), ['company_details_outcome' => 'page_opened'])->event)->toBe('link_checked')
        ->and($visit('GET', response('no', 403))->reason)->toBe('link_changed')
        ->and($visit('POST', response('no', 419))->reason)->toBe('session_expired')
        ->and($visit('POST', redirect('/back')->withException(new Illuminate\Session\TokenMismatchException()))->reason)->toBe('session_expired')
        ->and($visit('POST', response('no', 429))->reason)->toBe('too_many_attempts')
        ->and($visit('GET', redirect('/elsewhere'))->reason)->toBe('redirected_elsewhere');

    $sent = $visit('POST', redirect('/back'), ['company_details_outcome' => 'sent_for_check', 'company_details_reason' => 'ico_not_in_register'], ['dic' => '2021344160']);
    expect($sent->only(['event', 'reason']))->toBe(['event' => 'sent_for_check', 'reason' => 'ico_not_in_register'])
        ->and($sent->data['input'])->toBe(['dic' => '2021344160']);
    $sent->delete();

    $refused = redirect('/back')->withException(Illuminate\Validation\ValidationException::withMessages(['ico' => 'Nie je v registri']));
    $log     = $visit('POST', $refused, ['company_details_reason' => 'ico_not_in_register'], ['ico' => "12345678\0", 'dic' => ['x'], 'other' => 'ignored']);
    expect($log->event)->toBe('save_refused')
        ->and($log->reason)->toBe('ico_not_in_register')
        ->and($log->data['input'])->toBe(['ico' => '12345678'])
        ->and($log->data['messages'])->toBe(['ico' => ['Nie je v registri']]);

    $toLogin = fn (Throwable $exception) => redirect('app/login')->withException($exception);
    expect($visit('GET', $toLogin(new Illuminate\Routing\Exceptions\InvalidSignatureException()))->reason)->toBe('link_changed')
        ->and($visit('GET', $toLogin(new Symfony\Component\HttpKernel\Exception\NotFoundHttpException()))->reason)->toBe('not_found')
        ->and($visit('POST', $toLogin(new RuntimeException('hidden')))->only(['event', 'reason']))->toBe(['event' => 'error', 'reason' => 'http_500'])
        ->and($logs()->latest('id')->first()->data['exception'])->toBe('RuntimeException: hidden');

    $crashed = response('crash', 500)->withException(new RuntimeException('boom'));
    expect($visit('POST', $crashed, ['company_details_outcome' => 'saved'])->data['exception'])->toBe('RuntimeException: boom')
        ->and($logs()->count())->toBe(12)
        ->and($logs()->get()->toJson())->not->toContain('secret-signature');

    $visit('GET', response('no', 403), [], [], 2147483000);
    $visit('GET', response('no', 403), [], [], '99999999999999999999');
    expect($logs()->count())->toBe(12);
    $logs()->delete();
});

test('the company details requests page counts each customer once from their latest email and lists everything recorded', function () {
    $originalSettings = $this->organisation->settings;
    $logs = fn () => \App\Models\CRM\CustomerCompanyDetailsLog::where('customer_id', $this->customer->id);
    $logs()->delete();
    $record = fn (string $event, int $hoursAgo, array $more = []) => \App\Models\CRM\CustomerCompanyDetailsLog::create(['customer_id' => $this->customer->id, 'event' => $event, 'created_at' => now()->subHours($hoursAgo), ...$more]);
    $totals = fn () => \App\Actions\Accounting\EInvoice\UI\ShowCompanyDetailsRequests::summary($this->organisation)['totals'];

    $before = $totals();
    $change = fn () => collect($totals())->map(fn (int $total, string $step) => $total - $before[$step])->filter()->all();
    $record('email_sent', 500);
    $record('saved', 499);
    $record('email_sent', 50);
    expect($change())->toBe(['sent' => 1]);

    $record('page_opened', 40);
    $record('save_refused', 39, ['reason' => 'ico_not_in_register', 'data' => ['input' => ['ico' => '12345678'], 'messages' => ['ico' => ['Nie je v registri']]]]);
    expect($change())->toBe(['sent' => 1, 'visited' => 1, 'stuck' => 1]);

    $record('saved', 38, ['data' => ['changes' => ['peppol_dic' => '2021344160']]]);
    expect($change())->toBe(['sent' => 1, 'visited' => 1, 'saved' => 1]);

    $audit = fn (int $hoursAgo, array $values, string $url = 'https://shop.test/app/models/customer/1/update') => Illuminate\Support\Facades\DB::table('audits')->insertGetId([
        'auditable_type' => 'Customer', 'auditable_id' => $this->customer->id, 'user_type' => 'WebUser', 'user_id' => 1, 'event' => 'updated', 'tags' => '["crm"]',
        'old_values' => '{}', 'new_values' => json_encode($values), 'url' => $url, 'created_at' => now()->subHours($hoursAgo), 'updated_at' => now(),
    ]);
    $audits = [
        $audit(60, ['peppol_id' => '0245:2021344160']),
        $audit(30, ['peppol_id' => null]),
        $audit(30, ['phone' => '+421900000000']),
        $audit(30, ['peppol_id' => '0245:2021344160'], 'https://shop.test/app/company-details/1?expires=1'),
    ];
    expect($change())->toBe(['sent' => 1, 'visited' => 1, 'saved' => 1]);
    $audits[] = $audit(29, ['peppol_id' => '0245:2021344160']);
    expect($change())->toBe(['sent' => 1, 'visited' => 1, 'saved' => 1, 'updated' => 1]);
    Illuminate\Support\Facades\DB::table('audits')->whereIn('id', $audits)->delete();

    $this->customer->fresh()->taxNumber?->delete();
    $this->customer->fresh()->update(['identity_document_number' => '01234567', 'peppol_id' => null, 'data' => ['dic_verification' => ['status' => 'not_found']]]);
    $toCheck = fn () => collect(\App\Actions\Accounting\EInvoice\UI\ShowCompanyDetailsRequests::toCheck($this->organisation))->where('reference', $this->customer->reference)->values();
    $sent    = $record('sent_for_check', 37, ['reason' => 'ico_not_in_register', 'data' => ['input' => ['ico' => '1234567', 'dic' => '2021344160']]]);
    expect($toCheck()->pluck('typed')->all())->toBe([['dic' => '2021344160']]);
    $this->customer->fresh()->update(['peppol_id' => '0245:2021344160']);
    expect($toCheck())->toHaveCount(0);
    $this->customer->fresh()->update(['identity_document_number' => null, 'peppol_id' => null, 'data' => []]);
    $sent->delete();

    $this->withoutVite();
    config(['inertia.pages.paths' => [resource_path('js/Pages/Grp')]]);
    [, $user] = createShop();
    $this->actingAs($user);
    $page = fn (array $query = []) => $this->get(route('grp.org.accounting.company_details_requests.index', [$this->organisation->slug, ...$query]));
    $this->organisation->update(['settings' => array_merge($originalSettings ?? [], ['e_invoicing' => ['countries' => []]])]);
    $page()->assertNotFound();

    $this->organisation->update(['settings' => array_merge($originalSettings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);
    $page()->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $inertia) => $inertia
        ->component('Org/Accounting/CompanyDetailsRequests')
        ->where('data.data.0.changes.peppol_dic', '2021344160')
        ->where('data.data.1.reason_label', 'IČO is not in the register')
        ->where('data.data.1.messages', ['Nie je v registri'])
        ->has('summary.waves', 1));
    $page(['show' => 'problems'])->assertOk()->assertInertia(fn (Inertia\Testing\AssertableInertia $inertia) => $inertia
        ->where('onlyProblems', true)
        ->where('data.data', fn ($rows) => collect($rows)->pluck('event')->unique()->all() === ['save_refused']));

    $logs()->delete();
    $this->organisation->update(['settings' => $originalSettings]);
});

test('the company details link sends only the customer\'s own logged-in account user to the full account page', function () {
    $this->shop->website ?? createWebsite($this->shop);
    $ownUser   = createWebUser($this->customer);
    $isOwn     = function ($webUser) {
        Illuminate\Support\Facades\Auth::guard('retina')->setUser($webUser);
        $request = Illuminate\Http\Request::create('/app/company-details/'.$this->customer->id);
        $request->setUserResolver(fn (?string $guard = null) => Illuminate\Support\Facades\Auth::guard($guard)->user());

        return \App\Actions\Retina\CRM\ShowRetinaCompanyDetails::isOwnAccount($request, $this->customer->fresh());
    };

    $ownUser->update(['is_root' => true]);
    $otherCustomersUser = (clone $ownUser)->forceFill(['customer_id' => $this->customer->id + 1]);
    expect($isOwn($ownUser))->toBeTrue()
        ->and($isOwn($otherCustomersUser))->toBeFalse();

    $ownUser->update(['is_root' => false]);
    expect($isOwn($ownUser->fresh()))->toBeFalse();

    Illuminate\Support\Facades\Auth::guard('retina')->forgetUser();
    $guest = Illuminate\Http\Request::create('/app/company-details/'.$this->customer->id);
    $guest->setUserResolver(fn (?string $guard = null) => Illuminate\Support\Facades\Auth::guard($guard)->user());
    expect(\App\Actions\Retina\CRM\ShowRetinaCompanyDetails::isOwnAccount($guest, $this->customer->fresh()))->toBeFalse();
});

test('company numbers are labelled by the customer\'s country in Slovak and Spanish organisations, and a Slovak DIČ shows once and goes on invoices', function () {
    $originalCountryId = $this->organisation->country_id;
    $originalSettings  = $this->shop->settings;
    $originalCountry   = $this->customer->address->country_code;
    $labels            = \App\Actions\CRM\Customer\CompanyIdLabels::class;

    try {
        $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);
        $this->customer->address->update(['country_code' => 'SK']);
        $this->customer->taxNumber?->delete();
        $this->customer->fresh()->update(['company_name' => 'Obchod s.r.o.', 'peppol_id' => '0245:2021344160', 'identity_document_number_alt' => '2021 344 160', 'data' => []]);
        $this->shop->update(['settings' => array_merge($this->shop->settings ?? [], ['customer' => ['identity_document_number' => 'Local VAT ID', 'identity_document_number_alt' => 'Steuernummer-StNr']])]);
        $customer = $this->customer->fresh();

        expect($labels::for($customer->shop, 'SK'))->toBe(['id' => 'IČO', 'alt' => 'DIČ', 'vat' => 'IČ DPH'])
            ->and($labels::customerAltLabel($customer))->toBeNull()
            ->and($labels::customerAltForDisplay($customer))->toBe(['label' => 'DIČ', 'number' => '2021344160'])
            ->and($labels::invoiceAlt($customer))->toBe('2021344160')
            ->and($labels::invoiceAltLabel($labels::for($customer->shop, 'SK'), 'SK', '2021344160'))->toBe('DIČ')
            ->and($labels::invoiceAltLabel($labels::for($customer->shop, 'SK'), 'SK', '55844669'))->toBe(__('Other number'));

        $customer->update(['identity_document_number_alt' => '1234567890']);
        expect($labels::customerAltLabel($customer->fresh()))->toBe(__('Other number'));

        $staffCreated = \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, ['contact_name' => 'Staff Created', 'email' => 'staff-dic-'.uniqid().'@example.com', 'peppol_dic' => '2021 344 160']);
        expect($staffCreated->peppol_id)->toBe('0245:2021344160');

        $customer->update(['identity_document_number_alt' => null]);
        $customer->address->update(['country_code' => 'DE']);
        $customer = $customer->fresh();
        expect($labels::for($customer->shop, 'DE'))->toBe(['id' => 'Local VAT ID', 'alt' => 'Steuernummer-StNr', 'vat' => 'USt-IdNr.'])
            ->and($labels::customerAltLabel($customer))->toBe('Steuernummer-StNr');

        $this->shop->update(['settings' => $originalSettings]);
        $customer->update(['identity_document_number_alt' => '5273067448']);
        $customer->address->update(['country_code' => 'PL']);
        $customer = $customer->fresh();
        expect($labels::customerAltLabel($customer))->toBe('NIP')
            ->and($labels::invoiceAlt($customer))->toBe('5273067448')
            ->and($labels::for($customer->shop, 'JP'))->toBe(['id' => __('Company reg. no.'), 'alt' => null, 'vat' => __('VAT number')]);

        $customer->update(['identity_document_number_alt' => null]);
        $customer->address->update(['country_code' => 'FR']);
        expect($labels::customerAltLabel($customer->fresh()))->toBeNull();

        $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'ES')->value('id')]);
        expect($labels::for($customer->fresh()->shop, 'ES'))->toBe(['id' => 'NIF', 'alt' => null, 'vat' => 'NIF-IVA']);

        $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'GB')->value('id')]);
        expect($labels::for($customer->fresh()->shop, 'SK'))->toBe(['id' => 'IČO', 'alt' => 'DIČ', 'vat' => 'IČ DPH']);
    } finally {
        $this->organisation->update(['country_id' => $originalCountryId]);
        $this->shop->update(['settings' => $originalSettings]);
        $this->customer->address->update(['country_code' => $originalCountry]);
        $this->customer->update(['peppol_id' => null, 'identity_document_number_alt' => null, 'company_name' => null]);
    }
});

test('a Romanian company not registered for VAT gets its CUI on the invoice PDF, without the RO prefix', function () {
    $labels = \App\Actions\CRM\Customer\CompanyIdLabels::class;

    expect($labels::printedTaxNumber('RO', 'RO 48199421', false))->toBe(['label' => 'CUI', 'number' => '48199421'])
        ->and($labels::printedTaxNumber('RO', '48199421', null))->toBe(['label' => 'CUI', 'number' => '48199421'])
        ->and($labels::printedTaxNumber('RO', 'RO 48199421', true))->toBe(['label' => null, 'number' => 'RO 48199421'])
        ->and($labels::printedTaxNumber('RO', 'RO J2023000471069', false))->toBeNull()
        ->and($labels::printedTaxNumber('RO', null, false))->toBeNull()
        ->and($labels::printedTaxNumber('ES', 'ES B12345674', false))->toBe(['label' => null, 'number' => 'ES B12345674'])
        ->and($labels::printedTaxNumber('DE', 'DE 123456789', false))->toBeNull()
        ->and($labels::printedTaxNumber('HU', 'HU 25338357-2-42', false))->toBe(['label' => 'Adószám', 'number' => '25338357-2-42'])
        ->and($labels::printedTaxNumber('HU', '25338357-2-42', null))->toBe(['label' => 'Adószám', 'number' => '25338357-2-42'])
        ->and($labels::printedTaxNumber('HU', 'HU25338357242', false))->toBe(['label' => 'Adószám', 'number' => '25338357-2-42'])
        ->and($labels::printedTaxNumber('HU', 'HU 25338357', false))->toBeNull()
        ->and($labels::printedTaxNumber('DE', 'DE 123456789', true))->toBe(['label' => null, 'number' => 'DE 123456789']);

    $address         = $this->customer->address;
    $originalCountry = $address->only(['country_id', 'country_code']);

    try {
        $address->update(['country_id' => \App\Models\Helpers\Country::where('code', 'RO')->value('id'), 'country_code' => 'RO']);
        $this->invoice->update(['address_id' => $address->id, 'tax_number' => 'RO 48199421', 'tax_number_status' => 'invalid', 'tax_number_valid' => false]);

        $viewData = null;
        Illuminate\Support\Facades\Event::listen('composing: invoices.templates.pdf.invoice', function ($view) use (&$viewData) {
            $viewData ??= $view->getData();
        });
        \App\Actions\Accounting\Invoice\PdfInvoice::make()->getInvoicePdfContent($this->invoice->fresh());
        $html = view('invoices.templates.pdf.invoice', $viewData)->render();

        expect($html)->toContain('<span class="address_label">CUI:</span>')
            ->and($html)->toContain('<span class="address_value">48199421</span>')
            ->and($html)->not->toContain('RO 48199421');
    } finally {
        $address->update($originalCountry);
    }
});

test('a Belgian customer\'s enterprise number is checked, stored as 10 digits and taken from its Belgian VAT number when it gave none', function () {
    $labels          = \App\Actions\CRM\Customer\CompanyIdLabels::class;
    $originalCountry = $this->customer->address->country_code;

    expect($labels::belgianEnterpriseNumber('BE0683671836'))->toBe('0683671836')
        ->and($labels::belgianEnterpriseNumber('1039.543.060'))->toBe('1039543060')
        ->and($labels::belgianEnterpriseNumber('683 671 836'))->toBe('0683671836')
        ->and($labels::belgianEnterpriseNumber('0683671837'))->toBeNull()
        ->and($labels::belgianEnterpriseNumber('11706332'))->toBeNull()
        ->and($labels::belgianEnterpriseNumber('plus tard 2016'))->toBeNull()
        ->and($labels::for($this->shop, 'BE')['id'])->toBe('Ondernemingsnummer / N° d\'entreprise');

    try {
        $this->customer->address->update(['country_code' => 'BE']);
        $this->customer->taxNumber?->delete();

        $customer = \App\Actions\CRM\Customer\UpdateCustomer::make()->action($this->customer->fresh(), ['identity_document_number' => 'BE 0683.671.836']);
        expect($customer->fresh()->identity_document_number)->toBe('0683671836');

        expect(fn () => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($this->customer->fresh(), ['identity_document_number' => '11706332']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $customer->update(['identity_document_number' => null]);
        \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $customer->fresh(), modelData: ['number' => 'BE1039543060', 'country_id' => \App\Models\Helpers\Country::where('code', 'BE')->value('id')], strict: false);
        $labels::fillNationalNumber($customer->fresh());
        expect($customer->fresh()->identity_document_number)->toBe('1039543060');

        $customer->address->update(['country_code' => 'NL', 'country_id' => \App\Models\Helpers\Country::where('code', 'NL')->value('id')]);
        $customer->update(['identity_document_number' => null]);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['contact_address' => ['address_line_1' => 'Rue Neuve 1', 'locality' => 'Bruxelles', 'postal_code' => '1000', 'country_id' => \App\Models\Helpers\Country::where('code', 'BE')->value('id')]]);
        expect($customer->fresh()->address->country_code)->toBe('BE')
            ->and($customer->fresh()->identity_document_number)->toBe('1039543060');

        $customer->address->update(['country_code' => 'NL']);
        $customer->update(['identity_document_number' => '11706332']);
        $labels::fillNationalNumber($customer->fresh());
        expect($customer->fresh()->identity_document_number)->toBe('11706332');
    } finally {
        $this->customer->fresh()->taxNumber?->delete();
        $this->customer->address->update(['country_code' => $originalCountry]);
        $this->customer->update(['identity_document_number' => null]);
    }
});

test('a Spanish customer\'s NIF is checked, taken from its NIF-IVA when it gave none, and customers without one are listed', function () {
    $labels           = \App\Actions\CRM\Customer\CompanyIdLabels::class;
    $originalCountry  = $this->customer->address->country_code;
    $originalSettings = $this->organisation->settings;
    $spain            = \App\Models\Helpers\Country::where('code', 'ES')->value('id');

    expect($labels::spanishNif('ES-12345678Z'))->toBe('12345678Z')
        ->and($labels::spanishNif('1234567L'))->toBe('01234567L')
        ->and($labels::spanishNif('X1234567L'))->toBe('X1234567L')
        ->and($labels::spanishNif('ES NIEZ4357398-F'))->toBe('Z4357398F')
        ->and($labels::spanishNif('b-1234567 4'))->toBe('B12345674')
        ->and($labels::spanishNif('P2807900B'))->toBe('P2807900B')
        ->and($labels::spanishNif('B12345675'))->toBeNull()
        ->and($labels::spanishNif('12345678A'))->toBeNull()
        ->and($labels::spanishNif('036 y 037'))->toBeNull()
        ->and(\Illuminate\Support\Facades\DB::selectOne('select '.$labels::spanishNifSql("'ES 12345678Z'").' as a, '.$labels::spanishNifSql("'B12345674'").' as b, '.$labels::spanishNifSql("'12345678A'").' as c, '.$labels::spanishNifSql('null').' as d, '.$labels::spanishNifSql("'ES NIEZ4357398-F'").' as e, '.$labels::spanishNifSql("'1234567L'").' as f'))
        ->toEqual((object)['a' => true, 'b' => true, 'c' => false, 'd' => false, 'e' => true, 'f' => true]);

    try {
        $this->organisation->update(['settings' => array_merge($originalSettings ?? [], ['e_invoicing' => ['countries' => ['ES']]])]);
        $this->invoice->update(['address_id' => $this->customer->address_id, 'tax_number' => null, 'identity_document_number' => null]);
        $this->customer->address->update(['country_code' => 'ES']);
        $this->customer->taxNumber?->delete();
        $this->customer->update(['company_name' => 'Tienda S.L.', 'identity_document_number' => null, 'peppol_id' => null]);
        $customer = $this->customer->fresh();

        $listed = fn () => \App\Actions\Accounting\EInvoice\UI\IndexCustomersMissingPeppolId::make()->handle($this->organisation->fresh())->getCollection()->pluck('id');
        expect($listed())->toContain($customer->id)
            ->and(\App\Actions\Accounting\EInvoice\UI\IndexCustomersMissingPeppolId::title($this->organisation->fresh()))->toBe('Customers missing a NIF');

        expect(fn () => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['identity_document_number' => '036 y 037']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        \App\Actions\Helpers\TaxNumber\StoreTaxNumber::run(owner: $customer->fresh(), modelData: ['number' => 'B12345674', 'country_id' => $spain], strict: false);
        expect($listed())->not->toContain($customer->id);

        $labels::fillNationalNumber($customer->fresh());
        expect($customer->fresh()->identity_document_number)->toBe('B12345674');

        $customer->fresh()->taxNumber->delete();
        $customer->update(['identity_document_number' => null]);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['identity_document_number' => 'es-12345678z']);
        expect($customer->fresh()->identity_document_number)->toBe('12345678Z')
            ->and($listed())->not->toContain($customer->id);

        expect(fn () => \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['tax_number' => ['number' => 'recargodeequivalencia', 'country_id' => $spain]]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['tax_number' => ['number' => 'FR 609-274-558-16']]);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['tax_number' => ['number' => 'ES12345678Z', 'country_id' => $spain]]);
        expect($customer->fresh()->taxNumber->number)->toBe('ES12345678Z');

        try {
            \App\Actions\Accounting\Invoice\UpdateInvoiceTaxNumber::make()->handle($this->invoice->fresh(), ['formatted_tax_number' => 'ES recargo', 'update_customer' => true]);
            $this->fail('expected a validation error');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['formatted_tax_number']);
        }

        $customer->update(['identity_document_number' => '036 y 037']);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['identity_document_number' => '036 y 037', 'company_name' => 'Tienda Nueva S.L.']);
        expect($customer->fresh()->company_name)->toBe('Tienda Nueva S.L.');

        $originalShopSettings = $this->shop->settings;
        $this->shop->update(['settings' => array_merge($originalShopSettings ?? [], ['customer' => ['identity_document_number' => 'EORI Number']])]);
        $customer->update(['identity_document_number' => null]);
        \App\Actions\CRM\Customer\UpdateCustomer::make()->action($customer->fresh(), ['identity_document_number' => 'ESB12345674']);
        expect($customer->fresh()->identity_document_number)->toBe('ESB12345674');
        $this->shop->update(['settings' => $originalShopSettings]);
    } finally {
        $this->customer->fresh()->taxNumber?->delete();
        $this->customer->address->update(['country_code' => $originalCountry]);
        $this->customer->update(['identity_document_number' => null, 'company_name' => null]);
        $this->organisation->update(['settings' => $originalSettings]);
    }
});

test('e-invoice problems go only to the people chosen in the organisation settings, and to every accounts editor when none of them can get it', function () {
    $chosen = \App\Actions\SysAdmin\Guest\StoreGuest::make()->action(
        $this->organisation->group,
        array_merge(Guest::factory()->definition(), ['positions' => []])
    )->getUser();
    $update = fn (?array $userIds) => \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->fresh(), ['e_invoice_alert_user_ids' => $userIds]);
    $alert  = function (string $reason) {
        Notification::fake();
        SendEInvoice::make()->alert($this->transmission->fresh(), $reason);
    };

    expect(fn () => $update([$chosen->id]))->toThrow(Illuminate\Validation\ValidationException::class);

    setPermissionsTeamId($this->organisation->group_id);
    $chosen->givePermissionTo("accounting.{$this->organisation->id}.edit");
    $update([$this->accountsUser->id, $chosen->id]);
    $update([$chosen->id]);
    expect(Illuminate\Support\Arr::get($this->organisation->fresh()->settings, 'e_invoicing.alert_user_ids'))->toBe([$chosen->id]);

    softipFake(['/api/v1/document/send' => Http::response(['errors' => [['message' => 'refused']]], 400)]);
    $this->transmission = SendEInvoice::make()->handle($this->invoice->fresh());
    Notification::assertSentToTimes($chosen, EInvoiceProblemNotification::class, 1);
    Notification::assertNotSentTo($this->accountsUser, EInvoiceProblemNotification::class);

    $chosen->update(['status' => false]);
    $alert('STUCK');
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
    Notification::assertNotSentTo($chosen, EInvoiceProblemNotification::class);

    $chosen->update(['status' => true]);
    $chosen->revokePermissionTo("accounting.{$this->organisation->id}.edit");
    $alert('UNSENT');
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
    Notification::assertNotSentTo($chosen, EInvoiceProblemNotification::class);

    setPermissionsTeamId($this->organisation->group_id);
    $chosen->givePermissionTo("accounting.{$this->organisation->id}.edit");
    $alert('RESTORED');
    Notification::assertSentToTimes($chosen, EInvoiceProblemNotification::class, 1);
    Notification::assertNotSentTo($this->accountsUser, EInvoiceProblemNotification::class);

    $update([]);
    expect(Illuminate\Support\Arr::get($this->organisation->fresh()->settings, 'e_invoicing.alert_user_ids'))->toBeEmpty();
    $alert('CLEARED');
    Notification::assertSentToTimes($this->accountsUser, EInvoiceProblemNotification::class, 1);
    Notification::assertSentToTimes($chosen, EInvoiceProblemNotification::class, 1);
});

test('the organisation settings page offers only accounts editors for the e-invoice problem alerts', function () {
    $admin = createAdminGuest($this->organisation->group)->getUser();
    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->fresh(), ['e_invoice_alert_user_ids' => [$this->accountsUser->id]]);

    $this->withoutVite()->actingAs($admin)
        ->get(route('grp.org.settings.edit', [$this->organisation->slug]))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('EditModel', false)
            ->where('formData.blueprint', function ($blueprint) {
                $field = collect($blueprint)->pluck('fields')->map(fn ($fields) => $fields['e_invoice_alert_user_ids'] ?? null)->filter()->first();

                return collect($field['value'])->all() === [$this->accountsUser->id]
                    && collect($field['options'])->pluck('id')->contains($this->accountsUser->id);
            }));

    \App\Actions\SysAdmin\Organisation\UpdateOrganisation::make()->action($this->organisation->fresh(), ['e_invoice_alert_user_ids' => []]);
});

test('while the tax register does not answer, a DIČ check fails no job and the daily run stops after three customers and reports it once', function () {
    rollBackDatabaseAfter($this);
    config(['services.financna_sprava.url' => 'https://register.test/api', 'services.financna_sprava.api_key' => 'register-key']);
    \Illuminate\Support\Sleep::fake();
    \Illuminate\Support\Facades\Exceptions::fake();
    $this->organisation->update(['country_id' => \App\Models\Helpers\Country::where('code', 'SK')->value('id')]);

    $lookups = 0;
    softipFake(['/data/ds_dsrdp/search' => function () use (&$lookups) {
        $lookups++;

        throw new \Illuminate\Http\Client\ConnectionException('cURL error 56: Recv failure: Connection reset by peer');
    }]);

    $customers = collect([$this->customer])->merge(collect(range(1, 3))->map(
        fn () => \App\Actions\CRM\Customer\StoreCustomer::make()->action($this->shop, \App\Models\CRM\Customer::factory()->definition())
    ));
    $customers->each(function (\App\Models\CRM\Customer $customer, int $index) {
        $customer->address->update(['country_code' => 'SK']);
        $customer->taxNumber?->delete();
        $customer->fresh()->update(['company_name' => 'Príklad, s. r. o.', 'identity_document_number' => '5092060'.$index, 'peppol_id' => null, 'data' => []]);
    });
    $lookups = 0;

    VerifyCustomerDic::make()->asJob($this->customer->id);

    expect($lookups)->toBe(3)
        ->and(\Illuminate\Support\Arr::has($this->customer->fresh()->data, 'dic_verification'))->toBeFalse();
    \Illuminate\Support\Facades\Exceptions::assertNothingReported();

    $lookups = 0;
    $this->artisan('customers:verify-dic', ['--organisation' => $this->organisation->slug])->assertExitCode(1);

    expect($lookups)->toBe(9)
        ->and($customers->filter(fn (\App\Models\CRM\Customer $customer) => \Illuminate\Support\Arr::has($customer->fresh()->data, 'dic_verification')))->toBeEmpty();
    \Illuminate\Support\Facades\Exceptions::assertReportedCount(1);
});
