<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 23 Sep 2026, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\SysAdmin\McpChange;

use App\Enums\EnumHelperTrait;

enum McpChangeTypeEnum: string
{
    use EnumHelperTrait;

    case RELATED_PRODUCTS = 'related_products';
    case ORG_STOCK_STATE = 'org_stock_state';
    case SUPPLIER_PRODUCT_AVAILABILITY = 'supplier_product_availability';
    case PARTNER_SHOPPING_LIST = 'partner_shopping_list';
    case PRODUCTION_RECORD = 'production_record';
    case PRODUCTION_RECIPE = 'production_recipe';
    case PLACED_ORDER = 'placed_order';
    case MASTER_PRICES = 'master_prices';
    case STOCK_DELIVERY_COSTS = 'stock_delivery_costs';
    case CUSTOMER_SERVICE = 'customer_service';
    case CHAT_SPAM = 'chat_spam';
    case CHAT_CLOSED = 'chat_closed';
    case TRADE_UNIT_PROPERTIES = 'trade_unit_properties';
    case WEBSITE_REDIRECTS = 'website_redirects';
    case STOCK_LOCATIONS = 'stock_locations';
    case PRODUCTION_SETUP = 'production_setup';
    case SUPPLIER_PRODUCT_LINKS = 'supplier_product_links';
    case ORG_STOCK_AUTO_ORDERING = 'org_stock_auto_ordering';
    case ORG_STOCK_FLAGS = 'org_stock_flags';
    case INFO_WEBSITE_CONTENT = 'info_website_content';
    case PRODUCT_PACKAGING = 'product_packaging';
    case TRADE_UNIT_NON_PACKAGING = 'trade_unit_non_packaging';
    case TRADE_UNIT_BATTERY_TYPE = 'trade_unit_battery_type';
    case STAFF_CHAT_LISTS = 'staff_chat_lists';
    case CUSTOMS_INVOICE = 'customs_invoice';
    case MASTER_PRE_ORDER = 'master_pre_order';
    case PRODUCT_FAMILY = 'product_family';
    case WEBPAGE_CONTENT = 'webpage_content';
    case MAILSHOT_CONTENT = 'mailshot_content';
    case MAILSHOT_SCHEDULE = 'mailshot_schedule';
    case STARTER_PACK = 'starter_pack';
    case FAMILY_PRODUCT_ORDER = 'family_product_order';
    case SUPPLIER_COSTS = 'supplier_costs';
    case MASTER_COLLECTION_FAMILIES = 'master_collection_families';
    case OFFERS = 'offers';

    public static function labels(): array
    {
        return [
            'related_products' => __('Related products'),
            'org_stock_state'       => __('SKO state'),
            'supplier_product_availability' => __('Supplier product availability'),
            'partner_shopping_list' => __('Hub shopping list'),
            'production_record'     => __('Artefact, raw material or task'),
            'production_recipe'     => __('Artefact recipe'),
            'placed_order'          => __('Order placed'),
            'master_prices'         => __('Master prices'),
            'stock_delivery_costs'  => __('Stock delivery costs'),
            'customer_service'      => __('Customer service'),
            'chat_spam'             => __('Chat put in spam'),
            'chat_closed'           => __('Chat closed after thanks'),
            'trade_unit_properties' => __('Trade unit properties'),
            'website_redirects'     => __('Website redirects'),
            'stock_locations'       => __('SKO locations'),
            'production_setup'      => __('Factory location and work areas'),
            'supplier_product_links' => __('SKOs attached to suppliers'),
            'org_stock_auto_ordering' => __('SKOs kept out of order suggestions'),
            'org_stock_flags'       => __('SKO on demand, made in-house or made fresh'),
            'info_website_content'  => __('Info website pages and shared parts'),
            'product_packaging'     => __('Product packaging weighed'),
            'trade_unit_non_packaging' => __('Non-packaging materials of trade units'),
            'trade_unit_battery_type' => __('Battery type of trade units'),
            'staff_chat_lists'      => __('Who gets Ask CRM and Ask warehouse questions'),
            'customs_invoice'       => __('Customs invoices for a truck to a partner'),
            'master_pre_order'      => __('Master products on pre-order'),
            'product_family'        => __('Product moved to another family or made golden'),
            'webpage_content'       => __('Webpage texts (draft)'),
            'mailshot_content'      => __('Newsletter or marketing email texts (draft)'),
            'mailshot_schedule'     => __('Newsletters and marketing emails scheduled'),
            'starter_pack'          => __('Starter pack created'),
            'family_product_order'  => __('Order of the products on a family page'),
            'supplier_costs'        => __('Supplier costs and open purchase order prices'),
            'master_collection_families' => __('Families in a master collection'),
            'offers'                => __('Family offers'),
        ];
    }

    /**
     * The user switch that lets someone make, and therefore also undo, this kind of change.
     */
    public function userSwitch(): string
    {
        return match ($this) {
            McpChangeTypeEnum::RELATED_PRODUCTS, McpChangeTypeEnum::PRODUCT_FAMILY, McpChangeTypeEnum::FAMILY_PRODUCT_ORDER, McpChangeTypeEnum::MASTER_COLLECTION_FAMILIES => 'can_use_mcp_web',
            McpChangeTypeEnum::WEBSITE_REDIRECTS => 'can_use_mcp_redirects',
            McpChangeTypeEnum::ORG_STOCK_STATE, McpChangeTypeEnum::SUPPLIER_PRODUCT_AVAILABILITY, McpChangeTypeEnum::ORG_STOCK_FLAGS => 'can_use_mcp_discontinue',
            McpChangeTypeEnum::PARTNER_SHOPPING_LIST, McpChangeTypeEnum::SUPPLIER_PRODUCT_LINKS, McpChangeTypeEnum::ORG_STOCK_AUTO_ORDERING, McpChangeTypeEnum::CUSTOMS_INVOICE, McpChangeTypeEnum::SUPPLIER_COSTS => 'can_use_mcp_procurement',
            McpChangeTypeEnum::PRODUCTION_RECORD, McpChangeTypeEnum::PRODUCTION_RECIPE, McpChangeTypeEnum::PRODUCTION_SETUP => 'can_use_mcp_production',
            McpChangeTypeEnum::PLACED_ORDER => 'can_use_mcp_place_orders',
            McpChangeTypeEnum::MASTER_PRICES, McpChangeTypeEnum::MASTER_PRE_ORDER, McpChangeTypeEnum::STARTER_PACK => 'can_use_mcp_prices',
            McpChangeTypeEnum::OFFERS => 'can_use_mcp_offers',
            McpChangeTypeEnum::STOCK_DELIVERY_COSTS => 'can_use_mcp_costing',
            McpChangeTypeEnum::CUSTOMER_SERVICE, McpChangeTypeEnum::CHAT_SPAM, McpChangeTypeEnum::CHAT_CLOSED => 'can_use_mcp_customer_service',
            McpChangeTypeEnum::TRADE_UNIT_PROPERTIES, McpChangeTypeEnum::PRODUCT_PACKAGING, McpChangeTypeEnum::TRADE_UNIT_NON_PACKAGING, McpChangeTypeEnum::TRADE_UNIT_BATTERY_TYPE => 'can_use_mcp_goods',
            McpChangeTypeEnum::STOCK_LOCATIONS => 'can_use_mcp_locations',
            McpChangeTypeEnum::INFO_WEBSITE_CONTENT => 'can_use_mcp_info_websites',
            McpChangeTypeEnum::STAFF_CHAT_LISTS => 'can_use_mcp_settings',
            McpChangeTypeEnum::WEBPAGE_CONTENT => 'can_use_mcp_webpages',
            McpChangeTypeEnum::MAILSHOT_CONTENT => 'can_use_mcp_mailshots',
            McpChangeTypeEnum::MAILSHOT_SCHEDULE => 'can_use_mcp_mailshot_schedule',
        };
    }

    /**
     * An order sent to a supplier, a reply emailed to a customer or a credit on their balance has
     * already left the building: it is undone by a person, with the other party, never from the log.
     * A customs invoice may already be with the forwarder or customs, and its number is used.
     */
    public function canBeReverted(): bool
    {
        return !in_array($this, [McpChangeTypeEnum::PLACED_ORDER, McpChangeTypeEnum::CUSTOMER_SERVICE, McpChangeTypeEnum::CUSTOMS_INVOICE, McpChangeTypeEnum::STARTER_PACK]);
    }
}
