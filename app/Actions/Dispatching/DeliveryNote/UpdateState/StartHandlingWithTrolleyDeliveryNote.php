<?php

/*
 * Author: Vika Aqordi
 * Created on 30-01-2026-15h-33m
 * Github: https://github.com/aqordeon
 * Copyright: 2026
*/

namespace App\Actions\Dispatching\DeliveryNote\UpdateState;

use App\Actions\Dispatching\DeliveryNote\WithDeliveryNoteWorkAuthorisation;
use App\Actions\Dispatching\Trolley\AttachTrolleyToDeliveryNote;
use App\Actions\OrgAction;
use App\Models\Dispatching\DeliveryNote;
use App\Models\Dispatching\Trolley;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class StartHandlingWithTrolleyDeliveryNote extends OrgAction
{
    use WithDeliveryNoteWorkAuthorisation;
    public function handle(DeliveryNote $deliveryNote, User $user, array $modelData): DeliveryNote
    {
        $trolley = null;
        if (Arr::has($modelData, 'trolley') && $modelData['trolley']) {
            $trolley = Trolley::find($modelData['trolley']);
        }

        DB::transaction(function () use ($trolley, $deliveryNote, $user) {
            if ($trolley) {
                AttachTrolleyToDeliveryNote::run($trolley, $deliveryNote);
            }
            StartHandlingDeliveryNote::run($deliveryNote, $user);
        });

        return $deliveryNote;
    }


    public function rules(): array
    {
        return [
            'trolley' => [
                'nullable',
                'integer',
                Rule::exists('trolleys', 'id')->where('organisation_id', $this->organisation->id)->whereNull('picking_session_id')
            ],
        ];
    }

    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): void
    {
        $this->initialisationFromDeliveryNote($deliveryNote, $request);
        $this->handle($deliveryNote, $request->user(), $this->validatedData);
    }


}
