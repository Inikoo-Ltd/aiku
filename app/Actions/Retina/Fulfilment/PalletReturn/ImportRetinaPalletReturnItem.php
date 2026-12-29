<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 18 Sep 2023 18:48:13 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\PalletReturn;

use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Actions\Fulfilment\Pallet\ImportPalletReturnItem;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithImportModel;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Http\Resources\Helpers\UploadsResource;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Helpers\Upload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class ImportRetinaPalletReturnItem extends RetinaAction
{
    use WithRetinaCustomerOwnedRouteModels;
    use WithImportModel;

    public function authorize(ActionRequest $request): bool
    {
        return $this->asAction || $this->retinaCustomerOwnsRouteModels($request);
    }

    public function handle(PalletReturn $palletReturn, $file): Upload
    {
        return ImportPalletReturnItem::run($palletReturn, $file);
    }

    public function rules(): array
    {
        return [
            'file'             => ['required', 'file', 'mimes:xlsx,csv,xls,txt'],
        ];
    }

    public function asController(PalletReturn $palletReturn, ActionRequest $request): Upload
    {
        $request->validate();
        if ($palletReturn->state !== PalletReturnStateEnum::IN_PROCESS) {
            throw ValidationException::withMessages(['file' => __('This order was already submitted and can no longer be changed here.')]);
        }

        $file = $request->file('file');
        Storage::disk('local')->put($this->tmpPath, $file);

        return $this->handle($palletReturn, $file, $request->input('with_stored_item'));
    }

    public function prepareForValidation(ActionRequest $request): void
    {
        $request->merge([
            'with_stored_item' => $request->input('stored_item') == "true"
        ]);
    }

    public function jsonResponse(Upload $upload): array
    {
        return UploadsResource::make($upload)->getArray();
    }
}
