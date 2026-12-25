<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-10 08:45
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { ref } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSlack } from "@fortawesome/free-brands-svg-icons"
import { faCheck, faPaperPlane } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"

export interface SlackDirectGaps {
    workspace: string | null
    mine: boolean
    bring_url: string
    others: { user_id: number; name: string; asked: boolean }[]
}

library.add(faCheck, faPaperPlane)

const props = defineProps<{ channelId: number; gaps: SlackDirectGaps }>()

const askedIds = ref<number[]>(props.gaps.others.filter((other) => other.asked).map((other) => other.user_id))
const askingId = ref<number | null>(null)
const errors = ref<Record<number, string>>({})

const hasAsked = (userId: number) => askedIds.value.includes(userId)

const othersLine = (name: string) => props.gaps.workspace
    ? ctrans(":name's messages from :workspace are not in Verba yet.", { name, workspace: props.gaps.workspace })
    : ctrans(":name's messages are not in Verba yet.", { name })

const ask = async (userId: number) => {
    askingId.value = userId
    delete errors.value[userId]
    try {
        await axios.post(route("grp.chat.staff.slack.bring_ask.store", { slackChannel: props.channelId }), { user_id: userId })
        askedIds.value.push(userId)
    } catch (error) {
        errors.value[userId] = axios.isAxiosError(error) && error.response?.data?.errors?.user_id?.[0]
            ? error.response.data.errors.user_id[0]
            : ctrans("That did not send. Please try again")
    } finally {
        askingId.value = null
    }
}
</script>

<template>
    <div class="shrink-0 space-y-2 border-t border-[#dddddd] night:border-gray-200 px-5 py-2 text-xs text-[#616061] night:text-gray-500">
        <div v-if="gaps.mine" class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="min-w-0 flex-1">{{ gaps.workspace ? ctrans("Your messages from :workspace are not in Verba yet.", { workspace: gaps.workspace }) : ctrans("Your messages are not in Verba yet.") }}</span>
            <Button
                type="tertiary"
                size="xxs"
                class="shrink-0"
                :label="gaps.workspace ? ctrans('Bring my messages from :workspace', { workspace: gaps.workspace }) : ctrans('Bring my messages')"
                data-track="action:slack-direct-bring-mine"
                @click="router.visit(gaps.bring_url)">
                <template #icon><FontAwesomeIcon :icon="faSlack" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>
        <div v-for="other in gaps.others" :key="other.user_id">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="min-w-0 flex-1">{{ othersLine(other.name) }}</span>
                <Button
                    v-if="hasAsked(other.user_id)"
                    type="tertiary"
                    size="xxs"
                    class="shrink-0"
                    disabled
                    :label="ctrans('Asked :name', { name: other.name })">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button
                    v-else
                    type="tertiary"
                    size="xxs"
                    class="shrink-0"
                    :label="ctrans('Ask :name to bring them', { name: other.name })"
                    :loading="askingId === other.user_id"
                    :disabled="askingId !== null"
                    data-track="action:slack-direct-bring-ask"
                    @click="ask(other.user_id)">
                    <template #icon><FontAwesomeIcon icon="fal fa-paper-plane" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
            <p v-if="errors[other.user_id]" class="mt-1 text-xs text-red-600" role="alert">{{ errors[other.user_id] }}</p>
        </div>
    </div>
</template>
