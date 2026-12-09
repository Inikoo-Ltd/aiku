<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, reactive, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import DatePicker from "primevue/datepicker"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import InputText from "primevue/inputtext"
import Select from "primevue/select"
import Textarea from "primevue/textarea"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Image from "@common/Components/Image.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import type { Image as ImageProxy } from "@/types/Image"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarCheck, faInfoCircle, faSave, faPaperPlane, faHistory, faUserEdit, faClipboard } from "@fal"

library.add(faCalendarCheck, faInfoCircle, faSave, faPaperPlane, faHistory, faUserEdit, faClipboard)

type Decision = "accepted" | "amended" | "deferred" | "declined"
type ReviewDecision = "reviewed" | "deferred"

interface Answer {
	decision: Decision
	decision_label: string
	units: number
	order_from: string | null
	order_to: string | null
	supplier_feedback: string | null
	internal_note: string | null
	estimate_units: number
}

interface Assumptions {
	lead_days: number
	lead_is_default: boolean
	daily_usage_skos: number | null
	held_skos: number
	packed_in: number
	shares: number
	forecast_source: string | null
	forecast_at: string | null
	out_of_season: boolean
}

interface Line {
	supplier_product_id: number
	code: string | null
	name: string | null
	image: ImageProxy | null
	cost: number
	units_per_carton: number | null
	estimate: {
		status: "estimate" | "no_order"
		reason: string | null
		flags: string[]
		order_on: string | null
		order_from: string | null
		order_to: string | null
		units_low: number
		units: number
		units_high: number
		assumptions: Assumptions
	} | null
	answer: Answer | null
	published: Answer | null
	ordered: { units: number; remaining: number; orders: { id: number; reference: string; units: number }[] } | null
}

interface VersionHeader {
	number: number
	state: string
	decision: ReviewDecision
	supplier_message: string | null
	internal_note: string | null
	next_review_on: string | null
	published_at: string | null
	published_by: string | null
	updated_at: string | null
}

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	orgSupplier: { name: string; organisation: string; currency: string | null }
	data: {
		review: { state: string; state_label: string; requested_at: string | null; respond_by: string | null; request_note: string | null; requested_by: string | null }
		buyer: string | null
		draft: VersionHeader | null
		published: VersionHeader | null
		versions: { number: number; state: string; state_label: string; decision_label: string; published_at: string | null; published_by: string | null; lines: number; changed: number; planned_units: number; estimate_units: number }[]
		method: { horizon_days: number; band: string; band_z: number; stale_after_days: number }
		lines: Line[]
	}
	canEdit: boolean
	saveRoute: routeType
	editBuyerRoute: routeType
}>()

const locale = useLocaleStore()

const day = (date: string | null) => (date ? useFormatTime(date, { formatTime: "dd MMM yyyy" }) : "—")

const dateSpan = (from: string | null, to: string | null) => (!from ? "—" : !to || from === to ? day(from) : `${day(from)} – ${day(to)}`)

const toDate = (value: string | null) => (value ? new Date(`${value}T00:00:00`) : null)

const isoDay = (date: Date | null) => (date ? `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}` : null)

const money = (amount: number) => (props.orgSupplier.currency ? String(locale.currencyFormat(props.orgSupplier.currency, amount)) : locale.number(amount))

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"
const fullWidthInput = { pcInputText: { root: { class: "!w-full" } } }

const decisionOptions = computed(() => [
	{ value: "accepted", label: ctrans("Accept estimate"), description: ctrans("We agree with the system estimate: the supplier sees its most likely quantity and order window as our planning indication.") },
	{ value: "amended", label: ctrans("Amend"), description: ctrans("We expect a different quantity or order window: enter your own, the supplier sees yours with the estimate kept beside it for audit.") },
	{ value: "deferred", label: ctrans("Defer"), description: ctrans("Too early to say: nothing is planned for this product yet. Tell the supplier why; you can answer it in a later version.") },
	{ value: "declined", label: ctrans("Decline"), description: ctrans("We do not plan to order this product: the supplier should not buy materials for it. Tell the supplier why.") },
])

const decisionDescription = (value: Decision) => decisionOptions.value.find((option) => option.value === value)?.description ?? ""

const reviewDecisionOptions = computed(() => [
	{ value: "reviewed" as ReviewDecision, label: ctrans("Reviewed"), icon: "fal fa-calendar-check", help: ctrans("The answers per product below become our planning indication for the supplier.") },
	{ value: "deferred" as ReviewDecision, label: ctrans("Defer the whole review"), help: ctrans("We cannot review the plan now: the supplier keeps seeing the system estimate with your message and the next review date. The message is required.") },
])

const flagLabels = computed<Record<string, string>>(() => ({
	little_history: ctrans("Little sales history: estimated from similar products"),
	irregular_sales: ctrans("Irregular sales"),
	stale_forecast: ctrans("Forecast not recent"),
	lead_time_estimated: ctrans("Lead time estimated"),
	no_carton_size: ctrans("Carton size missing"),
}))

const current = props.data.draft ?? props.data.published

const header = reactive({
	decision: (current?.decision ?? "reviewed") as ReviewDecision,
	supplier_message: current?.supplier_message ?? "",
	internal_note: current?.internal_note ?? "",
	next_review_on: toDate(current?.next_review_on ?? null),
})

const answers = reactive(
	Object.fromEntries(
		props.data.lines.map((line) => [
			line.supplier_product_id,
			{
				decision: (line.answer?.decision ?? "accepted") as Decision,
				units: line.answer ? line.answer.units : line.estimate?.units ?? 0,
				order_from: toDate(line.answer?.order_from ?? line.estimate?.order_from ?? null),
				order_to: toDate(line.answer?.order_to ?? line.estimate?.order_to ?? null),
				supplier_feedback: line.answer?.supplier_feedback ?? "",
				internal_note: line.answer?.internal_note ?? "",
			},
		]),
	) as Record<number, { decision: Decision; units: number | null; order_from: Date | null; order_to: Date | null; supplier_feedback: string; internal_note: string }>,
)

const plannedUnits = (line: Line) => {
	const answer = answers[line.supplier_product_id]
	if (answer.decision === "accepted") {
		return line.estimate?.units ?? 0
	}

	return answer.decision === "amended" ? answer.units ?? 0 : 0
}

const totals = computed(() => ({
	estimate: props.data.lines.reduce((sum, line) => sum + (line.estimate?.status === "estimate" ? line.estimate.units * line.cost : 0), 0),
	planned: props.data.lines.reduce((sum, line) => sum + plannedUnits(line) * line.cost, 0),
}))

const assumptionLine = (assumptions: Assumptions) =>
	[
		ctrans("lead time :days days:estimated", { days: String(assumptions.lead_days), estimated: assumptions.lead_is_default ? ` (${ctrans("estimated")})` : "" }),
		assumptions.daily_usage_skos !== null ? ctrans("sells :usage SKOs a day", { usage: locale.number(assumptions.daily_usage_skos) }) : null,
		ctrans("holds and expects :held SKOs", { held: locale.number(assumptions.held_skos) }),
		assumptions.packed_in > 1 ? ctrans(":units units per SKO", { units: String(assumptions.packed_in) }) : null,
		assumptions.shares > 1 ? ctrans("shared with :count suppliers", { count: String(assumptions.shares) }) : null,
		assumptions.forecast_source ? ctrans("forecast :source of :date", { source: assumptions.forecast_source, date: day(assumptions.forecast_at) }) : null,
	]
		.filter(Boolean)
		.join(" · ")

const isSaving = ref<"draft" | "publish" | null>(null)
const errors = ref<Record<string, string>>({})
const savedMessage = ref<string | null>(null)

const lineError = (line: Line, field: string) => errors.value[`lines.${line.supplier_product_id}.${field}`]

function save(publish: boolean) {
	isSaving.value = publish ? "publish" : "draft"
	errors.value = {}
	savedMessage.value = null
	router.post(
		route(props.saveRoute.name, props.saveRoute.parameters),
		{
			decision: header.decision,
			supplier_message: header.supplier_message || null,
			internal_note: header.internal_note || null,
			next_review_on: isoDay(header.next_review_on),
			publish,
			lines: props.data.lines.map((line) => {
				const answer = answers[line.supplier_product_id]

				return {
					supplier_product_id: line.supplier_product_id,
					decision: answer.decision,
					units: answer.decision === "amended" ? answer.units ?? 0 : null,
					order_from: answer.decision === "amended" ? isoDay(answer.order_from) : null,
					order_to: answer.decision === "amended" ? isoDay(answer.order_to) : null,
					supplier_feedback: answer.supplier_feedback || null,
					internal_note: answer.internal_note || null,
				}
			}),
		},
		{
			preserveScroll: true,
			onSuccess: () => (savedMessage.value = publish ? ctrans("Published. The supplier sees it on its page.") : ctrans("Draft saved. The supplier does not see it until you publish.")),
			onError: (formErrors) => (errors.value = formErrors as Record<string, string>),
			onFinish: () => (isSaving.value = null),
		},
	)
}

const firstError = computed(() => Object.values(errors.value)[0] ?? null)
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<div class="space-y-4 p-4">
		<div class="grid gap-4 lg:grid-cols-3">
			<div class="space-y-2 rounded-lg border border-gray-200 bg-white p-4 text-sm lg:col-span-2">
				<div class="flex flex-wrap items-center gap-2">
					<span class="font-semibold text-gray-900">{{ orgSupplier.name }}</span>
					<span class="text-gray-400">·</span>
					<span class="text-gray-600">{{ orgSupplier.organisation }}</span>
					<span class="rounded-full border px-2 py-0.5 text-xs" :class="data.review.state === 'awaiting_review' ? 'border-amber-200 bg-amber-50 text-amber-800' : data.review.state === 'reviewed' ? 'border-green-200 bg-green-50 text-green-700' : 'border-gray-200 bg-gray-50 text-gray-600'">{{ data.review.state_label }}</span>
				</div>
				<p v-if="data.review.requested_at" class="text-xs text-gray-600">
					{{ ctrans("Asked on :date", { date: day(data.review.requested_at) }) }}<template v-if="data.review.requested_by"> {{ ctrans("by :name", { name: data.review.requested_by }) }}</template><template v-if="data.review.respond_by"> · {{ ctrans("answer wanted by :date", { date: day(data.review.respond_by) }) }}</template>
				</p>
				<p v-if="data.review.request_note" class="rounded border border-gray-100 bg-gray-50 px-3 py-2 text-xs text-gray-700">{{ data.review.request_note }}</p>
				<p class="flex flex-wrap items-center gap-2 text-xs text-gray-600">
					{{ ctrans("Buyer: :name", { name: data.buyer ?? ctrans("not set, requests go to the procurement supervisors") }) }}
					<Link :href="route(editBuyerRoute.name, editBuyerRoute.parameters) + '?section=buyer'" class="text-[var(--app-accent)] hover:underline">{{ ctrans("Change") }}</Link>
				</p>
				<p v-if="data.published" class="text-xs text-gray-600">
					{{ ctrans("Published version :number on :date by :name", { number: String(data.published.number), date: day(data.published.published_at), name: data.published.published_by ?? "" }) }}
				</p>
				<p v-if="data.draft" class="text-xs text-amber-700">{{ ctrans("Draft version :number, not published yet: the supplier still sees the last published one.", { number: String(data.draft.number) }) }}</p>
			</div>

			<div class="space-y-2 rounded-lg border border-gray-200 bg-white p-4 text-xs text-gray-600">
				<p class="flex items-center gap-2 text-sm font-medium text-gray-800">
					<FontAwesomeIcon icon="fal fa-info-circle" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
					{{ ctrans("How the estimate is worked out") }}
				</p>
				<p>{{ ctrans("For each SKO the supplier's products feed: the stock we hold plus what is coming lasts held ÷ daily usage days. We expect to order the lead time before it runs out, enough for the next :days days plus the lead time, less what we hold, rounded up to whole cartons and the minimum carton order.", { days: String(data.method.horizon_days) }) }}</p>
				<p>{{ ctrans("The window and range use the :band band of the sales forecast. A SKO bought from several suppliers gives each an even share. A forecast older than :stale days is flagged.", { band: data.method.band, stale: String(data.method.stale_after_days) }) }}</p>
				<p>{{ ctrans("Purchase orders placed after you publish are taken off the reviewed quantity, so they are not counted twice. Publishing never creates a purchase order.") }}</p>
			</div>
		</div>

		<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
					<tr>
						<th class="px-3 py-2">{{ ctrans("Product") }}</th>
						<th class="px-3 py-2">{{ ctrans("System estimate") }}</th>
						<th class="px-3 py-2">{{ ctrans("Your answer") }}</th>
						<th class="px-3 py-2 text-right">{{ ctrans("Units") }}</th>
						<th class="px-3 py-2">{{ ctrans("Order window") }}</th>
						<th class="px-3 py-2">{{ ctrans("For the supplier") }}</th>
						<th class="px-3 py-2">{{ ctrans("Internal note") }}</th>
						<th class="px-3 py-2">{{ ctrans("Published / ordered") }}</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100 align-top">
					<tr v-if="!data.lines.length">
						<td colspan="8" class="px-3 py-10 text-center text-gray-500">{{ ctrans("We do not expect to order from this supplier in the next :days days.", { days: String(data.method.horizon_days) }) }}</td>
					</tr>
					<tr v-for="line in data.lines" :key="line.supplier_product_id">
						<td class="px-3 py-2">
							<div class="flex min-w-[13rem] items-start gap-2">
								<div class="h-10 w-10 shrink-0 overflow-hidden rounded border border-gray-100 bg-gray-50">
									<Image v-if="line.image" :src="line.image" class="h-full w-full object-cover" :alt="line.code ?? ''" />
								</div>
								<div class="min-w-0">
									<div class="whitespace-nowrap font-medium text-gray-900">{{ line.code }}</div>
									<div class="text-xs text-gray-500">{{ line.name }}</div>
								</div>
							</div>
						</td>
						<td class="px-3 py-2 text-xs">
							<template v-if="line.estimate?.status === 'estimate'">
								<div class="whitespace-nowrap font-medium tabular-nums text-gray-800">{{ ctrans(":low – :high units", { low: locale.number(line.estimate.units_low), high: locale.number(line.estimate.units_high) }) }}</div>
								<div class="whitespace-nowrap tabular-nums text-gray-500">{{ ctrans("most likely :units", { units: locale.number(line.estimate.units) }) }}</div>
								<div class="whitespace-nowrap text-gray-500">{{ dateSpan(line.estimate.order_from, line.estimate.order_to) }}</div>
							</template>
							<div v-else class="text-gray-400">{{ ctrans("No order expected now") }}</div>
							<div v-if="line.estimate" class="mt-1 max-w-[16rem] text-gray-400">{{ assumptionLine(line.estimate.assumptions) }}</div>
							<div v-if="line.estimate?.flags.length" class="mt-1 flex flex-wrap gap-1">
								<span v-for="flag in line.estimate.flags" :key="flag" class="rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">{{ flagLabels[flag] ?? flag }}</span>
							</div>
						</td>
						<td class="px-3 py-2">
							<div class="flex items-center gap-1.5">
								<Select v-model="answers[line.supplier_product_id].decision" :options="decisionOptions" optionLabel="label" optionValue="value" :disabled="!canEdit" size="small" class="w-36" :class="fieldFocusClass">
									<template #option="{ option }">
										<div class="flex w-full items-center justify-between gap-3">
											<span>{{ option.label }}</span>
											<FontAwesomeIcon v-tooltip.right="option.description" icon="fal fa-info-circle" class="text-gray-400" fixed-width aria-hidden="true" />
										</div>
									</template>
								</Select>
								<FontAwesomeIcon v-tooltip="decisionDescription(answers[line.supplier_product_id].decision)" icon="fal fa-info-circle" class="shrink-0 text-gray-400 hover:text-[var(--app-accent)]" fixed-width :aria-label="decisionDescription(answers[line.supplier_product_id].decision)" />
							</div>
						</td>
						<td class="px-3 py-2 text-right">
							<InputNumber
								v-if="answers[line.supplier_product_id].decision === 'amended'"
								v-model="answers[line.supplier_product_id].units"
								:min="0"
								:disabled="!canEdit"
								size="small"
								inputClass="!w-24 text-right"
								:class="fieldFocusClass"
								:invalid="!!lineError(line, 'units')"
								@input="(event: InputNumberInputEvent) => (answers[line.supplier_product_id].units = typeof event.value === 'number' ? event.value : null)" />
							<span v-else class="whitespace-nowrap tabular-nums text-gray-700">{{ locale.number(plannedUnits(line)) }}</span>
						</td>
						<td class="px-3 py-2">
							<div v-if="answers[line.supplier_product_id].decision === 'amended'" class="flex min-w-[15rem] items-center gap-1">
								<DatePicker v-model="answers[line.supplier_product_id].order_from" dateFormat="dd M yy" :manualInput="false" :disabled="!canEdit" size="small" :class="fieldFocusClass" :pt="fullWidthInput" class="w-32" />
								<span class="text-gray-400">–</span>
								<DatePicker v-model="answers[line.supplier_product_id].order_to" :minDate="answers[line.supplier_product_id].order_from ?? undefined" dateFormat="dd M yy" :manualInput="false" :disabled="!canEdit" size="small" :class="fieldFocusClass" :pt="fullWidthInput" class="w-32" />
							</div>
							<span v-else-if="answers[line.supplier_product_id].decision === 'accepted'" class="whitespace-nowrap text-xs text-gray-700">{{ dateSpan(line.estimate?.order_from ?? null, line.estimate?.order_to ?? null) }}</span>
							<span v-else class="text-gray-300">—</span>
							<p v-if="lineError(line, 'order_to')" class="mt-1 text-xs text-red-600">{{ lineError(line, "order_to") }}</p>
						</td>
						<td class="px-3 py-2">
							<InputText v-model="answers[line.supplier_product_id].supplier_feedback" maxlength="2000" :disabled="!canEdit" size="small" class="w-56" :class="fieldFocusClass" :invalid="!!lineError(line, 'supplier_feedback')" :placeholder="['deferred', 'declined'].includes(answers[line.supplier_product_id].decision) ? ctrans('Why, required') : ctrans('Optional')" />
							<p v-if="lineError(line, 'supplier_feedback')" class="mt-1 text-xs text-red-600">{{ lineError(line, "supplier_feedback") }}</p>
						</td>
						<td class="px-3 py-2">
							<InputText v-model="answers[line.supplier_product_id].internal_note" maxlength="2000" :disabled="!canEdit" size="small" class="w-44" :class="fieldFocusClass" :placeholder="ctrans('Never shown to the supplier')" />
						</td>
						<td class="px-3 py-2 text-xs">
							<div v-if="line.published" class="whitespace-nowrap text-gray-600">
								{{ line.published.decision_label }} · {{ locale.number(line.published.units) }}
								<span v-if="line.published.order_from" class="text-gray-400">· {{ dateSpan(line.published.order_from, line.published.order_to) }}</span>
							</div>
							<div v-if="line.ordered?.orders.length" class="mt-1 space-y-0.5">
								<div v-for="order in line.ordered.orders" :key="order.id" class="flex items-center gap-1 whitespace-nowrap text-gray-600">
									<FontAwesomeIcon icon="fal fa-clipboard" fixed-width aria-hidden="true" />{{ order.reference }} · {{ locale.number(order.units) }}
								</div>
								<div class="whitespace-nowrap text-gray-400">{{ ctrans(":units still planned", { units: locale.number(line.ordered.remaining) }) }}</div>
							</div>
							<span v-if="!line.published && !line.ordered?.orders.length" class="text-gray-300">—</span>
						</td>
					</tr>
				</tbody>
				<tfoot v-if="data.lines.length" class="bg-gray-50 text-xs text-gray-600">
					<tr>
						<td class="px-3 py-2 font-medium" colspan="2">{{ ctrans("Estimate at the supplier's prices: :amount", { amount: money(totals.estimate) }) }}</td>
						<td class="px-3 py-2 font-medium" colspan="6">{{ ctrans("Your answer: :amount", { amount: money(totals.planned) }) }}</td>
					</tr>
				</tfoot>
			</table>
		</div>

		<div class="grid gap-4 lg:grid-cols-3">
			<div class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 text-sm lg:col-span-2">
				<SegmentedToggle v-model="header.decision" :options="reviewDecisionOptions" :aria-label="ctrans('Decision')" />
				<label class="block">
					<span class="text-xs font-medium text-gray-700">{{ ctrans("Message for the supplier") }} <span v-if="header.decision === 'deferred'" class="text-red-500">*</span></span>
					<Textarea v-model="header.supplier_message" rows="2" autoResize maxlength="2000" :disabled="!canEdit" class="mt-1 w-full" :class="fieldFocusClass" :invalid="!!errors.supplier_message" />
					<span v-if="errors.supplier_message" class="text-xs text-red-600">{{ errors.supplier_message }}</span>
				</label>
				<div class="grid gap-3 sm:grid-cols-2">
					<label class="block">
						<span class="text-xs font-medium text-gray-700">{{ ctrans("Internal note") }}</span>
						<Textarea v-model="header.internal_note" rows="2" autoResize maxlength="2000" :disabled="!canEdit" class="mt-1 w-full" :class="fieldFocusClass" :placeholder="ctrans('Never shown to the supplier')" />
					</label>
					<label class="block">
						<span class="text-xs font-medium text-gray-700">{{ ctrans("Next review") }}</span>
						<DatePicker v-model="header.next_review_on" dateFormat="dd M yy" :manualInput="false" :disabled="!canEdit" showIcon iconDisplay="input" class="mt-1 w-full" :class="fieldFocusClass" :pt="fullWidthInput" />
					</label>
				</div>
				<p class="text-xs text-gray-400">{{ ctrans("For planning only. This is not a purchase order or authority to buy materials or begin production. Quantities and dates may change.") }}</p>
				<div v-if="canEdit" class="flex flex-wrap items-center gap-2">
					<Button type="tertiary" :label="ctrans('Save draft')" :loading="isSaving === 'draft'" :disabled="!!isSaving" data-track="action:supplier_plan_review_save" @click="save(false)">
						<template #icon><FontAwesomeIcon icon="fal fa-save" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
					</Button>
					<Button type="primary" :label="ctrans('Publish to the supplier')" :loading="isSaving === 'publish'" :disabled="!!isSaving" data-track="action:supplier_plan_review_publish" @click="save(true)">
						<template #icon><FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" /></template>
					</Button>
					<span v-if="savedMessage" class="text-xs text-green-700">{{ savedMessage }}</span>
				</div>
				<p v-if="firstError" class="text-xs text-red-600">{{ firstError }}</p>
			</div>

			<div class="rounded-lg border border-gray-200 bg-white p-4 text-xs">
				<p class="mb-2 flex items-center gap-2 text-sm font-medium text-gray-800">
					<FontAwesomeIcon icon="fal fa-history" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
					{{ ctrans("Versions") }}
				</p>
				<p v-if="!data.versions.length" class="text-gray-400">{{ ctrans("Nothing published yet.") }}</p>
				<ul class="space-y-2">
					<li v-for="version in data.versions" :key="version.number" class="space-y-0.5">
						<div class="flex items-center gap-2">
							<span class="font-medium text-gray-800">{{ ctrans("Version :number", { number: String(version.number) }) }}</span>
							<span class="rounded px-1.5 py-0.5 text-[11px]" :class="version.state === 'published' ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-500'">{{ version.state_label }}</span>
							<span class="text-gray-500">{{ version.decision_label }}</span>
						</div>
						<div class="text-gray-500">{{ day(version.published_at) }}<template v-if="version.published_by"> · {{ version.published_by }}</template></div>
						<div class="text-gray-500">
							{{ ctrans(":changed of :lines products changed · :planned units planned against :estimate estimated", { changed: String(version.changed), lines: String(version.lines), planned: locale.number(version.planned_units), estimate: locale.number(version.estimate_units) }) }}
						</div>
					</li>
				</ul>
			</div>
		</div>
	</div>
</template>
