/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 19 Mar 2023 14:00:48 Malaysia Time, Kuala Lumpur, Malaysia
 * Updated: Sat, 06 Sep 2025 15:01:00 Local
 * Copyright (c) 2023-2025, Raul A Perusquia Flores
 */

import {routeType} from "./route"

// This interface mirrors App\Http\Resources\CRM\CustomerSalesChannelsResource
// Keep fields aligned with the resource payload keys.
export interface CustomerSalesChannel {
    slug: string
    id: number
    reference: string | null
    name: string | null
    number_portfolios: number
    number_portfolio_broken: number
    number_clients: number
    number_customer_clients: number
    number_orders: number
    type: string
    status: string
    total_amount: number | string | null
    platform_code: string
    platform_name: string
    platform_image: string
    user_data: string

    reconnect_route: routeType
    store_url?: string | null

    can_connect_to_platform: boolean
    exist_in_platform: boolean
    platform_status: boolean
    not_ready_reason?: string | null
    woo_uploads_waiting?: number
    woo_server_probe?: {
        requested_at: string
        checking: boolean
        servers: { ip: string | null, ok: boolean, reason: string | null }[]
    } | null
    stock_management_off?: boolean
    shopify_uninstall_url?: string | null

    customer_company_name: string
    customer_slug: string
    customer_id: number
}
