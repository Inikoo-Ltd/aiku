<!--
  - Author Louis Perez
  - Created on 14-12-2026-15h-40m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import type { ArtworkRow } from "@/Components/Goods/ProductDevelopment/Design/DesignArtworkPanel.vue"
import { type SectionPurchasing, noOrganisationReason } from "@/Components/Goods/ProductDevelopment/Design/packagingPurchasing"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"

const props = defineProps<{
    target: { section: { name: string, packaging_supplier: string | null, purchasing: SectionPurchasing }, row: ArtworkRow } | null
}>()

const emit = defineEmits<{ (e: "close"): void }>()

const locale = useLocaleStore()

const form = ref({ code: "", name: "", quantity: null as number | null, cost: null as number | null, units_per_carton: null as number | null, org_supplier_ids: [] as number[] })
const errors = ref<Record<string, string>>({})
const saving = ref(false)

const setPrice = computed(() => props.target?.row.artwork?.set_price ?? null)
const existingPrice = computed(() => props.target?.row.artwork?.price ? null : props.target?.row.artwork?.existing_price ?? null)
const currency = computed(() => props.target?.row.artwork?.price?.currency ?? existingPrice.value?.currency ?? props.target?.section.purchasing.currency ?? null)
const orgSuppliers = computed(() => props.target?.section.purchasing.org_suppliers ?? [])

watch(() => props.target, (target) => {
    errors.value = {}
    const artwork = target?.row.artwork
    const knownPrice = artwork?.price ?? artwork?.existing_price
    form.value = {
        code: artwork?.set_price?.code ?? "",
        name: artwork?.set_price?.name ?? "",
        quantity: null,
        cost: knownPrice?.cost ?? null,
        units_per_carton: knownPrice?.units_per_carton ?? null,
        org_supplier_ids: (target?.section.purchasing.org_suppliers ?? []).map((option) => option.value),
    }
}, { immediate: true })

const typed = (event: InputNumberInputEvent) => typeof event.value === "number" ? event.value : null

function save() {
    const priceRoute = setPrice.value?.route
    if (!priceRoute) {
        return
    }
    router.patch(route(priceRoute.name, priceRoute.parameters), form.value, {
        preserveScroll: true,
        onStart: () => saving.value = true,
        onFinish: () => saving.value = false,
        onSuccess: () => emit("close"),
        onError: (failed) => errors.value = failed,
    })
}
</script>

<template>
    <Dialog :visible="!!target" modal :header="target ? ctrans(':section · set price', { section: target.section.name }) : ''" :style="{ width: '30rem' }" :breakpoints="{ '640px': '94vw' }" @update:visible="(visible) => !visible && emit('close')">
        <div v-if="target && setPrice" class="space-y-3 text-sm">
            <ProductDialogHeader :code="target.row.code" :name="target.row.name" :image="target.row.image" />
            <p class="text-xs text-gray-500">{{ ctrans("Price from :supplier", { supplier: target.section.packaging_supplier ?? "" }) }}</p>

            <template v-if="setPrice.needs_trade_unit">
                <p class="rounded-md bg-gray-50 px-2.5 py-1.5 text-xs text-gray-600">{{ ctrans("The :section becomes its own trade unit and SKO, so it can be stocked and ordered.", { section: target.section.name }) }}</p>
                <label class="block space-y-1">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Code") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.code" class="w-full" maxlength="64" :invalid="!!errors.code" />
                </label>
                <label class="block space-y-1">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                    <InputText v-model="form.name" class="w-full" maxlength="255" :invalid="!!errors.name" />
                </label>
            </template>
            <p v-else-if="setPrice.existing_code" class="rounded-md bg-gray-50 px-2.5 py-1.5 text-xs text-gray-600">{{ ctrans("Trade unit :code already exists for this printed item, so it is used with its stock, supplier products and orders.", { code: setPrice.existing_code }) }}</p>
            <p v-if="existingPrice" class="rounded-md bg-gray-50 px-2.5 py-1.5 text-xs text-gray-600">
                {{ ctrans("Already bought as :code at :cost, :units per carton. Saving links it to this artwork; change the cost only if it has changed.", { code: existingPrice.code, cost: locale.currencyFormatUnitCost(existingPrice.currency, existingPrice.cost), units: existingPrice.units_per_carton != null ? locale.number(existingPrice.units_per_carton) : "—" }) }}
            </p>
            <label v-if="setPrice.needs_quantity" class="block space-y-1">
                <span class="text-xs font-medium text-gray-700">{{ ctrans("Needed to start production") }} <span class="text-red-500">*</span></span>
                <InputNumber v-model="form.quantity" :min="0" :maxFractionDigits="3" class="w-full" inputClass="w-full" :invalid="!!errors.quantity" @input="(event: InputNumberInputEvent) => form.quantity = typed(event)" />
            </label>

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

            <div class="space-y-1">
                <span class="text-xs font-medium text-gray-700">{{ ctrans("Organisations that order it") }} <span class="text-red-500">*</span></span>
                <p v-if="!orgSuppliers.length" class="text-xs text-amber-700">{{ noOrganisationReason(target.section.purchasing) }}</p>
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
                <Button type="primary" full :label="ctrans('Save price')" :loading="saving" :disabled="!orgSuppliers.length" @click="save">
                    <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
