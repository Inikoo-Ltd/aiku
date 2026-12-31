<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 16 May 2024 17:12:16 British Summer Time, Sheffield, UK
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import Table from '@/Components/Table/Table.vue'
import { Clocking } from "@/types/clocking"
import Icon from "@/Components/Icon.vue"
import Button from '@/Components/Elements/Buttons/Button.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import Modal from '@/Components/Utils/Modal.vue'
import ModalConfirmationDelete from '@/Components/Utils/ModalConfirmationDelete.vue'
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import InputText from '@/Components/Pure/InputText.vue'
import { library } from "@fortawesome/fontawesome-svg-core"
import { faClock, faDoorClosed, faDoorOpen, faTrash } from "@fal"
import { faEdit, faPlus } from "@fas"
import { format } from 'date-fns'
import axios from 'axios'
import { computed, ref } from 'vue'
import { notify } from '@kyvg/vue3-notification'
import { ctrans } from '@/Composables/useTrans'
import { useFormatTime } from '@/Composables/useFormatTime'
import { toWorkplaceDate, workplaceClock, workplaceIso } from '@/Composables/useWorkplaceTime'

const props = defineProps<{
    data: any
    tab?: string
    storeClockingRoute?: string
    timesheetDate?: string
    timezone?: string | null
}>()

library.add(faClock, faDoorOpen, faDoorClosed, faEdit, faPlus, faTrash)

const defaultClockedAt = (): Date => {
    const now = toWorkplaceDate(new Date(), props.timezone)

    if (!props.timesheetDate) {
        return now
    }

    const [year, month, day] = props.timesheetDate.split('-').map(Number)

    return new Date(year, month - 1, day, now.getHours(), now.getMinutes(), now.getSeconds())
}

const isClockOutModalOpen = ref(false)
const isClockInModalOpen = ref(false)
const selectedTimeTracker = ref<any | null>(null)
const clockOutTime = ref<Date | null>(null)
const clockInTime = ref<Date | null>(null)
const isSubmitting = ref(false)
const errorMsg = ref<string | null>(null)

const isAddModalOpen = ref(false)
const newClockedAt = ref<Date | null>(null)
const newNotes = ref<string>('')
const isAddSubmitting = ref(false)
const addErrorMsg = ref<string | null>(null)

const isEditTimeModalOpen = ref(false)
const editTimeRoute = ref<string | null>(null)
const editTimeLabel = ref<string>('')
const editTimeValue = ref<Date | null>(null)
const isEditTimeSubmitting = ref(false)
const editTimeErrorMsg = ref<string | null>(null)

const lockReason = ref<string>('')
const lockedForPayroll = computed<boolean>(() => !!(props.data?.locked_for_payroll ?? props.data?.meta?.locked_for_payroll))

const canEdit = computed<boolean>(() => {
    if (!props.data) {
        return false
    }

    if ('can_edit_time_trackers' in props.data) {
        return !!props.data.can_edit_time_trackers
    }

    if ('meta' in props.data && props.data.meta && 'can_edit_time_trackers' in props.data.meta) {
        return !!props.data.meta.can_edit_time_trackers
    }

    return false
})

function clockingRoute(clocking: Clocking) {
    const routeParams = route().params as any

    switch (route().current()) {
        case 'grp.org.hr.clocking_machines.show':
            return route(
                'grp.org.hr.clocking_machines.show.clockings.show',
                [routeParams['clockingMachine'], clocking.slug])

        case 'grp.org.hr.workplaces.show.clocking_machines.show':
            return route(
                'grp.org.hr.workplaces.show.clocking_machines.show.clockings.show',
                [routeParams['workplace'], routeParams['clockingMachine'], clocking.slug])
        case 'grp.org.hr.workplaces.show.clockings.index':
            return route(
                'grp.org.hr.workplaces.show.clockings.show',
                [clocking.workplace_slug, clocking.slug])
        case 'grp.org.hr.clocking_machines.clockings.index':
            return route(
                'grp.org.hr.clocking_machines.show.clockings.show',
                [clocking.clocking_machine_slug, clocking.slug])
        case 'grp.org.hr.workplaces.show.clocking_machines.show.clockings.index':
            return route(
                'grp.org.hr.workplaces.show.clocking_machines.show.clockings.show',
                [clocking.workplace_slug, clocking.clocking_machine_slug, clocking.slug]
            )
        default:
            return route(
                'grp.org.hr.clockings.show',
                [clocking.slug])
    }

}

const openClockOutModal = (timeTracker: any): void => {
    selectedTimeTracker.value = timeTracker
    clockOutTime.value = toWorkplaceDate(timeTracker?.starts_at ?? new Date(), props.timezone)
    errorMsg.value = null
    isClockOutModalOpen.value = true
}

const closeClockOutModal = (): void => {
    isClockOutModalOpen.value = false
    selectedTimeTracker.value = null
    clockOutTime.value = null
    errorMsg.value = null
}

const submitClockOut = async (): Promise<void> => {
    if (!selectedTimeTracker.value || !clockOutTime.value || !selectedTimeTracker.value.clock_out_route) {
        return
    }

    isSubmitting.value = true
    errorMsg.value = null

    try {
        const timezone = props.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
        const clockedAtTime = `${format(clockOutTime.value, 'HH:mm')}:00`

        await axios.patch(
            selectedTimeTracker.value.clock_out_route,
            {
                clocked_at_time: clockedAtTime,
                timezone,
                lock_reason: lockReason.value || undefined,
            }
        )

        notify({
            title: ctrans('Success'),
            text: ctrans('Clock out added successfully.'),
            type: 'success',
        })

        router.reload({
            only: [props.tab || 'time_trackers', 'timesheet']
        })

        closeClockOutModal()
    } catch (e: any) {
        const message = e?.response?.data?.message ?? ctrans('Failed to add clock out.')
        errorMsg.value = message

        notify({
            title: ctrans('Failed'),
            text: message,
            type: 'error',
        })
    } finally {
        isSubmitting.value = false
    }
}

const openClockInModal = (timeTracker: any): void => {
    selectedTimeTracker.value = timeTracker
    clockInTime.value = toWorkplaceDate(timeTracker?.ends_at ?? new Date(), props.timezone)
    errorMsg.value = null
    isClockInModalOpen.value = true
}

const closeClockInModal = (): void => {
    isClockInModalOpen.value = false
    selectedTimeTracker.value = null
    clockInTime.value = null
    errorMsg.value = null
}

const submitClockIn = async (): Promise<void> => {
    if (!selectedTimeTracker.value || !clockInTime.value || !selectedTimeTracker.value.clock_in_route) {
        return
    }

    isSubmitting.value = true
    errorMsg.value = null

    try {
        const timezone = props.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
        const clockedAtTime = `${format(clockInTime.value, 'HH:mm')}:00`

        await axios.patch(
            selectedTimeTracker.value.clock_in_route,
            {
                clocked_at_time: clockedAtTime,
                timezone,
                lock_reason: lockReason.value || undefined,
            }
        )

        notify({
            title: ctrans('Success'),
            text: ctrans('Clock in added successfully.'),
            type: 'success',
        })

        router.reload({
            only: [props.tab || 'time_trackers', 'timesheet']
        })

        closeClockInModal()
    } catch (e: any) {
        const message = e?.response?.data?.message ?? ctrans('Failed to add clock in.')
        errorMsg.value = message

        notify({
            title: ctrans('Failed'),
            text: message,
            type: 'error',
        })
    } finally {
        isSubmitting.value = false
    }
}

const openEditTimeModal = (route: string, label: string, currentValue: string | null): void => {
    editTimeRoute.value = route
    editTimeLabel.value = label
    editTimeValue.value = toWorkplaceDate(currentValue ?? new Date(), props.timezone)
    editTimeErrorMsg.value = null
    isEditTimeModalOpen.value = true
}

const closeEditTimeModal = (): void => {
    isEditTimeModalOpen.value = false
    editTimeRoute.value = null
    editTimeValue.value = null
    editTimeErrorMsg.value = null
}

const submitEditTime = async (): Promise<void> => {
    if (!editTimeRoute.value || !editTimeValue.value) {
        return
    }

    isEditTimeSubmitting.value = true
    editTimeErrorMsg.value = null

    try {
        await axios.patch(editTimeRoute.value, {
            clocked_at: workplaceIso(editTimeValue.value, props.timezone),
            lock_reason: lockReason.value || undefined,
        })

        notify({
            title: ctrans('Success'),
            text: ctrans('Clocking time updated successfully.'),
            type: 'success',
        })

        router.reload({
            only: [props.tab || 'time_trackers', 'clockings', 'timesheet']
        })

        closeEditTimeModal()
    } catch (e: any) {
        const message = e?.response?.data?.message ?? ctrans('Failed to update clocking time.')
        editTimeErrorMsg.value = message

        notify({
            title: ctrans('Failed'),
            text: message,
            type: 'error',
        })
    } finally {
        isEditTimeSubmitting.value = false
    }
}

const openAddModal = (): void => {
    newClockedAt.value = defaultClockedAt()
    newNotes.value = ''
    addErrorMsg.value = null
    isAddModalOpen.value = true
}

const closeAddModal = (): void => {
    isAddModalOpen.value = false
    newClockedAt.value = null
    newNotes.value = ''
    addErrorMsg.value = null
}

const submitAddClocking = async (): Promise<void> => {
    if (!props.storeClockingRoute || !newClockedAt.value) {
        return
    }

    isAddSubmitting.value = true
    addErrorMsg.value = null

    try {
        await axios.post(props.storeClockingRoute, {
            clocked_at: workplaceIso(newClockedAt.value, props.timezone),
            notes: newNotes.value || null,
            lock_reason: lockReason.value || undefined,
        })

        notify({
            title: ctrans('Success'),
            text: ctrans('Clocking added successfully.'),
            type: 'success',
        })

        router.reload({
            only: [props.tab || 'time_trackers', 'timesheet']
        })

        closeAddModal()
    } catch (e: any) {
        const message = e?.response?.data?.message ?? ctrans('Failed to add clocking.')
        addErrorMsg.value = message

        notify({
            title: ctrans('Failed'),
            text: message,
            type: 'error',
        })
    } finally {
        isAddSubmitting.value = false
    }
}

</script>

<template>
    <div>
        <div v-if="lockedForPayroll" class="mx-4 mt-4 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2 text-sm text-gray-700">
            <span class="font-medium">{{ ctrans('Locked for payroll') }}</span>
            · {{ ctrans('This artisan was already paid for this day. Only the accountant or the production manager can change its clockings, with a reason.') }}
        </div>
        <div v-if="canEdit && storeClockingRoute" class="flex justify-end px-4 pt-4">
            <Button
                type="create"
                size="xs"
                :icon="faPlus"
                :label="ctrans('Add clocking')"
                @click="openAddModal"
            />
        </div>

        <Table :resource="data" :name="tab" class="mt-5">
            <template #cell(slug)="{ item: clocking }">
                <Link :href="clockingRoute(clocking)">
                    {{ clocking['slug'] }}
                </Link>
            </template>

            <template #cell(starts_at)="{ item: clocking }">
                <div class="flex items-center gap-x-1.5">
                    {{ workplaceClock(clocking.starts_at, timezone) }}
                    <button
                        v-if="canEdit && clocking.edit_clock_in_route"
                        type="button"
                        class="text-gray-300 hover:text-gray-600"
                        :aria-label="ctrans('Edit clock in time')"
                        @click="openEditTimeModal(clocking.edit_clock_in_route, ctrans('Edit clock in time'), clocking.starts_at)"
                    >
                        <FontAwesomeIcon :icon="faEdit" class="w-3 h-3" fixed-width />
                    </button>
                </div>
            </template>

            <template #cell(ends_at)="{ item: clocking }">
                <div class="flex items-center gap-x-1.5">
                    {{ workplaceClock(clocking.ends_at, timezone) }}
                    <button
                        v-if="canEdit && clocking.edit_clock_out_route"
                        type="button"
                        class="text-gray-300 hover:text-gray-600"
                        :aria-label="ctrans('Edit clock out time')"
                        @click="openEditTimeModal(clocking.edit_clock_out_route, ctrans('Edit clock out time'), clocking.ends_at)"
                    >
                        <FontAwesomeIcon :icon="faEdit" class="w-3 h-3" fixed-width />
                    </button>
                </div>
            </template>

            <template #cell(status)="{ item: clocking }">
                <Icon :data="clocking['status']" class="px-1" />
            </template>

            <template v-if="canEdit" #cell(action)="{ item: clocking }">
                <div class="flex items-center gap-x-2 whitespace-nowrap">
                    <Button
                        v-if="canEdit && clocking.can_add_clock_in"
                        type="transparent"
                        size="xs"
                        :icon="faPlus"
                        :label="ctrans('Add clock in')"
                        class="whitespace-nowrap"
                        @click="openClockInModal(clocking)"
                    />

                    <Button
                        v-if="canEdit && clocking.can_add_clock_out"
                        type="transparent"
                        size="xs"
                        :icon="faPlus"
                        :label="ctrans('Add clock out')"
                        class="whitespace-nowrap"
                        @click="openClockOutModal(clocking)"
                    />

                    <ModalConfirmationDelete
                        v-if="clocking.delete_route"
                        :routeDelete="lockedForPayroll ? { ...clocking.delete_route, method: 'post' } : clocking.delete_route"
                        :isWithMessage="lockedForPayroll"
                        keyMessage="lock_reason"
                        :whyLabel="ctrans('This week is locked for payroll: reason for deleting it')"
                        :extraBody="{ _method: 'delete' }"
                        :title="ctrans('Delete this time tracker?')"
                        :description="ctrans('This will also permanently delete the clock in and clock out records for this working period. This action cannot be undone.')"
                    >
                        <template #default="{ changeModel }">
                            <Button
                                type="cancel"
                                size="xs"
                                :icon="faTrash"
                                :label="ctrans('Delete')"
                                @click="changeModel(true)"
                            />
                        </template>
                    </ModalConfirmationDelete>
                </div>
            </template>
        </Table>

        <Modal
            :isOpen="isClockOutModalOpen"
            @onClose="closeClockOutModal"
            width="w-full max-w-md"
        >
            <h2 class="text-lg font-semibold text-gray-800 mb-4">
                {{ ctrans('Add clock out') }}
            </h2>

            <form @submit.prevent="submitClockOut" class="space-y-4">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Date') }}
                        </label>
                        <div class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-100 px-3 py-2 text-sm text-gray-500">
                            {{ selectedTimeTracker?.starts_at ? workplaceClock(selectedTimeTracker.starts_at, timezone, 'PPP') : '-' }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Clock out time') }}
                        </label>
                        <DatePicker
                            v-model="clockOutTime"
                            timeOnly
                            hourFormat="24"
                            showIcon
                            fluid
                            class="mt-1"
                        />
                    </div>

                    <div v-if="lockedForPayroll">
                        <label class="block text-sm font-medium text-gray-700">{{ ctrans('This week is locked for payroll: reason for changing it') }}</label>
                        <InputText v-model="lockReason" maxlength="1000" fluid class="mt-1" />
                    </div>

                    <p v-if="errorMsg" class="text-sm text-red-600">
                        {{ errorMsg }}
                    </p>
                </div>

                <div class="flex justify-end space-x-3">
                    <Button
                        type="secondary"
                        :label="ctrans('Cancel')"
                        :disabled="isSubmitting"
                        @click="closeClockOutModal"
                    />
                    <Button
                        type="primary"
                        :label="isSubmitting ? ctrans('Saving...') : ctrans('Save')"
                        :disabled="isSubmitting"
                        nativeType="submit"
                    />
                </div>
            </form>
        </Modal>

        <Modal
            :isOpen="isClockInModalOpen"
            @onClose="closeClockInModal"
            width="w-full max-w-md"
        >
            <h2 class="text-lg font-semibold text-gray-800 mb-4">
                {{ ctrans('Add clock in') }}
            </h2>

            <form @submit.prevent="submitClockIn" class="space-y-4">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Date') }}
                        </label>
                        <div class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-100 px-3 py-2 text-sm text-gray-500">
                            {{ selectedTimeTracker?.ends_at ? workplaceClock(selectedTimeTracker.ends_at, timezone, 'PPP') : '-' }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Clock in time') }}
                        </label>
                        <DatePicker
                            v-model="clockInTime"
                            timeOnly
                            hourFormat="24"
                            showIcon
                            fluid
                            class="mt-1"
                        />
                    </div>

                    <div v-if="lockedForPayroll">
                        <label class="block text-sm font-medium text-gray-700">{{ ctrans('This week is locked for payroll: reason for changing it') }}</label>
                        <InputText v-model="lockReason" maxlength="1000" fluid class="mt-1" />
                    </div>

                    <p v-if="errorMsg" class="text-sm text-red-600">
                        {{ errorMsg }}
                    </p>
                </div>

                <div class="flex justify-end space-x-3">
                    <Button
                        type="secondary"
                        :label="ctrans('Cancel')"
                        :disabled="isSubmitting"
                        @click="closeClockInModal"
                    />
                    <Button
                        type="primary"
                        :label="isSubmitting ? ctrans('Saving...') : ctrans('Save')"
                        :disabled="isSubmitting"
                        nativeType="submit"
                    />
                </div>
            </form>
        </Modal>

        <Modal
            :isOpen="isAddModalOpen"
            @onClose="closeAddModal"
            width="w-full max-w-md"
        >
            <h2 class="text-lg font-semibold text-gray-800 mb-4">
                {{ ctrans('Add Clocking') }}
            </h2>

            <form @submit.prevent="submitAddClocking" class="space-y-4">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Date') }}
                        </label>
                        <div class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-100 px-3 py-2 text-sm text-gray-500">
                            {{ timesheetDate ? useFormatTime(timesheetDate) : '-' }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Time') }}
                        </label>
                        <DatePicker
                            v-model="newClockedAt"
                            timeOnly
                            hourFormat="24"
                            showIcon
                            fluid
                            class="mt-1"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Notes') }}
                        </label>
                        <textarea
                            v-model="newNotes"
                            rows="4"
                            class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-[var(--app-accent)] focus:ring-[var(--app-accent)]"
                        />
                    </div>
                    <div v-if="lockedForPayroll">
                        <label class="block text-sm font-medium text-gray-700">{{ ctrans('This week is locked for payroll: reason for changing it') }}</label>
                        <InputText v-model="lockReason" maxlength="1000" fluid class="mt-1" />
                    </div>
                    <p v-if="addErrorMsg" class="text-sm text-red-600">
                        {{ addErrorMsg }}
                    </p>
                </div>

                <div class="flex justify-end space-x-3">
                    <Button
                        type="secondary"
                        :label="ctrans('Cancel')"
                        :disabled="isAddSubmitting"
                        @click="closeAddModal"
                    />
                    <Button
                        type="primary"
                        :label="isAddSubmitting ? ctrans('Saving...') : ctrans('Save')"
                        :disabled="isAddSubmitting"
                        nativeType="submit"
                    />
                </div>
            </form>
        </Modal>

        <Modal
            :isOpen="isEditTimeModalOpen"
            @onClose="closeEditTimeModal"
            width="w-full max-w-md"
        >
            <h2 class="text-lg font-semibold text-gray-800 mb-4">
                {{ editTimeLabel }}
            </h2>

            <form @submit.prevent="submitEditTime" class="space-y-4">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Date') }}
                        </label>
                        <div class="mt-1 block w-full rounded-md border border-gray-300 bg-gray-100 px-3 py-2 text-sm text-gray-500">
                            {{ timesheetDate ? useFormatTime(timesheetDate) : '-' }}
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">
                            {{ ctrans('Time') }}
                        </label>
                        <DatePicker
                            v-model="editTimeValue"
                            :timeOnly="!!timesheetDate"
                            :showTime="!timesheetDate"
                            showSeconds
                            hourFormat="24"
                            showIcon
                            fluid
                            class="mt-1"
                        />
                    </div>

                    <div v-if="lockedForPayroll">
                        <label class="block text-sm font-medium text-gray-700">{{ ctrans('This week is locked for payroll: reason for changing it') }}</label>
                        <InputText v-model="lockReason" maxlength="1000" fluid class="mt-1" />
                    </div>

                    <p v-if="editTimeErrorMsg" class="text-sm text-red-600">
                        {{ editTimeErrorMsg }}
                    </p>
                </div>

                <div class="flex justify-end space-x-3">
                    <Button
                        type="secondary"
                        :label="ctrans('Cancel')"
                        :disabled="isEditTimeSubmitting"
                        @click="closeEditTimeModal"
                    />
                    <Button
                        type="primary"
                        :label="isEditTimeSubmitting ? ctrans('Saving...') : ctrans('Save')"
                        :disabled="isEditTimeSubmitting"
                        nativeType="submit"
                    />
                </div>
            </form>
        </Modal>
    </div>
</template>
