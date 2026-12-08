<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 27 Aug 2026 Malaga, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import Modal from "@/Components/Utils/Modal.vue"
import { computed, ref, watch } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle } from "@fas"

library.add(faExclamationTriangle)

const locale = useLocaleStore()

interface ProposalLine {
    org_stock_id: number
    code: string
    name: string
    quantity: number
    price_per_sko: number
    cost: number
    reason: string
    selected?: boolean
}

const props = defineProps<{
    orgPartnerId: number
    currency: string
    bucket?: string | null
    rank?: string | null
    scopeLabel?: string | null
}>()

const model = defineModel()

const budget = ref<number | null>(1000)
const instruction = ref("")
const isGenerating = ref(false)
const isCommitting = ref(false)
const proposal = ref<ProposalLine[] | null>(null)

watch(model, (open) => {
    if (open && props.bucket) {
        proposal.value = null
        generate()
    }
})

const closeModal = () => {
    model.value = false
    proposal.value = null
}

const selectedLines = computed(() => (proposal.value ?? []).filter((line) => line.selected && line.quantity > 0))

const selectedTotal = computed(() =>
    Math.round(selectedLines.value.reduce((sum, line) => sum + line.quantity * line.price_per_sko, 0) * 100) / 100
)

const budgetLeft = ref<number | null>(null)
const exceedsOrderBudget = computed(() => budgetLeft.value !== null && selectedTotal.value > budgetLeft.value)
const overBudget = computed(() => budget.value !== null && selectedTotal.value > budget.value)

async function generate() {
    if (!budget.value) return
    isGenerating.value = true

    try {
        const response = await axios.post(
            route("grp.org.procurement.org_partners.show.shopping_list.suggest", [
                route().params["organisation"],
                props.orgPartnerId,
            ]),
            { budget: budget.value, instruction: instruction.value.trim() || null, bucket: props.bucket ?? null, rank: props.rank ?? null }
        )
        budgetLeft.value = response.data.budget_left ?? null
        proposal.value = (response.data.lines ?? []).map((line: ProposalLine) => ({ ...line, selected: true }))
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error?.response?.data?.message || ctrans("Could not generate a proposal"),
            type: "error",
        })
    } finally {
        isGenerating.value = false
    }
}

async function commit() {
    if (!selectedLines.value.length) return
    isCommitting.value = true

    try {
        await axios.post(
            route("grp.org.procurement.org_partners.show.shopping_list.bulk_store", [
                route().params["organisation"],
                props.orgPartnerId,
            ]),
            {
                lines: selectedLines.value.map((line) => ({
                    org_stock_id: line.org_stock_id,
                    quantity: line.quantity,
                    notes: line.reason || null,
                })),
            }
        )
        notify({
            title: ctrans("Success"),
            text: `${selectedLines.value.length} ${ctrans("lines added to the ongoing PO")}`,
            type: "success",
        })
        closeModal()
        router.visit(
            route("grp.org.procurement.org_partners.show.shopping_list.index", [
                route().params["organisation"],
                props.orgPartnerId,
            ])
        )
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error?.response?.data?.message || ctrans("Could not add the items"),
            type: "error",
        })
    } finally {
        isCommitting.value = false
    }
}
</script>

<template>
    <Modal :isOpen="model" @onClose="closeModal" :closeButton="true" width="w-full max-w-2xl md:max-w-4xl">
        <div class="flex flex-col h-[600px] px-4">
            <div class="flex justify-center py-2 text-gray-600 font-medium mb-3">
                <h2>{{ ctrans("Auto-fill the ongoing PO") }}</h2>
            </div>
            <div v-if="scopeLabel" class="mb-2 text-center text-sm text-gray-500">
                {{ ctrans("Limited to") }}: <span class="font-medium text-gray-700">{{ scopeLabel }}</span>
            </div>

            <div class="flex items-end gap-3">
                <div>
                    <label class="text-sm text-gray-500">{{ ctrans("Budget") }} ({{ currency }}) <span class="text-red-500">*</span></label>
                    <input v-model.number="budget" type="number" min="1" step="1" class="block w-32 rounded border-gray-300" />
                </div>
                <div class="flex-1">
                    <label class="text-sm text-gray-500">{{ ctrans("Instructions (optional)") }}</label>
                    <input
                        v-model="instruction"
                        type="text"
                        :placeholder="ctrans('e.g. prioritise atomisers, skip anything we hold over 8 weeks of')"
                        class="block w-full rounded border-gray-300"
                        @keyup.enter="generate"
                    />
                </div>
                <Button
                    type="create"
                    :label="isGenerating ? ctrans('Generating…') : proposal ? ctrans('Regenerate') : ctrans('Generate proposal')"
                    :loading="isGenerating"
                    :disabled="!budget"
                    @click="generate"
                />
            </div>

            <div v-if="isGenerating" class="mt-8 text-center text-gray-500">
                {{ ctrans("Analysing your usage and partner stock…") }}
            </div>

            <template v-else-if="proposal">
                <div v-if="!proposal.length" class="mt-8 text-center text-gray-500">
                    {{ ctrans("Nothing to suggest: no usage history for stocks this partner can supply") }}
                </div>

                <template v-else>
                    <div class="mt-4 flex-1 overflow-y-auto">
                        <table class="w-full text-xs">
                            <thead class="sticky top-0 bg-white">
                                <tr class="border-b border-gray-200 text-left text-gray-500">
                                    <th class="py-1"></th>
                                    <th class="py-1">{{ ctrans("Stock") }}</th>
                                    <th class="py-1">{{ ctrans("Reason") }}</th>
                                    <th class="py-1 text-right">{{ ctrans("SKOs") }}</th>
                                    <th class="py-1 text-right">{{ ctrans("Amount") }} ({{ currency }})</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="line in proposal" :key="line.org_stock_id" class="border-b border-gray-100" :class="line.selected ? '' : 'opacity-40'">
                                    <td class="py-1"><input v-model="line.selected" type="checkbox" /></td>
                                    <td class="py-1"><span class="font-medium">{{ line.code }}</span> <span class="text-gray-500">{{ line.name }}</span></td>
                                    <td class="py-1 text-gray-500 italic">{{ line.reason }}</td>
                                    <td class="py-1 text-right">
                                        <input v-model.number="line.quantity" type="number" min="1" step="1" class="w-16 rounded border-gray-300 text-right text-xs py-0.5" />
                                    </td>
                                    <td class="py-1 text-right tabular-nums" :title="`${locale.currencyFormat(currency, line.price_per_sko)} / SKO`">
                                        {{ locale.currencyFormat(currency, Math.round(line.quantity * line.price_per_sko * 100) / 100) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between border-t border-gray-200 bg-white py-3">
                        <div :class="overBudget ? 'text-red-600 font-medium' : 'text-gray-600'">
                            {{ ctrans("Total") }}: {{ locale.currencyFormat(currency, selectedTotal) }}
                            <span class="text-gray-400">/ {{ locale.currencyFormat(currency, budget ?? 0) }}</span>
                            <span v-if="overBudget"> — {{ ctrans("over budget") }}</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <span v-if="exceedsOrderBudget" class="flex items-center gap-1.5 text-sm font-medium text-red-600">
                                <FontAwesomeIcon icon="fas fa-exclamation-triangle" fixed-width aria-hidden="true" />
                                {{ ctrans("Warning: budget exceeded") }}
                            </span>
                            <Button
                                type="save"
                                :label="`${ctrans('Add')} ${selectedLines.length} ${ctrans('lines to the ongoing PO')}`"
                                :loading="isCommitting"
                                :disabled="!selectedLines.length"
                                @click="commit"
                            />
                        </div>
                    </div>
                </template>
            </template>
        </div>
    </Modal>
</template>
