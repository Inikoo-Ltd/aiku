<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 16 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Ordering;

use App\Actions\GoodsIn\ReturnDeliveryNote\StoreCustomerReturnDeliveryNotes;
use App\Actions\RetinaAction;
use App\Models\Ordering\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\ActionRequest;

class StoreRetinaCustomerReturn extends RetinaAction
{
    /**
     * @throws \Throwable
     */
    public function handle(Order $order, array $modelData): Collection
    {
        return StoreCustomerReturnDeliveryNotes::make()->action($order, $modelData);
    }

    public function authorize(ActionRequest $request): bool
    {
        return $this->customer && $request->route('order')->customer_id == $this->customer->id;
    }

    public function rules(): array
    {
        return [
            'quantities'   => ['required', 'array', 'min:1'],
            'quantities.*' => ['integer', 'min:0', 'max:1000000'],
            'reason'       => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    public function getValidationMessages(): array
    {
        return [
            'reason.required' => __('Tell us why you are returning these products.'),
            'reason.min'      => __('Tell us why you are returning these products.'),
        ];
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array<int, string>
     */
    public function jsonResponse(Collection $returns): array
    {
        return $returns->pluck('reference')->all();
    }

    /**
     * @throws \Throwable
     */
    public function asController(Order $order, ActionRequest $request): Collection
    {
        $this->initialisation($request);

        return $this->handle($order, $this->validatedData);
    }
}
