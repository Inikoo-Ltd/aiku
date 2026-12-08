<script setup lang="ts">
import { computed } from "vue"
import { router } from "@inertiajs/vue3"
import Select from "primevue/select"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LeaveMonthGrid, { type LeaveMonthGridData } from "@/Components/HumanResources/LeaveMonthGrid.vue"
import { fieldFocusClass } from "@/Composables/useHrFormControls"
import { ctrans } from "@/Composables/useTrans"

const props = defineProps<{
	team: LeaveMonthGridData & { month: string; department: string; departments: string[] }
}>()

const monthLabel = computed(() => {
	const [year, month] = props.team.month.split("-").map(Number)

	return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: "long", year: "numeric" })
})

const departmentOptions = computed(() => [
	{ value: "all", label: ctrans("All departments") },
	...props.team.departments.map((department) => ({ value: department, label: department })),
])

const load = (month: string, department: string) => {
	router.reload({
		data: { team_month: month, team_department: department },
		only: ["calendar"],
		preserveScroll: true,
	} as any)
}

const shiftMonth = (offset: number) => {
	const [year, month] = props.team.month.split("-").map(Number)
	const target = new Date(year, month - 1 + offset, 1)

	load(`${target.getFullYear()}-${String(target.getMonth() + 1).padStart(2, "0")}`, props.team.department)
}
</script>

<template>
	<div>
		<div class="mb-3 flex flex-wrap items-center gap-2">
			<Button type="tertiary" size="s" icon="fal fa-chevron-left" :tooltip="ctrans('Previous')" @click="shiftMonth(-1)" />
			<h2 aria-live="polite" class="min-w-[10rem] text-center text-lg font-semibold text-gray-800 capitalize">{{ monthLabel }}</h2>
			<Button type="tertiary" size="s" icon="fal fa-chevron-right" :tooltip="ctrans('Next')" @click="shiftMonth(1)" />
			<Select
				v-if="team.departments.length"
				:modelValue="team.department"
				:options="departmentOptions"
				optionLabel="label"
				optionValue="value"
				size="small"
				class="ml-2 min-w-[12rem]"
				:class="fieldFocusClass"
				@update:modelValue="(department: string) => load(team.month, department)" />
		</div>

		<LeaveMonthGrid :grid="team" />
	</div>
</template>
