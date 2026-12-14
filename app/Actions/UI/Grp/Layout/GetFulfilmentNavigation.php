<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 18 Feb 2024 07:12:46 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Grp\Layout;

use App\Models\Fulfilment\Fulfilment;
use App\Models\SysAdmin\User;
use Lorisleiva\Actions\Concerns\AsAction;

class GetFulfilmentNavigation
{
    use AsAction;

    public function handle(Fulfilment $fulfilment, User $user): array
    {
        $navigation = [];
        $appendedNavigation = [];

        if ($user->authTo([
            "fulfilment-shop.$fulfilment->id.view",
            "supervisor-fulfilment-shop.".$fulfilment->id,
            "accounting.$fulfilment->organisation_id.view",
        ])) {
            $navigation['operations'] = [
                'root'  => 'grp.org.fulfilments.show.operations.',
                'label' => __('Fulfilment'),
                'icon'  => ['fal', 'fa-hand-holding-box'],

                'route' => [
                    'name'       => 'grp.org.fulfilments.show.operations.dashboard',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                ],

                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => __("Dashboard"),
                            "tooltip" => __("Dashboard"),
                            "icon"    => ["fal", "fa-chart-network"],
                            "root"    => "grp.org.fulfilments.show.operations.dashboard",
                            "route"   => [
                                "name"       => "grp.org.fulfilments.show.operations.dashboard",
                                "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __("Comms"),
                            "tooltip" => __("Comms"),
                            "icon"    => ["fal", "fa-satellite-dish"],
                            "root"    => "grp.org.fulfilments.show.operations.comms",
                            "route"   => [
                                "name"       => "grp.org.fulfilments.show.operations.comms.dashboard",
                                "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __("Payments"),
                            "tooltip" => __("Payments"),
                            "icon"    => ["fal", "fa-coins"],
                            "root"    => "grp.org.fulfilments.show.operations.accounting.dashboard",
                            "route"   => [
                                "name"       => "grp.org.fulfilments.show.operations.accounting.dashboard",
                                "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],

                        [
                            'label'   => __('Deliveries'),
                            'tooltip' => __('Deliveries'),
                            'icon'    => ['fal', 'fa-truck-couch'],
                            'root'    => 'grp.org.fulfilments.show.operations.pallet-deliveries.',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.operations.pallet-deliveries.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        // [
                        //     'label'   => __('Returns'),
                        //     'tooltip' => __('Returns'),
                        //     'icon'    => ['fal', 'fa-sign-out'],
                        //     'root'    => 'grp.org.fulfilments.show.operations.pallet-returns.',
                        //     'route'   => [
                        //         'name'       => 'grp.org.fulfilments.show.operations.pallet-returns.index',
                        //         'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                        //     ],
                        // ],
                        [
                            'label'   => __('Labour'),
                            'tooltip' => __('Staff on fulfilment work and their hours'),
                            'icon'    => ['fal', 'fa-user-clock'],
                            'root'    => 'grp.org.fulfilments.show.operations.labour',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.operations.labour',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __('Next bills'),
                            'tooltip' => __('Next bills'),
                            'icon'    => ['fal', 'fa-receipt'],
                            'root'    => 'grp.org.fulfilments.show.operations.recurring_bills.',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.operations.recurring_bills.current.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __('Invoices'),
                            'tooltip' => __('Invoices'),
                            'icon'    => ['fal', 'fa-file-invoice-dollar'],
                            'root'    => 'grp.org.fulfilments.show.operations.invoices.',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.operations.invoices.all.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],

                    ]
                ]

            ];

            $navigation['assets'] = [
                'root'  => 'grp.org.fulfilments.show.catalogue.',
                'label' => __('Catalogue'),
                'icon'  => ['fal', 'fa-ballot'],

                'route' => [
                    'name'       => 'grp.org.fulfilments.show.catalogue.index',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                ],

                'topMenu' => [
                    'subSections' => [
                        [
                            'label' => __('Rentals'),
                            'icon'  => ['fal', 'fa-garage'],
                            'root'  => 'grp.org.fulfilments.show.catalogue.rentals.',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.catalogue.rentals.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label' => __('Services'),
                            'icon'  => ['fal', 'fa-concierge-bell'],
                            'root'  => 'grp.org.fulfilments.show.catalogue.services.',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.catalogue.services.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label' => __('Goods'),
                            'icon'  => ['fal', 'fa-cube'],
                            'root'  => 'grp.org.fulfilments.show.catalogue.physical_goods.',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.catalogue.physical_goods.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],


                    ]
                ]
            ];

            $appendedNavigation['return_backlog_wholesale'] = [
                'root'  => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.',
                'label' => __('Return Wholesale'),
                'icon'  => ['fal', 'fa-sign-out'],
                'route' => [
                    'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.index',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => __('Return Wholesale Backlog'),
                            'tooltip' => __('Return Wholesale Backlog'),
                            'icon'    => ['fal', 'fa-sign-out'],
                            'root'    => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.index',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __('Return DS Backlog'),
                            'tooltip' => __('Return DS Backlog'),
                            'icon'    => ['fal', 'fa-sign-out'],
                            'root'    => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.index',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                    ]
                ]
            ];

            $appendedNavigation['return_backlog_ds'] = [
                'root'  => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.',
                'label' => __('Return DS'),
                'icon'  => ['fal', 'fa-sign-out'],
                'route' => [
                    'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.index',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => __('Return Wholesale Backlog'),
                            'tooltip' => __('Return Wholesale Backlog'),
                            'icon'    => ['fal', 'fa-sign-out'],
                            'root'    => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.index',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.wholesale.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label'   => __('Return DS Backlog'),
                            'tooltip' => __('Return DS Backlog'),
                            'icon'    => ['fal', 'fa-sign-out'],
                            'root'    => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.index',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.backlogs.pallet-returns-backlog.dropship.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                    ]
                ]
            ];
        }


        if ($fulfilment->shop->website
            && $user->authTo([
                "fulfilment-shop.$fulfilment->id.view",
                "supervisor-fulfilment-shop.".$fulfilment->id,
                "group-webmaster.view"
            ])) {
            $navigation['web'] = [
                'root'    => 'grp.org.fulfilments.show.web.',
                'scope'   => 'websites',
                'icon'    => ['fal', 'fa-globe'],
                'label'   => __('Website'),
                'route'   =>

                    $fulfilment->shop->website
                        ?
                        [
                            'name'       => 'grp.org.fulfilments.show.web.websites.show',
                            'parameters' => [
                                $fulfilment->organisation->slug,
                                $fulfilment->slug,
                                $fulfilment->shop->website->slug
                            ]

                        ]
                        :
                        [
                            'name'       => 'grp.org.fulfilments.show.web.websites.index',
                            'parameters' => [
                                $fulfilment->organisation->slug,
                                $fulfilment->slug,
                            ]

                        ],
                'topMenu' => [
                    'subSections' =>

                        [
                            [
                                "label"   => __("Website"),
                                "tooltip" => __("website"),
                                "icon"    => ["fal", "fa-globe"],
                                'root'    => 'grp.org.fulfilments.show.web.websites.',
                                "route"   => [
                                    "name"       => "grp.org.fulfilments.show.web.websites.show",
                                    "parameters" => [
                                        $fulfilment->organisation->slug,
                                        $fulfilment->slug,
                                        $fulfilment->shop->website->slug
                                    ],
                                ],
                            ],


                            [
                                'label'   => __('Webpages'),
                                'tooltip' => __('Webpages'),
                                'icon'    => ['fal', 'fa-browser'],
                                'root'    => 'grp.org.fulfilments.show.web.webpages.',
                                'route'   => [
                                    'name'       => 'grp.org.fulfilments.show.web.webpages.index',
                                    'parameters' => [
                                        $fulfilment->organisation->slug,
                                        $fulfilment->slug,
                                        $fulfilment->shop->website->slug
                                    ]

                                ]
                            ],
                            [
                                "label"   => __("Redirects"),
                                "tooltip" => __("Redirects"),
                                "icon"    => ["fal", "fa-terminal"],
                                'root'    => 'grp.org.fulfilments.show.web.redirect.',
                                "route"   => [
                                    "name"       => "grp.org.fulfilments.show.web.redirect.index",
                                    "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug, $fulfilment->shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Banners"),
                                "tooltip" => __("Banners"),
                                "icon"    => ["fal", "fa-sign"],
                                'root'    => 'grp.org.fulfilments.show.web.banners.index',
                                "route"   => [
                                    "name"       => "grp.org.fulfilments.show.web.banners.index",
                                    "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug, $fulfilment->shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Analytics"),
                                "tooltip" => __("Analytics"),
                                "icon"    => ["fal", "fa-analytics"],
                                'root'    => 'grp.org.fulfilments.show.web.analytics.',
                                "route"   => [
                                    "name"       => "grp.org.fulfilments.show.web.analytics.dashboard",
                                    "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug, $fulfilment->shop->website->slug],
                                ],
                            ],
                        ]
                ],


            ];
        }

        if ($user->authTo([
            "fulfilment-shop.$fulfilment->id.view",
            "supervisor-fulfilment-shop.".$fulfilment->id,
            "accounting.$fulfilment->organisation_id.view",
        ])) {
            $navigation['crm'] = [
                'scope' => 'shops',
                'label' => __('Customers'),
                'icon'  => ['fal', 'fa-user'],
                'root'  => 'grp.org.fulfilments.show.crm.',
                'route' => [
                    'name'       => 'grp.org.fulfilments.show.crm.customers.index',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug, ['elements[status]' => 'active']]
                ],

                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => __('Customers'),
                            'tooltip' => __('Customers'),
                            'icon'    => ['fal', 'fa-user'],
                            'root'    => 'grp.org.fulfilments.show.crm.customers.',
                            'route'   => [
                                'name'       => 'grp.org.fulfilments.show.crm.customers.index',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug, ['elements[status]' => 'active']]
                            ],
                        ],
                    ]
                ]

            ];

            $navigation['chat'] = [
                'root'  => 'grp.org.fulfilments.show.chat.',
                'label' => __('Chat'),
                'icon'  => ['fal', 'comment-alt'],
                'route' => [
                    'name'       => 'grp.org.fulfilments.show.chat.reports',
                    'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                ],

                'topMenu' => [
                    'subSections' => [
                        [
                            'label' => __('Dashboard'),
                            'icon'  => ['fal', 'comment-alt'],
                            'root'  => 'grp.org.fulfilments.show.chat.reports',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.chat.reports',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label' => __('Agents'),
                            'icon'  => ['fal', 'fa-headset'],
                            'root'  => 'grp.org.fulfilments.show.chat.agents.show',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.chat.agents.show',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                        [
                            'label' => __('Conversations'),
                            'icon'  => ['fal', 'fa-comments'],
                            'root'  => 'grp.org.fulfilments.show.chat.conversations.show',
                            'route' => [
                                'name'       => 'grp.org.fulfilments.show.chat.conversations.show',
                                'parameters' => [$fulfilment->organisation->slug, $fulfilment->slug]
                            ],
                        ],
                    ]
                ]
            ];
        }

        $navigation = array_merge($navigation, $appendedNavigation);

        if ($user->authTo([
            "fulfilment-shop.$fulfilment->id.view",
            "supervisor-fulfilment-shop.".$fulfilment->id
        ])) {
            $navigation['setting'] = [
                "root"    => "grp.org.fulfilments.show.settings.",
                "icon"    => ["fal", "fa-sliders-h"],
                "label"   => __("Setting"),
                "route"   => [
                    "name"       => 'grp.org.fulfilments.show.settings.edit',
                    "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Fulfilment Setting"),
                            "tooltip" => __("Fulfilment Setting"),
                            "icon"    => ["fal", "fa-sliders-h"],
                            'root'    => 'grp.org.fulfilments.show.settings.edit',
                            "route"   => [
                                "name"       => 'grp.org.fulfilments.show.settings.edit',
                                "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug],
                            ],
                        ],
                        [
                            "label"   => __("outboxes"),
                            "tooltip" => __("outboxes"),
                            "icon"    => ["fal", "fa-comment-dollar"],
                            'root'    => 'grp.org.fulfilments.show.settings.outboxes.index',
                            "route"   => [
                                "name"       => "grp.org.fulfilments.show.settings.outboxes.index",
                                "parameters" => [$fulfilment->organisation->slug, $fulfilment->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        return $navigation;
    }
}
