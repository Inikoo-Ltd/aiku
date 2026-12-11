<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Actions\OrgAction;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\CRM\Customer;
use Illuminate\Support\Facades\Storage;
use Lorisleiva\Actions\ActionRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadCustomerInsertFile extends OrgAction
{
    public function handle(ModelHasLeaflet $customerLeaflet): StreamedResponse
    {
        $media     = $customerLeaflet->media;
        $extension = pathinfo($media->file_name, PATHINFO_EXTENSION);

        return Storage::disk($media->disk)->download(
            $media->getPathRelativeToRoot(),
            str_ends_with(strtolower($media->name), '.'.strtolower($extension)) ? $media->name : "{$media->name}.{$extension}"
        );
    }

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->authTo([
            "crm.{$this->shop->id}.view",
            "orders.{$this->shop->id}.view",
            "orders.{$this->shop->id}.edit",
        ]);
    }

    public function asController(Customer $customer, ModelHasLeaflet $customerLeaflet, ActionRequest $request): StreamedResponse
    {
        $this->initialisationFromShop($customer->shop, $request);

        abort_unless(
            $customerLeaflet->model_type === 'Customer'
                && $customerLeaflet->model_id === $customer->id
                && $customerLeaflet->media_id !== null,
            404
        );

        return $this->handle($customerLeaflet);
    }
}
