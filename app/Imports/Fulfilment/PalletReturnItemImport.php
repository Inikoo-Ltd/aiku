<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 24 Sept 2024 14:27:33 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Imports\Fulfilment;

use App\Actions\Fulfilment\Pallet\AttachPalletToReturnFromImport;
use App\Actions\Fulfilment\StoredItem\AllocateStoredItemToReturn;
use App\Enums\Fulfilment\Pallet\PalletTypeEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnStateEnum;
use App\Enums\Fulfilment\PalletReturn\PalletReturnTypeEnum;
use App\Imports\WithImport;
use App\Models\Fulfilment\PalletReturn;
use App\Models\Fulfilment\StoredItem;
use App\Models\Helpers\Upload;
use Exception;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Arr;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class PalletReturnItemImport implements ToCollection, WithHeadingRow, SkipsOnFailure, WithValidation, WithEvents
{
    use WithImport;

    protected PalletReturn $scope;

    public function __construct(PalletReturn $palletReturn, Upload $upload)
    {
        $this->upload = $upload;
        $this->scope  = $palletReturn;
    }

    public function storeModel($row, $uploadRecord): void
    {
        if ($this->upload->web_user_id && $this->scope->refresh()->state !== PalletReturnStateEnum::IN_PROCESS) {
            $this->setRecordAsFailed($uploadRecord, [__('This order was already submitted and can no longer be changed here.')]);

            return;
        }

        $fields  = array_keys($this->rules());
        $rowData = $row->only($fields)->toArray();

        $modelData = $rowData;

        if (!Arr::get($modelData, 'type')) {
            data_set($modelData, 'type', PalletTypeEnum::PALLET->value);
        }

        data_set($modelData, 'data.bulk_import', [
            'id'   => $this->upload->id,
            'type' => 'Upload',
        ]);

        $fail = false;


        if ($this->scope->type == PalletReturnTypeEnum::PALLET) {
            try {
                AttachPalletToReturnFromImport::make()->action(
                    $this->scope,
                    $modelData
                );

                $this->setRecordAsCompleted($uploadRecord);
            } catch (Exception $e) {
                $fail = $e->getMessage();
            } catch (\Throwable $e) {
                $fail = $e->getMessage();
            }
        } else {
            try {
                $this->allocateStoredItem($rowData);

                $this->setRecordAsCompleted($uploadRecord);
            } catch (ValidationException $e) {
                $fail = collect($e->errors())->flatten()->implode(' ');
            } catch (\Throwable $e) {
                $fail = $e->getMessage();
            }
        }

        if ($fail) {
            $this->setRecordAsFailed($uploadRecord, [$fail]);
        }
    }

    private function allocateStoredItem(array $rowData): void
    {
        $reference  = (string) Arr::get($rowData, 'reference');
        $rawQuantity = Arr::get($rowData, 'quantity');

        if ($rawQuantity === null || trim((string) $rawQuantity) === '') {
            return;
        }

        $quantity   = (float) $rawQuantity;
        $storedItem = StoredItem::query()
            ->where('fulfilment_customer_id', $this->scope->fulfilment_customer_id)
            ->where('reference', $reference)
            ->first();

        if (!$storedItem) {
            throw ValidationException::withMessages(['reference' => __('SKO ":reference" not found.', ['reference' => $reference])]);
        }

        $freeQuantity = AllocateStoredItemToReturn::freeQuantity($this->scope, $storedItem);
        if ($quantity > $freeQuantity) {
            throw ValidationException::withMessages(['quantity' => __('Only :free of ":reference" available.', ['free' => $freeQuantity, 'reference' => $reference])]);
        }

        AllocateStoredItemToReturn::run($this->scope, $storedItem, $quantity);
    }

    public function rules(): array
    {
        return [
            'reference' => ['required'],
            'quantity'  => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
