<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\CRM\Customer;

use App\Actions\Comms\Mailshot\Filters\FilterTopCustomersByRevenue;
use App\Enums\Discounts\Offer\OfferStateEnum;
use App\Enums\Helpers\Tag\TagScopeEnum;
use App\Models\Catalogue\Shop;
use App\Models\Discounts\Offer;
use App\Models\Helpers\Country;
use App\Models\Helpers\Tag;
use Lorisleiva\Actions\Concerns\AsObject;

class GetCustomerFilterStructure
{
    use AsObject;

    public function handle(Shop $shop): array
    {
        $interestTags = Tag::query()
            ->where(function ($query) use ($shop) {
                $query->where('scope', TagScopeEnum::SYSTEM_CUSTOMER)
                    ->orWhere(function ($query) use ($shop) {
                        $query->whereIn('scope', [TagScopeEnum::ADMIN_CUSTOMER, TagScopeEnum::USER_CUSTOMER])
                            ->where('shop_id', $shop->id);
                    });
            })
            ->orderBy('name')
            ->get()
            ->map(fn ($tag) => ['value' => $tag->id, 'label' => $tag->name])
            ->toArray();

        $countries = Country::query()
            ->orderBy('name')
            ->get()
            ->map(fn ($country) => [
                'value' => $country->id,
                'label' => $country->name,
            ])
            ->toArray();

        $currencySymbol = $shop->currency->symbol ?? '£';

        $voucherOptions = Offer::query()
            ->where('shop_id', $shop->id)
            ->where('settings->has_customer_list', true)
            ->whereIn('state', [OfferStateEnum::IN_PROCESS, OfferStateEnum::ACTIVE])
            ->orderByDesc('id')
            ->get(['id', 'code', 'name'])
            ->map(fn (Offer $offer) => [
                'value' => $offer->id,
                'label' => $offer->name.' ('.$offer->code.')',
            ])
            ->all();

        return [
            'marketing' => [
                'title'   => __('Email Marketing Targeting'),
                'filters' => [
                    'registered_never_ordered' => [
                        'label'       => __('Registered Never Ordered'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who have created an account but have never placed an order. Baskets and cancelled orders do not count as orders. The optional date range filters on the registration date.'),
                        'options'     => [
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('Registration Date Range'),
                                'placeholder' => __('Select date range')
                            ]
                        ]
                    ],
                    'by_family'              => [
                        'label'       => __('By Family'),
                        'type'        => 'entity_behaviour',
                        'description' => __('Targets customers who have purchased, favourited, or left in their basket without purchasing products from the selected family.'),

                        'fields'      => [
                            'content' => [
                                'type'        => 'multiselect',
                                'label'       => __('By Family'),
                                'placeholder' => __('Select'),
                                'multiple'    => false,
                                'options'     => [],
                            ],
                            'behaviours'   => [
                                'type'    => 'select',
                                'label'   => __('Customer Behaviour'),
                                'options' => [
                                    ['value' => 'purchased', 'label' => __('Purchased')],
                                    ['value' => 'favourited', 'label' => __('Favourited')],
                                    ['value' => 'basket_not_purchased', 'label' => __('In basket but not purchased')],
                                ]
                            ]
                        ]
                    ],
                    'by_family_never_ordered' => [
                        'label'       => __('By Family Never Ordered'),
                        'type'        => 'multiselect',
                        'description' => __('Targets customers who have never placed an order containing products from the selected family.'),
                        'multiple'    => false,
                        'options'     => [],
                    ],
                    'orders_in_basket' => [
                        'label'       => __('Orders In Basket'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who currently have an order in their basket, optionally by when the basket was last updated and by its net value.'),
                        'options'     => [
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('Basket Age'),
                                'placeholder' => __('Select time frame (e.g. last 7 days)'),
                            ],
                            'amount_range' => [
                                'type'        => 'number_range',
                                'label'       => __('Basket Value Range (Net Amount)'),
                                'min_label'   => __('Min Value'),
                                'max_label'   => __('Max Value'),
                                'currency'    => $currencySymbol,
                            ]
                        ]
                    ],
                    'by_order_value' => [
                        'label'       => __('By Order Value'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who have placed at least one order whose net value is within the range.'),
                        'options'     => [
                            'amount_range' => [
                                'type'        => 'number_range',
                                'label'       => __('Order Value Range'),
                                'min_label'   => __('Min Value'),
                                'max_label'   => __('Max Value'),
                                'currency'    => $currencySymbol,

                            ]
                        ]
                    ],
                    'ordered_in_period' => [
                        'label'       => __('Ordered In Period'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who placed at least one order (not a basket, not cancelled) within the date range. Leave the end date empty to count orders up to today, or clear the range to include anyone who has ever ordered.'),
                        'options'     => [
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('Order Date Range'),
                                'placeholder' => __('Select date range'),
                                'hint'        => __('Pick only a start date to count orders up to today. Empty means ordered at any time.'),
                            ]
                        ]
                    ],
                    'lapsed_customers' => [
                        'label'       => __('Lapsed Customers'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who ordered before the start of the date range but placed no order within it. Leave the end date empty to mean no order since the start date.'),
                        'options'     => [
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('No Orders Since'),
                                'placeholder' => __('Select date range'),
                                'hint'        => __('Pick only a start date: customers who ordered before it but not since.'),
                                'required'    => true,
                            ]
                        ]
                    ],
                    'top_customers_by_revenue' => [
                        'label'       => __('Top Customers By Revenue'),
                        'type'        => 'boolean',
                        'description' => __('Targets the customers with the highest net invoiced revenue (refunds deducted) within the date range, as a percentage of the customers who had revenue in that range. Leave the date range empty to rank by all-time revenue.'),
                        'options'     => [
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('Revenue Date Range'),
                                'placeholder' => __('Select date range'),
                            ],
                            'percentage' => [
                                'type'    => 'percentage',
                                'label'   => __('Top Percentage'),
                                'default' => FilterTopCustomersByRevenue::DEFAULT_PERCENTAGE,
                            ]
                        ]
                    ],
                    'due_to_reorder' => [
                        'label'       => __('Due to Reorder'),
                        'type'        => 'boolean',
                        'description' => __('Targets repeat customers whose estimated next order, from their average time between orders, is due within a week or has passed by less than one of their usual intervals, and who have no order in progress.'),
                        'options'     => [],
                    ],
                    'orders_collection' => [
                        'label'       => __('Orders Collection'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who have ever selected "Collection" and collected an order from the warehouse.'),
                        'options'     => [],
                    ],
                    'by_subdepartment' => [
                        'label'       => __('By Subdepartment'),
                        'type'        => 'entity_behaviour',
                        'description' => __('Targets customers who have purchased, or have in their basket, products from the selected sub-departments.'),
                        'fields'      => [
                            'content' => [
                                'type'        => 'multiselect',
                                'label'       => __('By Subdepartment'),
                                'placeholder' => __('Select'),
                                'multiple'    => true,
                                'options'     => [],
                            ],
                            'behaviours'   => [
                                'type'    => 'select',
                                'label'   => __('Customer Behaviour'),
                                'options' => [
                                    ['value' => 'purchased', 'label' => __('Purchased products in the past')],
                                    ['value' => 'in_basket', 'label' => __('Added to basket (not completed)')],
                                ]
                            ],
                        ]
                    ],
                    'gold_reward_status' => [
                        'label'       => __('Gold Reward Membership'),
                        'type'        => 'select',
                        'description' => __('Gold Reward members are customers whose last invoice is within the last 30 days; non-members were last invoiced more than 30 days ago.'),
                        'multiple'    => false,
                        'options'     => [
                            ['value' => 'gold', 'label' => __('Gold Reward Members (Active < 30 days)')],
                            ['value' => 'non_gold', 'label' => __('Non-Gold Reward Members (Inactive > 30 days)')],
                        ],
                    ],
                    'by_interest' => [
                        'label'          => __('By Tags'),
                        'type'           => 'multiselect',
                        'description'    => __('Targets customers who have selected at least one of the chosen tags in their profile.'),
                        'options'        => $interestTags,
                        'multiple'       => true,
                        'logic'          => 'OR'
                    ],
                    'by_showroom_orders'       => [
                        'label'       => __('By Showroom Orders'),
                        'type'        => 'boolean',
                        'description' => __('Targets customers who have placed at least one order in the showroom in the past.')
                    ],
                    'by_location'              => [
                        'label'       => __('By Location'),
                        'type'        => 'location',
                        'description' => __('Targets customers by country and postcode, or by distance from a location.'),
                        'fields'      => [

                            'mode' => [
                                'type'    => 'select',
                                'label'   => __('Filter Mode'),
                                'default' => 'direct',
                                'options' => [
                                    'direct' => __('By Country & Postcode'),
                                    'radius' => __('By Radius (Geocoding)'),
                                ]
                            ],

                            'country_ids' => [
                                'type'        => 'multiselect',
                                'label'       => __('Countries'),
                                'placeholder' => __('Select countries'),
                                'options'     => $countries,
                                'dependency'  => ['mode' => 'direct']
                            ],

                            'postal_codes' => [
                                'type'        => 'tags',
                                'label'       => __('Postal Codes'),
                                'placeholder' => __('Type postcode'),
                                'dependency'  => ['mode' => 'direct']
                            ],

                            'location' => [
                                'type'        => 'input',
                                'label'       => __('Center Location (Address/City)'),
                                'placeholder' => 'e.g. London, United Kingdom',
                                'dependency'  => ['mode' => 'radius']
                            ],

                            'radius'   => [
                                'type'    => 'select',
                                'label'   => __('Radius Distance'),
                                'options' => [
                                    '5'    => '5 KM',
                                    '10'   => '10 KM',
                                    '25'   => '25 KM',
                                    '50'   => '50 KM',
                                    '100'  => '100 KM',
                                    'custom' => __('Custom'),
                                ],
                                'dependency' => ['mode' => 'radius']
                            ]
                        ]
                    ],

                    'by_departments'              => [
                        'label'       => __('By Departments'),
                        'type'        => 'entity_behaviour',
                        'description' => __('Targets customers who have ordered, or have in their basket, products from the selected departments, optionally within an order date range.'),
                        'fields'      => [
                            'content' => [
                                'type'        => 'multiselect',
                                'label'       => __('By Department'),
                                'placeholder' => __('Select'),
                                'multiple'    => true,
                                'options'     => [],
                            ],
                            'behaviours'   => [
                                'type'    => 'select',
                                'label'   => __('Customer Behaviour'),
                                'options' => [
                                    ['value' => 'purchased', 'label' => __('Purchased')],
                                    ['value' => 'basket_not_purchased', 'label' => __('In basket but not purchased')],
                                ]
                            ],
                            'date_range' => [
                                'type'        => 'daterange',
                                'label'       => __('Order Date Range (optional)'),
                                'placeholder' => __('Any time'),
                            ]
                        ],
                    ],
                    ...($voucherOptions ? [
                        'voucher_recipients' => [
                            'label'       => __('Voucher Recipients'),
                            'type'        => 'select',
                            'description' => __("Targets the customers on a voucher's customer list. Use the [Voucher] merge tag to show each customer their code."),
                            'multiple'    => false,
                            'options'     => $voucherOptions,
                        ],
                    ] : []),
                ]
            ]
        ];
    }
}
