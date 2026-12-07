<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026, Sanur, Bali, Indonesia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Fulfilment\PalletReturn\Pdf;

use App\Actions\Fulfilment\PalletReturn\StorePalletReturnsShipments;
use App\Actions\Helpers\Media\MergePdfs;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Inventory\WithFulfilmentWarehouseEditAuthorisation;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Inventory\Warehouse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * HELP-5055. One PDF for a batch: per return its shipping label, then its picking sheet.
 */
class PdfPalletReturnsBatchLabels extends OrgAction
{
    use WithFulfilmentWarehouseEditAuthorisation;

    /**
     * @param  array<int, int>  $palletReturnIds
     * @return array<int, array{name: string, pdf: string}>
     */
    public function documents(Warehouse $warehouse, array $palletReturnIds): array
    {
        $documents = [];

        $palletReturns = PalletReturn::query()
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('id', $palletReturnIds)
            ->with('items.pallet.location')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (PalletReturn $palletReturn) => self::firstPickLocation($palletReturn), SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($palletReturns as $palletReturn) {
            $labels = PdfPalletReturnShippingLabel::make()->documents($palletReturn);
            if (!$labels) {
                continue;
            }

            $pickingSheet = $palletReturn->type === PalletReturnTypeEnum::PALLET
                ? PdfPickingPalletReturn::make()->handle($palletReturn)
                : PdfPickingStoredItemReturn::make()->handle($palletReturn);

            $documents = [
                ...$documents,
                ...$labels,
                ['name' => 'picking-'.$palletReturn->reference, 'pdf' => $pickingSheet->getContent()],
            ];
        }

        return $documents;
    }

    public static function firstPickLocation(PalletReturn $palletReturn): string
    {
        return $palletReturn->items->map(fn ($item) => $item->pallet?->location?->code)->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)->first() ?? "\u{10FFFF}";
    }

    /**
     * @param  array<int, int>  $palletReturnIds
     */
    public function handle(Warehouse $warehouse, array $palletReturnIds): Response
    {
        $documents = $this->documents($warehouse, $palletReturnIds);

        if (!$documents) {
            throw ValidationException::withMessages(['messages' => __('None of these returns has a shipping label yet.')]);
        }

        return response(MergePdfs::run($documents), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="labels-'.now()->format('Y-m-d-His').'.pdf"');
    }

    public function rules(): array
    {
        return [
            'pallet_returns'   => ['required', 'array', 'min:1', 'max:'.StorePalletReturnsShipments::MAX_RETURNS],
            'pallet_returns.*' => ['integer'],
        ];
    }

    public function asController(Warehouse $warehouse, ActionRequest $request): Response
    {
        $this->initialisationFromWarehouse($warehouse, $request);

        return $this->handle($warehouse, $this->validatedData['pallet_returns']);
    }
}
