<script setup lang="ts">
import { nextTick, ref, watch } from "vue"
import type { Avatar, SlackSearchHit } from "../api/types"
import { firstProblemOf, loadMessages, loadSlackPage, type VerbaSearchHit } from "../api/verba"
import { t } from "../i18n"
import { faArrowRight, faLock, faTimes } from "../icons"
import { plainTextOf } from "../state/messageText"
import { slackNodesText } from "../state/mrkdwn"
import { highlighted, hitWhen, type HitPlace } from "../state/searchLabels"
import { coworkerById, personName } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import VOpsIcon from "./VOpsIcon.vue"

export type SearchResult = { kind: "verba", at: string, key: string, place: HitPlace, hit: VerbaSearchHit } | { kind: "desk", at: string, key: string, place: HitPlace, hit: SlackSearchHit }

interface ContextLine {
    key: string
    author: string
    authorId: number
    avatarUrl: string | null
    at: string
    text: string
    isHit: boolean
}

const props = defineProps<{ result: SearchResult, words: string[] }>()
const emit = defineEmits<{ close: [], openInChat: [] }>()

const LINES_BEFORE = 6
const LINES_AFTER = 4

const lines = ref<ContextLine[]>([])
const isLoading = ref(false)
const problem = ref<string | null>(null)
const list = ref<HTMLElement | null>(null)

const avatarOf = (avatar: string | Avatar | null | undefined) => (typeof avatar === "string" ? avatar : avatar?.original ?? null)

async function load() {
    isLoading.value = true
    problem.value = null
    lines.value = []
    const result = props.result
    try {
        if (result.kind === "verba") {
            const messages = await loadMessages(result.hit.conversation_ulid, { beforeId: result.hit.message_id + 1, marksRead: false })
            lines.value = messages.slice(-(LINES_BEFORE + 1)).map((message) => ({
                key: `m${message.id}`,
                author: personName(message.user_id, message.user_name),
                authorId: message.user_id,
                avatarUrl: coworkerById(message.user_id)?.avatar?.original ?? null,
                at: message.created_at ?? "",
                text: (message.plain ?? plainTextOf(message.body ?? "")) || t("(attachment)"),
                isHit: message.id === result.hit.message_id,
            }))
        } else {
            const page = await loadSlackPage(result.hit.channel.id, { around: result.hit.ts })
            const sorted = [...page.data].sort((first, second) => Number(first.ts) - Number(second.ts))
            const position = Math.max(0, sorted.findIndex((message) => message.ts === result.hit.ts))
            lines.value = sorted.slice(Math.max(0, position - LINES_BEFORE), position + LINES_AFTER + 1).map((message) => ({
                key: `s${message.ts}`,
                author: message.author?.name ? personName(message.author.user_id, message.author.name) : "Slack",
                authorId: message.author?.user_id ?? 0,
                avatarUrl: avatarOf(message.author?.avatar),
                at: message.sent_at ?? new Date(Number(message.ts) * 1000).toISOString(),
                text: message.text || slackNodesText(message.nodes) || t("(attachment)"),
                isHit: message.ts === result.hit.ts,
            }))
        }
        await nextTick()
        list.value?.querySelector(".line.hit")?.scrollIntoView({ block: "center" })
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isLoading.value = false
    }
}

watch(() => props.result.key, () => void load(), { immediate: true })
</script>

<template>
    <aside class="context" :aria-label="t('Message in its conversation')">
        <header class="context-head">
            <div class="context-title">
                <strong>
                    <Icon v-if="result.place.mark === 'private'" :icon="faLock" />
                    <template v-else-if="result.place.mark === 'desk'">#</template>
                    <VOpsIcon v-else-if="result.place.mark === 'ops'" />
                    {{ result.place.text }}
                </strong>
                <span>{{ hitWhen(result.at) }}</span>
            </div>
            <button type="button" class="icon-button" :aria-label="t('Close')" :title="t('Close')" @click="emit('close')"><Icon :icon="faTimes" /></button>
        </header>

        <div ref="list" class="context-lines">
            <template v-if="isLoading">
                <div v-for="index in 5" :key="index" class="line">
                    <span class="skeleton" style="width: 28px; height: 28px; border-radius: 7px; flex: none" />
                    <span class="line-body">
                        <span class="skeleton" :style="{ width: `${80 + (index * 23) % 60}px`, height: '11px' }" />
                        <span class="skeleton" :style="{ width: `${40 + (index * 17) % 45}%`, height: '11px', marginTop: '6px' }" />
                    </span>
                </div>
            </template>
            <p v-else-if="problem" class="problem">{{ problem }}</p>
            <div v-for="line in lines" v-else :key="line.key" class="line" :class="{ hit: line.isHit }">
                <PersonAvatar :name="line.author" :url="line.avatarUrl" :colour-id="line.authorId" :size="28" :radius="7" />
                <div class="line-body">
                    <div class="line-meta"><strong>{{ line.author }}</strong><span>{{ hitWhen(line.at) }}</span></div>
                    <p class="line-text" v-html="highlighted(line.text, line.isHit ? words : [])" />
                </div>
            </div>
        </div>

        <footer class="context-foot">
            <button type="button" class="button primary" @click="emit('openInChat')">{{ t("Open in chat") }} <Icon :icon="faArrowRight" /></button>
        </footer>
    </aside>
</template>

<style scoped>
.context {
    display: flex;
    flex-direction: column;
    height: 100%;
    background: var(--surface);
    border-left: 1px solid var(--chat-line);
    animation: panel-in 0.2s var(--ease-out);
}

@keyframes panel-in {
    from {
        opacity: 0;
        transform: translateX(12px);
    }
}

.context-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 12px 12px 18px;
    border-bottom: 1px solid var(--chat-line);
}

.context-title {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.context-title strong {
    display: inline-flex;
    align-items: baseline;
    gap: 5px;
    font-size: 15px;
    font-weight: 900;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.context-title strong .verba-icon {
    font-size: 11px;
}

.context-title span {
    font-size: 12px;
    color: var(--chat-muted);
}

.context-lines {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 10px 8px;
}

.line {
    display: flex;
    gap: 10px;
    padding: 8px 10px;
    border-radius: 8px;
}

.line.hit {
    background: color-mix(in srgb, #f2b705 12%, var(--surface));
    box-shadow: inset 3px 0 0 #f2b705;
}

.line-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.line-meta {
    display: flex;
    align-items: baseline;
    gap: 8px;
    font-size: 13px;
}

.line-meta span {
    font-size: 11px;
    color: var(--chat-faint);
}

.line-text {
    margin: 2px 0 0;
    font-size: 14px;
    line-height: 1.45;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.line-text :deep(mark) {
    padding: 0 2px;
    border-radius: 3px;
    background: color-mix(in srgb, #f2b705 30%, transparent);
    color: inherit;
}

.context-foot {
    padding: 12px 18px;
    border-top: 1px solid var(--chat-line);
    display: flex;
    justify-content: flex-end;
}

.context-foot .button {
    gap: 8px;
}

.problem {
    margin: 12px;
}
</style>
