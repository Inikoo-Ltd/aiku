<script setup lang="ts">
import { ref, computed, inject } from "vue"
import { router } from "@inertiajs/vue3"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { routeType } from "@/types/route"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDownload, faGlobe } from "@fal"
import { faSkull, faExclamationTriangle } from "@fas"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"

library.add(faDownload, faGlobe, faSkull, faExclamationTriangle)

const props = defineProps<{
    data: object
    tab?: string
    tariffCodesExport?: {
        currency_code?: string
        locale?: TariffLocale
        org_stock_route?: routeType
        fields: { key: string; label: string }[]
        download_route: { xlsx: routeType; csv: routeType }
    }
}>()

type TariffLocale = "en" | "sk" | "es"

const locale = inject("locale", aikuLocaleStructure)
const descriptionLocale = ref<TariffLocale>(props.tariffCodesExport?.locale ?? "en")
const descriptionLocaleOptions: { label: string; value: TariffLocale }[] = [
    { label: "EN", value: "en" },
    { label: "SK", value: "sk" },
    { label: "ES", value: "es" },
]
const currencyCode = computed(() => props.tariffCodesExport?.currency_code)

const exportPanel = ref()
const exportFields = computed(() => props.tariffCodesExport?.fields ?? [])
const selectedColumns = ref<string[]>(exportFields.value.map(f => f.key))

const allColumnsSelected = computed({
    get: () => !!exportFields.value.length && selectedColumns.value.length === exportFields.value.length,
    set: (value: boolean) => {
        selectedColumns.value = value ? exportFields.value.map(f => f.key) : []
    }
})

const exportUrl = (type: 'csv' | 'xlsx') => {
    const r = props.tariffCodesExport?.download_route?.[type]
    if (!r?.name) return ''

    const base = route(r.name, r.parameters) as unknown as string
    const query = new URLSearchParams()
    selectedColumns.value.forEach(column => query.append('columns[]', column))
    query.append('locale', descriptionLocale.value)

    const q = query.toString()
    return q ? base + (base.includes('?') ? '&' : '?') + q : base
}

const exportColumns = (type: 'csv' | 'xlsx') => {
    if (!selectedColumns.value.length) return
    window.open(exportUrl(type), '_blank')
}

const orgStockUrl = (slug: string) => {
    const r = props.tariffCodesExport?.org_stock_route
    return r?.name ? route(r.name, { ...r.parameters, orgStock: slug }) : ''
}

const incompleteRow = computed(() => (props.data as any)?.data?.find((row: any) => row.is_incomplete))
</script>

<template>
  <div>
    <div v-if="incompleteRow"
        class="mb-3 flex items-start gap-3 rounded border-2 border-red-500 bg-red-50 px-4 py-3 text-red-700">
        <FontAwesomeIcon :icon="faExclamationTriangle" class="mt-0.5 text-xl" fixed-width />
        <div class="min-w-0">
            <div class="font-semibold">{{ ctrans("Missing tariff code or country of origin") }}</div>
            <div class="text-sm">
                {{ ctrans("These parts cannot be declared for customs until they are fixed in their trade unit:") }}
            </div>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="offender in incompleteRow.offenders" :key="offender.part" class="flex flex-wrap items-center gap-x-2">
                    <a v-if="offender.org_stock_slug" :href="orgStockUrl(offender.org_stock_slug)" target="_blank"
                        class="font-semibold underline underline-offset-2 hover:no-underline">{{ offender.part }}</a>
                    <span v-else class="font-semibold">{{ offender.part }}</span>
                    <span class="text-red-600/80 truncate max-w-md">{{ offender.trade_unit_name }}</span>
                    <span class="text-xs">
                        {{ [
                            offender.missing_tariff_code ? ctrans("no tariff code") : null,
                            offender.missing_origin ? ctrans("no country of origin") : null,
                        ].filter(Boolean).join(" + ") }}
                    </span>
                    <a v-if="offender.trade_unit_slug"
                        :href="route('grp.goods.trade-units.edit', offender.trade_unit_slug)" target="_blank"
                        class="text-xs font-semibold underline underline-offset-2 hover:no-underline">
                        {{ ctrans("Edit trade unit") }}
                    </a>
                    <span v-else class="text-xs italic">{{ ctrans("no trade unit linked") }}</span>
                </li>
            </ul>
        </div>
    </div>

    <Table :resource="data" :name="tab">
        <template v-if="tariffCodesExport?.download_route" #add-on-button>
            <SegmentedToggle v-model="descriptionLocale" :options="descriptionLocaleOptions" :ariaLabel="ctrans('Description language')" />
            <Button :icon="faDownload" :label="ctrans('Export')" type="tertiary" size="xs"
                @click="exportPanel.toggle($event)" />

            <Popover ref="exportPanel">
                <div class="w-72">
                    <div class="flex items-center gap-2 pb-2 mb-2 border-b border-gray-200">
                        <Button :icon="faDownload" label="XLSX" type="tertiary"
                            :disabled="!selectedColumns.length" @click="exportColumns('xlsx')" />
                        <Button :icon="faDownload" label="CSV" type="tertiary"
                            :disabled="!selectedColumns.length" @click="exportColumns('csv')" />
                    </div>

                    <label class="flex items-center gap-2 px-1 py-1.5 font-medium cursor-pointer select-none">
                        <Checkbox v-model="allColumnsSelected" :binary="true" />
                        <span>{{ ctrans("Select all") }}</span>
                    </label>

                    <div class="max-h-72 overflow-y-auto">
                        <label v-for="field in exportFields" :key="field.key"
                            class="flex items-center gap-2 px-1 py-1.5 cursor-pointer select-none hover:bg-gray-50 rounded">
                            <Checkbox v-model="selectedColumns" :value="field.key" />
                            <span>{{ field.label }}</span>
                        </label>
                    </div>
                </div>
            </Popover>
        </template>

        <template #cell(tariff_code)="{ item }">
            <span v-if="item.is_incomplete" class="inline-flex items-center gap-1.5 font-semibold text-red-600">
                <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width />
                {{ ctrans("Missing") }}
            </span>
            <span v-else>{{ item.tariff_code }}</span>
        </template>

        <template #cell(description)="{ item }">
            <span v-if="item.is_incomplete" class="block max-w-xs text-xs font-semibold text-red-600">
                {{ ctrans("No tariff code and/or country of origin — customs clearance will fail") }}
            </span>
            <span v-else class="block max-w-xs text-xs text-gray-500">{{ item.descriptions?.[descriptionLocale] ?? item.description }}</span>
        </template>

        <template #cell(origin)="{ item }">
            <span v-if="item.origin" class="inline-flex items-center gap-1.5">
                <img :src="`/flags/${item.origin.toLowerCase()}.png`" :alt="item.origin"
                    v-tooltip="item.origin_name || item.origin"
                    class="h-3.5 w-5 object-cover rounded-sm" loading="lazy" decoding="async" />
                {{ item.origin }}
            </span>
        </template>

        <template #cell(dg)="{ item }">
            <span>
                <FontAwesomeIcon v-if="item.dg" :icon="faSkull" class="text-red-500" :title="ctrans('Dangerous goods')" fixed-width />
            </span>
        </template>

            <template #cell(parts)="{ item }">
                <div class="flex flex-wrap gap-1">
                    <span v-for="part in item.parts" :key="part" class="text-xs px-1.5 py-0.5 rounded"
                        :class="item.is_incomplete ? 'bg-red-100 text-red-700 font-semibold' : 'bg-gray-100 text-gray-600'">{{ part }}</span>
                </div>
            </template>

        <template #cell(weight)="{ item }">
            <span class="tabular-nums">{{ item.weight }} kg</span>
        </template>

        <template #cell(amount)="{ item }">
            <span class="tabular-nums">{{ locale.currencyFormat(currencyCode, item.amount) }}</span>
        </template>
    </Table>
  </div>
</template>
