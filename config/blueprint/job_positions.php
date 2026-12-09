<?php

/*
 *  Author: Raul Perusquia <raul@inikoo.com>
 *  Created: Thu, 03 Feb 2022 18:34:27 Malaysia Time, Kuala Lumpur, Malaysia
 *  Copyright (c) 2022, Inikoo
 *  Version 4.0
 */

use App\Enums\HumanResources\JobPosition\JobPositionScopeEnum;
use App\Enums\Catalogue\Shop\ShopTypeEnum;
use App\Enums\SysAdmin\Authorisation\RolesEnum;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;

return [

    'positions' => [
        'group-admin' => [
            'code'               => 'group-admin',
            'name'               => 'Group Administrator',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'group admin',
            'roles'              => [
                RolesEnum::GROUP_ADMIN
            ],
            'organisation_types' => []
        ],
        'sys-admin'   => [
            'code'               => 'sys-admin',
            'name'               => 'System Administrator',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'sysadmin',
            'roles'              => [
                RolesEnum::SYSTEM_ADMIN
            ],
            'organisation_types' => []
        ],
        'gp-wm'       => [
            'code'               => 'gp-wm',
            'name'               => 'Group Webmaster',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'webmaster',
            'roles'              => [
                RolesEnum::GROUP_WEBMASTER
            ],
            'organisation_types' => []
        ],
        'gp-verba'    => [
            'code'               => 'gp-verba',
            'name'               => 'Verba admin',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'verba',
            'roles'              => [
                RolesEnum::VERBA_ADMIN
            ],
            'organisation_types' => []
        ],
        'gp-hd'       => [
            'code'               => 'gp-hd',
            'name'               => 'Engineer',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'help-desk',
            'roles'              => [
                RolesEnum::HELP_DESK_CLERK
            ],
            'organisation_types' => []
        ],
        'gp-hd-m'     => [
            'code'               => 'gp-hd-m',
            'name'               => 'Lead engineer',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'help-desk',
            'roles'              => [
                RolesEnum::HELP_DESK_SUPERVISOR
            ],
            'organisation_types' => []
        ],
        'gp-qa'       => [
            'code'               => 'gp-qa',
            'name'               => 'QA',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'help-desk',
            'roles'              => [
                RolesEnum::QA
            ],
            'organisation_types' => []
        ],
        'gp-sc'       => [
            'code'               => 'gp-sc',
            'name'               => 'Supply Chain Manager',
            'department'         => 'group procurement',
            'scope'              => JobPositionScopeEnum::GROUP,
            'roles'              => [
                RolesEnum::SUPPLY_CHAIN
            ],
            'organisation_types' => []
        ],
        'gp-ag'       => [
            'code'               => 'gp-ag',
            'name'               => 'Agents admin',
            'department'         => 'group procurement',
            'scope'              => JobPositionScopeEnum::GROUP,
            'roles'              => [
                RolesEnum::AGENTS_ADMIN
            ],
            'organisation_types' => []
        ],
        'gp-sc-w'     => [
            'code'               => 'gp-sc-w',
            'name'               => 'Supply Chain Worker',
            'department'         => 'group procurement',
            'scope'              => JobPositionScopeEnum::GROUP,
            'roles'              => [
                RolesEnum::SUPPLY_CHAIN_WORKER
            ],
            'organisation_types' => []
        ],
        'gp-g'        => [
            'code'               => 'gp-g',
            'name'               => 'Goods Manager',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'group procurement',
            'roles'              => [
                RolesEnum::GOODS_MANAGER
            ],
            'organisation_types' => []
        ],
        'gp-g-v'      => [
            'code'               => 'gp-g-v',
            'name'               => 'Goods Viewer',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'group procurement',
            'roles'              => [
                RolesEnum::GOODS_VIEWER
            ],
            'organisation_types' => []
        ],
        'gp-fin-v'    => [
            'code'               => 'gp-fin-v',
            'name'               => 'Financials viewer',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'group admin',
            'roles'              => [
                RolesEnum::FINANCIALS_VIEWER
            ],
            'organisation_types' => []
        ],
        'gp-mas'      => [
            'code'               => 'gp-mas',
            'name'               => 'Masters Manager',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'masters',
            'roles'              => [
                RolesEnum::MASTERS_MANAGER
            ],
            'organisation_types' => []
        ],
        'gp-md'       => [
            'code'               => 'gp-md',
            'name'               => 'Masters Media',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'masters',
            'roles'              => [
                RolesEnum::MASTERS_MEDIA
            ],
            'organisation_types' => []
        ],
        'gp-clk'      => [
            'code'               => 'gp-clk',
            'name'               => 'Masters Clerk',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'masters',
            'roles'              => [
                RolesEnum::MASTERS_CLERK
            ],
            'organisation_types' => []
        ],
        'gp-vw'       => [
            'code'               => 'gp-vw',
            'name'               => 'Masters Viewer',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'masters',
            'roles'              => [
                RolesEnum::MASTERS_VIEWER
            ],
            'organisation_types' => []
        ],
        'gp-cpl-m'    => [
            'code'               => 'gp-cpl-m',
            'name'               => 'Compliance Manager',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'compliance',
            'roles'              => [
                RolesEnum::COMPLIANCE_MANAGER
            ],
            'organisation_types' => []
        ],
        'gp-cpl-s'    => [
            'code'               => 'gp-cpl-s',
            'name'               => 'Compliance Supervisor',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'compliance',
            'roles'              => [
                RolesEnum::COMPLIANCE_SUPERVISOR
            ],
            'organisation_types' => []
        ],
        'gp-cpl-w'    => [
            'code'               => 'gp-cpl-w',
            'name'               => 'Compliance Worker',
            'scope'              => JobPositionScopeEnum::GROUP,
            'department'         => 'compliance',
            'roles'              => [
                RolesEnum::COMPLIANCE_WORKER
            ],
            'organisation_types' => []
        ],

        'org-admin'  => [
            'code'               => 'org-admin',
            'name'               => 'Organisation Administrator',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::ORG_ADMIN
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT
            ]
        ],
        'agt-m'      => [
            'code'               => 'agt-m',
            'name'               => 'Agent manager',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'agent',
            'roles'              => [
                RolesEnum::AGENT_MANAGER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::AGENT
            ]
        ],
        'agt-c'      => [
            'code'               => 'agt-c',
            'name'               => 'Agent clerk',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'agent',
            'roles'              => [
                RolesEnum::AGENT_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::AGENT
            ]
        ],
        'hr-m'       => [
            'code'       => 'hr-m',
            'name'       => 'Human resources supervisor',
            'scope'      => JobPositionScopeEnum::ORGANISATION,
            'department' => 'admin',

            'roles'              => [
                RolesEnum::HUMAN_RESOURCES_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT
            ]
        ],
        'hr-c'       => [
            'code'               => 'hr-c',
            'name'               => 'Human resources clerk',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::HUMAN_RESOURCES_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT
            ]
        ],
        'hr-v' => [
            'code'               => 'hr-v',
            'name'               => 'Human resources viewer',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::HUMAN_RESOURCES_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'acc-m'      => [
            'code'               => 'acc-m',
            'department'         => 'admin',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'name'               => 'Accounting manager',
            'roles'              => [
                RolesEnum::ACCOUNTING_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT
            ]
        ],
        'acc-c'      => [
            'code'               => 'acc-c',
            'department'         => 'admin',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'name'               => 'Accounts',
            'roles'              => [
                RolesEnum::ACCOUNTING_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'rep' => [
            'code'               => 'rep',
            'name'               => 'Reports',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::REPORTS_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'cal' => [
            'code'               => 'cal',
            'name'               => 'Calendar editor',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::CALENDAR_EDITOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'acc-v' => [
            'code'               => 'acc-v',
            'name'               => 'Accounting viewer',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::ACCOUNTING_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
                OrganisationTypeEnum::AGENT,
            ],
        ],

        // Shops positions
        'shop-admin' => [
            'code'               => 'shop-admin',
            'name'               => 'Shop Administrator',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'admin',
            'roles'              => [
                RolesEnum::SHOP_ADMIN
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'shk-m'      => [
            'code'               => 'shk-m',
            'name'               => 'Shopkeeper supervisor',
            'department'         => 'products',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'roles'              => [
                RolesEnum::SHOPKEEPER_SUPERVISOR,
                RolesEnum::WEBMASTER_SUPERVISOR,
                RolesEnum::DISCOUNTS_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'shk-c'      => [
            'code'               => 'shk-c',
            'name'               => 'Shopkeeper clerk',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::SHOPKEEPER_CLERK,
                RolesEnum::WEBMASTER_CLERK,
                RolesEnum::DISCOUNTS_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'mrk-m'      => [
            'code'               => 'mrk-m',
            'name'               => 'Marketing supervisor',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::MARKETING_SUPERVISOR,
                RolesEnum::DISCOUNTS_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'mrk-c'      => [
            'code'               => 'mrk-c',
            'name'               => 'Marketing clerk',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::MARKETING_CLERK,
                RolesEnum::DISCOUNTS_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'ppc-shop'      => [
            'code'               => 'ppc-shop',
            'name'               => 'Shop PPC',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::SHOP_PPC
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP
            ]
        ],
        'cus-m'      => [
            'code'               => 'cus-m',
            'name'               => 'Customer service supervisor',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'department'         => 'customer-services',
            'roles'              => [
                RolesEnum::CUSTOMER_SERVICE_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'cus-c'      => [
            'code'               => 'cus-c',
            'name'               => 'Customer service chat',
            'department'         => 'customer-services',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'roles'              => [
                RolesEnum::CUSTOMER_SERVICE_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'cus-call'   => [
            'code'               => 'cus-call',
            'name'               => 'Customer service calls',
            'department'         => 'customer-services',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'roles'              => [
                RolesEnum::CUSTOMER_SERVICE_CALLER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'cus-v'      => [
            'code'               => 'cus-v',
            'name'               => 'Shop viewer',
            'department'         => 'customer-services',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'roles'              => [
                RolesEnum::CUSTOMER_SERVICE_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'acc-o'      => [
            'code'               => 'acc-o',
            'name'               => 'Accounts orders',
            'department'         => 'admin',
            'scope'              => JobPositionScopeEnum::SHOPS,
            'roles'              => [
                RolesEnum::ACCOUNTING_ORDERS
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],


        'buy'      => [
            'code'               => 'buy',
            'name'               => 'Buyer',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::PROCUREMENT_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'buy-v' => [
            'code'               => 'buy-v',
            'name'               => 'Procurement viewer',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'department'         => 'products',
            'roles'              => [
                RolesEnum::PROCUREMENT_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'wah-m'    => [
            'code'       => 'wah-m',
            'name'       => 'Warehouse supervisor',
            'scope'      => JobPositionScopeEnum::WAREHOUSES,
            'team'       => 'warehouse',
            'department' => 'warehouse',

            'roles' => [
                RolesEnum::WAREHOUSE_ADMIN
            ],

            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'wah-sc'   => [
            'code'               => 'wah-sc',
            'name'               => 'Stock Controller',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::STOCK_CONTROLLER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'wah-v' => [
            'code'               => 'wah-v',
            'name'               => 'Warehouse viewer',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::WAREHOUSE_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'gi-m'     => [
            'code'               => 'gi-m',
            'name'               => 'Goods in supervisor',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::GOODS_IN_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'gi-c'     => [
            'code'               => 'gi-c',
            'name'               => 'Goods in worker',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::GOODS_IN_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'gi-v' => [
            'code'               => 'gi-v',
            'name'               => 'Goods in viewer',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::GOODS_IN_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT,
            ],
        ],
        'dist-m'   => [
            'code'               => 'dist-m',
            'name'               => 'Dispatching supervisor',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::DISPATCH_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'dist-pik' => [
            'code'       => 'dist-pik',
            'name'       => 'Picker/Returns',
            'scope'      => JobPositionScopeEnum::WAREHOUSES,
            'team'       => 'warehouse',
            'department' => 'warehouse',

            'roles'              => [
                RolesEnum::DISPATCH_CLERK,
                RolesEnum::RETURNS_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'dist-pak' => [
            'code'       => 'dist-pak',
            'name'       => 'Packer',
            'scope'      => JobPositionScopeEnum::WAREHOUSES,
            'team'       => 'warehouse',
            'department' => 'warehouse',

            'roles'              => [
                RolesEnum::DISPATCH_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'dist-excp-pick' => [
            'code'       => 'dist-excp-pick',
            'name'       => 'Exception Picker',
            'scope'      => JobPositionScopeEnum::WAREHOUSES,
            'team'       => 'warehouse',
            'department' => 'warehouse',

            'roles'              => [
                RolesEnum::DISPATCH_EXCEPTION_CLERK,
                RolesEnum::STOCK_CONTROLLER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT
            ],
        ],
        'dist-v' => [
            'code'               => 'dist-v',
            'name'               => 'Dispatching viewer',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'team'               => 'warehouse',
            'department'         => 'warehouse',
            'roles'              => [
                RolesEnum::DISPATCH_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
                OrganisationTypeEnum::AGENT,
            ],
        ],


        'prod-d' => [
            'code'               => 'prod-d',
            'name'               => 'Production foreman',
            'scope'              => JobPositionScopeEnum::PRODUCTIONS,
            'team'               => 'production',
            'department'         => 'production',
            'roles'              => [
                RolesEnum::MANUFACTURING_LINE_MANAGER,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ]
        ],
        'prod-m' => [
            'code'               => 'prod-m',
            'name'               => 'Production floor supervisor',
            'scope'              => JobPositionScopeEnum::PRODUCTIONS,
            'team'               => 'production',
            'department'         => 'production',
            'roles'              => [
                RolesEnum::MANUFACTURING_ORCHESTRATOR,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ]
        ],
        'prod-p' => [
            'code'               => 'prod-p',
            'name'               => 'Mix preparer',
            'scope'              => JobPositionScopeEnum::PRODUCTIONS,
            'team'               => 'production',
            'department'         => 'production',
            'roles'              => [
                RolesEnum::MANUFACTURING_PREPARER,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ]
        ],
        'prod-rd' => [
            'code'       => 'prod-rd',
            'name'       => 'Product development',
            'scope'      => JobPositionScopeEnum::PRODUCTIONS,
            'team'       => 'production',
            'department' => 'production',
            'roles'      => [
                RolesEnum::MANUFACTURING_PRODUCT_DEVELOPER,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ]
        ],
        'prod-c' => [
            'code'       => 'prod-c',
            'name'       => 'Production operative',
            'scope'      => JobPositionScopeEnum::PRODUCTIONS,
            'team'       => 'production',
            'department' => 'production',
            'roles'      => [
                RolesEnum::MANUFACTURING_OPERATOR,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ]
        ],
        'prod-v' => [
            'code'               => 'prod-v',
            'name'               => 'Production viewer',
            'scope'              => JobPositionScopeEnum::PRODUCTIONS,
            'team'               => 'production',
            'department'         => 'production',
            'roles'              => [
                RolesEnum::MANUFACTURING_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ],
        ],

        'seo-m'    => [
            'code'               => 'seo-m',
            'name'               => 'Seo supervisor',
            'scope'              => JobPositionScopeEnum::ORGANISATION,
            'roles'              => [
                RolesEnum::SEO_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'seo-c'    => [
            'code'  => 'seo-c',
            'name'  => 'SEO',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::SEO_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'ppc-m'    => [
            'code'  => 'ppc-m',
            'name'  => 'PPC supervisor',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::PPC_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'ppc-c'    => [
            'code'  => 'ppc-c',
            'name'  => 'PPC',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::PPC_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'social-m' => [
            'code'  => 'social-m',
            'grade' => 'manager',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'name'               => 'Social media supervisor',
            'roles'              => [
                RolesEnum::SOCIAL_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'social-c' => [
            'code'  => 'social-c',
            'grade' => 'clerk',
            'name'  => 'Social media',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::SOCIAL_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'saas-m'   => [
            'code'  => 'saas-m',
            'grade' => 'manager',
            'name'  => 'SaaS supervisor',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::SAAS_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'saas-c'   => [
            'code'  => 'saas-c',
            'grade' => 'clerk',
            'name'  => 'SaaS',
            'scope' => JobPositionScopeEnum::ORGANISATION,

            'roles'              => [
                RolesEnum::SAAS_CLERK
            ],
            'organisation_types' => [
                OrganisationTypeEnum::DIGITAL_AGENCY,
            ]
        ],
        'ful-m'    => [
            'code'       => 'ful-m',
            'name'       => 'Fulfilment supervisor',
            'scope'      => JobPositionScopeEnum::FULFILMENTS_WAREHOUSES,
            'department' => 'fulfilment',

            'roles'              => [
                RolesEnum::FULFILMENT_SHOP_SUPERVISOR,
                RolesEnum::FULFILMENT_WAREHOUSE_SUPERVISOR
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ],
            'has_shop_type'      => [
                ShopTypeEnum::FULFILMENT
            ]

        ],
        'ful-c'    => [
            'code'               => 'ful-c',
            'name'               => 'Fulfilment shop clerk',
            'scope'              => JobPositionScopeEnum::FULFILMENTS,
            'department'         => 'fulfilment',
            'roles'              => [
                RolesEnum::FULFILMENT_SHOP_CLERK,
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ],
            'extra_conditions'   => [
                'has_shop_type' => 'fulfilment'
            ]

        ],
        'ful-wc'   => [
            'code'               => 'ful-wc',
            'name'               => 'Fulfilment warehouse clerk',
            'scope'              => JobPositionScopeEnum::WAREHOUSES,
            'department'         => 'fulfilment',
            'roles'              => [
                RolesEnum::FULFILMENT_WAREHOUSE_WORKER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ],
            'extra_conditions'   => [
                'has_shop_type' => 'fulfilment'
            ]

        ],
        'ful-v' => [
            'code'               => 'ful-v',
            'name'               => 'Fulfilment viewer',
            'scope'              => JobPositionScopeEnum::FULFILMENTS,
            'department'         => 'fulfilment',
            'roles'              => [
                RolesEnum::FULFILMENT_SHOP_VIEWER
            ],
            'organisation_types' => [
                OrganisationTypeEnum::SHOP,
            ],
            'extra_conditions'   => [
                'has_shop_type' => 'fulfilment'
            ]
        ],
    ],
    'wrappers'  => [
        'hr'  => ['hr-m', 'hr-c'],
        'mrk' => ['mrk-m', 'mrk-c'],
        'cus' => ['cus-m', 'cus-c']
    ],
    'blueprint' => [
        'management' => [
            'title'     => 'management and operations',
            'positions' => [
                'dir' => 'dir',
                'acc' => 'acc',
                'buy' => 'buy',
                'hr'  => ['hr-m', 'hr-c'],


            ]
        ],
        'marketing'  => [
            'title'     => 'marketing and customer services',
            'positions' => [
                'mrk' => ['mrk-m', 'mrk-c'],
                'cus' => ['cus-m', 'cus-c'],


            ],
            'scope'     => 'shops'
        ],
        'inventory'  => [
            'title'     => 'warehousing',
            'positions' => [


            ],
            'scope'     => 'warehouses'
        ],

    ]
];
