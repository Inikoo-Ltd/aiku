/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 06:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { computed, inject } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"

export const useChatRoute = () => {
    const layout = inject("layout", layoutStructure)

    return computed(() => {
        const organisation = layout.currentParams?.organisation
        const shop = layout.currentParams?.shop
        const fulfilment = layout.currentParams?.fulfilment
        const isChatAgent = !!layout.user?.is_agent

        if (organisation && shop) {
            return {
                name: isChatAgent ? "grp.org.shops.show.chat.inbox" : "grp.org.shops.show.chat.reports",
                parameters: { organisation, shop },
                root: "grp.org.shops.show.chat.",
            }
        }

        if (organisation && fulfilment) {
            return {
                name: "grp.org.fulfilments.show.chat.reports",
                parameters: { organisation, fulfilment },
                root: "grp.org.fulfilments.show.chat.",
            }
        }

        if (organisation) {
            return {
                name: isChatAgent ? "grp.org.chat.inbox" : "grp.org.chat.reports",
                parameters: { organisation },
                root: "grp.org.chat.",
            }
        }

        return { name: isChatAgent ? "grp.chat.inbox" : "grp.chat.reports", parameters: {}, root: "grp.chat." }
    })
}
