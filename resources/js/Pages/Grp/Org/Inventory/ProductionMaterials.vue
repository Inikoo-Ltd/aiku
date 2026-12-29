<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 18 Nov 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { ref } from "vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Select from "@/Components/Pure/Select.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import ProductionMaterialRequests from "@/Components/Warehouse/ProductionMaterialRequests.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPalletAlt, faCheck } from "@fal"

library.add(faPalletAlt, faCheck)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    scope: "open" | "done"
    can_work: boolean
    data: { data: any[] }
    running_low: {
        threshold: number
        buyer_id: number | null
        buyer_options: { value: number, label: string }[]
        can_edit: boolean
        route: { name: string, parameters: Record<string, number> }
    }
}>()

const locale = useLocaleStore()
const editingThreshold = ref(false)
const threshold = ref<number | null>(props.running_low.threshold)
const thresholdError = ref<string | null>(null)
const savingThreshold = ref(false)
const buyerId = ref<number | null>(props.running_low.buyer_id)
const buyerError = ref<string | null>(null)

function saveBuyer() {
    router.patch(route(props.running_low.route.name, props.running_low.route.parameters), {
        production_material_buyer_id: buyerId.value,
    }, {
        preserveScroll: true,
        onStart: () => buyerError.value = null,
        onError: errors => {
            buyerError.value = Object.values(errors)[0] as string
            buyerId.value = props.running_low.buyer_id
        },
    })
}

function startEditing() {
    threshold.value = props.running_low.threshold
    thresholdError.value = null
    editingThreshold.value = true
}

function saveThreshold() {
    if (threshold.value === null) {
        thresholdError.value = ctrans("Say how many")
        return
    }
    router.patch(route(props.running_low.route.name, props.running_low.route.parameters), {
        production_material_low_threshold: threshold.value,
    }, {
        preserveScroll: true,
        onStart: () => savingThreshold.value = true,
        onError: errors => thresholdError.value = Object.values(errors)[0] as string,
        onSuccess: () => editingThreshold.value = false,
        onFinish: () => savingThreshold.value = false,
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div v-if="scope === 'open'" class="flex flex-wrap items-center gap-2 px-4 py-2 text-sm text-gray-600">
        <template v-if="!editingThreshold">
            <span>{{ ctrans("Warn when :count or fewer are left on the shelves after bringing a material", { count: locale.number(running_low.threshold) }) }}</span>
            <span class="text-xs text-gray-400">{{ ctrans("(an SKO with its own minimum stock uses that)") }}</span>
            <button v-if="running_low.can_edit" type="button" class="text-xs text-gray-500 underline hover:text-gray-700" @click="startEditing">{{ ctrans("Change") }}</button>
        </template>
        <template v-else>
            <span>{{ ctrans("Warn when this many or fewer are left") }}</span>
            <InputNumber v-model="threshold" :min="0" :maxFractionDigits="3" inputClass="w-16 text-right" size="small" autofocus :aria-label="ctrans('Warn when this many or fewer are left')" @keyup.enter="saveThreshold" />
            <Button type="tertiary" size="xs" :label="ctrans('Save')" :loading="savingThreshold" @click="saveThreshold" />
            <Button type="tertiary" size="xs" :label="ctrans('Cancel')" :disabled="savingThreshold" @click="editingThreshold = false" />
            <span v-if="thresholdError" class="text-xs text-red-600">{{ thresholdError }}</span>
        </template>
        <span class="mx-1 text-gray-300">|</span>
        <span>{{ ctrans("Reorder task goes to") }}</span>
        <Select v-model="buyerId" :options="running_low.buyer_options" optionLabel="label" optionValue="value" :placeholder="ctrans('Buyer of its supplier')" showClear :disabled="!running_low.can_edit" size="small" class="min-w-44 text-sm" :aria-label="ctrans('Reorder task goes to')" @change="saveBuyer" />
        <span v-if="buyerError" class="text-xs text-red-600">{{ buyerError }}</span>
    </div>
    <ProductionMaterialRequests :resource="data" :scope="scope" :canWork="can_work" />
</template>
