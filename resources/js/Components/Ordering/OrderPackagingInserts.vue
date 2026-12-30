<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, inject, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBoxOpen, faCheck, faTimes, faUpload, faExclamationCircle } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import type { InsertLeaflet } from "@/types/insert-files"

interface LeafletOption {
    id: number
    label: string
    family_codes: string[]
    is_message: boolean
}

interface PackagingOption {
    value: number
    label: string
    family_code: string
    sku: string | null
    price: number
    in_stock: boolean
}

interface PackagingInserts {
    can_edit: boolean
    can_change_packaging: boolean
    packaging_id: number | null
    packaging_label: string | null
    packaging_sku: string | null
    packaging_family_code: string | null
    currency_code: string | null
    packaging_options: { label: string, items: PackagingOption[] }[]
    leaflet_options: LeafletOption[]
    selected_leaflet_ids: number[]
    insert_files: Record<string, number>
    files_in_use: Record<string, number | null>
    default_files: Record<string, Record<string, number>>
    customer_files: InsertLeaflet[]
    personalised_message: string | null
    offers_personalised_message: boolean
    printed: string[]
    update_route: { name: string, parameters: Record<string, number> }
    store_file_route: { name: string, parameters: Record<string, number> }
}

const props = defineProps<{
    data: PackagingInserts
}>()

const locale = inject("locale", aikuLocaleStructure)

const isOpen = ref(false)
const isSaving = ref(false)
const uploadingLeafletId = ref<number | null>(null)
const error = ref("")
const fileInputs = ref<Record<number, HTMLInputElement | null>>({})

const packagingId = ref<number | null>(null)
const leafletIds = ref<number[]>([])
const chosenFiles = ref<Record<number, number | null>>({})
const message = ref("")

const filesOf = (leafletId: number) =>
    props.data.customer_files.find(leaflet => leaflet.id === leafletId)?.files ?? []

const leafletLabel = (leafletId: number) =>
    props.data.leaflet_options.find(leaflet => leaflet.id === leafletId)?.label ?? ""

const isMessage = (leafletId: number) =>
    props.data.leaflet_options.find(leaflet => leaflet.id === leafletId)?.is_message ?? false

const fileInUse = (leafletId: number) =>
    filesOf(leafletId).find(file => file.media_id === props.data.files_in_use[leafletId]) ?? null

const summary = computed(() =>
    props.data.selected_leaflet_ids.map(leafletId => ({
        id: leafletId,
        label: leafletLabel(leafletId),
        is_message: isMessage(leafletId),
        file: fileInUse(leafletId),
    }))
)

const selectedFamily = computed(() =>
    props.data.packaging_options.flatMap(family => family.items).find(option => option.value === packagingId.value)?.family_code
    ?? null
)

const availableLeaflets = computed(() =>
    props.data.leaflet_options.filter(leaflet =>
        leafletIds.value.includes(leaflet.id)
        || !selectedFamily.value
        || !leaflet.family_codes.length
        || leaflet.family_codes.includes(selectedFamily.value)
    )
)

const defaultFileOf = (leafletId: number) => {
    const mediaId = props.data.default_files[leafletId]?.[selectedFamily.value ?? props.data.packaging_family_code ?? ""]

    return filesOf(leafletId).find(file => file.media_id === mediaId) ?? null
}

const fileOptions = (leafletId: number) => {
    const files = filesOf(leafletId)
    const defaultFile = defaultFileOf(leafletId)

    return [
        { value: 0, label: defaultFile ? ctrans("Default: :name", { name: defaultFile.name }) : ctrans("Default file") },
        ...files.filter(file => file.can_be_picked && file.id !== defaultFile?.id).map(file => ({ value: file.id, label: file.name })),
    ]
}

const selectedFileOption = (leafletId: number) =>
    filesOf(leafletId).some(file => file.id === chosenFiles.value[leafletId] && file.can_be_picked && file.id !== defaultFileOf(leafletId)?.id)
        ? chosenFiles.value[leafletId]
        : 0

const open = () => {
    packagingId.value = props.data.packaging_id
    leafletIds.value = [...props.data.selected_leaflet_ids]
    chosenFiles.value = Object.fromEntries(
        Object.entries(props.data.insert_files).map(([leafletId, fileId]) => [Number(leafletId), fileId])
    )
    message.value = props.data.personalised_message ?? ""
    error.value = ""
    isOpen.value = true
}

const upload = (leafletId: number, event: Event) => {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) {
        return
    }

    const knownIds = filesOf(leafletId).map(existing => existing.id)
    error.value = ""

    router.post(
        route(props.data.store_file_route.name, props.data.store_file_route.parameters),
        { leaflet_id: leafletId, file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            only: ["packaging_inserts"],
            onStart: () => (uploadingLeafletId.value = leafletId),
            onFinish: () => (uploadingLeafletId.value = null),
            onSuccess: () => {
                const added = filesOf(leafletId).find(existing => !knownIds.includes(existing.id))
                if (added && !added.is_default) {
                    chosenFiles.value[leafletId] = added.id
                }
                if (!leafletIds.value.includes(leafletId)) {
                    leafletIds.value.push(leafletId)
                }
            },
            onError: (errors) => (error.value = Object.values(errors).join(" ")),
        }
    )
}

const save = () => {
    error.value = ""
    const hasMessage = message.value.trim() !== ""
    const ticked = leafletIds.value.filter(leafletId => hasMessage || !isMessage(leafletId))
    router.patch(
        route(props.data.update_route.name, props.data.update_route.parameters),
        {
            packaging_id: packagingId.value,
            leaflet_ids: ticked,
            insert_files: Object.fromEntries(
                ticked.filter(leafletId => !isMessage(leafletId)).map(leafletId => [leafletId, selectedFileOption(leafletId) || null])
            ),
            personalised_message: ticked.some(isMessage) ? message.value.trim() : null,
        },
        {
            preserveScroll: true,
            onStart: () => (isSaving.value = true),
            onFinish: () => (isSaving.value = false),
            onSuccess: () => (isOpen.value = false),
            onError: (errors) => (error.value = Object.values(errors).join(" ")),
        }
    )
}
</script>

<template>
    <div>
    <div class="mt-2 flex items-start gap-x-2 text-xs">
        <FontAwesomeIcon :icon="faBoxOpen" class="mt-0.5 text-gray-400" fixed-width aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <span class="font-medium text-gray-700">{{ data.packaging_label ?? ctrans("No packaging") }}</span>
                <span v-if="data.packaging_sku" class="whitespace-nowrap text-gray-400">{{ data.packaging_sku }}</span>
                <span
                    v-if="data.can_edit"
                    class="cursor-pointer select-none text-gray-500 underline hover:text-gray-700"
                    data-track="action:order-inserts-edit"
                    @click="open"
                >
                    {{ ctrans("Edit") }}
                </span>
            </div>
            <ul v-if="summary.length" class="mt-0.5 space-y-0.5 text-gray-500">
                <li v-for="insert in summary" :key="insert.id" class="truncate">
                    {{ insert.label }}:
                    <template v-if="insert.is_message">“{{ data.personalised_message }}”</template>
                    <template v-else-if="insert.file">{{ insert.file.name }}</template>
                    <span v-else class="text-amber-600">{{ ctrans("no file yet") }}</span>
                </li>
            </ul>
            <div v-else class="mt-0.5 text-gray-400">{{ ctrans("No inserts") }}</div>
        </div>
    </div>

    <Dialog v-model:visible="isOpen" modal :header="ctrans('Packaging & inserts')" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <div>
                <div class="mb-1 text-xs font-medium text-gray-600">{{ ctrans("Packaging") }}</div>
                <Select
                    v-if="data.can_change_packaging"
                    v-model="packagingId"
                    :options="data.packaging_options"
                    optionLabel="label"
                    optionValue="value"
                    optionGroupLabel="label"
                    optionGroupChildren="items"
                    :optionDisabled="(option: PackagingOption) => !option.in_stock && option.value !== data.packaging_id"
                    filter
                    :filterFields="['label', 'sku']"
                    class="w-full"
                >
                    <template #option="{ option }">
                        <div class="flex w-full items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div>{{ option.label }}</div>
                                <div v-if="option.sku" class="whitespace-nowrap text-xs text-gray-400">{{ option.sku }}</div>
                            </div>
                            <span v-if="!option.in_stock" class="shrink-0 text-xs text-red-500">{{ ctrans("Out of stock") }}</span>
                            <span v-else class="shrink-0 text-xs text-gray-500">
                                {{ option.price ? locale.currencyFormat(data.currency_code ?? "", option.price) : ctrans("No extra charge") }}
                            </span>
                        </div>
                    </template>
                </Select>
                <div v-else class="text-gray-700">
                    {{ data.packaging_label ?? ctrans("No packaging") }}
                    <div class="text-xs text-gray-400">{{ ctrans("The order is being packed: the packaging can no longer be changed.") }}</div>
                </div>
            </div>

            <div>
                <div class="mb-1 text-xs font-medium text-gray-600">{{ ctrans("Inserts") }}</div>
                <div class="divide-y divide-gray-100 rounded-md border border-gray-200">
                    <div v-for="leaflet in availableLeaflets" :key="leaflet.id" class="px-3 py-2">
                        <label class="flex cursor-pointer items-center gap-2">
                            <Checkbox v-model="leafletIds" :value="leaflet.id" :inputId="`insert-${leaflet.id}`" />
                            <span class="text-gray-700">{{ leaflet.label }}</span>
                        </label>

                        <div v-if="leafletIds.includes(leaflet.id)" class="mt-2 pl-7">
                            <Textarea
                                v-if="leaflet.is_message"
                                v-model="message"
                                :maxlength="200"
                                rows="2"
                                autoResize
                                class="w-full text-sm"
                                :placeholder="ctrans('Message printed on the card')"
                            />
                            <template v-else>
                                <div class="flex items-center gap-2">
                                    <Select
                                        v-if="filesOf(leaflet.id).length"
                                        :modelValue="selectedFileOption(leaflet.id)"
                                        @update:modelValue="(fileId) => (chosenFiles[leaflet.id] = fileId)"
                                        :options="fileOptions(leaflet.id)"
                                        optionLabel="label"
                                        optionValue="value"
                                        class="min-w-0 flex-1"
                                        size="small"
                                    />
                                    <span v-else class="flex flex-1 items-center gap-1 text-xs text-amber-600">
                                        <FontAwesomeIcon :icon="faExclamationCircle" fixed-width aria-hidden="true" />
                                        {{ ctrans("No file yet") }}
                                    </span>
                                    <input
                                        :ref="(el) => (fileInputs[leaflet.id] = el as HTMLInputElement)"
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        class="hidden"
                                        @change="(event) => upload(leaflet.id, event)"
                                    />
                                    <Button
                                        type="tertiary"
                                        size="xs"
                                        :label="ctrans('Upload')"
                                        :loading="uploadingLeafletId === leaflet.id"
                                        data-track="action:order-insert-upload"
                                        @click="fileInputs[leaflet.id]?.click()"
                                    >
                                        <template #icon>
                                            <FontAwesomeIcon :icon="faUpload" fixed-width aria-hidden="true" />
                                        </template>
                                    </Button>
                                </div>
                            </template>
                        </div>
                    </div>
                    <p v-if="!availableLeaflets.length" class="px-3 py-2 text-xs text-gray-400">{{ ctrans("No inserts for this packaging") }}</p>
                </div>
                <p class="mt-1 text-xs text-gray-400">{{ ctrans("Files uploaded here are kept on the customer, under Inserts.") }}</p>
            </div>

            <p v-if="data.printed.length" class="text-xs text-gray-500">
                {{ ctrans("Already printed: :names", { names: data.printed.join(", ") }) }}
            </p>

            <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSaving" data-track="action:order-inserts-save" @click="save">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
    </div>
</template>
