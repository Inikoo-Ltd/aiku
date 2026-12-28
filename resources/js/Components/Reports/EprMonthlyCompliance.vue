<script setup lang="ts">
import { computed } from "vue"
import { router } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { dateLocale } from "@/Composables/dateLocale"

type Weights = { eu: number; non_eu: number; unknown: number }
type Category = Weights & { category: string; label: string; group: string | null }
type Tier = Weights & { tier: string; categories: Category[] }
type Row = Weights & { key: string; kind: "tier" | "group" | "category"; label: string; tier?: string; group?: string | null }

const props = defineProps<{
	data?: {
		from: string
		to: string
		flow: string
		country_by: string
		months: { month: string; tiers: Tier[] }[]
	}
}>()

const locale = useLocaleStore()
const kg = (value: number) => locale.number(Math.round(value * 10) / 10)

const tierLabel: Record<string, string> = {
	packaging: ctrans("Packaging"),
	non_packaging: ctrans("Non-packaging materials"),
	batteries: ctrans("Batteries and accumulators"),
	electronics: ctrans("Electronics"),
}
const fullWeightTiers = ["batteries", "electronics"]

const monthLabel = (month: string) => {
	const [year, monthNumber] = month.split("-").map(Number)
	return new Date(year, monthNumber - 1, 1).toLocaleDateString(dateLocale(), { month: "long", year: "numeric" })
}

const total = (row: Weights) => row.eu + row.non_eu + row.unknown

// Each tier is a total row followed by its categories, with a heading row where a group of the return starts.
const rows = (tiers: Tier[]): Row[] =>
	tiers.flatMap((tier) => {
		const result: Row[] = [{ ...tier, key: tier.tier, kind: "tier", label: tierLabel[tier.tier], tier: tier.tier }]
		let group: string | null = null
		for (const category of tier.categories) {
			if (category.group && category.group !== group) {
				result.push({ key: `${tier.tier}-group-${category.group}`, kind: "group", label: category.group, eu: 0, non_eu: 0, unknown: 0 })
			}
			group = category.group
			result.push({ ...category, key: `${tier.tier}-${category.category}`, kind: "category" })
		}
		return result
	})

const reload = (data: Record<string, string>) => router.reload({ data, only: ["compliance"] })

const flow = computed({
	get: () => props.data?.flow ?? "sold",
	set: (value: string) => reload({ flow: value, country_by: countryBy.value }),
})
const countryBy = computed({
	get: () => props.data?.country_by ?? "origin",
	set: (value: string) => reload({ flow: flow.value, country_by: value }),
})

const flowOptions = [
	{ label: ctrans("Sold in the country"), value: "sold" },
	{ label: ctrans("Exported"), value: "exported" },
	{ label: ctrans("Received from suppliers"), value: "received" },
]
const countryOptions = [
	{ label: ctrans("By country of origin"), value: "origin" },
	{ label: ctrans("By supplier country"), value: "supplier" },
]
</script>

<template>
	<div class="px-4 py-5 space-y-5 text-sm text-gray-700">
		<div class="flex flex-wrap items-center gap-3">
			<SegmentedToggle v-model="flow" :options="flowOptions" :ariaLabel="ctrans('Goods')" />
			<SegmentedToggle v-model="countryBy" :options="countryOptions" :ariaLabel="ctrans('EU or non-EU')" />
		</div>

		<div v-if="!data" class="skeleton h-40 rounded-lg" />

		<div v-else-if="!data.months.length" class="rounded-lg border border-dashed border-gray-300 px-6 py-10 text-center">
			<FontAwesomeIcon :icon="['fal', 'calendar-alt']" class="text-2xl text-gray-400" fixed-width aria-hidden="true" />
			<p class="mt-2 font-medium text-gray-900">{{ ctrans("No goods in this period") }}</p>
		</div>

		<div v-else class="rounded-lg ring-1 ring-gray-200 bg-white overflow-x-auto">
			<table class="min-w-full text-xs">
				<thead class="text-gray-600 whitespace-nowrap">
					<tr class="text-left">
						<th class="px-4 py-2 font-medium">{{ ctrans("Month") }}</th>
						<th class="px-2 py-2 font-medium"></th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("EU kg") }}</th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("Non-EU kg") }}</th>
						<th class="px-2 py-2 font-medium text-right">{{ ctrans("Country unknown kg") }}</th>
						<th class="px-4 py-2 font-medium text-right">{{ ctrans("Total kg") }}</th>
					</tr>
				</thead>
				<tbody class="tabular-nums">
					<template v-for="month in data.months" :key="month.month">
						<tr v-for="(row, index) in rows(month.tiers)" :key="`${month.month}${row.key}`" :class="[index === 0 ? 'border-t border-gray-200' : '', row.kind === 'tier' && index > 0 ? 'border-t border-gray-100' : '']">
							<td class="px-4 py-2 font-medium text-gray-900 whitespace-nowrap align-top">{{ index === 0 ? monthLabel(month.month) : "" }}</td>
							<template v-if="row.kind === 'group'">
								<td colspan="5" class="pl-6 pr-2 pt-2 pb-0.5 text-[11px] font-medium uppercase tracking-wide text-gray-400">{{ row.label }}</td>
							</template>
							<template v-else>
								<td :class="row.kind === 'tier' ? 'px-2 py-2 font-medium text-gray-900' : ['pr-2 py-1 text-gray-600 max-w-xl', row.group ? 'pl-10' : 'pl-6']">
									{{ row.label }}
									<span v-if="row.kind === 'tier' && fullWeightTiers.includes(row.tier ?? '')" class="text-gray-400">*</span>
								</td>
								<td class="px-2 text-right align-top" :class="[row.kind === 'tier' ? 'py-2 font-medium' : 'py-1', !row.eu && row.kind === 'category' ? 'text-gray-300' : '']">{{ kg(row.eu) }}</td>
								<td class="px-2 text-right align-top" :class="[row.kind === 'tier' ? 'py-2 font-medium' : 'py-1', !row.non_eu && row.kind === 'category' ? 'text-gray-300' : '']">{{ kg(row.non_eu) }}</td>
								<td class="px-2 text-right align-top text-gray-500" :class="[row.kind === 'tier' ? 'py-2 font-medium' : 'py-1', !row.unknown && row.kind === 'category' ? 'text-gray-300' : '']">{{ kg(row.unknown) }}</td>
								<td class="px-4 text-right align-top text-gray-900" :class="[row.kind === 'tier' ? 'py-2 font-semibold' : 'py-1 font-medium', !total(row) && row.kind === 'category' ? 'text-gray-300' : '']">{{ kg(total(row)) }}</td>
							</template>
						</tr>
					</template>
				</tbody>
			</table>
		</div>

		<ul class="space-y-1.5 text-xs text-gray-500">
			<li>* {{ ctrans("Batteries and electronics show the full weight of the products that contain them, not the weight of the battery or the electronic part. Estimate that share yourself.") }}</li>
			<li v-if="countryBy === 'supplier'">{{ ctrans("Supplier country: for goods received, the country they came from; for goods sold or exported, the country the product was last received from.") }}</li>
			<li>{{ ctrans("Non-packaging materials, batteries and electronics count only products whose Compliance tab has them filled in.") }}</li>
			<li>{{ ctrans("Packaging records paper and cardboard as one material, and the type of plastic only for some packaging: that weight is on the “Paper or cardboard, not split” and “Plastic, type not recorded” lines, so split it yourself.") }}</li>
		</ul>
	</div>
</template>
