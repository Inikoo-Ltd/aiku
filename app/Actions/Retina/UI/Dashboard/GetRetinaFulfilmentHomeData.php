<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 13-02-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Actions\Retina\UI\Dashboard;

use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantFulfilmentTools;
use App\Actions\Fulfilment\FulfilmentCustomer\UI\GetFulfilmentCustomerShowcase;
use App\Actions\Retina\Fulfilment\PalletReturn\UI\GetRetinaDispatchActions;
use App\Enums\Billables\Rental\RentalUnitEnum;
use App\Http\Resources\Fulfilment\FulfilmentCustomerResource;
use App\Http\Resources\Catalogue\RentalAgreementResource;
use App\Models\Fulfilment\FulfilmentCustomer;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsObject;
use App\Actions\Helpers\Country\UI\GetAddressData;

class GetRetinaFulfilmentHomeData
{
    use AsObject;

    public function handle(FulfilmentCustomer $fulfilmentCustomer, ActionRequest $request): array
    {
        $irisDomain = $fulfilmentCustomer->fulfilment->shop?->website?->domain;

        $recurringBillData = null;

        if ($fulfilmentCustomer->currentRecurringBill) {
            $recurringBillData = [
                'route'         => [
                    'name'       => 'retina.fulfilment.billing.next_recurring_bill',
                    'parameters' => []
                ],
                'label'         => __('Recurring Bills'),
                'start_date'    => $fulfilmentCustomer->currentRecurringBill->start_date ?? '',
                'end_date'      => $fulfilmentCustomer->currentRecurringBill->end_date ?? '',
                'total'         => $fulfilmentCustomer->currentRecurringBill->total_amount ?? '',
                'currency_code' => $fulfilmentCustomer->currentRecurringBill->currency->code ?? '',
                'status'        => $fulfilmentCustomer->currentRecurringBill->status ?? ''
            ];
        }


        $routeActions = [
            $fulfilmentCustomer->pallets_storage ? [
                'type'        => 'button',
                'style'       => 'create',
                'tooltip'     => __('Book goods into stock, rent storage space, buy packaging material etc'),
                'label'       => __('New Storage or Service'),
                'fullLoading' => true,
                'route'       => [
                    'method'     => 'post',
                    'name'       => 'retina.models.pallet-delivery.store',
                    'parameters' => []
                ]
            ] : false,
            ...GetRetinaDispatchActions::run($fulfilmentCustomer, true),
        ];


        $routeActions = array_filter($routeActions);
        $billingCycle = $fulfilmentCustomer->rentalAgreement?->billing_cycle;

        /** @noinspection HttpUrlsUsage */
        return [
            'fulfilment_customer'  => FulfilmentCustomerResource::make($fulfilmentCustomer)->getArray(),
            'rental_agreement'     => [
                'updated_at'    => $fulfilmentCustomer->rentalAgreement->updated_at ?? null,
                'stats'         => $fulfilmentCustomer->rentalAgreement ? RentalAgreementResource::make($fulfilmentCustomer->rentalAgreement) : false,
                'billing_cycle_label' => $billingCycle?->labels()[$billingCycle->value],
                'agreed_prices' => $fulfilmentCustomer->rentalAgreement?->hasPublishedPrices() ? $this->agreedPrices($fulfilmentCustomer) : [],
                'createRoute'   => [
                    'name'       => 'grp.org.fulfilments.show.crm.customers.show.rental-agreement.create',
                    'parameters' => array_values($request->route()->originalParameters())
                ],
            ],
            'status'               => $fulfilmentCustomer->customer->status,
            'additional_data'      => $fulfilmentCustomer->data,
            'address_update_route' => [
                'method'     => 'patch',
                'name'       => 'grp.models.fulfilment-customer.address.update',
                'parameters' => [
                    'fulfilmentCustomer' => $fulfilmentCustomer->id
                ]
            ],
            'route_action'         => $routeActions,
            'addresses'            => [
                'isCannotSelect'              => true,
                'options'                     => [
                    'countriesAddressData' => GetAddressData::run()
                ],
                'pinned_address_id'           => $fulfilmentCustomer->customer->delivery_address_id,
                'home_address_id'             => $fulfilmentCustomer->customer->address_id,
                'current_selected_address_id' => $fulfilmentCustomer->customer->delivery_address_id,
                'routes_list'                 => [
                    'pinned_route' => [
                        'method'     => 'patch',
                        'name'       => 'grp.models.customer.delivery-address.update',
                        'parameters' => [
                            'customer' => $fulfilmentCustomer->customer_id
                        ]
                    ],
                    'delete_route' => [
                        'method'     => 'delete',
                        'name'       => 'grp.models.fulfilment-customer.delivery-address.delete',
                        'parameters' => [
                            'fulfilmentCustomer' => $fulfilmentCustomer->id
                        ]
                    ],
                    'store_route'  => [
                        'method'     => 'post',
                        'name'       => 'grp.models.fulfilment-customer.address.store',
                        'parameters' => [
                            'fulfilmentCustomer' => $fulfilmentCustomer->id
                        ]
                    ]
                ]
            ],
            'currency_code'        => $fulfilmentCustomer->customer->shop->currency->code,
            'balance'              => [
                'current'             => $fulfilmentCustomer->customer->balance,
                'credit_transactions' => $fulfilmentCustomer->customer->stats->number_credit_transactions
            ],
            'recurring_bill'       => $recurringBillData,
            'updateRoute'          => [
                'name'       => 'grp.models.fulfilment-customer.update',
                'parameters' => [$fulfilmentCustomer->id]
            ],
            'stats'                => GetFulfilmentCustomerShowcase::make()->getFulfilmentCustomerStats($fulfilmentCustomer),

            'webhook'      => [
                'webhook_access_key' => $fulfilmentCustomer->webhook_access_key,
                'domain'             => (app()->environment('local') ? 'http://' : 'https://').$irisDomain.'/webhooks/',
                'route'              => [
                    'name'       => 'grp.org.fulfilments.show.crm.customers.show.webhook.fetch',
                    'parameters' => array_values($request->route()->originalParameters())
                ],
            ],
            'approveRoute' => [
                'name'       => 'grp.models.customer.approve',
                'parameters' => [
                    'customer' => $fulfilmentCustomer->customer_id
                ]
            ],
        ];
    }

    /**
     * A 100% discount marks a charge our team adds by hand, so it is left out rather than shown as free.
     *
     * @return array<int, array{code: string, name: string, unit: ?string, list_price: float, percentage_off: float, agreed_price: float}>
     */
    private function agreedPrices(FulfilmentCustomer $fulfilmentCustomer): array
    {
        return GetShoppingAssistantFulfilmentTools::agreedPrices($fulfilmentCustomer)
            ->filter(fn (array $price) => $price['percentage_off'] < 100)
            ->map(fn (array $price) => [
                ...$price,
                'unit'         => RentalUnitEnum::tryFrom((string) $price['unit']) ? RentalUnitEnum::labels()[$price['unit']] : null,
                'agreed_price' => round($price['agreed_price'], 3),
            ])
            ->sortBy([
                fn (array $a, array $b) => ($a['unit'] === null) <=> ($b['unit'] === null),
                fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']),
            ])
            ->values()
            ->all();
    }
}
