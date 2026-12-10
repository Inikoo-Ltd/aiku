<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Ordering\Order;

use App\Actions\Dispatching\DeliveryNoteLeaflet\SyncDeliveryNoteLeafletsFromOrder;
use App\Actions\OrgAction;
use App\Actions\Traits\Authorisations\Ordering\WithOrderingEditAuthorisation;
use App\Enums\Ordering\Order\OrderStateEnum;
use App\Models\Ordering\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Lorisleiva\Actions\ActionRequest;

class UpdateOrderInserts extends OrgAction
{
    use WithOrderingEditAuthorisation;

    public const array EDITABLE_STATES = [
        OrderStateEnum::CREATING,
        OrderStateEnum::SUBMITTED,
        OrderStateEnum::IN_WAREHOUSE,
        OrderStateEnum::HANDLING,
        OrderStateEnum::HANDLING_BLOCKED,
        OrderStateEnum::PICKED,
        OrderStateEnum::PACKING,
    ];

    private Order $order;

    /**
     * Customer services set the inserts of an order for customers who send their flyer late or
     * never do it themselves. Once the order is in the warehouse the packaging is the
     * warehouse's call (on the delivery note); the inserts and their files can still change
     * until they are printed.
     */
    public function handle(Order $order, array $modelData): Order
    {
        return DB::transaction(function () use ($order, $modelData) {
            if (!array_key_exists('packaging_id', $modelData) || !$this->canChangePackaging($order)) {
                $modelData['packaging_id'] = $order->packaging_id;
            }

            UpdateOrderPackaging::make()->action($order, $modelData);

            $order->refresh();

            SyncDeliveryNoteLeafletsFromOrder::run($order);
            CalculateOrderTotalAmounts::run($order);

            return $order;
        });
    }

    public static function canChangePackaging(Order $order): bool
    {
        return in_array($order->state, [OrderStateEnum::CREATING, OrderStateEnum::SUBMITTED], true)
            && !$order->deliveryNotes()->exists();
    }

    public static function canEditInserts(Order $order): bool
    {
        return in_array($order->state, self::EDITABLE_STATES, true);
    }

    public function rules(): array
    {
        return [
            'packaging_id'         => ['sometimes', 'nullable', 'integer'],
            'leaflet_ids'          => ['present', 'array'],
            'leaflet_ids.*'        => ['integer'],
            'insert_files'         => ['sometimes', 'array'],
            'insert_files.*'       => ['nullable', 'integer'],
            'personalised_message' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    public function afterValidator(Validator $validator): void
    {
        if (!$this->order->shop->hasPackagingAndInserts()) {
            $validator->errors()->add('leaflet_ids', __('Packaging & inserts is not enabled for this shop.'));
        } elseif (!self::canEditInserts($this->order)) {
            $validator->errors()->add('leaflet_ids', __('The inserts can no longer be changed: the order is already packed.'));
        }
    }

    public function action(Order $order, array $modelData): Order
    {
        $this->asAction = true;
        $this->order    = $order;
        $this->initialisationFromShop($order->shop, $modelData);

        return $this->handle($order, $this->validatedData);
    }

    public function asController(Order $order, ActionRequest $request): Order
    {
        $this->order = $order;
        $this->initialisationFromShop($order->shop, $request);

        return $this->handle($order, Arr::only($this->validatedData, ['packaging_id', 'leaflet_ids', 'insert_files', 'personalised_message']));
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int}
     */
    public function jsonResponse(Order $order): array
    {
        return ['id' => $order->id];
    }
}
