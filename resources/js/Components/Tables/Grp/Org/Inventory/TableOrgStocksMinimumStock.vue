<!--
  -  Author: Artha <artha@aw-advantage.com>
  -  Created: Mon, 19 Oct 2026 10:00:00 Central Indonesia Time, Sanur, Bali, Indonesia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { inject, ref } from "vue"
import axios from "axios"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { ctrans } from "@/Composables/useTrans"
import { RouteParams } from "@/types/route-params"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { currentMinimumStock, currentShortfall, type SavedMinimumStocks } from "@/Composables/minimumStockRow"

const props = defineProps<{
    data: object
    tab?: string
    canEdit?: boolean
    warehouse?: string
    canViewSkos?: boolean
}>()

interface MinimumStockRow {
    id: number
    slug: string
    code: string
    name: string
    family_code: string | null
    family_slug: string | null
    stock: number
    minimum_stock: number | null
    shortfall: number | null
    on_order: number
}

const locale = inject("locale", aikuLocaleStructure)
const routeParams = route().params as RouteParams
const warehouseSlug = props.warehouse ?? routeParams.warehouse

const savingRows = ref<number[]>([])
const drafts = ref<Record<number, number | null>>({})
const savedMinimumStocks = ref<SavedMinimumStocks>({})
const saveErrors = ref<Record<number, string>>({})

function orgStockRoute(orgStock: MinimumStockRow) {
    return route("grp.org.warehouses.show.inventory.org_stocks.all_org_stocks.show", [
        routeParams.organisation,
        warehouseSlug,
        orgStock.slug,
    ])
}

function familyRoute(slug: string) {
    return route("grp.org.warehouses.show.inventory.org_stock_families.show", [
        routeParams.organisation,
        warehouseSlug,
        slug,
    ])
}

async function saveMinimumStock(orgStock: MinimumStockRow) {
    if (!(orgStock.id in drafts.value) || savingRows.value.includes(orgStock.id)) {
        return
    }

    const draft = drafts.value[orgStock.id]
    const minimumStock = draft === null || draft === undefined ? null : Number(draft)

    if (minimumStock === currentMinimumStock(orgStock, savedMinimumStocks.value)) {
        delete drafts.value[orgStock.id]
        return
    }

    savingRows.value.push(orgStock.id)
    delete saveErrors.value[orgStock.id]

    try {
        await axios.patch(
            route("grp.org.warehouses.show.inventory.org_stocks.update", [
                routeParams.organisation,
                warehouseSlug,
                orgStock.slug,
            ]),
            { minimum_stock: minimumStock }
        )

        savedMinimumStocks.value[orgStock.id] = minimumStock
        delete drafts.value[orgStock.id]
    } catch (error: any) {
        saveErrors.value[orgStock.id] = error?.response?.data?.message ?? ctrans("Failed to save the minimum stock")
    } finally {
        savingRows.value = savingRows.value.filter((id) => id !== orgStock.id)
    }
}
</script>

<template>
    <Table :resource="data" :name="tab ?? 'minimum_stocks'">
        <template #cell(code)="{ item: orgStock }">
            <Link v-if="canViewSkos !== false" :href="orgStockRoute(orgStock) as string" class="primaryLink whitespace-nowrap">
                {{ orgStock.code }}
            </Link>
            <span v-else class="whitespace-nowrap">{{ orgStock.code }}</span>
        </template>

        <template #cell(family_code)="{ item: orgStock }">
            <Link
                v-if="orgStock.family_slug && canViewSkos !== false"
                :href="familyRoute(orgStock.family_slug) as string"
                class="primaryLink whitespace-nowrap"
            >
                {{ orgStock.family_code }}
            </Link>
            <span v-else-if="orgStock.family_code" class="whitespace-nowrap">{{ orgStock.family_code }}</span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(stock)="{ item: orgStock }">
            <span class="tabular-nums">{{ locale.number(Number(orgStock.stock)) }}</span>
        </template>

        <template #cell(minimum_stock)="{ item: orgStock }">
            <div v-if="canEdit" class="flex flex-col items-end">
                <div class="flex items-center justify-end gap-x-2">
                    <LoadingIcon v-if="savingRows.includes(orgStock.id)" />
                    <InputNumber
                        :modelValue="drafts[orgStock.id] !== undefined ? drafts[orgStock.id] : currentMinimumStock(orgStock, savedMinimumStocks)"
                        :min="0"
                        :max="999999"
                        :maxFractionDigits="3"
                        :placeholder="ctrans('Not set')"
                        size="small"
                        inputClass="w-24 text-right tabular-nums"
                        @input="(event) => (drafts[orgStock.id] = event.value as number | null)"
                        @blur="() => saveMinimumStock(orgStock)"
                        @keydown.enter="(event: KeyboardEvent) => (event.target as HTMLInputElement).blur()"
                    />
                </div>
                <p v-if="saveErrors[orgStock.id]" class="mt-1 text-xs text-red-600">{{ saveErrors[orgStock.id] }}</p>
            </div>
            <span v-else-if="currentMinimumStock(orgStock, savedMinimumStocks) !== null" class="tabular-nums">
                {{ locale.number(Number(currentMinimumStock(orgStock, savedMinimumStocks))) }}
            </span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(shortfall)="{ item: orgStock }">
            <span v-if="currentShortfall(orgStock, savedMinimumStocks)" class="tabular-nums font-semibold text-red-600">
                {{ locale.number(Number(currentShortfall(orgStock, savedMinimumStocks))) }}
            </span>
            <span v-else class="text-gray-400">-</span>
        </template>

        <template #cell(on_order)="{ item: orgStock }">
            <span v-if="Number(orgStock.on_order) > 0" class="tabular-nums">{{ locale.number(Number(orgStock.on_order)) }}</span>
            <span v-else class="text-gray-400">-</span>
        </template>
    </Table>
</template>
