<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 21 Dec 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Fulfilment\PalletReturn\UI;

use App\Models\Fulfilment\FulfilmentCustomer;
use Lorisleiva\Actions\Concerns\AsObject;

class GetRetinaDispatchActions
{
    use AsObject;

    public function handle(FulfilmentCustomer $fulfilmentCustomer, bool $showWhenUnavailable): array
    {
        $hasItems   = (bool) $fulfilmentCustomer->number_pallets_with_stored_items_state_storing;
        $hasPallets = (bool) $fulfilmentCustomer->number_pallets_status_storing;

        if (!$hasItems && !$hasPallets) {
            return $showWhenUnavailable ? [
                [
                    'type'     => 'button',
                    'style'    => 'gray',
                    'disabled' => true,
                    'tooltip'  => __('This service is available when you have stock with us'),
                    'label'    => __('Send items'),
                    'route'    => [
                        'method'     => 'post',
                        'name'       => 'retina.models.pallet-return-stored-items.store',
                        'parameters' => []
                    ]
                ]
            ] : [];
        }

        $actions = [
            [
                'type'    => 'button',
                'style'   => 'create',
                'tooltip' => $hasItems ? __('Send items from your stock to any address') : __('Send your pallets out of the warehouse'),
                'label'   => __('Send items'),
                'route'   => [
                    'method'     => 'post',
                    'name'       => $hasItems ? 'retina.models.pallet-return-stored-items.store' : 'retina.models.pallet-return.store',
                    'parameters' => []
                ]
            ]
        ];

        if ($hasItems && $hasPallets) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'tertiary',
                'tooltip' => __('Send whole pallets or boxes out of the warehouse, unopened'),
                'label'   => __('Return whole pallets'),
                'route'   => [
                    'method'     => 'post',
                    'name'       => 'retina.models.pallet-return.store',
                    'parameters' => []
                ]
            ];
        }

        return $actions;
    }
}
