<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faRobot } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import type { StaffMessage } from "@/Stores/staff-messaging"

library.add(faRobot)

const props = defineProps<{ message: StaffMessage }>()

const isSharing = ref(false)
const isShared = ref(false)
const shareFailed = ref(false)

const label = computed(() => {
    if (!props.message.assistant) return null
    if (props.message.assistant.agent) return props.message.assistant.agent
    return props.message.assistant.of
        ? ctrans("Answer by :name's assistant", { name: props.message.assistant.of })
        : ctrans("Assistant")
})

const status = computed(() => {
    const question = props.message.question
    if (question?.status === "working") return ctrans("Aiku is working on it…")
    if (question?.status === "waiting") {
        if (question.agent) return ctrans("Waiting for :name…", { name: question.agent })
        return question.route === "own_assistant"
            ? ctrans("Waiting for :name's assistant", { name: question.asker })
            : ctrans("Waiting for Aiku…")
    }
    if (question?.status === "answered" && question.is_private && !question.is_shared) {
        return ctrans("Answered privately to :name", { name: question.asker })
    }
    return null
})

const share = async () => {
    if (!props.message.assistant?.share) return
    isSharing.value = true
    shareFailed.value = false
    try {
        await axios.post(route("grp.chat.staff.questions.share", props.message.assistant.share))
        isShared.value = true
    } catch {
        shareFailed.value = true
    } finally {
        isSharing.value = false
    }
}

const isDeciding = ref(false)
const decided = ref<string | null>(null)
const decisionFailed = ref(false)
const approvalStatus = computed(() => decided.value ?? props.message.approval?.status ?? null)
const approvalText = computed(() => ({
    approved: ctrans("You approved this"),
    declined: ctrans("You said no, nothing was done"),
    expired: ctrans("This ran out of time, nothing was done"),
} as Record<string, string>)[approvalStatus.value ?? ""] ?? null)

const decide = async (approve: boolean) => {
    if (!props.message.approval) return
    isDeciding.value = true
    decisionFailed.value = false
    try {
        const { data } = await axios.post(route("grp.chat.staff.approvals.decide", props.message.approval.ulid), { approve })
        decided.value = data.status === "pending" ? "expired" : data.status
    } catch {
        decisionFailed.value = true
    } finally {
        isDeciding.value = false
    }
}
</script>

<template>
    <div v-if="label || status || message.approval">
    <div v-if="label || status" class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-gray-500" aria-live="polite">
        <span v-if="label" class="flex items-center gap-x-1">
            <FontAwesomeIcon icon="fal fa-robot" fixed-width aria-hidden="true" />
            {{ label }}
        </span>
        <span v-if="status" class="flex items-center gap-x-1">
            <LoadingIcon v-if="message.question?.status === 'working'" />
            {{ status }}
        </span>
        <button
            v-if="message.assistant?.share && !isShared"
            type="button"
            class="rounded border border-gray-300 px-1.5 py-0.5 text-gray-600 transition hover:bg-gray-100 active:bg-gray-200 disabled:opacity-50"
            :disabled="isSharing"
            @click.stop="share">
            {{ ctrans("Share where I asked") }}
        </button>
        <span v-if="shareFailed" class="text-red-600">{{ ctrans("It was not shared. Try again.") }}</span>
    </div>
    <div v-if="message.approval" class="mt-1.5 w-full max-w-xl rounded border border-gray-200 bg-white p-2 text-xs text-gray-700">
        <div class="font-medium">{{ message.approval.tool }}</div>
        <template v-if="approvalStatus === 'pending'">
            <pre class="mt-1 max-h-72 overflow-auto whitespace-pre-wrap break-words rounded bg-gray-50 p-2 font-mono text-gray-900">{{ message.approval.details }}</pre>
            <p class="mt-1 text-gray-500">{{ ctrans("Nothing has been done yet. If you approve, Aiku does exactly this, once.") }}</p>
            <div class="mt-2 flex items-center gap-x-2">
                <button type="button" class="rounded border border-gray-300 px-2 py-1 font-medium transition hover:bg-gray-100 active:bg-gray-200 disabled:opacity-50" :disabled="isDeciding" @click.stop="decide(true)">{{ ctrans("Approve") }}</button>
                <button type="button" class="rounded border border-gray-300 px-2 py-1 transition hover:bg-gray-100 active:bg-gray-200 disabled:opacity-50" :disabled="isDeciding" @click.stop="decide(false)">{{ ctrans("No") }}</button>
                <LoadingIcon v-if="isDeciding" />
            </div>
        </template>
        <p v-else class="mt-1 text-gray-500">{{ approvalText }}</p>
        <p v-if="decisionFailed" class="mt-1 text-red-600">{{ ctrans("That did not work. Check the result in Aiku before trying again.") }}</p>
    </div>
    </div>
</template>
