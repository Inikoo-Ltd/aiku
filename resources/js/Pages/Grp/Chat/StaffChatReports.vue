<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 26 Nov 2026 04:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { computed } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Table from "@/Components/Table/Table.vue"
import EdgeRequestSankey from "@/Components/Web/EdgeRequestSankey.vue"
import VerbaAssistantReport, { type AssistantReport } from "@/Components/Messaging/VerbaAssistantReport.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faComments, faUsers, faReply, faPhone, faClock, faUserFriends, faArrowUp, faArrowDown, faVideo, faDesktop, faChartLine, faHashtag } from "@fal"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faComments, faUsers, faReply, faPhone, faClock, faUserFriends, faArrowUp, faArrowDown, faVideo, faDesktop, faChartLine, faSlack, faHashtag)

type Totals = {
	messages: number
	people: number
	conversations: number
	direct_messages: number
	group_messages: number
	task_messages: number
	record_messages: number
	reply_median_seconds: number | null
	calls: number
	answered: number
	missed: number
	declined: number
	cancelled: number
	voice: number
	video: number
	screen: number
	meetings: number
	people_per_call: number | null
	answer_median_seconds: number | null
	call_median_seconds: number | null
	talk_minutes: number
	person_minutes: number
	quality_measured: number
	quality_rtt_ms: number | null
	quality_rtt_max_ms: number | null
	quality_loss_pct: number | null
	quality_not_direct: number
	quality_poor_pct: number | null
	slack_messages: number
	slack_from_aiku: number
	slack_people: number
}

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	periods: number[]
	report: {
		days: number
		by: "day" | "week"
		from: string
		to: string
		current: Totals
		previous: Totals
		series: Record<"messages" | "people" | "task_messages" | "task_people" | "record_messages" | "record_people" | "slack_messages" | "slack_people" | "calls" | "answered" | "missed" | "talk_minutes" | "slack_dm_verba" | "slack_dm_slack" | "slack_desk_verba" | "slack_desk_slack", number[]> & { buckets: string[] }
		organisation_calls: { organisations: string[] | null; calls: number; minutes: number }[]
	}
	people: object
	assistant: AssistantReport | null
	joining: object | null
	joining_status: string | null
	joining_summary: null | {
		people: Record<"main_private" | "main_channels" | "other_workspace" | "asked_link" | "not_in_slack" | "later" | "not_yet", number>
		main_workspace: string
		other_workspaces: string
	}
	ops_deadline: null | {
		deadline: string | null
		rehearsal_from: string | null
		waiting: number
		dates: string[]
		series: Record<"ops_bar_shown" | "ops_panel_shown" | "ops_not_now" | "ops_cant_connect" | "agreed" | "connected" | "failed", number[]>
	}
	ops_waiting: object | null
}>()

const VERBA = "#7c5cff"
const SLACK = "#e8a33d"
const TASKS = "#2a78d6"
const ASK = "#db2777"
const ANSWERED = "#14c2a3"
const MISSED = "#ef4444"

const locale = useLocaleStore()

const reload = (changes: { days?: number; by?: string }) => {
	const next = { days: props.report.days, by: props.report.by, ...changes }
	router.get(route("grp.chat.staff.reports"), next, { preserveScroll: true })
}

const periodModel = computed({ get: () => props.report.days, set: (days: number) => reload({ days, by: days > 30 ? "week" : "day" }) })
const byModel = computed({ get: () => props.report.by, set: (by: string) => reload({ by }) })
const periodOptions = computed(() => props.periods.map((days) => ({ label: ctrans(":count days", { count: days }), value: days })))
const byOptions = computed(() => [
	{ label: ctrans("Daily"), value: "day" },
	{ label: ctrans("Weekly"), value: "week" },
])

const duration = (seconds: number | null) => {
	if (seconds === null) {
		return "—"
	}
	if (seconds < 60) {
		return `${seconds}s`
	}
	if (seconds < 3600) {
		return `${Math.floor(seconds / 60)}m ${seconds % 60}s`
	}
	return `${Math.floor(seconds / 3600)}h ${Math.round((seconds % 3600) / 60)}m`
}
const minutes = (value: number) => (value < 60 ? `${value}m` : `${Math.floor(value / 60)}h ${value % 60}m`)

const change = (current: number | null, previous: number | null) => {
	if (current === null || previous === null || previous === 0) {
		return null
	}
	return Math.round(((current - previous) / previous) * 100)
}

const current = computed(() => props.report.current)
const previous = computed(() => props.report.previous)
const verbaShare = computed(() => {
	const total = current.value.messages + current.value.slack_messages
	return total ? Math.round((current.value.messages / total) * 100) : null
})

const joiningHref = (status?: string) => route("grp.chat.staff.reports", { days: props.report.days, by: props.report.by, ...(status ? { joining_status: status } : {}) })

const outcomeLabel = (outcome: string) => ({
	connected: ctrans("Connected"),
	not_connected: ctrans("Not connected"),
	main_private: ctrans(":workspace, everything", { workspace: props.joining_summary?.main_workspace ?? "" }),
	main_channels: ctrans(":workspace, channels only", { workspace: props.joining_summary?.main_workspace ?? "" }),
	other_workspace: props.joining_summary?.other_workspaces ?? "",
	asked_link: ctrans("Asked to be linked"),
	not_in_slack: ctrans("Not in Slack"),
	later: ctrans("Chose Not now"),
	not_yet: ctrans("Not yet"),
} as Record<string, string>)[outcome] ?? outcome

const outcomeClass = (outcome: string) => ({
	main_private: "text-green-700",
	main_channels: "text-green-700",
	other_workspace: "text-green-700",
	not_in_slack: "text-gray-600",
	asked_link: "text-amber-700",
	later: "text-amber-700",
	not_yet: "text-red-600",
} as Record<string, string>)[outcome] ?? ""

const joiningFlow = computed(() => {
	const people = props.joining_summary?.people
	if (!people) {
		return { nodes: [], links: [], total: 0 }
	}
	const node = (id: string, value: number, color: string, column: number) => ({ id, label: outcomeLabel(id), value, color, column, href: joiningHref(id) })
	const accepted = { note: ctrans("Accepted"), outcome: "hit" as const }
	const connected = [
		{ ...node("main_private", people.main_private, VERBA, 2), ...accepted },
		{ ...node("main_channels", people.main_channels, "#2a78d6", 2), ...accepted },
		{ ...node("other_workspace", people.other_workspace, ANSWERED, 2), ...accepted },
	]
	const notConnected = [
		node("asked_link", people.asked_link, SLACK, 2),
		node("not_in_slack", people.not_in_slack, "#6b7280", 2),
		node("later", people.later, "#eb6834", 2),
		node("not_yet", people.not_yet, MISSED, 2),
	]
	const sum = (nodes: { value: number }[]) => nodes.reduce((total, { value }) => total + value, 0)
	const total = sum(connected) + sum(notConnected)
	const groups = [node("connected", sum(connected), "#16a34a", 1), node("not_connected", sum(notConnected), "#f87171", 1)]
	return {
		total,
		nodes: [{ id: "all", label: ctrans("People"), value: total, color: "#9ca3af", column: 0, href: joiningHref() }, ...groups, ...connected, ...notConnected],
		links: [
			...groups.map(({ id, value }) => ({ source: "all", target: id, value })),
			...connected.map(({ id, value }) => ({ source: "connected", target: id, value })),
			...notConnected.map(({ id, value }) => ({ source: "not_connected", target: id, value })),
		],
	}
})

const cards = computed(() => [
	{ key: "messages", label: ctrans("Verbs sent"), icon: "fal fa-comments", value: locale.number(current.value.messages), change: change(current.value.messages, previous.value.messages), note: ctrans(":count chats", { count: current.value.conversations }) },
	{ key: "people", label: ctrans("People writing"), icon: "fal fa-users", value: locale.number(current.value.people), change: change(current.value.people, previous.value.people), note: ctrans(":count on Slack", { count: current.value.slack_people }) },
	{ key: "reply", label: ctrans("Typical reply time"), icon: "fal fa-reply", value: duration(current.value.reply_median_seconds), change: change(current.value.reply_median_seconds, previous.value.reply_median_seconds), lowerIsBetter: true, note: ctrans("median, from a message to the other person's answer") },
	{ key: "calls", label: ctrans("Calls"), icon: "fal fa-phone", value: locale.number(current.value.calls), change: change(current.value.calls, previous.value.calls), note: ctrans(":answered answered, :missed missed", { answered: current.value.answered, missed: current.value.missed + current.value.declined }) },
	{ key: "talk", label: ctrans("Time in calls"), icon: "fal fa-clock", value: minutes(current.value.talk_minutes), change: change(current.value.talk_minutes, previous.value.talk_minutes), note: ctrans(":time counting every person", { time: minutes(current.value.person_minutes) }) },
	{ key: "share", label: ctrans("Verba share"), icon: "fab fa-slack", value: verbaShare.value === null ? "—" : `${verbaShare.value}%`, change: null, note: ctrans("of messages, against :count on Slack", { count: locale.number(current.value.slack_messages) }) },
])

const isEmpty = computed(() => current.value.messages + current.value.task_messages + current.value.record_messages + current.value.calls + current.value.slack_messages === 0)

const bucketLabel = (bucket: string) => useFormatTime(bucket, { formatTime: props.report.by === "week" ? "d MMM" : "EEE d MMM" })
const labels = computed(() => props.report.series.buckets.map(bucketLabel))

type TooltipContext = {
	chart: { canvas: HTMLCanvasElement }
	tooltip: { opacity: number; caretX: number; caretY: number; title: string[]; dataPoints: { dataset: { label: string; borderColor: string }; raw: unknown }[] }
}
const tableTooltip = ({ chart, tooltip }: TooltipContext) => {
	const parent = chart.canvas.parentNode as HTMLElement
	let element = parent.querySelector<HTMLDivElement>(".verba-tooltip")
	if (!element) {
		element = document.createElement("div")
		element.className = "verba-tooltip pointer-events-none absolute z-10 rounded-md border border-gray-200 bg-white px-3 py-2 text-xs shadow-lg transition-opacity"
		parent.style.position = "relative"
		parent.appendChild(element)
	}
	if (tooltip.opacity === 0) {
		element.style.opacity = "0"
		return
	}
	const cell = (text: string, className = "") => Object.assign(document.createElement("td"), { textContent: text, className })
	const table = document.createElement("table")
	table.className = "tabular-nums"
	for (const point of tooltip.dataPoints) {
		const row = table.insertRow()
		const swatch = document.createElement("td")
		swatch.className = "pr-1.5"
		const box = document.createElement("span")
		box.className = "inline-block h-2.5 w-2.5 rounded-sm"
		box.style.backgroundColor = point.dataset.borderColor
		swatch.appendChild(box)
		row.append(swatch, cell(point.dataset.label, "whitespace-nowrap pr-4 text-gray-700"), cell(locale.number(Number(point.raw)), "whitespace-nowrap text-right font-medium text-gray-900"))
	}
	const title = Object.assign(document.createElement("div"), { textContent: tooltip.title[0] ?? "", className: "mb-1.5 font-semibold text-gray-800" })
	element.replaceChildren(title, table)
	const left = tooltip.caretX + 16 + element.offsetWidth > parent.clientWidth ? tooltip.caretX - element.offsetWidth - 16 : tooltip.caretX + 16
	element.style.left = `${Math.max(0, left)}px`
	element.style.top = `${Math.max(0, Math.min(tooltip.caretY - element.offsetHeight / 2, parent.clientHeight - element.offsetHeight))}px`
	element.style.opacity = "1"
}

const line = (label: string, data: number[], colour: string) => ({
	label,
	data,
	borderColor: colour,
	backgroundColor: colour,
	borderWidth: 1.5,
	fill: false,
	tension: 0,
	pointRadius: data.length > 40 ? 0 : 2.5,
	pointHoverRadius: 4,
})

const chartOptions = {
	responsive: true,
	maintainAspectRatio: false,
	interaction: { mode: "index", intersect: false },
	plugins: {
		legend: { position: "bottom", labels: { boxWidth: 12, color: "#4b5563" } },
		tooltip: { enabled: false, external: tableTooltip },
	},
	scales: {
		x: { grid: { display: false }, ticks: { color: "#6b7280", maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
		y: { beginAtZero: true, grid: { color: "#f3f4f6" }, ticks: { color: "#6b7280", precision: 0 } },
	},
}

const messagesChart = computed(() => ({
	labels: labels.value,
	datasets: [line(ctrans("Verba"), props.report.series.messages, VERBA), line(ctrans("Task chats"), props.report.series.task_messages, TASKS), line(ctrans("V·Ops"), props.report.series.record_messages, ASK), line(ctrans("Slack"), props.report.series.slack_messages, SLACK)],
}))
const peopleChart = computed(() => ({
	labels: labels.value,
	datasets: [line(ctrans("Verba"), props.report.series.people, VERBA), line(ctrans("Task chats"), props.report.series.task_people, TASKS), line(ctrans("V·Ops"), props.report.series.record_people, ASK), line(ctrans("Slack"), props.report.series.slack_people, SLACK)],
}))
const opsToday = (event: keyof NonNullable<typeof props.ops_deadline>["series"]) => props.ops_deadline?.series[event].at(-1) ?? 0
const opsCards = computed(() => props.ops_deadline ? [
	{ key: "waiting", label: ctrans("Still to connect"), value: props.ops_deadline.waiting, tone: props.ops_deadline.waiting ? "text-red-600" : "text-green-600" },
	{ key: "connected", label: ctrans("Connected today"), value: opsToday("connected"), tone: "text-green-600" },
	{ key: "panel", label: ctrans("Saw the panel today"), value: opsToday("ops_panel_shown"), tone: "text-gray-900" },
	{ key: "not_now", label: ctrans("Not now today"), value: opsToday("ops_not_now"), tone: "text-gray-900" },
	{ key: "cant", label: ctrans("Can't connect today"), value: opsToday("ops_cant_connect"), tone: "text-gray-900" },
	{ key: "failed", label: ctrans("Failed today"), value: opsToday("failed"), tone: opsToday("failed") ? "text-red-600" : "text-gray-900" },
] : [])
const opsChartOptions = { ...chartOptions, scales: { ...chartOptions.scales, x: { ...chartOptions.scales.x, ticks: { ...chartOptions.scales.x.ticks, autoSkip: false, maxTicksLimit: 14 } } } }
const opsChart = computed(() => ({
	labels: (props.ops_deadline?.dates ?? []).map((day) => useFormatTime(day, { formatTime: "EEE d MMM" })),
	datasets: props.ops_deadline ? [
		line(ctrans("Saw the red bar"), props.ops_deadline.series.ops_bar_shown, SLACK),
		line(ctrans("Saw the panel"), props.ops_deadline.series.ops_panel_shown, VERBA),
		line(ctrans("Not now"), props.ops_deadline.series.ops_not_now, "#9ca3af"),
		line(ctrans("Can't connect"), props.ops_deadline.series.ops_cant_connect, ASK),
		line(ctrans("Connected"), props.ops_deadline.series.connected, ANSWERED),
		line(ctrans("Failed"), props.ops_deadline.series.failed, MISSED),
	] : [],
}))
const sum = (values: number[] | undefined) => (values ?? []).reduce((total, value) => total + value, 0)
const typedInVerbaShare = computed(() => {
	const verba = sum(props.report.series.slack_dm_verba) + sum(props.report.series.slack_desk_verba)
	const all = verba + sum(props.report.series.slack_dm_slack) + sum(props.report.series.slack_desk_slack)
	return all ? Math.round((verba / all) * 1000) / 10 : null
})
const typedWhereChart = computed(() => ({
	labels: labels.value,
	datasets: [
		line(ctrans("DMs typed in Verba"), props.report.series.slack_dm_verba ?? [], VERBA),
		line(ctrans("DMs typed in Slack"), props.report.series.slack_dm_slack ?? [], SLACK),
		line(ctrans("V·Desks typed in Verba"), props.report.series.slack_desk_verba ?? [], "#b9a8ff"),
		line(ctrans("V·Desks typed in Slack"), props.report.series.slack_desk_slack ?? [], "#f3cd8f"),
	],
}))
const callsChart = computed(() => ({
	labels: labels.value,
	datasets: [line(ctrans("Answered"), props.report.series.answered, ANSWERED), line(ctrans("Missed or declined"), props.report.series.missed, MISSED), line(ctrans("Minutes talking"), props.report.series.talk_minutes, VERBA)],
}))

const callFacts = computed(() => [
	{ label: ctrans("Typical wait to answer"), value: duration(current.value.answer_median_seconds) },
	{ label: ctrans("Typical call length"), value: duration(current.value.call_median_seconds) },
	{ label: ctrans("People per answered call"), value: current.value.people_per_call === null ? "—" : locale.number(current.value.people_per_call) },
	{ label: ctrans("Meetings (3 or more people)"), value: locale.number(current.value.meetings) },
	{ label: ctrans("Voice"), value: locale.number(current.value.voice), icon: "fal fa-phone" },
	{ label: ctrans("Video"), value: locale.number(current.value.video), icon: "fal fa-video" },
	{ label: ctrans("Screen share"), value: locale.number(current.value.screen), icon: "fal fa-desktop" },
	{ label: ctrans("Cancelled before an answer"), value: locale.number(current.value.cancelled) },
	{ label: ctrans("Delay (round trip)"), value: current.value.quality_rtt_ms === null ? "—" : ctrans(":avg ms, worst :max ms", { avg: locale.number(current.value.quality_rtt_ms), max: locale.number(current.value.quality_rtt_max_ms ?? 0) }) },
	{ label: ctrans("Packets lost"), value: current.value.quality_loss_pct === null ? "—" : `${locale.number(current.value.quality_loss_pct)}%` },
	{ label: ctrans("Time on a poor connection"), value: current.value.quality_poor_pct === null ? "—" : `${locale.number(current.value.quality_poor_pct)}%` },
	{ label: ctrans("People not on the direct path"), value: ctrans(":count of :total measured", { count: locale.number(current.value.quality_not_direct), total: locale.number(current.value.quality_measured) }) },
])

const organisationCallsLabel = (organisations: string[] | null) => {
	if (organisations === null) {
		return ctrans("Other calls")
	}
	return organisations.length === 1 ? ctrans("Inside :organisation", { organisation: organisations[0] }) : organisations.join(" ↔ ")
}

const chatFacts = computed(() => [
	{ label: ctrans("Chats with messages"), value: locale.number(current.value.conversations) },
	{ label: ctrans("Verbs in 1:1 chats"), value: locale.number(current.value.direct_messages) },
	{ label: ctrans("Verbs in private V·Desks"), value: locale.number(current.value.group_messages) },
	{ label: ctrans("Messages in task chats"), value: locale.number(current.value.task_messages) },
	{ label: ctrans("Messages in V·Ops chats"), value: locale.number(current.value.record_messages) },
	{ label: ctrans("Slack messages sent from aiku"), value: locale.number(current.value.slack_from_aiku) },
])
</script>

<template>
	<div class="min-h-full bg-[var(--vx-soft,#f5f3f5)]">
		<Head :title="capitalize(title)" />
		<div class="verba-stats-heading bg-[var(--vx-sidebar,#3f0e40)] text-[var(--vx-sidebar-strong,#ffffff)]">
			<PageHeading :data="pageHead" />
		</div>

		<div class="space-y-5 px-4 pb-8 pt-4">
			<div class="flex flex-wrap items-center gap-3">
				<SegmentedToggle v-model="periodModel" :options="periodOptions" :aria-label="ctrans('Period')" />
				<SegmentedToggle v-model="byModel" :options="byOptions" :aria-label="ctrans('Group by')" />
				<span class="text-xs text-gray-500">
					{{ ctrans(":from to :to, compared with the :days days before", { from: useFormatTime(report.from, { formatTime: "d MMM" }), to: useFormatTime(report.to, { formatTime: "d MMM" }), days: report.days }) }}
				</span>
			</div>

			<div v-if="isEmpty" class="rounded-lg border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
				{{ ctrans("No messages or calls in this period yet. Pick a longer period above.") }}
			</div>

			<div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
				<div v-for="card in cards" :key="card.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3">
					<div class="flex items-center gap-1.5 text-xs text-gray-500">
						<FontAwesomeIcon :icon="card.icon" fixed-width aria-hidden="true" />
						<span class="truncate">{{ card.label }}</span>
					</div>
					<div class="mt-1 flex items-baseline gap-2">
						<span class="text-2xl font-semibold tabular-nums text-gray-900">{{ card.value }}</span>
						<span
							v-if="card.change !== null"
							v-tooltip="ctrans('Against the previous :days days', { days: report.days })"
							class="whitespace-nowrap text-xs font-medium tabular-nums"
							:class="card.change === 0 ? 'text-gray-400' : (card.change > 0) !== !!card.lowerIsBetter ? 'text-green-600' : 'text-red-500'">
							<FontAwesomeIcon v-if="card.change !== 0" :icon="card.change > 0 ? 'fal fa-arrow-up' : 'fal fa-arrow-down'" aria-hidden="true" />
							{{ Math.abs(card.change) }}%
						</span>
					</div>
					<div class="mt-0.5 truncate text-xs text-gray-400" v-tooltip="card.note">{{ card.note }}</div>
				</div>
			</div>

			<div class="grid gap-4 lg:grid-cols-2">
				<div class="rounded-lg border border-gray-200 bg-white p-4">
					<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Messages: Verba, work chats and Slack") }}</h3>
					<div class="mt-3 h-64">
						<Chart type="line" :data="messagesChart" :options="chartOptions" class="h-full" />
					</div>
				</div>
				<div class="rounded-lg border border-gray-200 bg-white p-4">
					<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("People writing: Verba, work chats and Slack") }}</h3>
					<div class="mt-3 h-64">
						<Chart type="line" :data="peopleChart" :options="chartOptions" class="h-full" />
					</div>
				</div>
			</div>

			<div class="rounded-lg border border-gray-200 bg-white p-4">
				<div class="flex items-baseline justify-between gap-x-3">
					<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Slack conversations: typed in Verba or in Slack") }}</h3>
					<span class="text-sm tabular-nums text-gray-600">{{ typedInVerbaShare === null ? "—" : ctrans(":share% typed in Verba", { share: locale.number(typedInVerbaShare) }) }}</span>
				</div>
				<div class="mt-3 h-64">
					<Chart type="line" :data="typedWhereChart" :options="chartOptions" class="h-full" />
				</div>
			</div>

			<div class="grid gap-4 lg:grid-cols-3">
				<div class="flex flex-col rounded-lg border border-gray-200 bg-white p-4 lg:col-span-2">
					<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Calls and meetings") }}</h3>
					<div class="relative mt-3 min-h-64 flex-1">
						<div class="absolute inset-0">
							<Chart type="line" :data="callsChart" :options="chartOptions" class="h-full" />
						</div>
					</div>
					<h3 class="mt-6 text-sm font-semibold text-gray-800">{{ ctrans("Answered calls inside and between organisations") }}</h3>
					<table v-if="report.organisation_calls.length" class="mt-2 w-full text-sm">
						<thead>
							<tr class="border-b border-gray-200 text-xs text-gray-500">
								<th class="whitespace-nowrap py-1.5 text-left font-medium">{{ ctrans("Organisations") }}</th>
								<th class="whitespace-nowrap py-1.5 pl-4 text-right font-medium">{{ ctrans("Calls") }}</th>
								<th class="whitespace-nowrap py-1.5 pl-4 text-right font-medium">{{ ctrans("Time") }}</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-for="row in report.organisation_calls" :key="row.organisations?.join('|') ?? 'other'">
								<td class="py-1.5 text-gray-700">{{ organisationCallsLabel(row.organisations) }}</td>
								<td class="py-1.5 pl-4 text-right font-medium tabular-nums text-gray-900">{{ locale.number(row.calls) }}</td>
								<td class="py-1.5 pl-4 text-right font-medium tabular-nums text-gray-900">{{ minutes(row.minutes) }}</td>
							</tr>
						</tbody>
					</table>
					<p v-else class="mt-2 text-sm text-gray-500">{{ ctrans("Not enough callers in this period to show this.") }}</p>
					<p class="mt-2 text-xs text-gray-500">{{ ctrans("Organisations show once at least 3 people from each took part. Smaller groups are added together.") }}</p>
				</div>
				<div class="space-y-4">
					<div class="rounded-lg border border-gray-200 bg-white p-4">
						<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Calls") }}</h3>
						<dl class="mt-2 divide-y divide-gray-100 text-sm">
							<div v-for="fact in callFacts" :key="fact.label" class="flex items-center justify-between gap-3 py-1.5">
								<dt class="flex items-center gap-1.5 text-gray-500">
									<FontAwesomeIcon v-if="fact.icon" :icon="fact.icon" fixed-width class="text-gray-400" aria-hidden="true" />
									{{ fact.label }}
								</dt>
								<dd class="font-medium tabular-nums text-gray-900">{{ fact.value }}</dd>
							</div>
						</dl>
					</div>
					<div class="rounded-lg border border-gray-200 bg-white p-4">
						<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Chats") }}</h3>
						<dl class="mt-2 divide-y divide-gray-100 text-sm">
							<div v-for="fact in chatFacts" :key="fact.label" class="flex items-center justify-between gap-3 py-1.5">
								<dt class="text-gray-500">{{ fact.label }}</dt>
								<dd class="font-medium tabular-nums text-gray-900">{{ fact.value }}</dd>
							</div>
						</dl>
					</div>
				</div>
			</div>

			<VerbaAssistantReport
				v-if="assistant"
				:report="assistant"
				:buckets="report.series.buckets"
				:labels="labels"
				:options="chartOptions"
				:line="line"
				:duration="duration" />

			<div v-if="ops_deadline && ops_waiting">
				<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("V·Ops deadline") }}</h3>
				<p class="text-xs text-gray-500">
					{{ ops_deadline.deadline
						? ctrans("V·Ops closes :deadline for people who have not connected their Slack; the preview panel shows from :from. People counted per day.", { deadline: useFormatTime(ops_deadline.deadline, { formatTime: "EEEE d MMMM, HH:mm" }), from: ops_deadline.rehearsal_from ? useFormatTime(ops_deadline.rehearsal_from, { formatTime: "EEEE d MMMM" }) : "—" })
						: ctrans("No V·Ops deadline set. People counted per day.") }}
				</p>
				<div class="mt-2 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
					<div v-for="card in opsCards" :key="card.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3">
						<div class="truncate text-xs text-gray-500">{{ card.label }}</div>
						<div class="mt-1 text-2xl font-semibold tabular-nums" :class="card.tone">{{ locale.number(card.value) }}</div>
					</div>
				</div>
				<div class="mt-3 rounded-lg border border-gray-200 bg-white p-4">
					<div class="h-64">
						<Chart type="line" :data="opsChart" :options="opsChartOptions" class="h-full" />
					</div>
				</div>
				<h4 class="mt-4 text-sm font-semibold text-gray-800">{{ ctrans("Still to connect") }}</h4>
				<Table :resource="ops_waiting" name="ops_waiting" class="mt-2">
					<template #cell(last_seen)="{ item }">
						<span class="tabular-nums">{{ item.last_seen ? useFormatTime(item.last_seen, { formatTime: "d MMM" }) : "—" }}</span>
					</template>
				</Table>
			</div>

			<div v-if="joining_summary && joining">
				<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Joining Verba") }}</h3>
				<p class="text-xs text-gray-500">{{ ctrans("People who reached the Connect your Slack page or connected from their settings, and where they are now. Click a part to see who they are.") }}</p>
				<div class="mt-2 rounded-lg border border-gray-200 bg-white px-4 py-3">
					<EdgeRequestSankey :nodes="joiningFlow.nodes" :links="joiningFlow.links" :total="joiningFlow.total" stay />
				</div>
				<div v-if="joining_status" class="mt-3 flex items-center gap-x-2 text-sm text-gray-700">
					<span class="font-medium">{{ outcomeLabel(joining_status) }}</span>
					<Link :href="joiningHref()" preserve-scroll preserve-state class="text-gray-600 underline decoration-dotted underline-offset-4 hover:text-gray-800">{{ ctrans("Show everyone") }}</Link>
				</div>
				<Table :key="joining_status ?? 'everyone'" :resource="joining" name="joining" class="mt-3">
					<template #cell(outcome)="{ item }">
						<span :class="outcomeClass(item.outcome)">{{ outcomeLabel(item.outcome) }}</span>
					</template>
					<template #cell(last_seen)="{ item }">
						<span class="tabular-nums">{{ useFormatTime(item.last_seen, { formatTime: "d MMM" }) }}</span>
					</template>
				</Table>
			</div>

			<div>
				<h3 class="text-sm font-semibold text-gray-800">{{ ctrans("People") }}</h3>
				<Table :resource="people" name="people" class="mt-2">
					<template #cell(call_minutes)="{ item }">
						<span class="tabular-nums">{{ item.call_minutes ? minutes(item.call_minutes) : "—" }}</span>
					</template>
					<template #cell(call_delay_ms)="{ item }">
						<span class="tabular-nums">{{ item.call_delay_ms === null ? "—" : `${locale.number(item.call_delay_ms)} ms` }}</span>
					</template>
					<template #cell(call_loss_pct)="{ item }">
						<span class="tabular-nums">{{ item.call_loss_pct === null ? "—" : `${locale.number(item.call_loss_pct)}%` }}</span>
					</template>
					<template #cell(call_kbps)="{ item }">
						<span class="tabular-nums">{{ item.call_kbps ? locale.number(item.call_kbps) : "—" }}</span>
					</template>
				</Table>
			</div>
		</div>
	</div>
</template>

<style scoped>
.verba-stats-heading :deep(*) {
	color: inherit;
}
</style>
