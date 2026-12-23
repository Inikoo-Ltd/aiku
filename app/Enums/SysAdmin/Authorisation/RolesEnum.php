<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 06 Dec 2023 00:32:38 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

namespace App\Enums\SysAdmin\Authorisation;

use App\Enums\EnumHelperTrait;
use App\Enums\SysAdmin\Organisation\OrganisationTypeEnum;
use App\Models\Fulfilment\Fulfilment;
use App\Models\Inventory\Warehouse;
use App\Models\Production\Production;
use App\Models\Catalogue\Shop;
use App\Models\SysAdmin\Group;
use App\Models\SysAdmin\Organisation;

enum RolesEnum: string
{
    use EnumHelperTrait;

    case GROUP_ADMIN = 'group-admin';

    case HUMAN_RESOURCES_SUPERVISOR = 'human-resources-supervisor';
    case HUMAN_RESOURCES_CLERK = 'human-resources-clerk';
    case HUMAN_RESOURCES_VIEWER = 'human-resources-viewer';

    case SYSTEM_ADMIN = 'system-admin';

    case GROUP_WEBMASTER = 'group-webmaster';
    case VERBA_ADMIN = 'verba-admin';
    case AGENTS_ADMIN = 'agents-admin';

    case HELP_DESK_CLERK = 'help-desk-clerk';
    case HELP_DESK_SUPERVISOR = 'help-desk-supervisor';
    case QA = 'qa';

    case SUPPLY_CHAIN = 'supply-chain';
    case SUPPLY_CHAIN_WORKER = 'supply-chain-worker';

    case GOODS_MANAGER = 'goods-manager';
    case GOODS_VIEWER = 'goods-viewer';

    case FINANCIALS_VIEWER = 'financials-viewer';

    case MASTERS_MANAGER = 'masters-manager';
    case MASTERS_MEDIA = 'masters-media';
    case MASTERS_CLERK = 'masters-clerk';
    case MASTERS_VIEWER = 'masters-viewer';

    case COMPLIANCE_MANAGER = 'compliance-manager';
    case COMPLIANCE_SUPERVISOR = 'compliance-supervisor';
    case COMPLIANCE_WORKER = 'compliance-worker';

    case ORGANISATIONS_MANAGER = 'organisations-manager';


    case ORG_ADMIN = 'org-admin';

    case PROCUREMENT_CLERK = 'procurement-clerk';
    case PROCUREMENT_SUPERVISOR = 'procurement-supervisor';

    case AGENT_MANAGER = 'agent-manager';
    case AGENT_CLERK = 'agent-clerk';

    case DISPATCH_CLERK = 'dispatch-clerk';
    case DISPATCH_EXCEPTION_CLERK = 'dispatch-exception-clerk';
    case DISPATCH_SUPERVISOR = 'dispatch-supervisor';


    case GOODS_IN_CLERK = 'goods-in-clerk';
    case RETURNS_CLERK = 'returns-clerk';
    case GOODS_IN_SUPERVISOR = 'goods-in-supervisor';

    case ACCOUNTING_CLERK = 'accounting-clerk';
    case ACCOUNTING_SUPERVISOR = 'accounting-supervisor';

    // Shop roles

    case SHOP_ADMIN = 'shop-admin';

    case WEBMASTER_SUPERVISOR = 'webmaster-supervisor';
    case WEBMASTER_CLERK = 'webmaster-clerk';
    case SHOPKEEPER_CLERK = 'shopkeeper-clerk';
    case SHOPKEEPER_SUPERVISOR = 'shopkeeper-supervisor';


    case DISCOUNTS_CLERK = 'discounts-clerk';
    case DISCOUNTS_SUPERVISOR = 'discounts-supervisor';

    case MARKETING_CLERK = 'marketing-clerk';
    case MARKETING_SUPERVISOR = 'marketing-supervisor';

    case SHOP_PPC = 'shop-ppc';

    case CUSTOMER_SERVICE_CLERK = 'customer-service-clerk';
    case CUSTOMER_SERVICE_CALLER = 'customer-service-caller';
    case CUSTOMER_SERVICE_SUPERVISOR = 'customer-service-supervisor';
    case CUSTOMER_SERVICE_VIEWER = 'customer-service-viewer';
    case ACCOUNTING_ORDERS = 'accounting-orders';


    // fulfilment roles

    case FULFILMENT_SHOP_SUPERVISOR = 'fulfilment-shop-supervisor';
    case FULFILMENT_SHOP_CLERK = 'fulfilment-shop-clerk';

    case FULFILMENT_WAREHOUSE_SUPERVISOR = 'fulfilment-warehouse-supervisor';
    case FULFILMENT_WAREHOUSE_WORKER = 'fulfilment-warehouse-worker';

    case WAREHOUSE_ADMIN = 'warehouse-admin';
    case WAREHOUSE_VIEWER = 'warehouse-viewer';
    case GOODS_IN_VIEWER = 'goods-in-viewer';
    case DISPATCH_VIEWER = 'dispatch-viewer';
    case ACCOUNTING_VIEWER = 'accounting-viewer';
    case PROCUREMENT_VIEWER = 'procurement-viewer';
    case REPORTS_VIEWER = 'reports-viewer';
    case CALENDAR_EDITOR = 'calendar-editor';
    case MANUFACTURING_VIEWER = 'production-viewer';
    case FULFILMENT_SHOP_VIEWER = 'fulfilment-shop-viewer';
    case STOCK_CONTROLLER = 'stock-controller';

    // Digital agency roles

    case SEO_SUPERVISOR = 'seo-supervisor';
    case SEO_CLERK = 'seo-clerk';
    case PPC_SUPERVISOR = 'ppc-supervisor';
    case PPC_CLERK = 'ppc-clerk';
    case SOCIAL_SUPERVISOR = 'social-supervisor';
    case SOCIAL_CLERK = 'social-clerk';
    case SAAS_SUPERVISOR = 'saas-supervisor';
    case SAAS_CLERK = 'saas-clerk';

    case MANUFACTURING_ADMIN = 'production-admin';
    case MANUFACTURING_ORCHESTRATOR = 'production-orchestrator';
    case MANUFACTURING_LINE_MANAGER = 'production-line-manager';
    case MANUFACTURING_OPERATOR = 'production-operator';
    case MANUFACTURING_PREPARER = 'production-preparer';
    case MANUFACTURING_PRODUCT_DEVELOPER = 'production-product-developer';


    public function label(): string
    {
        return match ($this) {
            RolesEnum::GROUP_ADMIN => __('Group admin'),
            RolesEnum::SYSTEM_ADMIN => __('System admin'),
            RolesEnum::GROUP_WEBMASTER => __('Group webmaster'),
            RolesEnum::VERBA_ADMIN => __('Verba admin'),
            RolesEnum::AGENTS_ADMIN => __('Agents admin'),
            RolesEnum::HELP_DESK_CLERK => __('Engineer'),
            RolesEnum::HELP_DESK_SUPERVISOR => __('Lead engineer'),
            RolesEnum::QA => __('QA'),
            RolesEnum::SUPPLY_CHAIN => __('Supply chain'),
            RolesEnum::SUPPLY_CHAIN_WORKER => __('Supply chain worker'),
            RolesEnum::PROCUREMENT_CLERK => __('Procurement clerk'),
            RolesEnum::PROCUREMENT_SUPERVISOR => __('Procurement supervisor'),
            RolesEnum::AGENT_MANAGER => __('Agent manager'),
            RolesEnum::AGENT_CLERK => __('Agent clerk'),
            RolesEnum::DISPATCH_CLERK => __('Dispatching clerk'),
            RolesEnum::DISPATCH_EXCEPTION_CLERK => __('Dispatching exception clerk'),
            RolesEnum::DISPATCH_SUPERVISOR => __('Dispatching supervisor'),
            RolesEnum::ORG_ADMIN => __('Organisation admin'),
            RolesEnum::HUMAN_RESOURCES_CLERK => __('Human resources clerk'),
            RolesEnum::HUMAN_RESOURCES_SUPERVISOR => __('Human resources supervisor'),
            RolesEnum::HUMAN_RESOURCES_VIEWER => __('Human resources viewer'),
            RolesEnum::STOCK_CONTROLLER => __('Stock controller'),
            RolesEnum::ACCOUNTING_CLERK => __('Accounting clerk'),
            RolesEnum::ACCOUNTING_SUPERVISOR => __('Accounting supervisor'),
            RolesEnum::SHOP_ADMIN => __('Shop admin'),
            RolesEnum::FULFILMENT_SHOP_SUPERVISOR => __('Fulfilment supervisor'),
            RolesEnum::FULFILMENT_SHOP_CLERK => __('Fulfilment clerk'),
            RolesEnum::FULFILMENT_WAREHOUSE_SUPERVISOR => __('Fulfilment warehouse supervisor'),
            RolesEnum::FULFILMENT_WAREHOUSE_WORKER => __('Fulfilment warehouse worker'),
            RolesEnum::WAREHOUSE_ADMIN => __('Warehouse admin'),
            RolesEnum::WAREHOUSE_VIEWER => __('Warehouse viewer'),
            RolesEnum::CUSTOMER_SERVICE_CLERK => __('Customer service chat'),
            RolesEnum::CUSTOMER_SERVICE_CALLER => __('Customer service calls'),
            RolesEnum::CUSTOMER_SERVICE_SUPERVISOR => __('Customer service supervisor'),
            RolesEnum::ORGANISATIONS_MANAGER => __('Organisations manager'),
            RolesEnum::GOODS_MANAGER => __('Goods manager'),
            RolesEnum::GOODS_VIEWER => __('Goods viewer'),
            RolesEnum::FINANCIALS_VIEWER => __('Financials viewer'),
            RolesEnum::MASTERS_MANAGER => __('Masters manager'),
            RolesEnum::MASTERS_MEDIA => __('Masters media'),
            RolesEnum::MASTERS_CLERK => __('Masters clerk'),
            RolesEnum::MASTERS_VIEWER => __('Masters viewer'),
            RolesEnum::COMPLIANCE_MANAGER => __('Compliance manager'),
            RolesEnum::COMPLIANCE_SUPERVISOR => __('Compliance supervisor'),
            RolesEnum::COMPLIANCE_WORKER => __('Compliance worker'),
            RolesEnum::SEO_SUPERVISOR => __('SEO supervisor'),
            RolesEnum::SEO_CLERK => __('SEO clerk'),
            RolesEnum::PPC_SUPERVISOR => __('PPC supervisor'),
            RolesEnum::PPC_CLERK => __('PPC clerk'),
            RolesEnum::SOCIAL_SUPERVISOR => __('Social supervisor'),
            RolesEnum::SOCIAL_CLERK => __('Social clerk'),
            RolesEnum::SAAS_SUPERVISOR => __('SAAS supervisor'),
            RolesEnum::SAAS_CLERK => __('SAAS clerk'),
            RolesEnum::WEBMASTER_CLERK => __('Webmaster clerk'),
            RolesEnum::WEBMASTER_SUPERVISOR => __('Webmaster supervisor'),
            RolesEnum::SHOPKEEPER_CLERK => __('Shopkeeper clerk'),
            RolesEnum::SHOPKEEPER_SUPERVISOR => __('Shopkeeper supervisor'),
            RolesEnum::DISCOUNTS_CLERK => __('Discounts clerk'),
            RolesEnum::DISCOUNTS_SUPERVISOR => __('Discounts supervisor'),
            RolesEnum::MARKETING_CLERK => __('Marketing clerk'),
            RolesEnum::MARKETING_SUPERVISOR => __('Marketing supervisor'),
            RolesEnum::CUSTOMER_SERVICE_VIEWER => __('Shop viewer'),
            RolesEnum::ACCOUNTING_ORDERS => __('Accounting orders'),
            RolesEnum::MANUFACTURING_ADMIN => __('Production admin'),
            RolesEnum::MANUFACTURING_ORCHESTRATOR => __('Production orchestrator'),
            RolesEnum::MANUFACTURING_LINE_MANAGER => __('Production line manager'),
            RolesEnum::MANUFACTURING_OPERATOR => __('Production operator'),
            RolesEnum::MANUFACTURING_PREPARER => __('Production mix preparer'),
            RolesEnum::MANUFACTURING_PRODUCT_DEVELOPER => __('Production product developer'),
            RolesEnum::GOODS_IN_SUPERVISOR => __('Goods in supervisor'),
            RolesEnum::GOODS_IN_CLERK => __('Goods in clerk'),
            RolesEnum::RETURNS_CLERK => __('Returns clerk'),
            RolesEnum::SHOP_PPC => __('Shop PPC'),
            RolesEnum::GOODS_IN_VIEWER => __('Goods in viewer'),
            RolesEnum::DISPATCH_VIEWER => __('Dispatching viewer'),
            RolesEnum::ACCOUNTING_VIEWER => __('Accounting viewer'),
            RolesEnum::PROCUREMENT_VIEWER => __('Procurement viewer'),
            RolesEnum::REPORTS_VIEWER => __('Reports'),
            RolesEnum::CALENDAR_EDITOR => __('Calendar editor'),
            RolesEnum::MANUFACTURING_VIEWER => __('Production viewer'),
            RolesEnum::FULFILMENT_SHOP_VIEWER => __('Fulfilment viewer'),
        };
    }

    /**
     * @return array<GroupPermissionsEnum>
     */
    public static function groupAdminPermissions(): array
    {
        return [
            GroupPermissionsEnum::GROUP_REPORTS,
            GroupPermissionsEnum::GROUP_OVERVIEW,
            GroupPermissionsEnum::SYSADMIN,
            GroupPermissionsEnum::SUPPLY_CHAIN,
            GroupPermissionsEnum::ORGANISATIONS,
            GroupPermissionsEnum::GOODS,
            GroupPermissionsEnum::MASTERS,
            GroupPermissionsEnum::COMPLIANCE,
            GroupPermissionsEnum::GROUP_WEBMASTER,
            GroupPermissionsEnum::VERBA_ADMIN,
            GroupPermissionsEnum::AGENTS_ADMIN,
        ];
    }

    public function getPermissions(): array
    {
        return match ($this) {
            RolesEnum::GROUP_ADMIN => self::groupAdminPermissions(),
            RolesEnum::SYSTEM_ADMIN => [
                GroupPermissionsEnum::SYSADMIN
            ],
            RolesEnum::GROUP_WEBMASTER => [
                GroupPermissionsEnum::GROUP_WEBMASTER
            ],
            RolesEnum::VERBA_ADMIN => [
                GroupPermissionsEnum::VERBA_ADMIN
            ],
            RolesEnum::AGENTS_ADMIN => [
                GroupPermissionsEnum::AGENTS_ADMIN
            ],
            RolesEnum::HELP_DESK_CLERK => [...self::groupAdminPermissions(), GroupPermissionsEnum::HELP_DESK_RESOLVE],
            RolesEnum::QA => [...self::groupAdminPermissions(), GroupPermissionsEnum::HELP_DESK_QA],
            RolesEnum::HELP_DESK_SUPERVISOR => [...self::groupAdminPermissions(), GroupPermissionsEnum::HELP_DESK],
            RolesEnum::SUPPLY_CHAIN => [
                GroupPermissionsEnum::SUPPLY_CHAIN
            ],
            RolesEnum::SUPPLY_CHAIN_WORKER => [
                GroupPermissionsEnum::SUPPLY_CHAIN_VIEW,
                GroupPermissionsEnum::SUPPLY_CHAIN_EDIT
            ],
            RolesEnum::ORGANISATIONS_MANAGER => [
                GroupPermissionsEnum::ORGANISATIONS
            ],
            RolesEnum::GOODS_MANAGER => [
                GroupPermissionsEnum::GOODS
            ],
            RolesEnum::GOODS_VIEWER => [
                GroupPermissionsEnum::GOODS_VIEW
            ],
            RolesEnum::FINANCIALS_VIEWER => [
                GroupPermissionsEnum::FINANCIALS
            ],
            RolesEnum::MASTERS_MANAGER => [
                GroupPermissionsEnum::MASTERS
            ],
            RolesEnum::MASTERS_MEDIA => [
                GroupPermissionsEnum::MASTERS_VIEW,
                GroupPermissionsEnum::GROUP_WEBMASTER_MEDIA_EDIT
            ],
            RolesEnum::MASTERS_CLERK => [
                GroupPermissionsEnum::MASTERS_VIEW,
                GroupPermissionsEnum::MASTERS_EDIT
            ],
            RolesEnum::MASTERS_VIEWER => [
                GroupPermissionsEnum::MASTERS_VIEW
            ],
            RolesEnum::COMPLIANCE_MANAGER => [
                GroupPermissionsEnum::COMPLIANCE
            ],
            RolesEnum::COMPLIANCE_SUPERVISOR => [
                GroupPermissionsEnum::COMPLIANCE_VIEW,
                GroupPermissionsEnum::COMPLIANCE_EDIT,
                GroupPermissionsEnum::COMPLIANCE_PUBLISH
            ],
            RolesEnum::COMPLIANCE_WORKER => [
                GroupPermissionsEnum::COMPLIANCE_VIEW,
                GroupPermissionsEnum::COMPLIANCE_EDIT
            ],
            RolesEnum::ORG_ADMIN => [
                OrganisationPermissionsEnum::ORG_ADMIN,
                OrganisationPermissionsEnum::ORG_REPORTS,
                OrganisationPermissionsEnum::CALENDAR_EDIT,
                OrganisationPermissionsEnum::PROCUREMENT,
                OrganisationPermissionsEnum::HUMAN_RESOURCES,
                OrganisationPermissionsEnum::SUPERVISOR,
                OrganisationPermissionsEnum::ACCOUNTING,
                OrganisationPermissionsEnum::ACCOUNTING_VIEW,
                OrganisationPermissionsEnum::ACCOUNTING_EDIT,
                OrganisationPermissionsEnum::SUPERVISOR_ACCOUNTING,
                OrganisationPermissionsEnum::INVENTORY,
                OrganisationPermissionsEnum::SEO,
                OrganisationPermissionsEnum::PPC,
                OrganisationPermissionsEnum::SOCIAL,
                OrganisationPermissionsEnum::SAAS

            ],
            RolesEnum::PROCUREMENT_CLERK => [
                OrganisationPermissionsEnum::PROCUREMENT,
                OrganisationPermissionsEnum::INVENTORY,
                WarehousePermissionsEnum::INCOMING,
            ],
            RolesEnum::DISPATCH_CLERK => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::DISPATCHING,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::DISPATCH_EXCEPTION_CLERK => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::EXCEPTION_DISPATCHING,
                OrganisationPermissionsEnum::INVENTORY_EDIT
            ],
            RolesEnum::DISPATCH_SUPERVISOR => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::DISPATCHING,
                WarehousePermissionsEnum::SUPERVISOR_DISPATCHING,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::GOODS_IN_CLERK => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::INCOMING,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::RETURNS_CLERK => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::RETURNS,
            ],
            RolesEnum::GOODS_IN_SUPERVISOR => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::INCOMING,
                WarehousePermissionsEnum::SUPERVISOR_INCOMING,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::HUMAN_RESOURCES_VIEWER => [
                OrganisationPermissionsEnum::HUMAN_RESOURCES_VIEW
            ],
            RolesEnum::HUMAN_RESOURCES_CLERK => [
                OrganisationPermissionsEnum::HUMAN_RESOURCES
            ],
            RolesEnum::HUMAN_RESOURCES_SUPERVISOR => [
                OrganisationPermissionsEnum::HUMAN_RESOURCES,
                OrganisationPermissionsEnum::SUPERVISOR_HUMAN_RESOURCES
            ],
            RolesEnum::ACCOUNTING_CLERK => [
                OrganisationPermissionsEnum::ACCOUNTING,
                OrganisationPermissionsEnum::ACCOUNTING_VIEW,
                OrganisationPermissionsEnum::ACCOUNTING_EDIT,
                OrganisationPermissionsEnum::ORG_REPORTS,
                OrganisationPermissionsEnum::INVENTORY_VIEW,
                OrganisationPermissionsEnum::HUMAN_RESOURCES_VIEW,
                OrganisationPermissionsEnum::PROCUREMENT_VIEW
            ],
            RolesEnum::ACCOUNTING_SUPERVISOR => [
                OrganisationPermissionsEnum::ACCOUNTING,
                OrganisationPermissionsEnum::ACCOUNTING_VIEW,
                OrganisationPermissionsEnum::ACCOUNTING_EDIT,
                OrganisationPermissionsEnum::SUPERVISOR_ACCOUNTING,
                OrganisationPermissionsEnum::ORG_REPORTS,
                OrganisationPermissionsEnum::INVENTORY_VIEW,
                OrganisationPermissionsEnum::HUMAN_RESOURCES_VIEW,
                OrganisationPermissionsEnum::PROCUREMENT_VIEW
            ],
            RolesEnum::AGENT_MANAGER => [
                OrganisationPermissionsEnum::AGENT,
                OrganisationPermissionsEnum::PROCUREMENT,
                OrganisationPermissionsEnum::SUPERVISOR_PROCUREMENT,
                OrganisationPermissionsEnum::HUMAN_RESOURCES,
                OrganisationPermissionsEnum::ACCOUNTING,
                OrganisationPermissionsEnum::ACCOUNTING_VIEW,
                OrganisationPermissionsEnum::ACCOUNTING_EDIT,
                OrganisationPermissionsEnum::SUPERVISOR_ACCOUNTING,
            ],
            RolesEnum::AGENT_CLERK => [
                OrganisationPermissionsEnum::AGENT,
                OrganisationPermissionsEnum::PROCUREMENT,
            ],
            RolesEnum::PROCUREMENT_SUPERVISOR => [
                OrganisationPermissionsEnum::PROCUREMENT,
                OrganisationPermissionsEnum::SUPERVISOR_PROCUREMENT,
                WarehousePermissionsEnum::INCOMING,
            ],
            RolesEnum::SHOP_ADMIN => [
                ShopPermissionsEnum::SHOP_ADMIN,
                ShopPermissionsEnum::CHAT_MANAGER,
                ShopPermissionsEnum::PRODUCTS,
                ShopPermissionsEnum::WEB,
                ShopPermissionsEnum::CRM,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::DISCOUNTS,
                ShopPermissionsEnum::MARKETING,
                ShopPermissionsEnum::SUPERVISOR_PRODUCTS,
                ShopPermissionsEnum::SUPERVISOR_CRM,
                ShopPermissionsEnum::SUPERVISOR_CRM,
                ShopPermissionsEnum::SUPERVISOR_WEB,
                ShopPermissionsEnum::SUPERVISOR_ORDERS,
                ShopPermissionsEnum::SUPERVISOR_DISCOUNTS,
                ShopPermissionsEnum::SUPERVISOR_MARKETING
            ],
            RolesEnum::FULFILMENT_SHOP_SUPERVISOR => [
                FulfilmentPermissionsEnum::FULFILMENT_SHOP,
                FulfilmentPermissionsEnum::SUPERVISOR_FULFILMENT_SHOP,
                FulfilmentPermissionsEnum::FULFILMENT_CHAT_MANAGER,
                WarehousePermissionsEnum::FULFILMENT,
            ],
            RolesEnum::FULFILMENT_SHOP_CLERK => [
                FulfilmentPermissionsEnum::FULFILMENT_SHOP,
                FulfilmentPermissionsEnum::FULFILMENT_CHAT,
                WarehousePermissionsEnum::FULFILMENT_VIEW,
            ],
            RolesEnum::FULFILMENT_WAREHOUSE_SUPERVISOR => [
                FulfilmentPermissionsEnum::FULFILMENT_SHOP,
                WarehousePermissionsEnum::FULFILMENT,
            ],
            RolesEnum::FULFILMENT_WAREHOUSE_WORKER => [
                WarehousePermissionsEnum::FULFILMENT,
            ],
            RolesEnum::WAREHOUSE_ADMIN => [
                WarehousePermissionsEnum::LOCATIONS,
                WarehousePermissionsEnum::STOCKS,
                WarehousePermissionsEnum::DISPATCHING,
                WarehousePermissionsEnum::INCOMING,
                WarehousePermissionsEnum::SUPERVISOR_LOCATIONS,
                WarehousePermissionsEnum::SUPERVISOR_STOCKS,
                WarehousePermissionsEnum::SUPERVISOR_DISPATCHING,
                WarehousePermissionsEnum::SUPERVISOR_INCOMING

            ],
            RolesEnum::WAREHOUSE_VIEWER => [
                WarehousePermissionsEnum::STOCKS_VIEW,
                WarehousePermissionsEnum::LOCATIONS_VIEW,
            ],
            RolesEnum::GOODS_IN_VIEWER => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::INCOMING_VIEW,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::DISPATCH_VIEWER => [
                WarehousePermissionsEnum::LOCATIONS_VIEW,
                WarehousePermissionsEnum::DISPATCHING_VIEW,
                OrganisationPermissionsEnum::INVENTORY_VIEW
            ],
            RolesEnum::ACCOUNTING_VIEWER => [
                OrganisationPermissionsEnum::ACCOUNTING_VIEW,
            ],
            RolesEnum::PROCUREMENT_VIEWER => [
                OrganisationPermissionsEnum::PROCUREMENT_VIEW,
                OrganisationPermissionsEnum::INVENTORY_VIEW,
            ],
            RolesEnum::REPORTS_VIEWER => [
                OrganisationPermissionsEnum::ORG_REPORTS,
            ],
            RolesEnum::CALENDAR_EDITOR => [
                OrganisationPermissionsEnum::CALENDAR_EDIT,
            ],
            RolesEnum::MANUFACTURING_VIEWER => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_VIEW,
                ProductionPermissionsEnum::PRODUCTION_RD_VIEW,
                ProductionPermissionsEnum::PRODUCTION_PROCUREMENT_VIEW,
            ],
            RolesEnum::FULFILMENT_SHOP_VIEWER => [
                FulfilmentPermissionsEnum::FULFILMENT_SHOP_VIEW,
            ],
            RolesEnum::STOCK_CONTROLLER => [
                WarehousePermissionsEnum::STOCKS,
                WarehousePermissionsEnum::LOCATIONS_VIEW,
            ],
            RolesEnum::SEO_SUPERVISOR => [
                OrganisationPermissionsEnum::SEO,
                OrganisationPermissionsEnum::SUPERVISOR_SEO
            ],
            RolesEnum::SEO_CLERK => [
                OrganisationPermissionsEnum::SEO
            ],
            RolesEnum::PPC_SUPERVISOR => [
                OrganisationPermissionsEnum::PPC,
                OrganisationPermissionsEnum::SUPERVISOR_PPC
            ],
            RolesEnum::PPC_CLERK => [
                OrganisationPermissionsEnum::PPC
            ],
            RolesEnum::SOCIAL_SUPERVISOR => [
                OrganisationPermissionsEnum::SOCIAL,
                OrganisationPermissionsEnum::SUPERVISOR_SOCIAL
            ],
            RolesEnum::SOCIAL_CLERK => [
                OrganisationPermissionsEnum::SOCIAL
            ],
            RolesEnum::SAAS_SUPERVISOR => [
                OrganisationPermissionsEnum::SAAS,
                OrganisationPermissionsEnum::SUPERVISOR_SAAS
            ],
            RolesEnum::SAAS_CLERK => [
                OrganisationPermissionsEnum::SAAS
            ],
            RolesEnum::WEBMASTER_CLERK => [
                ShopPermissionsEnum::WEB,
            ],
            RolesEnum::WEBMASTER_SUPERVISOR => [
                ShopPermissionsEnum::SUPERVISOR_WEB,
            ],
            RolesEnum::SHOPKEEPER_CLERK => [
                ShopPermissionsEnum::PRODUCTS,
                ShopPermissionsEnum::WEB,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,

            ],
            RolesEnum::SHOPKEEPER_SUPERVISOR => [
                ShopPermissionsEnum::PRODUCTS,
                ShopPermissionsEnum::SUPERVISOR_PRODUCTS,
                ShopPermissionsEnum::WEB,
                ShopPermissionsEnum::SUPERVISOR_WEB,
                ShopPermissionsEnum::SUPERVISOR_WEB,
                ShopPermissionsEnum::SUPERVISOR_ORDERS,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,
            ],
            RolesEnum::DISCOUNTS_CLERK => [
                ShopPermissionsEnum::DISCOUNTS,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::ORDERS,

            ],
            RolesEnum::DISCOUNTS_SUPERVISOR => [
                ShopPermissionsEnum::DISCOUNTS,
                ShopPermissionsEnum::SUPERVISOR_DISCOUNTS,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::ORDERS,
            ],
            RolesEnum::MARKETING_CLERK => [
                ShopPermissionsEnum::MARKETING,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::ORDERS,

            ],
            RolesEnum::MARKETING_SUPERVISOR => [
                ShopPermissionsEnum::MARKETING,
                ShopPermissionsEnum::SUPERVISOR_MARKETING,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::ORDERS,
            ],
            RolesEnum::CUSTOMER_SERVICE_CLERK => [
                ShopPermissionsEnum::CHAT,
                ShopPermissionsEnum::CRM,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,

            ],
            RolesEnum::CUSTOMER_SERVICE_CALLER => [
                ShopPermissionsEnum::CRM,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,
            ],
            RolesEnum::CUSTOMER_SERVICE_SUPERVISOR => [
                ShopPermissionsEnum::CHAT,
                ShopPermissionsEnum::CHAT_MANAGER,
                ShopPermissionsEnum::CRM,
                ShopPermissionsEnum::SUPERVISOR_CRM,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::SUPERVISOR_ORDERS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,

            ],
            RolesEnum::CUSTOMER_SERVICE_VIEWER => [
                ShopPermissionsEnum::CHAT_VIEW,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS_VIEW,
                ShopPermissionsEnum::ORDERS_VIEW,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,

            ],
            RolesEnum::ACCOUNTING_ORDERS => [
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::ORDERS,
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,
            ],
            RolesEnum::MANUFACTURING_ADMIN => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS,
                ProductionPermissionsEnum::PRODUCTION_RD,
                ProductionPermissionsEnum::PRODUCTION_PROCUREMENT,
            ],
            RolesEnum::MANUFACTURING_PRODUCT_DEVELOPER => [
                ProductionPermissionsEnum::PRODUCTION_RD,
            ],
            RolesEnum::MANUFACTURING_ORCHESTRATOR => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS,
                ProductionPermissionsEnum::PRODUCTION_PROCUREMENT_VIEW,
            ],
            RolesEnum::MANUFACTURING_LINE_MANAGER => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_EDIT,
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_VIEW,
                ProductionPermissionsEnum::PRODUCTION_PROCUREMENT_VIEW,
            ],
            RolesEnum::MANUFACTURING_OPERATOR => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_VIEW,
            ],
            RolesEnum::MANUFACTURING_PREPARER => [
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_VIEW,
                ProductionPermissionsEnum::PRODUCTION_OPERATIONS_PREPARE,
            ],
            RolesEnum::SHOP_PPC => [
                ShopPermissionsEnum::PRODUCTS_VIEW,
                ShopPermissionsEnum::CRM_VIEW,
                ShopPermissionsEnum::CRM_PROSPECTS_VIEW,
                ShopPermissionsEnum::WEB_VIEW,
                ShopPermissionsEnum::ORDERS_VIEW,
                ShopPermissionsEnum::DISCOUNTS_VIEW,
                ShopPermissionsEnum::MARKETING_VIEW,
                ShopPermissionsEnum::WEB_EDIT_LANDING_PAGES,

            ]
        };
    }

    public function scope(): string
    {
        return match ($this) {
            RolesEnum::GROUP_ADMIN,
            RolesEnum::SYSTEM_ADMIN,
            RolesEnum::GROUP_WEBMASTER,
            RolesEnum::VERBA_ADMIN,
            RolesEnum::AGENTS_ADMIN,
            RolesEnum::HELP_DESK_CLERK,
            RolesEnum::HELP_DESK_SUPERVISOR,
            RolesEnum::QA,
            RolesEnum::SUPPLY_CHAIN,
            RolesEnum::SUPPLY_CHAIN_WORKER,
            RolesEnum::GOODS_MANAGER,
            RolesEnum::GOODS_VIEWER,
            RolesEnum::FINANCIALS_VIEWER,
            RolesEnum::MASTERS_MANAGER,
            RolesEnum::MASTERS_MEDIA,
            RolesEnum::MASTERS_CLERK,
            RolesEnum::MASTERS_VIEWER,
            RolesEnum::COMPLIANCE_MANAGER,
            RolesEnum::COMPLIANCE_SUPERVISOR,
            RolesEnum::COMPLIANCE_WORKER,
            RolesEnum::ORGANISATIONS_MANAGER => 'Group',

            RolesEnum::SHOP_ADMIN,
            RolesEnum::CUSTOMER_SERVICE_CLERK,
            RolesEnum::CUSTOMER_SERVICE_CALLER,
            RolesEnum::CUSTOMER_SERVICE_SUPERVISOR,
            RolesEnum::CUSTOMER_SERVICE_VIEWER,
            RolesEnum::ACCOUNTING_ORDERS,

            RolesEnum::WEBMASTER_CLERK,
            RolesEnum::WEBMASTER_SUPERVISOR,

            RolesEnum::SHOPKEEPER_CLERK,
            RolesEnum::SHOPKEEPER_SUPERVISOR,

            RolesEnum::DISCOUNTS_CLERK,
            RolesEnum::DISCOUNTS_SUPERVISOR,

            RolesEnum::MARKETING_CLERK,
            RolesEnum::MARKETING_SUPERVISOR,

            RolesEnum::SHOP_PPC

            => 'Shop',
            RolesEnum::FULFILMENT_WAREHOUSE_SUPERVISOR,
            RolesEnum::FULFILMENT_WAREHOUSE_WORKER,
            RolesEnum::WAREHOUSE_ADMIN,
            RolesEnum::WAREHOUSE_VIEWER,
            RolesEnum::GOODS_IN_VIEWER,
            RolesEnum::DISPATCH_VIEWER,
            RolesEnum::DISPATCH_CLERK,
            RolesEnum::DISPATCH_EXCEPTION_CLERK,
            RolesEnum::DISPATCH_SUPERVISOR,
            RolesEnum::GOODS_IN_CLERK,
            RolesEnum::GOODS_IN_SUPERVISOR,
            RolesEnum::RETURNS_CLERK,
            RolesEnum::STOCK_CONTROLLER => 'Warehouse',

            RolesEnum::MANUFACTURING_ADMIN,
            RolesEnum::MANUFACTURING_ORCHESTRATOR,
            RolesEnum::MANUFACTURING_LINE_MANAGER,
            RolesEnum::MANUFACTURING_OPERATOR,
            RolesEnum::MANUFACTURING_PREPARER,
            RolesEnum::MANUFACTURING_PRODUCT_DEVELOPER,
            RolesEnum::MANUFACTURING_VIEWER,
            => 'Production',
            RolesEnum::FULFILMENT_SHOP_SUPERVISOR,
            RolesEnum::FULFILMENT_SHOP_CLERK,
            RolesEnum::FULFILMENT_SHOP_VIEWER,
            => 'Fulfilment',
            default => 'Organisation'
        };
    }

    public function scopeTypes(): array
    {
        return match ($this) {
            RolesEnum::FULFILMENT_SHOP_SUPERVISOR,
            RolesEnum::FULFILMENT_SHOP_CLERK,
            RolesEnum::FULFILMENT_WAREHOUSE_SUPERVISOR,
            RolesEnum::FULFILMENT_WAREHOUSE_WORKER,
            RolesEnum::MANUFACTURING_ADMIN,
            RolesEnum::MANUFACTURING_ORCHESTRATOR,
            RolesEnum::MANUFACTURING_LINE_MANAGER,
            RolesEnum::MANUFACTURING_OPERATOR,
            RolesEnum::MANUFACTURING_PREPARER,
            RolesEnum::MANUFACTURING_PRODUCT_DEVELOPER,
            RolesEnum::MANUFACTURING_VIEWER,
            RolesEnum::FULFILMENT_SHOP_VIEWER,
            RolesEnum::SHOP_PPC
            => [OrganisationTypeEnum::SHOP],

            RolesEnum::SEO_SUPERVISOR,
            RolesEnum::SEO_CLERK,
            RolesEnum::PPC_SUPERVISOR,
            RolesEnum::PPC_CLERK,
            RolesEnum::SOCIAL_SUPERVISOR,
            RolesEnum::SOCIAL_CLERK,
            RolesEnum::SAAS_SUPERVISOR,
            RolesEnum::SAAS_CLERK,

            => [OrganisationTypeEnum::DIGITAL_AGENCY],

            RolesEnum::AGENT_MANAGER,
            RolesEnum::AGENT_CLERK
            => [OrganisationTypeEnum::AGENT],

            RolesEnum::PROCUREMENT_CLERK,
            RolesEnum::PROCUREMENT_SUPERVISOR,
            RolesEnum::PROCUREMENT_VIEWER,
            RolesEnum::DISPATCH_VIEWER,
            RolesEnum::DISPATCH_CLERK,
            RolesEnum::DISPATCH_EXCEPTION_CLERK,
            RolesEnum::DISPATCH_SUPERVISOR,
            RolesEnum::WAREHOUSE_ADMIN,
            RolesEnum::WAREHOUSE_VIEWER,
            RolesEnum::STOCK_CONTROLLER,

            => [OrganisationTypeEnum::AGENT, OrganisationTypeEnum::SHOP],
            RolesEnum::SHOP_ADMIN,

            => [OrganisationTypeEnum::DIGITAL_AGENCY, OrganisationTypeEnum::SHOP],
            default => [OrganisationTypeEnum::DIGITAL_AGENCY, OrganisationTypeEnum::AGENT, OrganisationTypeEnum::SHOP]
        };
    }

    public static function getRolesWithScope(Group|Organisation|Shop|Warehouse|Fulfilment|Production $scope): array
    {
        $roles = array_filter(RolesEnum::cases(), fn ($role) => $role->scope() == class_basename($scope));


        $rolesNames = [];
        foreach ($roles as $case) {
            $skip = false;
            if ($scope instanceof Organisation && !in_array($scope->type, $case->scopeTypes())) {
                $skip = true;
            }
            if (!$skip) {
                $rolesNames[] = self::getRoleName($case->value, $scope);
            }
        }


        return $rolesNames;
    }


    public static function getRoleName(string $rawName, Group|Organisation|Shop|Warehouse|Fulfilment|Production $scope): string
    {
        return match (class_basename($scope)) {
            'Organisation', 'Shop', 'Warehouse', 'Fulfilment', 'Production' => $rawName.'-'.$scope->id,
            default => $rawName
        };
    }


}
