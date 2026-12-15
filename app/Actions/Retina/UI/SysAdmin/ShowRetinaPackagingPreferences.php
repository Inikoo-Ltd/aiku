<?php

/*
 * Author: Andi Ferdiawan
 * Created: Thu, 09 Jul 2026 10:30:00 Central Indonesia Time, Bali, Indonesia
 * Copyright (c) 2026, Inikoo Ltd
 */

namespace App\Actions\Retina\UI\SysAdmin;

use App\Actions\RetinaAction;
use App\Actions\Traits\WithPackagingFamily;
use App\Enums\Catalogue\Leaflet\LeafletStateEnum;
use App\Enums\Catalogue\Packaging\PackagingStateEnum;
use App\Http\Resources\Helpers\ImageResource;
use App\Models\Billables\Leaflet;
use App\Models\Billables\ModelHasLeaflet;
use App\Models\Billables\Packaging;
use App\Models\CRM\CustomerHasPackaging;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;

class ShowRetinaPackagingPreferences extends RetinaAction
{
    use WithPackagingFamily;

    public function authorize(ActionRequest $request): bool
    {
        return $request->user()->is_root
            && $request->user()->customer?->shop?->hasPackagingAndInserts();
    }

    public function asController(ActionRequest $request): Response
    {
        $this->initialisation($request);

        return $this->handle($request);
    }

    public function handle(ActionRequest $request): Response
    {
        $title = __('Packaging preferences');

        return Inertia::render(
            'SysAdmin/RetinaPackagingPreferences',
            [
                'breadcrumbs' => $this->getBreadcrumbs(),
                'title'       => $title,
                'pageHead'    => [
                    'title' => $title,
                    'icon'  => [
                        'icon'  => ['fal', 'fa-gift'],
                        'title' => $title
                    ],
                ],
                'packagingOptions'    => $this->getPackagingOptions(),
                'leafletOptions'      => $this->getLeafletOptions(),
                'selectedFamilyCode'  => $this->getSelectedFamilyCode(),
                'personalisedMessage' => $this->getPersonalisedMessage(),
                'offersPersonalisedMessage' => $this->shop->offersPersonalisedMessage(),
                'selectedLeafletIds'  => $this->getSelectedLeafletIds(),
                'customerLeaflets'    => $this->getCustomerLeaflets(),
                'currencyCode'        => $this->shop->currency->code,
                'updateRoute'         => [
                    'name' => 'retina.sysadmin.packaging-preferences.update',
                ],
                'uploadRoute'         => [
                    'name' => 'retina.sysadmin.packaging-preferences.leaflet.upload',
                ],
                'leafletUpdateRoute'  => [
                    'name' => 'retina.sysadmin.packaging-preferences.leaflet.update',
                ],
                'leafletDeleteRoute'  => [
                    'name' => 'retina.sysadmin.packaging-preferences.leaflet.delete',
                ],
                'leafletDownloadRoute' => [
                    'name' => 'retina.sysadmin.packaging-preferences.leaflet.download',
                ],
            ]
        );
    }

    private function getPackagingOptions(): array
    {
        return Packaging::where('shop_id', $this->shop->id)
            ->where('state', PackagingStateEnum::ACTIVE)
            ->with(['image', 'orgStock'])
            ->orderBy('position')
            ->orderBy('price')
            ->get()
            ->groupBy('family_code')
            ->map(function (Collection $packagings, string $familyCode) {
                $image = $packagings->first(fn (Packaging $packaging) => $packaging->image)?->image;

                return [
                    'family_code' => $familyCode,
                    'type'        => $packagings->first()->type->value,
                    'label'       => $this->packagingFamilyLabel($packagings),
                    'sizes'       => $this->packagingSizesLabel($packagings),
                    'price_min'   => (float) $packagings->min('price'),
                    'price_max'   => (float) $packagings->max('price'),
                    'image'       => $image ? ImageResource::make($image)->resolve() : null,
                    'in_stock'    => $this->packagingFamilyInStock($packagings),
                ];
            })
            ->sortBy('price_min')
            ->values()
            ->all();
    }

    /** @return array<int, array{id: int, label: string, type: string, type_label: string, price: float, family_codes: array<int, string>}> */
    private function getLeafletOptions(): array
    {
        return Leaflet::where('shop_id', $this->shop->id)
            ->where('state', LeafletStateEnum::ACTIVE)
            ->orderBy('price')
            ->orderBy('name')
            ->get()
            ->map(fn (Leaflet $leaflet) => [
                'id'           => $leaflet->id,
                'label'        => $leaflet->name,
                'type'         => $leaflet->type->value,
                'type_label'   => $leaflet->type->labels()[$leaflet->type->value],
                'price'        => (float) $leaflet->price,
                'family_codes' => $leaflet->family_codes ?? [],
            ])->all();
    }

    private function customerPackagingQuery(): Builder
    {
        return CustomerHasPackaging::where('customer_id', $this->customer->id)
            ->whereHas('packaging', fn (Builder $query) => $query->where('shop_id', $this->shop->id));
    }

    private function getSelectedFamilyCode(): ?string
    {
        return $this->customerPackagingQuery()
            ->whereHas('packaging', fn (Builder $query) => $query->where('state', PackagingStateEnum::ACTIVE))
            ->with('packaging')
            ->first()
            ?->packaging
            ?->family_code;
    }

    private function getPersonalisedMessage(): ?string
    {
        return $this->customerPackagingQuery()->first()?->personalised_message;
    }

    private function customerLeafletQuery(): Builder
    {
        return ModelHasLeaflet::where('shop_id', $this->shop->id)
            ->where('model_type', 'Customer')
            ->where('model_id', $this->customer->id)
            ->whereNotNull('packaging_id');
    }

    /** @return array<int, int> */
    private function getSelectedLeafletIds(): array
    {
        return $this->customerLeafletQuery()
            ->where('state', LeafletStateEnum::ACTIVE)
            ->pluck('leaflet_id')
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<int, array{id: int, leaflet_id: int, family_code: string|null, name: string, mime_type: string|null, type_label: string, size: string|null, uploaded_at: string|null, state: string, state_label: string}> */
    private function getCustomerLeaflets(): array
    {
        return $this->customerLeafletQuery()
            ->whereNotNull('media_id')
            ->with(['media', 'packaging'])
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (ModelHasLeaflet $customerLeaflet) => [
                'id'          => $customerLeaflet->id,
                'leaflet_id'  => $customerLeaflet->leaflet_id,
                'family_code' => $customerLeaflet->packaging?->family_code,
                'name'        => $customerLeaflet->media?->name ?? $customerLeaflet->name,
                'mime_type'   => $customerLeaflet->media?->mime_type,
                'type_label'  => $customerLeaflet->type->labels()[$customerLeaflet->type->value],
                'size'        => $customerLeaflet->media
                    ? round($customerLeaflet->media->size / 1048576, 1).' MB'
                    : null,
                'uploaded_at' => $customerLeaflet->updated_at?->format('d/m/Y'),
                'state'       => $customerLeaflet->state->value,
                'state_label' => $customerLeaflet->state->labels()[$customerLeaflet->state->value],
            ])
            ->unique(fn (array $row) => $row['leaflet_id'].'|'.$row['family_code'])
            ->values()
            ->all();
    }

    public function getBreadcrumbs(): array
    {
        return
            array_merge(
                ShowRetinaSysAdminDashboard::make()->getBreadcrumbs(),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name' => 'retina.sysadmin.packaging-preferences.show'
                            ],
                            'label' => __('Packaging preferences'),
                        ]
                    ]
                ]
            );
    }
}
