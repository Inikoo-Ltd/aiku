<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import type { Component } from 'vue'

import PageHeading from '@/Components/Headings/PageHeading.vue'
import Tabs from '@/Components/Navigation/Tabs.vue'
import { useTabChange } from '@/Composables/tab-change'
import { capitalize } from '@/Composables/capitalize'
import { ctrans } from '@/Composables/useTrans'

import {
    PageHeadingTypes
} from '@/types/PageHeading'
import { Tabs as TSTabs } from '@/types/Tabs'
import { routeType } from '@/types/route'

import CollectionsShowcase from '@/Components/Dropshipping/Catalogue/CollectionsShowcase.vue'
import TableFamilies from '@/Components/Tables/Grp/Org/Catalogue/TableFamilies.vue'
import TableProducts from '@/Components/Tables/Grp/Org/Catalogue/TableProducts.vue'
import ListSelector from "@/Components/DepartmentAndFamily/ListSelector.vue"
import Button from '@/Components/Elements/Buttons/Button.vue'
import Modal from '@/Components/Utils/Modal.vue'

import { faPlus } from "@fas"
import { faSortAmountDown } from "@fal"
import { faHatCowboy } from "@far"
import { library } from "@fortawesome/fontawesome-svg-core"
import TableCollections from '@/Components/Tables/Grp/Org/Catalogue/TableCollections.vue'
import TableHistories from '@/Components/Tables/Grp/Helpers/TableHistories.vue'
import ProductCategoryTimeSeriesTable from "@/Components/Product/ProductCategoryTimeSeriesTable.vue"
import CollectionProductsOrder from "@/Components/Catalogue/CollectionProductsOrder.vue"
import CollectionFamiliesOrder from "@/Components/Catalogue/CollectionFamiliesOrder.vue"
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
library.add(faPlus, faSortAmountDown)

const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    tabs: TSTabs
    showcase?: { stats: {} }
    families?: {}
    products?: {}
    products_order?: object
    families_order?: object
    product_sales?: {}
    collections?: {}
    history?: {};
    sales?: object
    routes: {
        families: { dataList: routeType, submitAttach: routeType, detach: routeType }
        products: { dataList: routeType, submitAttach: routeType, detach: routeType }
        collections: { dataList: routeType, submitAttach: routeType, detach: routeType }
    }
    url_master: routeType | null
    can_edit_items?: boolean
    not_follow_master_items?: boolean
    salesData?: object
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
        showcase: CollectionsShowcase,
        families: TableFamilies,
        products: TableProducts,
        products_order: CollectionProductsOrder,
        families_order: CollectionFamiliesOrder,
        product_sales: TableProducts,
        collections: TableCollections,
        history: TableHistories,
        sales: ProductCategoryTimeSeriesTable,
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
    selectedIds: any[], // <- bisa array of object atau number, kita amankan dulu
    resetSelection: () => void
}) => {
    // Pastikan ambil id saja dari setiap item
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
            <!-- Only a collection that does not follow its master items is edited in the shop -->
            <section v-if="can_edit_items && currentTab == 'families'">
                <Button
                    type="secondary"
                    :label="ctrans('Attach families')"
                    icon="fal fa-plus"
                    @click="isModalOpen.families.value = true"
                    :tooltip="ctrans('Attach families to this collection')"
                />
            </section>
            <section v-if="can_edit_items && currentTab == 'products'">
                <Button
                    type="secondary"
                    :label="ctrans('Attach products')"
                    icon="fal fa-plus"
                    @click="isModalOpen.products.value = true"
                    :tooltip="ctrans('Attach products to this collection')"
                />
            </section>
          <!--   <section v-if="currentTab == 'families'">
                <Button
                    type="secondary"
                    label="Attach families"
                    icon="fal fa-plus"
                    @click="isModalOpen.families.value = true"
                    :tooltip="ctrans('Attach families to this collections')"
                />
            </section>
            <section v-if="currentTab == 'products'">
                <Button
                    type="secondary"
                    label="Attach products"
                    icon="fal fa-plus"
                    @click="isModalOpen.products.value = true"
                    :tooltip="ctrans('Attach products to this collections')"
                />
            </section>
            <section v-if="currentTab == 'collections'">
                <Button
                    type="secondary"
                    label="Attach collections"
                    icon="fal fa-plus"
                    @click="isModalOpen.collections.value = true"
                    :tooltip="ctrans('Attach products to this collections')"
                />
            </section> -->
        </template>

        <template #afterTitle2>
            <div v-if="url_master" class="flex items-center gap-1 whitespace-nowrap">
                <Link
                    :href="route(url_master.name, url_master.parameters)"
                    v-tooltip="ctrans('Go to Master collection')"
                    class="opacity-70 hover:opacity-100"
                >
                    <FontAwesomeIcon
                        icon="fab fa-octopus-deploy"
                        color="#4B0082"
                        fixed-width
                    />
                </Link>
                <FontAwesomeIcon
                    v-if="not_follow_master_items"
                    v-tooltip="ctrans('Does not follow master items (families and products)')"
                    :icon="faHatCowboy"
                    class="text-red-500"
                    fixed-width
                />
            </div>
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

    <!-- Modal: Collections -->
    <Modal
        :isOpen="isModalOpen.collections.value"
        @onClose="isModalOpen.collections.value = false"
        width="w-full max-w-6xl"
    >
        <ListSelector
            :headLabel="`${ctrans('Add collections to collection')}`"
            :routeFetch="routes.collections.dataList"
            :isLoadingSubmit="isLoading"
            @submit="(ids) =>
                onSubmitAttach({
                    closeModal: () => (isModalOpen.collections.value = false),
                    scope: 'collections',
                    routeToSubmit: routes.collections.submitAttach,
                    selectedIds: ids,
                    resetSelection: resetSelectionByScope.collections,
                })
            "
        />
        <p v-if="errorMessage" class="mt-2 text-xs text-red-500">{{ errorMessage }}</p>
    </Modal>

    <!-- Modal: Families -->
    <Modal
        :isOpen="isModalOpen.families.value"
        @onClose="isModalOpen.families.value = false"
        width="w-full max-w-6xl h-full"
    >
        <ListSelector
            :headLabel="`${ctrans('Add families to collection')}`"
            :routeFetch="routes.families.dataList"
            :isLoadingSubmit="isLoading"
            @submit="(ids) =>
                onSubmitAttach({
                    closeModal: () => (isModalOpen.families.value = false),
                    scope: 'families',
                    routeToSubmit: routes.families.submitAttach,
                    selectedIds: ids,
                    resetSelection: resetSelectionByScope.families,
                })
            "
        />
        <p v-if="errorMessage" class="mt-2 text-xs text-red-500">{{ errorMessage }}</p>
    </Modal>
</template>
