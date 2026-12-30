<script setup lang="ts">
import { computed } from "vue"
import { avatarUrlOf, coworkerById, isOnline, isQuiet, nicknameOf, startChatWith, verba } from "../state/verba"
import { dayOf, relativeAgo } from "../state/messageText"
import { faCommentDots, faSignOut, faUserMinus } from "../icons"
import Icon from "./Icon.vue"
import type { Participant } from "../api/types"
import PersonAvatar from "./PersonAvatar.vue"
import { t, tp } from "../i18n"

const props = defineProps<{ participants: Participant[], creatorId?: number | null, canRemove?: boolean, canLeave?: boolean }>()
const emit = defineEmits<{ person: [userId: number], remove: [person: Participant], leave: [] }>()

const isCreator = (userId: number) => !!props.creatorId && props.creatorId === userId

const people = computed(() =>
    [...props.participants].sort((first, second) => Number(isCreator(second.id)) - Number(isCreator(first.id)) || Number(isOnline(second.id)) - Number(isOnline(first.id)) || first.name.localeCompare(second.name)),
)
function activityOf(userId: number): { text: string, tone: "online" | "away" | "leave" | "call" | "quiet" } {
    const coworker = coworkerById(userId)
    if (coworker?.on_call) {
        return { text: t("In a call"), tone: "call" }
    }
    if (coworker?.leave_until && new Date(coworker.leave_until).getTime() > Date.now()) {
        return { text: t("On leave until :day", { day: dayOf(coworker.leave_until) }), tone: "leave" }
    }
    if (isQuiet(userId)) {
        return { text: t("Do not disturb"), tone: "quiet" }
    }
    if (userId === verba.myId || isOnline(userId)) {
        return { text: t("Online"), tone: "online" }
    }
    const lastActive = coworker?.last_active_at
    return { text: lastActive ? t("Last seen :time", { time: relativeAgo(lastActive) }) : t("Offline"), tone: "away" }
}

const statusOf = (userId: number) => {
    const status = coworkerById(userId)?.status
    return status?.emoji || status?.text ? `${status.emoji ?? ""} ${status.text ?? ""}`.trim() : null
}

const onlineCount = computed(() => people.value.filter((person) => isOnline(person.id) || person.id === verba.myId).length)
</script>

<template>
    <section class="people-view">
        <div class="head">
            <p class="summary">{{ tp(":count person", ":count people", people.length) }} · {{ t(":count online", { count: onlineCount }) }}</p>
            <button v-if="canLeave" type="button" class="button" @click="emit('leave')"><Icon :icon="faSignOut" /> {{ t("Leave") }}</button>
        </div>
        <div class="grid">
            <div v-for="person in people" :key="person.id" class="person" role="button" tabindex="0" @click="emit('person', person.id)" @keydown.enter="emit('person', person.id)">
                <span class="avatar-wrap">
                    <PersonAvatar :name="person.name" :url="person.avatar?.original ?? avatarUrlOf(person.id)" :colour-id="person.id" :size="44" :radius="999" />
                    <span class="presence" :class="activityOf(person.id).tone" />
                </span>
                <span class="text">
                    <span class="name-line"><strong>{{ nicknameOf(person.id, person.name) }}{{ person.id === verba.myId ? ` ${t('(you)')}` : "" }}</strong><span v-if="isCreator(person.id)" class="creator">{{ t("Creator") }}</span></span>
                    <span class="line"><span v-if="person.handle" class="muted-text">@{{ person.handle }}</span><span class="activity" :class="activityOf(person.id).tone">{{ activityOf(person.id).text }}</span></span>
                    <span v-if="statusOf(person.id)" class="status">{{ statusOf(person.id) }}</span>
                </span>
                <button v-if="person.id !== verba.myId" type="button" class="message" :title="t('Message :name', { name: nicknameOf(person.id, person.name) })" :aria-label="t('Message :name', { name: person.name })" @click.stop="startChatWith([person.id])"><Icon :icon="faCommentDots" /></button>
                <button v-if="canRemove && person.id !== verba.myId && !isCreator(person.id)" type="button" class="message remove" :title="t('Remove :name from this V·Desk', { name: nicknameOf(person.id, person.name) })" :aria-label="t('Remove :name from this V·Desk', { name: person.name })" @click.stop="emit('remove', person)"><Icon :icon="faUserMinus" /></button>
            </div>
        </div>
    </section>
</template>

<style scoped>
.people-view {
    flex: 1;
    min-height: 0;
    overflow: auto;
    padding: 16px 24px 24px;
}

.head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    max-width: 980px;
    margin: 0 0 12px;
}

.summary {
    margin: 0;
    font-size: 13px;
    color: var(--chat-muted);
}

.grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 10px;
    max-width: 980px;
}

.person {
    cursor: pointer;
    display: flex;
    gap: 12px;
    align-items: center;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    background: var(--surface);
    padding: 10px 12px;
    text-align: left;
}

.person:hover {
    background: var(--surface-soft);
}

.avatar-wrap {
    position: relative;
}

.presence {
    position: absolute;
    right: -2px;
    bottom: -2px;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    border: 2px solid var(--surface);
    background: #c9c7d1;
}

.presence.online {
    background: #2bac76;
}

.presence.quiet {
    background: #e01e5a;
}

.presence.call {
    background: #e01e5a;
}

.presence.leave {
    background: #e8a33d;
}

.line {
    display: flex;
    flex-wrap: wrap;
    gap: 0 8px;
    font-size: 12px;
}

.activity {
    color: var(--chat-muted);
}

.activity.online {
    color: #2bac76;
}

.activity.call {
    color: #e01e5a;
}

.activity.leave {
    color: #b7791f;
}

.message {
    margin-left: auto;
    flex: none;
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--chat-muted);
    opacity: 0;
    transition: opacity 0.15s var(--ease-out);
}

.person:hover .message,
.person:focus-within .message {
    opacity: 1;
}

.message:hover {
    background: color-mix(in srgb, var(--desk-accent) 14%, transparent);
    color: var(--desk-accent);
}

.message.remove {
    margin-left: 0;
}

.message.remove:hover {
    background: color-mix(in srgb, #e01e5a 12%, transparent);
    color: #e01e5a;
}

.name-line {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}

.creator {
    flex: none;
    border-radius: 4px;
    padding: 0 6px;
    font-size: 11px;
    font-weight: 600;
    line-height: 18px;
    background: color-mix(in srgb, var(--desk-accent) 14%, transparent);
    color: var(--desk-accent);
}

.text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.text strong {
    font-size: 14px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.status {
    font-size: 12px;
}
</style>
