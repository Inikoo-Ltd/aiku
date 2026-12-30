<!--
  - Author Louis Perez
  - Created on 14-12-2026-15h-20m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SupplierSelectOption from "@/Components/SupplyChain/SupplierSelectOption.vue"
import { SupplierOptionFields, supplierOptionFilterFields } from "@/types/supplier"
import type { SectionPurchasing } from "@/Components/Goods/ProductDevelopment/Design/packagingPurchasing"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"

type SupplierOption = SupplierOptionFields & { value: number, label: string }

const props = defineProps<{
    section: { name: string, packaging_supplier: string | null, packaging_supplier_id: number | null, purchasing: SectionPurchasing } | null
}>()

const emit = defineEmits<{ (e: "close"): void }>()

const options = ref<SupplierOption[]>([])
const loadingOptions = ref(false)
const supplierId = ref<number | null>(null)
const search = ref("")
const error = ref<string | null>(null)
const saving = ref(false)

watch(() => props.section, async (section) => {
    error.value = null
    supplierId.value = section?.packaging_supplier_id ?? null
    if (!section || options.value.length) {
        return
    }
    loadingOptions.value = true
    try {
        const { data } = await axios.get(route(section.purchasing.routes.supplier_options.name, section.purchasing.routes.supplier_options.parameters))
        options.value = data
    } catch {
        error.value = ctrans("The suppliers could not be loaded, try again")
    } finally {
        loadingOptions.value = false
    }
}, { immediate: true })

function save() {
    const section = props.section
    if (!section) {
        return
    }
    router.patch(route(section.purchasing.routes.supplier.name, section.purchasing.routes.supplier.parameters), { packaging_supplier_id: supplierId.value }, {
        preserveScroll: true,
        onStart: () => saving.value = true,
        onFinish: () => saving.value = false,
        onSuccess: () => emit("close"),
        onError: (errors) => error.value = Object.values(errors)[0] ?? null,
    })
}
</script>

<template>
    <Dialog :visible="!!section" modal :header="section ? ctrans(':section · packaging supplier', { section: section.name }) : ''" :style="{ width: '28rem' }" :breakpoints="{ '640px': '94vw' }" @update:visible="(visible) => !visible && emit('close')">
        <div v-if="section" class="space-y-2 text-sm">
            <p class="text-xs text-gray-500">{{ ctrans("Labels, tags and boxes of this section are priced and ordered from this supplier.") }}</p>
            <p v-if="section.packaging_supplier && !section.packaging_supplier_id" class="rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800">
                {{ ctrans("Typed before as \":name\". Choose the supplier it is so the pieces can be ordered.", { name: section.packaging_supplier }) }}
            </p>
            <div v-if="loadingOptions" class="flex items-center gap-2 text-xs text-gray-500"><LoadingIcon /> {{ ctrans("Loading suppliers") }}</div>
            <Select
                v-else
                v-model="supplierId"
                :options="options"
                optionLabel="label"
                optionValue="value"
                filter
                :filterFields="supplierOptionFilterFields"
                resetFilterOnHide
                :filterPlaceholder="ctrans('Code, name, contact or product code')"
                showClear
                :placeholder="ctrans('Select a supplier')"
                class="w-full"
                overlayClass="text-sm"
                @filter="(event) => search = event.value"
                @hide="search = ''"
            >
                <template #option="{ option }">
                    <SupplierSelectOption :supplier="option" :search="search" />
                </template>
            </Select>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="saving" :disabled="loadingOptions" @click="save">
                    <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
