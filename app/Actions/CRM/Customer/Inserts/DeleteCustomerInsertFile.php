<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Actions\OrgAction;
use App\Actions\Retina\SysAdmin\WithDisposableLeafletMedia;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\CRM\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class DeleteCustomerInsertFile extends OrgAction
{
    use WithCustomerInsertFiles;
    use WithDisposableLeafletMedia;

    /**
     * Rows that only hold the file in the library go; the customer's default rows stay, empty,
     * because they also carry whether the insert is ticked. Orders that had picked this file
     * fall back to the default.
     */
    public function handle(ModelHasLeaflet $customerLeaflet): void
    {
        DB::transaction(function () use ($customerLeaflet) {
            $rows    = $this->rowsSharingFile($customerLeaflet);
            $mediaId = $customerLeaflet->media_id;

            ModelHasLeaflet::whereIn('id', $rows->whereNull('packaging_id')->pluck('id'))->update(['media_id' => null]);
            ModelHasLeaflet::whereIn('id', $rows->whereNull('packaging_id')->pluck('id'))->delete();
            ModelHasLeaflet::whereIn('id', $rows->whereNotNull('packaging_id')->pluck('id'))->update(['media_id' => null]);

            if ($rows->whereNotNull('packaging_id')->isNotEmpty()) {
                $this->promoteNewestFile($customerLeaflet);
            }

            $this->syncOpenDeliveryNotes(Customer::findOrFail($customerLeaflet->model_id));

            $this->deleteLeafletMediaIfUnused($mediaId);
        });
    }

    private function promoteNewestFile(ModelHasLeaflet $customerLeaflet): void
    {
        $newest = ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $customerLeaflet->model_id)
            ->where('shop_id', $customerLeaflet->shop_id)
            ->where('leaflet_id', $customerLeaflet->leaflet_id)
            ->whereNull('packaging_id')
            ->whereNotNull('media_id')
            ->orderByDesc('id')
            ->first();

        if ($newest) {
            SetDefaultCustomerInsertFile::make()->action(Customer::findOrFail($newest->model_id), $newest);
        }
    }

    public function action(Customer $customer, ModelHasLeaflet $customerLeaflet): void
    {
        $this->asAction = true;
        $this->initialisationFromShop($customer->shop, []);
        $this->ensureFileOfCustomer($customer, $customerLeaflet);

        $this->handle($customerLeaflet);
    }

    public function asController(Customer $customer, ModelHasLeaflet $customerLeaflet, ActionRequest $request): void
    {
        $this->initialisationFromShop($customer->shop, $request);
        $this->ensureFileOfCustomer($customer, $customerLeaflet);

        $this->handle($customerLeaflet);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{deleted: bool}
     */
    public function jsonResponse(): array
    {
        return ['deleted' => true];
    }
}
