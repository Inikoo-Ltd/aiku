<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 31 Aug 2026 Malaga, Spain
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
    org_supplier_product_id: number
    code: string
    name: string
    quantity: number
    cost_per_unit: number
    cost: number
    cartons: number | null
    minimum_carton_order: number | null
    reason: string
    selected?: boolean
}

const props = defineProps<{
    orgSupplierSlug: string
    currency: string
    bucket?: string | null
    rank?: string | null
    scopeLabel?: string | null
}>()

const model = defineModel()

const budget = ref<number | null>(1000)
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
    Math.round(selectedLines.value.reduce((sum, line) => sum + line.quantity * line.cost_per_unit, 0) * 100) / 100
)

const budgetLeft = ref<number | null>(null)
const exceedsOrderBudget = computed(() => budgetLeft.value !== null && selectedTotal.value > budgetLeft.value)
const overBudget = computed(() => budget.value !== null && selectedTotal.value > budget.value)

const belowMoq = (line: ProposalLine) =>
    line.minimum_carton_order !== null && line.cartons !== null && line.cartons < line.minimum_carton_order

async function generate() {
    if (!budget.value) return
    isGenerating.value = true

    try {
        const response = await axios.post(
            route("grp.org.procurement.org_suppliers.show.shopping.suggest", [
                route().params["organisation"],
                props.orgSupplierSlug,
            ]),
            { budget: budget.value, bucket: props.bucket ?? null, rank: props.rank ?? null }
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
            route("grp.org.procurement.shopping_list.bulk_store", [route().params["organisation"]]),
            {
                lines: selectedLines.value.map((line) => ({
                    org_supplier_product_id: line.org_supplier_product_id,
                    quantity_units: line.quantity,
                    notes: line.reason || null,
                })),
            }
        )
        notify({
            title: ctrans("Success"),
            text: `${selectedLines.value.length} ${ctrans("items added to the shopping list")}`,
            type: "success",
        })
        closeModal()
        router.reload()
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
        <div class="flex h-[600px] flex-col px-4">
            <div class="mb-3 flex justify-center py-2 font-medium text-gray-600">
                <h2>{{ ctrans("Auto-fill shopping list") }}</h2>
            </div>
            <div v-if="scopeLabel" class="mb-2 text-center text-sm text-gray-500">
                {{ ctrans("Limited to") }}: <span class="font-medium text-gray-700">{{ scopeLabel }}</span>
            </div>

            <div class="flex items-end gap-3">
                <div>
                    <label class="text-sm text-gray-500">{{ ctrans("Budget") }} ({{ currency }}) <span class="text-red-500">*</span></label>
                    <input v-model.number="budget" type="number" min="1" step="1" class="block w-32 rounded border-gray-300" />
                </div>
                <div class="flex-1 text-xs text-gray-500">
                    {{ ctrans("Quantities are the forecaster's recommended order, rounded up to whole cartons, tightest cover first.") }}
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
                {{ ctrans("Working out what we need from this supplier…") }}
            </div>

            <template v-else-if="proposal">
                <div v-if="!proposal.length" class="mt-8 text-center text-gray-500">
                    {{ ctrans("Nothing to suggest: no usage history for the products this supplier sells us") }}
                </div>

                <template v-else>
                    <div class="mt-4 flex-1 overflow-y-auto">
                        <table class="w-full text-xs">
                            <thead class="sticky top-0 bg-white">
                                <tr class="border-b border-gray-200 text-left text-gray-500">
                                    <th class="py-1"></th>
                                    <th class="py-1">{{ ctrans("Product") }}</th>
                                    <th class="py-1">{{ ctrans("Reason") }}</th>
                                    <th class="py-1 text-right">{{ ctrans("Units") }}</th>
                                    <th class="py-1 text-right">{{ ctrans("Cartons") }}</th>
                                    <th class="py-1 text-right">{{ ctrans("Amount") }} ({{ currency }})</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="line in proposal" :key="line.org_supplier_product_id" class="border-b border-gray-100" :class="line.selected ? '' : 'opacity-40'">
                                    <td class="py-1"><input v-model="line.selected" type="checkbox" /></td>
                                    <td class="py-1"><span class="font-medium">{{ line.code }}</span> <span class="text-gray-500">{{ line.name }}</span></td>
                                    <td class="py-1 italic text-gray-500">{{ line.reason }}</td>
                                    <td class="py-1 text-right">
                                        <input v-model.number="line.quantity" type="number" min="1" step="1" class="w-16 rounded border-gray-300 py-0.5 text-right text-xs" />
                                    </td>
                                    <td class="py-1 text-right tabular-nums" :class="belowMoq(line) ? 'text-amber-600' : 'text-gray-500'">
                                        <template v-if="line.cartons !== null">
                                            {{ line.cartons }}
                                            <span v-if="line.minimum_carton_order" class="text-gray-400">/ {{ line.minimum_carton_order }} {{ ctrans("min") }}</span>
                                        </template>
                                        <template v-else>—</template>
                                    </td>
                                    <td class="py-1 text-right tabular-nums" :title="`${locale.currencyFormat(currency, line.cost_per_unit)} / ${ctrans('unit')}`">
                                        {{ locale.currencyFormat(currency, Math.round(line.quantity * line.cost_per_unit * 100) / 100) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex items-center justify-between border-t border-gray-200 bg-white py-3">
                        <div :class="overBudget ? 'font-medium text-red-600' : 'text-gray-600'">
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
                                :label="`${ctrans('Add')} ${selectedLines.length} ${ctrans('items to shopping list')}`"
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
