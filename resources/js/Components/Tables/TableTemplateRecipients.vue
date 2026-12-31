<!--
  - Author: eka yudinata (https://github.com/ekayudinata)
  - Created: Thursday, 8 Jan 2026 11:33:00 Central Indonesia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2026, eka yudinata
  -->

<script setup lang="ts">
import {
    faCheck,
    faDumpster,
    faEnvelopeOpen,
    faExclamationCircle,
    faExclamationTriangle,
    faHandPaper,
    faInboxIn,
    faMousePointer,
    faPaperPlane,
    faSpellCheck,
    faSquare,
    faTimesCircle,
    faVirus,
    faEnvelope,
    faBan,
    faUsers,
    faSpinner,
    faDownload,
    faCalendarPlus,
    faInfoCircle
} from "@fal";
import { library } from "@fortawesome/fontawesome-svg-core";
import { reactive, computed, watch, ref, onMounted, nextTick } from "vue";
import { useFormatTime } from "@/Composables/useFormatTime";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown, faFilter, faTimes, faPlus } from "@fas"
import MultiselectTagsInfiniteScroll from '@/Components/Forms/Fields/MultiselectTagsInfiniteScroll.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { Button as ButtonPrime } from 'primevue'
import RadioButton from '@/Components/Pure/RadioButton.vue'
import InputText from '@/Components/Pure/InputText.vue'
import InputNumber from "@/Components/Pure/InputNumber.vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import Badge from 'primevue/badge'
import Dropdown from '@/Components/Pure/Select.vue'
import MultiSelect from '@/Components/Pure/MultiSelect.vue'
import Calendar from "@/Components/Pure/PureDatePicker.vue"
import Checkbox from '@/Components/Pure/Checkbox.vue'
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import ToggleButton from '@/Components/Pure/ToggleButton.vue'
import { routeType } from '@/types/route'
import axios from 'axios'
import PureMultiselectInfiniteScroll from '@/Components/Pure/PureMultiselectInfiniteScroll.vue'
import '@vuepic/vue-datepicker/dist/main.css'
import "@/Composables/initialiseLeaflet"
import { LMap, LTileLayer, LMarker, LTooltip, LCircle } from "@vue-leaflet/vue-leaflet"
import { useFilterRecipients } from "@/Composables/useFilterRecipients";
import { ctrans } from "@/Composables/useTrans"

library.add(
    faSpellCheck,
    faPaperPlane,
    faExclamationCircle,
    faVirus,
    faInboxIn,
    faMousePointer,
    faExclamationTriangle,
    faSquare,
    faEnvelopeOpen,
    faMousePointer,
    faDumpster,
    faHandPaper,
    faCheck,
    faTimesCircle,
    faEnvelope,
    faBan,
    faChevronDown,
    faFilter,
    faTimes,
    faPlus,
    faSpinner,
    faDownload,
    faCalendarPlus,
    faInfoCircle
);

const props = withDefaults(defineProps<{
    recipientFilterRoute?: routeType
    filters: Record<string, any>,
    filtersStructure: Record<string, any>
    recipientsRecipe: any,
    shopId: number,
    estimatedRecipients?: number,
    shopSlug: string
    showSave?: boolean
    exportRoutes?: { xlsx: routeType, csv: routeType }
    stateOptions?: { value: string, label: string, count: number }[]
    stateFilter?: string[]
    statusOptions?: { value: string, label: string, count: number }[]
    statusFilter?: string[]
    upcomingReadyCount?: number
    upcomingOutOfStockCount?: number
    upcomingFilter?: string | null
    estimateLabel?: string
    showEstimate?: boolean
    inlineEstimate?: boolean
    exportFields?: { key: string, label: string }[]
    channels?: Record<string, boolean>
    channelOptions?: { value: string, label: string }[]
    reloadOnly?: string[]
    pendingKeys?: string[]
}>(), {
    showSave: true,
    showEstimate: true,
    estimateLabel: 'Estimated Recipients',
});

const {
    isByOrderValueInvalid,
    activeFilters,
    activeFilterCount,
    isAllCustomers,
    readyFilters,
    addFilter,
    removeFilter,
    clearAllFilters,
    isAmountRangeInvalid,
    fetchCustomers,
    getLatLngToLocation,
    onMapClick,
    onMarkerDrag,
    radiusInMeters,
    shouldShowMap,
    findOnMapErrors,
    saveFilters,
    getPostalCodeModel,
    hydrateSavedFilters,
    extraQuery,
} = useFilterRecipients(props)

const selectedChannels = ref<Record<string, boolean>>({ ...(props.channels ?? {}) })

if (props.channelOptions?.length) {
    extraQuery.channels = { ...selectedChannels.value }
}

/* The selection no longer rides along per row: the server answers per row whether the
   campaign holds that contact, so a channel change just re-asks.

   The ticks are attached to this one call rather than kept in extraQuery, which every reload
   path shares. A channel change redefines which populations are in play, so ticks belonging to
   one the user has just switched off are answered for and dropped. A filter change is browsing,
   not a statement about membership, and sends nothing: the server reads no pending_keys, says
   nothing about them, and the selection survives untouched. Carrying them in extraQuery would
   also leave them in the URL, where Table's own paging rebuilds the query string from, and every
   later page would go on asking a question only the channel boxes meant to ask. */
const onChannelChange = () => {
    extraQuery.channels = { ...selectedChannels.value }
    fetchCustomers(props.pendingKeys?.length ? { pending_keys: [...props.pendingKeys] } : {})
}

const selectedStates = ref<string[]>(props.stateFilter ? [...props.stateFilter] : [])

if (props.stateOptions?.length) {
    extraQuery.state = [...selectedStates.value]
}

const onStateChange = () => {
    extraQuery.state = [...selectedStates.value]
    fetchCustomers()
}

const selectedStatuses = ref<string[]>(props.statusFilter ? [...props.statusFilter] : [])

if (props.statusOptions?.length) {
    extraQuery.status = [...selectedStatuses.value]
}

const onStatusChange = () => {
    extraQuery.status = [...selectedStatuses.value]
    fetchCustomers()
}

const selectedUpcoming = ref<string | null>(props.upcomingFilter ?? null)

if (props.upcomingReadyCount !== undefined) {
    extraQuery.upcoming = selectedUpcoming.value
}

const toggleUpcoming = (value: 'ready' | 'out_of_stock') => {
    selectedUpcoming.value = selectedUpcoming.value === value ? null : value
    extraQuery.upcoming = selectedUpcoming.value
    fetchCustomers()
}

const exportPanel = ref()

const selectedColumns = ref<string[]>(props.exportFields ? props.exportFields.map(f => f.key) : [])

const allColumnsSelected = computed({
    get: () => !!props.exportFields?.length && selectedColumns.value.length === props.exportFields.length,
    set: (value: boolean) => {
        selectedColumns.value = value ? (props.exportFields ?? []).map(f => f.key) : []
    }
})

const exportUrl = (type: 'csv' | 'xlsx') => {
    const r = props.exportRoutes?.[type]
    if (!r?.name) return ''

    const base = route(r.name, { ...r.parameters, type }) as unknown as string

    const current = new URLSearchParams(window.location.search)
    const filterQuery = new URLSearchParams()
    current.forEach((value, key) => {
        if (key === 'filters' || key.startsWith('filters[') || key === 'state' || key.startsWith('state[') || key === 'status' || key.startsWith('status[') || key === 'upcoming' || key === 'filter[tag]' || key === 'filter[language]') {
            filterQuery.append(key, value)
        }
    })

    if (props.exportFields?.length) {
        selectedColumns.value.forEach(column => filterQuery.append('columns[]', column))
    }

    const query = filterQuery.toString()
    if (!query) {
        return base
    }

    return base + (base.includes('?') ? '&' : '?') + query
}

const exportColumns = (type: 'csv' | 'xlsx') => {
    if (!selectedColumns.value.length) {
        return
    }

    window.open(exportUrl(type), '_blank')
}

const filterMenu = ref()

const availableFilters = computed(() => {
    const list: any[] = []

    Object.values(props.filtersStructure).forEach((group: any) => {
        Object.entries(group.filters).forEach(([key, filter]: any) => {
            if (!activeFilters.value[key]) {
                list.push({
                    label: filter.label,
                    description: filter.description,
                    icon: filter.icon ?? faFilter,
                    command: () => addFilter(key, filter)
                })
            }
        })
    })

    return list
})

const onPresetChange = (filter: any, event: any) => {
    const preset = event.value

    filter.value.date_range_preset = preset

    if (preset === 'custom') {
        filter.value.date_range = null
        return
    }

    const days = Number(preset)
    if (!isNaN(days)) {
        const end = new Date()
        const start = new Date()
        start.setDate(end.getDate() - days)
        filter.value.date_range = [start, end]
    }
}

const formatNumber = (num: number | null | undefined) => {
    return new Intl.NumberFormat('en-GB').format(num ?? 0)
}

const preloadedEntities = reactive<Record<string, any[]>>({})
const preloadEntityOptions = async (key: string, ids: number[]) => {
    if (!ids?.length) return
    const routeMap = {
        by_family: {
            name: 'grp.json.shop.families',
            param: props.shopId
        },

        by_family_never_ordered: {
            name: 'grp.json.shop.families',
            param: props.shopId
        },
        by_subdepartment: {
            name: 'grp.json.shop.sub_departments',
            param: props.shopId
        },
        by_departments: {
            name: 'grp.json.shop.departments',
            param: props.shopSlug
        }
    }

    const cfg = routeMap[key]
    if (!cfg) return

    const res = await axios.get(route(cfg.name, {
        shop: cfg.param,
        ids
    }))

    preloadedEntities[key] = res.data.data
}

function getEntityFetchRoute(key: string) {
    if (key === 'by_family' || key === 'by_family_never_ordered') {
        return {
            name: 'grp.json.shop.families',
            parameters: { shop: props.shopId }
        }
    }

    if (key === 'by_subdepartment') {
        return {
            name: 'grp.json.shop.sub_departments',
            parameters: { shop: props.shopId }
        }
    }

    if (key === 'by_departments') {
        return {
            name: 'grp.json.shop.departments',
            parameters: { shop: props.shopSlug }
        }
    }

    return null
}

function onBasketModeChange(filter: { value: { mode: any; date_range: any[] | null; }; }, event: { value: any; }) {
    const val = event.value

    filter.value.mode = val

    if (val === 'custom') {
        filter.value.date_range = null
        return
    }

    const days = Number(val)
    if (!isNaN(days)) {
        const end = new Date()
        const start = new Date()
        start.setDate(end.getDate() - days)

        filter.value.date_range = [
            formatDate(start),
            formatDate(end)
        ]
    }
}

const isDateRangeMissing = (filter: any) =>
    !!filter.config.options?.date_range?.required && !filter.value.date_range?.[0]

function formatDate(d: Date) {
    return d.toISOString().split('T')[0]
}

onMounted(async () => {
    if (props.recipientsRecipe) {
        activeFilters.value = hydrateSavedFilters(
            props.recipientsRecipe,
            props.filtersStructure
        )

        for (const [key, filter] of Object.entries(activeFilters.value)) {
            if (filter.config.type === 'entity_behaviour') {
                await preloadEntityOptions(key, filter.value.ids)
            }

            if (filter.config.label === 'By Family Never Ordered' && filter.value.ids) {
                await preloadEntityOptions(key, [filter.value.ids])
            }
        }
        await nextTick()
        fetchCustomers()
    }
})

watch(
    () => activeFilters.value,
    (filters) => {
        Object.values(filters).forEach((filter: any) => {
            if (!filter?.config || !filter?.value) return

            const val = filter.value

            if (filter.config.type === 'entity_behaviour') {
                if (val.combine_logic === false && Array.isArray(val.behaviors) && val.behaviors.length > 1) {
                    val.behaviors = [val.behaviors[0]]
                }
            }

            if (filter.config.type === 'location') {

                if (val.mode === 'direct') {
                    if (val.lat || val.lng || val.radius || val.location) {
                        val.location = ''
                        val.radius = null
                        val.radius_custom = null
                        val.lat = null
                        val.lng = null
                        val.zoom = null
                        val.resolved = false
                    }
                }

                if (val.mode === 'radius') {
                    if ((val.country_ids && val.country_ids.length) || (val.postal_codes && val.postal_codes.length)) {
                        val.country_ids = []
                        val.postal_codes = []
                    }
                }
            }
        })
    },
    { deep: true }
)

</script>

<template>
    <div class="px-4 sm:px-6 lg:px-8 py-3">
        <div class="flex flex-col gap-2 mb-4 rounded-lg border border-gray-200 bg-gray-50 p-2 xl:flex-row xl:items-center xl:justify-between">
            <!-- left side -->
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <div v-if="channelOptions?.length" class="flex items-center gap-4 h-[30px] px-2.5 rounded-lg border border-gray-200 bg-gray-50 text-xs">
                    <label v-for="option in channelOptions" :key="option.value"
                        class="flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" v-model="selectedChannels[option.value]" @change="onChannelChange"
                            class="rounded border-gray-300 text-[var(--app-accent)] focus:ring-[var(--app-accent)]" />
                        <span class="text-xs text-gray-700 whitespace-nowrap">{{ ctrans(option.label) }}</span>
                    </label>
                </div>

                <FloatingMenu :model="availableFilters" ref="filterMenu">
                    <template #item="{ item, props: itemProps }">
                        <a v-bind="itemProps.action" class="flex items-center gap-2">
                            <FontAwesomeIcon v-if="item.icon" :icon="item.icon" class="text-gray-500" fixed-width aria-hidden="true" />
                            <span class="grow">{{ ctrans(item.label) }}</span>
                            <FontAwesomeIcon v-if="item.description" :icon="faInfoCircle"
                                v-tooltip="{ content: ctrans(item.description), placement: 'right' }"
                                class="text-gray-400 hover:text-gray-600" fixed-width />
                        </a>
                    </template>
                </FloatingMenu>

                <Button @click="filterMenu.toggle($event)" class="!h-[30px] px-2.5 !text-xs" :type="'secondary'">
                    <FontAwesomeIcon :icon="faPlus" fixed-width />
                    <span>{{ ctrans("Filter") }}</span>

                    <Badge v-if="activeFilterCount" :value="activeFilterCount" class="ml-2" />
                </Button>

                <MultiSelect v-if="stateOptions?.length" v-model="selectedStates" :options="stateOptions"
                    optionLabel="label" optionValue="value" :placeholder="ctrans('Any state')" :maxSelectedLabels="2"
                    :showToggleAll="false" class="!h-[30px] !rounded-lg !border-gray-200 !bg-gray-50 !text-xs !shadow-none items-center w-max max-w-[14rem]" appendTo="body" @change="onStateChange"
                    :pt="{ label: { class: 'whitespace-nowrap !flex !items-center !py-0 !text-xs' } }">
                    <template #option="{ option }">
                        <div class="flex justify-between items-center gap-4 w-full">
                            <span>{{ option.label }}</span>
                            <span class="text-xs text-gray-400">{{ option.count }}</span>
                        </div>
                    </template>
                </MultiSelect>

                <MultiSelect v-if="statusOptions?.length" v-model="selectedStatuses" :options="statusOptions"
                    optionLabel="label" optionValue="value" :placeholder="ctrans('Any status')" :maxSelectedLabels="2"
                    :showToggleAll="false" class="!h-[30px] !rounded-lg !border-gray-200 !bg-gray-50 !text-xs !shadow-none items-center w-max max-w-[14rem]" appendTo="body" @change="onStatusChange"
                    :pt="{ label: { class: 'whitespace-nowrap !flex !items-center !py-0 !text-xs' } }">
                    <template #option="{ option }">
                        <div class="flex justify-between items-center gap-4 w-full">
                            <span>{{ option.label }}</span>
                            <span class="text-xs text-gray-400">{{ option.count }}</span>
                        </div>
                    </template>
                </MultiSelect>

                <Button v-if="upcomingReadyCount !== undefined"
                    :key="'ready-' + (selectedUpcoming === 'ready')" @click="toggleUpcoming('ready')"
                    :type="selectedUpcoming === 'ready' ? 'primary' : 'secondary'"
                    :tooltip="ctrans('Upcoming Transactions Ready')" class="!h-[30px] px-2.5 !text-xs shrink-0 whitespace-nowrap">
                    <FontAwesomeIcon :icon="faCalendarPlus" fixed-width />
                    <span>{{ ctrans("Upcoming: ready") }}</span>
                    <Badge :value="upcomingReadyCount" class="ml-2" />
                </Button>

                <Button v-if="upcomingOutOfStockCount !== undefined"
                    :key="'oos-' + (selectedUpcoming === 'out_of_stock')" @click="toggleUpcoming('out_of_stock')"
                    :type="selectedUpcoming === 'out_of_stock' ? 'red' : 'red_outline'"
                    :tooltip="ctrans('Upcoming Transactions Out of Stock / Not for Sale')" class="!h-[30px] px-2.5 !text-xs shrink-0 whitespace-nowrap">
                    <FontAwesomeIcon :icon="faBan" fixed-width />
                    <span>{{ ctrans("Upcoming: out of stock") }}</span>
                    <Badge :value="upcomingOutOfStockCount" class="ml-2" />
                </Button>

                <Button :label="ctrans('Apply Filters')" :type="'primary'" class="!h-[30px] px-2.5 !text-xs shrink-0 whitespace-nowrap" @click="() => fetchCustomers()" />

                <Button v-if="Object.keys(activeFilters).length" :label="ctrans('Clear filters')" type="warning" class="!h-[30px] px-2.5 !text-xs shrink-0 whitespace-nowrap"
                    @click="clearAllFilters" />
            </div>
            <!-- right side -->
            <div class="flex flex-wrap items-center gap-3 shrink-0 xl:justify-end">
                <div v-if="showEstimate && inlineEstimate" class="flex items-center gap-2 whitespace-nowrap px-1 text-xs">
                    <FontAwesomeIcon :icon="faUsers" class="text-gray-400" fixed-width aria-hidden="true" />
                    <span class="font-semibold tabular-nums text-gray-900">{{ formatNumber(estimatedRecipients) }}</span>
                    <span class="text-gray-500">{{ ctrans(estimateLabel) }}</span>
                </div>

                <template v-if="exportRoutes">
                    <div v-if="exportFields?.length">
                        <Button :icon="faDownload" :label="ctrans('Export')" type="tertiary" class="!h-[30px] !text-xs"
                            @click="exportPanel.toggle($event)" />

                        <Popover ref="exportPanel">
                            <div class="w-72">
                                <div class="flex items-center gap-2 pb-2 mb-2 border-b border-gray-200">
                                    <Button :icon="faDownload" label="XLSX" type="tertiary"
                                        :disabled="!selectedColumns.length" @click="exportColumns('xlsx')" />
                                    <Button :icon="faDownload" label="CSV" type="tertiary"
                                        :disabled="!selectedColumns.length" @click="exportColumns('csv')" />
                                </div>

                                <label
                                    class="flex items-center gap-2 px-1 py-1.5 font-medium cursor-pointer select-none">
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
                    </div>

                    <div v-else class="rounded-md">
                        <a :href="exportUrl('csv')" target="_blank" rel="noopener">
                            <Button :icon="faDownload" label="CSV" type="tertiary" class="rounded-r-none" />
                        </a>
                        <a :href="exportUrl('xlsx')" target="_blank" rel="noopener">
                            <Button :icon="faDownload" label="XLSX" type="tertiary" class="border-l-0 rounded-l-none" />
                        </a>
                    </div>
                </template>

                <Button v-if="showSave" :label="ctrans('Save recipients')" type="positive" icon="save" @click="saveFilters"
                    class="!h-[30px] px-2.5 !text-xs" :disabled="isByOrderValueInvalid" />
            </div>
        </div>
        <div v-if="Object.keys(activeFilters).length" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
            <div v-for="(filter, key) in readyFilters" :key="key"
                class="filter-card border rounded p-4 bg-gray-50 relative min-w-0">

                <div v-if="filter.config" class="flex justify-between mb-2">
                    <span class="font-medium flex items-center gap-1.5">
                        {{ filter.config.label ? ctrans(filter.config.label) : '-' }}
                        <FontAwesomeIcon v-if="filter.config.description" :icon="faInfoCircle"
                            v-tooltip="ctrans(filter.config.description)"
                            class="text-gray-400 hover:text-gray-600 cursor-help" fixed-width />
                    </span>
                    <Button :icon="faTimes" type="negative" @click="removeFilter(key)" />
                </div>
                <span
                    class="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20 mb-2">
                    {{ ctrans("Active") }}
                </span>
                <!-- BOOLEAN -->
                <template v-if="filter.config.type === 'boolean'" class="mt-2">
                    <template v-if="key === 'orders_collection' || key === 'by_showroom_orders' || key === 'due_to_reorder'">
                        <ToggleButton v-model="filter.value" onLabel="Active" offLabel="Inactive" class="mb-3 w-full"
                            disabled />
                    </template>
                    <template v-if="key === 'orders_in_basket'">
                        <!-- TIME FRAME -->
                        <Dropdown v-model="filter.value.mode" :options="[
                            { label: '1–3 Days ago', value: 3 },
                            { label: 'Last 7 Days', value: 7 },
                            { label: 'Last 14 Days', value: 14 },
                            { label: 'Custom range', value: 'custom' }
                        ]" optionLabel="label" optionValue="value" :placeholder="ctrans('Select time frame')" class="w-full mb-2"
                            appendTo="body" @change="onBasketModeChange(filter, $event)" />

                        <!-- DATE RANGE (only custom) -->
                        <Calendar v-if="filter.value.mode === 'custom'" v-model="filter.value.date_range"
                            :placeholder="ctrans('Select a date range')" selectionMode="range" dateFormat="yy-mm-dd" showIcon
                            showClear class="w-full" appendTo="body" />

                    </template>
                    <template v-else-if="filter.config.options?.date_range">
                        <label class="block text-xs font-medium text-gray-500 mb-1">
                            {{ filter.config.options.date_range.label }}
                        </label>

                        <!-- PRESET SELECT (if exists) -->
                        <Dropdown v-if="filter.config.options.date_range.presets"
                            :options="filter.config.options.date_range.presets" v-model="filter.value.date_range_preset"
                            class="w-full mb-2" :placeholder="ctrans('Select time frame')"
                            @change="onPresetChange(filter, $event)" />

                        <!-- CALENDAR -->
                        <Calendar
                            v-if="filter.value.date_range_preset === 'custom' || !filter.config.options.date_range_presets"
                            v-model="filter.value.date_range" selectionMode="range" dateFormat="yy-mm-dd" showIcon
                            showClear :placeholder="ctrans('Select a date range')" class="w-full" appendTo="body"
                            :invalid="isDateRangeMissing(filter)" />
                        <small v-if="isDateRangeMissing(filter)" class="block text-red-500 mt-1">
                            {{ ctrans("Pick a start date, this filter is ignored until then.") }}
                        </small>
                        <small v-if="filter.config.options.date_range.hint" class="block text-gray-500 mt-1">
                            {{ ctrans(filter.config.options.date_range.hint) }}
                        </small>
                    </template>

                    <div v-if="filter.config.options?.percentage" class="mt-2">
                        <label class="block text-xs font-medium text-gray-500 mb-1">
                            {{ ctrans(filter.config.options.percentage.label) }}
                        </label>
                        <InputNumber v-model="filter.value.percentage" :min="1" :max="100" suffix="%"
                            class="w-full" inputClass="w-full" />
                    </div>

                    <!-- AMOUNT RANGE -->
                    <div v-if="filter.config.options?.amount_range" class="grid grid-cols-2 gap-2 mt-2">
                        <InputNumber :min="0" v-model="filter.value.amount_range.min" :placeholder="ctrans('Minimum amount')"
                            mode="currency" currency="GBP" locale="en-GB" class="w-full" inputClass="w-full"
                            :invalid="isAmountRangeInvalid(filter)"
                            :max="filter.value.amount_range.max ?? undefined" />
                        <InputNumber v-model="filter.value.amount_range.max" :placeholder="ctrans('Maximum amount')"
                            mode="currency" currency="GBP" locale="en-GB" class="w-full" inputClass="w-full"
                            :min="filter.value.amount_range.min ?? undefined" />

                        <p v-if="isAmountRangeInvalid(filter)" class="text-xs text-red-500 mt-1 col-span-2">
                            {{ ctrans("Minimum amount is required.") }}
                        </p>
                    </div>
                </template>

                <!-- SELECT -->
                <Dropdown v-else-if="filter.config.type === 'select'" v-model="filter.value"
                    :options="filter.config.options" optionLabel="label" optionValue="value" :placeholder="ctrans('Select')"
                    class="w-full" appendTo="body" />

                <!-- MULTISELECT -->
                <template v-else-if="filter.config.type === 'multiselect'">
                    <template v-if="filter.config.label === 'By Family Never Ordered'">
                        <div class="min-w-0 w-full mb-3">
                            <PureMultiselectInfiniteScroll v-if="getEntityFetchRoute(key)" :key="key" mode="single"
                                v-model="filter.value.ids" :initOptions="preloadedEntities[key] || []"
                                :fetchRoute="getEntityFetchRoute(key)!" valueProp="id" labelProp="name"
                                :placeholder="ctrans('Select items...')" />
                        </div>
                    </template>

                    <div class="min-w-0 w-full" v-else>
                        <MultiselectTagsInfiniteScroll :form="filter.value" fieldName="ids" :fieldData="{
                            options: filter.config.options || filter.config.fields.content.options,
                            labelProp: 'label',
                            valueProp: 'value',
                            placeholder: 'Select items...'
                        }" />
                    </div>
                </template>

                <template v-else-if="filter.config.type === 'entity_behaviour'">
                    <div class="min-w-0 w-full mb-3">
                        <PureMultiselectInfiniteScroll v-if="getEntityFetchRoute(key)" :key="key" mode="multiple"
                            v-model="filter.value.ids" :initOptions="preloadedEntities[key] || []"
                            :fetchRoute="getEntityFetchRoute(key)!" valueProp="id" labelProp="name"
                            :placeholder="ctrans('Select items...')" />
                    </div>
                    <div class="mb-3">
                        <div class="flex items-center gap-6">
                            <div class="flex items-center gap-2">
                                <RadioButton v-model="filter.value.combine_logic" :value="true" inputId="multi" />
                                <label for="multi" class="text-sm">{{ ctrans("Allow multiple behaviours") }}</label>
                            </div>

                            <div class="flex items-center gap-2">
                                <RadioButton v-model="filter.value.combine_logic" :value="false" inputId="single" />
                                <label for="single" class="text-sm">{{ ctrans("Single behaviour only") }}</label>
                            </div>
                        </div>
                    </div>
                    <div v-if="filter.config.fields.behaviours" class="mt-3">
                        <!-- MULTI MODE -->
                        <div v-if="filter.value.combine_logic === true">
                            <div v-for="behavior in filter.config.fields.behaviours.options" :key="behavior.value"
                                class="flex items-center gap-2">
                                <Checkbox v-model="filter.value.behaviors" :value="behavior.value" />
                                <label>{{ behavior.label }}</label>
                            </div>
                        </div>
                        <!-- SINGLE MODE -->
                        <div v-else>
                            <div v-for="behavior in filter.config.fields.behaviours.options" :key="behavior.value"
                                class="flex items-center gap-2">
                                <RadioButton v-model="filter.value.behaviors[0]" :value="behavior.value" />
                                <label>{{ behavior.label }}</label>
                            </div>
                        </div>
                    </div>
                    <div v-if="filter.config.fields.date_range" class="mt-3">
                        <label class="block text-xs font-medium text-gray-500 mb-1">
                            {{ ctrans(filter.config.fields.date_range.label) }}
                        </label>
                        <Calendar v-model="filter.value.date_range" selectionMode="range" dateFormat="yy-mm-dd" showIcon
                            showClear :placeholder="ctrans(filter.config.fields.date_range.placeholder)"
                            class="w-full" appendTo="body" />
                    </div>
                </template>
                <!-- LOCATION -->
                <template v-else-if="filter.config.type === 'location'">
                    <div class="space-y-3">

                        <!-- MODE -->
                        <Dropdown v-model="filter.value.mode"
                            :options="Object.entries(filter.config.fields.mode.options).map(([value, label]) => ({ value, label }))"
                            optionLabel="label" optionValue="value" class="w-full" />

                        <!-- DIRECT MODE -->
                        <template v-if="filter.value.mode === 'direct'">
                            <MultiselectTagsInfiniteScroll :form="filter.value" v-model="filter.value.country_ids"
                                fieldName="country_ids" :fieldData="{
                                    options: filter.config.fields.country_ids.options,
                                    labelProp: 'label',
                                    valueProp: 'value',
                                    placeholder: filter.config.fields.country_ids.placeholder
                                }" class="w-full !p-0" />
                            <InputText v-model="getPostalCodeModel(filter).value"
                                :placeholder="filter.config.fields.postal_codes.placeholder" class="w-full" />
                            <small class="text-gray-500">
                                {{ ctrans("You can enter multiple postal codes separated by commas.") }}
                            </small>
                        </template>

                        <!-- RADIUS MODE -->
                        <template v-else>

                            <InputText v-model="filter.value.location"
                                :placeholder="filter.config.fields.location.placeholder" class="w-full" />

                            <Dropdown v-model="filter.value.radius"
                                :options="Object.entries(filter.config.fields.radius.options).map(([value, label]) => ({ value, label }))"
                                optionLabel="label" optionValue="value" class="w-full" :placeholder="ctrans('Radius in km')" />

                            <InputNumber v-if="filter.value.radius === 'custom'" v-model="filter.value.radius_custom"
                                :placeholder="ctrans('Radius in km')" class="w-full" />

                            <Button :label="ctrans('Find On Map')" :disabled="!!findOnMapErrors[key]"
                                :loading="!!filter.value.loadingMap" :tooltip="findOnMapErrors[key]" @click="() => {
                                    filter.value.lastSource = 'input'
                                    getLatLngToLocation(filter, 'forward')
                                }" />
                            <small v-if="findOnMapErrors[key]" class="block text-amber-600">
                                {{ findOnMapErrors[key] }}
                            </small>
                            <!-- MAP PLACEHOLDER -->
                            <div v-if="shouldShowMap(filter.value)" class="h-72 w-full rounded">
                                <div v-if="filter.value.loadingMap"
                                    class="absolute inset-0 bg-white/70 backdrop-blur-sm z-10 flex items-center justify-center rounded">
                                    <div class="flex flex-col items-center gap-2 text-gray-600">
                                        <FontAwesomeIcon :icon="faSpinner" class="text-2xl animate-spin" fixed-width />
                                        <span class="text-sm">{{ ctrans("Finding location...") }}</span>
                                    </div>
                                </div>

                                <template v-else>
                                    <l-map
                                        v-if="filter.value.lat !== null && filter.value.lng !== null && filter.value.zoom"
                                        v-model:zoom="filter.value.zoom" :center="[filter.value.lat, filter.value.lng]"
                                        class="h-full w-full" @click="(e: any) => onMapClick(e, filter)">
                                        <l-tile-layer url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
                                        <l-marker :lat-lng="[Number(filter.value.lat), Number(filter.value.lng)]"
                                            :draggable="true" @dragend="(e: any) => onMarkerDrag(e, filter)">
                                            <l-tooltip :permanent="true" direction="top" :offset="[0, -10]">
                                                📍 {{ ctrans("This is your point") }}<br>
                                                {{ ctrans("Lat") }}: {{ Number(filter.value.lat).toFixed(5) }}<br>
                                                {{ ctrans("Lng") }}: {{ Number(filter.value.lng).toFixed(5) }}
                                            </l-tooltip>
                                        </l-marker>
                                        <l-circle v-if="filter.value.mode === 'radius'"
                                            :lat-lng="[filter.value.lat, filter.value.lng]"
                                            :radius="radiusInMeters(filter.value || filter.value.range_custom)" />

                                    </l-map>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        <div v-if="showEstimate && !inlineEstimate" class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]">
                <FontAwesomeIcon :icon="faUsers" fixed-width aria-hidden="true" />
            </span>
            <div class="min-w-0">
                <p class="text-xs text-gray-500">{{ ctrans(estimateLabel) }}</p>
                <p class="text-2xl font-semibold tabular-nums tracking-tight text-gray-900">{{ formatNumber(estimatedRecipients) }}</p>
            </div>
            <span class="ml-auto rounded-full px-2.5 py-1 text-xs font-medium" :class="isAllCustomers ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]' : 'bg-gray-100 text-gray-600'">
                {{ isAllCustomers ? ctrans("Audience: all customers") : ctrans("Based on current filters") }}
            </span>
        </div>
    </div>
</template>
<style scoped>
.leaflet-container {
    height: 100%;
    width: 100%;
}

.leaflet-tooltip {
    background: white;
    border-radius: 6px;
    padding: 6px 8px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
    font-size: 12px;
    color: #333;
}

.leaflet-tooltip-top:before {
    border-top-color: white !important;
}


.filter-card :deep(.app-multiselect),
.filter-card :deep(.p-calendar) {
    width: 100% !important;
    max-width: 100% !important;
}

.filter-card :deep(.p-calendar-input),
.filter-card :deep(.app-input-text),
.filter-card :deep(.app-input-number-input) {
    width: 100% !important;
}
</style>
