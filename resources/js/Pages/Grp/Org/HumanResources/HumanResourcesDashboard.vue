<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Thu, 08 Sept 2022 10:30:19 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2022, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { debounce } from "lodash-es"
import { Head, Link, router } from "@inertiajs/vue3"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import {
	Chart as ChartJS,
	ArcElement,
	Tooltip,
	Legend,
	BarElement,
	CategoryScale,
	LinearScale,
} from "chart.js"
import { Bar, Doughnut } from "vue-chartjs"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import EmployeeAvatar from "@/Components/HumanResources/EmployeeAvatar.vue"
import { capitalize } from "@/Composables/capitalize"
import { useSecondsToMS } from "@/Composables/useFormatTime"
import { workplaceClock } from "@/Composables/useWorkplaceTime"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUserCheck, faUmbrellaBeach, faClock, faUserSlash, faBirthdayCake, faUsers, faBuilding, faSitemap, faArrowRight, faChevronLeft, faChevronRight, faChessClock, faStopwatch, faUserPlus, faNotesMedical, faCommentsAlt, faCalendarMinus, faCalendarAlt, faChartNetwork } from "@fal"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faUserCheck, faUmbrellaBeach, faClock, faUserSlash, faBirthdayCake, faUsers, faBuilding, faSitemap, faArrowRight, faChevronLeft, faChevronRight, faChessClock, faStopwatch, faUserPlus, faNotesMedical, faCommentsAlt, faCalendarMinus, faCalendarAlt, faChartNetwork)
ChartJS.register(ArcElement, Tooltip, Legend, BarElement, CategoryScale, LinearScale)

interface AttendanceRow {
	id: number
	employee_name: string
	job_title: string | null
	avatar: string | null
	start_at: string | null
	end_at: string | null
	notes: string | null
	is_open: boolean
	is_late: boolean
	working_duration: number
	breaks_duration: number
	clock_in_count: number
	clock_out_count: number
	route: { name: string; parameters: Record<string, unknown> }
}

interface BirthdayRow {
	id: number
	name: string
	job_title: string | null
	avatar: string | null
	day: number
	date_label: string
	is_today: boolean
}

interface StatCard {
	name: string
	stat: number
	color: string
	icon: [string, string]
	key?: string
	route?: { name: string; parameters: Record<string, unknown> }
}

interface PersonRow {
	id: number
	name: string
	job_title: string | null
	avatar: string | null
	detail: string | null
	route: { name: string; parameters: Record<string, unknown> }
}

interface QuickAction {
	label: string
	hint?: string
	icon: [string, string]
	route: { name: string; parameters: Record<string, unknown> }
}

interface LeaveOverviewDay {
	date: string
	label: string
	count: number
	is_today: boolean
}

interface LeavePeriod {
	label: string
	dates: string
	route: { name: string; parameters: Record<string, unknown> }
}

interface EmployeeLeave {
	id: number
	name: string
	avatar: string | null
	type_name: string
	type_color: string
	date_label: string
}

interface LeaveTypeSlice {
	name: string
	color: string
	count: number
	percentage: number
	route: { name: string; parameters: Record<string, unknown> }
}

interface AttendanceDate {
	date: string
	label: string
	is_today: boolean
	max_date: string
	route: { name: string; parameters: Record<string, unknown> }
}

const props = defineProps<{
	title: string
	pageHead: object
	stats: StatCard[]
	attendanceStats: StatCard[]
	quickActions: QuickAction[]
	attendance: AttendanceRow[]
	timezone?: string | null
	show: string | null
	showRoute: { name: string; parameters: Record<string, unknown> }
	people: PersonRow[]
	attendanceDate: AttendanceDate
	birthdays: BirthdayRow[]
	leaveOverview: LeaveOverviewDay[]
	leaveOverviewPeriod: LeavePeriod
	employeeLeaves: EmployeeLeave[]
	leaveTypes: { total: number; types: LeaveTypeSlice[] }
	leaveTypesPeriod: LeavePeriod
}>()

const leaveOverviewHref = computed(() => route(props.leaveOverviewPeriod.route.name, props.leaveOverviewPeriod.route.parameters))
const leaveTypesHref = computed(() => route(props.leaveTypesPeriod.route.name, props.leaveTypesPeriod.route.parameters))

const cardHeaderLinkClass =
	"group -mx-2 -mt-2 mb-3 flex items-start justify-between gap-2 rounded-md px-2 py-2 transition hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
const periodPillClass =
	"mt-1 inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700"

const toDateString = (date: Date) =>
	`${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const parseDateString = (value: string) => {
	const [year, month, day] = value.split("-").map(Number)
	return new Date(year, month - 1, day)
}

const selectedDate = ref<Date>(parseDateString(props.attendanceDate.date))
const maxDate = computed(() => parseDateString(props.attendanceDate.max_date))

watch(
	() => props.attendanceDate.date,
	(value) => {
		// A day still being clicked through wins over a page that has just arrived for an
		// older one, or the date would jump backwards under the cursor.
		if (pendingDate.value) {
			return
		}

		selectedDate.value = parseDateString(value)
	}
)

// The date under the arrows follows the clicks; the request waits until they stop, so
// stepping back a week is one load rather than seven.
const pendingDate = ref<string | null>(null)

const fetchDay = debounce((dateString: string) => {
	if (dateString === props.attendanceDate.date) {
		pendingDate.value = null

		return
	}

	router.get(
		route(props.attendanceDate.route.name, props.attendanceDate.route.parameters),
		{ date: dateString, ...(props.show ? { show: props.show } : {}) },
		{ preserveScroll: true, preserveState: true, onFinish: () => (pendingDate.value = null) }
	)
}, 500)

const goToDate = (date: Date) => {
	if (date > maxDate.value) {
		return
	}

	selectedDate.value = date
	pendingDate.value = toDateString(date)
	fetchDay(pendingDate.value)
}

const shownDate = computed(() => toDateString(selectedDate.value))
const isShowingToday = computed(() => shownDate.value === props.attendanceDate.max_date)

// The server's own label until the clicking has caught up with it, then the day being shown.
const shownLabel = computed(() =>
	shownDate.value === props.attendanceDate.date
		? props.attendanceDate.label
		: selectedDate.value.toLocaleDateString(dateLocale(), { weekday: "short", day: "numeric", month: "short", year: "2-digit" })
)

const showPeople = computed(() => ["annual", "sick", "absent"].includes(props.show ?? ""))
const visibleAttendance = computed(() =>
	props.show === "late" ? props.attendance.filter((row) => row.is_late) : props.attendance
)
const activeCard = computed(() => props.attendanceStats.find((card) => card.key === props.show))

const shiftDay = (days: number) => {
	const next = new Date(selectedDate.value)
	next.setDate(next.getDate() + days)

	goToDate(next)
}

const onDatePicked = (value: Date | null) => {
	if (!value) {
		return
	}

	goToDate(value)
}

const leaveOverviewData = computed(() => ({
	labels: props.leaveOverview.map((d) => d.label),
	datasets: [
		{
			label: ctrans("Employees"),
			data: props.leaveOverview.map((d) => d.count),
			backgroundColor: props.leaveOverview.map((d) => (d.is_today ? "#10b981" : "#e5e7eb")),
			borderRadius: 6,
			maxBarThickness: 34,
		},
	],
}))

const leaveOverviewOptions = {
	responsive: true,
	maintainAspectRatio: false,
	onClick: (_event: unknown, elements: unknown[]) => {
		if (elements.length) {
			router.visit(leaveOverviewHref.value)
		}
	},
	onHover: (event: any, elements: unknown[]) => {
		const target = event?.native?.target as HTMLElement | undefined
		if (target) {
			target.style.cursor = elements.length ? "pointer" : "default"
		}
	},
	plugins: {
		legend: { display: false },
		tooltip: {
			callbacks: {
				label: (context: any) => `${context.parsed.y} ${ctrans("Employees")}`,
				footer: () => ctrans("Click for details"),
			},
		},
	},
	scales: {
		x: { grid: { display: false } },
		y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: "rgba(0,0,0,0.05)" } },
	},
}

const leaveTypesData = computed(() => ({
	labels: props.leaveTypes.types.map((t) => t.name),
	datasets: [
		{
			data: props.leaveTypes.types.map((t) => t.count),
			backgroundColor: props.leaveTypes.types.map((t) => t.color),
			borderWidth: 0,
			hoverOffset: 6,
		},
	],
}))

const leaveTypesOptions = {
	responsive: true,
	maintainAspectRatio: false,
	cutout: "70%",
	plugins: {
		legend: { display: false },
		tooltip: {
			callbacks: {
				label: (context: any) => `${context.label}: ${context.parsed}`,
			},
		},
	},
}

const iconColors: Record<string, { icon: string; bg: string }> = {
	indigo: { icon: "text-[var(--app-accent)]", bg: "bg-[var(--app-accent-soft)]" },
	teal: { icon: "text-teal-500", bg: "bg-teal-50" },
	purple: { icon: "text-purple-500", bg: "bg-purple-50" },
	green: { icon: "text-green-500", bg: "bg-green-50" },
	blue: { icon: "text-blue-500", bg: "bg-blue-50" },
	amber: { icon: "text-amber-500", bg: "bg-amber-50" },
	red: { icon: "text-red-500", bg: "bg-red-50" },
	sky: { icon: "text-sky-500", bg: "bg-sky-50" },
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead"></PageHeading>

	<!-- Left: row 1 (6 overview) + row 2 (4 attendance) · Right: Quick actions spanning both rows -->
	<div class="flex flex-col gap-4 px-4 pt-4 xl:flex-row xl:items-stretch">
		<div class="flex flex-1 flex-col gap-4">
			<dl class="grid grid-cols-3 divide-x divide-gray-100 overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-100 md:grid-cols-6">
				<component
					:is="card.route ? Link : 'div'"
					v-for="card in stats"
					:key="card.name"
					:href="card.route ? route(card.route.name, card.route.parameters) : undefined"
					class="flex items-center gap-2 px-3 py-2 text-xs"
					:class="card.route ? 'hover:bg-gray-50' : ''">
					<FontAwesomeIcon :icon="card.icon" :class="iconColors[card.color]?.icon ?? 'text-gray-400'" fixed-width />
					<dt class="truncate text-gray-500">{{ card.name }}</dt>
					<dd class="ml-auto font-semibold tabular-nums text-gray-800">{{ card.stat }}</dd>
				</component>
			</dl>

			<div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
				<Link
					v-for="card in attendanceStats"
					:key="card.name"
					:href="route(card.route.name, card.route.parameters)"
					preserve-scroll
					class="overflow-hidden rounded-xl bg-white px-4 py-3 shadow-sm ring-1 transition hover:bg-gray-50"
					:class="card.key === show ? 'ring-2 ring-[var(--app-accent)]' : 'ring-gray-100'">
					<dd class="text-2xl font-bold tracking-tight text-gray-800">{{ card.stat }}</dd>
					<dt class="mt-0.5 flex items-center gap-1.5 truncate text-sm font-medium text-gray-500">
						<FontAwesomeIcon :icon="card.icon" :class="iconColors[card.color]?.icon ?? 'text-gray-400'" fixed-width />
						{{ card.name }}
					</dt>
				</Link>
			</div>
		</div>

		<div class="flex shrink-0 flex-col overflow-hidden justify-center rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-100 xl:w-[30rem]">
			<div class="grid grid-cols-2 gap-2">
				<Link
					v-for="action in quickActions"
					:key="action.label"
					:href="route(action.route.name, action.route.parameters)"
					class="flex min-w-0 items-center gap-2 whitespace-nowrap rounded-lg border border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] px-3 py-2 text-sm font-medium text-[var(--app-accent-strong)] transition hover:border-[var(--app-accent)] hover:bg-[var(--app-accent-soft)] hover:text-[var(--app-accent-deep)]">
					<FontAwesomeIcon :icon="action.icon" class="text-[var(--app-accent)]" fixed-width />
					{{ action.label }}
					<span v-if="action.hint" class="truncate text-xs font-normal text-[var(--app-accent)]">{{ action.hint }}</span>
				</Link>
			</div>
		</div>
	</div>

	<!-- Today's attendance (full width) -->
	<div class="mt-6 px-4 pb-6">
		<div class="bg-white shadow-sm rounded-lg ring-1 ring-gray-100 p-4">
			<div class="flex flex-wrap items-center justify-between gap-3 mb-4">
				<div>
					<h2 class="text-lg font-bold text-gray-800">
						<template v-if="activeCard">{{ activeCard.name }}</template>
						<template v-else>{{ isShowingToday ? ctrans("Today's attendance") : ctrans("Attendance") }}</template>
						<Link v-if="show" :href="route(showRoute.name, showRoute.parameters)" preserve-scroll class="ml-2 text-xs font-medium text-[var(--app-accent)] hover:underline">
							{{ ctrans("Show all") }}
						</Link>
					</h2>
					<p class="text-xs text-gray-500">
						{{ shownLabel }} · {{ ctrans("earliest arrivals first") }}
					</p>
				</div>
				<div class="flex items-center gap-2">
					<button
						type="button"
						class="flex h-8 w-8 items-center justify-center rounded-md text-gray-500 ring-1 ring-gray-200 transition hover:bg-gray-50"
						:title="ctrans('Previous day')"
						@click="shiftDay(-1)">
						<FontAwesomeIcon :icon="faChevronLeft" fixed-width />
					</button>
					<DatePicker
						v-model="selectedDate"
						dateFormat="dd M yy"
						showIcon
						iconDisplay="input"
						:maxDate="maxDate"
						size="small"
						class="w-36 text-sm"
						@update:modelValue="onDatePicked" />
					<button
						type="button"
						class="flex h-8 w-8 items-center justify-center rounded-md text-gray-500 ring-1 ring-gray-200 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40"
						:title="ctrans('Next day')"
						:disabled="isShowingToday"
						@click="shiftDay(1)">
						<FontAwesomeIcon :icon="faChevronRight" fixed-width />
					</button>
					<button
						v-if="!isShowingToday"
						type="button"
						class="rounded-md px-3 py-1.5 text-sm font-medium text-[var(--app-accent)] ring-1 ring-[var(--app-accent-muted)] transition hover:bg-[var(--app-accent-soft)]"
						@click="goToDate(maxDate)">
						{{ ctrans("Today") }}
					</button>
					<span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">
						{{ attendance.length }} {{ ctrans("present") }}
					</span>
				</div>
			</div>

			<div v-if="showPeople" class="overflow-x-auto">
				<table class="w-full text-sm">
					<thead>
						<tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 border-b border-gray-200">
							<th class="py-2 pr-3">{{ ctrans("Name") }}</th>
							<th class="py-2 px-3">{{ ctrans("Details") }}</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-for="row in people" :key="row.id" class="hover:bg-gray-50">
							<td class="py-2 pr-3">
								<div class="flex items-center gap-3">
									<EmployeeAvatar :name="row.name" :image="row.avatar" size="sm" class="!h-9 !w-9" />
									<div class="min-w-0">
										<Link
											:href="route(row.route.name, row.route.parameters)"
											class="block font-medium text-gray-900 hover:text-[var(--app-accent)] hover:underline truncate">
											{{ row.name }}
										</Link>
										<div class="text-xs text-gray-500 truncate">{{ row.job_title || "—" }}</div>
									</div>
								</div>
							</td>
							<td class="py-2 px-3 text-gray-500">{{ row.detail || "—" }}</td>
						</tr>
						<tr v-if="people.length === 0">
							<td colspan="2" class="py-10 text-center text-gray-400">{{ ctrans("No one.") }}</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div v-else class="overflow-x-auto">
				<table class="w-full text-sm">
					<thead>
						<tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 border-b border-gray-200">
							<th class="py-2 pr-3">{{ ctrans("Name") }}</th>
							<th class="py-2 px-3">{{ ctrans("Start At") }}</th>
							<th class="py-2 px-3">{{ ctrans("End At") }}</th>
							<th class="py-2 px-3">{{ ctrans("Status") }}</th>
							<th class="py-2 px-3">{{ ctrans("Notes") }}</th>
							<th class="py-2 px-3 text-right">{{ ctrans("Working") }}</th>
							<th class="py-2 px-3 text-right">{{ ctrans("Breaks") }}</th>
							<th class="py-2 px-3 text-center">{{ ctrans("Clock In") }}</th>
							<th class="py-2 pl-3 text-center">{{ ctrans("Clock Out") }}</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-for="row in visibleAttendance" :key="row.id" class="hover:bg-gray-50">
							<td class="py-2 pr-3">
								<div class="flex items-center gap-3">
									<EmployeeAvatar :name="row.employee_name" :image="row.avatar" size="sm" class="!h-9 !w-9" />
									<div class="min-w-0">
										<Link
											:href="route(row.route.name, row.route.parameters)"
											class="block font-medium text-gray-900 hover:text-[var(--app-accent)] hover:underline truncate">
											{{ row.employee_name }}
										</Link>
										<div class="text-xs text-gray-500 truncate">{{ row.job_title || "—" }}</div>
									</div>
								</div>
							</td>
							<td class="py-2 px-3 whitespace-nowrap text-gray-700" :class="{ 'text-red-600 font-medium': row.is_late }">
								{{ workplaceClock(row.start_at, timezone) }}
							</td>
							<td class="py-2 px-3 whitespace-nowrap text-gray-700">
								<span v-if="row.is_open" class="text-blue-500 italic">{{ ctrans("Still working") }}</span>
								<span v-else>{{ workplaceClock(row.end_at, timezone) }}</span>
							</td>
							<td class="py-2 px-3">
								<span v-if="row.is_late" class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">
									{{ ctrans("Late") }}
								</span>
								<span v-else-if="row.is_open" class="inline-flex items-center rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800">
									{{ ctrans("Working") }}
								</span>
								<span v-else class="inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">
									{{ ctrans("On time") }}
								</span>
							</td>
							<td class="py-2 px-3 text-gray-500 max-w-[14rem] truncate">{{ row.notes || "—" }}</td>
							<td class="py-2 px-3 text-right whitespace-nowrap text-gray-700">{{ useSecondsToMS(row.working_duration) }}</td>
							<td class="py-2 px-3 text-right whitespace-nowrap text-gray-500">{{ useSecondsToMS(row.breaks_duration) }}</td>
							<td class="py-2 px-3 text-center text-gray-700">{{ row.clock_in_count }}</td>
							<td class="py-2 pl-3 text-center text-gray-700">{{ row.clock_out_count }}</td>
						</tr>
						<tr v-if="visibleAttendance.length === 0">
							<td colspan="9" class="py-10 text-center text-gray-400">
								{{ ctrans("No one has clocked in yet today.") }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<div class="grid grid-cols-1 gap-5 px-4 pb-8 md:grid-cols-2 xl:grid-cols-4">
		<!-- Leave overview -->
		<div class="bg-white shadow-sm rounded-lg ring-1 ring-gray-100 p-4 flex flex-col">
			<Link :href="leaveOverviewHref" :class="cardHeaderLinkClass" :title="ctrans('View leave details')">
				<span class="min-w-0">
					<h2 class="text-lg font-bold text-gray-800 group-hover:text-[var(--app-accent-strong)]">{{ ctrans("Leave overview") }}</h2>
					<span :class="periodPillClass">
						<FontAwesomeIcon :icon="faCalendarAlt" class="text-gray-500" fixed-width aria-hidden="true" />
						{{ leaveOverviewPeriod.label }} · {{ leaveOverviewPeriod.dates }}
					</span>
				</span>
				<FontAwesomeIcon :icon="faArrowRight" class="mt-1.5 shrink-0 text-gray-400 group-hover:text-[var(--app-accent)]" fixed-width aria-hidden="true" />
			</Link>
			<p class="mb-2 text-xs text-gray-500">{{ ctrans("Employees on approved leave each day") }}</p>
			<div class="h-56">
				<Bar :data="leaveOverviewData" :options="leaveOverviewOptions" />
			</div>
		</div>

		<!-- Employee leaves -->
		<div class="bg-white shadow-sm rounded-lg ring-1 ring-gray-100 p-4 flex flex-col">
			<h2 class="text-lg font-bold text-gray-800 mb-3">{{ ctrans("Employee leaves") }}</h2>
			<ul v-if="employeeLeaves.length" class="divide-y divide-gray-100 max-h-64 overflow-y-auto pr-1">
				<li v-for="leave in employeeLeaves" :key="leave.id" class="flex items-center gap-3 py-2.5">
					<EmployeeAvatar :name="leave.name" :image="leave.avatar" size="sm" />
					<div class="min-w-0 flex-1">
						<div class="font-medium text-gray-900 truncate">{{ leave.name }}</div>
						<div class="text-xs font-medium truncate" :style="{ color: leave.type_color }">{{ leave.type_name }}</div>
					</div>
					<div class="text-xs text-gray-500 whitespace-nowrap">{{ leave.date_label }}</div>
				</li>
			</ul>
			<div v-else class="flex-1 flex items-center justify-center py-10 text-center text-gray-400 text-sm">
				{{ ctrans("No upcoming leaves.") }}
			</div>
		</div>

		<!-- Leave types -->
		<div class="bg-white shadow-sm rounded-lg ring-1 ring-gray-100 p-4 flex flex-col">
			<Link :href="leaveTypesHref" :class="cardHeaderLinkClass" :title="ctrans('View leave details')">
				<span class="min-w-0">
					<h2 class="text-lg font-bold text-gray-800 group-hover:text-[var(--app-accent-strong)]">{{ ctrans("Leave types") }}</h2>
					<span :class="periodPillClass">
						<FontAwesomeIcon :icon="faCalendarAlt" class="text-gray-500" fixed-width aria-hidden="true" />
						{{ leaveTypesPeriod.label }} · {{ leaveTypesPeriod.dates }}
					</span>
				</span>
				<FontAwesomeIcon :icon="faArrowRight" class="mt-1.5 shrink-0 text-gray-400 group-hover:text-[var(--app-accent)]" fixed-width aria-hidden="true" />
			</Link>
			<div class="relative h-40 w-40 mx-auto shrink-0">
				<Doughnut v-if="leaveTypes.total > 0" :data="leaveTypesData" :options="leaveTypesOptions" class="relative z-10" />
				<div v-else class="flex h-full w-full items-center justify-center rounded-full border-8 border-gray-100" />
				<div class="pointer-events-none absolute inset-0 z-0 flex flex-col items-center justify-center">
					<span class="text-3xl font-bold text-gray-800">{{ leaveTypes.total }}</span>
					<span class="text-xs text-gray-400">{{ ctrans("Employees") }}</span>
				</div>
			</div>
			<div class="mt-4 space-y-1 max-h-40 overflow-y-auto p-0.5 pr-1">
				<Link
					v-for="type in leaveTypes.types"
					:key="type.name"
					:href="route(type.route.name, type.route.parameters)"
					:title="ctrans('Show approved :type requests', { type: type.name })"
					class="flex cursor-pointer items-center justify-between gap-3 rounded-md px-1.5 py-1 text-sm transition hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]">
					<div class="flex min-w-0 items-center gap-2">
						<span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-semibold text-white" :style="{ backgroundColor: type.color }">
							{{ type.percentage }}%
						</span>
						<span class="truncate text-gray-700">{{ type.name }}</span>
					</div>
					<span class="whitespace-nowrap text-gray-500">
						{{ type.count }} {{ type.count === 1 ? ctrans("employee") : ctrans("employees") }}
					</span>
				</Link>
				<div v-if="leaveTypes.types.length === 0" class="py-6 text-center text-gray-400 text-sm">
					{{ ctrans("No leaves this month.") }}
				</div>
			</div>
		</div>

		<!-- Birthdays this month (beside Leave types) -->
		<div class="bg-white shadow-sm rounded-lg ring-1 ring-gray-100 p-4 flex flex-col">
			<div class="flex items-center gap-2 mb-3">
				<FontAwesomeIcon :icon="faBirthdayCake" class="text-pink-500" fixed-width />
				<h2 class="text-lg font-bold text-gray-800">{{ ctrans("Birthdays this month") }}</h2>
			</div>

			<ul v-if="birthdays.length" class="max-h-64 space-y-1 overflow-y-auto overflow-x-hidden">
				<li
					v-for="person in birthdays"
					:key="person.id"
					class="flex items-center gap-3 rounded-md px-2 py-2"
					:class="person.is_today ? 'bg-pink-50 ring-1 ring-inset ring-pink-200' : person.day < new Date().getDate() ? 'opacity-60' : ''">
					<EmployeeAvatar :name="person.name" :image="person.avatar" size="sm" />
					<div class="min-w-0 flex-1">
						<div class="truncate text-sm font-medium text-gray-900">{{ person.name }}</div>
						<div class="truncate text-xs text-gray-500">{{ person.job_title || "—" }}</div>
					</div>
					<div class="flex shrink-0 flex-col items-end gap-0.5">
						<span class="whitespace-nowrap text-sm font-medium tabular-nums text-gray-700">{{ person.date_label }}</span>
						<span v-if="person.is_today" class="rounded-full bg-pink-500 px-2 py-px text-[10px] font-semibold uppercase tracking-wide text-white">🎂 {{ ctrans("Today") }}</span>
					</div>
				</li>
			</ul>
			<div v-else class="flex-1 flex items-center justify-center py-10 text-center text-gray-400 text-sm">
				{{ ctrans("No birthdays this month.") }}
			</div>
		</div>
	</div>
</template>
