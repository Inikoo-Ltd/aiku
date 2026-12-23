<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 23 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn;

use App\Actions\Comms\Mailbox\ImportPendingGmailAttachments;
use App\Actions\Helpers\Media\MergePdfs;
use App\Enums\Fulfilment\PalletReturn\PalletReturnAttachmentScopeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnCourierEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Models\Catalogue\Shop;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use App\Services\Gmail\GmailClient;
use App\Services\Gmail\GmailMessageParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * HELP-5373. A fulfilment customer's system emails its orders in batches: one email, about 50 orders,
 * three PDFs (delivery notes, invoices, the customer's own courier labels) with one page per order.
 * Each order becomes a delivery with its own page of each PDF attached. The batch is only entered when
 * the number of orders the email announces is the number of notes, and every note has its invoice and
 * its label. Whatever is not entered and confirmed is listed for customer service on the email.
 *
 * On only for the senders in data.order_batch = {senders: [...], cancel_senders: [...]} of the
 * fulfilment customer. Product codes are matched as in the other order emails (data.pick_notice.aliases).
 */
class ImportPalletReturnsFromOrderBatch
{
    use AsAction;

    private const array COUNTRIES = ['Slovensko' => 'SK', 'Česká republika' => 'CZ'];

    private const int SPLIT_TIMEOUT_SECONDS = 120;

    public static function fulfilmentCustomerForSender(Shop $shop, ?string $address, string $list = 'senders'): ?FulfilmentCustomer
    {
        if (! $address || ! $shop->fulfilment) {
            return null;
        }

        return FulfilmentCustomer::where('fulfilment_id', $shop->fulfilment->id)
            ->whereJsonContains("data->order_batch->$list", strtolower($address))
            ->first();
    }

    /**
     * For senders whose domain has no DMARC policy, so ImportPalletReturnFromAiOrderEmail::isAuthenticated
     * always refuses them: Google's own first check must be a passed signature of the very domain in From.
     * Only that clause is read, whole: the later ones hold text the sender chooses.
     *
     * @param array<string, mixed> $raw the Gmail message
     */
    public static function isSignedBySender(array $raw): bool
    {
        $clauses    = array_map('trim', explode(';', (string) GmailMessageParser::header($raw, 'Authentication-Results')));
        $fromDomain = strtolower(Str::after((string) GmailMessageParser::fromAddress($raw)['address'], '@'));

        return $clauses[0] === 'mx.google.com'
            && preg_match('~^dkim=pass header\.i=@([a-z0-9.-]+) header\.s=[\w.-]+ header\.b="?[a-z0-9+/=]+"?$~i', $clauses[1] ?? '', $match)
            && $fromDomain !== ''
            && strtolower($match[1]) === $fromDomain;
    }

    /**
     * Null when the email is not a batch, an empty text when every order is entered and confirmed,
     * otherwise what is left for a person.
     *
     * @param array<string, mixed> $raw the Gmail message
     */
    public function handle(GmailClient $client, FulfilmentCustomer $fulfilmentCustomer, array $raw, string $body): ?string
    {
        if (! preg_match('/^\s*Objednávka\s+(BATCH-\S+)/u', (string) GmailMessageParser::header($raw, 'Subject'), $batch)) {
            return null;
        }

        if (! self::isSignedBySender($raw)) {
            return "Batch $batch[1] was not entered: Google could not confirm who sent it.";
        }

        $gmailMessageId = (string) $raw['id'];
        $files          = ImportPendingGmailAttachments::make()->download($client, $gmailMessageId, $raw);
        $folder         = sys_get_temp_dir().'/'.Str::uuid();

        try {
            try {
                File::makeDirectory($folder, 0700);
                $orders = $this->read($body, array_map(fn (UploadedFile $file) => $file->getPathname(), $files), $folder);
            } catch (Throwable $exception) {
                report($exception);
                $orders = 'its files could not be split by order';
            }

            if (is_string($orders)) {
                return "Batch $batch[1] was not entered: $orders.";
            }

            $problems = Cache::lock("order-batch:$fulfilmentCustomer->id", 900)
                ->block(300, fn () => $this->enter($fulfilmentCustomer, $orders, $batch[1], $gmailMessageId));
        } finally {
            File::deleteDirectory($folder);
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }

        return $problems === []
            ? ''
            : "Batch $batch[1]: ".(count($orders) - count($problems)).' of '.count($orders)." orders are entered and confirmed. For a person:\n".implode("\n", $problems);
    }

    /**
     * @param array<string, array<string, mixed>|null> $orders by order number, null when it could not be read
     * @return array<int, string>
     */
    private function enter(FulfilmentCustomer $fulfilmentCustomer, array $orders, string $batch, string $gmailMessageId): array
    {
        $importer    = ImportPalletReturnsFromPickNotice::make();
        $storedItems = $importer->storedItemsByCode($fulfilmentCustomer);
        $entered     = ImportPalletReturnsFromPickNotice::returnsByOrderNumber($fulfilmentCustomer);
        $ours        = $fulfilmentCustomer->palletReturns()->where('data->order_email->gmail_message_id', $gmailMessageId)->get()
            ->keyBy(fn (PalletReturn $palletReturn) => $palletReturn->data['order_email']['order']);

        $cancelled = Arr::get($fulfilmentCustomer->refresh()->data, 'order_batch.cancelled_before_entry', []);

        $problems = [];
        foreach ($orders as $number => $order) {
            $number = (string) $number;

            if (in_array($number, $cancelled, true)) {
                $problems[] = "$number: the customer had already cancelled it, not entered";
                continue;
            }

            if ($order === null) {
                $problems[] = "$number: its address or its lines could not be read, enter it by hand";
                continue;
            }

            // Staff type "SHOP-202613655" by its digits too.
            $already = $entered[$number] ?? $entered[Str::afterLast($number, '-')] ?? null;
            if ($already && ! $ours->has($number)) {
                $problems[] = "$number: already on ".implode(', ', array_map(fn (array $return) => "{$return['reference']} ({$return['state']})", $already)).', not entered again';
                continue;
            }

            try {
                $palletReturn = $ours[$number] ?? DB::transaction(fn () => $importer->storeReturn($fulfilmentCustomer, [...$order, 'customer_notes' => $batch], $storedItems, $gmailMessageId, 'order_email'));
            } catch (Throwable $exception) {
                report($exception);
                $problems[] = "$number: could not be entered, enter it by hand";
                continue;
            }

            if ($palletReturn->state === PalletReturnStateEnum::IN_PROCESS) {
                $problems[] = "$number: draft $palletReturn->reference. $palletReturn->internal_notes";
            }
        }

        return $problems;
    }

    /**
     * The orders of the batch, or why it cannot be trusted as a whole.
     *
     * @param array<int, string> $paths
     * @return array<string, array<string, mixed>|null>|string
     */
    public function read(string $body, array $paths, string $folder): array|string
    {
        if (! preg_match('/Dávka\s+(\d+)\s+objednáv/u', $body, $announced) || ! preg_match('/^\s*Dopravca:\s*(\S.*?)\s*$/mu', $body, $carrier)) {
            return 'the email does not say how many orders it has or who carries them';
        }

        $courier = match (true) {
            str_starts_with($carrier[1], 'GLS') => PalletReturnCourierEnum::GLS,
            str_starts_with($carrier[1], 'Slovenská pošta') => PalletReturnCourierEnum::SLOVAK_POST,
            default => null,
        };
        if (! $courier) {
            return "Aiku does not know the courier $carrier[1]";
        }

        $pdfs = [];
        foreach ($paths as $path) {
            try {
                $pages = array_map(fn (Page $page) => mb_scrub($page->getText()), (new Parser())->parseFile($path)->getPages());
            } catch (Throwable) {
                return 'one of its files is not a PDF that can be read';
            }

            $kind = match (true) {
                self::isTitled($pages[0] ?? '', 'DODACÍ LIST') => PalletReturnAttachmentScopeEnum::DELIVERY_NOTE->value,
                self::isTitled($pages[0] ?? '', 'FAKTÚRA') => PalletReturnAttachmentScopeEnum::INVOICE->value,
                default => PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value,
            };
            $pdfs[$kind][] = ['path' => $path, 'pages' => $pages];
        }

        if (count($paths) !== 3 || count($pdfs) !== 3) {
            return 'it does not have one PDF of delivery notes, one of invoices and one of labels';
        }

        $notes    = $pdfs[PalletReturnAttachmentScopeEnum::DELIVERY_NOTE->value][0]['pages'];
        $invoices = $pdfs[PalletReturnAttachmentScopeEnum::INVOICE->value][0]['pages'];
        $labels   = array_map(self::readableLabel(...), $pdfs[PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value][0]['pages']);

        $notePages    = self::pagesByOrder($notes, 'DODACÍ LIST');
        $invoicePages = self::pagesByOrder($invoices, 'FAKTÚRA');
        $labelPages   = $notePages === null ? null : self::labelPagesByOrder($labels, array_map(strval(...), array_keys($notePages)));

        if ($notePages === null || $invoicePages === null || $labelPages === null) {
            return 'a page of its files could not be matched to one order';
        }

        if (count($notePages) !== (int) $announced[1]) {
            return "the email announces $announced[1] orders and there are ".count($notePages).' delivery notes';
        }

        if (array_diff_key($notePages, $invoicePages) || array_diff_key($invoicePages, $notePages) || array_diff_key($notePages, $labelPages)) {
            return 'the delivery notes, the invoices and the labels are not for the same orders';
        }

        $pagesByScope = [
            PalletReturnAttachmentScopeEnum::DELIVERY_NOTE->value  => $notePages,
            PalletReturnAttachmentScopeEnum::INVOICE->value        => $invoicePages,
            PalletReturnAttachmentScopeEnum::SHIPPING_LABEL->value => $labelPages,
        ];
        foreach ($pagesByScope as $scope => $pages) {
            $this->split($pdfs[$scope][0]['path'], count($pdfs[$scope][0]['pages']), $folder, Str::slug($scope));
        }

        $orders = [];
        foreach ($notePages as $number => $pages) {
            $number = (string) $number;
            $text   = self::textOf($notes, $pages);
            $order  = self::order($number, $text, $carrier[1], self::phoneOnLabel(self::textOf($labels, $labelPages[$number])));

            $orders[$number] = $order === null ? null : [
                ...$order,
                'customer_courier' => $courier->value,
                'files'            => array_map(
                    fn (string $scope) => $this->file($folder, Str::slug($scope), $number, $pagesByScope[$scope][$number]),
                    array_combine(array_keys($pagesByScope), array_keys($pagesByScope))
                ),
            ];
        }

        return $orders;
    }

    private static function isTitled(string $page, string $title): bool
    {
        return preg_match('/^\s*'.$title.'\s/u', $page) === 1;
    }

    /**
     * @param array<int, string> $pages
     * @param array<int, int> $indexes
     */
    private static function textOf(array $pages, array $indexes): string
    {
        return implode("\n", array_map(fn (int $index) => $pages[$index], $indexes));
    }

    /**
     * A page without the title carries on the order before it.
     *
     * @param array<int, string> $pages
     * @return array<string, array<int, int>>|null
     */
    private static function pagesByOrder(array $pages, string $title): ?array
    {
        $byOrder = [];
        $number  = null;
        foreach ($pages as $index => $page) {
            if (self::isTitled($page, $title)) {
                if (! preg_match('/^ČÍSLO OBJEDNÁVKY\s*\n\s*(\S+)\s*$/mu', $page, $match) || isset($byOrder[$match[1]])) {
                    return null;
                }
                $number = $match[1];
            }

            if ($number === null) {
                return null;
            }

            $byOrder[$number][] = $index;
        }

        return $byOrder ?: null;
    }

    /**
     * Every label page must carry the number of one order of the batch, and only one. An order sent in
     * several parcels has several pages.
     *
     * @param array<int, string> $labels
     * @param array<int, string> $numbers
     * @return array<string, array<int, int>>|null
     */
    private static function labelPagesByOrder(array $labels, array $numbers): ?array
    {
        $byOrder = [];
        foreach ($labels as $index => $label) {
            $found = array_values(array_filter($numbers, fn (string $number) => preg_match('/(?<![\w-])'.preg_quote($number, '/').'(?![\w-])/u', $label) === 1));

            if (count($found) !== 1) {
                return null;
            }

            $byOrder[$found[0]][] = $index;
        }

        return $byOrder;
    }

    /**
     * Slovak Post labels carry a font without its letter table: digits, capitals and the hyphen come out
     * a fixed distance from where they belong. If that font ever changes no order number is found on the
     * labels, and the batch goes to a person.
     */
    private static function readableLabel(string $label): string
    {
        return preg_replace_callback('/[\x{A5FB}-\x{A628}]/u', fn (array $match) => chr(mb_ord($match[0]) - 0xA5CE), $label);
    }

    private static function phoneOnLabel(string $label): ?string
    {
        return preg_match_all('/(?:\+|(?<!\d)00)(42[01]\d{9})(?!\d)/', Str::after($label, 'príjemca:'), $matches) ? '+'.end($matches[1]) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function order(string $number, string $note, string $carrier, ?string $phone): ?array
    {
        $items = self::items($note, $carrier);

        if (! $items || ! preg_match('/^ODBERATEĽ\s*\n(.+?)\nDÁTUM VYSTAVENIA/msu', $note, $match)) {
            return null;
        }

        $lines   = self::lines($match[1]);
        $name    = array_shift($lines);
        $country = self::COUNTRIES[array_pop($lines) ?? ''] ?? null;

        if (! $country || ! preg_match('/^(\d{3}) ?(\d{2})\s+(.+)$/u', (string) array_pop($lines), $town) || $lines === []) {
            return null;
        }

        return [
            'order'              => $number,
            'customer_reference' => "$number $name",
            'items'              => $items,
            'delivery'           => [
                'address'      => array_filter([
                    'address_line_1' => array_shift($lines),
                    'address_line_2' => implode(', ', $lines),
                    'postal_code'    => "$town[1] $town[2]",
                    'locality'       => $town[3],
                    'country_code'   => $country,
                ]),
                'contact_name' => $name,
                'phone'        => $phone,
            ],
        ];
    }

    /**
     * Each line is its name, its code and "2ks". The delivery is a line too, its code the carrier the
     * email names, and free delivery is one without a quantity. A variant has its colour and size after
     * the code: "191/MOD2 / Modrá, 38-39". A line that is none of these, as the footer between two pages,
     * leaves the order to a person: read any other way it could lose a product.
     *
     * @return array<int, array{code: string, quantity: float}>|null
     */
    private static function items(string $note, string $carrier): ?array
    {
        if (! preg_match('/^POLOŽKA\s+MNOŽSTVO MJ\s*\n(.+)\nPodpis a pečiatka:/msu', $note, $match)) {
            return null;
        }

        $items = [];
        $row   = [];
        foreach (self::lines($match[1]) as $line) {
            if ($line === 'DOPRAVA_ZDARMA') {
                if (count($row) !== 1) {
                    return null;
                }
                $row = [];
                continue;
            }

            if (! preg_match('/^(\d+)\s*ks$/u', $line, $quantity)) {
                $row[] = $line;
                continue;
            }

            $code = array_pop($row);
            if (count($row) !== 1 || (int) $quantity[1] < 1) {
                return null;
            }

            if ($code !== $carrier) {
                $items[] = ['code' => trim(Str::before($code, ' / ')), 'quantity' => (float) $quantity[1]];
            }
            $row = [];
        }

        return $row === [] ? $items : null;
    }

    /**
     * @return array<int, string>
     */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $text)), fn (string $line) => $line !== ''));
    }

    /**
     * One file per page. Ghostscript and not mPDF: an imported page keeps the fonts of the whole batch,
     * some 3 MB for each page against 65 KB.
     */
    private function split(string $path, int $pages, string $folder, string $name): void
    {
        $result = Process::timeout(self::SPLIT_TIMEOUT_SECONDS)->run([
            'gs', '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-dAutoRotatePages=/None', '-sDEVICE=pdfwrite', '-o', "$folder/$name-%d.pdf", $path,
        ]);

        if (! $result->successful() || count(File::glob("$folder/$name-*.pdf")) !== $pages) {
            throw new RuntimeException('Order batch PDF not split: '.$result->errorOutput());
        }
    }

    /**
     * @param array<int, int> $indexes
     */
    private function file(string $folder, string $name, string $number, array $indexes): UploadedFile
    {
        $paths = array_map(fn (int $index) => "$folder/$name-".($index + 1).'.pdf', $indexes);
        $path  = $paths[0];

        if (count($paths) > 1) {
            $path = "$folder/$name-of-order-$indexes[0].pdf";
            File::put($path, MergePdfs::run(array_map(fn (string $page) => ['name' => basename($page), 'pdf' => File::get($page)], $paths)));
        }

        $text = implode("\n", array_map(fn (Page $page) => mb_scrub($page->getText()), (new Parser())->parseFile($path)->getPages()));
        if (! str_contains(self::readableLabel($text), $number)) {
            throw new RuntimeException("Order batch page of $number is not its own");
        }

        return new UploadedFile($path, Str::slug($number)."-$name.pdf", 'application/pdf', null, true);
    }
}
