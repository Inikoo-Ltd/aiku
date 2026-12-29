/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 21 Mar 2023 00:11:49 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

export interface Website {
    id:string,
    shop_slug?: string,
    fulfilment_slug?: string,
    slug: string,
    state: string,
    code: string
    domain: string
    name: string
    created_at: string
    updated_at: string
    unique_visitors?: {
        days: string[]
        visitors: number[]
        total: number
    } | null

}
