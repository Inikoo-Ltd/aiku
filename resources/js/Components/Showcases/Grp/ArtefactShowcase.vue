<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { Link, router } from "@inertiajs/vue3"
import { notify } from "@kyvg/vue3-notification"
import ToggleSwitch from "primevue/toggleswitch"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { mixTargetLabel } from "@/Composables/packs"
import { useLocaleStore } from "@/Stores/locale"

interface ArtefactBatch {
    id: number
    job_order_route: { name: string, parameters: string[] }
    reference: string
    status_label: string
    artisan: string | null
    date: string | null
    quantity: number
    quantity_made: number
    quantity_received: number
    number_tasks: number
    number_tasks_done: number
}

interface ArtefactCostTotal {
    labour: number
    cost: number | null
    gaps: string[]
}

interface ArtefactShowcaseData {
    code: string
    name: string
    state_label: string
    is_in_development: boolean
    compliance_status: string
    compliance_label: string
    recommended_batch_size: number | null
    jobs_off_batch: { id: number, job_order_reference: string, quantity: number, batch_size: number, demand_skos: number | null, suggested_quantity: number | null, route: { name: string, parameters: object } }[]
    batch_pack: { packed_in: number, batch_in_skos: number, suggested_batch_size: number | null } | null
    update_route: { name: string, parameters: any }
    artefact_department: { slug: string, name: string } | null
    tags: string[]
    trade_unit: { id: number, code: string, name: string } | null
    product_developments?: { code: string, name: string, stage?: string | null, route: { name: string, parameters: Record<string, unknown> } }[]
    org_stock: {
        id: number
        code: string
        quantity_in_locations: number | string
        route: { name: string, parameters: any } | null
    } | null
    recent_batches: ArtefactBatch[]
    todo_batches: ArtefactBatch[]
    partners: { code: string, name: string, ordered: number, in_bay: number }[]
    cost: {
        currency_code: string
        materials: number
        number_materials: number
        paid_days: number
        with_pay: boolean
        steps: { name: string, target: number | null, paid: number | null, paid_quantity: number | null }[]
        as_paid: ArtefactCostTotal
        at_target: ArtefactCostTotal
        products: { code: string, shop: string, currency_code: string, price: number, margin: number | null }[]
    }
    manufacture_tasks: {
        id: number
        code: string
        name: string
        position: number
        units_per_artefact: number | string
        standard_rate: number | string | null
        mix_batch_kg?: number | string | null
    }[]
}

const props = defineProps<{
    data: ArtefactShowcaseData
}>()

const batchSections = [
    { key: "todo_batches", title: ctrans("To do"), empty: ctrans("Nothing on open job orders") },
    { key: "recent_batches", title: ctrans("Last batches produced"), empty: ctrans("No batches produced yet") },
] as const

const locale = useLocaleStore()
const unitCost = (amount: number | null) => amount === null ? "-" : locale.currencyFormatUnitCost(props.data.cost.currency_code, amount)
const targetOnlyGaps = computed(() => props.data.cost.at_target.gaps.filter((gap) => !props.data.cost.as_paid.gaps.includes(gap)))

const batchSize = ref<number | string>(props.data.recommended_batch_size ?? '')
const isSavingBatchSize = ref(false)
const onSaveBatchSize = async () => {
    if (!batchSize.value || Number(batchSize.value) < 1) return

    try {
        isSavingBatchSize.value = true
        await axios.patch(
            route(props.data.update_route.name, props.data.update_route.parameters),
            { recommended_batch_size: Number(batchSize.value) }
        )
        notify({ title: ctrans("Updated"), text: ctrans("Recommended batch size saved"), type: "success" })
        router.reload()
    } catch (error: any) {
        notify({ title: ctrans("Something went wrong"), text: error.message, type: "error" })
    } finally {
        isSavingBatchSize.value = false
    }
}

const isInDevelopment = ref(props.data.is_in_development)
const isSavingInDevelopment = ref(false)
const onToggleInDevelopment = async (value: boolean) => {
    try {
        isSavingInDevelopment.value = true
        await axios.patch(
            route(props.data.update_route.name, props.data.update_route.parameters),
            { is_in_development: value }
        )
        notify({ title: ctrans("Updated"), text: value ? ctrans("Hours on this product are now paid at the Development rate") : ctrans("Hours on this product are now paid in the normal bands"), type: "success" })
        router.reload()
    } catch (error: any) {
        isInDevelopment.value = !value
        notify({ title: ctrans("Something went wrong"), text: error.response?.data?.message ?? error.message, type: "error" })
    } finally {
        isSavingInDevelopment.value = false
    }
}
</script>

<template>
    <div class="p-4">
        <section class="bg-white rounded-lg shadow-sm border border-gray-200 p-6" aria-labelledby="artefact-showcase-title">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="artefact-showcase-title" class="text-lg font-semibold">{{ data.name }}</h2>
                    <p class="text-sm text-gray-500 mb-2" :aria-label="ctrans('Artefact code: :code', { code: data.code })">{{ data.code }}</p>
                </div>
            </div>
            <span
                class="inline-block text-xs px-2 py-1 rounded border mb-6"
                role="status"
                :aria-label="ctrans('Compliance status: :status', { status: data.compliance_label })"
                :class="{
                'bg-gray-100 text-gray-600 border-gray-200': data.compliance_status === 'not_configured',
                'bg-green-50 text-green-700 border-green-200': data.compliance_status === 'ok',
                'bg-amber-50 text-amber-700 border-amber-200': data.compliance_status === 'expiring',
                'bg-red-50 text-red-700 border-red-200': data.compliance_status === 'problem',
            }">{{ data.compliance_label }}</span>

            <div
                v-if="data.recommended_batch_size"
                class="mb-6 flex items-baseline gap-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3"
                role="group"
                aria-labelledby="artefact-recommended-batch-size-label">
                <span id="artefact-recommended-batch-size-label" class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Recommended batch size') }}</span>
                <span class="text-2xl font-semibold leading-none" aria-describedby="artefact-recommended-batch-size-label">{{ data.recommended_batch_size }}</span>
                <span v-if="data.batch_pack" class="text-xs text-gray-500">
                    {{ ctrans('is') }} {{ data.batch_pack.batch_in_skos }} {{ ctrans('SKOs of') }} {{ data.batch_pack.packed_in }}
                    <template v-if="data.batch_pack.suggested_batch_size">
                        &middot; {{ ctrans('whole SKOs at') }} {{ data.batch_pack.suggested_batch_size }}
                    </template>
                </span>
            </div>
            <div
                v-else
                class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3"
                role="alert"
                aria-labelledby="artefact-missing-batch-size-title"
                aria-describedby="artefact-missing-batch-size-description">
                <div id="artefact-missing-batch-size-title" class="text-sm font-semibold text-red-700">{{ ctrans('No recommended batch size') }}</div>
                <div id="artefact-missing-batch-size-description" class="text-xs text-red-600 mb-2">{{ ctrans('Set how many units are usually made in one go, so job orders can be prefilled.') }}</div>
                <div class="flex items-center gap-2">
                    <input
                        v-model="batchSize"
                        type="number"
                        min="1"
                        name="recommended_batch_size"
                        class="w-32 rounded border border-red-200 px-2 py-1 text-sm"
                        :placeholder="ctrans('Units')"
                        :aria-label="ctrans('Recommended batch size in units')"
                        aria-describedby="artefact-missing-batch-size-description"
                        aria-required="true"
                        @keyup.enter="onSaveBatchSize" />
                    <Button
                        type="save"
                        :label="ctrans('Save')"
                        :aria-label="ctrans('Save recommended batch size')"
                        :aria-busy="isSavingBatchSize"
                        :loading="isSavingBatchSize"
                        :disabled="!batchSize"
                        @click="onSaveBatchSize" />
                </div>
            </div>

            <div v-if="data.jobs_off_batch.length" class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3" role="alert">
                <div class="text-sm font-semibold text-amber-700">{{ ctrans('Open jobs raised with a different batch size') }}</div>
                <div class="text-xs text-amber-700 mb-2">{{ ctrans('They keep the quantity they were raised with. Nothing is made yet, so it can still be changed on the job order.') }}</div>
                <ul class="text-sm">
                    <li v-for="job in data.jobs_off_batch" :key="job.id">
                        <Link :href="route(job.route.name, job.route.parameters)" class="primaryLink">{{ job.job_order_reference }}</Link>
                        <span class="tabular-nums ml-2">× {{ job.quantity }}</span>
                        <span v-if="job.suggested_quantity" class="tabular-nums text-amber-700 ml-2">&rarr; {{ job.suggested_quantity }}</span>
                    </li>
                </ul>
            </div>

            <dl class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4" :aria-label="ctrans('Artefact details')">
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('State') }}</dt>
                    <dd class="text-sm">{{ data.state_label }}</dd>
                </div>
                <div>
                    <dt id="artefact-in-development-label" class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('In development') }}</dt>
                    <dd class="flex items-center gap-2 text-sm">
                        <ToggleSwitch v-model="isInDevelopment" :disabled="isSavingInDevelopment" aria-labelledby="artefact-in-development-label" @update:modelValue="onToggleInDevelopment" />
                        <span class="text-xs text-gray-500">{{ isInDevelopment ? ctrans('Being tested: hours paid at the Development rate, no target') : ctrans('Normal pay bands against the target') }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Family') }}</dt>
                    <dd class="text-sm">{{ data.artefact_department?.name || '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Tags') }}</dt>
                    <dd class="text-sm">
                        <ul v-if="data.tags?.length" class="flex flex-wrap gap-1" :aria-label="ctrans('Tags')">
                            <li v-for="tag in data.tags" :key="tag" class="px-1.5 py-0.5 rounded bg-gray-100 text-xs">#{{ tag }}</li>
                        </ul>
                        <span v-else>-</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Trade unit') }}</dt>
                    <dd class="text-sm">{{ data.trade_unit ? `${data.trade_unit.code} - ${data.trade_unit.name}` : '-' }}</dd>
                </div>
                <div v-if="data.product_developments?.length">
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Product development') }}</dt>
                    <dd class="flex flex-wrap gap-x-3 gap-y-1 text-sm">
                        <Link
                            v-for="development in data.product_developments"
                            :key="development.code"
                            :href="route(development.route.name, development.route.parameters)"
                            class="primaryLink"
                            :aria-label="ctrans('Open product development :code', { code: development.code })">
                            {{ development.code }} <span class="text-gray-500">{{ development.name }}</span><span v-if="development.stage" class="text-gray-500"> · {{ ctrans("stage :stage", { stage: development.stage }) }}</span>
                        </Link>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Stock (SKU)') }}</dt>
                    <dd class="text-sm">
                        <Link
                            v-if="data.org_stock?.route"
                            :href="route(data.org_stock.route.name, data.org_stock.route.parameters)"
                            class="primaryLink"
                            :aria-label="ctrans('Open stock :code in the warehouse', { code: data.org_stock.code })">
                            {{ data.org_stock.code }}
                        </Link>
                        <span v-else>{{ data.org_stock ? data.org_stock.code : '-' }}</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans('Quantity in locations') }}</dt>
                    <dd class="text-sm">{{ data.org_stock ? data.org_stock.quantity_in_locations : '-' }}</dd>
                </div>
            </dl>

            <section class="mt-8" aria-labelledby="artefact-cost-title">
                <h3 id="artefact-cost-title" class="text-sm font-semibold mb-3">{{ ctrans('Cost to make one unit') }}</h3>
                <table class="w-full max-w-2xl text-sm" aria-labelledby="artefact-cost-title">
                    <thead class="whitespace-nowrap">
                        <tr class="text-left text-xs text-gray-500 uppercase tracking-wide">
                            <th scope="col" class="pb-2"></th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('As paid, last :days days', { days: data.cost.paid_days }) }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('At target') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-t border-gray-100">
                            <td class="py-2">{{ ctrans('Materials') }} <span class="text-xs text-gray-500">({{ data.cost.number_materials }})</span></td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.materials) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.materials) }}</td>
                        </tr>
                        <tr v-for="step in data.cost.steps" :key="step.name" class="border-t border-gray-100">
                            <td class="py-2 pl-4 text-gray-600">
                                {{ step.name }}
                                <span v-if="step.paid !== null" class="text-xs text-gray-400">{{ ctrans(':quantity recorded', { quantity: locale.number(Math.round(step.paid_quantity ?? 0)) }) }}</span>
                            </td>
                            <td class="py-2 text-right tabular-nums text-gray-600">
                                <template v-if="data.cost.with_pay">
                                    {{ unitCost(step.paid ?? step.target) }}
                                    <span v-if="step.paid === null && step.target !== null" class="text-xs text-gray-400">{{ ctrans('target') }}</span>
                                </template>
                            </td>
                            <td class="py-2 text-right tabular-nums text-gray-600">{{ unitCost(step.target) }}</td>
                        </tr>
                        <tr v-if="data.cost.steps.length" class="border-t border-gray-100">
                            <td class="py-2">{{ ctrans('Labour') }}</td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.as_paid.labour) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.at_target.labour) }}</td>
                        </tr>
                        <tr class="border-t border-gray-300 font-semibold">
                            <td class="py-2">{{ ctrans('Cost to make') }}</td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.as_paid.cost) }}</td>
                            <td class="py-2 text-right tabular-nums">{{ unitCost(data.cost.at_target.cost) }}</td>
                        </tr>
                    </tbody>
                </table>
                <ul v-if="data.cost.as_paid.gaps.length" class="mt-3 max-w-2xl rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                    <li class="font-medium">{{ ctrans('This product cannot be costed yet') }}</li>
                    <li v-for="gap in data.cost.as_paid.gaps" :key="gap">{{ gap }}</li>
                </ul>
                <p v-for="gap in targetOnlyGaps" :key="gap" class="mt-2 max-w-2xl text-xs text-gray-500">{{ ctrans('At target') }}: {{ gap }}</p>
                <p class="mt-2 max-w-2xl text-xs text-gray-500">{{ ctrans('As paid is real data: what the tablets recorded as paid on this product in the last :days days, divided by the quantity recorded. At target is what it would cost with every step at its target speed.', { days: data.cost.paid_days }) }}</p>
                <p class="mt-1 max-w-2xl text-xs text-gray-500">{{ ctrans('Before overheads. Margin is on the list price.') }}</p>
                <table v-if="data.cost.products.length" class="mt-4 w-full max-w-2xl text-sm" :aria-label="ctrans('Sold as')">
                    <thead class="whitespace-nowrap">
                        <tr class="text-left text-xs text-gray-500 uppercase tracking-wide">
                            <th scope="col" class="pb-2">{{ ctrans('Sold as') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Shop') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Price per unit') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Profit margin') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="product in data.cost.products" :key="`${product.shop}-${product.code}`" class="border-t border-gray-100">
                            <td class="py-2 whitespace-nowrap">{{ product.code }}</td>
                            <td class="py-2">{{ product.shop }}</td>
                            <td class="py-2 text-right tabular-nums">{{ locale.currencyFormatUnitCost(product.currency_code, product.price) }}</td>
                            <td class="py-2 text-right tabular-nums" :class="product.margin !== null && product.margin < 0 ? 'text-red-600' : ''">
                                {{ product.margin === null ? '-' : `${(product.margin * 100).toFixed(1)}%` }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section v-if="data.partners.length" class="mt-8" aria-labelledby="artefact-partners-title">
                <h3 id="artefact-partners-title" class="text-sm font-semibold mb-3">{{ ctrans('Partners') }}</h3>
                <table class="w-full text-sm" aria-labelledby="artefact-partners-title">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 uppercase tracking-wide">
                            <th scope="col" class="pb-2">{{ ctrans('Partner') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Ordered (SKOs)') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('In goods out bay (SKOs)') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="partner in data.partners" :key="partner.code" class="border-t border-gray-100">
                            <td class="py-2">{{ partner.name }}</td>
                            <td class="py-2 text-right tabular-nums">{{ partner.ordered }}</td>
                            <td class="py-2 text-right tabular-nums">{{ partner.in_bay }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section v-for="section in batchSections" :key="section.key" class="mt-8" :aria-labelledby="`artefact-${section.key}-title`">
                <h3 :id="`artefact-${section.key}-title`" class="text-sm font-semibold mb-3">{{ section.title }}</h3>
                <table v-if="data[section.key].length" class="w-full text-sm" :aria-labelledby="`artefact-${section.key}-title`">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 uppercase tracking-wide">
                            <th scope="col" class="pb-2">{{ ctrans('Job order') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Artisan') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('State') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Date') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Tasks done') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Batch') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Made') }}</th>
                            <th scope="col" class="pb-2 text-right">{{ ctrans('Received') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="batch in data[section.key]" :key="batch.id" class="border-t border-gray-100">
                            <td class="py-2"><Link :href="route(batch.job_order_route.name, batch.job_order_route.parameters)" class="primaryLink">{{ batch.reference }}</Link></td>
                            <td class="py-2">{{ batch.artisan ?? '-' }}</td>
                            <td class="py-2">{{ batch.status_label }}</td>
                            <td class="py-2">{{ useFormatTime(batch.date) }}</td>
                            <td class="py-2 tabular-nums">{{ batch.number_tasks_done }} / {{ batch.number_tasks }}</td>
                            <td class="py-2 text-right tabular-nums">{{ batch.quantity }}</td>
                            <td class="py-2 text-right tabular-nums">{{ batch.quantity_made }}</td>
                            <td class="py-2 text-right tabular-nums">{{ batch.quantity_received }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-gray-500">{{ section.empty }}</p>
            </section>

            <section class="mt-8" v-if="data.manufacture_tasks.length" aria-labelledby="artefact-recipe-steps-title">
                <h3 id="artefact-recipe-steps-title" class="text-sm font-semibold mb-3">{{ ctrans('Recipe steps') }}</h3>
                <table class="w-full text-sm" aria-labelledby="artefact-recipe-steps-title">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 uppercase tracking-wide">
                            <th scope="col" class="pb-2">{{ ctrans('Position') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Task') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Units per artefact') }}</th>
                            <th scope="col" class="pb-2">{{ ctrans('Target per hour') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="task in data.manufacture_tasks" :key="task.id" class="border-t border-gray-100">
                            <td class="py-2">{{ task.position }}</td>
                            <td class="py-2">{{ task.code }} - {{ task.name }}</td>
                            <td class="py-2">{{ task.units_per_artefact }}</td>
                            <td class="py-2">{{ task.standard_rate === null ? '-' : (task.mix_batch_kg ? mixTargetLabel(task.standard_rate, task.mix_batch_kg) : Number(task.standard_rate)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </section>
    </div>
</template>
