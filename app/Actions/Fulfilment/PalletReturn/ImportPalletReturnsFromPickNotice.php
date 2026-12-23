<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 16 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\FulfilmentTransaction\StoreFulfilmentTransaction;
use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Exceptions\Fulfilment\PalletReturnStockShortException;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Models\Helpers\Address;
use App\Models\Helpers\Country;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * A fulfilment customer's own system emails a "Pick Notice" listing several orders. Each order
 * becomes a stored item collection return, referenced the way staff typed them by hand:
 * "{order} {surname} {postcode}". Senders, product code aliases and lines that are a service
 * live on the fulfilment customer: data.pick_notice = {senders: [...], aliases: {"TG46SE-2": "TG46SE"},
 * services: {"PRE DELIVERY INSPECTION": {service: ["AWF-Build", "LargeMower"], reference: "BUILD"}}}.
 */
class ImportPalletReturnsFromPickNotice
{
    use AsAction;

    /**
     * A reply or forward quotes the notice but is a person writing; it goes to the inbox.
     */
    public static function isPickNoticeSubject(?string $subject): bool
    {
        return $subject !== null
            && stripos($subject, 'pick notice') !== false
            && ! preg_match('/^\s*(re|fwd?|fw)\s*:/i', $subject);
    }

    public static function fulfilmentCustomerForSender(Shop $shop, ?string $address): ?FulfilmentCustomer
    {
        if (! $address || ! $shop->fulfilment) {
            return null;
        }

        return FulfilmentCustomer::where('fulfilment_id', $shop->fulfilment->id)
            ->whereJsonContains('data->pick_notice->senders', strtolower($address))
            ->first();
    }

    /**
     * Null when the mail is not a pick notice that could be read in full, so it reaches the
     * inbox for a person instead of being half imported.
     *
     * @return array<int, PalletReturn>|null
     */
    public function handle(FulfilmentCustomer $fulfilmentCustomer, string $html, ?string $gmailMessageId = null): ?array
    {
        $orders = self::parse($html);

        if ($orders === null) {
            return null;
        }

        return $this->importOrders($fulfilmentCustomer, $orders, $gmailMessageId, 'pick_notice');
    }

    /**
     * Shared with the other order emails a customer's system sends (ImportPalletReturnFromOrderEmail):
     * an order already entered, by hand or by an earlier email, is never created again.
     *
     * @param array<int, array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes?: string}> $orders
     * @return array<int, PalletReturn>
     */
    public function importOrders(FulfilmentCustomer $fulfilmentCustomer, array $orders, ?string $gmailMessageId, string $source, bool $evenIfCancelled = false): array
    {
        $storedItems = $this->storedItemsByCode($fulfilmentCustomer);
        $created     = [];

        $enteredOrders = self::returnsByOrderNumber($fulfilmentCustomer)
            ->filter(fn (array $returns) => ! $evenIfCancelled || array_diff(array_column($returns, 'state'), [PalletReturnStateEnum::CANCEL->value]) !== []);

        foreach ($orders as $order) {
            if ($enteredOrders->has($order['order'])) {
                continue;
            }

            $created[] = DB::transaction(fn () => $this->storeReturn($fulfilmentCustomer, $order, $storedItems, $gmailMessageId, $source));
        }

        return $created;
    }

    /**
     * Files are the customer's own documents by scope; a shipping label needs its courier to be submitted.
     *
     * @param array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_courier?: string, files?: array<string, UploadedFile>} $order
     * @param array<string, StoredItem> $storedItems
     */
    public function storeReturn(FulfilmentCustomer $fulfilmentCustomer, array $order, array $storedItems, ?string $gmailMessageId, string $source): PalletReturn
    {
        // HELP-5232. An address read from the email makes it a delivery, so the courier can be booked.
        $delivery = $order['delivery'] ?? null;
        $country  = $delivery ? Country::where('code', $delivery['address']['country_code'])->first() : null;
        $data     = [$source => ['order' => $order['order'], 'gmail_message_id' => $gmailMessageId]];

        if ($country) {
            $names               = preg_split('/\s+/u', $delivery['contact_name'], 2);
            $data['destination'] = array_filter([
                ...Arr::except($delivery, 'address'),
                'first_name' => $names[0],
                'last_name'  => $names[1] ?? null,
            ]);
        }

        $palletReturn = StorePalletReturn::make()->actionWithStoredItems($fulfilmentCustomer, array_filter([
            'is_collection'    => ! $country,
            'delivery_address' => $country ? new Address([...$delivery['address'], 'country_id' => $country->id]) : null,
            'data'             => $data,
        ], fn ($value) => $value !== null));

        $serviceLines = [];
        foreach ($source === 'pick_notice' ? Arr::get($fulfilmentCustomer->data, 'pick_notice.services', []) : [] as $code => $service) {
            $serviceLines[self::normaliseCode($code)] = $service;
        }

        $problems       = [];
        $services       = [];
        $referenceWords = [];
        $items          = [];
        foreach ($order['items'] as $item) {
            $service = $serviceLines[self::normaliseCode($item['code'])] ?? null;
            if (! $service) {
                $items[] = $item;
                continue;
            }

            $referenceWords[] = Arr::get($service, 'reference');
            foreach (Arr::wrap(Arr::get($service, 'service')) as $serviceCode) {
                $asset = $fulfilmentCustomer->fulfilment->shop->services()->where('code', $serviceCode)->first()?->asset;
                if ($asset) {
                    $services[] = ['historic_asset_id' => $asset->current_historic_asset_id, 'quantity' => $item['quantity']];
                } else {
                    $problems[] = "no service $serviceCode for {$item['code']}";
                }
            }
        }

        if ($items === []) {
            $problems[] = 'no products to send, only services';
        }

        $palletReturn = UpdatePalletReturn::make()->action($palletReturn, array_filter([
            'customer_reference' => trim(implode(' ', array_filter([$order['customer_reference'], ...array_unique($referenceWords)]))),
            'customer_notes'     => $order['customer_notes'] ?? null,
            'customer_courier'   => $order['customer_courier'] ?? null,
        ]));

        foreach ($order['files'] ?? [] as $scope => $file) {
            AttachPalletReturnAttachment::run($palletReturn, $file, PalletReturnAttachmentScopeEnum::from($scope));
        }

        foreach ($services as $service) {
            StoreFulfilmentTransaction::make()->action($palletReturn, $service);
        }

        $quantities = [];
        foreach ($items as $item) {
            $storedItem = $source === 'pick_notice' ? self::storedItemForCode($item['code'], $storedItems) : ($storedItems[self::normaliseCode($item['code'])] ?? null);

            if (! $storedItem) {
                $problems[] = "product code {$item['code']} is not one of the customer's stored items";
                continue;
            }

            $quantities[$storedItem->id] = ($quantities[$storedItem->id] ?? 0) + $item['quantity'];
        }

        foreach (collect($storedItems)->keyBy('id')->only(array_keys($quantities)) as $storedItem) {
            if (AllocateStoredItemToReturn::run($palletReturn, $storedItem, $quantities[$storedItem->id])->isEmpty()) {
                $problems[] = "no stock of {$storedItem->reference} for {$quantities[$storedItem->id]}";
            }
        }

        if ($problems === []) {
            try {
                return SubmitAndConfirmPalletReturn::run($palletReturn->refresh());
            } catch (PalletReturnStockShortException) {
                $problems[] = 'not enough stock to submit';
            }
        }

        return UpdatePalletReturn::make()->action($palletReturn->refresh(), [
            'internal_notes' => ($source === 'pick_notice' ? 'Pick notice: ' : 'Order email: ').implode('; ', $problems),
        ]);
    }

    /**
     * Some of the customer's channels write brand, code and description in the code cell
     * ("SPECTRUM DCT38H LAWN TRACTOR 38\" / 96CM"): then its first or second word, and only one
     * stored item, must match. A code further on is a part or a job for that machine
     * ("DRIVE BELT FOR DCT38H"), not the machine, and waits for a person.
     *
     * @param array<string, StoredItem> $storedItems
     */
    public static function storedItemForCode(string $code, array $storedItems): ?StoredItem
    {
        if (isset($storedItems[self::normaliseCode($code)])) {
            return $storedItems[self::normaliseCode($code)];
        }

        $matches = [];
        foreach (array_slice(preg_split('/\s+/u', trim($code)), 0, 2) as $word) {
            $storedItem = $storedItems[self::normaliseCode(trim($word, '.,;:()'))] ?? null;
            if ($storedItem) {
                $matches[$storedItem->id] = $storedItem;
            }
        }

        return count($matches) === 1 ? Arr::first($matches) : null;
    }

    /**
     * @return array<string, StoredItem>
     */
    public function storedItemsByCode(FulfilmentCustomer $fulfilmentCustomer): array
    {
        $storedItems = [];
        foreach ($fulfilmentCustomer->storedItems()->get() as $storedItem) {
            if (stripos($storedItem->reference, 'do not use') !== false) {
                continue;
            }

            $storedItems[self::normaliseCode($storedItem->reference)] = $storedItem;
        }

        foreach (Arr::get($fulfilmentCustomer->data, 'pick_notice.aliases', []) as $code => $reference) {
            $storedItem = $storedItems[self::normaliseCode($reference)] ?? null;
            if ($storedItem) {
                $storedItems[self::normaliseCode($code)] = $storedItem;
            }
        }

        return $storedItems;
    }

    /**
     * Every order number already on one of the customer's returns, deleted ones included, with the
     * returns holding it. ponytail: compared in PHP, the reference column's collation refuses LIKE;
     * fine for a few thousand returns.
     *
     * @return Collection<string, array<int, array{reference: string, state: string}>>
     */
    public static function returnsByOrderNumber(FulfilmentCustomer $fulfilmentCustomer): Collection
    {
        $byOrder = [];
        foreach ($fulfilmentCustomer->palletReturns()->withTrashed()->whereNotNull('customer_reference')->get(['reference', 'customer_reference', 'state', 'deleted_at']) as $palletReturn) {
            foreach (self::orderNumbers($palletReturn->customer_reference) as $order) {
                $byOrder[$order][] = ['reference' => $palletReturn->reference, 'state' => $palletReturn->deleted_at ? 'deleted' : $palletReturn->state->value];
            }
        }

        return collect($byOrder);
    }

    /**
     * The orders a reference may stand for: its first word and every number of three or more
     * digits in it, the many ways staff type them ("PO 71380 Stow", "mellor 1894", "M&R#1410",
     * "1699Claire Sims", "10522, 10523"). A postcode's one or two digits never count.
     *
     * @return array<int, string>
     */
    public static function orderNumbers(string $reference): array
    {
        preg_match_all('/(?<!\d)\d{3,}(?!\d)/', $reference, $matches);

        return array_values(array_unique([(string) strtok($reference, ' '), ...$matches[0]]));
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/u', '', $code));
    }

    /**
     * Reads the notice as lines of text rather than by its markup, so a change of layout that
     * keeps the labels still parses. Null when the order count it announces is not what was read.
     *
     * @return array<int, array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>}>|null
     */
    public static function parse(string $html): ?array
    {
        $lines = self::lines($html);

        $blocks = [];
        foreach ($lines as $line) {
            if (preg_match('/^Pick Notice\s*-\s*#?\s*(\S+)$/i', $line, $match)) {
                $blocks[] = ['order' => $match[1], 'lines' => []];
            } elseif ($blocks !== []) {
                $blocks[array_key_last($blocks)]['lines'][] = $line;
            }
        }

        if ($blocks === []) {
            return preg_grep('/^No orders currently require picking\.?$/i', $lines) && ! preg_grep('/^\d+ orders? to pick$/i', $lines) ? [] : null;
        }

        $orders = [];
        foreach ($blocks as $block) {
            $name     = self::labelValue($block['lines'], 'Customer Name')[0] ?? null;
            $address  = self::labelValue($block['lines'], 'Delivery Address');
            $items    = self::items($block['lines']);
            $surname  = $name ? trim(Arr::last(preg_split('/\s+/', $name)), '.,') : null;
            $postcode = Arr::last($address);

            if (! $surname || ! $postcode || $items === []) {
                return null;
            }

            $orders[] = [
                'order'              => $block['order'],
                'customer_reference' => "{$block['order']} $surname $postcode",
                'items'              => $items,
            ];
        }

        $announced = null;
        foreach ($lines as $line) {
            if (preg_match('/^(\d+) orders? to pick$/i', $line, $match)) {
                $announced = (int) $match[1];
            }
        }

        if ($announced !== null && $announced !== count($orders)) {
            return null;
        }

        $byNumber = [];
        foreach ($orders as $order) {
            if (($byNumber[$order['order']] ?? $order) !== $order) {
                return null;
            }

            $byNumber[$order['order']] = $order;
        }

        return array_values($byNumber);
    }

    /**
     * @return array<int, string>
     */
    public static function lines(string $html): array
    {
        $html = preg_replace('/<(style|script|head)\b.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<(br|\/(td|th|tr|p|div|h[1-6]|li|table|span))\b[^>]*>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter(
            array_map(fn (string $line) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $line)), explode("\n", $text)),
            fn (string $line) => $line !== ''
        ));
    }

    /**
     * The value of "Label:", on the same line or on the lines after it up to the next label.
     *
     * @param array<int, string> $lines
     * @return array<int, string>
     */
    private static function labelValue(array $lines, string $label): array
    {
        foreach ($lines as $index => $line) {
            if (stripos($line, $label.':') !== 0) {
                continue;
            }

            $rest = trim(substr($line, strlen($label) + 1));
            if ($rest !== '') {
                return [$rest];
            }

            $values = [];
            foreach (array_slice($lines, $index + 1) as $next) {
                if (preg_match('/^[A-Za-z][A-Za-z ]*:/', $next) || in_array(strtolower($next), ['items', 'customer details'], true)) {
                    break;
                }
                $values[] = $next;
            }

            return $values;
        }

        return [];
    }

    /**
     * Rows after the "Product Code / Description / Qty" header: the first cell is the code and a
     * whole number closes the row.
     *
     * @param array<int, string> $lines
     * @return array<int, array{code: string, quantity: float}>
     */
    private static function items(array $lines): array
    {
        $header = array_search('qty', array_map('strtolower', $lines), true);

        if ($header === false) {
            return [];
        }

        $items = [];
        $row   = [];
        foreach (array_slice($lines, $header + 1) as $line) {
            if (preg_match('/^\d+$/', $line) && $row !== []) {
                $items[] = ['code' => $row[0], 'quantity' => (float) $line];
                $row     = [];
            } else {
                $row[] = $line;
            }
        }

        return $items;
    }
}
