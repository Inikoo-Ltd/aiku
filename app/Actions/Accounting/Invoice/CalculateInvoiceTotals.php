<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 17 Mar 2025 14:55:30 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Invoice;

use App\Actions\Accounting\EInvoice\EnsureInvoiceNotSentAsEInvoice;
use App\Actions\Catalogue\Shop\Hydrators\ShopHydrateInvoices;
use App\Actions\CRM\Customer\Hydrators\CustomerHydrateInvoices;
use App\Actions\Helpers\Dashboard\InvalidateDashboardCaches;
use App\Actions\OrgAction;
use App\Actions\SysAdmin\Group\Hydrators\GroupHydrateInvoices;
use App\Actions\Traits\WithLineTaxCategories;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Actions\SysAdmin\Organisation\Hydrators\OrganisationHydrateInvoices;
use App\Models\Accounting\Invoice;
use Illuminate\Console\Command;

class CalculateInvoiceTotals extends OrgAction
{
    use WithLineTaxCategories;

    public function handle(Invoice $invoice): Invoice
    {

        if ($invoice->is_tax_only) {
            return CalculateInvoiceTotalsTaxOnly::run($invoice);
        }

        $transactions = $invoice->invoiceTransactions()->get();

        $rentalNet     = $transactions->whereIn('model_type', ['Pallet', 'StoredItem', 'Space', 'Rental'])->sum('net_amount');
        $rentalGross   = $transactions->whereIn('model_type', ['Pallet', 'StoredItem', 'Space', 'Rental'])->sum('gross_amount');
        $goodsNet      = $transactions->where('model_type', 'Product')->sum('net_amount');
        $goodsGross    = $transactions->where('model_type', 'Product')->sum('gross_amount');
        $serviceNet    = $transactions->where('model_type', 'Service')->sum('net_amount');
        $serviceGross  = $transactions->where('model_type', 'Service')->sum('gross_amount');
        $shippingNet   = $transactions->where('model_type', 'ShippingZone')->sum('net_amount');
        $shippingGross = $transactions->where('model_type', 'ShippingZone')->sum('gross_amount');
        $chargeNet     = $transactions->where('model_type', 'Charge')->sum('net_amount');
        $chargeGross   = $transactions->where('model_type', 'Charge')->sum('gross_amount');
        $packagingGross = $transactions->whereIn('model_type', ['Packaging', 'Leaflet'])->sum('gross_amount');

        $taxedLines = $transactions->whereIn('model_type', ['Pallet', 'StoredItem', 'Space', 'Rental', 'Product', 'Service', 'ShippingZone', 'Charge', 'Adjustment', 'Packaging', 'Leaflet']);

        /** HELP-4853. A pre-order invoiced with its basket keeps the VAT its own order charged: rounding the
         * two orders' tax together can differ by a cent from what the customer paid */
        $linesByOrder = $taxedLines->groupBy(fn ($line) => $line->order_id ?? $invoice->order_id);
        $taxBreakdown = $linesByOrder->count() > 1
            ? $linesByOrder->map(fn ($lines, $orderId) => $this->getTaxBreakdown($lines, $orderId == $invoice->order_id ? $invoice->amount_off : 0))->flatten(1)->all()
            : $this->getTaxBreakdown($taxedLines, $invoice->amount_off);

        $netAmount   = round(array_sum(array_column($taxBreakdown, 'net_amount')), 2);
        $grossAmount = $rentalGross + $goodsGross + $serviceGross + $shippingGross + $chargeGross + $packagingGross;
        $taxAmount   = round(array_sum(array_column($taxBreakdown, 'tax_amount')), 2);
        if ($invoice->type == InvoiceTypeEnum::INVOICE && $invoice->order) {
            $taxAmount = $invoice->order->getMarketplaceTaxAmount($netAmount, (float)$goodsNet - (float)$invoice->amount_off) ?? $taxAmount;
        }

        /** HELP-5218. A refund of the whole net credits exactly the VAT its invoice charged: the invoice's
         * tax may be a marketplace's own figure (Faire rounds per line) a penny off Aiku's rounding */
        if ($invoice->type == InvoiceTypeEnum::REFUND && $invoice->originalInvoice
            && abs($netAmount + (float)$invoice->originalInvoice->net_amount) < 0.005
            && abs($taxAmount + (float)$invoice->originalInvoice->tax_amount) < 0.015) {
            $taxAmount = -(float)$invoice->originalInvoice->tax_amount;
        }

        $creditNoteAmount = data_get($invoice->data, 'credit_note_amount');
        if ($invoice->type == InvoiceTypeEnum::REFUND && $creditNoteAmount && abs($netAmount + $taxAmount + $creditNoteAmount) < 0.015) {
            $taxAmount = round(-$creditNoteAmount - $netAmount, 2);
        }

        $totalAmount = $netAmount + $taxAmount;

        data_set($modelData, 'rental_amount', $rentalNet);
        data_set($modelData, 'net_amount', $netAmount);

        data_set($modelData, 'grp_net_amount', $netAmount * $invoice->grp_exchange);
        data_set($modelData, 'org_net_amount', $netAmount * $invoice->org_exchange);


        data_set($modelData, 'total_amount', $totalAmount);
        data_set($modelData, 'tax_amount', $taxAmount);


        data_set($modelData, 'services_amount', $serviceNet);
        data_set($modelData, 'goods_amount', $goodsNet);
        data_set($modelData, 'gross_amount', $grossAmount);

        EnsureInvoiceNotSentAsEInvoice::run($invoice, $modelData);

        $invoice->update($modelData);

        if (!$invoice->in_process && $invoice->wasChanged(['net_amount', 'org_net_amount', 'grp_net_amount'])) {
            InvalidateDashboardCaches::run($invoice, $this->hydratorsDelay);
            RunInvoiceHydrators::make()->redoTimeSeries($invoice, $this->hydratorsDelay);
        }

        GroupHydrateInvoices::dispatch($invoice->group)->delay($this->hydratorsDelay);
        OrganisationHydrateInvoices::dispatch($invoice->organisation)->delay($this->hydratorsDelay);
        CustomerHydrateInvoices::dispatch($invoice->customer_id)->delay($this->hydratorsDelay);
        ShopHydrateInvoices::dispatch($invoice->shop)->delay($this->hydratorsDelay);

        return $invoice;
    }

    public function action(Invoice $invoice, int $hydratorsDelay = 0): Invoice
    {
        $this->asAction       = true;
        $this->hydratorsDelay = $hydratorsDelay;
        $this->initialisationFromShop($invoice->shop, []);

        return $this->handle($invoice);
    }

    public string $commandSignature = 'invoice:totals {invoice}';

    public function asCommand(Command $command): int
    {
        $invoice = Invoice::where('slug', $command->argument('invoice'))->firstOrFail();
        $this->action($invoice);

        return 0;
    }

}
