<?php

/*
 * author Arya Permana - Kirin
 * created on 30-06-2025-11h-53m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/

namespace App\Actions\Fulfilment\PalletReturn\Pdf;

use App\Actions\Traits\Authorisations\WithPalletDocumentAuthorisation;
use App\Actions\Traits\WithExportData;
use App\Models\Fulfilment\PalletReturn;
use Carbon\Carbon;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Concerns\WithAttributes;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as PDF;
use Symfony\Component\HttpFoundation\Response;

class PdfPickingStoredItemReturn
{
    use WithPalletDocumentAuthorisation;
    use AsAction;
    use WithAttributes;
    use WithExportData;

    /**
     * @throws MpdfException
     */
    public function handle(PalletReturn $palletReturn): Response
    {
        // dd($palletReturn);
        // Retrieve delivery note details
        // $totalItemsNet = (float) $deliveryNote->total_amount;
        // $totalShipping = (float) $deliveryNote->order?->shipping_amount ?? 0;
        // $totalNet = $totalItemsNet + $totalShipping;

        // Prepare data to pass to the Blade template
        $filename = 'stored-item-return-' . $palletReturn->reference . '-' . Carbon::now()->format('Y-m-d');
        // Generate PDF using Blade template and data array

        $pdf = PDF::loadView('pickings.templates.pdf.picking-stored-item', [
            'palletReturn' => $palletReturn,
            'customer'     => $palletReturn->fulfilmentCustomer->customer,
            'deliveryAddress' => $palletReturn->deliveryAddress?->formatted_address,
            'shop'         => $palletReturn->fulfilment->shop,
            'items'        => $palletReturn->items->load('pallet.location')->sortBy(fn ($item) => $item->pallet?->location?->code ?? "\u{10FFFF}", SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ]);

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $filename . '.pdf"');
    }

    /**
     * @throws MpdfException
     */
    public function asController(PalletReturn $palletReturn, ActionRequest $request): Response
    {
        abort_unless($this->authorize($request), 403);

        return $this->handle($palletReturn);
    }
}
