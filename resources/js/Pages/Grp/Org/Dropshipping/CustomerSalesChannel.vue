<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 04 May 2025 16:27:31 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import { useTabChange } from "@/Composables/tab-change"
import { PageHeadingTypes } from "@/types/PageHeading"
import { ctrans } from "@/Composables/useTrans"
import { computed, ref } from "vue"
import type { Component } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faShopify, faTiktok } from "@fortawesome/free-brands-svg-icons"
import { faStore, faBookmark, faUndoAlt, faSlidersH } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import { data } from "autoprefixer"
import CustomerSalesChannelShowcase from "@/Pages/Grp/Org/Dropshipping/CustomerSalesChannelShowcase.vue";
import EditModel from "@/Pages/Grp/EditModel.vue"

library.add(faStore, faBookmark, faUndoAlt, faSlidersH)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    tabs: {
        current: string
        navigation: {}
    }
    showcase?: {
        stats: {
            name: string
            number_orders: number
            number_customer_clients: number
            number_portfolios: number
        }
        platform: {}
        customer_sales_channel: {}
        platform_user: {}
    }
    history?: {}
    settings?: {
        blueprint: {}[]
        args: {}
    }
}>()

let currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const component = computed(() => {
    const components: Component = {
        showcase: CustomerSalesChannelShowcase,
        history: TableHistories
    }

    return components[currentTab.value]
})

const isModalAddress = ref(false)
</script>

<template>
    <PageHeading :data="pageHead">
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />

    <template v-if="currentTab === 'settings'">
        <EditModel v-if="settings" embedded :title="title" :pageHead="pageHead" :formData="settings" />
        <div v-else class="p-4 space-y-4">
            <div v-for="row in 4" :key="row" class="h-9 max-w-2xl rounded bg-gray-200 animate-pulse" />
        </div>
    </template>
    <component v-else :is="component" :data="props[currentTab]" :tab="currentTab"/>
</template>
