<!--
* Author: Vika Aqordi
* Created on: 2026-04-22 09:25
* Github: https://github.com/aqordeon
* Copyright: 2026
-->

<!-- Similar to SelectPickingLocation.vue -->

<script setup lang="ts">
import { inject, ref } from 'vue'
import { Link } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faInventory } from "@fal"
import RadioButton from "@/Components/Pure/RadioButton.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { twBreakPoint } from "@/Composables/useWindowSize"
import { RouteParams } from "@/types/route-params"
import { ctrans } from "@/Composables/useTrans"
import MoveStockControl from "@/Components/Warehouse/Inventory/StocksManagement/MoveStockControl.vue"

const screenType = inject('screenType', ref('desktop'))

library.add(faInventory)

const props = defineProps<{
    isOpen: boolean
    item: any | null
    selectedLocationCode: string
}>()

const emit = defineEmits<{
    close: []
    select: [locationCode: string]
}>()

const generateLocationRoute = (location: any): string => {
    if (!location.location_slug) return "#"
    return route("grp.org.warehouses.show.infrastructure.locations.show", [
        (route().params as RouteParams).organisation,
        (route().params as RouteParams).warehouse,
        location.location_slug,
    ])
}
</script>

<template>
    <Dialog
        :visible="isOpen"
        @update:visible="(value) => { if (!value) emit('close') }"
        modal
        :header="`${ctrans('Location list for')} ${item?.org_stock_code ?? ''}`"
        :draggable="false"
        :dismissableMask="screenType === 'desktop'"
        :style="{ width: '48rem' }"
        :breakpoints="{ '1280px': '70vw', '992px': '80vw', '768px': '90vw', '576px': '95vw' }"
        :contentStyle="{ maxHeight: '80vh', overflow: 'auto' }"
    >
        <div v-if="item?.org_stock_id" class="flex justify-center mb-4">
            <MoveStockControl
                :fetchRoute="{
                    name: 'grp.json.warehouse.org_stock.stocks_management',
                    parameters: {
                        warehouse: (route().params as RouteParams).warehouse,
                        orgStock: item.org_stock_id,
                    },
                }"
            />
        </div>

        <div class="rounded p-1 grid grid-cols-2 lg:grid-cols-3 gap-3">
            <div
                v-for="location in item?.locations"
                :key="location.location_code"
                class="xbg-slate-100 border border-slate-300 rounded w-full flex justify-between gap-x-3 items-center px-2 py-1"
            >
                <label :for="location.location_code" class="flex flex-wrap">
                    <span
                        v-if="location.location_code"
                        v-tooltip="location.quantity <= 0 ? ctrans('Location has no stock') : ''"
                        :class="location.quantity <= 0 ? 'text-gray-400' : ''"
                    >
                        <Link :href="generateLocationRoute(location)" class="bg-gradient-to-t from-yellow-300/50 to-yellow-200/50 px-1">
                            {{ location.location_code }}
                        </Link>
                    </span>
                    <span v-else class="text-gray-400 italic">({{ ctrans('Unknown') }})</span>
                    <span v-tooltip="ctrans('Total stock in this location')" class="ml-1 whitespace-nowrap text-gray-400 tabular-nums border  rounded px-1 text-xs"
                        :class="Number(location.quantity) > 0 ? 'border-gray-300' : 'border-red-300 opacity-70'"
                    >
                        <span v-if="Number(location.quantity) > 0">{{ Number(location.quantity) }} {{ ctrans("stocks") }}</span>
                        <span v-else class="text-red-500 italic">{{ ctrans('Empty') }}</span>
                    </span>
                </label>
                <RadioButton
                    :modelValue="selectedLocationCode"
                    @update:modelValue="(e: string) => emit('select', e)"
                    :size="twBreakPoint().includes('lg') ? undefined : 'large'"
                    :inputId="location.location_code"
                    :disabled="location.quantity <= 0"
                    name="location"
                    :value="location.location_code"
                />
            </div>
        </div>
    </Dialog>
</template>
