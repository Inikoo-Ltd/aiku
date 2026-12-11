<?php

/*
 * Author: Raul Perusquia
 * Created: Sun, 22 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Accounting\EInvoice\FetchReceivedEInvoices;
use App\Actions\Accounting\EInvoice\MatchReceivedEInvoice;
use App\Actions\Accounting\EInvoice\ReadUblDocument;
use App\Actions\Accounting\EInvoice\ResolveReceivedEInvoice;
use App\Actions\Accounting\EInvoice\SetReceivedEInvoiceVendor;
use App\Actions\Accounting\RunningCosts\GetRunningCosts;
use App\Actions\SupplyChain\Supplier\StoreSupplier;
use App\Enums\Accounting\ReceivedEInvoice\ReceivedEInvoiceMatchStateEnum;
use App\Models\Accounting\BankPayeeTaxId;
use App\Models\Accounting\ReceivedEInvoice;
use App\Models\SupplyChain\Supplier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses()->group('base');

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    $this->organisation = createOrganisation();
    $this->organisation->update(['settings' => array_merge($this->organisation->settings ?? [], ['e_invoicing' => ['countries' => ['SK']]])]);

    config([
        'inertia.pages.paths'             => [resource_path('js/Pages/Grp')],
        'services.softip.url'             => 'https://softip.test',
        'services.softip.api_key'         => 'secret-key-123',
        'services.softip.organization_id' => '777',
    ]);

    $this->transactionId = (string)random_int(1_000_000, 9_000_000);
    $this->pdfStatus     = 200;
    $this->acknowledged  = [];
    $this->xml           = file_get_contents(base_path('tests/fixtures/peppol/sk-invoice.xml'));
    $this->pdf           = "%PDF-1.7\n\x00\xff\xfe binary\n%%EOF";

    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $path === '/api/v1/in-transaction/by-status/777' => Http::response(['transactions' => [[
                'id'             => (int)$this->transactionId,
                'state'          => 'NEW',
                'receivedAt'     => '2027-01-15T10:00:00Z',
                'senderName'     => 'Acme Packaging',
                'senderId'       => '0245:2000000020',
                'transmissionId' => 'tx-'.$this->transactionId,
            ]]]),
            $path === "/api/v1/in-transaction/download-doc/$this->transactionId" => Http::response($this->xml, 200, ['Content-Type' => 'application/xml']),
            $path === "/api/v1/in-transaction/download-pdf/$this->transactionId" => Http::response($this->pdfStatus === 200 ? $this->pdf : '', $this->pdfStatus, ['Content-Type' => 'application/pdf']),
            $path === "/api/v1/in-transaction/acknowledge/$this->transactionId" => (function () {
                $this->acknowledged[] = $this->transactionId;

                return Http::response(['id' => (int)$this->transactionId, 'state' => 'ACKNOWLEDGED']);
            })(),
            default => Http::response('not found', 404),
        };
    });
});

test('an empty or broken download is never stored or acknowledged', function () {
    $this->xml = '';
    FetchReceivedEInvoices::run($this->organisation);
    expect(ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail()->hasXml())->toBeFalse();

    $this->xml = file_get_contents(base_path('tests/fixtures/peppol/sk-invoice.xml'));
    $this->pdf = '<html>error</html>';
    FetchReceivedEInvoices::run($this->organisation);

    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    expect($received->hasXml())->toBeTrue()
        ->and($received->hasPdf())->toBeFalse()
        ->and($received->acknowledged_at)->toBeNull()
        ->and($this->acknowledged)->toBe([]);
});

test('peppol bis 3 examples are read', function () {
    $read = fn (string $file) => ReadUblDocument::run(file_get_contents(base_path("tests/fixtures/peppol/$file")));

    expect($read('base-example.xml'))->toMatchArray([
        'document_type'       => 'invoice',
        'document_number'     => 'Snippet1',
        'issue_date'          => '2017-11-13',
        'due_date'            => '2017-12-01',
        'currency_code'       => 'EUR',
        'net_amount'          => '1325',
        'tax_amount'          => '331.25',
        'total_amount'        => '1656.25',
        'supplier_name'       => 'SupplierOfficialName',
        'supplier_peppol_id'  => '0088:9482348239847239874',
        'supplier_vat_number' => 'GB1232434',
        'buyer_reference'     => '0150abc',
        'order_reference'     => null,
    ])
        ->and($read('base-creditnote-correction.xml'))->toMatchArray([
            'document_type'     => 'credit_note',
            'billing_reference' => 'Snippet1',
        ])
        ->and($read('Allowance-example.xml')['tax_amount'])->toBe('1225.00')
        ->and($read('sales-order-example.xml')['order_reference'])->toBeNull()
        ->and($read('sk-invoice.xml'))->toMatchArray([
            'supplier_peppol_id'      => '0245:2000000020',
            'supplier_vat_number'     => 'SK2000000020',
            'supplier_tax_number'     => '2000000020',
            'supplier_company_number' => '12345678',
            'supplier_name'           => 'Acme Packaging',
            'order_reference'         => 'SK-PO-0042',
            'total_amount'            => '246.00',
        ]);

    expect(fn () => ReadUblDocument::run('<Order xmlns="urn:x"/>'))->toThrow(RuntimeException::class)
        ->and(fn () => ReadUblDocument::run('not xml'))->toThrow(RuntimeException::class);
});

test('a received e-invoice is stored unchanged, read, suggested and only then acknowledged', function () {
    $supplier = StoreSupplier::make()->action(parent: $this->organisation->group, modelData: array_merge(Supplier::factory()->definition(), ['name' => 'Acme Packaging', 'company_name' => 'Acme Packaging']));

    $stats = FetchReceivedEInvoices::run($this->organisation);

    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    expect($stats)->toMatchArray(['received' => 1, 'acknowledged' => 1, 'failed' => 0])
        ->and($received->xmlContent())->toBe($this->xml)
        ->and($received->xml_sha256)->toBe(hash('sha256', $this->xml))
        ->and($received->pdfContent())->toBe($this->pdf)
        ->and($received->document_number)->toBe('FA2027000123')
        ->and($received->total_amount)->toBe('246.00')
        ->and($received->match_state)->toBe(ReceivedEInvoiceMatchStateEnum::UNMATCHED)
        ->and($received->match_data['suggestion'])->toMatchArray(['supplier_id' => $supplier->id, 'supplier_reason' => 'name'])
        ->and($received->acknowledged_at)->not->toBeNull()
        ->and($this->acknowledged)->toBe([$this->transactionId]);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/by-status/777?status=NEW&status=READ&status=DOWNLOADED&limit=100')
        && $request->hasHeader('X-API-KEY', 'secret-key-123'));

    $logged = DB::table('e_invoice_api_calls')->where('path', 'like', "%$this->transactionId%")->get();
    expect($logged->pluck('response')->implode(' '))->not->toContain('secret-key-123')
        ->and($logged->firstWhere('path', "/api/v1/in-transaction/download-pdf/$this->transactionId")->response)->toContain(hash('sha256', $this->pdf));
});

test('a pdf that fails is not acknowledged, and the next run resumes the same row without touching the xml', function () {
    $this->pdfStatus = 503;

    expect(FetchReceivedEInvoices::run($this->organisation))->toMatchArray(['failed' => 1, 'acknowledged' => 0])
        ->and($this->acknowledged)->toBe([]);
    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    expect($received->hasXml())->toBeTrue()->and($received->hasPdf())->toBeFalse();

    $this->pdfStatus = 200;
    $this->xml       = '<changed/>';
    FetchReceivedEInvoices::run($this->organisation);

    $received->refresh();
    expect(ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->count())->toBe(1)
        ->and($received->xmlContent())->toBe(file_get_contents(base_path('tests/fixtures/peppol/sk-invoice.xml')))
        ->and($received->pdfContent())->toBe($this->pdf)
        ->and($received->acknowledged_at)->not->toBeNull()
        ->and($this->acknowledged)->toBe([$this->transactionId]);
});

test('a document that cannot be read is kept and acknowledged with the reason', function () {
    $this->xml = '<?xml version="1.0"?><Invoice xmlns="urn:not-ubl"/>';

    FetchReceivedEInvoices::run($this->organisation);

    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    expect($received->parse_error)->toContain('No UBL Invoice')
        ->and($received->xmlContent())->toBe($this->xml)
        ->and($received->acknowledged_at)->not->toBeNull();
});

test('staff match a received e-invoice to a supplier of the organisation, or set it aside', function () {
    FetchReceivedEInvoices::run($this->organisation);
    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    $supplier = StoreSupplier::make()->action(parent: $this->organisation->group, modelData: Supplier::factory()->definition());

    expect(fn () => MatchReceivedEInvoice::make()->action($received, ['match_state' => 'matched']))->toThrow(ValidationException::class)
        ->and(fn () => MatchReceivedEInvoice::make()->action($received, ['match_state' => 'matched', 'supplier_id' => $supplier->id, 'purchase_order_reference' => 'NO-SUCH-PO']))->toThrow(ValidationException::class);

    MatchReceivedEInvoice::make()->action($received, ['match_state' => 'matched', 'supplier_id' => $supplier->id]);
    expect($received->refresh()->match_state)->toBe(ReceivedEInvoiceMatchStateEnum::MATCHED)->and($received->supplier_id)->toBe($supplier->id);

    MatchReceivedEInvoice::make()->action($received, ['match_state' => 'ignored', 'note' => 'rent']);
    expect($received->refresh()->match_state)->toBe(ReceivedEInvoiceMatchStateEnum::IGNORED)
        ->and($received->supplier_id)->toBeNull()
        ->and($received->match_data['decided_note'])->toBe('rent');
});

test('the accounts team lists received e-invoices and downloads them as received', function () {
    FetchReceivedEInvoices::run($this->organisation);
    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    actingAs(createAdminGuest($this->organisation->group)->getUser());

    get(route('grp.org.accounting.received_e_invoices.index', [$this->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Accounting/ReceivedEInvoices')
            ->where('data.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['id'] === $received->id && $row['document_number'] === 'FA2027000123' && $row['pdf_url'] !== null)));

    $xml = get(route('grp.org.accounting.received_e_invoices.xml', [$this->organisation->slug, $received->id]))->assertOk();
    expect($xml->getContent())->toBe($this->xml);
    $pdf = get(route('grp.org.accounting.received_e_invoices.pdf', [$this->organisation->slug, $received->id]))->assertOk();
    expect($pdf->getContent())->toBe($this->pdf)->and($pdf->headers->get('Content-Type'))->toBe('application/pdf');
});

test('only an organisation that e-invoices fetches, and an answer that is not an invoice or credit note is never stored or acknowledged', function () {
    $settings = $this->organisation->settings;
    $this->organisation->update(['settings' => array_merge($settings, ['e_invoicing' => ['countries' => []]])]);
    expect(FetchReceivedEInvoices::run($this->organisation))->toBeNull()
        ->and(ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->exists())->toBeFalse();
    $this->organisation->update(['settings' => $settings]);

    $this->xml = '<?xml version="1.0"?><error><message>Service unavailable</message></error>';
    expect(FetchReceivedEInvoices::run($this->organisation))->toMatchArray(['failed' => 1, 'acknowledged' => 0]);

    expect(ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail()->hasXml())->toBeFalse()
        ->and($this->acknowledged)->toBe([]);
});

test('a document whose PDF never comes is acknowledged a day later without it', function () {
    $this->pdfStatus = 404;
    FetchReceivedEInvoices::run($this->organisation);
    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    expect($received->acknowledged_at)->toBeNull();

    $received->forceFill(['created_at' => now()->subDays(2)])->save();
    FetchReceivedEInvoices::run($this->organisation);

    expect($received->refresh()->acknowledged_at)->not->toBeNull()
        ->and($received->hasPdf())->toBeFalse()
        ->and($this->acknowledged)->toBe([$this->transactionId]);
});

function connectAccountsPayableMailbox($organisation): void
{
    $settings = $organisation->settings;
    data_set($settings, 'accounts_payable.gmail', ['email' => 'ap@org.test', 'refresh_token' => \Illuminate\Support\Facades\Crypt::encryptString('rt'), 'connected_at' => now()->toIso8601String()]);
    $organisation->update(['settings' => $settings]);
    config(['services.stock_delivery_documents.readers' => ['anthropic/reader']]);
}

/**
 * @param  array{reads: int, ai_failures: int, ai_bad?: int}  $state
 */
function fakeAccountsPayableGmail(string $messageId, string $invoice, string $statement, array &$state): void
{
    $encode = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($messageId, $invoice, $statement, $encode, &$state) {
        $url = $request->url();

        return match (true) {
            str_contains($url, 'oauth2.googleapis.com/token') => Http::response(['access_token' => 'at', 'expires_in' => 3600]),
            str_contains($url, 'users/me/profile') => Http::response(['emailAddress' => 'ap@org.test', 'historyId' => '500']),
            str_contains($url, 'users/me/history') => Http::response(['history' => [['messagesAdded' => [['message' => ['id' => $messageId, 'labelIds' => ['INBOX']]]]]], 'historyId' => '501']),
            str_contains($url, "messages/$messageId/attachments/att-invoice") => Http::response(['data' => $encode($invoice)]),
            str_contains($url, "messages/$messageId/attachments/att-statement") => Http::response(['data' => $encode($statement)]),
            str_contains($url, "messages/$messageId") => Http::response([
                'id'           => $messageId,
                'threadId'     => 't1',
                'labelIds'     => ['INBOX', 'UNREAD'],
                'internalDate' => (string)now()->getTimestampMs(),
                'payload'      => [
                    'mimeType' => 'multipart/mixed',
                    'headers'  => [['name' => 'From', 'value' => 'Billing <billing@example.test>'], ['name' => 'Subject', 'value' => 'Invoice 4711']],
                    'parts'    => [
                        ['mimeType' => 'text/plain', 'filename' => '', 'body' => ['data' => $encode('Please find attached')]],
                        ['mimeType' => 'application/pdf', 'filename' => 'INV-4711.pdf', 'body' => ['attachmentId' => 'att-invoice', 'size' => strlen($invoice)]],
                        ['mimeType' => 'application/octet-stream', 'filename' => 'statement.PDF', 'body' => ['attachmentId' => 'att-statement', 'size' => strlen($statement)]],
                    ],
                ],
            ]),
            str_contains($url, 'users/me/messages') => Http::response(['messages' => [['id' => $messageId]]]),
            str_contains($url, 'chat/completions') => (function () use ($request, &$state) {
                $state['reads']++;
                if ($state['ai_failures'] > 0) {
                    $state['ai_failures']--;

                    return Http::response(['error' => 'overloaded'], 529);
                }
                if (($state['ai_bad'] ?? 0) > 0) {
                    return Http::response(['choices' => [['message' => ['content' => '{"nonsense": true}']]]]);
                }
                $isInvoice = str_contains(json_encode($request->data()), 'INV-4711.pdf');

                return Http::response(['choices' => [['message' => ['content' => json_encode([
                    'is_invoice'              => $isInvoice,
                    'is_credit_note'          => false,
                    'invoice_number'          => $isInvoice ? 'INV-4711' : null,
                    'issue_date'              => '2026-02-30',
                    'due_date'                => 'net 30',
                    'currency'                => 'eur',
                    'net_total'               => 100,
                    'vat_total'               => 20,
                    'total_payable'           => '120.00',
                    'supplier_name'           => 'Acme',
                    'supplier_vat_number'     => 'SK2000000020',
                    'supplier_company_number' => null,
                    'order_reference'         => null,
                ])]]]]);
            })(),
            default => Http::response('not found', 404),
        };
    });
}

test('pdfs mailed to the accounts payable mailbox are filed once, read, and set aside when they are not invoices', function () {
    connectAccountsPayableMailbox($this->organisation);
    $messageId = 'msg'.random_int(1_000_000, 9_000_000);
    $invoice   = "%PDF-1.7\ninvoice $messageId\n%%EOF";
    $state     = ['reads' => 0, 'ai_failures' => 0];
    fakeAccountsPayableGmail($messageId, $invoice, "%PDF-1.7\nstatement $messageId\n%%EOF", $state);

    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);
    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);

    $rows = ReceivedEInvoice::where('provider', 'gmail')->where('provider_transaction_id', 'like', "$messageId:%")->get()->keyBy(fn ($row) => $row->match_data['email']['file_name']);

    expect($rows)->toHaveCount(2)
        ->and($state['reads'])->toBe(2)
        ->and($rows['INV-4711.pdf']->organisation_id)->toBe($this->organisation->id)
        ->and($rows['INV-4711.pdf']->pdfContent())->toBe($invoice)
        ->and($rows['INV-4711.pdf']->document_number)->toBe('INV-4711')
        ->and($rows['INV-4711.pdf']->due_date)->toBeNull()
        ->and($rows['INV-4711.pdf']->issue_date)->toBeNull()
        ->and($rows['INV-4711.pdf']->currency_code)->toBe('EUR')
        ->and((float)$rows['INV-4711.pdf']->total_amount)->toBe(120.0)
        ->and($rows['INV-4711.pdf']->match_state)->toBe(ReceivedEInvoiceMatchStateEnum::UNMATCHED)
        ->and($rows['INV-4711.pdf']->match_data['email']['from'])->toBe('billing@example.test')
        ->and($rows['INV-4711.pdf']->match_data)->toHaveKey('suggestion')
        ->and($rows['statement.PDF']->match_state)->toBe(ReceivedEInvoiceMatchStateEnum::IGNORED)
        ->and($rows['statement.PDF']->document_number)->toBeNull();

    $reminder = 'msg'.random_int(1_000_000, 9_000_000);
    fakeAccountsPayableGmail($reminder, $invoice, "%PDF-1.7\nstatement $messageId\n%%EOF", $state);
    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $reminder);
    expect(ReceivedEInvoice::where('provider_transaction_id', 'like', "$reminder:%")->count())->toBe(0);

    actingAs(createAdminGuest($this->organisation->group)->getUser());
    get(route('grp.org.accounting.received_e_invoices.index', [$this->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.data', fn ($rows) => collect($rows)->contains(fn ($row) => $row['document_number'] === 'INV-4711' && $row['sender_peppol_id'] === 'billing@example.test' && $row['pdf_url'] !== null)));
});

test('the accounts payable mailbox fetch hands each message over until its pdfs are read; an AI outage is retried, a bad reading up to three times', function () {
    connectAccountsPayableMailbox($this->organisation);
    \Illuminate\Support\Facades\Queue::fake();
    $messageId = 'msg'.random_int(1_000_000, 9_000_000);
    $state     = ['reads' => 0, 'ai_failures' => 1];
    fakeAccountsPayableGmail($messageId, "%PDF-1.7\ninvoice $messageId\n%%EOF", "%PDF-1.7\nstatement $messageId\n%%EOF", $state);
    $fetch = \App\Actions\Accounting\EInvoice\FetchAccountsPayableMailbox::make();

    expect($fetch->handle($this->organisation))->toBe(1)
        ->and($fetch->handle($this->organisation->fresh()))->toBe(0)
        ->and(\Illuminate\Support\Arr::get($this->organisation->fresh()->settings, 'accounts_payable.gmail.history_id'))->toBe('501')
        ->and(\Illuminate\Support\Arr::get($this->organisation->fresh()->settings, 'accounts_payable.gmail.email'))->toBe('ap@org.test')
        ->and(\Illuminate\Support\Arr::get($this->organisation->fresh()->settings, 'e_invoicing.countries'))->toBe(['SK']);

    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);
    $invoice = ReceivedEInvoice::where('provider_transaction_id', 'like', "$messageId:%")->get()->first(fn ($row) => $row->match_data['email']['file_name'] === 'INV-4711.pdf');
    expect($invoice->parse_error)->not->toBeNull()
        ->and(\Illuminate\Support\Facades\Cache::has(\App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::settledKey($this->organisation, $messageId)))->toBeFalse();

    \Illuminate\Support\Facades\Cache::forget("accounts-payable-gmail-dispatched:{$this->organisation->id}:$messageId");
    expect($fetch->handle($this->organisation->fresh()))->toBe(1);

    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);
    expect($invoice->fresh()->document_number)->toBe('INV-4711')
        ->and($invoice->fresh()->parse_error)->toBeNull()
        ->and(\Illuminate\Support\Facades\Cache::has(\App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::settledKey($this->organisation, $messageId)))->toBeTrue();

    \Illuminate\Support\Facades\Cache::forget("accounts-payable-gmail-dispatched:{$this->organisation->id}:$messageId");
    expect($fetch->handle($this->organisation->fresh()))->toBe(0);

    $state['ai_bad'] = 99;
    $stubborn             = 'msg'.random_int(1_000_000, 9_000_000);
    fakeAccountsPayableGmail($stubborn, "%PDF-1.7\nstubborn $stubborn\n%%EOF", "%PDF-1.7\nother $stubborn\n%%EOF", $state);
    $readsBefore = $state['reads'];
    foreach (range(1, 5) as $run) {
        \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $stubborn);
    }
    expect($state['reads'] - $readsBefore)->toBe(6)
        ->and(\Illuminate\Support\Facades\Cache::has(\App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::settledKey($this->organisation, $stubborn)))->toBeTrue();
});

function receivedDocument($organisation, array $attributes): ReceivedEInvoice
{
    return ReceivedEInvoice::create(array_merge([
        'group_id'                => $organisation->group_id,
        'organisation_id'         => $organisation->id,
        'provider'                => 'gmail',
        'provider_transaction_id' => Str::uuid()->toString(),
        'received_at'             => now(),
        'document_type'           => 'invoice',
        'currency_code'           => $organisation->currency->code,
        'supplier_name'           => 'Carrier',
        'supplier_vat_number'     => 'ESB00000001',
    ], $attributes));
}

test('a copy of a document already received is linked to it and never counted twice, and set-aside rows are neither', function () {
    $invoice = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'issue_date' => now()->subMonth()->toDateString(), 'net_amount' => 1000, 'total_amount' => 1210]);
    $detail  = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'issue_date' => now()->subMonth()->toDateString(), 'net_amount' => 1000, 'supplier_vat_number' => 'es-b 00000001']);
    $other   = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'supplier_vat_number' => 'SK2000000002', 'net_amount' => 50, 'total_amount' => 60]);
    $credit  = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'document_type' => 'credit_note', 'net_amount' => -10, 'total_amount' => -10]);
    $nextYear = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'issue_date' => now()->subMonth()->addYear()->toDateString(), 'net_amount' => 1000, 'total_amount' => 1210]);
    $samePrefix = receivedDocument($this->organisation, ['document_number' => 'T-1000', 'supplier_vat_number' => 'PTB00000001', 'issue_date' => now()->subMonth()->toDateString(), 'net_amount' => 1000, 'total_amount' => 1210]);
    foreach ([$detail, $invoice, $other, $credit, $nextYear, $samePrefix] as $document) {
        ResolveReceivedEInvoice::run($document);
    }

    expect($invoice->refresh()->duplicate_of_id)->toBeNull()
        ->and($detail->refresh()->duplicate_of_id)->toBe($invoice->id)
        ->and($detail->supplier_tax_id)->toBe('ES:B00000001')
        ->and($other->refresh()->duplicate_of_id)->toBeNull()
        ->and($credit->refresh()->duplicate_of_id)->toBeNull()
        ->and($nextYear->refresh()->duplicate_of_id)->toBeNull()
        ->and($samePrefix->refresh()->duplicate_of_id)->toBeNull();

    MatchReceivedEInvoice::make()->action($invoice, ['match_state' => 'ignored']);
    expect($invoice->refresh()->duplicate_of_id)->toBeNull()->and($detail->refresh()->duplicate_of_id)->toBeNull();

    MatchReceivedEInvoice::make()->action($invoice, ['match_state' => 'unmatched']);
    expect($detail->refresh()->duplicate_of_id)->toBe($invoice->id);
});

test('a vendor is given once per VAT number, and the running costs count each document once, net, by its vendor category', function () {
    $month   = now()->startOfMonth()->subMonth();
    $lines   = fn (array $costs) => [
        'last'    => collect($costs['months'])->firstWhere('month', $month->format('Y-m')),
        'now'     => collect($costs['months'])->firstWhere('month', now()->format('Y-m')),
        'waiting' => $costs['waiting'],
    ];
    $before  = $lines(GetRunningCosts::make()->handle($this->organisation, $month, now()));
    $invoice = receivedDocument($this->organisation, ['document_number' => 'G-1', 'supplier_vat_number' => 'ESB00000002', 'issue_date' => $month->toDateString(), 'net_amount' => 1000, 'total_amount' => 1210]);
    $copy    = receivedDocument($this->organisation, ['document_number' => 'G-1', 'supplier_vat_number' => 'ESB00000002', 'issue_date' => $month->toDateString(), 'net_amount' => 1000]);
    $credit  = receivedDocument($this->organisation, ['document_number' => 'G-C1', 'supplier_vat_number' => 'ESB00000002', 'document_type' => 'credit_note', 'issue_date' => $month->toDateString(), 'net_amount' => 100, 'total_amount' => 100]);
    $stock   = receivedDocument($this->organisation, ['document_number' => 'S-1', 'supplier_vat_number' => 'SK1111111111', 'supplier_name' => 'Boxes', 'issue_date' => $month->toDateString(), 'net_amount' => 500, 'total_amount' => 600]);
    $noVat   = receivedDocument($this->organisation, ['document_number' => 'N-1', 'supplier_vat_number' => null, 'supplier_name' => 'Window cleaner', 'issue_date' => now()->toDateString(), 'net_amount' => 40, 'total_amount' => 40]);
    foreach ([$invoice, $copy, $credit, $stock, $noVat] as $document) {
        ResolveReceivedEInvoice::run($document);
    }
    $supplier = StoreSupplier::make()->action(parent: $this->organisation->group, modelData: Supplier::factory()->definition());
    MatchReceivedEInvoice::make()->action($stock, ['match_state' => 'matched', 'supplier_id' => $supplier->id]);

    expect(fn () => SetReceivedEInvoiceVendor::make()->action($invoice, ['name' => '...', 'category' => 'services']))->toThrow(ValidationException::class)
        ->and(fn () => SetReceivedEInvoiceVendor::make()->action($invoice, ['name' => 'Carrier', 'category' => 'staff']))->toThrow(ValidationException::class);

    SetReceivedEInvoiceVendor::make()->action($invoice, ['name' => 'Carrier Spain', 'category' => 'services']);
    $payeeId = $invoice->refresh()->bank_payee_id;
    expect($payeeId)->not->toBeNull()
        ->and($copy->refresh()->bank_payee_id)->toBe($payeeId)
        ->and($credit->refresh()->bank_payee_id)->toBe($payeeId)
        ->and(BankPayeeTaxId::where('organisation_id', $this->organisation->id)->where('tax_id', 'ES:B00000002')->value('bank_payee_id'))->toBe($payeeId)
        ->and(\App\Models\Accounting\BankPayee::find($payeeId)->key)->toBe("invoice:{$this->organisation->id}:carrier spain");

    $later = receivedDocument($this->organisation, ['document_number' => 'G-2', 'supplier_vat_number' => 'ES-B00000002', 'issue_date' => now()->toDateString(), 'net_amount' => 7, 'total_amount' => 8.47]);
    expect(ResolveReceivedEInvoice::run($later)->bank_payee_id)->toBe($payeeId);
    ResolveReceivedEInvoice::run(receivedDocument($this->organisation, ['document_number' => 'Z-1', 'supplier_vat_number' => 'ES-B00000002', 'currency_code' => 'ZZZ', 'issue_date' => now()->toDateString(), 'net_amount' => 99, 'total_amount' => 99]));

    $after = $lines(GetRunningCosts::make()->handle($this->organisation, $month, now()));
    expect($after['last']['services'] - $before['last']['services'])->toEqual(900.0)
        ->and($after['last']['documents'] - $before['last']['documents'])->toBe(2)
        ->and($after['last']['left_out'] - $before['last']['left_out'])->toEqual(500.0)
        ->and($after['now']['services'] - $before['now']['services'])->toEqual(7.0)
        ->and($after['now']['unassigned'] - $before['now']['unassigned'])->toEqual(40.0)
        ->and($after['now']['total'] - $before['now']['total'])->toEqual(47.0)
        ->and($after['waiting']['without_vendor'] - $before['waiting']['without_vendor'])->toBe(1)
        ->and($after['waiting']['copies'] - $before['waiting']['copies'])->toBe(1)
        ->and($after['waiting']['not_converted'] - $before['waiting']['not_converted'])->toBe(1);

    SetReceivedEInvoiceVendor::make()->action($noVat, ['name' => 'Window cleaner', 'category' => 'other']);
    expect($invoice->refresh()->bank_payee_id)->toBe($payeeId);
    SetReceivedEInvoiceVendor::make()->action($invoice, ['clear' => true]);
    expect($copy->refresh()->bank_payee_id)->toBeNull()
        ->and(BankPayeeTaxId::where('organisation_id', $this->organisation->id)->where('tax_id', 'ES:B00000002')->exists())->toBeFalse();

    actingAs(createAdminGuest($this->organisation->group)->getUser());
    get(route('grp.org.accounting.running_costs.index', [$this->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Org/Accounting/RunningCosts')->has('runningCosts.months', 12));
});
