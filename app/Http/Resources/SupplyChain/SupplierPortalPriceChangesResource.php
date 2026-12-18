<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 28 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Http\Resources\SupplyChain;

use App\Actions\SupplyChain\SupplierShareLink\UI\IndexSupplierPortalProducts;
use App\Enums\SupplyChain\SupplierProduct\SupplierProductStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionStateEnum;
use App\Enums\SupplyChain\SupplierSubmission\SupplierSubmissionTypeEnum;
use App\Models\SupplyChain\SupplierProduct;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A supplier product with the last price change proposed for it, if any.
 *
 * @mixin SupplierProduct
 */
class SupplierPortalPriceChangesResource extends JsonResource
{
    public function toArray($request): array
    {
        $priceChange = null;
        if ($this->price_change_id) {
            $state    = SupplierSubmissionStateEnum::from($this->price_change_state);
            $data     = json_decode($this->price_change_data, true) ?? [];
            $editable = $state->isEditableBySupplier(SupplierSubmissionTypeEnum::PRICE_CHANGE);

            $priceChange = [
                'id'             => $this->price_change_id,
                'type'           => SupplierSubmissionTypeEnum::PRICE_CHANGE->value,
                'state'          => $state->value,
                'state_label'    => SupplierSubmissionStateEnum::labels()[$state->value],
                'proposed_price' => (float) ($data['proposed_price'] ?? 0),
                'moq'            => isset($data['moq']) ? (int) $data['moq'] : null,
                'effective_from' => $data['effective_from'] ?? null,
                'effective_until' => $data['effective_until'] ?? null,
                'reason'         => $data['reason'] ?? null,
                'feedback'       => $this->price_change_feedback,
                'submitted_at'   => $this->price_change_submitted_at,
                'editable'       => $editable,
                'data'           => $editable ? [...$data, 'supplier_product_id' => $this->id] : null,
            ];
        }

        $status = match (true) {
            in_array($this->state, [SupplierProductStateEnum::DISCONTINUING, SupplierProductStateEnum::DISCONTINUED], true) => 'discontinued',
            !$this->is_available, (bool) $this->is_held_for_preferred => 'on_hold',
            default => 'active',
        };

        $imageOwner = $this->image_id ? $this->resource : $this->tradeUnits->first(fn ($tradeUnit) => $tradeUnit->image_id !== null);

        return [
            'id'           => $this->id,
            'code'         => $this->code,
            'name'         => $this->name,
            'image'        => $imageOwner?->imageSources(160, 160),
            'image_full'   => $imageOwner?->image ? IndexSupplierPortalProducts::make()->fullResolutionUrls($imageOwner->image, $request->route('token')) : null,
            'status'       => $status,
            'status_label' => ['active' => __('Active'), 'on_hold' => __('On hold'), 'discontinued' => __('Discontinued')][$status],
            'cost'         => (float) $this->cost,
            'moq'          => $this->minimum_carton_order ? (int) $this->minimum_carton_order : null,
            'units_per_carton' => $this->units_per_carton ? (int) $this->units_per_carton : null,
            'price_change' => $priceChange,
            'cannot_make_reported_at' => $this->openCannotMakeReport?->submitted_at,
            'cannot_make_withdraw_url' => $this->openCannotMakeReport?->supplier_share_link_id && $request->route('token')
                ? route('grp.supplier_share.submission.withdraw_cannot_make', [$request->route('token'), $this->openCannotMakeReport->id])
                : null,
        ];
    }
}
