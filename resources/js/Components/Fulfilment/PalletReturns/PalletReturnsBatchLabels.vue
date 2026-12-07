<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "primevue/dialog"
import Select from "primevue/select"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faTags, faFilePdf, faCheck, faExclamationTriangle, faMinusCircle } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

type Result = { id: number; reference: string; status: "created" | "existing" | "skipped" | "error"; message: string | null }

const props = defineProps<{
    batchLabels: {
        shippers: { id: number; name: string }[]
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

const canSubmit = computed(() => !!shipperId.value && !!weight.value && weight.value > 0 && props.selected.length > 0)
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
    visible.value = true
}

async function submit() {
    isSaving.value = true
    error.value = null
    try {
        const response = await axios.post(route(props.batchLabels.store_route.name, props.batchLabels.store_route.parameters), {
            pallet_returns: props.selected,
            shipper_id: shipperId.value,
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

        <Dialog v-model:visible="visible" modal :header="ctrans('Shipping labels')" :style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
            <div v-if="!results" class="space-y-3 text-sm">
                <p class="text-gray-600">{{ ctrans("Labels for :count returns, then one PDF with each label and its picking sheet.", { count: selected.length }) }}</p>

                <label class="block">
                    <span class="text-xs font-medium text-gray-700">{{ ctrans("Shipper") }} <span class="text-red-500">*</span></span>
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
                    />
                    <span class="mt-1 block text-xs text-gray-500">{{ ctrans("Used only for returns with no parcel weight yet.") }}</span>
                </label>

                <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
            </div>

            <ul v-else class="divide-y divide-gray-100 text-sm">
                <li v-for="result in results" :key="result.id" class="flex items-start gap-2 py-1.5">
                    <FontAwesomeIcon :icon="statusIcon[result.status].icon" :class="statusIcon[result.status].class" class="mt-0.5" fixed-width aria-hidden="true" />
                    <span class="whitespace-nowrap font-medium">{{ result.reference }}</span>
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
