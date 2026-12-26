<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import type { Component } from 'vue'

import PageHeading from '@/Components/Headings/PageHeading.vue'
import Tabs from '@/Components/Navigation/Tabs.vue'
import { useTabChange } from '@/Composables/tab-change'
import { capitalize } from '@/Composables/capitalize'
import { ctrans } from '@/Composables/useTrans'
import MasterCollectionShowcase from '@/Components/Navigation/MasterCollectionShowcase.vue'

import {
    PageHeadingTypes
} from '@/types/PageHeading'
import { Tabs as TSTabs } from '@/types/Tabs'
import { routeType } from '@/types/route'

import TableFamilies from '@/Components/Tables/Grp/Org/Catalogue/TableFamilies.vue'
import TableProducts from '@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue'
import ListSelector from "@/Components/DepartmentAndFamily/ListSelector.vue"
import Button from '@/Components/Elements/Buttons/Button.vue'
import Modal from '@/Components/Utils/Modal.vue'
import ImagesManagement from "@/Components/Goods/ImagesManagement.vue";

import { faPlus } from "@fas"
import { faSortAmountDown } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import TableCollections from '@/Components/Tables/Grp/Org/Catalogue/TableCollections.vue'
import TableHistories from '@/Components/Tables/Grp/Helpers/TableHistories.vue'
import TableMasterCollections from '@/Components/Tables/Grp/Goods/TableMasterCollections.vue'
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue"
import TableMasterFamilies from '@/Components/Tables/Grp/Goods/TableMasterFamilies.vue'
import TableMasterProducts from '@/Components/Tables/Grp/Goods/TableMasterProducts.vue'
import CollectionProductsOrder from '@/Components/Catalogue/CollectionProductsOrder.vue'
import CollectionFamiliesOrder from '@/Components/Catalogue/CollectionFamiliesOrder.vue'
library.add(faPlus, faSortAmountDown)

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    tabs: TSTabs
    showcase?: { stats: {} }
    families?: {}
    products?: {}
    collections?: {}
    shop_collections?: {}
    history?: {};
    images?:{};
    products_order?: object
    families_order?: object
    salesData?: object
    sales?: object
    routes: {
        products: { dataList: routeType, submitAttach: routeType, detach: routeType }
        collections: { dataList: routeType, submitAttach: routeType, detach: routeType }
    }
}>()

const currentTab = ref(props.tabs.current)
const isLoading = ref<string | boolean>(false)
const errorMessage = ref<string>('')

const selectedFamiliesId = ref<number[]>([])
const selectedProductsId = ref<number[]>([])

const isModalOpen = {
    families: ref(false),
    products: ref(false),
    collections: ref(false),
}

const handleTabUpdate = (tabSlug: string) => {
    useTabChange(tabSlug, currentTab)
    errorMessage.value = ''
}

const component = computed(() => {
    const components: Record<string, Component> = {
        showcase: MasterCollectionShowcase,
        families: TableMasterFamilies,
        products: TableMasterProducts,
        collections: TableMasterCollections,
        shop_collections: TableCollections,
        history: TableHistories,
        images: ImagesManagement,
        sales: ProductCategoryTimeSeriesTable,
        products_order: CollectionProductsOrder,
        families_order: CollectionFamiliesOrder,
    }
    return components[currentTab.value]
})

const resetSelectionByScope = {
    products: () => (selectedProductsId.value = []),
    families: () => (selectedFamiliesId.value = []),
}

const onSubmitAttach = async ({
    closeModal,
    scope,
    routeToSubmit,
    selectedIds,
    resetSelection
}: {
    closeModal: () => void,
    scope: 'products' | 'families',
    routeToSubmit: routeType,
    selectedIds: any[],
    resetSelection: () => void
}) => {

    const ids = selectedIds.map(item => typeof item === 'object' ? item.id : item)

    if (!ids.length) return
    isLoading.value = 'submitAttach'

    router.post(route(routeToSubmit.name, routeToSubmit.parameters), {
        [scope]: ids
    }, {
        preserveScroll: true,
        onSuccess: () => {
            closeModal()
            resetSelection()
        },
        onError: (errors: any) => {
            errorMessage.value = String(Object.values(errors ?? {})[0] ?? ctrans('Failed to attach :tscope, please try again.', { tscope: scope }))
        },
        onFinish: () => {
            isLoading.value = false
        }
    })
}

</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #other>
            <section v-if="currentTab == 'products'">
                <Button
                    type="secondary"
                    :label="ctrans('Attach products')"
                    icon="fal fa-plus"
                    @click="isModalOpen.products.value = true"
                    :tooltip="ctrans('Attach products to this collections')"
                />
            </section>
        </template>
    </PageHeading>

    <Tabs
        :current="currentTab"
        :navigation="tabs.navigation"
        @update:tab="handleTabUpdate"
    />

    <component
        :is="component"
        :data="props[currentTab as keyof typeof props]"
        :tab="currentTab"
        :routes="props.routes?.[currentTab]"
        :salesData="salesData"
        :isCheckBox="false"
    />

    <!-- Modal: Products -->
    <Modal
        :isOpen="isModalOpen.products.value"
        @onClose="isModalOpen.products.value = false"
        width="w-full max-w-6xl"
    >
        <ListSelector
            :headLabel="`${ctrans('Add products to collection')}`"
            :routeFetch="routes.products.dataList"
            :isLoadingSubmit="isLoading"
            @submit="(ids) =>
                onSubmitAttach({
                    closeModal: () => (isModalOpen.products.value = false),
                    scope: 'products',
                    routeToSubmit: routes.products.submitAttach,
                    selectedIds: ids,
                    resetSelection: resetSelectionByScope.products,
                })
            "
        />
        <p v-if="errorMessage" class="mt-2 text-xs text-red-500">{{ errorMessage }}</p>
    </Modal>
</template>
