<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 12 May 2024 21:59:08 British Summer Time, Sheffield, UK
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->
<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Link } from '@inertiajs/vue3'
import Table from '@/Components/Table/Table.vue'
import EmployeeAvatar from '@/Components/HumanResources/EmployeeAvatar.vue'
import { useFormatTime, useSecondsToMS } from '@/Composables/useFormatTime'
import { workplaceClock } from '@/Composables/useWorkplaceTime'
import { Timesheet } from "@/types/timesheet"
import { useLocaleStore } from '@/Stores/locale'

defineProps<{
    data: {}
    tab?: string
}>()

const locale = useLocaleStore()

const employeeTimesheetsRoute = (timesheet: Timesheet) => {
    const params = route().params as Record<string, string | undefined>

    return (route as any)(
        "grp.org.hr.employees.show.timesheets.index",
        [params["organisation"], (timesheet as any).subject_slug]
    )
}

const timesheetRoute = (timesheet: Timesheet) => {
    const params = route().params as Record<string, string | undefined>

    switch (route().current()) {
        case "grp.org.hr.employees.show":
            return (route as any)(
                "grp.org.hr.employees.show.timesheets.show",
                [params["organisation"],
                params["employee"],
                timesheet.id])
        case "grp.overview.hr.timesheets.index":
            return (route as any)(
                "grp.org.hr.timesheets.show",
                [
                    timesheet.organisation_slug,
                    timesheet.id
                ])
        default:
            return (route as any)(
                "grp.org.hr.timesheets.show",
                [
                    params["organisation"],
                    timesheet.id
                ])
    }
}

</script>

<template>
    <Table :resource="data" class="mt-5" :name="tab">
        <!-- Column: Date -->
        <template #cell(date)="{ item: timesheet }">
            <div class="text-gray-500">
                <Link :href="timesheetRoute(timesheet)" class="whitespace-nowrap primaryLink">
                    {{ useFormatTime(timesheet.date ?? timesheet.start_at, { localeCode: locale.language.code }) }}
                </Link>
            </div>
        </template>

        <!-- Column: Name (Jika ada) -->
        <template #cell(subject_name)="{ item: timesheet }">
            <div class="font-medium text-gray-900 flex items-center gap-x-1.5">
                <EmployeeAvatar :name="timesheet.subject_name" :image="(timesheet as any).avatar" size="xs" />
                <Link
                    v-if="timesheet.subject_slug"
                    :href="employeeTimesheetsRoute(timesheet)"
                    class="primaryLink"
                >
                    {{ timesheet.subject_name }}
                </Link>
                <span v-else>{{ timesheet.subject_name }}</span>
                <span
                    v-if="(timesheet as any).subject_has_left"
                    class="inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium bg-gray-100 text-gray-500"
                >
                    {{ ctrans("Has left") }}
                </span>
            </div>
        </template>

        <!-- Column: Job Position (NEW) -->
        <template #cell(job_position)="{ item: timesheet }">
            <div class="text-gray-500 text-sm">
                {{ timesheet.job_position }}
            </div>
        </template>

        <!-- Column: Start at -->
        <template #cell(start_at)="{ item: user }">
            <div class="whitespace-nowrap">
                 {{ user.start_time_local ?? workplaceClock(user.start_at) }}
            </div>
        </template>

        <!-- Column: End at -->
        <template #cell(end_at)="{ item: user }">
            <div class="whitespace-nowrap">
               {{ user.end_time_local ?? workplaceClock(user.end_at) }}
            </div>
        </template>

        <template #cell(notes)="{ item: timesheet }">
            <div class="max-w-[10rem] truncate text-gray-600" :title="timesheet.notes || undefined">
                {{ timesheet.notes || "-" }}
            </div>
        </template>

        <!-- Column: Working duration -->
        <template #cell(working_duration)="{ item: user }">
            <div class="tabular-nums font-mono">
                {{ useSecondsToMS(user.working_duration) }}
            </div>
        </template>

        <!-- Column: Breaks Duration -->
        <template #cell(breaks_duration)="{ item: user }">
            <div class="tabular-nums font-mono text-gray-500">
                {{ useSecondsToMS(user.breaks_duration) }}
            </div>
        </template>

        <!-- Column: Clock In Count (NEW) -->
        <template #cell(clock_in_count)="{ item: timesheet }">
            <div class="tabular-nums text-center">
                {{ timesheet.clock_in_count }}
            </div>
        </template>

        <!-- Column: Clock Out Count (NEW) -->
        <template #cell(clock_out_count)="{ item: timesheet }">
            <div class="tabular-nums text-center">
                {{ timesheet.clock_out_count }}
            </div>
        </template>

        <!-- Column: Clockings (per-employee summary) -->
        <template #cell(clockings)="{ item: timesheet }">
            <div class="tabular-nums text-center">
                {{ timesheet.clockings }}
            </div>
        </template>

        <!-- Column: Paid time -->
        <template #cell(paid_duration)="{ item: timesheet }">
            <div class="tabular-nums font-mono">
                {{ timesheet.paid_duration ? useSecondsToMS(timesheet.paid_duration) : '-' }}
            </div>
        </template>

        <!-- Column: Unpaid overtime -->
        <template #cell(unpaid_overtime_duration)="{ item: timesheet }">
            <div class="tabular-nums font-mono text-gray-500">
                {{ timesheet.unpaid_overtime_duration ? useSecondsToMS(timesheet.unpaid_overtime_duration) : '-' }}
            </div>
        </template>

        <!-- Column: Paid overtime -->
        <template #cell(paid_overtime_duration)="{ item: timesheet }">
            <div class="tabular-nums font-mono text-gray-500">
                {{ timesheet.paid_overtime_duration ? useSecondsToMS(timesheet.paid_overtime_duration) : '-' }}
            </div>
        </template>

        <!-- Column: Worked -->
        <template #cell(worked)="{ item: timesheet }">
            <div class="tabular-nums font-mono">
                {{ timesheet.worked ? useSecondsToMS(timesheet.worked) : '-' }}
            </div>
        </template>

        <!-- Columns: weekday breakdown (per-employee day-by-day view) -->
        <template
            v-for="day in ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday', 'work_week', 'weekend']"
            :key="day"
            #[`cell(${day})`]="{ item: timesheet }"
        >
            <div class="tabular-nums font-mono">
                {{ timesheet[day] ? useSecondsToMS(timesheet[day]) : '-' }}
            </div>
        </template>

    </Table>
</template>
