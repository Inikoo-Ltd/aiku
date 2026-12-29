<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 03 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ticketRoute, ticketsRoute } from "@/Composables/useTicketsRoute"
import { ticketKindIcons } from "@/Composables/useTicketKindIcons"
import { Head, Link, router, usePage } from "@inertiajs/vue3"
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from "vue"
import draggable from "vuedraggable"
import { useMediaQuery, useResizeObserver } from "@vueuse/core"
import { ctrans } from "@/Composables/useTrans"
import { capitalize } from "@/Composables/capitalize"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Icon from "@/Components/Icon.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faVial, faShieldCheck, faForward, faShield, faRocket, faSpinner, faLifeRing, faToolbox, faUserHeadset, faBug, faLightbulb, faTasks, faLevelUp, faBooks, faDatabase, faSearch, faCube, faCommentDots, faCircle, faUserCheck, faClock, faCheckCircle, faBan, faUserTimes, faProjectDiagram, faEye, faEyeSlash, faGripLines } from "@fal"
import { faCaretDown } from "@fas"
import { useLiveTickets } from "@/Composables/useLiveTickets"
import { useBoardDropZones } from "@/Composables/useBoardDropZones"
import { useFitToViewport } from "@/Components/Goods/ProductDevelopment/useFitToViewport"
import TicketsCreatedInterval from "@/Components/Tickets/TicketsCreatedInterval.vue"
import TicketQuickLook from "@/Components/Tickets/TicketQuickLook.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import TicketUserHoverCard from "@/Components/Tickets/TicketUserHoverCard.vue"
import TicketAskReporterDialog from "@/Components/Tickets/TicketAskReporterDialog.vue"
import TicketStatusNoteDialog from "@/Components/Tickets/TicketStatusNoteDialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faGripLines, faProjectDiagram, faEye, faEyeSlash, faUserTimes, faLifeRing,faToolbox, faUserHeadset, faVial, faShieldCheck, faForward, faShield, faRocket, faSpinner, faBug, faLightbulb, faTasks, faLevelUp, faBooks, faDatabase, faSearch, faCube, faCommentDots, faCircle, faUserCheck, faClock, faCheckCircle, faBan, faCaretDown)

const kindIcons = ticketKindIcons

const cardPeople = (ticket: { assignee?: string | null; assignee_avatar?: any; collaborators?: { id: number; name: string; avatar?: any }[] }) => [
	...(ticket.assignee ? [{ key: "assignee", name: ticket.assignee, avatar: ticket.assignee_avatar }] : []),
	...(ticket.collaborators ?? []).map((collaborator) => ({ key: `collaborator-${collaborator.id}`, name: collaborator.name, avatar: collaborator.avatar })),
]

const props = defineProps<{
	pageHead: any
	title: string
	columns: {
		key: string
		status: string
		group: string
		label: string
		color: string
		icon: any
		period: string | null
		statuses: { status: string; label: string; color: string; count: number }[]
		tickets: any[]
	}[]
	periodOptions: string[]
	me: string
	formerAssignees: string[]
	assignees: { label: string; value: number; avatar: any; is_me: boolean }[]
	createdIntervals: Record<string, string>
	createdInterval: string
	typeFilter?: string | null
	typeOptions?: { label: string; value: string; icon: any }[]
	updateRoute: string
	can_manage: boolean
	can_assign: boolean
}>()


const subActiveClasses: Record<string, string> = {
	blue: "bg-blue-500 text-white",
	amber: "bg-amber-500 text-white",
	green: "bg-green-600 text-white",
	red: "bg-red-500 text-white",
}

const columnClasses: Record<string, string> = {
	gray: "bg-gray-100 border-t-4 border-gray-400",
	blue: "bg-blue-50 border-t-4 border-blue-400",
	green: "bg-green-50 border-t-4 border-green-500",
}

const periodLabels: Record<string, string> = {
	"24h": "24h",
	today: ctrans("Today"),
	"1w": ctrans("1 week"),
	all: ctrans("All"),
}

const openPicker = ref<string | null>(null)

const setPeriod = (columnKey: string, period: string) => {
	openPicker.value = null
	const periods: Record<string, string> = {}
	props.columns.forEach((column) => {
		if (column.period) periods[column.key] = column.key === columnKey ? period : column.period
	})
	router.get(ticketsRoute("board"), { periods }, { preserveScroll: true })
}

const bucketStamps: Record<string, string> = {
	open: "created_at",
	assigned: "assigned_at",
	in_progress: "started_at",
	waiting: "waiting_at",
	closed: "closed_at",
}

type SortField = "created_at" | "updated_at" | "priority" | "in_column"

const sortFields: { key: SortField; label: string }[] = [
	{ key: "created_at", label: ctrans("Created") },
	{ key: "updated_at", label: ctrans("Updated") },
	{ key: "priority", label: ctrans("Urgency") },
	{ key: "in_column", label: ctrans("In column") },
]

const priorityRank: Record<string, number> = { urgent: 3, high: 2, normal: 1, low: 0 }

const readSorts = (): Record<string, { field: SortField; desc: boolean }> => {
	try {
		return JSON.parse(localStorage.getItem("tickets-board-sorts") ?? "{}")
	} catch {
		return {}
	}
}

const columnSorts = reactive(readSorts())

const sortOf = (columnKey: string) => columnSorts[columnKey] ?? { field: "in_column", desc: true }

const sortValue = (ticket: any, columnKey: string, field: SortField) => {
	if (field === "priority") return priorityRank[ticket.priority] ?? 0
	const stamp = field === "in_column" ? ticket[bucketStamps[columnKey]] ?? ticket.updated_at : ticket[field]
	return stamp ? new Date(stamp).getTime() : 0
}

const sortColumn = (column: { key: string; tickets: any[] }) => {
	const { field, desc } = sortOf(column.key)
	column.tickets.sort((a, b) => (sortValue(a, column.key, field) - sortValue(b, column.key, field)) * (desc ? -1 : 1))
}

const openSortPicker = ref<string | null>(null)

const changeSort = (column: { key: string; tickets: any[] }, change: SortField | "direction") => {
	openSortPicker.value = null
	const current = sortOf(column.key)
	columnSorts[column.key] = change === "direction" ? { ...current, desc: !current.desc } : { field: change, desc: current.desc }
	try {
		localStorage.setItem("tickets-board-sorts", JSON.stringify(columnSorts))
	} catch {}
	sortColumn(column)
}

const columns = ref(props.columns)
props.columns.forEach(sortColumn)

watch(
	() => props.columns,
	(value) => {
		value.forEach(sortColumn)
		columns.value = value
	}
)

type FilterKey = "module_label" | "kind_label" | "priority_label" | "assignee_username"

const boardFilters = reactive<Record<FilterKey, string[]>>({
	module_label: [],
	kind_label: [],
	priority_label: [],
	assignee_username: [],
})

const filterLabels: Record<FilterKey, string> = {
	module_label: ctrans("Module"),
	kind_label: ctrans("Kind"),
	priority_label: ctrans("Urgency"),
	assignee_username: ctrans("Assignee"),
}

const countedBy = (key: FilterKey) => {
	const counts: Record<string, number> = {}
	props.columns
		.flatMap((column) => column.tickets)
		.forEach((ticket) => {
			const value = ticket[key]
			if (value) counts[value] = (counts[value] ?? 0) + 1
		})
	return Object.entries(counts)
		.sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]))
		.map(([value, count]) => ({ value, count }))
}

const filterOptions = computed(() => ({
	module_label: countedBy("module_label"),
	kind_label: countedBy("kind_label"),
	priority_label: countedBy("priority_label"),
	assignee_username: countedBy("assignee_username"),
}))

const assigneeGroups = computed(() => [
	{ label: ctrans("Current"), options: filterOptions.value.assignee_username.filter((option) => !props.formerAssignees.includes(option.value)) },
	{ label: ctrans("Former"), options: filterOptions.value.assignee_username.filter((option) => props.formerAssignees.includes(option.value)) },
].filter((group) => group.options.length))

const shortName = (username: string) => username.charAt(0).toUpperCase() + username.slice(1)

const onlyMine = computed(() => boardFilters.assignee_username.length === 1 && boardFilters.assignee_username[0] === props.me)

const toggleMine = () => (boardFilters.assignee_username = onlyMine.value ? [] : [props.me])

const toggleFilter = (key: FilterKey, value: string) => {
	const index = boardFilters[key].indexOf(value)
	index === -1 ? boardFilters[key].push(value) : boardFilters[key].splice(index, 1)
}

const activeFilters = computed(() =>
	Object.values(boardFilters).reduce((total, values) => total + values.length, 0)
)

const moreFilterKeys = ["module_label", "kind_label", "priority_label"] as const

const moreFiltersActive = computed(() => moreFilterKeys.reduce((total, key) => total + boardFilters[key].length, 0))

const moreFiltersOpen = ref(false)

const clearFilters = () =>
	(Object.keys(boardFilters) as FilterKey[]).forEach((key) => (boardFilters[key] = []))

const noProject = ctrans("No project")

const projectOf = (ticket: any): string => ticket.project_name ?? noProject

const projectOptions = computed(() => {
	const counts: Record<string, number> = {}
	props.columns.flatMap((column) => column.tickets).forEach((ticket) => {
		counts[projectOf(ticket)] = (counts[projectOf(ticket)] ?? 0) + 1
	})
	return Object.entries(counts)
		.sort((a, b) => Number(a[0] === noProject) - Number(b[0] === noProject) || a[0].localeCompare(b[0]))
		.map(([value, count]) => ({ value, count }))
})

const readHiddenProjects = (): string[] => {
	try {
		return JSON.parse(localStorage.getItem("tickets-board-hidden-projects") ?? "[]")
	} catch {
		return []
	}
}

const hiddenProjects = ref<string[]>(readHiddenProjects())

watch(hiddenProjects, (value) => {
	try {
		localStorage.setItem("tickets-board-hidden-projects", JSON.stringify(value))
	} catch {}
})

const hiddenProjectsShown = computed(() => projectOptions.value.filter((option) => hiddenProjects.value.includes(option.value)).length)

const toggleProjectHidden = (project: string) =>
	(hiddenProjects.value = hiddenProjects.value.includes(project)
		? hiddenProjects.value.filter((hidden) => hidden !== project)
		: [...hiddenProjects.value, project])

const showOnlyProject = (project: string) =>
	(hiddenProjects.value = projectOptions.value.map((option) => option.value).filter((value) => value !== project))

const onlyProject = computed(() => {
	const visible = projectOptions.value.filter((option) => !hiddenProjects.value.includes(option.value))
	return visible.length === 1 && projectOptions.value.length > 1 ? visible[0].value : null
})

const projectMenuOpen = ref(false)

const subFilter = reactive<Record<string, string | null>>({})

const toggleSubFilter = (columnKey: string, status: string) =>
	(subFilter[columnKey] = subFilter[columnKey] === status ? null : status)

const columnToggles: Record<string, { order: string[]; labels: Record<string, string> }> = {
	in_progress: { order: ["in_progress", "qa", "pending_deploy"], labels: { in_progress: ctrans("Working"), qa: ctrans("QA"), pending_deploy: ctrans("Deploying") } },
	waiting: { order: ["answered", "waiting"], labels: { answered: ctrans("Replied"), waiting: ctrans("Waiting") } },
	closed: { order: ["resolved", "cancelled"], labels: { resolved: ctrans("Done"), cancelled: ctrans("Cancelled") } },
}

const hasColumnToggle = (columnKey: string) => Boolean(columnToggles[columnKey])

const chosenColumnToggles = reactive<Record<string, boolean>>({})

const chooseColumnToggle = (columnKey: string, status: string) => {
	chosenColumnToggles[columnKey] = true
	subFilter[columnKey] = status
}

const subDotClasses: Record<string, string> = {
	blue: "bg-blue-500",
	amber: "bg-amber-500",
	green: "bg-green-600",
	red: "bg-red-500",
}

const columnToggleOptions = (column: { key: string; statuses: { status: string; label: string; color: string }[] }) => {
	const order = columnToggles[column.key]?.order ?? []
	return [...column.statuses].sort((first, second) => order.indexOf(first.status) - order.indexOf(second.status))
}

const columnTotal = (column: { key: string; tickets: any[] }) =>
	column.tickets.filter((ticket) => matchesBoardFilters(ticket, column.key)).length

watch(
	() => props.columns,
	(columns) => {
		columns.forEach((column) => {
			const toggle = columnToggles[column.key]
			if (!toggle || chosenColumnToggles[column.key]) return
			subFilter[column.key] = toggle.order.find((status) => (column.statuses.find((sub) => sub.status === status)?.count ?? 0) > 0) ?? toggle.order[0]
		})
	},
	{ immediate: true }
)

const matchesBoardFilters = (ticket: any, columnKey: string) =>
	!hiddenProjects.value.includes(projectOf(ticket)) &&
	(Object.keys(boardFilters) as FilterKey[]).every(
		(key) =>
			!boardFilters[key].length ||
			(key === "assignee_username" && columnKey === "open") ||
			boardFilters[key].includes(ticket[key])
	)

const matchesFilters = (ticket: any, columnKey: string) =>
	(!subFilter[columnKey] || subFilter[columnKey] === ticket.board_status) && matchesBoardFilters(ticket, columnKey)

const visibleCount = (column: { key: string; tickets: any[] }) =>
	column.tickets.filter((ticket) => matchesFilters(ticket, column.key)).length

const subCount = (column: { key: string; tickets: any[] }, status: string) =>
	column.tickets.filter((ticket) => ticket.board_status === status && matchesBoardFilters(ticket, column.key))
		.length

const myAvatar = computed(() => props.assignees.find((assignee) => assignee.is_me)?.avatar?.original ?? null)

const assigneeMenuOpen = ref(false)

const quickLook = ref<any | null>(null)

const dragging = ref(false)

useLiveTickets(["columns", "periodOptions"], undefined, computed(() => dragging.value))

const closeQuickLook = () => {
	quickLook.value = null
	router.reload({ only: ["columns"] })
}

// ponytail: vuedraggable eats dblclick and bubbled clicks, so the board listens in capture
let lastDragEndedAt = 0

const onBoardClick = (event: MouseEvent) => {
	const target = event.target as HTMLElement
	if (!target?.closest?.("[data-picker]")) {
		openPicker.value = null
		openSortPicker.value = null
	}

}

const isTouchBoard = useMediaQuery("(max-width: 767px), (pointer: coarse)")

const filterBar = ref<HTMLElement | null>(null)
const boardElement = ref<HTMLElement | null>(null)
const { height: boardHeight, fit: fitBoard } = useFitToViewport(boardElement, 24, 0, "(min-width: 0px)")

useResizeObserver(filterBar, fitBoard)

const openQuickLook = (ticket: any, event: MouseEvent) => {
	const target = event.target as HTMLElement | null
	if (target?.closest("a, button") || Date.now() - lastDragEndedAt < 300) return
	quickLook.value = ticket
}

const filterByType = (type: string | null) =>
	router.reload({ data: { type: type ?? undefined }, preserveScroll: true })

const myUserId = computed(() => (usePage().props.auth as { user?: { id: number } } | undefined)?.user?.id ?? null)

const canDragTicket = (ticket: { assignee_id: number | null }) =>
	props.can_assign || (props.can_manage && (ticket.assignee_id === null || (myUserId.value !== null && ticket.assignee_id === myUserId.value)))

const engineerMoves: Record<string, string[]> = {
	assigned: ["in_progress", "closed"],
	in_progress: ["waiting", "closed"],
	waiting: ["in_progress", "closed"],
}

const canDropTicket = (ticket: { assignee_id: number | null }, fromColumn: string, toColumn: string) => {
	if (fromColumn === toColumn) return true
	if (!canDragTicket(ticket)) return false
	if (toColumn === "open") return fromColumn === "assigned" && props.can_assign
	if (!ticket.assignee_id) return toColumn === "assigned"
	if (props.can_assign) return true
	return engineerMoves[fromColumn]?.includes(toColumn) ?? false
}

const onMoveCheck = (event: { draggedContext: { element: any }; from: HTMLElement; to: HTMLElement }) =>
	canDropTicket(event.draggedContext.element, event.from.dataset.column ?? "", event.to.dataset.column ?? "")

const { startDrag, endDrag, dropZone } = useBoardDropZones(canDropTicket)

let dragOriginColumn = ""

const onDragStart = (column: { key: string; tickets: any[] }, event: { oldIndex: number }) => {
	dragging.value = true
	dragOriginColumn = column.key
	startDrag(column.tickets[event.oldIndex], column.key)
}

onMounted(() => window.addEventListener("click", onBoardClick, true))
onBeforeUnmount(() => window.removeEventListener("click", onBoardClick, true))

const shortDate = (value: string | null) =>
	value ? new Date(value).toLocaleDateString(dateLocale(), { day: "numeric", month: "short" }) : ""

const shortTime = (value: string) =>
	new Date(value).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })

const ageIn = (column: { key: string; period: string | null }, ticket: any) => {
	const since = ticket[bucketStamps[column.key]] ?? ticket.updated_at
	if (!since) return ""

	if (column.key === "closed") {
		return column.period === "24h" || column.period === "today"
			? shortTime(since)
			: shortDate(since)
	}

	const hours = Math.floor((Date.now() - new Date(since).getTime()) / 3600000)
	return hours < 48 ? `${Math.max(hours, 0)}h` : `${Math.floor(hours / 24)}d`
}

const avatarFor = (username: string) =>
	props.columns.flatMap((column) => column.tickets).find((ticket) => ticket.assignee_username === username)
		?.assignee_avatar?.original ?? null

const initials = (name: string) =>
	name
		.split(/[\s-]+/)
		.filter(Boolean)
		.slice(0, 2)
		.map((part) => part[0].toUpperCase())
		.join("")

const assigning = ref<any | null>(null)
const assignPosition = ref({ x: 0, y: 0 })

const onDragEnd = (event: { originalEvent?: MouseEvent }) => {
	dragging.value = false
	endDrag()
	lastDragEndedAt = Date.now()
	assignPosition.value = {
		x: Math.max(8, Math.min((event.originalEvent?.clientX ?? 0) - 40, window.innerWidth - 330)),
		y: Math.max(8, Math.min((event.originalEvent?.clientY ?? 0) + 8, window.innerHeight - 360)),
	}
}

const savingTicketIds = ref<number[]>([])

const patchTicket = (ticketId: number, data: Record<string, unknown>) =>
	router.patch(route(props.updateRoute, { ticket: ticketId }), data, {
		preserveScroll: true,
		preserveState: true,
		onStart: () => savingTicketIds.value.push(ticketId),
		onFinish: () => (savingTicketIds.value = savingTicketIds.value.filter((id) => id !== ticketId)),
	})

const dropDialogTicket = ref<any | null>(null)
const isDropAskReporterOpen = ref(false)
const isDropStatusNoteOpen = ref(false)
const dropNoteStatus = ref<"resolved" | "cancelled">("resolved")
let isDropDialogSaved = false

const unassigning = ref<any | null>(null)

const confirmUnassign = () => {
	patchTicket(unassigning.value.id, { assignee_id: null })
	unassigning.value = null
}

const cancelUnassign = () => {
	unassigning.value = null
	router.reload({ only: ["columns"] })
}

const openDropDialog = (ticket: any, dialog: "ask" | "note") => {
	dropDialogTicket.value = ticket
	isDropDialogSaved = false
	if (dialog === "ask") isDropAskReporterOpen.value = true
	else isDropStatusNoteOpen.value = true
}

watch([isDropAskReporterOpen, isDropStatusNoteOpen], ([isAskOpen, isNoteOpen]) => {
	if (isAskOpen || isNoteOpen || !dropDialogTicket.value) return
	if (!isDropDialogSaved) router.reload({ only: ["columns"] })
	dropDialogTicket.value = null
})

const onMoved = (column: { key: string; status: string }, event: { added?: { element: any } }) => {
	if (!event.added) return
	const ticket = event.added.element

	if (!canDropTicket(ticket, dragOriginColumn, column.key)) {
		router.reload({ only: ["columns"] })
		return
	}
	if (column.key === "open") {
		unassigning.value = ticket
		return
	}
	if (column.key === "assigned" && !ticket.assignee_id) {
		assigning.value = ticket
		return
	}
	if (column.key === "waiting") {
		openDropDialog(ticket, "ask")
		return
	}
	if (column.key === "closed") {
		dropNoteStatus.value = subFilter.closed === "cancelled" ? "cancelled" : "resolved"
		openDropDialog(ticket, "note")
		return
	}
	patchTicket(ticket.id, { status: column.status })
}

const assignTo = (assigneeId: number) => {
	patchTicket(assigning.value.id, { status: "assigned", assignee_id: assigneeId })
	assigning.value = null
}

const cancelAssign = () => {
	assigning.value = null
	router.reload({ only: ["columns"] })
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<div class="px-4 pt-4 min-w-0">
		<TicketsCreatedInterval :options="createdIntervals" :selected="createdInterval" class="mb-3" />
		<div ref="filterBar" class="mb-3 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm">
			<div v-if="typeOptions?.length" class="flex flex-wrap items-center gap-1">
				<span class="mr-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Type") }}</span>
				<button
					type="button"
					class="rounded-md px-3 py-1 transition duration-200"
					:class="!typeFilter ? 'bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
					@click="filterByType(null)">
					{{ ctrans("All") }}
				</button>
				<button
					v-for="option in typeOptions"
					:key="option.value"
					type="button"
					class="flex items-center gap-1.5 rounded-md px-3 py-1 transition duration-200"
					:class="typeFilter === option.value ? 'bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm' : 'text-gray-600 hover:bg-gray-100'"
					@click="filterByType(option.value)">
					<Icon v-if="option.icon" :data="option.icon" />
					{{ option.label }}
				</button>
			</div>
			<div v-if="filterOptions.assignee_username.length" class="relative flex items-center gap-1.5">
				<span class="mr-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{
					filterLabels.assignee_username
				}}</span>
				<button
					type="button"
					class="flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition"
					:class="
						onlyMine
							? 'border-[var(--app-accent)] bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm'
							: 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'
					"
					@click="toggleMine()">
					<img v-if="myAvatar" :src="myAvatar" class="h-5 w-5 rounded-full object-cover" alt="" />
					{{ ctrans("Me") }}
				</button>
				<button
					type="button"
					class="flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition"
					:class="
						boardFilters.assignee_username.length && !onlyMine
							? 'border-[var(--app-accent)] bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm'
							: 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'
					"
					@click="assigneeMenuOpen = !assigneeMenuOpen">
					<span class="max-w-48 truncate">{{
						boardFilters.assignee_username.length && !onlyMine
							? boardFilters.assignee_username.map(shortName).join(", ")
							: ctrans("Everybody")
					}}</span>
					<span
						class="rounded-full px-1.5 text-xs tabular-nums"
						:class="
							boardFilters.assignee_username.length && !onlyMine ? 'bg-white/20' : 'bg-white text-gray-500'
						"
						>{{ (!onlyMine && boardFilters.assignee_username.length) || filterOptions.assignee_username.length }}</span
					>
				</button>
				<div
					v-if="assigneeMenuOpen"
					class="fixed inset-0 z-30"
					@click="assigneeMenuOpen = false" />
				<div
					v-if="assigneeMenuOpen"
					class="absolute left-0 top-8 z-40 max-h-72 w-56 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1.5 shadow-xl">
					<template v-for="group in assigneeGroups" :key="group.label">
						<div class="px-2 pb-1 pt-2 text-xs font-medium uppercase tracking-wide text-gray-400">
							{{ group.label }}
						</div>
						<label
							v-for="option in group.options"
							:key="option.value"
							class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 hover:bg-gray-50">
							<input
								type="checkbox"
								:checked="boardFilters.assignee_username.includes(option.value)"
								@change="toggleFilter('assignee_username', option.value)" />
							<TicketUserAvatar :name="option.label ?? option.value" :avatar="avatarFor(option.value) ? { original: avatarFor(option.value) } : null" size="xs" />
							<span class="truncate text-sm text-gray-700">{{ shortName(option.value) }}</span>
							<span class="ml-auto text-xs text-gray-400">{{ option.count }}</span>
						</label>
					</template>
					<button
						v-if="boardFilters.assignee_username.length"
						type="button"
						class="mt-1 w-full rounded px-2 py-1 text-left text-xs text-gray-400 hover:bg-gray-50"
						@click="boardFilters.assignee_username = []">
						{{ ctrans("Everybody") }}
					</button>
				</div>
			</div>
			<div v-if="projectOptions.length > 1" class="relative flex items-center gap-1.5">
				<span class="mr-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Project") }}</span>
				<button
					type="button"
					class="flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition"
					:class="
						hiddenProjectsShown
							? 'border-[var(--app-accent)] bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm'
							: 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'
					"
					@click="projectMenuOpen = !projectMenuOpen">
					<FontAwesomeIcon icon="fal fa-project-diagram" class="text-xs" fixed-width aria-hidden="true" />
					<span class="max-w-48 truncate">{{
						onlyProject ?? (hiddenProjectsShown ? ctrans(":count hidden", { count: hiddenProjectsShown }) : ctrans("All"))
					}}</span>
					<span
						class="rounded-full px-1.5 text-xs tabular-nums"
						:class="hiddenProjectsShown ? 'bg-white/20' : 'bg-white text-gray-500'"
						>{{ projectOptions.length - hiddenProjectsShown }}</span
					>
				</button>
				<div v-if="projectMenuOpen" class="fixed inset-0 z-30" @click="projectMenuOpen = false" />
				<div
					v-if="projectMenuOpen"
					class="absolute left-0 top-8 z-40 max-h-80 w-72 overflow-y-auto rounded-lg border border-gray-200 bg-white p-1.5 shadow-xl">
					<div
						v-for="option in projectOptions"
						:key="option.value"
						class="group flex items-center gap-2 rounded px-2 py-1.5 hover:bg-gray-50">
						<button
							type="button"
							class="text-gray-400 hover:text-gray-700"
							:title="hiddenProjects.includes(option.value) ? ctrans('Show') : ctrans('Hide')"
							@click="toggleProjectHidden(option.value)">
							<FontAwesomeIcon :icon="hiddenProjects.includes(option.value) ? 'fal fa-eye-slash' : 'fal fa-eye'" fixed-width aria-hidden="true" />
						</button>
						<span
							class="truncate text-sm"
							:class="hiddenProjects.includes(option.value) ? 'text-gray-400 line-through' : 'text-gray-700'"
							>{{ option.value }}</span
						>
						<span class="ml-auto flex items-center gap-2">
							<button
								type="button"
								class="hidden text-xs text-gray-500 underline hover:text-gray-800 group-hover:inline"
								@click="showOnlyProject(option.value)">
								{{ ctrans("Only") }}
							</button>
							<span class="text-xs text-gray-400 tabular-nums">{{ option.count }}</span>
						</span>
					</div>
					<button
						v-if="hiddenProjects.length"
						type="button"
						class="mt-1 w-full rounded px-2 py-1 text-left text-xs text-gray-400 hover:bg-gray-50"
						@click="hiddenProjects = []">
						{{ ctrans("Show all projects") }}
					</button>
				</div>
			</div>
			<button
				type="button"
				class="flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition"
				:class="moreFiltersActive ? 'border-[var(--app-accent)] bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm' : 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'"
				@click="moreFiltersOpen = !moreFiltersOpen">
				{{ ctrans("More filters") }}
				<span v-if="moreFiltersActive" class="rounded-full bg-white/20 px-1.5 text-xs tabular-nums">{{ moreFiltersActive }}</span>
				<FontAwesomeIcon icon="fas fa-caret-down" class="text-xs transition" :class="{ 'rotate-180': moreFiltersOpen }" fixed-width aria-hidden="true" />
			</button>
			<button
				v-if="activeFilters"
				type="button"
				class="text-xs text-gray-400 hover:text-gray-600"
				@click="clearFilters()">
				× {{ ctrans("Clear") }}
			</button>
			<div v-if="moreFiltersOpen" class="flex w-full flex-wrap items-center gap-x-6 gap-y-2 border-t border-gray-100 pt-2">
				<div
					v-for="key in moreFilterKeys"
					v-show="filterOptions[key].length"
					:key="key"
					class="flex flex-wrap items-center gap-1.5">
					<span class="mr-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{
						filterLabels[key]
					}}</span>
					<button
						v-for="option in filterOptions[key]"
						:key="option.value"
						type="button"
						class="flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 transition"
						:class="
							boardFilters[key].includes(option.value)
								? 'border-[var(--app-accent)] bg-[var(--app-accent)] text-[var(--app-accent-text)] shadow-sm'
								: option.value === 'Urgent'
									? 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100'
									: 'border-gray-200 bg-gray-50 text-gray-600 hover:border-gray-300 hover:bg-white'
						"
						@click="toggleFilter(key, option.value)">
						<span>{{ option.value }}</span>
						<span
							class="rounded-full px-1.5 text-xs tabular-nums"
							:class="
								boardFilters[key].includes(option.value)
									? 'bg-white/20'
									: 'bg-white text-gray-500'
							"
							>{{ option.count }}</span
						>
					</button>
				</div>
			</div>
		</div>
		<div ref="boardElement" class="-mx-4 min-h-[calc(70vh+5.5rem)] overflow-x-auto px-4 pb-2 [scrollbar-width:thin]" :style="{ height: boardHeight }">
		<div class="flex h-full gap-3 min-w-max">
			<div
				v-for="column in columns"
				:key="column.key"
				class="w-72 min-h-0 rounded-lg p-2 flex flex-col transition duration-200"
				:class="[columnClasses[column.color], dropZone(column.key, column.color).class]"
				:style="dropZone(column.key, column.color).style">
				<div class="flex items-center gap-1.5 px-1 pb-2 flex-nowrap whitespace-nowrap">
					<Icon :data="column.icon" />
					<span class="text-sm font-semibold">{{ column.label }}</span>
					<span
						v-if="column.statuses.length === 1 || hasColumnToggle(column.key)"
						class="text-xs text-gray-600 bg-white/70 rounded px-1.5 py-0.5 tabular-nums"
						>{{ hasColumnToggle(column.key) ? columnTotal(column) : visibleCount(column) }}</span
					>
					<span
						v-else
						class="flex items-center text-xs bg-white/70 rounded px-1 py-0.5 tabular-nums">
						<template v-for="(sub, index) in column.statuses" :key="sub.status">
							<span v-if="index" class="px-0.5 text-gray-300">|</span>
							<button
								type="button"
								class="px-1 rounded"
								:title="sub.label"
								:class="
									subFilter[column.key] === sub.status
										? subActiveClasses[sub.color]
										: subFilter[column.key]
											? 'text-gray-400 hover:text-gray-600'
											: 'text-gray-600 hover:text-gray-900'
								"
								@click="toggleSubFilter(column.key, sub.status)">
								{{ subCount(column, sub.status) }}
							</button>
						</template>
					</span>
					<span class="ml-auto flex items-center text-xs text-gray-500 bg-white/70 rounded">
						<div class="relative" data-picker>
							<button
								type="button"
								class="px-1 py-0.5 hover:text-gray-900"
								:title="ctrans('Sort by')"
								@click="openSortPicker = openSortPicker === column.key ? null : column.key">
								{{ sortFields.find((option) => option.key === sortOf(column.key).field)?.label }}
							</button>
							<div
								v-if="openSortPicker === column.key"
								class="absolute left-0 z-20 mt-1 w-28 bg-white border border-gray-200 rounded shadow-lg py-1">
								<button
									v-for="option in sortFields"
									:key="option.key"
									type="button"
									class="block w-full text-left text-xs px-2 py-1 hover:bg-gray-100"
									:class="option.key === sortOf(column.key).field ? 'font-semibold text-gray-900' : 'text-gray-600'"
									@click="changeSort(column, option.key)">
									{{ option.label }}
								</button>
							</div>
						</div>
						<button
							type="button"
							class="px-1 py-0.5 hover:text-gray-900"
							:title="sortOf(column.key).desc ? ctrans('Newest or highest first') : ctrans('Oldest or lowest first')"
							@click="changeSort(column, 'direction')">
							{{ sortOf(column.key).desc ? "↓" : "↑" }}
						</button>
					</span>
					<div v-if="column.period" class="relative" data-picker>
						<button
							type="button"
							class="text-xs text-gray-600 hover:text-gray-900 border border-gray-300 rounded px-1.5 py-0.5 bg-white"
							@click="openPicker = openPicker === column.key ? null : column.key">
							{{ periodLabels[column.period] ?? column.period }}
						</button>
						<div
							v-if="openPicker === column.key"
							class="absolute right-0 z-20 mt-1 w-28 bg-white border border-gray-200 rounded shadow-lg py-1">
							<button
								v-for="option in periodOptions"
								:key="option"
								type="button"
								class="block w-full text-left text-xs px-2 py-1 hover:bg-gray-100"
								:class="
									option === column.period
										? 'font-semibold text-gray-900'
										: 'text-gray-600'
								"
								@click="setPeriod(column.key, option)">
								{{ periodLabels[option] ?? option }}
							</button>
						</div>
					</div>
				</div>
				<div v-if="hasColumnToggle(column.key)" class="mb-2 flex gap-0.5 rounded-md bg-white/70 p-0.5 text-xs">
					<button
						v-for="sub in columnToggleOptions(column)"
						:key="sub.status"
						type="button"
						class="flex flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded px-2 py-1 transition duration-200"
						:class="subFilter[column.key] === sub.status ? [subActiveClasses[sub.color], 'font-medium shadow-sm'] : 'text-gray-500 hover:bg-white hover:text-gray-800'"
						:title="columnToggles[column.key].labels[sub.status] ?? sub.label"
						@click="chooseColumnToggle(column.key, sub.status)">
						<FontAwesomeIcon v-if="sub.status === 'pending_deploy'" icon="fal fa-rocket" fixed-width :class="subFilter[column.key] === sub.status ? 'text-white' : 'text-green-600'" />
						<template v-else>
							<span class="h-2 w-2 shrink-0 rounded-full" :class="subFilter[column.key] === sub.status ? 'bg-white/80' : subDotClasses[sub.color]" />
							{{ columnToggles[column.key].labels[sub.status] ?? sub.label }}
						</template>
						<span class="tabular-nums" :class="subFilter[column.key] === sub.status ? 'text-white/80' : 'text-gray-400'">{{ subCount(column, sub.status) }}</span>
					</button>
				</div>
				<draggable
					v-model="column.tickets"
					item-key="id"
					group="tickets"
					:data-column="column.key"
					:move="onMoveCheck"
					:handle="isTouchBoard ? '.ticket-drag-handle' : undefined"
					filter=".ticket-card-locked"
					:prevent-on-filter="false"
					:force-fallback="true"
					:fallback-tolerance="4"
					:disabled="!can_manage"
					class="thinScrollbar flex-1 space-y-2 min-h-24 overflow-y-auto pr-1"
					@start="onDragStart(column, $event)"
					@end="onDragEnd"
					@change="onMoved(column, $event)">
					<template #item="{ element }">
						<div
							v-show="matchesFilters(element, column.key)"
							class="relative select-none bg-white rounded-md border border-gray-200 shadow-sm p-2.5 hover:border-gray-400"
							:aria-busy="savingTicketIds.includes(element.id)"
							:class="[
								!canDragTicket(element) ? 'ticket-card-locked cursor-pointer' : isTouchBoard ? 'cursor-pointer' : 'cursor-grab active:cursor-grabbing',
								isTouchBoard && can_manage && canDragTicket(element) && 'pl-9',
							]"
							:data-ticket-id="element.id"
							@click="openQuickLook(element, $event)">
							<span
								v-if="isTouchBoard && can_manage && canDragTicket(element)"
								class="ticket-drag-handle absolute inset-y-0 left-0 flex w-8 cursor-grab touch-none items-center justify-center rounded-l-md text-gray-400 active:cursor-grabbing active:bg-gray-100"
								:aria-label="ctrans('Drag to move')"
								@click.stop>
								<FontAwesomeIcon icon="fal fa-grip-lines" fixed-width aria-hidden="true" />
							</span>
							<LoadingIcon v-if="savingTicketIds.includes(element.id)" class="absolute right-1.5 top-1.5 text-xs text-gray-400" />

							<div class="flex items-start justify-between gap-2 text-xs">
								<span class="flex min-w-0 flex-col gap-0.5">
									<span class="flex items-center gap-1.5">
										<Icon v-if="element.type_icon" :data="element.type_icon" class="text-gray-400" />
										<Link
											:href="ticketRoute(element.reference)"
											class="primaryLink font-medium"
											@click.stop
											>{{ element.reference }}</Link
										>
										<TicketUserHoverCard
											v-if="element.reporter"
											:name="element.reporter"
											:avatar="element.reporter_avatar ?? null"
											:username="element.reporter_username ?? null"
											:reporterKey="element.reporter_key ?? null"
											:profileUrl="element.reporter_profile_url ?? null"
											:canMention="false"
											:menuRole="{ key: 'reporter', label: ctrans('Reporter') }"
											avatarOnly
											size="xs" />
										<span v-if="element.priority_icon" v-tooltip="{ content: ctrans('Urgency') + ': ' + element.priority_label, delay: 0 }" class="shrink-0">
											<Icon :data="{ ...element.priority_icon, tooltip: undefined }" />
										</span>
									</span>
									<span class="flex items-center gap-1.5 text-[11px]">
										<span class="text-gray-400" v-tooltip="{ content: ctrans('Raised'), delay: 0 }">{{ shortDate(element.created_at) }}</span>
										<span class="text-gray-500" v-tooltip="{ content: column.label, delay: 0 }">{{ ageIn(column, element) }}</span>
									</span>
								</span>
								<span v-if="(column.statuses.length > 1 && element.status_icon) || element.qa_status_icon" class="flex shrink-0 items-center gap-1 rounded-full bg-gray-100 px-1.5 py-0.5">
									<Icon
										v-if="column.statuses.length > 1"
										:data="element.status_icon" />
									<Icon
										v-if="element.qa_status_icon"
										:data="element.qa_status_icon" />
								</span>
							</div>

							<p class="mt-1.5 text-sm leading-snug break-words line-clamp-3">
								{{ element.subject }}
							</p>

							<div class="mt-2 flex items-end justify-between gap-2 text-xs">
								<span class="flex min-w-0 items-center gap-1.5 text-gray-500">
									<FontAwesomeIcon
										v-if="element.kind"
										v-tooltip="{ content: element.kind_label, delay: 0 }"
										:icon="kindIcons[element.kind] ?? 'fal fa-question-circle'"
										fixed-width />
									<span v-if="element.module_label" class="truncate">{{ element.module_label }}</span>
								</span>
								<span
									v-if="cardPeople(element).length"
									v-tooltip="{ content: cardPeople(element).map((person) => person.name).join(', '), delay: 0 }"
									class="flex shrink-0 -space-x-1.5">
									<TicketUserAvatar
										v-for="person in cardPeople(element).slice(0, 3)"
										:key="person.key"
										:name="person.name"
										:avatar="person.avatar"
										size="xs"
										class="ring-2 ring-white" />
									<span
										v-if="cardPeople(element).length > 3"
										class="flex h-5 w-5 items-center justify-center rounded-full bg-gray-200 text-[8px] font-medium text-gray-600 ring-2 ring-white"
										>+{{ cardPeople(element).length - 3 }}</span
									>
								</span>
							</div>
						</div>
					</template>
				</draggable>
			</div>
		</div>
		</div>
	</div>
	<Teleport to="body">
		<div v-if="assigning" class="fixed inset-0 z-40" @click="cancelAssign" />
		<div
			v-if="assigning"
			class="fixed z-50 w-80 rounded-lg border border-[var(--app-accent-muted)] bg-white p-3 text-xs shadow-xl"
			:style="{ left: assignPosition.x + 'px', top: assignPosition.y + 'px' }">
			<div class="mb-1.5 font-medium">{{ assigning.reference }} <span class="font-normal text-gray-500">{{ assigning.subject }}</span></div>
			<div class="mb-1 text-gray-500">{{ ctrans("Assign to") }}</div>
			<div class="flex max-h-64 flex-col gap-0.5 overflow-y-auto">
				<button
					v-for="engineer in assignees"
					:key="engineer.value"
					type="button"
					class="flex w-full items-center gap-2 rounded px-1.5 py-1 text-left hover:bg-[var(--app-accent-soft)]"
					@click="assignTo(engineer.value)">
					<TicketUserAvatar :name="engineer.label" :avatar="engineer.avatar" size="xs" />
					<span :class="engineer.is_me && 'font-medium'">{{ engineer.label }}</span>
					<span v-if="engineer.is_me" class="text-gray-400">{{ ctrans("me") }}</span>
				</button>
			</div>
		</div>
	</Teleport>
	<TicketAskReporterDialog
		v-if="dropDialogTicket"
		v-model:visible="isDropAskReporterOpen"
		:update-route="{ name: updateRoute, parameters: { ticket: dropDialogTicket.id } }"
		:default-waiting-hours="dropDialogTicket.default_waiting_hours"
		@updated="isDropDialogSaved = true" />
	<TicketStatusNoteDialog
		v-if="dropDialogTicket"
		v-model:visible="isDropStatusNoteOpen"
		:status="dropNoteStatus"
		:update-route="{ name: updateRoute, parameters: { ticket: dropDialogTicket.id } }"
		:can-wait-for-deployment="dropNoteStatus === 'resolved' && dropDialogTicket.status !== 'pending_deploy'"
		:closes-conversation="dropDialogTicket.closes_source"
		@updated="isDropDialogSaved = true" />
	<Dialog :visible="unassigning !== null" modal :header="ctrans('Move back to Todo?')" :style="{ width: '28rem' }" @update:visible="(visible) => !visible && cancelUnassign()">
		<p v-if="unassigning" class="text-sm text-gray-700">
			{{ ctrans(":reference goes back to Todo and :name is taken off it as assignee.", { reference: unassigning.reference, name: unassigning.assignee || ctrans("the assignee") }) }}
		</p>
		<div class="mt-4 flex justify-end gap-x-2">
			<Button type="tertiary" :label="ctrans('Back')" @click="cancelUnassign" />
			<Button type="negative" icon="fal fa-user-times" :label="ctrans('Remove assignee')" @click="confirmUnassign" />
		</div>
	</Dialog>
	<TicketQuickLook v-model:ticket="quickLook" @closed="closeQuickLook" />
</template>

<style scoped>
.thinScrollbar {
    scrollbar-width: thin;
    scrollbar-color: theme('colors.gray.300') transparent;
}

.thinScrollbar::-webkit-scrollbar {
    width: 6px;
}

.thinScrollbar::-webkit-scrollbar-track {
    background: transparent;
}

.thinScrollbar::-webkit-scrollbar-thumb {
    background-color: theme('colors.gray.300');
    border-radius: 9999px;
}
</style>
