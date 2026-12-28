<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-03
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { reactive, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBoxes, faCheck, faTimes, faExternalLink, faArrowRight } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

type Answer = "accepted" | "rejected"

interface QuantityRequest {
    id: number
    organisation: string
    purchase_order: { reference: string; url: string }
    code: string | null
    supplier: string | null
    agent: string | null
    quantity_ordered: number
    asked_quantity: number
    units_per_carton: number | null
    units_per_pack: number | null
    note: string | null
    asked_by: string | null
    asked_at: string | null
    answer_route: routeType | null
}

interface QuantityRequestData {
    code: string
    name: string | null
    image: object | null
    requests: QuantityRequest[]
}

const props = defineProps<{
    stockSlug: string | null
    reloadProps: string[]
}>()

const visible = defineModel<boolean>("visible", { required: true })

const locale = useLocaleStore()

const data = ref<QuantityRequestData | null>(null)
const isLoading = ref(false)
const loadError = ref<string | null>(null)
const answeredHere = ref(false)
const answering = ref<{ id: number; answer: Answer } | null>(null)
const requestErrors = reactive<Record<number, string | null>>({})

async function fetchData(): Promise<void> {
    if (!props.stockSlug) {
        return
    }

    isLoading.value = true
    loadError.value = null
    try {
        const response = await axios.get(route("grp.goods.products.quantity_requests", { stock: props.stockSlug }))
        data.value = response.data
    } catch {
        loadError.value = ctrans("The quantity requests could not be loaded, try again")
    } finally {
        isLoading.value = false
    }
}

watch(
    () => [visible.value, props.stockSlug],
    () => {
        if (visible.value && props.stockSlug) {
            data.value = null
            answeredHere.value = false
            fetchData()
        }
    },
    { immediate: true }
)

function quantityWithCartons(request: QuantityRequest, units: number): string {
    const unitsLabel = ctrans(":count units", { count: locale.number(units) })
    if (!request.units_per_carton || request.units_per_carton === 1) {
        return unitsLabel
    }

    const cartons = Math.round((units / request.units_per_carton) * 1000) / 1000

    return ctrans(":cartons cartons (:units)", { cartons: locale.number(cartons), units: unitsLabel })
}

function quantityDifference(request: QuantityRequest): string {
    const difference = request.asked_quantity - request.quantity_ordered
    const sign = difference > 0 ? "+" : "−"

    return `${sign}${ctrans(":count units", { count: locale.number(Math.abs(difference)) })}`
}

function firstError(errors: Record<string, string>): string {
    return Object.values(errors)[0] ?? ctrans("Something went wrong, try again")
}

function answer(request: QuantityRequest, answerValue: Answer): void {
    if (!request.answer_route) {
        return
    }

    answering.value = { id: request.id, answer: answerValue }
    requestErrors[request.id] = null

    router.patch(
        route(request.answer_route.name, request.answer_route.parameters),
        { answer: answerValue, quantity_ordered: request.asked_quantity },
        {
            preserveState: true,
            preserveScroll: true,
            only: props.reloadProps,
            onSuccess: () => {
                answeredHere.value = true
                fetchData()
            },
            onError: (errors) => (requestErrors[request.id] = firstError(errors)),
            onFinish: () => (answering.value = null),
        }
    )
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('Agent quantity requests')" :style="{ width: '42rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div v-if="isLoading && !data" class="space-y-3">
            <div class="skeleton h-16 rounded" />
            <div class="skeleton h-28 rounded" />
        </div>
        <p v-else-if="loadError" class="text-sm text-red-600">{{ loadError }}</p>

        <div v-else-if="data" class="space-y-4 text-sm">
            <ProductDialogHeader :code="data.code" :name="data.name" :image="data.image" />

            <section class="space-y-3">
                <h3 class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <FontAwesomeIcon :icon="faBoxes" class="text-amber-600" fixed-width aria-hidden="true" />
                    {{ ctrans("New quantities waiting for your answer") }}
                    <LoadingIcon v-if="isLoading" />
                </h3>

                <p v-if="!data.requests.length" class="rounded border border-green-200 bg-green-50 px-3 py-2 text-xs text-green-800">
                    {{ answeredHere ? ctrans("Every quantity request of this product is answered") : ctrans("No quantity request is waiting for an answer") }}
                </p>

                <div v-for="request in data.requests" :key="request.id" class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="flex items-start justify-between gap-3 border-b border-gray-100 bg-gray-50 px-3 py-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <a :href="request.purchase_order.url" target="_blank" rel="noopener" class="flex items-center gap-1 whitespace-nowrap font-semibold text-[var(--app-accent)] hover:underline">
                                    {{ request.purchase_order.reference }}
                                    <FontAwesomeIcon :icon="faExternalLink" class="text-[10px]" aria-hidden="true" />
                                </a>
                                <span class="rounded bg-gray-200 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-gray-600">{{ request.organisation }}</span>
                            </div>
                            <div class="mt-0.5 truncate text-xs text-gray-500">
                                <span v-if="request.code" class="whitespace-nowrap">{{ request.code }}</span>
                                <template v-if="request.supplier"> · {{ request.supplier }}</template>
                                <template v-if="request.agent"> · {{ ctrans("via :agent", { agent: request.agent }) }}</template>
                            </div>
                        </div>
                        <div class="shrink-0 text-right text-xs text-gray-500">
                            <div v-if="request.asked_by" class="font-medium text-gray-700">{{ request.asked_by }}</div>
                            <div v-if="request.asked_at">{{ useFormatTime(request.asked_at) }}</div>
                        </div>
                    </div>

                    <div class="space-y-3 px-3 py-3">
                        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 tabular-nums">
                            <div>
                                <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">{{ ctrans("Ordered") }}</div>
                                <div class="text-gray-500">{{ quantityWithCartons(request, request.quantity_ordered) }}</div>
                            </div>
                            <FontAwesomeIcon :icon="faArrowRight" class="text-gray-300" aria-hidden="true" />
                            <div>
                                <div class="flex items-center gap-2 text-[10px] font-semibold uppercase tracking-wide text-amber-600">
                                    {{ ctrans("Asked") }}
                                    <span class="rounded bg-amber-100 px-1.5 py-px normal-case tracking-normal text-amber-800">{{ quantityDifference(request) }}</span>
                                </div>
                                <div class="text-base font-bold text-gray-900">{{ quantityWithCartons(request, request.asked_quantity) }}</div>
                            </div>
                        </div>

                        <p v-if="request.note" class="whitespace-pre-line border-l-2 border-amber-300 pl-2 text-xs italic text-gray-600">{{ request.note }}</p>

                        <p v-if="requestErrors[request.id]" class="text-xs text-red-600">{{ requestErrors[request.id] }}</p>
                    </div>

                    <div v-if="request.answer_route" class="flex items-center justify-end gap-2 border-t border-gray-100 px-3 py-2">
                        <Button
                            type="negative"
                            size="xs"
                            :label="ctrans('Reject')"
                            :loading="answering?.id === request.id && answering?.answer === 'rejected'"
                            :disabled="!!answering"
                            @click="answer(request, 'rejected')"
                        >
                            <template #icon>
                                <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <Button
                            type="primary"
                            size="xs"
                            :label="ctrans('Accept')"
                            :loading="answering?.id === request.id && answering?.answer === 'accepted'"
                            :disabled="!!answering"
                            @click="answer(request, 'accepted')"
                        >
                            <template #icon>
                                <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </div>
                    <p v-else class="border-t border-gray-100 px-3 py-2 text-xs text-gray-500">{{ ctrans("You cannot answer for :organisation, ask someone who can edit its purchase orders", { organisation: request.organisation }) }}</p>
                </div>
            </section>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" full :label="ctrans('Close')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
