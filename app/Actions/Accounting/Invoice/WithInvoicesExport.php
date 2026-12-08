<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 10-01-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Accounting\Invoice;

use App\Actions\CRM\Customer\CompanyIdLabels;
use App\Actions\Accounting\EInvoice\IsInvoiceInEInvoiceScope;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Enums\Dispatching\DeliveryNoteItem\DeliveryNoteItemStateEnum;
use App\Models\Accounting\Invoice;
use App\Models\Helpers\Address;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Fulfilment\Pallet;
use App\Models\Helpers\TariffCode;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Sentry;

trait WithInvoicesExport
{
    public function getInvoicePdfContent(Invoice $invoice): string
    {
        app()->setLocale($invoice->documentLocale());

        try {
            [$pdf] = $this->buildInvoicePdf($invoice);

            return $pdf->output();
        } catch (Exception $e) {
            Sentry::captureException($e);

            throw $e;
        } finally {
            app()->setLocale($invoice->shop->language->code);
        }
    }

    public function processDataExportPdf(Invoice $invoice, ?string $locale = null): \Symfony\Component\HttpFoundation\Response
    {
        $locale ??= $invoice->documentLocale();
        app()->setLocale($locale);

        try {
            [$pdf, $filename] = $this->buildInvoicePdf($invoice);

            $isAttachIsdocToPdf = Arr::get($invoice->organisation->settings, "invoice_export.attach_isdoc_to_pdf", false);

            if ($isAttachIsdocToPdf && !app()->environment('local')) {
                try {
                    $outputFile = AttacheIsDocToInvoicePdf::make()->handle($invoice, $pdf, $filename);

                    return response()->file($outputFile, [
                        'Content-Type'        => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="'.$filename.'.pdf"',
                    ]);
                } catch (Exception $e) {
                    return response()->json(['error' => 'Failed to generate ISDOC'.' '.$e->getMessage()], 404);
                }
            }

            return response($pdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="'.$filename.'.pdf"');
        } catch (Exception $e) {
            Sentry::captureException($e);

            return response()->json(['error' => 'Failed to generate PDF'], 404);
        }
    }

    /**
     * Splits off the lines that were entirely undispatched because of a stock shortage.
     *
     * A line only qualifies when every one of its delivery note items is out of stock and it carries
     * no money at all, so partially dispatched lines and any priced line always stay in the main
     * table and the invoice totals are untouched.
     *
     * @return array{0: Collection, 1: Collection} [outOfStock, remaining]
     */
    public function splitOutOfStockTransactions(Collection $transactions): array
    {
        $transactionIds = $transactions->pluck('transaction_id')->filter();

        if ($transactionIds->isEmpty()) {
            return [collect(), $transactions];
        }

        $outOfStockTransactionIds = DB::table('delivery_note_items')
            ->whereIn('transaction_id', $transactionIds)
            ->groupBy('transaction_id')
            ->havingRaw('bool_and(state = ? or coalesce(quantity_dispatched, 0) = 0)', [DeliveryNoteItemStateEnum::OUT_OF_STOCK->value])
            ->pluck('transaction_id')
            ->all();

        return $transactions->partition(fn ($transaction) => $this->isFullyOutOfStockLine($transaction, $outOfStockTransactionIds))->all();
    }


    /**
     * Quantity ordered but never supplied, in the invoice's own units.
     *
     * Covers the short shipped lines too: a line that was ordered 12 and supplied 8.5 is missing 3.5
     * even though it is dispatched, priced and stays in the main table.
     *
     * The invoiced quantity is read at 3 decimals, so the ordered one is too: a third of a product
     * (0.333333) invoiced in full would otherwise leave 0.000333 "not supplied" (HELP-3574).
     */
    public function undeliveredQuantity(object $transaction): float
    {
        $ordered = round((float)($transaction->transaction?->quantity_ordered ?? 0), 3);

        return max(0.0, $ordered - (float)$transaction->quantity);
    }

    /**
     * Each bundle line gets its components, with what of each was supplied.
     *
     * A bundle is picked as the org stocks of its components, so a component left unpicked is read
     * from the delivery note lines of the bundle's transaction: the invoice shows it as not supplied
     * instead of listing it inside the bundle as if it had shipped (HELP-4186). Credit notes keep the
     * bundle composition, they have no delivery of their own.
     * Lines of a cancelled note are left out when another note took its place, they are not a second order. A line worked in another company's warehouse holds
     * that company's SKO, so it is read as the component's own SKO of the same stock (INI-484).
     */
    public function attachBundleComponents(Collection $transactions, bool $readSupply): void
    {
        $bundleTransactions = $transactions->filter(fn ($transaction) => $transaction->model?->is_bundle && $transaction->model->bundle?->items?->count());

        if ($bundleTransactions->isEmpty()) {
            return;
        }

        $deliveryNoteItems = collect();
        $componentOrgStockIds = collect();
        if ($readSupply) {
            $deliveryNoteItems = DB::table('delivery_note_items')
                ->join('delivery_notes', 'delivery_notes.id', 'delivery_note_items.delivery_note_id')
                ->join('transactions', 'transactions.id', 'delivery_note_items.transaction_id')
                ->whereIn('delivery_note_items.transaction_id', $bundleTransactions->pluck('transaction_id')->filter()->unique())
                ->get(['delivery_note_items.transaction_id', 'delivery_note_items.org_stock_id', 'delivery_note_items.stock_id', 'delivery_note_items.quantity_required', DB::raw('coalesce(delivery_note_items.quantity_dispatched, delivery_note_items.quantity_picked, 0) as quantity_supplied'), 'delivery_notes.state', DB::raw('delivery_notes.organisation_id <> transactions.organisation_id as from_other_company')]);

            $componentOrgStocks = DB::table('product_has_org_stocks')
                ->join('org_stocks', 'org_stocks.id', 'product_has_org_stocks.org_stock_id')
                ->whereIn('product_has_org_stocks.product_id', $bundleTransactions->flatMap(fn ($transaction) => $transaction->model->bundle->items->pluck('item_id'))->unique())
                ->get(['product_has_org_stocks.product_id', 'product_has_org_stocks.org_stock_id', 'org_stocks.stock_id']);
            $componentOrgStockIds = $componentOrgStocks->groupBy('product_id')->map(fn ($rows) => $rows->pluck('org_stock_id')->all());

            $homeOrgStockIds = $componentOrgStocks->whereNotNull('stock_id')->pluck('org_stock_id', 'stock_id');
            $deliveryNoteItems->where('from_other_company', true)->each(fn ($item) => $item->org_stock_id = $homeOrgStockIds[$item->stock_id] ?? $item->org_stock_id);
            $deliveryNoteItems = $deliveryNoteItems->groupBy('transaction_id')->map(function (Collection $items) {
                $live = $items->where('state', '!=', DeliveryNoteStateEnum::CANCELLED->value);

                return $live->isEmpty() ? $items : $live;
            });
        }

        foreach ($bundleTransactions as $transaction) {
            $ordered       = (float)($transaction->transaction?->quantity_ordered ?? 0);
            $invoicedRatio = $ordered > 0 ? min(1.0, (float)$transaction->quantity / $ordered) : null;

            $transaction->bundle_components = $transaction->model->bundle->items->map(function ($bundleItem) use ($readSupply, $ordered, $invoicedRatio, $transaction, $deliveryNoteItems, $componentOrgStockIds) {
                $product   = $bundleItem->item;
                $perBundle = (float)($bundleItem->quantity ?? 1);

                $quantity    = $perBundle;
                $notSupplied = 0.0;
                if ($readSupply && $invoicedRatio !== null) {
                    $suppliedRatio = $this->bundleComponentSuppliedRatio(
                        $deliveryNoteItems->get($transaction->transaction_id, collect()),
                        $componentOrgStockIds->get($bundleItem->item_id, [])
                    ) ?? $invoicedRatio;

                    $quantity    = round($perBundle * $ordered * $suppliedRatio, 3);
                    $notSupplied = round($perBundle * $ordered - $quantity, 3);
                }

                return (object)[
                    'product'               => $product,
                    'quantity'              => $quantity,
                    'quantity_not_supplied' => $notSupplied,
                    'unit_price'            => (float)$product?->price,
                    'amount'                => (float)$product?->price * $quantity,
                ];
            });
        }
    }

    /**
     * Share of a bundle component that was supplied, or null when none of its org stocks is on the delivery note.
     *
     * Dispatched quantities are stored at 3 decimals, so the required ones are read at 3 too: a twelfth
     * of a pack dispatched as 0.083 is the whole of the 0.083333 required.
     *
     * @param  array<int>  $componentOrgStockIds
     */
    public function bundleComponentSuppliedRatio(Collection $deliveryNoteItems, array $componentOrgStockIds): ?float
    {
        $items    = $deliveryNoteItems->whereIn('org_stock_id', $componentOrgStockIds);
        $required = (float)$items->sum(fn ($item) => round((float)$item->quantity_required, 3));

        if ($required <= 0) {
            return null;
        }

        return min(1.0, (float)$items->sum(fn ($item) => round((float)$item->quantity_supplied, 3)) / $required);
    }

    public function isFullyOutOfStockLine(object $transaction, array $outOfStockTransactionIds): bool
    {
        return in_array($transaction->transaction_id, $outOfStockTransactionIds)
            && (float)$transaction->net_amount === 0.0
            && (float)$transaction->gross_amount === 0.0;
    }

    /**
     * Collapses the lines into one row per tariff code + country of origin pair, the way export
     * invoices are laid out for customs, so an order of 60 products becomes a handful of lines.
     * The description is the curated tariff code name; a line without one falls back to the first
     * product name marked with an asterisk, as Aurora did. Lines with nothing supplied are left out:
     * customs only care about what is in the boxes.
     *
     * @return Collection<int, array{tariff_code: string, origin: string, description: string, codes: string, quantity: float, net_amount: float}>
     */
    public function groupTransactionsByTariffCodeAndOrigin(Collection $transactions, ?callable $nameResolver = null): Collection
    {
        $nameResolver ??= fn (string $tariffCode) => TariffCode::exportNameFor($tariffCode);

        return $transactions
            ->filter(fn ($transaction) => (float)$transaction->quantity > 0 && (float)$transaction->net_amount > 0)
            ->groupBy(fn ($transaction) => ($transaction->model?->tariff_code ?? '').'|'.($transaction->model?->country_of_origin ?? ''))
            ->map(function (Collection $group) use ($nameResolver) {
                $tariffCode   = $group->first()->model?->tariff_code ?? '';
                $productNames = $group->map(fn ($transaction) => $transaction->historicAsset?->name)->filter()->unique();

                return [
                    'tariff_code' => $tariffCode,
                    'origin'      => $group->first()->model?->country_of_origin ?? '',
                    'description' => $nameResolver($tariffCode) ?? $productNames->first().' *',
                    'codes'       => $group->map(fn ($transaction) => $transaction->historicAsset?->code)->filter()->unique()->implode(', '),
                    'quantity'    => (float)$group->sum('quantity'),
                    'net_amount'  => (float)$group->sum('net_amount'),
                ];
            })
            ->sortBy(fn ($row) => $row['tariff_code'].'|'.$row['origin'])
            ->values();
    }

    /**
     * On invoices, shipping/charges/adjustments render as their own totals rows, so their
     * transactions are excluded from the item lines. Refund totals have no such rows: every
     * refund transaction must appear as a line or the credit note doesn't say what it refunds.
     * The invoice of an export order leaves out free lines (gold reward gifts, promotions, out of stock): customs only declare goods with a value (HELP-5152).
     */
    public function getInvoicePdfTransactions(Invoice $invoice): \Illuminate\Support\Collection
    {
        $invoiceTransactions = $invoice->invoiceTransactions()->with(['model', 'historicAsset', 'transaction', 'recurringBillTransaction.item'])->get();

        if ($invoice->customer->is_fulfilment || $invoice->type == InvoiceTypeEnum::REFUND) {
            return $invoiceTransactions;
        }

        return $invoiceTransactions->whereIn('model_type', ['Product', 'Service'])
            ->when($invoice->order?->is_export, fn ($transactions) => $transactions->filter(fn ($transaction) => (float)$transaction->net_amount != 0));
    }

    /**
     * Both are addresses stored on the document when it was issued, never looked up live. It prints when any
     * line is filled: a street typed into the town box used to drop the whole delivery box (HELP-3110).
     */
    public function invoicePdfDeliveryAddress(Invoice $invoice, ?DeliveryNote $deliveryNote, bool $isCollection): ?Address
    {
        $address = $isCollection ? $invoice->deliveryAddress : $deliveryNote?->deliveryAddress;

        return $address?->hasAnyLine() ? $address : null;
    }

    /**
     * @return array{0: \Mccarlosen\LaravelMpdf\LaravelMpdf, 1: string}
     */
    private function buildInvoicePdf(Invoice $invoice): array
    {
        $totalItemsNet = $invoice->total_amount;
        $totalShipping = $invoice->order?->shipping_amount ?? 0;

        $totalNet = $totalItemsNet + $totalShipping;

        $transactionModel = $this->getInvoicePdfTransactions($invoice);

        $pallets = Pallet::whereIn('id', $transactionModel->map(fn ($transaction) => $transaction->data['pallet_id'] ?? null)->filter()->unique())->get()->keyBy('id');

        $batchCodesByTransaction = DB::table('delivery_note_items')
            ->join('pickings', 'pickings.delivery_note_item_id', '=', 'delivery_note_items.id')
            ->join('batch_codes', 'batch_codes.id', '=', 'pickings.batch_code_id')
            ->whereIn('delivery_note_items.transaction_id', $transactionModel->pluck('transaction_id')->filter()->unique())
            ->whereNotNull('pickings.batch_code_id')
            ->distinct()
            ->get(['delivery_note_items.transaction_id', 'batch_codes.code'])
            ->groupBy('transaction_id');

        $transactions = $transactionModel->map(function ($transaction) use ($pallets, $batchCodesByTransaction) {
            if (!empty($transaction->data['pallet_id'])) {
                $pallet                      = $pallets->get($transaction->data['pallet_id']);
                $transaction->pallet         = $pallet->reference;
                $transaction->customerPallet = $pallet->customer_reference;
            } elseif ($transaction->model_type == 'Rental' && $transaction->recurringBillTransaction) {
                $transaction->pallet         = $transaction->recurringBillTransaction->item?->reference;
                $transaction->customerPallet = $transaction->recurringBillTransaction->item?->customer_reference;
            }

            if (!empty($transaction->data['date'])) {
                $transaction->handling_date = Carbon::parse($transaction->data['date'])->format('d M Y');
            }

            if ($transaction->transaction_id) {
                $transaction->batch_codes = $batchCodesByTransaction->get($transaction->transaction_id, collect())->pluck('code')->unique()->implode(', ');
            } else {
                $transaction->batch_codes = null;
            }

            return $transaction;
        })->sortBy(fn ($transaction) => strtolower($transaction->historicAsset?->code ?? ''));

        $this->attachBundleComponents($transactions, $invoice->type == InvoiceTypeEnum::INVOICE);

        $pdfColumns = GetInvoicePdfColumns::run($invoice);

        $separateOutOfStock = $pdfColumns['separate_out_of_stock'];

        $outOfStockTransactions = collect();
        if ($separateOutOfStock && $invoice->type == InvoiceTypeEnum::INVOICE && !$invoice->order?->is_export) {
            [$outOfStockTransactions, $transactions] = $this->splitOutOfStockTransactions($transactions);

            $outOfStockTransactions = $outOfStockTransactions
                ->concat($transactions->filter(fn ($transaction) => $this->undeliveredQuantity($transaction) > 0))
                ->each(function ($transaction) {
                    $transaction->quantity_not_supplied = $this->undeliveredQuantity($transaction);
                })
                ->sortBy(fn ($transaction) => strtolower($transaction->historicAsset?->code ?? ''))
                ->values();
        }

        $showDiscounts = $pdfColumns['show_discounts'];

        $discountOfferNames = collect();
        if ($showDiscounts) {
            $discountOfferNames = DB::table('invoice_transaction_has_offer_allowances')
                ->leftJoin('offers', 'offers.id', '=', 'invoice_transaction_has_offer_allowances.offer_id')
                ->where('invoice_transaction_has_offer_allowances.invoice_id', $invoice->id)
                ->select('invoice_transaction_has_offer_allowances.invoice_transaction_id', 'offers.name')
                ->get()
                ->groupBy('invoice_transaction_id')
                ->map(fn ($rows) => $rows->pluck('name')->filter()->unique()->implode(', '));
        }

        $orderData     = $invoice->order?->data ?? [];
        $recipientName = null;
        if (!empty($orderData['shipping_address']['name'])) {
            $recipientName = $orderData['shipping_address']['name'];
        } elseif (!empty($orderData['shopify_data']['shipping_address']['firstName']) || !empty($orderData['shopify_data']['shipping_address']['lastName'])) {
            $recipientName = trim(($orderData['shopify_data']['shipping_address']['firstName'] ?? '').' '.($orderData['shopify_data']['shipping_address']['lastName'] ?? ''));
        } elseif (!empty($orderData['delivery_data']['firstName']) || !empty($orderData['delivery_data']['lastName'])) {
            $recipientName = trim(($orderData['delivery_data']['firstName'] ?? '').' '.($orderData['delivery_data']['lastName'] ?? ''));
        } elseif (!empty($orderData['delivery_data']['name'])) {
            $recipientName = $orderData['delivery_data']['name'];
        } elseif (!empty($orderData['delivery_data']['contact_name'])) {
            $recipientName = $orderData['delivery_data']['contact_name'];
        } elseif ($invoice->order?->customerClient) {
            $recipientName = $invoice->order->customerClient->contact_name ?? $invoice->order->customerClient->name;
        } elseif ($invoice->customerClient) {
            $recipientName = $invoice->customerClient->contact_name ?? $invoice->customerClient->name;
        }

        //$refund = $invoice->type == InvoiceTypeEnum::REFUND;
        $refundData = [];
        // todo remove this i dont think we need this
        //            if ($refund) {
        //                foreach ($invoice->invoiceTransactions->where('model_type', 'Product') as $invoiceTransaction) {
        //
        //                    $refunded = false;
        //                    if ($invoiceTransaction->transaction) {
        //                        $refunded = $invoiceTransaction->quantity < $invoiceTransaction->transaction->quantity_ordered;
        //                    }
        //
        //                    if ($refunded) {
        //                        $quantityRefunded = $invoiceTransaction->transaction->quantity_ordered - $invoiceTransaction->quantity;
        //
        //                        $totalRefunded = $invoiceTransaction->historicAsset->price * $quantityRefunded;
        //
        //                        if ($invoiceTransaction->is_tax_only) {
        //                            $totalRefunded = $invoiceTransaction->tax_amount;
        //                        }
        //
        //                        $refundData[] = [
        //                            'code' => $invoiceTransaction->historicAsset->code,
        //                            'description' => $invoiceTransaction->historicAsset->name,
        //                            'price' =>  $invoiceTransaction->historicAsset->price,
        //                            'quantity' => $quantityRefunded,
        //                            'is_tax_only' => $invoiceTransaction->is_tax_only,
        //                            'total' => $totalRefunded
        //                        ];
        //                    }
        //                }
        //            }

        $config = [
            'title'                  => $invoice->reference,
            'margin_left'            => 8,
            'margin_right'           => 8,
            'margin_top'             => 2,
            'margin_bottom'          => 2,
            'auto_page_break'        => true,
            'auto_page_break_margin' => 10,
        ];

        $deliveryNote = $invoice->order?->deliveryNotes?->first();
        $filename     = $invoice->slug.($invoice->type == InvoiceTypeEnum::INVOICE ? '-invoice' : '-credit-note');

        $isCollection = (bool)($deliveryNote?->collection_address_id ?? $invoice->order?->collection_address_id);

        $deliveryAddress = $this->invoicePdfDeliveryAddress($invoice, $deliveryNote, $isCollection);

        $netWeight = (float)Arr::get($invoice->data, 'export_details.net_weight');

        $locale = app()->getLocale();

        $pdf = PDF::loadView('invoices.templates.pdf.invoice', [
            'translateTo'             => $locale === $invoice->documentLocale() && $locale !== $invoice->shop->language->code ? $locale : null,
            'shop'                    => $invoice->shop,
            'invoice'                 => $invoice,
            'companyIdLabels'         => $this->invoicePdfCompanyIdLabels($invoice),
            'deliveryNote'            => $deliveryNote,
            'deliveryAddress'         => $deliveryAddress,
            'isCollection'            => $isCollection,
            'recipientName'           => $recipientName,
            'invoiceNumberLabel'      => $invoice->type == InvoiceTypeEnum::INVOICE ? __('Invoice number') : __('Credit Note Number'),
            'dateLabel'               => $invoice->type == InvoiceTypeEnum::INVOICE ? __('Invoice date') : __('Credit Note Date'),
            'typeLabel'               => $invoice->type == InvoiceTypeEnum::INVOICE ? __('Invoice') : __('Credit Note'),
            'transactions'            => $transactions,
            'outOfStockTransactions'  => $outOfStockTransactions,
            'tariffExportRows'        => $pdfColumns['export_by_tariff_code'] ? $this->groupTransactionsByTariffCodeAndOrigin($transactions) : collect(),
            'totalNet'                => number_format($totalNet, 2, '.', ''),
            'refunds'                 => $refundData,
            ...$pdfColumns,
            'discountOfferNames'      => $discountOfferNames,
            'incoterms'               => Arr::get($invoice->data, 'export_details.incoterms'),
            'netWeight'               => $netWeight > 0 ? rtrim(rtrim(number_format($netWeight, 3, '.', ''), '0'), '.').' kg' : null,
            'dispatch_total_skos'     => $deliveryNote?->total_skos > 0 ? $deliveryNote->total_skos : null,
            'dispatch_total_units'    => $deliveryNote?->total_units > 0 ? $deliveryNote->total_units : null,
            'dispatch_total_quantity' => $transactions->sum(fn ($t) => $t->quantity ?? 0),
            'goesAsEInvoice'          => IsInvoiceInEInvoiceScope::make()->goesAsEInvoice($invoice),
        ], [], $config);

        return [$pdf, $filename];
    }

    /**
     * @return array{id: string, alt: string, vat: string|null}
     */
    private function invoicePdfCompanyIdLabels(Invoice $invoice): array
    {
        $labels = CompanyIdLabels::for($invoice->shop, $invoice->address?->country_code);

        return [
            'id'  => $labels['id'],
            'alt' => CompanyIdLabels::invoiceAltLabel($labels, $invoice->address?->country_code, $invoice->identity_document_number_alt),
            'vat' => $invoice->tax_number_valid ? $labels['vat'] : null,
        ];
    }
}
