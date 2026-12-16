/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

import { usePage } from "@inertiajs/vue3"
import { route } from "ziggy-js"

export const websiteRouteParams = (): Record<string, string> => {
    const params = route().params as Record<string, string>

    if (params.shop) {
        return params
    }

    const [organisation, shop, website] = (usePage().props.website as { route?: { parameters?: string[] } } | null)?.route?.parameters ?? []

    return { ...params, organisation, shop, website }
}
