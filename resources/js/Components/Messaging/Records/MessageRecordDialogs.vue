<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from "vue"
import axios from "axios"
import AutoComplete from "@/Components/Pure/AutoComplete.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { refreshMessageLinks, type MessageRecordAction, type MessageSource } from "@/Components/Messaging/Records/messageRecords"

library.add(faCheck, faTimes)

const TicketForm = defineAsyncComponent(() => import("@/Components/Tickets/TicketForm.vue"))
const StaffTaskDialog = defineAsyncComponent(() => import("@/Components/Tasks/StaffTaskDialog.vue"))

const props = defineProps<{ source: MessageSource }>()

interface Draft {
    subject: string
    description: string
    author: string
    is_private: boolean
    has_thread: boolean
    priorities: { label: string; value: string }[]
    modules: { label: string; value: string }[]
    kinds: { label: string; value: string }[]
    types: { label: string; value: string }[]
}
interface FoundTicket { reference: string; subject: string; status_label: string }

const action = ref<MessageRecordAction | null>(null)
const messageId = ref(0)
const draft = ref<Draft | null>(null)
const confirmed = ref(false)
const error = ref<string | null>(null)
const saving = ref(false)
const ticket = ref<FoundTicket | string | null>(null)
const found = ref<FoundTicket[]>([])
const wholeThread = ref(false)
let latest = 0

const open = async (wanted: MessageRecordAction, id: number) => {
    const request = ++latest
    action.value = wanted
    messageId.value = id
    draft.value = null
    confirmed.value = false
    error.value = null
    ticket.value = null
    found.value = []
    wholeThread.value = false
    try {
        const { data } = await axios.get(route("grp.chat.staff.message-records.draft", { source: props.source, id }))
        if (request === latest) draft.value = data
    } catch {
        if (request === latest) error.value = ctrans("This message cannot be used. It may have been deleted, or you may no longer be in this chat.")
    }
}
const close = () => {
    latest++
    action.value = null
}
const done = () => {
    refreshMessageLinks(props.source, messageId.value)
    close()
}
defineExpose({ open })

const mustConfirm = computed(() => !!draft.value?.is_private && !confirmed.value)
const showsTaskForm = computed(() => action.value === "task" && !!draft.value && !mustConfirm.value)
const taskDescription = computed(() => (draft.value ? ctrans("Asked by :name in Verba:", { name: draft.value.author }) + "\n" + draft.value.description : "").slice(0, 5000))
const header = computed(() => ({ ticket: ctrans("Raise a ticket"), task: ctrans("Create a task"), add: ctrans("Add to ticket") })[action.value ?? "ticket"])
const reference = computed(() => (typeof ticket.value === "string" ? ticket.value.trim().toUpperCase() : ticket.value?.reference ?? ""))

const search = async ({ query }: { query: string }) => {
    try {
        found.value = (await axios.get(route("grp.json.tickets.search"), { params: { search: query } })).data
    } catch {
        found.value = []
    }
}

const add = async () => {
    if (!reference.value || saving.value || mustConfirm.value) return
    saving.value = true
    error.value = null
    try {
        await axios.post(route("grp.chat.staff.message-records.ticket-comment.store", { source: props.source, id: messageId.value }), {
            ticket: reference.value,
            whole_thread: wholeThread.value,
            confirm_copy: confirmed.value,
        })
        done()
    } catch (exception: any) {
        error.value = (Object.values(exception.response?.data?.errors ?? {}) as string[][])[0]?.[0] ?? ctrans("It was not added. Try again.")
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <Dialog
        v-if="action && !showsTaskForm"
        visible
        modal
        :header="header"
        :style="{ width: action === 'ticket' && draft && !mustConfirm ? '60rem' : '28rem' }"
        :breakpoints="{ '1024px': '92vw' }"
        @update:visible="close">
        <p v-if="error && !draft" class="text-xs text-red-600">{{ error }}</p>
        <LoadingIcon v-else-if="!draft" />

        <div v-else-if="mustConfirm" class="space-y-4">
            <p class="text-sm text-gray-700">
                {{ ctrans("Only the people in this chat can read this message. If you continue, its words are copied, and everyone who can open the ticket or task can read them. The subject can be seen by more people, so keep private details out of it.") }}
            </p>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="close">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Copy and continue')" @click="confirmed = true">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </div>

        <template v-else-if="action === 'ticket'">
            <p class="mb-3 text-xs text-gray-500">{{ ctrans("Asked by :name", { name: draft.author }) }}</p>
            <TicketForm
                :store-route="{ name: 'grp.chat.staff.message-records.ticket.store', parameters: { source, id: messageId } }"
                :priorities="draft.priorities"
                :modules="draft.modules"
                :kinds="draft.kinds"
                :types="draft.types"
                :initial="{ subject: draft.subject, description: draft.description }"
                :extra="{ confirm_copy: confirmed }"
                stay
                @created="done" />
        </template>

        <form v-else class="space-y-4" @submit.prevent="add">
            <label class="block">
                <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Ticket") }} <span class="text-red-500">*</span></span>
                <AutoComplete v-model="ticket" :suggestions="found" option-label="reference" fluid :placeholder="ctrans('Reference or words')" @complete="search">
                    <template #option="{ option }">
                        <span class="mr-2 whitespace-nowrap font-medium">{{ option.reference }}</span>
                        <span class="truncate">{{ option.subject }}</span>
                    </template>
                </AutoComplete>
            </label>
            <label v-if="draft.has_thread" class="flex items-center gap-2 text-sm text-gray-700">
                <Checkbox v-model="wholeThread" binary />
                {{ ctrans("Add the whole thread (only messages the ticket does not have yet)") }}
            </label>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="close">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Add to ticket')" :loading="saving" :disabled="!reference || saving" @click="add">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </form>
    </Dialog>

    <StaffTaskDialog
        v-if="showsTaskForm && draft"
        is-open
        :subject="draft.subject"
        :description="taskDescription"
        :source-message-id="source === 'verba' ? messageId : null"
        :source-slack-message-id="source === 'slack' ? messageId : null"
        :confirm-copy="confirmed"
        @created="refreshMessageLinks(source, messageId)"
        @close="close" />
</template>
