<script setup lang="ts">
import qs from "qs"
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"
import Dialog from "@/Components/Utils/Dialog.vue"
import Table from "@/Components/Table/Table.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SupplierPortalForms from "@/Components/Procurement/SupplierPortalForms.vue"
import ZoomableImage from "@/Components/Utils/ZoomableImage.vue"
import type { Image as ImageProxy } from "@/types/Image"
import type { EditedSubmission, PortalForms, PriceSuggestion } from "@/Components/Procurement/SupplierPortalForms.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBan, faImage, faPen, faQuestionCircle, faTag } from "@fal"

library.add(faBan, faImage, faPen, faQuestionCircle, faTag)

interface PriceChange extends EditedSubmission {
	state_label: string
	proposed_price: number
	moq: number | null
	effective_from: string | null
	effective_until: string | null
	reason: string | null
	submitted_at: string | null
	editable: boolean
}

interface ProductRow {
	id: number
	code: string
	name: string
	image: ImageProxy | null
	image_full: { original_url: string; download_url: string } | null
	status: "active" | "on_hold" | "discontinued"
	status_label: string
	cost: number
	moq: number | null
	units_per_carton: number | null
	price_change: PriceChange | null
	cannot_make_reported_at: string | null
	cannot_make_withdraw_url: string | null
}

const props = defineProps<{
	data: {
		data?: ProductRow[]
		facets?: { state: { value: string; label: string; count: number }[] }
		active_facets?: { state: string | null }
	}
	tab: string
	forms: PortalForms
	currency: string | null
	suggestions?: Record<string, PriceSuggestion>
}>()

const isPhone = useMediaQuery("(max-width: 767px)")
const selected = ref<ProductRow | null>(null)
const editing = computed(() => (selected.value?.price_change?.editable ? selected.value.price_change : null))
const cannotMakeLabel = computed(() => ctrans("Can't make it any more"))
const reporting = ref<ProductRow | null>(null)
const withdrawingId = ref<number | null>(null)
const withdrawCannotMake = (row: ProductRow) => {
	if (!row.cannot_make_withdraw_url) {
		return
	}
	router.post(row.cannot_make_withdraw_url, {}, {
		preserveScroll: true,
		onStart: () => (withdrawingId.value = row.id),
		onFinish: () => (withdrawingId.value = null),
	})
}
const isReporting = computed({
	get: () => reporting.value !== null,
	set: (value: boolean) => {
		if (!value) {
			reporting.value = null
		}
	},
})
const isOpen = computed({
	get: () => selected.value !== null,
	set: (value: boolean) => {
		if (!value) {
			selected.value = null
		}
	},
})

const selectState = (value: string | null) => {
	const query = qs.parse(location.search.substring(1)) as Record<string, any>
	query[`${props.tab}_facets`] = { ...(query[`${props.tab}_facets`] ?? {}), state: value }
	delete query[`${props.tab}Page`]

	router.get(location.pathname + "?" + qs.stringify(query, { skipNulls: true, encodeValuesOnly: true }), {}, { preserveState: true, preserveScroll: true, replace: true })
}

const canChange = (row: ProductRow) => row.status !== "discontinued"
const suggestionFor = (row: ProductRow) => (canChange(row) ? (props.suggestions?.[row.id] ?? null) : null)
const proposedMoq = (row: ProductRow) => (row.price_change?.editable && row.price_change.moq && row.price_change.moq !== row.moq ? row.price_change.moq : null)
const locale = useLocaleStore()
const price = (amount: number | null) => (amount === null ? "—" : locale.currencyFormatUnitCost(props.currency, amount))
const day = (date: string | null) => (date ? useFormatTime(date) : "—")
const statusClass = { active: "text-green-700", on_hold: "text-amber-700", discontinued: "text-gray-400" }
const stateClass: Record<string, string> = {
	received: "text-amber-700",
	under_review: "text-amber-700",
	more_information_requested: "text-amber-700",
	accepted: "text-green-700",
	not_proceeding: "text-red-600",
}
</script>

<template>
	<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
		<p class="px-4 pt-4 text-sm text-gray-500">
			{{ ctrans('Proposed price changes (PPC) will be notified to your original buyer or contact (copy to buyers). Please note that until the price change is accepted the product status will move to "On Hold" meaning no PO can be raised for this product. You can edit your PPC anytime below, contacts will be re-notified. Thank you for your understanding.') }}
		</p>
		<div v-if="data.facets" class="mx-4 mt-4">
			<PillFilterBar :label="ctrans('Proposal')" :options="data.facets.state" :selected="data.active_facets?.state ?? null" @select="selectState" />
		</div>

		<div class="mt-4">
			<Table :resource="data" :name="tab" withScrollArrows>
				<template v-if="isPhone" #table>
					<ul class="divide-y divide-gray-100 border-t border-gray-100">
						<li v-for="row in data.data ?? []" :key="row.id" class="space-y-1.5 px-4 py-3">
							<div class="flex items-center gap-3">
								<ZoomableImage v-if="row.image" :src="row.image" :full="row.image_full" :alt="row.code" class="h-14 w-14 shrink-0 bg-white" />
								<div v-else class="flex h-14 w-14 shrink-0 items-center justify-center rounded border border-gray-200 bg-white">
									<FontAwesomeIcon icon="fal fa-image" class="text-xl text-gray-300" aria-hidden="true" />
								</div>
								<div class="min-w-0 flex-1 space-y-0.5">
									<div class="flex items-baseline justify-between gap-3">
										<span class="whitespace-nowrap text-base font-semibold text-gray-900">{{ row.code }}</span>
										<span class="text-base tabular-nums text-gray-900">{{ price(row.cost) }}</span>
									</div>
									<div class="flex items-baseline justify-between gap-3 text-sm">
										<span class="text-gray-500">{{ row.name }}</span>
										<span :class="statusClass[row.status]">{{ row.status_label }}</span>
									</div>
								</div>
							</div>
							<dl v-if="row.moq || proposedMoq(row)" class="grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm">
								<dt class="text-gray-400">{{ ctrans("MOQ (cartons)") }}</dt>
								<dd class="text-right tabular-nums text-gray-700">
									{{ row.moq ?? "—" }}<span v-if="proposedMoq(row)" class="font-semibold text-gray-900"> → {{ proposedMoq(row) }}</span>
								</dd>
							</dl>
							<dl v-if="suggestionFor(row)" class="grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm">
								<dt class="text-gray-400">
									{{ ctrans("AI Suggested Price") }}
									<button type="button" class="ml-0.5 text-gray-300 hover:text-gray-500 focus:text-gray-500 focus:outline-none" :aria-label="ctrans('What is this?')" v-tooltip.focus="ctrans('A lower price our AI suggests from your recent sales and prices at other wholesalers. Click a price to see why')">
										<FontAwesomeIcon icon="fal fa-question-circle" fixed-width aria-hidden="true" />
									</button>
								</dt>
								<dd class="text-right">
									<button type="button" class="whitespace-nowrap tabular-nums text-[var(--app-accent)] underline decoration-dotted underline-offset-2" @click="selected = row">
										{{ price(suggestionFor(row)!.price) }} <span class="text-xs text-gray-500">{{ suggestionFor(row)!.change_percent }}%</span>
									</button>
								</dd>
							</dl>
							<template v-if="row.price_change">
								<dl class="grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm">
									<dt class="text-gray-400">{{ ctrans("Proposed price") }}</dt>
									<dd class="text-right font-semibold tabular-nums text-gray-900">{{ price(row.price_change.proposed_price) }}</dd>
									<template v-if="row.price_change.effective_from">
										<dt class="text-gray-400">{{ ctrans("From") }}</dt>
										<dd class="text-right tabular-nums text-gray-700">{{ day(row.price_change.effective_from) }}</dd>
									</template>
									<template v-if="row.price_change.effective_until">
										<dt class="text-gray-400">{{ ctrans("Until") }}</dt>
										<dd class="text-right tabular-nums text-gray-700">{{ day(row.price_change.effective_until) }}</dd>
									</template>
									<dt class="text-gray-400">{{ ctrans("Proposal") }}</dt>
									<dd class="text-right" :class="stateClass[row.price_change.state]">{{ row.price_change.state_label }}</dd>
								</dl>
								<div v-if="row.price_change.feedback" class="rounded bg-gray-50 p-2 text-sm text-gray-700">{{ row.price_change.feedback }}</div>
							</template>
							<div v-if="canChange(row)" class="flex flex-wrap items-center gap-2">
								<Button type="tertiary" size="xs" :label="row.price_change?.editable ? ctrans('Edit') : ctrans('Adjust price')" @click="selected = row">
									<template #icon><FontAwesomeIcon :icon="row.price_change?.editable ? 'fal fa-pen' : 'fal fa-tag'" fixed-width aria-hidden="true" /></template>
								</Button>
								<span v-if="row.cannot_make_reported_at" class="text-xs text-gray-500">{{ ctrans("Reported as no longer made (:date)", { date: day(row.cannot_make_reported_at) }) }}</span>
								<Button v-if="row.cannot_make_withdraw_url" type="tertiary" size="xs" :label="ctrans('We can make it again')" :loading="withdrawingId === row.id" @click="withdrawCannotMake(row)" />
								<Button v-if="!row.cannot_make_reported_at" type="tertiary" size="xs" :label="cannotMakeLabel" @click="reporting = row">
									<template #icon><FontAwesomeIcon icon="fal fa-ban" fixed-width aria-hidden="true" /></template>
								</Button>
							</div>
						</li>
					</ul>
				</template>

				<template #cell(code)="{ item }: { item: ProductRow }">
					<div class="flex items-center gap-3">
						<ZoomableImage v-if="item.image" :src="item.image" :full="item.image_full" :alt="item.code" class="h-12 w-12 shrink-0 bg-white" />
						<div v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded border border-gray-200 bg-white">
							<FontAwesomeIcon icon="fal fa-image" class="text-lg text-gray-300" aria-hidden="true" />
						</div>
						<div class="min-w-0">
							<span class="whitespace-nowrap font-medium text-gray-900">{{ item.code }}</span>
							<div class="text-xs text-gray-500">{{ item.name }}</div>
						</div>
					</div>
				</template>
				<template #cell(status)="{ item }: { item: ProductRow }">
					<span class="whitespace-nowrap" :class="statusClass[item.status]">{{ item.status_label }}</span>
				</template>
				<template #cell(cost)="{ item }: { item: ProductRow }">
					<span class="whitespace-nowrap tabular-nums">{{ price(item.cost) }}</span>
				</template>
				<template #cell(suggested_price)="{ item }: { item: ProductRow }">
					<div v-if="!suggestions" class="skeleton ml-auto h-4 w-14 rounded" />
					<button v-else-if="suggestionFor(item)" type="button" class="whitespace-nowrap tabular-nums text-[var(--app-accent)] hover:underline" v-tooltip="ctrans('See why')" @click="selected = item">
						{{ price(suggestionFor(item)!.price) }} <span class="text-xs text-gray-500">{{ suggestionFor(item)!.change_percent }}%</span>
					</button>
				</template>
				<template #cell(proposed_price)="{ item }: { item: ProductRow }">
					<span v-if="item.price_change" class="whitespace-nowrap font-semibold tabular-nums">{{ price(item.price_change.proposed_price) }}</span>
				</template>
				<template #cell(moq)="{ item }: { item: ProductRow }">
					<span class="whitespace-nowrap tabular-nums">
						{{ item.moq ?? "—" }}<span v-if="proposedMoq(item)" class="font-semibold text-gray-900"> → {{ proposedMoq(item) }}</span>
					</span>
				</template>
				<template #cell(effective_from)="{ item }: { item: ProductRow }">
					<span v-if="item.price_change?.effective_from" class="whitespace-nowrap">{{ day(item.price_change.effective_from) }}</span>
				</template>
				<template #cell(effective_until)="{ item }: { item: ProductRow }">
					<span v-if="item.price_change?.effective_until" class="whitespace-nowrap">{{ day(item.price_change.effective_until) }}</span>
				</template>
				<template #cell(price_change_submitted_at)="{ item }: { item: ProductRow }">
					<span v-if="item.price_change" class="whitespace-nowrap">{{ day(item.price_change.submitted_at) }}</span>
				</template>
				<template #cell(price_change_state)="{ item }: { item: ProductRow }">
					<span v-if="item.price_change" class="whitespace-nowrap" :class="stateClass[item.price_change.state]">{{ item.price_change.state_label }}</span>
				</template>
				<template #cell(feedback)="{ item }: { item: ProductRow }">
					<span class="text-xs text-gray-600">{{ item.price_change?.feedback ?? "" }}</span>
				</template>
				<template #cell(actions)="{ item }: { item: ProductRow }">
					<div v-if="canChange(item)" class="flex items-center justify-end gap-2 whitespace-nowrap">
						<Button type="tertiary" size="xxs" :label="item.price_change?.editable ? ctrans('Edit') : ctrans('Adjust price')" @click="selected = item">
							<template #icon><FontAwesomeIcon :icon="item.price_change?.editable ? 'fal fa-pen' : 'fal fa-tag'" fixed-width aria-hidden="true" /></template>
						</Button>
						<span v-if="item.cannot_make_reported_at" class="text-xs text-gray-500">{{ ctrans("Can't make: :date", { date: day(item.cannot_make_reported_at) }) }}</span>
						<Button v-if="item.cannot_make_withdraw_url" type="tertiary" size="xxs" :label="ctrans('We can make it again')" :loading="withdrawingId === item.id" @click="withdrawCannotMake(item)" />
						<Button v-if="!item.cannot_make_reported_at" type="tertiary" size="xxs" :label="cannotMakeLabel" @click="reporting = item">
							<template #icon><FontAwesomeIcon icon="fal fa-ban" fixed-width aria-hidden="true" /></template>
						</Button>
					</div>
				</template>
			</Table>
		</div>

		<Dialog v-model:visible="isOpen" modal :header="selected ? `${ctrans('Adjust price')} · ${selected.code}` : ''" class="w-[calc(100vw-2rem)] max-w-2xl">
			<div v-if="selected" class="mb-4 flex items-center gap-4 rounded-lg border border-gray-200 bg-gray-50 p-3">
				<ZoomableImage v-if="selected.image" :src="selected.image" :full="selected.image_full" :alt="selected.code" class="h-24 w-24 shrink-0 bg-white" />
				<div v-else class="flex h-24 w-24 shrink-0 items-center justify-center rounded-md border border-gray-200 bg-white">
					<FontAwesomeIcon icon="fal fa-image" class="text-3xl text-gray-300" aria-hidden="true" />
				</div>
				<div class="min-w-0">
					<p class="whitespace-nowrap text-base font-semibold text-gray-900">{{ selected.code }}</p>
					<p class="text-sm text-gray-600">{{ selected.name }}</p>
				</div>
			</div>
			<SupplierPortalForms
				v-if="selected"
				:key="selected.id"
				:forms="forms"
				:products="[{ id: selected.id, code: selected.code, name: selected.name, price: selected.cost, moq: selected.moq, units_per_carton: selected.units_per_carton }]"
				:currency="currency"
				:editing="editing"
				:suggestion="suggestionFor(selected)"
				locked-type="price_change"
				@done="selected = null" />
		</Dialog>

		<Dialog v-model:visible="isReporting" modal :header="reporting ? `${cannotMakeLabel} · ${reporting.code}` : ''" class="w-[calc(100vw-2rem)] max-w-xl">
			<SupplierPortalForms
				v-if="reporting"
				:key="'cannot-make-' + reporting.id"
				:forms="forms"
				:products="[{ id: reporting.id, code: reporting.code, name: reporting.name }]"
				:currency="currency"
				:editing="null"
				locked-type="cannot_make"
				@done="reporting = null" />
		</Dialog>
	</div>
</template>
