<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Actions\Helpers\Media\SaveModelAttachment;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Exceptions\Fulfilment\PalletReturnStockShortException;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatMessage;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailMessageParser;
use App\Actions\Comms\Mailbox\SendChatMessageByGmail;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * HELP-5051. A fulfilment customer that writes its orders in a sentence, "Please ship 1x Batana to
 * all these 5 customers", with one prepaid shipping label PDF per consumer attached. Claude reads
 * the sentence; the email becomes one collection return for the whole lot, as staff keyed them by
 * hand ("5 individual orders"), with the labels attached for the warehouse to print, since the
 * email itself is filed away. The reading is only trusted when PHP can check it: the product's
 * own words, and no other product's, in the email; every quantity written the same; the consumer
 * count written; as many consumers as labels; enough stock. Anything else, replies, carton and
 * FBA jobs included, stays in the inbox for a person. Set on the fulfilment customer:
 * data.ai_order_email = {senders: [...], products: {"Batana Hair": ["batana"]}}; a product not
 * listed there is never ordered automatically.
 */
class ImportPalletReturnFromAiOrderEmail
{
    use AsAction;
    use WithAIGateway;

    public const string MODEL = 'anthropic/claude-sonnet-5.5';

    public const int MAX_UNITS_PER_CONSUMER = 10;

    public const int MAX_BODY_LENGTH = 6000;

    /** @var array<string, mixed>|null what the model last answered, for the dry run */
    public ?array $lastAnswer = null;

    public string $commandSignature = 'fulfilment:ai-order-email-dry-run {fulfilmentCustomer : fulfilment customer id} {senders* : email addresses}';

    public static function fulfilmentCustomerForSender(Shop $shop, ?string $address): ?FulfilmentCustomer
    {
        if (! $address || ! $shop->fulfilment) {
            return null;
        }

        return FulfilmentCustomer::where('fulfilment_id', $shop->fulfilment->id)
            ->whereJsonContains('data->ai_order_email->senders', strtolower($address))
            ->first();
    }

    /**
     * @param array<int, UploadedFile> $labels the PDFs attached to the email
     * @return array<int, PalletReturn>|null
     */
    public function handle(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $body, array $labels, string $gmailMessageId): ?array
    {
        // Two copies of one email on two workers would both pass the checks below during the model's answer.
        return Cache::lock("ai-order-email:$fulfilmentCustomer->id", 180)
            ->block(120, fn () => $this->import($fulfilmentCustomer, $subject, $body, $labels, $gmailMessageId));
    }

    /**
     * @param array<int, UploadedFile> $labels
     * @return array<int, PalletReturn>|null
     */
    private function import(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $body, array $labels, string $gmailMessageId): ?array
    {
        // Seen before: a retry after the return was made but before the email was filed away. The
        // return and its labels are made in one transaction, so it holds them all.
        $existing = $fulfilmentCustomer->palletReturns()->where('data->ai_order_email->gmail_message_id', $gmailMessageId)->first();
        if ($existing) {
            return [$existing];
        }

        // The same label twice, in this email or on an earlier return, is a resend or a mistake.
        $checksums = array_map(fn (UploadedFile $label) => md5_file($label->getPathname()), $labels);
        if (count(array_unique($checksums)) !== count($labels) || self::isLabelAlreadyOnAReturn($checksums)) {
            return null;
        }

        $order = $this->read($fulfilmentCustomer, $subject, $body, count($labels));
        if ($order === null) {
            return null;
        }

        // Unique across all returns, and without a run of digits the other importers would read as an order number.
        $order['customer_reference'] .= ' '.strtr(substr($gmailMessageId, -6), '0123456789', 'ghijklmnop');

        // Short of stock after all: nothing is kept and the email goes to a person.
        try {
            return DB::transaction(fn () => $this->store($fulfilmentCustomer, $order + ['order' => $gmailMessageId], $labels, $gmailMessageId));
        } catch (PalletReturnStockShortException) {
            return null;
        }
    }

    /**
     * @param array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes: string} $order
     * @param array<int, UploadedFile> $labels
     * @return array<int, PalletReturn>
     */
    private function store(FulfilmentCustomer $fulfilmentCustomer, array $order, array $labels, string $gmailMessageId): array
    {
        $created = ImportPalletReturnsFromPickNotice::make()->importOrders($fulfilmentCustomer, [$order], $gmailMessageId, 'ai_order_email');

        if ($created === [] || $created[0]->state !== PalletReturnStateEnum::CONFIRMED) {
            throw PalletReturnStockShortException::forLines([]);
        }

        foreach ($labels as $label) {
            SaveModelAttachment::make()->action($created[0], [
                'path'         => $label->getPathname(),
                'originalName' => $label->getClientOriginalName(),
                'scope'        => PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value,
                'caption'      => pathinfo($label->getClientOriginalName(), PATHINFO_FILENAME),
                'extension'    => 'pdf',
            ]);
        }

        return $created;
    }

    /**
     * What the email would become, or null when it is not one consumer order of one product that
     * can be read without doubt. Used as is by the dry run.
     *
     * @return array{customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes: string}|null
     */
    public function read(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $body, int $labelCount): ?array
    {
        if (! self::isWorthReading($subject, $body, $labelCount)) {
            return null;
        }

        $storedItems = self::offeredStoredItems($fulfilmentCustomer);
        if ($storedItems === []) {
            return null;
        }

        $this->lastAnswer = $this->ask($subject, $body, $labelCount, $storedItems);
        $answer           = $this->lastAnswer;
        $order            = $answer === null ? null : self::check($answer, $subject, $body, $labelCount, $storedItems, self::productKeywords($fulfilmentCustomer, $storedItems));

        // The importer finds the item again by its code, aliases included: it must be the one chosen.
        $resolved = $order ? (ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer)[ImportPalletReturnsFromPickNotice::normaliseCode($order['items'][0]['code'])] ?? null) : null;

        return $resolved && $resolved->id === $answer['stored_item_id'] ? $order : null;
    }

    /**
     * Only the first mail of its thread, and only when Google's own check, the topmost
     * Authentication-Results, found the sender genuine: a forged From with its own label
     * attached would otherwise ship the customer's stock to whoever sent it.
     *
     * @param array<string, mixed> $raw the Gmail message
     */
    public static function isGenuineNewMail(array $raw): bool
    {
        $authentication = (string) GmailMessageParser::header($raw, 'Authentication-Results');
        $fromDomain     = strtolower(Str::after((string) GmailMessageParser::fromAddress($raw)['address'], '@'));

        // Read clause by clause: the envelope sender, which anyone chooses, is inside the spf clause.
        $clauses = array_map('trim', explode(';', $authentication));
        $dmarc   = array_values(array_filter($clauses, fn (string $clause) => str_starts_with(strtolower($clause), 'dmarc=')));

        return Arr::get($raw, 'threadId') === Arr::get($raw, 'id')
            && ! GmailMessageParser::header($raw, 'In-Reply-To')
            && ($clauses[0] ?? null) === 'mx.google.com'
            && count($dmarc) === 1
            && end($clauses) === $dmarc[0]
            && preg_match('/^dmarc=pass\s.*\bheader\.from=([^\s;]+)$/i', $dmarc[0], $match)
            && $fromDomain !== ''
            && strtolower($match[1]) === $fromDomain;
    }

    /**
     * A reply or forward is a person writing about an order, never a new one.
     */
    public static function isWorthReading(?string $subject, string $body, int $labelCount): bool
    {
        return $labelCount >= 1 && ! preg_match('/^\s*(re|fwd?|fw|aw|sv|wg|tr|rv|vs)\s*:/i', (string) $subject) && mb_strlen($body) <= self::MAX_BODY_LENGTH;
    }

    /**
     * @param array<int, string> $checksums
     */
    private static function isLabelAlreadyOnAReturn(array $checksums): bool
    {
        return DB::table('model_has_attachments')
            ->join('media', 'media.id', '=', 'model_has_attachments.media_id')
            ->where('model_has_attachments.model_type', 'PalletReturn')
            ->whereIn('media.checksum', $checksums)
            ->exists();
    }

    /**
     * The checks that do not trust the model: what it says must be in the email and add up.
     *
     * @param array<string, mixed> $answer
     * @param array<int, StoredItem> $storedItems keyed by id
     * @param array<int, array<int, string>> $keywords the words that name each of them, by id
     * @return array{customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes: string}|null
     */
    public static function check(array $answer, ?string $subject, string $body, int $labelCount, array $storedItems, array $keywords): ?array
    {
        $storedItemId = $answer['stored_item_id'] ?? null;
        $storedItem   = is_int($storedItemId) ? ($storedItems[$storedItemId] ?? null) : null;
        $consumers    = $answer['consumers'] ?? null;
        $unitsEach    = $answer['units_per_consumer'] ?? null;
        $text         = "$subject\n$body";
        $named        = array_keys(array_filter($keywords, fn (array $words) => collect($words)->contains(fn (string $word) => $word !== '' && stripos($text, $word) !== false)));
        $withoutCount = is_int($consumers) ? preg_replace(self::consumersPattern($consumers), ' ', $text) : $text;

        if (($answer['is_consumer_order'] ?? false) !== true
            || ($answer['is_certain'] ?? false) !== true
            || ! $storedItem
            || ! is_int($consumers) || ! is_int($unitsEach)
            || $consumers !== $labelCount
            || $unitsEach < 1 || $unitsEach > self::MAX_UNITS_PER_CONSUMER
            || $named !== [$storedItem->id]
            || ($consumers > 1 && ! preg_match(self::consumersPattern($consumers), $text))
            || ! in_array(self::consumerCounts($text), $consumers > 1 ? [[$consumers]] : [[], [1]], true)
            || self::unitCounts($withoutCount) !== [$unitsEach]
            || (float) $storedItem->total_quantity < $consumers * $unitsEach) {
            return null;
        }

        return [
            'customer_reference' => $consumers === 1 ? '1 individual order' : "$consumers individual orders",
            'items'              => [['code' => $storedItem->reference, 'quantity' => (float) ($consumers * $unitsEach)]],
            'customer_notes'     => mb_substr(trim("$subject\n\n$body"), 0, 5000),
        ];
    }

    /**
     * Active stored items only, and none whose reference two of them share: the model picks by id
     * and the importer finds the item again by its reference.
     *
     * @return array<int, StoredItem>
     */
    public static function offeredStoredItems(FulfilmentCustomer $fulfilmentCustomer): array
    {
        $listed      = array_map(fn ($reference) => ImportPalletReturnsFromPickNotice::normaliseCode((string) $reference), array_keys(Arr::get($fulfilmentCustomer->data, 'ai_order_email.products', [])));
        $storedItems = $fulfilmentCustomer->storedItems()
            ->where('state', StoredItemStateEnum::ACTIVE)
            ->get()
            ->filter(fn (StoredItem $storedItem) => in_array(ImportPalletReturnsFromPickNotice::normaliseCode($storedItem->reference), $listed, true))
            ->reject(fn (StoredItem $storedItem) => stripos($storedItem->reference, 'do not use') !== false);

        $shared = $fulfilmentCustomer->storedItems()->get()
            ->countBy(fn (StoredItem $storedItem) => ImportPalletReturnsFromPickNotice::normaliseCode($storedItem->reference))
            ->filter(fn (int $count) => $count > 1);

        return $storedItems
            ->reject(fn (StoredItem $storedItem) => $shared->has(ImportPalletReturnsFromPickNotice::normaliseCode($storedItem->reference)))
            ->keyBy('id')
            ->all();
    }

    /**
     * @param array<int, StoredItem> $storedItems keyed by id
     * @return array<int, array<int, string>>
     */
    public static function productKeywords(FulfilmentCustomer $fulfilmentCustomer, array $storedItems): array
    {
        $listed = collect(Arr::get($fulfilmentCustomer->data, 'ai_order_email.products', []))
            ->mapWithKeys(fn ($words, $reference) => [ImportPalletReturnsFromPickNotice::normaliseCode((string) $reference) => array_values(array_filter(array_map('trim', (array) $words)))]);

        return collect($storedItems)
            ->map(fn (StoredItem $storedItem) => $listed->get(ImportPalletReturnsFromPickNotice::normaliseCode($storedItem->reference), []))
            ->all();
    }

    /**
     * What each past email of these senders would have become, beside the returns staff keyed for
     * the customer within 3 days of it. Reads Gmail and asks the model, recording its usage, and
     * changes nothing else. Stock is today's, and the label dedupe is not run (it needs the files).
     */
    public function asCommand(Command $command): int
    {
        $fulfilmentCustomer = FulfilmentCustomer::findOrFail($command->argument('fulfilmentCustomer'));
        $rows               = [];

        $messages = ChatMessage::query()
            ->whereIn(DB::raw("lower(metadata->'email_from'->>'address')"), array_map('strtolower', $command->argument('senders')))
            ->orderBy('id')
            ->get();

        foreach ($messages as $message) {
            $client = GmailClient::forShop(SendChatMessageByGmail::mailboxShop($message->chatSession));
            $raw    = $client ? rescue(fn () => $client->getMessage((string) Arr::get($message->metadata, 'gmail_message_id')), null, false) : null;

            // As the live run sees it: the Gmail message, its files by name, the gate.
            $subject          = $raw ? GmailMessageParser::header($raw, 'Subject') : Arr::get($message->metadata, 'email_subject');
            $files            = $raw ? array_filter(GmailMessageParser::attachments(Arr::get($raw, 'payload', [])), fn (array $file) => ! $file['inline'] || $file['size'] >= 8192) : [];
            $labelCount       = count(array_filter($files, fn (array $file) => strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION)) === 'pdf'));
            $refusal          = match (true) {
                $raw === null                       => 'not found in Gmail',
                in_array('SPAM', Arr::get($raw, 'labelIds', []), true) => 'came through spam',
                ! self::isGenuineNewMail($raw)      => 'not a genuine first mail of its thread',
                $labelCount !== count($files)       => 'files other than PDFs',
                default                             => null,
            };
            $this->lastAnswer = null;
            $order            = $refusal === null ? $this->read($fulfilmentCustomer, $subject, (string) GmailMessageParser::body($raw), $labelCount) : null;

            $keyed = $fulfilmentCustomer->palletReturns()->withTrashed()
                ->whereBetween('created_at', [$message->created_at, $message->created_at->copy()->addDays(3)])
                ->get()
                ->map(fn (PalletReturn $palletReturn) => $palletReturn->customer_reference.' ['.$palletReturn->items()->with('storedItem')->get()->groupBy('stored_item_id')->map(fn ($items) => $items->first()->storedItem?->reference.' x'.(float) $items->sum('quantity_ordered'))->implode(', ').']')
                ->implode('; ');

            $rows[] = [
                $message->id,
                $message->created_at->format('d M H:i'),
                mb_strimwidth((string) $subject, 0, 50, '…'),
                $labelCount,
                $order ? $order['customer_reference'].': '.$order['items'][0]['code'].' x'.$order['items'][0]['quantity'] : 'inbox',
                mb_strimwidth($refusal ?? (string) Arr::get($this->lastAnswer ?? [], 'reason', $this->lastAnswer === null ? 'not asked' : ''), 0, 70, '…'),
                $keyed ?: '-',
            ];
        }

        $command->table(['message', 'received', 'subject', 'labels', 'would create', 'reason', 'keyed within 3 days'], $rows);

        return 0;
    }

    /**
     * Every quantity written "1x Batana", "3 x capsules" or "x2", once each. A bare digit in a
     * date or a phone number does not count, nor does "x 1,000" count as 1.
     *
     * @return array<int, int>
     */
    private static function unitCounts(string $text): array
    {
        preg_match_all('/(?<![\d.,])(\d+)\s*x\b|\bx\s*(\d+)(?![\d.,])/i', $text, $matches, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $match) => (int) ($match[1] !== '' ? $match[1] : $match[2]), $matches)));
    }

    /**
     * Every consumer count written, "5 customers", "5 x Batana orders", once each.
     *
     * @return array<int, int>
     */
    private static function consumerCounts(string $text): array
    {
        preg_match_all(str_replace('(?<!\d)CONSUMERS', '(?<![\d.,])(\d+)', self::consumersPattern(0, 'CONSUMERS')), $text, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * "all these 5 customers", "5 x Batana orders", "26 labels". Taken out of the text before the
     * units are looked for, so "5 x Batana orders" never reads as 5 units each.
     */
    private static function consumersPattern(int $consumers, ?string $placeholder = null): string
    {
        return '/(?<!\d)'.($placeholder ?? $consumers).'\s*(?:x\s*)?(?:[a-z]+\s+){0,2}(?:customers?|orders?|labels?|consumers?|people)\b/i';
    }

    /**
     * @param array<int, StoredItem> $storedItems
     * @return array<string, mixed>|null
     */
    public function ask(?string $subject, string $body, int $labelCount, array $storedItems): ?array
    {
        $products = collect($storedItems)
            ->map(fn (StoredItem $storedItem) => "- id {$storedItem->id}: {$storedItem->reference}".($storedItem->name ? " ({$storedItem->name})" : ''))
            ->implode("\n");

        try {
            $response = $this->aiRequest()
                ->timeout(60)
                ->post('chat/completions', [
                    'model'           => self::MODEL,
                    'messages'        => [
                        ['role' => 'system', 'content' => $this->instructions()],
                        ['role' => 'user', 'content' => "Products this customer keeps with us:\n$products\n\nShipping label PDFs attached: $labelCount\n\nSubject: $subject\n\n".$body],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'max_tokens'      => 400,
                ])
                ->throw();
        } catch (Throwable $exception) {
            Log::error('AI order email: '.$exception->getMessage());

            return null;
        }

        $content = (string) $response->json('choices.0.message.content');
        $answer  = preg_match('/\{.*\}/s', $content, $match) ? json_decode($match[0], true) : null;

        return is_array($answer) ? Arr::only($answer, ['is_consumer_order', 'is_certain', 'stored_item_id', 'consumers', 'units_per_consumer', 'reason']) : null;
    }

    private function instructions(): string
    {
        return <<<'TEXT'
You read an email a fulfilment customer sent to the warehouse that keeps its stock. It is an order
when it asks the warehouse to ship units of ONE of its products to consumers, one prepaid shipping
label attached per consumer, the SAME number of units to every consumer.

Answer with JSON only:
{"is_consumer_order": bool, "is_certain": bool, "stored_item_id": int|null, "consumers": int|null, "units_per_consumer": int|null, "reason": string}

- stored_item_id: the id of the product from the list given. The email may name it loosely
  ("Batana" for "Batana Hair", "shilajit capsules" for "Shal Cap"). Null when no product, or more
  than one, fits.
- consumers: how many consumers the email says to ship to. "this customer" is 1.
- units_per_consumer: the units each consumer gets.
- is_consumer_order is false for anything else: cartons or pallets to Amazon FBA or another
  warehouse, relabelling, barcodes, collections, questions, changes to an earlier request, stock
  arriving, or more than one product.
- is_certain is false when any of these is in doubt: the product, the number of consumers, the
  units each, consumers getting different quantities, the count of labels not matching the
  consumers, or anything a person should read before shipping. Never guess.
- reason: one short sentence.
TEXT;
    }
}
