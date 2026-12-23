<!--
  - Author: INI-1009 - Packaging Report Generator
  - Created: 2025-02-09
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBoxes, faDownload, faTasks, faFileCsv, faGlobeEurope, faArchive, faBoxOpen, faCalendarAlt } from "@fal"
import DatePicker from "primevue/datepicker"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import EprPackagingCompleteness from "@/Components/Reports/EprPackagingCompleteness.vue"
import UkPackagingReturn from "@/Components/Reports/UkPackagingReturn.vue"
import EprShipmentPackaging from "@/Components/Reports/EprShipmentPackaging.vue"
import EuPackagingReturn from "@/Components/Reports/EuPackagingReturn.vue"
import EprExposure from "@/Components/Reports/EprExposure.vue"
import EprSnapshots from "@/Components/Reports/EprSnapshots.vue"
import EprInboundPacking from "@/Components/Reports/EprInboundPacking.vue"
import EprMonthlyCompliance from "@/Components/Reports/EprMonthlyCompliance.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faBoxes, faDownload, faTasks, faFileCsv, faGlobeEurope, faArchive, faBoxOpen, faCalendarAlt)

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	tabs: { current: string; navigation: {} }
	period: { from: string; to: string }
	downloadRoute: { name: string; parameters: Record<string, string> }
	completeness?: any
	uk_return?: any
	shipment?: any
	eu_return?: any
	inbound?: any
	compliance?: any
	euReturnRoute: { name: string; parameters: Record<string, string> }
	exposure?: any
	snapshots?: any
	scheme: string
	snapshotRoute: { name: string; parameters: Record<string, string> }
	organisationId: number
	materials: Record<string, string>
	ownBrandImports: boolean
	ukReturnRoute: { name: string; parameters: Record<string, string> }
}>()

const currentTab = ref(props.tabs.current)

const fromIsoDate = (iso: string): Date => {
	const [year, month, day] = iso.split("-").map(Number)
	return new Date(year, month - 1, day)
}
const toLocalIsoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const tabsWithData = ["completeness", "exposure", "uk_return", "eu_return", "shipment", "inbound", "snapshots", "compliance"]

const visit = (period: { from: string; to: string } | null, ownBrandImports = props.ownBrandImports, scheme = props.scheme) => {
	router.get(
		route(route().current() as string, props.downloadRoute.parameters),
		{ ...(period ?? {}), tab: currentTab.value, scheme, ...(currentTab.value === "compliance" && props.compliance ? { flow: props.compliance.flow, country_by: props.compliance.country_by } : {}), ...(ownBrandImports ? { own_brand_imports: 1 } : {}) },
		{
			preserveState: true,
			preserveScroll: true,
			only: ["period", "tabs", "ownBrandImports", "scheme", ...(tabsWithData.includes(currentTab.value) ? [currentTab.value] : [])],
		}
	)
}

const handleTabUpdate = (tabSlug: string) => {
	if (tabSlug === currentTab.value) return
	const periodKind = (tab: string) => (tab === "eu_return" ? "quarter" : tab === "compliance" ? "month" : "half")
	const keepPeriod = periodKind(tabSlug) === periodKind(currentTab.value)
	currentTab.value = tabSlug
	visit(keepPeriod ? props.period : null)
}

const quarters = computed(() => {
	const today = new Date()
	let year = today.getFullYear()
	let quarter = Math.floor(today.getMonth() / 3) + 1
	const lastDay = [31, 30, 30, 31]
	const options = []
	for (let i = 0; i < 4; i++) {
		const first = String((quarter - 1) * 3 + 1).padStart(2, "0")
		const last = String(quarter * 3).padStart(2, "0")
		options.unshift({ label: `Q${quarter} ${year}`, value: `${year}-${first}-01|${year}-${last}-${lastDay[quarter - 1]}` })
		quarter === 1 ? ((quarter = 4), year--) : quarter--
	}
	return options
})

const months = computed(() => {
	const today = new Date()
	const options = []
	for (let i = 6; i >= 1; i--) {
		const first = new Date(today.getFullYear(), today.getMonth() - i, 1)
		const last = new Date(first.getFullYear(), first.getMonth() + 1, 0)
		options.push({ label: first.toLocaleDateString(undefined, { month: "short", year: "numeric" }), value: `${toLocalIsoDate(first)}|${toLocalIsoDate(last)}` })
	}
	return options
})

const periodOptions = computed(() => (currentTab.value === "eu_return" ? quarters.value : currentTab.value === "compliance" ? months.value : halfYears.value))

const halfYears = computed(() => {
	const today = new Date()
	let year = today.getFullYear()
	let half = today.getMonth() < 6 ? 1 : 2
	const options = []
	for (let i = 0; i < 4; i++) {
		options.unshift({
			label: `H${half} ${year}`,
			value: half === 1 ? `${year}-01-01|${year}-06-30` : `${year}-07-01|${year}-12-31`,
		})
		half === 1 ? ((half = 2), year--) : (half = 1)
	}
	return options
})

const selectedHalf = computed({
	get: () => `${props.period.from}|${props.period.to}`,
	set: (value: string) => {
		const [from, to] = value.split("|")
		visit({ from, to })
	},
})

const dateModel = (key: "from" | "to") =>
	computed<Date | null>({
		get: () => fromIsoDate(props.period[key]),
		set: (value) => {
			if (!value) return
			visit({ ...props.period, [key]: toLocalIsoDate(value) })
		},
	})
const rangeFrom = dateModel("from")
const rangeTo = dateModel("to")

const datePickerPt = { pcInputText: { root: { class: "!w-32 !py-1 !text-xs" } } }
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const ukReturnUrl = computed(() =>
	route(props.ukReturnRoute.name, { ...props.ukReturnRoute.parameters, from: props.period.from, to: props.period.to, ...(props.ownBrandImports ? { own_brand_imports: 1 } : {}) })
)

const euReturnUrl = computed(() => route(props.euReturnRoute.name, { ...props.euReturnRoute.parameters, from: props.period.from, to: props.period.to, scheme: props.scheme }))

const downloadUrl = computed(() => route(props.downloadRoute.name, { ...props.downloadRoute.parameters, start_date: props.period.from, end_date: props.period.to }))
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />

	<div v-if="currentTab !== 'snapshots'" class="flex flex-wrap items-center gap-3 px-4 pt-4 text-xs text-gray-600">
		<SegmentedToggle v-model="selectedHalf" :options="periodOptions" :ariaLabel="ctrans('Period')" />
		<div class="flex items-center gap-2">
			<DatePicker v-model="rangeFrom" :maxDate="rangeTo ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" :aria-label="ctrans('From')" />
			<span>–</span>
			<DatePicker v-model="rangeTo" :minDate="rangeFrom ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" :aria-label="ctrans('To')" />
		</div>
	</div>

	<EprPackagingCompleteness v-if="currentTab === 'completeness'" :data="completeness" />

	<UkPackagingReturn
		v-else-if="currentTab === 'uk_return'"
		:data="uk_return"
		:ownBrandImports="ownBrandImports"
		:downloadUrl="ukReturnUrl"
		:organisationId="organisationId"
		:materials="materials"
		:period="period"
		@update:ownBrandImports="(value) => visit(period, value)" />

	<EprExposure v-else-if="currentTab === 'exposure'" :data="exposure" :organisationId="organisationId" />

	<EuPackagingReturn
		v-else-if="currentTab === 'eu_return'"
		:data="eu_return"
		:downloadUrl="euReturnUrl"
		:scheme="scheme"
		:organisationId="organisationId"
		:period="period"
		@update:scheme="(value) => visit(period, ownBrandImports, value)" />

	<EprSnapshots v-else-if="currentTab === 'snapshots'" :data="snapshots" :snapshotRoute="snapshotRoute" />

	<EprShipmentPackaging v-else-if="currentTab === 'shipment'" :data="shipment" :organisationId="organisationId" :materials="materials" />

	<EprInboundPacking v-else-if="currentTab === 'inbound'" :data="inbound" />

	<EprMonthlyCompliance v-else-if="currentTab === 'compliance'" :data="compliance" />

	<div v-else class="px-4 py-5 max-w-2xl text-sm text-gray-700 space-y-3">
		<p>{{ ctrans("The four spreadsheets the UK packaging workbook reads, for the period above: one row per SKO with its quantity.") }}</p>
		<ul class="list-disc list-inside text-xs text-gray-600 space-y-0.5">
			<li>{{ ctrans("Buy from UK: bought from suppliers in the UK") }}</li>
			<li>{{ ctrans("Imports: bought from suppliers outside the UK") }}</li>
			<li>{{ ctrans("Sales UK: dispatched to UK addresses") }}</li>
			<li>{{ ctrans("Exports: dispatched outside the UK") }}</li>
		</ul>
		<a :href="downloadUrl">
			<Button type="tertiary" :icon="['fal', 'download']" :label="ctrans('Download the four spreadsheets (zip)')" />
		</a>
	</div>
</template>
