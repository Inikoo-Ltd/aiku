<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\PalletReturn;

use App\Actions\Fulfilment\PalletReturn\ImportPalletReturnsFromPickNotice;
use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Actions\RetinaAction;
use App\Models\Fulfilment\FulfilmentCustomer;
use App\Models\Fulfilment\PalletReturn;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * HELP-5052: a fulfilment customer uploads a day of orders, one row per line (order, sku,
 * quantity, and name, address, postcode, notes). The first call only reads the file and says,
 * per order, what is wrong; with confirm the orders without problems are created, the same way
 * as the orders read from their emails. Each order is created on its own, and the answer says
 * for every order whether it was created or why not.
 */
class UploadRetinaFulfilmentOrders extends RetinaAction
{
    public const array COLUMNS = ['order', 'sku', 'quantity', 'name', 'address', 'postcode', 'notes'];

    /**
     * @return array{orders: array<int, array<string, mixed>>, created: array<int, string>}
     */
    public function handle(FulfilmentCustomer $fulfilmentCustomer, UploadedFile $file, bool $confirm): array
    {
        $importer    = ImportPalletReturnsFromPickNotice::make();
        $storedItems = $importer->storedItemsByCode($fulfilmentCustomer);
        $entered     = $this->enteredOrders($fulfilmentCustomer);

        $orders = [];
        foreach ($this->rows($file) as $number => $row) {
            $order = (string) Arr::get($row, 'order', '');
            if ($order === '') {
                continue;
            }

            $key            = self::normaliseOrder($order);
            $orders[$key] ??= [
                'order'    => $order,
                'name'     => trim((string) Arr::get($row, 'name', '')),
                'address'  => trim((string) Arr::get($row, 'address', '')),
                'postcode' => trim((string) Arr::get($row, 'postcode', '')),
                'notes'    => trim((string) Arr::get($row, 'notes', '')),
                'items'    => [],
                'problems' => isset($entered[$key]) ? [__('Already in your orders').": $entered[$key]"] : [],
                'created'  => null,
            ];

            $code       = trim((string) Arr::get($row, 'sku', ''));
            $quantity   = Arr::get($row, 'quantity');
            $storedItem = $storedItems[ImportPalletReturnsFromPickNotice::normaliseCode($code)] ?? null;

            if (! $storedItem) {
                $orders[$key]['problems'][] = __('Line :row: SKU ":code" is not one of yours', ['row' => $number, 'code' => $code]);
            } elseif (! is_numeric($quantity) || (float) $quantity <= 0 || floor((float) $quantity) != (float) $quantity) {
                $orders[$key]['problems'][] = __('Line :row: the quantity of :code must be a whole number', ['row' => $number, 'code' => $code]);
            } else {
                $orders[$key]['items'][] = ['code' => $storedItem->reference, 'name' => $storedItem->name, 'quantity' => (float) $quantity];
            }
        }

        $free = [];
        foreach (array_diff_key($orders, $entered) as $key => $order) {
            $needed = collect($order['items'])->groupBy('code')->map->sum('quantity');

            foreach ($needed as $code => $quantity) {
                $free[$code] ??= AllocateStoredItemToReturn::freeQuantity(new PalletReturn(), $storedItems[ImportPalletReturnsFromPickNotice::normaliseCode($code)]);

                if ($free[$code] < $quantity) {
                    $orders[$key]['problems'][] = __('Not enough :code in stock for this order', ['code' => $code]);
                }
            }

            if ($orders[$key]['problems'] === []) {
                foreach ($needed as $code => $quantity) {
                    $free[$code] -= $quantity;
                }
            }
        }

        $ready = $confirm ? array_filter($orders, fn (array $order) => $order['problems'] === []) : [];
        foreach ($ready as $key => $order) {
            try {
                $orders[$key]['created'] = DB::transaction(fn () => $importer->storeReturn($fulfilmentCustomer, $this->toImport($order), $storedItems, null, 'upload'))->reference;
            } catch (ValidationException $exception) {
                $orders[$key]['problems'][] = $exception->getMessage();
            } catch (Throwable $exception) {
                report($exception);
                $orders[$key]['problems'][] = __('Something went wrong. Please try again.');
            }
        }

        return ['orders' => array_values($orders), 'created' => array_values(array_filter(array_column($orders, 'created')))];
    }

    /**
     * Every way an uploaded order may already be on one of the customer's returns, deleted ones
     * included: the order it was uploaded as, each run of words its reference starts with
     * ("PO 71380 Example" holds "PO 71380"), and the numbers staff type in it ("Claire 1699").
     *
     * @return array<int|string, string> the return's reference by order
     */
    private function enteredOrders(FulfilmentCustomer $fulfilmentCustomer): array
    {
        $entered = [];
        foreach ($fulfilmentCustomer->palletReturns()->withTrashed()->get(['reference', 'customer_reference', 'data->upload->order as uploaded_order']) as $palletReturn) {
            $words  = explode(' ', self::normaliseOrder((string) $palletReturn->customer_reference));
            $starts = array_map(fn (int $length) => implode(' ', array_slice($words, 0, $length)), range(1, count($words)));

            foreach ([...$starts, ...ImportPalletReturnsFromPickNotice::orderNumbers((string) $palletReturn->customer_reference), (string) $palletReturn->uploaded_order] as $order) {
                $entered[self::normaliseOrder($order)] ??= $palletReturn->reference;
            }
        }

        return $entered;
    }

    private static function normaliseOrder(string $order): string
    {
        return Str::lower(Str::squish($order));
    }

    /**
     * @return array<int, array<string, mixed>> keyed by the line number in the file
     */
    private function rows(UploadedFile $file): array
    {
        $sheet  = Excel::toCollection(null, $file)->first()?->toArray() ?? [];
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($sheet) ?? []);

        $rows = [];
        foreach ($sheet as $index => $cells) {
            $row = [];
            foreach ($header as $column => $name) {
                if (in_array($name, self::COLUMNS, true)) {
                    $row[$name] = is_string($cells[$column] ?? null) ? trim($cells[$column]) : ($cells[$column] ?? null);
                }
            }
            $rows[$index + 2] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $order
     * @return array{order: string, customer_reference: string, items: array<int, array{code: string, quantity: float}>, customer_notes: string}
     */
    private function toImport(array $order): array
    {
        $surname = $order['name'] !== '' ? strtolower(Arr::last(preg_split('/\s+/', $order['name']))) : null;

        return [
            'order'              => $order['order'],
            'customer_reference' => trim("{$order['order']} $surname"),
            'items'              => array_map(fn (array $item) => ['code' => $item['code'], 'quantity' => $item['quantity']], $order['items']),
            'customer_notes'     => mb_substr(implode("\n", array_filter([$order['name'], $order['address'], $order['postcode'], $order['notes']])), 0, 5000),
        ];
    }

    public function rules(): array
    {
        return [
            'file'    => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
            'confirm' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{orders: array<int, array<string, mixed>>, created: array<int, string>}
     */
    public function asController(ActionRequest $request): array
    {
        $this->initialisation($request);
        abort_unless($this->fulfilmentCustomer, 403);

        return $this->handle($this->fulfilmentCustomer, $request->file('file'), $request->boolean('confirm'));
    }

    public function action(FulfilmentCustomer $fulfilmentCustomer, UploadedFile $file, bool $confirm): array
    {
        $this->asAction = true;
        $this->initialisationFulfilmentActions($fulfilmentCustomer, ['file' => $file, 'confirm' => $confirm]);

        return $this->handle($fulfilmentCustomer, $file, $confirm);
    }

    /**
     * The template has the columns and one line per SKO of the customer as an example.
     */
    public function template(ActionRequest $request): StreamedResponse
    {
        $this->initialisation($request);
        abort_unless($this->fulfilmentCustomer, 403);

        $codes = $this->fulfilmentCustomer->storedItems()->where('total_quantity', '>', 0)->orderBy('reference')->limit(3)->pluck('reference');

        return response()->streamDownload(function () use ($codes) {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS);
            foreach ($codes as $index => $code) {
                fputcsv($out, ['1001', $code, 1, 'Jane Example', '1 Example Street, Exampletown', 'EX1 1AA', $index === 0 ? 'Please pack in a box' : '']);
            }
            fclose($out);
        }, 'orders-template.csv', ['Content-Type' => 'text/csv']);
    }
}
