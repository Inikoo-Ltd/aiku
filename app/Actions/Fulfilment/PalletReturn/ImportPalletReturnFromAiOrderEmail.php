<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Comms\Mailbox\SendChatMessageByGmail;
use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Actions\Helpers\AI\Traits\WithAIGateway;
use App\Actions\Helpers\Media\SaveModelAttachment;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\StoredItem\StoredItemStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Chat\ChatMessage;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailMessageParser;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Nightwatch\Facades\Nightwatch;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

/**
 * HELP-5051. Fulfilment customers that write their orders in sentences. Claude reads the email and
 * this class only acts on what the email itself bears out, so a misreading goes to a person
 * instead of shipping the wrong goods. Each new email becomes one collection return, the way staff
 * keyed them by hand:
 *
 * - consumer orders, "Please ship 1x Batana to all these 5 customers", one prepaid label PDF per
 *   consumer, also in groups ("2x for 1 customer, 1x each for the other 2"): "5 individual
 *   orders", the labels attached as shipping labels;
 * - carton jobs, "10 Cartons (each contains 72 Units)" to Amazon FBA: "FBA 10 cartons", their files
 *   (carton labels, packing list, invoice) attached for the warehouse;
 * - stock not booked in yet: the return waits as a draft and confirms itself when the stock is
 *   there (ConfirmAiOrderEmailReturnsWaitingForStock);
 * - a reply in the thread of one of these returns that changes a count, "instead of 8, prepare 7",
 *   changes the return while it is not being picked; when it also asks something, the email still
 *   goes to a person to answer.
 *
 * Switched on per fulfilment customer: data.ai_order_email = {senders: [...], products:
 * {"Batana Hair": ["batana"]}}. A product not listed is never ordered automatically.
 */
class ImportPalletReturnFromAiOrderEmail
{
    use AsAction;
    use WithAIGateway;

    public const string MODEL = 'anthropic/claude-sonnet-5.5';

    public const int MAX_UNITS_PER_CONSUMER = 10;

    public const int MAX_BODY_LENGTH = 6000;

    private const string COURIERS = 'dpd|royal\s*mail|evri|ups|dhl|gls|parcelforce|yodel|hermes|fedex|amazon';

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
     * Null leaves the email in the inbox for a person.
     *
     * @param array<string, mixed> $raw the Gmail message
     * @param array<int, UploadedFile> $files everything attached to it
     * @return array<int, PalletReturn>|null
     */
    public function handle(FulfilmentCustomer $fulfilmentCustomer, array $raw, string $body, array $files): ?array
    {
        // Two copies of one email on two workers would both pass the checks below during the model's answer.
        return Cache::lock("ai-order-email:$fulfilmentCustomer->id", 180)
            ->block(120, fn () => self::isFirstInThread($raw)
                ? $this->importNew($fulfilmentCustomer, $raw, $body, $files)
                : $this->importChange($fulfilmentCustomer, $raw, $body, $files));
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<int, UploadedFile> $files
     * @return array<int, PalletReturn>|null
     */
    private function importNew(FulfilmentCustomer $fulfilmentCustomer, array $raw, string $body, array $files): ?array
    {
        $gmailMessageId = (string) Arr::get($raw, 'id');

        // Seen before: a retry after the return was made but before the email was filed away.
        $existing = $fulfilmentCustomer->palletReturns()->where('data->ai_order_email->gmail_message_id', $gmailMessageId)->first();
        if ($existing) {
            return [$existing];
        }

        // The same file twice, in this email or on an earlier return, is a resend or a mistake.
        $checksums = array_map(fn (UploadedFile $file) => md5_file($file->getPathname()), $files);
        if (count(array_unique($checksums)) !== count($files) || self::isFileAlreadyOnAReturn($checksums)) {
            return null;
        }

        $pdfCount = count(array_filter($files, fn (UploadedFile $file) => strtolower($file->getClientOriginalExtension()) === 'pdf'));
        $order    = $this->read($fulfilmentCustomer, GmailMessageParser::header($raw, 'Subject'), $body, $pdfCount);

        // Consumer orders bring their labels and nothing else: anything more would be filed away unseen.
        if ($order === null || ($order['kind'] === 'consumer_order' && $pdfCount !== count($files))) {
            return null;
        }

        // Unique across all returns, and without a run of digits the other importers would read as an order number.
        $order['customer_reference'] .= ' '.strtr(substr($gmailMessageId, -6), '0123456789', 'ghijklmnop');

        $palletReturn = DB::transaction(fn () => $this->store($fulfilmentCustomer, $order, $files, $gmailMessageId, (string) Arr::get($raw, 'threadId')));

        return $palletReturn ? [$palletReturn] : null;
    }

    /**
     * @param array{kind: string, stored_item_id: int, quantity: float, units_per_carton: int|null, customer_reference: string, customer_notes: string} $order
     * @param array<int, UploadedFile> $files
     */
    private function store(FulfilmentCustomer $fulfilmentCustomer, array $order, array $files, string $gmailMessageId, string $threadId): ?PalletReturn
    {
        $storedItem = StoredItem::findOrFail($order['stored_item_id']);
        $created    = ImportPalletReturnsFromPickNotice::make()->importOrders($fulfilmentCustomer, [[
            'order'              => $gmailMessageId,
            'customer_reference' => $order['customer_reference'],
            'customer_notes'     => $order['customer_notes'],
            'items'              => [['code' => $storedItem->reference, 'quantity' => $order['quantity']]],
        ]], $gmailMessageId, 'ai_order_email');

        if ($created === []) {
            return null;
        }

        $palletReturn = $created[0]->refresh();
        $isConfirmed  = $palletReturn->state === PalletReturnStateEnum::CONFIRMED;

        // A draft short of stock would still hold the stock there is, and every later order of the
        // product would wait behind it: it holds nothing until the job confirms it.
        if (! $isConfirmed) {
            AllocateStoredItemToReturn::run($palletReturn, $storedItem, 0);
        }

        $palletReturn->update(['data' => array_merge($palletReturn->data ?? [], ['ai_order_email' => [
            'order'             => $gmailMessageId,
            'gmail_message_id'  => $gmailMessageId,
            'gmail_thread_id'   => $threadId,
            'kind'              => $order['kind'],
            'stored_item_id'    => $storedItem->id,
            'quantity'          => $order['quantity'],
            'units_per_carton'  => $order['units_per_carton'],
            'waiting_for_stock' => ! $isConfirmed,
            'original_text'     => $order['customer_notes'],
            'changes'           => [],
            'label_media_ids'   => [],
        ]])]);

        if (! $isConfirmed) {
            UpdatePalletReturn::make()->action($palletReturn, ['internal_notes' => trim(
                $palletReturn->internal_notes."\nWaiting for stock: confirms itself when the stock is booked in."
            )]);
        }

        // A shipping label on an unconfirmed return without a courier would stop it being submitted,
        // so a waiting return keeps its labels as other files until it confirms.
        $scope = $order['kind'] === 'consumer_order' && $isConfirmed ? PalletReturnAttachmentScopeEnum::SHIPPING_LABEL : PalletReturnAttachmentScopeEnum::OTHER;
        $mediaIds = [];
        foreach ($files as $file) {
            $mediaIds[] = SaveModelAttachment::make()->action($palletReturn, [
                'path'         => $file->getPathname(),
                'originalName' => $file->getClientOriginalName(),
                'scope'        => $scope->value,
                'caption'      => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'extension'    => strtolower($file->getClientOriginalExtension()),
            ])->id;
        }

        $palletReturn->update(['data' => array_merge($palletReturn->data, ['ai_order_email' => array_merge($palletReturn->data['ai_order_email'], ['label_media_ids' => $mediaIds])])]);

        return $palletReturn->refresh();
    }

    /**
     * A reply in the thread of a return made from email. Only a change of one count of what was
     * asked for, while the return is not being picked, and never a reply bringing new files.
     *
     * @param array<string, mixed> $raw
     * @param array<int, UploadedFile> $files
     * @return array<int, PalletReturn>|null
     */
    private function importChange(FulfilmentCustomer $fulfilmentCustomer, array $raw, string $body, array $files): ?array
    {
        $gmailMessageId = (string) Arr::get($raw, 'id');
        $palletReturn   = $fulfilmentCustomer->palletReturns()->where('data->ai_order_email->gmail_thread_id', (string) Arr::get($raw, 'threadId'))->first();

        if (! $palletReturn || $files !== [] || mb_strlen($body) > self::MAX_BODY_LENGTH) {
            return null;
        }

        // A retry: the change is made; a reply that also asked something still goes to a person.
        $seen = Arr::get($palletReturn->data, "ai_order_email.changes.$gmailMessageId");
        if ($seen !== null) {
            return $seen['needs_reply'] ? null : [$palletReturn];
        }

        $data       = Arr::get($palletReturn->data, 'ai_order_email', []);
        $storedItem = StoredItem::find($data['stored_item_id'] ?? null);
        $reply      = self::withoutQuotedText($body);
        if (! $storedItem || ($data['kind'] ?? null) !== 'carton_shipment' || ! self::isChangeable($palletReturn)) {
            return null;
        }

        $answer = $this->askAboutChange($palletReturn, $storedItem, $reply);
        if (! $answer || self::checkChange($answer, $reply, $data) === null) {
            return null;
        }

        // Read again under a lock: picking may have started, or the stock come in, during the model's answer.
        $isChanged = DB::transaction(function () use ($palletReturn, $storedItem, $answer, $gmailMessageId, $reply) {
            $palletReturn = PalletReturn::lockForUpdate()->find($palletReturn->id);
            $data         = $palletReturn->data['ai_order_email'];
            $quantity     = self::checkChange($answer, $reply, $data);
            $isWaiting    = $palletReturn->state === PalletReturnStateEnum::IN_PROCESS && $data['waiting_for_stock'];

            if ($quantity === null || ! self::isChangeable($palletReturn)
                || (! $isWaiting && (AllocateStoredItemToReturn::freeQuantity($palletReturn, $storedItem) < $quantity || (float) $palletReturn->items()->sum('quantity_ordered') !== (float) $data['quantity']))) {
                return false;
            }

            if (! $isWaiting) {
                AllocateStoredItemToReturn::run($palletReturn, $storedItem, $quantity);
            }

            $palletReturn->update(['data' => array_merge($palletReturn->data, ['ai_order_email' => array_merge($data, [
                'quantity' => $quantity,
                'changes'  => ($data['changes'] ?? []) + [$gmailMessageId => ['from' => $answer['change']['from'], 'needs_reply' => $answer['needs_reply']]],
            ])])]);

            UpdatePalletReturn::make()->action($palletReturn->refresh(), [
                'internal_notes' => mb_substr(trim($palletReturn->internal_notes."\nChanged by the customer's email: {$answer['change']['from']} to {$answer['change']['to']} cartons, {$storedItem->reference} ".(float) $data['quantity']." to $quantity."), 0, 4000),
                'customer_notes' => mb_substr(trim($palletReturn->customer_notes."\n\nChange: ".$reply), 0, 5000),
            ]);

            return true;
        });

        return $isChanged && $answer['needs_reply'] === false ? [$palletReturn->refresh()] : null;
    }

    /**
     * Not yet given to the pickers: a draft or a confirmed return with no line in a picking session.
     */
    private static function isChangeable(PalletReturn $palletReturn): bool
    {
        return ! $palletReturn->trashed()
            && in_array($palletReturn->state, [PalletReturnStateEnum::IN_PROCESS, PalletReturnStateEnum::CONFIRMED], true)
            && ! $palletReturn->items()->where(fn ($query) => $query->whereNotNull('picking_session_id')->orWhere('quantity_picked', '>', 0))->exists();
    }

    /**
     * What the email would become, or null when it cannot be read without doubt.
     *
     * @return array{kind: string, stored_item_id: int, quantity: float, units_per_carton: int|null, customer_reference: string, customer_notes: string}|null
     */
    public function read(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $body, int $pdfCount): ?array
    {
        $this->lastAnswer = null;

        if (! self::isWorthReading($subject, $body)) {
            return null;
        }

        $storedItems = self::offeredStoredItems($fulfilmentCustomer);
        if ($storedItems === []) {
            return null;
        }

        $this->lastAnswer = $this->ask($subject, $body, $pdfCount, $storedItems);
        $order            = $this->lastAnswer === null ? null : self::check($this->lastAnswer, $subject, $body, $pdfCount, $storedItems, self::productKeywords($fulfilmentCustomer, $storedItems));

        // The importer finds the item again by its code, aliases included: it must be the one chosen.
        $resolved = $order ? (ImportPalletReturnsFromPickNotice::make()->storedItemsByCode($fulfilmentCustomer)[ImportPalletReturnsFromPickNotice::normaliseCode($storedItems[$order['stored_item_id']]->reference)] ?? null) : null;

        return $resolved && $resolved->id === $order['stored_item_id'] ? $order : null;
    }

    /**
     * Only when Google's own check, the topmost Authentication-Results, found the sender genuine: a
     * forged From with its own label attached would otherwise ship the customer's stock to whoever
     * sent it. Read clause by clause: the envelope sender, which anyone chooses, sits inside the spf one.
     *
     * @param array<string, mixed> $raw the Gmail message
     */
    public static function isAuthenticated(array $raw): bool
    {
        $authentication = (string) GmailMessageParser::header($raw, 'Authentication-Results');
        $fromDomain     = strtolower(Str::after((string) GmailMessageParser::fromAddress($raw)['address'], '@'));
        $clauses        = array_map('trim', explode(';', $authentication));
        $dmarc          = array_values(array_filter($clauses, fn (string $clause) => str_starts_with(strtolower($clause), 'dmarc=')));

        return ($clauses[0] ?? null) === 'mx.google.com'
            && count($dmarc) === 1
            && end($clauses) === $dmarc[0]
            && preg_match('/^dmarc=pass\s.*\bheader\.from=([^\s;]+)$/i', $dmarc[0], $match)
            && $fromDomain !== ''
            && strtolower($match[1]) === $fromDomain;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function isFirstInThread(array $raw): bool
    {
        return Arr::get($raw, 'threadId') === Arr::get($raw, 'id') && ! GmailMessageParser::header($raw, 'In-Reply-To');
    }

    /**
     * A reply or forward that starts its own thread is a person writing about something, never a new order.
     */
    public static function isWorthReading(?string $subject, string $body): bool
    {
        return ! preg_match('/^\s*(re|fwd?|fw|aw|sv|wg|tr|rv|vs)\s*:/i', (string) $subject) && mb_strlen($body) <= self::MAX_BODY_LENGTH;
    }

    /**
     * The checks that do not trust the model: what it says must be written in the email and add up.
     *
     * @param array<string, mixed> $answer
     * @param array<int, StoredItem> $storedItems keyed by id
     * @param array<int, array<int, string>> $keywords the words that name each of them, by id
     * @return array{kind: string, stored_item_id: int, quantity: float, units_per_carton: int|null, customer_reference: string, customer_notes: string}|null
     */
    public static function check(array $answer, ?string $subject, string $body, int $pdfCount, array $storedItems, array $keywords): ?array
    {
        $storedItemId = $answer['stored_item_id'] ?? null;
        $storedItem   = is_int($storedItemId) ? ($storedItems[$storedItemId] ?? null) : null;
        $text         = "$subject\n$body";
        $named        = array_keys(array_filter($keywords, fn (array $words) => collect($words)->contains(fn (string $word) => $word !== '' && stripos($text, $word) !== false)));

        if (($answer['is_certain'] ?? false) !== true || ! $storedItem || $named !== [$storedItem->id]) {
            return null;
        }

        $order = match ($answer['kind'] ?? null) {
            'consumer_order'  => self::checkConsumerOrder($answer, $text, $pdfCount),
            'carton_shipment' => self::checkCartons($answer, $text),
            default           => null,
        };

        return $order === null ? null : $order + [
            'stored_item_id' => $storedItem->id,
            'customer_notes' => mb_substr(trim("$subject\n\n$body"), 0, 5000),
        ];
    }

    /**
     * Groups of consumers getting the same units: "1x to all these 5 customers", or "2x for 1
     * customer, 1x each for the other 2". As many consumers as labels; every consumer count and
     * every quantity written is one of the groups' (or the total); and with more than one group each
     * group's count and quantity are written side by side, so the model cannot swap them.
     *
     * @param array<string, mixed> $answer
     * @return array{kind: string, quantity: float, units_per_carton: null, customer_reference: string}|null
     */
    private static function checkConsumerOrder(array $answer, string $text, int $pdfCount): ?array
    {
        $groups = $answer['groups'] ?? null;
        if (! is_array($groups) || $groups === [] || count($groups) > 5) {
            return null;
        }

        foreach ($groups as $group) {
            if (! is_array($group) || ! is_int($group['consumers'] ?? null) || ! is_int($group['units_each'] ?? null)
                || $group['consumers'] < 1 || $group['units_each'] < 1 || $group['units_each'] > self::MAX_UNITS_PER_CONSUMER) {
                return null;
            }
        }

        $consumers = array_sum(array_column($groups, 'consumers'));
        $units     = array_values(array_unique(array_column($groups, 'units_each')));
        $text      = self::withoutCourierCounts($text);
        $written   = self::consumerCounts($text);

        if ($consumers !== $pdfCount
            || count($units) !== count($groups)
            || array_diff($written, [...array_column($groups, 'consumers'), $consumers]) !== []
            || self::sorted(self::unitCounts(preg_replace(self::consumersPattern(), ' ', $text))) !== self::sorted($units)) {
            return null;
        }

        if (count($groups) === 1) {
            if ($consumers > 1 && ! in_array($consumers, $written, true)) {
                return null;
            }
        } else {
            foreach ($groups as $group) {
                if (! self::isWrittenTogether($text, $group, $groups)) {
                    return null;
                }
            }
        }

        return [
            'kind'               => 'consumer_order',
            'quantity'           => (float) array_sum(array_map(fn (array $group) => $group['consumers'] * $group['units_each'], $groups)),
            'units_per_carton'   => null,
            'customer_reference' => $consumers === 1 ? '1 individual order' : "$consumers individual orders",
        ];
    }

    /**
     * "Total: 10 Cartons (each contains 72 Units)": the total is the largest carton count written
     * (the others are parts of it), and the units per carton the only unit count written.
     *
     * @param array<string, mixed> $answer
     * @return array{kind: string, quantity: float, units_per_carton: int, customer_reference: string}|null
     */
    private static function checkCartons(array $answer, string $text): ?array
    {
        $cartons        = $answer['cartons'] ?? null;
        $unitsPerCarton = $answer['units_per_carton'] ?? null;

        preg_match_all('/(?<![\d.,])(\d+)\s*cartons?\b/i', $text, $cartonCounts);
        preg_match_all('/(?<![\d.,])(\d+)\s*units?\b/i', $text, $unitCounts);
        $cartonCounts = array_map('intval', $cartonCounts[1]);

        if (! is_int($cartons) || ! is_int($unitsPerCarton) || $cartons < 1 || $unitsPerCarton < 1
            || $cartonCounts === [] || max($cartonCounts) !== $cartons
            || ! in_array(array_sum(array_diff(array_unique($cartonCounts), [$cartons])), [0, $cartons], true)
            || array_values(array_unique(array_map('intval', $unitCounts[1]))) !== [$unitsPerCarton]) {
            return null;
        }

        return [
            'kind'               => 'carton_shipment',
            'quantity'           => (float) ($cartons * $unitsPerCarton),
            'units_per_carton'   => $unitsPerCarton,
            'customer_reference' => "FBA $cartons cartons",
        ];
    }

    /**
     * "Instead of 8, please prepare 7 [cartons]": both numbers in the reply, the old one in the
     * order as first asked for, counted the same way. The new quantity follows from the old one.
     *
     * @param array<string, mixed> $answer
     * @param array<string, mixed> $data the return's data.ai_order_email
     */
    public static function checkChange(array $answer, string $reply, array $data): ?float
    {
        $change = $answer['change'] ?? null;
        if (($answer['kind'] ?? null) !== 'change' || ($answer['is_certain'] ?? false) !== true || ! is_bool($answer['needs_reply'] ?? null)
            || ! is_array($change) || ($change['counts'] ?? null) !== 'cartons' || ! is_int($change['from'] ?? null) || ! is_int($change['to'] ?? null)
            || $change['from'] === $change['to'] || ! is_int($data['units_per_carton'] ?? null)) {
            return null;
        }

        $cartons  = fn (string $text) => array_map('intval', preg_match_all('/(?<![\d.,])(\d+)\s*cartons?\b/i', $text, $matches) ? $matches[1] : []);
        $quantity = (float) ($data['quantity'] ?? 0) + ($change['to'] - $change['from']) * $data['units_per_carton'];

        // One change to each count of the first email: a reminder repeating it is not a second change,
        // and a reply also changing another count ("7 without barcode and 3 with") is not one change.
        if (! preg_match('/(?<![\d.,])'.$change['from'].'(?!\d|[.,]\d)/', $reply)
            || ! in_array($change['to'], $cartons($reply), true)
            || array_diff($cartons($reply), [$change['from'], $change['to']]) !== []
            || ! in_array($change['from'], $cartons((string) ($data['original_text'] ?? '')), true)
            || in_array($change['from'], array_column($data['changes'] ?? [], 'from'), true)
            || $quantity <= 0) {
            return null;
        }

        return $quantity;
    }

    /**
     * Active stored items listed for the customer, and none whose reference two of them share: the
     * model picks by id and the importer finds the item again by its reference.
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
     * changes nothing else. Stock is today's; the file dedupe and replies are not run.
     */
    public function asCommand(Command $command): int
    {
        Nightwatch::dontSample();

        $fulfilmentCustomer = FulfilmentCustomer::findOrFail($command->argument('fulfilmentCustomer'));
        $rows               = [];

        $messages = ChatMessage::query()
            ->whereIn(DB::raw("lower(metadata->'email_from'->>'address')"), array_map('strtolower', $command->argument('senders')))
            ->orderBy('id')
            ->get();

        foreach ($messages as $message) {
            $client = GmailClient::forShop(SendChatMessageByGmail::mailboxShop($message->chatSession));
            $raw    = $client ? rescue(fn () => $client->getMessage((string) Arr::get($message->metadata, 'gmail_message_id')), null, false) : null;

            $subject  = $raw ? GmailMessageParser::header($raw, 'Subject') : Arr::get($message->metadata, 'email_subject');
            $files    = $raw ? array_filter(GmailMessageParser::attachments(Arr::get($raw, 'payload', [])), fn (array $file) => ! $file['inline'] || $file['size'] >= 8192) : [];
            $pdfCount = count(array_filter($files, fn (array $file) => strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION)) === 'pdf'));
            $refusal  = match (true) {
                $raw === null                                           => 'not found in Gmail',
                in_array('SPAM', Arr::get($raw, 'labelIds', []), true) => 'came through spam',
                ! self::isAuthenticated($raw)                           => 'sender not authenticated by Gmail',
                ! self::isFirstInThread($raw)                           => 'a reply: only changes to a return made from email are read',
                default                                                 => null,
            };
            $order = $refusal === null ? $this->read($fulfilmentCustomer, $subject, (string) GmailMessageParser::body($raw), $pdfCount) : null;
            if ($order && $order['kind'] === 'consumer_order' && $pdfCount !== count($files)) {
                [$order, $refusal] = [null, 'files other than labels'];
            }

            $keyed = $fulfilmentCustomer->palletReturns()->withTrashed()
                ->whereBetween('created_at', [$message->created_at, $message->created_at->copy()->addDays(3)])
                ->get()
                ->map(fn (PalletReturn $palletReturn) => $palletReturn->customer_reference.' ['.$palletReturn->items()->with('storedItem')->get()->groupBy('stored_item_id')->map(fn ($items) => $items->first()->storedItem?->reference.' x'.(float) $items->sum('quantity_ordered'))->implode(', ').']')
                ->implode('; ');

            $rows[] = [
                $message->id,
                $message->created_at->format('d M H:i'),
                mb_strimwidth((string) $subject, 0, 50, '…'),
                $pdfCount,
                $order ? $order['customer_reference'].': '.StoredItem::find($order['stored_item_id'])?->reference.' x'.$order['quantity'] : 'inbox',
                mb_strimwidth($refusal ?? (string) Arr::get($this->lastAnswer ?? [], 'reason', 'not asked'), 0, 70, '…'),
                $keyed ?: '-',
            ];
        }

        $command->table(['message', 'received', 'subject', 'PDFs', 'would create', 'reason', 'keyed within 3 days'], $rows);

        return 0;
    }

    /**
     * @param array<int, string> $checksums
     */
    private static function isFileAlreadyOnAReturn(array $checksums): bool
    {
        return $checksums !== [] && DB::table('model_has_attachments')
            ->join('media', 'media.id', '=', 'model_has_attachments.media_id')
            ->where('model_has_attachments.model_type', 'PalletReturn')
            ->whereIn('media.checksum', $checksums)
            ->exists();
    }

    /**
     * "24x via DPD, 1x via Evri" counts labels by courier, not units.
     */
    private static function withoutCourierCounts(string $text): string
    {
        return preg_replace('/(?<![\d.,])\d+\s*x?\s*(?:via|by|with)\s+(?:'.self::COURIERS.')\b/i', ' ', $text);
    }

    /**
     * @param array{consumers: int, units_each: int} $group
     * @param array<int, array{consumers: int, units_each: int}> $groups
     */
    private static function isWrittenTogether(string $text, array $group, array $groups): bool
    {
        $sentences = preg_split('/[.!?;]+/', preg_replace('/\s+/', ' ', $text));
        $clauses   = collect($sentences)->flatMap(fn (string $sentence) => explode(',', $sentence))->all();

        foreach ([...$clauses, ...$sentences] as $part) {
            $has = fn (array $candidate) => in_array($candidate['consumers'], self::consumerCounts($part), true)
                && in_array($candidate['units_each'], self::unitCounts(preg_replace(self::consumersPattern(), ' ', $part)), true);

            if ($has($group) && collect($groups)->reject(fn (array $other) => $other === $group)->doesntContain(fn (array $other) => $has($other))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every quantity written "1x Batana", "3 x capsules" or "x2", once each. A bare digit in a
     * date or a phone number does not count, nor does "x 1,000" count as 1.
     *
     * @return array<int, int>
     */
    private static function unitCounts(string $text): array
    {
        preg_match_all('/(?<![\d.,])(\d+)\s*x\b|\bx\s*(\d+)(?!\d|[.,]\d)/i', $text, $matches, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $match) => (int) ($match[1] !== '' ? $match[1] : $match[2]), $matches)));
    }

    /**
     * Every consumer count written, "all these 5 customers", "5 x Batana orders", "26 labels", once each.
     *
     * @return array<int, int>
     */
    private static function consumerCounts(string $text): array
    {
        preg_match_all(self::consumersPattern(), $text, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }

    /**
     * Also taken out of the text before quantities are looked for, so "5 x Batana orders" never reads as 5 units each.
     */
    private static function consumersPattern(): string
    {
        return '/(?<![\d.,])(\d+)\s*(?:x\s*)?(?:[a-z]+\s+){0,2}(?:customers?|orders?|labels?|consumers?|people)\b/i';
    }

    /**
     * @param array<int, int> $numbers
     * @return array<int, int>
     */
    private static function sorted(array $numbers): array
    {
        sort($numbers);

        return $numbers;
    }

    /**
     * Gmail replies quote the earlier mail under "On ... wrote:"; only the new text is the change.
     */
    private static function withoutQuotedText(string $body): string
    {
        $body = preg_split('/^\s*On .{5,200}wrote:\s*$/m', $body)[0];

        return trim(implode("\n", array_filter(explode("\n", $body), fn (string $line) => ! str_starts_with(ltrim($line), '>'))));
    }

    /**
     * @param array<int, StoredItem> $storedItems
     * @return array<string, mixed>|null
     */
    public function ask(?string $subject, string $body, int $pdfCount, array $storedItems): ?array
    {
        $products = collect($storedItems)
            ->map(fn (StoredItem $storedItem) => "- id {$storedItem->id}: {$storedItem->reference}".($storedItem->name ? " ({$storedItem->name})" : ''))
            ->implode("\n");

        return $this->complete(
            $this->orderInstructions(),
            "Products this customer keeps with us:\n$products\n\nPDF files attached: $pdfCount\n\nSubject: $subject\n\n$body",
            ['kind', 'is_certain', 'stored_item_id', 'groups', 'cartons', 'units_per_carton', 'reason']
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function askAboutChange(PalletReturn $palletReturn, StoredItem $storedItem, string $reply): ?array
    {
        $current = "{$storedItem->reference}: ".(float) Arr::get($palletReturn->data, 'ai_order_email.quantity').' units';

        return $this->complete(
            $this->changeInstructions(),
            "The order as first asked for:\n{$palletReturn->customer_notes}\n\nWhat the warehouse has now: $current\n\nThe customer's reply:\n$reply",
            ['kind', 'is_certain', 'change', 'needs_reply', 'reason']
        );
    }

    /**
     * @param array<int, string> $keys
     * @return array<string, mixed>|null
     */
    private function complete(string $instructions, string $content, array $keys): ?array
    {
        try {
            $response = $this->aiRequest()
                ->timeout(60)
                ->post('chat/completions', [
                    'model'           => self::MODEL,
                    'messages'        => [
                        ['role' => 'system', 'content' => $instructions],
                        ['role' => 'user', 'content' => $content],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'max_tokens'      => 500,
                ])
                ->throw();
        } catch (Throwable $exception) {
            Log::error('AI order email: '.$exception->getMessage());

            return null;
        }

        $text   = (string) $response->json('choices.0.message.content');
        $answer = preg_match('/\{.*\}/s', $text, $match) ? json_decode($match[0], true) : null;

        return is_array($answer) ? Arr::only($answer, $keys) : null;
    }

    private function orderInstructions(): string
    {
        return <<<'TEXT'
You read an email a fulfilment customer sent to the warehouse that keeps its stock. Decide what
it asks for, about ONE of the customer's products:

- "consumer_order": ship units to consumers, one prepaid shipping label PDF attached per consumer.
  Consumers may get different quantities: give one group per quantity.
- "carton_shipment": cartons of the product to Amazon FBA or another warehouse, with the number of
  cartons and the units in each carton written in the email.
- "other": anything else (questions, stock arriving, collections, more than one product).

Answer with JSON only:
{"kind": "consumer_order"|"carton_shipment"|"other", "is_certain": bool, "stored_item_id": int|null,
 "groups": [{"consumers": int, "units_each": int}], "cartons": int|null, "units_per_carton": int|null,
 "reason": string}

- stored_item_id: the id of the product from the list given. The email may name it loosely
  ("Batana" for "Batana Hair", "shilajit capsules" for "Shal Cap"). Null when no product, or more
  than one, fits.
- groups (consumer_order): e.g. "2x for 1 customer, 1x each for the other 2" is
  [{"consumers": 1, "units_each": 2}, {"consumers": 2, "units_each": 1}]. "this customer" is 1.
- cartons and units_per_carton (carton_shipment): the TOTAL cartons, and the units in each.
- Packing, labelling, barcode and courier instructions, and documents to print, go to the
  warehouse with the order as written: they are not a reason for doubt.
- is_certain is false when anything is in doubt: the product, a count, a quantity, the labels not
  matching the consumers, or anything a person should read before shipping. Never guess.
- reason: one short sentence.
TEXT;
    }

    private function changeInstructions(): string
    {
        return <<<'TEXT'
A fulfilment customer replied about an order they sent the warehouse earlier. Decide whether the
reply changes ONE count of that order, e.g. "instead of 8 cartons, prepare 7" or "send 2x instead
of 1x".

Answer with JSON only:
{"kind": "change"|"other", "is_certain": bool,
 "change": {"from": int, "to": int, "counts": "cartons"|"units"}|null, "needs_reply": bool, "reason": string}

- change.from and change.to: the old and the new number exactly as written in the reply; counts:
  whether they count cartons or units.
- kind is "other" for anything else: a cancellation, a new product, a new address, several changes.
- needs_reply: true when the reply also asks the warehouse something that a person must answer.
- is_certain is false when anything is in doubt. Never guess.
- reason: one short sentence.
TEXT;
    }
}
