<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { recordVerbaJoin, type VerbaOpsJoin } from "@/Composables/useVerbaJoin"

const props = defineProps<{ join: VerbaOpsJoin, onRed?: boolean }>()

const isOpen = ref(false)
const description = ref("")
const isSending = ref(false)
const sentReference = ref<string | null>(null)
const error = ref<string | null>(null)

const open = () => {
    const failure = props.join.failure
    description.value = [
        ctrans("I tried to connect my Slack to Verba and it did not work."),
        failure ? ctrans("Last error (:at): :reason", { at: new Date(failure.at).toLocaleString(), reason: failure.reason }) : ctrans("I did not see an error message."),
        ctrans("Page: :url", { url: window.location.href }),
    ].join("\n\n")
    sentReference.value = null
    error.value = null
    isOpen.value = true
}

const send = async () => {
    isSending.value = true
    error.value = null
    try {
        const { data } = await axios.post(route("grp.models.ticket.store"), {
            subject: ctrans("I cannot connect my Slack to Verba"),
            description: description.value,
            kind: "bug",
            module: "chat",
        }, { headers: { Accept: "application/json" } })
        sentReference.value = data?.reference ?? data?.data?.reference ?? ctrans("Sent")
        recordVerbaJoin("ops_cant_connect")
    } catch {
        error.value = ctrans("The ticket could not be sent. Please try again.")
    } finally {
        isSending.value = false
    }
}
</script>

<template>
    <button v-if="onRed" type="button" class="shrink-0 text-sm font-normal text-white underline underline-offset-2 hover:text-red-100" @click="open">{{ ctrans("Can't connect?") }}</button>
    <Button v-else type="tertiary" size="xs" :label="ctrans('Can\'t connect?')" @click="open" />
    <Dialog v-model:visible="isOpen" modal :header="ctrans('Tell the engineers')" :style="{ width: '32rem' }" :breakpoints="{ '640px': '95vw' }">
        <p v-if="sentReference" class="py-4 text-sm text-green-700" role="status">
            {{ ctrans("Sent as :reference. We will look at it and reply on the ticket.", { reference: sentReference }) }}
        </p>
        <div v-else class="space-y-3">
            <p class="text-sm text-gray-600">{{ ctrans("We filled this in for you. Add anything you saw, then send.") }}</p>
            <Textarea v-model="description" rows="7" class="w-full text-sm" auto-resize />
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
            <div class="flex justify-end">
                <Button type="secondary" :label="ctrans('Send')" :loading="isSending" @click="send" />
            </div>
        </div>
    </Dialog>
</template>
