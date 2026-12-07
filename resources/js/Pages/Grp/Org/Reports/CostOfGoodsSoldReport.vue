<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCoins } from "@fal"
import { faFileExcel } from "@fas"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import DatePicker from "primevue/datepicker"
import { computed, ref } from "vue"

library.add(faCoins, faFileExcel)

const props = defineProps<{
	title: string
	pageHead: object
	downloadRoute: { name: string; parameters: Record<string, string> }
	marginDownloadRoute: { name: string; parameters: Record<string, string> }
}>()

const today = new Date()
const financialYearStartYear = today.getMonth() >= 8 ? today.getFullYear() - 1 : today.getFullYear() - 2
const startDate = ref<Date>(new Date(financialYearStartYear, 8, 1))
const endDate = ref<Date>(new Date(financialYearStartYear + 1, 7, 31))

const isoDate = (date: Date) =>
	`${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const urlFor = (download: { name: string; parameters: Record<string, string> }) =>
	route(download.name, {
		...download.parameters,
		start_date: isoDate(startDate.value),
		end_date: isoDate(endDate.value),
	})

const downloadUrl = computed(() => urlFor(props.downloadRoute))
const marginDownloadUrl = computed(() => urlFor(props.marginDownloadRoute))

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const datePickerPt = { pcInputText: { root: { class: "!w-36 !py-1 !text-sm" } } }
</script>

<template>
	<Head :title="title" />
	<PageHeading :data="pageHead" />

	<div class="max-w-4xl px-4 py-6 space-y-4">
		<div class="space-y-2 text-sm text-gray-600">
			<p>{{ ctrans("Picks Excel: the cost of the stock picked in the period, by month, shop and stock family, beside the invoiced revenue of those stock lines. Picks imported from Aurora have no delivery note, so their cost is split across shops by that stock's invoiced revenue in the month. Picks missing from the Aurora import leave whole months with too little cost.") }}</p>
			<p>{{ ctrans("Margin Excel: what was invoiced, by month, by family and by product, with a sheet of costs to fix.") }}</p>
			<ul class="list-disc pl-5 space-y-1">
				<li>{{ ctrans("Each sale line is costed from the picks of its delivery note. Whatever the picks do not cover is estimated at that stock's average pick cost in the month and shown apart. Lines with nothing to cost them by are counted as revenue without cost and left out of the margin.") }}</li>
				<li>{{ ctrans("Margin after materials: the recipe's raw materials at today's prices for what we make, and the stock cost for what we buy. Products made without a recipe, with a raw material without cost, or with a recipe under half or over double the stock cost are left out and listed in Costs to fix.") }}</li>
			</ul>
		</div>

		<div class="flex flex-wrap items-end gap-3">
			<label class="text-xs text-gray-600">
				<span class="block mb-1">{{ ctrans("From") }}</span>
				<DatePicker v-model="startDate" :maxDate="endDate" dateFormat="dd M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" />
			</label>
			<label class="text-xs text-gray-600">
				<span class="block mb-1">{{ ctrans("To") }}</span>
				<DatePicker v-model="endDate" :minDate="startDate" dateFormat="dd M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" />
			</label>
			<a :href="downloadUrl">
				<Button type="tertiary" :label="ctrans('Picks Excel')">
					<template #icon>
						<FontAwesomeIcon :icon="faFileExcel" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</a>
			<a :href="marginDownloadUrl">
				<Button type="tertiary" :label="ctrans('Margin Excel')">
					<template #icon>
						<FontAwesomeIcon :icon="faFileExcel" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</a>
		</div>
	</div>
</template>
