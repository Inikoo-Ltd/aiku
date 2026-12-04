<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 04 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import { InputText } from "primevue"
import Icon from "@/Components/Icon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import StaffTaskDialog from "@/Components/Tasks/StaffTaskDialog.vue"
import StaffTaskQuickLook from "@/Components/Tasks/StaffTaskQuickLook.vue"
import { useLiveStaffTasks } from "@/Composables/useLiveStaffTasks"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTasks, faLink, faTimes, faCheck } from "@fal"

library.add(faTasks, faLink, faTimes, faCheck)

type RouteRef = { name: string; parameters: Record<string, unknown> }
type TaskRow = { id: number; reference: string; subject: string; status: string; status_label: string; status_icon: any; assignee: string | null; department_label: string | null; delete_route: RouteRef }

const props = defineProps<{
    tasks: TaskRow[]
    ticketId: number
    canLink: boolean
    storeRoute: RouteRef
}>()

const isLinking = ref(false)
const reference = ref("")
const linkError = ref<string | null>(null)
const isSaving = ref(false)
const removingId = ref<number | null>(null)
const isCreating = ref(false)
const quickLook = ref<{ id: number; reference: string } | null>(null)

const reloadTasks = () => router.reload({ only: ["staff_tasks"] })

useLiveStaffTasks(reloadTasks, (event) => props.tasks.some((task) => task.id === event.id))

const cancelLink = () => {
    isLinking.value = false
    reference.value = ""
    linkError.value = null
}

const saveLink = () => {
    router.post(route(props.storeRoute.name, props.storeRoute.parameters), { staff_task: reference.value.trim() }, {
        preserveScroll: true,
        onStart: () => {
            isSaving.value = true
            linkError.value = null
        },
        onSuccess: cancelLink,
        onError: (errors) => (linkError.value = (Object.values(errors)[0] as string) ?? ctrans("Could not link the task")),
        onFinish: () => (isSaving.value = false),
    })
}

const removeLink = (task: TaskRow) => {
    router.delete(route(task.delete_route.name, task.delete_route.parameters), {
        preserveScroll: true,
        onStart: () => (removingId.value = task.id),
        onFinish: () => (removingId.value = null),
    })
}

const isClosed = (task: TaskRow) => task.status === "done" || task.status === "cancelled"
</script>

<template>
    <div v-if="tasks.length || canLink" class="overflow-hidden rounded-lg border border-gray-300 bg-white text-sm">
        <div class="flex items-center justify-between gap-3 p-4 text-xs">
            <span class="font-medium uppercase tracking-wide text-gray-400">
                {{ ctrans("Staff tasks") }}
                <span v-if="tasks.length" class="ml-1 rounded bg-gray-100 px-1.5 text-[11px] normal-case tabular-nums text-gray-600">{{ tasks.length }}</span>
            </span>
            <span v-if="canLink" class="flex shrink-0 gap-1">
                <Button type="tertiary" size="xs" :label="ctrans('Link')" @click="isLinking = true">
                    <template #icon><FontAwesomeIcon icon="fal fa-link" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" size="xs" :label="ctrans('New task')" @click="isCreating = true">
                    <template #icon><FontAwesomeIcon icon="fal fa-tasks" fixed-width aria-hidden="true" /></template>
                </Button>
            </span>
        </div>

        <div class="space-y-2 px-2 pb-3">
            <form v-if="isLinking" class="space-y-1 rounded-md border border-gray-200 bg-gray-50 p-2" @submit.prevent="saveLink">
                <div class="flex gap-2">
                    <InputText v-model="reference" size="small" class="min-w-0 flex-1" placeholder="TASK-123" :invalid="!!linkError" autofocus />
                    <Button type="tertiary" size="xs" :label="ctrans('Cancel')" @click="cancelLink">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" size="xs" :label="ctrans('Link')" :loading="isSaving" :disabled="!reference.trim()" @click="saveLink">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
                <p v-if="linkError" class="text-xs text-red-600">{{ linkError }}</p>
            </form>

            <p v-if="!tasks.length && !isLinking" class="px-2 text-xs text-gray-400">{{ ctrans("No staff tasks") }}</p>

            <ul class="space-y-0.5">
                <li v-for="task in tasks" :key="task.id">
                    <div
                        role="button"
                        tabindex="0"
                        class="group/task flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 transition duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
                        :class="[removingId === task.id && 'opacity-50', isClosed(task) && 'text-gray-500']"
                        @click="quickLook = { id: task.id, reference: task.reference }"
                        @keydown.enter.prevent="quickLook = { id: task.id, reference: task.reference }">
                        <span v-tooltip="task.status_label" class="shrink-0"><Icon :data="task.status_icon" /></span>
                        <span class="shrink-0 whitespace-nowrap font-medium text-[var(--app-accent-strong)]">{{ task.reference }}</span>
                        <span class="min-w-0 flex-1 truncate" :class="!isClosed(task) && 'text-gray-700'">{{ task.subject }}</span>
                        <span class="max-w-[8rem] shrink-0 truncate text-xs text-gray-500">{{ task.assignee ?? task.department_label ?? ctrans("Unassigned") }}</span>
                        <button
                            v-if="canLink"
                            type="button"
                            v-tooltip="ctrans('Remove link')"
                            :aria-label="ctrans('Remove link')"
                            :disabled="removingId === task.id"
                            class="shrink-0 rounded p-0.5 text-gray-300 opacity-0 transition duration-200 hover:bg-red-50 hover:text-red-600 focus:opacity-100 group-hover/task:opacity-100"
                            @click.stop="removeLink(task)">
                            <LoadingIcon v-if="removingId === task.id" /><FontAwesomeIcon v-else icon="fal fa-times" fixed-width />
                        </button>
                    </div>
                </li>
            </ul>
        </div>

        <StaffTaskDialog :is-open="isCreating" :ticket-id="ticketId" @close="isCreating = false" @created="reloadTasks" />
        <StaffTaskQuickLook v-model:task="quickLook" @closed="reloadTasks" />
    </div>
</template>
