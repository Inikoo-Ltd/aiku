<script setup lang="ts">
import { personName } from "../state/verba"
import { t } from "../i18n"
import { channelLabelOf } from "../state/slackChannelNames"
import { pictureOf } from "../state/customEmoji"
import EmojiGlyph from "./EmojiGlyph.vue"

export type SlackNode = { type: string, [key: string]: any }

defineProps<{ nodes: SlackNode[], myId?: number | null, plainMentions?: boolean }>()

const isHexColour = (colour: unknown) => typeof colour === "string" && /^#[0-9a-f]{3,8}$/i.test(colour)
const isWebLink = (url: unknown) => typeof url === "string" && /^https?:\/\//i.test(url)
</script>

<template>
    <template v-for="(node, index) in nodes" :key="index">
        <p v-if="node.type === 'paragraph'" class="slack-paragraph"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></p>
        <pre v-else-if="node.type === 'pre'">{{ node.text }}</pre>
        <blockquote v-else-if="node.type === 'quote'"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></blockquote>
        <component :is="node.ordered ? 'ol' : 'ul'" v-else-if="node.type === 'list'" :start="node.ordered ? node.start : undefined" class="slack-list">
            <li v-for="(item, itemIndex) in node.items ?? []" :key="itemIndex"><SlackNodes :nodes="item" :my-id="myId" :plain-mentions="plainMentions" /></li>
        </component>
        <p v-else-if="node.type === 'header'" class="slack-header"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></p>
        <div v-else-if="node.type === 'fields'" class="slack-fields">
            <div v-for="(item, itemIndex) in node.items ?? []" :key="itemIndex"><SlackNodes :nodes="item" :my-id="myId" :plain-mentions="plainMentions" /></div>
        </div>
        <p v-else-if="node.type === 'context'" class="slack-context"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></p>
        <div v-else-if="node.type === 'buttons'" class="slack-buttons">
            <span v-for="(label, labelIndex) in node.labels ?? []" :key="labelIndex">{{ label }}</span>
        </div>
        <hr v-else-if="node.type === 'divider'" class="slack-divider">
        <div v-else-if="node.type === 'attachment'" class="slack-attachment" :style="isHexColour(node.color) ? { borderColor: node.color } : undefined">
            <div v-if="node.author" class="slack-attachment-author">{{ node.author }}</div>
            <div v-if="node.title" class="slack-attachment-title">
                <a v-if="isWebLink(node.title_url)" :href="node.title_url" data-external="1">{{ node.title }}</a>
                <template v-else>{{ node.title }}</template>
            </div>
            <SlackNodes :nodes="node.blocks ?? []" :my-id="myId" :plain-mentions="plainMentions" />
            <div v-if="node.footer" class="slack-context"><SlackNodes :nodes="node.footer" :my-id="myId" :plain-mentions="plainMentions" /></div>
        </div>
        <template v-else-if="node.type === 'text'">{{ node.text }}</template>
        <br v-else-if="node.type === 'br'">
        <strong v-else-if="node.type === 'bold'"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></strong>
        <em v-else-if="node.type === 'italic'"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></em>
        <s v-else-if="node.type === 'strike'"><SlackNodes :nodes="node.children ?? []" :my-id="myId" :plain-mentions="plainMentions" /></s>
        <code v-else-if="node.type === 'code'">{{ node.text }}</code>
        <a v-else-if="node.type === 'link' && isWebLink(node.url)" :href="node.url" data-external="1">{{ node.text || node.url }}</a>
        <template v-else-if="node.type === 'link'">{{ node.text || node.url }}</template>
        <template v-else-if="node.type === 'user' && plainMentions">@{{ personName(node.user_id, node.user_name ?? node.name ?? t("unknown")) }}</template>
        <button v-else-if="node.type === 'user' && typeof node.user_id === 'number'" type="button" class="mention" :class="{ 'mention-me': node.user_id === myId }" :data-user-id="node.user_id">@{{ personName(node.user_id, node.user_name ?? node.name ?? t("unknown")) }}</button>
        <span v-else-if="node.type === 'user'" class="mention">@{{ personName(node.user_id, node.user_name ?? node.name ?? t("unknown")) }}</span>
        <span v-else-if="node.type === 'channel'" class="slack-tag">#{{ channelLabelOf(node) }}</span>
        <span v-else-if="node.type === 'group'" class="slack-tag">{{ node.label ?? `@${t("group")}` }}</span>
        <span v-else-if="node.type === 'broadcast'" class="slack-tag broadcast">@{{ node.range }}</span>
        <template v-else-if="node.type === 'emoji'">
            <span v-if="node.unicode" :title="`:${node.name}:`">{{ node.unicode }}</span>
            <EmojiGlyph v-else-if="pictureOf(`:${node.name}:`)" :emoji="`:${node.name}:`" />
            <img v-else-if="isWebLink(node.url)" :src="node.url" :alt="`:${node.name}:`" :title="`:${node.name}:`" class="slack-emoji" loading="lazy">
            <template v-else>:{{ node.name }}:</template>
        </template>
        <SlackNodes v-else-if="Array.isArray(node.children)" :nodes="node.children" :my-id="myId" :plain-mentions="plainMentions" />
    </template>
</template>

<style scoped>
.slack-paragraph {
    margin: 0;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.slack-paragraph:not(:first-child) {
    margin-top: 4px;
}

.slack-list {
    margin: 4px 0;
    padding-left: 22px;
    white-space: normal;
}

.slack-list li {
    overflow-wrap: anywhere;
}

.slack-header {
    margin: 4px 0 0;
    font-weight: 600;
}

.slack-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 4px 16px;
    margin: 4px 0;
}

.slack-context {
    margin: 4px 0 0;
    font-size: 12px;
    color: var(--chat-muted);
}

.slack-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin: 4px 0;
}

.slack-buttons span {
    border: 1px solid var(--chat-line-strong);
    border-radius: 4px;
    padding: 1px 8px;
    font-size: 12px;
    color: var(--chat-muted);
}

.slack-divider {
    margin: 8px 0;
    border: 0;
    border-top: 1px solid var(--chat-line);
}

.slack-attachment {
    margin: 4px 0;
    padding-left: 8px;
    border-left: 4px solid var(--chat-line-strong);
}

.slack-attachment-author {
    font-size: 12px;
    font-weight: 500;
    color: var(--chat-muted);
}

.slack-attachment-title {
    font-weight: 600;
}

.slack-tag {
    padding: 0 3px;
    border-radius: 4px;
    background: var(--surface-soft);
    font-weight: 500;
}

.slack-tag.broadcast {
    background: color-mix(in srgb, #f2b705 24%, transparent);
}

.slack-emoji {
    display: inline-block;
    width: 20px;
    height: 20px;
    vertical-align: text-bottom;
    object-fit: contain;
}
</style>
