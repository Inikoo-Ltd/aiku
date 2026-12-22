<script setup lang="ts">
import { computed, ref } from "vue"
import type { Message } from "../api/types"
import { firstProblemOf } from "../api/verba"
import { forward, forwardSlack, verba } from "../state/verba"
import { conversationRow } from "../state/sidebar"
import { faComments, faHashtag } from "../icons"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import TeamCrest from "./TeamCrest.vue"
import { t } from "../i18n"

const props = defineProps<{ message?: Message, slack?: { channelId: number, ts: string } }>()
const emit = defineEmits<{ close: [], done: [title: string] }>()

const query = ref("")
const problem = ref<string | null>(null)
const isBusy = ref(false)

const targets = computed(() => {
    const text = query.value.trim().toLowerCase()
    return verba.conversations
        .filter((conversation) => !conversation.is_alerts_feed)
        .map(conversationRow)
        .filter((row) => !text || row.title.toLowerCase().includes(text))
        .slice(0, 40)
})

let pick: { ulid: string, key: string } | null = null

function keyFor(ulid: string) {
    if (pick?.ulid !== ulid) {
        pick = { ulid, key: crypto.randomUUID() }
    }
    return pick.key
}

async function send(ulid: string, title: string) {
    isBusy.value = true
    problem.value = null
    const key = keyFor(ulid)
    try {
        if (props.slack) {
            await forwardSlack(props.slack.channelId, props.slack.ts, ulid, key)
        } else if (props.message) {
            await forward(props.message, ulid, key)
        }
        emit("done", title)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog" role="dialog" :aria-label="t('Forward')">
            <h2>{{ t("Forward to…") }}</h2>
            <p class="muted-text">{{ t("It arrives marked Forwarded, without who wrote it.") }}</p>
            <input v-model="query" :placeholder="t('Find a chat')" :aria-label="t('Find a chat')" autofocus>
            <div class="targets">
                <button v-for="row in targets" :key="row.key" type="button" :disabled="isBusy" @click="send(row.conversation!.ulid, row.title)">
                    <PersonAvatar v-if="row.markColour" :name="row.title" :url="row.avatarUrl" :colour-id="row.colourId" :size="28" :radius="999" />
                    <TeamCrest v-else-if="row.conversation?.team" :name="row.title" :crest="row.conversation.team.crest" :logo="row.conversation.team.logo" :size="28" />
                    <span v-else class="mark"><Icon :icon="row.mark === '#' ? faHashtag : faComments" /></span>
                    <span class="title">{{ row.title }}</span>
                </button>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions"><button type="button" class="button" @click="emit('close')">{{ t("Cancel") }}</button></div>
        </section>
    </div>
</template>

<style scoped>
.targets {
    max-height: 300px;
    overflow: auto;
    display: flex;
    flex-direction: column;
}

.targets button {
    display: flex;
    align-items: center;
    gap: 10px;
    border: 0;
    background: transparent;
    color: var(--chat-text);
    text-align: left;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 14px;
}

.mark {
    flex: none;
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 999px;
    background: var(--surface-soft);
    color: var(--chat-muted);
    font-size: 13px;
}

.title {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.targets button:hover {
    background: var(--surface-soft);
}
</style>
