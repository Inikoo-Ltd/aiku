<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Actions\OrgAction;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Packaging\PackagingStateEnum;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\Billables\Packaging;
use App\Models\CRM\Customer;
use App\Models\CRM\CustomerHasPackaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;

class SetDefaultCustomerInsertFile extends OrgAction
{
    use WithCustomerInsertFiles;

    /**
     * The default file is the one every new order prints. The file it replaces stays in the
     * customer's library, so staff can switch back or pick it on one order.
     */
    public function handle(Customer $customer, ModelHasLeaflet $customerLeaflet): ModelHasLeaflet
    {
        return DB::transaction(function () use ($customer, $customerLeaflet) {
            $defaultRows = ModelHasLeaflet::where('model_type', 'Customer')
                ->where('model_id', $customer->id)
                ->where('shop_id', $customer->shop_id)
                ->where('leaflet_id', $customerLeaflet->leaflet_id)
                ->whereNotNull('packaging_id')
                ->get();

            if ($defaultRows->isEmpty()) {
                $defaultRows = $this->createDefaultRows($customer, $customerLeaflet);
            }

            $replacedMediaIds = $defaultRows->pluck('media_id')->filter()->unique()
                ->reject(fn (int $mediaId) => $mediaId === $customerLeaflet->media_id);

            ModelHasLeaflet::whereIn('id', $defaultRows->pluck('id'))->update(['media_id' => $customerLeaflet->media_id]);

            foreach ($replacedMediaIds as $mediaId) {
                $this->keepInLibrary($customerLeaflet, $mediaId);
            }

            $this->syncOpenDeliveryNotes($customer);

            return $customerLeaflet->refresh();
        });
    }

    /**
     * @return Collection<int, ModelHasLeaflet>
     */
    private function createDefaultRows(Customer $customer, ModelHasLeaflet $customerLeaflet): Collection
    {
        $familyCode = $this->customerFamilyCode($customer);

        if (!$familyCode) {
            throw ValidationException::withMessages([
                'file' => __('Choose the packaging for this customer before setting a default insert.'),
            ]);
        }

        return Packaging::where('shop_id', $customer->shop_id)
            ->where('family_code', $familyCode)
            ->where('state', PackagingStateEnum::ACTIVE)
            ->pluck('id')
            ->map(fn (int $packagingId) => ModelHasLeaflet::create([
                'group_id'        => $customer->group_id,
                'organisation_id' => $customer->organisation_id,
                'shop_id'         => $customer->shop_id,
                'model_type'      => 'Customer',
                'model_id'        => $customer->id,
                'leaflet_id'      => $customerLeaflet->leaflet_id,
                'packaging_id'    => $packagingId,
                'type'            => $customerLeaflet->type,
                'name'            => $customerLeaflet->name,
                'media_id'        => $customerLeaflet->media_id,
                'state'           => LeafletStateEnum::INACTIVE,
            ]));
    }

    private function customerFamilyCode(Customer $customer): ?string
    {
        $preferred = CustomerHasPackaging::where('customer_id', $customer->id)
            ->whereHas('packaging', fn ($query) => $query->where('shop_id', $customer->shop_id)->where('state', PackagingStateEnum::ACTIVE))
            ->with('packaging')
            ->get()
            ->sortBy(fn (CustomerHasPackaging $row) => (float) $row->packaging?->price)
            ->first()
            ?->packaging
            ?->family_code;

        return $preferred ?? $customer->shop->defaultPackaging()?->family_code;
    }

    private function keepInLibrary(ModelHasLeaflet $customerLeaflet, int $mediaId): void
    {
        $alreadyKept = ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $customerLeaflet->model_id)
            ->where('shop_id', $customerLeaflet->shop_id)
            ->where('leaflet_id', $customerLeaflet->leaflet_id)
            ->where('media_id', $mediaId)
            ->exists();

        if ($alreadyKept) {
            return;
        }

        ModelHasLeaflet::create([
            'group_id'        => $customerLeaflet->group_id,
            'organisation_id' => $customerLeaflet->organisation_id,
            'shop_id'         => $customerLeaflet->shop_id,
            'model_type'      => 'Customer',
            'model_id'        => $customerLeaflet->model_id,
            'leaflet_id'      => $customerLeaflet->leaflet_id,
            'packaging_id'    => null,
            'type'            => $customerLeaflet->type,
            'name'            => $customerLeaflet->name,
            'media_id'        => $mediaId,
            'state'           => LeafletStateEnum::INACTIVE,
        ]);
    }

    public function action(Customer $customer, ModelHasLeaflet $customerLeaflet): ModelHasLeaflet
    {
        $this->asAction = true;
        $this->initialisationFromShop($customer->shop, []);
        $this->ensureFileOfCustomer($customer, $customerLeaflet);

        return $this->handle($customer, $customerLeaflet);
    }

    public function asController(Customer $customer, ModelHasLeaflet $customerLeaflet, ActionRequest $request): ModelHasLeaflet
    {
        $this->initialisationFromShop($customer->shop, $request);
        $this->ensureFileOfCustomer($customer, $customerLeaflet);

        return $this->handle($customer, $customerLeaflet);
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
