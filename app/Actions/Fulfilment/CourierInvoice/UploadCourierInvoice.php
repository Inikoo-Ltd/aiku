<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\CourierInvoice;

use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\WithFulfilmentShopEditAuthorisation;
use App\Models\Fulfilment\CourierInvoice;
use App\Models\Fulfilment\Fulfilment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * A courier invoice PDF uploaded by staff. One that cannot be read to the penny, or that is already kept, is refused
 * with the reason, so nothing is half imported.
 */
class UploadCourierInvoice extends OrgAction
{
    use WithFulfilmentShopEditAuthorisation;

    /**
     * @throws ValidationException
     */
    public function handle(Fulfilment $fulfilment, UploadedFile $file, ?int $userId = null): CourierInvoice
    {
        try {
            $text = (new PdfParser())->parseContent((string) file_get_contents($file->getRealPath()))->getText();
        } catch (Throwable) {
            $text = '';
        }

        $reading = ParseCourierLogisticsInvoice::parse($text);

        if (!$reading) {
            throw ValidationException::withMessages(['file' => __('This is not a Courier Logistics invoice Aiku can read, or its lines do not add up to its total.')]);
        }

        $courierInvoice = StoreCourierInvoice::run($fulfilment, $reading, $userId);

        if (!$courierInvoice) {
            throw ValidationException::withMessages(['file' => __('Invoice :number is already in Aiku.', ['number' => $reading['number']])]);
        }

        return $courierInvoice;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function asController(Fulfilment $fulfilment, ActionRequest $request): CourierInvoice
    {
        $this->initialisationFromFulfilment($fulfilment, $request);

        return $this->handle($fulfilment, $request->file('file'), $request->user()->id);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }
}
