<script setup lang="ts">
import { computed } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LeaveMonthGrid, { type LeaveMonthGridData } from "@/Components/HumanResources/LeaveMonthGrid.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { dateLocale } from "@/Composables/dateLocale"

const props = defineProps<{
	team: LeaveMonthGridData & { month: string; scope: "mine" | "all"; has_department: boolean }
}>()

const monthLabel = computed(() => {
	const [year, month] = props.team.month.split("-").map(Number)

	return new Date(year, month - 1, 1).toLocaleDateString(dateLocale(), { month: "long", year: "numeric" })
})

const scopeOptions = computed(() => [
	{ value: "mine" as const, label: ctrans("My department") },
	{ value: "all" as const, label: ctrans("Everyone") },
])

const load = (month: string, scope: string) => {
	router.reload({
		data: { team_month: month, team_scope: scope },
		only: ["calendar"],
		preserveScroll: true,
	} as any)
}

const shiftMonth = (offset: number) => {
	const [year, month] = props.team.month.split("-").map(Number)
	const target = new Date(year, month - 1 + offset, 1)

	load(`${target.getFullYear()}-${String(target.getMonth() + 1).padStart(2, "0")}`, props.team.scope)
}
</script>

<template>
	<div>
		<div class="mb-3 flex flex-wrap items-center gap-2">
			<Button type="tertiary" size="s" icon="fal fa-chevron-left" :tooltip="ctrans('Previous')" @click="shiftMonth(-1)" />
			<h2 aria-live="polite" class="min-w-[10rem] text-center text-lg font-semibold text-gray-800 capitalize">{{ monthLabel }}</h2>
			<Button type="tertiary" size="s" icon="fal fa-chevron-right" :tooltip="ctrans('Next')" @click="shiftMonth(1)" />
			<SegmentedToggle
				v-if="team.has_department"
				class="ml-2"
				:modelValue="team.scope"
				:options="scopeOptions"
				soft
				@update:modelValue="(scope) => load(team.month, scope as string)" />
		</div>

		<LeaveMonthGrid :grid="team" :hide-department="team.scope === 'mine'" />
	</div>
</template>
