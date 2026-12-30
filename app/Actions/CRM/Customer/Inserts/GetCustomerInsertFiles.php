<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer\Inserts;

use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Leaflet\LeafletTypeEnum;
use App\Models\Billables\Leaflet;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\CRM\Customer;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCustomerInsertFiles
{
    use AsObject;

    /**
     * @return array<int, array{id: int, label: string, files: array<int, array{id: int, media_id: int, name: string, mime_type: string|null, uploaded_at: string|null, can_be_picked: bool, is_default: bool, download_route: array{name: string, parameters: array<string, int>}}>}>
     */
    public function handle(Customer $customer): array
    {
        $rowsByLeaflet = ModelHasLeaflet::where('model_type', 'Customer')
            ->where('model_id', $customer->id)
            ->where('shop_id', $customer->shop_id)
            ->whereNotNull('leaflet_id')
            ->whereNotNull('media_id')
            ->with('media')
            ->orderBy('id')
            ->get()
            ->groupBy('leaflet_id');

        return Leaflet::where('shop_id', $customer->shop_id)
            ->where('type', '!=', LeafletTypeEnum::PERSONALISED_MESSAGE)
            ->where(fn ($query) => $query->where('state', LeafletStateEnum::ACTIVE)->orWhereIn('id', $rowsByLeaflet->keys()))
            ->orderBy('name')
            ->get()
            ->map(fn (Leaflet $leaflet) => [
                'id'    => $leaflet->id,
                'label' => $leaflet->name,
                'files' => $this->files($customer, $rowsByLeaflet->get($leaflet->id, collect())),
            ])
            ->values()
            ->all();
    }

    /**
     * Only a library copy can be picked on an order: a row tied to a box has its file replaced in
     * place when the customer or staff change that box's default, and the order would follow it.
     *
     * @param Collection<int, ModelHasLeaflet> $rows
     *
     * @return array<int, array{id: int, media_id: int, name: string, mime_type: string|null, uploaded_at: string|null, can_be_picked: bool, is_default: bool, download_route: array{name: string, parameters: array<string, int>}}>
     */
    private function files(Customer $customer, Collection $rows): array
    {
        return $rows->groupBy('media_id')
            ->map(function (Collection $sameFile) use ($customer) {
                /** @var ModelHasLeaflet $row */
                $row   = $sameFile->firstWhere('packaging_id', null) ?? $sameFile->first();
                $media = $row->media;

                return [
                    'id'             => $row->id,
                    'media_id'       => $row->media_id,
                    'name'           => $media?->name ?? $row->name,
                    'mime_type'      => $media?->mime_type,
                    'uploaded_at'    => $media?->created_at?->format('d/m/Y'),
                    'can_be_picked'  => $row->packaging_id === null,
                    'is_default'     => $sameFile->whereNotNull('packaging_id')->isNotEmpty(),
                    'download_route' => [
                        'name'       => 'grp.models.customer.insert_file.download',
                        'parameters' => ['customer' => $customer->id, 'customerLeaflet' => $row->id],
                    ],
                ];
            })
            ->sortByDesc('is_default')
            ->values()
            ->all();
    }
}
