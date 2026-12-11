<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 18 Feb 2024 07:12:46 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Grp\Layout;

use App\Models\Helpers\Ticket;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\Chat\WithChatAgentAuthorisation;
use App\Actions\Chat\WithChatNavigation;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Actions\Dispatching\ExportProof\UI\IndexExportsWithoutOurShipment;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\Dashboards\ShopDashboardSectionsEnum;
use App\Models\SysAdmin\User;
use App\Models\Catalogue\Shop;
use Lorisleiva\Actions\Concerns\AsAction;

class GetShopNavigation
{
    use WithChatAgentAuthorisation;
    use WithShopPpcPermissions;
    use WithChatNavigation;

    use AsAction;

    public function handle(Shop $shop, User $user): array
    {
        $navigation = [];

        $navigation['dashboard'] = [
            'root'  => 'grp.org.shops.show.dashboard.',
            'label' => __('Shop'),
            'icon'  => 'fal fa-store-alt',

            'route' => [
                'name'       => 'grp.org.shops.show.dashboard.show',
                'parameters' => [
                    'organisation' => $shop->organisation->slug,
                    'shop'         => $shop->slug,
                    'section'      => ShopDashboardSectionsEnum::TARGET->value,
                ]
            ],

            'topMenu' => [
                'subSections' => [
                    [
                        "label"   => __("Target"),
                        "tooltip" => __("Sales target"),
                        "icon"    => ["fal", "fa-bullseye-arrow"],
                        "root"    => "grp.org.shops.show.dashboard.show",
                        "route"   => [
                            "name"       => "grp.org.shops.show.dashboard.show",
                            "parameters" => [
                                "organisation" => $shop->organisation->slug,
                                "shop"         => $shop->slug,
                                "section"      => ShopDashboardSectionsEnum::TARGET->value,
                            ],
                        ],
                    ],
                    [
                        "label"   => __("Comms"),
                        "tooltip" => __("Email communications"),
                        "icon"    => ["fal", "fa-satellite-dish"],
                        "root"    => "grp.org.shops.show.dashboard.comms",
                        "route"   => [
                            "name"       => "grp.org.shops.show.dashboard.comms.dashboard",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    $shop->type !== ShopTypeEnum::EXTERNAL ? [
                        "tooltip" => __("Payments"),
                        "label"   => __("Payments"),
                        "icon"    => ["fal", "fa-coins"],
                        "root"    => "grp.org.shops.show.dashboard.payments.accounting.dashboard",
                        "route"   => [
                            "name"       => "grp.org.shops.show.dashboard.payments.accounting.dashboard",
                            "parameters" => [$shop->organisation->slug, $shop->slug]
                        ],
                    ] : null,
                    [
                        "label"   => __("Invoices"),
                        "tooltip" => __("Invoices"),
                        "icon"    => ["fal", "fa-file-invoice-dollar"],
                        'root'    => 'grp.org.shops.show.dashboard.invoices',
                        "route"   => [
                            "name"       => "grp.org.shops.show.dashboard.invoices.index",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label"   => __("Changelogs"),
                        "tooltip" => __("Changelogs"),
                        "icon"    => ["fal", "fa-history"],
                        'root'    => 'grp.org.shops.show.dashboard.changelogs',
                        "route"   => [
                            "name"       => "grp.org.shops.show.dashboard.changelogs.index",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ]
                ],
            ]
        ];
        if ($user->hasPermissionTo("products.$shop->id.view")) {
            $navigation["catalogue"] = [
                "root" => "grp.org.shops.show.catalogue.",
                "icon" => ["fal", "fa-books"],
                "label" => __("Catalogue"),
                "route" => [
                    "name" => 'grp.org.shops.show.catalogue.dashboard',
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Catalogue"),
                            "tooltip" => __("Catalogue"),
                            "icon" => ["fal", "fa-books"],
                            'root' => 'grp.org.shops.show.catalogue.dashboard',
                            "route" => [
                                "name" => 'grp.org.shops.show.catalogue.dashboard',
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        $shop->type !== ShopTypeEnum::EXTERNAL ? [
                            "label" => __("Departments"),
                            "tooltip" => __("Departments"),
                            "icon" => ["fal", "fa-folder-tree"],
                            'root' => 'grp.org.shops.show.catalogue.departments.',
                            "route" => [
                                "name" => "grp.org.shops.show.catalogue.departments.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ] : null,
                        $shop->type !== ShopTypeEnum::EXTERNAL ? [
                            "label" => __("Sub-departments"),
                            "tooltip" => __("Sub-departments"),
                            "icon" => ["fal", "fa-folder-download"],
                            'root' => 'grp.org.shops.show.catalogue.sub_departments.',
                            "route" => [
                                "name" => "grp.org.shops.show.catalogue.sub_departments.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ] : null,
                        $shop->type !== ShopTypeEnum::EXTERNAL ? [
                            "label" => __("Families"),
                            "tooltip" => __("Families"),
                            "icon" => ["fal", "fa-folder"],
                            'root' => 'grp.org.shops.show.catalogue.families.',
                            "route" => [
                                "name" => "grp.org.shops.show.catalogue.families.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ] : null,
                        [
                            "label" => __("Products"),
                            "tooltip" => __("Products"),
                            "icon" => ["fal", "fa-cube"],
                            'root' => 'grp.org.shops.show.catalogue.products.',
                            "route" => [
                                "name" => "grp.org.shops.show.catalogue.products.current_products.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        $shop->type !== ShopTypeEnum::EXTERNAL ? [
                            "label" => __("Collections"),
                            "tooltip" => __("Collections"),
                            "icon" => ["fal", "fa-album-collection"],
                            'root' => 'grp.org.shops.show.catalogue.collections.',
                            "route" => [
                                "name" => "grp.org.shops.show.catalogue.collections.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ] : null,
                    ],
                ],
            ];
        }

        if ($shop->type !== ShopTypeEnum::EXTERNAL && $user->hasAnyPermission(["products.$shop->id.view", "accounting.$shop->organisation_id.view"])) {
            $navigation["billables"] = [
                "root" => "grp.org.shops.show.billables.",
                "icon" => ["fal", "fa-ballot"],
                "label" => __("Billables"),
                "route" => [
                    "name" => 'grp.org.shops.show.billables.dashboard',
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Shop"),
                            "tooltip" => __("Shop"),
                            "icon" => ["fal", "fa-store-alt"],
                            'root' => 'grp.org.shops.show.billables.dashboard',
                            "route" => [
                                "name" => 'grp.org.shops.show.billables.dashboard',
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label" => __("Shipping"),
                            "tooltip" => __("Shipping"),
                            "icon" => ["fal", "fa-shipping-fast"],
                            'root' => 'grp.org.shops.show.billables.shipping.',
                            "route" => [
                                "name" => "grp.org.shops.show.billables.shipping.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label" => __("Charges"),
                            "tooltip" => __("Charges"),
                            "icon" => ["fal", "fa-charging-station"],
                            'root' => 'grp.org.shops.show.billables.charges.',
                            "route" => [
                                "name" => "grp.org.shops.show.billables.charges.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label" => __("Services"),
                            "tooltip" => __("Services"),
                            "icon" => ["fal", "fa-concierge-bell"],
                            'root' => 'grp.org.shops.show.billables.services.',
                            "route" => [
                                "name" => "grp.org.shops.show.billables.services.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label" => __("Packagings"),
                            "tooltip" => __("Packagings"),
                            "icon" => ["fal", "fa-box-open"],
                            'root' => 'grp.org.shops.show.billables.packagings.',
                            "route" => [
                                "name" => "grp.org.shops.show.billables.packagings.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($user->hasAnyPermission([
            "web.$shop->id.view",
            "crm.$shop->id.view",
            "group-webmaster.view",
        ])) {
            $navigation["reviews"] = [
                "root" => "grp.org.shops.show.reviews.",
                "icon" => ["fal", "fa-star"],
                "label" => __("Reviews"),
                "route" => [
                    "name" => "grp.org.shops.show.reviews.dashboard",
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Dashboard"),
                            "tooltip" => __("Dashboard"),
                            "icon"    => ["fal", "fa-chart-network"],
                            "root"    => "grp.org.shops.show.reviews.dashboard",
                            "route"   => [
                                "name"       => "grp.org.shops.show.reviews.dashboard",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Backlog Review"),
                            "tooltip" => __("Backlog Review"),
                            "icon"    => ["fal", "fa-tasks-alt"],
                            "root"    => "grp.org.shops.show.reviews.backlog",
                            "route"   => [
                                "name"       => "grp.org.shops.show.reviews.backlog",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Overall Review"),
                            "tooltip" => __("Overall Review"),
                            "icon"    => ["fal", "fa-star"],
                            "root"    => "grp.org.shops.show.reviews.overall",
                            "route"   => [
                                "name"       => "grp.org.shops.show.reviews.overall",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Family Review"),
                            "tooltip" => __("Family Review"),
                            "icon"    => ["fal", "fa-folder"],
                            "root"    => "grp.org.shops.show.reviews.families",
                            "route"   => [
                                "name"       => "grp.org.shops.show.reviews.families",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Product Review"),
                            "tooltip" => __("Product Review"),
                            "icon"    => ["fal", "fa-cube"],
                            "root"    => "grp.org.shops.show.reviews.products",
                            "route"   => [
                                "name"       => "grp.org.shops.show.reviews.products",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($user->hasPermissionTo("discounts.$shop->id.view") && $shop->type !== ShopTypeEnum::EXTERNAL) {
            $navigation["discounts"] = [
                "root"    => "grp.org.shops.show.discounts.",
                "icon"    => ["fal", "fa-badge-percent"],
                "label"   => __("Offers"),
                "route"   => [
                    "name"       => 'grp.org.shops.show.discounts.insights',
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            "label"   => __("Insights"),
                            "tooltip" => __("Insights"),
                            "icon"    => ["fal", "fa-analytics"],
                            'root'    => 'grp.org.shops.show.discounts.insights',
                            "route"   => [
                                "name"       => "grp.org.shops.show.discounts.insights",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Campaigns"),
                            "tooltip" => __("Campaigns"),
                            "icon"    => ["fal", "fa-comment-dollar"],
                            'root'    => 'grp.org.shops.show.discounts.campaigns.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.discounts.campaigns.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Offers"),
                            "tooltip" => __("Offers"),
                            "icon"    => ["fal", "fa-badge-percent"],
                            'root'    => 'grp.org.shops.show.discounts.offers.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.discounts.offers.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($user->hasPermissionTo("marketing.$shop->id.view") && $shop->type !== ShopTypeEnum::EXTERNAL) {
            $navigation["marketing"] = [
                "root"    => "grp.org.shops.show.marketing.",
                "icon"    => ["fal", "fa-bullhorn"],
                "label"   => __("Marketing"),
                "route"   => [
                    "name"       => 'grp.org.shops.show.marketing.dashboard',
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Marketing dashboard"),
                            "tooltip" => __("Marketing dashboard"),
                            "icon"    => ["fal", "fa-chart-network"],
                            'root'    => 'grp.org.shops.show.marketing.dashboard',
                            "route"   => [
                                "name"       => 'grp.org.shops.show.marketing.dashboard',
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Newsletters"),
                            "tooltip" => __("Newsletters"),
                            "icon"    => ["fal", "fa-newspaper"],
                            'root'    => 'grp.org.shops.show.marketing.newsletters.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.newsletters.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Mailshots"),
                            "tooltip" => __("Marketing mailshots"),
                            "icon"    => ["fal", "fa-mail-bulk"],
                            'root'    => 'grp.org.shops.show.marketing.mailshots.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.mailshots.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Templates"),
                            "tooltip" => __("Templates"),
                            "icon"    => ["fal", "fa-layer-group"],
                            'root'    => 'grp.org.shops.show.marketing.templates.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.templates.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Whatsapp Campaigns"),
                            "tooltip" => __("Whatsapp Campaigns"),
                            "icon"    => ["fab", "fa-whatsapp"],
                            'root'    => 'grp.org.shops.show.marketing.whatsapp_campaigns.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.whatsapp_campaigns.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Traffic sources"),
                            "tooltip" => __("Traffic sources"),
                            "icon"    => ["fal", "fa-chart-line"],
                            'root'    => 'grp.org.shops.show.marketing.traffic_sources.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.traffic_sources.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Google Ads"),
                            "tooltip" => __("Google Ads campaigns"),
                            "icon"    => ["fab", "fa-google"],
                            'root'    => 'grp.org.shops.show.marketing.google_ads.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.marketing.google_ads.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],


                    ],
                ],
            ];
        }

        $showsAiSalesman = $shop->website && in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING], true)
            && ($user->canSeeShop($shop) || $user->hasAnyPermission(["websites-view.{$shop->organisation_id}", "web.$shop->id.view", "group-webmaster.view"]));

        if ($user->hasAnyPermission([
            "websites-view.{$shop->organisation_id}",
            "web.$shop->id.view",
            "group-webmaster.view"
        ])) {
            if ($shop->website) {
                $navigation["web"] = [
                    "root"  => "grp.org.shops.show.web.",
                    "icon"  => ["fal", "fa-globe"],
                    "label" => __("Website"),
                    "route" => [
                        "name"       => "grp.org.shops.show.web.websites.show",
                        "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                    ],

                    "topMenu" => [
                        "subSections" => [


                            [
                                "label"   => __("Website"),
                                "tooltip" => __("Website"),
                                "icon"    => ["fal", "fa-globe"],
                                "root"    => "grp.org.shops.show.web.websites.",

                                "route" => [
                                    "name"       => "grp.org.shops.show.web.websites.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Webpages"),
                                "tooltip" => __("Webpages"),
                                "icon"    => ["fal", "fa-browser"],
                                "root"    => "grp.org.shops.show.web.webpages.",

                                "route" => [
                                    "name"       => "grp.org.shops.show.web.webpages.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Blogs"),
                                "tooltip" => __("Blogs"),
                                "icon"    => ["fal", "fa-newspaper"],
                                "root"    => "grp.org.shops.show.web.blogs.",

                                "route" => [
                                    "name"       => "grp.org.shops.show.web.blogs.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Redirects"),
                                "tooltip" => __("Redirects"),
                                "icon"    => ["fal", "fa-terminal"],
                                'root'    => 'grp.org.shops.show.web.redirect.',
                                "route"   => [
                                    "name"       => "grp.org.shops.show.web.redirect.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Banners"),
                                "tooltip" => __("Banners"),
                                "icon"    => ["fal", "fa-sign"],
                                'root'    => 'grp.org.shops.show.web.banners.',
                                "route"   => [
                                    "name"       => "grp.org.shops.show.web.banners.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Announcements"),
                                "tooltip" => __("Announcements"),
                                "icon"    => ["fal", "fa-megaphone"],
                                'root'    => 'grp.org.shops.show.web.announcements.',
                                "route"   => [
                                    "name"       => "grp.org.shops.show.web.announcements.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Dialogs"),
                                "tooltip" => __("Dialogs"),
                                "icon"    => ["fal", "fa-window-restore"],
                                'root'    => 'grp.org.shops.show.web.website_dialogs.',
                                "route"   => [
                                    "name"       => "grp.org.shops.show.web.website_dialogs.index",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                            [
                                "label"   => __("Analytics"),
                                "tooltip" => __("Analytics"),
                                "icon"    => ["fal", "fa-analytics"],
                                'root'    => 'grp.org.shops.show.web.analytics.',
                                "route"   => [
                                    "name"       => "grp.org.shops.show.web.analytics.dashboard",
                                    "parameters" => [$shop->organisation->slug, $shop->slug, $shop->website->slug],
                                ],
                            ],
                        ],
                    ],
                ];
            } else {
                if ($shop->type !== ShopTypeEnum::EXTERNAL) {
                    $navigation["web"] = [
                        "scope" => "websites",
                        "icon"  => ["fal", "fa-globe"],
                        "label" => __("Website"),
                        "root"  => "grp.org.shops.show.web.",
                        "route" => [
                            "name"       => "grp.org.shops.show.web.websites.index",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],

                        "topMenu" => []
                    ];
                }
            }

            if ($showsAiSalesman) {
                $navigation["ai_salesman"] = $this->aiSalesmanNavigation($shop);
            }

            if ($shop->website && $this->canViewSeo($user, $shop)) {
                $navigation["seo"] = [
                    "root"    => "grp.org.shops.show.seo.",
                    "icon"    => ["fal", "fa-search"],
                    "label"   => __("SEO"),
                    "route"   => [
                        "name"       => "grp.org.shops.show.seo.dashboard",
                        "parameters" => [$shop->organisation->slug, $shop->slug],
                    ],
                    "topMenu" => [
                        "subSections" => [
                            [
                                "label"   => __("Site audit"),
                                "tooltip" => __("Site audit"),
                                "icon"    => ["fal", "fa-clipboard-check"],
                                "root"    => "grp.org.shops.show.seo.site_audit.",
                                "route"   => [
                                    "name"       => "grp.org.shops.show.seo.site_audit.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug],
                                ],
                            ],
                            [
                                "label"   => __("Keywords"),
                                "tooltip" => __("Keywords"),
                                "icon"    => ["fal", "fa-key"],
                                "root"    => "grp.org.shops.show.seo.keywords.",
                                "route"   => [
                                    "name"       => "grp.org.shops.show.seo.keywords.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug],
                                ],
                            ],
                            [
                                "label"   => __("Backlinks"),
                                "tooltip" => __("Backlinks"),
                                "icon"    => ["fal", "fa-external-link-alt"],
                                "root"    => "grp.org.shops.show.seo.backlinks.",
                                "route"   => [
                                    "name"       => "grp.org.shops.show.seo.backlinks.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug],
                                ],
                            ],
                            [
                                "label"   => __("Competitors"),
                                "tooltip" => __("Competitors"),
                                "icon"    => ["fal", "fa-users"],
                                "root"    => "grp.org.shops.show.seo.competitors.",
                                "route"   => [
                                    "name"       => "grp.org.shops.show.seo.competitors.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug],
                                ],
                            ],
                            [
                                "label"   => __("AI visibility"),
                                "tooltip" => __("AI visibility"),
                                "icon"    => ["fal", "fa-comments"],
                                "root"    => "grp.org.shops.show.seo.ai_visibility.",
                                "route"   => [
                                    "name"       => "grp.org.shops.show.seo.ai_visibility.show",
                                    "parameters" => [$shop->organisation->slug, $shop->slug],
                                ],
                            ],
                        ],
                    ],
                ];
            }
        }

        if ($showsAiSalesman && !isset($navigation["ai_salesman"])) {
            $navigation["ai_salesman"] = $this->aiSalesmanNavigation($shop);
        }

        if ($user->hasPermissionTo("marketing.view")) {
            $navigation["marketing"] = [
                "root"    => "grp.org.shops.show.marketing.",
                "label"   => __("Marketing"),
                "icon"    => ["fal", "fa-bullhorn"],
                "route"   => "grp.marketing.hub",
                "topMenu" => [
                    "subSections" => [],
                ],
            ];
        }

        if ($user->hasAnyPermission(["crm.$shop->id.view", "accounting.$shop->organisation_id.view"])) {
            $navigation["crm"] = [
                "root"  => "grp.org.shops.show.crm.",
                "label" => __("CRM"),
                "icon"  => ["fal", "fa-user"],

                "route" => [
                    "name"       => "grp.org.shops.show.crm.customers.index",
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],

                "topMenu" => [
                    "subSections" => array_values(array_filter([
                        [
                            "label"   => __("Dashboard"),
                            "icon"    => ["fal", "fa-tachometer-alt"],
                            "root"    => "grp.org.shops.show.crm.dashboard",
                            "route"   => [
                                "name"       => "grp.org.shops.show.crm.dashboard",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Customers"),
                            "icon"    => ["fal", "fa-user"],
                            "root"    => "grp.org.shops.show.crm.customers.",
                            "route"   => [
                                "name"       => "grp.org.shops.show.crm.customers.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        $user->authTo("crm.$shop->id.prospects.view") ? [
                            "label"   => __("Prospects"),
                            "icon"    => ["fal", "fa-user-plus"],
                            "root"    => "grp.org.shops.show.crm.prospects.",
                            "route"   => [
                                "name"       => "grp.org.shops.show.crm.prospects.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ] : null,
                        [
                            "label"   => __("Appointments"),
                            "icon"    => ["fal", "fa-calendar"],
                            "root"    => "grp.org.shops.show.crm.appointments.",
                            "route"   => [
                                "name"       => "grp.org.shops.show.crm.appointments.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                    ])),
                ],
            ];
        }

        $navigation["chat"] = $this->getChatNavigation(
            "grp.org.shops.show.chat.",
            [$shop->organisation->slug, $shop->slug],
            $this->userCanWorkChatOnShop($user, $shop),
            $user->authTo(["chat-m.{$shop->id}", "org-admin.{$shop->organisation_id}"])
        );

        if ($user->hasAnyPermission(["orders.$shop->id.view", "accounting.$shop->organisation_id.view"])) {
            $navigation["ordering"] = [
                "root"    => "grp.org.shops.show.ordering.",
                "scope"   => "shops",
                "label"   => __("Orders"),
                "icon"    => ["fal", "fa-shopping-cart"],
                "route"   => [
                    "name"       => "grp.org.shops.show.ordering.backlog",
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            'label'   => __("Ordering dashboard"),
                            "tooltip" => __("Ordering dashboard"),
                            "icon"    => ["fal", "fa-chart-network"],
                            'root'    => 'grp.org.shops.show.ordering.dashboard',
                            "route"   => [
                                "name"       => 'grp.org.shops.show.ordering.dashboard',
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __('Backlog'),
                            "tooltip" => __('Pending orders'),
                            "icon"    => ["fal", "fa-tasks-alt"],
                            'root'    => 'grp.org.shops.show.ordering.backlog',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.backlog",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Orders"),
                            "tooltip" => __("Orders"),
                            "icon"    => ["fal", "fa-shopping-cart"],
                            'root'    => 'grp.org.shops.show.ordering.orders.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.orders.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Channels"),
                            "tooltip" => __("Orders by platform and sales channel"),
                            "icon"    => ["fal", "fa-code-branch"],
                            'root'    => 'grp.org.shops.show.ordering.channels.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.channels.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Invoices"),
                            "tooltip" => __("Invoices"),
                            "icon"    => ["fal", "fa-file-invoice-dollar"],
                            'root'    => 'grp.org.shops.show.ordering.invoices.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.invoices.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        ...(IndexExportsWithoutOurShipment::appliesTo($shop->organisation) ? [[
                            "label"   => __("Export proofs"),
                            "tooltip" => __("Zero-rated exports the customer's own courier took, and their proof of export"),
                            "icon"    => ["fal", "fa-passport"],
                            'root'    => 'grp.org.shops.show.ordering.export_proof.',
                            "route"   => [
                                "name"       => IndexExportsWithoutOurShipment::SHOP_ROUTE,
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ]] : []),
                        [
                            "label"   => __("Delivery notes"),
                            "tooltip" => __("Delivery notes"),
                            "icon"    => ["fal", "fa-truck"],
                            'root'    => 'grp.org.shops.show.ordering.delivery-notes.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.delivery-notes.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Returns"),
                            "tooltip" => __("Returns"),
                            "icon"    => ["fal", "fa-exchange"],
                            'root'    => 'grp.org.shops.show.ordering.return_delivery_notes.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.return_delivery_notes.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Couriers"),
                            "tooltip" => __("Couriers"),
                            "icon"    => ["fal", "fa-shipping-fast"],
                            'root'    => 'grp.org.shops.show.ordering.couriers.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.couriers.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                        [
                            "label"   => __("Abandoned Checkouts"),
                            "tooltip" => __("Abandoned Checkouts"),
                            "icon"    => ["fal", "fa-shopping-cart"],
                            'root'    => 'grp.org.shops.show.ordering.checkout_abandonments.',
                            "route"   => [
                                "name"       => "grp.org.shops.show.ordering.checkout_abandonments.index",
                                "parameters" => [$shop->organisation->slug, $shop->slug],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if (in_array($shop->type, [ShopTypeEnum::B2B, ShopTypeEnum::DROPSHIPPING], true) && $user->hasAnyPermission(["crm.$shop->id.view", "orders.$shop->id.view"])) {
            $navigation["claims"] = [
                "root"    => "grp.org.shops.show.claims.",
                "label"   => __("Claims"),
                "icon"    => ["fal", "fa-box-fragile"],
                "route"   => [
                    "name"       => "grp.org.shops.show.claims.dashboard",
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [
                        [
                            "label"   => __("Dashboard"),
                            "icon"    => ["fal", "fa-tachometer-alt"],
                            "root"    => "grp.org.shops.show.claims.dashboard",
                            "route"   => ["name" => "grp.org.shops.show.claims.dashboard", "parameters" => [$shop->organisation->slug, $shop->slug]],
                        ],
                        [
                            "label"   => __("Pending"),
                            "icon"    => ["fal", "fa-hourglass-half"],
                            "root"    => "grp.org.shops.show.claims.pending",
                            "route"   => ["name" => "grp.org.shops.show.claims.pending", "parameters" => [$shop->organisation->slug, $shop->slug]],
                        ],
                        [
                            "label"   => __("Done"),
                            "icon"    => ["fal", "fa-archive"],
                            "root"    => "grp.org.shops.show.claims.done",
                            "route"   => ["name" => "grp.org.shops.show.claims.done", "parameters" => [$shop->organisation->slug, $shop->slug]],
                        ],
                    ],
                ],
            ];
        }

        $navigation["tasks"] = [
            "label"   => __("Tasks"),
            "icon"    => ["fal", "fa-tasks"],
            "root"    => "grp.org.shops.show.tasks.",
            "route"   => [
                "name"       => "grp.org.shops.show.tasks.index",
                "parameters" => [$shop->organisation->slug, $shop->slug],
            ],
            "topMenu" => [
                "subSections" => [
                    [
                        "label" => __("My tasks"),
                        "icon"  => ["fal", "fa-tasks"],
                        "root"  => "grp.org.shops.show.tasks.index",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.index",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("All"),
                        "icon"  => ["fal", "fa-list"],
                        "root"  => "grp.org.shops.show.tasks.list_all",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.list_all",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("To review & publish"),
                        "icon"  => ["fal", "fa-clipboard-check"],
                        "root"  => "grp.org.shops.show.tasks.review",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.review",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("Board"),
                        "icon"  => ["fal", "fa-columns"],
                        "root"  => "grp.org.shops.show.tasks.board",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.board",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("ETA map"),
                        "icon"  => ["fal", "fa-calendar-alt"],
                        "root"  => "grp.org.shops.show.tasks.eta_map",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.eta_map",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("Reports"),
                        "icon"  => ["fal", "fa-chart-line"],
                        "root"  => "grp.org.shops.show.tasks.reports",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.reports",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("Covering"),
                        "icon"  => ["fal", "fa-user-friends"],
                        "root"  => "grp.org.shops.show.tasks.covering",
                        "route" => [
                            "name"       => "grp.org.shops.show.tasks.covering",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                ],
            ],
        ];

        $navigation["tickets"] = [
            "label"   => __("Tickets"),
            "icon"    => ["fal", "fa-life-ring"],
            "root"    => "grp.org.shops.show.tickets.",
            "route"   => [
                "name"       => "grp.org.shops.show.tickets.board",
                "parameters" => [$shop->organisation->slug, $shop->slug],
            ],
            "topMenu" => [
                "subSections" => [
                    [
                        "label" => __("Board"),
                        "icon"  => ["fal", "fa-columns"],
                        "root"  => "grp.org.shops.show.tickets.board",
                        "route" => [
                            "name"       => "grp.org.shops.show.tickets.board",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("Overview"),
                        "icon"  => ["fal", "fa-tachometer-alt"],
                        "root"  => "grp.org.shops.show.tickets.index",
                        "route" => [
                            "name"       => "grp.org.shops.show.tickets.index",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    [
                        "label" => __("Ticket List"),
                        "icon"  => ["fal", "fa-list"],
                        "root"  => "grp.org.shops.show.tickets.list",
                        "route" => [
                            "name"       => "grp.org.shops.show.tickets.list",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                    ...(Ticket::canCheckQa($user) ? [[
                        "label" => __("QA List"),
                        "icon"  => ["fal", "fa-vial"],
                        "root"  => "grp.org.shops.show.tickets.qa_list",
                        "route" => [
                            "name"       => "grp.org.shops.show.tickets.qa_list",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ]] : []),
                    [
                        "label" => __("Reports"),
                        "icon"  => ["fal", "fa-chart-line"],
                        "root"  => "grp.org.shops.show.tickets.reports",
                        "route" => [
                            "name"       => "grp.org.shops.show.tickets.reports",
                            "parameters" => [$shop->organisation->slug, $shop->slug],
                        ],
                    ],
                ],
            ],
        ];

        if ($user->hasPermissionTo("supervisor-products.$shop->id")) {
            $navigation['setting'] = [
                "root"    => "grp.org.shops.show.settings.",
                "icon"    => ["fal", "fa-sliders-h"],
                "label"   => __("Settings"),
                "route"   => [
                    "name"       => 'grp.org.shops.show.settings.edit',
                    "parameters" => [$shop->organisation->slug, $shop->slug],
                ],
                "topMenu" => [
                    "subSections" => [],
                ],
            ];
        }

        return $navigation;
    }

    /**
     * @return array<string, mixed>
     */
    private function aiSalesmanNavigation(Shop $shop): array
    {
        return [
            "root"    => "grp.org.shops.show.ai_salesman.",
            "icon"    => ["fal", "fa-hat-wizard"],
            "label"   => GetShoppingAssistantSettings::name($shop->website),
            "route"   => [
                "name"       => "grp.org.shops.show.ai_salesman.show",
                "parameters" => [$shop->organisation->slug, $shop->slug],
            ],
            "topMenu" => [],
        ];
    }
}
