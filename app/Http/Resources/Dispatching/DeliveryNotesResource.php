<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 22 Feb 2023 22:40:34 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Http\Resources\Dispatching;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @property string $slug
 * @property string $code
 * @property mixed $created_at
 * @property mixed $updated_at
 * @property string $name
 * @property mixed $state
 * @property string $shop_slug
 * @property string $date
 * @property string $reference
 * @property mixed $id
 * @property mixed $weight
 * @property mixed $customer_slug
 * @property mixed $customer_name
 * @property mixed $number_items
 * @property mixed $organisation_name
 * @property mixed $organisation_slug
 * @property string $shop_organisation_slug
 * @property mixed $shop_name
 * @property mixed $type
 * @property mixed $estimated_weight
 * @property mixed $effective_weight
 * @property mixed $picking_sessions_count
 * @property mixed $picking_session_ids
 * @method array trolleysInUseForDisplay()
 * @property mixed $waiting_warehouse_count
 * @property mixed $waiting_crm_count
 * @property mixed $is_premium_dispatch
 * @property mixed $has_extra_packing
 * @property mixed $has_gift_message
 * @property mixed $customer_notes
 * @property mixed $private_warehouse_note
 * @property mixed $public_notes
 * @property mixed $shipping_notes
 * @property mixed $shipping_data
 * @property mixed $in_warehouse_at
 * @property mixed $data
 * @property mixed $country_name
 * @property mixed $country_code
 * @property mixed $skus
 * @property mixed $batch_code
 * @property mixed $batch_code_sku
 * @property mixed $org_stock_slug
 * @property mixed $batch_code_expiry_date
 * @property mixed $is_customer_vip
 */
class DeliveryNotesResource extends JsonResource
{
    public static $wrap = null;

    private function getWeightBracketLabel(int $grams): string
    {
        return match (true) {
            $grams <= 1000  => __('Up to 1 kg'),
            $grams <= 3000  => __('1 - 3 kg'),
            $grams <= 6000  => __('3 - 6 kg'),
            $grams <= 10000 => __('6 - 10 kg'),
            $grams <= 20000 => __('10 - 20 kg'),
            $grams <= 31000 => __('20 - 31 kg'),
            default         => __('Over 31 kg'),
        };
    }

    public function toArray($request): array
    {
        if ($this->estimated_weight < 1000) {
            $weight = $this->estimated_weight.' g';
        } elseif ($this->estimated_weight < 10000) {
            $weight = round($this->estimated_weight / 1000, 1).' Kg';
        } else {
            $weight = round($this->estimated_weight / 1000).' Kg';
        }

        $totalParcels = is_array($this->parcels) ? count($this->parcels) : 0;

        return [
            'id'                          => $this->id,
            'slug'                        => $this->slug,
            'reference'                   => $this->reference,
            'batch_code'                  => $this->batch_code,
            'batch_code_sku'              => $this->batch_code_sku,
            'org_stock_slug'              => $this->org_stock_slug,
            'org_stock_route'             => $this->org_stock_slug ? [
                'name'       => 'grp.org.warehouses.show.inventory.org_stocks.current_org_stocks.show',
                'parameters' => [
                    $request->route('organisation')?->slug,
                    $request->route('warehouse')?->slug,
                    $this->org_stock_slug,
                ],
            ] : null,
            'skus'                        => $this->skus,
            'parcels'                     => $totalParcels,
            'batch_code_expiry_date'      => $this->batch_code_expiry_date,
            'date'                        => $this->date,
            'last_modified_date'          => $this->last_modified_date,
            'state'                       => $this->state,
            'state_icon'                  => $this->state->stateIcon()[$this->state->value],
            'type'                        => $this->type,
            'weight'                      => $this->weight / 1000,
            'estimated_weight'            => $this->estimated_weight / 1000,
            'effective_weight'            => $weight,
            'created_at'                  => $this->created_at,
            'updated_at'                  => $this->updated_at,
            'shop_slug'                   => $this->shop_slug,
            'customer_slug'               => $this->customer_slug,
            'customer_name'               => $this->customer_name,
            'customer_phone'              => $this->customer_phone,
            'number_items'                => $this->number_items,
            'organisation_name'           => $this->organisation_name,
            'organisation_slug'           => $this->organisation_slug,
            'shop_organisation_slug'      => $this->shop_organisation_slug,
            'shop_name'                   => $this->shop_name,
            'is_premium_dispatch'         => $this->is_premium_dispatch,
            'is_export'                   => (bool) $this->is_export,
            'handled_in_aurora'           => (bool)$this->handled_in_aurora,
            'is_customer_vip'             => $this->is_customer_vip,
            'has_extra_packing'           => $this->has_extra_packing,
            'has_gift_message'            => $this->has_gift_message,
            'picking_sessions_count'      => $this->picking_sessions_count,
            'picking_session_ids'         => $this->picking_session_ids,
            'waiting_warehouse_count'     => (int) $this->waiting_warehouse_count,
            'ready_to_pick_count'         => (int) ($this->ready_to_pick_count ?? 0),
            'items_count'                 => (int) ($this->items_count ?? 0),
            'waiting_crm_count'           => (int) $this->waiting_crm_count,
            'customer_notes'              => $this->customer_notes,
            'private_warehouse_note'      => $this->private_warehouse_note,
            'public_notes'                => $this->public_notes,
            'shipping_notes'              => $this->shipping_notes,
            'shipping_data'               => $this->shipping_data,
            'trolleys'                    => $this->trolleysInUseForDisplay() ?: null,
            'picked_bays'                => Arr::get($this->data, 'picked_bays'),
            'picker'                      => Arr::get($this->data, 'picker'),
            'packer'                      => Arr::get($this->data, 'packer'),
            'country'                     => $this->country_name ? [
                'name' => $this->country_name,
                'code' => $this->country_code,
            ] : null,
            'weight_bracket'              => $this->effective_weight ? $this->getWeightBracketLabel((int) $this->effective_weight) : null,
            'number_of_days_in_warehouse' => round(\Carbon\Carbon::parse($this->in_warehouse_at)->diffInDays(now())),
            'employee_pick_route'         => [
                'name'       => 'grp.models.delivery_note.employee.pick',
                'parameters' => [
                    'deliveryNote' => $this->id
                ],
                'method'     => 'patch'
            ],
            'is_collection'               => (bool) $this->collection_address_id,
        ];
    }
}
