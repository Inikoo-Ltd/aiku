<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 09 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\EInvoice;

use App\Actions\Dispatching\CarrierInvoice\ReadCarrierInvoiceDetail;
use App\Actions\Helpers\AI\Traits\WithAICreditErrorHandler;
use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Enums\Accounting\ReceivedEInvoice\ReceivedEInvoiceMatchStateEnum;
use App\Models\Accounting\ReceivedEInvoice;
use App\Models\SysAdmin\Organisation;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailMessageParser;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Throwable;

/**
 * Files every PDF of a mail in the accounts payable mailbox as a received invoice, kept byte for byte, and reads its
 * header with AI. Anyone can write to that address, so the reading is only a proposal: nothing is matched to a
 * supplier or paid without staff. A PDF that is not an invoice is set aside, never deleted. The mailbox itself is not
 * touched: staff still read it in Gmail. At most MAX_PDFS_PER_MAIL PDFs of one mail are filed.
 */
class ProcessAccountsPayableEmail
{
    use AsAction;
    use WithAIGateway;
    use WithAICreditErrorHandler;

    public const string PROVIDER = 'gmail';

    public int $jobTimeout = 600;

    public const int READ_ATTEMPTS = 3;

    public const int MAX_READ_BYTES = 15 * 1024 * 1024;

    public const int MAX_PDFS_PER_MAIL = 10;

    public const int SETTLED_DAYS = 10;

    /**
     * @var list<int>
     */
    public array $jobBackoff = [60, 300, 900];

    private const array KEYS = [
        'is_invoice', 'is_credit_note', 'invoice_number', 'issue_date', 'due_date', 'currency', 'net_total', 'vat_total', 'total_payable',
        'supplier_name', 'supplier_vat_number', 'supplier_company_number', 'order_reference',
    ];

    /**
     * @return list<ReceivedEInvoice>
     */
    public function handle(Organisation $organisation, string $gmailMessageId): array
    {
        $client = GmailClient::forAccountsPayable($organisation);

        if (!$client) {
            return [];
        }

        try {
            $raw = $client->getMessage($gmailMessageId);
        } catch (RequestException $exception) {
            if ($exception->response->status() === 404) {
                return [];
            }

            throw $exception;
        }

        if (array_intersect(Arr::get($raw, 'labelIds', []), ['DRAFT', 'SPAM', 'TRASH', 'CHAT', 'SENT'])) {
            Cache::put(self::settledKey($organisation, $gmailMessageId), true, now()->addDays(self::SETTLED_DAYS));

            return [];
        }

        $from     = GmailMessageParser::fromAddress($raw);
        $received = [];

        $pdfs = array_slice(array_values(array_filter(GmailMessageParser::attachments(Arr::get($raw, 'payload', [])), fn (array $attachment) => $this->isPdf($attachment) && !$this->isPayslip($attachment))), 0, self::MAX_PDFS_PER_MAIL);

        foreach ($pdfs as $attachment) {
            $bytes = $attachment['attachmentId']
                ? $client->getAttachment($gmailMessageId, $attachment['attachmentId'])
                : GmailMessageParser::decodeData((string) $attachment['data']);

            if (!str_contains(substr($bytes, 0, 1024), '%PDF')) {
                continue;
            }

            $sha256 = hash('sha256', $bytes);

            if (ReceivedEInvoice::where('organisation_id', $organisation->id)->where('pdf_sha256', $sha256)->where('provider_transaction_id', '!=', $gmailMessageId.':'.$sha256)->exists()) {
                continue;
            }

            $receivedEInvoice = ReceivedEInvoice::firstOrCreate(
                ['provider' => self::PROVIDER, 'provider_transaction_id' => $gmailMessageId.':'.$sha256],
                [
                    'group_id'        => $organisation->group_id,
                    'organisation_id' => $organisation->id,
                    'sender_name'     => Str::limit(trim((string) ($from['name'] ?: $from['address'])), 250, ''),
                    'received_at'     => Carbon::createFromTimestampMs((int) Arr::get($raw, 'internalDate', now()->getTimestampMs())),
                    'match_data'      => ['email' => [
                        'from'      => Str::limit((string) $from['address'], 250, ''),
                        'subject'   => Str::limit((string) GmailMessageParser::header($raw, 'Subject'), 250, ''),
                        'file_name' => Str::limit($attachment['filename'], 250, ''),
                    ]],
                ]
            );

            if ($receivedEInvoice->organisation_id !== $organisation->id) {
                continue;
            }

            $receivedEInvoice->storePdf($bytes);
            ReadCarrierInvoiceDetail::dispatch($receivedEInvoice);

            if (self::needsReading($receivedEInvoice)) {
                $this->read($receivedEInvoice, $bytes);
            }

            $received[] = $receivedEInvoice;
        }

        if (!array_filter($received, fn (ReceivedEInvoice $receivedEInvoice) => self::needsReading($receivedEInvoice))) {
            Cache::put(self::settledKey($organisation, $gmailMessageId), true, now()->addDays(self::SETTLED_DAYS));
        }

        return $received;
    }

    public static function settledKey(Organisation $organisation, string $gmailMessageId): string
    {
        return "accounts-payable-gmail-settled:$organisation->id:$gmailMessageId";
    }

    /**
     * Read once. A reading the model got wrong is tried again up to READ_ATTEMPTS times; an outage of the AI service
     * (no credit, 429, 5xx, no connection) is not counted, it is tried again on the next run while the mail is swept.
     * A PDF the AI service refuses to open (400, 413, 422) is refused every time, so it is asked once.
     * Once staff decided on the row it is theirs and never read again.
     */
    public static function needsReading(ReceivedEInvoice $receivedEInvoice): bool
    {
        return data_get($receivedEInvoice->match_data, 'read_at') === null
            && data_get($receivedEInvoice->match_data, 'decided_by') === null
            && $receivedEInvoice->match_state === ReceivedEInvoiceMatchStateEnum::UNMATCHED
            && (int) data_get($receivedEInvoice->match_data, 'read_attempts', 0) < self::READ_ATTEMPTS;
    }

    /**
     * @param  array{filename: string, mimeType: string}  $attachment
     */
    private function isPdf(array $attachment): bool
    {
        return $attachment['mimeType'] === 'application/pdf' || Str::endsWith(Str::lower($attachment['filename']), '.pdf');
    }

    /**
     * Payroll's payslips reach the same mailbox. They are staff records, so they stay in Gmail: never downloaded, filed
     * or sent to the AI. Only the file name decides, so an invoice in a mail about payslips is still filed.
     *
     * @param  array{filename: string, mimeType: string}  $attachment
     */
    private function isPayslip(array $attachment): bool
    {
        return preg_match('/pay[\s_-]?slip/i', $attachment['filename']) === 1;
    }

    private function read(ReceivedEInvoice $receivedEInvoice, string $bytes): void
    {
        if (strlen($bytes) > self::MAX_READ_BYTES) {
            $this->save($receivedEInvoice, ['parse_error' => __('Too large to be read: enter it by hand.')], ['read_attempts' => self::READ_ATTEMPTS]);

            return;
        }

        try {
            $reading = $this->ask($bytes, (string) data_get($receivedEInvoice->match_data, 'email.file_name'));

            if (!$reading['is_invoice']) {
                $this->save(
                    $receivedEInvoice,
                    ['parse_error' => null, 'match_state' => ReceivedEInvoiceMatchStateEnum::IGNORED],
                    ['read_at' => now()->toIso8601String(), 'decided_note' => __('Set aside: the PDF read is not an invoice')]
                );

                return;
            }

            $this->save($receivedEInvoice, [
                'parse_error'             => null,
                'document_type'           => $reading['is_credit_note'] ? 'credit_note' : 'invoice',
                'document_number'         => $reading['invoice_number'],
                'issue_date'              => $this->date($reading['issue_date']),
                'due_date'                => $this->date($reading['due_date']),
                'currency_code'           => $reading['currency'],
                'net_amount'              => $reading['net_total'],
                'tax_amount'              => $reading['vat_total'],
                'total_amount'            => $reading['total_payable'],
                'payable_amount'          => $reading['total_payable'],
                'supplier_name'           => $reading['supplier_name'],
                'supplier_vat_number'     => $reading['supplier_vat_number'],
                'supplier_company_number' => $reading['supplier_company_number'],
                'order_reference'         => $reading['order_reference'],
            ], ['read_at' => now()->toIso8601String()], suggest: true);
        } catch (Throwable $exception) {
            report($exception);
            $this->save(
                $receivedEInvoice,
                ['parse_error' => $this->isAICreditThrowable($exception) ? __('The AI service has run out of credit.') : __('The invoice could not be read.')],
                match (true) {
                    $this->isOutage($exception)            => [],
                    $this->isDocumentRefused($exception)   => ['read_attempts' => self::READ_ATTEMPTS],
                    default                                => ['read_attempts' => (int) data_get($receivedEInvoice->match_data, 'read_attempts', 0) + 1],
                }
            );
        }
    }

    /**
     * Written only while the row still waits for its reading: staff may have matched or set it aside meanwhile.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $matchData
     */
    private function save(ReceivedEInvoice $receivedEInvoice, array $attributes, array $matchData, bool $suggest = false): void
    {
        DB::transaction(function () use ($receivedEInvoice, $attributes, $matchData, $suggest) {
            $current = ReceivedEInvoice::lockForUpdate()->find($receivedEInvoice->id);

            if (!$current || !self::needsReading($current)) {
                return;
            }

            $current->update([...$attributes, 'match_data' => [...$current->match_data, ...$matchData]]);

            if ($suggest) {
                $current->update(['match_data' => [...$current->match_data, 'suggestion' => SuggestReceivedEInvoiceMatch::run($current)]]);
            }

            ResolveReceivedEInvoice::run($current);
        });

        $receivedEInvoice->refresh();
    }

    private function isOutage(Throwable $exception): bool
    {
        return $this->isAICreditThrowable($exception)
            || $exception instanceof ConnectionException
            || ($exception instanceof RequestException && ($exception->response->status() === 429 || $exception->response->serverError()));
    }

    private function isDocumentRefused(Throwable $exception): bool
    {
        return $exception instanceof RequestException && in_array($exception->response->status(), [400, 413, 422], true);
    }

    private function date(?string $date): ?string
    {
        $parsed = $date ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;

        return $parsed && $parsed->format('Y-m-d') === $date && (int) $parsed->format('Y') >= 2000 && (int) $parsed->format('Y') <= 2100 ? $date : null;
    }

    /**
     * ponytail: one reader on the header only, unlike the two that read delivery invoices into the costing; this
     * reading is only shown to staff. Add a second reader before anything is paid from it.
     *
     * @return array<string, mixed>
     */
    private function ask(string $bytes, string $fileName): array
    {
        $model = Arr::first(array_filter((array) config('services.stock_delivery_documents.readers')));

        if (!$model) {
            throw new RuntimeException('No document reader set in services.stock_delivery_documents.readers');
        }

        $prompt = 'Read this document a supplier sent to our accounts payable mailbox and return its header as JSON.'
            ."\nCopy every number exactly as printed. Leave a field null when the document does not show it: never guess, round, convert or calculate."
            ."\nsupplier_name is the company that issued it, with its VAT number and company registration number as printed. order_reference is our order or purchase order number when printed."
            ."\nnet_total is the total before VAT, vat_total the VAT, total_payable the amount to pay. Dates as YYYY-MM-DD, currency as the ISO 4217 code."
            ."\nSet is_credit_note to true for a credit note. Set is_invoice to false when the document is not an invoice or credit note, for instance a statement, a quote, a delivery note or a brochure.";

        $response = $this->aiRequest()
            ->timeout(240)
            ->truncateExceptionsAt(1000)
            ->post('chat/completions', [
                'model'           => $this->aiModel($model),
                'messages'        => [['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'file', 'file' => ['filename' => $fileName ?: 'invoice.pdf', 'file_data' => 'data:application/pdf;base64,'.base64_encode($bytes)]],
                ]]],
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'received_invoice', 'strict' => true, 'schema' => self::schema()]],
            ]);

        $this->guardAICreditResponse($response, 'grp');

        $response->throw();

        $reading = json_decode(trim((string) preg_replace('/^```(?:json)?|```$/m', '', trim((string) $response->json('choices.0.message.content')))), true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($reading) || array_diff(self::KEYS, array_keys($reading))) {
            throw new RuntimeException("$model did not return an invoice reading");
        }

        foreach (['net_total', 'vat_total', 'total_payable'] as $amount) {
            $reading[$amount] = is_numeric($reading[$amount]) && abs((float) $reading[$amount]) < 1e15 ? round((float) $reading[$amount], 2) : null;
        }
        foreach (['invoice_number', 'supplier_name', 'supplier_vat_number', 'supplier_company_number', 'order_reference'] as $text) {
            $reading[$text] = filled($reading[$text]) ? Str::limit(trim((string) $reading[$text]), 250, '') : null;
        }
        $currency            = strtoupper(trim((string) $reading['currency']));
        $reading['currency'] = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null;

        return $reading;
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        $nullableString = ['type' => ['string', 'null']];
        $nullableNumber = ['type' => ['number', 'null']];

        return [
            'type'                 => 'object',
            'additionalProperties' => false,
            'required'             => self::KEYS,
            'properties'           => [
                'is_invoice'              => ['type' => 'boolean'],
                'is_credit_note'          => ['type' => 'boolean'],
                'invoice_number'          => $nullableString,
                'issue_date'              => $nullableString,
                'due_date'                => $nullableString,
                'currency'                => $nullableString,
                'net_total'               => $nullableNumber,
                'vat_total'               => $nullableNumber,
                'total_payable'           => $nullableNumber,
                'supplier_name'           => $nullableString,
                'supplier_vat_number'     => $nullableString,
                'supplier_company_number' => $nullableString,
                'order_reference'         => $nullableString,
            ],
        ];
    }
}
