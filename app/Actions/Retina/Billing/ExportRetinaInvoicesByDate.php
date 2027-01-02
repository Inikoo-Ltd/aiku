<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 02 Jan 2027, Kuala Lumpur, Malaysia
 * Copyright (c) 2027, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Billing;

use App\Actions\Accounting\Invoice\WithInvoicesExport;
use App\Actions\Helpers\Media\MergePdfs;
use App\Actions\RetinaAction;
use App\Models\Accounting\Invoice;
use App\Models\CRM\Customer;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response;

class ExportRetinaInvoicesByDate extends RetinaAction
{
    use WithInvoicesDateFilter;
    use WithInvoicesExport;

    public const int MAX_INVOICES = 100;

    public function handle(Customer $customer, string $startDate, string $endDate): Response
    {
        $query = Invoice::where('invoices.customer_id', $customer->id)->where('invoices.in_process', false)->orderBy('invoices.date')->orderBy('invoices.id');
        $this->filterInvoicesByDate($query, $startDate, $endDate);
        $numberInvoices = $query->count();
        if ($numberInvoices > self::MAX_INVOICES) {
            return response()->json(['error' => __('Too many invoices to export (:count). Please narrow the date range (max :max).', ['count' => $numberInvoices, 'max' => self::MAX_INVOICES])], 422);
        }

        $invoices = $query->get();

        if ($invoices->isEmpty()) {
            return response()->json(['error' => __('No invoices found')], 404);
        }

        $pdf = MergePdfs::run(
            $invoices->map(fn (Invoice $invoice) => [
                'name' => $invoice->reference,
                'pdf'  => $this->getInvoicePdfContent($invoice),
            ])->all()
        );

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="invoices-'.$startDate.'_to_'.$endDate.'.pdf"');
    }

    public function rules(): array
    {
        return [
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate'   => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function asController(ActionRequest $request): Response
    {
        $this->initialisation($request);

        return $this->handle($this->customer, $this->validatedData['startDate'], $this->validatedData['endDate']);
    }
}
