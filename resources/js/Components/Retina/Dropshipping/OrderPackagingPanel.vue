<!--
  -  Author: Andi Ferdiawan
  -  Created: Fri, 10 Jul 2026 20:00:00 Central Indonesia Time, Bali, Indonesia
  -  Copyright (c) 2026, Inikoo Ltd
  -->

<script setup lang="ts">
import { computed, inject, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import { debounce } from "lodash-es"
import { ctrans } from "@/Composables/useTrans"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { indicativeAmount } from "@/Composables/useDisplayCurrency"
import Select from "@/Components/Pure/Select.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
    faArrowRight,
    faExclamationCircle,
    faFileAlt,
    faFileImage,
    faFilePdf,
    faInfoCircle,
    faLeaf,
    faPrint,
    faUpload,
} from "@fal"

library.add(faArrowRight, faExclamationCircle, faFileAlt, faFileImage, faFilePdf, faInfoCircle, faLeaf, faPrint, faUpload)

interface PackagingOption {
    value: string | number
    label: string
    price: number
    price_max: number
    sizes: string | null
    family_code: string | null
    in_stock: boolean
}

interface LeafletOption {
    id: number
    label: string
    type: string
    price: number
    family_codes: string[]
}

interface CustomerLeaflet {
    id: number
    leaflet_id: number
    family_code: string | null
    name: string
    mime_type?: string | null
    meta?: string | null
    state: string
    state_label: string
}

const props = withDefaults(defineProps<{
    accentColor?: string
    currencyCode?: string
    packagingOptions?: PackagingOption[]
    selectedPackaging?: string | number | null
    leafletOptions?: LeafletOption[]
    defaultLeafletsByFamily?: Record<string, number[]>
    personalisedMessage?: string
    offersPersonalisedMessage?: boolean
    maxMessageLength?: number
    customerLeaflets?: CustomerLeaflet[]
    packagingPreferencesHref?: string | null
    updateRoute?: { name: string, parameters?: Record<string, unknown> } | null
    personalisedMessageLeafletIds?: number[]
}>(), {
    accentColor: "#f97316",
    currencyCode: "GBP",
    packagingOptions: () => [],
    selectedPackaging: null,
    leafletOptions: () => [],
    defaultLeafletsByFamily: () => ({}),
    personalisedMessage: "",
    offersPersonalisedMessage: true,
    maxMessageLength: 200,
    customerLeaflets: () => [],
    packagingPreferencesHref: null,
    updateRoute: null,
    personalisedMessageLeafletIds: () => [],
})

const locale = inject("locale", aikuLocaleStructure)

const accentStyle = computed(() => ({
    softBg: `color-mix(in srgb, ${props.accentColor} 5%, white)`,
    text: `color-mix(in srgb, ${props.accentColor} 70%, #374151)`,
}))

const layout = inject("layout", retinaLayoutStructure)

const formatPrice = (amount: number) => {
    if (amount === 0) {
        return ctrans("Free")
    }
    const displayCurrency = layout?.retina?.display_currency
    const indicative = indicativeAmount(displayCurrency, layout?.retina?.currency?.code, props.currencyCode, amount)

    return indicative === null ? locale.currencyFormat(props.currencyCode, amount) : `≈ ${locale.currencyFormatUnitCost(displayCurrency.code, indicative)}`
}

// A family covers several sizes, so its cost is a range until the warehouse picks the size.
const formatPackagingPrice = (option: PackagingOption) => {
    if (option.price_max === 0) {
        return ctrans("Free")
    }

    return option.price === option.price_max
        ? formatPrice(option.price)
        : `${formatPrice(option.price)} – ${formatPrice(option.price_max)}`
}

const isPersonalisedMessage = (leafletId: number) =>
    props.personalisedMessageLeafletIds.includes(leafletId)

// Local UI state (no backend mutations here).
const selected = ref<string | number | null>(props.selectedPackaging)
const message = ref(props.personalisedMessage)
const hasMessage = computed(() => message.value.trim().length > 0)

const selectedPackagingOption = computed(() =>
    props.packagingOptions.find(option => option.value === selected.value)
)

// Family of the selected packaging, used to scope inserts & files.
const selectedFamily = computed(() => selectedPackagingOption.value?.family_code ?? null)

// Inserts applicable to the selected packaging family.
const inserts = computed(() =>
    props.leafletOptions.filter(leaflet =>
        selectedFamily.value != null && leaflet.family_codes.includes(selectedFamily.value)
    )
)

// Checkbox state, seeded from the customer's default selection for that family.
const defaultLeafletIds = (family: string | null) =>
    family == null ? [] : (props.defaultLeafletsByFamily[family] ?? [])

// A personalised message needs no upload, so writing one is what selects it: the insert
// follows the message box instead of a checkbox the customer has to remember to tick.
const buildEnabledInserts = (family: string | null) =>
    Object.fromEntries(
        props.leafletOptions
            .filter(leaflet => family != null && leaflet.family_codes.includes(family))
            .map(leaflet => [
                leaflet.id,
                isPersonalisedMessage(leaflet.id)
                    ? hasMessage.value
                    : defaultLeafletIds(family).includes(leaflet.id),
            ])
    )

const enabledInserts = ref<Record<number, boolean>>(buildEnabledInserts(selectedFamily.value))

watch(selectedFamily, (family) => {
    enabledInserts.value = buildEnabledInserts(family)
})

const personalisedMessageInsert = computed(() =>
    inserts.value.find(insert => isPersonalisedMessage(insert.id)) ?? null
)

watch([hasMessage, personalisedMessageInsert], () => {
    if (personalisedMessageInsert.value) {
        enabledInserts.value[personalisedMessageInsert.value.id] = hasMessage.value
    }
}, { immediate: true })

// Uploaded files for the selected family only.
const leaflets = computed(() =>
    props.customerLeaflets.filter(leaflet => leaflet.family_code === selectedFamily.value)
)

// Checked inserts that will be printed, paired with their uploaded file (if any).
const printableInserts = computed(() =>
    inserts.value
        .filter(insert => enabledInserts.value[insert.id])
        .map(insert => ({
            ...insert,
            is_message: isPersonalisedMessage(insert.id),
            file: isPersonalisedMessage(insert.id)
                ? null
                : leaflets.value.find(leaflet => leaflet.leaflet_id === insert.id) ?? null,
        }))
)

const packagingPrice = computed(() => selectedPackagingOption.value?.price ?? 0)

const addOnsPrice = computed(() =>
    inserts.value
        .filter(insert => enabledInserts.value[insert.id])
        .reduce((sum, insert) => sum + insert.price, 0)
)

const addOnsCount = computed(() =>
    inserts.value.filter(insert => enabledInserts.value[insert.id]).length
)

const packagingTotal = computed(() => packagingPrice.value + addOnsPrice.value)

const leafletFileIcon = (leaflet: CustomerLeaflet) =>
    leaflet.mime_type?.startsWith("image/") ? "file-image" : "file-pdf"

// Persist the order's packaging/leaflet selection (override) when it changes.
const persistSelection = debounce(() => {
    if (!props.updateRoute?.name) {
        return
    }

    router.patch(
        route(props.updateRoute.name, props.updateRoute.parameters),
        {
            packaging_id: selected.value,
            leaflet_ids: inserts.value
                .filter(insert => enabledInserts.value[insert.id])
                .map(insert => insert.id),
            personalised_message: message.value?.trim() || null,
        },
        { preserveScroll: true, preserveState: true }
    )
}, 600)

watch([selected, enabledInserts, message], persistSelection, { deep: true })
</script>

<template>
    <div class="space-y-4">
        <!-- Packaging & Personalisation -->
        <section class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="text-sm font-semibold text-gray-700">
                {{ ctrans("Packaging & Personalisation") }}
            </h2>

            <!-- Packaging option -->
            <div class="mt-3">
                <label class="flex items-center gap-1 text-xs font-medium text-gray-600 mb-1">
                    {{ ctrans("Packaging option") }}
                    <FontAwesomeIcon
                        :icon="['fal', 'info-circle']"
                        class="text-gray-400"
                        v-tooltip="ctrans('The default packaging used for this order')"
                        fixed-width
                        aria-hidden="true"
                    />
                </label>
                <Select
                    v-model="selected"
                    :options="packagingOptions"
                    optionLabel="label"
                    optionValue="value"
                    :optionDisabled="(option: PackagingOption) => !option.in_stock && option.value !== selected"
                    :placeholder="ctrans('Select packaging')"
                    class="w-full"
                >
                    <template #value="{ value }">
                        <div v-if="selectedPackagingOption" class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2">
                                <FontAwesomeIcon :icon="['fal', 'leaf']" class="text-green-500" fixed-width aria-hidden="true" />
                                {{ selectedPackagingOption.label }}
                            </span>
                            <span class="text-gray-500">{{ formatPackagingPrice(selectedPackagingOption) }}</span>
                        </div>
                        <span v-else class="text-gray-400">{{ ctrans("Select packaging") }}</span>
                    </template>
                    <template #option="{ option }">
                        <div class="flex w-full items-center justify-between gap-2">
                            <span>
                                <span class="block">{{ option.label }}</span>
                                <span v-if="option.sizes" class="block text-xs text-gray-400">{{ option.sizes }}</span>
                            </span>
                            <span v-if="!option.in_stock" class="text-xs text-red-500">{{ ctrans("Out of stock") }}</span>
                            <span v-else class="text-gray-500">{{ formatPackagingPrice(option) }}</span>
                        </div>
                    </template>
                </Select>
                <p class="mt-1 text-xs text-gray-400">
                    {{ ctrans("We will always use the most suitable size of the packaging you select.") }}
                </p>
            </div>

            <!-- Include with order -->
            <div class="mt-4">
                <label class="flex items-center gap-1 text-xs font-medium text-gray-600 mb-2">
                    {{ ctrans("Include with order") }}
                    <FontAwesomeIcon
                        :icon="['fal', 'info-circle']"
                        class="text-gray-400"
                        v-tooltip="ctrans('These inserts will be added to every order')"
                        fixed-width
                        aria-hidden="true"
                    />
                </label>
                <div class="divide-y divide-gray-100">
                    <label
                        v-for="insert in inserts"
                        :key="insert.id"
                        class="flex items-center gap-3 py-2"
                        :class="isPersonalisedMessage(insert.id) ? 'cursor-default' : 'cursor-pointer'"
                    >
                        <Checkbox
                            v-model="enabledInserts[insert.id]"
                            :binary="true"
                            :disabled="isPersonalisedMessage(insert.id)"
                        />
                        <span class="flex h-7 w-7 items-center justify-center rounded border border-gray-200 text-gray-400">
                            <FontAwesomeIcon :icon="['fal', 'file-alt']" fixed-width aria-hidden="true" />
                        </span>
                        <span class="flex-1 text-sm">
                            {{ insert.label }}
                            <span v-if="isPersonalisedMessage(insert.id)" class="block text-xs text-gray-400">
                                {{ ctrans("Added automatically when you write a message below") }}
                            </span>
                        </span>
                        <span class="text-sm text-gray-500">{{ formatPrice(insert.price) }}</span>
                    </label>
                    <p v-if="!inserts.length" class="py-3 text-center text-xs text-gray-400">
                        {{ ctrans("No inserts available for this packaging") }}
                    </p>
                </div>
            </div>

            <!-- Personalised message -->
            <div v-if="offersPersonalisedMessage" class="mt-4">
                <label class="flex items-center gap-1 text-xs font-medium text-gray-600 mb-1">
                    {{ ctrans("Personalised message") }}
                    <span class="text-gray-400">({{ ctrans("optional") }})</span>
                    <FontAwesomeIcon
                        :icon="['fal', 'info-circle']"
                        class="text-gray-400"
                        v-tooltip="ctrans('Printed and included with all orders')"
                        fixed-width
                        aria-hidden="true"
                    />
                </label>
                <div class="relative">
                    <Textarea
                        v-model="message"
                        :maxlength="maxMessageLength"
                        rows="3"
                        class="w-full text-sm"
                        :placeholder="ctrans('Write your message here')"
                    />
                    <div class="absolute bottom-2 right-3 text-xs text-gray-400">
                        {{ message.length }}/{{ maxMessageLength }}
                    </div>
                </div>
            </div>
        </section>

        <!-- Leaflets & inserts to be printed -->
        <section class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="flex items-center gap-1 text-sm font-semibold text-gray-700">
                {{ ctrans("Leaflets to be printed") }}
                <FontAwesomeIcon
                    :icon="['fal', 'info-circle']"
                    class="text-gray-400"
                    v-tooltip="ctrans('The selected inserts and their files that will be printed with this order')"
                    fixed-width
                    aria-hidden="true"
                />
            </h2>

            <div class="mt-3 divide-y divide-gray-100">
                <div
                    v-for="insert in printableInserts"
                    :key="insert.id"
                    class="flex items-center gap-3 py-2"
                >
                    <FontAwesomeIcon
                        v-if="insert.file"
                        :icon="['fal', leafletFileIcon(insert.file)]"
                        :class="insert.file.mime_type?.startsWith('image/') ? 'text-blue-500' : 'text-red-500'"
                        class="text-lg"
                        fixed-width
                        aria-hidden="true"
                    />
                    <FontAwesomeIcon
                        v-else
                        :icon="['fal', 'file-alt']"
                        class="text-lg text-gray-300"
                        fixed-width
                        aria-hidden="true"
                    />
                    <span class="flex-1 min-w-0">
                        <span class="block truncate text-sm font-medium">{{ insert.label }}</span>
                        <span v-if="insert.is_message" class="block truncate text-xs text-gray-400 font-light">
                            “{{ message.trim() }}”
                        </span>
                        <span v-else-if="insert.file" class="block text-xs text-gray-400 font-light">
                            <template v-if="insert.file.meta">{{ insert.file.meta }}</template>
                        </span>
                        <span v-else class="flex items-center gap-1 text-xs text-amber-600 font-light">
                            <FontAwesomeIcon :icon="['fal', 'exclamation-circle']" fixed-width aria-hidden="true" />
                            {{ ctrans("Leaflet file not uploaded yet") }}
                        </span>
                    </span>
                    <span
                        v-if="insert.file || insert.is_message"
                        class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700"
                    >
                        <FontAwesomeIcon :icon="['fal', 'print']" fixed-width aria-hidden="true" />
                        {{ ctrans("Will be printed") }}
                    </span>
                </div>
                <p v-if="!printableInserts.length" class="py-3 text-center text-xs text-gray-400">
                    {{ ctrans("No inserts selected for this order") }}
                </p>
            </div>

            <a
                v-if="packagingPreferencesHref"
                :href="packagingPreferencesHref"
                class="group mt-3 flex items-center justify-between gap-2 rounded-md border border-dashed border-gray-300 px-3 py-2 text-xs font-medium text-gray-600 transition hover:border-gray-400 hover:bg-gray-50"
            >
                <span class="flex items-center gap-2">
                    <FontAwesomeIcon :icon="['fal', 'upload']" class="text-gray-400" fixed-width aria-hidden="true" />
                    {{ ctrans("Upload or manage leaflet files") }}
                </span>
                <FontAwesomeIcon
                    :icon="['fal', 'arrow-right']"
                    class="text-gray-400 transition group-hover:translate-x-0.5"
                    :style="{ color: accentStyle.text }"
                    fixed-width
                    aria-hidden="true"
                />
            </a>
        </section>
    </div>
</template>
