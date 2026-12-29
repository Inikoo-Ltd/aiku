<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faTags, faFilePdf, faCheck, faExclamationTriangle, faMinusCircle } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

type Result = { id: number; reference: string; shipper: string | null; status: "created" | "existing" | "skipped" | "error"; message: string | null }
type PlanRow = { id: number; reference: string; shipper_id: number | null; reason: "rule" | "customer" | "batch" | "changed" }

const props = defineProps<{
    batchLabels: {
        shippers: { id: number; name: string }[]
        plan_route: routeType
        store_route: routeType
        pdf_route: routeType
    }
    selected: number[]
}>()

const visible = ref(false)
const shipperId = ref<number | null>(props.batchLabels.shippers[0]?.id ?? null)
const weight = ref<number | null>(1)
const isSaving = ref(false)
const error = ref<string | null>(null)
const results = ref<Result[] | null>(null)
const plan = ref<PlanRow[]>([])
const isPlanning = ref(false)

const reasonLabels = computed(() => ({
    rule: ctrans("Preferred shipping rule"),
    customer: ctrans("Customer's last carrier"),
    batch: ctrans("Carrier for the rest"),
    changed: ctrans("Changed by you"),
}))

async function loadPlan() {
    if (!weight.value || weight.value <= 0 || !props.selected.length) {
        return
    }
    isPlanning.value = true
    error.value = null
    try {
        const response = await axios.get(route(props.batchLabels.plan_route.name, { ...props.batchLabels.plan_route.parameters, pallet_returns: props.selected, weight: weight.value }))
        const previous = Object.fromEntries(plan.value.filter((row) => row.reason === "changed").map((row) => [row.id, row.shipper_id]))
        plan.value = response.data.plan.map((row: PlanRow) =>
            previous[row.id] ? { ...row, shipper_id: previous[row.id], reason: "changed" } : { ...row, shipper_id: row.shipper_id ?? shipperId.value }
        )
    } catch (e: any) {
        const errors = e?.response?.data?.errors
        error.value = errors ? Object.values(errors).flat().join(" ") : ctrans("The carriers could not be suggested. Try again.")
    } finally {
        isPlanning.value = false
    }
}

watch(shipperId, (batchShipperId) => {
    plan.value = plan.value.map((row) => (row.reason === "batch" ? { ...row, shipper_id: batchShipperId } : row))
})

function changeRowShipper(row: PlanRow, rowShipperId: number) {
    row.shipper_id = rowShipperId
    row.reason = "changed"
}

const canSubmit = computed(() => !!shipperId.value && !!weight.value && weight.value > 0 && plan.value.length > 0 && plan.value.every((row) => !!row.shipper_id) && !isPlanning.value)
const printableIds = computed(() => (results.value ?? []).filter((result) => result.status === "created" || result.status === "existing").map((result) => result.id))

const statusIcon = {
    created: { icon: faCheck, class: "text-green-600" },
    existing: { icon: faCheck, class: "text-green-600" },
    skipped: { icon: faMinusCircle, class: "text-gray-400" },
    error: { icon: faExclamationTriangle, class: "text-red-500" },
}

function open() {
    results.value = null
    error.value = null
    plan.value = []
    visible.value = true
    loadPlan()
}

async function submit() {
    isSaving.value = true
    error.value = null
    try {
        const response = await axios.post(route(props.batchLabels.store_route.name, props.batchLabels.store_route.parameters), {
            pallet_returns: props.selected,
            shipper_id: shipperId.value,
            shippers: Object.fromEntries(plan.value.map((row) => [row.id, row.shipper_id])),
            weight: weight.value,
        })
        results.value = response.data.results
        router.reload({ only: ["returns"] })
    } catch (e: any) {
        const errors = e?.response?.data?.errors
        error.value = errors ? Object.values(errors).flat().join(" ") : ctrans("The labels could not be created. Try again.")
    } finally {
        isSaving.value = false
    }
}

function openPdf() {
    window.open(route(props.batchLabels.pdf_route.name, { ...props.batchLabels.pdf_route.parameters, pallet_returns: printableIds.value }), "_blank")
}
</script>

<template>
    <div>
        <Button type="tertiary" :label="ctrans('Labels (:count)', { count: selected.length })" :disabled="!selected.length" data-track="action:pallet_returns.batch_labels" @click="open">
            <template #icon>
                <FontAwesomeIcon :icon="faTags" fixed-width aria-hidden="true" />
            </template>
        </Button>

        <Dialog v-model:visible="visible" modal :header="ctrans('Shipping labels')" :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
            <div v-if="!results" class="space-y-3 text-sm">
                <p class="text-gray-600">{{ ctrans("Labels for :count returns, then one PDF with each label and its picking sheet.", { count: selected.length }) }}</p>

                <label class="block">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Carrier for the rest") }} <span class="text-red-500">*</span></span>
                    <Select v-model="shipperId" :options="batchLabels.shippers" optionLabel="name" optionValue="id" class="mt-1 w-full" />
                </label>

                <label class="block">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Weight per parcel (kg)") }} <span class="text-red-500">*</span></span>
                    <InputNumber
                        v-model="weight"
                        :min="0.1"
                        :max="100"
                        :maxFractionDigits="2"
                        class="mt-1 w-full"
                        @input="(event: InputNumberInputEvent) => (weight = typeof event.value === 'number' ? event.value : null)"
                        @blur="loadPlan"
                    />
                    <span class="mt-1 block text-xs text-gray-500">{{ ctrans("Used only for returns with no parcel weight yet.") }}</span>
                </label>

                <div>
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Carrier per return") }}</span>
                    <p v-if="isPlanning && !plan.length" class="mt-1 text-xs text-gray-500">{{ ctrans("Choosing carriers…") }}</p>
                    <ul v-else class="mt-1 max-h-64 divide-y divide-gray-100 overflow-y-auto rounded border border-gray-200">
                        <li v-for="row in plan" :key="row.id" class="flex items-center gap-2 px-2 py-1">
                            <span class="w-36 shrink-0 truncate whitespace-nowrap font-medium">{{ row.reference }}</span>
                            <Select
                                :modelValue="row.shipper_id"
                                :options="batchLabels.shippers"
                                optionLabel="name"
                                optionValue="id"
                                size="small"
                                class="w-32 shrink-0"
                                @update:modelValue="(value: number) => changeRowShipper(row, value)"
                            />
                            <span class="truncate text-xs text-gray-500">{{ reasonLabels[row.reason] }}</span>
                        </li>
                    </ul>
                </div>

                <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
            </div>

            <ul v-else class="divide-y divide-gray-100 text-sm">
                <li v-for="result in results" :key="result.id" class="flex items-start gap-2 py-1.5">
                    <FontAwesomeIcon :icon="statusIcon[result.status].icon" :class="statusIcon[result.status].class" class="mt-0.5" fixed-width aria-hidden="true" />
                    <span class="whitespace-nowrap font-medium">{{ result.reference }}</span>
                    <span v-if="result.shipper && (result.status === 'created' || result.status === 'error')" class="whitespace-nowrap text-gray-500">{{ result.shipper }}</span>
                    <span class="text-gray-600" :class="{ 'text-red-600': result.status === 'error' }">{{ result.message }}</span>
                </li>
            </ul>

            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="results ? ctrans('Close') : ctrans('Cancel')" @click="visible = false">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button v-if="!results" type="primary" full :label="ctrans('Create labels')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTags" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button v-else type="primary" full :label="ctrans('Open PDF')" :disabled="!printableIds.length" @click="openPdf">
                        <template #icon>
                            <FontAwesomeIcon :icon="faFilePdf" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>
