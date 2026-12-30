<!--
  - Author Louis Perez
  - Created on 14-12-2026-17h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@common/Components/Image.vue"
import type { ArtworkRow } from "@/Components/Goods/ProductDevelopment/Design/DesignArtworkPanel.vue"
import { type SectionPurchasing, noOrganisationReason } from "@/Components/Goods/ProductDevelopment/Design/packagingPurchasing"
import { type PriceFill, refillPrice } from "@/Components/Goods/ProductDevelopment/Design/sectionPriceFill"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faImage } from "@fal"

const props = defineProps<{
    section: { name: string, packaging_supplier: string | null, purchasing: SectionPurchasing, rows: ArtworkRow[] } | null
}>()

const emit = defineEmits<{ (e: "close"): void }>()

const locale = useLocaleStore()

const form = ref({ artwork_ids: [] as number[], cost: null as number | null, units_per_carton: null as number | null, quantity: null as number | null, org_supplier_ids: [] as number[] })
const errors = ref<Record<string, string>>({})
const saving = ref(false)

const priceable = computed(() => (props.section?.rows ?? []).filter((row) => row.artwork?.set_price))
const knownPrice = (row: ArtworkRow) => row.artwork?.price ?? row.artwork?.existing_price ?? null
const currency = computed(() => priceable.value.map(knownPrice).find((price) => price)?.currency ?? props.section?.purchasing.currency ?? null)
const orgSuppliers = computed(() => props.section?.purchasing.org_suppliers ?? [])
const needsQuantity = computed(() => !!props.section?.purchasing.needs_quantity
    && priceable.value.some((row) => form.value.artwork_ids.includes(row.artwork!.id) && row.artwork!.set_price!.needs_quantity))
const sharedPrice = (rows: ArtworkRow[]) => {
    const prices = rows.map(knownPrice).filter((price) => price !== null)
    const costs = new Set(prices.map((price) => price.cost))
    const cartons = new Set(prices.map((price) => price.units_per_carton))

    return { cost: costs.size === 1 ? [...costs][0] : null, units_per_carton: cartons.size === 1 ? [...cartons][0] : null }
}
const chosenCostsDiffer = computed(() => new Set(priceable.value.filter((row) => form.value.artwork_ids.includes(row.artwork!.id)).map(knownPrice).filter((price) => price !== null).map((price) => price.cost)).size > 1)
const allChosen = computed(() => priceable.value.length > 0 && form.value.artwork_ids.length === priceable.value.length)

const prefilled = ref<PriceFill>({ cost: null, units_per_carton: null })

watch(() => props.section, (section) => {
    errors.value = {}
    const rows = (section?.rows ?? []).filter((row) => row.artwork?.set_price)
    const unpriced = rows.filter((row) => !row.artwork!.price)
    const chosen = unpriced.length ? unpriced : rows
    const shared = sharedPrice(chosen)
    prefilled.value = shared
    form.value = {
        artwork_ids: chosen.map((row) => row.artwork!.id),
        cost: shared.cost,
        units_per_carton: shared.units_per_carton,
        quantity: null,
        org_supplier_ids: (section?.purchasing.org_suppliers ?? []).map((option) => option.value),
    }
}, { immediate: true })

watch(() => form.value.artwork_ids, (artworkIds) => {
    const shared = sharedPrice(priceable.value.filter((row) => artworkIds.includes(row.artwork!.id)))
    Object.assign(form.value, refillPrice(form.value, prefilled.value, shared))
    prefilled.value = shared
})

const typed = (event: InputNumberInputEvent) => typeof event.value === "number" ? event.value : null

function toggleAll() {
    form.value.artwork_ids = allChosen.value ? [] : priceable.value.map((row) => row.artwork!.id)
}

function save() {
    const section = props.section
    if (!section) {
        return
    }
    router.patch(route(section.purchasing.routes.prices.name, section.purchasing.routes.prices.parameters), form.value, {
        preserveScroll: true,
        onStart: () => saving.value = true,
        onFinish: () => saving.value = false,
        onSuccess: () => emit("close"),
        onError: (failed) => errors.value = failed,
    })
}
</script>

<template>
    <Dialog :visible="!!section" modal :header="section ? ctrans(':section · set prices', { section: section.name }) : ''" :style="{ width: '34rem' }" :breakpoints="{ '640px': '96vw' }" @update:visible="(visible) => !visible && emit('close')">
        <div v-if="section" class="space-y-3 text-sm">
            <p class="text-xs text-gray-500">{{ ctrans("One price from :supplier for every SKU you tick. SKUs without a trade unit get one with the suggested code.", { supplier: section.packaging_supplier ?? "" }) }}</p>

            <div class="rounded-md border border-gray-200">
                <label class="flex items-center gap-2 border-b border-gray-100 bg-gray-50 px-3 py-1.5 text-xs font-medium text-gray-600">
                    <Checkbox :modelValue="allChosen" binary @update:modelValue="toggleAll" />
                    <span>{{ ctrans("SKUs") }} <span class="text-red-500">*</span></span>
                </label>
                <label v-for="row in priceable" :key="row.item_id" class="flex items-center gap-2 px-3 py-1.5 hover:bg-gray-50">
                    <Checkbox v-model="form.artwork_ids" :value="row.artwork!.id" />
                    <div class="h-7 w-7 shrink-0 overflow-hidden rounded bg-gray-100">
                        <Image v-if="row.image" :src="row.image" :alt="row.code" class="h-full w-full object-cover" />
                        <div v-else class="flex h-full w-full items-center justify-center text-gray-300"><FontAwesomeIcon :icon="faImage" fixed-width aria-hidden="true" /></div>
                    </div>
                    <span class="min-w-0 flex-1">
                        <span class="block whitespace-nowrap font-medium text-gray-900">{{ row.code }}</span>
                        <span class="block truncate text-xs text-gray-500">{{ row.name }}</span>
                    </span>
                    <span v-if="row.artwork!.price" class="whitespace-nowrap text-xs tabular-nums text-gray-600">{{ locale.currencyFormatUnitCost(row.artwork!.price.currency, row.artwork!.price.cost) }}</span>
                    <span v-else-if="row.artwork!.existing_price" class="whitespace-nowrap text-xs tabular-nums text-gray-600" v-tooltip="ctrans('Already set up as :code, not linked to this artwork yet', { code: row.artwork!.existing_price.code })">{{ locale.currencyFormatUnitCost(row.artwork!.existing_price.currency, row.artwork!.existing_price.cost) }} · {{ ctrans("not linked") }}</span>
                    <span v-else class="whitespace-nowrap text-xs text-amber-700">{{ ctrans("No price yet") }}</span>
                </label>
            </div>

            <p v-if="chosenCostsDiffer" class="rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800">{{ ctrans("The ticked SKUs cost different amounts today. The cost you enter replaces each of them.") }}</p>
            <div class="grid grid-cols-2 gap-3">
                <label class="block space-y-1">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Unit cost") }} <span class="text-red-500">*</span></span>
                    <InputNumber v-model="form.cost" v-bind="locale.unitCostInputOptions(currency)" :min="0" class="w-full" inputClass="w-full" :invalid="!!errors.cost" @input="(event: InputNumberInputEvent) => form.cost = typed(event)" />
                </label>
                <label class="block space-y-1">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Units per carton") }} <span class="text-red-500">*</span></span>
                    <InputNumber v-model="form.units_per_carton" :min="1" :maxFractionDigits="0" class="w-full" inputClass="w-full" :invalid="!!errors.units_per_carton" @input="(event: InputNumberInputEvent) => form.units_per_carton = typed(event)" />
                </label>
            </div>
            <label v-if="needsQuantity" class="block space-y-1">
                <span class="text-xs font-medium text-gray-700">{{ ctrans("Needed to start production, each") }} <span class="text-red-500">*</span></span>
                <InputNumber v-model="form.quantity" :min="0" :maxFractionDigits="3" class="w-full" inputClass="w-full" :invalid="!!errors.quantity" @input="(event: InputNumberInputEvent) => form.quantity = typed(event)" />
            </label>

            <div class="space-y-1">
                <span class="text-xs font-medium text-gray-700">{{ ctrans("Organisations that order them") }} <span class="text-red-500">*</span></span>
                <p v-if="!orgSuppliers.length" class="text-xs text-amber-700">{{ noOrganisationReason(section.purchasing) }}</p>
                <label v-for="option in orgSuppliers" :key="option.value" class="flex items-center gap-2">
                    <Checkbox v-model="form.org_supplier_ids" :value="option.value" />
                    <span>{{ option.label }}</span>
                </label>
            </div>

            <p v-if="Object.keys(errors).length" class="text-xs text-red-600">{{ Object.values(errors)[0] }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="form.artwork_ids.length ? ctransChoice('Save price for :count SKU|Save price for :count SKUs', form.artwork_ids.length, { count: String(form.artwork_ids.length) }) : ctrans('Save prices')" :loading="saving" :disabled="!orgSuppliers.length || !form.artwork_ids.length" @click="save">
                    <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
