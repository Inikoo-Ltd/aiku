<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed } from "vue"
import { downloadFile } from "../api/media"
import type { Avatar, SlackMessage } from "../api/types"
import { timeOf } from "../state/messageText"
import PersonAvatar from "./PersonAvatar.vue"
import { renderMrkdwn, slackNodesText } from "../state/mrkdwn"
import { verba } from "../state/verba"
import SignedMedia from "./SignedMedia.vue"

const props = defineProps<{ message: SlackMessage }>()

const authorName = computed(() => props.message.author?.name ?? "Slack")
const avatarUrl = computed(() => {
    const avatar = props.message.author?.avatar
    return typeof avatar === "string" ? avatar : (avatar as Avatar | null | undefined)?.original ?? null
})
const isMine = computed(() => props.message.author?.user_id === verba.myId)
const text = computed(() => props.message.text || slackNodesText(props.message.nodes))
const sentAt = computed(() => props.message.sent_at ?? new Date(Number(props.message.ts) * 1000).toISOString())

function onBodyClick(event: MouseEvent) {
    const link = (event.target as HTMLElement).closest("a[data-external]") as HTMLAnchorElement | null
    if (link) {
        event.preventDefault()
        void openUrl(link.href)
    }
}
</script>

<template>
    <article v-if="message.is_gap" class="gap">Some messages here could not be brought over from Slack.</article>
    <article v-else class="message" :class="{ system: message.is_system }">
        <PersonAvatar :name="authorName" :url="avatarUrl" :colour-id="message.author?.user_id ?? 0" />
        <div class="body">
            <div class="meta">
                <strong>{{ authorName }}</strong>
                <span>{{ timeOf(sentAt) }}</span>
                <span v-if="message.is_edited">(edited)</span>
                <span v-if="message.author?.is_bot" class="tag">APP</span>
                <span v-if="isMine" class="tag">You</span>
            </div>
            <p v-if="message.is_deleted" class="muted-text">This message was deleted.</p>
            <div v-else-if="text" class="text" @click="onBodyClick" v-html="renderMrkdwn(text)" />
            <template v-for="file in message.files ?? []" :key="file.url">
                <SignedMedia v-if="file.is_image" :url="file.thumbnail_url || file.url" kind="image" :alt="file.name" />
                <button v-else type="button" class="file" @click="downloadFile(file.url, file.name)">{{ file.name }} · Download</button>
            </template>
            <div v-if="message.reactions?.length" class="footer">
                <span v-for="reaction in message.reactions" :key="reaction.name" class="reaction">{{ reaction.unicode ?? `:${reaction.name}:` }} {{ reaction.count }}</span>
            </div>
            <p v-if="message.reply_count" class="muted-text">{{ message.reply_count }} {{ message.reply_count === 1 ? "reply" : "replies" }} in the thread</p>
        </div>
    </article>
</template>

<style scoped>
.gap {
    align-self: center;
    font-size: 12px;
    color: var(--chat-muted);
}

.message {
    display: flex;
    gap: 10px;
    align-items: flex-start;
}

.message.system {
    opacity: 0.75;
}

.avatar {
    width: 36px;
    height: 36px;
    flex: none;
    border-radius: 8px;
    color: #ffffff;
    font-weight: 900;
    font-size: 13px;
    display: grid;
    place-items: center;
    object-fit: cover;
}

.body {
    flex: 1;
    min-width: 0;
}

.meta {
    display: flex;
    gap: 8px;
    align-items: baseline;
}

.meta strong {
    font-size: 14px;
}

.meta span {
    font-size: 12px;
    color: var(--chat-muted);
}

.tag {
    border: 1px solid #e3e3e6;
    border-radius: 4px;
    padding: 0 4px;
    font-size: 10px !important;
    font-weight: 700;
}

.text {
    margin-top: 2px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.text :deep(code) {
    background: #f1eff5;
    border-radius: 4px;
    padding: 0 4px;
}

.text :deep(pre) {
    background: #f6f5f8;
    border-radius: 6px;
    padding: 8px 10px;
    margin: 4px 0;
    white-space: pre-wrap;
}

.text :deep(blockquote) {
    margin: 2px 0;
    padding-left: 8px;
    border-left: 3px solid #d0cfd6;
    color: var(--chat-muted);
}

.text :deep(a) {
    color: #1264a3;
}

.file {
    display: block;
    margin-top: 6px;
    border: 1px solid #e3e3e6;
    background: #ffffff;
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 13px;
    color: #1264a3;
}

.footer {
    display: flex;
    gap: 6px;
    margin-top: 4px;
}

.reaction {
    font-size: 12px;
    border: 1px solid #e3e3e6;
    border-radius: 999px;
    padding: 1px 8px;
}
</style>
