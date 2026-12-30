<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import axios from "axios"
import { useStaffMessaging } from "@/Stores/staff-messaging"
import InputText from "@/Components/Pure/InputText.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faLink, faTimes } from "@fal"

const props = defineProps<{
    conversation: { ulid: string; name: string | null; is_open?: boolean }
    buttonClass?: string
}>()

const isOpen = ref(false)
const isBusy = ref(false)
const error = ref<string | null>(null)
const name = ref("")

const slackName = (text: string) => text.toLowerCase().normalize("NFKD").replace(/[̀-ͯ]/g, "").replace(/[^a-z0-9_-]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 80)

const open = () => {
    error.value = null
    name.value = slackName(props.conversation.name ?? "")
    isOpen.value = true
}

const attach = async () => {
    isBusy.value = true
    error.value = null
    try {
        await axios.post(route("grp.chat.staff.conversations.slack-channel.store", { staffConversation: props.conversation.ulid }), { name: name.value || null })
        isOpen.value = false
        await useStaffMessaging().fetchConversations()
    } catch (exception: any) {
        error.value = exception?.response?.data?.errors?.name?.[0] ?? exception?.response?.data?.errors?.user_ids?.[0] ?? ctrans("Slack did not accept this. Try again later")
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <span class="contents">
    <button type="button" v-tooltip="ctrans('Connect to Slack')" :aria-label="ctrans('Connect to Slack')" class="p-2" :class="buttonClass" @click="open">
        <FontAwesomeIcon :icon="faLink" fixed-width aria-hidden="true" />
    </button>

    <Dialog :visible="isOpen" modal :header="ctrans('Connect :name to Slack?', { name: conversation.name ?? '' })" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false" @update:visible="(value) => (isOpen = value)">
        <div class="space-y-4 text-sm">
            <p class="text-gray-600">
                {{ conversation.is_open
                    ? ctrans("A public Slack channel is created as you, with the people here who are on Slack.")
                    : ctrans("A private Slack channel is created as you, with the people here who are on Slack.") }}
                {{ ctrans("Earlier messages stay in Verba. From now on, what is written here goes to Slack; people who cannot write in Slack keep writing in Verba only.") }}
            </p>
            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Slack channel name") }} <span class="text-red-500">*</span></span>
                <InputText v-model="name" class="w-full" maxlength="80" @update:model-value="(value) => (name = slackName(value ?? ''))" />
            </label>
            <p v-if="error" class="text-xs text-red-600">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Connect to Slack')" :loading="isBusy" :disabled="!name" @click="attach">
                    <template #icon>
                        <FontAwesomeIcon :icon="faLink" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
    </span>
</template>
