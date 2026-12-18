<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * HELP-5051. A fulfilment customer emails one order: "PO 1953" in the subject, "send 2 items to
 * NAME" in the text and a table with their SKO codes and a "PCS ORDERED" column. It becomes a
 * return referenced the way staff typed them by hand, "{PO} {surname}", with the text above the
 * table (name, address, packing instructions) as the customer notes. When the address under the
 * name reads in full it is the delivery address, with the name, phone and email for the courier
 * (HELP-5232); otherwise the return stays a collection for a person to set the address. A retailer
 * order has no send line: the store under "Please deliver to" names it, "{PO} {store}", and the
 * whole email above the table, packing instructions first, becomes the notes. Anything not
 * read in full, or whose quantities do not add up, stays in the inbox for a person. Senders live
 * on the fulfilment customer: data.order_email = {senders: [...]}.
 */
class ImportPalletReturnFromOrderEmail
{
    use AsAction;

    public static function fulfilmentCustomerForSender(Shop $shop, ?string $address): ?FulfilmentCustomer
    {
        if (! $address || ! $shop->fulfilment) {
            return null;
        }

        return FulfilmentCustomer::where('fulfilment_id', $shop->fulfilment->id)
            ->whereJsonContains('data->order_email->senders', strtolower($address))
            ->first();
    }

    /**
     * @return array<int, PalletReturn>|null
     */
    public function handle(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $html, ?string $gmailMessageId = null): ?array
    {
        $importer = ImportPalletReturnsFromPickNotice::make();
        $order    = self::parse($subject, $html, array_keys($importer->storedItemsByCode($fulfilmentCustomer)));

        if ($order === null) {
            return null;
        }

        $created = $importer->importOrders($fulfilmentCustomer, [$order], $gmailMessageId, 'order_email');

        // An order already in Aiku: a resend or a correction, for a person to read.
        return $created === [] ? null : $created;
    }

    /**
     * HELP-5187. An order email left in the inbox only because its PO is on returns that were all
     * cancelled: maybe cancelled for a reason, so a person decides, with a button to make it anyway.
     *
     * @return array{fulfilment_customer_id: int, order: string, cancelled_returns: array<int, string>}|null
     */
    public static function onCancelledReturns(FulfilmentCustomer $fulfilmentCustomer, ?string $subject, string $html): ?array
    {
        $importer = ImportPalletReturnsFromPickNotice::make();
        $order    = self::parse($subject, $html, array_keys($importer->storedItemsByCode($fulfilmentCustomer)));
        $returns  = $order ? ImportPalletReturnsFromPickNotice::returnsByOrderNumber($fulfilmentCustomer)->get($order['order'], []) : [];

        if ($returns === [] || array_diff(array_column($returns, 'state'), [PalletReturnStateEnum::CANCEL->value]) !== []) {
            return null;
        }

        return ['fulfilment_customer_id' => $fulfilmentCustomer->id, 'order' => $order['order'], 'cancelled_returns' => array_column($returns, 'reference')];
    }

    /**
     * @param array<int, string> $codes the customer's SKO codes, normalised
     * @return array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes: string, delivery?: array<string, mixed>}|null
     */
    public static function parse(?string $subject, string $html, array $codes): ?array
    {
        if ($subject === null || preg_match('/^\s*(re|fwd?|fw)\s*:/i', $subject) || ! preg_match('/\bPO\s*#?\s*(\d+)/i', $subject, $po)) {
            return null;
        }

        $codes      = array_map('strval', $codes);
        $lines      = ImportPalletReturnsFromPickNotice::lines($html);
        $tableStart = Arr::first(array_keys($lines), fn (int $index) => self::isTableHeader($lines[$index]));
        if ($tableStart === null) {
            return null;
        }
        $above = array_slice($lines, 0, $tableStart);

        foreach ($above as $line) {
            if (preg_match_all('/\bPO\s*#?\s*(\d{3,})/i', $line, $mentioned) && array_diff($mentioned[1], [$po[1]]) !== []) {
                return null;
            }
        }

        $sentence = null;
        foreach ($above as $index => $line) {
            if (! preg_match('/\bsend\s+\d+/i', $line)) {
                continue;
            }

            // The name can follow on the next line: "Please send 3 x items" / "to NAME - PO attached".
            $text = $line;
            foreach (array_slice($above, $index + 1, 2) as $next) {
                if (preg_match('/\sto\s/i', " $text ")) {
                    break;
                }
                $text .= " $next";
            }

            if (! preg_match('/send\s+(\d+)\s*(?:x\s*)?[\w-]+\s+to\s+(.+?)(?:\s+as per\b.*|[\s,]+PO\s+attached\b.*|\s+[-\x{2013}\x{2014}].*|[-\x{2013}\x{2014}]\s.*)?$/iu', $text, $match)) {
                return null;
            }
            $sentence = ['index' => $index, 'announced' => (int) $match[1], 'name' => trim($match[2], " .,:")];
            break;
        }

        $deliverTo = $sentence === null ? self::deliverTo($above) : null;
        $table     = self::table($html, $codes);

        if (($sentence === null && $deliverTo === null) || $table === null) {
            return null;
        }

        $ordered = array_sum(array_column($table['items'], 'quantity'));
        if ($sentence !== null) {
            if ($table['total'] === null || $ordered != $table['total'] || $ordered != $sentence['announced']) {
                return null;
            }
        } elseif (($table['total'] === null && $deliverTo['announced'] === null)
            || ($table['total'] !== null && $ordered != $table['total'])
            || ($deliverTo['announced'] !== null && $ordered != $deliverTo['announced'])
            || ($deliverTo['variants'] !== null && count($table['items']) != $deliverTo['variants'])) {
            return null;
        }

        if ($sentence !== null) {
            $notes     = array_slice($above, $sentence['index']);
            $reference = strtolower(trim(Arr::last(preg_split('/\s+/', $sentence['name'])), '.,'));
            $nameLine  = Arr::first(array_keys($above), fn (int $index) => $index > $sentence['index'] && self::sameName($above[$index], $sentence['name']));
            $delivery  = $nameLine === null ? null : self::deliveryAddress($above, $nameLine + 1, trim($above[$nameLine], ' .,'));
        } else {
            // The delivery address first, so a long letter of instructions can never cut it off.
            $notes     = array_merge(array_slice($above, $deliverTo['index']), array_slice($above, 0, $deliverTo['index']));
            $reference = $deliverTo['name'];
            $delivery  = self::deliveryAddress($above, $deliverTo['index'] + 2, $deliverTo['name']);
        }

        return array_filter([
            'order'              => $po[1],
            'customer_reference' => mb_substr("$po[1] $reference", 0, 255),
            'items'              => $table['items'],
            'customer_notes'     => mb_substr(implode("\n", $notes), 0, 5000),
            'delivery'           => $delivery,
        ], fn ($value) => $value !== null);
    }

    private static function sameName(string $line, string $name): bool
    {
        // HELP-5323. "Thurman-Baker" in the sentence is "Thurman Baker" over the address.
        $normalise = fn (string $text) => mb_strtolower(trim(preg_replace('/[\s-]+/u', ' ', $text), ' .,:'));

        return $normalise($line) === $normalise($name);
    }

    /**
     * HELP-5232. The address block under the recipient's name: street lines, then a UK postcode alone
     * on its line, then optionally the country, a phone and an email. The last street line is the
     * town. Read in full or not at all: anything else leaves the order a collection, as before, for
     * a person to set the address.
     *
     * @param array<int, string> $lines
     * @return array{address: array<string, string|null>, contact_name: string, phone: string|null, email: string|null}|null
     */
    public static function deliveryAddress(array $lines, int $start, string $contactName): ?array
    {
        $street   = [];
        $postcode = null;
        $index    = $start;
        for (; $index < count($lines) && count($street) <= 6; $index++) {
            $line = trim($lines[$index], " ,\t");
            if (preg_match('/^([A-Z]{1,2}\d[A-Z\d]?)\s*(\d[A-Z]{2})$/i', $line, $match)) {
                $postcode = strtoupper("$match[1] $match[2]");
                break;
            }
            $street[] = $line;
        }

        if ($postcode === null || count($street) < 2 || count($street) > 6) {
            return null;
        }

        $after = array_slice($lines, $index + 1, 3);
        if (isset($after[0]) && preg_match('/^(united kingdom|uk|great britain|england|scotland|wales)$/i', trim($after[0], ' .,'))) {
            array_shift($after);
        }

        $phone = null;
        $email = null;
        foreach (array_slice($after, 0, 2) as $line) {
            if (! $email && preg_match('/^(?:e-?mail\s*:?\s*)?([^\s@]+@[^\s@]+\.[^\s@]+)$/i', $line, $match)) {
                $email = $match[1];
            } elseif (! $phone && preg_match('/^(?:tel(?:ephone)?\s*(?:no)?\.?\s*:?\s*)?(\+?[\d\s()-]{7,})$/i', $line, $match)) {
                $phone = preg_replace('/[^\d+]/', '', $match[1]);
            }
        }

        return [
            'address'      => [
                'address_line_1' => $street[0],
                'address_line_2' => count($street) > 2 ? implode(', ', array_slice($street, 1, -1)) : null,
                'locality'       => Arr::last($street),
                'postal_code'    => $postcode,
                'country_code'   => 'GB',
            ],
            'contact_name' => $contactName,
            'phone'        => $phone,
            'email'        => $email,
        ];
    }

    private static function isTableHeader(string $line): bool
    {
        return $line === '`' || stripos($line, 'AWF Code') !== false || stripos($line, 'PCS ORDERED') !== false;
    }

    /**
     * A retailer order has no "send N items to NAME" line: the store is the line under a bare
     * "Please deliver to", and the counts, when given, read "82 units (20 variants)". The store
     * name, without "(PO71233)", names the order "{PO} {store}".
     *
     * @param array<int, string> $above the lines above the items table
     * @return array{index: int, name: string, announced: int|null, variants: int|null}|null
     */
    private static function deliverTo(array $above): ?array
    {
        foreach ($above as $index => $line) {
            if (! preg_match('/^please deliver to\s*:?$/i', $line)) {
                continue;
            }

            $name = trim(preg_replace('/\(\s*PO\s*#?\s*\d+\s*\)/i', '', $above[$index + 1] ?? ''), " .,:");
            if ($name === '') {
                return null;
            }

            $text = implode(' ', array_slice($above, 0, $index));

            return [
                'index'     => $index,
                'name'      => $name,
                'announced' => preg_match('/\b(\d+)\s+units\b/i', $text, $units) ? (int) $units[1] : null,
                'variants'  => preg_match('/\b(\d+)\s+variants\b/i', $text, $variants) ? (int) $variants[1] : null,
            ];
        }

        return null;
    }

    /**
     * The header spans two rows and its first column has no title, so a row is an item when its
     * "PCS ORDERED" cell is a whole number, and its first cell must then be one of the customer's
     * codes; a row with a quantity but no known code fails the email.
     *
     * @param array<int, string> $codes
     * @return array{items: array<int, array{code: string, quantity: float}>, total: float|null}|null
     */
    private static function table(string $html, array $codes): ?array
    {
        $document = new DOMDocument();
        if (! @$document->loadHTML('<?xml encoding="UTF-8">'.$html)) {
            return null;
        }

        $quantityColumn = null;
        $items          = [];
        $total          = null;

        foreach ((new DOMXPath($document))->query('//tr') as $row) {
            $cells = [];
            foreach ($row->childNodes as $cell) {
                if (in_array($cell->nodeName, ['td', 'th'], true)) {
                    $cells[] = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $cell->textContent));
                }
            }

            if ($quantityColumn === null) {
                $found          = array_search('PCS ORDERED', array_map('strtoupper', $cells), true);
                $quantityColumn = $found === false ? null : $found;

                continue;
            }

            if (preg_match('/^TOTAL PCS/i', $cells[0] ?? '')) {
                $total = Arr::first(array_slice($cells, 1), fn (string $cell) => preg_match('/^\d+$/', $cell));
                break;
            }

            $quantity = $cells[$quantityColumn] ?? '';
            if (! preg_match('/^\d+$/', $quantity)) {
                continue;
            }

            // The code column only: the EAN beside it can be another SKO of the same customer.
            $code = $cells[0] ?? '';
            if (! in_array(ImportPalletReturnsFromPickNotice::normaliseCode($code), $codes, true)) {
                return null;
            }

            $items[] = ['code' => $code, 'quantity' => (float) $quantity];
        }

        if ($items === []) {
            return null;
        }

        return ['items' => $items, 'total' => $total === null ? null : (float) $total];
    }
}
