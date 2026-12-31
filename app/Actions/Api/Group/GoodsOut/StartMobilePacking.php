<?php

/*
 * Author Louis Perez
 * Created on 13-11-2026-14h-45m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Api\Group\GoodsOut;

use App\Actions\Dispatching\DeliveryNote\UpdateState\StartPackingDeliveryNote;
use App\Enums\Dispatching\DeliveryNote\DeliveryNoteStateEnum;
use App\Models\Dispatching\DeliveryNote;
use App\Models\SysAdmin\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsController;

class StartMobilePacking
{
    use AsController;
    use WithMobilePickingGuards;

    /**
     * @throws \Throwable
     */
    public function asController(DeliveryNote $deliveryNote, ActionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanWork($deliveryNote, $user);
        $this->ensureState($deliveryNote, [DeliveryNoteStateEnum::PICKED]);

        if ($this->isDropshipping($deliveryNote)) {
            $this->refuseState(__('A dropshipping delivery note is set as packed, not packed at the packing station.'));
        }

        $data = Validator::make($request->all(), [
            'packing_bench_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('packing_benches', 'id')->where('warehouse_id', $deliveryNote->warehouse_id)->where('status', true)->whereNull('deleted_at'),
            ],
        ], ['packing_bench_id.exists' => __('That packing bench is no longer in use. Choose another one.')])->validate();

        $modelData = isset($data['packing_bench_id']) ? ['packing_bench' => (int) $data['packing_bench_id']] : [];

        $this->passingWebRefusals(fn () => StartPackingDeliveryNote::make()->action($deliveryNote, $user, $modelData), 'state');

        return $this->respondWith($deliveryNote, $user, 'done', __('Packing started.'));
    }
}
