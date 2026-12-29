<!--
  - Author: Louis Perez
  - Created: 23-12-2026
  - Github: https://github.com/louis-perez
  - Copyright: 2026
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useStaffMessaging, type StaffConversation } from "@/Stores/staff-messaging"

const RECORDS_THAT_OPEN_THEIR_CHAT = ["Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote"]

const props = defineProps<{ conversation?: StaffConversation | null; slackChannelId?: number | null; name: string }>()
const visible = defineModel<boolean>("visible", { required: true })
const emit = defineEmits<{ left: [ulid: string]; leftSlack: [channelId: number] }>()

const store = useStaffMessaging()
const isLeaving = ref(false)
const problem = ref<string | null>(null)
const isNamedDesk = computed(() => !!props.conversation?.name?.trim() && !props.conversation.context_type)
const note = computed(() => {
    if (!props.conversation) return ctrans("You stop getting its messages in Verba, but you stay in it in Slack. To come back, write in it from Slack.")
    const { context_type: contextType, is_open: isOpen, team } = props.conversation
    if (contextType) {
        return RECORDS_THAT_OPEN_THEIR_CHAT.includes(contextType) ? ctrans("You stop getting its messages. Open the chat from the record itself to come back.") : ctrans("You stop getting its messages.")
    }
    if (!isNamedDesk.value) return ctrans("You stop getting its messages. Nobody can add you back.")
    return isOpen || team ? ctrans("You keep the messages up to now and can join again at any time.") : ctrans("You keep the messages up to now and get back in only if invited again.")
})

watch(visible, () => (problem.value = null))

const leave = async () => {
    isLeaving.value = true
    problem.value = null
    const ulid = props.conversation?.ulid
    const slackChannelId = props.slackChannelId
    try {
        if (ulid) {
            await axios.post(route("grp.chat.staff.conversations.leave", { staffConversation: ulid }))
            visible.value = false
            emit("left", ulid)
            store.dropConversation(ulid)
        } else if (slackChannelId) {
            await axios.post(route("grp.chat.staff.slack.leave", { slackChannel: slackChannelId }))
            visible.value = false
            emit("leftSlack", slackChannelId)
        }
    } catch {
        problem.value = ctrans("Could not leave. Try again.")
    } finally {
        isLeaving.value = false
    }
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('Leave :name?', { name })" :style="{ width: '26rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <p class="text-sm text-gray-600">{{ note }}</p>
        <p v-if="problem" class="mt-2 text-xs text-red-600" role="alert">{{ problem }}</p>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false" />
                <Button type="tertiary" full :label="ctrans('Leave')" :loading="isLeaving" @click="leave" />
            </div>
        </template>
    </Dialog>
</template>
