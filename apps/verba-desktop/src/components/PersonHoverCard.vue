<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { firstProblemOf } from "../api/verba"
import { faChevronDown, faClock, faCommentDots, faPencil, faPhone, faVideo } from "../icons"
import { localeTag, t } from "../i18n"
import { shortPlaceOf, utcOffsetOf } from "../state/place"
import { startCallIn } from "../state/calls"
import { dayOf } from "../state/messageText"
import { closePersonHover, keepPersonHover, leavePerson, openProfile, personHover } from "../state/personHover"
import { isOnline, isQuiet, presenceClass, nicknameOf, startChatWith, verba } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"
import PersonCardDialog from "./PersonCardDialog.vue"

const EDGE = 8
const GAP = 8

const panel = ref<HTMLElement | null>(null)
const position = ref({ left: -9999, top: -9999 })
const isCallMenuOpen = ref(false)
const problem = ref<string | null>(null)

const card = computed(() => (personHover.card && personHover.card.id === personHover.userId ? personHover.card : null))
const online = computed(() => isOnline(personHover.userId))
const displayName = computed(() => (card.value ? nicknameOf(card.value.id, card.value.name) : ""))
const organisation = computed(() => card.value?.organisations?.[0] ?? null)
const localTime = computed(() => (card.value?.timezone ? new Intl.DateTimeFormat(localeTag(), { hour: "numeric", minute: "2-digit", timeZone: card.value.timezone }).format(new Date()) : null))
const utcOffset = computed(() => (card.value?.timezone ? utcOffsetOf(card.value.timezone) : null))
const statusLine = computed(() => {
    const value = card.value
    if (!value) {
        return ""
    }
    if (value.leave_until) {
        return t("On leave until :date", { date: dayOf(value.leave_until) })
    }
    if (isQuiet(personHover.userId)) {
        return t("Do not disturb")
    }
    if (online.value) {
        return t("Active")
    }
    if (value.last_active_at) {
        const minutes = Math.round((Date.now() / 1000 - value.last_active_at) / 60)
        return minutes < 60 ? t("Active :count min ago", { count: Math.max(1, minutes) }) : minutes < 1440 ? t("Active :count h ago", { count: Math.round(minutes / 60) }) : t("Last seen :date", { date: dayOf(new Date(value.last_active_at * 1000).toISOString()) })
    }
    return t("Away")
})
const canCall = computed(() => !!verba.settings?.calls_enabled)

function place() {
    const element = panel.value
    const anchor = personHover.anchor
    if (!element || !anchor) {
        return
    }
    const width = element.offsetWidth
    const height = element.offsetHeight
    let left = anchor.left
    let top = anchor.bottom + GAP
    if (top + height > window.innerHeight - EDGE) {
        top = anchor.top - height - GAP
    }
    left = Math.max(EDGE, Math.min(left, window.innerWidth - width - EDGE))
    top = Math.max(EDGE, Math.min(top, window.innerHeight - height - EDGE))
    position.value = { left, top }
}

watch(() => [personHover.userId, personHover.anchor, card.value, personHover.problem], async () => {
    isCallMenuOpen.value = false
    problem.value = null
    await nextTick()
    place()
})

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
        closePersonHover()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function closeOnScroll(event: Event) {
    if (personHover.userId && !panel.value?.contains(event.target as Node)) {
        closePersonHover()
    }
}

onMounted(() => window.addEventListener("scroll", closeOnScroll, true))
onBeforeUnmount(() => window.removeEventListener("scroll", closeOnScroll, true))

const message = () => run(() => startChatWith([verba.myId, personHover.userId!]))

const call = (kind: "voice" | "video") => run(async () => {
    await startChatWith([verba.myId, personHover.userId!])
    const target = verba.active
    if (target?.kind === "verba") {
        await startCallIn(target.ulid, kind)
    }
})
</script>

<template>
    <Teleport to="body">
        <Transition name="hover-card">
            <section
                v-if="personHover.userId"
                ref="panel"
                class="hover-card"
                role="dialog"
                :aria-label="displayName || t('Profile')"
                :style="{ left: `${position.left}px`, top: `${position.top}px` }"
                @mouseenter="keepPersonHover"
                @mouseleave="leavePerson"
            >
                <div v-if="!card && !personHover.problem" class="head" :aria-label="t('Loading')">
                    <span class="skeleton" style="width: 72px; height: 72px; border-radius: 12px; flex: none" />
                    <span class="lines">
                        <span class="skeleton" style="width: 140px; height: 14px" />
                        <span class="skeleton" style="width: 180px; height: 12px" />
                        <span class="skeleton" style="width: 60px; height: 12px" />
                    </span>
                </div>
                <p v-else-if="!card" class="problem">{{ personHover.problem }}</p>
                <template v-else>
                    <div class="head">
                        <PersonAvatar :name="card.name" :url="card.avatar?.original" :colour-id="card.id" :size="72" :radius="12" />
                        <div class="lines">
                            <div class="name-line">
                                <button type="button" class="name" @click="openProfile(card.id)">{{ displayName }}</button>
                                <span class="presence" :class="presenceClass(personHover.userId)" :aria-label="isQuiet(personHover.userId) ? t('Do not disturb') : online ? t('Online') : t('Offline')" />
                                <button v-if="!card.is_me" type="button" class="edit" :title="t('Nickname and profile')" :aria-label="t('Nickname and profile')" @click="openProfile(card.id)"><Icon :icon="faPencil" /></button>
                            </div>
                            <div v-if="organisation" class="organisation">
                                <span class="code">{{ organisation.code }}</span>
                                <span class="organisation-name">{{ organisation.name }}</span>
                            </div>
                            <div v-if="card.status?.emoji || card.status?.text" class="status">{{ card.status.emoji }} {{ card.status.text }}</div>
                            <div class="activity">{{ statusLine }}</div>
                        </div>
                    </div>
                    <div class="foot">
                        <div v-if="localTime" class="time">
                            <Icon :icon="faClock" />
                            <span>{{ t(":time local time", { time: localTime }) }}<template v-if="utcOffset"> ({{ utcOffset }})</template><template v-if="card.workplace"> · {{ shortPlaceOf(card.workplace) }}</template></span>
                            <span v-if="card.is_outside_hours" class="outside">· {{ t("outside working hours") }}</span>
                        </div>
                        <div v-if="!card.is_me" class="actions">
                            <button type="button" class="action" @click="message"><Icon :icon="faCommentDots" /> {{ t("Message") }}</button>
                            <div v-if="canCall" class="split">
                                <button type="button" class="action" @click="call('voice')"><Icon :icon="faPhone" /> {{ t("Call") }}</button>
                                <button type="button" class="action chevron" :class="{ open: isCallMenuOpen }" :aria-label="t('More call options')" @click="isCallMenuOpen = !isCallMenuOpen"><Icon :icon="faChevronDown" /></button>
                                <div v-if="isCallMenuOpen" class="menu call-options" role="menu">
                                    <button type="button" role="menuitem" @click="call('voice')"><Icon :icon="faPhone" /> {{ t("Voice call") }}</button>
                                    <button type="button" role="menuitem" @click="call('video')"><Icon :icon="faVideo" /> {{ t("Video call") }}</button>
                                </div>
                            </div>
                        </div>
                        <p v-if="problem" class="problem">{{ problem }}</p>
                    </div>
                </template>
            </section>
        </Transition>
        <PersonCardDialog v-if="personHover.profileUserId" :user-id="personHover.profileUserId" @close="personHover.profileUserId = null" />
    </Teleport>
</template>

<style scoped>
.hover-card {
    position: fixed;
    z-index: 65;
    width: 320px;
    background: var(--surface);
    color: var(--chat-text);
    border: 1px solid var(--chat-line);
    border-radius: 14px;
    box-shadow: var(--shadow-pop);
    overflow: visible;
}

.hover-card-enter-active,
.hover-card-leave-active {
    transition: opacity 0.14s var(--ease-out), transform 0.14s var(--ease-out);
}

.hover-card-enter-from,
.hover-card-leave-to {
    opacity: 0;
    transform: translateY(4px) scale(0.98);
}

.head {
    display: flex;
    gap: 14px;
    align-items: flex-start;
    padding: 16px 16px 14px;
}

.lines {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.name-line {
    display: flex;
    align-items: center;
    gap: 7px;
    min-width: 0;
}

.name {
    border: 0;
    background: transparent;
    padding: 0;
    color: var(--chat-text);
    font-size: 16px;
    font-weight: 900;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
}

.name:hover {
    text-decoration: underline;
}

.presence {
    flex: none;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #8e8c99;
}

.presence.online {
    background: #2bac76;
}

.presence.quiet {
    background: #e01e5a;
}

.edit {
    flex: none;
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    width: 24px;
    height: 24px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    font-size: 12px;
}

.edit:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.organisation {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    min-width: 0;
}

.code {
    flex: none;
    padding: 0 5px;
    border-radius: 4px;
    background: color-mix(in srgb, var(--desk-accent) 18%, var(--surface));
    color: var(--chat-text);
    font-size: 10px;
    font-weight: 900;
    line-height: 16px;
}

.organisation-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.status {
    font-size: 13px;
}

.activity {
    font-size: 13px;
    color: var(--chat-muted);
}

.foot {
    border-top: 1px solid var(--chat-line);
    padding: 12px 16px 14px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.time {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
}

.time .verba-icon {
    color: var(--chat-muted);
}

.outside {
    color: var(--chat-muted);
}

.actions {
    display: flex;
    gap: 8px;
}

.actions > .action,
.split {
    flex: 1;
}

.split {
    position: relative;
    display: flex;
}

.action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    height: 34px;
    border: 1px solid var(--chat-line-strong);
    border-radius: var(--radius);
    background: var(--surface);
    color: var(--chat-text);
    font-size: 13px;
    font-weight: 700;
    transition: background 0.12s;
}

.action:hover {
    background: var(--surface-soft);
}

.split .action:first-child {
    flex: 1;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.split .chevron {
    width: 34px;
    border-left: 0;
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
    color: var(--chat-muted);
    font-size: 11px;
}

.chevron .verba-icon {
    transition: transform 0.18s var(--ease-out);
}

.chevron.open .verba-icon {
    transform: rotate(180deg);
}

.split .action:first-child .verba-icon {
    color: #2bac76;
}

.call-options {
    top: calc(100% + 4px);
    right: 0;
    min-width: 180px;
}

.problem {
    margin: 0;
    padding: 0 16px 12px;
}

.foot .problem {
    padding: 0;
}
</style>
