<script setup lang="ts">
import EmployeeAvatar from "@/Components/HumanResources/EmployeeAvatar.vue"
import { ctrans } from "@/Composables/useTrans"

export type LeaveMonthGridLeave = {
	id?: number
	start_date: string
	end_date: string
	status?: string | null
	type_label: string
	code: string
	color: string
	text_color: string
	[key: string]: any
}

export type LeaveMonthGridCell = {
	date: string
	span: number
	kind: "leave" | "weekend" | "holiday" | "day"
	is_today: boolean
	leave: LeaveMonthGridLeave | null
}

export type LeaveMonthGridData = {
	title: string
	days: { date: string; day: number; weekday: string; is_weekend: boolean; is_today: boolean; holiday: string | null }[]
	rows: { id: number; name: string; surname_first: string; avatar?: any; department?: string | null; cells: LeaveMonthGridCell[] }[]
	legend: { label: string; code: string; color: string; text_color: string }[]
}

const props = defineProps<{
	grid: LeaveMonthGridData
	surnameFirst?: boolean
	hideDepartment?: boolean
	clickable?: boolean
}>()

const emit = defineEmits<{ open: [leave: LeaveMonthGridLeave] }>()

const pendingStripes = "repeating-linear-gradient(135deg, rgba(255,255,255,0.45) 0 4px, transparent 4px 8px)"

const cellLabel = (cell: LeaveMonthGridCell): string => {
	if (!cell.leave) {
		return ""
	}

	const label = cell.span >= 4 ? cell.leave.type_label : cell.leave.code

	return cell.leave.status === "pending" ? `${label}?` : label
}

const leaveStyle = (cell: LeaveMonthGridCell): Record<string, string> => ({
	backgroundColor: cell.leave?.color ?? "#94a3b8",
	color: cell.leave?.text_color ?? "#ffffff",
	backgroundImage: cell.leave?.status === "pending" ? pendingStripes : "none",
})

const holidayLabel = (date: string): string | undefined => props.grid.days.find((day) => day.date === date)?.holiday ?? undefined
</script>

<template>
	<div class="overflow-x-auto">
		<table class="w-full border-separate border-spacing-[2px] text-xs">
			<thead>
				<tr>
					<th class="sticky left-0 z-10 bg-white px-2 pb-1 text-left align-bottom text-lg font-normal whitespace-nowrap text-gray-800">
						<div class="text-xs font-normal text-gray-500 tabular-nums">
							{{ ctrans(grid.rows.length === 1 ? ":count employee" : ":count employees", { count: String(grid.rows.length) }) }}
						</div>
					</th>
					<th
						v-for="day in grid.days"
						:key="day.date"
						class="min-w-[2rem] px-0.5 pb-1 text-center align-bottom font-normal whitespace-nowrap"
						:class="day.is_today ? 'text-gray-900' : 'text-gray-600'"
						:title="day.holiday ?? undefined">
						<div class="text-sm tabular-nums" :class="[day.holiday ? 'text-red-600' : '', day.is_today ? 'font-semibold' : '']">
							<span class="relative">{{ day.day }}<span v-if="day.is_today" class="absolute -right-2 top-0.5 h-1.5 w-1.5 rounded-full bg-[var(--app-accent)]" :title="ctrans('Today')" /></span>
						</div>
						<div class="text-[10px] text-gray-500">{{ day.weekday }}</div>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-if="grid.rows.length === 0">
					<td :colspan="grid.days.length + 1" class="p-8 text-center text-gray-500">
						{{ ctrans("No employees found.") }}
					</td>
				</tr>
				<tr v-for="row in grid.rows" :key="row.id">
					<td class="sticky left-0 z-10 bg-gray-50 px-2 py-1 whitespace-nowrap">
						<div class="flex items-center gap-2">
							<EmployeeAvatar :name="row.name" :image="row.avatar" size="xs" class="shrink-0" />
							<span class="text-gray-900">{{ surnameFirst ? row.surname_first : row.name }}</span>
							<span v-if="row.department && !hideDepartment" class="text-gray-400">{{ row.department }}</span>
						</div>
					</td>
					<template v-for="cell in row.cells" :key="`${row.id}-${cell.date}`">
						<td v-if="cell.kind === 'leave' && cell.leave" :colspan="cell.span" class="h-8 p-0">
							<button
								v-if="clickable"
								type="button"
								class="h-8 w-full truncate px-1 text-center text-[11px] font-semibold hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] focus-visible:ring-offset-1"
								:style="leaveStyle(cell)"
								:title="`${cell.leave.type_label} · ${cell.leave.start_date} – ${cell.leave.end_date}`"
								@click="emit('open', cell.leave)">
								{{ cellLabel(cell) }}
							</button>
							<div
								v-else
								class="h-8 w-full truncate px-1 text-center text-[11px] leading-8 font-semibold"
								:style="leaveStyle(cell)"
								:title="`${cell.leave.type_label} · ${cell.leave.start_date} – ${cell.leave.end_date}`">
								{{ cellLabel(cell) }}
							</div>
						</td>
						<td v-else-if="cell.kind === 'weekend'" class="h-8 bg-gray-400 text-center text-gray-200 night:bg-gray-200 night:text-gray-500" aria-hidden="true">×</td>
						<td v-else-if="cell.kind === 'holiday'" class="h-8 bg-red-100" :title="holidayLabel(cell.date)" />
						<td v-else class="h-8 bg-gray-100" />
					</template>
				</tr>
			</tbody>
		</table>

		<div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-600">
			<span v-for="item in grid.legend" :key="item.label" class="inline-flex items-center gap-1.5">
				<span class="inline-flex h-4 min-w-[1.25rem] items-center justify-center px-1 text-[10px] font-semibold" :style="{ backgroundColor: item.color, color: item.text_color }">{{ item.code }}</span>
				{{ item.label }}
			</span>
			<span class="inline-flex items-center gap-1.5">
				<span class="h-4 w-5 bg-red-100" aria-hidden="true" />
				{{ ctrans("Public holiday") }}
			</span>
			<span class="inline-flex items-center gap-1.5">
				<span class="h-4 w-5 bg-gray-400 text-center text-[10px] leading-4 text-gray-200 night:bg-gray-200 night:text-gray-500" aria-hidden="true">×</span>
				{{ ctrans("Weekend") }}
			</span>
			<span class="inline-flex items-center gap-1.5">
				? {{ ctrans("Pending approval") }}
			</span>
		</div>
	</div>
</template>
