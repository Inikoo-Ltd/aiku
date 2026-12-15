<!--
  - Author: Andi Ferdiawan
  - Created: Thu, 09 Jul 2026 10:30:00 Central Indonesia Time, Bali, Indonesia
  - Copyright (c) 2026, Inikoo Ltd
  -->

<script setup lang="ts">
import { computed, inject, ref, watch } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { useLayoutStore } from "@/Stores/retinaLayout"
import { capitalize } from "@/Composables/capitalize"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { PageHeadingTypes } from "@/types/PageHeading"
import type { Image as ImageProxy } from "@/types/Image"
import { ctrans } from "@/Composables/useTrans"
import { notify } from "@kyvg/vue3-notification"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import Image from "@common/Components/Image.vue"
import Textarea from "primevue/textarea"
import Checkbox from "primevue/checkbox"
import Select from "primevue/select"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
    faBoxOpen,
    faCheck,
    faDownload,
    faEllipsisV,
    faFileAlt,
    faFileImage,
    faFilePdf,
    faGift,
    faInfoCircle,
    faPencil,
    faTrashAlt,
    faUpload,
} from "@fal"

library.add(faBoxOpen, faCheck, faDownload, faEllipsisV, faFileAlt, faFileImage, faFilePdf, faGift, faInfoCircle, faPencil, faTrashAlt, faUpload)

interface PackagingOption {
    family_code: string
    type: string
    label: string
    sizes: string | null
    price_min: number
    price_max: number
    image: { thumbnail?: ImageProxy, source?: ImageProxy } | null
    in_stock: boolean
}

interface LeafletOption {
    id: number
    label: string
    type: string
    type_label: string
    price: number
    family_codes: string[]
}

interface CustomerLeaflet {
    id: number
    leaflet_id: number
    family_code: string | null
    name: string
    mime_type: string | null
    type_label: string
    size: string | null
    uploaded_at: string | null
    state: string
    state_label: string
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    packagingOptions?: PackagingOption[]
    leafletOptions?: LeafletOption[]
    selectedFamilyCode?: string | null
    personalisedMessage?: string | null
    offersPersonalisedMessage?: boolean
    selectedLeafletIds?: number[]
    customerLeaflets?: CustomerLeaflet[]
    currencyCode?: string
    updateRoute?: { name: string }
    uploadRoute?: { name: string }
    leafletUpdateRoute?: { name: string }
    leafletDeleteRoute?: { name: string }
    leafletDownloadRoute?: { name: string }
}>()

const locale = inject("locale", aikuLocaleStructure)

const packagingOptions = computed(() => props.packagingOptions ?? [])

const layout = useLayoutStore()
const accentColor = computed(() => layout?.app?.theme?.[4] ?? "#f97316")
const accentTextColor = computed(() => layout?.app?.theme?.[5] ?? "#ffffff")
const accentStyle = computed(() => ({
    softBg: `color-mix(in srgb, ${accentColor.value} 8%, white)`,
    softBorder: `color-mix(in srgb, ${accentColor.value} 35%, white)`,
    text: `color-mix(in srgb, ${accentColor.value} 85%, black)`,
}))

const fallbackIconColors: Record<string, string> = {
    standard: "text-amber-600",
    eco: "text-green-600",
    premium: "text-purple-600",
    gift: "text-pink-500",
    branded: "text-blue-600",
}

const formatPriceRange = (option: PackagingOption) => {
    if (option.price_max === 0) {
        return ctrans("No extra charge")
    }

    const currencyCode = props.currencyCode ?? "USD"
    const min = locale.currencyFormat(currencyCode, option.price_min)
    if (option.price_min === option.price_max) {
        return min
    }

    return `${min} – ${locale.currencyFormat(currencyCode, option.price_max)}`
}

const selectedPackaging = ref(props.selectedFamilyCode ?? packagingOptions.value.find(option => option.in_stock)?.family_code ?? null)

const leafletOptions = computed(() => props.leafletOptions ?? [])

const personalisedMessage = ref(props.personalisedMessage ?? "")
const maxMessageLength = 200
const hasMessage = computed(() => personalisedMessage.value.trim().length > 0)

const isPersonalisedMessage = (insert: LeafletOption) => insert.type === "personalised_message"

// A personalised message needs no upload, so writing one is what selects it: the insert
// follows the message box instead of a checkbox the customer has to remember to tick.
const savedEnabledInserts = (familyCode: string | null) =>
    Object.fromEntries(
        leafletOptions.value.map(leaflet => [
            leaflet.id,
            isPersonalisedMessage(leaflet)
                ? hasMessage.value
                : familyCode === props.selectedFamilyCode
                    && (props.selectedLeafletIds ?? []).includes(leaflet.id),
        ])
    )

const enabledInserts = ref<Record<number, boolean>>(savedEnabledInserts(selectedPackaging.value))

watch(selectedPackaging, (familyCode) => {
    enabledInserts.value = savedEnabledInserts(familyCode)
})

const inserts = computed(() =>
    leafletOptions.value.filter(leaflet =>
        selectedPackaging.value && leaflet.family_codes.includes(selectedPackaging.value)
    )
)

const formatInsertPrice = (price: number) => {
    if (price === 0) {
        return ctrans("Free")
    }

    return locale.currencyFormat(props.currencyCode ?? "USD", price)
}

const personalisedMessageInsert = computed(() => inserts.value.find(isPersonalisedMessage) ?? null)

watch([hasMessage, personalisedMessageInsert], () => {
    if (personalisedMessageInsert.value) {
        enabledInserts.value[personalisedMessageInsert.value.id] = hasMessage.value
    }
}, { immediate: true })

const leaflets = computed(() =>
    (props.customerLeaflets ?? []).filter(leaflet => leaflet.family_code === selectedPackaging.value)
)

const summary = computed(() => ({
    defaultPackaging: packagingOptions.value.find(option => option.family_code === selectedPackaging.value)?.label,
    insertsSelected: inserts.value.filter(insert => enabledInserts.value[insert.id]).length,
    hasMessage: hasMessage.value,
    leafletsUploaded: leaflets.value.length,
}))

const uploadedLeafletIds = computed(() => new Set(leaflets.value.map(leaflet => leaflet.leaflet_id)))

const availableUploadLeaflets = computed(() =>
    inserts.value.filter(insert => !isPersonalisedMessage(insert) && !uploadedLeafletIds.value.has(insert.id))
)

const isUploadOpen = ref(false)
const uploadLeafletId = ref<number | null>(null)
const uploadFile = ref<File | null>(null)
const uploadFileName = computed(() => uploadFile.value?.name ?? null)
const isUploading = ref(false)

const onUploadFileSelected = (event: Event) => {
    uploadFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

const submitUpload = () => {
    if (!props.uploadRoute?.name || !uploadLeafletId.value || !uploadFile.value || !selectedPackaging.value) {
        return
    }

    router.post(
        route(props.uploadRoute.name),
        {
            leaflet_id: uploadLeafletId.value,
            family_code: selectedPackaging.value,
            file: uploadFile.value,
            active: !!enabledInserts.value[uploadLeafletId.value],
        },
        {
            preserveScroll: true,
            forceFormData: true,
            onStart: () => isUploading.value = true,
            onFinish: () => isUploading.value = false,
            onSuccess: () => {
                isUploadOpen.value = false
                uploadLeafletId.value = null
                uploadFile.value = null
            },
            onError: (errors) => {
                notify({
                    title: ctrans("Upload failed"),
                    text: errors?.file ?? ctrans("Supported file formats: PDF, JPG, PNG (max 20MB)."),
                    type: "error",
                })
            },
        }
    )
}

const editRow = ref<CustomerLeaflet | null>(null)
const editName = ref("")
const editFile = ref<File | null>(null)
const editFileName = computed(() => editFile.value?.name ?? null)
const isEditingLeaflet = ref(false)

const openEdit = (leaflet: CustomerLeaflet) => {
    editRow.value = leaflet
    editName.value = leaflet.name
    editFile.value = null
}

const onEditFileSelected = (event: Event) => {
    editFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

const submitEdit = () => {
    if (!props.leafletUpdateRoute?.name || !editRow.value || !selectedPackaging.value) {
        return
    }

    router.post(
        route(props.leafletUpdateRoute.name),
        {
            leaflet_id: editRow.value.leaflet_id,
            family_code: selectedPackaging.value,
            name: editName.value,
            ...(editFile.value ? { file: editFile.value } : {}),
        },
        {
            preserveScroll: true,
            forceFormData: true,
            onStart: () => isEditingLeaflet.value = true,
            onFinish: () => isEditingLeaflet.value = false,
            onSuccess: () => {
                editRow.value = null
                editFile.value = null
            },
            onError: (errors) => {
                notify({
                    title: ctrans("Upload failed"),
                    text: errors?.file ?? ctrans("Supported file formats: PDF, JPG, PNG (max 20MB)."),
                    type: "error",
                })
            },
        }
    )
}

const leafletFileIcon = (leaflet: CustomerLeaflet) =>
    leaflet.mime_type?.startsWith("image/") ? "file-image" : "file-pdf"

const leafletDownloadUrl = (leaflet: CustomerLeaflet) =>
    props.leafletDownloadRoute?.name ? route(props.leafletDownloadRoute.name, [leaflet.id]) : "#"

const deletingLeafletId = ref<number | null>(null)

const deleteLeaflet = (leaflet: CustomerLeaflet) => {
    if (!props.leafletDeleteRoute?.name || !selectedPackaging.value) {
        return
    }

    router.post(
        route(props.leafletDeleteRoute.name),
        {
            leaflet_id: leaflet.leaflet_id,
            family_code: selectedPackaging.value,
        },
        {
            preserveScroll: true,
            onStart: () => deletingLeafletId.value = leaflet.id,
            onFinish: () => deletingLeafletId.value = null,
        }
    )
}

const isSaving = ref(false)
const justSaved = ref(false)
const saveSettings = () => {
    if (!props.updateRoute?.name || !selectedPackaging.value) {
        return
    }

    router.post(
        route(props.updateRoute.name),
        {
            family_code: selectedPackaging.value,
            leaflet_ids: inserts.value
                .filter(insert => enabledInserts.value[insert.id])
                .map(insert => insert.id),
            personalised_message: personalisedMessage.value.trim() || null,
        },
        {
            preserveScroll: true,
            onStart: () => isSaving.value = true,
            onFinish: () => isSaving.value = false,
            onSuccess: () => {
                justSaved.value = true
                setTimeout(() => justSaved.value = false, 2000)
            },
            // A ticked insert with no artwork is refused by the server. Without this the Save
            // button simply stops, with nothing on screen saying why.
            onError: (errors) => {
                notify({
                    title: ctrans("Artwork missing"),
                    text: errors?.leaflet_ids ?? ctrans("Upload a file for every insert you tick before saving."),
                    type: "error",
                })
            },
        }
    )
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <!-- Page header -->
    <div class="flex items-start gap-4 border-b border-gray-200 px-4 py-5 sm:px-6">
        <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl" :style="{ backgroundColor: accentColor, color: accentTextColor }">
            <FontAwesomeIcon :icon="['fal', 'gift']" class="text-3xl" fixed-width aria-hidden="true" />
        </div>
        <div>
            <h1 class="text-2xl font-bold">{{ ctrans("Packaging & Personalisation Preferences") }}</h1>
            <div class="mt-1 text-sm text-gray-600">
                <p>{{ ctrans("Choose your default packaging and add-ons that will be automatically applied to all your orders.") }}</p>
                <p>{{ ctrans("These settings can be overridden on any order in your basket.") }}</p>
            </div>
        </div>
    </div>

    <div class="p-4 sm:p-6 space-y-6">

        <!-- Info banner -->
        <div class="rounded-md border px-4 py-2.5 text-xs flex gap-2 items-start" :style="{ backgroundColor: accentStyle.softBg, borderColor: accentStyle.softBorder, color: accentStyle.text }">
            <FontAwesomeIcon :icon="['fal', 'info-circle']" class="mt-0.5" fixed-width aria-hidden="true" />
            <span>
                {{ ctrans("If an item does not fit any of the selected packaging options, it will be sent in our standard packaging at") }}
                <span class="font-semibold">{{ ctrans("no extra charge") }}.</span>
            </span>
        </div>

        <!-- Section 1: Default packaging -->
        <section class="rounded-lg border border-gray-200 bg-white p-4 sm:p-6">
            <h2 class="text-base font-semibold">1. {{ ctrans("Default Packaging Option") }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ ctrans("This packaging will be applied to all orders by default.") }}</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <button
                    v-for="option in packagingOptions"
                    :key="option.family_code"
                    type="button"
                    class="relative rounded-lg border p-4 text-center transition disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="!option.in_stock && option.family_code !== props.selectedFamilyCode"
                    :class="selectedPackaging === option.family_code ? '' : 'border-gray-200 hover:border-gray-300'"
                    :style="selectedPackaging === option.family_code ? { borderColor: accentColor, boxShadow: `0 0 0 1px ${accentColor}` } : undefined"
                    @click="selectedPackaging = option.family_code"
                >
                    <!-- Radio indicator -->
                    <span
                        class="absolute left-3 top-3 flex h-4 w-4 items-center justify-center rounded-full border"
                        :class="selectedPackaging === option.family_code ? '' : 'border-gray-300'"
                        :style="selectedPackaging === option.family_code ? { borderColor: accentColor } : undefined"
                    >
                        <span v-if="selectedPackaging === option.family_code" class="h-2 w-2 rounded-full" :style="{ backgroundColor: accentColor }" />
                    </span>

                    <div class="mx-auto mb-3 flex h-24 w-20 items-center justify-center">
                        <Image
                            v-if="option.image"
                            :src="option.image.source"
                            :alt="option.label"
                            class="h-full w-full rounded object-contain"
                        />
                        <FontAwesomeIcon
                            v-else
                            :icon="['fal', 'box-open']"
                            class="text-5xl"
                            :class="fallbackIconColors[option.type] ?? 'text-amber-600'"
                            aria-hidden="true"
                        />
                    </div>

                    <div class="text-sm font-medium">{{ option.label }}</div>
                    <div class="text-xs text-gray-500">{{ option.sizes ?? ctrans("One size") }}</div>
                    <div v-if="!option.in_stock" class="mt-1 text-sm font-semibold text-red-500">{{ ctrans("Out of stock") }}</div>
                    <div v-else class="mt-1 text-sm font-semibold" :style="{ color: accentStyle.text }">{{ formatPriceRange(option) }}</div>
                </button>
            </div>

            <div v-if="!packagingOptions.length" class="rounded-md border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500">
                {{ ctrans("No packaging options are available yet.") }}
            </div>

            <div class="mt-4 rounded-md px-4 py-2 text-xs flex gap-2 items-start" :style="{ backgroundColor: accentStyle.softBg, color: accentStyle.text }">
                <FontAwesomeIcon :icon="['fal', 'info-circle']" class="mt-0.5" fixed-width aria-hidden="true" />
                <span>{{ ctrans("We will always use the most suitable size for your order based on the packaging you select.") }}</span>
            </div>
        </section>

        <div v-if="packagingOptions.length" class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <!-- Section 2: Inserts & leaflets -->
            <section class="lg:col-span-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-6">
                <h2 class="text-base font-semibold">
                    2. {{ ctrans("Inserts & Leaflets") }}
                    <span class="font-normal text-gray-500">({{ ctrans("Automatic Add-ons") }})</span>
                </h2>
                <p class="text-sm text-gray-500 mb-4">{{ ctrans("These items will be included with every order.") }}</p>

                <div class="divide-y divide-gray-100">
                    <label
                        v-for="insert in inserts"
                        :key="insert.id"
                        class="flex items-center gap-3 py-3"
                        :class="isPersonalisedMessage(insert) ? 'cursor-default' : 'cursor-pointer'"
                    >
                        <Checkbox
                            v-model="enabledInserts[insert.id]"
                            :binary="true"
                            :disabled="isPersonalisedMessage(insert)"
                        />
                        <span class="flex h-8 w-8 items-center justify-center rounded border border-gray-200 text-gray-400">
                            <FontAwesomeIcon :icon="['fal', 'file-alt']" fixed-width aria-hidden="true" />
                        </span>
                        <span class="flex-1">
                            <span class="block text-sm">
                                <span class="font-medium">{{ insert.label }}</span>
                                <span
                                    v-if="!isPersonalisedMessage(insert)"
                                    class="ml-1 text-xs font-medium"
                                    :style="{ color: accentStyle.text }"
                                >({{ ctrans("Size to be confirmed") }})</span>
                            </span>
                            <span class="block text-xs text-gray-500">
                                <template v-if="isPersonalisedMessage(insert)">
                                    {{ ctrans("Added automatically when you write a message in section 3") }}
                                </template>
                                <template v-else>{{ insert.type_label }}</template>
                            </span>
                        </span>
                        <span class="text-sm text-gray-600">{{ formatInsertPrice(insert.price) }}</span>
                        <button type="button" class="p-1 text-gray-400 hover:text-gray-600" :aria-label="ctrans('More actions')">
                            <FontAwesomeIcon :icon="['fal', 'ellipsis-v']" fixed-width aria-hidden="true" />
                        </button>
                    </label>
                </div>

                <div v-if="!inserts.length" class="rounded-md border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
                    {{ ctrans("No inserts or leaflets are available for the selected packaging.") }}
                </div>

                <div class="mt-3 rounded-md px-4 py-2 text-xs flex gap-2 items-start" :style="{ backgroundColor: accentStyle.softBg, color: accentStyle.text }">
                    <FontAwesomeIcon :icon="['fal', 'info-circle']" class="mt-0.5" fixed-width aria-hidden="true" />
                    <span>
                        {{ ctrans("All leaflets and inserts must be uploaded by you.") }}<br />
                        {{ ctrans("Size information for printing will be added here once our printer is confirmed.") }}
                    </span>
                </div>
            </section>

            <!-- Section 3: Personalised message -->
            <section v-if="offersPersonalisedMessage" class="lg:col-span-2 rounded-lg border border-gray-200 bg-white p-4 sm:p-6">
                <h2 class="text-base font-semibold">
                    3. {{ ctrans("Personalised Message") }}
                    <span class="font-normal text-gray-500">({{ ctrans("Optional") }})</span>
                </h2>
                <p class="text-sm text-gray-500 mb-4">{{ ctrans("This message will be printed and included with all orders.") }}</p>

                <div class="relative">
                    <Textarea
                        v-model="personalisedMessage"
                        :maxlength="maxMessageLength"
                        rows="5"
                        class="w-full text-sm"
                        :placeholder="ctrans('Write your message here')"
                    />
                    <div class="absolute bottom-2 right-3 text-xs text-gray-400">
                        {{ personalisedMessage.length }}/{{ maxMessageLength }}
                    </div>
                </div>

                <div class="mt-3 rounded-md px-4 py-2 text-xs flex gap-2 items-start" :style="{ backgroundColor: accentStyle.softBg, color: accentStyle.text }">
                    <FontAwesomeIcon :icon="['fal', 'info-circle']" class="mt-0.5" fixed-width aria-hidden="true" />
                    <span>{{ ctrans("This message can be changed or removed at any time.") }}</span>
                </div>
            </section>
        </div>

        <div v-if="packagingOptions.length" class="grid grid-cols-1 lg:grid-cols-5 gap-6">
            <!-- Section 4: Manage leaflets -->
            <section class="lg:col-span-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-6">
                <div class="mb-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-semibold">4. {{ ctrans("Manage Your Leaflets & Inserts") }}</h2>
                        <Button
                            type="tertiary"
                            icon="fal fa-upload"
                            :label="ctrans('Upload new leaflet')"
                            @click="isUploadOpen = !isUploadOpen"
                        />
                    </div>
                    <p class="text-sm text-gray-500">{{ ctrans("Upload and manage the leaflets and inserts available for your orders.") }}</p>
                </div>

                <div v-if="isUploadOpen" class="mb-4 rounded-lg border border-gray-200 p-4">
                    <p class="mb-3 text-xs text-gray-500">
                        {{ ctrans("This file will be linked to the selected packaging") }}:
                        <span class="font-medium" :style="{ color: accentStyle.text }">{{ summary.defaultPackaging }}</span>
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium mb-1">
                                {{ ctrans("Leaflet") }} <span class="text-red-500">*</span>
                            </label>
                            <Select
                                v-model="uploadLeafletId"
                                :options="availableUploadLeaflets"
                                optionLabel="label"
                                optionValue="id"
                                :placeholder="ctrans('Select a leaflet')"
                                :emptyMessage="ctrans('All leaflets already have a file for this packaging')"
                                class="w-full"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1">
                                {{ ctrans("File") }} <span class="text-red-500">*</span>
                            </label>
                            <label class="flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-3 text-sm hover:border-gray-400">
                                <FontAwesomeIcon :icon="['fal', 'upload']" class="text-gray-400" fixed-width aria-hidden="true" />
                                <span class="truncate" :class="uploadFileName ? '' : 'text-gray-400'">
                                    {{ uploadFileName ?? ctrans("Choose a file (PDF, JPG or PNG, max 20MB)") }}
                                </span>
                                <input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="hidden" @change="onUploadFileSelected" />
                            </label>
                            <p class="mt-1 text-xs text-gray-500">{{ ctrans("Inserts are printed at A6, 105 × 148 mm. Supported formats: PDF, JPG, PNG.") }}</p>
                        </div>
                    </div>
                    <div class="mt-3 flex justify-end gap-2">
                        <Button type="cancel" :label="ctrans('Cancel')" @click="isUploadOpen = false" />
                        <Button
                            type="upload"
                            :loading="isUploading"
                            :disabled="!uploadLeafletId || !uploadFile"
                            :label="ctrans('Upload')"
                            @click="submitUpload"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-gray-500">
                                <th class="py-2 pr-4 font-medium">{{ ctrans("File name") }}</th>
                                <th class="py-2 pr-4 font-medium">{{ ctrans("Type") }}</th>
                                <!-- <th class="py-2 pr-4 font-medium">{{ ctrans("Size") }}</th> -->
                                <th class="py-2 pr-4 font-medium">{{ ctrans("Uploaded") }}</th>
                                <th class="py-2 pr-4 font-medium">{{ ctrans("Status") }}</th>
                                <th class="py-2 font-medium text-right">{{ ctrans("Actions") }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template v-for="leaflet in leaflets" :key="leaflet.id">
                                <tr>
                                    <td class="py-3 pr-4 whitespace-nowrap">
                                        <span class="inline-flex items-center gap-2">
                                            <FontAwesomeIcon
                                                :icon="['fal', leafletFileIcon(leaflet)]"
                                                :class="leaflet.mime_type?.startsWith('image/') ? 'text-blue-500' : 'text-red-500'"
                                                fixed-width
                                                aria-hidden="true"
                                            />
                                            {{ leaflet.name }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 whitespace-nowrap">{{ leaflet.type_label }}</td>
                                    <td class="py-3 pr-4 whitespace-nowrap">{{ leaflet.uploaded_at ?? "-" }}</td>
                                    <td class="py-3 pr-4 whitespace-nowrap">
                                        <span
                                            class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                            :class="leaflet.state === 'active' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'"
                                        >
                                            {{ leaflet.state_label }}
                                        </span>
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap">
                                        <a
                                            :href="leafletDownloadUrl(leaflet)"
                                            target="_blank"
                                            class="p-1 text-gray-400 hover:text-gray-600"
                                            :aria-label="ctrans('Download')"
                                            v-tooltip="ctrans('Download')"
                                        >
                                            <FontAwesomeIcon :icon="['fal', 'download']" fixed-width aria-hidden="true" />
                                        </a>
                                        <button type="button" class="p-1 text-gray-400 hover:text-gray-600" :aria-label="ctrans('Edit')" @click="openEdit(leaflet)">
                                            <FontAwesomeIcon :icon="['fal', 'pencil']" fixed-width aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="p-1 text-red-400 hover:text-red-600 disabled:text-gray-300"
                                            :aria-label="ctrans('Delete')"
                                            :disabled="deletingLeafletId === leaflet.id"
                                            @click="deleteLeaflet(leaflet)"
                                        >
                                            <FontAwesomeIcon :icon="['fal', 'trash-alt']" fixed-width aria-hidden="true" />
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="editRow?.id === leaflet.id">
                                    <td colspan="5" class="pb-4">
                                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                                <div>
                                                    <label class="block text-sm font-medium mb-1">{{ ctrans("File name") }} <span class="text-red-500">*</span></label>
                                                    <PureInput v-model="editName" :placeholder="ctrans('File name')" />
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-medium mb-1">{{ ctrans("Replace file") }}</label>
                                                    <label class="flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-dashed border-gray-300 px-3 text-sm hover:border-gray-400 bg-white">
                                                        <FontAwesomeIcon :icon="['fal', 'upload']" class="text-gray-400" fixed-width aria-hidden="true" />
                                                        <span class="truncate" :class="editFileName ? '' : 'text-gray-400'">
                                                            {{ editFileName ?? ctrans("Keep current file (optional)") }}
                                                        </span>
                                                        <input type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="hidden" @change="onEditFileSelected" />
                                                    </label>
                                                    <p class="mt-1 text-xs text-gray-500">{{ ctrans("Inserts are printed at A6, 105 × 148 mm. Supported formats: PDF, JPG, PNG.") }}</p>
                                                </div>
                                            </div>
                                            <div class="mt-3 flex justify-end gap-2">
                                                <Button type="cancel" :label="ctrans('Cancel')" @click="editRow = null" />
                                                <Button
                                                    type="save"
                                                    :loading="isEditingLeaflet"
                                                    :disabled="!editName.trim()"
                                                    :label="ctrans('Save')"
                                                    @click="submitEdit"
                                                />
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>

                    <div v-if="!leaflets.length" class="rounded-md border border-dashed border-gray-300 px-4 py-8 text-center text-sm text-gray-500">
                        {{ ctrans("You have not uploaded any leaflets yet.") }}
                    </div>
                </div>
            </section>

            <!-- Default summary -->
            <aside class="lg:col-span-2 rounded-lg border p-4 sm:p-6 h-fit" :style="{ backgroundColor: accentStyle.softBg, borderColor: accentStyle.softBorder }">
                <h2 class="text-base font-semibold mb-4" :style="{ color: accentStyle.text }">{{ ctrans("Your Default Summary") }}</h2>

                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-600">{{ ctrans("Default Packaging") }}</dt>
                        <dd class="font-medium text-right">{{ summary.defaultPackaging }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-600">{{ ctrans("Inserts & Add-ons") }}</dt>
                        <dd class="font-medium">{{ summary.insertsSelected }} {{ ctrans("selected") }}</dd>
                    </div>
                    <div v-if="offersPersonalisedMessage" class="flex justify-between gap-4">
                        <dt class="text-gray-600">{{ ctrans("Personalised Message") }}</dt>
                        <dd class="font-medium">{{ summary.hasMessage ? ctrans("Yes") : ctrans("No") }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-600">{{ ctrans("Leaflets Uploaded") }}</dt>
                        <dd class="font-medium">{{ summary.leafletsUploaded }}</dd>
                    </div>
                </dl>

                <p class="mt-4 text-sm font-medium" :style="{ color: accentStyle.text }">
                    {{ ctrans("These preferences will be applied to all new orders.") }}
                </p>

                <Button
                    type="save"
                    class="mt-4"
                    full
                    :loading="isSaving"
                    :icon="justSaved ? 'fal fa-check' : undefined"
                    :label="justSaved ? ctrans('Saved') : ctrans('Save settings')"
                    @click="saveSettings"
                />
            </aside>
        </div>
    </div>
</template>
