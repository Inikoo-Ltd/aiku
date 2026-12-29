<!--
* Author: Vika Aqordi
* Created on: 2026-12-16 10:00
* Github: https://github.com/aqordeon
* Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBoxes, faTimes, faArrowRight, faCheck } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"

library.add(faBoxes, faTimes, faArrowRight, faCheck)

type MinimumCartonOrderRow = {
    id: number
    code: string
    name: string
    minimum_carton_order?: number | null
}

const props = defineProps<{
    selectedIds: number[]
    rows: MinimumCartonOrderRow[]
    size?: string
}>()

const emits = defineEmits<{
    (e: "saved"): void
}>()

const isDialogOpen = ref(false)
const minimumCartonOrder = ref<number | null>(null)
const isSaving = ref(false)
const error = ref<string | null>(null)
const success = ref<string | null>(null)

const previewRows = computed(() => props.rows.filter((row) => props.selectedIds.includes(row.id)))
const hiddenCount = computed(() => props.selectedIds.length - previewRows.value.length)
const changingCount = computed(() => previewRows.value.filter((row) => (row.minimum_carton_order ?? null) !== minimumCartonOrder.value).length)

function openDialog() {
    minimumCartonOrder.value = null
    error.value = null
    success.value = null
    isDialogOpen.value = true
}

async function save() {
    if (!props.selectedIds.length) {
        return
    }

    isSaving.value = true
    error.value = null
    try {
        const response = await axios.patch(route("grp.models.supplier-products.minimum_carton_order.update"), {
            supplier_products: props.selectedIds,
            minimum_carton_order: minimumCartonOrder.value,
        })
        success.value = minimumCartonOrder.value
            ? ctrans(":count products set to MOQ :moq cartons", { count: response.data.updated, moq: minimumCartonOrder.value })
            : ctrans(":count products MOQ cleared", { count: response.data.updated })
        isDialogOpen.value = false
        emits("saved")
    } catch (exception: any) {
        error.value = exception?.response?.data?.message ?? ctrans("Failed to update the MOQ")
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <div class="flex items-center gap-1.5 whitespace-nowrap">
        <Button
            type="tertiary"
            :size="size"
            :label="ctrans('Set MOQ (:count)', { count: selectedIds.length })"
            :disabled="!selectedIds.length"
            :tooltip="selectedIds.length ? undefined : ctrans('Tick the products to set their MOQ')"
            @click="openDialog"
        >
            <template #icon>
                <FontAwesomeIcon icon="fal fa-boxes" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
            </template>
        </Button>
        <span v-if="success" class="text-xs text-green-600">{{ success }}</span>

        <Dialog
            v-model:visible="isDialogOpen"
            modal
            :header="ctrans('Set MOQ of :count products', { count: selectedIds.length })"
            :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }"
            :draggable="false"
        >
            <div class="space-y-4 whitespace-normal text-sm">
                <label class="block space-y-1">
                    <span class="text-xs font-semibold text-gray-600">{{ ctrans("MOQ (cartons)") }}</span>
                    <InputNumber
                        v-model="minimumCartonOrder"
                        :min="1"
                        :useGrouping="false"
                        size="small"
                        class="w-full"
                        inputClass="w-full text-xs"
                        :placeholder="ctrans('Leave empty to clear the MOQ')"
                        :disabled="isSaving"
                        autofocus
                        @input="error = null"
                        @keydown.enter="save"
                    />
                </label>

                <div class="max-h-[50vh] overflow-y-auto rounded border border-gray-200">
                    <table class="w-full text-xs">
                        <thead class="sticky top-0 whitespace-nowrap bg-gray-50 text-left text-gray-500">
                            <tr>
                                <th class="px-3 py-2 font-semibold">{{ ctrans("Code") }}</th>
                                <th class="px-3 py-2 font-semibold">{{ ctrans("Name") }}</th>
                                <th class="px-3 py-2 text-right font-semibold">{{ ctrans("Current") }}</th>
                                <th class="px-3 py-2 text-right font-semibold">{{ ctrans("New") }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr
                                v-for="row in previewRows"
                                :key="row.id"
                                :class="(row.minimum_carton_order ?? null) === minimumCartonOrder ? 'text-gray-400' : ''"
                            >
                                <td class="whitespace-nowrap px-3 py-1.5 font-medium">{{ row.code }}</td>
                                <td class="px-3 py-1.5">{{ row.name }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">{{ row.minimum_carton_order ?? "-" }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">
                                    <span v-if="(row.minimum_carton_order ?? null) === minimumCartonOrder" class="italic">{{ ctrans("no change") }}</span>
                                    <span v-else class="inline-flex items-center gap-1 font-semibold text-[var(--app-accent)]">
                                        <FontAwesomeIcon icon="fal fa-arrow-right" fixed-width aria-hidden="true" />
                                        {{ minimumCartonOrder ?? ctrans("cleared") }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p v-if="hiddenCount > 0" class="text-xs text-gray-500">
                    {{ ctrans(":count more ticked products on other pages are not shown here", { count: hiddenCount }) }}
                </p>
                <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
            </div>

            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDialogOpen = false">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button
                        type="primary"
                        full
                        :label="ctrans('Set MOQ')"
                        :loading="isSaving"
                        :disabled="changingCount === 0 && hiddenCount <= 0"
                        @click="save"
                    >
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>
