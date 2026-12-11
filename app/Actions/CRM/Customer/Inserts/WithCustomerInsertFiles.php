<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Actions\Dispatching\DeliveryNoteLeaflet\SyncDeliveryNoteLeafletsFromOrder;
use App\Actions\Ordering\Order\UpdateOrderInserts;
use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Models\Billables\Leaflet;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\CRM\Customer;
use App\Models\Ordering\Order;
use App\Rules\ImagePageSize;
use App\Rules\PdfPageSize;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

trait WithCustomerInsertFiles
{
    public function authorize(ActionRequest $request): bool
    {
        if ($this->asAction) {
            return true;
        }

        if (!$this->shop->hasPackagingAndInserts()) {
            return false;
        }

        return $request->user()->authTo([
            "crm.{$this->shop->id}.edit",
            "orders.{$this->shop->id}.edit",
        ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function insertFileRules(): array
    {
        return [
            'file',
            'mimes:pdf,jpg,jpeg,png',
            'max:20480',
            new PdfPageSize(105, 148, 'A6'),
            new ImagePageSize(105, 148, 'A6'),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function printableLeafletRules(): array
    {
        return [
            'integer',
            Rule::exists('leaflets', 'id')
                ->where('shop_id', $this->shop->id)
                ->whereNot('type', LeafletTypeEnum::PERSONALISED_MESSAGE->value),
        ];
    }

    protected function ensureFileOfCustomer(Customer $customer, ModelHasLeaflet $customerLeaflet): void
    {
        abort_unless(
            $customerLeaflet->model_type === 'Customer'
                && $customerLeaflet->model_id === $customer->id
                && $customerLeaflet->shop_id === $customer->shop_id
                && $customerLeaflet->leaflet_id !== null
                && $customerLeaflet->media_id !== null,
            404
        );
    }

    /**
     * A file shows once in the library, but the customer's default copy of it sits on one row per
     * packaging size, and an extra copy on a row without packaging. Changing the file changes all
     * of them together.
     *
     * @return Collection<int, ModelHasLeaflet>
     */
    protected function rowsSharingFile(ModelHasLeaflet $customerLeaflet): Collection
    {
        return ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $customerLeaflet->model_id)
            ->where('shop_id', $customerLeaflet->shop_id)
            ->where('leaflet_id', $customerLeaflet->leaflet_id)
            ->where('media_id', $customerLeaflet->media_id)
            ->get();
    }

    /**
     * Delivery notes copy the insert files when they are made; a file added, swapped or removed
     * on the customer has to reach the notes still waiting to be printed. An order whose insert
     * is already printed keeps it.
     */
    protected function syncOpenDeliveryNotes(Customer $customer): void
    {
        $orders = Order::where('customer_id', $customer->id)
            ->whereIn('state', UpdateOrderInserts::EDITABLE_STATES)
            ->whereHas('deliveryNotes')
            ->get();

        foreach ($orders as $order) {
            try {
                SyncDeliveryNoteLeafletsFromOrder::run($order);
            } catch (ValidationException) {
                continue;
            }
        }
    }

    protected function leafletOfShop(int $leafletId): Leaflet
    {
        return Leaflet::where('shop_id', $this->shop->id)->findOrFail($leafletId);
    }
}
