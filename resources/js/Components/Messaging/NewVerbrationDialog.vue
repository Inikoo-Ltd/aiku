<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 26 Nov 2026 04:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "primevue/dialog"
import InputText from "primevue/inputtext"
import AutoComplete from "primevue/autocomplete"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import type { StaffConversation, StaffCoworker } from "@/Stores/staff-messaging"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faCheck } from "@fal"

const props = defineProps<{ slack?: boolean; slackLoading?: boolean; canOpen?: boolean }>()
const visible = defineModel<boolean>("visible", { default: false })
const emit = defineEmits<{ created: [url: string]; conversation: [conversation: StaffConversation] }>()

const name = ref("")
const purpose = ref("")
const access = ref<"invite" | "open">("invite")
const accessOptions = [
    { label: ctrans("Invite only"), value: "invite" as const },
    { label: ctrans("Open to everyone"), value: "open" as const },
]
const inSlack = computed(() => !!props.slack && access.value === "invite")
const people = ref<StaffCoworker[]>([])
const suggestions = ref<StaffCoworker[]>([])
const error = ref<string | null>(null)
const isSaving = ref(false)

const isWaitingForSlack = computed(() => !!props.slackLoading && access.value === "invite")
const canSubmit = computed(() => name.value.trim().length > 0 && (access.value === "open" || people.value.length > 0) && !isSaving.value && !isWaitingForSlack.value)

watch(visible, (open) => {
    if (open) {
        name.value = ""
        purpose.value = ""
        access.value = "invite"
        people.value = []
        error.value = null
    }
})

const search = async (event: { query: string }) => {
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: event.query } })
    const chosen = new Set(people.value.map((person) => person.id))
    suggestions.value = (data.data as StaffCoworker[]).filter((person) => !chosen.has(person.id))
}

const submit = async () => {
    if (!canSubmit.value) return
    isSaving.value = true
    error.value = null
    try {
        const userIds = people.value.map((person) => person.id)
        if (inSlack.value) {
            const { data } = await axios.post(route("grp.chat.staff.groups.slack.store"), { name: name.value.trim(), user_ids: userIds })
            visible.value = false
            emit("created", data.url)
            return
        }
        const { data } = await axios.post(route("grp.chat.staff.conversations.store"), { name: name.value.trim(), purpose: purpose.value.trim() || null, is_open: access.value === "open", user_ids: userIds })
        visible.value = false
        emit("conversation", data.data)
    } catch (exception: any) {
        const errors = exception?.response?.data?.errors
        error.value = (errors && (errors.name?.[0] ?? errors.user_ids?.[0] ?? errors.is_open?.[0])) ?? exception?.response?.data?.message ?? ctrans("The Verbation could not be created. Try again.")
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('New V·Desk')" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <SegmentedToggle v-if="canOpen" v-model="access" :options="accessOptions" :aria-label="ctrans('Who can join')" />
            <p class="text-gray-500">
                {{ access === "open"
                    ? ctrans("Anyone in aiku can find it and join. It lives only in Verba.")
                    : inSlack
                        ? ctrans("A Slack private channel, created as you: only the people you invite can see it, in Slack and in Verba.")
                        : ctrans("Only the people you invite can see it. It lives only in Verba.") }}
            </p>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Name") }} <span class="text-red-500">*</span></span>
                <InputText v-model="name" class="w-full" maxlength="80" :placeholder="ctrans('e.g. buying-team')" autofocus @keydown.enter="submit" />
            </label>
            <label v-if="!inSlack" class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Purpose") }}</span>
                <InputText v-model="purpose" class="w-full" maxlength="500" :placeholder="ctrans('What is it for?')" />
            </label>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("People") }} <span v-if="access === 'invite'" class="text-red-500">*</span></span>
                <AutoComplete
                    v-model="people"
                    multiple
                    fluid
                    :suggestions="suggestions"
                    optionLabel="name"
                    dataKey="id"
                    :delay="200"
                    :placeholder="people.length ? '' : ctrans('Type a name')"
                    @complete="search" />
            </label>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="isWaitingForSlack ? ctrans('Checking Slack…') : ctrans('Create')" :loading="isSaving || isWaitingForSlack" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
