<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 14 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import { format } from "date-fns"
import Dialog from "primevue/dialog"
import Select from "primevue/select"
import MultiSelect from "primevue/multiselect"
import DatePicker from "primevue/datepicker"
import InputText from "primevue/inputtext"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import FulfilmentLabourDashboard from "@/Components/Fulfilment/Labour/FulfilmentLabourDashboard.vue"
import type { LabourDashboardData, LabourSession } from "@/Components/Fulfilment/Labour/FulfilmentLabourDashboard.vue"
import { hoursLabel, timeIn } from "@/Components/Warehouse/Team/format"
import { useTabChange } from "@/Composables/tab-change"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUserClock, faUserPlus, faTachometerAlt, faList, faStop, faPencil, faTrashAlt, faCheck, faTimes, faExclamationTriangle } from "@fal"

library.add(faUserClock, faUserPlus, faTachometerAlt, faList, faStop, faPencil, faTrashAlt, faCheck, faTimes, faExclamationTriangle)

type SessionRow = LabourSession & { fulfilment_customer_slug: string | null; seconds: number; recorded_by: string | null; left_running: boolean }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    tabs: TSTabs
    can_record: boolean
    timezone: string
    activities: { value: string; label: string }[]
    staff: { id: number; name: string; is_clocked_in: boolean }[]
    customers: { id: number; name: string }[]
    routes: {
        store: { name: string; parameters: Record<string, number> }
        update: { name: string }
        delete: { name: string }
    }
    dashboard?: LabourDashboardData
    sessions?: {}
}>()

const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const isDialogOpen = ref(false)
const editing = ref<LabourSession | null>(null)
const confirmingDelete = ref(false)
const deleting = ref(false)
const when = ref<"now" | "past">("now")
const whenOptions = [
    { value: "now", label: ctrans("Starting now") },
    { value: "past", label: ctrans("Already done") },
]

type LabourForm = {
    employee_ids: number[]
    activity: string | null
    fulfilment_customer_id: number | null
    started_at: Date | null
    ended_at: Date | null
    note: string
}
const blankForm = (): LabourForm => ({
    employee_ids: [],
    activity: null,
    fulfilment_customer_id: null,
    started_at: null,
    ended_at: null,
    note: "",
})
const form = useForm<LabourForm>(blankForm())

const peopleError = computed(() => {
    const key = Object.keys(form.errors).find((errorKey) => errorKey.startsWith("employee_ids"))
    return key ? (form.errors as Record<string, string>)[key] : ""
})
const isRunning = computed(() => !!editing.value && !editing.value.ended_at)
const needsTimes = computed(() => !!editing.value || when.value === "past")
const canSubmit = computed(() => {
    if (!form.activity) return false
    if (editing.value) return !!form.started_at && (isRunning.value || !!form.ended_at)
    if (!form.employee_ids.length) return false
    return when.value === "now" || (!!form.started_at && !!form.ended_at)
})

const openAssign = () => {
    editing.value = null
    confirmingDelete.value = false
    when.value = "now"
    // Not form.reset(): a successful save makes the saved values the form's defaults.
    Object.assign(form, blankForm())
    form.clearErrors()
    isDialogOpen.value = true
}

const openEdit = (session: LabourSession) => {
    editing.value = session
    confirmingDelete.value = false
    form.clearErrors()
    form.employee_ids = [session.employee_id]
    form.activity = session.activity
    form.fulfilment_customer_id = session.fulfilment_customer_id
    form.started_at = new Date(session.started_at)
    form.ended_at = session.ended_at ? new Date(session.ended_at) : null
    form.note = session.note ?? ""
    isDialogOpen.value = true
}

const moment = (date: Date | null) => (date ? format(date, "yyyy-MM-dd'T'HH:mm:ssXXX") : null)
const visitOptions = {
    preserveScroll: true,
    onSuccess: () => {
        isDialogOpen.value = false
    },
}

const submit = () => {
    if (!canSubmit.value) {
        return
    }
    if (editing.value) {
        form.transform((data) => ({
            activity: data.activity,
            fulfilment_customer_id: data.fulfilment_customer_id,
            started_at: moment(data.started_at),
            ended_at: moment(data.ended_at),
            note: data.note || null,
        })).patch(route(props.routes.update.name, { fulfilmentWorkSession: editing.value.id }), visitOptions)
        return
    }
    form.transform((data) => ({
        employee_ids: data.employee_ids,
        activity: data.activity,
        fulfilment_customer_id: data.fulfilment_customer_id,
        started_at: when.value === "past" ? moment(data.started_at) : null,
        ended_at: when.value === "past" ? moment(data.ended_at) : null,
        note: data.note || null,
    })).post(route(props.routes.store.name, props.routes.store.parameters), visitOptions)
}

const deleteSession = () => {
    if (!editing.value) {
        return
    }
    if (!confirmingDelete.value) {
        confirmingDelete.value = true
        return
    }
    router.delete(route(props.routes.delete.name, { fulfilmentWorkSession: editing.value.id }), {
        ...visitOptions,
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
    })
}

const stoppingId = ref<number | null>(null)
const stopErrors = ref<Record<number, string>>({})
const stop = (session: LabourSession) => {
    stopErrors.value[session.id] = ""
    router.patch(route(props.routes.update.name, { fulfilmentWorkSession: session.id }), { stop: true }, {
        preserveScroll: true,
        onStart: () => (stoppingId.value = session.id),
        onFinish: () => (stoppingId.value = null),
        onError: (errors) => (stopErrors.value[session.id] = Object.values(errors)[0] as string),
    })
}

const sameDay = (row: SessionRow) => !!row.ended_at && timeIn(row.started_at, props.timezone, "yyyy-MM-dd") === timeIn(row.ended_at, props.timezone, "yyyy-MM-dd")
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="can_record" #otherBefore>
            <Button type="create" :icon="faUserPlus" :label="ctrans('Assign staff')" data-track="action:fulfilment-labour-assign" @click="openAssign" />
        </template>
    </PageHeading>
    <Tabs :current="currentTab" :navigation="tabs['navigation']" @update:tab="handleTabUpdate" />

    <FulfilmentLabourDashboard v-if="currentTab === 'dashboard'" :data="dashboard" :canRecord="can_record" :stoppingId="stoppingId" :stopErrors="stopErrors" @assign="openAssign" @edit="openEdit" @stop="stop" />

    <Table v-else-if="currentTab === 'sessions'" :resource="sessions" name="sessions" class="mt-5">
        <template #cell(employee_name)="{ item: row }">
            <div class="font-medium">{{ row.employee_name }}</div>
            <component
                :is="can_record ? 'button' : 'span'"
                v-if="row.left_running"
                :type="can_record ? 'button' : undefined"
                class="mt-0.5 inline-flex w-fit items-center gap-1 whitespace-nowrap rounded bg-amber-50 px-1.5 py-0.5 text-xs font-medium text-amber-700"
                :class="can_record ? 'hover:bg-amber-100 focus:outline-none focus:ring-2 focus:ring-[var(--app-accent)]' : ''"
                @click="can_record && openEdit(row)"
            >
                <FontAwesomeIcon :icon="faExclamationTriangle" aria-hidden="true" />{{ ctrans("Left running: set the end") }}
            </component>
        </template>

        <template #cell(activity)="{ item: row }">
            <span class="whitespace-nowrap">{{ row.activity_label }}</span>
        </template>

        <template #cell(customer_name)="{ item: row }">
            <Link
                v-if="row.fulfilment_customer_slug"
                :href="route('grp.org.fulfilments.show.crm.customers.show', [route().params['organisation'], route().params['fulfilment'], row.fulfilment_customer_slug])"
                class="font-medium text-gray-700 hover:underline">
                {{ row.customer_name }}
            </Link>
            <span v-else class="text-gray-400">–</span>
        </template>

        <template #cell(started_at)="{ item: row }">
            <span class="whitespace-nowrap tabular-nums">{{ timeIn(row.started_at, timezone, "EEE d MMM HH:mm") }}</span>
        </template>

        <template #cell(ended_at)="{ item: row }">
            <span v-if="!row.ended_at" class="whitespace-nowrap rounded bg-green-50 px-1.5 py-0.5 text-xs font-medium text-green-700">{{ ctrans("Running") }}</span>
            <span v-else class="whitespace-nowrap tabular-nums">{{ timeIn(row.ended_at, timezone, sameDay(row) ? "HH:mm" : "EEE d MMM HH:mm") }}</span>
        </template>

        <template #cell(seconds)="{ item: row }">
            <div class="whitespace-nowrap text-right tabular-nums">{{ hoursLabel(row.seconds, "0m") }}</div>
        </template>

        <template #cell(note)="{ item: row }">
            <span class="text-gray-500">{{ row.note }}</span>
        </template>

        <template #cell(actions)="{ item: row }">
            <div v-if="can_record" class="flex flex-col items-end gap-1">
                <div class="flex items-center gap-1">
                    <Button v-if="!row.ended_at" type="tertiary" size="xs" :label="ctrans('Stop')" :loading="stoppingId === row.id" data-track="action:fulfilment-labour-stop" @click="stop(row)">
                        <template #icon><FontAwesomeIcon :icon="faStop" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" size="xs" :label="ctrans('Edit')" :icon="faPencil" data-track="action:fulfilment-labour-edit" @click="openEdit(row)" />
                </div>
                <p v-if="stopErrors[row.id]" class="text-xs text-red-600">{{ stopErrors[row.id] }}</p>
            </div>
        </template>
    </Table>

    <Dialog v-model:visible="isDialogOpen" modal :header="editing ? ctrans('Edit fulfilment work') : ctrans('Assign staff to fulfilment work')" :style="{ width: '30rem' }">
        <div class="space-y-4">
            <div>
                <label class="mb-1 block text-sm font-medium">{{ editing ? ctrans("Person") : ctrans("People") }} <span v-if="!editing" class="text-red-500">*</span></label>
                <div v-if="editing" class="text-sm">{{ editing.employee_name }}</div>
                <MultiSelect
                    v-else
                    v-model="form.employee_ids"
                    :options="staff"
                    optionLabel="name"
                    optionValue="id"
                    filter
                    display="chip"
                    :showToggleAll="false"
                    class="w-full"
                    :pt="{ label: { class: '!flex-wrap !whitespace-normal' } }"
                    :placeholder="ctrans('Choose who is doing the work')"
                >
                    <template #option="{ option }">
                        <span>{{ option.name }}</span>
                        <span v-if="!option.is_clocked_in" class="ml-1.5 text-xs text-gray-400">{{ ctrans("Not clocked in") }}</span>
                    </template>
                </MultiSelect>
                <div v-if="peopleError" class="mt-1 text-xs text-red-600">{{ peopleError }}</div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">{{ ctrans("Activity") }} <span class="text-red-500">*</span></label>
                <Select v-model="form.activity" :options="activities" optionLabel="label" optionValue="value" class="w-full" :placeholder="ctrans('Choose what they are doing')" />
                <div v-if="form.errors.activity" class="mt-1 text-xs text-red-600">{{ form.errors.activity }}</div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">{{ ctrans("Customer") }} <span class="font-normal text-gray-400">{{ ctrans("(optional)") }}</span></label>
                <Select v-model="form.fulfilment_customer_id" :options="customers" optionLabel="name" optionValue="id" filter showClear class="w-full" :placeholder="ctrans('No customer in particular')" />
                <div v-if="form.errors.fulfilment_customer_id" class="mt-1 text-xs text-red-600">{{ form.errors.fulfilment_customer_id }}</div>
            </div>

            <div v-if="!editing">
                <SegmentedToggle v-model="when" :options="whenOptions" :ariaLabel="ctrans('When')" />
                <p v-if="when === 'now'" class="mt-1 text-xs text-gray-500">{{ ctrans("The clock starts now and runs until you press Stop. Somebody already on another fulfilment job is moved to this one.") }}</p>
            </div>

            <div v-if="needsTimes" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-sm font-medium">{{ ctrans("From") }} <span class="text-red-500">*</span></label>
                    <DatePicker v-model="form.started_at" showTime hourFormat="24" :maxDate="new Date()" dateFormat="yy-mm-dd" class="w-full" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">{{ ctrans("To") }} <span v-if="!isRunning" class="text-red-500">*</span></label>
                    <DatePicker v-model="form.ended_at" showTime hourFormat="24" :minDate="form.started_at ?? undefined" :maxDate="new Date()" dateFormat="yy-mm-dd" :showButtonBar="isRunning" class="w-full" :placeholder="isRunning ? ctrans('Still running') : undefined" />
                </div>
                <div v-if="form.errors.started_at || form.errors.ended_at" class="col-span-2 text-xs text-red-600">{{ form.errors.started_at || form.errors.ended_at }}</div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">{{ ctrans("Note") }} <span class="font-normal text-gray-400">{{ ctrans("(optional)") }}</span></label>
                <InputText v-model="form.note" class="w-full" maxlength="255" :placeholder="ctrans('e.g. unloading the 40ft container')" />
                <div v-if="form.errors.note" class="mt-1 text-xs text-red-600">{{ form.errors.note }}</div>
            </div>

            <p v-if="needsTimes" class="text-xs text-gray-500">{{ ctrans("Hours count only the time the person was clocked in, so a lunch break is left out.") }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDialogOpen = false">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="editing" type="tertiary" class="shrink-0" :label="confirmingDelete ? ctrans('Press again to delete') : ctrans('Delete')" :loading="deleting" data-track="action:fulfilment-labour-delete" @click="deleteSession">
                    <template #icon><FontAwesomeIcon :icon="faTrashAlt" class="text-amber-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :icon="faCheck" :label="editing ? ctrans('Save') : when === 'now' ? ctrans('Start the clock') : ctrans('Record the work')" :loading="form.processing" :disabled="!canSubmit" @click="submit" />
            </div>
        </template>
    </Dialog>
</template>
