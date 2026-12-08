<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, reactive, watch } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DatePicker from "primevue/datepicker"
import Select from "primevue/select"
import { PageHeadingTypes } from "@/types/PageHeading"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFileAlt, faFilePdf, faFileExcel, faFileCsv } from "@fal"

library.add(faFileAlt, faFilePdf, faFileExcel, faFileCsv)

type Option = { value: string | number; label: string }
type Column = { key: string; label: string; align?: string; total?: boolean; decimals?: number }
type Group = { label: string; rows: Record<string, string | number>[]; count: number; totals: Record<string, number> }
type Filters = { from: string; to: string; type: number | null; department: string | null; status: string; group_by: string }

const props = defineProps<{
	pageHead: PageHeadingTypes
	title: string
	subtitle: string
	routeName: string
	filters: Filters
	options: { type: Option[]; department: Option[]; status: Option[]; group_by: Option[] }
	labels: { type: string }
	report: { columns: Column[]; group_label: string; groups: Group[]; count: number; totals: Record<string, number> }
}>()

const filters = reactive<Filters>({ ...props.filters })

const queryParams = () => Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== null && value !== ""))

const reload = () => {
	router.get(route(props.routeName, { ...route().routeParams, ...queryParams() }), {}, { preserveState: true, preserveScroll: true })
}

watch(() => [filters.type, filters.department, filters.status, filters.group_by], reload)

const fromIsoDate = (iso: string): Date => {
	const [year, month, day] = iso.split("-").map(Number)
	return new Date(year, month - 1, day)
}
const toIsoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`
const dateModel = (key: "from" | "to") =>
	computed<Date | null>({
		get: () => (filters[key] ? fromIsoDate(filters[key]) : null),
		set: (value) => {
			if (!value) return
			filters[key] = toIsoDate(value)
			reload()
		},
	})
const from = dateModel("from")
const to = dateModel("to")

const downloadUrl = (format: string) => route(props.routeName, { ...route().routeParams, ...queryParams(), format })

const formatValue = (column: Column, value: string | number | undefined) => {
	if (value === undefined || value === "") return ""
	return column.decimals !== undefined ? Number(value).toFixed(column.decimals) : value
}

const alignClass = (column: Column) => (column.align === "right" ? "text-right tabular-nums" : "text-left")

const fieldClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const datePickerPt = { pcInputText: { root: { class: "!w-32 !py-1 !text-xs" } } }
const selectPt = { label: { class: "!py-1 !text-xs" } }
</script>

<template>
	<Head :title="title" />
	<PageHeading :data="pageHead" />

	<div class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3 text-xs">
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ ctrans("From") }}</span>
			<DatePicker v-model="from" :maxDate="to ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldClass" :pt="datePickerPt" />
		</label>
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ ctrans("To") }}</span>
			<DatePicker v-model="to" :minDate="from ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldClass" :pt="datePickerPt" />
		</label>
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ labels.type }}</span>
			<Select v-model="filters.type" :options="options.type" optionLabel="label" optionValue="value" showClear :placeholder="ctrans('All')" class="w-48" :class="fieldClass" :pt="selectPt" />
		</label>
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ ctrans("Department") }}</span>
			<Select v-model="filters.department" :options="options.department" optionLabel="label" optionValue="value" showClear filter :placeholder="ctrans('All')" class="w-44" :class="fieldClass" :pt="selectPt" />
		</label>
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ ctrans("Decision") }}</span>
			<Select v-model="filters.status" :options="options.status" optionLabel="label" optionValue="value" class="w-44" :class="fieldClass" :pt="selectPt" />
		</label>
		<label class="flex flex-col gap-1">
			<span class="text-gray-500">{{ ctrans("Group by") }}</span>
			<Select v-model="filters.group_by" :options="options.group_by" optionLabel="label" optionValue="value" class="w-40" :class="fieldClass" :pt="selectPt" />
		</label>

		<div class="ml-auto flex gap-2">
			<a :href="downloadUrl('pdf')" target="_blank" rel="noopener" data-track="action:hr-report-pdf">
				<Button type="tertiary" size="xs" icon="fal fa-file-pdf" label="PDF" />
			</a>
			<a :href="downloadUrl('xlsx')" data-track="action:hr-report-xlsx">
				<Button type="tertiary" size="xs" icon="fal fa-file-excel" label="Excel" />
			</a>
			<a :href="downloadUrl('csv')" data-track="action:hr-report-csv">
				<Button type="tertiary" size="xs" icon="fal fa-file-csv" label="CSV" />
			</a>
		</div>
	</div>

	<div class="px-4 py-4">
		<div class="mb-3">
			<div class="text-lg text-gray-800">{{ title }}</div>
			<div class="text-sm text-gray-500">{{ subtitle }}</div>
		</div>

		<div v-if="!report.count" class="py-10 text-center text-sm text-gray-500">
			{{ ctrans("Nothing in this period") }}
		</div>

		<div v-else class="overflow-x-auto">
			<table class="min-w-full text-sm">
				<thead class="whitespace-nowrap text-xs text-gray-500">
					<tr class="border-b border-gray-300">
						<th v-for="column in report.columns" :key="column.key" class="px-3 py-2 font-normal" :class="alignClass(column)">
							{{ column.label }}
						</th>
					</tr>
				</thead>
				<tbody v-for="group in report.groups" :key="group.label">
					<tr class="border-b border-gray-300">
						<td :colspan="report.columns.length" class="px-3 pb-1 pt-5 font-semibold text-gray-800">
							{{ group.label }}
						</td>
					</tr>
					<tr v-for="(row, index) in group.rows" :key="index" class="border-b border-gray-100 hover:bg-gray-50">
						<td v-for="column in report.columns" :key="column.key" class="px-3 py-1.5" :class="[alignClass(column), column.key === 'reason' ? 'max-w-xs text-gray-500' : 'whitespace-nowrap']">
							{{ formatValue(column, row[column.key]) }}
						</td>
					</tr>
					<tr class="text-gray-700">
						<td v-for="(column, index) in report.columns" :key="column.key" class="whitespace-nowrap px-3 py-1.5 font-semibold" :class="alignClass(column)">
							<template v-if="index === 0">{{ ctrans("Total") }} ({{ group.count }})</template>
							<template v-else>{{ formatValue(column, group.totals[column.key]) }}</template>
						</td>
					</tr>
				</tbody>
				<tfoot>
					<tr class="border-t-2 border-gray-700 text-gray-900">
						<td v-for="(column, index) in report.columns" :key="column.key" class="whitespace-nowrap px-3 py-2 font-semibold" :class="alignClass(column)">
							<template v-if="index === 0">{{ ctrans("Grand total") }} ({{ report.count }})</template>
							<template v-else>{{ formatValue(column, report.totals[column.key]) }}</template>
						</td>
					</tr>
				</tfoot>
			</table>
		</div>
	</div>
</template>
