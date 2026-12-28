<script setup lang='ts'>
import { onMounted, nextTick } from 'vue'
import Modal from '@/Components/Utils/Modal.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { ctrans } from '@/Composables/useTrans'
import { Pie } from 'vue-chartjs'
import { useLayoutStore } from "@/Stores/layout"
import { inject, ref } from 'vue'
import { Link, router } from "@inertiajs/vue3"
import { notify } from "@kyvg/vue3-notification"
import JsBarcode from 'jsbarcode'

import { Chart as ChartJS, ArcElement, Tooltip, Legend, Colors } from 'chart.js'
import { routeType } from "@/types/route";
import Icon from '@/Components/Icon.vue'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { useFormatTime } from '@/Composables/useFormatTime'
import { printBarcode } from '@/Composables/printBarcode'
import PalletStoredItemAvailableStock from '@/Components/Fulfilment/PalletReturns/PalletStoredItemAvailableStock.vue'
import ModalPalletStoredItemReservedStock from '@/Components/Fulfilment/PalletReturns/ModalPalletStoredItemReservedStock.vue'

import { faEmptySet } from '@fas'
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faShare, faSeedling, faInventory, faSignOutAlt, faGhost, faCheck, faTimes, faCheckDouble, faWarehouseAlt, faFragile, faSpellCheck, faPencil, faPlus } from "@fal"

library.add(faShare, faSeedling, faInventory, faSignOutAlt, faGhost, faCheck, faTimes, faCheckDouble, faWarehouseAlt, faFragile, faSpellCheck, faPencil, faPlus)

/** The Movements tab of this same page, narrowed to one pallet */
const movementsHref = (palletReference: string) => {
    const query = new URLSearchParams({ tab: "movements", "movements_filter[global]": palletReference })
    return `${window.location.pathname}?${query.toString()}`
}

ChartJS.register(ArcElement, Tooltip, Legend, Colors)

const props = defineProps<{
    data: {
        stored_item: {
            total_quantity: number,
            slug: string,
        },
        pieData: {
            stats: {
                label: string,
                value: number,
            }[]
        },
        route_pallets: routeType,
        pallets: Array<{
            id: number
            slug: string
            reference: string | null
            state: string
            state_label: string
            state_icon: any
            location: { id: number | null, code: string | null, slug: string | null }
            last_picked_from: { code: string, moved_at: string | null } | null
            quantity: number
            reserved_quantity: number
            available_quantity: number
            reserved_in_other_returns: unknown[]
        }>
        route_update_stored_item: routeType
        barcode?: string | null
        barcode_update_route?: routeType
    }
}>()

const locale = inject('locale', aikuLocaleStructure)

const environment = useLayoutStore().app.environment
const isLoading = ref(false)
const _editTable = ref(null)
const totalQty = props.data.pallets.reduce((total, item) => total + item.quantity, 0)
const options = {
    responsive: true,
    plugins: {
        legend: {
            display: false
        },
        tooltip: {
            titleFont: {
                size: 10,
                weight: 'lighter'
            },
            bodyFont: {
                size: 11,
                weight: 'bold'
            }
        },
    }
}

const onChangeStoredItem = (data) => {
    router.patch(
        route(props.data.route_update_stored_item.name, props.data.route_update_stored_item.parameters),
        { pallets: data },
        {
            onBefore: () => {
                isLoading.value = true
            },
            onSuccess: () => {
                if (_editTable.value) _editTable.value.editable = false
            },
            onError: (error: {} | string) => {
                isLoading.value = false
                notify({
                    title: ctrans('Something went wrong.'),
                    text: ctrans('Failed to save'),
                    type: 'error',
                })
            }
        })
}

// Generate link to pallet
const generateLinkPallet = () => {

    switch (route().current()) {
        case 'grp.org.fulfilments.show.crm.customers.show.stored-items.show':
            return route(
                'grp.org.fulfilments.show.crm.customers.show.stored-items.show',
                {
                    ...route().params,
                    tab: 'pallets',
                });
        default:
            null
    }
}

const _modalReservedStock = ref<InstanceType<typeof ModalPalletStoredItemReservedStock> | null>(null)

const generateLinkPalletShow = (pallet: { slug?: string }): string | undefined => {
    if (!pallet.slug) {
        return undefined
    }

    const params = route().params as Record<string, string | undefined>

    switch (route().current()) {
        case 'grp.org.warehouses.show.inventory.stored_items.current.show':
            return route('grp.org.warehouses.show.inventory.pallets.current.show', {
                organisation: params.organisation,
                warehouse: params.warehouse,
                pallet: pallet.slug,
            })
        case 'grp.org.fulfilments.show.crm.customers.show.stored-items.show':
            return route('grp.org.fulfilments.show.crm.customers.show.pallets.show', {
                organisation: params.organisation,
                fulfilment: params.fulfilment,
                fulfilmentCustomer: params.fulfilmentCustomer,
                pallet: pallet.slug,
            })
        default:
            return undefined
    }
}

// Generate link to audit
const generateLinkAudit = (data: { last_audit_slug?: string | null }) => {
    if (!data?.last_audit_slug) {
        return ''
    }

    switch (route().current()) {
        case 'grp.org.fulfilments.show.crm.customers.show.stored-items.show':
            return route('grp.org.fulfilments.show.crm.customers.show.stored-item-audits.show', {
                organisation: route().params['organisation'],
                fulfilment: route().params['fulfilment'],
                fulfilmentCustomer: route().params['fulfilmentCustomer'],
                storedItemAudit: data.last_audit_slug
            });
        case 'retina.fulfilment.itemised_storage.stored_items.show':
            return route('retina.fulfilment.storage.stored-items-audits.show',
                [
                    data.last_audit_slug
                ]
            );
        default:
            return ''
    }
}

const printBarcodePallet = (id: string, code: string) => {
    printBarcode(id, code)
};


const renderItemBarcode = () => {
    if (props.data.barcode) {
        JsBarcode('#storedItemBarcode', props.data.barcode, {
            format: /^\d{13}$/.test(props.data.barcode) ? "EAN13" : "CODE128",
            lineColor: "rgb(41 37 36)",
            width: 2,
            height: 70,
            background: "#F9FAFB",
            displayValue: true
        })
    }
}

onMounted(() => {
    if (props.data.stored_item.slug) {
        JsBarcode('#palletBarcode', props.data.stored_item.slug, {
            lineColor: "rgb(41 37 36)",
            width: 2,
            height: 70,
            background: "#F9FAFB",
            displayValue: true
        })
    }
    renderItemBarcode()
})

// Section: edit or add the item's own barcode (usually the manufacturer's EAN13 on the goods),
// typed by hand or fed by a scanner into the input
const isBarcodeModalOpen = ref(false)
const barcodeInput = ref("")
const isSavingBarcode = ref(false)
const barcodeInputElement = ref<HTMLInputElement | null>(null)

const openBarcodeModal = () => {
    barcodeInput.value = props.data.barcode || ""
    isBarcodeModalOpen.value = true
    nextTick(() => barcodeInputElement.value?.focus())
}

const saveBarcode = (value: string | null) => {
    if (!props.data.barcode_update_route || isSavingBarcode.value) return

    router.patch(
        route(props.data.barcode_update_route.name, props.data.barcode_update_route.parameters),
        { barcode: value },
        {
            preserveScroll: true,
            onStart: () => isSavingBarcode.value = true,
            onFinish: () => isSavingBarcode.value = false,
            onSuccess: () => {
                isBarcodeModalOpen.value = false
                nextTick(renderItemBarcode)
            },
            onError: (errors) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: errors.barcode || ctrans("Could not save the barcode"),
                    type: "error",
                })
            },
        }
    )
}


</script>

<template>
    <div class="px-4 md:px-8 py-6 grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-6">

        <div class="max-w-xl mt-1 grid grid-cols-1 gap-x-6 gap-y-8 xl:gap-x-8 h-fit ">
            <div class="flex flex-wrap items-start gap-4">
                <div class="relative border rounded-lg p-4 shadow-sm bg-gray-50 group w-full">
                    <div class="text-sm font-medium text-center mb-2">{{ ctrans("Reference") }}</div>
                    <div class="relative">
                        <div v-if="props.data.stored_item.slug" class="relative hover:bg-black/30 rounded-lg p-2">
                            <svg id="palletBarcode" class="w-full group-hover:fill-black"></svg>
                        </div>
                        <div v-else
                            class="text-sm italic text-gray-400 flex flex-col justify-center items-center space-y-2">
                            <div>{{ ctrans("No customer reference barcode") }}</div>
                            <div>
                                <FontAwesomeIcon :icon="faEmptySet" class="text-3xl" fixed-width />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="relative border rounded-lg p-4 shadow-sm bg-gray-50">
                    <div class="text-sm font-medium text-center mb-2">{{ ctrans("Barcode") }}</div>
                    <div v-if="props.data.barcode" class="relative rounded-lg p-2">
                        <svg id="storedItemBarcode" class="mx-auto"></svg>
                        <button
                            v-if="props.data.barcode_update_route"
                            type="button"
                            v-tooltip="ctrans('Edit barcode')"
                            class="absolute -right-2 -top-2 rounded-full border bg-white p-1.5 text-gray-400 hover:text-gray-700"
                            @click="openBarcodeModal">
                            <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                        </button>
                    </div>
                    <button
                        v-else-if="props.data.barcode_update_route"
                        type="button"
                        class="flex h-[70px] w-full min-w-56 items-center justify-center gap-x-2 rounded-lg border-2 border-dashed border-gray-300 px-4 text-gray-400 hover:border-gray-400 hover:text-gray-600"
                        @click="openBarcodeModal">
                        <FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
                        {{ ctrans("Add barcode (type or scan it)") }}
                    </button>
                    <div v-else class="text-sm italic text-gray-400">{{ ctrans("No barcode") }}</div>
                </div>
            </div>
            <div class="w-full overflow-hidden rounded-xl border border-gray-300">
                <div class=" flex flex-col justify-center gap-x-4 border-b border-gray-900/5 bg-gray-50 p-6">
                    <div class="space-x-1">
                        <Icon :data="data.stored_item?.state_icon" />
                        <span v-if="data.stored_item?.name">{{ data.stored_item.name }}</span>
                        <span v-else class="text-gray-500 italic">({{ ctrans('No name') }})</span>
                    </div>
                    <div v-tooltip="ctrans('Date created')" class="text-sm/6 text-gray-500 w-fit">{{
                        useFormatTime(data.stored_item?.created_at) }}</div>
                </div>

                <dl class="-my-3 divide-y divide-gray-100 px-6 py-4 text-sm/6">
                    <div class="flex justify-between gap-x-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Reference") }}</dt>
                        <dd class="flex items-start gap-x-2">
                            <div class="font-medium">{{ data.stored_item.reference || '-' }}</div>
                        </dd>
                    </div>

                    <div class="flex justify-between gap-x-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Customer") }}</dt>
                        <dd class="flex items-start gap-x-2">
                            <div class="font-medium">{{ data.stored_item?.customer_name || '-' }}</div>
                        </dd>
                    </div>

                    <div class="flex justify-between gap-x-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Pallet") }}</dt>
                        <dd class="flex items-start gap-x-2">
                            <Link v-if="generateLinkPallet()" :href="generateLinkPallet()" class="primaryLink">
                            {{ locale.number(data.stored_item?.pallets?.length || 0) }}
                            </Link>
                            <div v-else class="font-medium">{{ locale.number(data.stored_item?.pallets?.length || 0) }}
                            </div>
                        </dd>
                    </div>

                    <div class="flex justify-between gap-x-4 py-3">
                        <dt class="text-gray-500">{{ ctrans("Last audit") }}</dt>
                        <dd class="flex items-start gap-x-2">

                            <Link v-if="data.stored_item?.last_audit_at && generateLinkAudit(data)"
                                :href="generateLinkAudit(data)" class="primaryLink">
                                {{ useFormatTime(data.stored_item?.last_audit_at) }}
                            </Link>
                            <div v-else class="font-medium">{{ useFormatTime(data.stored_item?.last_audit_at) }}</div>
                        </dd>
                    </div>

                </dl>
            </div>
        </div>

        <!-- Box: Quantity highlight -->
        <div class="h-fit flex md:justify-end">
            <div class="w-full md:max-w-lg rounded-xl border border-gray-300 overflow-hidden">
                <!-- Total quantity -->
                <div class="flex flex-col items-center justify-center gap-y-2 border-b border-gray-900/5 bg-gray-50 px-6 py-5">
                    <div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ ctrans("Quantity in warehouse") }}</div>
                    <div class="text-4xl font-bold tabular-nums leading-none text-gray-800">
                        {{ locale.number(data.stored_item?.total_quantity || 0) }}
                    </div>
                    <div class="inline-flex items-center gap-x-2 rounded-full border border-gray-200 bg-white px-2.5 py-0.5">
                        <Icon :data="data.stored_item?.state_icon" />
                        <span class="text-sm font-medium text-gray-600">{{ data.stored_item?.state_label || '-' }}</span>
                    </div>
                </div>

                <!-- Breakdown per pallet / location -->
                <div class="px-6 py-4">
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Per pallet / location") }}</span>
                        <span class="text-xs text-gray-400">{{ locale.number(data.pallets?.length || 0) }} {{ ctrans("pallets") }}</span>
                    </div>
                    <div v-if="data.pallets?.length" class="flex flex-col divide-y divide-gray-100">
                        <div v-for="pallet in data.pallets" :key="pallet.id" class="flex items-center justify-between gap-x-4 py-2 text-sm">
                            <component
                                :is="generateLinkPalletShow(pallet) ? Link : 'div'"
                                :href="generateLinkPalletShow(pallet)"
                                class="-mx-2 flex min-w-0 items-center gap-x-2 rounded px-2 py-1"
                                :class="generateLinkPalletShow(pallet) ? 'transition-colors hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:bg-[var(--app-accent-soft)] focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]' : ''"
                            >
                                <Icon :data="pallet.state_icon" />
                                <span class="truncate font-medium" :class="generateLinkPalletShow(pallet) ? 'primaryLink' : 'text-gray-700'">{{ pallet.reference || ctrans('To be delivered') }}</span>
                                <span v-if="pallet.location?.code" class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-500">{{ pallet.location.code }}</span>
                            </component>
                            <div class="flex shrink-0 items-center gap-x-3">
                                <Link
                                    v-if="pallet.last_picked_from?.code"
                                    :href="movementsHref(pallet.reference ?? '')"
                                    v-tooltip="ctrans('Last picked from :location on :date · see movements', { location: pallet.last_picked_from.code, date: useFormatTime(pallet.last_picked_from.moved_at ?? undefined) })"
                                    class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-500 transition-colors hover:bg-[var(--app-accent-soft)] hover:text-[var(--app-accent-strong)]"
                                >
                                    {{ ctrans("from :location", { location: pallet.last_picked_from.code }) }}
                                </Link>
                                <span class="text-xs text-gray-400">{{ pallet.state_label }}</span>
                                <PalletStoredItemAvailableStock
                                    class="font-semibold text-gray-800"
                                    :quantityInPallet="pallet.quantity"
                                    :availableQuantity="pallet.available_quantity"
                                    :reservedQuantity="pallet.reserved_quantity"
                                    @showReservations="_modalReservedStock?.open(data.stored_item, { ...pallet, quantity_in_pallet: pallet.quantity })"
                                />
                            </div>
                        </div>
                    </div>
                    <div v-else class="py-2 text-sm italic text-gray-400">{{ ctrans("Not stored in any pallet") }}</div>
                </div>
            </div>
        </div>

        <!-- Box: Pie chart -->
        <div v-if="false"
            class="h-fit flex flex-col col-span-2 justify-between px-5 py-3 rounded-lg border border-gray-100 shadow tabular-nums">
            <div class="sm:flex sm:items-center">
                <div class="sm:flex-auto">
                    <h1 class="font-semibold leading-6">
                        {{ ctrans("Pallets that contain this item") }} <span class="font-light">({{ data.pieData.stats.length }})</span>
                    </h1>
                </div>
            </div>

            <!-- Pie -->
            <div class="w-full flex justify-center items-center">
                <div class="w-40 mx-auto my-5">
                    <Pie :data="{
                        labels: data.pieData.stats.map(stat => stat.label),
                        datasets: [{
                            data: data.pieData.stats.map(stat => stat.value),
                            hoverOffset: 4
                        }]
                    }" :options="options" />
                </div>
            </div>

            <!-- Total Stored Item -->
            <div class="sm:flex sm:items-center mt-4">
                <div class="sm:flex-auto">
                    <h1 class="font-semibold leading-6">
                        {{ ctrans("Total Stored Item Quantity") }}: <span class="font-light">{{ totalQty }}</span>
                    </h1>
                </div>
            </div>
        </div>

        <!-- Mini Table -->
    </div>

    <ModalPalletStoredItemReservedStock ref="_modalReservedStock" :title="ctrans('Stock reserved by open returns')" />

    <!-- Modal: add or edit the item's own barcode by typing or scanning into the input -->
    <Modal :isOpen="isBarcodeModalOpen" @onClose="isBarcodeModalOpen = false" width="w-full max-w-md">
        <div class="space-y-4">
            <div class="text-lg font-semibold">{{ ctrans("Item barcode") }}</div>
            <div class="text-sm text-gray-500">
                {{ ctrans("The barcode printed on the goods themselves, usually the manufacturer's EAN13. Type it, or click the field and scan the item with a barcode scanner.") }}
            </div>
            <input
                ref="barcodeInputElement"
                v-model="barcodeInput"
                type="text"
                autocomplete="off"
                spellcheck="false"
                class="w-full rounded-md border-gray-300 py-2 px-3 font-mono text-lg tracking-wide focus:border-indigo-500 focus:ring-indigo-500"
                @keydown.enter.prevent="saveBarcode(barcodeInput.trim() || null)"
            />
            <div class="flex justify-between">
                <Button
                    v-if="props.data.barcode"
                    :label="ctrans('Remove barcode')"
                    type="negative"
                    :loading="isSavingBarcode"
                    @click="saveBarcode(null)" />
                <div v-else />
                <div class="flex gap-x-2">
                    <Button :label="ctrans('Cancel')" type="tertiary" @click="isBarcodeModalOpen = false" />
                    <Button :label="ctrans('Save')" :loading="isSavingBarcode" @click="saveBarcode(barcodeInput.trim() || null)" />
                </div>
            </div>
        </div>
    </Modal>
</template>
