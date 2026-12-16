<?php

/*
 * author Louis Perez
 * created on 15-05-2026-11h-13m
 * GitHub: https://github.com/louis-perez
 * copyright 2026
*/

namespace App\Actions\GoodsIn\ReturnDeliveryNote;

use App\Actions\Traits\Authorisations\Inventory\WithReturnsAuthorisation;
use App\Actions\GoodsIn\ReturnDeliveryNoteItem\UpdateReturnDeliveryNoteItem;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithActionUpdate;
use App\Enums\GoodsIn\ReturnDeliveryNote\ReturnDeliveryNoteStateEnum;
use App\Enums\GoodsIn\ReturnDeliveryNoteItem\ReturnDeliveryNoteItemStateEnum;
use App\Models\GoodsIn\ReturnDeliveryNote;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;

class UpdateReturnDeliveryNote extends OrgAction
{
    use WithReturnsAuthorisation;
    use WithActionUpdate;
    use WithNoStrictRules;

    public function handle(ReturnDeliveryNote $returnDeliveryNote, array $modelData): ReturnDeliveryNote
    {
        if (Arr::has($modelData, 'state')) {
            $returnState    = data_get($modelData, 'state');
            $timestampField = match ($returnState) {
                ReturnDeliveryNoteStateEnum::CANCELLED => 'cancelled_at',
                ReturnDeliveryNoteStateEnum::RETURNING => 'returning_at',
                ReturnDeliveryNoteStateEnum::RETURNED => 'returned_at',
                ReturnDeliveryNoteStateEnum::DONE => 'done_at',
                default => null,
            };

            if ($timestampField) {
                data_set($modelData, $timestampField, now());
            }

            if ($returnState == ReturnDeliveryNoteStateEnum::RECEIVED) {
                foreach ($returnDeliveryNote->returnDeliveryNoteItem as $returnedItem) {
                    UpdateReturnDeliveryNoteItem::make()->action($returnedItem, [
                        'state'       => ReturnDeliveryNoteItemStateEnum::UNASSIGNED,
                        'handled_at'  => null,
                    ]);
                }
            }
        }

        $returnDeliveryNote->update($modelData);

        return $returnDeliveryNote;
    }

    public function rules(): array
    {
        if (!$this->asAction) {
            return [
                'handler_user_id' => ['bail', 'required', 'integer', 'min:1', 'max:32767', Rule::exists('users', 'id')->where('group_id', $this->organisation->group_id)->where('status', true)],
            ];
        }

        return [
            'handler_user_id' => ['sometimes', 'nullable'],
            'reference'       => ['sometimes', 'string'],
            'returning_at'    => ['sometimes', 'nullable'],
            'received_at'     => ['sometimes', 'nullable', 'date'],
            'refund_id'       => ['sometimes', 'nullable', 'exists:invoices,id'],
            'replacement_id'  => ['sometimes', 'nullable', 'exists:delivery_notes,id'],
            'state'           => ['sometimes', Rule::enum(ReturnDeliveryNoteStateEnum::class)],
        ];
    }

    public function action(ReturnDeliveryNote $returnDeliveryNote, array $modelData): ReturnDeliveryNote
    {
        $this->asAction = true;
        $this->initialisationFromWarehouse($returnDeliveryNote->warehouse, $modelData);

        return $this->handle($returnDeliveryNote, $this->validatedData);
    }

    public function asController(ReturnDeliveryNote $returnDeliveryNote, ActionRequest $request): ReturnDeliveryNote
    {
        $this->initialisationFromWarehouse($returnDeliveryNote->warehouse, $request);

        return $this->handle($returnDeliveryNote, $this->validatedData ?? []);
    }

}
