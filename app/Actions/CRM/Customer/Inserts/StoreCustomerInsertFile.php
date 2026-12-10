<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Actions\Helpers\Media\StoreMediaFromFile;
use App\Actions\OrgAction;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\CRM\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\ActionRequest;

class StoreCustomerInsertFile extends OrgAction
{
    use WithCustomerInsertFiles;

    /**
     * Adds a file to the customer's library. The first file of an insert becomes its default,
     * so the warehouse prints it without anyone choosing it on each order.
     *
     * @param array{leaflet_id: int, file: UploadedFile, name?: string|null} $modelData
     */
    public function handle(Customer $customer, array $modelData): ModelHasLeaflet
    {
        return DB::transaction(function () use ($customer, $modelData) {
            $leaflet = $this->leafletOfShop((int) Arr::get($modelData, 'leaflet_id'));

            /** @var UploadedFile $file */
            $file = Arr::get($modelData, 'file');

            $media = StoreMediaFromFile::run(
                $customer,
                [
                    'path'         => $file->getPathName(),
                    'originalName' => Arr::get($modelData, 'name') ?: $file->getClientOriginalName(),
                    'extension'    => $file->getClientOriginalExtension(),
                    'checksum'     => md5_file($file->getPathName()),
                ],
                'leaflets',
                'leaflet'
            );

            $customerLeaflet = ModelHasLeaflet::create([
                'group_id'        => $customer->group_id,
                'organisation_id' => $customer->organisation_id,
                'shop_id'         => $customer->shop_id,
                'model_type'      => 'Customer',
                'model_id'        => $customer->id,
                'leaflet_id'      => $leaflet->id,
                'packaging_id'    => null,
                'type'            => $leaflet->type,
                'name'            => $leaflet->name,
                'media_id'        => $media->id,
                'state'           => LeafletStateEnum::INACTIVE,
            ]);

            $hasDefault = ModelHasLeaflet::where('model_type', 'Customer')
                ->where('model_id', $customer->id)
                ->where('shop_id', $customer->shop_id)
                ->where('leaflet_id', $leaflet->id)
                ->whereNotNull('packaging_id')
                ->whereNotNull('media_id')
                ->exists();

            if (!$hasDefault) {
                SetDefaultCustomerInsertFile::make()->action($customer, $customerLeaflet);
            }

            $this->syncOpenDeliveryNotes($customer);

            return $customerLeaflet;
        });
    }

    public function rules(): array
    {
        return [
            'leaflet_id' => ['required', ...$this->printableLeafletRules()],
            'file'       => ['required', ...$this->insertFileRules()],
            'name'       => ['sometimes', 'nullable', 'string', 'max:250'],
        ];
    }

    public function action(Customer $customer, array $modelData): ModelHasLeaflet
    {
        $this->asAction = true;
        $this->initialisationFromShop($customer->shop, $modelData);

        return $this->handle($customer, $this->validatedData);
    }

    public function asController(Customer $customer, ActionRequest $request): ModelHasLeaflet
    {
        $this->initialisationFromShop($customer->shop, $request);

        return $this->handle($customer, $this->validatedData);
    }

    public function htmlResponse(): RedirectResponse
    {
        return back();
    }

    /**
     * @return array{id: int}
     */
    public function jsonResponse(ModelHasLeaflet $customerLeaflet): array
    {
        return ['id' => $customerLeaflet->id];
    }
}
