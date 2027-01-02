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
use App\Actions\Dispatching\Shipper\StoreShipper;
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
    loadDBWithShop();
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

test('the accounts team lists and downloads stock documents, and every other received e-invoice only with sensitive information', function () {
    FetchReceivedEInvoices::run($this->organisation);
    $received = ReceivedEInvoice::where('provider_transaction_id', $this->transactionId)->firstOrFail();
    $admin    = createAdminGuest($this->organisation->group)->getUser();
    actingAs($admin);

    $stock    = receivedDocument($this->organisation, ['document_number' => 'STOCK-1', 'supplier_name' => 'Stock supplier', 'supplier_vat_number' => 'ESB00000091']);
    $supplier = StoreSupplier::make()->action(parent: $this->organisation->group, modelData: Supplier::factory()->definition());
    MatchReceivedEInvoice::make()->action($stock, ['match_state' => 'matched', 'supplier_id' => $supplier->id]);

    expect($admin->canSeeSensitiveInformation($this->organisation))->toBeFalse();
    get(route('grp.org.accounting.received_e_invoices.index', [$this->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hiddenDocuments', fn ($hidden) => $hidden >= 1)
            ->where('data.data', fn ($rows) => collect($rows)->contains('id', $stock->id) && !collect($rows)->contains('id', $received->id)));
    get(route('grp.org.accounting.received_e_invoices.pdf', [$this->organisation->slug, $stock->id]))->assertNotFound();
    get(route('grp.org.accounting.received_e_invoices.pdf', [$this->organisation->slug, $received->id]))->assertForbidden();
    get(route('grp.org.accounting.received_e_invoices.xml', [$this->organisation->slug, $received->id]))->assertForbidden();
    \Pest\Laravel\post(route('grp.models.org.received_e_invoice.vendor', [$this->organisation->id, $received->id]), ['name' => 'Landlord', 'category' => 'services'])->assertForbidden();
    \Pest\Laravel\post(route('grp.models.org.received_e_invoice.match', [$this->organisation->id, $received->id]), ['match_state' => 'ignored'])->assertForbidden();
    get(route('grp.org.accounting.received_e_invoices.carrier_lines', [$this->organisation->slug, $received->id]))->assertForbidden();

    $landlord = receivedDocument($this->organisation, ['document_number' => 'RENT-1', 'supplier_name' => 'Landlord', 'supplier_vat_number' => 'ESB00000092']);
    SetReceivedEInvoiceVendor::make()->action($landlord, ['name' => 'Landlord Ltd', 'category' => 'services']);
    \Pest\Laravel\post(route('grp.models.org.received_e_invoice.vendor', [$this->organisation->id, $stock->id]), ['name' => 'Landlord Ltd', 'category' => 'suppliers'])->assertSessionHasErrors('name');
    \Pest\Laravel\post(route('grp.models.org.received_e_invoice.vendor', [$this->organisation->id, $stock->id]), ['name' => 'New one', 'category' => 'services'])->assertSessionHasErrors('category');
    expect($landlord->refresh()->bankPayee->category->value)->toBe('services')
        ->and($landlord->canBeReadBy($admin))->toBeFalse();
    get(route('grp.org.accounting.received_e_invoices.pdf', [$this->organisation->slug, $landlord->id]))->assertForbidden();
    get(route('grp.org.accounting.running_costs.index', [$this->organisation->slug]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('vendorsHidden', true)->where('runningCosts.vendors', []));

    \App\Actions\SysAdmin\User\UpdateUserSensitiveInformation::make()->handle($admin, ['organisation_id' => $this->organisation->id, 'can_see' => true]);
    actingAs($admin->refresh());
    get(route('grp.org.accounting.running_costs.index', [$this->organisation->slug]))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('vendorsHidden', false));

    get(route('grp.org.accounting.received_e_invoices.index', [$this->organisation->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Org/Accounting/ReceivedEInvoices')
            ->where('hiddenDocuments', 0)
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
 * @param  array{reads: int, ai_failures: int, ai_bad?: int, ai_refusal?: string}  $state
 */
function fakeAccountsPayableGmail(string $messageId, string $invoice, string $statement, array &$state, string $statementName = 'statement.PDF'): void
{
    $encode = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    Http::swap(new \Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($messageId, $invoice, $statement, $statementName, $encode, &$state) {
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
                        ['mimeType' => 'application/octet-stream', 'filename' => $statementName, 'body' => ['attachmentId' => 'att-statement', 'size' => strlen($statement)]],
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
                if (isset($state['ai_refusal'])) {
                    return Http::response(['error' => ['message' => 'Provider returned error', 'code' => 400, 'metadata' => ['raw' => json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => $state['ai_refusal']]])]]], 400);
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

test('a payslip in the accounts payable mailbox is never downloaded, filed or read, and an invoice beside it still is', function (string $fileName) {
    connectAccountsPayableMailbox($this->organisation);
    $messageId = 'msg'.random_int(1_000_000, 9_000_000);
    $state     = ['reads' => 0, 'ai_failures' => 0];
    fakeAccountsPayableGmail($messageId, "%PDF-1.7\ninvoice $messageId\n%%EOF", "%PDF-1.7\npayslip $messageId\n%%EOF", $state, $fileName);

    \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);

    $rows = ReceivedEInvoice::where('provider_transaction_id', 'like', "$messageId:%")->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->match_data['email']['file_name'])->toBe('INV-4711.pdf')
        ->and($state['reads'])->toBe(1)
        ->and(\Illuminate\Support\Facades\Cache::has(\App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::settledKey($this->organisation, $messageId)))->toBeTrue();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'att-statement'));
})->with(['Payslip week 39.pdf', 'pay_slip-12.PDF']);

test('a pdf the AI service refuses to open is asked once and reported with its reason, and a spent AI credit is not taken for one', function () {
    connectAccountsPayableMailbox($this->organisation);
    \Illuminate\Support\Facades\Exceptions::fake();

    $read = function (string $reason, int $runs): array {
        $messageId = 'msg'.random_int(1_000_000, 9_000_000);
        $state     = ['reads' => 0, 'ai_failures' => 0, 'ai_refusal' => $reason];
        fakeAccountsPayableGmail($messageId, "%PDF-1.7\nlocked $messageId\n%%EOF", "%PDF-1.7\nlocked too $messageId\n%%EOF", $state);
        foreach (range(1, $runs) as $run) {
            \App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::run($this->organisation, $messageId);
        }

        return [$state['reads'], \Illuminate\Support\Facades\Cache::has(\App\Actions\Accounting\EInvoice\ProcessAccountsPayableEmail::settledKey($this->organisation, $messageId))];
    };

    expect($read('The PDF specified is password protected.', 3))->toBe([2, true]);
    \Illuminate\Support\Facades\Exceptions::assertReported(fn (\Illuminate\Http\Client\RequestException $exception) => str_contains($exception->getMessage(), 'password protected'));

    expect($read('Your credit balance is too low to access the Anthropic API.', 2))->toBe([4, false]);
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

function glsDetailText(array $records, string $total): string
{
    $footer = "De conformidad con lo establecido en el Art. \t13 del Reglamento general\nGENERAL LOGISTICS SYSTEMS SPAIN, S.A. C/Ingeniero Torres Quevedo\nPág: 1\nSoporte factura: 80-900001\nCliente: 292-10000\nFactura: 80-900001\nFecha: 30/09/2026\nExpedición\tCS\tAlbarán\tFecha\tBult.\tKg\tOrg.\tDestinatario/Remitente\tDestino/Origen\tDepartamento\tImporte(EUR)";

    return $footer."\n".implode("\n", $records)."\nTotal Servicios\t9\n120\n,0\n$total\n".$footer;
}

test('a GLS Spain invoice detail is read line by line only when its lines add up to the total it prints', function () {
    $records = [
        " 292-1000000001 74-\n18\n1000012\t01/09/2026\t1\t2,0  \tMAL\tAna Test\tFR Paris Rue Une\n10\n13,78",
        " 292-1000000002 74-\n18\n120057\t01/09/2026\t1\t12,0  \tMAL\tShop Test CH Zurich Street 1\tAWP00001\t14,97",
        " 292-1000000003 96-\n18\n120070\t01/09/2026\t3\t30,0\nv\nMAL\tLda Test\tPOR Porto Rua\n71A\nOrder AWP00002\t15,69",
        "1069-1000000004 91-\n18\n0978821\t11/09/2026\t1\t13,0\nv\nNL \tSender Test\tMAL Malaga Calle\n7,16\nDe conformidad con lo establecido en el Art. \t13\nPág: 2",
        " 987-1000000005 17-3 \t140661605\t11/09/2026\t0\t0,0  \tPOR\tUs Test\tMAL MALAGA Calle\nAWP00003\t3,00",
        " 292-1000000006 74-\n18\n1000022\t02/09/2026\t2\t1.020,0  \tMAL\tBig Test\tDE Berlin\n1.234,56",
    ];
    $reading = App\Actions\Dispatching\CarrierInvoice\ParseGlsEsInvoiceDetail::parse(glsDetailText($records, '1.289,16'));

    expect($reading['number'])->toBe('80-900001')
        ->and($reading['client_agency'])->toBe('292')
        ->and($reading['kind'])->toBe('shipments')
        ->and(collect($reading['lines'])->pluck('amount')->all())->toBe([13.78, 14.97, 15.69, 7.16, 3.0, 1234.56])
        ->and(collect($reading['lines'])->pluck('department')->all())->toBe([null, 'AWP00001', 'Order AWP00002', null, 'AWP00003', null])
        ->and($reading['lines'][2])->toMatchArray(['expedition' => '1000000003', 'albaran' => '120070', 'sent_on' => '2026-09-01', 'parcels' => 3, 'kg' => 30.0])
        ->and($reading['lines'][4]['agency'])->toBe('987')
        ->and(App\Actions\Dispatching\CarrierInvoice\ParseGlsEsInvoiceDetail::parse(glsDetailText($records, '1.289,17')))->toBeNull()
        ->and(App\Actions\Dispatching\CarrierInvoice\ParseGlsEsInvoiceDetail::parse('Courier Logistics invoice'))->toBeNull();

    $claims = "Referencia\tDescripción\tConcepto\tUnidades\tImporte(EUR)\nINDEMNIZACIÓN EXPEDICIÓN 466156021273 - 1000000007\nrefCliente0163022\nSINIESTRO\t1,00\t-38,22\nAbono por acuerdo comercial por pérdida de un bulto en la exp\n1000000008\nSINIESTRO POR ACUERDO\nCOMERCIAL\n-128,14\nTotal Manuales\t-166,36\nGENERAL LOGISTICS SYSTEMS SPAIN, S.A.\nSoporte facturaRectificativa: 65-\n900002\nCliente: 292-10000\nFactura: 65-900002";
    $credit = App\Actions\Dispatching\CarrierInvoice\ParseGlsEsInvoiceDetail::parse($claims);
    expect($credit['kind'])->toBe('claims')
        ->and(collect($credit['lines'])->map(fn ($line) => [$line['expedition'], $line['amount']])->all())->toBe([['1000000007', -38.22], ['1000000008', -128.14]]);
});

test('each GLS line is put on the one shipment it paid for, and a line that fits none or several stays unmatched', function () {
    [$organisation, , $shop] = createShop();
    $warehouse = createWarehouse();
    $customer  = createCustomer($shop);
    $api       = StoreShipper::make()->action($organisation, ['code' => 'GLSAPI'.Str::random(4), 'name' => 'GLS', 'trade_as' => 'gls', 'api_shipper' => 'gls-es']);
    $manual    = StoreShipper::make()->action($organisation, ['code' => 'GLS'.Str::random(4), 'name' => 'GLS manual', 'trade_as' => 'gls']);
    $base      = random_int(2_000_000_000, 8_000_000_000);
    $digits    = (string) random_int(100_000, 999_999);
    $number    = '80-'.$base;

    $shipment = function ($shipper, array $attributes, ?string $deliveryNoteReference = null) use ($organisation, $warehouse, $shop, $customer) {
        $shipment = App\Models\Dispatching\Shipment::create(array_merge([
            'group_id'        => $organisation->group_id,
            'organisation_id' => $organisation->id,
            'shipper_id'      => $shipper->id,
            'tracking'        => (string) random_int(10_000_000, 99_999_999),
            'data'            => [],
            'created_at'      => '2026-09-01 10:00:00',
        ], $attributes));
        if ($deliveryNoteReference) {
            App\Models\Dispatching\DeliveryNote::create([
                'group_id'        => $organisation->group_id,
                'organisation_id' => $organisation->id,
                'slug'            => Str::lower($deliveryNoteReference),
                'warehouse_id'    => $warehouse->id,
                'shop_id'         => $shop->id,
                'customer_id'     => $customer->id,
                'reference'       => $deliveryNoteReference,
                'date'            => '2026-09-01',
                'data'            => [],
            ])->shipments()->attach($shipment->id);
        }

        return $shipment;
    };

    $single = $shipment($api, ['data' => ['codexp' => (string) ($base + 1)]]);
    $split  = $shipment($api, ['data' => ['codexp' => (string) ($base + 3)], 'trackings' => ['A1', 'A2'], 'number_parcels' => 2], 'TST'.$digits);
    $booked = $shipment($api, ['data' => ['codexp' => (string) ($base + 5), 'codexps' => [(string) ($base + 5), (string) ($base + 6)]], 'trackings' => ['B1', 'B2'], 'number_parcels' => 2]);
    $typed  = $shipment($manual, ['tracking' => '11070460'.substr($digits, 0, 2).'4321']);
    $shipment($api, ['data' => ['codexp' => (string) ($base + 9)]]);
    $shipment($api, ['data' => ['codexp' => (string) ($base + 9)]]);

    $line = fn (int $position, int $expedition, array $attributes = []) => App\Models\Dispatching\CarrierInvoiceLine::create(array_merge([
        'group_id'        => $organisation->group_id,
        'organisation_id' => $organisation->id,
        'carrier'         => 'gls-es',
        'invoice_number'  => $number,
        'kind'            => 'shipment',
        'position'        => $position,
        'agency'          => '292',
        'expedition'      => (string) ($base + $expedition),
        'albaran'         => null,
        'sent_on'         => '2026-09-01',
        'amount'          => 10,
    ], $attributes));

    $lines = [
        'single'      => $line(1, 1),
        'splitLast'   => $line(2, 3, ['albaran' => $digits.'22']),
        'splitFirst'  => $line(3, 2, ['albaran' => $digits.'21']),
        'splitExtra'  => $line(4, 4, ['albaran' => $digits.'23']),
        'bookedFirst' => $line(5, 5),
        'bookedOther' => $line(6, 6),
        'typed'       => $line(7, 7, ['albaran' => substr($digits, 0, 2).'4321']),
        'ambiguous'   => $line(8, 9),
        'inbound'     => $line(9, 1, ['kind' => 'inbound', 'agency' => '1069']),
        'claim'       => $line(10, 1, ['kind' => 'claim', 'agency' => null, 'amount' => -5]),
    ];

    App\Actions\Dispatching\CarrierInvoice\ReadCarrierInvoiceDetail::make()->match($organisation->id, $number);
    $on = fn (string $key) => [$lines[$key]->refresh()->shipment_id, $lines[$key]->matched_by];

    expect($on('single'))->toBe([$single->id, 'expedition'])
        ->and($on('splitLast'))->toBe([$split->id, 'expedition'])
        ->and($on('splitFirst'))->toBe([$split->id, 'albaran'])
        ->and($on('splitExtra'))->toBe([null, null])
        ->and($on('bookedFirst'))->toBe([$booked->id, 'expedition'])
        ->and($on('bookedOther'))->toBe([$booked->id, 'expedition'])
        ->and($on('typed'))->toBe([$typed->id, 'tracking'])
        ->and($on('ambiguous'))->toBe([null, null])
        ->and($on('inbound'))->toBe([null, null])
        ->and($on('claim'))->toBe([$single->id, 'expedition'])
        ->and((float) App\Models\Dispatching\Shipment::whereKey($single->id)->withSum(['carrierInvoiceLines as carrier_cost' => fn ($query) => $query->where('kind', 'shipment')], 'amount')->value('carrier_cost'))->toBe(10.0);
});
