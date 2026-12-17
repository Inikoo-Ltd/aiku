<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 18 Feb 2024 07:12:46 Central Standard Time, Mexico City, Mexico
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\UI\Grp\Layout;

use App\Models\Chat\ClaudeRoutine;
use App\Models\Chat\StaffMessageAccessRequest;
use App\Actions\Chat\UI\IndexChatAiAcceptance;
use App\Actions\Accounting\BankTransaction\UI\IndexBankIncoming;
use App\Actions\Goods\ProductDevelopment\ProductDevelopmentAccess;
use App\Actions\CRM\ShoppingAssistant\GetShoppingAssistantSettings;
use App\Actions\Dropshipping\UI\ShowDropshippingCommandCentre;
use App\Actions\Traits\Authorisations\WithShopPpcPermissions;
use App\Models\Helpers\Ticket;
use App\Models\SysAdmin\User;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsAction;

class GetGroupNavigation
{
    use AsAction;
    use WithShopPpcPermissions;

    public function handle(User $user): array
    {
        $groupNavigation = [];

        $groupNavigation['group'] = [
            'label'   => __('Group'),
            'icon'    => ['fal', 'fa-city'],
            'root'    => 'grp.dashboard.',
            'route'   => [
                'name' => 'grp.dashboard.show'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __("Catalogue"),
                        "tooltip" => __("Catalogue"),
                        "icon"    => ["fal", "fa-books"],
                        'root'    => 'grp.dashboard.catalogue.show',
                        "route"   => [
                            "name"       => 'grp.dashboard.catalogue.show',
                            "parameters" => [],
                        ],
                    ],
                    [
                        'label'   => __("Platform"),
                        "tooltip" => __("Platform"),
                        'icon'    => ['fal', 'fa-code-branch'],
                        'root'    => 'grp.dashboard.platforms.',
                        "route"   => [
                            "name"       => 'grp.dashboard.platforms.index',
                            "parameters" => [],
                        ],
                    ]
                ],
            ]
        ];
        $groupNavigation['tasks'] = [
            'label'   => __('Tasks'),
            'icon'    => ['fal', 'fa-tasks'],
            'root'    => 'grp.tasks.',
            'route'   => [
                'name' => 'grp.tasks.index',
            ],
            'topMenu' => [
                'subSections' => [
                    ['label' => __('My tasks'), 'icon' => ['fal', 'fa-tasks'], 'root' => 'grp.tasks.index', 'route' => ['name' => 'grp.tasks.index']],
                    ['label' => __('All'), 'icon' => ['fal', 'fa-list'], 'root' => 'grp.tasks.list_all', 'route' => ['name' => 'grp.tasks.list_all']],
                    ['label' => __('To review & publish'), 'icon' => ['fal', 'fa-clipboard-check'], 'root' => 'grp.tasks.review', 'route' => ['name' => 'grp.tasks.review']],
                    ['label' => __('Board'), 'icon' => ['fal', 'fa-columns'], 'root' => 'grp.tasks.board', 'route' => ['name' => 'grp.tasks.board']],
                    ['label' => __('ETA map'), 'icon' => ['fal', 'fa-calendar-alt'], 'root' => 'grp.tasks.eta_map', 'route' => ['name' => 'grp.tasks.eta_map']],
                    ['label' => __('Reports'), 'icon' => ['fal', 'fa-chart-line'], 'root' => 'grp.tasks.reports', 'route' => ['name' => 'grp.tasks.reports']],
                    ['label' => __('Covering'), 'icon' => ['fal', 'fa-user-friends'], 'root' => 'grp.tasks.covering', 'route' => ['name' => 'grp.tasks.covering']],
                ],
            ],
        ];

        $canSeeProductDevelopments = (new ProductDevelopmentAccess())->canSeeAny($user);
        if ($canSeeProductDevelopments) {
            $groupNavigation['product-developments'] = $this->getProductDevelopmentsNavs();
        }

        if ($user->hasAnyPermission(['goods.view','masters.view'])) {
            $groupNavigation['trade-units'] = $this->getTradeUnitsNavs();
        }

        if ($user->hasPermissionTo('masters.view')) {
            $groupNavigation['masters'] = $this->getMastersNavs();
        }

        if ($user->hasPermissionTo('goods.view')) {
            $groupNavigation['goods'] = $this->getMGoodsNavs();
        }

        if ($user->hasPermissionTo('supply-chain.view')) {
            $groupNavigation['supply-chain'] = $this->getSupplyChainNavs();
        }

        if ($user->hasPermissionTo('organisations.view')) {
            $groupNavigation['organisations'] = $this->getOrganisationsNavs();
        }

        $chatLabel = Ticket::canBeManagedBy($user) && $user->hasGroupAccess() ? __('CRM Chat') : __('Chat');

        $groupNavigation['chat'] = [
            'label'        => $chatLabel,
            'tooltip'      => $chatLabel,
            'icon'         => ['fal', 'fa-comment-alt'],
            'root'         => 'grp.chat.',
            'excludeRoots' => ['grp.chat.staff.'],
            'route'        => [
                'name' => 'grp.chat.reports',
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('Customer Inbox'),
                        'tooltip' => __('Customer Inbox'),
                        'icon'    => ['fal', 'fa-inbox'],
                        'root'    => 'grp.chat.inbox',
                        'route'   => [
                            'name' => 'grp.chat.inbox',
                        ],
                    ],
                    ...($user->hasGroupAccess() ? [[
                        'label'   => __('AI assist'),
                        'tooltip' => __('AI assist'),
                        'icon'    => ['fal', 'fa-robot'],
                        'root'    => 'grp.chat.ai.',
                        'route'   => [
                            'name' => 'grp.chat.ai.dashboard',
                        ],
                    ]] : []),
                    [
                        'label'   => __('Reports'),
                        'tooltip' => __('Reports'),
                        'icon'    => ['fal', 'fa-chart-line'],
                        'root'    => 'grp.chat.reports',
                        'route'   => [
                            'name' => 'grp.chat.reports',
                        ],
                    ],
                    // [
                    //     'label'   => __('Agents'),
                    //     'tooltip' => __('Agents'),
                    //     'icon'    => ['fal', 'fa-headset'],
                    //     'root'    => 'grp.chat.agents.',
                    //     'route'   => [
                    //         'name' => 'grp.chat.agents.show',
                    //     ],
                    // ],
                ],
            ],
        ];

        if (ShowDropshippingCommandCentre::visibleShops($user->group, $user)->isNotEmpty()) {
            $groupNavigation['dropshipping'] = [
                'label' => __('Dropshipping'),
                'icon'  => ['fal', 'fa-parachute-box'],
                'root'  => 'grp.dropshipping.',
                'route' => [
                    'name' => 'grp.dropshipping.dashboard',
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label' => __('Overview'),
                            'icon'  => ['fal', 'fa-tachometer-alt'],
                            'root'  => 'grp.dropshipping.dashboard',
                            'route' => ['name' => 'grp.dropshipping.dashboard'],
                        ],
                    ],
                ],
            ];
        }

        if (app()->isLocal()) {
            $groupNavigation['sales-channels'] = $this->getSalesChannelsNavs();
        }

        if ($user->hasGroupAccess()) {
            $groupNavigation['website'] = $this->getWebsiteNavs($this->canViewGroupSeo($user), $this->canViewHostedVideos($user));
        }

        if ($this->canViewGroupSeo($user)) {
            $groupNavigation['seo'] = $this->getSeoNavs();
        }

        if ($user->hasPermissionTo('group-overview')) {
            $groupNavigation['overview'] = $this->getOverviewNavs();

            $groupNavigation['dispatching'] = [
                'label'   => __('Dispatching'),
                'icon'    => ['fal', 'fa-conveyor-belt-alt'],
                'root'    => 'grp.dispatching.',
                'route'   => [
                    'name' => 'grp.dispatching.show'
                ],
                'topMenu' => [],
            ];
        }


        if (\App\Models\Catalogue\Shop::pluck('id')->contains(fn ($shopId) => $user->authTo("marketing.$shopId.view"))) {
            $groupNavigation['marketing'] = [
                'label'   => __('Group Marketing'),
                'icon'    => ['fal', 'fa-bullhorn'],
                'root'    => 'grp.marketing.',
                'route'   => [
                    'name' => 'grp.marketing.dashboard',
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label' => __('Group Marketing'),
                            'icon'  => ['fal', 'fa-bullhorn'],
                            'root'  => 'grp.marketing.dashboard',
                            'roots' => ['grp.marketing.channels.', 'grp.marketing.social_media.'],
                            'route' => [
                                'name' => 'grp.marketing.dashboard',
                            ],
                        ],
                        [
                            'label' => __('Info websites'),
                            'icon'  => ['fal', 'fa-globe'],
                            'root'  => 'grp.marketing.info_websites.',
                            'route' => [
                                'name' => 'grp.marketing.info_websites.index',
                            ],
                        ],
                    ],
                ],
            ];
        }

        if (IndexBankIncoming::accountingOrganisations($user->group, $user)->isNotEmpty()) {
            $groupNavigation['financials'] = [
                'label'   => __('Financials'),
                'icon'    => ['fal', 'fa-file-invoice-dollar'],
                'root'    => 'grp.financials.',
                'route'   => [
                    'name' => 'grp.financials.dashboard',
                ],
                'topMenu' => [
                    'subSections' => [
                        [
                            'label'   => null,
                            'tooltip' => __('Dashboard'),
                            'icon'    => ['fal', 'fa-tachometer-alt'],
                            'root'    => 'grp.financials.dashboard',
                            'route'   => [
                                'name' => 'grp.financials.dashboard',
                            ],
                        ],
                        [
                            'label' => __('Bank'),
                            'icon'  => ['fal', 'fa-university'],
                            'root'  => 'grp.financials.bank_incoming.',
                            'roots' => ['grp.financials.bank_outgoing.'],
                            'route' => [
                                'name' => 'grp.financials.bank_incoming.index',
                            ],
                            'parts' => [
                                ['label' => __('In'), 'root' => 'grp.financials.bank_incoming.', 'route' => ['name' => 'grp.financials.bank_incoming.index']],
                                ['label' => __('Out'), 'root' => 'grp.financials.bank_outgoing.', 'route' => ['name' => 'grp.financials.bank_outgoing.index']],
                            ],
                        ],
                        [
                            'label' => __('Cash'),
                            'icon'  => ['fal', 'fa-coins'],
                            'root'  => 'grp.financials.cash.',
                            'roots' => ['grp.financials.cash_flow.'],
                            'route' => [
                                'name' => 'grp.financials.cash.index',
                            ],
                        ],
                        [
                            'label' => __('Payouts'),
                            'icon'  => ['fal', 'fa-hand-holding-box'],
                            'root'  => 'grp.financials.payouts.',
                            'route' => [
                                'name' => 'grp.financials.payouts.index',
                            ],
                        ],
                        [
                            'label'   => __('Payment methods'),
                            'icon'    => ['fal', 'fa-credit-card'],
                            'root'  => 'grp.financials.payment_methods.',
                            'route' => [
                                'name' => 'grp.financials.payment_methods.index',
                            ],
                        ],
                        [
                            'label' => __('Receivables'),
                            'icon'  => ['fal', 'fa-hand-holding-usd'],
                            'root'  => 'grp.financials.receivables.',
                            'route' => [
                                'name' => 'grp.financials.receivables.index',
                            ],
                        ],
                        [
                            'label' => __('Payables'),
                            'icon'  => ['fal', 'fa-file-invoice'],
                            'root'  => 'grp.financials.payables.',
                            'route' => [
                                'name' => 'grp.financials.payables.index',
                            ],
                        ],
                        [
                            'label' => __('Profit and loss'),
                            'icon'  => ['fal', 'fa-balance-scale'],
                            'root'  => 'grp.financials.profit_and_loss.',
                            'route' => [
                                'name' => 'grp.financials.profit_and_loss.index',
                            ],
                        ],
                    ],
                ],
            ];
        }

        $groupNavigation['tickets'] = [
            'label'   => __('Tickets'),
            'icon'    => ['fal', 'fa-life-ring'],
            'root'    => 'grp.tickets.',
            'route'   => [
                'name' => 'grp.tickets.board',
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label' => __('Board'),
                        'icon'  => ['fal', 'fa-columns'],
                        'root'  => 'grp.tickets.board',
                        'route' => [
                            'name' => 'grp.tickets.board',
                        ],
                    ],
                    [
                        'label' => __('Overview'),
                        'icon'  => ['fal', 'fa-tachometer-alt'],
                        'root'  => 'grp.tickets.index',
                        'route' => [
                            'name' => 'grp.tickets.index',
                        ],
                    ],
                    [
                        'label' => __('Ticket List'),
                        'icon'  => ['fal', 'fa-list'],
                        'root'  => 'grp.tickets.list',
                        'route' => [
                            'name' => 'grp.tickets.list',
                        ],
                    ],
                    ...(Ticket::canCheckQa($user) ? [[
                        'label' => __('QA List'),
                        'icon'  => ['fal', 'fa-vial'],
                        'root'  => 'grp.tickets.qa_list',
                        'route' => [
                            'name' => 'grp.tickets.qa_list',
                        ],
                    ]] : []),
                    [
                        'label' => __('Reports'),
                        'icon'  => ['fal', 'fa-chart-line'],
                        'root'  => 'grp.tickets.reports',
                        'route' => [
                            'name' => 'grp.tickets.reports',
                        ],
                    ],
                ],
            ],
        ];

        $groupNavigation['projects'] = [
            'label'   => __('Projects'),
            'icon'    => ['fal', 'fa-project-diagram'],
            'root'    => 'grp.projects.',
            'route'   => [
                'name' => 'grp.projects.index',
            ],
            'topMenu' => [
                'subSections' => [
                    ['label' => __('Projects'), 'icon' => ['fal', 'fa-project-diagram'], 'root' => 'grp.projects.', 'route' => ['name' => 'grp.projects.index']],
                ],
            ],
        ];

        $isVerbaAdmin         = $user->authTo(\App\Enums\SysAdmin\Authorisation\GroupPermissionsEnum::VERBA_ADMIN->value);
        $isMessageAccessAdmin = StaffMessageAccessRequest::isOwnGroupAdmin($user);

        $groupNavigation['verba'] = [
            'label'   => __('Verba'),
            'tooltip' => __('Verba'),
            'icon'    => ['fal', 'fa-comments'],
            'root'    => 'grp.chat.staff.',
            'route'   => [
                'name' => 'grp.chat.staff.feed',
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => 'V·Ops',
                        'tooltip' => __('V·Ops: your chats about orders, deliveries, picking, customers and tasks'),
                        'icon'    => ['fal', 'fa-shopping-cart'],
                        'root'    => 'grp.chat.staff.ops.',
                        'route'   => [
                            'name' => 'grp.chat.staff.ops.index',
                        ],
                    ],
                    [
                        'label'   => 'Verbs (DMs)',
                        'tooltip' => __('Verba directs: direct messages and group chats'),
                        'icon'    => ['fal', 'fa-comments'],
                        'root'    => 'grp.chat.staff.index',
                        'roots'   => ['grp.chat.staff.show'],
                        'route'   => [
                            'name' => 'grp.chat.staff.index',
                        ],
                    ],
                    [
                        'label'   => 'V·Desks',
                        'tooltip' => __('V·Desks: channels, public and private'),
                        'icon'    => ['fal', 'fa-hashtag'],
                        'root'    => 'grp.chat.staff.slack.',
                        'roots'   => ['grp.chat.staff.groups.'],
                        'route'   => [
                            'name' => 'grp.chat.staff.slack.index',
                        ],
                    ],
                    ...(!$user->isVerbaGuest() ? [[
                        'label'      => null,
                        'alignRight' => true,
                        'tooltip' => __('People'),
                        'icon'    => ['fal', 'fa-address-book'],
                        'root'    => 'grp.chat.staff.people.',
                        'route'   => [
                            'name' => 'grp.chat.staff.people.index',
                        ],
                    ]] : []),
                    ...($user->hasGroupAccess() ? [[
                        'label'      => null,
                        'alignRight' => true,
                        'tooltip' => __('Analytics'),
                        'icon'    => ['fal', 'fa-chart-line'],
                        'root'    => 'grp.chat.staff.reports',
                        'route'   => [
                            'name' => 'grp.chat.staff.reports',
                        ],
                    ]] : []),
                    ...($isVerbaAdmin || $isMessageAccessAdmin ? [[
                        'label'      => null,
                        'alignRight' => true,
                        'tooltip' => __('Settings'),
                        'icon'    => ['fal', 'fa-cog'],
                        'root'    => 'grp.chat.staff.settings.',
                        'roots'   => ['grp.chat.staff.access.'],
                        'route'   => [
                            'name' => $isVerbaAdmin ? 'grp.chat.staff.settings.index' : 'grp.chat.staff.access.index',
                        ],
                    ]] : []),
                ],
            ],
        ];

        $groupNavigation['ai'] = [
            'label'   => 'Aura & AI',
            'tooltip' => __('AI spend and usage'),
            'icon'    => ['fal', 'fa-robot'],
            'root'    => 'grp.ai.',
            'route'   => [
                'name' => 'grp.ai.dashboard',
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('Dashboard'),
                        'tooltip' => __('AI spend and usage'),
                        'icon'    => ['fal', 'fa-tachometer-alt'],
                        'root'    => 'grp.ai.dashboard',
                        'route'   => ['name' => 'grp.ai.dashboard', 'parameters' => []],
                    ],
                    [
                        'label'   => __('Spending'),
                        'tooltip' => __('AI spend by model and by feature'),
                        'icon'    => ['fal', 'fa-coins'],
                        'root'    => 'grp.ai.spending',
                        'roots'   => ['grp.ai.features.'],
                        'route'   => ['name' => 'grp.ai.spending', 'parameters' => []],
                    ],
                    [
                        'label'   => __('Claude accounts'),
                        'tooltip' => __('The Claude subscriptions, the jobs they run and what each run used'),
                        'icon'    => ['fab', 'fa-anthropic'],
                        'root'    => 'grp.ai.claude.',
                        'route'   => ['name' => 'grp.ai.claude.dashboard', 'parameters' => []],
                    ],
                    ...(ClaudeRoutine::canBeManagedBy($user) ? [[
                        'label'   => __('Verba agents'),
                        'tooltip' => __('The agents people mention in Verba chats'),
                        'icon'    => ['fal', 'fa-robot'],
                        'root'    => 'grp.ai.verba_agents.',
                        'route'   => ['name' => 'grp.ai.verba_agents.index', 'parameters' => []],
                    ]] : []),
                    ...($this->canViewGroupShoppingAssistant($user) ? [[
                        'label'   => GetShoppingAssistantSettings::nameInGroup($user->group_id),
                        'tooltip' => __('What the AI shopping assistant did for sales on every website'),
                        'icon'    => ['fal', 'fa-hat-wizard'],
                        'root'    => 'grp.ai.shopping_assistant.',
                        'route'   => ['name' => 'grp.ai.shopping_assistant.show', 'parameters' => []],
                    ]] : []),
                    ...(IndexChatAiAcceptance::make()->supervisedShopIds($user)->isNotEmpty() ? [[
                        'label'   => 'Aura',
                        'tooltip' => __('What customer service asked Aura from the reply box'),
                        'icon'    => ['fal', 'fa-comment-dots'],
                        'root'    => 'grp.ai.aura.',
                        'route'   => ['name' => 'grp.ai.aura.questions', 'parameters' => []],
                    ]] : []),
                ],
            ],
        ];

        $groupNavigation['devops'] = [
            'label'   => __('Devops'),
            'tooltip' => __('Application Performance Monitoring'),
            'icon'    => ['fal', 'fa-server'],
            'root'    => 'grp.devops.',
            'route'   => [
                'name' => 'grp.devops.servers.index',
            ],
            'topMenu' => [
                'subSections' => [
                    ['label' => __('Servers'), 'icon' => ['fal', 'fa-server'], 'root' => 'grp.devops.servers.', 'route' => ['name' => 'grp.devops.servers.index']],
                    ['label' => __('Delivery'), 'icon' => ['fal', 'fa-rocket'], 'root' => 'grp.devops.delivery', 'route' => ['name' => 'grp.devops.delivery']],
                    ['label' => __('Telemetry'), 'icon' => ['fal', 'fa-chart-line'], 'root' => 'grp.devops.telemetry', 'route' => ['name' => 'grp.devops.telemetry']],
                    ['label' => __('Usage'), 'icon' => ['fal', 'fa-mouse-pointer'], 'root' => 'grp.devops.usage', 'route' => ['name' => 'grp.devops.usage']],
                    ['label' => __('Apps'), 'icon' => ['fal', 'fa-mobile'], 'root' => 'grp.devops.apps', 'route' => ['name' => 'grp.devops.apps']],
                ],
            ],
        ];

        if ($user->hasPermissionTo('sysadmin.view')) {
            $groupNavigation['sysadmin'] = $this->getSysAdminNavs();
        }

        if (!$user->hasGroupAccess()) {
            $modules = $user->worksOnlyForAgents() ? ['tickets', 'verba'] : ['tickets', 'projects', 'financials', 'verba'];
            if ($canSeeProductDevelopments) {
                $modules[] = 'product-developments';
            }

            return Arr::only($groupNavigation, $user->canViewSales() ? ['dashboard', ...$modules] : $modules);
        }

        return $groupNavigation;
    }

    private function getProductDevelopmentsNavs(): array
    {
        return [
            'label'   => __('R&D'),
            'icon'    => ['fal', 'fa-lightbulb-on'],
            'root'    => 'grp.product_developments.',
            'route'   => [
                'name' => 'grp.product_developments.index',
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label' => __('List'),
                        'icon'  => ['fal', 'fa-list'],
                        'root'  => 'grp.product_developments.index',
                        'route' => ['name' => 'grp.product_developments.index', 'parameters' => []],
                    ],
                    [
                        'label' => __('Board'),
                        'icon'  => ['fal', 'fa-columns'],
                        'root'  => 'grp.product_developments.board',
                        'route' => ['name' => 'grp.product_developments.board', 'parameters' => []],
                    ],
                    [
                        'label' => __('Waiting on me'),
                        'icon'  => ['fal', 'fa-hourglass-half'],
                        'root'  => 'grp.product_developments.waiting_on_me',
                        'route' => ['name' => 'grp.product_developments.waiting_on_me', 'parameters' => []],
                    ],
                ],
            ],
        ];
    }

    private function getTradeUnitsNavs(): array
    {
        return [
            'label'   => __('Trade Units'),
            'icon'    => ['fal', 'fa-atom'],
            'root'    => 'grp.trade_units.',
            'route'   => [
                'name' => 'grp.trade_units.dashboard'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label' => __('Trade Units'),
                        'icon'  => ['fal', 'fa-atom'],
                        'root'  => 'grp.trade_units.units.',
                        'route' => [
                            'name'       => 'grp.trade_units.units.active',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Trade Unit Families'),
                        'icon'  => ['fal', 'fa-atom-alt'],
                        'root'  => 'grp.trade_units.families.',
                        'route' => [
                            'name'       => 'grp.trade_units.families.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Brands'),
                        'icon'  => ['fal', 'fa-copyright'],
                        'root'  => 'grp.trade_units.brands.',
                        'route' => [
                            'name'       => 'grp.trade_units.brands.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Tags'),
                        'icon'  => ['fal', 'fa-tags'],
                        'root'  => 'grp.trade_units.tags.',
                        'route' => [
                            'name'       => 'grp.trade_units.tags.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Barcodes'),
                        'icon'  => ['fal', 'fa-barcode'],
                        'root'  => 'grp.trade_units.barcodes.',
                        'route' => [
                            'name'       => 'grp.trade_units.barcodes.index',
                            'parameters' => []
                        ]
                    ],
                ]
            ]
        ];
    }

    private function getMastersNavs(): array
    {
        return [
            'label'   => __('Masters'),
            'icon'    => ['fab', 'fa-octopus-deploy'],
            'root'    => 'grp.masters.',
            'route'   => [
                'name' => 'grp.masters.dashboard'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __("Master Catalogue"),
                        "tooltip" => __("Master Catalogue"),
                        "icon"    => ["fab", "fa-octopus-deploy"],
                        'root'    => 'grp.masters.dashboard',
                        "route"   => [
                            "name"       => 'grp.masters.dashboard',
                            "parameters" => [],
                        ],
                    ],
                    [
                        'label' => __('Master Shops'),
                        'tooltip' => __('Master shops'),
                        'icon'  => ['fal', 'fa-store-alt'],
                        'root'  => 'grp.masters.master_shops.',
                        'route' => [
                            'name'       => 'grp.masters.master_shops.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label'   => __('Competitors'),
                        'tooltip' => __('Competitor prices'),
                        'icon'    => ['fal', 'fa-binoculars'],
                        'root'    => 'grp.masters.competitors.',
                        'route'   => [
                            'name'       => 'grp.masters.competitors.dashboard',
                            'parameters' => []
                        ]
                    ],
                ]
            ]

        ];
    }

    private function getMGoodsNavs(): array
    {
        return [
            'label'   => __('Goods'),
            'icon'    => ['fal', 'fa-cloud-rainbow'],
            'root'    => 'grp.goods.',
            'route'   => [
                'name' => 'grp.goods.dashboard'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label' => __('Master SKOs families'),
                        'icon'  => ['fal', 'fa-rainbow'],
                        'root'  => 'grp.goods.stock-families.',
                        'route' => [
                            'name'       => 'grp.goods.stock-families.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Master SKOs'),
                        'icon'  => ['fal', 'fa-cloud-rainbow'],
                        'root'  => 'grp.goods.stocks.',
                        'route' => [
                            'name'       => 'grp.goods.stocks.active_stocks.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Ingredients'),
                        'icon'  => ['fal', 'fa-apple-crate'],
                        'root'  => 'grp.goods.ingredients.',
                        'route' => [
                            'name'       => 'grp.goods.ingredients.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label' => __('Tariff codes'),
                        'icon'  => ['fal', 'fa-globe'],
                        'root'  => 'grp.goods.tariff_codes.',
                        'route' => [
                            'name'       => 'grp.goods.tariff_codes.index',
                            'parameters' => []
                        ]
                    ],
                ]
            ]

        ];
    }

    private function getSupplyChainNavs(): array
    {
        return [
            'label'   => __('Supply Chain'),
            'icon'    => ['fal', 'fa-box-usd'],
            'root'    => 'grp.supply-chain.',
            'route'   => [
                'name' => 'grp.supply-chain.overview'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label' => __('Overview'),
                        'icon'  => ['fal', 'fa-chart-network'],
                        'root'  => 'grp.supply-chain.overview',
                        'route' => [
                            'name' => 'grp.supply-chain.overview',
                        ]
                    ],
                    [
                        'label' => __('PO Overview'),
                        'icon'  => ['fal', 'fa-route'],
                        'root'  => 'grp.supply-chain.dashboard',
                        'route' => [
                            'name' => 'grp.supply-chain.dashboard',
                        ]
                    ],
                    [
                        'label' => __('Agents'),
                        'icon'  => ['fal', 'fa-people-arrows'],
                        'root'  => 'grp.supply-chain.agents.',
                        'route' => [
                            'name' => 'grp.supply-chain.agents.index',
                        ]
                    ],
                    [
                        'label' => __('Suppliers'),
                        'icon'  => ['fal', 'fa-person-dolly'],
                        'root'  => 'grp.supply-chain.suppliers.',
                        'route' => [
                            'name'       => 'grp.supply-chain.suppliers.index',
                            'parameters' => [
                                '_query' => [
                                    'sort' => 'code',
                                ],
                            ],
                        ]
                    ],
                    [
                        'label' => __('Supplier Products'),
                        'icon'  => ['fal', 'fa-box-usd'],
                        'root'  => 'grp.supply-chain.supplier_products.',
                        'route' => [
                            'name' => 'grp.supply-chain.supplier_products.index',
                        ]
                    ],
                    [
                        'label' => __('Submissions'),
                        'icon'  => ['fal', 'fa-inbox-in'],
                        'root'  => 'grp.supply-chain.supplier_submissions.',
                        'badge' => 'supplier_submissions_received_count',
                        'route' => [
                            'name' => 'grp.supply-chain.supplier_submissions.index',
                        ]
                    ],
                    [
                        'label' => __('Portal activity'),
                        'icon'  => ['fal', 'fa-sign-in-alt'],
                        'root'  => 'grp.supply-chain.supplier_portal_activity.',
                        'route' => [
                            'name' => 'grp.supply-chain.supplier_portal_activity.index',
                        ]
                    ],
                    [
                        'label' => __('Supplier Agreement'),
                        'icon'  => ['fal', 'fa-file-signature'],
                        'root'  => 'grp.supply-chain.supplier_agreement.',
                        'route' => [
                            'name' => 'grp.supply-chain.supplier_agreement.index',
                        ]
                    ],

                ]
            ]
        ];
    }

    private function getOrganisationsNavs(): array
    {
        return [
            'label'   => __('Organisations'),
            'icon'    => ['fal', 'fa-building'],
            'root'    => 'grp.organisations.',
            'route'   => [
                'name' => 'grp.organisations.index'
            ],
            'topMenu' => []
        ];
    }

    private function getSalesChannelsNavs(): array
    {
        return [
            'label'   => __('Sales Channels'),
            'icon'    => ['fal', 'fa-store'],
            'root'    => 'grp.sales_channels.',
            'route'   => [
                'name' => 'grp.sales_channels.index'
            ],
            'topMenu' => []
        ];
    }

    private function getWebsiteNavs(bool $canViewGroupSeo, bool $canViewHostedVideos): array
    {
        return [
            'label'   => __('WebOps'),
            'icon'    => ['fal', 'fa-globe'],
            'root'    => 'grp.websites.',
            'route'   => [
                'name' => 'grp.websites.index'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('Web Cache'),
                        'tooltip' => __('Edge traffic and cache of every live website'),
                        'icon'    => ['fal', 'fa-tachometer-alt-fast'],
                        'root'    => 'grp.websites.index',
                        'route'   => [
                            'name'       => 'grp.websites.index',
                            'parameters' => []
                        ]
                    ],
                    ...(!$canViewHostedVideos ? [] : [
                    [
                        'label'   => __('Videos'),
                        'tooltip' => __('Videos of the websites, with the pages that show them'),
                        'icon'    => ['fal', 'fa-video'],
                        'root'    => 'grp.websites.videos',
                        'route'   => [
                            'name'       => 'grp.websites.videos.index',
                            'parameters' => []
                        ]
                    ],
                    ]),
                    ...(!$canViewGroupSeo ? [] : [
                    [
                        'label'   => __('Google Tag Manager'),
                        'tooltip' => __('Google Tag Manager accounts and containers of the group'),
                        'icon'    => ['fal', 'fa-tags'],
                        'root'    => 'grp.websites.google_tag_manager',
                        'route'   => [
                            'name'       => 'grp.websites.google_tag_manager.index',
                            'parameters' => []
                        ]
                    ],
                    ]),
                ]
            ]
        ];
    }

    /**
     * The SEO menu (INI-708): the SEO team's tools for every SEO site, internal and external.
     */
    private function getSeoNavs(): array
    {
        return [
            'label'   => __('SEO'),
            'icon'    => ['fal', 'fa-search'],
            'root'    => 'grp.seo.',
            'route'   => [
                'name' => 'grp.seo.sites.index'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('Sites'),
                        'tooltip' => __('Every SEO site, ours and external, with its labels, last audit and Overview'),
                        'icon'    => ['fal', 'fa-globe'],
                        'root'    => 'grp.seo.sites.',
                        'route'   => [
                            'name'       => 'grp.seo.sites.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label'   => __('Site crawler'),
                        'tooltip' => __('Audit crawls of every SEO site: every URL, link and issue'),
                        'icon'    => ['fal', 'fa-spider'],
                        'root'    => 'grp.seo.crawler.',
                        'route'   => [
                            'name'       => 'grp.seo.crawler.index',
                            'parameters' => []
                        ]
                    ],
                    [
                        'label'   => __('API usage'),
                        'tooltip' => __('SEO API spend against the monthly budget'),
                        'icon'    => ['fal', 'fa-tachometer-alt'],
                        'root'    => 'grp.seo.api_usage',
                        'route'   => [
                            'name'       => 'grp.seo.api_usage',
                            'parameters' => []
                        ]
                    ],
                ]
            ]
        ];
    }

    private function getOverviewNavs(): array
    {
        return [
            'label'   => __('Overview'),
            'icon'    => ['fal', 'fa-mountains'],
            'root'    => 'grp.overview.',
            'route'   => [
                'name' => 'grp.overview.hub'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('Top Customers'),
                        'icon'    => ['fal', 'fa-trophy'],
                        'root'    => 'grp.overview.crm.customers.top_customers',
                        'route'   => [
                            'name'       => 'grp.overview.crm.customers.top_customers',
                            'parameters' => []
                        ]
                    ],
                ]
            ]
        ];
    }

    private function getSysAdminNavs(): array
    {
        return [
            'label'   => __('Sysadmin'),
            'icon'    => ['fal', 'fa-users-cog'],
            'root'    => 'grp.sysadmin.',
            'route'   => [
                'name' => 'grp.sysadmin.dashboard'
            ],
            'topMenu' => [
                'subSections' => [
                    [
                        'label'   => __('System Administration'),
                        'tooltip' => __('System Administration'),
                        'icon'    => ['fal', 'fa-users-cog'],
                        'root'    => 'grp.sysadmin.dashboard',
                        'route'   => [
                            'name' => 'grp.sysadmin.dashboard',
                        ]
                    ],
                    [
                        'label' => __('Users'),
                        'icon'  => ['fal', 'fa-user-circle'],
                        'root'  => 'grp.sysadmin.users.',
                        'route' => [
                            'name' => 'grp.sysadmin.users.index',
                        ]
                    ],
                    [
                        'label' => __('Guests'),
                        'icon'  => ['fal', 'fa-user-alien'],
                        'root'  => 'grp.sysadmin.guests.',
                        'route' => [
                            'name' => 'grp.sysadmin.guests.index',
                        ]
                    ],
                    [
                        'label' => __('System Analytics'),
                        'icon'  => ['fal', 'fa-analytics'],
                        'root'  => 'grp.sysadmin.analytics.',
                        'route' => [
                            'name' => 'grp.sysadmin.analytics.dashboard',
                        ]
                    ],
                ]
            ]
        ];
    }
}
