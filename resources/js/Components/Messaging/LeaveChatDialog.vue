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

const props = defineProps<{ conversation: StaffConversation; name: string }>()
const visible = defineModel<boolean>("visible", { required: true })
const emit = defineEmits<{ left: [ulid: string] }>()

const store = useStaffMessaging()
const isLeaving = ref(false)
const problem = ref<string | null>(null)
const isNamedDesk = computed(() => !!props.conversation.name?.trim() && !props.conversation.context_type)
const note = computed(() => {
    const { context_type: contextType, is_open: isOpen } = props.conversation
    if (contextType) {
        return RECORDS_THAT_OPEN_THEIR_CHAT.includes(contextType) ? ctrans("You stop getting its messages. Open the chat from the record itself to come back.") : ctrans("You stop getting its messages.")
    }
    if (!isNamedDesk.value) return ctrans("You stop getting its messages. Nobody can add you back.")
    return isOpen ? ctrans("You keep the messages up to now. You can join again from the V·Desks tab.") : ctrans("You keep the messages up to now. To come back, someone in it has to invite you again.")
})

watch(visible, () => (problem.value = null))

const leave = async () => {
    isLeaving.value = true
    problem.value = null
    const ulid = props.conversation.ulid
    try {
        await axios.post(route("grp.chat.staff.conversations.leave", { staffConversation: ulid }))
        visible.value = false
        emit("left", ulid)
        store.dropConversation(ulid)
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
                <Button type="tertiary" full :label="isNamedDesk ? ctrans('Leave V·Desk') : ctrans('Leave this chat')" :loading="isLeaving" @click="leave" />
            </div>
        </template>
    </Dialog>
</template>
