<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 27 Jan 2024 15:13:18 Malaysia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import PageHeading from '@/Components/Headings/PageHeading.vue'
import { capitalize } from "@/Composables/capitalize"
import TablePalletReturns from "@/Components/Tables/Grp/Org/Fulfilment/TablePalletReturns.vue"
import TablePalletReturnItemUploads from "@/Components/Tables/TablePalletReturnItemUploads.vue"
import HasPickTablePalletReturns from "@/Components/Tables/Grp/Org/Fulfilment/HasPickTablePalletReturns.vue"
import PalletReturnsBatchLabels from "@/Components/Fulfilment/PalletReturns/PalletReturnsBatchLabels.vue"
import Button from '@/Components/Elements/Buttons/Button.vue'
import { PageHeadingTypes } from '@/types/PageHeading'
import Tabs from "@/Components/Navigation/Tabs.vue"
import { computed, ref } from "vue"
import type { Component } from "vue"
import type { Navigation } from "@/types/Tabs"
import { useTabChange } from "@/Composables/tab-change"
import { faSeedling, faNarwhal, faStream, faSignOutAlt } from '@fal'
import {library} from "@fortawesome/fontawesome-svg-core";
import { routeType } from '@/types/route'
import { ctrans } from '@/Composables/useTrans'

library.add(faSeedling, faNarwhal, faStream, faSignOutAlt)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    data: {}
    tabs: {
        current: string
        navigation: Navigation
    }
    returns?: {}
    uploads?: {}
    todo?: boolean
    picking_session_route?: routeType
    batch_labels?: {
        shippers: { id: number; name: string }[]
        store_route: routeType
        pdf_route: routeType
    } | null
}>()

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const selectedPalletReturns = ref<number[]>([])
const loading = ref(false)
const pickingSessionError = ref<string | null>(null)

const isSelectable = computed(() => ((props.todo ?? false) || !!props.batch_labels) && currentTab.value === 'returns')

const component = computed(() => {
    const components: Component = {
        returns: TablePalletReturns,
        uploads: TablePalletReturnItemUploads
    }

    return components[currentTab.value]
})

const showPickingSessionButton = computed(() => {
    return (props.todo ?? false) && currentTab.value === 'returns' && selectedPalletReturns.value.length > 0
})

function createPickingSession() {
    if (selectedPalletReturns.value.length === 0) return

    pickingSessionError.value = null

    if (!props.picking_session_route) {
        pickingSessionError.value = ctrans('Something went wrong. Please try again or contact support.')
        return
    }

    loading.value = true

    router.post(
        route(props.picking_session_route.name, props.picking_session_route.parameters),
        { pallet_returns: selectedPalletReturns.value },
        {
            onFinish: () => {
                loading.value = false
            },
            onError: (errors) => {
                loading.value = false
                if (errors.message) {
                    pickingSessionError.value = errors.message
                }
            },
        }
    )
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #other>
            <Button
                v-if="showPickingSessionButton"
                type="create"
                :label="ctrans('Picking session')"
                :loading="loading"
                @click="createPickingSession"
            />
            <span v-if="pickingSessionError" class="text-xs text-red-500">{{ pickingSessionError }}</span>
            <PalletReturnsBatchLabels
                v-if="batch_labels && currentTab === 'returns'"
                :batch-labels="batch_labels"
                :selected="selectedPalletReturns"
            />
        </template>
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />
    <HasPickTablePalletReturns
        v-if="isSelectable"
        :tab="currentTab"
        :data="props[currentTab]"
        v-model:selectedPalletReturns="selectedPalletReturns"
    />
    <component
        v-else
        :is="component"
        :tab="currentTab"
        :data="props[currentTab]"
    ></component>
</template>
