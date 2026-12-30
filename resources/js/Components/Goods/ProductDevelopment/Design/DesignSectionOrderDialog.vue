<!--
  - Author Louis Perez
  - Created on 14-12-2026-16h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@common/Components/Image.vue"
import type { ArtworkRow } from "@/Components/Goods/ProductDevelopment/Design/DesignArtworkPanel.vue"
import { type SectionPurchasing, noOrganisationReason } from "@/Components/Goods/ProductDevelopment/Design/packagingPurchasing"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faImage } from "@fal"

const props = defineProps<{
    section: { name: string, packaging_supplier: string | null, purchasing: SectionPurchasing, rows: ArtworkRow[] } | null
}>()

const emit = defineEmits<{ (e: "close"): void }>()

const locale = useLocaleStore()

const orgSupplierId = ref<number | null>(null)
const quantities = ref<Record<number, number | null>>({})
const errors = ref<Record<string, string>>({})
const saving = ref(false)

const priced = computed(() => (props.section?.rows ?? []).filter((row) => row.artwork?.price))
const unpriced = computed(() => (props.section?.rows ?? []).filter((row) => !row.artwork?.price).map((row) => row.code))
const lines = computed(() => priced.value
    .filter((row) => (quantities.value[row.artwork!.id] ?? 0) > 0)
    .map((row) => ({ artwork_id: row.artwork!.id, quantity: quantities.value[row.artwork!.id] as number })))
const currency = computed(() => priced.value[0]?.artwork?.price?.currency ?? props.section?.purchasing.currency ?? null)
const total = computed(() => priced.value.reduce((sum, row) => sum + (quantities.value[row.artwork!.id] ?? 0) * (row.artwork!.price!.cost), 0))

watch(() => props.section, (section) => {
    errors.value = {}
    quantities.value = {}
    orgSupplierId.value = section?.purchasing.org_suppliers.length === 1 ? section.purchasing.org_suppliers[0].value : null
}, { immediate: true })

const lineError = (row: ArtworkRow) => {
    const index = lines.value.findIndex((line) => line.artwork_id === row.artwork?.id)

    return index >= 0 ? errors.value[`lines.${index}.quantity`] ?? errors.value[`lines.${index}.artwork_id`] : undefined
}

function submit() {
    const section = props.section
    if (!section) {
        return
    }
    router.post(route(section.purchasing.routes.order.name, section.purchasing.routes.order.parameters), { org_supplier_id: orgSupplierId.value, lines: lines.value }, {
        preserveScroll: true,
        onStart: () => saving.value = true,
        onFinish: () => saving.value = false,
        onSuccess: () => emit("close"),
        onError: (failed) => errors.value = failed,
    })
}
</script>

<template>
    <Dialog :visible="!!section" modal :header="section ? ctrans(':section · place order', { section: section.name }) : ''" :style="{ width: '36rem' }" :breakpoints="{ '640px': '96vw' }" @update:visible="(visible) => !visible && emit('close')">
        <div v-if="section" class="space-y-3 text-sm">
            <p class="text-xs text-gray-500">{{ ctrans("One purchase order to :supplier, added to its draft order when there is one. Each artwork PDF goes on the order.", { supplier: section.packaging_supplier ?? "" }) }}</p>

            <label class="block space-y-1">
                <span class="text-xs font-medium text-gray-700">{{ ctrans("Organisation") }} <span class="text-red-500">*</span></span>
                <Select v-model="orgSupplierId" :options="section.purchasing.org_suppliers" optionLabel="label" optionValue="value" :placeholder="ctrans('Select an organisation')" class="w-full" overlayClass="text-sm" :invalid="!!errors.org_supplier_id" />
                <p v-if="!section.purchasing.org_suppliers.length" class="text-xs text-amber-700">{{ noOrganisationReason(section.purchasing) }}</p>
            </label>

            <table class="w-full text-sm">
                <thead class="whitespace-nowrap text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="py-1.5">{{ ctrans("SKU") }}</th>
                        <th class="px-2 py-1.5 text-right">{{ ctrans("Unit cost") }}</th>
                        <th class="py-1.5 text-right">{{ ctrans("Quantity") }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="row in priced" :key="row.item_id" class="align-middle">
                        <td class="py-1.5">
                            <div class="flex items-center gap-2">
                                <div class="h-8 w-8 shrink-0 overflow-hidden rounded bg-gray-100">
                                    <Image v-if="row.image" :src="row.image" :alt="row.code" class="h-full w-full object-cover" />
                                    <div v-else class="flex h-full w-full items-center justify-center text-gray-300"><FontAwesomeIcon :icon="faImage" fixed-width aria-hidden="true" /></div>
                                </div>
                                <div class="min-w-0">
                                    <span class="block whitespace-nowrap font-medium text-gray-900">{{ row.artwork!.price!.code }}</span>
                                    <span class="block max-w-[14rem] truncate text-xs text-gray-500">{{ row.name }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-2 py-1.5 text-right tabular-nums">{{ locale.currencyFormatUnitCost(row.artwork!.price!.currency, row.artwork!.price!.cost) }}</td>
                        <td class="w-36 py-1.5">
                            <InputNumber
                                :modelValue="quantities[row.artwork!.id] ?? null"
                                :min="0"
                                :maxFractionDigits="0"
                                class="w-full"
                                inputClass="w-full text-right"
                                :invalid="!!lineError(row)"
                                @update:modelValue="(value: number | null) => quantities[row.artwork!.id] = value"
                                @input="(event: InputNumberInputEvent) => quantities[row.artwork!.id] = typeof event.value === 'number' ? event.value : null"
                            />
                            <p v-if="lineError(row)" class="mt-0.5 text-xs text-red-600">{{ lineError(row) }}</p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <p v-if="unpriced.length" class="text-xs text-amber-700">{{ ctrans("Not priced yet, so not on this order: :codes", { codes: unpriced.join(", ") }) }}</p>
            <div v-if="currency" class="flex justify-end gap-2 text-sm">
                <span class="text-gray-500">{{ ctrans("Total") }}</span>
                <span class="font-semibold tabular-nums">{{ locale.currencyFormat(currency, total) }}</span>
            </div>
            <p v-if="errors.org_supplier_id || errors.lines" class="text-xs text-red-600">{{ errors.org_supplier_id ?? errors.lines }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Place order')" :loading="saving" :disabled="!orgSupplierId || !lines.length" @click="submit">
                    <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
