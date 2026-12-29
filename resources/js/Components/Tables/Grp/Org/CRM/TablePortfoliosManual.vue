<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 18 Mar 2024 13:45:06 Malaysia Time, Mexico City, Mexico
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ref } from "vue"
import { routeType } from "@/types/route"
import { notify } from "@kyvg/vue3-notification"
import { faTrashAlt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Portfolio } from "@/types/portfolio"


library.add(faTrashAlt)

defineProps<{
    data: {}
    tab?: string
}>()

const locale = useLocaleStore()

function itemRoute(portfolio: Portfolio) {
    return route(
        "grp.majordomo.redirect_portfolio_item",
        [portfolio.id])


}

const isDeleteLoading = ref<boolean | string>(false)
const onDeletePortfolio = async (routeDelete: routeType, portfolioReference: string) => {
    isDeleteLoading.value = portfolioReference
    try {
        router[routeDelete.method || "delete"](route(routeDelete.name, routeDelete.parameters),
            {
                onStart: () => {
                    isDeleteLoading.value = portfolioReference
                },
                onFinish: () => {
                    isDeleteLoading.value = false
                },
                onSuccess: () => {
                    notify({
                        title: ctrans("Success"),
                        text: ctrans("Portfolio :reference has been deleted", { reference: portfolioReference }),
                        type: "success"
                    })
                }
            })

    } catch {
        notify({
            title: ctrans("Something went wrong."),
            type: "error"
        })
    }
}

</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5 [&_td]:!text-xs [&_th_div]:!text-xs">
        <template #cell(item_code)="{ item: portfolio }">
            <Link :href="itemRoute(portfolio)" class="primaryLink whitespace-nowrap">
                {{ portfolio["item_code"] }}
            </Link>
        </template>

        <template #cell(platform_status)="{ item: portfolio }">
            
        </template>

        <template #cell(rrp)="{ item }">
            <div class="whitespace-nowrap tabular-nums text-gray-500">{{ item.rrp == null ? '-' : locale.currencyFormat(item.currency_code, item.rrp) }}</div>
        </template>

        <template #cell(customer_price)="{ item }">
            <div class="whitespace-nowrap tabular-nums">{{ item.customer_price == null ? '-' : locale.currencyFormat(item.currency_code, item.customer_price) }}</div>
        </template>

        <template #cell(created_at)="{ item: portfolio }">
            <div class="text-gray-500">{{ useFormatTime(portfolio["created_at"], {
                localeCode: locale.language.code,
                formatTime: "hm"
            }) }}
            </div>
        </template>

        <template #cell(action)="{ item: portfolio }">
            <Button @click="() => onDeletePortfolio(portfolio.routes.delete_route, portfolio.item_id)" :key="portfolio.item_id"
                    icon="fal fa-trash-alt" type="negative" :disabled="isDeleteLoading === portfolio.item_id"
                    :loading="isDeleteLoading === portfolio.item_id" />
        </template>

        <template #cell(matches)="{ item: portfolio }">
            
        </template>

        
        <!-- Column: actions -->
        <template #cell(actions)="{ item: portfolio }">
            
        </template>
    </Table>
</template>
